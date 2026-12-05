# Development Setup

## Requirements

- PHP 8.2+ (8.4 used in CI and Docker) with standard Laravel extensions (`intl`, `pdo_sqlite`/`pdo_mysql`, `zip`, `pcntl`, `redis`)
- Composer 2
- Node.js 24 (`>=24.0.0 <25.0.0`) and npm (`>=10.9.0 <12.0.0`)
- Redis (required by tests and Horizon; SQLite is the default in `.env.example`)

## Local Setup

```bash
cp .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
```

For active development with hot reload, queue listener, and log tailing:

```bash
composer dev
```

## Tests and Linting

Run the PHP test suite (Pest):

```bash
./vendor/bin/pest
```

Run the stubbed CE updater scenarios:

```bash
bash tests/ce-updater/run.sh
```

Format code with Laravel Pint:

```bash
./vendor/bin/pint
```

CI runs `.github/workflows/tests.yml` (with a Redis container) and `.github/workflows/lint.yml` on pull requests to `main`.
