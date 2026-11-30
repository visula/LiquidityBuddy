<?= $this->extend("layouts/default") ?>
<?= $this->section("title") ?> <?= $StoredText['ScreenTitle'] ?> <?= $this->endSection() ?>
<?= $this->section("header") ?> <?= $StoredText['Header'] ?> <?= $this->endSection() ?>
<?= $this->section("scripts") ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/payment/dashboard.js') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section("content") ?>
<?php
    $totals = $dashboard['totals'];
    $net = $totals['in'] - $totals['out'];

    // Categorical palette in fixed slot order. A known category / method type always gets the same
    // slot, so a colour means the same thing whatever the period; accounts take slots by rank.
    $palette = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
    $otherColor = '#a3a7b3';
    $fixedSlots = [
        'category' => ['Expense', 'Purchase', 'Travel', 'Charity', 'Settlement', 'Fee', 'Income', 'Transfer'],
        'method' => ['Cash', 'Debit Card', 'Credit Card', 'Bank Transfer', 'Online / QR', 'Cheque', 'Mobile Wallet', 'No method'],
    ];

    $charts = [];
    foreach ($dashboard['charts'] as $key => $chart) {
        $sum = array_sum(array_column($chart['slices'], 'Amount'));
        $next = 0;
        foreach ($chart['slices'] as $i => $slice) {
            if ($slice['Label'] === 'Other' || $slice['Label'] === 'No method') {
                $color = $otherColor;
            } elseif (isset($fixedSlots[$key]) && ($slot = array_search($slice['Label'], $fixedSlots[$key], true)) !== false) {
                $color = $palette[$slot];
            } else {
                $color = $palette[$next++ % count($palette)];
            }
            $chart['slices'][$i]['Color'] = $color;
            $chart['slices'][$i]['Share'] = $sum > 0 ? round($slice['Amount'] / $sum * 100, 1) : 0;
        }
        $chart['total'] = $sum;
        $charts[$key] = $chart;
    }

    $chartData = [];
    foreach ($charts as $key => $chart) {
        $chartData[$key] = [
            'labels' => array_column($chart['slices'], 'Label'),
            'values' => array_column($chart['slices'], 'Amount'),
            'colors' => array_column($chart['slices'], 'Color'),
        ];
    }

    $directionBadge = ['IN' => ['In', 'lb-dir-in'], 'OUT' => ['Out', 'lb-dir-out'], 'TRANSFER' => ['Transfer', 'lb-dir-transfer']];
?>
    <div class="container">
        <nav class="lb-period mb-3" aria-label="Period">
            <?php foreach ($dashboard['periods'] as $value => $label) { ?>
                <a class="lb-period-pill<?= $dashboard['period'] === $value ? ' active' : '' ?>" href="<?= base_url('payment/dashboard?period=' . $value) ?>"<?= $dashboard['period'] === $value ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a>
            <?php } ?>
        </nav>

        <div class="row g-3 mb-3">
            <div class="col-lg-3 col-6">
                <div class="lb-card lb-stat mb-0">
                    <div class="lb-stat-label"><i class="bi bi-arrow-up-right" aria-hidden="true"></i> Paid out</div>
                    <div class="lb-stat-value">Rs. <?= number_format($totals['out'], 2) ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="lb-card lb-stat mb-0">
                    <div class="lb-stat-label"><i class="bi bi-arrow-down-left" aria-hidden="true"></i> Received</div>
                    <div class="lb-stat-value">Rs. <?= number_format($totals['in'], 2) ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="lb-card lb-stat mb-0">
                    <div class="lb-stat-label"><i class="bi bi-<?= $net >= 0 ? 'plus' : 'dash' ?>-circle" aria-hidden="true"></i> Net</div>
                    <div class="lb-stat-value <?= $net >= 0 ? 'text-success' : 'text-danger' ?>"><?= $net >= 0 ? '+' : '&minus;' ?>Rs. <?= number_format(abs($net), 2) ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="lb-card lb-stat mb-0">
                    <div class="lb-stat-label"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Dues outstanding</div>
                    <div class="lb-stat-value">Rs. <?= number_format($totals['outstanding'], 2) ?></div>
                    <div class="lb-stat-note">Open dues, as on the Dued tab</div>
                </div>
            </div>
        </div>
        <p class="text-muted small mb-3">
            <?= number_format($totals['count']) ?> payment(s) in this period.
            Transfers between your own accounts (Rs. <?= number_format($totals['transfer'], 2) ?>) are not counted as spending or income.
        </p>

        <div class="row g-3">
            <?php foreach ($charts as $key => $chart) { ?>
                <div class="col-lg-6 col-12">
                    <section class="lb-card lb-pie-card mb-0 h-100" aria-labelledby="pie-title-<?= $key ?>">
                        <h2 class="lb-section-title" id="pie-title-<?= $key ?>"><?= esc($chart['title']) ?></h2>
                        <?php if ($chart['slices'] === []) { ?>
                            <p class="text-muted small mb-0">No payments in this period.</p>
                        <?php } else { ?>
                            <div class="lb-pie-body">
                                <div class="lb-pie-wrap">
                                    <canvas id="pie-<?= $key ?>" data-chart="<?= $key ?>" role="img" aria-label="<?= esc($chart['title'], 'attr') ?> pie chart; figures listed beside it"></canvas>
                                    <div class="lb-pie-center" aria-hidden="true">
                                        <span class="lb-pie-center-label">Total</span>
                                        <span class="lb-pie-center-value"><?= number_format($chart['total'], 0) ?></span>
                                    </div>
                                </div>
                                <ul class="lb-pie-legend">
                                    <?php foreach ($chart['slices'] as $i => $slice) { ?>
                                        <li data-chart="<?= $key ?>" data-index="<?= $i ?>">
                                            <span class="lb-swatch" style="background: <?= esc($slice['Color'], 'attr') ?>" aria-hidden="true"></span>
                                            <span class="lb-legend-name"><?= esc($slice['Label']) ?></span>
                                            <span class="lb-legend-share"><?= number_format($slice['Share'], 1) ?>%</span>
                                            <span class="lb-legend-amount">Rs. <?= number_format($slice['Amount'], 2) ?></span>
                                        </li>
                                    <?php } ?>
                                </ul>
                            </div>
                        <?php } ?>
                    </section>
                </div>
            <?php } ?>
        </div>
        <script type="application/json" id="dashboard-data"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

        <div class="lb-card mt-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="lb-section-title mb-0">Recent payments</h2>
                <a class="small" href="<?= base_url('payment/history') ?>">All payments <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr><th>Date</th><th>Description</th><th>For</th><th>Account</th><th></th><th class="text-end">Amount</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($dashboard['recent'] === []) { ?>
                            <tr><td colspan="6" class="text-center text-muted">No payments yet.</td></tr>
                        <?php } ?>
                        <?php foreach ($dashboard['recent'] as $payment) { $dir = $directionBadge[$payment['PaymentDirection']] ?? [$payment['PaymentDirection'], '']; ?>
                            <tr>
                                <td class="text-nowrap"><?= esc($payment['PaymentDate']) ?></td>
                                <td><?= esc($payment['PaymentDescription'] ?: '-') ?></td>
                                <td><small class="text-muted"><?= esc($payment['PaymentLinkLabel']) ?></small></td>
                                <td><?= esc($payment['AccountName']) ?><?= $payment['ToAccountName'] ? ' &rarr; ' . esc($payment['ToAccountName']) : '' ?></td>
                                <td><span class="badge lb-dir <?= $dir[1] ?>"><?= esc($dir[0]) ?></span></td>
                                <td class="text-end text-nowrap">Rs. <?= number_format((float) $payment['PaymentAmount'], 2) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>
