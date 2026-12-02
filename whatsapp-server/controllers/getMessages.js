import { getSession, formatGroup, formatPhone } from '../whatsapp.js'
import prisma from '../utils/prisma.js'
import response from './../response.js'

const collectSiblingJids = async (session, sessionId, jidFormat, isGroupBool) => {
    const searchJids = new Set([jidFormat])
    if (isGroupBool) return [...searchJids]

    if (jidFormat.includes('@s.whatsapp.net')) {
        try {
            const lid = await session?.signalRepository?.lidMapping?.getLIDForPN(jidFormat)
            if (lid) searchJids.add(lid)
        } catch {}

        try {
            const contacts = await prisma.contact.findMany({
                where: { sessionId, OR: [{ id: jidFormat }, { phoneNumber: jidFormat }] },
                select: { lid: true }
            })
            for (const c of contacts) {
                if (c.lid) searchJids.add(c.lid)
            }

            const chats = await prisma.chat.findMany({
                where: { sessionId, OR: [{ id: jidFormat }, { pnJid: jidFormat }] },
                select: { id: true, lidJid: true }
            })
            for (const ch of chats) {
                if (ch.id) searchJids.add(ch.id)
                if (ch.lidJid) searchJids.add(ch.lidJid)
            }
        } catch {}
    }

    return [...searchJids]
}

const getMessages = async (req, res) => {
    const sessionId = res.locals.sessionId
    const session = getSession(sessionId)

    const { jid } = req.params
    const { limit = 25, cursorId = null, cursorFromMe = null, isGroup = false } = req.query

    const isGroupBool = isGroup === 'true' || String(jid).includes('@g.us')
    const jidFormat = isGroupBool ? formatGroup(jid) : formatPhone(jid)

    const cursor = {}
    if (cursorId) {
        cursor.before = {
            id: cursorId,
            fromMe: Boolean(cursorFromMe && cursorFromMe === 'true'),
        }
    }

    try {
        const useCursor = 'before' in cursor ? cursor : null
        const searchJids = useCursor
            ? [jidFormat]
            : await collectSiblingJids(session, sessionId, jidFormat, isGroupBool)

        const requestedLimit = parseInt(limit) || 25
        let messages = await session.store.loadMessages(
            useCursor ? jidFormat : (searchJids.length > 1 ? searchJids : jidFormat),
            requestedLimit,
            useCursor
        )

        // If local store has fewer messages than requested, request on-demand history from WhatsApp phone
        if (!useCursor && messages.length < requestedLimit && messages.length > 0 && typeof session?.fetchMessageHistory === 'function') {
            try {
                const sorted = [...messages].sort((a, b) => (Number(a.messageTimestamp) || 0) - (Number(b.messageTimestamp) || 0))
                const oldest = sorted[0]
                if (oldest?.key?.id && oldest?.messageTimestamp) {
                    const historyKey = {
                        remoteJid: oldest.key.chatId || oldest.key.remoteJid,
                        id: oldest.key.id,
                        fromMe: Boolean(oldest.key.fromMe),
                    }
                    await Promise.race([
                        session.fetchMessageHistory(requestedLimit, historyKey, Number(oldest.messageTimestamp) * 1000),
                        new Promise((r) => setTimeout(r, 2000)),
                    ])
                    await new Promise((r) => setTimeout(r, 1200))
                    messages = await session.store.loadMessages(
                        searchJids.length > 1 ? searchJids : jidFormat,
                        requestedLimit,
                        null
                    )
                }
            } catch {}
        }

        const hasMore = messages.length === requestedLimit
        const nextCursor = hasMore && messages.length > 0
            ? {
                id: messages[messages.length - 1].key.id,
                fromMe: messages[messages.length - 1].key.fromMe
            }
            : null

        response(res, 200, true, '', {
            messages,
            nextCursor,
            hasMore
        })
    } catch {
        response(res, 500, false, 'Failed to load messages.')
    }
}

export default getMessages
