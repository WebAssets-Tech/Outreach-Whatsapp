import { rmSync, readdir } from 'fs';
import { join } from 'path';
import pino from 'pino';
import makeWASocket, {
    useMultiFileAuthState,
    makeCacheableSignalKeyStore,
    DisconnectReason,
    delay,
    downloadMediaMessage,
    getAggregateVotesInPollMessage,
    fetchLatestBaileysVersion,
    fetchLatestWaWebVersion,
    WAMessageStatus,
    BufferJSON,
} from 'baileys';
import BaileysDefault from 'baileys';
import makeMemoryStore from './store/memory-store.js';
import makeDatabaseStore from './store/database-store.js';
import { useDatabaseAuthState } from './store/database-auth-state.js';
import { toDataURL } from 'qrcode';
import __dirname from './dirname.js';
import sendResponse from './response.js';
import { downloadImage } from './utils/download.js';
import axios from 'axios';
import NodeCache from 'node-cache';
import prisma from './utils/prisma.js';
import logger from './utils/logger.js';

// ─────────────────────────────────────────────────────────────
// Global state
// ─────────────────────────────────────────────────────────────
const msgRetryCounterCache = new NodeCache();
const sessions = new Map();
const retries  = new Map();
const reconnectTimers    = new Map();
const sessionGenerations = new Map();
const sessionLocks       = new Map();
const staleSocketChecks  = new Map();
let watchdogInterval     = null;
let cachedWaVersion      = null;
let cachedWaVersionAt    = 0;
const WA_VERSION_TTL_MS  = 6 * 60 * 60 * 1000;

const withTimeout = (promise, ms = 4000) =>
    Promise.race([promise, new Promise((resolve) => setTimeout(() => resolve(null), ms))]);

const getSafeWaVersion = async () => {
    if (cachedWaVersion && (Date.now() - cachedWaVersionAt) < WA_VERSION_TTL_MS) {
        return cachedWaVersion;
    }
    for (const [label, fetcher] of [
        ['fetchLatestWaWebVersion', fetchLatestWaWebVersion],
        ['fetchLatestBaileysVersion', fetchLatestBaileysVersion],
    ]) {
        try {
            const res = await withTimeout(fetcher(), 6000);
            if (res?.isLatest && Array.isArray(res?.version)) {
                cachedWaVersion   = { version: res.version, isLatest: true };
                cachedWaVersionAt = Date.now();
                return cachedWaVersion;
            }
            logger.warn(`${label} unavailable:`, res?.error?.message || res?.error || 'timeout');
        } catch (err) {
            logger.warn(`${label} error:`, err?.message || err);
        }
    }
    if (cachedWaVersion) {
        return cachedWaVersion;
    }
    return { version: [2, 3000, 1056665813], isLatest: false };
};

const APP_WEBHOOK_ALLOWED_EVENTS = process.env.APP_WEBHOOK_ALLOWED_EVENTS.split(',');
const STORE_TYPE = process.env.STORE_TYPE || 'file';

// ─────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────
const sessionsDir = (subPath = '') => join(__dirname, 'sessions', subPath);

export const isSessionExists = (sessionId) => sessions.has(sessionId);

export const isSessionConnected = (sessionId) =>
    sessions.get(sessionId)?.ws?.socket?.readyState === 1;

const nextGeneration = (sessionId) => {
    const gen = (sessionGenerations.get(sessionId) ?? 0) + 1;
    sessionGenerations.set(sessionId, gen);
    return gen;
};

const clearReconnectTimer = (sessionId) => {
    const timer = reconnectTimers.get(sessionId);
    if (timer) {
        clearTimeout(timer);
        reconnectTimers.delete(sessionId);
    }
};

const closeSocketQuietly = (sock) => {
    if (!sock) return;
    try {
        sock.ev?.removeAllListeners('connection.update');
        sock.ev?.removeAllListeners('creds.update');
        sock.end?.();
        sock.ws?.close?.();
    } catch {}
};

const withSessionLock = (sessionId, fn) => {
    const prev = sessionLocks.get(sessionId) ?? Promise.resolve();
    const run  = prev.catch(() => {}).then(fn);
    const tail = run.finally(() => {
        if (sessionLocks.get(sessionId) === tail) {
            sessionLocks.delete(sessionId);
        }
    });
    sessionLocks.set(sessionId, tail);
    return run;
};

export const hasRegisteredCreds = async (sessionId) => {
    try {
        if (STORE_TYPE === 'database') {
            const row = await prisma.session.findUnique({
                where: { sessionId_id: { sessionId, id: 'creds' } },
                select: { data: true },
            });
            if (!row?.data) return false;
            const parsed = JSON.parse(row.data, BufferJSON.reviver);
            return Boolean(parsed?.me?.id || parsed?.registered);
        }
        const { state } = await useMultiFileAuthState(sessionsDir('md_' + sessionId));
        return Boolean(state?.creds?.me?.id || state?.creds?.registered);
    } catch {
        return false;
    }
};

const getReconnectDelayMs = (sessionId, statusCode) => {
    if (statusCode === DisconnectReason.restartRequired) {
        return 0;
    }
    const base = Math.max(2000, parseInt(process.env.RECONNECT_INTERVAL ?? 5000) || 5000);
    const attempt = retries.get(sessionId) ?? 0;
    return Math.min(60000, Math.round(base * Math.pow(1.5, Math.min(attempt, 7))));
};

const shouldReconnect = (sessionId, isRegistered = false) => {
    const maxRetries = parseInt(process.env.MAX_RETRIES ?? -1);
    let attempts = retries.get(sessionId) ?? 0;
    // Linked/registered sessions always keep reconnecting with backoff unless explicitly logged out.
    if (isRegistered || maxRetries === -1 || attempts < maxRetries) {
        ++attempts;
        logger.info('Reconnecting...', { attempts, sessionId, isRegistered });
        retries.set(sessionId, attempts);
        return true;
    }
    return false;
};

// ─────────────────────────────────────────────────────────────
// Webhook helpers
// ─────────────────────────────────────────────────────────────
const callWebhook = async (sessionId, event, data) => {
    if (
        APP_WEBHOOK_ALLOWED_EVENTS.includes('ALL') ||
        APP_WEBHOOK_ALLOWED_EVENTS.includes(event)
    ) {
        await webhook(sessionId, event, data);
    }
};

const webhook = async (sessionId, event, data) => {
    if (!process.env.BASE_URL) return;
    logger.info('Calling webhook...', { sessionId, event });
    axios
        .post(
            process.env.BASE_URL + '/api/wa-web/webhook',
            { sessionId, event, data },
            { headers: { 'x-webhook-secret': process.env.APP_WEBHOOK_SECRET || '' } }
        )
        .then((res) => {
            logger.info('Webhook called successfully', { sessionId, event });
            return res;
        })
        .catch((err) => {
            logger.error('Error calling webhook', { sessionId, event, error: err });
            return err;
        });
};

// ─────────────────────────────────────────────────────────────
// Session management
// ─────────────────────────────────────────────────────────────
export const createSession = async (
    sessionId,
    res = null,
    options = { usePairingCode: false, phoneNumber: '', allowQr: false }
) => {
    const targetGen = nextGeneration(sessionId);
    clearReconnectTimer(sessionId);

    let setupResult;
    try {
        setupResult = await withSessionLock(sessionId, async () => {
            if (sessionGenerations.get(sessionId) !== targetGen) {
                return null;
            }

            const existingSock = sessions.get(sessionId);
            if (existingSock) {
                closeSocketQuietly(existingSock);
                sessions.delete(sessionId);
            }

            const sessionPrefix = 'md_' + sessionId;
            const silentLogger = pino({ level: 'silent' });
            const MAX_QR_ATTEMPTS = 5;
            let qrCount = 0;

            let store, authState, saveCreds;

            if (STORE_TYPE === 'database') {
                store    = makeDatabaseStore(sessionId);
                const db = await useDatabaseAuthState(sessionId);
                authState = db.state;
                saveCreds = db.saveCreds;
            } else {
                store = makeMemoryStore({
                    preserveDataDuringSync : true,
                    backupBeforeSync       : false,
                    incrementalSave        : true,
                    maxMessagesPerChat     : 150,
                    autoSaveInterval       : 10000,
                    storeFile              : sessionsDir(sessionId + '_store.json'),
                });
                const multiAuth = await useMultiFileAuthState(sessionsDir(sessionPrefix));
                authState = multiAuth.state;
                saveCreds = multiAuth.saveCreds;
                store?.readFromFile(sessionsDir(sessionId + '.json'));
            }

            const { version, isLatest } = await getSafeWaVersion();
            if (sessionGenerations.get(sessionId) !== targetGen) {
                return null;
            }
            logger.info('using WA v' + version.join('.') + ', isLatest: ' + isLatest);

            const getMessage = async (key) => {
                if (store) {
                    const msgs = await store.loadMessages(key.remoteJid, key.id);
                    return msgs?.[0]?.message || undefined;
                }
                return BaileysDefault.proto.Message.fromObject({});
            };

            const WASocket = makeWASocket.default ?? makeWASocket;
            const sock = WASocket({
                version,
                printQRInTerminal     : false,
                mobile                : false,
                auth: {
                    creds : authState.creds,
                    keys  : makeCacheableSignalKeyStore(authState.keys, silentLogger),
                },
                logger                    : silentLogger,
                msgRetryCounterCache,
                generateHighQualityLinkPreview : true,
                getMessage,
            });

            store?.bind(sock.ev);
            sock.store = store;
            sessions.set(sessionId, sock);

            // ── Event listeners ──────────────────────────────────────────
            sock.ev.on('creds.update', async (update) => {
                if (sessionGenerations.get(sessionId) !== targetGen) return;
                await saveCreds(update);
            });

            sock.ev.on('chats.set', ({ chats }) => sessionGenerations.get(sessionId) === targetGen && callWebhook(sessionId, 'CHATS_SET', chats));
            sock.ev.on('chats.upsert',  (data) => sessionGenerations.get(sessionId) === targetGen && callWebhook(sessionId, 'CHATS_UPSERT', data));
            sock.ev.on('chats.update',  (data) => sessionGenerations.get(sessionId) === targetGen && callWebhook(sessionId, 'CHATS_UPDATE', data));
            sock.ev.on('chats.delete',  (data) => sessionGenerations.get(sessionId) === targetGen && callWebhook(sessionId, 'CHATS_DELETE', data));
            sock.ev.on('labels.edit',   (data) => sessionGenerations.get(sessionId) === targetGen && callWebhook(sessionId, 'LABELS_EDIT', data));
            sock.ev.on('labels.association', (data) => sessionGenerations.get(sessionId) === targetGen && callWebhook(sessionId, 'LABELS_ASSOCIATION', data));

            return { sock, authState, store, getMessage, MAX_QR_ATTEMPTS, incQr() { qrCount++; return qrCount; }, resetQr() { qrCount = 0; } };
        });
    } catch (setupErr) {
        logger.error('createSession setup error:', { sessionId, error: setupErr?.message || setupErr });
        if (res && !res.headersSent) {
            sendResponse(res, 500, false, 'Unable to create session.');
        } else if (await hasRegisteredCreds(sessionId)) {
            clearReconnectTimer(sessionId);
            const delayMs = getReconnectDelayMs(sessionId, null);
            const timer = setTimeout(() => {
                reconnectTimers.delete(sessionId);
                if (sessionGenerations.get(sessionId) !== targetGen) return;
                createSession(sessionId, null, { ...options, allowQr: false });
            }, delayMs);
            reconnectTimers.set(sessionId, timer);
        }
        return;
    }

    if (!setupResult) {
        return;
    }

    const { sock, authState, store, getMessage, MAX_QR_ATTEMPTS } = setupResult;
    const myGen = targetGen;

    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        logger.info('MESSAGES_UPSERT received', { length: messages.length, type });

        if (messages.length > 0) {
            const processed = (await Promise.all(
                messages.map(async (msg) => {
                    try {
                        if (!msg || !msg.message || typeof msg.message !== 'object') {
                            return null;
                        }
                        const msgKeys = Object.keys(msg.message);
                        if (msgKeys.length === 0) return null;
                        const msgType = msgKeys[0];
                        if (['protocolMessage', 'senderKeyDistributionMessage', 'messageContextInfo'].includes(msgType)) {
                            return null;
                        }

                        const rawRemote = msg.key?.remoteJid || '';
                        if (
                            !rawRemote ||
                            rawRemote === 'status@broadcast' ||
                            rawRemote === '0@s.whatsapp.net' ||
                            rawRemote.includes('@newsletter') ||
                            rawRemote.endsWith('@broadcast')
                        ) {
                            return null;
                        }

                        const originalRemote = rawRemote;
                        if (rawRemote.includes('@lid')) {
                            if (msg.key?.remoteJidAlt?.includes('@s.whatsapp.net')) {
                                const resolvedPn = formatPhone(msg.key.remoteJidAlt);
                                msg.key.remoteJid = resolvedPn;
                                await sock.signalRepository?.lidMapping?.storeLIDPNMappings?.([{ lid: originalRemote, pn: resolvedPn }]).catch(() => {});
                                if (STORE_TYPE === 'database') {
                                    prisma.chat.updateMany({
                                        where: { sessionId, OR: [{ id: originalRemote }, { lidJid: originalRemote }] },
                                        data: { pnJid: resolvedPn, lidJid: originalRemote, ...(msg.pushName && !msg.key?.fromMe ? { name: msg.pushName } : {}) },
                                    }).catch(() => {});
                                }
                            } else {
                                let resolvedPn = await resolveLidToPnJid(sock, sessionId, rawRemote);
                                if (!resolvedPn && typeof sock.getBusinessProfile === 'function') {
                                    try {
                                        const biz = await withTimeout(sock.getBusinessProfile(originalRemote).catch(() => null), 1500);
                                        if (biz?.wid?.includes('@s.whatsapp.net')) {
                                            resolvedPn = formatPhone(biz.wid);
                                            await sock.signalRepository?.lidMapping?.storeLIDPNMappings?.([{ lid: originalRemote, pn: resolvedPn }]).catch(() => {});
                                            if (STORE_TYPE === 'database') {
                                                prisma.chat.updateMany({
                                                    where: { sessionId, OR: [{ id: originalRemote }, { lidJid: originalRemote }] },
                                                    data: { pnJid: resolvedPn, lidJid: originalRemote },
                                                }).catch(() => {});
                                            }
                                        }
                                    } catch {}
                                }
                                if (resolvedPn) {
                                    msg.key.remoteJid = resolvedPn;
                                }
                            }
                        } else if (rawRemote.includes('@s.whatsapp.net')) {
                            msg.key.remoteJid = formatPhone(rawRemote);
                        }
                        msg.key.chatId = originalRemote;

                        if (msg?.status) {
                            msg.status = WAMessageStatus[msg?.status] ?? msg.status;
                        }

                        const mediaTypes = ['documentMessage', 'imageMessage', 'videoMessage', 'audioMessage'];
                        if (mediaTypes.includes(msgType) && process.env.APP_WEBHOOK_FILE_IN_BASE64 === 'true') {
                            const media    = await getMessageMedia(sock, msg);
                            const binaryFields = [
                                'jpegThumbnail', 'mediaKey', 'fileSha256',
                                'fileEncSha256', 'thumbnailSha256', 'thumbnailEncSha256', 'streamingSidecar',
                            ];
                            binaryFields.forEach((field) => {
                                if (msg.message[msgType]?.[field] !== undefined) {
                                    msg.message[msgType][field] = convertToBase64(msg.message[msgType][field]);
                                }
                            });
                            return {
                                ...msg,
                                message: {
                                    [msgType]: { ...msg.message[msgType], fileBase64: media.base64 },
                                },
                            };
                        }
                        return msg;
                    } catch {
                        return null;
                    }
                })
            )).filter(Boolean);

            if (processed.length > 0) {
                logger.info('Calling MESSAGES_UPSERT webhook', { count: processed.length, type });
                callWebhook(sessionId, 'MESSAGES_UPSERT', { messages: processed, type });
            }
        }
    });

    sock.ev.on('messages.delete', async (data) => callWebhook(sessionId, 'MESSAGES_DELETE', data));

    sock.ev.on('messages.update', async (updates) => {
        logger.info('MESSAGES_UPDATE received', { length: updates.length });
        for (const { key, update } of updates) {
            let status = update?.status;
            if (typeof status === 'number') {
                status = WAMessageStatus[status] ?? status;
            }
            const msg = await getMessage(key);
            callWebhook(sessionId, 'MESSAGES_UPDATE', [{ key, update: { ...update, status }, message: msg || null }]);
        }
    });

    sock.ev.on('messages.reaction', async (reactions) => {
        logger.info('messages.reaction', reactions);
        for (const { key, messageTimestamp, pushName, broadcast, update } of reactions) {
            if (update?.pollUpdates) {
                const storedMsg = await getMessage(key);
                if (storedMsg) {
                    const aggregated = await getAggregateVotesInPollMessage({
                        message     : storedMsg,
                        pollUpdates : update.pollUpdates,
                    });
                    update.pollUpdates[0].vote = aggregated;
                    callWebhook(sessionId, 'MESSAGES_REACTION', [{ key, messageTimestamp, pushName, broadcast, update }]);
                    return;
                }
            }
        }
        callWebhook(sessionId, 'MESSAGES_REACTION', reactions);
    });

    sock.ev.on('message-receipt.update', async (data) => callWebhook(sessionId, 'MESSAGES_RECEIPT_UPDATE', data));
    sock.ev.on('messages.media-update',  async (data) => callWebhook(sessionId, 'MESSAGES_MEDIA_UPDATE', data));

    sock.ev.on('messaging-history.set', async ({ chats, contacts, messages, isLatest }) => {
        logger.info(
            '[History Sync] Received history sync - Chats: ' + chats.length +
            ', Contacts: ' + contacts.length +
            ', Messages: ' + messages.length +
            ', isLatest: ' + isLatest
        );

        // Store any LID <-> Phone Number pairs in Signal's lidMapping store
        try {
            const lidPairs = [];
            for (const c of chats) {
                const lid = c.lidJid || (c.id?.endsWith('@lid') ? c.id : null);
                const pn  = c.pnJid  || (c.id?.endsWith('@s.whatsapp.net') ? c.id : null);
                if (lid && pn && lid.includes('@lid') && pn.includes('@s.whatsapp.net')) {
                    lidPairs.push({ lid, pn: formatPhone(pn) });
                }
            }
            for (const ct of contacts) {
                const lid = ct.lid || (ct.id?.endsWith('@lid') ? ct.id : null);
                const pn  = ct.phoneNumber || (ct.id?.endsWith('@s.whatsapp.net') ? ct.id : null);
                if (lid && pn && lid.includes('@lid') && pn.includes('@s.whatsapp.net')) {
                    lidPairs.push({ lid, pn: formatPhone(pn) });
                }
            }
            if (lidPairs.length > 0 && sock.signalRepository?.lidMapping?.storeLIDPNMappings) {
                await sock.signalRepository.lidMapping.storeLIDPNMappings(lidPairs);
            }
        } catch (err) {
            logger.warn('Failed storing history LID pairs:', err?.message || err);
        }

        if (chats.length > 0)    sock.ev.emit('chats.set',    { chats, isLatest });
        if (contacts.length > 0) sock.ev.emit('contacts.set', { contacts });
        if (messages.length > 0) sock.ev.emit('messages.set', { messages, isLatest });

        // Send concise metadata payload to webhook (Laravel decides via device auto_sync_enabled whether to import)
        const resolvedChats = [];
        for (const ch of chats.slice(0, 100)) {
            const rawId = ch.id || '';
            if (!rawId || rawId === 'status@broadcast' || rawId === '0@s.whatsapp.net' || rawId.includes('@newsletter')) continue;
            const pn = ch.pnJid ? formatPhone(ch.pnJid) : (rawId.includes('@s.whatsapp.net') ? formatPhone(rawId) : null);
            resolvedChats.push({
                id: pn || rawId,
                pnJid: pn,
                lidJid: ch.lidJid || (rawId.includes('@lid') ? rawId : null),
                name: ch.name || null,
                unreadCount: Number(ch.unreadCount || 0),
                conversationTimestamp: ch.conversationTimestamp ? Number(ch.conversationTimestamp) : 0,
            });
        }
        callWebhook(sessionId, 'MESSAGING_HISTORY_SET', {
            chats: resolvedChats,
            isLatest,
            totalChats: chats.length,
            totalMessages: messages.length,
        });
    });

    sock.ev.on('connection.update', async ({ connection, lastDisconnect, qr }) => {
        if (sessionGenerations.get(sessionId) !== myGen) {
            return;
        }

        const statusCode = lastDisconnect?.error?.output?.statusCode;
        const isRegistered = Boolean(authState.creds?.registered || authState.creds?.me?.id);

        if (connection === 'open') {
            retries.delete(sessionId);
            setupResult.resetQr();
            const webhookPayload = { connection, lastDisconnect };
            if (sock.user) {
                webhookPayload.user = sock.user;
            }
            callWebhook(sessionId, 'CONNECTION_UPDATE', webhookPayload);

            if (STORE_TYPE === 'database' && typeof sock.resyncAppState === 'function') {
                setTimeout(async () => {
                    if (sessionGenerations.get(sessionId) !== myGen) return;
                    try {
                        const namedCnt = await prisma.contact.count({
                            where: { sessionId, OR: [{ name: { not: null } }, { notify: { not: null } }, { phoneNumber: { not: null } }] },
                        });
                        if (namedCnt === 0) {
                            await sock.resyncAppState(['critical_unblock_low', 'regular_high', 'regular_low'], false);
                        }
                    } catch {}
                }, 1500);
            }
            return;
        }

        if (connection === 'close') {
            logger.error('Connection closed:', { sessionId, statusCode, isRegistered, error: lastDisconnect?.error });
            if (statusCode === 405) {
                cachedWaVersionAt = 0;
            }

            const isLoggedOut = statusCode === DisconnectReason.loggedOut;
            if (isLoggedOut) {
                callWebhook(sessionId, 'CONNECTION_UPDATE', {
                    connection: 'close',
                    lastDisconnect,
                    willReconnect: false,
                    loggedOut: true,
                });
                if (res && !res.headersSent) sendResponse(res, 500, false, 'Unable to create session.');
                return deleteSession(sessionId, myGen);
            }

            if (sessions.get(sessionId) !== sock) {
                return;
            }

            const willReconnect = shouldReconnect(sessionId, isRegistered);
            callWebhook(sessionId, 'CONNECTION_UPDATE', {
                connection: 'close',
                lastDisconnect,
                willReconnect,
                loggedOut: false,
            });

            if (!willReconnect) {
                if (res && !res.headersSent) sendResponse(res, 500, false, 'Unable to create session.');
                closeSocketQuietly(sock);
                if (sessions.get(sessionId) === sock) {
                    sessions.delete(sessionId);
                }
                if (!isRegistered) {
                    await deleteSession(sessionId, myGen);
                }
                return;
            }

            const delayMs = getReconnectDelayMs(sessionId, statusCode);
            clearReconnectTimer(sessionId);
            const timer = setTimeout(() => {
                reconnectTimers.delete(sessionId);
                if (sessionGenerations.get(sessionId) !== myGen) return;
                createSession(sessionId, null, {
                    ...options,
                    allowQr: isRegistered ? false : Boolean(options.allowQr),
                });
            }, delayMs);
            reconnectTimers.set(sessionId, timer);
            return;
        }

        if (connection) {
            callWebhook(sessionId, 'CONNECTION_UPDATE', { connection, lastDisconnect });
        }

        if (qr && !options.usePairingCode) {
            const count = setupResult.incQr();
            const canIssueQr = Boolean(options.allowQr) || (res && !res.headersSent);
            if (canIssueQr && count <= MAX_QR_ATTEMPTS) {
                try {
                    const qrImage = await toDataURL(qr);
                    if (sessionGenerations.get(sessionId) !== myGen) return;
                    callWebhook(sessionId, 'QRCODE_UPDATED', { connection, lastDisconnect, qr: qrImage });
                    if (res && !res.headersSent) {
                        sendResponse(res, 200, true, 'QR code received, please scan the QR code.', { qrcode: qrImage });
                    }
                    return;
                } catch (qrErr) {
                    logger.error('Unable to create QR code:', qrErr);
                    if (res && !res.headersSent) {
                        sendResponse(res, 500, false, 'Unable to create QR code.');
                    }
                }
            }

            // Never call sock.logout() on QR timeout — close cleanly so any active/other socket isn't kicked out
            closeSocketQuietly(sock);
            if (sessions.get(sessionId) === sock) {
                sessions.delete(sessionId);
            }
            callWebhook(sessionId, 'CONNECTION_UPDATE', {
                connection: 'close',
                willReconnect: false,
                loggedOut: false,
            });
            if (!isRegistered) {
                await deleteSession(sessionId, myGen);
            }
        }
    });

    sock.ev.on('groups.upsert', async (data) => {
        if (STORE_TYPE === 'database' && Array.isArray(data)) {
            for (const g of data) {
                if (g?.id && g?.subject) {
                    prisma.chat.updateMany({ where: { sessionId, id: g.id }, data: { name: g.subject } }).catch(() => {});
                }
            }
        }
        callWebhook(sessionId, 'GROUPS_UPSERT', data);
    });
    sock.ev.on('groups.update', async (data) => {
        if (STORE_TYPE === 'database' && Array.isArray(data)) {
            for (const g of data) {
                if (g?.id && g?.subject) {
                    prisma.chat.updateMany({ where: { sessionId, id: g.id }, data: { name: g.subject } }).catch(() => {});
                }
            }
        }
        callWebhook(sessionId, 'GROUPS_UPDATE', data);
    });
    sock.ev.on('group-participants.update', async (data) => callWebhook(sessionId, 'GROUP_PARTICIPANTS_UPDATE', data));

    sock.ev.on('blocklist.set',    async (data) => callWebhook(sessionId, 'BLOCKLIST_SET', data));
    sock.ev.on('blocklist.update', async (data) => callWebhook(sessionId, 'BLOCKLIST_UPDATE', data));

    const persistContactMappings = async (rawList) => {
        const contacts = Array.isArray(rawList) ? rawList : (rawList?.contacts || []);
        if (!Array.isArray(contacts) || contacts.length === 0) return;

        const pairs = [];
        for (const c of contacts) {
            const lid = c.lid || (c.id?.endsWith('@lid') ? c.id : null);
            const pn  = c.phoneNumber || (c.id?.endsWith('@s.whatsapp.net') ? c.id : null);
            if (lid && pn && lid.includes('@lid') && pn.includes('@s.whatsapp.net')) {
                pairs.push({ lid, pn: formatPhone(pn) });
            }
            if (STORE_TYPE === 'database') {
                const displayName = c.name || c.notify || c.verifiedName || null;
                const matchIds = [c.id, lid, pn ? formatPhone(pn) : null].filter(Boolean);
                if (matchIds.length > 0 && (displayName || pn)) {
                    const data = {};
                    if (displayName) data.name = displayName;
                    if (pn) data.pnJid = formatPhone(pn);
                    if (lid) data.lidJid = lid;
                    prisma.chat.updateMany({
                        where: { sessionId, OR: [{ id: { in: matchIds } }, { lidJid: { in: matchIds } }] },
                        data,
                    }).catch(() => {});
                }
            }
        }

        if (pairs.length > 0 && sock.signalRepository?.lidMapping?.storeLIDPNMappings) {
            try {
                await sock.signalRepository.lidMapping.storeLIDPNMappings(pairs);
            } catch {}
        }
    };

    sock.ev.on('contacts.set', async (data) => {
        const list = Array.isArray(data) ? data : (data?.contacts || []);
        await persistContactMappings(list);
        callWebhook(sessionId, 'CONTACTS_SET', data);
    });
    sock.ev.on('contacts.upsert', async (data) => {
        await persistContactMappings(data);
        callWebhook(sessionId, 'CONTACTS_UPSERT', data);
    });
    sock.ev.on('contacts.update', async (data) => {
        await persistContactMappings(data);
        callWebhook(sessionId, 'CONTACTS_UPDATE', data);
    });

    sock.ev.on('presence.update', async (data) => callWebhook(sessionId, 'PRESENCE_UPDATE', data));

    // Pairing code flow (run after listeners are bound)
    if (options.usePairingCode && !sock.authState.creds.account?.registered && !sock.authState.creds.registered) {
        try {
            await sock.waitForConnectionUpdate((update) => Boolean(update.qr));
            if (sessionGenerations.get(sessionId) !== myGen) return;
            const code = await sock.requestPairingCode(options.phoneNumber);
            if (res && !res.headersSent && code !== undefined) {
                sendResponse(res, 200, true, 'Verify on your phone and enter the provided code.', { code });
            } else if (res && !res.headersSent) {
                sendResponse(res, 500, false, 'Unable to generate pairing code.');
            }
        } catch (pairErr) {
            logger.error('Pairing code error:', pairErr);
            if (res && !res.headersSent) {
                sendResponse(res, 500, false, 'Unable to create session.');
            }
        }
    }
};

// ─────────────────────────────────────────────────────────────
// Session accessors
// ─────────────────────────────────────────────────────────────
export const getSession      = (sessionId) => sessions.get(sessionId) ?? null;
export const getListSessions = ()           => [...sessions.keys()];

export const getLiveSessionState = (sessionId) => {
    const states  = ['connecting', 'connected', 'disconnecting', 'disconnected'];
    const session = getSession(sessionId);
    if (!session) return 'disconnected';
    let state = states[session.ws?.socket?.readyState] ?? 'disconnected';
    if (state === 'connected') {
        state = typeof session.user !== 'undefined' ? 'authenticated' : 'connecting';
    }
    return state;
};

export const reviveSession = async (sessionId) => {
    const existing = getSession(sessionId);
    const state    = existing ? getLiveSessionState(sessionId) : 'disconnected';
    if (existing && (state === 'authenticated' || state === 'connecting')) {
        return {
            exists: true,
            revived: false,
            hasCredentials: true,
            status: state,
        };
    }

    const registered = await hasRegisteredCreds(sessionId);
    if (!registered) {
        return {
            exists: Boolean(existing),
            revived: false,
            hasCredentials: false,
            status: state,
        };
    }

    if (sessionLocks.has(sessionId)) {
        return {
            exists: Boolean(existing),
            revived: false,
            hasCredentials: true,
            status: 'connecting',
        };
    }

    clearReconnectTimer(sessionId);
    retries.delete(sessionId);
    staleSocketChecks.delete(sessionId);
    createSession(sessionId, null, { usePairingCode: false, phoneNumber: '', allowQr: false });
    return {
        exists: Boolean(existing),
        revived: true,
        hasCredentials: true,
        status: 'connecting',
    };
};

export const deleteSession = async (sessionId, expectedGen = null) => {
    if (expectedGen !== null && sessionGenerations.get(sessionId) !== expectedGen) {
        return;
    }

    nextGeneration(sessionId);
    clearReconnectTimer(sessionId);

    const existingSock = sessions.get(sessionId);
    if (existingSock) {
        closeSocketQuietly(existingSock);
        sessions.delete(sessionId);
    }

    const sessionPrefix = 'md_' + sessionId;
    const storeFile     = sessionId + '.json';
    const rmOpts        = { force: true, recursive: true };

    if (STORE_TYPE === 'file') {
        rmSync(sessionsDir(sessionPrefix), rmOpts);
        rmSync(sessionsDir(storeFile),     rmOpts);
    } else {
        try {
            await prisma.session.deleteMany({ where: { sessionId } });
            await prisma.chat.deleteMany({ where: { sessionId } });
            await prisma.contact.deleteMany({ where: { sessionId } });
            await prisma.message.deleteMany({ where: { sessionId } });
        } catch (err) {
            logger.error('Error deleting session from DB:', err);
        }
    }
    retries.delete(sessionId);
};

// ─────────────────────────────────────────────────────────────
// LID & Chat Sync Helpers
// ─────────────────────────────────────────────────────────────
export const resolveLidToPnJid = async (sock, sessionId, rawJid) => {
    if (!rawJid || !rawJid.includes('@lid')) return null;

    try {
        const pn = await sock?.signalRepository?.lidMapping?.getPNForLID(rawJid);
        if (pn && pn.includes('@s.whatsapp.net')) {
            return formatPhone(pn);
        }
    } catch {}

    if (STORE_TYPE === 'database') {
        try {
            const chat = await prisma.chat.findFirst({
                where: { sessionId, OR: [{ id: rawJid }, { lidJid: rawJid }], pnJid: { not: null } },
                select: { pnJid: true },
            });
            if (chat?.pnJid?.includes('@s.whatsapp.net')) {
                return formatPhone(chat.pnJid);
            }

            const contact = await prisma.contact.findFirst({
                where: {
                    sessionId,
                    OR: [
                        { lid: rawJid, id: { endsWith: '@s.whatsapp.net' } },
                        { lid: rawJid, phoneNumber: { not: null } },
                        { id: rawJid, phoneNumber: { not: null } },
                    ],
                },
                select: { id: true, phoneNumber: true },
            });
            if (contact?.phoneNumber) {
                return formatPhone(contact.phoneNumber);
            }
            if (contact?.id?.endsWith('@s.whatsapp.net')) {
                return formatPhone(contact.id);
            }

            const msg = await prisma.message.findFirst({
                where: { sessionId, chatId: rawJid, remoteJid: { endsWith: '@s.whatsapp.net' } },
                select: { remoteJid: true },
            });
            if (msg?.remoteJid) {
                return formatPhone(msg.remoteJid);
            }
        } catch {}
    }

    return null;
};

// ─────────────────────────────────────────────────────────────
// Chat list
// ─────────────────────────────────────────────────────────────
export const getChatList = async (sessionId, isGroup = false, limit = 20, cursor = null) => {
    const suffix = isGroup ? '@g.us' : '@s.whatsapp.net';

    if (STORE_TYPE === 'file') {
        let chats = [...getSession(sessionId).store.chats.values()];
        chats     = chats.filter((c) => c.id.endsWith(suffix));
        const offset   = cursor ? parseInt(cursor) : 0;
        const page     = chats.slice(offset, offset + limit);
        const hasMore  = offset + limit < chats.length;
        return { chats: page, nextCursor: hasMore ? (offset + limit).toString() : null, hasMore };
    }

    const storeObj = getSession(sessionId).store;
    const chatStore = storeObj.chats || storeObj.chat;
    const result = await chatStore.getAll(limit, cursor, suffix);
    const chatArray = result.chats || result.chat || [];
    const mapped = chatArray.map((c) => ({
        ...c,
        conversationTimestamp     : c.conversationTimestamp     ? Number(c.conversationTimestamp)     : null,
        ephemeralSettingTimestamp : c.ephemeralSettingTimestamp ? Number(c.ephemeralSettingTimestamp) : null,
        lastMsgTimestamp          : c.lastMsgTimestamp          ? Number(c.lastMsgTimestamp)          : null,
        muteEndTime               : c.muteEndTime               ? Number(c.muteEndTime)               : null,
        lastUpdated               : c.lastUpdated               ? Number(c.lastUpdated)               : null,
    }));
    return { chats: mapped, nextCursor: result.nextCursor, hasMore: result.hasMore };
};

export const syncParticipatingGroups = async (sock, sessionId) => {
    if (!sock || typeof sock.groupFetchAllParticipating !== 'function') return { groups: 0, mapped: 0 };
    let mappedCount = 0;
    let groupCount = 0;
    try {
        const groupsObj = await withTimeout(sock.groupFetchAllParticipating(), 5000);
        if (!groupsObj || typeof groupsObj !== 'object') return { groups: 0, mapped: 0 };

        const allPairs = [];
        for (const g of Object.values(groupsObj)) {
            if (!g?.id) continue;
            groupCount++;

            if (STORE_TYPE === 'database') {
                try {
                    const existing = await prisma.chat.findUnique({ where: { sessionId_id: { sessionId, id: g.id } } });
                    if (existing) {
                        if (g.subject && existing.name !== g.subject) {
                            await prisma.chat.update({
                                where: { pkId: existing.pkId },
                                data: { name: g.subject },
                            });
                        }
                    } else {
                        await prisma.chat.create({
                            data: {
                                sessionId,
                                id: g.id,
                                name: g.subject || 'WhatsApp Group',
                                conversationTimestamp: g.creation ? Number(g.creation) : Math.floor(Date.now() / 1000),
                                lastUpdated: BigInt(Date.now()),
                            },
                        });
                    }
                } catch {}
            }

            if (Array.isArray(g.participants)) {
                for (const p of g.participants) {
                    const lid = p.lid || (p.id?.endsWith('@lid') ? p.id : null);
                    const pn  = p.phoneNumber || (p.id?.endsWith('@s.whatsapp.net') ? p.id : null);
                    if (lid && pn && lid.includes('@lid') && pn.includes('@s.whatsapp.net')) {
                        allPairs.push({ lid, pn: formatPhone(pn) });
                    }
                }
            }
        }

        if (allPairs.length > 0) {
            mappedCount = allPairs.length;
            await sock.signalRepository?.lidMapping?.storeLIDPNMappings?.(allPairs).catch(() => {});
            if (STORE_TYPE === 'database') {
                for (const { lid, pn } of allPairs) {
                    await prisma.chat.updateMany({
                        where: { sessionId, OR: [{ id: lid }, { lidJid: lid }] },
                        data: { pnJid: pn, lidJid: lid },
                    }).catch(() => {});
                }
            }
        }
    } catch {}
    return { groups: groupCount, mapped: mappedCount };
};

export const syncChatsWithMessages = async (sessionId, chatsLimit = 10, messagesLimit = 10, excludeJids = []) => {
    const sock = getSession(sessionId);
    if (!sock) throw new Error('Session not connected.');

    const myPhone = sock.user?.id ? sock.user.id.split(':')[0].split('@')[0] : null;
    const myLid   = sock.user?.lid ? sock.user.lid.split(':')[0].split('@')[0] : null;

    const excludeSet = new Set();
    if (Array.isArray(excludeJids)) {
        for (const jid of excludeJids) {
            if (!jid || typeof jid !== 'string') continue;
            excludeSet.add(jid);
            if (jid.endsWith('@s.whatsapp.net')) {
                excludeSet.add(formatPhone(jid));
            }
        }
    }

    if (STORE_TYPE === 'database') {
        try {
            const populatedCount = await prisma.contact.count({
                where: {
                    sessionId,
                    OR: [
                        { name: { not: null } },
                        { notify: { not: null } },
                        { phoneNumber: { not: null } },
                    ],
                },
            });
            if (populatedCount === 0 && typeof sock.resyncAppState === 'function') {
                logger.info('No named contacts yet for session; running resyncAppState(critical_unblock_low)...', { sessionId });
                await sock.resyncAppState(['critical_unblock_low', 'regular_high', 'regular_low'], false);
                await new Promise((r) => setTimeout(r, 800));
            }
        } catch (resyncErr) {
            logger.warn('resyncAppState contacts warning:', resyncErr?.message || resyncErr);
        }
    }

    await syncParticipatingGroups(sock, sessionId);

    const rawChats = STORE_TYPE === 'database'
        ? await prisma.chat.findMany({
            where: {
                sessionId,
                NOT: [
                    { id: 'status@broadcast' },
                    { id: '0@s.whatsapp.net' },
                    { id: { endsWith: '@newsletter' } },
                    { id: { endsWith: '@broadcast' } },
                ],
            },
            orderBy: [
                { conversationTimestamp: 'desc' },
                { lastMsgTimestamp: 'desc' },
                { lastUpdated: 'desc' },
            ],
            take: 500,
        })
        : [...(sock.store?.chats?.values?.() || [])];

    const contactsMap = new Map();
    const lidToPn     = new Map();
    const pnToLids    = new Map();

    const addMapping = (lid, pn) => {
        if (!lid || !pn || !lid.includes('@lid') || !pn.includes('@s.whatsapp.net')) return;
        const normPn = formatPhone(pn);
        if (!lidToPn.has(lid)) lidToPn.set(lid, normPn);
        if (!pnToLids.has(normPn)) pnToLids.set(normPn, new Set());
        pnToLids.get(normPn).add(lid);
    };

    if (STORE_TYPE === 'database') {
        const contacts = await prisma.contact.findMany({ where: { sessionId } });
        logger.info('Sync contacts loaded:', {
            total: contacts.length,
            withName: contacts.filter((c) => c.name || c.notify || c.verifiedName).length,
            withPn: contacts.filter((c) => c.phoneNumber || c.id?.endsWith('@s.whatsapp.net')).length,
        });
        for (const ct of contacts) {
            contactsMap.set(ct.id, ct);
            const pn = ct.phoneNumber || (ct.id?.endsWith('@s.whatsapp.net') ? ct.id : null);
            const lid = ct.lid || (ct.id?.endsWith('@lid') ? ct.id : null);
            if (pn) contactsMap.set(formatPhone(pn), ct);
            if (lid) contactsMap.set(lid, ct);
            if (lid && pn) addMapping(lid, pn);
        }
    }

    for (const ch of rawChats) {
        const lid = ch.lidJid || (ch.id?.endsWith('@lid') ? ch.id : null);
        const pn  = ch.pnJid || (ch.id?.endsWith('@s.whatsapp.net') ? ch.id : null);
        if (lid && pn) addMapping(lid, pn);
    }

    const deduped = new Map();

    for (const ch of rawChats) {
        let canonicalJid = ch.id;
        let lidJid = ch.lidJid || null;

        if (canonicalJid.endsWith('@lid')) {
            lidJid = canonicalJid;
            const resolved = ch.pnJid
                ? formatPhone(ch.pnJid)
                : (lidToPn.get(canonicalJid) || await resolveLidToPnJid(sock, sessionId, canonicalJid));
            if (resolved) {
                canonicalJid = resolved;
                addMapping(lidJid, canonicalJid);
            }
        } else if (canonicalJid.endsWith('@s.whatsapp.net')) {
            canonicalJid = formatPhone(canonicalJid);
            if (!lidJid) {
                const knownLids = pnToLids.get(canonicalJid);
                if (knownLids && knownLids.size > 0) {
                    lidJid = [...knownLids][0];
                } else {
                    try {
                        const mappedLid = await sock?.signalRepository?.lidMapping?.getLIDForPN?.(canonicalJid);
                        if (mappedLid) {
                            lidJid = mappedLid;
                            addMapping(mappedLid, canonicalJid);
                        }
                    } catch {}
                }
            }
        }

        const bareId = canonicalJid.split('@')[0];
        if (!bareId || bareId === '0') continue;
        if (myPhone && bareId === myPhone) continue;
        if (myLid && bareId === myLid) continue;

        const isGroup = canonicalJid.endsWith('@g.us');
        const siblingLids = (!isGroup && pnToLids.has(canonicalJid)) ? [...pnToLids.get(canonicalJid)] : [];
        const allRawJids = [...new Set([ch.id, lidJid, canonicalJid, ...siblingLids].filter(Boolean))];

        if (excludeSet.size > 0 && allRawJids.some((rj) => excludeSet.has(rj))) {
            continue;
        }

        let contact = contactsMap.get(canonicalJid) || (lidJid ? contactsMap.get(lidJid) : null);
        if (!contact) {
            for (const sLid of siblingLids) {
                if (contactsMap.has(sLid)) {
                    contact = contactsMap.get(sLid);
                    break;
                }
            }
        }

        let displayName = contact?.name || contact?.notify || contact?.verifiedName || ch.name || null;
        if (isGroup && !displayName) {
            try {
                const meta = await sock.groupMetadata(canonicalJid);
                displayName = meta?.subject || null;
            } catch {}
        }

        // For unresolved @lid chats, keep only active threads that have at least one real non-protocol message
        if (canonicalJid.endsWith('@lid') && !displayName && STORE_TYPE === 'database') {
            const orJids = allRawJids.flatMap((rj) => [{ remoteJid: rj }, { chatId: rj }]);
            const candidates = await prisma.message.findMany({
                where: {
                    sessionId,
                    OR: orJids,
                    messageType: { notIn: ['protocolMessage', 'senderKeyDistributionMessage', 'messageContextInfo'] },
                },
                orderBy: { messageTimestamp: 'desc' },
                take: 15,
                select: { id: true, pushName: true, message: true },
            });
            const realMsg = candidates.find((m) => {
                if (!m.message || m.message === 'null' || m.message === '"null"') return false;
                try {
                    const parsed = typeof m.message === 'string' ? JSON.parse(m.message) : m.message;
                    return parsed && typeof parsed === 'object' && Object.keys(parsed).length > 0 && !parsed.protocolMessage && !parsed.senderKeyDistributionMessage;
                } catch {
                    return false;
                }
            });
            if (!realMsg) {
                continue;
            }
            const named = candidates.find((m) => m.pushName);
            if (named?.pushName) {
                displayName = named.pushName;
            }
        }

        if (!deduped.has(canonicalJid)) {
            if (deduped.size >= chatsLimit) break;
            deduped.set(canonicalJid, {
                jid: canonicalJid,
                lidJid,
                isGroup,
                name: displayName,
                unreadCount: Number(ch.unreadCount || 0),
                timestamp: Number(ch.conversationTimestamp || ch.lastMsgTimestamp || 0),
                rawJids: allRawJids,
            });
        } else {
            const existing = deduped.get(canonicalJid);
            for (const rj of allRawJids) {
                if (!existing.rawJids.includes(rj)) existing.rawJids.push(rj);
            }
            if (!existing.lidJid && lidJid) existing.lidJid = lidJid;
            if (!existing.name && displayName) existing.name = displayName;
            const candidateTs = Number(ch.conversationTimestamp || ch.lastMsgTimestamp || 0);
            if (candidateTs > existing.timestamp) existing.timestamp = candidateTs;
        }
    }

    const items = [...deduped.values()];
    const synced = await Promise.all(
        items.map(async (item) => {
            let messages = [];
            if (messagesLimit > 0 && sock.store?.loadMessages) {
                try {
                    messages = await sock.store.loadMessages(item.rawJids, messagesLimit, null);
                    messages.sort((a, b) => (Number(a.messageTimestamp) || 0) - (Number(b.messageTimestamp) || 0));
                    if (messages.length > 0 && !item.name) {
                        const lastWithPush = [...messages].reverse().find((m) => !m.key?.fromMe && m.pushName);
                        if (lastWithPush?.pushName) item.name = lastWithPush.pushName;
                    }
                } catch {}
            }

            const [avatar, biz] = await Promise.all([
                withTimeout(sock.profilePictureUrl(item.jid, 'image').catch(() => null), 2000),
                (!item.name && item.jid.endsWith('@lid') && typeof sock.getBusinessProfile === 'function')
                    ? withTimeout(sock.getBusinessProfile(item.jid).catch(() => null), 2000)
                    : Promise.resolve(null),
            ]);

            if (biz?.wid?.includes('@s.whatsapp.net') && item.jid.endsWith('@lid')) {
                const oldLid = item.jid;
                item.lidJid = oldLid;
                item.jid = formatPhone(biz.wid);
                await sock.signalRepository?.lidMapping?.storeLIDPNMappings?.([{ lid: oldLid, pn: item.jid }]).catch(() => {});
            }

            return {
                jid: item.jid,
                lidJid: item.lidJid || (item.jid.endsWith('@lid') ? item.jid : null),
                phoneNumber: item.isGroup ? item.jid.replace(/@g\.us$/, '') : (item.jid.endsWith('@lid') ? '' : item.jid.split('@')[0]),
                name: item.name,
                isGroup: item.isGroup,
                unreadCount: item.unreadCount,
                timestamp: item.timestamp,
                avatar: avatar || null,
                messages,
            };
        })
    );

    return synced;
};

// ─────────────────────────────────────────────────────────────
// Messaging helpers
// ─────────────────────────────────────────────────────────────
export const isExists = async (sock, jid, isGroup = false) => {
    try {
        if (isGroup) {
            const meta = await sock.groupMetadata(jid);
            return Boolean(meta.id);
        }
        // onWhatsApp may return an empty array for numbers that exist but
        // aren't in the local contact cache — treat that as "exists" to
        // avoid blocking valid sends.
        const results = await sock.onWhatsApp(jid);
        if (!results || results.length === 0) return true;
        return results[0]?.exists ?? true;
    } catch {
        // On any network/protocol error, let the send attempt proceed.
        return true;
    }
};

export const sendMessage = async (sock, jid, content, options = {}, delayMs = 1000) => {
    try {
        await delay(parseInt(delayMs));
        return await sock.sendMessage(jid, content, options);
    } catch (err) {
        logger.error('sendMessage error:', err?.message ?? err);
        return null;
    }
};

export const updateProfileStatus = async (sock, status) => {
    try   { return await sock.updateProfileStatus(status); }
    catch { return Promise.reject(null); }
};

export const updateProfileName = async (sock, name) => {
    try   { return await sock.updateProfileName(name); }
    catch { return Promise.reject(null); }
};

export const getProfilePicture = async (sock, jid, type = 'image') => {
    try {
        return await sock.profilePictureUrl(jid, type);
    } catch {
        if (type !== 'preview') {
            try {
                return await sock.profilePictureUrl(jid, 'preview');
            } catch {}
        }
        return Promise.reject(null);
    }
};

export const blockAndUnblockUser = async (sock, jid, action) => {
    try   { return await sock.updateBlockStatus(jid, action); }
    catch { return Promise.reject(null); }
};

// ─────────────────────────────────────────────────────────────
// JID formatters
// ─────────────────────────────────────────────────────────────
export const formatPhone = (phone) => {
    if (phone.includes('@lid')) return phone;
    if (phone.includes('@g.us')) return phone;
    let cleaned = phone.split('@')[0].split(':')[0].replace(/\D/g, '');
    return cleaned + '@s.whatsapp.net';
};

export const formatGroup = (groupId) => {
    if (groupId.includes('@g.us')) return groupId;
    let cleaned = groupId.replace(/[^\d-]/g, '');
    return cleaned + '@g.us';
};

// ─────────────────────────────────────────────────────────────
// Cleanup
// ─────────────────────────────────────────────────────────────
export const cleanup = () => {
    logger.info('Running cleanup before exit.');
    sessions.forEach((sock, sessionId) => {
        if (STORE_TYPE === 'file') {
            sock.store.writeToFile(sessionsDir(sessionId + '.json'));
        }
    });
};

// ─────────────────────────────────────────────────────────────
// Group helpers
// ─────────────────────────────────────────────────────────────
export const getGroupsWithParticipants = async (sock) => sock.groupFetchAllParticipating();

export const participantsUpdate = async (sock, groupId, participants, action) =>
    sock.groupParticipantsUpdate(groupId, participants, action);

export const updateSubject     = async (sock, groupId, subject) => sock.groupUpdateSubject(groupId, subject);
export const updateDescription = async (sock, groupId, desc)    => sock.groupUpdateDescription(groupId, desc);
export const settingUpdate     = async (sock, groupId, setting)  => sock.groupSettingUpdate(groupId, setting);
export const leave             = async (sock, groupId)           => sock.groupLeave(groupId);
export const inviteCode        = async (sock, groupId)           => sock.groupInviteCode(groupId);
export const revokeInvite      = async (sock, groupId)           => sock.groupRevokeInvite(groupId);
export const metaData          = async (sock, payload)           => sock.groupMetadata(payload.groupId);
export const acceptInvite      = async (sock, payload)           => sock.groupAcceptInvite(payload.invite);

export const profilePicture = async (sock, jid, imageUrl) => {
    const localPath = await downloadImage(imageUrl);
    return sock.updateProfilePicture(jid, { url: localPath });
};

// ─────────────────────────────────────────────────────────────
// Message read helpers
// ─────────────────────────────────────────────────────────────
export const readMessage = async (sock, keys) => sock.readMessages(keys);

export const readConversation = async (sessionId, jid) => {
    try {
        const sock     = getSession(sessionId);
        const messages = await sock.store.loadMessages(jid, 100, null);
        const unread   = messages.filter((m) => !m.key.fromMe);
        if (unread.length > 0) {
            await sock.readMessages(unread.map((m) => m.key));
        }
        if (STORE_TYPE === 'database') {
            await prisma.chat.updateMany({
                where : { sessionId, id: jid },
                data  : { unreadCount: 0 },
            });
        }
        return { success: true, markedCount: unread.length };
    } catch (err) {
        logger.error('Error marking conversation as read:', err);
        throw err;
    }
};

// ─────────────────────────────────────────────────────────────
// Media helpers
// ─────────────────────────────────────────────────────────────
export const getStoreMessage = async (sock, msgId, jid) => {
    try {
        let found = null;
        if (jid) {
            try {
                const messages = await sock.store.loadMessages(jid, 100, null);
                found = messages.find((m) => m.key.id === msgId);
            } catch {}
        }
        if (!found && STORE_TYPE === 'database') {
            const dbMsg = await prisma.message.findFirst({
                where: { id: msgId }
            });
            if (dbMsg) {
                let parsedMessage = dbMsg.message;
                if (typeof parsedMessage === 'string') {
                    parsedMessage = JSON.parse(parsedMessage, BufferJSON.reviver);
                } else if (typeof parsedMessage === 'object' && parsedMessage !== null) {
                    parsedMessage = JSON.parse(JSON.stringify(parsedMessage), BufferJSON.reviver);
                }
                found = {
                    key: {
                        remoteJid: dbMsg.remoteJid,
                        id: dbMsg.id,
                        fromMe: dbMsg.fromMe,
                        participant: dbMsg.participant
                    },
                    message: parsedMessage,
                    messageTimestamp: Number(dbMsg.messageTimestamp),
                    pushName: dbMsg.pushName,
                    status: dbMsg.status
                };
            }
        }
        if (!found) throw new Error('Message not found: ' + msgId);
        return found;
    } catch (err) {
        logger.error(`getStoreMessage error for ${msgId}: ${err?.message || err}`);
        return Promise.reject(null);
    }
};

export const getMessageMedia = async (sock, msg) => {
    try {
        let root = msg.message;
        while (root) {
            if (root.ephemeralMessage?.message) root = root.ephemeralMessage.message;
            else if (root.viewOnceMessage?.message) root = root.viewOnceMessage.message;
            else if (root.viewOnceMessageV2?.message) root = root.viewOnceMessageV2.message;
            else if (root.documentWithCaptionMessage?.message) root = root.documentWithCaptionMessage.message;
            else break;
        }
        const msgType = Object.keys(root)[0];
        const msgData = root[msgType] || {};
        const buffer  = await downloadMediaMessage(msg, 'buffer', {}, { reuploadRequest: sock.updateMediaMessage });
        return {
            messageType : msgType,
            fileName    : msgData.fileName ?? '',
            caption     : msgData.caption  ?? '',
            size        : {
                fileLength : msgData.fileLength,
                height     : msgData.height ?? 0,
                width      : msgData.width  ?? 0,
            },
            mimetype : msgData.mimetype || 'application/octet-stream',
            base64   : buffer.toString('base64'),
        };
    } catch (err) {
        logger.error('getMessageMedia error:', err?.message || err);
        return Promise.reject(null);
    }
};

export const getMessageBuffer = async (sock, msg) => {
    try {
        let root = msg.message;
        while (root) {
            if (root.ephemeralMessage?.message) root = root.ephemeralMessage.message;
            else if (root.viewOnceMessage?.message) root = root.viewOnceMessage.message;
            else if (root.viewOnceMessageV2?.message) root = root.viewOnceMessageV2.message;
            else if (root.documentWithCaptionMessage?.message) root = root.documentWithCaptionMessage.message;
            else break;
        }
        const msgType = Object.keys(root)[0];
        const msgData = root[msgType] || {};
        const buffer  = await downloadMediaMessage(msg, 'buffer', {}, { reuploadRequest: sock.updateMediaMessage });
        return {
            buffer,
            fileName : msgData.fileName ?? 'file',
            mimetype : msgData.mimetype || 'application/octet-stream',
        };
    } catch (err) {
        logger.error('getMessageBuffer error:', err?.message || err);
        return Promise.reject(null);
    }
};

const convertToBase64 = (data) => {
    const bytes = new Uint8Array(data);
    return Buffer.from(bytes).toString('base64');
};

// ─────────────────────────────────────────────────────────────
// Init — restore sessions on startup & keep registered alive
// ─────────────────────────────────────────────────────────────
const ensureSessionHealthy = async (sessionId) => {
    if (sessionLocks.has(sessionId)) {
        return;
    }

    const sock = sessions.get(sessionId);
    if (!sock) {
        if (reconnectTimers.has(sessionId)) {
            return;
        }
        if (await hasRegisteredCreds(sessionId)) {
            staleSocketChecks.delete(sessionId);
            logger.info('Recovering registered session: ' + sessionId);
            createSession(sessionId, null, { usePairingCode: false, phoneNumber: '', allowQr: false });
        }
        return;
    }

    const readyState = sock.ws?.socket?.readyState;
    const isAuthed   = readyState === 1 && typeof sock.user !== 'undefined';
    if (isAuthed) {
        staleSocketChecks.delete(sessionId);
        return;
    }

    // If a reconnect timer is actively waiting on an already-connecting socket, let it run
    if (reconnectTimers.has(sessionId) && readyState === 0) {
        return;
    }

    if (await hasRegisteredCreds(sessionId)) {
        const misses = (staleSocketChecks.get(sessionId) ?? 0) + 1;
        staleSocketChecks.set(sessionId, misses);
        if (misses >= 2) {
            staleSocketChecks.delete(sessionId);
            clearReconnectTimer(sessionId);
            retries.delete(sessionId);
            logger.warn('Restarting stale WhatsApp session socket: ' + sessionId, { readyState });
            createSession(sessionId, null, { usePairingCode: false, phoneNumber: '', allowQr: false });
        }
    }
};

const recoverRegisteredSessions = async () => {
    try {
        if (STORE_TYPE === 'file') {
            readdir(sessionsDir(), async (err, files) => {
                if (err) return;
                for (const file of files) {
                    if (!file.startsWith('md_')) continue;
                    await ensureSessionHealthy(file.replace(/^md_/, ''));
                }
            });
        } else {
            const rows = await prisma.session.findMany({
                select   : { sessionId: true },
                distinct : ['sessionId'],
            });
            for (const { sessionId } of rows) {
                await ensureSessionHealthy(sessionId);
            }
        }
    } catch (err) {
        logger.warn('recoverRegisteredSessions warning:', err?.message || err);
    }
};

export const init = async () => {
    await recoverRegisteredSessions();
    if (!watchdogInterval) {
        watchdogInterval = setInterval(recoverRegisteredSessions, 60000);
    }
};
