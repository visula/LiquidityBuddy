$(document).ready(function(){
    var $dued = $('#dued');
    // Item-wise table: each due has its own checkbox and amount (due_items.js)
    var items = LB.DueItems($dued.find('#dued-table'), refresh);

    function mode() {
        return $dued.find('input[name="dued-mode"]:checked').val();
    }

    function refresh() {
        var current = mode();
        $dued.find('#dued-pay-total').val(LB.money(items.total()));
        $dued.find('#dued-actual-help').toggleClass('d-none', current !== 'actual');
        $dued.find('#dued-partial-help').toggleClass('d-none', current !== 'partial');
        $dued.find('#dued-amount-label').text(current === 'actual' ? 'Total actually paid' : 'Total to pay');
    }

    // Payables vs receivables: only one kind can be settled at a time
    $dued.find('input[name="dued-direction"]').on('change', function () {
        var direction = $(this).val();
        items.setDirection(direction);
        $dued.find('#dued-account-label').text({ IN: 'Receive into account:', TRANSFER: 'Transfer from account:' }[direction] || 'Pay from account:');
        $dued.find('#dued-payment-btn').text({ IN: 'Collect Selected', TRANSFER: 'Transfer Selected' }[direction] || 'Settle Selected');
    });

    $dued.find('input[name="dued-mode"]').on('change', function () {
        items.setMode(mode());
    });

    // An amount typed while in "Pay in full" switches to "Paid a different amount" (the table already did; show it)
    $dued.find('#dued-table').on('lb:due-mode', function (event, newMode) {
        $dued.find('input[name="dued-mode"][value="' + newMode + '"]').prop('checked', true);
        refresh();
    });

    // Plan dues know their account, method and budget: preselect them when every
    // selected due agrees (the user can still change them)
    function applyItemDefaults() {
        var $rows = $($.map(items.selected(), function (item) { return item.$row.get(0); }));
        var same = function (attr) {
            var values = $.unique($rows.map(function () { return $(this).attr(attr) || ''; }).get());
            return (values.length === 1 && values[0]) ? values[0] : null;
        };

        var account = same('data-account');
        if (account && $dued.find('#current-account-list option[value="' + account + '"]').length) {
            $dued.find('#current-account-list').val(account).trigger('change');
            var method = same('data-method');
            if (method && $dued.find('.payment-method-list option[value="' + method + '"]').length) {
                $dued.find('.payment-method-list').val(method).trigger('change');
            }
        }

        var budget = same('data-budget');
        if (budget && $dued.find('#budget-list option[value="' + budget + '"]').length) {
            $dued.find('#budget-list').val(budget);
        }
    }

    $dued.on('change', '.payment-check, .due-group-check, .due-select-all', applyItemDefaults);

    $dued.find('#dued-payment-btn').on('click', function () {
        var problem = items.problem();
        if (problem) {
            LB.showError(problem);
            return;
        }

        var current = mode();

        // One payment per due, all saved together (or none)
        LB.post('js-request/payment/settle-items', {
            items: items.payload(),
            mode: current,
            account_id: $dued.find('#current-account-list').val(),
            payment_method: LB.paymentMethodOf($dued),
            budget_id: $dued.find('#budget-list').val(),
            description: $dued.find('#description').val(),
            reference: $dued.find('#reference').val()
        }, function (response) {
            LB.flash(response.response);
            window.location.reload();
        }, null, $(this));
    });

    items.setMode(mode());
});
