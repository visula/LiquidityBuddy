-- --------------------------------------------------------------------------
-- LiquidityBuddy :: transaction summaries and indexes
-- --------------------------------------------------------------------------
-- Idempotent: safe to re-run. Runs on MySQL 8 and MariaDB 10.3+ (no ADD ... IF NOT EXISTS).
--
--   mysql -u root -p liquiditybuddy < DBBackup/Migrations/2026_11_30_transaction_summaries.sql
--
-- Take a backup first (scripts/backup-db.sh).
--
-- What it does
--   1. transactionsummary          one row per account: count of active transactions,
--                                  income / expense counts and totals. The Transactions pages
--                                  read their row count and page count from here, not COUNT(*).
--   2. transactionmonthlysummary   the same figures per account per month ('YYYY-MM').
--   3. Triggers on `transaction` (AFTER INSERT / UPDATE / DELETE) keep both tables current
--      for every write path, including older code that inserts transactions directly.
--      Only status 'A' rows count; a status, amount, date, type or account change moves
--      the figures from the old row to the new one.
--   4. Backfill: both tables are rebuilt from `transaction`, so re-running this file
--      also repairs any drift.
--   5. Indexes for the paged transaction list and the payment / plan queries.
-- --------------------------------------------------------------------------

-- 1. Per-account summary --------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactionsummary` (
  `id`               int NOT NULL AUTO_INCREMENT,
  `accountsessionid` char(32) COLLATE utf8mb4_general_ci NOT NULL,
  `usersessionid`    char(32) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `transactioncount` int NOT NULL DEFAULT 0 COMMENT 'Active (status A) transactions',
  `incomecount`      int NOT NULL DEFAULT 0,
  `expensecount`     int NOT NULL DEFAULT 0,
  `totalincome`      decimal(15,2) NOT NULL DEFAULT 0.00,
  `totalexpense`     decimal(15,2) NOT NULL DEFAULT 0.00,
  `updatedat`        timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transactionsummary_account` (`accountsessionid`),
  KEY `idx_transactionsummary_user` (`usersessionid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Per-account transaction counts and totals, kept by triggers on transaction';

-- 2. Per-account, per-month summary ------------------------------------------
CREATE TABLE IF NOT EXISTS `transactionmonthlysummary` (
  `id`               int NOT NULL AUTO_INCREMENT,
  `accountsessionid` char(32) COLLATE utf8mb4_general_ci NOT NULL,
  `usersessionid`    char(32) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `month`            char(7) COLLATE utf8mb4_general_ci NOT NULL COMMENT 'YYYY-MM of transaction.date',
  `transactioncount` int NOT NULL DEFAULT 0,
  `incomecount`      int NOT NULL DEFAULT 0,
  `expensecount`     int NOT NULL DEFAULT 0,
  `totalincome`      decimal(15,2) NOT NULL DEFAULT 0.00,
  `totalexpense`     decimal(15,2) NOT NULL DEFAULT 0.00,
  `updatedat`        timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transactionmonthlysummary_account_month` (`accountsessionid`, `month`),
  KEY `idx_transactionmonthlysummary_user_month` (`usersessionid`, `month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Per-account monthly transaction counts and totals, kept by triggers on transaction';

-- 3. Triggers ----------------------------------------------------------------
-- A transaction's month is its ledger date; rows without one use their unix datetime.
DROP TRIGGER IF EXISTS `transaction_summary_insert`;
DROP TRIGGER IF EXISTS `transaction_summary_update`;
DROP TRIGGER IF EXISTS `transaction_summary_delete`;

DELIMITER //

CREATE TRIGGER `transaction_summary_insert` AFTER INSERT ON `transaction` FOR EACH ROW
BEGIN
  IF NEW.status = 'A' AND NEW.accountsessionid IS NOT NULL THEN
    INSERT INTO `transactionsummary`
      (accountsessionid, usersessionid, transactioncount, incomecount, expensecount, totalincome, totalexpense)
    VALUES (NEW.accountsessionid,
            (SELECT a.usersessionid FROM `account` a WHERE a.sessionid = NEW.accountsessionid),
            1,
            IF(NEW.paymenttype = 'income', 1, 0), IF(NEW.paymenttype = 'expense', 1, 0),
            IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0), IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0))
    ON DUPLICATE KEY UPDATE
      transactioncount = transactioncount + 1,
      incomecount  = incomecount  + IF(NEW.paymenttype = 'income', 1, 0),
      expensecount = expensecount + IF(NEW.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  + IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0),
      totalexpense = totalexpense + IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0);

    INSERT INTO `transactionmonthlysummary`
      (accountsessionid, usersessionid, month, transactioncount, incomecount, expensecount, totalincome, totalexpense)
    VALUES (NEW.accountsessionid,
            (SELECT a.usersessionid FROM `account` a WHERE a.sessionid = NEW.accountsessionid),
            DATE_FORMAT(COALESCE(NEW.date, FROM_UNIXTIME(NEW.datetime), CURDATE()), '%Y-%m'),
            1,
            IF(NEW.paymenttype = 'income', 1, 0), IF(NEW.paymenttype = 'expense', 1, 0),
            IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0), IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0))
    ON DUPLICATE KEY UPDATE
      transactioncount = transactioncount + 1,
      incomecount  = incomecount  + IF(NEW.paymenttype = 'income', 1, 0),
      expensecount = expensecount + IF(NEW.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  + IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0),
      totalexpense = totalexpense + IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0);
  END IF;
END//

CREATE TRIGGER `transaction_summary_update` AFTER UPDATE ON `transaction` FOR EACH ROW
BEGIN
  -- Take the old row out (if it counted) ...
  IF OLD.status = 'A' AND OLD.accountsessionid IS NOT NULL THEN
    UPDATE `transactionsummary` SET
      transactioncount = transactioncount - 1,
      incomecount  = incomecount  - IF(OLD.paymenttype = 'income', 1, 0),
      expensecount = expensecount - IF(OLD.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  - IF(OLD.paymenttype = 'income', COALESCE(OLD.amount, 0), 0),
      totalexpense = totalexpense - IF(OLD.paymenttype = 'expense', COALESCE(OLD.amount, 0), 0)
    WHERE accountsessionid = OLD.accountsessionid;

    UPDATE `transactionmonthlysummary` SET
      transactioncount = transactioncount - 1,
      incomecount  = incomecount  - IF(OLD.paymenttype = 'income', 1, 0),
      expensecount = expensecount - IF(OLD.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  - IF(OLD.paymenttype = 'income', COALESCE(OLD.amount, 0), 0),
      totalexpense = totalexpense - IF(OLD.paymenttype = 'expense', COALESCE(OLD.amount, 0), 0)
    WHERE accountsessionid = OLD.accountsessionid
      AND month = DATE_FORMAT(COALESCE(OLD.date, FROM_UNIXTIME(OLD.datetime), CURDATE()), '%Y-%m');
  END IF;

  -- ... and put the new row in (if it counts)
  IF NEW.status = 'A' AND NEW.accountsessionid IS NOT NULL THEN
    INSERT INTO `transactionsummary`
      (accountsessionid, usersessionid, transactioncount, incomecount, expensecount, totalincome, totalexpense)
    VALUES (NEW.accountsessionid,
            (SELECT a.usersessionid FROM `account` a WHERE a.sessionid = NEW.accountsessionid),
            1,
            IF(NEW.paymenttype = 'income', 1, 0), IF(NEW.paymenttype = 'expense', 1, 0),
            IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0), IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0))
    ON DUPLICATE KEY UPDATE
      transactioncount = transactioncount + 1,
      incomecount  = incomecount  + IF(NEW.paymenttype = 'income', 1, 0),
      expensecount = expensecount + IF(NEW.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  + IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0),
      totalexpense = totalexpense + IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0);

    INSERT INTO `transactionmonthlysummary`
      (accountsessionid, usersessionid, month, transactioncount, incomecount, expensecount, totalincome, totalexpense)
    VALUES (NEW.accountsessionid,
            (SELECT a.usersessionid FROM `account` a WHERE a.sessionid = NEW.accountsessionid),
            DATE_FORMAT(COALESCE(NEW.date, FROM_UNIXTIME(NEW.datetime), CURDATE()), '%Y-%m'),
            1,
            IF(NEW.paymenttype = 'income', 1, 0), IF(NEW.paymenttype = 'expense', 1, 0),
            IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0), IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0))
    ON DUPLICATE KEY UPDATE
      transactioncount = transactioncount + 1,
      incomecount  = incomecount  + IF(NEW.paymenttype = 'income', 1, 0),
      expensecount = expensecount + IF(NEW.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  + IF(NEW.paymenttype = 'income', COALESCE(NEW.amount, 0), 0),
      totalexpense = totalexpense + IF(NEW.paymenttype = 'expense', COALESCE(NEW.amount, 0), 0);
  END IF;
END//

CREATE TRIGGER `transaction_summary_delete` AFTER DELETE ON `transaction` FOR EACH ROW
BEGIN
  IF OLD.status = 'A' AND OLD.accountsessionid IS NOT NULL THEN
    UPDATE `transactionsummary` SET
      transactioncount = transactioncount - 1,
      incomecount  = incomecount  - IF(OLD.paymenttype = 'income', 1, 0),
      expensecount = expensecount - IF(OLD.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  - IF(OLD.paymenttype = 'income', COALESCE(OLD.amount, 0), 0),
      totalexpense = totalexpense - IF(OLD.paymenttype = 'expense', COALESCE(OLD.amount, 0), 0)
    WHERE accountsessionid = OLD.accountsessionid;

    UPDATE `transactionmonthlysummary` SET
      transactioncount = transactioncount - 1,
      incomecount  = incomecount  - IF(OLD.paymenttype = 'income', 1, 0),
      expensecount = expensecount - IF(OLD.paymenttype = 'expense', 1, 0),
      totalincome  = totalincome  - IF(OLD.paymenttype = 'income', COALESCE(OLD.amount, 0), 0),
      totalexpense = totalexpense - IF(OLD.paymenttype = 'expense', COALESCE(OLD.amount, 0), 0)
    WHERE accountsessionid = OLD.accountsessionid
      AND month = DATE_FORMAT(COALESCE(OLD.date, FROM_UNIXTIME(OLD.datetime), CURDATE()), '%Y-%m');
  END IF;
END//

DELIMITER ;

-- 4. Backfill (rebuild from the ledger) -----------------------------------------
DELETE FROM `transactionsummary`;
INSERT INTO `transactionsummary`
  (accountsessionid, usersessionid, transactioncount, incomecount, expensecount, totalincome, totalexpense)
SELECT t.accountsessionid, a.usersessionid, COUNT(*),
       SUM(t.paymenttype = 'income'), SUM(t.paymenttype = 'expense'),
       COALESCE(SUM(CASE WHEN t.paymenttype = 'income'  THEN t.amount END), 0),
       COALESCE(SUM(CASE WHEN t.paymenttype = 'expense' THEN t.amount END), 0)
  FROM `transaction` t
  LEFT JOIN `account` a ON a.sessionid = t.accountsessionid
 WHERE t.status = 'A' AND t.accountsessionid IS NOT NULL
 GROUP BY t.accountsessionid, a.usersessionid;

DELETE FROM `transactionmonthlysummary`;
INSERT INTO `transactionmonthlysummary`
  (accountsessionid, usersessionid, month, transactioncount, incomecount, expensecount, totalincome, totalexpense)
SELECT t.accountsessionid, a.usersessionid,
       DATE_FORMAT(COALESCE(t.date, FROM_UNIXTIME(t.datetime), CURDATE()), '%Y-%m') AS m,
       COUNT(*),
       SUM(t.paymenttype = 'income'), SUM(t.paymenttype = 'expense'),
       COALESCE(SUM(CASE WHEN t.paymenttype = 'income'  THEN t.amount END), 0),
       COALESCE(SUM(CASE WHEN t.paymenttype = 'expense' THEN t.amount END), 0)
  FROM `transaction` t
  LEFT JOIN `account` a ON a.sessionid = t.accountsessionid
 WHERE t.status = 'A' AND t.accountsessionid IS NOT NULL
 GROUP BY t.accountsessionid, a.usersessionid, m;

-- 5. Indexes on existing tables --------------------------------------------------
-- Added only when an index of that name is missing (works on MySQL and MariaDB).
DROP PROCEDURE IF EXISTS `lb_add_index`;

DELIMITER //
CREATE PROCEDURE `lb_add_index`(IN p_table VARCHAR(64), IN p_index VARCHAR(64), IN p_columns VARCHAR(255))
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.statistics
                  WHERE table_schema = DATABASE() AND table_name = p_table AND index_name = p_index) THEN
    SET @lb_sql = CONCAT('ALTER TABLE `', p_table, '` ADD INDEX `', p_index, '` (', p_columns, ')');
    PREPARE lb_stmt FROM @lb_sql;
    EXECUTE lb_stmt;
    DEALLOCATE PREPARE lb_stmt;
  END IF;
END//
DELIMITER ;

-- Paged transaction list: per account, active rows, newest first (covers the ORDER BY)
CALL lb_add_index('transaction', 'idx_transaction_account_status_created', '`accountsessionid`, `status`, `createddatetime`, `id`');
-- Reports and month views: an account's rows in a date range
CALL lb_add_index('transaction', 'idx_transaction_account_date',           '`accountsessionid`, `date`');
-- Every page lists the user's active accounts
CALL lb_add_index('account',     'idx_account_user_status',                '`usersessionid`, `status`');
-- Payment history (newest first) and the payments dashboard / cash flow (by date)
CALL lb_add_index('payment',     'idx_payment_user_status_datetime',       '`usersessionid`, `status`, `datetime`');
CALL lb_add_index('payment',     'idx_payment_user_status_date',           '`usersessionid`, `status`, `date`');
-- Outstanding dues: the user's active plans, then their open payables by due date
CALL lb_add_index('paymentplan', 'idx_paymentplan_user_status',            '`usersessionid`, `status`');
CALL lb_add_index('payable',     'idx_payable_plan_status_duedate',        '`paymentplansessionid`, `status`, `duedate`');
-- Budget and payment method pickers
CALL lb_add_index('budget',        'idx_budget_user_status',               '`usersessionid`, `status`');
CALL lb_add_index('paymentmethod', 'idx_paymentmethod_account_status',     '`accountsessionid`, `status`');
-- Purchases report: a user's purchases by date
CALL lb_add_index('purchase',      'idx_purchase_user_date',               '`usersessionid`, `date`');

DROP PROCEDURE IF EXISTS `lb_add_index`;
