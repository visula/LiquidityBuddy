$(document).ready(function(){
    // Unit price and discount are money fields: typing and "1,234.50" formatting come from default.js.
    // Units are a plain number (no thousands separators).
    $(document).on('input','.item-units',function() {
        var units = $(this).val().replace(/[^\d.]/g, '');

        // Remove leading zeros
        units = units.replace(/^0+(?!\.|$)/, '');

        // Allow only one decimal point
        if (units.indexOf('.') !== -1) {
            units = units.substring(0, units.indexOf('.') + 1) + units.substring(units.indexOf('.') + 1).replace(/\./g, '');
        }

        $(this).val(units);
    }).on('focusout','.item-units',function() {
        $(this).val(LB.amountValue($(this).val()));
    });

    function round2(value){
        return Math.round((value + Number.EPSILON) * 100) / 100;
    }

    /**
     * Reads every item row and computes its line total exactly like PurchaseService:
     * original = round(units * unit price, 2), final = original - discount.
     * The on-screen total and the submitted item list both come from here, so they always match.
     */
    function readItems(){
        var items = [];

        $('#dataTable tbody tr.item-row').each(function(){
            var $row = $(this);
            var name = $.trim($row.find('.item-name').val());
            // Quantities keep up to 3 decimals, as the server does (PurchaseService::toQuantity)
            var units = LB.amountValue($row.find('.item-units').val());
            units = units > 0 ? Number(Math.round(Number(units + 'e3')) + 'e-3') : units;
            var unitPrice = LB.amountValue($row.find('.item-unit-price').val());
            var discount = LB.amountValue($row.find('.item-discount').val());

            if ($row.find('.discount-per-unit').is(':checked')) {
                discount = discount * units;
            }
            discount = round2(discount);

            var original = round2(units * unitPrice);
            var error = '';

            if (name === '' && (original > 0 || discount > 0)) {
                error = '* Name is required';
            } else if (discount > original) {
                error = '* Discount is larger than the price (' + LB.money(original) + ')';
            }

            var final = error ? 0 : round2(original - discount);

            items.push({
                $row: $row,
                name: name,
                units: units,
                unit_price: unitPrice,
                discount: discount,
                final: final,
                error: error,
                empty: name === '' && original === 0 && discount === 0
            });
        });

        return items;
    }

    function refreshItems(){
        var total = 0;

        readItems().forEach(function(item){
            var $error = $('#error-msg-' + item.$row.data('row'));
            $error.find('.error').text(item.error);
            $error.toggleClass('d-none', item.error === '');

            item.$row.find('.item-line-total').text(LB.money(item.final));
            total += item.final;
        });

        total = round2(total);
        $('#purchase-error').addClass('d-none');
        $('#purchase #amount').val(LB.money(total));
        $('#purchase #partialamount').val(LB.money(total));
    }

    $('#additem').on('change', function(){
        if ($(this).is(':checked')) {
            $('#item-list').removeClass('d-none');
            $('#purchase #amount').prop('disabled', true);
            refreshItems();
        } else {
            $('#item-list').addClass('d-none');
            $('#purchase #amount').prop('disabled', false);
        }
    });

    var rowCount = 0;

    $('#addRowBtn').on('click', function(e) {
        e.preventDefault();
        rowCount++;
        var newRow = `
            <tr class="item-row" id="table-row-${rowCount}" data-row="${rowCount}">
                <td><input type="text" class="form-control item-name" placeholder="Name"></td>
                <td><input type="text" class="form-control item-units" placeholder="Units" value="1"></td>
                <td><input type="text" class="form-control item-unit-price" placeholder="Unit Price" value="0.00"></td>
                <td><input type="checkbox" class="form-check-input discount-per-unit" value="discount-per-unit"></td>
                <td><input type="text" class="form-control item-discount" placeholder="Discount" value="0.00"></td>
                <td class="item-line-total text-end">0.00</td>
                <td><button type="button" data-handle-row="${rowCount}" class="btn btn-danger removeRowBtn">Remove</button></td>
            </tr>
            <tr class="d-none" id="error-msg-${rowCount}">
                <td colspan="7"><span class="error"></span></td>
            </tr>
        `;
        $('#dataTable tbody').append(newRow);
        $(`#table-row-${rowCount} .item-name`).trigger('focus');
    });

    $(document).on('input change', '.item-name, .item-units, .item-unit-price, .item-discount, .discount-per-unit', refreshItems);

    $('#purchase-btn').on('click',function(){
        var item_list = [];

        if ($('#additem').is(':checked')) {
            refreshItems();
            var items = readItems();
            var invalid = items.filter(function(item){ return item.error !== ''; });

            if (invalid.length > 0) {
                $('#common-error').text('* Please fix the item list before purchasing');
                $('#common-error').removeClass('d-none');
                return;
            }

            items.forEach(function(item){
                if (item.empty || item.final === 0 && item.discount === 0) {
                    return;
                }
                item_list.push({
                    'name': item.name,
                    'units': item.units,
                    'unit_price': item.unit_price,
                    'discount': item.discount
                });
            });

            if (item_list.length === 0) {
                $('#common-error').text('* Add at least one item, or untick Add Items');
                $('#common-error').removeClass('d-none');
                return;
            }
        }

        if($('#purchase #amount').val() == '' || LB.amountValue($('#purchase #amount').val()) <= 0){
            $('#common-error').text('* Amount should be larger than 0');
            $('#common-error').removeClass('d-none');
            return;
        }

        var schedule = LB.Schedule.readBlock();

        var $purchase = $('#purchase');

        LB.post('js-request/payment/purchase', {
            amount: $purchase.find('#amount').val(),
            description: $purchase.find('#description').val(),
            current_account: $purchase.find('#current-account-list').val(),
            payment_method: LB.paymentMethodOf($purchase),
            reference: $purchase.find('#reference').val(),
            budget: $purchase.find('#budget-list').val(),
            shop: $purchase.find('#shop-list').val(),
            item_list: (item_list.length > 0) ? item_list : '',
            schedule: schedule
        }, function () {
            window.location.reload();
        }, null, $(this));
    });

    // Handle the remove button
    $('#dataTable').on('click', '.removeRowBtn', function() {
        var row_id = $(this).data('handle-row');

        $(`#table-row-${row_id}`).remove();
        $(`#error-msg-${row_id}`).remove();
        refreshItems();
    });
});
