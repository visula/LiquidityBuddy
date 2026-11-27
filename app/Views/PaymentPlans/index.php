<?= $this->extend("layouts/default") ?>
<?= $this->section("title") ?> <?= $StoredText['ScreenTitle'] ?> <?= $this->endSection() ?>
<?= $this->section("header") ?> <?= $StoredText['Header'] ?> <?= $this->endSection() ?>
<?= $this->section("scripts") ?>
    <script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/paymentplans/plans.js') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section("content") ?>
<?php
    $statusBadge = ['A' => ['Active', 'bg-info text-dark'], 'S' => ['Settled', 'bg-success'], 'C' => ['Cancelled', 'bg-secondary']];
    $totalOutstanding = 0;
    foreach ($plans as $plan) { if ($plan['PaymentPlanStatus'] === 'A') { $totalOutstanding += $plan['Outstanding']; } }
?>
    <div class="container">
        <?php if (session()->getFlashdata('status')) { ?>
            <div class="alert alert-info"><?= esc(session()->getFlashdata('status')) ?></div>
        <?php } ?>

        <div class="row mb-3">
            <div class="col-md-4 col-12 mb-2">
                <div class="card"><div class="card-body">
                    <div class="text-muted small">Plans</div>
                    <div class="head-type-4"><?= count($plans) ?></div>
                </div></div>
            </div>
            <div class="col-md-4 col-12 mb-2">
                <div class="card"><div class="card-body">
                    <div class="text-muted small">Outstanding on active plans</div>
                    <div class="head-type-4 text-danger">Rs. <?= number_format($totalOutstanding, 2) ?></div>
                </div></div>
            </div>
            <div class="col-md-4 col-12 mb-2">
                <form method="get" action="<?= base_url('payment-plans') ?>" class="row g-2">
                    <div class="col-6">
                        <select class="form-select" name="type" onchange="this.form.submit()">
                            <option value="">All types</option>
                            <?php foreach (['purchase' => 'Purchases', 'expense' => 'Expenses / travel / charity', 'income' => 'Income', 'monthly' => 'Monthly plan'] as $value => $label) { ?>
                                <option value="<?= $value ?>" <?= $filters['type'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <select class="form-select" name="status" onchange="this.form.submit()">
                            <option value="">Any status</option>
                            <?php foreach (['active' => 'Active', 'settled' => 'Settled', 'cancelled' => 'Cancelled'] as $value => $label) { ?>
                                <option value="<?= $value ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php } ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <div class="lb-card">
            <h2 class="lb-section-title">All payment plans</h2>
            <div class="table-responsive">
                <table class="table table-sm table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Plan</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th class="text-center">Installments</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Outstanding</th>
                            <th>Next due</th>
                            <th>Source</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($plans === []) { ?>
                            <tr><td colspan="8" class="text-center text-muted">No payment plans yet. Pay something in installments to create one.</td></tr>
                        <?php } ?>
                        <?php foreach ($plans as $plan) { $badge = $statusBadge[$plan['PaymentPlanStatus']] ?? ['Unknown', 'bg-secondary']; ?>
                            <tr>
                                <td>
                                    <a href="<?= base_url('payment-plans/' . $plan['PaymentPlanSessionID']) ?>"><?= esc($plan['PaymentPlanDescription'] ?: $plan['LinkLabel']) ?></a>
                                    <?php if ($plan['Overdue']) { ?><span class="badge bg-danger ms-1">Overdue</span><?php } ?>
                                </td>
                                <td><small><?= esc($plan['LinkLabel']) ?></small></td>
                                <td><span class="badge <?= $badge[1] ?>"><?= $badge[0] ?></span></td>
                                <td class="text-center"><?= (int) $plan['SettledInstallments'] ?> / <?= (int) $plan['Installments'] ?></td>
                                <td class="text-end">Rs. <?= number_format($plan['TotalPaid'], 2) ?></td>
                                <td class="text-end">Rs. <?= number_format($plan['Outstanding'], 2) ?></td>
                                <td class="text-nowrap"><?= $plan['NextDueDate'] ? esc($plan['NextDueDate']) : '–' ?></td>
                                <td>
                                    <?php if ($plan['Source']['url']) { ?>
                                        <a href="<?= esc($plan['Source']['url'], 'attr') ?>"><small><?= esc($plan['Source']['label']) ?></small></a>
                                    <?php } else { ?>
                                        <small class="text-muted"><?= esc($plan['Source']['label']) ?></small>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>
