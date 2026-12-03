# Microsoft Entra authentication

Phase 1 implements organization-only OpenID Connect sign-in. It requests `openid profile email` and does not request Microsoft Graph access. Only the configured tenant allowlist is accepted. First-time users remain pending until an administrator provisions and approves their account.

## Entra app registration

1. In the organization's Microsoft Entra tenant, create an app registration for a **Web** application and use a confidential client.
2. Add the exact redirect URI `https://<production-host>/auth/microsoft/callback` (for local development: `http://127.0.0.1:8012/auth/microsoft/callback`). It must match `MICROSOFT_REDIRECT_URI` exactly.
3. Record the application (client) ID and directory (tenant) ID. Create a client secret and store its value in deployment secret management; never commit it.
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

Create the first administrator only after confirming the user's immutable Entra object ID and tenant ID through an organization-controlled source. On the trusted server, run the documented command with explicit IDs:

```shell
php artisan elite:bootstrap-super-administrator <tenant-guid> <object-guid> <name> <email>
```

The command refuses to operate outside the configured tenant allowlist. Protect and audit access to the server console. Do not grant this role based only on an email address.

## Local preview

The synthetic demo login is available only in local environment when `DEV_AUTH_ENABLED=true`. It uses synthetic development records and is not an Entra sign-in. Set it to false outside local development. The component showcase is similarly local-only and requires `UI_SHOWCASE_ENABLED=true`.

## Not yet verified

No live tenant, client ID, client secret, redirect URI, administrator identity, or Entra consent was supplied. The OIDC exchange and signature validation are covered by automated tests using synthetic keys, but a real tenant sign-in remains to be verified during deployment planning.
