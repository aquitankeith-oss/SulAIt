# SulAIt! Phase 14 – Reports and Pantry: Install and Test

## 1. Where each file goes (C:\xampp\htdocs\sulait\)

| File | New / Replace | What it does |
|---|---|---|
| `reports/index.php` | NEW | Reports page with 4 tabs: Purchases, Expenses, Price History, Pantry Inventory |
| `reports/purchase.php` | NEW | Details of one purchase: estimated vs actual per item, price comparison |
| `reports/process.php` | NEW | Pantry actions: add, update (qty / storage / expiry / reorder level), remove |
| `lists/view.php` | REPLACE | Adds the already-have-it pantry warning, low-stock note and usual/lowest price per item |
| `lists/process.php` | REPLACE | Shows an already-have-it (or low-stock) message after adding an item that is in the pantry |
| `dashboard.php` | REPLACE | Reports card is now `'built' => true` (an "Open" button instead of "Coming soon") |
| `database/test_phase14_sample_data.sql` | NEW (test only) | Fake purchase, expenses, prices and pantry stock for testing |

No table changes. Only the existing 13 tables are used.

## 2. Rules built into Phase 14

- **Viewing:** owners and members can see all four tabs and the purchase details of their household.
- **Changing the pantry:** Household Owner only. A member who posts to `reports/process.php` gets 403.
- **Remove pantry item:** owner only, with a confirm dialog. Nothing references `pantry_items`, so removing an entry never touches purchase, expense or price history.
- **One pantry row per product:** this matches `UNIQUE(household_id, product_id)`. Adding a product that is already there shows the already-have-it warning and points to the Edit form.
- **Low stock:** quantity is at or below the reorder level (when the reorder level is above 0). **Out of stock:** quantity is 0. **Expiring:** within 7 days.
- **Usual price:** the average of the recorded prices. **Trend:** the latest price compared with the one before it (▲ red = increase, ▼ green = decrease).
- **Estimated vs actual:** estimated = planned qty × estimated unit price (priced items only). Actual = `purchases.total_amount`.
- **Budget vs actual:** actual = SUM of the budget's expenses. Planned = estimates of its draft and ready lists.
- All totals use SQL `SUM`, `COUNT`, `AVG`, `MIN` and `MAX`.

## 3. Getting test data

Purchases, expenses and price history are written by the shopping confirmation (the Shopping module). If you don't have that yet, use the sample script:

1. As the **owner**: create products, an active budget and a list. Add 3–4 items, with at least one **Essential** and one **Optional**, and leave one item's estimated price blank. Assign the member as shopper, then click **Mark as Ready**.
2. Note the list ID from the address bar (`lists/view.php?id=__`).
3. Open `database/test_phase14_sample_data.sql`, change `SET @list_id = 1;` to your list ID, and run the whole file in phpMyAdmin's SQL tab.
4. The last result row should say `Sample Phase 14 data created`.

Note: the budget used by that list now has expenses, so the Budgets page will (correctly) refuse to edit it.

## 4. Test checklist

### Purchases tab (`reports/?tab=purchases`)
- [ ] 1 purchase shows the date, list, shopper (member), store, store type (Supermarket), Estimated, Actual and Difference (red, because the actual is 10% higher).
- [ ] An "unpriced" note appears under Estimated for the item with no estimate.
- [ ] Summary cards and the Totals row match the table. The "Spending by Store Type" table appears.
- [ ] A From/To range that excludes today gives the empty state. A bad date such as `?tab=purchases&from=abc` shows a warning and is ignored.
- [ ] **Details** opens `reports/purchase.php?id=…`. Bought items show their variance; optional items show "Skipped".
- [ ] "Paid above usual" badges appear, and "Charged to Budget" shows the expense.
- [ ] `reports/purchase.php?id=9999` shows the 404 page.

### Expenses tab
- [ ] 2 expenses: one Purchase ("Grocery purchase at Gaisano Grand Mall", with a View purchase link) and one Manual ("Tricycle fare…", ₱150.00).
- [ ] The cards show Total = Purchases + Manual.
- [ ] Budget vs Actual: Actual Spent = total of both, Remaining = budget − actual, and the progress bar shows the % used. A budget under 80% is green, 80–100% is yellow and over 100% is red.
- [ ] The Budget filter and date range narrow the log and the totals.

### Price History tab
- [ ] Each product shows Lowest (Carbon Market), Usual (avg), Highest (Gaisano), Latest, a red ▲ +10.0% trend and an "Above usual" badge.
- [ ] Clicking a product name opens the **Store Comparison** table, with the cheapest store highlighted.
- [ ] The Price Records table shows "vs Previous Record" badges. The oldest record says "No earlier price".
- [ ] Store type = Palengke leaves only the palengke prices.

### Pantry Inventory tab (owner)
- [ ] The cards show Items, Out of Stock, Low Stock (1), Expiring in 7 Days (1) and Expired.
- [ ] One row is yellow with **Low stock**. One row shows **In 3 days** and is in the Fridge.
- [ ] The Add form lists pantry products as disabled ("already in pantry: …").
- [ ] Add a new product (qty 3, expiry in 2 days, reorder level 1) and see "… was added to the pantry."
- [ ] Add with qty `-1` or a bad date and see red validation messages; your input is kept.
- [ ] Edit → set qty 0.5 with reorder level 1 → "Pantry item updated." plus a low-stock warning. Set qty 0 → **Out of stock** (red row).
- [ ] Edit → clear the expiry date → it shows "None". Change Storage to Freezer → it updates.
- [ ] Save the same values again → still "Pantry item updated." (no false error).
- [ ] Remove → a confirm dialog appears → "Pantry item removed."
- [ ] The filters "Low or out of stock" and "Expired or expiring" work.

### Pantry as member
- [ ] The tab is visible with an info message. There is no Add form and no Edit/Remove buttons.
- [ ] (Optional, using browser dev tools) a forged POST to `reports/process.php` gets **403 Access Denied**.

### Already-have-it warning (Grocery Lists)
- [ ] Create a new draft list. The "Household Product" dropdown shows "— already have 1 dozen" next to pantry items.
- [ ] Add a product that is in the pantry → green "Grocery item added." plus a yellow **Already have it: the pantry has …**
- [ ] Add a product that is low in the pantry → **Low stock: … Buying more makes sense.**
- [ ] The Grocery Items table shows a yellow "Already have it" banner, a red "⚠ Already have …" under the product and a "Low stock" badge for low items.
- [ ] The Est. Unit Price cell shows "Usual ₱… · Lowest ₱… (store)" and **Above usual price** when your estimate is higher.
- [ ] A completed list shows no pantry warnings.

### Security checks
- [ ] Opening `reports/process.php` in the address bar (GET) redirects to the Pantry tab.
- [ ] Changing the hidden `pantry_id` to another household's ID → 404.
- [ ] A POST with a bad CSRF token → "Your form expired or was invalid."
- [ ] Dashboard: the Reports card now has an **Open** button.
