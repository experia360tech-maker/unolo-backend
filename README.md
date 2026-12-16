# Field force management API

Laravel 12 backend for a field team. Managers assign work and review claims. Employees record attendance, share GPS updates during shifts, visit clients and submit leave and expenses. The API uses Laravel Sanctum bearer tokens and restricts access by company and reporting relationship.

[API integration guide](FRONTEND_API.md) · [Postman collection](postman/Unolo.postman_collection.json) · [Local environment](postman/Unolo-Local.postman_environment.json) · [Feature tracker](unolo_feature_overview.md)

## Run locally with SQLite

Use PHP 8.2 or newer with Composer 2, PDO SQLite, OpenSSL, fileinfo, mbstring and the PHP XML extensions. Enable PHP zip or install an archive extractor for Composer. Run these commands from a fresh checkout in the project root.

```sh
php -v
composer install
composer check-platform-reqs
composer setup
php artisan db:seed
php artisan serve
```

The server listens at **http://127.0.0.1:8000**. Check [the health endpoint](http://127.0.0.1:8000/up) or send a request to the API at `http://127.0.0.1:8000/api/v1`. Opening the site root loads a separate web page. API requests do not require Node.js, Vite, Firebase or a map service.

- `composer install` installs the committed lockfile and creates missing Laravel runtime directories. Composer targets PHP 8.2.0 when resolving dependencies. The tested CLI runtime was 8.2.12.
- `composer setup` creates a local `.env` with a random key if missing, creates the default SQLite file if absent and runs pending migrations. It preserves an existing `.env`. Check that file's database connection before running setup on an existing project. If you manually copied the example with a blank APP_KEY, run `php artisan key:generate` once. Preserve existing keys.
- `php artisan db:seed` is optional and intended for local demos. Skip this step on a real deployment.

### Windows with XAMPP

If `php -v` reports PHP 7.4 or Composer uses another PHP installation, use this PowerShell sequence instead. Adjust both paths to match the machine. The PATH change lasts for this terminal session.

```powershell
$env:Path = "C:\xampp\php;" + $env:Path
php -v
php -d extension=zip C:\composer\composer.phar install
php C:\composer\composer.phar check-platform-reqs
php C:\composer\composer.phar setup
php artisan db:seed
php artisan serve
```

Omit `-d extension=zip` if zip is already enabled. Use `php --ini` to locate the CLI configuration and `php -m` to verify pdo_sqlite.

### Optional MySQL setup

Create an empty MySQL database. Enable pdo_mysql. After installing dependencies, copy `.env.example` to `.env` if needed, set DB_CONNECTION to mysql and uncomment DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD with local values. Generate the application key only if blank. Run `php artisan config:clear`, then `php artisan migrate`. Seed only a disposable local database. The verified installation uses SQLite. MySQL still requires a separate verification run.

## Demo accounts

All three accounts use the local demo password `password`. Never publish a running app with these credentials.

| Role | Login | What to try |
| --- | --- | --- |
| Admin | admin@example.com | Open the company dashboard and employee directory |
| Manager | manager@example.com | Review the direct report's leave and expense requests |
| Employee | employee@example.com | View assigned tasks and the customer profile, then check in |

The seed creates one field team, manager and employee profiles, a customer, a follow-up, three tasks, a pending leave request and a pending expense. For the GPS and attendance demo, select **yesterday in Asia/Kolkata** relative to the first seed. That day has a completed eight-hour shift, two GPS samples, geofence entry and exit, and a checked-out visit. Today remains open for a new check-in. No category policies are enabled by default.

Seeding runs only in local or testing environments with one company and no accounts outside the demo addresses. It can extend the original two-account setup. It keeps existing passwords and decisions. Existing employee attendance or the sample customer causes the field activity seed to be skipped. Use a separate empty database to reproduce the full sample timeline.

## Test the API

Import both JSON files from [postman](postman/README.md), select **Unolo Local**, then send **00 • Start here → Login as admin**. The collection stores the bearer token automatically. Keep `runDemo=false` for the five-request quick check. The full runner creates additional users and changes company policies. Use it only on a disposable database.

To verify login from a shell with cURL, keep the server running and open another terminal.

```sh
curl -i -X POST http://127.0.0.1:8000/api/v1/login -H "Accept: application/json" -d "email=admin@example.com&password=password&device_name=local"
```

In Windows PowerShell use `curl.exe`. Copy the returned token into the Authorization header in place of YOUR_TOKEN. Keep it private.

```sh
curl -i http://127.0.0.1:8000/api/v1/me -H "Accept: application/json" -H "Authorization: Bearer YOUR_TOKEN"
curl -i http://127.0.0.1:8000/api/v1/dashboard -H "Accept: application/json" -H "Authorization: Bearer YOUR_TOKEN"
curl -i -X POST http://127.0.0.1:8000/api/v1/logout -H "Accept: application/json" -H "Authorization: Bearer YOUR_TOKEN"
```

Run the regression suite from the project root. It clears cached configuration and uses isolated in-memory SQLite. The API server can stay stopped for this step.

```sh
composer test
php artisan route:list --path=api/v1
```

## API modules

| Area | Main paths under /api/v1 |
| --- | --- |
| Authentication and directory | login, me, logout, company, employees, teams |
| Location history and geofences | locations, locations/live, locations/history, locations/geofences |
| Attendance and shifts | attendance, attendance/shifts, attendance/corrections |
| Leave and approvals | leaves, leaves/policies, leaves/balances, leaves/calendar |
| Task management | tasks, tasks/bulk, tasks/alerts, tasks/report |
| Customer management | clients, client-plans, visits |
| Expenses and mileage | expenses, expenses/policies, expenses/report |
| Dashboard and exports | dashboard, reports/performance, reports/export |
| Push registration | push/device |

See [FRONTEND_API.md](FRONTEND_API.md) for request fields, roles, responses and cURL examples. The [feature tracker](unolo_feature_overview.md) distinguishes implemented features from planned modules.

## Optional background services

- **Push notifications** require a Firebase project and mobile device token. Set FCM_CREDENTIALS_PATH to the absolute server-side service account file outside the repository. See [Firebase setup](unolo_feature_overview.md#backend-setup). Delivery tests use simulated provider responses.
- **Daily reports** use DAILY_REPORT_COMPANIES, a comma-separated list of company IDs. The scheduler generates a private CSV for the previous day at 06:00 India time. On-demand exports work without scheduling.

Run `php artisan schedule:work` in a second terminal when testing these services locally. Keep `.env`, database files, private uploads, credentials and populated Postman environments out of Git. Set APP_DEBUG to false for deployment.