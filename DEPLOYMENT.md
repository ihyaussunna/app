# NEW AL MAHABAH – Hostinger Deployment & Infrastructure Runbook

---

## 1. Hosting Architecture Strategy

NEW AL MAHABAH is engineered to run seamlessly within the **Hostinger Hosting Ecosystem**. Two deployment pathways are supported:

1. **Hostinger VPS (Recommended Enterprise Architecture)**:
   - Dedicated Ubuntu 22.04 / 24.04 LTS virtual environment.
   - Node.js 22 LTS with PM2 cluster mode.
   - High-performance Nginx reverse proxy with HTTP/2 and Let's Encrypt SSL.
   - High-throughput MariaDB 10.11+ database with custom buffer pool tuning.
2. **Hostinger Cloud / Business Hosting (Node.js Application Manager)**:
   - Managed Node.js selector via hPanel.
   - Native MySQL database connection over local sockets.

```mermaid
graph TD
    Client["Client Browsers (Mobile & Desktop)"] --> Cloudflare["Cloudflare / Hostinger Edge (SSL & CDN)"]
    Cloudflare --> Nginx["Nginx Reverse Proxy (:443)"]
    
    subgraph HostingerVPS["Hostinger VPS (Ubuntu Server)"]
        Nginx -->|Proxy Pass 127.0.0.1:3000| PM2["PM2 Cluster Manager"]
        PM2 --> Worker1["Next.js Node Worker 1"]
        PM2 --> Worker2["Next.js Node Worker 2"]
        PM2 --> CronWorker["WhatsApp Queue Worker"]
        
        Worker1 --- DB[("Local MariaDB 10.11 Server")]
        Worker2 --- DB
        CronWorker --- DB
        
        BackupEngine["Automated Daily Offsite Backup (S3 / Local Encrypted)"] -.-> DB
    end
```

---

## 2. Server Prerequisites & Installation (VPS)

Execute the following commands on a clean Hostinger Ubuntu 22.04 / 24.04 VPS:

```bash
# 1. Update OS packages
sudo apt update && sudo apt upgrade -y

# 2. Install Node.js 22 LTS via NodeSource
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs nginx git ufw mariadb-server

# 3. Install Global Process Manager (PM2)
sudo npm install -g pm2

# 4. Configure UFW Firewall
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

---

## 3. Environment Variables Configuration (`.env.production`)

Create a secured `.env.production` file on the server (permissions `600`):

```ini
# Application
NODE_ENV=production
PORT=3000
NEXT_PUBLIC_APP_URL=https://mahabah.imsmarkaz.org

# Database Connection (MariaDB / MySQL on Hostinger)
DATABASE_URL="mysql://mahabha_prod_user:SuperSecurePass2026!@localhost:3306/mahabha_prod_db?connection_limit=20"

# NextAuth / Auth.js
AUTH_SECRET="f6a89c3b8417e29a50d24c08e539b7a1d743a6d71b3e9a5c8e2f1d4a7c0b8e9f"
NEXTAUTH_URL=https://mahabah.imsmarkaz.org

# Meta WhatsApp Cloud API
WHATSAPP_PHONE_NUMBER_ID="YOUR_META_PHONE_NUMBER_ID"
WHATSAPP_ACCESS_TOKEN="YOUR_SYSTEM_USER_PERMANENT_TOKEN"
WHATSAPP_VERIFY_TOKEN="YOUR_CUSTOM_WEBHOOK_VERIFY_TOKEN"
WHATSAPP_WABA_ID="YOUR_WHATSAPP_BUSINESS_ACCOUNT_ID"

# Payment Gateways (Razorpay & Cashfree)
RAZORPAY_KEY_ID="rzp_live_xxxxxxxxxxxx"
RAZORPAY_KEY_SECRET="your_razorpay_secret"
RAZORPAY_WEBHOOK_SECRET="your_webhook_signing_secret"

# Cryptographic Salt for Public Receipts
RECEIPT_PUBLIC_SALT="b912a73e48c10f88421d6e873ac9"
```

---

## 4. PM2 Process Configuration (`ecosystem.config.js`)

```javascript
module.exports = {
  apps: [
    {
      name: 'new-al-mahabah-web',
      script: 'node_modules/next/dist/bin/next',
      args: 'start -p 3000',
      instances: 'max', // Multi-core cluster
      exec_mode: 'cluster',
      autorestart: true,
      watch: false,
      max_memory_restart: '1G',
      env_production: {
        NODE_ENV: 'production',
      },
    },
    {
      name: 'new-al-mahabah-whatsapp-worker',
      script: 'dist/workers/whatsapp-queue.js',
      instances: 1,
      autorestart: true,
      max_memory_restart: '500M',
      env_production: {
        NODE_ENV: 'production',
      },
    },
  ],
};
```

---

## 5. High-Performance Nginx Configuration

Create `/etc/nginx/sites-available/mahabah.imsmarkaz.org`:

```nginx
server {
    server_name mahabah.imsmarkaz.org;

    # Gzip Compression for Fast Fintech Assets
    gzip on;
    gzip_proxied any;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;
    gzip_vary on;

    # Static Assets Caching
    location /_next/static/ {
        alias /var/www/mahabah-app/.next/static/;
        expires 365d;
        access_log off;
    }

    location /public/ {
        alias /var/www/mahabah-app/public/;
        expires 30d;
        access_log off;
    }

    # Proxy to Next.js App Engine
    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection 'upgrade';
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_cache_bypass $http_upgrade;
        proxy_read_timeout 60s;
    }

    listen 80;
}
```

Enable and install free Let's Encrypt SSL:
```bash
sudo ln -s /etc/nginx/sites-available/mahabah.imsmarkaz.org /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
sudo certbot --nginx -d mahabah.imsmarkaz.org
```

---

## 6. Zero-Downtime Deployment Script (`deploy.sh`)

```bash
#!/bin/bash
set -e

echo "🚀 Deploying NEW AL MAHABAH to Production..."
cd /var/www/mahabah-app

echo "📦 Pulling latest codebase..."
git pull origin main

echo "📥 Installing production dependencies..."
npm ci --omit=dev

echo "🔧 Running database migrations..."
npx prisma migrate deploy

echo "🏗️ Building Next.js production bundle..."
npm run build

echo "🔄 Reloading PM2 instances with zero downtime..."
pm2 reload ecosystem.config.js --env production

echo "✅ NEW AL MAHABAH is live and operational!"
```

---

## 7. Automated Daily Database Backup Script

Add to root crontab (`crontab -e`):
```cron
# Daily backup at 02:00 AM IST
0 2 * * * /usr/local/bin/backup-mahabah-db.sh > /dev/null 2>&1
```

Script (`/usr/local/bin/backup-mahabah-db.sh`):
```bash
#!/bin/bash
BACKUP_DIR="/var/backups/mahabah_db"
DATE=$(date +%Y%m%d_%H%M%S)
mkdir -p $BACKUP_DIR

mysqldump -u mahabha_prod_user -p'SuperSecurePass2026!' mahabha_prod_db | gzip > "$BACKUP_DIR/mahabha_backup_$DATE.sql.gz"

# Retain last 30 days of backups
find $BACKUP_DIR -type f -name "*.sql.gz" -mtime +30 -delete
```
