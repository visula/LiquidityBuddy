<?= $this->extend("layouts/default") ?>
<?= $this->section("title") ?> <?= $StoredText['ScreenTitle'] ?> <?= $this->endSection() ?>
<?= $this->section("header") ?> <?= $StoredText['Header'] ?> <?= $this->endSection() ?>
<?= $this->section("scripts") ?>
    <script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/paymentplans/plans.js') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section("content") ?>
<?php
    $installmentBadge = ['P' => ['Due', 'bg-secondary'], 'T' => ['Part paid', 'bg-warning text-dark'], 'S' => ['Settled', 'bg-success'], 'C' => ['Cancelled', 'bg-dark']];
    $unpaid = array_filter($installments, static function ($row) { return in_array($row['PayableStatus'], ['P', 'T'], true); });
    $unpaidTotal = 0;
    foreach ($unpaid as $row) { $unpaidTotal += $row['PayableDueAmount'] - $row['PayablePaidAmount']; }
    $canManage = in_array($plan['PaymentPlanLink'], ['purchase', 'expense', 'income'], true) && $plan['PaymentPlanStatus'] === 'A' && $unpaid !== [];
?>
    <div class="container" id="plan-detail" data-plan-id="<?= esc($plan['PaymentPlanSessionID'], 'attr') ?>">
        <p><a href="<?= base_url('payment-plans') ?>">&larr; All payment plans</a></p>

        <div class="lb-card">
            <h2 class="lb-section-title"><?= esc($plan['PaymentPlanDescription'] ?: $plan['LinkLabel']) ?></h2>
            <div class="row">
                <div class="col-md-3 col-6 mb-2"><div class="text-muted small">Type</div><?= esc($plan['LinkLabel']) ?></div>
                <div class="col-md-3 col-6 mb-2"><div class="text-muted small">Status</div>
                    <?= $plan['PaymentPlanStatus'] === 'A' ? 'Active' : ($plan['PaymentPlanStatus'] === 'S' ? 'Settled' : 'Cancelled') ?>
                </div>
                <div class="col-md-3 col-6 mb-2"><div class="text-muted small">Paid</div>Rs. <?= number_format($plan['TotalPaid'], 2) ?></div>
                <div class="col-md-3 col-6 mb-2"><div class="text-muted small">Outstanding</div>Rs. <?= number_format($plan['Outstanding'], 2) ?></div>
            </div>
            <?php if ($plan['Source']['url']) { ?>
                <p class="small mb-0">Source: <a href="<?= esc($plan['Source']['url'], 'attr') ?>"><?= esc($plan['Source']['label']) ?></a></p>
            <?php } ?>
        </div>

        <div class="lb-card">
            <h2 class="lb-section-title">Installments</h2>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr><th>#</th><th>Due date</th><th class="text-end">Due</th><th class="text-end">Paid</th><th>Status</th><th>Paid from</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($installments as $no => $row) { $badge = $installmentBadge[$row['PayableStatus']] ?? ['Unknown', 'bg-secondary']; ?>
                            <tr class="<?= $row['PayableStatus'] === 'C' ? 'text-muted' : '' ?>">
                                <td><?= $no + 1 ?></td>
                                <td class="text-nowrap"><?= esc($row['PayableDueDate']) ?></td>
                                <td class="text-end"><?= number_format($row['PayableDueAmount'], 2) ?></td>
                                <td class="text-end"><?= number_format($row['PayablePaidAmount'], 2) ?></td>
                                <td><span class="badge <?= $badge[1] ?>"><?= $badge[0] ?></span></td>
                                <td>
                                    <?php foreach ($row['Payments'] as $payment) { ?>
                                        <small class="d-block"><?= esc($payment['PaymentDate']) ?> &middot; <?= esc($payment['AccountName']) ?> &middot; <?= number_format($payment['settledportion'], 2) ?></small>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mb-0">Paid installments and the payments that settled them are never changed by cancel or reschedule.</p>
        </div>

        <?php if ($canManage) { ?>
            <div class="lb-card">
                <h2 class="lb-section-title">Change the unpaid part</h2>
                <p class="small">
                    <?= count($unpaid) ?> unpaid installment(s), Rs. <?= number_format($unpaidTotal, 2) ?> still owed.
                </p>

                <h3 class="h6">Reschedule the remaining amount</h3>
                <form id="reschedule-form" class="row g-2 align-items-end mb-3">
                    <div class="col-md-3 col-6">
                        <label class="form-label small" for="reschedule-period">Installments</label>
                        <input type="number" min="1" class="form-control" id="reschedule-period" name="period" value="<?= max(1, count($unpaid)) ?>">
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label small" for="reschedule-type">Every</label>
                        <select class="form-select" id="reschedule-type" name="schedule_type">
                            <option value="M">month</option>
                            <option value="W">week</option>
                            <option value="D">day</option>
                            <option value="A">year</option>
                        </select>
                    </div>
                    <div class="col-md-4 col-8">
                        <label class="form-label small" for="reschedule-start">First due on or after</label>
                        <input type="date" class="form-control" id="reschedule-start" name="start_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-2 col-4">
                        <button type="submit" class="btn btn-primary w-100">Reschedule</button>
                    </div>
                </form>

                <h3 class="h6">Cancel the unpaid part</h3>
                <p class="small text-muted">Unpaid installments are cancelled. A part-paid installment keeps what was paid.</p>
                <button type="button" class="btn btn-outline-danger" id="cancel-plan-btn">Cancel unpaid installments</button>
                <p class="error-message small text-danger mt-2" role="alert"></p>
            </div>
        <?php } ?>
    </div>
<?= $this->endSection() ?>
