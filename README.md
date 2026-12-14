# Mise En Place

A recipe formatting tool that uses AI to format into three clean sections (Shopping List, Mise En Place, Cooking Steps), and prints each section to a thermal receipt printer with auto-cut between sections.

One of the most important parts is normalizing the weights and measures as well as putting ALL dry ingredients first.

Helping you remove one screen from your kitchen.

## How It Works

1. **Paste a recipe URL** - the app scrapes the page and extracts recipe data.
2. **AI formats the recipe** - Claude formats the ingredients and instructions.
3. **Print to thermal printer** - each section prints as a separate receipt with auto-cut, so you can pin them where you need them

The three sections follow the culinary concept of *mise en place* ("everything in its place"):

- **Shopping List** - everything you need to buy, grouped by category
- **Mise En Place** - prep work before cooking (chopping, measuring, preheating) - Dry ingredients first because you don't have 5x 1/2 tsp spoons.
- **Cooking Steps** - streamlined instructions for cooking

## Screenshots

| Home | Recipe Detail |
|------|---------------|
| ![Home page](docs/images/screenshot-home.png) | ![Recipe detail with receipt previews](docs/images/screenshot-recipe-detail.png) |

| Recipes | Printed Receipts |
|---------|-----------------|
| ![Recipes list](docs/images/screenshot-recipes.png) | ![Printed receipts hanging in a kitchen](docs/images/printed-receipts.jpg) |

## How It Is Hosted

- **The app** runs on [Laravel Cloud](https://cloud.laravel.com/) (Postgres, sessions and cache in the database, no queue workers or scheduler, so it can hibernate when idle).
- **Login** is passkeys only. There is no sign-up: an admin sends invite emails (`php artisan user:invite {email} {name} --admin` for the first admin), and each invite link is single-use and expires after 24 hours.
- **Printing** goes through a small relay, [receipt-relay](https://github.com/ryantology/receipt-relay), that runs at home next to the printer. The app renders ESC/POS bytes and posts them over HTTPS to the relay, which is reached through a Cloudflare Tunnel protected by a Cloudflare Access service token. Nothing at home accepts inbound connections.

Step-by-step setup is in [docs/deployment.md](docs/deployment.md).

## Requirements

- PHP 8.5+, Composer, Node.js `^20.19.0 || >=22.12.0` (required by Vite 8)
- Postgres in production (SQLite for local development)
- An [Anthropic API key](https://platform.claude.com/) for recipe parsing
- A mail provider for invite emails
- An ESC/POS thermal printer plus receipt-relay at home (optional but pretty much the whole point). Uses [mike42/escpos-php](https://github.com/mike42/escpos-php). Tested on the Epson TM-T88VI.

## Local development

```bash
composer install
npm install && npm run build

cp .env.example .env
php artisan key:generate
# Edit .env: set ANTHROPIC_API_KEY, and APP_URL=http://localhost:8000
# (invite links are built from APP_URL, and passkeys are tied to that host)

touch database/database.sqlite
php artisan migrate

# Create your account (with MAIL_MAILER=log the link is also printed)
php artisan user:invite you@example.com "Your Name" --admin

php artisan serve
```

Open http://localhost:8000 (the same address as `APP_URL`), then the invite link. Passkeys need a secure context, so use `localhost`, not `127.0.0.1` or a LAN IP.

## Printers

Open **Printers** in the app and add a printer. Admins can choose **Set up a new relay**: the app shows a one-time install command to run on the machine connected to the printer, which sets up receipt-relay and its token for you. If you already run a relay, choose **I already have a relay token** and enter its endpoint URL and bearer token. When the relay is behind Cloudflare Access, also enter the service token id and secret. Choose 80mm or 58mm paper. **Test Print** checks the whole path.

## Importing recipes from an older install

```bash
php artisan recipes:export recipes.json --from=/path/to/old/database.sqlite
```

Then, as an admin, choose **Import** on the Recipes page and pick `recipes.json` (`php artisan recipes:import recipes.json` does the same for the database of the install it runs in). A recipe is skipped when one with the same source URL exists, or, without a URL, one with the same title and no URL, so two saved recipes that share a URL import as one. Exporting from a database that predates the servings and time columns fills them from the parsed recipe data. Print jobs and printers are not copied. **Export** on the Recipes page downloads all recipes in the same format.

## Contributing

Contributions are welcome. Please open an issue to discuss what you'd like to change before submitting a pull request.
