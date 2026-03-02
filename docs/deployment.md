# Deployment Guide

## Prerequisites

- Raspberry Pi (4 or 5, 2GB+ RAM) or any Linux/macOS server
- PHP 8.2+ with SQLite extension
- Composer
- Node.js 18+ (for frontend build only)
- Thermal printer on the same network (Epson TM-T88 series recommended)

## Application Setup

### 1. Clone and Install

```bash
git clone <repo-url> mise-en-place
cd mise-en-place
composer install --no-dev
npm install && npm run build
```

### 2. Environment Configuration

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env`:
```
APP_URL=http://your-server-ip:8000
ANTHROPIC_API_KEY=your-api-key-here
```

### 3. Database

```bash
touch database/database.sqlite
php artisan migrate
```

### 4. Start the Application

For development:
```bash
php artisan serve --host=0.0.0.0
```

For production, use a process manager like systemd or supervisor with PHP's built-in server, or set up Nginx/Apache.

## Printer Setup

1. Connect your thermal printer to the same network as the server
2. Find the printer's IP address (check printer settings or your router's DHCP table)
3. Navigate to `/printers` in the web UI
4. Click "Add Printer" and enter the name, IP address, and port (default 9100)
5. Use "Test Print" to verify the connection

## Cloudflare Tunnel (Optional)

To access the app from outside your local network, set up a Cloudflare tunnel.

### 1. Install cloudflared

```bash
curl -L https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-arm64 -o /usr/local/bin/cloudflared
chmod +x /usr/local/bin/cloudflared
```

### 2. Authenticate

```bash
cloudflared tunnel login
```

### 3. Create a Tunnel

```bash
cloudflared tunnel create mise-en-place
```

### 4. Configure

Create `~/.cloudflared/config.yml`:
```yaml
tunnel: <tunnel-id>
credentials-file: /root/.cloudflared/<tunnel-id>.json

ingress:
  - hostname: recipes.yourdomain.com
    service: http://localhost:8000
  - service: http_status:404
```

### 5. Route DNS

```bash
cloudflared tunnel route dns mise-en-place recipes.yourdomain.com
```

### 6. Run as Service

```bash
cloudflared service install
systemctl start cloudflared
```

### 7. Update Laravel Config

Update `.env`:
```
APP_URL=https://recipes.yourdomain.com
```

If needed, configure trusted proxies in `bootstrap/app.php` to trust Cloudflare's IP ranges for correct client IP detection.
