-- =====================================================================
-- SulAIt! - database/schema.sql
-- Locked Blueprint v2 | Phase 2
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
--
-- WARNING: Re-running this file DROPS and recreates all 13 tables.
--          All data in them will be lost.
--
-- Corrections to the blueprint are marked [CORRECTION n].
-- =====================================================================

CREATE DATABASE IF NOT EXISTS sulait_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE sulait_db;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Drop existing tables (children first) so this file can be re-run
-- ---------------------------------------------------------------------
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS pantry_items;
DROP TABLE IF EXISTS price_history;
DROP TABLE IF EXISTS expenses;
DROP TABLE IF EXISTS purchase_items;
DROP TABLE IF EXISTS purchases;
DROP TABLE IF EXISTS grocery_list_items;
DROP TABLE IF EXISTS grocery_lists;
DROP TABLE IF EXISTS budgets;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS household_members;
DROP TABLE IF EXISTS households;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- 1. users
-- =====================================================================
CREATE TABLE users (
    user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name      VARCHAR(100) NOT NULL,
    email          VARCHAR(150) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id),
    CONSTRAINT uq_users_email UNIQUE (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 2. households
-- =====================================================================
CREATE TABLE households (
    household_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id        INT UNSIGNED NOT NULL,
    household_name  VARCHAR(100) NOT NULL,
    city            VARCHAR(100) NULL,
    invite_code     VARCHAR(20)  NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (household_id),
    CONSTRAINT uq_households_invite_code UNIQUE (invite_code),
    CONSTRAINT fk_households_owner
        FOREIGN KEY (owner_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 3. household_members
--    role is stored per household (a user can be Owner in one
--    household and Member in another).
-- =====================================================================
CREATE TABLE household_members (
    member_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_id  INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    role          ENUM('owner','member') NOT NULL DEFAULT 'member',
    joined_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (member_id),
    CONSTRAINT uq_household_members_household_user UNIQUE (household_id, user_id),
    CONSTRAINT fk_household_members_household
        FOREIGN KEY (household_id) REFERENCES households (household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_household_members_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 4. categories (seeded by seed.sql)
-- =====================================================================
CREATE TABLE categories (
    category_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_name  VARCHAR(50)  NOT NULL,

    PRIMARY KEY (category_id),
    CONSTRAINT uq_categories_category_name UNIQUE (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 5. products (household-scoped catalog)
-- =====================================================================
CREATE TABLE products (
    product_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_id   INT UNSIGNED NOT NULL,
    category_id    INT UNSIGNED NOT NULL,
    product_name   VARCHAR(100) NOT NULL,
    default_unit   VARCHAR(20)  NOT NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (product_id),
    CONSTRAINT uq_products_household_name_unit
        UNIQUE (household_id, product_name, default_unit),
    -- [CORRECTION 2] lets pantry_items reference (product_id, household_id)
    CONSTRAINT uq_products_product_household
        UNIQUE (product_id, household_id),
    CONSTRAINT fk_products_household
        FOREIGN KEY (household_id) REFERENCES households (household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES categories (category_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    -- [CORRECTION 4]
    CONSTRAINT ck_products_is_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 6. budgets
-- =====================================================================
CREATE TABLE budgets (
    budget_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    household_id  INT UNSIGNED  NOT NULL,
    created_by    INT UNSIGNED  NOT NULL,
    budget_name   VARCHAR(100)  NOT NULL,
    period_type   ENUM('weekly','monthly','custom') NOT NULL DEFAULT 'monthly',
    amount        DECIMAL(10,2) NOT NULL,
    period_start  DATE          NOT NULL,
    period_end    DATE          NOT NULL,
    status        ENUM('active','closed') NOT NULL DEFAULT 'active',
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (budget_id),
    -- needed so other tables can reference (budget_id, household_id)
    CONSTRAINT uq_budgets_budget_household UNIQUE (budget_id, household_id),
    CONSTRAINT fk_budgets_household
        FOREIGN KEY (household_id) REFERENCES households (household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_budgets_created_by
        FOREIGN KEY (created_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_budgets_amount CHECK (amount > 0),
    CONSTRAINT ck_budgets_period CHECK (period_end >= period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 7. grocery_lists
--    created_by          = the Household Owner (Actor 1)
--    assigned_shopper_id = the Household Member / Shopper (Actor 2)
-- =====================================================================
CREATE TABLE grocery_lists (
    list_id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_id         INT UNSIGNED NOT NULL,
    budget_id            INT UNSIGNED NOT NULL,
    created_by           INT UNSIGNED NOT NULL,
    assigned_shopper_id  INT UNSIGNED NULL,
    list_name            VARCHAR(100) NOT NULL,
    status               ENUM('draft','ready','completed','cancelled')
                         NOT NULL DEFAULT 'draft',
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (list_id),
    CONSTRAINT uq_grocery_lists_list_household UNIQUE (list_id, household_id),

    CONSTRAINT fk_grocery_lists_household
        FOREIGN KEY (household_id) REFERENCES households (household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,

    -- the budget must belong to the SAME household as the list
    CONSTRAINT fk_grocery_lists_budget
        FOREIGN KEY (budget_id, household_id)
        REFERENCES budgets (budget_id, household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,

    -- [CORRECTION 1] composite FK only (no separate plain FK to users):
    -- the creator and the shopper must be members of THIS household
    CONSTRAINT fk_grocery_lists_created_by
        FOREIGN KEY (household_id, created_by)
        REFERENCES household_members (household_id, user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_grocery_lists_assigned_shopper
        FOREIGN KEY (household_id, assigned_shopper_id)
        REFERENCES household_members (household_id, user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,

    -- exactly two human actors: the shopper cannot be the creator
    CONSTRAINT ck_grocery_lists_shopper_differs
        CHECK (assigned_shopper_id IS NULL OR assigned_shopper_id <> created_by),
    -- a shared (ready) or finished list must have a shopper
    CONSTRAINT ck_grocery_lists_shopper_required
        CHECK (status NOT IN ('ready','completed') OR assigned_shopper_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 8. grocery_list_items
--    estimated_price NULL means "No price yet"
--    ON DELETE CASCADE: deleting a list removes its items
-- =====================================================================
CREATE TABLE grocery_list_items (
    list_item_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    list_id          INT UNSIGNED  NOT NULL,
    product_id       INT UNSIGNED  NOT NULL,
    planned_qty      DECIMAL(10,2) NOT NULL,
    estimated_price  DECIMAL(10,2) NULL,
    priority         ENUM('essential','optional') NOT NULL DEFAULT 'essential',
    item_status      ENUM('pending','purchased','skipped') NOT NULL DEFAULT 'pending',
    note             VARCHAR(255)  NULL,

    PRIMARY KEY (list_item_id),
    CONSTRAINT uq_grocery_list_items_list_product UNIQUE (list_id, product_id),
    CONSTRAINT fk_grocery_list_items_list
        FOREIGN KEY (list_id) REFERENCES grocery_lists (list_id)
        ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_grocery_list_items_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_grocery_list_items_planned_qty CHECK (planned_qty > 0),
    -- [CORRECTION 4] (NULL passes a CHECK, so "No price yet" stays allowed)
    CONSTRAINT ck_grocery_list_items_estimated_price CHECK (estimated_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 9. purchases (one confirmed purchase per list)
-- =====================================================================
CREATE TABLE purchases (
    purchase_id    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    list_id        INT UNSIGNED  NOT NULL,
    household_id   INT UNSIGNED  NOT NULL,
    shopper_id     INT UNSIGNED  NOT NULL,
    store_name     VARCHAR(100)  NOT NULL,
    store_type     ENUM('supermarket','palengke','sari_sari','other') NOT NULL,
    purchase_date  DATE          NOT NULL,
    total_amount   DECIMAL(10,2) NOT NULL,
    confirmed_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (purchase_id),
    -- a list can be confirmed only once (blocks double submission)
    CONSTRAINT uq_purchases_list UNIQUE (list_id),

    CONSTRAINT fk_purchases_list
        FOREIGN KEY (list_id, household_id)
        REFERENCES grocery_lists (list_id, household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    -- [CORRECTION 1] composite FK only: shopper must be a household member
    CONSTRAINT fk_purchases_shopper
        FOREIGN KEY (household_id, shopper_id)
        REFERENCES household_members (household_id, user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_purchases_total CHECK (total_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 10. purchase_items
-- =====================================================================
CREATE TABLE purchase_items (
    purchase_item_id  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_id       INT UNSIGNED  NOT NULL,
    list_item_id      INT UNSIGNED  NOT NULL,
    product_id        INT UNSIGNED  NOT NULL,
    quantity          DECIMAL(10,2) NOT NULL,
    unit_price        DECIMAL(10,2) NOT NULL,
    subtotal          DECIMAL(10,2) NOT NULL,

    PRIMARY KEY (purchase_item_id),
    CONSTRAINT uq_purchase_items_purchase_list_item UNIQUE (purchase_id, list_item_id),
    CONSTRAINT fk_purchase_items_purchase
        FOREIGN KEY (purchase_id) REFERENCES purchases (purchase_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_purchase_items_list_item
        FOREIGN KEY (list_item_id) REFERENCES grocery_list_items (list_item_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_purchase_items_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_purchase_items_quantity   CHECK (quantity > 0),
    CONSTRAINT ck_purchase_items_unit_price CHECK (unit_price >= 0),
    -- [CORRECTION 4]
    CONSTRAINT ck_purchase_items_subtotal   CHECK (subtotal >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 11. expenses
--     purchase_id is NULL for manual expenses.
-- =====================================================================
CREATE TABLE expenses (
    expense_id    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    household_id  INT UNSIGNED  NOT NULL,
    budget_id     INT UNSIGNED  NOT NULL,
    purchase_id   INT UNSIGNED  NULL,
    recorded_by   INT UNSIGNED  NOT NULL,
    source        ENUM('purchase','manual') NOT NULL,
    amount        DECIMAL(10,2) NOT NULL,
    expense_date  DATE          NOT NULL,
    description   VARCHAR(255)  NULL,

    PRIMARY KEY (expense_id),
    CONSTRAINT uq_expenses_purchase UNIQUE (purchase_id),

    -- the budget must belong to the SAME household as the expense
    CONSTRAINT fk_expenses_budget
        FOREIGN KEY (budget_id, household_id)
        REFERENCES budgets (budget_id, household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_expenses_purchase
        FOREIGN KEY (purchase_id) REFERENCES purchases (purchase_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_expenses_recorded_by
        FOREIGN KEY (recorded_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_expenses_amount CHECK (amount >= 0),
    -- [CORRECTION 3] source and link must agree
    CONSTRAINT ck_expenses_source CHECK (
        (source = 'purchase' AND purchase_id IS NOT NULL)
        OR (source = 'manual' AND purchase_id IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 12. price_history
--     purchase_item_id is NULL for manual price entries.
-- =====================================================================
CREATE TABLE price_history (
    price_id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    product_id        INT UNSIGNED  NOT NULL,
    purchase_item_id  INT UNSIGNED  NULL,
    store_name        VARCHAR(100)  NOT NULL,
    store_type        ENUM('supermarket','palengke','sari_sari','other') NOT NULL,
    unit_price        DECIMAL(10,2) NOT NULL,
    source            ENUM('purchase','manual') NOT NULL,
    recorded_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (price_id),
    CONSTRAINT uq_price_history_purchase_item UNIQUE (purchase_item_id),
    CONSTRAINT fk_price_history_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_price_history_purchase_item
        FOREIGN KEY (purchase_item_id) REFERENCES purchase_items (purchase_item_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_price_history_unit_price CHECK (unit_price >= 0),
    -- [CORRECTION 3] source and link must agree
    CONSTRAINT ck_price_history_source CHECK (
        (source = 'purchase' AND purchase_item_id IS NOT NULL)
        OR (source = 'manual' AND purchase_item_id IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 13. pantry_items
--     UNIQUE(household_id, product_id) lets the transaction use
--     INSERT ... ON DUPLICATE KEY UPDATE to add stock.
-- =====================================================================
CREATE TABLE pantry_items (
    pantry_id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    household_id      INT UNSIGNED  NOT NULL,
    product_id        INT UNSIGNED  NOT NULL,
    quantity          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    storage_location  ENUM('pantry','fridge','freezer') NOT NULL DEFAULT 'pantry',
    expiry_date       DATE          NULL,
    reorder_level     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    last_updated      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                    ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (pantry_id),
    CONSTRAINT uq_pantry_items_household_product UNIQUE (household_id, product_id),
    CONSTRAINT fk_pantry_items_household
        FOREIGN KEY (household_id) REFERENCES households (household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    -- [CORRECTION 2] the product must belong to the SAME household
    CONSTRAINT fk_pantry_items_product
        FOREIGN KEY (product_id, household_id)
        REFERENCES products (product_id, household_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_pantry_items_quantity CHECK (quantity >= 0),
    -- [CORRECTION 4]
    CONSTRAINT ck_pantry_items_reorder_level CHECK (reorder_level >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- End of schema.sql
-- =====================================================================