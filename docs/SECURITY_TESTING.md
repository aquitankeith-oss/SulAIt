# SulAIt! Phase 15 — Security Testing Checklist

## Audit scope and status

This checklist documents a source-code review of the `main` branch. It is not a penetration-test certificate. Run the manual tests below against a local test database before treating any result as passed.

### Source review findings

| Area | Source review result | Runtime status |
|---|---|---|
| Password hashing | Registration uses `password_hash(..., PASSWORD_DEFAULT)`; login uses `password_verify` and `password_needs_rehash`. | Not runtime-tested |
| Session fixation | Login regenerates the session ID; logout now clears and regenerates the ID. Strict mode and cookie-only sessions are enabled. | Not runtime-tested |
| Session cookies | HttpOnly, SameSite=Lax, path-scoped; Secure is set when HTTPS is active. | Not runtime-tested |
| PDO / SQL injection | PDO exception mode, native prepares, and parameterized values are configured. Table/column identifiers in the record helper come from a fixed allowlist. | Not fuzz-tested |
| Household authorization | Pages/processors use active-household membership and owner/member checks. Shopping additionally checks assigned shopper and household in its SQL. | Not runtime-tested |
| CSRF / POST | State-changing handlers use POST-only guards and CSRF validation. | Not runtime-tested |
| Purchase transaction | Confirmation starts a transaction, locks the list and its item rows, recomputes totals server-side, and rolls back on failure. A unique purchase-per-list constraint prevents duplicates. | Not concurrency-tested |
| Foreign keys | Schema defines InnoDB tables, foreign keys, unique constraints and CHECK constraints. | Not verified against the live database |
| Error handling | PDO exceptions are logged; production debug output is now off by default. | Not runtime-tested |

## Manual test prerequisites

- Use a disposable test database or take a verified backup first.
- Create two separate accounts: **Account A** (Owner of Household A) and **Account B** (Member of Household A).
- Create **Household B** and its owner/member accounts to test cross-household isolation.
- Create a draft grocery list in Household A, assign it to Account B, add at least one product, and mark it Ready.
- Keep the browser developer tools Network tab open when testing HTTP status codes.
- Do not run destructive tests against real household data.

## Test cases

| ID | Test | Steps / payload | Expected result |
|---|---|---|---|
| SEC-01 | Unauthorized dashboard access | Log out; open `/sulait/dashboard.php` directly. | Redirect to login; no dashboard data is shown. |
| SEC-02 | Direct access to protected module | Log out; open `/sulait/shopping/`, `/sulait/reports/`, and `/sulait/lists/`. | Redirect to login. |
| SEC-03 | Cross-household record URL | Log in as Household A user; replace a list/product/budget/pantry ID in the URL with a known Household B ID. | 404 or access denied; no foreign data is displayed. |
| SEC-04 | Member opens another member's list | As a member, open `lists/view.php?id=...` for a list assigned to a different shopper or not assigned. | 404; no list contents are disclosed. |
| SEC-05 | Member confirms another shopper's purchase | As Account B, POST to `shopping/confirm.php` with a list ID assigned to another member or belonging to Household B. | Rejected; no purchase, expense, price-history, pantry or list-status changes. |
| SEC-06 | Member updates owner-only data | As Account B, submit valid-CSRF POSTs to owner-only household/product/budget/list-management actions. | 403 or rejected; database records remain unchanged. |
| SEC-07 | Delete restricted pantry record | As Account B, POST `action=remove` to `reports/process.php` with a valid pantry ID and valid CSRF token. | 403; pantry row remains. |
| SEC-08 | Delete another household's pantry record | As Household A owner, POST `action=remove` using a Household B pantry ID. | No Household B row is deleted. |
| SEC-09 | SQL injection in login | Try email value `' OR 1=1 -- ` with any password. | Generic login failure; no account is authenticated. |
| SEC-10 | SQL injection in record ID | Try URL IDs such as `1 OR 1=1` or `1' OR '1'='1`. | Invalid ID / 404; no extra rows are returned or modified. |
| SEC-11 | SQL injection in text fields | Enter SQL-looking text in list name, store name and product name. | Stored only as ordinary text (if validation accepts); no SQL executes. Output remains escaped. |
| SEC-12 | Missing CSRF token | Remove `csrf_token` from a valid POST form and submit. | Request rejected/redirected; no data changes. |
| SEC-13 | Invalid CSRF token | Change one character in `csrf_token` and submit. | Request rejected/redirected; no data changes. |
| SEC-14 | GET to a processor | Open `shopping/confirm.php`, `lists/process.php`, `reports/process.php` directly using GET. | Redirect/reject; no state changes. |
| SEC-15 | Duplicate purchase confirmation | Confirm a ready list once; replay the same POST or refresh the confirmation request. | Second attempt rejected; exactly one purchase and one purchase expense exist; pantry and price history are not duplicated. |
| SEC-16 | Concurrent confirmation | Submit the same valid confirmation from two browser sessions at nearly the same time. | One transaction succeeds; the other is rejected; one purchase per list. |
| SEC-17 | Tampered purchase total | Modify any client-side total/subtotal field before POST. | Server ignores client total and calculates from validated quantities and unit prices. |
| SEC-18 | Tampered item ID | Add a list-item ID from another list to submitted status/qty/price arrays. | Confirmation rejected; transaction rolled back; no rows changed. |
| SEC-19 | Shopper assignment tampering | Change `list_id` to another list or change posted shopper/user IDs. | Server uses authenticated user ID and verifies assignment; unauthorized list rejected. |
| SEC-20 | Logout invalidation | Log in, record the session cookie, log out, then replay the old cookie. | Old authenticated session is rejected; user must log in again. |
| SEC-21 | Password storage | Register a test account and inspect only the `password_hash` column in the test database. | Stored value is a one-way password hash, not the plaintext password. |
| SEC-22 | Output escaping | Use a test name such as `<script>alert(1)</script>` in a permitted text field and view the page. | Text is displayed literally; no script executes. |
| SEC-23 | Session timeout | In a test browser, wait beyond the configured 2-hour inactivity timeout or temporarily lower it in a local-only test copy. | Session expires and user is redirected to login. |
| SEC-24 | Database constraints | In a disposable database, attempt invalid cross-household pantry/product linkage and duplicate purchase-per-list insertion. | Foreign key / unique constraint rejects invalid data. |

## Pass/fail recording

For each test, record:
- Result: PASS / FAIL / NOT RUN
- Date and tester
- Account role and household used (do not record passwords or session tokens)
- HTTP status / visible message
- Database before/after evidence for destructive or transaction tests

Do not mark a test PASS merely because the page displayed a warning. Verify that the database was unchanged.

## Required deployment actions

1. Copy `config/local.example.php` to `config/local.php` and set the local DB credentials there. The local file is ignored by Git.
2. The previously hard-coded database password was present in tracked source. Treat it as exposed: change/rotate that database credential, and update `config/local.php`. Removing it from the latest file does not erase it from Git history.
3. Keep `SULAIT_DEBUG` unset or set to `0` outside private local development. Never enable verbose errors on a public server.
4. Use HTTPS in any deployed environment so the session cookie receives the Secure attribute.
5. Use a dedicated MySQL application account with only the privileges SulAIt! needs; do not use MySQL root in production.
6. Confirm all 13 tables use InnoDB in the actual database.
7. Back up the database before running any schema script. `database/schema.sql` drops and recreates all 13 tables and destroys their data.

## Known limitations of this review

- The repository was reviewed statically; the application was not executed against the user's XAMPP database.
- No live SQL injection scanner, browser-based authorization test, CSRF replay test, or concurrency test was run.
- GitHub history and deployment configuration were not exhaustively audited. A credential that was ever committed must be rotated even after it is removed from the current source.
- Security depends on the actual MySQL privileges, Apache/PHP configuration, HTTPS deployment, and the live schema as well as application code.
