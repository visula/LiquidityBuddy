<?php
/**
 * Open dues, item by item: each row has its own checkbox and its own amount to pay / receive.
 *
 * Only what is due is shown: overdue dues and this month's. Later dues (next month's plan, future installments) are
 * hidden until the user adds them with "Add future dues". Dues of the same plan are grouped when two or more are shown,
 * so an item with an unsettled earlier month shows the arrears added to this month ("Oct 2026 + Nov 2026 unpaid").
 *
 * $dues         rows from PaymentService::outstandingPayables (oldest first)
 * $tableId      id of the table
 * $visibleOnly  direction shown at first (other rows start hidden), or null for all
 * $emptyText    shown when nothing is due
 * Behaviour (grouping, future dues, amounts): public/assets/js/transaction/due_items.js (LB.DueItems)
 */
$dues = $dues ?? [];
$visibleOnly = $visibleOnly ?? null;
$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');

$groups = [];
foreach ($dues as $due) {
    $groups[$due['PaymentPlanSessionID']][] = $due;   // dues are oldest first, so groups are ordered by their oldest due
}
$planLabel = static function (array $due): string {
    return $due['PaymentPlanLink'] === 'planitem' ? 'Monthly plan' : ucfirst($due['PaymentPlanLink']);
};
?>
<script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/transaction/due_items.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/transaction/due_items.js') ?>"></script>
<div class="lb-due-items-wrap">
<table class="table table-sm mb-1 lb-due-items" id="<?= esc($tableId, 'attr') ?>" data-direction="<?= esc((string) $visibleOnly, 'attr') ?>">
    <thead>
        <tr>
            <th class="lb-due-check-col"><input class="form-check-input due-select-all" type="checkbox" title="Select all shown"></th>
            <th>Item</th>
            <th>Due</th>
            <th class="text-end">Outstanding</th>
            <th class="text-end lb-due-pay-col">Amount</th>
        </tr>
    </thead>
    <tbody>
        <tr class="due-none d-none"><td colspan="5" class="text-center text-muted py-3"><?= esc($emptyText ?? 'Nothing is due right now.') ?></td></tr>
        <?php foreach ($groups as $planID => $rows) {
            $first = $rows[0];
            $direction = $first['Direction'];
            $hidden = ($visibleOnly !== null && $direction !== $visibleOnly) ? 'd-none' : '';
            $openEnded = in_array($first['PaymentPlanLink'], ['planitem', 'recurring'], true);

            // Arrears = earlier months of this item that are still open; noted on its first row of this month
            $carriedRows = array_filter($rows, static function ($row) use ($monthStart) { return $row['PayableDueDate'] < $monthStart; });
            $carried = round(array_sum(array_column($carriedRows, 'PayableOutstanding')), 2);
            $firstCurrent = null;
            foreach ($rows as $row) {
                if ($row['PayableDueDate'] >= $monthStart) { $firstCurrent = $row['PayableSessionID']; break; }
            }
        ?>
            <?php if (count($rows) > 1) { ?>
                <tr class="due-group <?= $hidden ?>" data-direction="<?= esc($direction, 'attr') ?>" data-group="<?= esc($planID, 'attr') ?>"
                    data-open-ended="<?= $openEnded ? '1' : '0' ?>">
                    <td class="lb-due-check-col"><input class="form-check-input due-group-check" type="checkbox" title="Select all shown dues of this item"></td>
                    <td colspan="4">
                        <strong><?= esc($first['PaymentPlanDescription']) ?></strong>
                        <small class="text-muted"><?= esc($planLabel($first)) ?></small>
                        <span class="lb-due-group-sum"></span>
                    </td>
                </tr>
            <?php } ?>
            <?php foreach ($rows as $due) {
                $label = $openEnded ? date('M Y', strtotime($due['PayableDueDate'])) : 'Installment ' . (int) $due['InstallmentNo'] . ' of ' . (int) $due['PaymentPlanPeriod'];
                $future = $due['PayableDueDate'] > $monthEnd;
            ?>
                <tr class="dued-row <?= $future ? 'due-future' : '' ?> <?= $hidden ?>" data-direction="<?= esc($direction, 'attr') ?>"
                    data-group="<?= esc($planID, 'attr') ?>" data-label="<?= esc($label, 'attr') ?>"
                    data-description="<?= esc($due['PaymentPlanDescription'], 'attr') ?>"
                    data-account="<?= esc((string) ($due['PlanItemAccountSessionID'] ?? ''), 'attr') ?>"
                    data-method="<?= esc((string) ($due['PlanItemMethodSessionID'] ?? ''), 'attr') ?>"
                    data-budget="<?= esc((string) ($due['PlanItemBudgetSessionID'] ?? ''), 'attr') ?>">
                    <td class="lb-due-check-col">
                        <input class="form-check-input payment-check" type="checkbox"
                               value="<?= esc($due['PayableSessionID'], 'attr') ?>"
                               data-outstanding="<?= esc($due['PayableOutstanding'], 'attr') ?>">
                    </td>
                    <td>
                        <span class="due-name">
                            <?php if ($due['PaymentPlanLink'] !== 'planitem') { ?>
                                <a href="<?= base_url('payment-plans/' . $due['PaymentPlanSessionID']) ?>"><?= esc($due['PaymentPlanDescription']) ?></a>
                            <?php } else { ?>
                                <?= esc($due['PaymentPlanDescription']) ?>
                            <?php } ?>
                        </span>
                        <small class="d-block text-muted">
                            <span class="due-kind"><?= esc($planLabel($due)) ?> · </span><?= esc($label) ?>
                            <?php if ($due['Direction'] === 'TRANSFER') { ?>&rarr; <?= esc($due['ToAccountName'] ?? 'no account set') ?><?php } ?>
                        </small>
                        <?php if ($openEnded && $carried > 0 && $due['PayableSessionID'] === $firstCurrent) { ?>
                            <small class="d-block lb-due-carried">+ <?= number_format($carried, 2) ?> carried forward = <?= number_format(round((float) $due['PayableOutstanding'] + $carried, 2), 2) ?> to settle</small>
                        <?php } ?>
                    </td>
                    <td class="text-nowrap">
                        <?= esc(date('d M', strtotime($due['PayableDueDate']))) ?>
                        <?php if ($due['DueState'] !== 'Upcoming') { ?>
                            <span class="badge <?= $due['DueState'] === 'Overdue' ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= esc($due['DueState']) ?></span>
                        <?php } ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= number_format((float) $due['PayableOutstanding'], 2) ?>
                        <?php if ((float) $due['PayablePaidAmount'] > 0) { ?>
                            <small class="d-block text-muted"><?= number_format((float) $due['PayablePaidAmount'], 2) ?> of <?= number_format((float) $due['PayableDueAmount'], 2) ?> paid</small>
                        <?php } ?>
                    </td>
                    <td class="text-end lb-due-pay-col">
                        <input type="text" class="form-control form-control-sm text-end lb-amount due-pay" inputmode="decimal"
                               aria-label="Amount for <?= esc($due['PaymentPlanDescription'], 'attr') ?> due <?= esc($due['PayableDueDate'], 'attr') ?>"
                               value="<?= number_format((float) $due['PayableOutstanding'], 2) ?>" readonly>
                    </td>
                </tr>
            <?php } ?>
        <?php } ?>
    </tbody>
</table>
<div class="lb-due-future-bar d-flex flex-wrap align-items-center gap-2 mt-2">
    <button type="button" class="btn btn-sm btn-outline-secondary due-future-toggle d-none">
        <span class="due-future-add">+ Add future dues (<span class="due-future-count">0</span>)</span>
        <span class="due-future-hide d-none">Hide future dues</span>
    </button>
    <small class="text-muted">Click a due to select it, or an item to select all its shown months.
        <span class="due-full-note">Type in a ticked row's amount to pay more or less than is due.</span>
        Later months are in the <a href="<?= base_url('/plan/' . date('Y')) ?>">Monthly Plan</a>.</small>
</div>
</div>
