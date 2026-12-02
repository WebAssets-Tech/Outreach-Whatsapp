import {
    updateProfileStatus,
    updateProfileName,
    getSession,
    getProfilePicture,
    formatPhone,
    formatGroup,
    profilePicture,
    blockAndUnblockUser,
    sendMessage,
} from './../whatsapp.js'
import response from './../response.js'
import logger from './../utils/logger.js'

import { compareAndFilter, fileExists, isUrlValid } from './../utils/functions.js'

const setProfileStatus = async (req, res) => {
    try {
        const session = getSession(res.locals.sessionId)
        await updateProfileStatus(session, req.body.status)
        response(res, 200, true, 'The status has been updated successfully')
    } catch {
        response(res, 500, false, 'Failed to update status')
    }
}

const setProfileName = async (req, res) => {
    try {
        const session = getSession(res.locals.sessionId)
        await updateProfileName(session, req.body.name)
        response(res, 200, true, 'The name has been updated successfully')
    } catch {
        response(res, 500, false, 'Failed to update name')
    }
}

const setProfilePicture = async (req, res) => {
    try {
        const session = getSession(res.locals.sessionId)
        const { url } = req.body
        session.user.phone = session.user.id.split(':')[0].split('@')[0]
        await profilePicture(session, session.user.phone + '@s.whatsapp.net', url)
        response(res, 200, true, 'Update profile picture successfully.')
    } catch {
        response(res, 500, false, 'Failed Update profile picture.')
    }
}

const getProfile = async (req, res) => {
    try {
        const session = getSession(res.locals.sessionId)

        session.user.phone = session.user.id.split(':')[0].split('@')[0]
        session.user.image = await session.profilePictureUrl(session.user.id, 'image')
        session.user.status = await session.fetchStatus(session.user.phone + '@s.whatsapp.net')

        response(res, 200, true, 'The information has been obtained successfully.', session.user)
    } catch {
        response(res, 500, false, 'Could not get the information')
    }
}

const getProfilePictureUser = async (req, res) => {
    try {
        const session = getSession(res.locals.sessionId)
        const rawJid  = String(req.params.jid || req.body.jid || '')
        const isGroup = req.body?.isGroup === true || req.body?.isGroup === 'true' || rawJid.includes('@g.us')
        const jid     = isGroup ? formatGroup(rawJid) : formatPhone(rawJid)

        const imagen  = await getProfilePicture(session, jid, 'image')

        response(res, 200, true, 'The image has been obtained successfully.', imagen)
    } catch (err) {
        if (err === null) {
            return response(res, 404, false, 'the user or group not have image')
        }

        response(res, 500, false, 'Could not get the information')
    }
}

const blockAndUnblockContact = async (req, res) => {
    try {
        const session = getSession(res.locals.sessionId)
        const { jid, isBlock } = req.body
        const jidFormat = formatPhone(jid)
        const blockFormat = isBlock === true ? 'block' : 'unblock'
        await blockAndUnblockUser(session, jidFormat, blockFormat)
        response(res, 200, true, 'The contact has been blocked or unblocked successfully')
    } catch {
        response(res, 500, false, 'Failed to block or unblock contact')
    }
}
const shareStory = async (req, res) => {
    const session = getSession(res.locals.sessionId);
    const {
        receiver,
        message,
        options = {
            backgroundColor: "#103529",
            font: 12
        }
    } = req.body;

    const statusJid = 'status@broadcast';
    const typesMessage = ['image', 'video', 'audio'];
    let finalReceivers = [];
    if (session?.user?.id) {
        finalReceivers.push(formatPhone(session.user.id));
    }

    if (!receiver || (typeof receiver === 'string' && receiver.length === 0)) {
        return response(res, 400, false, 'The receiver number does not exist.');
    }
    if (receiver === 'all_contacts') {
        const contacts = session.store.getContactList('saved')

        if (contacts.length === 0) {
            return response(res, 400, false, 'No contacts found.');
        }

        finalReceivers.push(...contacts);
    }

    if (typeof receiver === 'string') {
        if (receiver === session.user.id) {
            return response(res, 400, false, 'You cannot send a message to yourself.');
        }

        if (receiver !== 'all_contacts') {
            finalReceivers.push(formatPhone(receiver));
        }


    } else if (Array.isArray(receiver)) {
        if (receiver.length === 0) {
            return response(res, 400, false, 'The receiver list is empty.');
        }

        const invalidReceiver = receiver.find(r => typeof r !== 'string');
        if (invalidReceiver) {
            return response(res, 400, false, 'All receivers must be strings.');
        }

        finalReceivers.push(...receiver.map(r => formatPhone(r)));
    }

    const optionsBroadcast = {
        backgroundColor: options.backgroundColor || "#103529",
        font: options.font || 12,
        broadcast: true,
        statusJidList: finalReceivers,
    }

    const filterTypeMessage = compareAndFilter(Object.keys(message), typesMessage);

    try {
        if (filterTypeMessage.length > 0) {
            const mediaType = filterTypeMessage[0];
            const url = message[mediaType]?.url;

            if (!url || url.length === 0) {
                return response(res, 400, false, 'The URL is invalid or empty.');
            }

            if (!isUrlValid(url) && !fileExists(url)) {
                return response(res, 400, false, 'The file or URL does not exist.');
            }
        }

        await sendMessage(session, statusJid, message, optionsBroadcast, 0);

        return response(res, 200, true, 'The story status has been successfully sent.');
    } catch {
        return response(res, 500, false, 'Failed to send the story status.');
    }
};

const checkOnWhatsApp = async (req, res) => {
    try {
        const session = getSession(res.locals.sessionId)
        const rawBatch = req.body.phones ?? req.body.jids
        const isBatch = Array.isArray(rawBatch)
        const inputs = isBatch
            ? rawBatch
            : [req.body.phone ?? req.body.jid].filter((v) => v !== undefined && v !== null && String(v).trim() !== '')

        const cleanedPhones = [
            ...new Set(
                inputs
                    .map((item) => String(item).split('@')[0].split(':')[0].replace(/\D/g, ''))
                    .filter((digits) => digits.length >= 6 && digits.length <= 16),
            ),
        ].slice(0, 100)

        if (cleanedPhones.length === 0) {
            return response(res, 400, false, 'Please provide at least one valid phone number.')
        }

        const formattedJids = cleanedPhones.map((digits) => formatPhone(digits))
        const onWhatsApp = await session.onWhatsApp(...formattedJids)
        const returned = Array.isArray(onWhatsApp) ? onWhatsApp : []

        const lookup = new Map()
        for (const entry of returned) {
            if (!entry || !entry.jid) continue
            const digits = String(entry.jid).split('@')[0].split(':')[0].replace(/\D/g, '')
            if (digits) {
                lookup.set(digits, entry)
            }
        }

        const results = cleanedPhones.map((digits) => {
            let match = lookup.get(digits)
            if (!match && cleanedPhones.length === 1 && returned.length === 1) {
                match = returned[0]
            }
            const exists = Boolean(match?.exists)
            return {
                phone: digits,
                exists,
                jid: exists ? match.jid || `${digits}@s.whatsapp.net` : null,
            }
        })

        const payload = isBatch
            ? { results }
            : {
                  exists: results[0]?.exists ?? false,
                  jid: results[0]?.jid ?? null,
                  phone: results[0]?.phone ?? cleanedPhones[0],
                  results,
              }

        response(res, 200, true, 'The contact has been checked successfully', payload)
    } catch (err) {
        logger.error(err, 'checkOnWhatsApp failed')
        response(res, 500, false, err?.message ? `Failed to check contact: ${err.message}` : 'Failed to check contact')
    }
}


export {
    setProfileStatus,
    setProfileName,
    setProfilePicture,
    getProfile,
    getProfilePictureUser,
    blockAndUnblockContact,
    shareStory,
    checkOnWhatsApp
}