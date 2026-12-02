// PM2 Ecosystem Config for OutReach — WhatsApp Server
// Usage (production):  pm2 start ecosystem.config.cjs --env production
// Usage (local):       node app.js   (no PM2 needed locally)

module.exports = {
    apps: [
        {
            name: 'outreach-whatsapp-server',
            script: 'app.js',
            cwd: __dirname,

            // Restart policy
            watch: false,
            autorestart: true,
            max_restarts: 10,
            restart_delay: 4000,

            // Environment — production values
            env_production: {
                NODE_ENV: 'production',
                HOST: '127.0.0.1',
                PORT: 3010,
                STORE_TYPE: 'database',
                MAX_RETRIES: -1,
                RECONNECT_INTERVAL: 5000,
                APP_WEBHOOK_ALLOWED_EVENTS: 'ALL',
                APP_WEBHOOK_FILE_IN_BASE64: 'false',
                LOG_LEVEL: 'warn',
            },

            // Environment — local development
            env_development: {
                NODE_ENV: 'development',
                HOST: '127.0.0.1',
                PORT: 3010,
                STORE_TYPE: 'database',
                LOG_LEVEL: 'info',
            },

            // Logging
            error_file: './logs/pm2-error.log',
            out_file: './logs/pm2-out.log',
            log_date_format: 'YYYY-MM-DD HH:mm:ss Z',
            merge_logs: true,
        },
    ],
};
