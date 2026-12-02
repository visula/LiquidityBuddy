$(document).ready(function(){

    var $income = $('#income');

    // ---- Planned income: receive open planned receivables item by item (monthly plan, recurring ...) ----
    // Each row has its own amount; a different amount than planned changes that month's plan (settle "actual").
    var planned = LB.DueItems($income.find('#planned-income-table'), function () {
        $income.find('#planned-total').val(LB.money(planned.total()));
    });
    planned.setMode('actual');

    /** Preselect account, method and budget when every ticked income agrees (its own account only; never a shared one). */
    function applyPlanned() {
        var $rows = $($.map(planned.selected(), function (item) { return item.$row.get(0); }));
        var same = function (attr) {
            var values = $.unique($rows.map(function () { return $(this).attr(attr) || ''; }).get());
            return (values.length === 1 && values[0]) ? values[0] : null;
        };

        var account = same('data-account');
        if (account && $income.find('#current-account-list option[value="' + account + '"]').length) {
            $income.find('#current-account-list').val(account).trigger('change');
            var method = same('data-method');
            if (method && $income.find('.payment-method-list option[value="' + method + '"]').length) {
                $income.find('.payment-method-list').val(method).trigger('change');
            }
        }

        var budget = same('data-budget');
        if (budget && $income.find('#budget-list option[value="' + budget + '"]').length) {
            $income.find('#budget-list').val(budget);
        }
    }

    function setPlannedMode(on) {
        $income.find('#planned-income-section').toggleClass('d-none', !on);
        $income.find('#description-input').toggleClass('d-none', on);
        $income.find('#income-amount-input').toggleClass('d-none', on);
        $income.find('#planned-total-input').toggleClass('d-none', !on);
        $income.find('#payment-btn').text(on ? 'Receive' : 'Make Payment');
    }

    $income.find('#planned-income-table').on('change', '.payment-check, .due-group-check, .due-select-all', applyPlanned);

    $('#income input[name="income-type"]').on('click',function(){
        var selection = $(this).val();
        setPlannedMode(selection === 'planned');
        if(selection == 'planned'){
            $('#income #initate-date').addClass('d-none');
            $('#income #until-period').addClass('d-none');
            $('#income #until-date').addClass('d-none');
            $('#income #first-payment-section').addClass('d-none');
        }else if(selection == 'one-time'){
            $('#income #initate-date').addClass('d-none');
            $('#income #until-period').addClass('d-none');
            $('#income #until-date').addClass('d-none');
            $('#income #first-payment-section').addClass('d-none');
        }else if(selection == 'monthly'){
            $('#income #initate-date').removeClass('d-none');
            $('#income #until-period').addClass('d-none');
            $('#income #until-date').addClass('d-none');
            $('#income #first-payment-section').removeClass('d-none');
        }else{
            $('#income #initate-date').removeClass('d-none');
            $('#income #until-period').removeClass('d-none');
            $('#income #until-date').removeClass('d-none');
            $('#income #first-payment-section').removeClass('d-none');
        }
    });

    $('#income input[name="first-payment"]').on('click',function(){
        if($(this).is(':checked')){
            var today = new Date().toISOString().slice(0, 10);
            $('#start-date').val(today);
            $('#start-date').addClass('disabled').attr('disabled',true);
            // $('#first-payment-section').removeClass('d-none');
        }else{
            $('#start-date').removeClass('disabled').attr('disabled',false);
            // $('#first-payment-section').addClass('d-none');
        }
    })

    $('#income #payment-btn').on('click',function(){
        // Planned income: each ticked item is received on its own, through the ledger like a receivable in the Dued tab.
        // An amount equal to the plan settles it as planned; a different one changes that month's plan to match.
        if ($('#income input[name="income-type"]:checked').val() === 'planned') {
            var problem = planned.problem();
            if (problem) {
                LB.showError(problem === 'Please select at least one due.' ? 'Tick the planned income you received.' : problem);
                return;
            }

            LB.post('js-request/payment/settle-items', {
                items: planned.payload(),
                mode: 'actual',
                account_id: $income.find('#current-account-list').val(),
                payment_method: LB.paymentMethodOf($income),
                budget_id: $income.find('#budget-list').val(),
                reference: $income.find('#reference').val()
            }, function (response) {
                LB.flash(response.response);
                window.location.reload();
            }, null, $(this));
            return;
        }

        var amount = $('#income #amount').val();
        var description = $('#income #description').val();
        if(amount == '' || LB.amountValue(amount) <= 0){
            LB.showError('Please enter amount');
            return;
        }

        if(description == ''){
            LB.showError('Please enter description');
            return;
        }

        var type = $('#income input[name="income-type"]:checked').val();
        var schedule = '';

        if(type == 'till'){
            schedule = LB.Schedule.read({
                type: '#until-plan-type',
                period: '#until-payment-period',
                startdate: '#income #start-date',
                initial: '#income #first-payment'
            });
        }else if(type == 'monthly'){
            var today = new Date().toISOString().slice(0, 10);
            schedule = {
                type: 'C',
                period: 0,
                startdate: $('#income #start-date').val() || today,
                initial_payment: $('#income #first-payment').is(':checked')
            };
        }

        // $income is the tab, defined at the top (a second "var $income" here would shadow it for the whole handler)
        LB.post('js-request/payment/income', {
            amount: amount,
            description: description,
            account_id: $income.find('#current-account-list').val(),
            payment_method: LB.paymentMethodOf($income),
            reference: $income.find('#reference').val(),
            budget_id: $income.find('#budget-list').val(),
            schedule: schedule,
            type: type
        }, function () {
            window.location.reload();
        }, null, $(this));
    });
});