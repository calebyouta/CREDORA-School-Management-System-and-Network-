# CREDORA mobile apps

Three Android apps built with Capacitor around the CREDORA web platform:

| App | Package | Opens | For |
|---|---|---|---|
| CREDORA Parent | `cm.credora.parent` | School sign-in | Parents |
| CREDORA Teacher | `cm.credora.teacher` | School sign-in (+ Connect tab) | Teachers in a school |
| CREDORA Connect | `cm.credora.connect` | Connect feed | Teachers and institutions on the network |

Each app bundles a launcher (`www-src/`): a 5-screen onboarding on first launch, then an update check, then the CREDORA server. iPhone users use the website (Add to Home Screen).

## Build

Requirements: Node 20+, JDK 21, Android SDK (platform 36).

```
cd mobile
npm install
node build.mjs            # all apps
node build.mjs parent     # one app
```

Each build writes a signed APK to `../downloads/credora-<app>.apk` and records it in `../downloads/apps.json`. The website's download page (`index.php?r=site/apps`) and the update check read that file.

## Configuration: `apps.json`

- `server`: the CREDORA address the apps open. Currently a LAN test address; change it to the live `https://` domain and rebuild before distributing.
- Per app: `version`, `build`, `entry` page, badge colour and release `notes`.

## Releasing an update

1. In `apps.json`, raise that app's `build` (for example 1 → 2) and `version` (for example 1.0.0 → 1.1.0), and write the `notes`.
2. Run `node build.mjs <app>`.
3. Installed apps see "Update available" the next time they start, and on every page as a banner. Users install the new APK over the old one, and their data stays.
4. To force everyone off an old version, set `min_build` for that app in `../downloads/apps.json`. Older builds then show a blocking "Update required" screen.

## Push notifications (Firebase)

The apps can receive alerts while closed, but only after Firebase is set up. Until then, `node build.mjs` prints "Push notifications: off" and the apps rely on in-app notifications, SMS, WhatsApp and email.

1. At https://console.firebase.google.com create one project (for example "CREDORA").
2. Add three Android apps to it, using the package names `cm.credora.parent`, `cm.credora.teacher` and `cm.credora.connect`.
3. Download `google-services.json` (it covers all three apps) and save it as `mobile/google-services.json`.
4. In Project settings → Service accounts, click "Generate new private key". Save the file outside the web folder, for example `C:\Xaamp\credora-fcm.json`.
5. In `config/config.php`, set `'push' => ['fcm_service_account' => 'C:/Xaamp/credora-fcm.json', ...]`.
6. Raise `version`/`build` in `apps.json` and run `node build.mjs`. When a user signs in, the app registers the phone automatically.

Browsers (Chrome, Edge, Firefox, and Safari on iPhone when the site is added to the Home Screen) do not need Firebase. Users tap **My account → Allow notifications on this device**. Web push needs `https://` on a real domain; on a plain `http://` LAN address, browsers only allow it for `localhost`.

## SMS and WhatsApp alerts

These are set in `config/config.php` under `sms` and `whatsapp`. With `driver => 'log'` (the default), messages are only written to **Communication → Delivery log** and nothing is sent. To send real messages:

- SMS through your own Android phone and SIM (cheapest): `driver => 'httpsms'`. Install the httpSMS app on the phone, sign in at https://httpsms.com, and fill `httpsms` api_key (from httpsms.com/settings) and from (the phone's own number, e.g. 677123456).
- SMS: `driver => 'africastalking'` (fill `africastalking` username, api_key, from) or `'twilio'` (fill `twilio` sid, token, from).
- WhatsApp: `driver => 'meta'` (WhatsApp Cloud API: fill `meta` token, phone_id, and an approved `template` with one `{{1}}` body parameter) or `'twilio'` (uses the SMS Twilio account; `from` like `whatsapp:+237…`).

Then each school switches it on in **Settings → Alerts to parents by text message**, and parents choose SMS or WhatsApp in **My account**. Messages queue in the background and retry. The site sends them right after each page view, and `php cron.php` (Task Scheduler, every 5 minutes) also delivers them and runs reminders when nobody is using the site.

## Signing key: back it up

`keystore/credora-release.jks` and `keystore/keystore.properties` sign every release. Android only accepts an update signed with the same key. If you lose them, installed apps can never be updated; users would have to uninstall and reinstall. Keep a copy somewhere safe, off this PC. The `mobile/` folder is blocked from the web.

## Photos

The onboarding photos come from Unsplash (free under the Unsplash License, no attribution required): photo-1632215861513, photo-1698827623362, photo-1611432579402, photo-1567057420215, photo-1573164574397.
