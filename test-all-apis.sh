#!/bin/bash

BASE_URL="${BASE_URL:-http://127.0.0.1:8000/api/v1}"
EMAIL="${API_EMAIL:-admin@example.com}"
PASSWORD="${API_PASSWORD:-password}"

PASS=0
FAIL=0
SKIP=0
TOKEN=""
CLIENT_ID=""

echo "======================================"
echo "       UNOLO CLONE API TEST"
echo "======================================"
echo "API: $BASE_URL"
echo ""

if ! curl -s --max-time 5 "$BASE_URL/../up" >/dev/null 2>&1; then
    echo "Warning: Could not verify server health."
    echo "Make sure Laravel server is running."
fi

check() {
    NAME="$1"
    METHOD="$2"
    PATH_URL="$3"
    DATA="${4:-}"
    EXPECTED="$5"

    if [ -n "$DATA" ]; then
        RESPONSE=$(curl -sS -w '\n%{http_code}' \
            -X "$METHOD" "$BASE_URL$PATH_URL" \
            -H "Accept: application/json" \
            -H "Authorization: Bearer $TOKEN" \
            -H "Content-Type: application/json" \
            -d "$DATA")
    else
        RESPONSE=$(curl -sS -w '\n%{http_code}' \
            -X "$METHOD" "$BASE_URL$PATH_URL" \
            -H "Accept: application/json" \
            -H "Authorization: Bearer $TOKEN")
    fi

    STATUS=$(printf '%s\n' "$RESPONSE" | tail -n 1)
    BODY=$(printf '%s\n' "$RESPONSE" | sed '$d')

    if [ "$STATUS" = "$EXPECTED" ]; then
        echo "PASS | $NAME | HTTP $STATUS"
        PASS=$((PASS + 1))
    else
        echo "FAIL | $NAME | Expected $EXPECTED, got $STATUS"
        echo "       $BODY"
        FAIL=$((FAIL + 1))
    fi

    LAST_BODY="$BODY"
    LAST_STATUS="$STATUS"
}

skip() {
    echo "SKIP | $1"
    SKIP=$((SKIP + 1))
}

echo "1. AUTHENTICATION"

LOGIN=$(curl -sS -w '\n%{http_code}' \
    -X POST "$BASE_URL/login" \
    -H "Accept: application/json" \
    -H "Content-Type: application/json" \
    -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\",\"device_name\":\"API Test Script\"}")

STATUS=$(printf '%s\n' "$LOGIN" | tail -n 1)
BODY=$(printf '%s\n' "$LOGIN" | sed '$d')

if [ "$STATUS" != "200" ]; then
    echo "FAIL | Login | HTTP $STATUS"
    echo "$BODY"
    echo "Cannot continue without authentication."
    exit 1
fi

TOKEN=$(printf '%s' "$BODY" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["token"] ?? "";')

if [ -z "$TOKEN" ]; then
    echo "FAIL | Login token missing"
    exit 1
fi

echo "PASS | Login | HTTP 200"
PASS=$((PASS + 1))

echo ""
echo "2. AUTHENTICATED PROFILE"

check "Get profile" GET "/me" "" 200

echo ""
echo "3. ATTENDANCE"

check "Attendance history" GET "/attendance" "" 200
check "Attendance check-in" POST "/attendance/check-in" \
'{"latitude":19.0760,"longitude":72.8777,"note":"API TEST check-in"}' 201
echo ""
echo "4. LOCATION"

check "Save GPS location" POST "/locations" \
'{"latitude":19.0760,"longitude":72.8777,"accuracy_m":10}' 201
check "Get latest location" GET "/locations/latest" "" 200

check "Attendance check-out" POST "/attendance/check-out" \
'{"latitude":19.0761,"longitude":72.8778,"note":"API TEST check-out"}' 200

echo ""
echo "5. TASKS"

check "Task list" GET "/tasks" "" 200
check "Overdue tasks" GET "/tasks/alerts" "" 200
check "Task performance" GET "/tasks/report" "" 200

TASK_RESPONSE=$(curl -sS "$BASE_URL/tasks" \
    -H "Accept: application/json" \
    -H "Authorization: Bearer $TOKEN")

TASK_ID=$(printf '%s' "$TASK_RESPONSE" | php -r '
$d=json_decode(stream_get_contents(STDIN),true);
$items=$d["data"] ?? [];
echo $items[0]["id"] ?? "";
')

if [ -n "$TASK_ID" ]; then
    check "Task details" GET "/tasks/$TASK_ID" "" 200
else
    skip "Task details (no assigned task)"
fi

echo ""
echo "6. CLIENTS"

check "Client list" GET "/clients" "" 200
check "Create client" POST "/clients" \
'{"name":"API TEST Client","company":"Test Company","phone":"9999999999","email":"api-test@example.com","address":"Mumbai","notes":"Automated API test"}' 201

CLIENT_ID=$(printf '%s' "$LAST_BODY" | php -r '
$d=json_decode(stream_get_contents(STDIN),true);
echo $d["id"] ?? "";
')

if [ -n "$CLIENT_ID" ]; then
    check "Client details" GET "/clients/$CLIENT_ID" "" 200
    check "Update client" PUT "/clients/$CLIENT_ID" \
    '{"name":"API TEST Client Updated"}' 200
else
    skip "Client details (creation failed)"
    skip "Client update (creation failed)"
fi

echo ""
echo "7. VISITS"

if [ -n "$CLIENT_ID" ]; then
      check "Create visit" POST "/visits" \
      '{"client_id":'"$CLIENT_ID"',"latitude":19.0760,"longitude":72.8777,"notes":"API TEST visit","outcome":"Test visit"}' 201

    VISIT_ID=$(printf '%s' "$LAST_BODY" | php -r '
    $d=json_decode(stream_get_contents(STDIN),true);
    echo $d["id"] ?? "";
    ')
else
    VISIT_ID=""
    skip "Create visit (client unavailable)"
fi

check "Visit list" GET "/visits" "" 200

if [ -n "$VISIT_ID" ]; then
    check "Visit details" GET "/visits/$VISIT_ID" "" 200
    check "Visit checkout" POST "/visits/$VISIT_ID/check-out" "" 200
    check "Client activity" GET "/clients/$CLIENT_ID/activity" "" 200
else
    skip "Visit details (visit unavailable)"
fi

echo ""
echo "8. EXPENSES"

check "Expense list" GET "/expenses" "" 200

check "Create expense" POST "/expenses" \
'{"category":"API TEST","amount":100,"expense_date":"2026-12-16","description":"Automated API test"}' 201

EXPENSE_ID=$(printf '%s' "$LAST_BODY" | php -r '
$d=json_decode(stream_get_contents(STDIN),true);
echo $d["id"] ?? "";
')

if [ -n "$EXPENSE_ID" ]; then
    check "Expense details" GET "/expenses/$EXPENSE_ID" "" 200
else
    skip "Expense details (creation failed)"
fi

echo ""
echo "9. LEAVES"

check "Leave list" GET "/leaves" "" 200

check "Create leave request" POST "/leaves" \
'{"leave_type":"API TEST","start_date":"2027-01-10","end_date":"2027-01-11","reason":"Automated API test"}' 201

LEAVE_ID=$(printf '%s' "$LAST_BODY" | php -r '
$d=json_decode(stream_get_contents(STDIN),true);
echo $d["id"] ?? "";
')

if [ -n "$LEAVE_ID" ]; then
    check "Leave details" GET "/leaves/$LEAVE_ID" "" 200
    check "Cancel test leave" POST "/leaves/$LEAVE_ID/cancel" "" 200
else
    skip "Leave details (creation failed)"
fi

echo ""
echo "10. LOGOUT"

check "Logout" POST "/logout" "" 200

echo ""
echo "======================================"
echo "             FINAL REPORT"
echo "======================================"
echo "PASS : $PASS"
echo "FAIL : $FAIL"
echo "SKIP : $SKIP"
echo "TOTAL: $((PASS + FAIL + SKIP))"
echo "======================================"

unset TOKEN

if [ "$FAIL" -gt 0 ]; then
    exit 1
fi
