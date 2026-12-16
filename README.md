# Unolo Clone — Laravel Field Force Management

This is a Laravel 12 project starter/MVP for a field-force management platform. It is an original implementation of common workforce-management workflows, not Unolo's proprietary source code or branding.

## Included modules
- Admin dashboard
- Employees and teams (basic employee CRUD)
- Attendance check-in/check-out
- Field location pings and location history
- Tasks and task status
- Clients and field visits
- Expense claims and manager review
- Leave requests and manager review
- Role-ready user model and API authentication via Sanctum
- MySQL migrations and sample seed data
- Responsive Blade admin interface

## Requirements
- PHP 8.2+
- Composer 2
- MySQL 8+
- Node.js 20+ and npm

## Install
```bash
composer install
cp .env.example .env
php artisan key:generate
```
Create the database:
```sql
CREATE DATABASE unolo_clone CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
Set `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`, then:
```bash
php artisan migrate --seed
npm install
npm run build
php artisan serve
```
Visit http://127.0.0.1:8000

## Demo login
The seeder creates:
- Email: `admin@example.com`
- Password: `password`

Change this password immediately and do not use demo credentials in production.

## Important setup note
This archive contains the application source and Laravel project configuration. Run `composer install` to download Laravel's vendor dependencies. The `vendor/` directory is intentionally not included.

## API
All API routes are prefixed with `/api/v1`. Authenticate with a Sanctum bearer token. Login:
```bash
curl -X POST http://127.0.0.1:8000/api/v1/login \\
  -H 'Content-Type: application/json' \\
  -H 'Accept: application/json' \\
  -d '{"email":"admin@example.com","password":"password","device_name":"local"}'
```
Use returned `token` as `Authorization: Bearer TOKEN`.

## Production checklist
Before production, configure HTTPS, secure secrets, mail, queue workers, backups, rate limits, monitoring, authorization policies, audit retention, data privacy controls, and a proper GPS consent/employee notice process. Location collection should be transparent and limited to legitimate working purposes. Add automated tests and review every permission before deployment.
