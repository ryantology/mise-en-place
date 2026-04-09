# Mise En Place

A self-hosted recipe formatting tool that scrapes recipes from URLs, uses AI to restructure them into three clean sections (Shopping List, Mise En Place, Cooking Steps), and prints each section to a thermal receipt printer with auto-cut between sections.

Built for home cooks who want organized, glanceable recipe printouts without ads, life stories, or cluttered formatting.

## How It Works

1. **Paste a recipe URL** - the app scrapes the page and extracts recipe data (JSON-LD, microdata, or DOM parsing)
2. **AI formats the recipe** - Claude restructures the ingredients and instructions into three sections optimized for cooking workflow
3. **Print to thermal printer** - each section prints as a separate receipt with auto-cut, so you can pin them where you need them

The three sections follow the culinary concept of *mise en place* ("everything in its place"):

- **Shopping List** - everything you need to buy, grouped by category
- **Mise En Place** - prep work before cooking (chopping, measuring, preheating)
- **Cooking Steps** - streamlined instructions for the actual cooking

## Screenshots

| Home | Recipe Detail |
|------|---------------|
| ![Home page](docs/images/screenshot-home.png) | ![Recipe detail with receipt previews](docs/images/screenshot-recipe-detail.png) |

| Recipes | Printed Receipts |
|---------|-----------------|
| ![Recipes list](docs/images/screenshot-recipes.png) | ![Printed receipts hanging in a kitchen](docs/images/printed-receipts.jpg) |

## Requirements

- PHP 8.3+
- Composer
- Node.js 18+ (for building frontend assets)
- SQLite
- An [Anthropic API key](https://console.anthropic.com/) for recipe parsing
- A network-connected ESC/POS thermal printer (optional - the app works without one)

### Recommended Printer

Epson TM-T88 series (TM-T88V or TM-T88VI) connected via Ethernet. The app communicates directly over TCP on port 9100. Any ESC/POS compatible thermal printer with a network interface should work.

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/your-username/mise-en-place.git
cd mise-en-place
```

### 2. Install dependencies

```bash
composer install
npm install
```

### 3. Configure environment

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env` and add your Anthropic API key:

```
ANTHROPIC_API_KEY=your-api-key-here
```

### 4. Set up the database

```bash
touch database/database.sqlite
php artisan migrate
```

### 5. Build frontend assets

```bash
npm run build
```

### 6. Start the application

```bash
php artisan serve
```

Visit `http://localhost:8000` in your browser.

For development with hot-reload:

```bash
# In one terminal
php artisan serve

# In another terminal
npm run dev
```

Or use the built-in dev script that runs both concurrently:

```bash
composer run dev
```

## Printer Setup

1. Connect your thermal printer to the same network as the server
2. Find the printer's IP address (check the printer's network settings or your router's DHCP table)
3. Open the app and navigate to **Printers**
4. Click **Add Printer** and enter the name, IP address, and port (default: 9100)
5. Use **Test Print** to verify the connection

The app supports both 80mm and 58mm paper widths.

## Self-Hosting on a Raspberry Pi

Mise En Place is designed to run on a Raspberry Pi or similar low-power server on your home network.

### Quick setup

```bash
# Install PHP and required extensions
sudo apt install php php-sqlite3 php-xml php-curl php-mbstring composer

# Clone and install
git clone https://github.com/your-username/mise-en-place.git
cd mise-en-place
composer install --no-dev
npm install && npm run build

# Configure
cp .env.example .env
php artisan key:generate
# Edit .env with your ANTHROPIC_API_KEY

# Set up database
touch database/database.sqlite
php artisan migrate

# Start the server (accessible from your local network)
php artisan serve --host=0.0.0.0
```

### Running as a service

Create a systemd service to keep the app running:

```bash
sudo tee /etc/systemd/system/mise-en-place.service << 'EOF'
[Unit]
Description=Mise En Place
After=network.target

[Service]
User=pi
WorkingDirectory=/home/pi/mise-en-place
ExecStart=/usr/bin/php artisan serve --host=0.0.0.0 --port=8000
Restart=always

[Install]
WantedBy=multi-user.target
EOF

sudo systemctl enable mise-en-place
sudo systemctl start mise-en-place
```

### Remote access with Cloudflare Tunnel (optional)

To access the app from outside your local network, you can set up a [Cloudflare Tunnel](https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/). See [docs/deployment.md](docs/deployment.md) for detailed instructions.

## Contributing

Contributions are welcome. Please open an issue to discuss what you'd like to change before submitting a pull request.

## License

This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
