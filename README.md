# School Ops

Multi-tenant school operations & fee management SaaS for budget private schools in Lahore, Pakistan.

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the directory layout, multi-tenancy design and database schema.

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed   # demo school at /s/al-noor, logins in docs/ARCHITECTURE.md
php artisan test
```
