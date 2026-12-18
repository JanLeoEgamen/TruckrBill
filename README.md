# TruckrBill

A web app that runs a trucking process from delivery schedule to payment: schedule upload, trucker
confirmation, dispatch and delivery, weekly billing, two approvals, invoice and payment. Built with Laravel 12
on the platform shell of the Cucina ordering system. The process and business rules: [docs/plan.md](docs/plan.md).

The formal requirements (SRS): [TruckrBill.md](TruckrBill.md) / [TruckrBill.pdf](TruckrBill.pdf).

Start with [CLAUDE.md](CLAUDE.md) (commands, conventions, traps) and [docs/README.md](docs/README.md).

## Run it

```
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed          # the owner from SEED_OWNER_* in .env; master data and salary matrix if the spreadsheets are there
php artisan storage:link
php artisan truckrbill:import <folder>   # load / update the master data from the two Excel files by hand
# then, to bring the stores up to date: set ITEMS_DB_* in .env and press Master Data -> Stores -> Sync
composer dev                        # server + queue worker + logs + vite
php artisan schedule:work           # the weekly billing run
php artisan test                    # PHPUnit
npm run test:browser                # Playwright (an installed Chrome / Edge), throwaway database
php scripts/harness.php             # docs drift check + tests
node scripts/build-srs.mjs          # rebuild TruckrBill.pdf from TruckrBill.md (the SRS)
```

Laravel's own documentation is at <https://laravel.com/docs>.
