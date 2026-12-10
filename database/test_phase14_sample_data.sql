-- =====================================================================
-- SulAIt! - database/test_phase14_sample_data.sql
-- Phase 14 TEST DATA ONLY. Do not run on real data.
--
-- Simulates what the shopping transaction does when a shopper confirms
-- a list, so the Reports and Pantry pages have something to show:
--   purchases, purchase_items, expenses, price_history, pantry_items.
--
-- BEFORE RUNNING:
--   1. Have a grocery list with status 'ready' (owner created it,
--      added a few items with estimated prices, assigned a shopper,
--      and clicked "Mark as Ready").
--   2. Put that list's ID below in SET @list_id.
--   3. Run this whole file in phpMyAdmin (SQL tab) ONCE per list.
--      (purchases.list_id is UNIQUE, so a second run on the same list fails.)
--
-- Essential items are "bought" at 10% above their estimate (or P50.00 if
-- they had no estimate). Optional items are "skipped".
-- =====================================================================

USE sulait_db;

SET @list_id = 1;   -- <== CHANGE THIS to the list_id of a READY list

SELECT household_id, budget_id, created_by, assigned_shopper_id
  INTO @household_id, @budget_id, @owner_id, @shopper_id
  FROM grocery_lists
 WHERE list_id = @list_id AND status = 'ready';

-- If this shows NULLs, the list does not exist or is not 'ready': stop here.
SELECT @list_id AS list_id, @household_id AS household_id, @budget_id AS budget_id,
       @owner_id AS owner_id, @shopper_id AS shopper_id;

START TRANSACTION;

-- 1. Older MANUAL prices so the price history has trends and store comparisons
INSERT INTO price_history (product_id, purchase_item_id, store_name, store_type, unit_price, source, recorded_at)
SELECT gi.product_id, NULL, 'Carbon Market', 'palengke',
       ROUND(COALESCE(gi.estimated_price, 50.00) * 0.90, 2), 'manual', NOW() - INTERVAL 30 DAY
  FROM grocery_list_items gi
 WHERE gi.list_id = @list_id;

INSERT INTO price_history (product_id, purchase_item_id, store_name, store_type, unit_price, source, recorded_at)
SELECT gi.product_id, NULL, 'Aling Nena Store', 'sari_sari',
       ROUND(COALESCE(gi.estimated_price, 50.00) * 1.00, 2), 'manual', NOW() - INTERVAL 14 DAY
  FROM grocery_list_items gi
 WHERE gi.list_id = @list_id;

-- 2. The purchase header (total is filled in after the items)
INSERT INTO purchases (list_id, household_id, shopper_id, store_name, store_type, purchase_date, total_amount)
VALUES (@list_id, @household_id, @shopper_id, 'Gaisano Grand Mall', 'supermarket', CURDATE(), 0.00);

SET @purchase_id = LAST_INSERT_ID();

-- 3. Purchased items: essential items only
INSERT INTO purchase_items (purchase_id, list_item_id, product_id, quantity, unit_price, subtotal)
SELECT @purchase_id, gi.list_item_id, gi.product_id, gi.planned_qty,
       ROUND(COALESCE(gi.estimated_price, 50.00) * 1.10, 2),
       ROUND(gi.planned_qty * ROUND(COALESCE(gi.estimated_price, 50.00) * 1.10, 2), 2)
  FROM grocery_list_items gi
 WHERE gi.list_id = @list_id
   AND gi.priority = 'essential';

UPDATE purchases
   SET total_amount = (SELECT COALESCE(SUM(subtotal), 0) FROM purchase_items WHERE purchase_id = @purchase_id)
 WHERE purchase_id = @purchase_id;

-- 4. Item statuses and list status
UPDATE grocery_list_items gi
   SET gi.item_status = CASE
         WHEN EXISTS (SELECT 1 FROM purchase_items pi
                       WHERE pi.purchase_id = @purchase_id
                         AND pi.list_item_id = gi.list_item_id) THEN 'purchased'
         ELSE 'skipped'
       END
 WHERE gi.list_id = @list_id;

UPDATE grocery_lists SET status = 'completed' WHERE list_id = @list_id;

-- 5. Expense from the purchase
INSERT INTO expenses (household_id, budget_id, purchase_id, recorded_by, source, amount, expense_date, description)
SELECT @household_id, @budget_id, @purchase_id, @shopper_id, 'purchase', total_amount, purchase_date, NULL
  FROM purchases
 WHERE purchase_id = @purchase_id;

-- 6. Price history from the purchase
INSERT INTO price_history (product_id, purchase_item_id, store_name, store_type, unit_price, source)
SELECT pi.product_id, pi.purchase_item_id, pu.store_name, pu.store_type, pi.unit_price, 'purchase'
  FROM purchase_items pi
  JOIN purchases pu ON pu.purchase_id = pi.purchase_id
 WHERE pi.purchase_id = @purchase_id;

-- 7. Add bought quantities to the pantry
INSERT INTO pantry_items (household_id, product_id, quantity)
SELECT @household_id, pi.product_id, pi.quantity
  FROM purchase_items pi
 WHERE pi.purchase_id = @purchase_id
ON DUPLICATE KEY UPDATE pantry_items.quantity = pantry_items.quantity + VALUES(quantity);

-- 8. A manual expense recorded by the owner
INSERT INTO expenses (household_id, budget_id, purchase_id, recorded_by, source, amount, expense_date, description)
VALUES (@household_id, @budget_id, NULL, @owner_id, 'manual', 150.00, CURDATE() - INTERVAL 2 DAY,
        'Tricycle fare to the market');

-- 9. Make one pantry item LOW STOCK and one EXPIRING SOON (for the indicators)
UPDATE pantry_items
   SET reorder_level = quantity + 1
 WHERE household_id = @household_id
 ORDER BY pantry_id ASC
 LIMIT 1;

UPDATE pantry_items
   SET expiry_date = CURDATE() + INTERVAL 3 DAY, storage_location = 'fridge'
 WHERE household_id = @household_id
 ORDER BY pantry_id DESC
 LIMIT 1;

COMMIT;

SELECT 'Sample Phase 14 data created' AS result, @purchase_id AS purchase_id;
