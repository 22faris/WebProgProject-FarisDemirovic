# SpendWise | Expense Tracker

SpendWise is a PHP and JavaScript expense tracker built for the Web Programming course. The single page frontend talks to a FlightPHP REST API. The backend uses PDO and MySQL/MariaDB for persistence, JWT bearer tokens for authentication, role and ownership checks for authorization, and Frankfurter for currency conversion.

## Architecture

```text
frontend/ HTML/CSS/JavaScript SPA
  -> assets/js/api.js (AJAX, JSON, bearer token, common error handling)
backend/public/index.php (FlightPHP front controller)
  -> routes/api.php -> middleware -> services -> DAOs -> MySQL/MariaDB
                                  -> Logger -> backend/logs/{info,error}.log
backend/openapi.yaml + backend/docs/ (Swagger UI)
```

The database entities are users, user settings, categories, transactions, and budgets. Services validate business rules, DAOs contain prepared SQL, and middleware verifies JWTs and enforces roles. Regular users can access only their own financial records. Transaction and budget categories must belong to the same user. Admins can manage all users and entity records.

## Requirements

- XAMPP Apache and MySQL/MariaDB, PHP 8.1 or newer, PDO MySQL enabled.
- Composer 2 and Node.js for optional JavaScript syntax checks.
- Apache `mod_rewrite` and `.htaccess` overrides enabled.

Install locked backend dependencies:

```powershell
cd C:\xampp\htdocs\WebProgProject-FarisDemirovic\backend
composer install
```

## Local setup

1. Start Apache and MySQL/MariaDB in XAMPP.
2. Create a local database named `spendwise` if it does not exist. For an empty database only, you may import `backend/database/schema.sql`; that file drops and rebuilds tables, so **never import it over a database with data you need**.
3. Copy `backend/config/config.example.php` to `backend/config/config.php`. Set the local DSN, database username, and password. Generate a JWT secret with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` and put the resulting 64-character value in `jwt_secret`. Keep `config.php` private; it is ignored by Git.
4. For an existing database, take a backup first, check whether `users.role` exists, and apply the additive migration only if needed:

   ```sql
   SHOW COLUMNS FROM users LIKE 'role';
   -- If the command returned no row, execute backend/database/migrations/20261213_add_user_role.sql.
   SELECT role, COUNT(*) FROM users GROUP BY role;
   ```

   Existing accounts become regular users by default. The migration preserves rows and relationships. Do not reimport the baseline schema into an existing database.
5. Open `http://localhost/WebProgProject-FarisDemirovic/frontend/`. API documentation is at `http://localhost/WebProgProject-FarisDemirovic/backend/docs/`.

Public registration creates a regular user and default BAM settings. It never accepts a role. To make an administrator, first verify the account owner, then use a local database administration session:

```sql
UPDATE users
SET role = 'admin'
WHERE email = 'verified-account-email' AND role = 'user';
```

Confirm one row was changed. Do not place credentials or passwords in SQL or source files. Admins can later promote or demote accounts in the User Management page.

## Sign in and permissions

Register through the SPA, sign in, and the API returns a signed HS256 JWT that expires after the configured `jwt_ttl_seconds` (default one hour). The browser stores the token for the current SPA session and sends it in the `Authorization: Bearer ...` header on protected API calls. An expired/invalid token clears local state and sends the user to login. A 403 response displays the API's permission message.

Regular users can manage their profile/settings and their own categories, transactions, and budgets. Administrators can manage all users and all entities. The browser keeps the JWT in `localStorage` until logout or expiry; because access tokens are stateless, a copied token remains usable until expiry. Keep the secret private and use a short lifetime appropriate to the deployment.

## API and external rates

The API is rooted at `backend/public/api`. Registration and login are public. All other API routes require a bearer token. `/api/users` and role changes are admin-only. User settings use `user_id` as their resource ID. Unauthenticated requests return 401; authenticated users without permission receive 403. Errors have the form `{ "error": { "code": "...", "message": "..." } }`.

The Reports page uses the protected `/api/exchange/convert` endpoint, which fetches Frankfurter v2 reference rates. No provider key is required; PHP needs outbound internet access. Requests, successful authentication, external API calls, and failures are recorded in `backend/logs/info.log` and `backend/logs/error.log`. Logs are ignored by Git and exclude credentials, tokens, and raw request bodies.

Swagger UI is served from `backend/docs/` and reads `backend/openapi.yaml`. Its UI bundle is loaded from a public CDN and needs internet access.

## Checks

From the repository root:

```powershell
Get-ChildItem backend -Recurse -Filter *.php | Where-Object { $_.FullName -notmatch '\\vendor\\' } | ForEach-Object { php -l $_.FullName }
php backend/tests/service_validation_test.php
php backend/tests/auth_ownership_test.php
node --check frontend/assets/js/api.js
node --check frontend/assets/js/app.js
```

`backend/tests/dao_crud_test.php` is for a disposable test database only. Do not run it against valuable data. Live MariaDB and browser checks require those local services to be running.
