$(document).ready(function(){

    $('#income input[name="income-type"]').on('click',function(){
        var selection = $(this).val();
        if(selection == 'one-time'){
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

        var $income = $('#income');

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