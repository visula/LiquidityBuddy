if (!window.__process_initialized__) {
    window.__process_initialized__ = true;
    $(document).ready(function () {
        // Every form has its own account selects (same ids in each tab), so bind by
        // class and scope to the form the select lives in.
        $(document).on('change', '.current-account-list, .to-account-list', function () {
            var $container = $(this).closest('.transaction-type-list');
            var isFrom = $(this).hasClass('current-account-list');
            var otherList = isFrom ? '.to-account-list' : '.current-account-list';
            var balanceField = isFrom ? '#current-running-balance' : '#to-running-balance';

            $container.find(balanceField).val($(this).find('option:selected').data('running-balance'));
            $container.find(otherList + ' option').removeClass('d-none');
            $container.find(otherList + ' option[value="' + $(this).val() + '"]').addClass('d-none');

            if (isFrom) {
                LB.syncPaymentMethods($container);
            }
        });

        $('.select-transction-type').on('click',function () {
            if($(this).hasClass('active')){
               return;
            }
            transid = $(this).data('transaction-type');

            if(transid == 'internal' || transid == 'income' || transid == 'dued'){
                $('#schedule-payment-section').addClass('d-none');
                $('#schedule-payment').addClass('d-none');
            }else{
                $('#schedule-payment-section').removeClass('d-none');
                if($('#schedule-payment-checkbox').is(':checked')){
                    $('#schedule-payment').removeClass('d-none');
                }
            }

            $('.transaction-type-list').each(function() {
                if(!$(this).hasClass('d-none')){
                    $(this).addClass('d-none');
                }
            });

            $('#transaction-type-list .active').removeClass('active');
            $(this).addClass('active');
            $('#'+transid).removeClass('d-none');

            LB.clearError();
        });


        // Typing and formatting of #amount are done once, in default.js (a second handler here used
        // parseFloat on the formatted "1,500.00" and turned it into "1.00").
        $(document).on('focusout', '#amount', function () {
            LB.clearError();
        });

        // The Internal tab (deposit / withdrawal / transfer) is handled by transaction/internal.js

        // Open the tab named in the URL, e.g. /account/list#Internal - on load, and when
        // only the hash changes (a #Internal link followed while already on the page)
        function openTabFromHash() {
            if (!window.location.hash) { return; }
            var wanted = window.location.hash.toLowerCase();
            $('.select-transction-type').filter(function () {
                return String($(this).attr('href')).toLowerCase() === wanted;
            }).first().trigger('click');
        }
        openTabFromHash();
        $(window).on('hashchange', openTabFromHash);
    });
}
