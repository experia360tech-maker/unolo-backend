# Frontend API guide · Backend modules

Local HTTP checks used disposable SQLite data. Examples use Bash cURL syntax. Set `BASE_URL` to the server URL without a trailing slash, for example `http://localhost:8000`. Use a test account for `EMAIL` and `PASSWORD`.

| Screen or action | API | When to call |
| --- | --- | --- |
| Sign in | POST /api/v1/login | Submit credentials once |
| App startup or My Profile | GET /api/v1/me | Restore a signed-in session or refresh profile details |
| Change own password | PATCH /api/v1/change-password | Submit from account settings and sign in again after success |
| Sign out | POST /api/v1/logout | Revoke the current bearer token before clearing it locally |

## API health

GET /api/v1/health requires no authentication. HTTP 200 with `{"status":"ok"}` means the API answered and a database query succeeded. HTTP 503 with `{"status":"unavailable"}` indicates the database check failed. This check excludes Firebase, scheduled jobs and migration status.

```bash
curl -i "$BASE_URL/api/v1/health" -H 'Accept: application/json'
```

## Sign in

Email and password are required. Device name is optional and limited to 100 characters. A successful response returns HTTP 200 with `token` and `user`. Store the token securely and use its value as `TOKEN` below. Invalid input, incorrect credentials or an inactive account return 422. Display the field messages from `errors`.

```bash
curl -i "$BASE_URL/api/v1/login" \
  -H 'Accept: application/json' \
  --data-urlencode "email=$EMAIL" \
  --data-urlencode "password=$PASSWORD" \
  --data-urlencode 'device_name=employee-mobile'
```

## My Profile

HTTP 200 returns the user directly. Read `role` and `employee` at the top level. If `employee` is null, show that no employee profile is linked. Otherwise use `employee_code`, `department`, `designation` and `phone` from that object. On 401, clear the invalid token and return to sign-in.

```bash
curl -i "$BASE_URL/api/v1/me" \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $TOKEN"
```

## Change own password

PATCH `/api/v1/change-password` uses the signed-in company admin, manager or employee Bearer token, including accounts with custom roles. Only the authenticated account can be changed. Send current_password, password and password_confirmation. The new password must differ from the current password, contain at least 8 characters, fit within 72 bytes and match the confirmation. Do not send an account ID.

HTTP 200 returns `{"message":"Password changed successfully. Please sign in again."}`. All API tokens for this account are revoked, including the calling token. Clear the saved token and return to sign-in. HTTP 401 means missing or invalid authentication, 403 means unavailable account or company access, 422 provides field errors including an incorrect current password, and 429 means the five requests per minute limit was reached.

Use a disposable account with TOKEN, PASSWORD and NEW_PASSWORD set locally.

```bash
curl -i -X PATCH "$BASE_URL/api/v1/change-password" \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" \
  --data-urlencode "current_password=$PASSWORD" \
  --data-urlencode "password=$NEW_PASSWORD" \
  --data-urlencode "password_confirmation=$NEW_PASSWORD"
```

## Sign out

No request body is required. HTTP 200 confirms logout. A 401 means the session is already invalid. Clear the local token in either case. To verify revocation during testing, repeat the profile request with the old token and expect 401.

```bash
curl -i -X POST "$BASE_URL/api/v1/logout" \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $TOKEN"
```

## Company settings

Use the sign-in token above before logout. All active users can read their company. Only admins can rename it. Both calls return the company record with HTTP 200. The name must be 1–160 characters.

```bash
curl -i "$BASE_URL/api/v1/company" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i -X PATCH "$BASE_URL/api/v1/company" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'name=North'
```

## Team settings and employee form dropdown

Admins only. List teams in pages of 50 using the data array. Create returns 201. Use the returned id as TEAM_ID. Rename returns 200. Team names must be unique within the company and at most 100 characters.

```bash
curl -i "$BASE_URL/api/v1/teams?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/teams" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'name=Sales'
curl -i -X PATCH "$BASE_URL/api/v1/teams/$TEAM_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'name=North'
```

## Employee directory, hierarchy and detail

Admins see all company users. Managers see themselves and direct reports. Employees see themselves. Read data, current_page and last_page from the list. Use the top-level user id as USER_ID throughout. The nested employee profile can be null. Link each employee.manager_id to the corresponding user id. Load all relevant pages before drawing the hierarchy.

Optional exact filters include team_id, manager_id, department and designation. Both calls return 200. Detail returns a single user. Each user includes id, name, email, role and is_active. When present, employee includes employee_code, phone, department, designation, team_id, team_name, manager_id, manager_name, joining_date and status. Missing team and manager names are null.

```bash
curl -i "$BASE_URL/api/v1/employees?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/employees/$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

## Add and edit employee

Admins only. POST /api/v1/employees requires name (up to 160 characters), globally unique email (up to 255) and password (8 or more characters, at most 72 bytes). Omit employee_code or send null or a blank value to generate EMP-0001, EMP-0002 and so on per company. A supplied code can have up to 50 characters and must be unused in the company, including retired codes. Codes are compared without regard to case. The same code can be used by a different company. The assigned code is returned in employee.employee_code. Set NEW_PASSWORD to a disposable password for testing. Create returns 201 with the user and employee profile. Use its id as USER_ID.

```bash
curl -i "$BASE_URL/api/v1/employees" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d 'name=Demo&email=demo%40example.test&role=employee' \
  --data-urlencode "password=$NEW_PASSWORD" -d "team_id=$TEAM_ID"
```

PATCH returns 200. Send only changed fields. Omitting employee_code or sending a blank or null value keeps the existing code or generates one for a first profile. Changing a code retires the old one. Optional fields include phone, joining_date (YYYY-MM-DD), department and designation (free text), team_id and manager_id. Send null to clear optional fields. Choose MANAGER_ID from active managers or admins in this company. Role values are employee (default), manager and admin.

```bash
curl -i -X PATCH "$BASE_URL/api/v1/employees/$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d "manager_id=$MANAGER_ID&department=Sales&designation=Executive"
```

## Disable or reactivate an account

Admins only. Reassign reports before disabling or demoting a manager. Admins cannot disable or demote themselves. Use status=active to restore login. Disabling, changing role or resetting a password revokes existing API tokens.

```bash
curl -i -X PATCH "$BASE_URL/api/v1/employees/$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'status=inactive'
```

## Bulk registration

Company admins can send 1–100 rows as a JSON list under employees. Use the create fields above. Each row can omit employee_code or supply its own. Use a separate password for each account. Send JSON after converting the file. Neither endpoint accepts a file upload.

| Screen action | Endpoint | Outcome |
| --- | --- | --- |
| Check rows | POST /api/v1/employees/import/validate | HTTP 200 with total, valid, invalid and errors. Each error includes row (1-based), field and message. A row with multiple errors counts once. No records or codes are created. |
| Confirm import | POST /api/v1/employees/import | Revalidates all rows. HTTP 201 returns message, total, imported, ids and employees (id, employee_code, name) in input order. Any error rolls back all rows. HTTP 422 uses zero-based field paths such as employees.0.email. |

Both requests return 422 for a missing, empty, oversized or non-list employees field. Preview reports missing fields, invalid passwords, emails, roles, teams and managers, registered emails, reserved codes and repeated emails or manual codes. Within-file duplicates are flagged on later rows. Choose existing teams and active managers or admins from the same company. A successful preview does not reserve an email or code.

Example preview response

```json
{"total":3,"valid":1,"invalid":2,"errors":[{"row":2,"field":"email","message":"Email already exists."},{"row":3,"field":"role","message":"Invalid employee role."}]}
```

Example successful import response

```json
{"message":"Employees imported successfully.","total":2,"imported":2,"ids":[15,16],"employees":[{"id":15,"employee_code":"EMP-0001","name":"Rahul Sharma"},{"id":16,"employee_code":"EMP-0002","name":"Priya Singh"}]}
```

Set FIRST_PASSWORD and SECOND_PASSWORD to unique disposable test values. These examples use jq for JSON encoding. Check the preview before sending the final request.

```bash
BATCH=$(jq -n --arg one "$FIRST_PASSWORD" --arg two "$SECOND_PASSWORD" '{employees:[{name:"Rahul Sharma",email:"rahul@example.test",password:$one,role:"employee",department:"Sales"},{name:"Priya Singh",email:"priya@example.test",password:$two,role:"manager",department:"HR"}]}')
curl -i "$BASE_URL/api/v1/employees/import/validate" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' --data "$BATCH"
curl -i "$BASE_URL/api/v1/employees/import" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' --data "$BATCH"
```

## Remove team

Admin confirmation action. HTTP 204 leaves members unassigned and keeps their accounts.

```bash
curl -i -X DELETE "$BASE_URL/api/v1/teams/$TEAM_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

For all directory calls, prompt sign-in on 401, hide unavailable actions on 403, show a missing or inaccessible record on 404 and display field errors on 422.

## Module 2 — Live GPS tracking

Use BASE_URL and TOKEN from sign-in. The mobile app obtains permission, explains who can see locations, and supplies GPS samples. No external map key is required by these APIs. Stop collection on checkout, permission withdrawal or logout.

### Shift screen and sampling interval

Read settings on sign-in and after a shift change. GET returns checked_in and location_interval_seconds (default 60). Only admins can PATCH the company interval, from 15 to 3600 seconds. Both return 200.

```bash
curl -i "$BASE_URL/api/v1/locations/settings" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i -X PATCH "$BASE_URL/api/v1/locations/settings" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'location_interval_seconds=15'
```

### Circular geofences

Admins can create (201), list (200, 50 per page) and remove (204) company circles. Use the returned id as FENCE_ID. Radius is 10–50000 metres. Create before testing and delete after the trip. Saved events retain the original name.

```bash
curl -i "$BASE_URL/api/v1/locations/geofences" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'latitude=19.0760&longitude=72.8777&radius_m=100&name=Office'
curl -i "$BASE_URL/api/v1/locations/geofences?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Start shift and send GPS samples

Check in once (201). Send only the signed-in user's coordinates. Latitude and longitude are required. Optional accuracy_m is in metres. Optional recorded_at is an ISO 8601 timestamp with offset, defaulting to server time. A point before check-in or in the future returns 422. A closed shift or an out-of-order or too-frequent point returns 409. Refresh settings and wait for a new sample.

```bash
curl -i -X POST "$BASE_URL/api/v1/attendance/check-in" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/locations" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'latitude=19.0760&longitude=72.8777&accuracy_m=10'
```

Wait at least one configured interval before sending the second sample. On 201 read location.step_m and location.events. The first sample inside a circle counts as entry. Later observed changes emit entry or exit with geofence_id and name. Crossings between samples can be missed.

```bash
curl -i "$BASE_URL/api/v1/locations" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'latitude=19.0800&longitude=72.8777'
```

### Live map, last known position and daily timeline

Employees see themselves, managers also see direct reports, and admins see their company. Poll live at the configured interval. Each page contains up to 50 active users. Hide markers when location is null (checked out, missing or older than two intervals). Latest returns the last stored point even after checkout. Treat it as historical. Latest and history default to self when user_id is omitted. USER_ID is the directory user id.

```bash
curl -i "$BASE_URL/api/v1/locations/live?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/locations/latest?user_id=$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/locations/history?user_id=$USER_ID&date=$DAY&timezone=Asia/Kolkata&page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

Set DAY to YYYY-MM-DD. Timezone defaults to UTC. On 200 draw timeline.data in order, 100 samples per page, separating attendance sessions. distance_m covers the entire day across pages. It sums straight-line segments ending that day within each shift. GPS drift affects the estimate. Legacy samples lack computed distances and events.

### End shift and remove a test circle

Stop sampling immediately. Checkout returns 200. Fence removal requires an admin token.

```bash
curl -i -X POST "$BASE_URL/api/v1/attendance/check-out" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i -X DELETE "$BASE_URL/api/v1/locations/geofences/$FENCE_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

## Module 3 — Attendance management

Use BASE_URL from the sign-in guide. TOKEN identifies the employee, ADMIN_TOKEN a company admin, and REVIEWER_TOKEN a different admin or the employee's direct manager. For read operations use the token of the signed-in viewer. Employee reads cover self, managers can also read direct reports, and admins can read company members. USER_ID is the directory user id.

### Roster and shift assignment

Set DAY and END_DAY to YYYY-MM-DD. The roster uses Asia/Kolkata. GET returns 50 shifts per page, optionally filtered by user_id. Timestamps in the shift response are UTC. For an overnight shift, include the previous date when loading today's roster.

```bash
curl -i "$BASE_URL/api/v1/attendance/shifts?from=$DAY&to=$END_DAY&user_id=$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

Admin POST assigns one shift per employee and local start date (201). Repeat with all fields to replace an unused assignment (200). Save id as SHIFT_ID. An end earlier than start means next day. Overlapping, past or used shifts return 409. DELETE removes an unused assignment (204).

```bash
curl -i "$BASE_URL/api/v1/attendance/shifts" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' \
  -d "user_id=$USER_ID&work_date=$DAY&start=09:00&end=18:00" \
  -d "grace_minutes=10&full_minutes=480&half_minutes=240&require_photo=1&geofence_id=$FENCE_ID"
```

Start and end use HH:mm. Optional grace_minutes defaults to 0, full_minutes to scheduled duration, half_minutes to half the full threshold rounded down. Omit require_photo and geofence_id for unrestricted punches. A shift copies the selected Module 2 circle. Later fence deletion does not remove the shift restriction. Replace the shift before use to change it.

```bash
curl -i -X DELETE "$BASE_URL/api/v1/attendance/shifts/$SHIFT_ID" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json'
```

### Punch screen

Check in once (201) and check out once (200). Save attendance.id as ATTENDANCE_ID. The server records the time. Send coordinates together. If required, submit a JPEG or PNG up to 2 MiB at both punches. PHOTO_PATH points to a local photo. Optional note accepts up to 1000 characters. Unscheduled punches remain available. The same shift restrictions apply at checkout.

```bash
curl -i "$BASE_URL/api/v1/attendance/check-in" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F 'latitude=19.0760' -F 'longitude=72.8777' -F "photo=@$PHOTO_PATH" -F 'note=Starting shift'
curl -i "$BASE_URL/api/v1/attendance/check-out" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F 'latitude=19.0760' -F 'longitude=72.8777' -F "photo=@$PHOTO_PATH"
```

On duplicate check-in (409), restore the returned open attendance. On 422 display the message or field errors for missing checkout session, photo or GPS requirements. Follow Module 2 for sending GPS samples between punches.

### Attendance history and photo viewer

History defaults to self and returns 20 records per page. Read worked_minutes, has_check_in_photo and has_check_out_photo. Download a photo only when present. Use check_in or check_out as the final path segment. The response contains private image bytes. Do not put tokens in URLs or persist shared copies.

```bash
curl -i "$BASE_URL/api/v1/attendance?user_id=$USER_ID&page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -sS --fail "$BASE_URL/api/v1/attendance/$ATTENDANCE_ID/photos/check_in" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -o attendance-photo
```

### Daily report

GET returns 50 users per page. Omit user_id for all visible users. Read first_in, last_out, worked_minutes, late_minutes after grace, early_minutes and status. Status values are scheduled, absent, on_leave, unscheduled, working, short_day, half_day and full_day. Breaks between sessions are excluded. Overnight shifts count on their start date. Unscheduled sessions count on the local punch-in date with 480 and 240 minute thresholds. Open sessions show elapsed time.

```bash
curl -i "$BASE_URL/api/v1/attendance/report?date=$DAY&user_id=$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Correction request and approval inbox

Employees submit both corrected times for their own existing session, including missed checkout. Use UTC strings in YYYY-MM-DD HH:mm:ss format for IN_UTC and OUT_UTC. Keep the original India check-in date. Duration must be positive and at most 24 hours, ending by now. Save the 201 response id as CORRECTION_ID. A pending request does not change the session.

```bash
curl -i "$BASE_URL/api/v1/attendance/$ATTENDANCE_ID/corrections" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  --data-urlencode "check_in_at=$IN_UTC" --data-urlencode "check_out_at=$OUT_UTC" --data-urlencode 'reason=Missed checkout'
curl -i "$BASE_URL/api/v1/attendance/corrections?status=pending" -H "Authorization: Bearer $REVIEWER_TOKEN" -H 'Accept: application/json'
```

Inbox results include original and requested UTC times, 25 per page. Omit status for all decisions. Choose one PATCH. Self-review is forbidden. Rejection requires review_note. After approval refresh history, GPS settings and daily report. HTTP 409 indicates a duplicate, stale review, overlapping session or excluded GPS sample. If a session changed, reject the stale request before resubmission.

```bash
curl -i -X PATCH "$BASE_URL/api/v1/attendance/corrections/$CORRECTION_ID" -H "Authorization: Bearer $REVIEWER_TOKEN" -H 'Accept: application/json' -d 'status=approved'
curl -i -X PATCH "$BASE_URL/api/v1/attendance/corrections/$CORRECTION_ID" -H "Authorization: Bearer $REVIEWER_TOKEN" -H 'Accept: application/json' -d 'status=rejected&review_note=Please+verify+times'
```

## Module 4 — Leave management

Use BASE_URL from sign-in. TOKEN is the requesting employee's bearer token. MANAGER_TOKEN belongs to their reporting manager and ADMIN_TOKEN to another company admin. Use separate accounts. All dates use YYYY-MM-DD. Company visibility follows the employee directory.

### Leave policy settings

Admins create a company type (201). Save id as POLICY_ID. PATCH changes the allowance, active flag or approval mode (200). The type name is fixed and stored in lowercase. Set active=0 to stop new applications. Changes apply to new requests. Existing requests retain their approval stage and continue to count against the current allowance.

```bash
curl -i "$BASE_URL/api/v1/leaves/policies" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' \
  -d 'leave_type=annual&annual_days=10&two_step=1'
curl -i -X PATCH "$BASE_URL/api/v1/leaves/policies/$POLICY_ID" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' \
  -d 'annual_days=12&active=1'
```

Annual allowance is 1–366 calendar days per person. Two-step approval requires an active reporting manager and a separate active admin. With two_step=0 (default), a direct manager or company admin can make the final decision. Nobody can review their own request.

### Application form and balance card

Load the policy array and display active types only. An empty array allows free-text types with single approval and no tracked quota. Creating the first policy restricts new requests to active types. GET balances returns approved_days, pending_days and available_days per configured type. Year defaults to the current India calendar year. Add user_id to read a visible employee's balance.

```bash
curl -i "$BASE_URL/api/v1/leaves/policies" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/leaves/balances?year=2027" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/leaves" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d 'leave_type=annual&start_date=2027-03-01&end_date=2027-03-02' --data-urlencode 'reason=Family'
```

Submit the type and both dates. Reason is optional. Save the 201 response id as LEAVE_ID. Both endpoints of the date range count, including weekends and holidays. Requests may span up to 366 days. Each calendar year reserves its own portion, without carryover. Refresh balances after submission and every decision.

### My leave, review inbox and request details

GET list defaults to the signed-in user's history. Use scope=team for visible users including self, or user_id for one person. The list returns 20 records per page. Filter status by pending, approved, rejected or cancelled. The detail response includes days and actions with actor ids, timestamps and notes.

```bash
curl -i "$BASE_URL/api/v1/leaves?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/leaves/$LEAVE_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/leaves?scope=team&status=pending" -H "Authorization: Bearer $MANAGER_TOKEN" -H 'Accept: application/json'
```

### Review actions

Show review actions only for eligible reviewers. For stage=manager the assigned manager acts first. Approval returns pending with stage=admin. A different admin approves next. For stage=single or legacy pending rows with null stage, use just one eligible reviewer. Rejection at either step requires review_note and releases the reservation. Run the rejection example only on a separate pending request with the appropriate reviewer token.

```bash
curl -i -X PATCH "$BASE_URL/api/v1/leaves/$LEAVE_ID/review" -H "Authorization: Bearer $MANAGER_TOKEN" -H 'Accept: application/json' -d 'status=approved'
curl -i -X PATCH "$BASE_URL/api/v1/leaves/$LEAVE_ID/review" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' -d 'status=approved'
curl -i -X PATCH "$BASE_URL/api/v1/leaves/$LEAVE_ID/review" -H "Authorization: Bearer $MANAGER_TOKEN" -H 'Accept: application/json' -d 'status=rejected' --data-urlencode 'review_note=Please reschedule'
```

### Approved calendar and cancellation

GET calendar includes approved requests overlapping the range, 100 per page. Match user_id with directory names. The calendar omits reasons. Attendance reports show on_leave when approved leave covers the date and no punches exist. Actual punches take precedence.

```bash
curl -i "$BASE_URL/api/v1/leaves/calendar?from=2027-03-01&to=2027-03-31" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i -X POST "$BASE_URL/api/v1/leaves/$LEAVE_ID/cancel" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' --data-urlencode 'note=Plans changed'
```

Owners can cancel pending requests and approved leave before the start date in India. Admins can also cancel started or past approved leave for their company. Success returns 200 and restores the days. On 409 display the returned message for overlapping dates, insufficient balance, missing reviewers or conflicting state. Use 422 for field errors, 403 for prohibited actions and 404 for unavailable records.

## Module 5 — Task management

Use BASE_URL from sign-in. TOKEN belongs to the assignee. LEAD_TOKEN belongs to a manager or company admin. Use top-level user ids from the directory. Managers can assign to themselves or active direct reports. Admins can assign to active company members. Employees see their own assignments.

### Create task and bulk assignment

POST returns 201. Save the returned id as TASK_ID. Only title and assigned_to are required. Optional description accepts 10000 characters. Priority defaults to normal and also accepts low, high or urgent. Use ISO 8601 timestamps with offsets for scheduled_at and due_at. The deadline must be at or after the start. Omit scheduling fields for an immediately available task without a deadline.

This example uses an existing Module 2 circle, one required form field, an attachment and an OTP. Use a test circle centred at the sample coordinates or supply coordinates inside your own circle. The task stores a copy of the circle when assigned.

```bash
curl -i "$BASE_URL/api/v1/tasks" -H "Authorization: Bearer $LEAD_TOKEN" -H 'Accept: application/json' \
  -d "title=Inspect+outlet&assigned_to=$USER_ID&priority=high&geofence_id=$FENCE_ID" \
  -d 'require_proof=1&require_otp=1' \
  -d 'fields[0][key]=count&fields[0][label]=Stock&fields[0][type]=number&fields[0][required]=1'
```

Bulk POST accepts the same task fields with 1–100 distinct assigned_to ids. It returns a tasks array in input order. If any assignment fails, none are created. Set START and DUE to the desired timestamps.

```bash
curl -i "$BASE_URL/api/v1/tasks/bulk" -H "Authorization: Bearer $LEAD_TOKEN" -H 'Accept: application/json' \
  -d "title=Visit+outlet&assigned_to[]=$USER_ID&assigned_to[]=$SECOND_USER_ID" \
  --data-urlencode "scheduled_at=$START" --data-urlencode "due_at=$DUE"
```

### My tasks, team queue and detail

GET returns 20 tasks per page. Default scope is mine. Use scope=team for all visible assignments, or assigned_to for one visible user. Optional status and priority filters narrow the queue. GET detail returns one task with fields, fence, require_proof, require_otp, overdue and has_proof.

```bash
curl -i "$BASE_URL/api/v1/tasks?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/tasks?scope=team&status=pending&priority=high" -H "Authorization: Bearer $LEAD_TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/tasks/$TASK_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Start, reset or cancel an open assignment

Use PATCH or PUT with status pending, in_progress, cancelled or completed. Start and completion are blocked until scheduled_at. Completed and cancelled tasks are final. Use the completion endpoint below for multipart submissions. Status updates enforce the same completion requirements.

```bash
curl -i -X PATCH "$BASE_URL/api/v1/tasks/$TASK_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'status=in_progress'
```

### Supervisor verification

Only when require_otp is true, a visible manager or admin other than the assignee requests the code. A self-assigned task requires another admin. Read otp and expires_at from the 200 response. Share the six-digit code directly with the assignee after verification. No SMS is sent. Do not log or cache the code. A new code replaces the previous one. Reissue is available after 60 seconds. Codes expire in 10 minutes and lock after five incorrect attempts.

```bash
curl -i -X POST "$BASE_URL/api/v1/tasks/$TASK_ID/otp" -H "Authorization: Bearer $LEAD_TOKEN" -H 'Accept: application/json'
```

### Completion form and evidence viewer

Render up to 30 fields by label and type. Keys start with a lowercase letter and contain up to 40 lowercase letters, digits or underscores. Send answers by declared key only. Text accepts 2000 characters, number accepts numeric input and boolean accepts 1 or 0. Respect each required flag. Send coordinates together. When fence is present the server checks the submitted point against the circle.

Use the assignee token for restricted tasks. Set PROOF_PATH to a JPEG, PNG or PDF up to 5 MiB. Omit unused fields for simpler tasks. On 200 refresh the task and alerts. If has_proof is true, authorized viewers can download the private attachment.

```bash
curl -i "$BASE_URL/api/v1/tasks/$TASK_ID/complete" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "proof=@$PROOF_PATH" -F "otp=$OTP" -F 'answers[count]=42' -F 'latitude=19.0760' -F 'longitude=72.8777'
curl -sS --fail "$BASE_URL/api/v1/tasks/$TASK_ID/proof" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -o task-proof
```

### Overdue alerts and performance report

Poll alerts for open tasks past due, earliest deadline first. Use total for the badge and data for rows. The report groups tasks by assigned_to, 50 assignees per page. Optional from and to filter task creation dates inclusively in UTC. Omit both for all dates. Counts include total, pending, in_progress, cancelled, completed, on_time, completed_late and overdue_count. Completed tasks without deadlines only contribute to completed and total.

```bash
curl -i "$BASE_URL/api/v1/tasks/alerts" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/tasks/report?scope=team&from=$DAY&to=$END_DAY" -H "Authorization: Bearer $LEAD_TOKEN" -H 'Accept: application/json'
```

On 401 sign in again. On 403 hide unauthorized actions. On 404 refresh unavailable records. On 409 check schedule, closed status or code expiry. Map 422 errors to form fields. On 429 wait for reissue or request a new code from the supervisor.

## Module 6 — Customer and client management

Use BASE_URL and TOKEN from sign-in. LEAD_TOKEN is a manager or company admin's token. USER_ID is the top-level directory id of the employee using TOKEN. Employees access clients they own, managers also access clients owned by direct reports, and admins access company clients. Plans, customer visit history, photos and activity follow client visibility.

### Add and edit a customer

POST requires name and returns 201. Save id as CLIENT_ID. The owner defaults to the caller. At creation, select an active user within the caller's directory scope to assign ownership. Existing clients default to their original creator. PATCH or PUT updates profile fields but cannot change ownership.

```bash
curl -i "$BASE_URL/api/v1/clients" -H "Authorization: Bearer $LEAD_TOKEN" -H 'Accept: application/json' \
  -d "owner_id=$USER_ID&name=Outlet&company=Demo&address=Mumbai" \
  -d 'latitude=19.0760&longitude=72.8777&visit_radius_m=100&custom_fields[category]=Retail'
curl -i -X PATCH "$BASE_URL/api/v1/clients/$CLIENT_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  --data-urlencode 'phone=9999999999' --data-urlencode 'email=contact@example.test' --data-urlencode 'notes=Call before visiting'
```

A location needs both coordinates. Only managers and admins can set a check-in radius of 10–50000 metres, clear it with null, or move a protected location. Omit visit_radius_m for unrestricted check-in. Sending custom_fields replaces the whole collection. Use up to 40 keys beginning with a letter, followed by letters, digits or underscores, at most 50 characters per key. Values are text up to 500 characters or null.

### Directory, customer detail and map

GET list returns 20 rows per page. Search name, company, phone or email with q. Filter by owner_id. Map results use the same filters, exclude missing locations and return 100 points per page. Use each point's id to load the profile. No map service is called by the backend.

```bash
curl -i "$BASE_URL/api/v1/clients?q=Outlet&page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/clients/$CLIENT_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/clients/map?owner_id=$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Meetings, visit planning and follow-ups

Set WHEN and NEW_TIME to future ISO 8601 timestamps with offsets. POST returns 201. Save id as PLAN_ID. Type can be visit, meeting or follow_up. Use the client owner's calendar. GET returns 30 plans per page in time order. Optional filters include client_id, type, status and paired from and to dates (YYYY-MM-DD, inclusive UTC).

```bash
curl -i "$BASE_URL/api/v1/clients/$CLIENT_ID/plans" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d 'type=visit' --data-urlencode "scheduled_at=$WHEN" --data-urlencode 'notes=Review stock'
curl -i "$BASE_URL/api/v1/client-plans?client_id=$CLIENT_ID&status=scheduled" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i -X PATCH "$BASE_URL/api/v1/client-plans/$PLAN_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' --data-urlencode "scheduled_at=$NEW_TIME"
```

PATCH a scheduled plan with status=cancelled to cancel it. Meetings and follow-ups also accept status=completed. A visit plan completes at successful check-in using plan_id. The planned time is a reminder, so early check-in is allowed. Closed plans cannot be reused.

### Customer visit check-in and checkout

Use current device coordinates. The sample assumes the client location above. Omit plan_id for an unplanned visit. Optional photo is JPEG or PNG up to 5 MiB. PHOTO_PATH is a local file. A 201 response includes id (VISIT_ID), distance_m when both locations are known, geo_verified, verified_radius_m and has_photo. Only a successful radius check sets geo_verified. The server compares submitted coordinates to the saved location.

```bash
curl -i "$BASE_URL/api/v1/visits" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "client_id=$CLIENT_ID" -F "plan_id=$PLAN_ID" -F 'latitude=19.0760' -F 'longitude=72.8777' \
  -F "photo=@$PHOTO_PATH" -F 'notes=Arrived'
curl -i -X POST "$BASE_URL/api/v1/visits/$VISIT_ID/check-out" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' --data-urlencode 'outcome=Requested quote'
```

Only the original visitor can check out. The response includes check_out_at. Optional notes and outcome replace the corresponding stored values. To schedule the next contact, use the plans endpoint again with type=follow_up.

### Visit history, private photos and activity feed

GET visits defaults to the viewer's visits. Use scope=team for visible customer visits or client_id for one customer's history, 20 per page. Only fetch the image when has_photo is true. Keep downloaded photos private. The activity feed returns 30 entries per page, newest first. Use event to interpret record_id as a client, plan or visit id. Activity times are UTC.

```bash
curl -i "$BASE_URL/api/v1/visits?client_id=$CLIENT_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/visits/$VISIT_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -sS --fail "$BASE_URL/api/v1/visits/$VISIT_ID/photo" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -o visit-photo
curl -i "$BASE_URL/api/v1/clients/$CLIENT_ID/activity" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

On 401 prompt sign-in. On 403 disable protected location changes. On 404 refresh unavailable items. On 409 reload closed plans or visits. On 422 show field messages, including errors.latitude for missing or out-of-range check-in coordinates.

## Module 7 — Beat planning and route management

Admins plan for active employees in their company. Managers plan for active direct reports. Employees see their own routes and check in at their own stops. Use a supervisor token in `PLANNER` and the assigned employee token in `EMPLOYEE`. Dates use Asia/Kolkata.

| Screen or action | API | Outcome |
| --- | --- | --- |
| Assign route | POST /api/v1/beats | 201 with one entry per date in data, earliest first |
| Daily schedule | GET /api/v1/beats | 200 with 30 routes per page, including cancelled routes |
| Route map and progress | GET /api/v1/beats/{id} | 200 with ordered stops and actual check-ins |
| Complete stop | POST /api/v1/visits | 201 with the visit, including its id for normal checkout |
| Cancel one occurrence | POST /api/v1/beats/{id}/cancel | 200 with cancelled_at for an unstarted route |

### Plan a route

Send name (1–150 characters), user_id (employee user ID), work_date (today or later, YYYY-MM-DD) and client_ids (1–50 distinct mapped customers owned by the employee). Set optimize to true to keep the first stop and then select the nearest remaining customer by straight-line distance. Omit it to keep input order. For repeats send both repeat (daily or weekly) and occurrences (2–31 including the first day). Omit both for a single day. Only one uncancelled route per employee per day is allowed. Any conflict rejects all dates.

```bash
curl -i "$BASE_URL/api/v1/beats" -H "Authorization: Bearer $PLANNER" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d "{\"name\":\"Central\",\"user_id\":$USER_ID,\"work_date\":\"$TODAY\",\"client_ids\":[$CLIENT_ID,$SECOND_CLIENT_ID],\"optimize\":true,\"repeat\":\"weekly\",\"occurrences\":2}"
```

Use the first returned id as BEAT_ID and the second as FUTURE_BEAT_ID. Schedule filters work_date and user_id are optional. Show cancelled_at first, then compare completed_count with stops_count in the list or the number of stops in detail.

```bash
curl -i "$BASE_URL/api/v1/beats?work_date=$TODAY" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/beats/$BEAT_ID" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
```

### Check in and review progress

Send beat_id with client_id on today's visit. Normal CRM radius and coordinate rules apply. Stops can be visited out of order. A visit without beat_id does not change route progress. Each completed stop has visit_id and visit.check_in_at. Compare position and saved stop coordinates with actual_client_ids in check-in order and visit coordinates.

planned_m and actual_m sum straight-line distances between successive planned stops and successive recorded check-ins respectively. Missing check-in coordinates make actual_m null. Neither includes travel to the first stop or a return leg. day_gps_m covers all employee GPS steps for that calendar day, including unrelated trips, and is null without measured steps.

```bash
curl -i "$BASE_URL/api/v1/visits" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' \
  -d "beat_id=$BEAT_ID&client_id=$CLIENT_ID&latitude=$LAT&longitude=$LNG"
curl -i "$BASE_URL/api/v1/beats/$BEAT_ID" -H "Authorization: Bearer $PLANNER" -H 'Accept: application/json'
curl -i -X POST "$BASE_URL/api/v1/beats/$FUTURE_BEAT_ID/cancel" -H "Authorization: Bearer $PLANNER" -H 'Accept: application/json'
```

To replace an unstarted route, cancel that date and create a new route. Other occurrences stay unchanged. Expect 401 for missing login, 403 for employee planning, 404 for unavailable routes, assignees or stops, 409 for schedule conflicts, duplicate stops at check-in, wrong-day punches or invalid cancellation, and 422 for invalid fields, unmapped or unowned customers or failed radius checks.

## Module 12 — Dashboard and reports

Use BASE_URL and TOKEN from sign-in. DAY and END_DAY are inclusive YYYY-MM-DD dates in Asia/Kolkata. USER_ID is the directory user id. No request body is needed for these GET endpoints.

### Dashboard cards

Call dashboard on app entry and when the viewer changes date or employee. Omit date for today. Use scope=mine for personal cards. The default team view includes self for employees, self and direct reports for managers, and company staff for admins. Admin accounts without an employee profile are omitted from team totals. Use user_id to filter to one visible account. These filters also apply to performance and export.

```bash
curl -i "$BASE_URL/api/v1/dashboard" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/dashboard?scope=mine&date=$DAY" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/dashboard?user_id=$USER_ID&date=$DAY" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

| Response group | Where to display it | Meaning |
| --- | --- | --- |
| employees | Directory totals | Current total, active and inactive account counts |
| current | Live indicators | working counts distinct open sessions by person. live_locations counts fresh positions. open_tasks and overdue_tasks include older outstanding work. |
| daily | Selected day | Active staff only. present_days, absent_days, leave_days, scheduled_days and unscheduled_days count people. Also includes minutes worked, late and early counts, travel metres, visit count, task and expense totals. |

Current indicators remain live even for a past date. Use the existing live endpoint for map points. It returns active visible accounts including admin accounts. Match the selected employee scope and hide null locations. A point expires after two sampling intervals or checkout. Use attendance/report for the daily employee breakdown and locations/history for a selected employee's timeline.

```bash
curl -i "$BASE_URL/api/v1/locations/live?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/attendance/report?date=$DAY" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/locations/history?user_id=$USER_ID&date=$DAY&timezone=Asia/Kolkata" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Employee performance table

Provide from and to for up to 31 calendar days. Use the same date twice for a single day. Read data, current_page and last_page. Pages contain up to 50 people, including inactive accounts so prior work remains accessible. The active flag shows the current account state.

```bash
curl -i "$BASE_URL/api/v1/reports/performance?from=$DAY&to=$END_DAY&page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/reports/performance?from=$DAY&to=$END_DAY&user_id=$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

- Attendance uses shift start dates and excludes breaks. A scheduled absence is counted only after shift end. Actual punches take precedence over leave. attendance_status is null for multi-day ranges.
- Tasks are grouped by creation date in India time with their current status. completion_percent excludes cancellations from the denominator. Display a dash for null when there are no eligible tasks. A task without a due date is excluded from on-time and late counts.
- GPS and visits use recording and check-in times. Convert distance_m to kilometres for display. last_ping_utc is historical. customers_visited counts distinct customers per person.
- Expense totals use expense_date and include submitted amounts across statuses. Use expense_approved for approved amounts. Amounts use the same currency as the underlying claims.

### Sales, collections and achievement

Dashboard daily totals, performance rows and both export formats include these fields. Amounts are integer INR paise. Scheduled CSVs use the same columns on the next successful run.

| Fields | Meaning |
| --- | --- |
| order_count, order_subtotal_paise, order_discount_paise, sales_paise | Orders booked in the selected range, credited to the order owner. Sales are after discounts. |
| order_paid_paise, order_balance_paise | Current payments and outstanding balance on those orders, including later payments |
| collections_paise | Payments recorded in the selected range, credited to the collector regardless of order date |

Dashboard daily.targets contains sales_paise, collections_paise and visits. Each includes employees (count with a daily goal), target (sum of goals), actual (their combined performance) and achievement_percent (100 × actual / target, null without goals). These totals use active visible employees. For separately assigned team goals use the admin team summaries in Module 10.

Performance and exports show target_period as daily for one day, weekly for Monday through Sunday and monthly for a full calendar month. Other ranges keep actuals and leave target fields null or blank. Match sales_target_paise, collections_target_paise and visits_target with sales_achievement_percent, collections_achievement_percent and visits_achievement_percent. Missing goals have no percentage. Results can exceed 100%. The new columns follow expense_rejected.

### Downloads

Use the same scope and dates as the table. Each file includes all matching pages. CSV is UTF-8. The Excel option is an XML Spreadsheet workbook. Keep its .xml extension. Save only successful responses, since errors return JSON.

```bash
curl -fsS "$BASE_URL/api/v1/reports/export?from=$DAY&to=$END_DAY&format=csv" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -o performance.csv
curl -fsS "$BASE_URL/api/v1/reports/export?from=$DAY&to=$END_DAY&format=excel" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -o performance.xml
```

### Latest scheduled report

Only company admins can retrieve the latest private CSV for enabled companies. Check the date columns for the reporting day. A 404 means the schedule is disabled or the first report is unavailable.

```bash
curl -fsS "$BASE_URL/api/v1/reports/daily" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' -o daily-performance.csv
```

Across these endpoints handle 401 by prompting sign-in, 403 by hiding restricted downloads, 404 for unavailable users or files and 422 by showing field validation messages.

## Module 8 — Expense and conveyance management

Use BASE_URL and TOKEN from sign-in. TOKEN belongs to the claimant. MANAGER_TOKEN is the assigned manager's token and ADMIN_TOKEN belongs to a separate company admin. DAY is a YYYY-MM-DD date no later than today in India. Submit amounts and rates in the same currency throughout the company.

### Category settings

Use an admin token to create each category. Save the returned id as POLICY_ID. A category with vehicle_rates calculates claims from distance. Other categories accept a direct amount. Examples below use separate policies for food and travel. Fuel and accommodation can use the same setup as food.

```bash
curl -i "$BASE_URL/api/v1/expenses/policies" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' \
  -d 'category=food&claim_limit=500&daily_limit=1000&require_receipt=1'
curl -i "$BASE_URL/api/v1/expenses/policies" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' \
  -d 'category=travel&vehicle_rates[bike]=5.50&vehicle_rates[car]=10&daily_limit=1500&two_step=1'
curl -i -X PATCH "$BASE_URL/api/v1/expenses/policies/$POLICY_ID" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' -d 'claim_limit=750&active=1'
```

POST returns 201. PATCH returns 200. Category names are lowercase and fixed after creation. Set active=0 to prevent new claims. Omit optional limits when creating an uncapped category. Set them to null to remove a cap. Sending vehicle_rates replaces all rates, with up to 30 lowercase keys. Existing claims keep their recorded rate and approval stage.

### Claim form and receipt upload

Load policies before rendering the form. An empty list permits free-text categories and direct amounts. Once any policy exists, display only active categories. Use claim_limit per submission and daily_limit per employee, category and date. Both pending and approved claims count against the daily cap. Rejection releases the reserved amount.

```bash
curl -i "$BASE_URL/api/v1/expenses/policies" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/expenses" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F 'category=food' -F 'amount=185.50' -F "expense_date=$DAY" -F 'description=Client lunch' -F "receipt=@$RECEIPT_PATH"
```

Amounts must be positive with up to two decimal places. Description is optional. Set RECEIPT_PATH to a JPEG, PNG or PDF up to 5 MiB. Omit the file if optional and unavailable. Save the 201 response id as EXPENSE_ID. Use has_receipt to decide whether to show the authenticated download button.

### Conveyance form

Choose a vehicle from vehicle_rates. Submit one of the following alternatives. Omit amount for both. The API stores distance_km, distance_source and rate_per_km and returns the calculated amount. The first example yields 55.69 at 5.50 per km. Manual distance allows up to three decimal places.

```bash
curl -i "$BASE_URL/api/v1/expenses" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d "category=travel&expense_date=$DAY&vehicle=bike&distance_source=manual&distance_km=10.125"
curl -i "$BASE_URL/api/v1/expenses" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d "category=travel&expense_date=$DAY&vehicle=bike&distance_source=gps"
```

GPS uses the sum of recorded Module 2 segments for that India calendar day at submission. Submit after travel ends. Omit distance_km. Zero recorded distance is invalid. Only one pending or approved GPS claim is allowed per user and date across all categories. Manual distance is self-reported. Reviewers should check for overlapping travel claims.

### Claim history, details and receipts

GET list defaults to the signed-in user's claims, 20 per page. Use scope=team for all visible accounts or user_id for a single employee. Managers see their direct reports and themselves. Admins see their company. Filter by category, status or paired from and to dates. The detail response includes actions, reviewer ids and notes. Keep downloaded receipts private.

```bash
curl -i "$BASE_URL/api/v1/expenses?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/expenses/$EXPENSE_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -fsS "$BASE_URL/api/v1/expenses/$EXPENSE_ID/receipt" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -o receipt
```

### Approval inbox

A single-stage claim (stage single or legacy null) needs one direct manager or company admin decision. For a two-step claim, stage manager requires the assigned manager first. Approval returns status pending with stage admin. A different company admin completes the review. Self-review is forbidden. Use the rejection example instead of approval on a pending claim and supply a reason.

```bash
curl -i "$BASE_URL/api/v1/expenses?scope=team&status=pending" -H "Authorization: Bearer $MANAGER_TOKEN" -H 'Accept: application/json'
curl -i -X PATCH "$BASE_URL/api/v1/expenses/$EXPENSE_ID/review" -H "Authorization: Bearer $MANAGER_TOKEN" -H 'Accept: application/json' -d 'status=approved'
curl -i -X PATCH "$BASE_URL/api/v1/expenses/$EXPENSE_ID/review" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json' -d 'status=approved'
curl -i -X PATCH "$BASE_URL/api/v1/expenses/$EXPENSE_ID/review" -H "Authorization: Bearer $MANAGER_TOKEN" -H 'Accept: application/json' -d 'status=rejected' --data-urlencode 'review_note=Please attach the full bill'
```

### Expense report

Use the same filters as history. GET returns 50 categories per page. Read claim_count, total, approved, pending, rejected and distance_km. Monetary totals are decimal strings. Total includes rejected submissions. Use approved for reimbursement summaries. Approval records a decision only. No payment is initiated.

```bash
curl -i "$BASE_URL/api/v1/expenses/report?scope=team&from=$DAY&to=$END_DAY" -H "Authorization: Bearer $ADMIN_TOKEN" -H 'Accept: application/json'
```

Refresh the inbox and dashboard after a decision. On 401 sign in again. On 403 hide unavailable actions. On 404 reload inaccessible records. On 409 display the conflict message for limits, duplicate GPS claims, unavailable reviewers or closed decisions. On 422 show the returned field errors.

## Module 9 — Sales and order management

All amounts use integer INR paise (100 paise = ₹1). Use ADMIN for an admin bearer token and TOKEN for a signed-in user with access to the customer. Each company has its own catalog. Employees can transact for their own customers, managers for their own and direct reports’ customers, and admins for company customers.

### Catalog and pricing

Everyone in the company can browse the catalog, including inactive entries. Only admins create or edit. GET returns 200 with 50 entries per page. POST returns 201 with the created object. PATCH accepts changed fields and returns 200. Use the returned ids as CATEGORY_ID and PRODUCT_ID.

| Screen | Endpoint | Fields |
| --- | --- | --- |
| Categories | GET or POST /api/v1/product-categories, PATCH /api/v1/product-categories/{id} | Unique name up to 120 characters, optional is_active (default true) |
| Products | GET or POST /api/v1/products, PATCH /api/v1/products/{id} | category_id, unique sku up to 64 characters, name up to 120 characters, price_paise (1–1000000000), optional max_discount_percent (integer 0–100, default 0) and is_active (default true) |

Filter products by category_id. Only products with both is_active and category_active enabled can be ordered. Disable items or categories with is_active false. Historical order lines retain their original prices.

```bash
curl -i "$BASE_URL/api/v1/product-categories" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -d 'name=Tea'
curl -i -X PATCH "$BASE_URL/api/v1/product-categories/$CATEGORY_ID" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -d 'name=Drinks'
curl -i "$BASE_URL/api/v1/product-categories" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/products" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' \
  -d "category_id=$CATEGORY_ID&sku=T1&name=Tea&price_paise=5000&max_discount_percent=10"
curl -i -X PATCH "$BASE_URL/api/v1/products/$PRODUCT_ID" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -d 'price_paise=6000'
curl -i "$BASE_URL/api/v1/products?category_id=$CATEGORY_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Order booking and history

POST /api/v1/orders takes client_id, reference (unique per customer, up to 80 characters) and items (1–50 distinct products). Each item requires product_id and quantity (integer 1–10000). Optional discount_percent defaults to zero and must be a whole percentage within the product limit. Discounts round to the nearest paise per line, half up. The server computes prices and totals. HTTP 201 returns the order with id, user_id (customer owner credited for the sale), booked_by, items, subtotal_paise, discount_paise, total_paise, paid_paise, balance_paise and payment_status. Use id as ORDER_ID.

GET /api/v1/orders returns 30 orders per page. Optional filters include client_id, user_id and a paired from and to date range. GET /api/v1/orders/{id} also returns payments including collected_by. Both return 200. Order bookings and payments appear in CRM activity.

```bash
curl -i "$BASE_URL/api/v1/orders" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d "{\"client_id\":$CLIENT_ID,\"reference\":\"ORD1\",\"items\":[{\"product_id\":$PRODUCT_ID,\"quantity\":2,\"discount_percent\":10}]}"
curl -i "$BASE_URL/api/v1/orders?client_id=$CLIENT_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Payment collection

POST /api/v1/orders/{id}/payments records an already received payment. No funds move through this API. Send positive amount_paise up to the remaining balance, method (cash, upi, card, bank_transfer or cheque) and reference (unique per order, up to 80 characters). Use a receipt identifier for cash. Never send card numbers or banking credentials. HTTP 201 returns payment_id and the updated order. payment_status is unpaid, partial or paid. Reuse the same reference when retrying a submission and refresh order detail after a duplicate response.

```bash
curl -i "$BASE_URL/api/v1/orders/$ORDER_ID/payments" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'amount_paise=5000&method=cash&reference=P1'
curl -i "$BASE_URL/api/v1/orders/$ORDER_ID/payments" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -d 'amount_paise=5800&method=cash&reference=P2'
curl -i "$BASE_URL/api/v1/orders/$ORDER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Sales by employee

GET /api/v1/reports/sales requires from and to (YYYY-MM-DD, inclusive India booking dates). Optional filters are user_id and client_id. HTTP 200 returns totals and employees.data grouped by user_id, 50 employees per page. Each has order_count and subtotal, discount, total, paid and balance amounts in paise. Paid and balance amounts reflect the current state of orders booked in the range, including payments recorded later.

```bash
curl -i "$BASE_URL/api/v1/reports/sales?from=$FROM&to=$TO" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

Expect 401 without authentication, 403 for non-admin catalog writes, 404 for inaccessible or missing customers, orders or edited records, 409 for duplicate transaction references or overpayment, and 422 for invalid fields, unavailable products or excessive discounts.

## Module 10 — Target and performance management

### Set or revise goals

PATCH /api/v1/targets returns 200 with the saved target. Admins can set team and individual goals within their company. Managers can set goals for active direct reports. Individual targets use active user IDs from the employee directory. Admin accounts require an employee profile to receive goals.

Send exactly one of user_id or team_id. Include period (daily, weekly or monthly) and date (YYYY-MM-DD, any day in the period). Dates follow Asia/Kolkata. Weeks run Monday through Sunday. Current and future periods can be edited. Each period has independent goals.

Supply at least one of sales_paise, collections_paise (positive integer INR paise up to 9000000000000000) or visits (1–1000000). Omitted metrics keep their previous values. Send null to clear one. In these examples DAY is today, MANAGER supervises USER_ID and ADMIN manages TEAM_ID.

```bash
curl -i -X PATCH "$BASE_URL/api/v1/targets" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json' \
  -d "user_id=$USER_ID&period=weekly&date=$DAY&sales_paise=10000&collections_paise=10000&visits=5"
curl -i -X PATCH "$BASE_URL/api/v1/targets" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json' \
  -d "user_id=$USER_ID&period=weekly&date=$DAY&visits=10"
curl -i -X PATCH "$BASE_URL/api/v1/targets" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' \
  -d "team_id=$TEAM_ID&period=weekly&date=$DAY&collections_paise=10800&visits=20"
curl -i -X PATCH "$BASE_URL/api/v1/targets" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d "{\"user_id\":$USER_ID,\"period\":\"weekly\",\"date\":\"$DAY\",\"visits\":null}"
```

### My progress, employee comparison and team summaries

GET /api/v1/targets requires period and date. Default scope employees shows employees their own progress, managers themselves and direct reports, and admins company staff. Optional user_id and team_id filters narrow those results. Inactive employees remain visible for past performance. Admin-only scope teams returns company team summaries, optionally filtered by team_id. Team goals are set independently. Team totals use current membership even for past periods. Deleting a team removes its goals.

```bash
curl -i "$BASE_URL/api/v1/targets?period=weekly&date=$DAY" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/targets?period=weekly&date=$DAY&team_id=$TEAM_ID" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/targets?period=weekly&date=$DAY&scope=teams&team_id=$TEAM_ID" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
```

HTTP 200 returns period, starts_on, ends_on and results.data (50 per page). Each row includes name, user_id or team_id, and three metrics. Each metric shows target, actual, achievement_percent (two decimal places at most, can exceed 100) and remaining (minimum zero). Without a goal only actual has a value.

| Metric | Credit and timing |
| --- | --- |
| sales_paise | Order total after discounts credited to the order owner on booking |
| visits | Each CRM check-in credited to the employee who visited |
| collections_paise | Amount credited to the person who recorded each payment on the payment date |

Expect 401 without authentication, 403 for disallowed roles or manager self-assignment, 404 for unavailable subjects on write, 409 for finished periods and 422 for invalid input. Out-of-scope report filters return empty results.

## Module 11 — Sites and geofencing

### Site directory and editor

Admins use the existing company geofences as sites. The returned id is the geofence_id for shifts, tasks and history. POST returns 201. Supply name (up to 100 characters), latitude, longitude and radius_m (10–50000). Optional address accepts up to 2,000 characters. Send null to clear it. Optional site_type accepts office, warehouse, customer or other (default for existing circles). Optional site_group is a shared label of up to 100 characters for a location or business unit. PATCH returns 200 and accepts any of these fields. Send null to clear site_group. GET returns 50 per page with optional exact site_type and site_group filters. DELETE returns 204 and preserves history.

```bash
curl -i "$BASE_URL/api/v1/locations/geofences" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' \
  -d 'name=Depot&site_type=warehouse&site_group=West&latitude=19.076&longitude=72.8777&radius_m=100'
curl -i "$BASE_URL/api/v1/locations/geofences?site_group=West&site_type=warehouse" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -i -X PATCH "$BASE_URL/api/v1/locations/geofences/$FENCE_ID" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -d 'radius_m=150'
```

### Shift restrictions and site history

Assign geofence_id on the Module 3 shift form to restrict both punches. Shifts retain the boundary saved at assignment. Unscheduled punches stay unrestricted. During attendance, send GPS samples as described in Module 2. The first sample inside each circle opens a stay. The first outside sample closes it. Overlapping circles count separately.

GET site-stays returns 200 with 50 stays per page. Employees see their own stays, managers see themselves and direct reports, and admins see company stays. Optional exact filters include user_id, geofence_id, site_type, site_group and date (entry date in Asia/Kolkata, YYYY-MM-DD). Out-of-scope users return an empty list.

```bash
curl -i "$BASE_URL/api/v1/attendance/shifts" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' \
  -d "user_id=$USER_ID&work_date=$WORK_DATE&start=09:00&end=18:00&geofence_id=$FENCE_ID"
curl -i "$BASE_URL/api/v1/locations/site-stays?user_id=$USER_ID&geofence_id=$FENCE_ID&date=$WORK_DATE" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i -X DELETE "$BASE_URL/api/v1/locations/geofences/$FENCE_ID" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
```

Each row includes site labels at entry, attendance_id, user_id, geofence_id and UTC times. duration_seconds estimates time from entered_at to exited_at for end_reason exit. Otherwise it counts only through last_inside_at. A null end_reason means open. checkout, boundary_changed and site_deleted end observation without recording a GPS exit. A single inside sample without an exit gives zero seconds. Gaps between samples can miss crossings. History begins with new samples after migration.

Expect 401 without authentication, 403 for non-admin site management, 404 for missing or inaccessible site edits and 422 for invalid fields or a punch outside the assigned circle.

## Module 13 — Push alerts

Use BASE_URL from sign-in, TOKEN for the signed-in device's Sanctum bearer token and FCM_TOKEN for its Firebase registration token. These tokens serve different purposes. Keep the server service account out of the client app.

### After sign-in or a device token refresh

After notification permission is granted, register the current FCM token. Repeat after each login or token refresh. PUT returns 204 without a body. Repeating the same registration keeps queued deliveries. A new token replaces the current session's old registration. Multiple devices can sign in using separate sessions. Switching accounts on one device moves its registration and drops previous pending alerts.

```bash
curl -i -X PUT "$BASE_URL/api/v1/push/device" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  --data-urlencode "token=$FCM_TOKEN"
```

### Disable alerts or sign out

DELETE returns 204 and removes pending alerts for this session. Logout also removes the registration when it revokes the bearer token. Use DELETE before logout if the user explicitly disables push. On 401 sign in again. On 403 use the device's bearer session. On 422 refresh the FCM registration token.

```bash
curl -i -X DELETE "$BASE_URL/api/v1/push/device" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

### Open a push alert

The server triggers pushes automatically. Only devices registered when the action occurs receive a delivery. Use notification.title and notification.body for display. Read event, delivery_id, record_id and user_id from data as strings. Use delivery_id to ignore repeat delivery. Geofence events also include geofence_id. On tap refresh the record with the current viewer's bearer token. If access changed, handle 403 or 404 without showing cached details.

| Event | Recipient | Screen and record |
| --- | --- | --- |
| task.assigned | Assignee, including each bulk assignment | Task detail using record_id |
| attendance.check_in, attendance.check_out | Employee and direct manager | Attendance history for user_id. Match the attendance record_id. |
| leave.manager_approved, leave.approved, leave.rejected | Applicant | Leave detail using record_id |
| expense.manager_approved, expense.approved, expense.rejected | Claimant | Expense detail using record_id |
| geofence.entry, geofence.exit | Employee and direct manager | GPS history for user_id. Match record_id to the location sample and geofence_id to its event. |

A manager_approved event means final review is pending. Attendance alerts are triggered by successful punches. Geofence alerts use observed entries and exits from Module 2. No coordinates, receipt contents, financial amounts or review notes are included in the push.

Set RECORD_ID and USER_ID from the alert. DAY is the date to load for GPS history in YYYY-MM-DD format. Use the relevant request for the event.

```bash
curl -i "$BASE_URL/api/v1/tasks/$RECORD_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/attendance?user_id=$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/leaves/$RECORD_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/expenses/$RECORD_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/locations/history?user_id=$USER_ID&date=$DAY&timezone=Asia/Kolkata" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

## Module 14 — Payroll

Use active Sanctum accounts. Company admins manage and read company payslips. Managers and employees can only read their own published payslips.

| Screen and action | Endpoint under /api/v1 | Fields and outcome |
| --- | --- | --- |
| Payroll editor, save full draft (admin) | PUT /payslips | Send every field in the example. Use the user ID returned by GET /employees and YYYY-MM. Version 0 creates (201), current version replaces (200). One slip per employee per month. |
| Payroll review, publish (admin) | POST /payslips/{id}/publish | Send the reviewed version. Returns 200 with published_at and published_by. Publication is final. |
| Payslip history | GET /payslips | Optional month, user_id and page. Returns 25 per page, newest month first. |
| Payslip detail | GET /payslips/{id} | Returns JSON with employee name and code, inputs, calculated amounts and version. Null published_at means draft. |

Send INR amounts as integer paise from 0 to 9999999999. Enter approved overtime in minutes (0–44640) with a positive hourly rate if overtime is worked. Overtime pay rounds to the nearest paise, halves up. Gross equals base plus overtime and incentives. Net equals gross minus deductions. Enter zero for unused amounts. Attendance, leave and tax adjustments are manual.

Each save or publication increments version. Reload on 409 (stale version or already published). Other outcomes include 401 for missing authentication, 403 for forbidden writes, 404 for missing or inaccessible records and 422 for invalid fields or negative net pay.

Set ADMIN and EMPLOYEE to the respective bearer tokens. Replace example user ID 2, slip ID 1 and version 1 with actual values. Review the saved amount before publishing.

```sh
API=http://127.0.0.1:8000/api/v1/payslips
curl -sS -X PUT "$API" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"user_id":2,"month":"2026-12","version":0,"base_paise":3000000,"overtime_minutes":90,"hourly_rate_paise":20001,"incentives_paise":50000,"deductions_paise":100000}'
curl -sS -X POST "$API/1/publish" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"version":1}'
curl -sS "$API?month=2026-12" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS "$API/1" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
```

## Module 15 — Inventory

Company admins manage inventory. Managers can read company warehouses, stock, low-stock alerts and history. Employees cannot access inventory. All paths below start with /api/v1/inventory. Lists return 50 records per page.

| Screen and action | Endpoint | Fields and outcomes |
| --- | --- | --- |
| Warehouse setup (admin) | POST /warehouses | Unique company name, 1–120 characters. Returns 201 and id. |
| Warehouse picker | GET /warehouses | Returns names and IDs. |
| Reorder settings (admin) | PUT /threshold | warehouse_id, product_id and threshold (0–1000000000 or null to disable). Returns 200. Creates a zero balance if missing. |
| Receive, issue or transfer (admin) | POST /movements | product_id, whole quantity (1–1000000000), unique company reference (1–80 characters). Supply only to_id to receive, only from_id to issue, both to transfer. Returns 201. |
| Stock and alerts | GET /stock | Optional warehouse_id and product_id. Only tracked pairs appear. Add low=1 for quantities at or below a configured threshold. |
| Movement history | GET /movements | Optional product_id and warehouse_id (either end). Newest first, with reference, created_by and created_at. |

Use product IDs from GET /api/v1/products. Sales orders leave stock unchanged. A 409 means insufficient stock or a duplicate reference. Check history before retrying. Expect 401 without login, 403 for forbidden access, 404 for missing or foreign movement or threshold targets and 422 for invalid inputs.

Set ADMIN and MANAGER to active bearer tokens. This disposable example assumes product 1 and new warehouses 1 and 2. Substitute returned IDs and fresh references. Both warehouses finish with five units. Only Depot A has a threshold, so only Depot A appears in the alert list.

```sh
API=http://127.0.0.1:8000/api/v1
curl -sS -X POST "$API/inventory/warehouses" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name": "Depot A"}'
curl -sS -X POST "$API/inventory/warehouses" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name": "Depot B"}'
curl -sS -X GET "$API/inventory/warehouses" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X PUT "$API/inventory/threshold" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"warehouse_id": 1,"product_id": 1,"threshold": 5}'
curl -sS -X POST "$API/inventory/movements" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"product_id": 1,"to_id": 1,"quantity": 12,"reference": "Receipt-001"}'
curl -sS -X POST "$API/inventory/movements" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"product_id": 1,"from_id": 1,"to_id": 2,"quantity": 7,"reference": "Transfer-001"}'
curl -sS -X POST "$API/inventory/movements" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"product_id": 1,"from_id": 2,"quantity": 2,"reference": "Issue-001"}'
curl -sS -X GET "$API/inventory/stock" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json'
curl -sS -X GET "$API/inventory/stock?low=1" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json'
curl -sS -X GET "$API/inventory/movements" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json'
```

## Module 16 — Lead management

Use active Sanctum accounts. Employees manage their own leads. Managers also manage direct reports' leads. Admins manage company leads. Visibility follows the current owner and includes the lead's follow-up history. Only managers and admins may reassign an open lead to an active user within their scope.

| Screen and action | Endpoint under /api/v1 | Fields and outcomes |
| --- | --- | --- |
| Lead list and due follow-ups | GET /leads | Optional owner_id, stage, due_by (YYYY-MM-DD, inclusive) and page. Returns 25 per page, newest first. The date filter excludes unscheduled leads. |
| Pipeline | GET /leads/pipeline | Counts for new, contacted, qualified, converted and lost across all visible leads, including zero counts. |
| Add prospect | POST /leads | Required name (180 characters max). Optional company (180), phone (30), email (255), source (100), owner_id (defaults to self) and next_follow_up (YYYY-MM-DD). Returns 201 with stage new. |
| Lead detail | GET /leads/{id} | Returns lead and follow_ups, newest first. Use page for older notes (25 per page). |
| Edit, reassign or change stage | PATCH /leads/{id} | Send changed contact fields, source, owner_id or stage. Advance new → contacted → qualified. From any open stage send lost and lost_reason (1–500 characters) to close. Returns 200. |
| Log contact | POST /leads/{id}/follow-ups | Required note (1–3000 characters) and next_follow_up (YYYY-MM-DD or null to clear). Returns 201. Stage stays unchanged. |
| Create CRM client | POST /leads/{id}/convert | No body. Qualified leads with active owners only. Returns 201 with converted_at and client_id for GET /clients/{client_id}. |

Lost and converted leads are read-only and have no pending follow-up. Expect 401 without authentication, 403 for employee reassignment, 404 for inaccessible or missing leads or unavailable owners, 409 for invalid transitions or closed records, and 422 for invalid fields.

Use an admin bearer token. Replace employee user ID 2 and lead IDs 1 and 2 with your actual IDs. The final two requests demonstrate a separate lost lead.

```sh
API=http://127.0.0.1:8000/api/v1
curl -sS -X POST "$API/leads" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name":"Ravi","email":"ravi@example.test","source":"Referral"}'
curl -sS -X PATCH "$API/leads/1" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"owner_id":2}'
curl -sS -X PATCH "$API/leads/1" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"stage":"contacted"}'
curl -sS -X POST "$API/leads/1/follow-ups" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"note":"Requested pricing","next_follow_up":"2026-12-22"}'
curl -sS -X GET "$API/leads?due_by=2026-12-22" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X GET "$API/leads/1" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X PATCH "$API/leads/1" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"stage":"qualified"}'
curl -sS -X POST "$API/leads/1/convert" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X GET "$API/leads/pipeline" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X POST "$API/leads" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name":"Second prospect"}'
curl -sS -X PATCH "$API/leads/2" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"stage":"lost","lost_reason":"Declined"}'
```

## Module 18 — Company registration

| Screen and action | Endpoint under /api/v1 | Permission, fields and outcome |
| --- | --- | --- |
| Register company | POST /companies/register | Public. Send company_name and admin_name (1–160 characters each), globally unique email (max 255), password (12–72 characters) and matching password_confirmation. Returns 201 with company and admin, without a token. |
| Sign in | POST /login | Use the new email and password. Returns 200 with token and user. |
| Company profile | GET /company | Active account. Returns the signed-in company. Names can repeat. Use the ID for identity. |
| Directory | GET /employees | The first admin initially sees only their own user. The employee profile is initially null. Use the existing employee form to add staff or additional admins. |
| End session | POST /logout | Revokes the bearer token. Returns 200. |

Signup always creates a separate company. Omit company_id and role. The first admin can log in immediately without email verification. Invalid fields or an existing email return 422. The sixth attempt in a minute from the same IP returns 429. Wait for the Retry-After interval in seconds. Missing or revoked tokens return 401 on protected endpoints. A user outside the company returns 404 on employee detail.

Use a fresh test email and disposable password. Set TOKEN from the login response.

```sh
API=http://127.0.0.1:8000/api/v1
curl -sS "$API/companies/register" -H 'Accept: application/json' \
  -d 'company_name=West&admin_name=First' --data-urlencode "email=$EMAIL" \
  --data-urlencode "password=$PASSWORD" --data-urlencode "password_confirmation=$PASSWORD"
curl -sS "$API/login" -H 'Accept: application/json' --data-urlencode "email=$EMAIL" --data-urlencode "password=$PASSWORD"
curl -sS "$API/company" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -sS "$API/employees" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -sS -X POST "$API/logout" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

## Module 19 — Custom roles and permissions

Company admins can assign one custom role to each employee or manager. The built-in role still limits actions and record visibility. An unassigned user retains their built-in permissions. Admins cannot receive a custom role.

| Screen and action | Endpoint under /api/v1 | Fields and outcomes |
| --- | --- | --- |
| My access (any active user) | GET /me/permissions | Returns role and custom_role. Null means the built-in role applies alone. |
| Role settings (admin) | GET /roles | Returns modules and roles.data with 50 roles per page. |
| Add role (admin) | POST /roles | Send a company-unique name (1–100 characters) and permissions list. Returns 201 with id. |
| Edit role (admin) | PUT /roles/{id} | Replace both name and permissions. Returns 200. Changes apply to all assigned users on their next request. |
| Assign or clear (admin) | PUT /employees/{user}/custom-role | Use the directory user ID. Send custom_role_id as a role ID or null to restore built-in access. Returns 200. |
| Delete (admin) | DELETE /roles/{id} | Returns 204 when unassigned or 409 while assigned. |

Choose permissions from the modules returned by GET /roles. Append .read for GET and HEAD or .write for read and mutation access. For example, leads.write includes leads.read. Omitted modules are blocked. An empty list leaves only profile, permissions and logout available on protected routes. Invalid or repeated permissions and assignment to an admin return 422. Missing authentication returns 401, denied actions 403 and missing or foreign role and user IDs 404 for admins.

Directory includes company, teams and employees. CRM includes visits and client plans. Locations includes sites. Sales includes products and orders. Reports includes the dashboard and exports with cross-module metrics. Sales reports require reports.read and sales.read. Lead conversion requires leads.write and crm.write. Push delivery requires push.write and read access to the event module.

Use only a disposable employee with no existing custom role. Set ADMIN and EMPLOYEE to the corresponding bearer tokens. Replace user ID 2 and role ID 1 with the actual user and newly created role IDs. The final two requests restore the employee's default access and delete the test role.

```sh
API=http://127.0.0.1:8000/api/v1
curl -sS -X GET "$API/roles" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X POST "$API/roles" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name":"Lead reader","permissions":["leads.read"]}'
curl -sS -X PUT "$API/employees/2/custom-role" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"custom_role_id":1}'
curl -sS -X GET "$API/me/permissions" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS -X GET "$API/leads" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS -X PUT "$API/roles/1" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name":"Task reader","permissions":["tasks.read"]}'
curl -sS -X GET "$API/me/permissions" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS -X PUT "$API/employees/2/custom-role" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"custom_role_id":null}'
curl -sS -X DELETE "$API/roles/1" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
```

## Module 24 — Travel management

Active users see their trips, managers also see direct reports, and admins see their company. Custom roles need travel.read for viewing or travel.write for changes. The separate claim flow needs expense access. Trip dates use Asia/Kolkata calendar days. Travel money fields are integer INR paise. The expense form still uses decimal rupees.

| Screen and action | Endpoint under /api/v1 | Fields and outcomes |
| --- | --- | --- |
| Request own trip | POST /travel | Required origin and destination (160 characters each), purpose (2000), start_date and end_date (YYYY-MM-DD, end on or after start). Optional requested_advance_paise from 0 to 9999999999, default 0. Returns 201 pending. |
| History and review queue | GET /travel | Optional user_id, status (pending, approved, rejected, cancelled, settled) and page. Returns 25 visible trips per page, newest first. |
| Trip detail | GET /travel/{id} | Returns trip, decision, advance and settlement. Admins also see linked expense IDs and amounts. |
| Review pending trip | PATCH /travel/{id}/review | Direct manager or company admin. Send status approved or rejected and review_note (required for rejection, max 1000). |
| Cancel own trip | POST /travel/{id}/cancel | Pending or approved without a recorded advance. No body. |
| Record advance | POST /travel/{id}/advance | Admin. Send positive advance_paise up to the requested amount, once on an approved trip. |
| Finalize settlement | POST /travel/{id}/settle | Admin. From the end date onward send expense_ids with up to 100 distinct approved claims belonging to the traveler within the inclusive trip dates. Send [] for no claims. |

No self-review, self-advance or self-settlement. Successful changes return 200. Settlement is final. Positive balance_paise is owed to the traveler, negative means a refund to the company, and zero is balanced. No money is transferred. Missing authentication returns 401, denied actions 403, invisible or missing trips 404, invalid states or previously settled claims 409 and invalid fields or ineligible claims 422.

Use same-company EMPLOYEE and ADMIN bearer tokens on disposable data. Replace trip IDs 1 and 2 and expense ID 1 with actual returned IDs. This example assumes Food is allowed without a receipt or two-step approval. Apply the company's expense policy when submitting claims.

```sh
API=http://127.0.0.1:8000/api/v1
curl -sS -X POST "$API/travel" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"origin":"Delhi","destination":"Jaipur","purpose":"Site visit","start_date":"2026-12-19","end_date":"2026-12-19","requested_advance_paise":8000}'
curl -sS -X GET "$API/travel" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X PATCH "$API/travel/1/review" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"status":"approved"}'
curl -sS -X POST "$API/travel/1/advance" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"advance_paise":8000}'
curl -sS -X POST "$API/expenses" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"category":"Food","amount":"100.17","expense_date":"2026-12-19"}'
curl -sS -X PATCH "$API/expenses/1/review" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"status":"approved"}'
curl -sS -X POST "$API/travel/1/settle" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"expense_ids":[1]}'
curl -sS -X GET "$API/travel/1" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS -X POST "$API/travel" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"origin":"Delhi","destination":"Jaipur","purpose":"Site visit","start_date":"2026-12-19","end_date":"2026-12-19","requested_advance_paise":8000}'
curl -sS -X POST "$API/travel/2/cancel" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
```

## Module 25 — Audit logs

Only company admins can access these read-only endpoints. Sign in after the migration to generate an event.

| Screen and action | Endpoint under /api/v1 | Fields and outcomes |
| --- | --- | --- |
| Activity history | GET /audit-logs | Returns 200 with data, newest first, 50 events per page. Optional page, actor_id, resource, record_id, event, method, http_status and paired from and to dates (YYYY-MM-DD, inclusive UTC). |
| Activity detail | GET /audit-logs/{id} | Returns 200 with one company event. Use the audit event id from the list. |

Event values are registration, login, login_failed, logout, write and write_failed. On login_failed, actor_id identifies the account whose credentials were attempted. Filter by POST, PUT, PATCH or DELETE. Resource is the first path segment after /api/v1, such as leads or travel. Record_id identifies the route target or a single returned record when available. Result_ids lists available output IDs, including bulk results. Use the record_id filter for the primary target only. The route template and method identify the action. Result_status contains a recognized workflow state when available. Created_at is UTC.

Expect 401 without a valid login, 403 for non-admins, 404 for missing or foreign events and 422 for invalid filters. Set ADMIN to the admin bearer token and AUDIT_ID to an event ID from the first response.

```sh
API=http://127.0.0.1:8000/api/v1
curl -sS "$API/audit-logs" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS "$API/audit-logs?event=login" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS "$API/audit-logs?event=write&resource=leads" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS "$API/audit-logs/$AUDIT_ID" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
```

## Module 26 — Helpdesk

Company admins see all company tickets. Other users, including managers, see tickets they opened or are currently assigned. Custom roles require helpdesk.read to view and helpdesk.write to change tickets. All paths below start with /api/v1/helpdesk/tickets.

| Screen and action | Endpoint | Fields and outcomes |
| --- | --- | --- |
| Open ticket | POST / | Send subject (1–180 characters) and description (1–5000). Returns 201 with id, status open, priority normal and no assignee. |
| Queue | GET / | Optional status (open, in_progress, resolved, closed), priority, requester_id, assignee_id, unassigned=1 and page. Returns 25 visible tickets per page, most recently updated first. |
| Detail and conversation | GET /{id} | Returns ticket and history, 25 events per page, newest first. Each event includes actor_id, status, priority, assignee_id, note and created_at. |
| Assign or prioritize (admin) | PATCH /{id} | Send assignee_id (active company user with write access or null to clear), priority (low, normal, high, urgent), or both. Changing assignee resets work to open. Reopen resolved tickets before editing. |
| Comment | POST /{id}/comments | Any participant or admin can send note (1–5000 characters) until closed. |
| Start or resolve | PATCH /{id}/status | Current assignee or admin sends action start on open tickets or resolve on open or in_progress tickets. Resolution requires note (1–5000 characters). |
| Reopen or close | PATCH /{id}/status | Requester or admin sends action reopen with a required note or close on a resolved ticket. Reopening keeps the assignee. Closure is final. |

Successful updates return 200 with the ticket. Reload detail to see the new history entry. Expect 401 without authentication, 403 for forbidden actions, 404 for missing or inaccessible tickets or unavailable assignees, 409 for invalid transitions and 422 for invalid input.

Use three same-company bearer tokens. Replace ticket 1 with the created id and assignee 3 with the manager login's user ID. The final response should show closed and eight events.

```sh
API=http://127.0.0.1:8000/api/v1
curl -sS -X POST "$API/helpdesk/tickets" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"subject":"Device setup","description":"Need help signing in"}'
curl -sS -X GET "$API/helpdesk/tickets" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json'
curl -sS -X PATCH "$API/helpdesk/tickets/1" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"assignee_id":3,"priority":"high"}'
curl -sS -X PATCH "$API/helpdesk/tickets/1/status" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"action":"start"}'
curl -sS -X POST "$API/helpdesk/tickets/1/comments" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"note":"Checking device settings"}'
curl -sS -X PATCH "$API/helpdesk/tickets/1/status" -H "Authorization: Bearer $MANAGER" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"action":"resolve","note":"Updated settings"}'
curl -sS -X PATCH "$API/helpdesk/tickets/1/status" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"action":"reopen","note":"Issue persists"}'
curl -sS -X PATCH "$API/helpdesk/tickets/1/status" -H "Authorization: Bearer $ADMIN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"action":"resolve","note":"Retested sign-in"}'
curl -sS -X PATCH "$API/helpdesk/tickets/1/status" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"action":"close"}'
curl -sS -X GET "$API/helpdesk/tickets/1" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
```

### Internal helpdesk unread indicators

Use a company admin, manager or employee Bearer token. Admins see their company, others only their own and currently assigned tickets. A custom role needs helpdesk.read or helpdesk.write for both badge and acknowledgement. All paths below start with `/api/v1/helpdesk`. Opening a screen does not change read state.

| Screen and action | Endpoint | Fields and outcomes |
| --- | --- | --- |
| Navigation badge | GET /unread-count | Returns `{"unread_tickets":3,"unread_messages":5}` across all visible tickets, including closed tickets. |
| Ticket list | GET /tickets | Each existing ticket adds unread_count, has_unread, last_read_event_id, last_event_id, last_message, last_message_at, last_sender_id and last_sender_role. Existing filters and pagination apply. |
| Conversation | GET /tickets/{id} | The ticket includes the list fields. The response also includes unread_count and last_read_event_id at the top level. Each history.data entry retains actor_id and adds sender_id, sender_name and sender_role. History is newest first, 25 per page. |
| Mark viewed events | POST /tickets/{id}/read | Send `{"last_read_event_id":125}` using the highest event ID actually viewed from this ticket. Returns `{"message":"Ticket marked as read.","unread_count":0}`. The count can remain positive for newer messages. |

The marker starts at null, persists across devices and never moves backward. Use history.data[].id for a partial read. Use ticket.last_event_id only after viewing the latest event. Acknowledgements also work on closed tickets. Expect 401 for missing authentication, 403 for denied access, 404 for an inaccessible or missing ticket and 422 for a missing, invalid or unrelated event ID.

New requests count for company admins, assignments for their new assignee, and replies and notes for participating users and company admins. Own events, priority edits and status changes without notes do not increment counts. Previews describe the latest event, including the opening description or an action label for a note-free update. Times use UTC ISO 8601, for example `2026-12-24T08:30:00Z`. Sender names and roles are current.

Use the employee token from the example above. Set TICKET_ID and EVENT_ID to the ticket and viewed event IDs.

```sh
curl -sS "$API/helpdesk/unread-count" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS "$API/helpdesk/tickets" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS "$API/helpdesk/tickets/$TICKET_ID" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json'
curl -sS "$API/helpdesk/tickets/$TICKET_ID/read" -H "Authorization: Bearer $EMPLOYEE" -H 'Accept: application/json' -H 'Content-Type: application/json' -d "{\"last_read_event_id\":$EVENT_ID}"
```

## Location picker and current address

Active signed-in users need locations.read or locations.write when restricted by a custom role. Use a bearer token and a BASE ending in /api/v1.

| Screen and action | GET endpoint | Required fields |
| --- | --- | --- |
| Client or site picker, submit address | /locations/search | q, 3–200 characters |
| Picker suggestions | /locations/autocomplete | q, 3–200 characters |
| Attendance or visit, display GPS address | /locations/reverse | latitude −90…90, longitude −180…180 |

Reverse checks company geofences first, then visible clients with a visit radius and CRM read access, then Geoapify. The nearest centre inside each matching group wins. Read `data[0].source` (geofence, client or geoapify). For saved matches show `name` and `address` together, omitting duplicates when a missing address falls back to the name. Saved matches have null attribution and confidence. Their coordinates represent the saved centre. Preserve the actual GPS point.

200 returns data (up to five matches, one for reverse, empty if none) and attribution for display. Each match has address, latitude, longitude and optional city, state, country and postcode. Reverse results include `distance_m` (metres from the requested GPS point to the match), `confidence` (provider score from 0 to 1 or null if unknown) and `result_type` (e.g. amenity, building, street or null). Show distant results as nearby addresses with the distance. A building match alone does not confirm the business name. Keep the original GPS pin and check-in coordinates. Errors include 401 unauthenticated, 403 denied, 422 invalid input, 429 over 30 requests per minute per user across these actions, 502 invalid provider response and 503 unavailable.

```sh
curl -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" "$BASE/locations/search?q=Delhi"
curl -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" "$BASE/locations/autocomplete?q=Del"
curl -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" "$BASE/locations/reverse?latitude=19.045387&longitude=73.028891"
```

## Super Admin module 1 — Platform authentication

| Screen and action | Endpoint | Permission and fields | Outcome |
|---|---|---|---|
| Platform sign-in | POST /api/v1/super-admin/login | Provisioned active Super Admin. Required email and password, optional device_name up to 100 characters | 200 with token, expires_at and user. 422 invalid input or credentials. 429 after five attempts per IP per minute |
| Platform profile | GET /api/v1/super-admin/me | Super Admin bearer token | 200 with id, name, email, role (super_admin) and is_active |
| Sign out | POST /api/v1/super-admin/logout | Super Admin bearer token | 200 with message. Revokes only this token |

Protected endpoints return 401 for missing, expired or revoked tokens and 403 for disabled accounts or company tokens. Sessions expire after eight hours.

```bash
base=http://127.0.0.1:8000/api/v1/super-admin
curl -sS -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"platform@example.test","password":"disposable-only"}' "$base/login"
# Set TOKEN to the returned token.
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base/me"
curl -sS -X POST -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base/logout"
```

## Super Admin module 2 — Companies

All actions require an active Super Admin bearer token. Missing or expired sessions return 401. Company accounts and disabled operators receive 403.

| Screen and action | Endpoint | Fields | Outcomes |
|---|---|---|---|
| Companies, search | GET /api/v1/super-admin/companies | Optional search (partial company name or exact admin email), status (active or suspended), page from 1 | 200 with data, total, current_page and last_page. Up to 20 companies per page with id, name, created_at, status, accounts_count and admins_count |
| Company details | GET /api/v1/super-admin/companies/{id} | Company ID | 200 with company fields, admins and up to 10 latest changes including actor, reason, status and created_at. Legacy registration dates may be null |
| Confirm access change | PATCH /api/v1/super-admin/companies/{id}/status | Required status and reason (1–300 characters) | 200 updated details. Suspension revokes company API tokens. Reactivation requires fresh API login. 409 if unchanged |

Unknown IDs return 404. Invalid filters or body fields return 422.

```bash
base=http://127.0.0.1:8000/api/v1/super-admin/companies
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base?status=active&page=1"
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base/$ID"
# Use a disposable company for both writes.
curl -sS -X PATCH -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"status":"suspended","reason":"Account review"}' "$base/$ID/status"
curl -sS -X PATCH -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"status":"active","reason":"Review completed"}' "$base/$ID/status"
```

## Super Admin module 3 — Dashboard and company admins

Active Super Admin bearer token required. Missing authentication returns 401, other accounts 403, unknown company or mismatched admin 404 and invalid fields 422.

| Screen and action | Endpoint | Fields and outcome |
|---|---|---|
| Dashboard | GET /api/v1/super-admin/dashboard | 200 with companies, suspended, admins, disabled and five most recent companies in recent |
| Company admins, search | GET /api/v1/super-admin/company-admins | Optional search (name, email or company), company_id, status (enabled or disabled), page. 200 with 20 per page including id, company_id, name, email, is_active, company and company_status |
| Add admin | POST /api/v1/super-admin/companies/{company}/admins | Required name, unique email, password (minimum 12 characters, maximum 72 bytes) and password_confirmation. 201 with id, company_id, name, email and is_active |
| Edit admin, reset password or change access | PATCH /api/v1/super-admin/companies/{company}/admins/{admin} | Send changed fields only. Same fields as creation plus is_active (boolean). 200 updated account. Email, password and access changes revoke API tokens. 409 if disabling the last enabled admin or an admin with direct reports |

```bash
base=http://127.0.0.1:8000/api/v1/super-admin
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base/dashboard"
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base/company-admins?company_id=$ID"
# Disposable test database only
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"name":"Test","email":"sample@example.test","password":"example-only","password_confirmation":"example-only"}' "$base/companies/$ID/admins"
curl -sS -X PATCH -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"is_active":false}' "$base/companies/$ID/admins/$ADMIN_ID"
```

## Super Admin module 4 — Analytics

| Screen and action | Endpoint | Permission and fields | Outcome |
|---|---|---|---|
| Analytics, select a reporting period | GET /api/v1/super-admin/analytics | Active Super Admin bearer token. Optional days of 7, 30 (default) or 90 | 200 with from, to, timezone, totals, daily and top_companies. 401 missing authentication, 403 forbidden, 422 invalid period |
| Daily activity, select metric or export CSV | Same response | daily contains date, registrations, logins and failed | One row per UTC date including today. Failed sign-ins cover known company accounts only |
| Company ranking, open details | GET /api/v1/super-admin/companies/{id} | Active Super Admin. Use id from top_companies | 200 company details or 404 |

```bash
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" \
  'http://127.0.0.1:8000/api/v1/super-admin/analytics?days=30'
```

## Super Admin module 6 — Activity and audit logs

| Screen and action | Endpoint | Permissions and fields | Outcomes |
|---|---|---|---|
| Activity and audit logs, search | GET /api/v1/super-admin/audit-logs | Active Super Admin. Optional source (company, platform, access), outcome (success, failure), company_id, actor_id, event, search (actor, company or resource), from and to (inclusive UTC YYYY-MM-DD), page | 200 with up to 25 newest entries per page, total and last_page. 422 invalid filters |
| Event details | GET /api/v1/super-admin/audit-logs/{source}/{id} | Active Super Admin. Use both source and id from the row | 200 with actor, company, resource, method, route template, record_id, http_status and created_at. Access changes include reason. Company events include result_ids and result_status. 404 missing entry |

Both endpoints return 401 without authentication and 403 without platform permission. Event values include login, login_failed, logout, registration, write, write_failed, admin_create, admin_update, access_change, suspend and reactivate.

```bash
base=http://127.0.0.1:8000/api/v1/super-admin/audit-logs
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base?page=1"
curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" "$base/$SOURCE/$ID"
```

## Super Admin password management

| Screen and action | Endpoint | Permission and fields | Outcome |
|---|---|---|---|
| Profile → Change password | PATCH /api/v1/super-admin/password | Active Super Admin. Required current_password, password and password_confirmation. New password must differ, minimum 12 characters, maximum 72 bytes | 200 with message. All platform tokens for this account are revoked. Sign in again. 429 after five attempts per minute |
| Company admins → select admin → Reset password → enter and confirm the password → Reset password | PATCH /api/v1/super-admin/companies/{company}/admins/{admin} | Active Super Admin. Required password and password_confirmation for a reset, minimum 12 characters, maximum 72 bytes | 200 updated admin. Target API tokens revoked. 404 for wrong company or non-admin |

Both actions return 401 for missing authentication, 403 for unauthorized users and 422 for invalid input.

```bash
# Disposable accounts only. Sign in again after changing your own password.
base=http://127.0.0.1:8000/api/v1/super-admin
curl -sS -X PATCH -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"password":"company-replaced","password_confirmation":"company-replaced"}' "$base/companies/$ID/admins/$ADMIN_ID"
curl -sS -X PATCH -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"current_password":"platform-replaced","password":"second-example","password_confirmation":"second-example"}' "$base/password"
```

## Super Admin support management

Company admins open company-wide support conversations from Support. Super admins use the platform inbox across companies. Internal employee helpdesk tickets stay separate.

Use `C=/api/v1/support/tickets` with a company admin token and `P=/api/v1/super-admin/support/tickets` with a platform token.

| Screen action | Endpoint | Fields and outcome |
|---|---|---|
| Inbox | GET C or P | Optional status (open, in_progress, resolved), page and platform-only company_id. Returns 25 tickets per page, newest activity first, including company name. |
| New request | POST C | Required subject (1–180 characters) and message. Returns 201 with open ticket and id. |
| Conversation | GET C/{id} or P/{id} | Returns ticket and messages with newest first, 25 per page. Each entry includes event, message, created_at and either user_id or super_admin_id. |
| Reply | POST C/{id}/reply or P/{id}/reply | Required message. A platform reply moves the ticket to in_progress. |
| Resolve | POST P/{id}/resolve | Required resolution message. Sets resolved_at and status resolved. |
| Reopen | POST C/{id}/reopen or P/{id}/reopen | Required reason in message. Returns to open and clears resolved_at. |

All messages require 1–5000 characters. Changes return the updated ticket. Expect 401 for missing authentication, 403 for wrong role, 404 for missing or out-of-company records, 409 for replying to or resolving a resolved ticket or reopening an unresolved one, and 422 for invalid fields.

Set BASE to the API root including /api/v1. Set ID from the creation response.

```sh
C="$BASE/support/tickets"
P="$BASE/super-admin/support/tickets"
A="Authorization: Bearer $ADMIN_TOKEN"
S="Authorization: Bearer $SUPER_ADMIN_TOKEN"
curl --json '{"subject":"Invoice","message":"Please check our invoice."}' -H "$A" "$C"
curl -H "$S" "$P?status=open"
curl -H "$S" "$P/$ID"
curl --json '{"message":"Which month?"}' -H "$S" "$P/$ID/reply"
curl --json '{"message":"December"}' -H "$A" "$C/$ID/reply"
curl --json '{"message":"The December invoice is now available."}' -H "$S" "$P/$ID/resolve"
curl -H "$A" "$C"
curl -H "$A" "$C/$ID"
curl --json '{"message":"The invoice still looks incomplete."}' -H "$A" "$C/$ID/reopen"
```

## Super Admin monitoring

Both screens require an active Super Admin with a platform bearer token. Missing authentication returns 401 and company accounts receive 403.

### Employee Overview

Load or filter companies with `GET /api/v1/super-admin/employee-overview`. Optional parameters are `search` (company name, up to 255 characters), `company_id` (positive integer) and `page` (1–1000000). Invalid filters return 422. Results include suspended and empty companies, 20 per page. Each row in `data` has `id`, `name`, `status`, `employees_count`, `managers_count` and `inactive_users_count`. Both role counts include disabled users. Inactive users include disabled company admins and overlap with the role counts. No matches return an empty list.

```sh
curl -fsS "$BASE_URL/api/v1/super-admin/employee-overview?page=1" -H "Authorization: Bearer $SUPER_ADMIN_TOKEN" -H 'Accept: application/json'
```

### System Health

Refresh with `GET /api/v1/super-admin/system-health`. Read `database.connected` and `database.latency_ms`, `api.window_minutes`, `api.requests`, `api.average_ms`, `api.server_errors`, `failed_jobs.total` and `failed_jobs.last_24h`. Null means unavailable or no timing samples. HTTP 200 returns status `ok` or `degraded` when there are server errors, retained failed jobs or unavailable counters. A failed database probe returns 503 with status `unavailable`.

```sh
curl -sS "$BASE_URL/api/v1/super-admin/system-health" -H "Authorization: Bearer $SUPER_ADMIN_TOKEN" -H 'Accept: application/json'
```

## Super Admin company registration and recovery

Use Companies with an active Super Admin platform token. All paths below are relative to /api/v1/super-admin.

| Action | Endpoint | Fields and outcome |
|---|---|---|
| Register company | POST /companies | company_name and admin_name (up to 160 characters), unique email, password (12–72 characters), password_confirmation, optional status active (default) or suspended. Returns 201 with company and admin. |
| Delete company | DELETE /companies/{id} | Required reason up to 300 characters. Returns 200 with deleted status. Retains records and revokes company API tokens. |
| Find deleted companies | GET /companies?status=deleted | Returns paginated companies. Default listing excludes deleted companies. |
| Restore | POST /companies/{id}/restore | Required reason up to 300 characters. Returns 200 with suspended status. Reactivate through PATCH /companies/{id}/status to allow sign-in. |

Expect 401 for missing authentication, 403 for company accounts, 404 for unknown IDs, 409 for invalid transitions and 422 for invalid fields.

```sh
companies="$BASE_URL/api/v1/super-admin/companies"
auth="Authorization: Bearer $SUPER_ADMIN_TOKEN"
curl -fsS -H "$auth" --json @registration.json "$companies"
# Set COMPANY_ID to the returned disposable company.id before continuing.
curl -fsS -H "$auth" -X DELETE --json '{"reason":"Test removal"}' "$companies/${COMPANY_ID:?}"
curl -fsS -H "$auth" -H 'Accept: application/json' "$companies?status=deleted"
curl -fsS -H "$auth" --json '{"reason":"Test recovery"}' "$companies/${COMPANY_ID:?}/restore"
```
