# RA Bills mobile apps: plan

**Status:** Approved by the owner on 2026-12-31 and built. What was tested, and what was not, is in `docs/mobile/README.md`. Differences from this plan: SQLite is used directly instead of Room; Android uses the phone's own font because Manrope and DM Sans were not in the approved downloads; Android platform 37.2 was also installed because current Android libraries need it to compile; there is no separate item endpoint, because the whole bill is returned.

Two deliverables for the RA Bills & Invoices module:

- **Android:** a native app in Kotlin and Jetpack Compose. No PWA and no web page wrapped in an app.
- **iPhone:** an installable web app (PWA), added to the home screen from Safari.

Both use the same server API. The server does every calculation and every permission, PO-limit and GST check; the apps only display its results.

## What is on this computer

| Item | Result |
|---|---|
| JDK | Temurin 21 with compiler: usable |
| Android SDK, emulator, adb, Gradle, Android Studio | Not installed |
| Android phone connected | None found |
| Windows Hypervisor Platform | Off. The emulator is expected to need it; turning it on needs administrator rights and a restart |
| Disk and memory | 363 GB free on C:, 921 GB on E:, 31 GB RAM: enough |
| PHP and Node | PHP 8.3.37, Node 24. Existing invoice tests: 28 passed |

## Screens

Bottom bar: **Bills**, **New bill**, **Account**. Actions sit at the bottom of the screen within thumb reach.

1. **Sign in:** one button, which opens the website's own sign-in page.
2. **Bills:** search by RA number or client; cards show number, client, project, status and total; pull to refresh.
3. **New bill:** search approved POs, choose one, confirm, and open the new draft.
4. **Bill:** claim, GST and total; cumulative billed; amount above the PO limit; BOQ items with search. Buttons for Prepared bill and Submit.
5. **Item measurements (main site screen):**
   - Top: item, unit, PO limit, claimed earlier, this claim and quantity above the limit.
   - Middle: measurement lines. Tap to edit, swipe to delete with Undo (plus a visible Delete button).
   - Bottom: large number pad. **Next** moves through location, number, length, width and height. **Save and add another** keeps the last location. A minus key records deductions.
   - Only the fields the unit needs are shown. Previous and Next item buttons avoid going back to the list.
6. **Prepared bill:** the five existing sheets, with PDF and Excel to save or share.
7. **Submit:** summary, optional note, and a clear warning that the bill will be frozen.
8. **Account:** name, waiting changes, sign out.

Look: burgundy `#802E31`, warm white and stone surfaces, Manrope and DM Sans, text on every status badge, 48dp minimum touch targets, large-text and TalkBack/VoiceOver support.

**Stays on the website in the first version:** invoice number and date, client/bank/GST details, and NT items. "Record PO amendment" is not included, as the owner removed it. Quantities above the PO limit are therefore shown as awaiting amendment, with no action. Certification, review, TDS, retention and advances are not built on the server and are not shown.

## API

Base path `/api/mobile/v1`, JSON only. Every route requires a valid token, an approved account and the module switched on, plus the listed permission. Bill routes also check that the user may see that bill's quotation.

| Endpoint | Permission |
|---|---|
| `POST token`, `DELETE token` | One-time sign-in code / signed-in user |
| `GET me` | Signed-in user |
| `GET bills` | `invoices.view` |
| `GET purchase-orders`, `POST bills` | `invoices.create` |
| `GET bills/{id}` | `invoices.view` |
| `PUT` and `DELETE bills/{id}/measurements/{uuid}` | `invoices.edit` (own draft) or `invoices.edit_all` |
| `GET bills/{id}/sheets/{name}` | `invoices.view` |
| `GET bills/{id}/download/{pdf or xlsx}` | `invoices.view` and `invoices.download` |
| `POST bills/{id}/submit` | `invoices.view` and `invoices.submit` |

Server changes:

- Endpoints call `RaBillService`, `RaBillingService` and `RaBillWorkbook`. List scoping and the one-draft-per-form rule (D-053) move from `RaBillController` into a shared service, so web and mobile cannot drift apart.
- A measurement line is saved whole, in one transaction, through the existing service rules.
- Amounts travel as text, never as floating-point numbers.
- The module switch currently matches `/invoices` paths only, so API routes get an explicit check.
- The iPhone app uses the same controllers under `/invoices/app`, with the website session and CSRF protection instead of a token.
- Two migrations: `mobile_access_tokens`, and a unique client ID and revision on `ra_measurements`.

## Sign-in and token storage

1. The Android app opens the website's sign-in in a secure browser tab. Only Microsoft sign-in is offered (owner request after approval), and the app never sees a password. No change to the Microsoft app registration is expected.
2. The website returns a one-time code, valid for one minute and tied to that phone (PKCE).
3. The app exchanges it for a random access token. The server stores only its hash.
4. The phone encrypts the token with a key in Android Keystore and excludes it from backups.
5. Proposed lifetime: 30 days without use, 90 days at most. Disabling an account or signing out takes effect at the next request.

This needs **no new Composer package**, so `composer.lock` stays unchanged and release builds keep working. Laravel Sanctum was rejected for that reason.

The iPhone app uses the normal website session (two hours by default), so iPhone users sign in more often.

## Measurements without a signal

- Bills opened earlier can be read offline. Measurement lines can be added, changed and deleted offline.
- Each line shows Saved, Waiting to send, or Needs attention. Totals show "Updates after sending", because only the server calculates.
- Each line has its own ID, so sending it twice cannot create a duplicate.
- If someone else changed the same line, the app shows both versions and asks which to keep.
- If the bill was submitted meanwhile, the entries stay on the phone, marked as not accepted.
- Drafting, downloading and submitting need a connection. Submit is blocked while entries are waiting.
- Android sends in the background. iPhone sends when the app is open, because iOS does not support background sending for web apps. iOS may also clear stored web data, so the app says when entries are still unsent.

## Build and test

| Part | Location | Checks |
|---|---|---|
| API | `routes/mobile.php`, `app/Http/Controllers/Mobile/` | Feature tests: every endpoint without a token, without permission, for another user's bill, with a disabled account and with the module off; duplicate sends; conflicts; same figures as the web page. Existing tests must still pass |
| Android | `mobile/android/` | Gradle debug APK, unit tests, Compose UI tests, then the full journey on an emulator or phone against a local server with synthetic data |
| iPhone | `/invoices/app` | Browser checks at 375x667, 390x844 and 430x932, offline and installed-style layout. A real iPhone will not have been tested unless someone does it |

Android libraries: Compose, Navigation, WorkManager, AndroidX Browser, OkHttp and kotlinx.serialization. The iPhone app adds no npm package.

**Release packaging:** `mobile` is in the skipped folders of `scripts/build-production.ps1`, so the Android source does not ship to the web server.

Order: API and tests, Android, iPhone, then documentation and full checks.

## Downloads needed

From `dl.google.com`, sizes from Google's package index on 2026-12-31. Installing means accepting the Android SDK licence.

| Package | Size |
|---|---|
| `commandlinetools-win-17093898_latest.zip` | 148 MB |
| `platform-tools_r37.0.3-win.zip` | 8 MB |
| `platform-36_r02.zip` | 66 MB |
| `build-tools_r36.1_windows.zip` | 59 MB |
| `emulator-windows_x64-16970787.zip` (emulator only) | 457 MB |
| `x86_64-36_r07.zip`, Android 16 image (emulator only) | 1,895 MB |

Total: about 2.6 GB, or about 0.3 GB when testing on a real phone. Gradle (`services.gradle.org`) and the libraries above (Google Maven, Maven Central) come on top; their size has not been measured. Everything would go in `E:\Android`, outside the repository.

## Owner decisions

All recommendations below were accepted on 2026-12-31, with a real Android phone for testing.

| # | Decision | Recommendation |
|---|---|---|
| 1 | Install the tools above and use the listed libraries | Yes |
| 2 | Test on an emulator or a real phone | A real Android phone by USB: smaller download, no restart, closer to site use |
| 3 | Offline work | Measurements only |
| 4 | Android sign-in | Website sign-in, kept for 30 days without use |
| 5 | Name and permanent app ID | "Elite RA Bills", `com.elitespaceinteriors.rabills` |
| 6 | Oldest Android version | Android 8.0 |
| 7 | Distribution | Share the APK file directly first; Play Store later if wanted |

Needed later, not to start: the live website address (HTTPS), and who keeps the Android signing key. Losing that key prevents updates to installed apps.

**Risk:** `docs/AUTHENTICATION.md` says live Microsoft sign-in has not yet been verified. The apps depend on it for everyone except the administrator.
