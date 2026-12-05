# Temporary local development authentication

For ordinary feature development only. The production Google authentication class, front controller, and database authorization schema are unchanged. Do not deploy or expose this router through a proxy, tunnel, port-forward, or public server. Use only a team-approved development Supabase project containing test/sample data. Never use production student records, production keys or credentials. The project-ref match checks configuration consistency; it cannot establish that the selected project actually contains only test data.

## Setup

1. Pull the latest `main`, run `composer install`, and configure the existing Supabase API and restricted PostgreSQL connection settings in your private `.env` as usual. Use `readonly_user` and (if needed) `aviate_writer`; the pooler usernames include the project ref. Do not share production credentials.
2. Add the following settings to `.env`, replacing the project ref with the approved test project's actual reference (the part before `.supabase.co` in its project URL):

```env
AVIATE_DEV_MODE=1
AVIATE_DEV_ROLE=instructor
AVIATE_DEV_DB_REF=your_approved_dev_ref
```

`AVIATE_DEV_ROLE=admin` simulates an administrator. This does not add users to Supabase. Google credentials are not needed for this router. Existing `AVIATE_LOCAL_WRITES=1` is still required if authorized to test writes, and existing CSRF checks remain active. Read-only developers can leave the writer connection unset.

3. Stop the normal server, if running, and start this one from the repository root:

```powershell
php -S localhost:8000 -t public tools/local-dev/router.php
```

4. Open `http://localhost:8000` (not a LAN IP or another hostname). The header identifies the simulated account as Developer (LOCAL DEV ONLY). Sign Out signs out of the local session; Resume local testing starts it again.

## Test Google SSO normally

Stop the local development server. Run `php -S localhost:8000 -t public public/index.php` with your own authorized Google account and OAuth configuration. The real front controller never loads these tools. Local and real sessions use different cookie names. Existing Google sessions may remain active until signed out.

## Tests

```powershell
php tools/local-dev/test.php
php tests/AuthTest.php
```

Verify that the local router rejects a missing opt-in or a mismatched database ref, rejects a non-local binding, and displays the simulated role when correctly configured. Start the normal server in a private browser window and verify that it still requires real Google authentication even with the local flags set. Do not test writes against real student records. This adapter implements the current `Auth::user()` and `require_admin()` interfaces, not OAuth itself. Update it if future code changes the Auth interface.

## Handoff removal

Delete `tools/local-dev/` from the repository (`git rm -r tools/local-dev`), remove the three local development settings from developers' `.env` files, and commit the removal. Deploy only the normal application with `public/` as the web document root. No changes to Google Cloud, authorized users, or the authorization schema are needed. Revoke development database credentials and remove developer access to any production data at handoff. Never deploy the local dev router.
