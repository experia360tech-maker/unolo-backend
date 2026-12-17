# Free Firebase push notifications for Laravel and web

Use this guide for the Unolo Laravel API and a separate JavaScript web app. The existing backend sends notifications through Firebase Cloud Messaging (FCM) HTTP v1. Laravel Sanctum still handles login.

**Cost** — Choose the Spark plan. [Firebase pricing](https://firebase.google.com/pricing) lists Cloud Messaging at no cost. This setup needs no billing upgrade, Firebase Authentication, Firestore, Cloud Functions or Firebase Hosting. Use your existing server and web host. Their operating costs are separate. If a setup screen asks for billing, stop and check which product you selected.

## 1. Project owner — configure Firebase once

1. Open the [Firebase console](https://console.firebase.google.com/). If the mobile app already uses Firebase, select that project for the same environment. Otherwise create a Spark project. Analytics is optional. Use a separate project for testing when possible.
2. Under **Project settings → General → Your apps**, add a Web app using **</>**. Register a nickname and skip Hosting. Copy the web configuration object from the SDK setup screen. See [Firebase web setup](https://firebase.google.com/docs/web/setup).
3. Under **Project settings → Cloud Messaging**, check that Firebase Cloud Messaging API (V1) is enabled. If necessary, enable it in Google Cloud APIs & Services for the same project. For older projects also check the FCM Registration API.
4. On the Cloud Messaging tab, find **Web Push certificates**. Reuse the existing key pair or generate one if none exists. Copy the **public VAPID key**. See [FCM web registration](https://firebase.google.com/docs/cloud-messaging/js/client).

| Give to | Values |
| --- | --- |
| Web developer | Firebase web config, public VAPID key and Laravel API URL ending in `/api/v1` |
| Backend operator only | Service account JSON for that same Firebase project |
| Neither team needs to share | Real bearer tokens, browser registration tokens, passwords or the Laravel APP_KEY |

The web config contains a Firebase API key that belongs in the browser. **Never place the service account JSON, its private key or a private VAPID key in the web app, repository, Postman exports or shared documentation.**

## 2. Backend operator — configure Laravel

Use a dedicated service account with permission to send FCM messages in the project. The Firebase Cloud Messaging API Admin role includes the send permission. Obtain its JSON key through Google Cloud IAM. For an existing authorized Firebase service account, the Firebase console also offers **Project settings → Service accounts → Firebase Admin SDK → Generate new private key**. Follow [FCM server authorization](https://firebase.google.com/docs/cloud-messaging/auth-server). Respect your organization's key creation policy.

Store the JSON outside the repository and web root. Only the account running the scheduler should need read access. For example, on macOS or Linux, as that account, move the downloaded file to a new, unused path.

```bash
mkdir -p "$HOME/.config/unolo"
chmod 700 "$HOME/.config/unolo"
mv -i "$HOME/Downloads/REPLACE_WITH_DOWNLOADED_FILENAME.json" "$HOME/.config/unolo/fcm.json"
chmod 600 "$HOME/.config/unolo/fcm.json"
echo "$HOME/.config/unolo/fcm.json"
```

Set the printed **absolute path** in the Laravel server's private `.env`. Replace the example username. Do not paste JSON into this variable.

```dotenv
FCM_CREDENTIALS_PATH="/Users/YOUR_USERNAME/.config/unolo/fcm.json"
```

From the Laravel repository, verify the intended database and run the following. Keep APP_KEY stable because Laravel encrypts stored device tokens. PHP needs OpenSSL and outbound HTTPS access to oauth2.googleapis.com and fcm.googleapis.com.

```bash
php artisan migrate
php artisan config:clear
php artisan schedule:list
```

If production uses cached configuration, rebuild it with `php artisan config:cache` after changing the environment. The existing `config/push.php` reads FCM_CREDENTIALS_PATH. No Firebase PHP package or separate queue worker is required.

For local testing, run these commands in separate terminals.

```bash
php artisan serve
```

```bash
php artisan schedule:work
```

For production, use the existing Laravel scheduler or add one cron entry as the application user. Replace both paths. Avoid running two schedulers.

```cron
* * * * * cd /absolute/path/to/unolo-backend && /absolute/path/to/php artisan schedule:run
```

The scheduler runs `push:send` every minute when configured. It processes up to 100 deliveries per run. An empty credentials path disables sending. Use a disposable test environment because enabling delivery can send previously queued alerts.

## 3. Web developer — register the browser

These examples belong in the **separate frontend repository**. They assume a bundled JavaScript app that publishes its public directory at the website root. Use HTTPS in production. For development use localhost on the same computer. A plain HTTP LAN address generally cannot register a service worker. Use HTTPS for the API when the web page uses HTTPS.

If the API is on a different origin, allow the frontend origin and the Authorization and Content-Type headers for the API, including PUT, DELETE and OPTIONS preflight. The service worker must be served by the frontend origin.

```bash
npm install firebase
npm install --save-dev esbuild
```

Create `src/firebase-config.js` from the values in step 1. Reuse your existing Firebase app initialization if applicable.

```js
export const firebaseConfig = {
  apiKey: "WEB_API_KEY",
  authDomain: "PROJECT_ID.firebaseapp.com",
  projectId: "PROJECT_ID",
  messagingSenderId: "SENDER_ID",
  appId: "WEB_APP_ID"
};
export const vapidKey = "PUBLIC_VAPID_KEY";
export const api = "http://127.0.0.1:8000/api/v1";
```

### Background notifications

Create `src/firebase-messaging-sw.js`. If your PWA already has a root service worker, merge the following initialization into that worker and pass its registration to getToken. Avoid replacing an existing worker.

```js
import { initializeApp } from "firebase/app";
import { getMessaging } from "firebase/messaging/sw";
import { firebaseConfig } from "./firebase-config.js";

getMessaging(initializeApp(firebaseConfig));
```

Bundle the standalone worker before the web build and repeat after changes to the worker, config or SDK. Open `/firebase-messaging-sw.js` on the web origin to verify it returns JavaScript with HTTP 200, not the SPA HTML page.

```bash
npx esbuild src/firebase-messaging-sw.js --bundle --outfile=public/firebase-messaging-sw.js
```

The backend sends both notification and data payloads. FCM displays background notifications automatically. Calling showNotification for the same payload can create duplicates. The current backend does not supply a web click URL. Test notification display separately from click navigation. See [FCM web message handling](https://firebase.google.com/docs/cloud-messaging/js/receive).

### Foreground messages and authenticated registration

Create `src/push.js`. Use the token field returned by [POST /api/v1/login](FRONTEND_API.md#sign-in) as the bearer argument, without the Bearer prefix. The separate FCM token comes from getToken. Only the FCM token belongs in the JSON body.

```js
import { initializeApp } from "firebase/app";
import { getMessaging, getToken, isSupported, onMessage } from "firebase/messaging";
import { api, firebaseConfig, vapidKey } from "./firebase-config.js";

const app = initializeApp(firebaseConfig);

async function deviceRequest(bearer, token) {
  const response = await fetch(api + "/push/device", {
    method: token ? "PUT" : "DELETE",
    headers: {
      Accept: "application/json",
      Authorization: "Bearer " + bearer,
      "Content-Type": "application/json"
    },
    body: token ? JSON.stringify({ token }) : undefined
  });
  if (response.status !== 204) throw new Error("Device API HTTP " + response.status);
}

export async function enablePush(bearer, showAlert) {
  if (!window.isSecureContext || !("Notification" in window) ||
      !("serviceWorker" in navigator)) throw new Error("Web push unavailable");
  const permission = Notification.permission === "default"
    ? await Notification.requestPermission() : Notification.permission;
  if (permission !== "granted") throw new Error("Notification permission unavailable");
  if (!(await isSupported())) throw new Error("Unsupported browser");
  const registration = await navigator.serviceWorker.register("/firebase-messaging-sw.js");
  await navigator.serviceWorker.ready;
  const messaging = getMessaging(app);
  const token = await getToken(messaging, { vapidKey, serviceWorkerRegistration: registration });
  if (!token) throw new Error("No FCM registration token");
  await deviceRequest(bearer, token);
  return onMessage(messaging, payload => showAlert(payload.notification, payload.data));
}

export function disablePush(bearer) {
  return deviceRequest(bearer);
}
```

- Call enablePush from an **Enable notifications** button after login. Supply the current bearer and a function that displays a foreground alert. Catch errors and allow the user to continue without push.
- Keep the returned unsubscribe function. Call it before registering another listener or switching accounts. When permission is already granted and the user opted in, refresh registration after login and on later app starts to handle token rotation.
- For an opt-out, save the preference, unsubscribe and call disablePush while authenticated. This removes the Laravel device association. Normal POST /api/v1/logout also revokes the session and removes its device. Clear local session state on sign-out.
- Each bearer session holds one device token. A new registration replaces the previous one. Registering the same FCM token from another session transfers it and discards pending deliveries for its previous registration. Use a separate browser profile for the manager test.
- Data fields event, delivery_id, record_id, user_id and optional geofence_id are strings. Deduplicate by delivery_id. Refresh protected records using the current account. See [the event and recipient guide](FRONTEND_API.md#module-13--push-alerts).

### Laravel device API reference

Both calls use the signed-in employee's bearer token and return HTTP 204 with an empty body. These optional examples duplicate the web app calls. Run DELETE only after testing. BASE_URL is the Laravel origin without /api/v1.

```bash
curl -i -X PUT "$BASE_URL/api/v1/push/device" -H "Authorization: Bearer $EMPLOYEE_TOKEN" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d "{\"token\":\"$FCM_TOKEN\"}"
```

```bash
curl -i -X DELETE "$BASE_URL/api/v1/push/device" -H "Authorization: Bearer $EMPLOYEE_TOKEN" \
  -H 'Accept: application/json'
```

## 4. Verify delivery end to end

1. Sign in as a test employee on the web app and enable notifications. In browser Network tools verify **PUT /api/v1/push/device → 204**. This confirms registration only. Keep the browser running.
2. From a separate test manager session assign a new task to that direct report. Set BASE_URL to the server origin without /api/v1. Use a disposable account and keep tokens private.

```bash
curl -i "$BASE_URL/api/v1/tasks" -H "Authorization: Bearer $MANAGER_TOKEN" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d "{\"assigned_to\":$EMPLOYEE_USER_ID,\"title\":\"Web push delivery test\"}"
```

3. Expect HTTP 201. Wait for the next scheduler run or run the following once in the backend terminal. It processes **all** pending recipients in that environment.

```bash
php artisan push:send
```

4. With the employee tab focused, verify the callback receives task.assigned and the new task ID. Switch to another tab, assign a second task and check for one system notification. Test opt-out by removing the device and assigning a third task.
5. For API-only troubleshooting, Postman folder 09 contains **Register FCM device** and **Unregister FCM device**. Use private local variables. Registering the browser token with another bearer changes which session owns it.

## 5. Troubleshooting

| Symptom | What to check |
| --- | --- |
| Push disabled | Check the absolute credentials path, config cache and scheduler user. |
| Authorization or delivery unavailable | Check server time, OpenSSL, file permissions, IAM send permission, HTTP v1 API and outbound HTTPS. A run with no pending messages does not validate credentials. |
| Browser fails before PUT | Check notification permission, secure origin, service worker URL, VAPID public key, registration API and browser support. |
| HTTP 401, 403 or 422 | Use a valid Laravel bearer session. Cookie-only login cannot register a device. Send the FCM token as a nonempty string of 20–4096 printable non-space ASCII characters. |
| 204 but no alert | Register before triggering the event. Check that the browser config, VAPID key and service account use the same project. Check the recipient, scheduler, OS notification settings and foreground callback. |
| Repeated failures | The backend retries failed sends up to five attempts, removes UNREGISTERED devices and discards pending messages older than 24 hours. Re-register after resetting browser permissions or site data. |

For a local regression check run `vendor/bin/phpunit --filter PushTest`. These tests simulate Google responses. Confirm actual delivery with the browser steps above before release.
