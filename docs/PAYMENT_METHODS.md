# Account-wise payment methods & payment ledger

## Setup

Full local walkthrough: [LOCAL_SETUP.md](../LOCAL_SETUP.md). In short:

```bash
scripts/setup-local-db.sh          # backs up, then applies the migration (Windows: scripts\setup-local-db.bat)
# or by hand:
mysql -u root liquiditybuddy < DBBackup/Migrations/2026_10_02_account_payment_methods.sql
```

The migration is idempotent (safe to re-run). It also adds the columns the code already
expected but `DBBackup/Liquidity_Buddy.sql` lacked, and seeds one default payment method
per existing account (`Cash`, `Credit Card` or `Bank Transfer`, guessed from the account
name). Set real credit limits afterwards under **Payment Methods**.

## Model

| Table           | Purpose |
|-----------------|---------|
| `paymentmethod` | Methods owned by an account: CASH, DEBIT_CARD, CREDIT_CARD, BANK_TRANSFER, ONLINE, CHEQUE, WALLET. One default per account. Only the last 4 card digits are stored. |
| `payment`       | One row per payment, receipt or internal transfer: account, method, direction (OUT / IN / TRANSFER), category, settlement type (FULL / PARTIAL / INSTALLMENT), reference, link to what it paid for. |
| `duepaid`       | Allocation of a payment against payables (ERD *Due_Paid*), giving full and partial settlement. |
| `transaction`   | Now carries `paymentsessionid`, `paymentmethodsessionid` and `balanceafter`. |

**Debit cards:** an account takes at most one active debit card (error `0068`). A bank can
have many accounts, each with its own card. Adding a second debit card to an account, or
changing a method to a debit card on an account that already has one, is refused.

**Card visibility:** `paymentmethod.showindropdown` (`N` = hidden). Hidden methods are left
out of the payment and plan dropdowns, but stay on the method list and on any item that
already uses them. Use it for an account with no card.

**Account number:** `account.accountnumber`, optional, for reference only. It's set when the
account is created and can be edited from the account list. Cash accounts never have one.

**Current amount edit:** the account list's Update form can set the current amount. This
overwrites the stored balance directly and doesn't post a transaction, so it isn't in the
payment history. Negative amounts are accepted only for credit cards (error `0069` otherwise).

**Credit cards:** an account may go below zero down to `-creditlimit` when paying with a
credit card method. Paying the card off is an internal transfer into the card account.
A limit can't be lowered below what's owed, and the card can't be removed or retyped while
the account owes money.

## Rules enforced by `PaymentService::recordPayment()`

* The account, the transfer target, the payment method and any dues must belong to the
  logged-in user, and the method must belong to the paying account.
* Funds are checked on a locked account row (`SELECT ... FOR UPDATE`).
* Payment row, transactions, balance moves and due allocations happen in one DB
  transaction. If any step fails, nothing is written. This includes purchase and plan
  creation when the first installment fails.
* Installments use calendar months (31 Jan, then 28 Feb, then 31 Mar). The last
  installment takes the rounding remainder, so the installments add up exactly to the total.
* A partial settlement goes to the oldest selected due first. Payables and receivables
  (income plans) are settled separately.

## Endpoints (all POST, JSON, session auth)

| Path | Main params |
|------|-------------|
| `/js-request/payment/expense`  | `amount, current_account, payment_method?, budget, external_pay_type (T/C/O), scheduled_info?, reference?, payment_date?` |
| `/js-request/payment/purchase` | `amount, current_account, payment_method?, budget, shop, item_list?, scheduled_info?` |
| `/js-request/payment/income`   | `type (one-time/monthly/till), amount, account_id, payment_method?, budget_id, collection_plan?` |
| `/js-request/account/transferred` | `amount, from_account, to_account, payment_method?, budget, description?` |
| `/js-request/payment/settle` (alias `/payment/dued`) | `payable_ids[] or payment_plan_id, mode (full/partial), amount (partial), account_id, payment_method?, budget_id` |
| `/js-request/payment/settle-actual` | `payable_ids[]` (exactly one), `amount` (what was actually paid), `account_id, payment_method?, budget_id, description?, reference?`. See *Paid a different amount* below |
| `/js-request/payment/settle-items` | `items[] = {payable_id, amount}`, `mode (full/partial/actual), account_id, payment_method?, budget_id, description?, reference?`. Item by item, see below |
| `/js-request/payment-method/create` | `account_id, name, type, reference?, credit_limit?, is_default?` |
| `/js-request/payment-method/update` | `payment_method_id` + any of the create fields except account |
| `/js-request/payment-method/delete` | `payment_method_id` (soft delete) |

`payment_method` is optional. When it's omitted, the account's default method is used.
Errors return HTTP 422 (401 when the session has expired) with
`{success:false, code, message}`.

Pages: `/payment-method/list`, `/payment/history[?account=]`, `/payment/dashboard[?period=]`,
and the **Dued** tab on the transaction screens.

## Item-wise dues and carried-forward months

The Dued tab and the Income tab's planned incomes share one table (`Views/Transaction/due_items_table.php`,
`js/transaction/due_items.js`). Every due has its own checkbox **and its own amount**; there is no single total to split.

- **Pay in full**: each amount is fixed to that due's outstanding.
- **Partial payment**: each due gets the amount in its row (at most its outstanding); the rest stays open.
- **Paid a different amount**: each due gets the amount in its row, more or less than expected, and its plan changes
  (`settleDueAtActual`, below).
- `PlanService::settleDueItems` settles each item as **its own payment**, oldest due first, all in one DB transaction:
  if one item fails (funds, over its outstanding, ...) nothing is written, and the error names the item and due date.

**Only what is due.** The table shows overdue dues and this month's (due date up to the end of this month); the tab
counts (*Payables (n)*, *Planned income (n)*) count only those. **+ Add future dues (n)** shows the later ones (next
month's plan dues, future installments) and **Hide future dues** hides them again, unticking any that were ticked, so a
hidden due is never paid by accident. Months beyond next month are in the Monthly Plan.

**Carried forward.** When two or more dues of the same plan are shown they are grouped under one row, e.g.
*Tab - Sampath · Oct 2026 + Nov 2026 + Dec 2026 unpaid · 15,705.00 owed*, and the current month's row shows
"+ 10,470.00 carried forward = 15,705.00 to settle". Ticking the group row selects all its shown months.
Installment plans show "n installments · x owed".

## Receiving planned income (Income tab)

The Income tab has a fourth option, next to One Time / Monthly / Until: **Planned income (n)**. It lists the open planned
receivables item by item (the `IN` dues the Dued tab shows: monthly plan income and recurring income), grouped and with
carried-forward months as above.

- Tick each income received and enter what was received for it; the total is shown. When every ticked item has the same
  own account, method and budget, those are filled in. Accounts are standalone, so the form never defaults to a shared one.
- **Receive** → `/js-request/payment/settle-items` with `mode=actual`: an amount equal to the plan settles it as planned,
  a different one changes that month's plan to what was received.
- The ledger, `duepaid` allocation and plan month are the same as when collecting the due from the Dued tab.

## Paid a different amount (more or less than expected)

A third settle mode, next to *Pay in full* and *Partial payment*: **Paid a different amount**, in the Dued tab, or
**Different amount** in the Monthly Plan month view. Each selected due gets what was actually paid for it
(`PlanService::settleDueAtActual`, called once per item by `settleDueItems`). The payment itself still goes through `settlePayables()`, and every change is
atomic: if the payment fails, nothing changes.

| Due comes from | Paid less | Paid more |
|----------------|-----------|-----------|
| Monthly plan item, recurring rule (a bill for that period) | The due becomes the amount paid and is settled. A plan month changes through `planEntryUpdate`, so its plan entry and linked shares follow (e.g. E-Bill = half the Electricity bill). | Same: the due becomes the larger amount and is settled. |
| Installment plan (purchase, ...; the total is fixed) | This installment becomes the amount paid and is settled. The shortfall is added to the next open installment. On the last open installment this is refused (0100): use *Partial payment* instead. | One payment: this installment is settled, and the extra pays ahead on the next installments in due-date order. More than the plan still owes is refused (0100). |

Exactly the expected amount behaves like *Pay in full*. The single-due endpoint `settle-actual` refuses more than one due
(0099); several dues go through `settle-items`. The success message says what changed, e.g. *"Paid 28,450.00 (expected 30,000.00). Due of 2026-11-30 changed from 30,000.00 to 28,450.00."*

## Payments dashboard

`/payment/dashboard` (top menu **Payments**) shows active payments for a period
(`month`, `3m` — the default, `year`, `all`) from `PaymentService::paymentBreakdown()`:

- Tiles: paid out (OUT), received (IN), net, and open dues (the same set as the Dued tab).
- Pie charts (Chart.js doughnuts): spending by category, by payment method type, by account,
  and money received by account. Each keeps the 5 largest slices and folds the rest into
  "Other" (`foldSlices()`). The legend beside each pie lists name, share and amount.
- Transfers between the user's own accounts are counted apart, never as spending or income.
- Colours: categories and method types keep a fixed palette slot, so a colour means the same
  thing in every period; accounts take slots by rank; "Other" and "No method" are grey.

## Note

Auto routing is now **off** (`app/Config/Routes.php`). With it on, any public controller
method could be reached by URL without logging in. Add new pages and endpoints to
`Routes.php` explicitly.
