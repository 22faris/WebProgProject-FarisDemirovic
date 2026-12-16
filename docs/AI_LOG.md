# AI assistance log

## Milestone 1 review fixes — 2026-10-25

### Tools and contributions

- **OpenAI Codex (GPT-6)** was used to inspect the repository, read the professor review request, inspect Git status and existing frontend files, add the login and registration SPA views, extend routing and form initialization, write the root `AGENTS.md`, and prepare this log.
- Shell tools (`git`, PowerShell, `rg`, and `node --check`) were used through Codex to inspect project state and verify files. No external AI service or authentication backend was used.

### Important prompts

- The supplied task requested preserving the existing SPA, creating static login/register screens, documenting actual architecture and planned backend technologies in `AGENTS.md`, maintaining this log, verifying changes, and providing safe PR instructions without merging.
- The prior project debugging request asked Codex to inspect the real files and Git changes, diagnose the SPA view-loading issue, make minimal fixes, and report verification accurately.

### AI mistakes and corrections

1. During earlier repository inspection, Codex issued an `rg` command with malformed regular-expression quoting. `rg` returned a parse error instead of searching. This was recognized as a command construction error; subsequent checks used simpler search patterns and direct file/Git inspection. It did not modify project files.
2. During this review, Codex attempted to pass the `backend` directory itself to PowerShell `Get-Content`, which returned an access error because the path is a directory. The directory was then inspected with `Get-ChildItem`; no backend source files were found, only the reserved directories/placeholders. This did not modify project files.
3. A later PowerShell search command used double quotes around patterns containing escaped double quotes. PowerShell interpreted the inner quotes as syntax and attempted to run words from the pattern as commands. The search did not run; the command needs PowerShell single-quoted patterns (or a here-string) and was not needed for the implementation.

These examples document command/tool output mistakes, not application defects. No authentication implementation or backend behavior was generated for this milestone.

## Milestone 2 database and DAO foundation — 2026-10-28

### Tools and contributions

- OpenAI Codex inspected `AGENTS.md`, `README.md`, the frontend's transaction/profile examples, the existing ERD, Git status/history, and backend placeholder directories before editing.
- Codex implemented a MySQL schema and ERD, PDO DAO classes, a local configuration template, a CRUD demonstration script, and documentation updates in response to the user's Milestone 2 request.
- PHP 8.2.12 lint passed for every backend PHP file. The CLI has `pdo_mysql`; the available MySQL client identifies as MariaDB 10.4.32. No MySQL/MariaDB server process is running and the ignored local `backend/config/config.php` is absent. The CRUD demonstration was attempted and stopped at the missing-config check, before any database operation. CRUD and SQL import are therefore unverified and still require a configured running server.

### Important prompt

- The user requested implementing Milestone 2 database and DAO requirements, preserving Milestone 1, updating project instructions and documentation, demonstrating CRUD for each entity, running possible checks, and preparing a `milestone-2` branch without merging.

### AI mistakes and corrections

- An initial attempt to create the branch was denied because the repository's `.git` metadata is read-only in the default sandbox. The command was retried with an explicit escalation request, approved, and `milestone-2` was created from the inspected `milestone-1` branch. No project files had been edited at that point.
## Milestone 3 business logic and API — 2026-11-19

### AI tools and contributions

- OpenAI Codex (GPT-6) inspected the real repository tree, schema, DAOs, config, Composer availability, frontend, and Git branch/status; switched to `milestone3`; then authored the FlightPHP API, services, OpenAPI/Swagger page, currency conversion service, frontend Reports converter, and project documentation.
- Shell tools (`git`, PowerShell, Composer, PHP, Node) were used for inspection and verification. The current Frankfurter v2 endpoint and response format were checked against its official documentation.

### Important prompt

- The supplied Milestone 3 implementation request required preserving the five existing entities/DAOs, implementing validated services and FlightPHP CRUD routes, documenting only implemented endpoints, adding Frankfurter conversion, and updating AGENTS.md, README.md, and this log.

### AI mistakes and corrections

1. An early service-layer draft included raw SQL for checking related user/category records, which violated the project's DAO boundary. This was caught during review before API validation; the checks were changed to use `UserDAO`/`CategoryDAO` `findById()` methods through the service layer. No route or service now contains SQL statements.
2. The first route draft evaluated `serviceFor()` before parsing a request body, so a malformed JSON POST tried to connect to MySQL before it could return 400. An actual HTTP check showed the incorrect 500; body/ID validation was reordered ahead of service creation. That check also exposed that the pre-existing connection guard rejected an empty MySQL password even though the ignored local XAMPP config uses one; it now allows an empty password but still requires a DSN and username.

### Verification status

- Composer resolved and installed `flightphp/core` v3.19.5 and wrote `backend/composer.lock`. XAMPP's PHP ZIP extension had to be enabled for the install command; the extension exists locally but is disabled in the default CLI configuration.
- All backend PHP files linted successfully; JavaScript syntax and Composer manifest validation passed. HTTP checks confirmed malformed JSON and invalid IDs return 400, an unknown route returns JSON 404, invalid currency returns 400, and live EUR-to-BAM conversion returned 200. With sandbox egress blocked the same rate endpoint returned its friendly 503 response.
- The added `backend/tests/service_validation_test.php` passed all seven no-MySQL service validation cases. After the user started XAMPP MySQL, PDO connected to `spendwise`; read-only counts matched the expected sample rows (1 user, 1 setting, 5 categories, 5 transactions, 4 budgets). Collection and sample-item GETs returned 200 JSON for all entities through Flight, and all five collection GETs plus the converter returned 200 through XAMPP Apache. The Swagger HTML and OpenAPI YAML also returned HTTP 200. No database rows were changed.
- Swagger UI was not visually rendered because the computer-use browser host was unavailable. Composer install completed with no dependency changes; it emitted a non-blocking warning that Packagist metadata could not be fetched, but all locked packages were already installed.

## Milestone 4 Stage 1 — database roles and ownership map — 2026-12-13

### Tools and contributions

- OpenAI Codex verified that Milestone 3 was merged into the latest remote `main`, fast-forwarded local `main`, and created `milestone4` from it. The working tree was clean before branch changes.
- Added an `admin`/`user` role with a `user` default to the fresh-install schema and an add-only SQL migration for existing databases. Updated the ERD, OpenAPI user response schema, and `AGENTS.md` with migration, role, and future ownership guidance.
- No live database was changed. The XAMPP MariaDB services were stopped, so the migration was not run against the project's database.

### Verification

- PHP syntax check passed for backend PHP files; `backend/tests/service_validation_test.php` passed all seven cases; `node --check frontend/assets/js/app.js` and `git diff --check` passed.
- An isolated in-memory SQLite analogue confirmed an existing user row remained intact after adding the default role, both role values were represented through `UserService`, password hashes stayed hidden, new users defaulted to `user`, and generic user updates rejected role assignment. This does not validate MySQL/MariaDB execution of the migration.
- The first inline PHP test invocation failed due to PowerShell argument quoting before the test ran. The same test was rerun from a uniquely named temporary script and passed; the temporary file was removed.

### Scope

- Ownership enforcement, login, JWT, authentication/authorization middleware, and frontend connection remain future Milestone 4 work. No admin was seeded or promoted.

## Milestone 4 Stages 2–9 — authentication, authorization, logging, and connected frontend — 2026-12-13

### Implementation

- Added the locked `firebase/php-jwt` dependency and a configurable HS256 JWT service with issuer/audience checks and expiry validation. Added registration, login, `/auth/me`, and stateless logout routes. Registration hashes passwords through the existing `UserService`, always creates role `user`, rejects duplicate email addresses, and creates default BAM settings. Public registration and profile updates cannot change roles.
- Added reusable FlightPHP JWT authentication and role middleware. Protected financial routes derive the regular user's owner ID from the verified token; owner-scoped DAO methods restrict reads, updates, and deletes. Transaction/budget categories are checked against the same owner. Admin routes can manage all users and all entities; role assignment is admin-only. Category ownership is immutable after creation to preserve dependent transaction/budget ownership.
- Added request/error middleware, centralized JSON errors, and a reusable JSON-lines logger. It records requests and statuses, registration/login results, CRUD changes, authorization/authentication failures, and Frankfurter calls without logging request bodies, passwords, tokens, or credentials. `backend/logs/` is ignored by Git.
- Replaced the sample-data frontend with a shared fetch client, real login/registration/logout and profile flows, role-aware navigation, and AJAX CRUD for users, settings, categories, transactions, and budgets. Dashboard and reports are calculated from API data; the Frankfurter converter remains available on Reports. Removed the unused `sampledata.json` file. Added API loading, empty, success, and error feedback.
- Updated OpenAPI, README, and this guide for bearer authentication, role requirements, setup, migration, configuration, and account promotion. Added `backend/tests/auth_ownership_test.php` using isolated in-memory SQLite fixtures.

### Verification

- PHP 8.2.12 syntax checks passed for all non-vendor backend PHP files. `service_validation_test.php` passed all 7 cases. `auth_ownership_test.php` passed registration, hashing, duplicate handling, login, valid/tampered/expired JWTs, roles, and owner-scoped settings/categories/transactions/budgets. `node --check` passed for both frontend scripts. `composer validate --no-check-publish` passed. `git diff --check` passed; Git printed only line-ending conversion warnings.
- Live read-only inspection connected to the configured `spendwise` database. The role column was already present as `ENUM('admin','user') NOT NULL DEFAULT 'user'`; counts were one user, one settings row, five categories, five transactions, and four budgets. No migration was run, no account was promoted, and no database rows were changed by this work.
- Through XAMPP Apache, missing and invalid bearer tokens returned JSON 401; an unknown route returned JSON 404; a valid signed token for the existing regular account returned `/auth/me` and category data without a password hash; the admin-only users route returned JSON 403; an authenticated Frankfurter conversion returned 200; invalid registration JSON returned 400; and an invalid login returned generic 401. Request, failed-login, and authorization-rejection log entries were present; a scan found no bearer token in the logs.
- The first middleware HTTP probe exposed an implementation defect: Flight's global exception callback wrote an error response but middleware exceptions escaped dispatch before Apache sent it, producing empty 200 responses. The front controller now catches dispatch exceptions, invokes the same central JSON handler, and sends the response; repeated HTTP checks returned the required status/body.
- Two initial test commands also exposed test-harness mistakes and were corrected: the settings update fixture passed arguments in the wrong order, and changing the final JWT base64url character did not always alter the decoded signature bits. The fixture now uses the service signature and changes a signature character deterministically. An initial Python YAML parser check could not run because `python.exe` is inaccessible in this environment; OpenAPI was reviewed and served through Apache, but a dedicated YAML parser validation was not completed.
- A Composer lock refresh attempted after changing only the package description could not reach Packagist. `composer validate --no-check-publish` passed afterward, and no dependency version change was needed.

### Not verified

- No live account registration/login was performed because the existing account password is unknown; those flows were tested in isolated SQLite service tests, and the protected HTTP routes were tested using a signed token for the existing account. No records were added or removed for testing.
- The role migration was not executed because inspection showed the role column already exists. A live admin account and live admin CRUD were not tested; the existing database has no admin. Browser-driven SPA interaction was not run. Failed Frankfurter provider behavior was not induced. These require a browser/provider failure simulation and a test/admin account in an isolated or backed-up database.

## Final Milestone 4 browser and integration audit — 2026-12-13

### Environment and browser availability

- Confirmed the branch remained `milestone4` and preserved all existing uncommitted work. The frontend, API and Swagger URLs were reachable through local Apache. Windows service entries reported `wampapache64` and MariaDB stopped, but Apache HTTP requests succeeded and PDO connected to `spendwise` running MariaDB 10.4.32. No service control changes were made.
- Tried the available `@oai/sky` and CUA browser helpers; both failed to start with a missing-path error. Playwright and Puppeteer were not installed. Per the request, this audit used HTTP integration and static asset checks instead; no browser interaction, visual/responsive test, or console inspection is claimed.

### Reported category and transaction issues

- A regular account created, read, updated, and deleted its own category over the API. The row's `user_id` matched the authenticated account; attempting to supply another account's `user_id` returned 403, and attempting to read the other account's category returned 404. No backend category-creation restriction was found. Browser form submission could not be verified without the browser helper.
- The database requires `transactions.category_id` and enforces its category relationship. Both regular and admin transaction-create requests without a category returned 400; regular and admin transaction creation with an owned/selected category succeeded. The frontend category select is required. Admins do not bypass the required category rule. No ownership check was weakened.

### Integration checks

- Ran a 61-assertion HTTP suite and a 15-assertion supplementary suite using temporary, randomly named regular accounts. Tested regular registration/login, invalid password, duplicate registration, profile and settings, self-role-change rejection, regular CRUD for categories/transactions/budgets, owner spoofing, cross-user 404 isolation, and post-logout requests without a token.
- Tested admin user/settings/category/transaction/budget CRUD and role promotion/demotion through the live API using a short-lived JWT signed by the configured test harness for the existing database admin row. This verifies the protected admin routes and current-role checks, but it does not test the administrator's password login. Password hashes were absent from user/profile responses.
- Missing/invalid/expired tokens returned JSON 401; regular requests to admin-only operations returned JSON 403; malformed/invalid inputs returned 400; Frankfurter conversion returned 200 and invalid currency returned 400. After logout, a request without a token returned 401. A retained copy of the stateless JWT remains usable until expiry; the SPA removes its stored token on logout.
- The generated regular test accounts and admin-created test account were deleted using their exact generated IDs and emails. Database counts for users, settings, categories, transactions and budgets returned to their pre-test values. Existing accounts and records were not changed.
- The login/register, dashboard, transactions, budgets, categories, reports, profile/settings and users view files, SPA scripts, OpenAPI and docs URLs returned HTTP 200. This confirms they are served, not that their interactive controls were browser-tested. No `sampledata.json` references remain. Error log lines parsed as JSON; scans found no bearer token, `password_hash`, or `jwt_secret` in the error log.

### Audit limitations and result

- No project code defect was reproduced in the two reported backend cases, so no source changes were needed in this audit. This audit's only tracked-file update is this log entry; previous Milestone 4 implementation changes remain preserved on the branch.
- The first HTTP test harness run stopped on a response-unwrapping mistake after successful temporary registrations/logins; it cleaned both accounts. The corrected suite and supplementary suite then passed and restored baseline counts.
- A true browser walkthrough (navigation, visible loading/empty/success/error messages, 401 redirect, 403 display, responsive layout and console/network inspection), admin password login, and provider-outage simulation remain unverified because browser automation was unavailable, the existing account credentials were not supplied, and provider failure was not induced.

## Milestone 4 browser audit follow-up — 2026-12-14

### Browser and live-data checks

- Browser automation became available for this follow-up, so the browser limitation above applies to the 2026-12-13 run only. Confirmed the local SPA and API were served through Apache and that an unauthenticated protected collection returned HTTP 401. The supplied test account successfully logged in and the application identified it as an administrator; the admin navigation included User Management. No pre-existing administrator data was changed.
- Registered a uniquely named temporary regular account through the SPA, logged in, and confirmed its dashboard showed live empty-state data and omitted admin navigation. A wrong-password attempt displayed the generic “Invalid email or password.” response. Logout returned to the login view.
- Through the regular-user SPA, created, edited, and deleted a category; created, edited, and deleted a transaction linked to that category; and created, edited, and deleted a monthly budget. Updated the temporary account's name and preferred currency through Profile & Settings. Each operation returned the expected success/empty UI state. The category delete confirmation was shown before deleting the test category.
- The Reports converter sent a real API request and showed “Exchange rates are temporarily unavailable. Please try again later.” The server recorded an external-provider failure. Conversion success is not claimed for this run. Browser console error/warning inspection returned no entries during the page CRUD checks.
- Logged out and removed only the uniquely named temporary audit account after verifying that exactly one matching regular user existed in the configured `spendwise` database. Its settings row was removed by the existing foreign-key cascade; category, transaction and budget counts did not change during account cleanup. The supplied administrator account and other existing data were left intact.

### Frontend issue found and corrected

- The hidden admin-only owner dropdowns in the category, transaction and budget forms had the HTML `required` attribute. Browsers validate hidden required controls, so a regular user's category form was blocked before an AJAX request was sent. Removed `required` from those hidden selectors and set it in `setupOwnerSelect()` only after confirming the current account is an administrator. Retested regular-user category, transaction and budget create/edit/delete in the browser. Added `cache: "no-store"` when loading SPA fragments and a Milestone 4 query on the shared script URLs after a stale cached fragment initially obscured the fix.
- The admin walkthrough then found that `updateShell()` ran before fetched page fragments were inserted. Their `data-admin-only` owner selectors and table columns therefore stayed hidden for administrators. `showPage()` now reapplies shell/role visibility after injecting each fragment and before initializing it. Verified visible admin owner selectors on Categories, Transactions, and Budgets; used them to create, edit, and delete temporary records owned by a different existing user.

### Verification and remaining limits

- PHP syntax checks passed for 30 backend files; `service_validation_test.php` passed 7 cases; `auth_ownership_test.php` passed its registration, hashing, duplicate, JWT, role and ownership checks. `node --check` passed for `frontend/assets/js/api.js` and `frontend/assets/js/app.js`; `composer validate --no-check-publish` passed; `git diff --check` passed with line-ending conversion warnings only. HTTP checks returned 401 for a protected request without a token and 200 for the frontend, Swagger UI, and OpenAPI files.
- `backend/logs/info.log` and `error.log` parsed as JSON lines, are ignored by Git, and had no matches for bearer tokens, `password_hash`, `jwt_secret`, or authorization headers. The error log included authentication rejection, failed login, request rejection, and Frankfurter failure events.
- The first JavaScript syntax command was run from the backend directory with root-relative paths and failed to find the files. It was rerun from the repository root and passed. A PowerShell log-check attempt initially used `$error`, a built-in read-only variable; it was rerun with a different variable name.
- Browser checks verified role-aware navigation, but the current browser run did not directly exercise a 403 action or an expired-token redirect, nor did it perform an admin mutation on pre-existing records. Those protections were covered by the earlier API/test-harness audit and source inspection, not claimed as browser-tested here. Frankfurter success is also unverified because the provider request failed during this run. No commit or push was made.
- The administrator UI also created a temporary regular account, edited its details, promoted and demoted its role, created/updated/deleted that account's settings, and deleted the temporary account. Cross-owner admin category, transaction, and budget CRUD was completed through the UI and its test rows were deleted; no existing account fields or existing financial rows were edited. A guest opening the dashboard navigation was returned to Login. The new `updateShell()` change was syntax-checked after the first checks; full checks were rerun following the final source change.

## Admin-selected dashboard overview — 2026-12-15

- Added authenticated `GET /api/dashboard/overview`. It defaults to the identity supplied by authentication middleware. A regular user cannot select a different account; an admin may select an existing account. The service composes the existing user, category, transaction and budget services, which use the existing DAOs and owner-scoped reads. Entity CRUD endpoint behavior was left unchanged.
- Added an administrator-only Dashboard selector, defaulting to “My spending”, with a visible selected-account label. Selecting a different user reloads all dashboard sections through the shared AJAX client. A loading status is shown; request sequencing prevents an earlier response from replacing the latest selection. Regular users do not see the selector and the server rejects a mismatched user ID with 403.
- The selector uses the existing admin-only user list; `UserService` removes password hashes from user responses. The dashboard endpoint returns only the selected user's safe ID/name summary plus their categories, transactions and budgets. No schema change or database write was made.
- Verification run: PHP syntax checks passed for the modified backend files; `auth_ownership_test.php` passed with new isolated SQLite assertions for a user's default scope, rejection of cross-user selection, admin default scope, admin selection of another account, missing-user 404, and absence of password hashes; `service_validation_test.php` passed 7 cases; `node --check` passed for `app.js` and `api.js`; `git diff --check` passed with existing line-ending warnings.
- The initial implementation checks did not reach the database because the default MySQL port had no listener. A later final check confirmed PDO connected to the configured `spendwise` MariaDB 10.4.32 instance through its configured connection. Read-only counts before and after the browser check were unchanged: users 4, settings 3, categories 13, transactions 12, budgets 6.
- In the local browser, the existing admin account opened its own dashboard with “My spending” selected; the selector listed accounts without credential fields. Selecting another existing account updated the displayed owner and its financial overview; returning to “My spending” restored the admin's own empty overview. Logout returned to Login. No account or financial rows were created or modified.
- An unauthenticated HTTP request to `/api/dashboard/overview` returned 401. Regular-user cross-account denial and nonexistent-account 404 are covered by the passing isolated SQLite service test; a live regular-user browser session was not run.
