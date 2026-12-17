# Unolo backend handbook

This Laravel 12 backend supports field operations and sales through REST APIs under `/api/v1`. The web and mobile applications live separately. Work in this repository covers backend APIs, tests and documentation. Use free services or local calculations.

**Verified on 2026-12-17** against `develop` at `52f5716`. The project has 103 API routes and 134 Postman requests. On PHP 8.4.1, all 58 PHPUnit tests passed with 818 assertions using in-memory SQLite. All 13 modules have implemented functionality. See [release checks](#release-checks) for outstanding verification.

## Start again tomorrow

For the existing Mac workspace, open two terminals. Keep both running while testing scheduled work.

**Terminal 1 — Laravel API**

```bash
cd ~/Desktop/unolo-backend
git status -sb
php artisan serve
```

**Terminal 2 — scheduled notifications and reports**

```bash
cd ~/Desktop/unolo-backend
php artisan schedule:work
```

Open [API health](http://127.0.0.1:8000/api/v1/health) or run the following in another terminal.

```bash
curl -i http://127.0.0.1:8000/api/v1/health
```

Expect HTTP 200 and `{"status":"ok"}`. A 503 means the database query failed. This endpoint checks application response and database connectivity only. Laravel also exposes `/up`. Use the port printed by Artisan if 8000 is busy.

There is no daily need to reinstall dependencies, regenerate keys or reseed. After pulling changes, run `composer install` if the lock file changed and check `php artisan migrate:status` for pending migrations. Stop local processes with Ctrl+C.

### Start a new Codex chat

Open this repository and paste the following, replacing the last line with your task.

> Read AGENTS.md, agent.md, BACKEND_DOCUMENTATION.md and unolo_feature_overview.md. Check Git status and inspect the relevant routes, migrations, code and tests. Preserve existing API contracts. Backend APIs and free services only. For API changes, include isolated tests, cURL checks, Postman updates and FRONTEND_API.md. Keep unrelated work untouched.
>
> My task today is …

## First setup on a new machine

Use Git, Composer, PHP with OpenSSL and PDO SQLite, and cURL. The application declares PHP ^8.2. PHP 8.4.1 is the verified runtime. Check installed extensions against the locked dependencies. The API alone requires no frontend build.

Run these commands only for a **new local checkout**. Keep your existing .env and APP_KEY when reconnecting an existing database. Changing APP_KEY can make stored device tokens unreadable.

```bash
git clone --branch develop https://github.com/experia360tech-maker/unolo-backend.git
cd unolo-backend
cp .env.example .env
composer install
composer check-platform-reqs
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan migrate:status
```

The example environment selects SQLite. For MySQL, configure the database connection in your private .env before migration. Verify the database name and environment before any write. Only on a disposable local database, run `php artisan db:seed` to load demo accounts and sample workflows. See [DatabaseSeeder](database/seeders/DatabaseSeeder.php) and [FieldDemoSeeder](database/seeders/FieldDemoSeeder.php). Never seed production with demo accounts.

| Setting | Purpose |
| --- | --- |
| APP_ENV, APP_DEBUG, APP_URL | Environment, error visibility and server origin |
| APP_KEY | Stable encryption key unique to the environment |
| DB_CONNECTION, DB_DATABASE | Selected driver and database, or an absolute SQLite path |
| DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD | Server database connection details when applicable |
| FCM_CREDENTIALS_PATH | Absolute path to the private Firebase service account JSON outside the repository and public directory |
| DAILY_REPORT_COMPANIES | Optional comma-separated company IDs for scheduled CSV reports. Empty disables generation. |

After local configuration changes, run `php artisan config:clear` and restart long-running processes. Keep secrets, private keys, real tokens and database copies out of Git, chat and Postman exports.

## Architecture and access

| Area | Start here |
| --- | --- |
| API paths and middleware | [routes/api.php](routes/api.php) and [bootstrap/app.php](bootstrap/app.php) |
| Request validation and workflows | [API controllers](app/Http/Controllers/Api) |
| Eloquent relationships and visibility | [Models](app/Models), especially [User](app/Models/User.php) and [Client](app/Models/Client.php) |
| Shared calculations, reports and delivery | [Services](app/Services) |
| Schema and demo data | [Migrations](database/migrations) and [seeders](database/seeders) |
| Scheduled commands | [routes/console.php](routes/console.php) |
| Regression coverage | [Feature tests](tests/Feature) and [phpunit.xml](phpunit.xml) |

1. Public POST `/api/v1/login` returns a Sanctum bearer token and user. Public GET `/api/v1/health` needs no login.
2. Protected calls send `Accept: application/json` and `Authorization: Bearer <token>`. [ActiveAccount](app/Http/Middleware/ActiveAccount.php) requires an active account with a company.
3. The usual visibility rule gives admins company access, managers themselves and direct reports, and employees their own records. Each endpoint can impose narrower permissions. Directory changes require the admin gate. Apply equivalent checks to lists, detail pages, attachments and exports.
4. A user is the login identity. An employee is the linked profile. Use the user ID for assignments and reporting. The employee profile holds team_id and manager_id. A manager relationship and team membership are separate.
5. GET `/api/v1/me` returns the signed-in profile. POST `/api/v1/logout` revokes the current token. Push registration belongs to that bearer session.

Typical responses include 401 for missing authentication, 403 for forbidden actions, 404 for missing or inaccessible records, 409 for conflicting state and 422 for validation errors. Consult [FRONTEND_API.md](FRONTEND_API.md) for exact payloads and outcomes.

## Module and database map

Routes below are relative to `/api/v1`. Tables are the main data sources for each workflow. The migration files define the exact keys, indexes and deletion behavior.

| # | Module and main paths | Main tables | Workflow |
| --- | --- | --- | --- |
| 1 | Directory — company, teams, employees | companies, users, employees, teams, personal_access_tokens | Profiles, reporting lines, activation, imports and account access |
| 2 | GPS — locations | location_pings, geofences | Samples during open attendance, travel distance and circle crossings |
| 3 | Attendance — attendance | attendances, attendance_shifts, attendance_corrections | Punches, shifts, photos, corrections and summaries |
| 4 | Leave — leaves | leave_requests, leave_policies | Balances, calendar and approvals |
| 5 | Tasks — tasks | tasks | Assignment, deadlines, completion proof and verification |
| 6 | CRM — clients, client-plans, visits | clients, client_plans, visits, client_activities | Customer ownership, plans, check-ins and activity history |
| 7 | Beat planning — beats | beats, beat_stops, visits | Repeating routes, ordered stops and progress from linked visits |
| 8 | Expenses — expenses | expenses, expense_policies | Claims, receipts, conveyance rates and approvals |
| 9 | Sales — product-categories, products, orders, reports/sales | product_categories, products, sales_orders, order_payments | Catalog, discount limits, order history and payment records |
| 10 | Goals — targets | performance_targets | Daily, weekly and monthly employee or team progress |
| 11 | Sites — locations/geofences, locations/site-stays | geofences, site_stays, attendances | Site groups, shift restrictions and sampled time at sites |
| 12 | Reporting — dashboard, reports/performance, reports/export, reports/daily | Uses operational tables and private CSV snapshots | Daily totals, employee reports, CSV and Excel XML |
| 13 | Notifications — push/device | push_devices, push_deliveries | Session registration, event delivery and retry handling |

### Rules that affect multiple modules

- **Dates** — Attendance, beats, sales reports and targets use Asia/Kolkata calendar dates. Weekly targets run Monday through Sunday. GPS history defaults to UTC unless the request specifies a timezone.
- **Locations** — Distances between coordinates are straight-line estimates. GPS samples can miss crossings. A scheduled shift retains its saved circle after a site edit. Unscheduled punches remain unrestricted. A beat stop completes when the assigned employee checks in with the correct beat_id and client_id.
- **Money** — Sales and collections use integer INR paise. Expense amounts use their existing decimal fields. A booked order retains original item prices and discounts. Order payments record funds received elsewhere. No payment gateway is involved.
- **Credit** — Sales count for the order owner on booking. Collections count for the person recording the payment on its payment date. Visits count for the person checking in. Current team membership affects historical team summaries.
- **Reports** — Dashboard daily goals include active staff with that goal. Employee report targets appear for exact daily, Monday–Sunday or calendar-month ranges. Other ranges still return actuals. Team goals are separate in the targets API.
- **Files** — Keep protected uploads and report snapshots private. Use authenticated download endpoints. Review legacy public expense files before deployment.

## Scheduled jobs and Firebase

| Command | Schedule | Verification |
| --- | --- | --- |
| `php artisan push:send` | Every minute when configured | Processes up to 100 due deliveries. A successful empty run cannot verify browser delivery. |
| `php artisan reports:daily` | 06:00 Asia/Kolkata | Generates the previous local day's CSV for each enabled company and replaces its last successful snapshot. |

Run `php artisan schedule:list` to inspect the schedule. These jobs use the Laravel scheduler. The current push implementation does not require a separate queue worker. Manual delivery can send real pending alerts. Use an isolated environment for tests.

Follow [FIREBASE_SETUP.md](FIREBASE_SETUP.md) for the backend key, web SDK, public VAPID key, service worker and live test. The local service account previously passed Google OAuth verification. No device was registered at that check. Register an opted-in browser before assigning a test task from a separate manager session. Verify foreground and background receipt and logout behavior.

## Test and change an API

Read [AGENTS.md](AGENTS.md) and [agent.md](agent.md) first. Confirm one module, its actors, permissions and expected results. Check [the backlog](unolo_feature_overview.md) before changing behavior.

```bash
git status -sb
php artisan route:list --path=api/v1
vendor/bin/phpunit --filter AttendanceTest
vendor/bin/phpunit
git diff --check
```

Replace AttendanceTest with the relevant feature test class. PHPUnit forces SQLite in memory. A running HTTP server and Postman use the server's configured database, so use disposable records and an isolated database for write tests.

- Cover successful requests, invalid inputs, missing authentication, permission failures, missing records and relevant state changes. Check unrelated employees and separate companies.
- Exercise the documented cURL flow. For schema changes, verify migration and rollback on disposable data. Never run destructive reset commands against a shared database.
- Update [frontend API documentation](FRONTEND_API.md), [Postman collection](postman/Unolo.postman_collection.json) and [environment](postman/Unolo-Local.postman_environment.json) as needed. Record the tested revision, results, issues and acceptance in the backlog.
- Follow [Postman instructions](postman/README.md). Keep runDemo false for the quick check. A full demo writes data and changes company policies. Run it only against a fresh disposable seeded database. Sending individual requests bypasses the runner gate.

## Release checks

The backlog records acceptance for Modules 1–8 and core Module 12. Modules 9–11, the expanded Module 12 reports and Module 13 still need recorded acceptance. Check the backlog for changes since this snapshot.

- [ ] Complete the full Postman runner and verify frontend integration with test accounts.
- [ ] Confirm live Firebase delivery on real devices and verify notification permissions and opt-out.
- [ ] Verify migrations and report queries on the deployment database. Review the default company mapping for legacy users and cross-company access before multi-company rollout.
- [ ] Back up data, confirm the intended release revision and environment, and configure production secrets with APP_DEBUG=false. Point the HTTPS web server at Laravel's public directory. Allow the runtime to write storage and bootstrap/cache.
- [ ] Install locked dependencies with `composer install --no-dev --optimize-autoloader`. Check platform requirements, review pending migrations and apply approved migrations with `php artisan migrate --force`. Rebuild configuration with `php artisan config:cache`.
- [ ] Configure one scheduler to run `php artisan schedule:run` every minute. Verify health, login, permissions, uploads, exports and scheduled jobs. A Git push alone does not verify deployment.

## Frontend handoff

Share [FRONTEND_API.md](FRONTEND_API.md), the [Postman collection](postman/Unolo.postman_collection.json), [Postman environment](postman/Unolo-Local.postman_environment.json), [runner instructions](postman/README.md) and [Firebase setup guide](FIREBASE_SETUP.md). Provide an accessible API base URL, test accounts through a private channel, the public Firebase web configuration and the public VAPID key. Keep the backend .env and service account JSON on the server.
