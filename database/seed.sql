-- =====================================================================
-- SulAIt! - database/seed.sql
-- Locked Blueprint v2 | Phase 2
-- Run AFTER schema.sql.
-- INSERT IGNORE makes this file safe to run twice
-- (category_name is UNIQUE, so duplicates are skipped).
-- =====================================================================

USE sulait_db;

SET NAMES utf8mb4;

INSERT IGNORE INTO categories (category_name) VALUES
    ('Rice and Grains'),
    ('Meat and Fish'),
    ('Vegetables'),
    ('Canned Goods'),
    ('Condiments'),
    ('Household'),
    ('Dairy and Eggs'),
    ('Beverages'),
    ('Snacks'),
    ('Others');