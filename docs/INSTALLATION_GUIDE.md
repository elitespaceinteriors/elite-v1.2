# Production installation guide

The guided installer prepares a new Elite MBOQ workspace. It checks the server, connects to an empty MySQL or MariaDB database, applies migrations and reference seed data, collects an optional Redis/SMTP configuration, creates the first Super Administrator, and verifies Microsoft Entra sign-in. It refuses to replace a database that already contains tables.

## Before opening the installer

1. Provision a production server with PHP **8.3 or newer**, Composer 2, Node.js/npm for building assets, and a supported MySQL or MariaDB server. Configure an HTTPS domain and point the web document root at the Laravel `public/` directory only.
2. Enable the required PHP extensions: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, and `xmlwriter`.
3. Confirm the PHP CLI used by the deployment runner has `proc_open` enabled before `composer install`. Composer uses it to launch child processes. On newly created Hostinger Web/Cloud accounts it is disabled by default: open **Websites → Manage site → PHP Configuration → PHP Options → disableFunctions**, remove only `proc_open`, and save. Verify the same CLI used for deployment reports `function_exists('proc_open') === true`. Enabling this function allows PHP to start subprocesses; if hosting policy does not permit it, deploy a prebuilt release with `vendor/` and make sure the deployment service skips Composer.
4. Install the project dependencies and build the frontend assets:

   ```sh
   composer install --no-dev --optimize-autoloader
   npm ci
   npm run build
   ```

5. On a fresh deployment, the first web request or Artisan command creates `.env` from `.env.example` when no installation lock or saved installer state exists. It sets production mode, disables debug output, generates a unique application key, and uses file-backed sessions/cache until setup is complete. The initial `APP_URL` is a placeholder; enter the HTTPS URL in the Microsoft Entra installer step. Keep `.env` private and writable while setup is running. Do not cache configuration yet; the installer checks that configuration cache is clear. A missing `.env` is never recreated automatically when saved installer state or an installation lock exists, because its original key protects that state and stored secrets; restore the matching environment file from a secure backup.
6. Make Laravel's `storage/` and `bootstrap/cache/` writable by the application process. Protect `storage/app/private/installation` from public access; it stores encrypted temporary installer state and the completion lock.
7. Run the installer on a single application node before adding load-balanced nodes. The setup token, progress and permanent installation lock are stored on that node's private local storage; the wizard is not a distributed setup lock.
8. Create a new, empty MySQL/MariaDB database and a least-privilege application account that can create and alter that database's tables. Prepare a readable CA bundle on the server when connecting to a remote database. Remote database TLS certificate verification is enforced.
9. In Microsoft Entra, register a single-tenant web application. The exact redirect URI is `https://<your-domain>/auth/microsoft/callback`. Keep the tenant ID, client ID, and a current client secret available for the final installer step. The person completing the connection test must sign in with the administrator email entered in step 5.

## Open and unlock the guided setup

Run this command from the project directory on the production server:

```sh
php artisan install:prepare
```

The command creates a random, one-hour setup token and prints it once. Open `https://<your-domain>/install` and enter the token. If it expires or is lost, run the command again; it rotates the token and retains saved progress. Setup actions are serialized so two operators cannot run the same step at once.

## Complete the six steps

1. **Server requirements:** confirm every PHP extension, writable path, application key, production asset manifest, and cleared configuration cache reports ready. Fix failed checks before continuing.
2. **Database:** enter the database host, port, name, username, password, and server CA bundle path. For a local database, the CA path may be blank. The installer verifies remote TLS and refuses a database with existing tables. On a new database it writes the connection settings to `.env`, switches sessions/cache to file storage while setup is in progress, runs Laravel migrations, and seeds reference/access data. An interrupted migration can be retried only against the same selected database.
3. **Redis (optional):** enter Redis connection details or choose **Skip for now**. Saved Redis values remain disabled until an administrator completes the service test in Administration settings.
4. **SMTP (optional):** enter the SMTP host, port, username, password, sender address, and transport encryption, or choose **Skip for now**. Mail remains suppressed until an administrator tests and enables an approved SMTP endpoint in Administration settings.
5. **Super Administrator:** provide the administrator's full name, Microsoft account email, and password. The password must be at least 14 characters and include upper and lower case letters, a number, and a symbol. The installer will not replace an existing user.
6. **Microsoft Entra:** enter the HTTPS application URL, tenant ID, client ID, and client secret. The URL must match the HTTPS origin currently serving the installer; configure trusted proxies correctly when HTTPS terminates at a proxy. Confirm the app registration has the exact callback URI from the preparation checklist. Continue to Microsoft and sign in using the step 5 administrator email. Setup completes only after the tenant, application credentials, callback, and administrator identity pass the OIDC connection test.

After the successful test, select **Complete installation**. The installer creates the active Super Administrator and assigns the protected Super Administrator role in a transaction, saves the collected settings, writes a permanent installation lock, and removes the temporary setup state. Sign in at `/administrator/login` with the step 5 credentials; the linked Microsoft sign-in remains available from the regular sign-in page.

## After installation

- Run `php artisan config:cache` after the wizard has completed and `.env` contains the final values. Restart PHP workers and the web service if required by the host.
- Confirm the application sign-in page, dashboard, database connection, storage access, and Microsoft Entra sign-in. Confirm debug mode is off and HTTPS is enforced.
- Configure and test Redis and SMTP in Administration settings if they were skipped. Redis is optional; email stays suppressed until its connection passes the endpoint checks.
- Configure queue workers, scheduled tasks, log rotation, monitoring, and encrypted database/storage backups. Perform a restore drill before accepting business data.
- Keep the setup token private. The wizard cannot be reopened after the installation lock is created; keep the local administrator password in the organization's password manager and use normal administrator controls for future changes.

## Recovery and limitations

If the setup token expires, rerun `php artisan install:prepare` on the server. The command refuses to prepare an already completed installation. Correct failed PHP or database checks and resume the same setup. To abandon a partial setup, have an operator with server access remove the private installer state and completion files only after confirming the selected database contains no valuable data; then prepare a fresh, empty database.

The wizard does not provision DNS, TLS certificates, Entra app registrations, hosting plans, backups, queue workers, or scheduled tasks. It does not import historical commercial records. Use the documented manual data-mapping process for any future migration.

The installer state and one-time lock use local private storage. Do not run concurrent installer sessions across multiple application nodes. Complete setup on one node first, then provision the remaining nodes from the same completed deployment and shared application storage/configuration.

The permanent lock is written before the administrator transaction commits, so failures normally roll back account creation and remove that lock. A server or process crash between the lock write and database commit can leave setup locked without an administrator. Keep the wizard closed, inspect the user/role records and installer state with server access, and restore from a consistent backup or resume only after confirming no administrator transaction committed. Do not automatically delete a completion lock on application startup.
