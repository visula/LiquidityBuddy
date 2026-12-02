<?php
/**
 * Monthly transaction summary, read from `transactionmonthlysummary` (not from the ledger).
 * $monthlySummary: rows of month, label, count, income, expense, net (newest first).
 * $title: optional heading.
 */
?>
<h2 class="lb-section-title"><?= esc($title ?? 'Monthly summary') ?></h2>
<?php if (empty($monthlySummary)) { ?>
    <p class="text-muted small mb-0">No monthly figures yet. They appear once the transaction summary migration is applied.</p>
<?php } else { ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>Month</th>
                    <th class="text-end">Transactions</th>
                    <th class="text-end">Income</th>
                    <th class="text-end">Expense</th>
                    <th class="text-end">Net</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($monthlySummary as $month) { ?>
                    <tr>
                        <td class="text-nowrap"><?= esc($month['label']) ?></td>
                        <td class="text-end"><?= number_format($month['count']) ?></td>
                        <td class="text-end"><?= number_format($month['income'], 2) ?></td>
                        <td class="text-end"><?= number_format($month['expense'], 2) ?></td>
                        <td class="text-end <?= $month['net'] < 0 ? 'text-danger' : 'text-success' ?>"><?= $month['net'] < 0 ? '&minus;' : '+' ?><?= number_format(abs($month['net']), 2) ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
<?php } ?>
