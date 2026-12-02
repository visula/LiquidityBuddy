<script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/transaction/dued.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/transaction/dued.js') ?>"></script>
<?php
    $outstandingDues = $outstandingDues ?? [];
    // The counts are what is due now (up to the end of this month); later dues are added from the table
    $dueNow = array_values(array_filter($outstandingDues, static function ($due) { return $due['PayableDueDate'] <= date('Y-m-t'); }));
    $payables = array_filter($dueNow, static function ($due) { return $due['Direction'] === 'OUT'; });
    $receivables = array_filter($dueNow, static function ($due) { return $due['Direction'] === 'IN'; });
    $transfers = array_filter($dueNow, static function ($due) { return $due['Direction'] === 'TRANSFER'; });
?>
<div class="mb-3 transaction-type-list d-none" id="dued">
    <div class="form">
        <div class="mb-3 d-flex row">
            <div class="col-12 my-3 d-flex flex-wrap">
                <div class="form-check mr-3">
                    <input type="radio" class="form-check-input" id="dued-direction-out" name="dued-direction" value="OUT" checked>
                    <label class="form-check-label" for="dued-direction-out">Payables (<?= count($payables) ?>)</label>
                </div>
                <div class="form-check mr-3">
                    <input type="radio" class="form-check-input" id="dued-direction-in" name="dued-direction" value="IN">
                    <label class="form-check-label" for="dued-direction-in">Receivables (<?= count($receivables) ?>)</label>
                </div>
                <div class="form-check mr-3">
                    <input type="radio" class="form-check-input" id="dued-direction-transfer" name="dued-direction" value="TRANSFER">
                    <label class="form-check-label" for="dued-direction-transfer">Transfers (<?= count($transfers) ?>)</label>
                </div>
            </div>
            <div class="col-12 mb-3 table-responsive">
                <?= view('Transaction/due_items_table', ['dues' => $outstandingDues, 'tableId' => 'dued-table', 'visibleOnly' => 'OUT']) ?>
            </div>
            <div class="col-12 my-2 d-flex flex-wrap">
                <div class="form-check mr-3">
                    <input type="radio" class="form-check-input" id="dued-mode-full" name="dued-mode" value="full" checked>
                    <label class="form-check-label" for="dued-mode-full">Pay in full</label>
                </div>
                <div class="form-check mr-3">
                    <input type="radio" class="form-check-input" id="dued-mode-partial" name="dued-mode" value="partial">
                    <label class="form-check-label" for="dued-mode-partial">Partial payment</label>
                </div>
                <div class="form-check mr-3">
                    <input type="radio" class="form-check-input" id="dued-mode-actual" name="dued-mode" value="actual">
                    <label class="form-check-label" for="dued-mode-actual">Paid a different amount</label>
                </div>
            </div>
            <div class="col-12 mb-2 d-none" id="dued-actual-help">
                <small class="text-muted">
                    Enter what was actually paid for each selected due, more or less than expected.
                    A monthly plan or recurring due changes to that amount and is settled.
                    An installment plan keeps its total: extra is paid ahead on the next installments, and a shortfall moves to the next one.
                </small>
            </div>
            <div class="col-12 mb-2 d-none" id="dued-partial-help">
                <small class="text-muted">Enter how much to pay on each selected due. Whatever is left stays open.</small>
            </div>
            <div class="col-6 mb-3">
                <div class="form-floating">
                    <input type="text" class="form-control" placeholder="Total to pay" id="dued-pay-total" value="0.00" readonly>
                    <label for="dued-pay-total" id="dued-amount-label">Total to pay</label>
                </div>
            </div>
            <div class="col-6 mb-3" id="description-input">
                <div class="form-floating">
                    <input type="text" class="form-control" placeholder="Description" name="description" id="description" maxlength="100">
                    <label for="description">Description (optional)</label>
                </div>
            </div>
            <div class="col-6 mb-3">
                <div class="form-floating">
                    <select class="form-select current-account-list" name="current-account-list" id="current-account-list">
                        <?php foreach($accountInfo['accounts'] as $key => $account){ ?>
                            <option class="<?= $account['AccountSessionID']?>" value="<?= $account['AccountSessionID']?>" data-running-balance="<?= number_format($account['AccountCurrentBalance'],2)?>"><?= esc($account['AccountName']) ?></option>
                        <?php } ?>
                    </select>
                    <label for="current-account-list" class="form-label" id="dued-account-label">Pay from account:</label>
                </div>
                <input type="text" class="form-control" name="current-running-balance" id="current-running-balance" value="<?= number_format($accountInfo['accounts'][0]['AccountCurrentBalance'],2)?>" readonly>
            </div>
            <div class="col-6 mb-3">
                <div class="form-floating">
                    <select class="form-select budget-list" name="budget-list" id="budget-list">
                        <?php foreach($budgetInfo as $key => $budget){ ?>
                            <option class="<?= $budget['BudgetSessionID']?>" value="<?= $budget['BudgetSessionID']?>"><?= esc($budget['BudgetName']) ?></option>
                        <?php } ?>
                    </select>
                    <label for="budget-list" class="form-label">Budget Handle:</label>
                </div>
            </div>
            <?= view('Transaction/payment_method_select', ['paymentMethodInfo' => $paymentMethodInfo ?? [], 'label' => 'Payment method', 'showReference' => true]) ?>
        </div>
    </div>
    <div class="mb-3 justify-content-center">
        <a id="dued-payment-btn" class="btn btn-primary">Settle Selected</a>
    </div>
</div>
