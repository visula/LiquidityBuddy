# Memories: what has been implemented

A dated record of what changed, why, and what is still true about it. Newest first within
each section. Commit hashes are on branch `feature/monthly-payment-plan`. Last updated 2026-11-02.

---

## 2026-11-30 — Full backup and Docker setup (not committed)

- **Full backup** `DBBackup/Full/liquiditybuddy_full_2026-11-30.sql`, taken from the local `mysql-container`
  (MySQL 26.7): 34 tables, 25 triggers, no routines. `DBBackup/Full/*.sql` is git-ignored because it holds real
  data and password hashes. `scripts/backup-db.sh` makes new ones.
- **Docker**: `Dockerfile` (php:8.3-apache) and `docker-compose.yml` (`mysql:8.4` + app). The backup is imported
  on the first start of an empty volume. DB settings are env vars (`database_default_*`), which take precedence over `.env`.
  Guide: `DOCKER_SETUP.md`. *Decision:* MySQL, not MariaDB, to match the server the app targets.
- **Verified:** built and started on ports 8090 and 3317. The import matched the source counts (34 tables, 25 triggers,
  1 user, 15 accounts, 322 payables). Sign-in worked, and account list, payments dashboard, cash flow and plan items
  all returned 200. The test stack was then removed with its volumes.

## 2026-11-30 — Glass theme and payments dashboard (not committed)

- **Glass theme** (`theme.css`): translucent frosted cards, navbar, dropdowns and modals over fixed
  soft colour fields. The blur is on a `::before` layer of each card, not the card itself, because
  `backdrop-filter` on the card would trap any `position: fixed` child (modal, offcanvas). Cards are
  not stacking contexts, so dropdowns inside a card still overlap the next card. Solid fallbacks for
  browsers without `backdrop-filter` and for `prefers-reduced-transparency`. The navbar is now sticky.
- **Payments dashboard** at `/payment/dashboard` (see [PAYMENT_METHODS.md](PAYMENT_METHODS.md)).
  *Decision:* the dues tile uses `duedTabPayables` rather than all outstanding payables, because
  monthly plan dues are generated a year ahead and inflated the figure (3.8M vs 0.85M locally).
- **Verified:** `php -l`, `node --check`, `php spark routes`; a rolled-back probe seeded 40 payments and
  checked the totals, slice folding and the period fallback for every period. The payment row count was
  unchanged afterwards (0). Desktop and 390px renders were checked in headless Edge.
- **Not verified:** other pages under the new theme in a real browser, and a real signed-in session
  (the local `payment` table is empty).

## 2026-11-15 — Payment plan integration, phases 6, 7 and 9 (not committed)

- **One schedule payload** (phase 6): purchase, expense and income send `schedule: {type, period, startdate,
  initial_payment}`, read by `LB.Schedule` (`public/assets/js/shared/schedule.js`). The form markup is unchanged.
  The server accepts it and the older `scheduled_info` / `collection_plan` keys (`PurchaseService::canonicalSchedule`).
  Checked: shared and legacy payloads normalise identically. Form ids and markup are unchanged, so the replacement
  of the three UIs is only partial.
- **Recurring rules are plans** (phase 7): each rule has a plan (`paymentplanlink = 'recurring'`) with one open payable
  for its next occurrence (`RecurringPayments::syncRecurringPlan`). A due occurrence settles through `settlePayables`
  with the rule's category, so it is in the dues model. A payment settled by hand is not charged again.
  Pausing, ending or deleting a rule cancels its open unpaid payable.
- **Cash flow** has a transfers bucket (phase 9): TRANSFER plan dues are shown per month and kept out of income and spending.
- **Verified:** a rolled-back probe against the live database (22 checks, all passing). It covered cancel with
  full / part / no payments, reschedule sums and past-date rejection, the plan list totals, recurring creation,
  the hand-settled occurrence guard, the cash flow bucket, and both pages rendering. Live counts were unchanged afterwards.
- **Not done:** phase 8 (scheduled transfers) needs a migration, so it waits for your approval after a backup.
  The full docs pass is partial.
- **Data finding:** 13 open purchase payables have due date `0000-00-00` (oldest from 2024). They show in the dues list and
  need a decision: set a date or cancel them.

## 2026-11-11 — Payment plan integration (phases 1–5 and 3; not committed)

- **Plan direction is written on create** (`PurchaseService::paymentPlanInitProccess`), so new plans no longer
  depend on the `COALESCE` guess. Old rows keep the fallback.
- **Installment split** moved to `PurchaseService::installmentAmounts()`; the last installment absorbs the
  rounding remainder (unchanged result).
- **`settlePayables` accepts a caller category and link** (`category`, `link_type`, `link_id`), for recurring
  rules later.
- **Cash flow** includes settled plans (`S`) as history and excludes cancelled plans (`C`) and payables.
- **Payment Plans page** (`/payment-plans`, menu under Transactions): every plan with status, installments,
  paid, outstanding, next due and a link to its source. Detail page at `/payment-plans/{id}`.
- **Cancel** (`PaymentPlanService::cancelPlan`): unpaid installments become `C`; a part-paid one keeps what was
  paid and drops the rest; the plan becomes `C`. Paid amounts and payments are never changed; nothing is reversed.
- **Reschedule** (`PaymentPlanService::reschedulePlan`): the unpaid remainder is re-split into a new schedule
  (untouched unpaid installments deleted, part-paid ones trimmed). Pays nothing; first due must be today or later.
- **Ledger status `CANCELLED`** for a purchase whose plans are all cancelled.
- **Dues tab** links each plan description to its detail page.
- **Decisions:** `PaymentPlanService` extends `PurchaseService` (it needs `normaliseSchedule`). Detail is a page,
  not an offcanvas. Error ids 0094–0098 are used; 0095 covers "not cancellable", "nothing unpaid" and
  "nothing to reschedule". `cancelledat` was not added: status `C` already marks cancellation.
- **Not done in this pass:** shared schedule form (phase 6), recurring rules as plans (phase 7), scheduled
  transfers and their migration (phase 8), and the cash flow transfer bucket.
- **Not verified:** no database probe ran because Docker was not running. Lint and route checks passed.

## 2026-10-30 — Purchase history, source labels, cash flow (commit `4e63ea6`)

- **Purchase ledger.** `ReportService::purchaseLedger()` gives each purchase its payments
  (direct, or through its installment plan via `duepaid`), its installments, and a status:
  PAID, SCHEDULED, PART_PAID or UNLINKED. The purchase report shows it.
  *Why:* a purchase was a line on a report with no link to the money that paid for it.
- **Payment link labels.** `PaymentService::linkLabels()` turns a payment's link into a
  readable label ("Purchase: …", "Payment plan: …", "Travel", "Dues settlement").
  Used by the payment history "For" column.
- **Transaction source.** `transactionSourceLabels()` adds a Source column to the transaction
  list. Transfers show "Transfer". Rows without a payment show "—".
- **Cash flow page** (`/payment/cashflow`, menu under Transactions). `CashflowService`:
  - money in and out per month from `transaction`, excluding transfers;
  - planned dues and expected income per month, and the dues rate (dues ÷ expected income);
  - a due-handling list: overdue, this month, next month, later, each with the account's current
    balance and an action.
  - Chart.js 4.4.1 from jsdelivr.
- **Decision — legacy rows.** The live database had 0 `payment` rows and 111 `transaction` rows
  written before the ledger. Old purchases stay unlinked; they are not matched by description.
  The cash flow reads `transaction` so old months still count.
- **Decision — transfers in cash flow.** A transaction is a transfer if its payment has direction
  `TRANSFER`, or, for old unlinked rows, if its description starts with "Transfer". The second rule
  is a heuristic.
- **Verified:** 24 checks in a rolled-back transaction, all passing. Live row counts unchanged.
  The chart has **not** been seen in a browser.

## 2026-10-30 — Account creation form (commit `4e63ea6`)

- **Bank product list** filters by bank (typed name, matched without case) and by bank product
  type. The list is rebuilt from a saved copy, not hidden with `hidden` (inconsistent across
  browsers). An empty result shows a hint.
- **Picking a product** sets the bank name to the product's bank. Typing in the bank field does not
  overwrite it.
- **Editing an account** sets bank and type before the filter runs (it used to drop the product).
- **Stray `<?`** removed from the bank product option labels; unused `$cards` removed.
- **Sub-account parent.** The "Sub-account of a main account?" list shows only the user's own
  bank accounts (SAVINGS, CURRENT, FIXED_DEPOSIT) that are not themselves sub-accounts. The same rule
  is applied on save (`parentCandidate`).
  *Consequence:* the live Sampath accounts are typed OTHER with no bank name, so they do not appear as
  parents until their type is changed. See [tasks.md](tasks.md).
- **Verified:** the product filter in jsdom with real jQuery (14 checks). Parent rule by query.
  Not checked in a browser.

## 2026-10-29 — Account form, password reset and mobile (commit `ef80ef0`, `5c27677`)

- Account creation and update share one form; update loads the account into the same sections.
- Card choice: none or a new card only. Existing-card dropdown removed (no use).
- Bank card rules: one debit card per account (0068), one per bank group (0091).
- Sub-accounts: `parentaccountsessionid`; "Settle sub-accounts" moves each sub-account balance into
  its main account as an internal transfer.
- **Password reset.** Token hashed (SHA-256), 30 minutes, single use, generic response. Email needs
  SMTP settings in `.env` (see LOCAL_SETUP.md).
- **Mobile.** `public/assets/css/mobile.css` (single-column rows, 44px targets, 16px inputs). Not
  checked on a phone.
- Transaction list page restored (`Transaction/list.php` was missing).

## 2026-10-18 to 2026-10-20 — Schema changes applied to the live database

| Migration | Adds |
|---|---|
| `2026_10_16_account_number_card_weekend` | `account.accountnumber`, `paymentmethod.showindropdown`, `planitem.weekendrule` |
| `2026_10_17_account_group_type` | `accountgroup.grouptype` (BANK, OTHER) |
| `2026_10_18_linked_debit_cards` | `paymentmethod.linkedfrom` (not committed at the time) |
| `2026_10_19_sub_accounts` | `account.parentaccountsessionid` |
| `2026_10_20_password_reset` | `passwordreset` table |

Five old linked-card rows (Sampath sub-accounts) remain in `paymentmethod` with `linkedfrom` set.

## 2026-10-16 to 2026-10-17 — Monthly plan and payment ledger (commits `7d8ad1b`, `8dee4fe`)

- Plan phase 1: schema, `PlanService`, `plan:import`, `plan:verify`, `plan:roll`.
- Plan phase 2: plan dues settle through the payment ledger.
- Income cells: overdue shows as expected or late (not red). Weekend rule for income: previous or
  next working day.
- Salary advance (error 0090): reduces the next month's salary.
- Income percentages are now included in the allocation (they were stored but ignored).
- Monthly plan income and expense can be changed for one month or the following months.

## Earlier (commits `c6cf103`, `d2483ad`, `fed0b66`, `ef80ef0`)

- Ledger, budgets, sub-account groundwork, bank rates (`BankRateSync`), interest posting,
  internal transfers with bank charges, recurring payments, purchase and payment plans.
- Amount inputs: two-decimal rule (`LB.amountTyping`, `LB.amountFixed`).

---

## Standing decisions

- **Money path:** only `recordPayment`. See [rules.md](rules.md) §1.
- **MD5 passwords** are kept for now. Decision pending: move to `password_hash` (see tasks).
- **Live database changes** need an explicit yes each time, with a backup taken first.
- **No commits or pushes** unless asked.
- **Bank accounts** are the only possible main accounts for sub-accounts.
