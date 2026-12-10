# Phase 16 — Delete Operations Testing

Run these tests locally in XAMPP after pulling `phase-16-delete-operations`. Use disposable test records. Do not use real purchase or household data for destructive tests.

## Preconditions
- The application is running and the database is connected.
- Have one household owner account and at least one member account.
- Keep a backup of any database containing data you care about.
- Do not rerun `database/schema.sql`; it drops and recreates all 13 tables.

## Test cases

| ID | Test | Expected result |
|---|---|---|
| DEL-01 | Open product, budget, household and list pages as an owner | Delete controls appear only where applicable. |
| DEL-02 | Open those pages as a household member | No delete controls are shown. |
| DEL-03 | Submit a delete request with GET | Request is redirected; no data changes. |
| DEL-04 | Submit a delete request without a valid CSRF token | Request is rejected; no data changes. |
| DEL-05 | Attempt delete as a member by manually crafting POST | Owner authorization blocks it; no data changes. |
| DEL-06 | Delete a product that has no references | Product is deleted. |
| DEL-07 | Delete a product referenced by a grocery list | Deletion is blocked with a useful message. |
| DEL-08 | Delete a product with purchase or price history | Deletion is blocked; history remains intact. |
| DEL-09 | Delete a product present in pantry records | Deletion is blocked; pantry remains intact. |
| DEL-10 | Delete a budget with no expenses and no lists | Budget is deleted. |
| DEL-11 | Delete a budget with an expense | Deletion is blocked; expense remains intact. |
| DEL-12 | Delete a budget used by a grocery list | Deletion is blocked; list remains intact. |
| DEL-13 | Delete a draft list with no purchase | List and its grocery list items are deleted. |
| DEL-14 | Delete a cancelled list with no purchase | List and its grocery list items are deleted. |
| DEL-15 | Attempt to delete a ready or completed list | Deletion is blocked. |
| DEL-16 | Attempt to delete a list with a confirmed purchase | Deletion is blocked; purchase history remains intact. |
| DEL-17 | Delete a pending item from a draft list | Only that item is deleted. |
| DEL-18 | Attempt to delete an item from a ready/completed/cancelled list | Deletion is blocked. |
| DEL-19 | Attempt to delete a purchased or purchase-linked item | Deletion is blocked. |
| DEL-20 | Delete an empty household where the owner is its only member | Household and owner membership are deleted; active household session value is cleared. |
| DEL-21 | Attempt to delete a household with another member | Deletion is blocked; membership remains intact. |
| DEL-22 | Attempt to delete a household with products, budgets, lists, purchases, expenses or pantry records | Deletion is blocked; all records remain intact. |
| DEL-23 | Change a posted record ID to another household's record | Request returns not found or is rejected; the other household's record remains intact. |
| DEL-24 | Attempt a duplicate delete submission | The second request reports that the record is no longer available; no unrelated records change. |
| DEL-25 | After each blocked delete, verify related records still exist | No financial, purchase, price-history or pantry records are lost. |
| DEL-26 | Verify create, update, view, list assignment and shopping flows | Existing non-delete workflows continue to work. |

## Evidence to record
For each test, record PASS/FAIL, the account role used, the action taken, the displayed result, and whether the database records remained unchanged. Capture screenshots for failed tests and unexpected results.

## Important limitations
- Static source review is not the same as running these tests.
- Foreign-key constraints provide a final safeguard, but concurrency behavior should be exercised on the actual MySQL version used by the project.
- Do not mark this phase complete until the relevant cases have been executed locally.
