# Unolo backend handbook

This Laravel 12 backend supports field operations and sales through REST APIs under `/api/v1`. The web and mobile applications live separately. Work in this repository covers backend APIs, tests and documentation. Use free services or local calculations.

**Verified locally on 2026-12-19** on the working tree based on `97985a4`. There are 142 API routes and 198 Postman requests. PHP 8.4.1 passed 87 PHPUnit tests with 1,241 assertions on in-memory SQLite. The 64 manual requests for modules 14–16, 18–19 and 24–26 were exercised with cURL. See [release checks](#release-checks) for outstanding verification.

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

1. Public POST `/api/v1/companies/register` creates a company and admin. Public POST `/api/v1/login` returns a Sanctum bearer token and user. Public GET `/api/v1/health` needs no login.
2. Protected calls send `Accept: application/json` and `Authorization: Bearer <token>`. [ActiveAccount](app/Http/Middleware/ActiveAccount.php) requires an active account with a company.
3. The usual visibility rule gives admins company access, managers themselves and direct reports, and employees their own records. Each endpoint can impose narrower permissions. Directory changes require the admin gate. Apply equivalent checks to lists, detail pages, attachments and exports.
4. A user is the login identity. An employee is the linked profile. Use the user ID for assignments and reporting. The employee profile holds team_id and manager_id. A manager relationship and team membership are separate.
5. GET `/api/v1/me` returns the signed-in profile. POST `/api/v1/logout` revokes the current token. Push registration belongs to that bearer session.

Typical responses include 401 for missing authentication, 403 for forbidden actions, 404 for missing or inaccessible records, 409 for conflicting state and 422 for validation errors. Consult [FRONTEND_API.md](FRONTEND_API.md) for exact payloads and outcomes.

## Company account password changes

[PATCH /api/v1/change-password](FRONTEND_API.md#change-own-password) is available to active company users independently of custom module permissions. The named company-password limiter allows five requests per account per minute. Login and password updates lock the same user row so concurrent token issuance and revocation are serialized. The password update verifies the current password and commits the new hash and deletion of all Sanctum tokens together. Existing web sessions are outside this API. AuditActivity records the outcome without password values. No migration or email service is required. Run `vendor/bin/phpunit --filter ChangePasswordTest` with isolated SQLite.

## Module and database map

Routes below are relative to `/api/v1`. Tables are the main data sources for each workflow. The migration files define the exact keys, indexes and deletion behavior.

| # | Module and main paths | Main tables | Workflow |
| --- | --- | --- | --- |
| 1 | Directory — company, teams, employees | companies, users, employees, employee_codes, teams, personal_access_tokens | Profiles, reporting lines, activation, imports and account access |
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
| 14 | Payroll — payslips | payslips | Admin drafts and final publication, self-service published history |
| 15 | Inventory — inventory/warehouses, stock, threshold, movements | warehouses, stock_balances, stock_movements | Company stock, transfers and low-stock alerts |
| 16 | Lead management — leads, leads/pipeline, follow-ups, convert | leads, lead_follow_ups, clients, client_activities | Assignment, follow-up history, stage counts and CRM conversion |
| 18 | Company registration — companies/register | companies, users | Public signup and first company admin |
| 19 | Custom roles — roles, employees/{user}/custom-role, me/permissions | custom_roles, users.custom_role_id | Optional company roles restrict employee and manager API access |
| 24 | Travel — travel, review, cancel, advance, settle | travel_requests, travel_expenses, expenses | Trip approval, recorded advance and final INR balance |
| 25 | Audit history — audit-logs | audit_logs | Company admins can filter and inspect API activity |
| 26 | Helpdesk — helpdesk/tickets, comments, status | tickets, ticket_events, ticket_reads | Private tickets, admin assignment, priority and resolution history |

### Employee directory and import

Deploy the employee code migration with the updated API and web writers. Pause employee writes during the schema change. Apply `php artisan migrate --path=database/migrations/2026_12_24_150000_scope_employee_codes_to_company.php --force` on the intended database. Old writers cannot populate employees.company_id. Verify the company and code unique index, reservations, existing profile counts and historical payslip codes before resuming writes.

The migration derives company_id from users, reserves current and historical payslip codes in employee_codes, creates the company/code index and removes global uniqueness. An employee with no company blocks migration. No employee or payslip code is rewritten. Codes deleted before migration with no remaining profile or payslip cannot be reconstructed. Rollback refuses active cross-company collisions. It drops retirement history, so keep a backup of employee_codes and prefer a forward fix after use.

EmployeeDirectory serializes API and web writers on the company row. SQLite takes the write lock first. The highest reserved EMP number with 4–15 digits sets the sequence floor. Generation pads to at least four digits and skips manual values supplied later in the batch. Profile changes reserve new codes without releasing old ones. Keep profile writes inside the shared transaction and use Eloquent events. Raw inserts bypass reservations. Email uniqueness remains global.

Preview uses the same row checks as import and does not create accounts, reservations or audit records. The final write locks and rechecks the data. Successful imports keep the ordered ids used by the audit middleware. Both operations require the existing company admin gate. Login passwords remain required. See [employee creation](FRONTEND_API.md#add-and-edit-employee) and [bulk validation](FRONTEND_API.md#bulk-registration).

### Helpdesk

Apply the helpdesk migration. Ticket::visibleTo restricts the queue, detail and mutations to the same company and either an admin, the requester or current assignee. Reporting relationships alone grant no access. Admins assign active users with helpdesk write access and control priority. Reassignment transfers access to the full history. A former assignee retains access only if also the requester or an admin.

Existing tickets are locked during changes. Each mutation and its event commit together. Resolution and reopening require notes. Previous resolutions remain in ticket_events after reopening. Closed tickets are final. The general audit log records helpdesk outcomes without copying notes. See the [helpdesk guide](FRONTEND_API.md#module-26--helpdesk).

#### Internal helpdesk read state

Apply migration `2026_12_24_140000_create_ticket_reads.php` before serving the updated queue. No backfill is performed. Existing eligible events count as unread until acknowledged. Rollback removes only read markers. This is independent of platform support tickets.

TicketInbox applies Ticket::visibleTo and the same event eligibility to totals, list, detail and acknowledgement. Each ticket/user pair has one marker. POST read locks the visible ticket, checks event membership and advances only to a higher ID. It leaves ticket timestamps and history untouched. The general audit log records the request. Only this personal acknowledgement is exempt from helpdesk.write. The caller still needs read access.

Assignment detection compares each updated event with its preceding assignment snapshot. An assignee sees earlier history but only receives unread notes from periods assigned to them, unless also requester or admin. A former assignee loses visibility on reassignment unless otherwise entitled. Sender identity comes from the current user record. See [badge API and cURL](FRONTEND_API.md#internal-helpdesk-unread-indicators). Run `vendor/bin/phpunit --filter HelpdeskTest` on isolated SQLite.


### Audit history

Apply the audit_logs migration before deployment. AuditActivity records one event per matched authenticated API write response, successful company signup, logout, and successful or failed sign-in for a known company account. For failed sign-in the actor ID identifies the account targeted. Unknown accounts and malformed login input that fails before account lookup have no attribution. Reads, unauthenticated writes, background jobs and direct database edits are outside this log.

The middleware stores the matched route template, HTTP method and status, actor and company IDs, UTC time, available numeric target and result IDs and recognized workflow states. It does not store credentials, headers, request bodies, field values, query strings or before-and-after snapshots. The API exposes no mutation or deletion endpoint. There is no automatic retention cutoff. Monitor growth, especially for frequent location writes.

Audit insertion runs after the business response is produced. An insert failure emits an application error and preserves the original response so clients do not retry a committed action. Monitor for "Audit insert failed." This can leave gaps. Rolling back the migration drops recorded history. See the [audit API guide](FRONTEND_API.md#module-25--audit-logs).

### Travel management

Apply the travel migration after expenses. The travel module uses company and reporting visibility plus travel.read or travel.write for custom roles. An employee requests their own trip. A direct manager or company admin reviews it. All financial actions require a different company admin from the traveler. The same admin may approve and settle someone else's trip.

The traveler can cancel before any advance is recorded. One advance up to the requested amount is supported. On or after the end date in Asia/Kolkata, an admin selects approved claims within the trip dates. Settlement locks the trip and claims in a transaction, snapshots amounts in paise and uses expense_id as the travel_expenses primary key. A duplicate claim rolls back the settlement. An empty list settles zero costs and makes any recorded advance refundable. The signed balance is approved costs less recorded advance. Settlement does not move money, add expense claims or mark claims paid. Reconcile any outside payments before finalizing. See the [travel API guide](FRONTEND_API.md#module-24--travel-management).

### Custom role enforcement

Apply the custom_roles migration before enabling assignments. Existing users start with a null custom_role_id and retain normal permissions. Company admins use the directory gate to manage roles. Promotion to admin clears the custom role. A role in use cannot be deleted. Clearing an assignment restores base access, which can increase permissions. Rolling back the migration removes all custom restrictions and definitions.

ModuleAccess checks the matched route template after authentication and active account checks. GET and HEAD require read or write. Other methods require write. The existing gates, controller restrictions and company and reporting scopes still apply. Role changes take effect on the next authenticated request. PushDelivery rechecks push and source-module access before dispatch. See the [API guide](FRONTEND_API.md#module-19--custom-roles-and-permissions) for module groupings and combined permissions.

Permissions apply to API routes. Reports can include data from several modules, including metrics for modules without direct access. Review report access separately. When adding a route, check its mapping in ModuleAccess and add coverage for assigned users.

### Company registration and isolation

Module 18 uses the existing companies and users schema. CompanyProvisioner creates the company and its active admin in one transaction, explicitly setting company_id before saving. The initial admin has no employee profile. Use the directory API to attach one or create additional admins. Email stays globally unique. Employee codes are unique within each company. Names can repeat across companies. Each login belongs to one company. There is no company switch or global admin role.

The company-registration limiter counts five attempts per IP per minute, including invalid requests. Use a persistent cache shared by all instances and verify the client IP behind a trusted proxy. Registration activates the admin immediately without verifying mailbox or company ownership. Registration grants access only to a newly created company. Review public signup abuse controls and legacy company assignments before deployment.

### Lead management

Apply the leads migration after the existing CRM schema. Lead::visibleTo combines company membership with User::visibleUsers for every lead query, including pipeline totals. Reassignment moves access to the full history. Managers can assign to themselves or active direct reports. Admins can assign to active company users. Employees manage their own leads.

Writes to existing leads lock the row inside a transaction. Each follow-up records a note and replaces the next scheduled date. A null date clears the schedule. Conversion requires a qualified lead and active owner. It creates a client and client_created activity, copies name, company, email, phone and owner, and records client_id and converted_at on the lead. Notes stay with the lead. Conversion is limited to once per lead. Separate leads with matching contact details can create separate clients. Lost and converted leads are terminal.

### Payroll and inventory operations

Apply the payroll and inventory migrations in order. Payroll stores monthly INR amounts as integer paise. Overtime uses approved minutes and the hourly rate, rounded once to the nearest paise, halves up. Admins supply all adjustments manually. A version check protects draft edits and publication. Published records retain the employee name and code and cannot be edited. Managers have the same payroll access as employees.

Inventory reuses company products. Admins write and managers have company-wide read access. Employees have no access. Each movement reserves a company-unique reference and updates both sides in one transaction. A guarded debit prevents negative stock. Use a new compensating movement to correct a posted entry. Setting a threshold starts tracking an empty warehouse/product pair. Null disables the alert. Alerts are queried via GET /api/v1/inventory/stock?low=1. No push notification or automatic sales deduction occurs.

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

## Geoapify address lookup

Set GEOAPIFY_API_KEY in the server environment. GEOAPIFY_BASE_URL defaults to https://api.geoapify.com. Refresh cached Laravel configuration after changes with php artisan config:cache. See [lookup contracts](FRONTEND_API.md#location-picker-and-current-address).

Only explicit lookups send the search text or coordinates to Geoapify. Protect query strings in access logs. Successful provider results including empty lists are cached per company, operation and input for one hour. Use a persistent cache for throttling and reuse. The shared 30/minute user limit does not enforce an account-wide daily quota. No retries or redirects. Connection and total timeouts are two and five seconds. Display provider attribution. Existing writes and tracking do not trigger lookups or store lookup results.

Apply the geofence address migration before serving requests. Admins can add or clear address on POST/PATCH geofences. Existing sites default to null. Reverse checks company sites, then CRM-visible clients with a visit radius, before reading the provider cache or requiring a key. Matching uses inclusive unrounded Haversine distance. Within a group choose nearest centre, then lowest ID. Local matches are never cached or sent to Geoapify. Site names and addresses can be returned to company location readers at matching points. A radius match does not verify physical presence.

Unmatched reverse lookups keep one Geoapify match and expose its distance in metres rounded to two decimals (`distance_m`). Missing or negative distances fall back to the Haversine distance from the original request to the returned point. The nullable `confidence` field reads only rank.confidence in [0, 1]. Popularity and importance are unrelated. The nullable `result_type` describes the mapped feature. See [Geoapify reverse geocoding](https://apidocs.geoapify.com/docs/geocoding/reverse-geocoding/). GPS accuracy and geofence checks remain independent.

## TiDB transaction locks

The configured TiDB cluster rejects LOCK IN SHARE MODE. Tracking locks company geofences in ID order with FOR UPDATE before processing stays. Leave and expense submissions lock the company before the user. Order creation locks the selected product query in product ID order. Keep these reads inside their transactions. Concurrent submissions for the same company or products may wait for each other. API payloads and schema are unchanged.

## Super Admin module 1 — Platform authentication

On the intended database, apply the migration and provision a dedicated account from a trusted shell. Replace the sample identity. The command prompts twice for a password (12–72 bytes) and rejects duplicate platform emails.

```bash
php artisan migrate --path=database/migrations/2026_12_24_100000_create_super_admins.php
php artisan super-admin:create platform@example.test "Platform Operator"
```

The super_admins table has no company membership. Public registration and company roles cannot grant platform access. Sanctum tokens carry the platform ability and expire in eight hours. RequireSuperAdmin checks account type, active status and ability. ActiveAccount requires a company for tenant APIs. Logout deletes only the current token. Disabling a platform account blocks access while disabled. Revoke its tokens before reactivation to terminate existing sessions permanently. Login outcomes and logout go to application logs without request bodies. The login limit is five requests per minute per source IP as seen by Laravel. A shared proxy may share that limit.

See [API examples](FRONTEND_API.md#super-admin-module-1--platform-authentication) and manual Postman folder 21. Run `vendor/bin/phpunit --filter SuperAdminTest` against the project's isolated SQLite configuration. The production migration and first account provisioning are complete.

### Laravel Super Admin console

Open `/super-admin` on the Laravel host. The standalone Blade page uses same-origin platform APIs and requires no Vite build. Apply the platform migration and provision an account before signing in. The bearer token and expiry live in browser session storage. Reloading checks the profile with the API. Sign out to revoke the token before leaving a shared computer. Closing the tab alone does not revoke the server token.

## Super Admin module 2 — Company access

Apply 2026_12_24_110000_company_access.php after the Super Admin migration. Existing and newly registered companies default to active. The console at /super-admin uses the [company endpoints](FRONTEND_API.md#super-admin-module-2--companies). Counts include disabled accounts. Search uses SQL LIKE for company names and exact equality for admin emails.

Each transition locks the company row, writes the operator ID and reason to company_access_changes and revokes tenant Sanctum tokens on suspension in one transaction. Company logins and protected web and API requests check company access. Existing web sessions are blocked during suspension and may resume after reactivation. Individual account flags remain unchanged. Background jobs are outside this access check. No company deletion or change to public registration. Rolling back this migration removes access history and suspension state.

Run `vendor/bin/phpunit --filter SuperAdminCompanyTest` and use manual Postman folder 22 on disposable records.

## Super Admin module 3 — Company admin management

The Laravel console opens Dashboard after sign-in or refresh. The sidebar links to Companies and Company admins. The top profile menu shows session expiry. Selecting Manage admins on a company limits results and new accounts to that company. Select Company admins in navigation to clear the company filter.

The [API guide](FRONTEND_API.md#super-admin-module-3--dashboard-and-company-admins) covers the four endpoints. Admin counts include suspended companies. Enabled refers to the user flag. Company suspension still blocks access. Administration uses existing user records and requires no new migration. The server fixes the role and company, locks the company for writes, preserves at least one enabled admin on deactivation, checks direct reports and updates existing employee profiles. New admins have no employee profile. Application logs record operator, target and action without credential values. API token revocation does not invalidate existing Laravel web sessions. Disabled users are blocked by the active account middleware. Password changes are direct, with no automatic email.

Run `vendor/bin/phpunit --filter CompanyAdminTest` on isolated SQLite. Postman folder 23 is manual.

## Super Admin module 4 — Platform analytics

The [analytics API](FRONTEND_API.md#super-admin-module-4--analytics) uses UTC calendar days including the current partial day. Registration counts use companies.created_at and omit undated legacy companies. Company API login and login_failed events come from audit_logs. Unknown emails, web sessions and platform logins are excluded. Missing historical audit events cannot be reconstructed. Daily gaps are zero-filled. Companies with logins counts distinct companies across the period. The top five are ranked by successful logins with company ID as the tie breaker. Users counts distinct successful actors within each company. The console exports the daily series only. No migration or scheduled job required.

Run `vendor/bin/phpunit --filter PlatformAnalyticsTest` and manual Postman folder 24.

## Super Admin module 6 — Activity and audit logs

Apply 2026_12_24_120000_platform_audit_logs.php after the company access migration. The [read-only feed](FRONTEND_API.md#super-admin-module-6--activity-and-audit-logs) merges company API audit_logs, successful company_access_changes and new platform_audit_logs. The pair (source, id) identifies an entry. Actor and company names are current lookups. Company actor IDs refer to users. Access and platform actor IDs refer to Super Admins. The feed uses UTC timestamps and treats HTTP 2xx as success.

The platform middleware records login attempts reaching the controller, logout, admin creation and edits, and failed access changes after authorization. Successful access changes already have transactional history. Other platform logging is best effort and logs insertion failures. Read requests, requests blocked before the middleware, web sessions and historical application log files are outside the feed. No request bodies, passwords or tokens are copied. Access reasons are visible to platform operators. Avoid secrets in reasons. No edit or delete endpoints are provided.

Run `vendor/bin/phpunit --filter PlatformAuditTest` and use Postman folder 25 manually.

## Super Admin password recovery

See [password management](FRONTEND_API.md#super-admin-password-management) for authenticated changes. For forgotten passwords run `php artisan super-admin:reset-password operator@example.test` from a trusted server shell, substituting the actual platform email. Both prompts are hidden. The command preserves disabled status and revokes the selected account’s tokens. No public recovery endpoint or email delivery. CLI recovery logs the account ID to the application log. HTTP changes appear as password_change and admin_password_reset in platform audit logs. A company admin password reset invalidates that account’s API tokens. Existing Laravel company web sessions can remain active. No migration required.

## Super Admin support management

Apply `php artisan migrate` before serving [support routes](FRONTEND_API.md#super-admin-support-management). Migration 2026_12_24_130000 creates support_tickets and support_messages. Rollback drops both tables and their history. Existing employee helpdesk data stays separate.

Active company admins share their company's inbox. Active platform operators with the platform token ability can read and respond across companies, including suspended companies. Company access checks still apply to company users. The authenticated account supplies the author and company on creation. Each change locks the ticket and appends a message in the same transaction. Resolution text remains in history after reopening.

Company writes use the existing company audit middleware. Platform writes use resource support and events support_reply, support_resolve and support_reopen. Filters accept these events. Audit rows omit message text and use the ticket ID as record_id. Missing tickets have no company attribution. Run `vendor/bin/phpunit --filter SupportTest` for focused coverage.

## Super Admin monitoring

Run `php artisan migrate` before serving traffic. The migration creates api_minutes and Laravel's standard failed_jobs table. Check for a manually provisioned failed_jobs table before migration. Both endpoints require an active platform token and disable response caching.

- GET /api/v1/super-admin/employee-overview counts user roles and disabled accounts by company, including companies without users. See FRONTEND_API.md for filters and overlap.
- GET /api/v1/super-admin/system-health checks SELECT 1 and reads aggregate measurements. Sanctum needs the database before the controller runs. Use public GET /api/v1/health for outages that prevent authentication.
- MeasureApi records matched v1 requests through response creation, excluding streaming, transmission and metric writes. The current UTC minute and 14 previous minutes include earlier health requests. Each request normally adds one atomic database update. The first write in a new minute prunes old buckets. Collection is best effort and contains no request bodies or identities.
- Database-backed queue failure counts cover retained records and the last 24 hours. Retries and pruning can reduce counts. Unsupported or inaccessible failure stores return null. Job payloads and traces are never returned. Any retained failure, recent 5xx or unavailable counter degrades status.

## Super Admin company lifecycle

Registration uses CompanyProvisioner inside a transaction and supports an initially suspended company. The public registration flow is unchanged. Recoverable deletion uses the existing companies.status value deleted. Company records, users, unique email reservations and historical analytics remain intact. The normal directory, employee overview, dashboard and company admin lists exclude deleted companies. Login requires active status. Deletion revokes company API tokens and blocks admin writes. Restore moves deleted to suspended. Explicit reactivation is required. Access changes and reasons are transactional. Audit filters include company_create, company_delete and company_restore. No permanent removal or additional schema migration is included for this feature.
