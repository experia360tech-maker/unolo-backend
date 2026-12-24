# Unolo Backend · Postman

## Import and make your first request

1. Start the Laravel API at http://127.0.0.1:8000 with all migrations applied. In this Windows workspace use `C:\xampp\php\php.exe artisan serve`.
2. In Postman choose **Import** and select both JSON files from this folder. Select **Unolo Local** as the active environment.
3. Check `baseUrl`, including the final `/api/v1` and no trailing slash. The demo values match the project's DatabaseSeeder. If using an existing database, enter your own test account in the environment's local values. Keep real passwords, session tokens and FCM tokens out of shared exports.
4. Open **Unolo Backend • API v1 → 00 • Start here → Login as admin** and click **Send**. The response script stores the admin token and user id automatically. Send **Current admin** or **Dashboard and demo gate** to verify the session.
5. To end this session, send **08 → Logout admin** individually. For employee or manager login with your own accounts, fill their email and password variables and use the individual login requests in folder 09.

## Runner options

**Quick check, recommended first.** Run the collection from the beginning with `runDemo=false`. It checks API health, signs in and performs four more GET requests. No company records are edited. The login creates a bearer session. If the runner does not retain environment changes, send Login as admin manually before further requests.

**Full demo, disposable test database only.** Set the local value of `runDemo` to the text `true`. Use a fresh database with the demo admin seeded. Run the entire collection in its original order for one iteration. The sequence creates a manager, employees, and linked records, runs approvals, downloads reports, then signs out. It keeps sample accounts, policies, submissions and history. Creating the first leave or expense policy restricts allowed categories for the whole company. Use a separate copy of the environment for this run. Reset `runDemo` to `false` afterwards, especially if interrupted.

**Individual requests.** The runner gate applies when starting from folder 00. Sending requests directly or starting a different folder executes those operations regardless of the flag. Check the role, URL, IDs and body first. Creation and login scripts save IDs, one-time codes and tokens. Use the local environment to supply existing IDs when skipping earlier requests. Dates are generated using India time. Use **Body → form-data** to choose files for uploads.

## Coverage

217 requests for 157 registered API routes, including both PUT and PATCH where supported.

| Folder | Contents |
| --- | --- |
| 00 | Public API health, admin login, profile, company, directory and dashboard |
| 01 | Team setup, test users, role logins, updates and import |
| 02 | Site grouping, radius changes, stay history, shifts, attendance, GPS, travel and correction review |
| 03 | Leave policies, balances, calendar and two-step review |
| 04 | Task assignment, bulk creation, OTP, GPS completion and reports |
| 05 | Customer profiles, map, visit planning, visits and follow-ups |
| 05B | Assign weekly beats, check in, view progress and cancel a future route using the customer from 05 |
| 05C | Catalog, discounted customer order, partial and final payments, employee sales report using the customer from 05 |
| 05D | Weekly targets, employee comparisons and team achievement using sales from 05C. Team cleanup in 08 also removes the demo team target. |
| 06 | Vehicle rates, expense submission, approvals and totals |
| 07 | Daily goals, dashboard sales, collections, employee performance and CSV and Excel XML checks using 05C sales |
| 08 | Demo record cleanup and per-role logout |
| 09 | Manual role login, FCM registration, uploads, protected downloads and scheduled report |
| 10 | Manual company name and GPS interval settings |
| 11 | Manual payroll draft, review, publication and employee history |
| 12 | Manual warehouse setup, threshold, receipt, transfer, issue, stock, alerts and history |
| 13 | Manual lead assignment, follow-ups, pipeline, CRM conversion and loss |
| 14 | Manual public company registration, login, profile, directory and logout |
| 15 | Manual custom role setup, assignment, permission changes and cleanup |
| 16 | Manual travel request, approval, advance, expense, settlement and cancellation |
| 17 | Manual audit history, filters and detail |
| 18 | Manual helpdesk ticket lifecycle and history |
| 19 | Manual address search, autocomplete and reverse geocoding |
| 20 | Manual sample office creation |

Folders 09–20 are excluded from the full demo. Send those requests individually. Device registration needs a real FCM token for live delivery. Scheduled report downloads can return 404 until enabled and generated. For details see [the frontend integration guide](../FRONTEND_API.md).

If a request fails, check the response message and failed assertion. A 401 usually needs a fresh role login. For 403 or 404 verify the selected user and record ownership. For 409 inspect the previous workflow state. For 422 inspect the field errors.
## Payroll, inventory and lead checks

Use disposable data. Sign in as admin, employee and manager with accounts in the same company. Send each folder in order. Import the updated environment or supply the variables below.

- **11** Set employeeId to the employee login's user ID and choose an unused month in the draft body. Creation and review capture payslipId and payslipVersion. Publication is permanent. Check the reviewed amounts first.
- **12** Set salesProductId to an existing company product ID. Creation captures warehouseA and warehouseB. Change warehouse names and references for repeat runs. Expect five units at each depot and only Depot A in the low-stock response.

- **13** Use an admin login and set employeeId to an active employee user ID in the same company. Send requests in order on disposable data. Each creation saves leadId. Conversion saves leadClientId. The second lead demonstrates loss. The collection sets tomorrow for scheduling and due filtering.

## Company registration check

Send folder 14 individually on a disposable database. Set companyAdminEmail to a fresh test address and companyAdminPassword to a private 12–72 character value locally. The registration and login requests capture registeredCompanyId and companyAdminToken. Run the directory check before adding members. Logout clears the token. The company remains in the database. Clear the local password before exporting. Registration allows five attempts per minute per IP.

## Custom role check

Apply the migration. In folder 15 use adminToken and employeeToken for the same company. Set employeeId to the employee login's user ID. Use a disposable employee without an existing custom role because the assignment replaces any prior one. Send the requests individually in order. Creation captures customRoleId. Check that the same employee token changes from leads.read to tasks.read. Finish with restore and delete.

## Travel management check

Run folder 16 individually in order with employeeToken and adminToken for different users in the same disposable company. Use an employee with travel and expense write access. Use a fresh company without expense policies or adapt the Food claim and approval to its policies. The collection sets today in India and captures tripId and tripExpenseId. Expect 2017 paise owed after the 8000 paise advance. The last two requests create and cancel a separate trip.

## Audit log check

Apply the migration and sign in as a company admin to generate a login event. Use folder 17 with adminToken. The first request saves the newest event ID in auditLogId for the detail request. The lead filter can return an empty page if no leads have changed since migration.

## Helpdesk check

Use folder 18 individually in order with employeeToken, managerToken and adminToken in one disposable company. Set managerId to the manager login's user ID. Employee and manager need helpdesk write access. Creation saves ticketId. Inspect history should show a closed ticket with eight events and saves helpdeskLastEventId. Send Employee unread totals, Mark inspected ticket as read and Verify employee read marker with the same employeeToken. The ticket should have zero unread messages. Totals can include other tickets. These manual writes stay outside both runners.

### 19 • Location lookup (manual)

After login, send Search, Autocomplete or Reverse individually. Set locationQuery to at least three characters. Reverse uses the Nerul sample in locationLatitude and locationLongitude. Check data[0].distance_m, confidence and result_type when a match exists. Confidence can be null. Expect 200 with data and attribution. Cache misses use Geoapify credits. Keep the provider key on the server.

### 20 • Sample office (manual write)

In a disposable company only, send Register sample office as admin once, then Reverse in folder 19 with the same coordinates. Expect 201 then 200 with source geofence and distance_m 0. Delete the test geofence using its returned ID. The sample pin and radius are illustrative. A matching geofence or visible client bypasses Geoapify.

## 21 • Super Admin authentication (manual)

Use an isolated database with a [provisioned platform account](../BACKEND_DOCUMENTATION.md#super-admin-module-1--platform-authentication). Set superAdminEmail and superAdminPassword locally. Send login, me and logout in order. Login stores superAdminToken and logout clears it. Keep these values private. The default and demo runners stop before this folder.

## 22 • Super Admin companies (manual)

Sign in with folder 21 first. Search by optional platformCompanySearch (name or exact admin email) and platformCompanyStatus (active or suspended). Set platformCompanyId from the results and send Company details. On disposable data only, set platformCompanyStatus to suspended and enter platformChangeReason before sending Change access individually. This revokes company tokens. Repeat with active and a new reason to restore access. Sign out with folder 21. Both runners stop before folder 22.

## 23 • Company admins (manual)

Sign in with folder 21. Send Dashboard and Company admins individually. For a disposable company set platformCompanyId, platformAdminName, platformAdminEmail and platformAdminPassword locally. Send Create company admin. Copy the returned id to platformAdminId and set platformAdminEnabled to the text false or true before sending Change admin access. Disabling revokes API tokens. Clear local credentials and sign out with folder 21. Default and demo runners stop before this folder.

## 24 • Platform analytics (manual)

Use folder 21 to sign in as a Super Admin. Set platformAnalyticsDays to 7, 30 or 90 and send Daily platform analytics. Check daily row count and UTC date range. Sign out with folder 21. This read is outside both runners.

## 25 • Platform audit logs (manual)

Sign in via folder 21. Send Activity and audit logs. Copy source and id from the same result into platformAuditSource and platformAuditId before sending Audit entry. Both requests are read-only and outside the default and demo runners. Sign out using folder 21.

## 26 • Passwords (manual writes)

Use disposable accounts only and send one request individually after folder 21 login. For your own password set platformCurrentPassword and platformNewPassword locally. Success invalidates all your platform tokens. Update your local login password and sign in again. For company admin reset set platformCompanyId, platformAdminId and companyAdminNewPassword. Clear local secrets after testing. Both runners stop before this folder.

## 27 • Support management (manual writes)

Use a disposable company and sign in individually with folders 00 and 21 for adminToken and superAdminToken. Send folder 27 requests individually in order. Creation saves supportTicketId. Verify the platform reply moves the ticket to in_progress, the resolution appears in company history and reopening returns open. Resolve again before testing platform reopening. Both runners stop before this folder.

## 28 • Employee codes and bulk validation (manual writes)

Use an isolated migrated database. Sign in as a company admin in folder 00. Set directoryBatch to a fresh suffix of 1–30 letters, numbers or hyphens. Set directoryPassword1, directoryPassword2 and directoryPassword3 locally to distinct disposable passwords, each at least 8 characters and at most 72 bytes. Send requests individually in order. Creation saves directoryUserId. The first preview intentionally returns two invalid rows. The second should show two valid rows. Confirm only after checking the preview. The import returns one generated code and one manual code. Check the list and profile and clear local passwords afterwards. Both runners stop before this folder.

## 29 • Change own password (manual writes)

Use a disposable account. Sign in first and set the matching adminToken, managerToken or employeeToken. Set ownCurrentPassword and ownNewPassword locally. Send only the matching request. The bearer token determines whose password changes. Success revokes every API token for that user and clears the selected token and both password variables locally. Update the local login password and sign in again. Both runners stop before this folder.

## 30 • Super Admin monitoring (manual)

Sign in using folder 21. Send both GET requests with superAdminToken. Set platformOverviewPage to 1 initially. Optionally append search or company_id. Check the health response after the overview request to see a timing sample. Neither request requires a company token.

## 31 • Company registration and recovery (manual writes)

Use a disposable database and sign in through folder 21. Set registrationEmail to a unique test address and registrationPassword to a local 12–72 character password. Send registration, check the response and copy only the new company.id to recoveryCompanyId. Clear the password. Send deletion, list deleted companies, then restore. Expect suspended status. Reactivation is separate in folder 22. Keep this folder out of runners.
