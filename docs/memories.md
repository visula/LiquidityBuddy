# Memories: what has been implemented

A dated record of what changed, why, and what is still true about it. Newest first within
each section. Commit hashes are on branch `feature/monthly-payment-plan`. Last updated 2026-11-02.

---

## 2026-12-14 — Shopping cart: saved shop items, units, common discount (not committed)

- User request: purchases as a separate section, with a shop's items in a cart, units per item, the final amounts
  shown, checkout from the cart, and one **common discount** for the whole bill "so people can purchase without
  knowing the discounts".
- New page `GET /purchase/cart` (`CartController`, `Views/Purchase/cart.php`, `js/purchase/cart.js`), menu
  *Transactions → Shopping cart*. Saved items per shop (search, add, edit, remove), new items, cart lines (qty, unit,
  unit price, item discount, total), common discount (% or amount), summary, checkout (account, method, budget, date,
  optional installments). The cart is kept in the browser (`localStorage`, key per user) until checkout.
- Checkout posts to the existing `POST /js-request/payment/purchase` with `item_list[].unit_type` and
  `common_discount {type, value}`, so money still goes through `recordPayment()`.
- *Decision:* the common discount is **shared across the items** in proportion to their price after their own
  discounts (`PurchaseService::spreadDiscount`; the rounding cents go to the largest lines). Each `item` row then holds
  its full discount and still adds up (original - discount = final), and reports need no new column.
  `cart.js` does the same maths, so the screen shows what is saved.
- Units: `PurchaseService::$cartUnitTypes` (pcs, kg, g, l, ml, m, pack, box, bottle, dozen). pcs/pack/box/bottle take
  whole numbers only. Quantities now keep **3 decimals** on the server (`toQuantity`, was 2 through `toAmount`), so
  0.125 kg is stored as typed; `transaction/purchase.js` rounds the same way.
- Every purchase (cart or old form) updates the saved items for that shop: last price, use count, unit (the old
  form sends no unit, so the saved unit is kept).
- Also fixed in the old purchase form (`transaction/purchase.js`): one calculation for the shown total and the items sent, so the
  "item total does not match" error no longer happens; typing a price before the name no longer clears it.
- Migration **`2026_12_14_shopping_cart.sql`**: `item.unittype`, table `shopitem` (+ trigger), seed from past purchases.
  **Not yet run on the live database.** Until it runs, the cart works but nothing is remembered and units are not stored.
- Error ids **0101** (unknown unit), **0102** (whole-number unit), **0103** (common discount), **0104** (migration
  missing), **0105** (item name / price / duplicate), **0106** (saved item not found).
- **Verified:** 3,000 random carts give the same common discount, shares and totals in `cart.js` and PHP; 400 of them
  through `purchaseInitProcess` in a rolled-back transaction, 0 rejected. Migration run twice on a scratch copy of the
  database (MySQL 8), then saved-item save / edit / delete / revive / ownership checks and the page render, scratch copy
  dropped. **Not verified:** the page in a real browser.

## 2026-12-01 — "Due section disabled": stale scripts and greyed amount boxes (not committed)

- On the user's live page the Dues tab worked: no JS errors, nothing disabled. The likely causes:
  - the browser had cached old scripts;
  - the amount boxes looked disabled. They were `disabled` until the row was ticked, which greys them out and swallows
    clicks.
- **Fixes:**
  - `theme.css`, `default.js`, `due_items.js`, `dued.js` and `income.js` are linked with `?v=<filemtime>`, so a change
    is always fetched.
  - Amount boxes are never `disabled`; they are `readonly` and use `.lb-due-pay-off` until the row is ticked.
  - Clicking a row (or its amount) ticks it. Clicking a group row ticks all its shown months, or unticks them when all
    are ticked. This is decided from the months, because an indeterminate checkbox's own state was unreliable.
  - In *Pay in full* a note says how to change an amount.
  - Follow-up: the user still found that amounts couldn't be typed (Transactions → New). A ticked row's amount is now
    typeable in every mode. Typing in *Pay in full* switches the mode to *Paid a different amount*: the table fires the
    `lb:due-mode` event and `dued.js` sets the radio. Switching back to *Pay in full* resets the amounts to the
    outstanding. Verified on the live page: 15 of 15 checks passed, plus the earlier 27 of 27.
- **Verified:** on the live page, read-only with the save call stubbed, 12 of 12 new checks and 27 of 27 earlier
  checks passed.

## 2026-12-01 — Due lists show only what is due; future dues on request (not committed)

- User request: "clear the UI and show only due items, with an option to add future dues".
- The table (`due_items_table.php` / `due_items.js`) shows only overdue dues and this month's. Later dues have the
  `due-future` class and appear only through **+ Add future dues (n)**. Hiding them again unticks them.
  The tab counts include due-now dues only.
- Cleaner table: tick · Item · Due · Outstanding · Amount.
  - Group rows are built in JS from the shown months, e.g. *Oct 2026 + Nov 2026 + Dec 2026 unpaid · 15,705.00 owed*.
  - Inside a group, each row shows only its month.
  - The Dued tab's "Selected outstanding" field and the long hints were removed.
- **Verified:** a headless browser test on the signed-in page passed 27 of 27 checks, and a screenshot was checked.
  The live database was not touched.

## 2026-12-01 — Dues and planned incomes item by item, with carried-forward months (not committed)

- User request: amounts are entered **per item, not as one total**; and because most monthly plan items repeat every
  month, an unsettled earlier month must show as an addition in the due list.
- One table for both tabs: `Views/Transaction/due_items_table.php` + `js/transaction/due_items.js` (`LB.DueItems`).
  Each due has its own checkbox and amount. Dues are grouped by plan; an open-ended item with an earlier unsettled month
  shows *Carried forward X (Oct 2026 not settled) + Nov … + Dec … = total owed*. Ticking the group row selects all its months.
- New route `POST /js-request/payment/settle-items` → `PlanController::settleItems` → `PlanService::settleDueItems`
  (mode full / partial / actual). Each item is **its own payment** (standalone, matching the rule that accounts are
  never pooled), oldest due first, all in one transaction. Errors name the item and due date. The Dued tab and Income
  tab both use it; `settle` / `settle-actual` remain for the month view and older front ends.
- **Verified:** a headless browser test passed 29 of 29 checks (grouping, per-item amounts, modes, direction switch,
  Income tab, One Time unchanged). On the Docker test copy:
  - Tab - Sampath: October paid 5,000 instead of 5,235, so its due and plan month became 5,000; November was paid 5,235.
    The account fell by exactly 10,235.
  - Salary October was received as 290,000, so its plan became 290,000; Investment Return was received as planned
    (+362,000 in total).
  - A partial payment and a full payment of two items both worked.
  - A call where one item was over its outstanding, and a call with insufficient funds, both wrote nothing, including
    the plan change.
  - The live database was not touched.

## 2026-11-30 — Planned incomes in the Income tab (not committed)

- The Income tab has a new option, **Planned income (n)**: a list of the open planned receivables (the IN dues from
  `duedTabPayables`). Choosing one prefills the amount and the item's own account / method / budget.
  - The planned amount settles through `/js-request/payment/settle`.
  - A different amount goes through `/js-request/payment/settle-actual`, so the plan follows what was received.
  - Details in [PAYMENT_METHODS.md](PAYMENT_METHODS.md).
- Files: `Transaction/income_trans_module.php`, `transaction/income.js`. A hoisting bug found in testing (a second
  `var $income` in the click handler shadowed the tab) was fixed.
- **Verified:** a headless test on the real signed-in `/transaction/add` page ran 17 checks, all passing (list, prefill, modes, endpoints,
  One Time unchanged). On the Docker test copy: Investment Return was received as planned (settled, 72,000), and SLT
  7,479.64 was received as 7,000 (due and plan month → 7,000). The account rose by exactly 79,000. The live database was not touched.

## 2026-11-30 — Dues: settle with the amount actually paid, more or less (not committed)

- New settle mode, *Paid a different amount* (Dued tab) / *Different amount* (month view), and route
  `POST /js-request/payment/settle-actual` → `PlanController::settleActual` → `PlanService::settleDueAtActual`.
  The rules are in [PAYMENT_METHODS.md](PAYMENT_METHODS.md).
  - Monthly plan / recurring dues change to what was paid.
  - Installment plans keep their total: extra is paid ahead, and a shortfall moves to the next installment.
- *Decision:* it lives in PlanService (not PurchaseService) because a plan month must change through `planEntryUpdate`,
  which keeps plan entries, dues and linked shares in line. *Decision:* one due at a time, so the change is never ambiguous.
- Error ids **0099** (one due only) and **0100** (more than the plan owes / a shortfall on the last installment) are now used.
- Pages that reload show the result through a one-time notice, `LB.flash` in `default.js`.
- **Verified:** a rolled-back probe on the live data ran 21 checks, all passing. Electricity 30,000 → 28,450 with E-Bill following
  (15,000 → 14,225); Netflix paid more; installment paid more / less with the plan total unchanged; both refusals; two dues refused;
  exact amount = full; a recurring due; plan entries still equal their dues. Row counts, the payable sum and the balances were
  unchanged afterwards. A headless UI test of the Dued tab ran 14 checks, all passing. Routes and lint were checked.
- **Data finding:** the 11 legacy `purchase` payment plans have `usersessionid` NULL, so their 13 open installments never show
  in anyone's Dues tab. Not changed; it needs your decision. The probe borrowed two of them inside the rolled-back test only.

## 2026-11-30 — Amount fields: a comma no longer acts as a decimal point (not committed)

- **Bug:** typing 1500 in the transaction Amount field showed **1.00** after leaving the field (12,345.6 became 12.00).
  `default.js` formatted the value to "1,500.00", then a second leave-field handler in `transaction/proccess.js` ran
  `parseFloat("1,500.00")`, got 1, and wrote "1.00" back.
- **Fix:** removed the duplicate `#amount` handlers in `proccess.js`. `AMOUNT_FIELDS` in `default.js` now covers every money
  input: budget, credit limits, quick-add amount and fee, internal fee, recurring, plan entry / item / advance / settle,
  purchase unit price and discount, or the `lb-amount` class. Raw `parseFloat` reads of money fields were replaced with
  `LB.amountValue` (purchase.js, create_budget.js, quick.js, month.js). Money display is pinned to `en-US`
  (`LB.money`, cash flow and dashboard charts), so no browser locale shows a comma as a decimal point.
  The server was already correct: `toAmount()` strips commas.
- **Verified:** a headless Edge test loading the real scripts, 17 checks (typing, leaving and re-focusing fields, a typed comma,
  2,500,000, budget, bank charge, purchase line total). All pass now. The same test against the previous scripts reproduces
  the bug (1500 → "1.00"). `node --check` passes on every changed file. Rule §4 in [rules.md](rules.md) is updated.

## 2026-11-30 — October settlement through Standby UNDONE (data change, at your request)

- **Rule (yours): accounts are standalone.** Each plan item's dues settle through that item's own account. Never route
  several items' dues through one hub account such as Sampath: Standby.
- The October settlement below was reversed on the live database:
  - payments 247–269, ledger rows 299–322 and their 23 `duepaid` allocations were removed;
  - the 23 dues were restored to open (status P, paid 0, no paid date, the original timestamps);
  - Standby went back 57,782.13 → **682.10** and WE Handler 50,000.00 → **0.00**.
- How: one SQL transaction with pre- and post-condition checks, dry-run first with ROLLBACK. Afterwards it was compared with
  the pre-settlement backup: every table matches it except the later, unrelated recurring Salary (payment 270, ledger row 323,
  `duepaid` 150, Sampath Main Account +292,025) and app timestamps on two November plan rows.
- Backups: `liquiditybuddy_before_october_settle.sql` (before settling) and `liquiditybuddy_before_october_undo.sql`
  (just before undoing), both in the scratchpad.
- October now has 23 open dues again (Rs. 725,909.25). To settle them, each plan item needs its own account
  (Monthly Plan → Plan items), or the account is chosen per due when settling.

## 2026-11-30 — October 2026 plan dues settled on the live database (data change, approved; later undone, see above)

- The 23 open October 2026 dues were settled through the ledger at your request, each on its due date.
  Income and expenses went through `settlePayables`; the one transfer went through `internalTransfer` with its due allocation.
  - 4 IN, Rs. 391,504.64: Salary, Investment Return, E-Bill, SLT
  - 18 OUT, Rs. 284,404.61
  - 1 TRANSFER, Rs. 50,000: Weekly Expense, Standby → WE Handler
- *Decision (yours):* every settlement went through **Sampath: Standby**, because none of the imported plan items has an account.
  The plan items were **not** changed: November onwards still needs an account chosen when settling, or set on each item.
- Balances: Standby 682.10 → 57,782.13; WE Handler 0.00 → 50,000.00.
- Checked before running: a dry run in a rolled-back transaction gave the same result.
- Checked afterwards: 0 October dues open, 23 settled in full, 23 payments each linked through `duepaid`, 24 ledger rows,
  and November's 23 dues untouched.
- Backup taken before the change: scratchpad `liquiditybuddy_before_october_settle.sql`.
- Seen during the run: a recurring "Monthly Salary" of Rs. 297.00 was posted to Sampath Main Account at 15:22 when the app was opened.
  It is unrelated to this change.

## 2026-11-30 — Clean glass UI (not committed)

- `theme.css` foundation rewritten as one system: tokens, a calm fixed gradient page, frosted surfaces
  (`--lb-surface` cards, `--lb-surface-strong` for menus, dialogs and sticky cells), a light glass top bar, and **one accent**.
  Every Bootstrap blue (buttons, outline buttons, links, checks, radios, focus rings, pagination, `text-primary`) now uses the
  brand purple. Tabs are a glass segmented control. Badges and alerts are soft tinted glass. Links are underlined on hover only.
- Layout: `navbar-light`, and the bar expands at `xl` (1200px). Below that it collapses into a frosted list; between
  1200 and 1400px the top-level icons are hidden, so labels never wrap.
- `plan.css`: the year grid's sticky first column and footer use `--lb-surface-strong`, so scrolled amounts don't show
  through. Full-width (`container-fluid`) pages line their title up with the content (`:has()`).
- **Verified:** before/after screenshots at 1366px (dashboard, transactions, payment methods, plan grid, payments,
  cash flow, login), plus 390px phone views and the open phone menu, with headless Edge against the Docker test stack.
  Not checked in Safari or Firefox (`:has()` needs Firefox 121+; older versions only miss the plan title alignment).

## 2026-11-30 — Transaction summaries, server paging and indexes (not committed)

- **Migration** `DBBackup/Migrations/2026_11_30_transaction_summaries.sql`: the `transactionsummary` and
  `transactionmonthlysummary` tables, three triggers on `transaction`, a backfill, and 10 indexes on existing
  tables (transaction, account, payment, paymentplan, payable, budget, paymentmethod, purchase). It adds indexes
  through a temporary procedure that checks `information_schema`, so the same file runs on MySQL and MariaDB.
  See [architecture.md](architecture.md) §6a.
- **Init file** `DBBackup/Full/liquiditybuddy_full_2026-11-30.sql` was rebuilt as "the live backup plus this migration",
  dumped from a clean MySQL 8.4 copy: 36 tables, 28 triggers. The pre-migration backup is in the scratchpad.
- **Paging:** `/transaction/list` and `/account/info/{id}` page on the server (`?page=N`). Before this, every
  transaction was rendered into the HTML and hidden in the browser.
- *Decision:* triggers rather than PHP keep the summaries, because older code paths insert transactions without
  `recordPayment()`. *Decision:* the summary is per account, not per user, because `transaction` has no owner column.
  The user total is the sum over the user's active accounts.
- **Verified:** on a throwaway MySQL 8.4 copy, the migration ran twice and the summaries matched the ledger exactly
  (111 rows, 9 accounts, 15 months). Ten trigger cases kept both tables exact (insert, amount, type, month, account,
  status D/A, NULL date, deletes). The full chain of 14 migrations plus a re-run passed on MariaDB 10.11. Paged rows
  and running balances matched the old full list for all 11 accounts and the combined list, on both the summary path
  (Docker) and the fallback path (live DB). The pages returned 200, with clamping of `?page=99999` / `abc`.
- **Not applied to the live local database** (`mysql-container`); that waits for approval (rules §11).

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
