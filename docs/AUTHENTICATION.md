# Microsoft Entra authentication

Phase 1 implements organization-only OpenID Connect sign-in. It requests `openid profile email` and does not request Microsoft Graph access. Only the configured tenant allowlist is accepted. First-time users remain pending until an administrator provisions and approves their account.

## Entra app registration

1. In the organization's Microsoft Entra tenant, create an app registration for a **Web** application and use a confidential client.
2. Add the exact redirect URI `https://<production-host>/auth/microsoft/callback` (for local development: `http://127.0.0.1:8012/auth/microsoft/callback`). It must match `MICROSOFT_REDIRECT_URI` exactly.
3. Record the application (client) ID and directory (tenant) ID. Create a client secret and enter its value directly in the setup wizard or deployment secret store; never commit or paste it into chat. Rotate it if exposed.
4. Do not add Graph permissions. The application needs only the OIDC scopes above.
5. Configure the app's supported account type for the organization's tenant. The application also enforces tenant allowlisting in its callback.

## Environment configuration

Set these values in the deployment environment (not in Git):

```dotenv
APP_URL=https://<production-host>
MICROSOFT_CLIENT_ID=<application-client-id>
MICROSOFT_CLIENT_SECRET=<secret-value>
MICROSOFT_TENANT_ID=<approved-tenant-guid>
MICROSOFT_TENANT_IDS=<approved-tenant-guid>[,<additional-approved-tenant-guid>]
MICROSOFT_REDIRECT_URI=${APP_URL}/auth/microsoft/callback
DEV_AUTH_ENABLED=false
UI_SHOWCASE_ENABLED=false
```

`MICROSOFT_TENANT_IDS` is the tenant allowlist. Keep `MICROSOFT_TENANT_ID` consistent with the tenant used for initial administrator provisioning. Use HTTPS in production and rotate the Entra secret before expiry. After a rotation, update the deployment secret store and restart/reload the application configuration.

## First administrator

During guided installation, enter the administrator's name, email, and local recovery password, then complete the Entra sign-in test with that same account. The installer binds the administrator to the verified tenant and immutable object ID; the app does not grant the Super Administrator role based on email alone.

## Local preview

The synthetic demo login is available only in local environment when `DEV_AUTH_ENABLED=true`. It uses synthetic development records and is not an Entra sign-in. Set it to false outside local development. The component showcase remains disabled unless `UI_SHOWCASE_ENABLED=true`; when enabled, its route and navigation require `administration.system.manage`.

## Live verification status

A staging tenant sign-in was attempted. Microsoft returned the browser to the callback, but the app rejected the tenant-scoped JWKS URI before exchanging the code. The validator has been corrected locally; a successful live sign-in remains unverified. The OIDC exchange and signature validation are covered by synthetic-key tests. Rotate any secret exposed during setup before retrying.

## Mobile sign-in

- **Android** opens `/mobile/connect` in a browser tab. A signed-out user goes straight to Microsoft; a signed-in user confirms the account. The app never sees a password. By owner request (2026-12-31) neither app offers administrator sign-in; the website's administrator page is unchanged. The website returns a code to `eliterabills://signed-in` that works once, for one minute, and only with that phone's PKCE verifier. `POST /api/mobile/v1/token` exchanges it for an access token.
- The server stores only the SHA-256 hash of a token. A token ends after 30 days without use, after 90 days, or at sign-out. Account status, permissions and the module switch are checked on every request.
- The phone encrypts its token with an Android Keystore key and excludes app data from backups.
- **iPhone** uses the normal website session and CSRF protection at `/invoices/app`. The page kept on the phone contains no account or bill data; bills opened earlier and unsent entries are in the browser's storage for that site. Signing out removes the saved bills and keeps unsent entries for that account.
- Microsoft sign-in inside the apps has not been tested, because live Microsoft sign-in is itself still unverified.
