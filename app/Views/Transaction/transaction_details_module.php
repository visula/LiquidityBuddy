<?php
    // Two modes: server paging (rows are one page; links reload with ?page=N) or the older
    // in-browser paging (every row is rendered and pages are shown/hidden by pagination.js).
    $serverPaging = $server_paging ?? null;
    $openingBalances = $opening_balances ?? [];
?>
<?php if (! $serverPaging) { ?>
<script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/common_modules/pagination.js') ?>"></script>
<?php } ?>
<h2 class="lb-section-title">Transactions</h2>
<?php if ($serverPaging && $serverPaging['total'] > 0) {
    $first = ($serverPaging['page'] - 1) * $serverPaging['per_page'] + 1;
    $last = min($serverPaging['total'], $first + count($transactions) - 1);
?>
    <p class="text-muted small mb-2">Showing <?= number_format($first) ?>–<?= number_format($last) ?> of <?= number_format($serverPaging['total']) ?> transactions</p>
<?php } ?>
<div class="table-responsive">
<table class="table table-striped mb-3" id="transaction-table">
    <thead>
    <tr>
        <th>Description</th>
        <th class="text-center">Date</th>
        <th class="text-end">Income</th>
        <th class="text-end">Expense</th>
        <th class="text-end">Balance</th>
        <?php if(isset($paymentMethodMap)){ ?>
        <th class="text-center">Method</th>
        <?php } ?>
        <?php if(isset($sourceLabels)){ ?>
        <th>Source</th>
        <?php } ?>
        <?php if($allow_all_accounts){  ?>
        <th>Account</th>
        <?php } ?>
    </tr>
    </thead>
    <tbody>
        <?php
            $runningBalance = [];
            $currentBalance = 0;
            
            foreach($transactions as $key => $transaction){
                $currentPage = ceil(($key + 1) / $page_limit);

                $currentBalance = 0;
                if(!isset($runningBalance[$transaction['AccountSessionID']])){
                    // Server paging: the balance before this page; otherwise the account's current balance
                    $runningBalance[$transaction['AccountSessionID']] = $openingBalances[$transaction['AccountSessionID']] ?? $transaction['AccountCurrentBalance'];
                }
                $currentBalance = $runningBalance[$transaction['AccountSessionID']];
                $hidden = ! $serverPaging && ($key + 1) > $page_limit;
            ?>
                <tr class="t-row-transaction-action <?= $hidden ? 'd-none' : '' ?>" data-page-no="transaction-page-no-<?= $currentPage?>" account="<?= esc($transaction['AccountSessionID'], 'attr') ?>">
                    <td><?= esc($transaction['TransactionDescription']) ?></td>
                    <td class="text-center"><?= $transaction['TransactionDate'] ?></td>
                    <?php if($transaction['TransactionPayableType'] == 'income') { ?>
                        <td class="text-end mx-3"><?= number_format($transaction['TransactionAmount'],2) ?></td>
                        <td class="text-end mx-3"><?= number_format(0,2) ?></td>
                    <?php }elseif($transaction['TransactionPayableType'] == 'expense'){ ?>
                        <td class="text-end mx-3"><?= number_format(0,2) ?></td>
                        <td class="text-end mx-3"><?= number_format($transaction['TransactionAmount'],2) ?></td>
                    <?php } ?>
                    <td class="text-end mx-3"><?= number_format($currentBalance,2) ?></td>
                    <?php if(isset($paymentMethodMap)){ ?>
                        <td class="text-center"><small><?= esc($paymentMethodMap[$transaction['PaymentMethodSessionID'] ?? ''] ?? '-') ?></small></td>
                    <?php } ?>
                    <?php if(isset($sourceLabels)){ ?>
                        <td><small><?= esc($sourceLabels[$transaction['TransactionSessionID'] ?? ''] ?? '-') ?></small></td>
                    <?php } ?>
                    <?php if($allow_all_accounts){  ?>
                        <td><?= esc($transaction['AccountName']) ?></td>
                    <?php } ?>
                </tr>
        <?php 
                $currentBalance = ($transaction['TransactionPayableType'] == 'expense') ? ($currentBalance + $transaction['TransactionAmount']) : ($currentBalance - $transaction['TransactionAmount']);
                $runningBalance[$transaction['AccountSessionID']] = $currentBalance;
            } 
            ?>
    </tbody>
</table>
</div>
<?php if ($serverPaging) {
    $page = $serverPaging['page'];
    $pages = $serverPaging['page_count'];
    $link = static function ($n) use ($serverPaging) { return esc($serverPaging['url'] . '?page=' . $n, 'attr'); };
    // First, last, and two either side of the current page; gaps shown as an ellipsis
    $shown = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages], static function ($n) use ($pages) { return $n >= 1 && $n <= $pages; }));
    sort($shown);
?>
    <?php if ($transactions === []) { ?>
        <p class="text-muted mb-0">No transactions yet.</p>
    <?php } ?>
    <?php if ($pages > 1) { ?>
    <nav class="d-flex justify-content-center" aria-label="Transaction pages">
        <ul class="pagination flex-wrap">
            <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="<?= $page > 1 ? $link($page - 1) : '#' ?>"<?= $page <= 1 ? ' tabindex="-1" aria-disabled="true"' : '' ?>>Previous</a></li>
            <?php $prev = 0; foreach ($shown as $n) { ?>
                <?php if ($n > $prev + 1) { ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php } ?>
                <li class="page-item<?= $n === $page ? ' active' : '' ?>"><a class="page-link" href="<?= $link($n) ?>"<?= $n === $page ? ' aria-current="page"' : '' ?>><?= $n ?></a></li>
            <?php $prev = $n; } ?>
            <li class="page-item<?= $page >= $pages ? ' disabled' : '' ?>"><a class="page-link" href="<?= $page < $pages ? $link($page + 1) : '#' ?>"<?= $page >= $pages ? ' tabindex="-1" aria-disabled="true"' : '' ?>>Next</a></li>
        </ul>
    </nav>
    <?php } ?>
<?php } elseif($page_count > 1){ ?>
    <div class="d-flex justify-content-center">
        <ul class="pagination transaction" pagination-type="transaction">
            <li class="page-item disabled" disabled=true><a class="page-link previous-page">Previous</a></li>
                <?php for ($page=1; $page < ($page_count + 1); $page++) {  ?>
                    <li class="page-item <?php if($page == 1){echo 'active first';}elseif($page == ($page_count)){echo 'last';}?>"><a class="page-link page-list" id="transaction-page-no-<?= $page ?>"><?= $page ?></a></li>
                <?php } ?>
            <li class="page-item"><a class="page-link next-page">Next</a></li>
        </ul>
    </div>
<?php } ?>
