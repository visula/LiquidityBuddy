-- --------------------------------------------------------------------------
-- LiquidityBuddy :: shopping cart (saved shop items, unit types)
-- --------------------------------------------------------------------------
-- Idempotent: safe to re-run. Runs on MySQL 8 and MariaDB 10.3+ (no ADD ... IF NOT EXISTS).
--
--   mysql -u root -p liquiditybuddy < DBBackup/Migrations/2026_12_14_shopping_cart.sql
--
-- Take a backup first (scripts/backup-db.sh).
--
-- What it does
--   1. item.unittype   the unit an item was bought in (pcs, kg, g, l, ml, m, pack, box,
--                      dozen, bottle). NULL for items bought before the cart.
--   2. shopitem        the user's saved items per shop: name, unit type and the last unit
--                      price paid. The Shopping cart page lists them; a cart checkout
--                      adds or updates them (one row per user, shop and item name).
-- --------------------------------------------------------------------------

-- 1. Unit type on purchased items ---------------------------------------------
SET @lb_has_unittype := (SELECT COUNT(*) FROM information_schema.columns
                          WHERE table_schema = DATABASE() AND table_name = 'item' AND column_name = 'unittype');
SET @lb_sql := IF(@lb_has_unittype = 0,
                  'ALTER TABLE `item` ADD COLUMN `unittype` varchar(10) COLLATE utf8mb4_general_ci DEFAULT NULL AFTER `units`',
                  'DO 0');
PREPARE lb_stmt FROM @lb_sql;
EXECUTE lb_stmt;
DEALLOCATE PREPARE lb_stmt;

-- 2. Saved shop items -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shopitem` (
  `id`              int NOT NULL AUTO_INCREMENT,
  `sessionid`       char(32) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `usersessionid`   char(32) COLLATE utf8mb4_general_ci NOT NULL,
  `shopsessionid`   char(32) COLLATE utf8mb4_general_ci NOT NULL,
  `name`            varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `unittype`        varchar(10) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pcs',
  `lastunitprice`   decimal(15,2) NOT NULL DEFAULT 0.00,
  `usecount`        int NOT NULL DEFAULT 0 COMMENT 'Purchases this item was in',
  `status`          char(1) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'A' COMMENT 'A active, D removed',
  `createddatetime` int DEFAULT NULL,
  `updateddatetime` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_shopitem_sessionid` (`sessionid`),
  UNIQUE KEY `uq_shopitem_user_shop_name` (`usersessionid`, `shopsessionid`, `name`),
  KEY `idx_shopitem_user_status` (`usersessionid`, `status`),
  KEY `FK_shopitem_shop` (`shopsessionid`),
  CONSTRAINT `FK_shopitem_user` FOREIGN KEY (`usersessionid`) REFERENCES `user` (`sessionid`) ON DELETE NO ACTION ON UPDATE NO ACTION,
  CONSTRAINT `FK_shopitem_shop` FOREIGN KEY (`shopsessionid`) REFERENCES `shop` (`sessionid`) ON DELETE NO ACTION ON UPDATE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Saved shop items for the Shopping cart page';

DROP TRIGGER IF EXISTS `shopitem_session_generate`;
CREATE TRIGGER `shopitem_session_generate` BEFORE INSERT ON `shopitem`
  FOR EACH ROW SET NEW.sessionid = REPLACE(UUID(), '-', '');

-- 3. Seed: items already bought become saved items -------------------------------
-- The latest unit price per user, shop and item name. Existing rows are left alone.
INSERT IGNORE INTO `shopitem` (usersessionid, shopsessionid, name, unittype, lastunitprice, usecount, status, createddatetime, updateddatetime)
SELECT p.usersessionid, p.shopsessionid, TRIM(i.name), 'pcs',
       SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(i.unitprice, 0) ORDER BY p.datetime DESC, i.id DESC), ',', 1),
       COUNT(DISTINCT p.sessionid), 'A', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
  FROM `item` i
  JOIN `purchase` p ON p.sessionid = i.purchasesessionid
  JOIN `user` u ON u.sessionid = p.usersessionid
  JOIN `shop` s ON s.sessionid = p.shopsessionid
 WHERE i.name IS NOT NULL AND TRIM(i.name) <> ''
 GROUP BY p.usersessionid, p.shopsessionid, TRIM(i.name);
