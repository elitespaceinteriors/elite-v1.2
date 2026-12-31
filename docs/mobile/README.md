# RA Bills mobile apps: build, test and status

The plan and design are in `docs/mobile/PLAN.md`; decisions are in D-056.

## Code

| Part | Location |
|---|---|
| API | `routes/mobile.php`, `routes/mobile-bills.php`, `routes/api.php`, `app/Http/Controllers/Mobile/` |
| Android app | `mobile/android/` |
| iPhone app | `resources/js/mobile/`, `resources/css/mobile.css`, `resources/views/mobile/app.blade.php`, served at `/invoices/app` |

`mobile/android/.../Sync.kt` and `resources/js/mobile/sync.js` follow the same rules. Change them together.

## Build and check

Needs JDK 21 and the Android SDK (platform 37.2, build tools 36.1.0). On the development computer both the SDK and Gradle's files are in `E:\Android`; set `ANDROID_HOME` to `E:\Android\sdk` and `GRADLE_USER_HOME` to `E:\Android\gradle-home`.

- Android, from `mobile/android`: `gradlew testDebugUnitTest assembleDebug lintDebug`. The APK is `app/build/outputs/apk/debug/app-debug.apk`.
- iPhone app: `node --test tests/js/*.mjs`, then `npm run build`.
- API: `php artisan test tests/Feature/Invoices`.

## Try the Android app on a phone

The debug app talks only to `http://127.0.0.1:8123` on the phone, which USB forwards to the computer.

1. On the phone, turn on Developer options and USB debugging, connect the cable and accept the prompt.
2. On the computer, start a local copy with synthetic data: `php artisan serve --host=127.0.0.1 --port=8123`.
3. Run `adb reverse tcp:8123 tcp:8123`, then `adb install -r app-debug.apk`.
4. In the app, tap Continue with Microsoft. Without Microsoft settings the local site shows its login page; choose Open demo workspace.

## Release APK

`gradlew assembleRelease` builds an unsigned APK that connects to `https://hub.elitespaceinteriors.com` (another server: `-PserverUrl=https://...`). It cannot be installed until it is signed with a key held by a named person.

On 2026-12-31 the hub answered 404 for `/mobile/connect`, `/invoices/app` and `/api/mobile/v1`. It was on v1.3.21 and needs v1.5.0 or newer, which adds 12 migrations to it, before either app can be used with it.

## Status on 2026-12-31

| Check | Result |
|---|---|
| All PHP tests | 199 passed, including 11 for the mobile API and the 28 existing invoice tests |
| iPhone sync tests | 7 passed |
| Android debug APK, unit tests, lint | Built; 13 passed; no errors, 3 warnings |
| Android app on a Samsung Galaxy A07 (Android 17), by USB with synthetic data | Worked: demo sign-in through the browser, drafting, number-pad entry, saving without a connection, reopening after a force-close, a conflict, undo, sending in the background 2 seconds after Wi-Fi and mobile data returned, the PO-limit warning, the prepared bill, PDF and Excel to the share sheet, submitting, 1.5x text and signing out. No crash |
| Android app on other phones and older versions | **Not tested.** Before Android 12, background sending can be delayed by several minutes |
| Android: saving a file to the phone, sending to another app, TalkBack | **Not tested** |
| iPhone app in a desktop browser at 375x667, 390x844 and 430x932 | Drafting, entering, offline reload and later sending, a conflict, the prepared bill, preparing a PDF, submitting and signing out worked on a local server with synthetic data |
| Real iPhone or Safari | **Not tested**, including installing, the share sheet and storage limits |
| Microsoft sign-in in either app | **Not tested.** The local demo sign-in was used |
| Apache or the live host | **Not tested** |
