$(document).ready(function () {
    var $plan = $('#plan-detail');

    if (!$plan.length) {
        return;
    }

    var planID = $plan.data('plan-id');
    var $error = $('#plan-detail .error-message');

    // Cancel: paid installments stay; only the unpaid remainder is cancelled
    $('#cancel-plan-btn').on('click', function () {
        if (!window.confirm('Cancel the unpaid installments of this plan? Paid installments and their payments stay as they are.')) {
            return;
        }

        LB.post('js-request/payment-plans/cancel', { plan_id: planID }, function () {
            window.location.reload();
        }, '#plan-detail .error-message', $(this));
    });

    // Reschedule: re-split the remaining amount; nothing is paid by this
    $('#reschedule-form').on('submit', function (event) {
        event.preventDefault();
        $error.html('&nbsp;');

        var data = {
            plan_id: planID,
            period: $('#reschedule-period').val(),
            schedule_type: $('#reschedule-type').val(),
            start_date: $('#reschedule-start').val()
        };

        if (!window.confirm('Re-split the unpaid amount into ' + data.period + ' installment(s)? Paid installments stay as they are.')) {
            return;
        }

        LB.post('js-request/payment-plans/reschedule', data, function () {
            window.location.reload();
        }, '#plan-detail .error-message', $(this).find('button[type="submit"]'));
    });
});
