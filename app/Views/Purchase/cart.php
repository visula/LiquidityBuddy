<?= $this->extend("layouts/default") ?>
<?= $this->section("title") ?> <?= $StoredText['ScreenTitle'] ?> <?= $this->endSection() ?>
<?= $this->section("header") ?> <?= $StoredText['Header'] ?> <?= $this->endSection() ?>
<?= $this->section("scripts") ?>
    <script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/shared/schedule.js') ?>"></script>
    <script type="text/javascript" charset="utf8" src="<?= base_url('assets/js/purchase/cart.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/purchase/cart.js') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section("styles") ?>
    <style>
        .cart-saved-list { max-height: 22rem; overflow-y: auto; }
        .cart-saved-list .list-group-item { display: flex; align-items: center; gap: .5rem; }
        .cart-saved-list .cart-saved-name { flex: 1 1 auto; min-width: 0; }
        .cart-table input.form-control, .cart-table select.form-select { min-width: 5.5rem; }
        .cart-table .cart-name-cell { min-width: 9rem; }
        .cart-summary td { padding: .25rem .5rem; }
        .cart-summary .cart-final td { font-weight: 700; font-size: 1.15rem; border-top: 2px solid currentColor; }
    </style>
<?= $this->endSection() ?>
<?= $this->section("content") ?>
<?php
    $cartData = [
        'key'       => $cartKey,
        'ready'     => $cartReady,
        'items'     => $shopItems,
        'units'     => $unitTypes,
        'shops'     => array_map(static fn ($shop) => ['id' => $shop['ShopSessionID'], 'name' => $shop['ShopName']], $shopInfo),
    ];
?>
    <script type="application/json" id="cart-data"><?= json_encode($cartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <div class="container">
        <?php if (! $cartReady) { ?>
            <div class="alert alert-warning">
                Saved items and units need the database update <code>DBBackup/Migrations/2026_12_14_shopping_cart.sql</code>.
                Until it is run, the cart still works, but items are not remembered and units are not stored.
            </div>
        <?php } ?>
        <div class="row">
            <!-- Shop and saved items -->
            <div class="col-lg-5 col-12 mb-3">
                <div class="lb-card">
                    <div class="form-floating mb-3">
                        <select class="form-select" id="cart-shop">
                            <?php foreach ($shopInfo as $shop) { ?>
                                <option value="<?= esc($shop['ShopSessionID'], 'attr') ?>"><?= esc($shop['ShopName']) ?></option>
                            <?php } ?>
                        </select>
                        <label for="cart-shop">Shop</label>
                    </div>

                    <h5 class="mb-2">Saved items</h5>
                    <input type="search" class="form-control mb-2" id="cart-search" placeholder="Search saved items" autocomplete="off">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="cart-all-shops">
                        <label class="form-check-label" for="cart-all-shops">Show items from other shops too</label>
                    </div>
                    <ul class="list-group cart-saved-list mb-1" id="cart-saved-list"></ul>
                    <p class="error-message" id="cart-saved-error">&nbsp;</p>

                    <h5 class="mb-2" id="cart-new-title">New item</h5>
                    <input type="hidden" id="cart-new-id" value="">
                    <div class="row g-2">
                        <div class="col-12">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="cart-new-name" placeholder="Item name" maxlength="50" autocomplete="off">
                                <label for="cart-new-name">Item name</label>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="cart-new-qty" placeholder="Quantity" value="1" inputmode="decimal">
                                <label for="cart-new-qty">Quantity</label>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="form-floating">
                                <select class="form-select" id="cart-new-unit">
                                    <?php foreach ($unitTypes as $code => $unit) { ?>
                                        <option value="<?= esc($code, 'attr') ?>"><?= esc($code) ?> (<?= esc($unit['label']) ?>)</option>
                                    <?php } ?>
                                </select>
                                <label for="cart-new-unit">Unit</label>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="form-floating">
                                <input type="text" class="form-control lb-amount" id="cart-new-price" placeholder="Unit price" inputmode="decimal">
                                <label for="cart-new-price">Unit price</label>
                            </div>
                        </div>
                    </div>
                    <p class="error-message" id="cart-new-error">&nbsp;</p>
                    <button type="button" class="btn btn-primary" id="cart-new-add"><i class="bi bi-cart-plus"></i> Add to cart</button>
                    <?php if ($cartReady) { ?>
                        <button type="button" class="btn btn-outline-secondary" id="cart-new-save" title="Save to this shop's items without buying"><i class="bi bi-bookmark-plus"></i> <span>Save item</span></button>
                        <button type="button" class="btn btn-link d-none" id="cart-new-cancel">Cancel edit</button>
                    <?php } ?>
                </div>
            </div>

            <!-- Cart and checkout -->
            <div class="col-lg-7 col-12 mb-3">
                <div class="lb-card">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">Cart <span class="badge bg-secondary" id="cart-count">0</span></h5>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="cart-clear">Empty cart</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle cart-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Qty</th>
                                    <th>Unit</th>
                                    <th>Unit price</th>
                                    <th>Discount</th>
                                    <th class="text-end">Total</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="cart-lines"></tbody>
                        </table>
                    </div>

                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-sm-5 col-6">
                            <div class="form-floating">
                                <select class="form-select" id="cart-common-type">
                                    <option value="percent">Percentage (%)</option>
                                    <option value="amount">Amount</option>
                                </select>
                                <label for="cart-common-type">Common discount</label>
                            </div>
                        </div>
                        <div class="col-sm-4 col-6">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="cart-common-value" placeholder="0" inputmode="decimal">
                                <label for="cart-common-value" id="cart-common-label">Discount %</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <small class="text-muted">Applies to the whole bill. It is shared across the items in proportion to their price, so you don't need to know each item's discount.</small>
                        </div>
                    </div>

                    <table class="table table-borderless cart-summary mb-3 ms-auto" style="max-width: 22rem">
                        <tr><td>Subtotal</td><td class="text-end" id="cart-subtotal">0.00</td></tr>
                        <tr><td>Item discounts</td><td class="text-end" id="cart-item-discounts">0.00</td></tr>
                        <tr><td>Common discount</td><td class="text-end" id="cart-common-discount">0.00</td></tr>
                        <tr class="cart-final"><td>Final amount</td><td class="text-end" id="cart-total">0.00</td></tr>
                    </table>
                    <p class="error-message" id="cart-lines-error">&nbsp;</p>

                    <h5 class="mb-2">Checkout</h5>
                    <div class="transaction-type-list" id="cart-checkout">
                        <div class="row">
                            <div class="col-12 mb-3">
                                <div class="form-floating">
                                    <input type="text" class="form-control" id="cart-description" placeholder="Description" maxlength="50">
                                    <label for="cart-description">Description (optional, e.g. Weekly groceries)</label>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="form-floating">
                                    <select class="form-select current-account-list" id="current-account-list">
                                        <?php foreach ($accountInfo['accounts'] as $account) { ?>
                                            <option value="<?= esc($account['AccountSessionID'], 'attr') ?>"><?= esc($account['AccountName']) ?> (<?= number_format((float) $account['AccountCurrentBalance'], 2) ?>)</option>
                                        <?php } ?>
                                    </select>
                                    <label for="current-account-list">Pay from account</label>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="form-floating">
                                    <select class="form-select" id="cart-budget">
                                        <?php foreach ($budgetInfo as $budget) { ?>
                                            <option value="<?= esc($budget['BudgetSessionID'], 'attr') ?>" <?= strcasecmp($budget['BudgetName'], 'Default') === 0 ? 'selected' : '' ?>><?= esc($budget['BudgetName']) ?></option>
                                        <?php } ?>
                                    </select>
                                    <label for="cart-budget">Budget</label>
                                </div>
                            </div>
                            <?= view('Transaction/payment_method_select', ['paymentMethodInfo' => $paymentMethodInfo, 'label' => 'Pay with', 'showReference' => true]) ?>
                            <div class="col-6 mb-3">
                                <div class="form-floating">
                                    <input type="date" class="form-control" id="cart-date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
                                    <label for="cart-date">Date</label>
                                </div>
                            </div>
                            <div class="col-12 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="cart-schedule">
                                    <label class="form-check-label" for="cart-schedule">Pay in installments</label>
                                </div>
                            </div>
                        </div>
                        <div class="row d-none" id="cart-schedule-fields">
                            <div class="col-4 mb-3">
                                <div class="form-floating">
                                    <select class="form-select" id="cart-schedule-type">
                                        <?php foreach ($paymentPlan as $key => $label) { if ($key === 'I' || $key === 'C') { continue; } ?>
                                            <option value="<?= esc($key, 'attr') ?>" <?= $key === 'M' ? 'selected' : '' ?>><?= esc($label) ?></option>
                                        <?php } ?>
                                    </select>
                                    <label for="cart-schedule-type">Every</label>
                                </div>
                            </div>
                            <div class="col-4 mb-3">
                                <div class="form-floating">
                                    <input type="number" class="form-control" id="cart-schedule-period" value="3" min="1">
                                    <label for="cart-schedule-period">Installments</label>
                                </div>
                            </div>
                            <div class="col-4 mb-3">
                                <div class="form-floating">
                                    <input type="date" class="form-control" id="cart-schedule-start" value="<?= date('Y-m-d') ?>">
                                    <label for="cart-schedule-start">First due</label>
                                </div>
                            </div>
                            <div class="col-12 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="cart-schedule-initial">
                                    <label class="form-check-label" for="cart-schedule-initial">Pay the first installment now</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="error-message" id="cart-error">&nbsp;</p>
                    <button type="button" class="btn btn-primary btn-lg" id="cart-checkout-btn"><i class="bi bi-bag-check"></i> Purchase <span id="cart-checkout-total">0.00</span></button>
                </div>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>
