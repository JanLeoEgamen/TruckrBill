# Truckerbill

A Laravel 12 platform shell: sign-in (form, Google, email invites), users and roles with a privilege
ceiling, System Configuration (name, logo, colour theme, notifications, public pages), an audit trail,
notifications (bell, email, Google Chat) and soft navigation between pages. It is the base a new domain
is built on, in the architecture and style of the Cucina ordering system; **it has no domain of its own yet**.

Start with [CLAUDE.md](CLAUDE.md) (commands, conventions, traps) and [docs/README.md](docs/README.md).

## Run it

```
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed          # the owner account comes from SEED_OWNER_* in .env
composer dev                        # server + queue worker + logs + vite
php artisan test                    # PHPUnit
npm run test:browser                # Playwright (an installed Chrome / Edge), throwaway database
php scripts/harness.php             # docs drift check + tests
```

Laravel's own documentation is at <https://laravel.com/docs>.
