import 'dotenv/config'
BigInt.prototype.toJSON = function () {
    return Number(this)
}
import express from 'express'
import nodeCleanup from 'node-cleanup'
import routes from './routes.js'
import { init, cleanup } from './whatsapp.js'
import cors from 'cors'
import logger from './utils/logger.js'

const app = express()

const host = process.env.HOST || undefined
const port = parseInt(process.env.PORT ?? 8000)

app.use(cors())
app.use(express.urlencoded({ extended: true }))
app.use(express.json())
app.use('/', routes)

app.use((err, req, res, next) => {
    if (err instanceof SyntaxError && err.status === 400 && 'body' in err) {
        logger.warn('Malformed JSON payload ignored:', { path: req.originalUrl, error: err.message })
        return res.status(400).json({ success: false, message: 'Invalid JSON payload.', data: {} })
    }
    logger.error('Unhandled request error:', { path: req.originalUrl, error: err?.message || err })
    return res.status(err?.status || 500).json({ success: false, message: err?.message || 'Internal server error.', data: {} })
})

process.on('unhandledRejection', (reason) => {
    logger.error('Unhandled Promise rejection:', reason?.message || reason)
})

const listenerCallback = () => {
    init()
    logger.info(`Server is listening on http://${host ? host : 'localhost'}:${port}`)
}

if (host) {
    app.listen(port, host, listenerCallback)
} else {
    app.listen(port, listenerCallback)
}

nodeCleanup(cleanup)

export default app
