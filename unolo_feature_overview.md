# Unolo -- Feature Overview

> **Purpose:** This document lists the main capabilities to consider
> when planning an Unolo-inspired Field Force Management (FFM) and Sales
> Force Automation (SFA) application.
>
> **Important note:** This is a product-planning overview based on
> publicly described Unolo capabilities and common field-force
> workflows. It is not an official Unolo specification. Exact features,
> availability, integrations, and plan restrictions should be confirmed
> with Unolo.

## Backend delivery plan

**Module 26 — Helpdesk accepted by the user (2026-12-19).** Requesters, current assignees and company admins can see ticket history. Admins assign staff and set priority. Assignees or admins resolve, and requesters or admins reopen or close. See [helpdesk guide](FRONTEND_API.md#module-26--helpdesk).

Working tree based on 97985a4 with PHP 8.4.1 and isolated SQLite. Three focused tests passed with 51 assertions. All 87 tests passed with 1,241 assertions. Migration rollback and reapplication and 10 cURL checks passed. Native Postman and deployment database verification remain open.

**Module 25 — Audit Logs accepted by the user (2026-12-19).** Read-only company admin history for API writes, signup, login, logout and known-account login failures. Stores identifiers and outcome metadata without payloads or field snapshots. See [audit log guide](FRONTEND_API.md#module-25--audit-logs).

Working tree based on 97985a4 with PHP 8.4.1 and isolated SQLite. Four focused tests passed with 47 assertions. All 84 tests passed with 1,190 assertions. Migration rollback and reapplication and 14 HTTP checks passed. Native Postman and deployment database verification remain open. Audit insertion failures are logged separately and can leave gaps. Retention policy remains undecided.

**Module 24 — Travel Management accepted by the user (2026-12-19).** Staff request trips, managers review direct reports and admins review within the company. Admins record advances and finalize against unique approved expense claims. No self-approval or funds transfer. See [travel guide](FRONTEND_API.md#module-24--travel-management).

Working tree based on 97985a4, PHP 8.4.1 and isolated SQLite. Four focused tests passed with 68 assertions. All 80 tests passed with 1,143 assertions. Migration rollback and reapplication passed. Ten cURL checks covered approval, an advance, a real disposable claim, settlement and cancellation. Native Postman and deployment database checks remain open.

**Module 19 — Role and Permission Management accepted by the user (2026-12-19).** Admins manage company roles with module read and write permissions. Each employee or manager can have one optional restriction. Base permissions and reporting scope remain in force. See [custom roles](FRONTEND_API.md#module-19--custom-roles-and-permissions).

Working tree based on 97985a4 with PHP 8.4.1 and isolated SQLite. Four focused tests passed with 53 assertions. All 76 tests passed with 1,075 assertions. Migration rollback and reapplication and 11 HTTP checks passed, including live permission changes, denied reads and blocked deletion while assigned. Push delivery used a mock. Native Postman and deployment database verification remain open.

**Module 18 — Multi-Company Management accepted by the user (2026-12-19).** Module 17 remains pending by user choice. Public registration atomically creates a company and first active admin. Five attempts per IP per minute. Existing company-scoped directory and login contracts continue. No email verification or company switching. See [registration guide](FRONTEND_API.md#module-18--company-registration).

Working tree based on 97985a4, PHP 8.4.1 and isolated SQLite. Five focused tests passed with 54 assertions. Full suite passed 72 tests with 1,022 assertions. Twelve cURL checks with a disposable file cache covered creation, login, profile, directory, foreign employee denial, logout, revoked access, invalid requests and throttling. Native Postman, deployment database, distributed rate limiting and a complete cross-module isolation review remain open.

**Module 16 — Lead Management accepted by the user (2026-12-19).** Employees manage their own leads, managers also manage direct reports and admins cover the company. Managers and admins can reassign within scope. Includes follow-up notes and due dates, pipeline counts, closure with a reason and one-time qualified lead conversion. See [lead API guide](FRONTEND_API.md#module-16--lead-management).

Working tree based on 97985a4, PHP 8.4.1 and isolated SQLite. Passed 3 focused tests (55 assertions), all 67 tests (968 assertions), migration rollback and reapplication, and 11 cURL checks. Native Postman and deployment database verification remain open.

**Module 15 — Inventory accepted by the user (2026-12-19).** Delivery numbers 14–16 are separate from the planning sections below. Admins create warehouses, configure thresholds and record receipts, issues and transfers. Managers read company inventory. Employees have no access. Alerts use the stock filter. Sales remain independent. See [inventory API guide](FRONTEND_API.md#module-15--inventory).

Working tree based on 97985a4, PHP 8.4.1 and isolated SQLite. All 3 inventory tests (45 assertions), 64 regression tests (913 assertions), inventory rollback and reapplication passed. All 10 inventory and 5 payroll Postman examples returned expected statuses through cURL. Native Postman runner and deployment database checks remain open.

**Module 14 — Payroll accepted by the user (2026-12-19).** This delivery number is separate from planning section 14. Company admins prepare and publish monthly INR payslips using manual base pay, overtime, incentives and deductions. Published slips are final. Managers and employees read only their own published slips. See [payroll API guide](FRONTEND_API.md#module-14--payroll).

PHP 8.4.1 with isolated SQLite passed 3 payroll tests (50 assertions), the full 61 tests (868 assertions), migration rollback and reapplication, and four HTTP checks covering creation, publication, list and detail. Deployment database verification remains open.

Public API health added 2026-12-17 on the working tree based on 4e39d77. GET /api/v1/health checks database connectivity. Two focused tests passed with six assertions, including a simulated database failure. All 58 tests passed with 818 assertions. Local cURL returned 200 against in-memory SQLite. Deployment checks remain pending.

Work on one module at a time. The phases in section 15 group related features for planning. Each module needs its own tests, frontend API guide and user acceptance before the next begins.

**Module 1 — Employee and Team Management** was accepted on 2026-12-16.

| Milestone | Status |
| --- | --- |
| Company profile, employee profiles, team management and reporting hierarchy | Implemented |
| Admin writes, manager direct reports, employee self access | Implemented |
| Account activation, token revocation and atomic imports of up to 100 rows | Implemented |
| Local regression suite and HTTP smoke checks | Passed |
| User testing and acceptance | Accepted |

Tested 2026-12-16 on the working tree based on af8cbd5. PHPUnit passed 4 tests with 36 assertions. All 15 local cURL checks passed using disposable SQLite data, including logout and rejection of the revoked token. See [frontend integration guide](FRONTEND_API.md).

Local testing used PHP 8.2 with temporary compatible Symfony and Pint versions. Repeat with the committed dependency lock on PHP 8.4.1+ and the deployment database before release. Apply the new migration before using these APIs.

The migration groups existing accounts into one default company. Review that mapping before deployment. Module 18 adds public registration of new companies. Department and designation are profile text fields. Each profile has one optional team and one optional reporting manager. Other modules still need company isolation review before multi-company rollout.

Section 7 was accepted on 2026-12-17. Section 9 awaits acceptance. Section 10 awaits acceptance. Section 13 covers only the selected push alerts. Module 12 was prioritized for submission. Existing partial APIs do not count as completed modules.

For each module, record the tested revision, test results, unresolved issues and acceptance date. Follow the repository's `agent.md` and maintain `FRONTEND_API.md` alongside the API.

## 1. Employee and Team Management

-   Employee registration and profile management
-   Employee ID, designation, department, and contact details
-   Team creation and management
-   Reporting manager assignment
-   Organization hierarchy
-   Role-based access for administrators, managers, and employees
-   Employee activation and deactivation
-   Bulk employee import

## 2. Live GPS Location Tracking

**Module 2 accepted on 2026-12-16.** Tested on 2026-12-16 against disposable SQLite on the working tree based on af8cbd5. Six tests passed with 82 assertions, plus 17 HTTP checks and migration rollback. See [GPS integration guide](FRONTEND_API.md#module-2--live-gps-tracking).

The existing check-in and checkout define working hours. The API supports polling and sampled circle crossings. Device permissions and map display belong to the frontend. No paid services are used. Apply the GPS migration before testing. Legacy points have no computed distance. Deployment database verification remains open.

-   Live employee location on a map
-   Location history and movement timeline
-   Employee-wise location view
-   Working-hours location tracking
-   Distance travelled calculation
-   Location update intervals
-   Geofence entry and exit events
-   Daily travel history

## 3. Attendance Management

**Module 3 accepted on 2026-12-16.** Working tree based on af8cbd5 tested on 2026-12-16 with disposable SQLite. Full suite passed 10 tests and 129 assertions. All 17 HTTP checks and attendance migration rollback passed. See [attendance integration guide](FRONTEND_API.md#module-3--attendance-management).

Roster dates use India time. Unscheduled punches remain enabled. Photos are private uploads without identity verification. Apply the attendance migration and verify against the deployment database before release.

-   Employee punch-in and punch-out
-   GPS-based attendance
-   Selfie/photo attendance
-   Location-restricted attendance
-   Shift and roster management
-   Working-hours calculation
-   Late arrival and early departure tracking
-   Full-day and half-day attendance
-   Attendance reports
-   Attendance correction requests and approvals

## 4. Leave Management

**Module 4 accepted on 2026-12-16.** Tested on 2026-12-16 using disposable SQLite against the working tree based on af8cbd5. The focused suite passed 3 tests with 58 assertions. The full suite passed 13 tests with 187 assertions. All 21 HTTP checks and migration rollback passed. See [leave integration guide](FRONTEND_API.md#module-4--leave-management).

Annual allowances include weekends and holidays. Pending leave reserves days. Policy enforcement starts with the first company policy. Existing free-text requests retain single approval. Verify the migration on the deployment database before release.

-   Leave application
-   Leave types and leave policies
-   Leave balance and leave history
-   Manager approval or rejection
-   Multi-level approval workflow
-   Leave calendar
-   Admin leave management

## 5. Task Management

**Module 5 accepted on 2026-12-16.** Tested on 2026-12-16 on the working tree based on af8cbd5 using disposable SQLite. Task tests passed 4 tests and 60 assertions. The full suite passed 17 tests and 247 assertions. All 19 HTTP checks and task migration rollback passed. See [task integration guide](FRONTEND_API.md#module-5--task-management).

Overdue alerts use polling. A supervisor shares the optional verification code manually. Location checks use submitted coordinates and a saved copy of the assigned geofence. Verify the migration against the deployment database before release.

-   Create and assign tasks
-   Schedule tasks and set deadlines
-   Task priority
-   Task status (pending, in progress, completed)
-   Task forms and custom fields
-   Photo or document proof of completion
-   Location-verified task completion
-   OTP verification where required
-   Bulk task assignment
-   Delayed-task alerts
-   Task performance reports

## 6. Customer and Client Management (CRM)

**Module 6 accepted on 2026-12-16.** Tested on 2026-12-16 in the working tree based on af8cbd5 using disposable SQLite. CRM tests passed 4 tests with 67 assertions. The full suite passed 21 tests with 314 assertions. All 21 HTTP checks passed, including history verification after rollback and migration reapplication. See [CRM integration guide](FRONTEND_API.md#module-6--customer-and-client-management).

Existing customers default to the creator as owner. Plans use the customer owner. A visit plan completes at check-in. Optional radius checks use submitted coordinates. Map rendering belongs to the frontend. Verify the migration against the deployment database before release.

-   Add and manage customer profiles
-   Customer contact details and addresses
-   Customer locations on a map
-   Customer visit history
-   Follow-up scheduling
-   Meeting and visit planning
-   Geo-verified customer visits
-   Visit photos and notes
-   Custom customer fields
-   Customer-wise activity history

## 7. Beat Planning and Route Management

**Module 7 accepted on 2026-12-17.** Tested 2026-12-17 on the working tree based on 4e39d77 with disposable SQLite. Four focused tests passed with 49 assertions. All 42 regression tests passed with 600 assertions. All 18 HTTP checks passed, including check-in and cancellation. Migration rollback and reapplication passed. See the [beat planning API guide](FRONTEND_API.md#module-7--beat-planning-and-route-management).

Apply the beats migration before use. Verify on the deployment database before release. Routes use India dates and mapped customers owned by the assigned employee. Nearest-stop ordering and check-in distances use straight lines. Daily GPS totals include other travel. Postman folder 05B awaits a full runner check.

-   Create daily beat plans
-   Assign routes to field employees
-   Add multiple customer locations to a route
-   Plan recurring customer visits
-   Daily visit schedules
-   Route optimization, where supported
-   Planned-versus-actual route monitoring
-   Travel distance calculation
-   Visit completion tracking

## 8. Expense and Conveyance Management

**Module 8 accepted on 2026-12-16.** Tested on 2026-12-16 on the working tree based on af8cbd5 with disposable SQLite. Four expense tests passed with 62 assertions. The complete suite passed 30 tests with 434 assertions. All 24 HTTP checks and migration rollback passed. See [expense integration guide](FRONTEND_API.md#module-8--expense-and-conveyance-management).

Apply the expense policy migration before use. Category policies are opt-in until the first category is created. New receipts use private storage. Existing public files are unchanged and require a separate storage review if present. GPS distance uses India calendar days. Manual distance is self-reported. Approval does not transfer funds. Deployment database testing remains pending.

-   Submit employee expenses
-   Travel, fuel, food, and accommodation expenses
-   Upload bill or receipt images
-   Expense categories and limits
-   Vehicle-based reimbursement rates
-   Distance-based conveyance calculation
-   Manager and multi-level approvals
-   Expense history and reports

## 9. Sales and Order Management

**Module 9 implemented, awaiting user testing and acceptance.** Tested 2026-12-17 on the working tree based on 4e39d77 using disposable SQLite. Four focused tests passed with 70 assertions. All 50 regression tests passed with 722 assertions. All 23 HTTP checks passed. Migration rollback and reapplication passed. See the [sales API guide](FRONTEND_API.md#module-9--sales-and-order-management).

Apply the sales migration before testing. INR prices use integer paise. Sales credit goes to the customer owner. Payment records track collections without processing funds. Reports select orders by India booking dates and show current payments. Deployment database and full Postman runner verification remain pending.

-   Product and category management
-   Product pricing
-   Customer order booking
-   Order quantities and discounts
-   Discount controls
-   Payment collection details
-   Order history
-   Sales reports
-   Employee-wise sales performance

## 10. Target and Performance Management

**Module 10 implemented, awaiting user testing and acceptance.** Tested 2026-12-17 on the working tree based on 4e39d77 with disposable SQLite. Four focused tests passed with 48 assertions. All 54 regression tests passed with 770 assertions. All 14 target and 23 sales HTTP checks passed. Migration rollback and reapplication passed. See the [targets API guide](FRONTEND_API.md#module-10--target-and-performance-management).

Apply the performance targets migration after sales. Team summaries use current membership, including for past periods. Deleting a team removes its targets. Collections use payment dates and collector IDs. Full Postman runner and deployment database checks remain pending.

-   Set employee and team targets
-   Daily, weekly, and monthly targets
-   Sales, visit, and collection targets
-   Target achievement percentage
-   Employee performance comparison
-   Team performance summaries

## 11. Sites and Geofencing

**Module 11 implemented, awaiting user testing and acceptance.** Tested 2026-12-17 with disposable SQLite on the working tree based on 4e39d77. Four site tests passed with 52 assertions. All 46 regression tests passed with 652 assertions. All 17 HTTP checks passed, including site updates and history after deletion. Migration rollback and reapplication passed. See the [site API guide](FRONTEND_API.md#module-11--sites-and-geofencing).

Apply the site tracking migration. Site groups use shared labels. Scheduled attendance uses saved shift boundaries. Unscheduled punches remain unrestricted. Stay estimates begin with new GPS samples and cannot detect crossings between samples. Deployment database verification and the full Postman runner remain pending.

-   Manage office, warehouse, and customer sites
-   Group sites by location or business unit
-   Configure geofence radius
-   Restrict attendance to permitted locations
-   Track site entry and exit
-   Record time spent at a site

## 12. Dashboard and Reports

**Core reports accepted on 2026-12-16.** Tested on 2026-12-16 on the working tree based on af8cbd5 using disposable SQLite. Five focused tests passed with 58 assertions. All 26 regression tests passed with 372 assertions. The 16 HTTP checks included both export formats. See [dashboard integration guide](FRONTEND_API.md#module-12--dashboard-and-reports).

**Sales, order and target integration implemented, awaiting user testing and acceptance.** Tested 2026-12-17 on the working tree based on 4e39d77 with disposable SQLite. Seven report tests passed with 100 assertions. All 56 regression tests passed with 812 assertions. All 48 HTTP checks passed (23 sales, 14 targets and 11 report flow checks), including CSV and Excel XML content checks. Apply migrations through Module 10 before use. This integration adds no migration.

Dashboard percentages use active employees with daily goals. Performance and export rows match exact daily, weekly or monthly employee periods. Separate team targets remain in Module 10. Full Postman runner and deployment database verification remain pending.

Optional scheduled CSV generation is disabled by default. Set DAILY_REPORT_COMPANIES in the server environment to a comma-separated list of company ids and run Laravel's scheduler every minute. The reports:daily command runs at 06:00 Asia/Kolkata for the previous local day. Each enabled company keeps one private snapshot, replaced on the next successful run. Disabling a company hides its last file without deleting it.

-   Total employee overview
-   Present, absent, and on-leave counts
-   Employees currently working
-   Live employee map
-   Task completion and pending-task summaries
-   Attendance reports
-   Location and travel reports
-   Expense reports
-   Sales and order reports
-   Target achievement reports
-   Export reports to Excel or PDF
-   Scheduled reports, where supported

## 13. Notifications and Communication

**Push backend implemented, awaiting live device testing and user acceptance.** Tested on 2026-12-16 against disposable SQLite in the working tree based on af8cbd5. Six push tests passed with 87 assertions. The full suite passed 36 tests with 521 assertions. All 19 HTTP checks and migration rollback passed. OAuth signing used a temporary test key with simulated Google responses. No real device was contacted. See [push integration guide](FRONTEND_API.md#module-13--push-alerts).

### Backend setup

1. Apply the migration with php artisan migrate using the project PHP runtime.
2. Use the mobile app's Firebase project. Enable the [FCM HTTP v1 API](https://firebase.google.com/docs/cloud-messaging/send/v1-api). Keep the service account JSON outside the project and public directory, readable only by the server process. Set FCM_CREDENTIALS_PATH in the server environment to its absolute path and refresh cached configuration. Never commit or send the key to frontend developers.
3. Run the Laravel scheduler every minute. For local testing run php artisan schedule:work in a separate terminal. The push:send command processes up to 100 queued alerts per run. It can also be invoked once with php artisan push:send after a test action. No separate queue worker is needed.
4. Sign in on a test device, grant permission and register its real FCM token. Assign a test task from a separate manager session. Verify the alert opens that task. Repeat for punch, approval and geofence events. Registration success alone does not confirm delivery.

When credentials are absent, delivery stays disabled. Pending items older than 24 hours are discarded during processing. Transient send failures are retried up to five total attempts. Invalidated tokens are removed when Firebase reports UNREGISTERED. Logout and device removal discard that session's pending deliveries.

### Selected scope

-   Push notifications
-   Task assignment alerts
-   Attendance alerts
-   Leave and expense approval notifications
-   Geofence alerts
### Deferred by request

-   Employee-manager communication
-   Internal chat or messaging, where supported
-   WhatsApp or other external notifications through integrations, where
    supported

## 14. Suggested Application Components

A comparable solution can be organized into two applications connected
to a shared backend:

### Admin Web Panel

-   Company and user administration
-   Employee and team management
-   Live tracking map
-   Attendance and leave administration
-   Task and customer management
-   Route and beat planning
-   Expense and sales administration
-   Targets, dashboards, and reports
-   Roles, permissions, and configuration

### Employee Mobile App

-   Secure login
-   Punch-in and punch-out
-   GPS location sharing with clear permission and consent
-   Assigned tasks and daily plan
-   Customer visits and follow-ups
-   Photo, form, or OTP-based task proof
-   Leave requests
-   Expense submissions
-   Notifications and profile

## 15. Suggested Development Roadmap

  Phase                   Modules
  ----------------------- ---------------------------------------------
  1 -- Foundation         Authentication, roles, employees, teams
  2 -- Field Visibility   Attendance, GPS tracking, location history
  3 -- Daily Operations   Tasks, customers, visits
  4 -- Approvals          Leave, expenses, approval workflows
  5 -- Field Planning     Beat plans, routes, geofencing
  6 -- Sales              Products, orders, collections, targets
  7 -- Insights           Dashboards, reports, exports, notifications
  8 -- Advanced           Offline mode, integrations, automation

## 16. Important Technical Considerations

-   Secure authentication and role-based authorization
-   Company-level data separation for a multi-tenant SaaS product
-   Background location tracking subject to Android/iOS permissions and
    platform policies
-   Clear employee notice and consent for location collection
-   Offline data capture and reliable synchronization
-   Battery-conscious GPS update strategy
-   GPS accuracy checks and safeguards against invalid location data
-   Audit logs for important actions and approvals
-   Configurable attendance, leave, and reimbursement policies
-   Data retention, privacy, and access controls

## 17. Reference

-   Unolo website: https://unolo.com/
-   Unolo features: https://unolo.com/all-feature

**Use this document as a feature-discovery and project-planning
checklist.** Before treating any item as a confirmed Unolo feature,
verify it against Unolo's current product pages, demo, or sales team.

### Location lookup extension — tested and accepted by the user (2026-12-23)

Search, autocomplete and reverse geocoding added for active accounts with location read access. Four focused tests passed (59 assertions), full SQLite suite passed (92 tests, 1,304 assertions). Four disposable SQLite cURL checks used mocked responses. Three direct Geoapify sample requests returned HTTP 200 with expected fields. Native Postman, deployment and frontend verification remain open.

### Reverse lookup distance and confidence — pending acceptance

Added distance_m, nullable confidence and result_type. Live authenticated local cURL using disposable SQLite returned 200 for 19.045387, 73.028891. Geoapify returned a hotel 304.77 m away without confidence. The nearest building-only match was 549.44 m away. Plan S remains unverified. Five focused tests passed with 70 assertions. Full SQLite suite passed 93 tests with 1,315 assertions. Render and native Postman verification remain open.

### Registered location matching — pending user acceptance

Company geofences now support optional addresses. Reverse checks sites and visible clients before external lookup. Seven focused tests passed with 90 assertions. All 95 SQLite tests passed with 1,335 assertions. Migration rollback and reapplication passed. Disposable authenticated cURL created a sample Plan S office (201) and matched its name and address (200) with provider disabled. No production office was created. Render, native Postman and physical pin verification remain open.

### TiDB locking compatibility — pending deployment and acceptance

Replaced shared locks in tracking, leave, expense and sales transactions. SQLite passed 24 focused tests (383 assertions) and 96 full tests (1,343 assertions). Local authenticated Laravel requests against TiDB returned 201 for check-in and location submission and 200 for latest and live. Both reads matched the submitted coordinates, ID and entry event. The disposable transaction was rolled back and cleanup verified. Separate SQLite cURL requests confirmed committed readback. Render verification, TiDB concurrency testing and live checks of the three other workflows remain open.

## Super Admin module 1 — Awaiting user acceptance (2026-12-24)

Platform operator provisioning, login, profile and logout are implemented. Company and platform access are separate. Five focused tests passed (42 assertions). Full isolated SQLite suite passed (101 tests, 1,385 assertions). Disposable SQLite HTTP checks passed for login, profile (200), logout (200) and token reuse (401). Production MySQL migration, user testing and Postman execution remain open. Company management awaits acceptance of module 1.

Module 1 UI follow-up — Laravel Blade console at /super-admin. Chrome checked desktop and mobile rendering, invalid credentials, sign-in, profile restoration and logout using disposable SQLite data. Full suite passed (102 tests, 1,391 assertions). Production setup and user acceptance remain pending.

## Super Admin module 2 — Awaiting user acceptance (2026-12-24)

Module 1 provisioning completed and the user requested the next module. Company search, status filters, details, admin contacts, access history and suspension/reactivation are available in Laravel. Four focused tests passed (49 assertions). Full isolated SQLite suite passed (106 tests, 1,440 assertions). Local cURL verified listing, detail, 404 and both transitions. Chrome verified the directory at desktop and mobile sizes and changed access on disposable data. Production MySQL migration completed with three active companies and successful directory and detail reads. No production status changes tested. Postman execution and user acceptance remain open. Wait before starting company admin management.

## Super Admin module 3 — Awaiting user acceptance

The user requested company admin management and dashboard navigation after module 2. Implemented a responsive sidebar and top header, live summary, company admin search, creation, editing, password changes and status controls. Four focused SQLite tests passed (44 assertions). Full suite passed (110 tests, 1,484 assertions). Disposable cURL checks returned 200 for dashboard, directory and deactivation and 201 for creation. Chrome checked desktop and mobile layout, creation, deactivation, company filtering, session restoration and logout. No production accounts modified. Manual Postman execution and user acceptance remain open.

## Super Admin module 4 — Awaiting user acceptance

Module 3 accepted. Added platform analytics with UTC date presets, interactive daily series, company ranking and daily CSV export. Three focused tests passed (25 assertions). Full isolated SQLite suite passed (113 tests, 1,509 assertions). Disposable cURL checks passed for all three periods and invalid input. Chrome checked desktop and mobile layouts, metric switching, company details and generated CSV contents (91 lines including header for 90 days). No production changes. Postman execution and user acceptance remain open.

## Super Admin module 6 — Activity and audit logs, awaiting user acceptance

Module 4 accepted. Subscription and plan management removed from scope by user request. Added searchable platform and company activity, access history and read-only event details. Three focused tests passed (40 assertions). Full SQLite suite passed (116 tests, 1,549 assertions). Local cURL verified list, details, 404 and 422. Chrome checked desktop and mobile layouts, event filtering, details and reset. Production migration applied. MySQL feed and detail reads returned 200 with 374 entries at verification. Earlier application logs were not imported. Postman execution and user acceptance remain open.

## Password management — Awaiting user acceptance

Added authenticated Super Admin password change, trusted CLI recovery and an explicit company admin reset action. Four focused tests passed (32 assertions), full isolated SQLite suite passed (120 tests, 1,581 assertions). Disposable Chrome and cURL checks confirmed both changes, sign-out, rejection of the old token and sign-in with the updated credentials. No production passwords changed. Manual Postman testing and user acceptance remain open.

Password UI follow-up — Added independent visibility controls to all six console password inputs and separated company admin password reset from profile editing. Chrome checks on disposable accounts covered toggling, masking on return, exclusion of unsaved profile changes, reset, sign-out and sign-in. Full SQLite suite passed (120 tests, 1,581 assertions). Desktop and mobile layouts inspected.

## Super Admin support management — Awaiting user acceptance

Company admins open tickets, exchange messages and reopen resolutions. Super admins filter across companies, reply, resolve and reopen. Internal helpdesk history stays separate. See [support API](FRONTEND_API.md#super-admin-support-management).

Isolated SQLite passed 3 focused tests with 58 assertions, all 123 tests with 1,639 assertions, rollback and reapplication, and 12 disposable HTTP checks. The production migration completed and inbox and message queries passed. Native Postman testing remains open.

Super Admin UI follow-up — Support management is available in the /super-admin sidebar. Chrome checks passed for opening the inbox, filtering, resetting, viewing history, replying, resolving, reopening, returning to the inbox and checking the audit entry. Desktop and 390px mobile layouts were exercised with disposable records. The browser harness timed out during shutdown after all checks passed. Full isolated suite passed with 123 tests and 1,644 assertions. User acceptance remains open.

## Internal helpdesk unread indicators — Awaiting user acceptance

Company admins, managers and employees can see unread totals, ticket previews and sender details and acknowledge through a viewed event. Read markers persist per user and ticket. See [frontend guide](FRONTEND_API.md#internal-helpdesk-unread-indicators) and Postman folder 18.

Isolated SQLite passed 7 helpdesk tests with 200 assertions, all 127 tests with 1,793 assertions, migration rollback and reapplication and 18 disposable HTTP checks. Postman JSON and folder 18 script syntax passed validation. The production migration completed. Read-only checks passed for totals, lists and history across admin, manager and employee roles. Native Postman testing remains open.

## Employee management — Awaiting user acceptance

Admin API and web creation share company-specific code allocation. Existing profile and payslip codes remain intact. Imports accept manual and generated codes, return ordered summaries and support a read-only validation request. Directory list and detail include team and manager names. See [bulk registration](FRONTEND_API.md#bulk-registration) and Postman folder 28.

Isolated SQLite passed 14 focused tests with 193 assertions, all 132 tests with 1,870 assertions and 13 disposable HTTP checks. Rollback and reapplication with legacy profile and payslip data passed. Four concurrent workers completed eight mixed jobs with 12 consecutive codes. Postman JSON, script syntax and request generation were checked locally. The production migration completed. Existing employee records were preserved. Company mapping, code reservations, unique indexes and directory list and detail queries passed verification. Native Postman and deployed application testing remain open. Optional email invitations are deferred pending a mail delivery setup and password setup link destination.

## Company account password changes — Awaiting user acceptance

Company admins, managers and employees can [change their own password](FRONTEND_API.md#change-own-password) after sign-in. All API tokens for that account are revoked on success. No migration required. Six focused tests passed with 63 assertions and all 138 tests passed with 1,933 assertions on isolated SQLite. All 19 disposable HTTP checks passed, including login with the new password for each role. Native Postman and deployed application verification remain open.

## Super Admin Employee Overview and System Health — Awaiting user acceptance

Added company role and disabled account counts, 15-minute API timings and server errors, database probe and retained queue failures. Isolated SQLite passed 4 focused tests (34 assertions), 142 regression tests (1,967 assertions) and both localhost cURL checks. Deployment migration, production database performance under load and user acceptance remain unverified.

## Super Admin company registration and recovery — Awaiting user acceptance

Added first-admin registration, recoverable deletion, deleted filter, restore to suspended and audit actions. SQLite passed 6 focused tests (89 assertions) and 144 regression tests (2,013 assertions). Disposable localhost cURL verified creation, deletion and restore. Chrome verified registration through reactivation. Production database and user acceptance remain unverified.
