# SpendWise project guide

## Purpose and status

SpendWise tracks income, expenses, budgets, and reports. The HTML/CSS/JavaScript SPA uses a shared AJAX client to communicate with its FlightPHP JSON API. Milestone 2 provides a MySQL schema and PDO DAOs; Milestone 3 adds entity services, OpenAPI/Swagger, and a Frankfurter-backed converter; Milestone 4 adds registration/login, expiring JWTs, reusable authentication/role middleware, owner-scoped CRUD, centralized errors, and separate logs. Configure a private JWT secret and apply the role migration before using auth. This is a university project; review and harden deployment settings before exposing it publicly.

## Project structure

- `frontend/index.html`, `frontend/views/`, `frontend/assets/css/`, `frontend/assets/js/`: SPA views and shared API client; application data comes from the protected API.
- `backend/composer.json` and `backend/composer.lock`: one Composer project with locked FlightPHP and Firebase JWT dependencies. Install with `cd backend; composer install`. Do not commit `backend/vendor/`.
- `backend/public/index.php`: FlightPHP front controller and request/response helpers; `backend/public/.htaccess` rewrites API paths.
- `backend/routes/api.php`: HTTP routes only. Routes parse/validate transport structure and return JSON; they must not contain SQL or call DAO methods.
- `backend/services/`: business logic and input validation. Every SQL-backed entity has a service corresponding to its DAO. `ServiceFactory` wires each service to its DAO. Services are the only application layer that calls DAOs. Do not put SQL in routes or services.
- `backend/services/ExchangeRateService.php`: external Frankfurter adapter; no key is needed. Use its current documented v2 rate format and a bounded timeout.
- `backend/dao/`: PDO prepared CRUD; `BaseDAO` owns generic SQL and entity DAOs set table/column allow-lists. Keep schema identifiers in this layer.
- `backend/config/config.example.php`: safe MySQL/JWT template; copy to ignored `config.php` for local credentials and a random JWT secret of at least 64 characters. Never put secrets in frontend or tracked config.
- `backend/database/schema.sql`: existing five-table schema; it drops and recreates tables when imported. Inspect before running.
- `backend/database/migrations/`: add-only SQL upgrades for existing databases. Before applying the role migration, run `SHOW COLUMNS FROM users LIKE 'role';` and apply it only if no row is returned. Apply each migration once; verify with `SELECT id, email, role FROM users ORDER BY id;`. Do not import the destructive baseline schema into an existing database.
- `backend/openapi.yaml`, `backend/docs/index.html`: API contract and Swagger UI. Keep documented paths, methods, schemas, errors, and examples synchronized with routes.
- `backend/tests/dao_crud_test.php`: rollback-only DAO exercise; use a disposable database. `auth_ownership_test.php` covers registration, password hashing, JWT validation, roles, and ownership with isolated SQLite fixtures.
- `docs/AI_LOG.md`: milestone-by-milestone record, including genuine generated errors or clearly marked review placeholders.

## Database and DAO conventions

The schema entities are `users`, `user_settings`, `categories`, `transactions`, and `budgets`. Users have a `role` of `admin` or `user`; new and upgraded accounts default to `user`. Public registration and generic profile updates cannot set roles. Only an authenticated admin can change roles through `PATCH /api/users/{id}/role`. No admin is seeded. Promote a verified account only after confirming its identity, using a local database administration session: `UPDATE users SET role = 'admin' WHERE email = 'verified-account-email' AND role = 'user';` then verify exactly one affected row. Never put passwords or credentials in SQL or tracked files.

User settings are one-to-one with users and use `user_id` as their primary key and API resource identifier. Categories, transactions, budgets, and settings contain user ownership references. Transactions and budgets also reference categories belonging to the same user. Regular users see and manage only their own rows; admins may manage all rows. Ownership is taken from the verified JWT for regular users, and a mismatched request-body `user_id` is rejected. Preserve these relationships and existing sample data. MySQL uses InnoDB, utf8mb4, PDO exception mode, native prepared statements, and allow-listed dynamic DAO identifiers. Missing lookups return `null`; missing update/delete operations return `false`; database exceptions are handled at the API boundary.

Services validate required fields, types, limits, enum values, positive IDs, dates/month boundaries, and reference relationships. On user writes, hash the submitted password into the existing `password_hash` column; never return or log it. Map invalid input to JSON 400, missing records to 404, constraint conflicts to 400, external provider outages to a friendly 503, and unexpected errors to a generic 500. Never include SQL, stack traces, credentials, or internal paths in responses. Do not implement pretend authentication.

## Frontend conventions

Serve `frontend/` through Apache. The shared `frontend/assets/js/api.js` attaches the bearer token and handles JSON, network errors, 401, and 403 responses. Keep SPA shell IDs (`view-container`, `page-title`); fetched views are fragments. Put view behavior in `initializePage(pageId)` and use the shared API client for application data. Do not reintroduce sample JSON as application persistence.

## Security and Git

Never commit database credentials, JWT secrets, real passwords, or private financial data. Keep `config.php`, logs, and `vendor/` ignored. Use HTTPS and suitable server-level protections for any non-local deployment. Preserve uncommitted user changes. Do not reset, overwrite, commit, push, merge, publish, or create a PR unless explicitly asked.

## Documentation and verification

README setup commands must match XAMPP paths and actual configuration. OpenAPI must match the running API. Report exactly which checks ran and which require a configured database or browser. Do not claim database/API integration passed without testing against a real database. Never import the destructive schema into valuable data or run CRUD verification against an important database.
