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

134 requests cover all 103 registered API routes, including both PUT and PATCH where supported.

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

Folders 09 and 10 are excluded from the full demo. Send those requests individually. Device registration needs a real FCM token for live delivery. Scheduled report downloads can return 404 until enabled and generated. For details see [the frontend integration guide](../FRONTEND_API.md).

If a request fails, check the response message and failed assertion. A 401 usually needs a fresh role login. For 403 or 404 verify the selected user and record ownership. For 409 inspect the previous workflow state. For 422 inspect the field errors.