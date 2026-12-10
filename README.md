# Outreach-Whatsapp

**OutReach** (by WebAssets) is an AI-powered WhatsApp marketing, automation, live inbox, and 24/7 AI agent SaaS platform. It combines a Laravel backend (`core/`) with a persistent Node.js Baileys microservice (`whatsapp-server/`) sharing a **single MySQL database**.

---

## Architecture & Repository Layout

```text
.
├── assets/                   # Public images, brand logos, templates, JS/CSS
├── build/                    # Pre-compiled Vite + React Flow Builder bundle
├── core/                     # Laravel 13 (PHP 8.3) SaaS application
│   ├── app/                  # Controllers, models, WaWeb & AI services
│   ├── config/wa_web.php     # WhatsApp microservice URL, API key & webhook secret
│   ├── database/             # Migrations & seeders (including OutReachBrandSeeder)
│   └── routes/               # web, admin, api (wa-web webhook & v1 API), wa_web, console
├── whatsapp-server/          # Node.js Express + Baileys 7 WhatsApp Web microservice
│   ├── app.js                # Express entrypoint & session initialization
│   ├── whatsapp.js           # Socket manager, reconnect watchdog & webhook dispatcher
│   ├── prisma/schema.prisma  # Single-DB schema (wa-sessions, wa-chats, wa-messages, wa-contacts)
│   ├── ecosystem.config.cjs  # PM2 process configuration for production
│   └── .env.example          # WhatsApp server environment template
├── index.php                 # Front controller (served from repository root)
├── .htaccess                 # Apache rewrite rules & asset routing
└── start-whatsapp-server.bat # Windows local helper to start whatsapp-server
```

> **Note on dependencies:** `node_modules/` and `core/vendor/` are excluded via `.gitignore` and must never be committed to Git. Install them on each environment using `composer install` and `npm install`.

---

## System Requirements

| Component           | Requirement                                                                                                                                       |
| :------------------ | :------------------------------------------------------------------------------------------------------------------------------------------------ |
| **PHP**             | `8.3+` with extensions: `bcmath`, `ctype`, `curl`, `fileinfo`, `gd`, `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `tokenizer`, `xml`, `zip` |
| **Composer**        | `2.x`                                                                                                                                             |
| **Database**        | MySQL `8.0+` or MariaDB `10.6+` (one single database for both Laravel and Baileys)                                                                |
| **Node.js**         | `>= 18.16.0` (`20.x` or `22.x` LTS recommended) + `npm`                                                                                           |
| **Web Server**      | Apache (`mod_rewrite` enabled) or Nginx + PHP-FPM                                                                                                 |
| **Process Manager** | PM2 (`npm install -g pm2`) for 24/7 production execution of `whatsapp-server`                                                                     |

---

## Pre-Production Setup (Local / Staging)

### 1. Clone the Repository

```bash
git clone https://github.com/WebAssets-Tech/Outreach-Whatsapp.git
cd Outreach-Whatsapp
```

### 2. Create a Single MySQL Database

Create one database (for example, `whatsapp_ovowpp`) in phpMyAdmin or MySQL CLI:

```sql
CREATE DATABASE whatsapp_ovowpp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 3. Install & Configure the Laravel Application (`core/`)

```bash
cd core
composer install
cp .env.example .env
php artisan key:generate
```

Edit `core/.env`:

```env
APP_NAME=OutReach
APP_ENV=local
APP_DEBUG=true
APP_URL="http://localhost/Outreach-Whatsapp"

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=whatsapp_ovowpp
DB_USERNAME=root
DB_PASSWORD=

WA_WEB_SERVER_URL=http://127.0.0.1:3010
WA_WEB_API_KEY=your_strong_shared_api_key
WA_WEB_WEBHOOK_SECRET=your_strong_shared_webhook_secret
```

Run migrations and seed initial application & OutReach branding data:

```bash
php artisan migrate --force
php artisan db:seed --force
php artisan db:seed --class=OutReachBrandSeeder --force
php artisan optimize:clear
```

_(Optional)_ Pre-compiled Flow Builder assets already ship inside `/build`. Only run the following if you edit frontend React/Vite sources in `core/resources/`:

```bash
npm install
npm run build
```

### 4. Install & Configure the WhatsApp Server (`whatsapp-server/`)

From the repository root:

```bash
cd whatsapp-server
npm install
cp .env.example .env
```

Edit `whatsapp-server/.env` so it shares the **exact same database** and **matching secrets** as `core/.env`:

```env
HOST=127.0.0.1
PORT=3010
BASE_URL=http://localhost/Outreach-Whatsapp

MAX_RETRIES=-1
RECONNECT_INTERVAL=5000

# Must match WA_WEB_API_KEY in core/.env
AUTHENTICATION_GLOBAL_AUTH_TOKEN=your_strong_shared_api_key

APP_WEBHOOK_ALLOWED_EVENTS=ALL
APP_WEBHOOK_FILE_IN_BASE64=false

# Must match WA_WEB_WEBHOOK_SECRET in core/.env
APP_WEBHOOK_SECRET=your_strong_shared_webhook_secret

# Must point to the SAME database used by core/.env
STORE_TYPE=database
DATABASE_URL="mysql://root:@127.0.0.1:3306/whatsapp_ovowpp"

LOG_LEVEL=info
```

> Replace host/user/password/port (`3306` by default) to match your MySQL setup. If your database password contains special characters (`@`, `#`, `$`, `%`, `:`), URL-encode them inside `DATABASE_URL`.

Generate Prisma Client and push the 4 Baileys tables (`wa-sessions`, `wa-chats`, `wa-messages`, `wa-contacts`) into the same `whatsapp_ovowpp` database:

```bash
npx prisma generate
npx prisma db push
```

### 5. Run Local Verification

```bash
# Syntax-check Node server
node -c whatsapp-server/whatsapp.js

# Start WhatsApp microservice locally (keep this terminal open or use PM2)
cd whatsapp-server
node app.js

# In another terminal, check health & run Laravel WaWeb tests
cd core
php artisan wa-web:check-sessions
php vendor/phpunit/phpunit/phpunit tests/Feature/WaWeb
```

On Windows with XAMPP, you can also double-click `start-whatsapp-server.bat` from the project root.

---

## Post-Production Setup (Live Server Deployment)

### 1. Server Preparation & Web Root

1. Pull the codebase onto your server (e.g., `/var/www/outreach`).
2. Point your Apache VirtualHost or Nginx `root` to the **repository root** (`/var/www/outreach`, where `index.php`, `.htaccess`, `assets/`, and `build/` reside — **not** `core/public`).
3. Ensure hidden files (`.env`, `.git`), `core/`, and `whatsapp-server/` are blocked from direct public HTTP access in Apache/Nginx rules.
4. Set directory permissions for PHP-FPM / web user:
   ```bash
   chmod -R 775 core/storage core/bootstrap/cache assets/uploads
   ```

### 2. Install Production Dependencies (No Dev Packages)

```bash
# Laravel backend
cd /var/www/outreach/core
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate

# WhatsApp Node microservice
cd /var/www/outreach/whatsapp-server
npm install --omit=dev
cp .env.example .env
```

### 3. Production Environment Configuration

- In **`core/.env`**:
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `APP_URL=https://yourdomain.com`
  - Set `TRUSTED_PROXIES=*` if running behind Nginx/Cloudflare HTTPS termination.
  - Set long random values for `WA_WEB_API_KEY` and `WA_WEB_WEBHOOK_SECRET`.
- In **`whatsapp-server/.env`**:
  - `BASE_URL=https://yourdomain.com` (no trailing slash)
  - `HOST=127.0.0.1` and `PORT=3010` (keep bound to localhost; Laravel communicates internally over loopback while Node posts webhooks to `BASE_URL/api/wa-web/webhook`)
  - `AUTHENTICATION_GLOBAL_AUTH_TOKEN` = exact same string as `WA_WEB_API_KEY`
  - `APP_WEBHOOK_SECRET` = exact same string as `WA_WEB_WEBHOOK_SECRET`
  - `MAX_RETRIES=-1`, `STORE_TYPE=database`, `LOG_LEVEL=warn`
  - `DATABASE_URL="mysql://DB_USER:URL_ENCODED_PASS@127.0.0.1:3306/whatsapp_ovowpp"`

### 4. Database, Seeding & Laravel Optimization

Choose **one** database initialization path:

- **Option A — Fresh database (migrations + seeders):**
  ```bash
  cd /var/www/outreach/core
  php artisan migrate --force
  php artisan db:seed --force
  php artisan db:seed --class=OutReachBrandSeeder --force
  ```
- **Option B — Importing an existing/local `.sql` database dump:**
  1. Import your `.sql` dump into the single production MySQL database and verify `DB_*` credentials in `core/.env`.
  2. Create the installer lock file (`core/storage/installed` is excluded from Git) so the app skips `/install`:
     ```bash
     cd /var/www/outreach/core
     echo "Installed: $(date)" > storage/installed
     ```

Then set ownership (on aaPanel use `www:www`; on Ubuntu/Debian Apache/Nginx use `www-data:www-data`) and optimize caches:

```bash
chown -R www:www core/storage core/bootstrap/cache core/.env assets/uploads
chmod -R 775 core/storage core/bootstrap/cache assets/uploads
cd core && php artisan optimize:clear && php artisan config:cache && php artisan view:cache
chown -R www:www storage bootstrap/cache

cd /var/www/outreach/whatsapp-server
npx prisma generate
npx prisma db push
```

### 5. Configure 24/7 Production Cron Jobs

For 24/7 AI auto-replies, automatic session recovery, and scheduled broadcasts, configure **both** cron jobs (either via `crontab -e` or your hosting panel such as **aaPanel -> Cron**):

#### Option A: Using `crontab -e`
```cron
# Laravel scheduler (runs wa-web:check-sessions hourly to auto-revive dropped sessions)
* * * * * cd /var/www/outreach/core && php artisan schedule:run >> /dev/null 2>&1

# Application cron dispatcher (campaigns, warmers, drips, subscriptions, scheduled jobs)
* * * * * curl -fsS https://yourdomain.com/cron > /dev/null 2>&1
```

#### Option B: Using aaPanel (**Cron** menu)
1. **Main Application Cron:**
   - **Task Type:** `Access URL` *(or `Shell Script`)*
   - **Execution Cycle:** `Every 1 Minute`
   - **URL / Command:** `https://yourdomain.com/cron` *(or `curl -fsS https://yourdomain.com/cron > /dev/null 2>&1`)*
2. **Laravel Scheduler:**
   - **Task Type:** `Shell Script`
   - **Execution Cycle:** `Every 1 Minute`
   - **Script:** `cd /www/wwwroot/yourdomain.com/core && php artisan schedule:run >> /dev/null 2>&1`

**Verify:** Open **Admin Panel -> Cron Job Settings** (`/admin/cron/index`) to confirm execution logs and next-run timestamps, and check `/admin/system/info` to confirm **24/7 Health Check Cron** shows **Active**.

### 6. Start WhatsApp Server with PM2 (Persistent Across Reboots)

```bash
cd /var/www/outreach/whatsapp-server
pm2 start ecosystem.config.cjs --env production
pm2 save
pm2 startup
```

Run the `sudo env ...` command printed by `pm2 startup` so the Node daemon automatically boots after server reboots.

---

## WhatsApp Server Management Guide

### Configuring the Server

All runtime settings live in `whatsapp-server/.env` and `whatsapp-server/ecosystem.config.cjs`:

- **`HOST` / `PORT`**: Default `127.0.0.1:3010`. Matches `WA_WEB_SERVER_URL` in `core/.env`.
- **`MAX_RETRIES=-1`**: Enables indefinite exponential-backoff reconnection after network drops or server sleep/wake.
- **Version resilience**: `whatsapp.js` fetches the active WhatsApp Web revision (`fetchLatestWaWebVersion`) with timeout + cache fallback so transient offline periods or WhatsApp protocol updates do not permanently stall sessions.

### Starting the Server

- **Production (PM2):**
  ```bash
  cd whatsapp-server
  pm2 start ecosystem.config.cjs --env production
  ```
- **Local / Foreground:**
  ```bash
  cd whatsapp-server
  node app.js
  ```

### Monitoring, Reloading & Restarting

```bash
pm2 status
pm2 logs outreach-whatsapp-server --lines 100
pm2 restart outreach-whatsapp-server --update-env
```

Or check via HTTP and Laravel:

```bash
curl http://127.0.0.1:3010/
curl -H "apikey: YOUR_WA_WEB_API_KEY" http://127.0.0.1:3010/sessions/list

cd core
php artisan wa-web:check-sessions
```

### Stopping & Deleting the Server (or a WhatsApp Session)

- **Stop temporarily:**
  ```bash
  pm2 stop outreach-whatsapp-server
  ```
- **Delete the PM2 server process completely:**
  ```bash
  pm2 delete outreach-whatsapp-server
  pm2 save
  ```
- **Stop a foreground/standalone process on port `3010`:**
  - **Linux:** `fuser -k 3010/tcp` (or `pkill -f "node app.js"`)
  - **Windows (PowerShell):**
    ```powershell
    Get-NetTCPConnection -LocalPort 3010 -State Listen | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force }
    ```
- **Delete a specific WhatsApp session (removes its credentials, chats, contacts & messages from DB):**
  - Recommended: Open **User Panel -> WhatsApp Web -> Devices** and disconnect/delete the device.
  - Via API:
    ```bash
    curl -X DELETE -H "apikey: YOUR_WA_WEB_API_KEY" \
      http://127.0.0.1:3010/sessions/delete/<sessionId>
    ```

### Connecting the WhatsApp Server to the Web App

1. Confirm `core/.env` and `whatsapp-server/.env` share identical API keys (`WA_WEB_API_KEY` == `AUTHENTICATION_GLOBAL_AUTH_TOKEN`) and webhook secrets (`WA_WEB_WEBHOOK_SECRET` == `APP_WEBHOOK_SECRET`).
2. Confirm Laravel reaches Node on `WA_WEB_SERVER_URL` (`http://127.0.0.1:3010`) and Node reaches Laravel webhooks at `${BASE_URL}/api/wa-web/webhook`.
3. Log into the **Admin Panel** and open:
   - `/admin/dashboard` — shows the compact **WhatsApp Server Status** indicator (`Connected` / `Disconnected`), latency, active sessions, and authenticated device count.
   - `/admin/system/info` — shows full **WhatsApp Server Status** diagnostics (Server Connection, Server URL, API Authentication `Verified`, Active Node Sessions, Linked WA Devices, Last Session Health Check, 24/7 Health Check Cron status, and the **Check Sessions Now** button).
4. Log into the **User Panel -> WhatsApp Web -> Devices**, click **Add Device**, and scan the **QR Code** (or request a **Pairing Code**) from your mobile WhatsApp app (`Linked Devices`). Once linked, incoming messages trigger `MESSAGES_UPSERT` webhooks for 24/7 live chat syncing and AI replies.

https://preview.ovosolution.com/ovowpp/documentation/#cron-job-setup
