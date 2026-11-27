/**
 * The one way the front end reads a payment schedule. Every form that can pay in
 * instalments (purchase, expense, income) sends the same payload:
 *
 *   schedule: { type: 'I' | 'D' | 'W' | 'M' | 'A' | 'C', period, startdate, initial_payment }
 *
 * type 'C' is an open-ended monthly income (period 0). The form markup stays with each page;
 * only the reading and the payload shape are shared. The server accepts this and the older
 * scheduled_info / collection_plan keys (PurchaseService::canonicalSchedule).
 */
window.LB = window.LB || {};

LB.Schedule = {
    /**
     * fields: selectors for the page's own inputs
     *   enabled     (optional) a checkbox; when unchecked the result is ''
     *   type        the schedule type select or hidden input
     *   period      the number of instalments
     *   startdate   the first due date
     *   initial     (optional) "make the first payment now" checkbox
     * Returns the payload object, or '' when the payment is not scheduled.
     */
    read: function (fields) {
        if (fields.enabled && !$(fields.enabled).is(':checked')) {
            return '';
        }

        var type = $(fields.type).val() || 'I';
        var period = 1;

        if (type === 'C') {
            period = 0;
        } else if (type !== 'I') {
            period = $(fields.period).val();
        }

        return {
            type: type,
            period: period,
            startdate: $(fields.startdate).val() || new Date().toISOString().slice(0, 10),
            initial_payment: fields.initial ? $(fields.initial).is(':checked') : false
        };
    },

    /** The schedule fields of the shared "Schedule this Payment" block (purchase and expense). */
    readBlock: function () {
        return LB.Schedule.read({
            enabled: '#schedule-payment-checkbox',
            type: '#payment-plan-type',
            period: '#scheduled-payment-period',
            startdate: '#payment-plan-start-date',
            initial: '#init-payment'
        });
    }
};
