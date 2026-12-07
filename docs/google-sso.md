# Google SSO – Aviate with Isaac

## Overview

The application uses Google OAuth for authentication and a private Supabase database table for authorization. Only explicitly approved Google accounts can access the application.

## User Roles

- Instructor: Access to all existing instructor functionality.
- Administrator: Access to all existing instructor functionality, with support for future administrator-only features.

Both roles currently have identical access to existing application features.

## Local Development Setup

1. Install PHP and Composer.
2. Run `composer install` from the project directory.
3. Configure the following variables in your local `.env` file:

```env
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=http://localhost:8000/auth/callback
```

4. Obtain OAuth credentials securely from the Google Cloud project owner.
5. Ensure PHP has the following extensions enabled:
   - curl
   - openssl
   - pdo_pgsql
   - pdo_sqlite
   - sqlite3
6. Configure a trusted CA certificate bundle in `php.ini` if PHP cannot establish HTTPS connections.
7. Start the application:

```bash
php -S localhost:8000 -t public public/index.php
```

8. Navigate to `http://localhost:8000`.

## Database Authorization

Authorized accounts are stored in `aviate_auth.app_users`.

Each account contains an email address, name, assigned role, active status, and Google account identifier.

The Google account identifier is associated with the user's record upon their first successful login.

Row Level Security is enabled. Restricted server-side database roles are used to read authorized accounts and bind Google identities. Application database roles cannot create new authorized accounts or promote users.

Account authorization and role changes are currently managed by an authorized database administrator through Supabase.

## Security Features

- Google identity verification
- Authorized email allowlist
- OAuth state validation
- Nonce validation
- PKCE
- Session expiration
- CSRF protection
- Centralized route protection
- Server-side role verification
- Secure logout
- Restricted database permissions

OAuth credentials and database passwords must never be committed to GitHub.

## Testing

Run the authentication tests:

```bash
php tests/AuthTest.php
```

Verify authorized login, unauthorized account rejection, logout, protected routes, and existing application functionality.

## Production Deployment

Before production deployment:

- Register the production HTTPS callback URL in Google Cloud.
- Review production session and cookie configuration.
- Review database permissions and authorization policies.
- Replace local-only write restrictions with appropriate authenticated write authorization.
- Confirm all intended users can successfully authenticate.
- Configure production environment secrets securely.

## Contributions

Scott contributed the original login page, authentication stylesheet, error banner, role indicators, personalized greeting, and logout interface.

These components were adapted into the existing Aviate with Isaac application and integrated with Google SSO, Supabase authorization, and centralized PHP routing.