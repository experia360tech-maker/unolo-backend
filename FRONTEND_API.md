# Frontend API guide · Backend modules

Local HTTP checks used disposable SQLite data. Examples use Bash cURL syntax. Set `BASE_URL` to the server URL without a trailing slash, for example `http://localhost:8000`. Use a test account for `EMAIL` and `PASSWORD`.

| Screen or action | API | When to call |
| --- | --- | --- |
| Sign in | POST /api/v1/login | Submit credentials once |
| App startup or My Profile | GET /api/v1/me | Restore a signed-in session or refresh profile details |
| Sign out | POST /api/v1/logout | Revoke the current bearer token before clearing it locally |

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

Optional exact filters include team_id, manager_id, department and designation. Both calls return 200. Detail returns a single user.

```bash
curl -i "$BASE_URL/api/v1/employees?page=1" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
curl -i "$BASE_URL/api/v1/employees/$USER_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

## Add and edit employee

Admins only. Create requires name, email, password (8–72 characters) and employee_code. Email and code must each be globally unique. Set NEW_PASSWORD to a disposable password for testing. Create returns 201 with the user and employee profile. Use its id as USER_ID.

```bash
curl -i "$BASE_URL/api/v1/employees" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d 'name=Demo&email=demo%40example.test&employee_code=E1&role=employee' \
  --data-urlencode "password=$NEW_PASSWORD" -d "team_id=$TEAM_ID"
```

PATCH returns 200. Send only changed fields. Include employee_code when attaching the first profile to an existing account. Optional fields include phone, joining_date (YYYY-MM-DD), department and designation (free text), team_id and manager_id. Send null to clear optional fields. Choose MANAGER_ID from active managers or admins in this company. Role values are employee (default), manager and admin.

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

Admins only. Send 1–100 employee rows using the create fields above. Increase the zero-based index for each row. HTTP 201 returns ids in input order. HTTP 422 rolls back the batch. Map errors such as employees.0.email to the first row.

```bash
curl -i "$BASE_URL/api/v1/employees/import" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -d 'employees[0][name]=Sam&employees[0][email]=sam%40example.test&employees[0][employee_code]=E2' \
  --data-urlencode "employees[0][password]=$NEW_PASSWORD"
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
