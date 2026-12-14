/**
 * Shopping cart (/purchase/cart).
 *
 * The cart lives in this browser (localStorage) until checkout, so it survives a reload.
 * Totals are worked out exactly like PurchaseService::purchaseInitProcess:
 *   line original = round(qty * unit price, 2), line final = original - item discount,
 *   common discount = % of (or an amount off) the sum of the line finals, shared across the
 *   lines by spreadDiscount() (same rule as PurchaseService::spreadDiscount).
 * Checkout posts to js-request/payment/purchase, which checks the same total again.
 */
$(document).ready(function () {
    var data = JSON.parse($('#cart-data').text() || '{}');
    var units = data.units || {};
    var savedItems = data.items || [];
    var shopNames = {};
    (data.shops || []).forEach(function (shop) { shopNames[shop.id] = shop.name; });

    // ------------------------------------------------------------------
    // State (kept in localStorage)
    // ------------------------------------------------------------------
    var state = load();

    function load() {
        var stored = null;
        try { stored = JSON.parse(window.localStorage.getItem(data.key) || 'null'); } catch (e) { stored = null; }
        var fresh = { shop: '', lines: [], common: { type: 'percent', value: '' } };
        if (!stored || !Array.isArray(stored.lines)) { return fresh; }
        return {
            shop: String(stored.shop || ''),
            lines: stored.lines.filter(function (l) { return l && typeof l === 'object'; }).map(function (l) {
                return {
                    name: String(l.name || '').slice(0, 50),
                    qty: String(l.qty === undefined ? '1' : l.qty),
                    unit: units[l.unit] ? l.unit : 'pcs',
                    price: String(l.price || ''),
                    discount: String(l.discount || '')
                };
            }),
            common: {
                type: (stored.common && stored.common.type === 'amount') ? 'amount' : 'percent',
                value: String((stored.common && stored.common.value) || '')
            }
        };
    }

    function save() {
        try { window.localStorage.setItem(data.key, JSON.stringify(state)); } catch (e) { /* storage off: cart lasts for this page only */ }
    }

    // ------------------------------------------------------------------
    // Money maths (must match PurchaseService)
    // ------------------------------------------------------------------

    /** Rounds to 2 decimals the way PHP round() does (1.005 -> 1.01). */
    function round2(value) {
        var sign = value < 0 ? -1 : 1;
        var abs = Math.abs(value);
        if (abs < 0.000001) { return 0; }
        return sign * Number(Math.round(Number(abs + 'e2')) + 'e-2');
    }

    function spreadDiscount(total, finals) {
        var shares = finals.map(function () { return 0; });
        var sum = finals.reduce(function (a, b) { return a + b; }, 0);
        if (total <= 0 || sum <= 0) { return shares; }

        var given = 0;
        finals.forEach(function (final, i) {
            shares[i] = Math.min(round2(total * final / sum), final);
            given += shares[i];
        });

        var left = round2(total - given);
        var order = finals.map(function (f, i) { return i; }).sort(function (a, b) {
            return (finals[b] - finals[a]) || (a - b);
        });

        for (var k = 0; k < order.length; k++) {
            if (Math.abs(left) < 0.005) { break; }
            var i = order[k];
            var room = left > 0 ? round2(finals[i] - shares[i]) : shares[i];
            var move = Math.min(Math.abs(left), room);
            var step = left > 0 ? move : -move;
            shares[i] = round2(shares[i] + step);
            left = round2(left - step);
        }

        return shares;
    }

    /** A quantity: up to 3 decimals (0.125 kg), rounded like PurchaseService::toQuantity. */
    function qtyValue(raw) {
        var qty = parseFloat(String(raw || '').replace(/,/g, '')) || 0;
        if (Math.abs(qty) < 0.000001) { return 0; }
        return Number(Math.round(Number(Math.abs(qty) + 'e3')) + 'e-3') * (qty < 0 ? -1 : 1);
    }

    function compute() {
        var result = { lines: [], subtotal: 0, itemDiscounts: 0, common: 0, total: 0, errors: [], commonError: '' };

        state.lines.forEach(function (line, index) {
            var qty = qtyValue(line.qty);
            var price = round2(LB.amountValue(line.price));
            var discount = round2(LB.amountValue(line.discount));
            var original = round2(qty * price);
            var error = '';
            var unit = units[line.unit] || { label: line.unit, whole: false };

            if ($.trim(line.name) === '') {
                error = 'needs a name';
            } else if (qty <= 0) {
                error = 'needs a quantity above 0';
            } else if (unit.whole && Math.floor(qty) !== qty) {
                error = 'is counted in ' + unit.label.toLowerCase() + ', so its quantity must be a whole number';
            } else if (discount > original) {
                error = 'has a discount larger than its price (' + LB.money(original) + ')';
            }

            if (error) {
                result.errors.push('Item ' + (index + 1) + ($.trim(line.name) ? ' "' + $.trim(line.name) + '"' : '') + ' ' + error + '.');
            }

            result.lines.push({ qty: qty, price: price, discount: discount, original: original, final: round2(original - discount), error: error });
        });

        var finals = result.lines.map(function (l) { return l.final; });
        var base = round2(finals.reduce(function (a, b) { return a + b; }, 0));
        var commonValue = round2(LB.amountValue(state.common.value));

        if (commonValue > 0) {
            if (state.common.type === 'percent') {
                if (commonValue > 100) {
                    result.commonError = 'A percentage discount cannot be more than 100%.';
                } else {
                    result.common = round2(base * commonValue / 100);
                }
            } else if (commonValue > base) {
                result.commonError = 'The common discount is more than the items cost after their own discounts (' + LB.money(base) + ').';
            } else {
                result.common = commonValue;
            }
        }

        var shares = spreadDiscount(result.common, finals);
        var total = 0;

        result.lines.forEach(function (line, i) {
            line.share = shares[i];
            line.payable = round2(line.original - round2(line.discount + shares[i]));
            result.subtotal += line.original;
            result.itemDiscounts += line.discount;
            total += line.payable;
        });

        result.subtotal = round2(result.subtotal);
        result.itemDiscounts = round2(result.itemDiscounts);
        result.total = round2(total);

        return result;
    }

    // ------------------------------------------------------------------
    // Rendering
    // ------------------------------------------------------------------
    function unitSelect(selected) {
        var $select = $('<select class="form-select form-select-sm cart-line-unit"></select>');
        $.each(units, function (code, unit) {
            $('<option></option>').val(code).text(code).attr('title', unit.label).prop('selected', code === selected).appendTo($select);
        });
        return $select;
    }

    function renderLines() {
        var $body = $('#cart-lines').empty();

        if (state.lines.length === 0) {
            $body.append('<tr><td colspan="7" class="text-center text-muted py-3">The cart is empty. Add items from the list or as a new item.</td></tr>');
        }

        state.lines.forEach(function (line, index) {
            var $row = $('<tr class="cart-line"></tr>').attr('data-index', index);
            $('<td class="cart-name-cell"></td>').append($('<input type="text" class="form-control form-control-sm cart-line-name" maxlength="50">').val(line.name)).appendTo($row);
            $('<td></td>').append($('<input type="text" class="form-control form-control-sm cart-line-qty" inputmode="decimal">').val(line.qty)).appendTo($row);
            $('<td></td>').append(unitSelect(line.unit)).appendTo($row);
            $('<td></td>').append($('<input type="text" class="form-control form-control-sm lb-amount cart-line-price" inputmode="decimal" placeholder="0.00">').val(line.price)).appendTo($row);
            $('<td></td>').append($('<input type="text" class="form-control form-control-sm lb-amount cart-line-discount" inputmode="decimal" placeholder="0.00">').val(line.discount)).appendTo($row);
            $('<td class="text-end text-nowrap"><span class="cart-line-total">0.00</span><br><small class="text-muted cart-line-share"></small></td>').appendTo($row);
            $('<td class="text-end"></td>').append($('<button type="button" class="btn btn-sm btn-outline-danger cart-line-remove" title="Remove"><i class="bi bi-x-lg"></i></button>')).appendTo($row);
            $body.append($row);
        });

        refreshTotals();
    }

    function refreshTotals() {
        var result = compute();

        $('#cart-lines tr.cart-line').each(function () {
            var line = result.lines[$(this).data('index')];
            if (!line) { return; }
            $(this).find('.cart-line-total').text(LB.money(line.payable));
            $(this).find('.cart-line-share').text(line.share > 0 ? 'common -' + LB.money(line.share) : '');
            $(this).toggleClass('table-danger', line.error !== '');
        });

        $('#cart-count').text(state.lines.length);
        $('#cart-subtotal').text(LB.money(result.subtotal));
        $('#cart-item-discounts').text(result.itemDiscounts > 0 ? '-' + LB.money(result.itemDiscounts) : '0.00');
        $('#cart-common-discount').text(result.common > 0 ? '-' + LB.money(result.common) : '0.00');
        $('#cart-total, #cart-checkout-total').text(LB.money(result.total));

        var messages = result.errors.slice();
        if (result.commonError) { messages.push(result.commonError); }
        if (messages.length) {
            $('#cart-lines-error').text('* ' + messages.join(' '));
        } else {
            LB.clearError('#cart-lines-error');
        }

        return result;
    }

    function renderSaved() {
        var shop = $('#cart-shop').val();
        var all = $('#cart-all-shops').is(':checked');
        var term = $.trim($('#cart-search').val()).toLowerCase();
        var $list = $('#cart-saved-list').empty();

        var items = savedItems.filter(function (item) {
            return (all || item.shop === shop) && (term === '' || String(item.name).toLowerCase().indexOf(term) !== -1);
        });

        // This shop's items first, then the others; most bought first
        items.sort(function (a, b) {
            return ((b.shop === shop) - (a.shop === shop)) || ((+b.uses || 0) - (+a.uses || 0)) || String(a.name).localeCompare(String(b.name));
        });

        if (!data.ready) {
            $list.append('<li class="list-group-item text-muted">Saved items are available after the database update.</li>');
            return;
        }

        if (items.length === 0) {
            $list.append($('<li class="list-group-item text-muted"></li>').text(
                term ? 'No saved items match "' + term + '".' : 'No saved items for this shop yet. Items you buy here are saved automatically, or use "Save item".'));
            return;
        }

        items.forEach(function (item) {
            var $item = $('<li class="list-group-item"></li>');
            var $name = $('<div class="cart-saved-name"></div>');
            $('<div class="fw-semibold text-truncate"></div>').text(item.name).appendTo($name);
            $('<small class="text-muted"></small>').text(LB.money(item.price) + ' / ' + item.unit + (item.shop !== shop ? ' · ' + (item.shopname || shopNames[item.shop] || 'other shop') : '')).appendTo($name);
            $item.append($name);
            $item.append($('<button type="button" class="btn btn-sm btn-primary cart-saved-add" title="Add to cart"><i class="bi bi-cart-plus"></i></button>').attr('data-id', item.id));
            $item.append($('<button type="button" class="btn btn-sm btn-outline-secondary cart-saved-edit" title="Edit"><i class="bi bi-pencil"></i></button>').attr('data-id', item.id));
            $item.append($('<button type="button" class="btn btn-sm btn-outline-danger cart-saved-delete" title="Remove from saved items"><i class="bi bi-trash"></i></button>').attr('data-id', item.id));
            $list.append($item);
        });
    }

    function findSaved(id) {
        for (var i = 0; i < savedItems.length; i++) {
            if (savedItems[i].id === id) { return savedItems[i]; }
        }
        return null;
    }

    function addLine(name, qty, unit, price) {
        name = $.trim(name);
        var existing = null;

        state.lines.forEach(function (line) {
            if (!existing && line.name.toLowerCase() === name.toLowerCase() && line.unit === unit
                && round2(LB.amountValue(line.price)) === round2(LB.amountValue(price))) {
                existing = line;
            }
        });

        if (existing) {
            existing.qty = String(round2(qtyValue(existing.qty) + qtyValue(qty)));
        } else {
            state.lines.push({ name: name, qty: String(qty), unit: units[unit] ? unit : 'pcs', price: LB.amountFixed(String(price)), discount: '' });
        }

        save();
        renderLines();
    }

    // ------------------------------------------------------------------
    // Shop and saved items
    // ------------------------------------------------------------------
    if (state.shop && $('#cart-shop option[value="' + state.shop + '"]').length) {
        $('#cart-shop').val(state.shop);
    }
    state.shop = $('#cart-shop').val() || '';

    $('#cart-shop').on('change', function () {
        state.shop = $(this).val();
        save();
        renderSaved();
    });
    $('#cart-search').on('input', renderSaved);
    $('#cart-all-shops').on('change', renderSaved);

    $('#cart-saved-list').on('click', '.cart-saved-add', function () {
        var item = findSaved($(this).attr('data-id'));
        if (item) { addLine(item.name, 1, item.unit, item.price); }
    }).on('click', '.cart-saved-edit', function () {
        var item = findSaved($(this).attr('data-id'));
        if (!item) { return; }
        $('#cart-new-id').val(item.id);
        $('#cart-new-name').val(item.name);
        $('#cart-new-unit').val(item.unit);
        $('#cart-new-price').val(LB.amountFixed(String(item.price)));
        if (item.shop !== $('#cart-shop').val() && $('#cart-shop option[value="' + item.shop + '"]').length) {
            $('#cart-shop').val(item.shop).trigger('change');
        }
        $('#cart-new-title').text('Edit saved item');
        $('#cart-new-save span').text('Save changes');
        $('#cart-new-cancel').removeClass('d-none');
        $('#cart-new-name').trigger('focus');
    }).on('click', '.cart-saved-delete', function () {
        var id = $(this).attr('data-id');
        var item = findSaved(id);
        if (!item || !window.confirm('Remove "' + item.name + '" from your saved items? Past purchases are not changed.')) { return; }

        LB.post('js-request/shop-item/delete', { id: id }, function () {
            savedItems = savedItems.filter(function (i) { return i.id !== id; });
            if ($('#cart-new-id').val() === id) { resetNewItem(); }
            renderSaved();
        }, '#cart-saved-error', $(this));
    });

    // ------------------------------------------------------------------
    // New item / edit saved item
    // ------------------------------------------------------------------
    function resetNewItem() {
        $('#cart-new-id').val('');
        $('#cart-new-name').val('');
        $('#cart-new-qty').val('1');
        $('#cart-new-price').val('');
        $('#cart-new-title').text('New item');
        $('#cart-new-save span').text('Save item');
        $('#cart-new-cancel').addClass('d-none');
        LB.clearError('#cart-new-error');
    }

    function readNewItem() {
        var item = {
            name: $.trim($('#cart-new-name').val()),
            qty: $('#cart-new-qty').val(),
            unit: $('#cart-new-unit').val(),
            price: $('#cart-new-price').val()
        };

        if (item.name === '') {
            LB.showError('Enter the item name.', '#cart-new-error');
            return null;
        }
        LB.clearError('#cart-new-error');
        return item;
    }

    // Typing the name of a saved item fills in its unit and last price
    $('#cart-new-name').on('change', function () {
        if ($('#cart-new-id').val() !== '') { return; }
        var name = $.trim($(this).val()).toLowerCase();
        var shop = $('#cart-shop').val();
        var match = null;
        savedItems.forEach(function (item) {
            if (String(item.name).toLowerCase() === name && (!match || item.shop === shop)) { match = item; }
        });
        if (match) {
            $('#cart-new-unit').val(match.unit);
            if ($('#cart-new-price').val() === '') { $('#cart-new-price').val(LB.amountFixed(String(match.price))); }
        }
    });

    $('#cart-new-qty').on('input', function () {
        var qty = $(this).val().replace(/[^\d.]/g, '');
        var dot = qty.indexOf('.');
        if (dot !== -1) { qty = qty.slice(0, dot + 1) + qty.slice(dot + 1).replace(/\./g, '').slice(0, 3); }
        $(this).val(qty);
    });

    $('#cart-new-add').on('click', function () {
        var item = readNewItem();
        if (!item) { return; }
        addLine(item.name, qtyValue(item.qty) > 0 ? qtyValue(item.qty) : 1, item.unit, item.price || '0');
        resetNewItem();
        $('#cart-new-name').trigger('focus');
    });

    $('#cart-new-save').on('click', function () {
        var item = readNewItem();
        if (!item) { return; }

        LB.post('js-request/shop-item/save', {
            id: $('#cart-new-id').val(),
            shop: $('#cart-shop').val(),
            name: item.name,
            unit: item.unit,
            price: item.price || '0'
        }, function (response) {
            var row = response.data || {};
            savedItems = savedItems.filter(function (i) { return i.id !== row.id; });
            savedItems.push(row);
            resetNewItem();
            renderSaved();
        }, '#cart-new-error', $(this));
    });

    $('#cart-new-cancel').on('click', resetNewItem);

    // ------------------------------------------------------------------
    // Cart lines
    // ------------------------------------------------------------------
    $('#cart-lines').on('input change', 'input, select', function () {
        var $row = $(this).closest('tr.cart-line');
        var line = state.lines[$row.data('index')];
        if (!line) { return; }

        if ($(this).hasClass('cart-line-qty')) {
            var qty = $(this).val().replace(/[^\d.]/g, '');
            var dot = qty.indexOf('.');
            if (dot !== -1) { qty = qty.slice(0, dot + 1) + qty.slice(dot + 1).replace(/\./g, '').slice(0, 3); }
            if (qty !== $(this).val()) { $(this).val(qty); }
        }

        line.name = $row.find('.cart-line-name').val();
        line.qty = $row.find('.cart-line-qty').val();
        line.unit = $row.find('.cart-line-unit').val();
        line.price = $row.find('.cart-line-price').val();
        line.discount = $row.find('.cart-line-discount').val();
        save();
        refreshTotals();
    }).on('click', '.cart-line-remove', function () {
        state.lines.splice($(this).closest('tr.cart-line').data('index'), 1);
        save();
        renderLines();
    });

    $('#cart-clear').on('click', function () {
        if (state.lines.length === 0 || !window.confirm('Remove every item from the cart?')) { return; }
        state.lines = [];
        state.common.value = '';
        $('#cart-common-value').val('');
        save();
        renderLines();
    });

    // ------------------------------------------------------------------
    // Common discount
    // ------------------------------------------------------------------
    function applyCommonType() {
        var isAmount = state.common.type === 'amount';
        $('#cart-common-type').val(state.common.type);
        // As an amount it is a money field (default.js formats it); as a percentage, a plain number
        $('#cart-common-value').toggleClass('lb-amount', isAmount);
        $('#cart-common-label').text(isAmount ? 'Discount amount' : 'Discount %');
    }

    $('#cart-common-type').on('change', function () {
        state.common.type = $(this).val() === 'amount' ? 'amount' : 'percent';
        state.common.value = '';
        $('#cart-common-value').val('');
        applyCommonType();
        save();
        refreshTotals();
    });

    $('#cart-common-value').on('input', function () {
        if (state.common.type === 'percent') {
            var value = $(this).val().replace(/[^\d.]/g, '');
            var dot = value.indexOf('.');
            if (dot !== -1) { value = value.slice(0, dot + 1) + value.slice(dot + 1).replace(/\./g, '').slice(0, 2); }
            if (value !== $(this).val()) { $(this).val(value); }
        }
        state.common.value = $(this).val();
        save();
        refreshTotals();
    }).on('focusout', function () {
        state.common.value = $(this).val();
        save();
    });

    // ------------------------------------------------------------------
    // Checkout
    // ------------------------------------------------------------------
    $('#current-account-list').on('change', function () {
        LB.syncPaymentMethods($('#cart-checkout'));
    });

    $('#cart-schedule').on('change', function () {
        $('#cart-schedule-fields').toggleClass('d-none', !$(this).is(':checked'));
    });

    $('#cart-checkout-btn').on('click', function () {
        LB.clearError('#cart-error');
        var result = refreshTotals();
        var shop = $('#cart-shop').val();

        if (state.lines.length === 0) {
            LB.showError('Add at least one item to the cart.', '#cart-error');
            return;
        }
        if (result.errors.length || result.commonError) {
            LB.showError('Fix the cart first: ' + result.errors.concat(result.commonError ? [result.commonError] : []).join(' '), '#cart-error');
            return;
        }
        if (result.total <= 0) {
            LB.showError('The final amount must be more than 0.', '#cart-error');
            return;
        }
        if (!shop) {
            LB.showError('Pick the shop.', '#cart-error');
            return;
        }

        var description = $.trim($('#cart-description').val()) || ('Purchase at ' + (shopNames[shop] || 'shop'));
        var total = result.total;

        LB.post('js-request/payment/purchase', {
            amount: total.toFixed(2),
            description: description.slice(0, 50),
            shop: shop,
            budget: $('#cart-budget').val(),
            current_account: $('#current-account-list').val(),
            payment_method: LB.paymentMethodOf($('#cart-checkout')),
            reference: $('#cart-checkout #reference').val(),
            payment_date: $('#cart-date').val(),
            item_list: state.lines.map(function (line, i) {
                return {
                    name: $.trim(line.name),
                    units: result.lines[i].qty,
                    unit_type: line.unit,
                    unit_price: result.lines[i].price.toFixed(2),
                    discount: result.lines[i].discount.toFixed(2)
                };
            }),
            common_discount: { type: state.common.type, value: round2(LB.amountValue(state.common.value)).toFixed(2) },
            schedule: LB.Schedule.read({
                enabled: '#cart-schedule',
                type: '#cart-schedule-type',
                period: '#cart-schedule-period',
                startdate: '#cart-schedule-start',
                initial: '#cart-schedule-initial'
            })
        }, function (response) {
            state.lines = [];
            state.common.value = '';
            save();
            LB.flash((response.response || 'Purchase saved') + ': ' + LB.money(total) + ' at ' + (shopNames[shop] || 'the shop') + '.');
            window.location.reload();
        }, '#cart-error', $(this));
    });

    // ------------------------------------------------------------------
    // Start
    // ------------------------------------------------------------------
    applyCommonType();
    $('#cart-common-value').val(state.common.value);
    save();
    renderSaved();
    renderLines();
});
