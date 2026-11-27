-- 2026_11_15: accounts on payment plans (phase 8: scheduled transfers)
--
-- Additive only. Every new column is nullable and nothing existing is changed or backfilled.
--   accountsessionid        the account the plan's payments leave (or arrive in)
--   toaccountsessionid      the account a scheduled TRANSFER moves money to
--   paymentmethodsessionid the payment method to use when settling
--   budgetsessionid         the budget to tag settlements with
--
-- Status: PREPARED, NOT APPLIED. Apply only after a backup and an explicit approval:
--   mysqldump --single-transaction --set-gtid-purged=OFF liquiditybuddy > backup.sql
-- MySQL does not support ADD COLUMN IF NOT EXISTS; convert with scratchpad migrate_mysql.js
-- as the earlier migrations were, or remove the IF NOT EXISTS clauses when running by hand.

ALTER TABLE `paymentplan`
  ADD COLUMN IF NOT EXISTS `accountsessionid`        char(32) DEFAULT NULL AFTER `usersessionid`,
  ADD COLUMN IF NOT EXISTS `toaccountsessionid`      char(32) DEFAULT NULL AFTER `accountsessionid`,
  ADD COLUMN IF NOT EXISTS `paymentmethodsessionid`  char(32) DEFAULT NULL AFTER `toaccountsessionid`,
  ADD COLUMN IF NOT EXISTS `budgetsessionid`         char(32) DEFAULT NULL AFTER `paymentmethodsessionid`;
