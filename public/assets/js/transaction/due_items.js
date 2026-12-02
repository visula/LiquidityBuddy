/**
 * Item-wise due table (app/Views/Transaction/due_items_table.php): every due has its own checkbox and amount.
 * Used by the Dued tab and the Income tab's planned incomes. Included by each table, so it guards against loading twice.
 *
 * Only dues up to the end of this month are shown; "Add future dues" shows the later ones (next month's plan, future
 * installments). Dues of one plan are grouped when two or more are shown, so arrears read "Oct 2026 + Nov 2026 unpaid".
 *
 *   var items = LB.DueItems($table, onChange);
 *   items.setMode('full' | 'partial' | 'actual');   // full: amounts fixed to the outstanding
 *   items.setDirection('OUT');                       // show only that direction's dues (null = all)
 *   items.selected()  -> [{payable_id, amount, outstanding, $row}]
 *   items.total()     -> sum of the selected amounts
 */
(function () {
    if (window.LB && LB.DueItems) { return; }

    LB.DueItems = function ($table, onChange) {
        var mode = 'full';
        var showFuture = false;
        var direction = $table.attr('data-direction') || null;
        var $wrap = $table.closest('.lb-due-items-wrap');
        var $toggle = $wrap.find('.due-future-toggle');
        var notify = function () { if (onChange) { onChange(); } };

        function inDirection($tr) {
            return direction === null || $tr.attr('data-direction') === direction;
        }

        function isShown($row) {
            return inDirection($row) && (showFuture || !$row.hasClass('due-future'));
        }

        function shownRows() {
            return $table.find('tr.dued-row').filter(function () { return isShown($(this)); });
        }

        // A ticked due's amount box can always be typed in. It is never "disabled" (that greys it out and swallows
        // clicks): clicking an unticked one ticks its row and puts the cursor in it.
        function syncRow($row) {
            var checked = $row.find('.payment-check').is(':checked');
            var $pay = $row.find('.due-pay');
            var outstanding = LB.amountValue($row.find('.payment-check').attr('data-outstanding'));

            $pay.prop('disabled', false).prop('readonly', !checked).toggleClass('lb-due-pay-off', !checked);
            if (!checked || mode === 'full') { $pay.val(LB.money(outstanding)); }
            $row.toggleClass('lb-due-selected', checked);
        }

        // Click anywhere on a due (not a link, the checkbox itself, or an open amount box) to tick / untick it
        $table.on('click', 'tr.dued-row', function (event) {
            var $target = $(event.target);
            if ($target.is('a, .payment-check') || ($target.is('.due-pay') && !$target.prop('readonly'))) { return; }
            $(this).find('.payment-check').prop('checked', function (i, on) { return !on; }).trigger('change');
            if ($target.is('.due-pay')) { $target.trigger('focus'); }
        });

        // Typing another amount while in "Pay in full" means it was paid differently: switch the mode (the page's mode
        // radios follow through the "lb:due-mode" event) and keep what was typed
        $table.on('input', '.due-pay', function () {
            if (mode !== 'full') { return; }
            mode = 'actual';
            $table.find('tr.dued-row').each(function () { syncRow($(this)); });
            $wrap.find('.due-full-note').addClass('d-none');
            $table.trigger('lb:due-mode', ['actual']);
        });

        // Clicking a group row (not its checkbox) ticks the whole item, or unticks it when every shown month is ticked.
        // Decided from the months, not the group checkbox: that one may be half-ticked (indeterminate).
        $table.on('click', 'tr.due-group', function (event) {
            if ($(event.target).is('.due-group-check, a')) { return; }
            var $rows = shownRows().filter('[data-group="' + $(this).attr('data-group') + '"]');
            tick($rows, $rows.find('.payment-check:not(:checked)').length > 0);
        });

        /** Show / hide rows, build the group summaries and the future-dues button. */
        function layout() {
            $table.find('tr.dued-row').each(function () {
                var $row = $(this);
                var shown = isShown($row);
                $row.toggleClass('d-none', !shown);
                if (!shown && $row.find('.payment-check').is(':checked')) {   // a hidden due is never paid by accident
                    $row.find('.payment-check').prop('checked', false);
                    syncRow($row);
                }
            });

            $table.find('tr.due-group').each(function () {
                var $group = $(this);
                var $rows = $table.find('tr.dued-row[data-group="' + $group.attr('data-group') + '"]').filter(function () { return isShown($(this)); });
                var grouped = $rows.length > 1;

                $group.toggleClass('d-none', !grouped);
                $table.find('tr.dued-row[data-group="' + $group.attr('data-group') + '"]').toggleClass('lb-grouped', grouped);
                if (!grouped) { return; }

                var total = 0;
                var labels = $rows.map(function () {
                    total += LB.amountValue($(this).find('.payment-check').attr('data-outstanding'));
                    return $(this).attr('data-label');
                }).get();
                var what = $group.attr('data-open-ended') === '1' ? labels.join(' + ') + ' unpaid' : labels.length + ' installments';
                $group.find('.lb-due-group-sum').text(' · ' + what + ' · ' + LB.money(total) + ' owed');
            });

            var futureCount = $table.find('tr.dued-row.due-future').filter(function () { return inDirection($(this)); }).length;
            $toggle.toggleClass('d-none', futureCount === 0 && !showFuture);
            $toggle.find('.due-future-count').text(futureCount);
            $toggle.find('.due-future-add').toggleClass('d-none', showFuture);
            $toggle.find('.due-future-hide').toggleClass('d-none', !showFuture);

            $table.find('tr.due-none').toggleClass('d-none', shownRows().length > 0);
            syncGroups();
        }

        // Group checkbox mirrors its shown months: on when all are ticked, mixed when some are
        function syncGroups() {
            $table.find('tr.due-group').each(function () {
                var $checks = $table.find('tr.dued-row[data-group="' + $(this).attr('data-group') + '"]').filter(function () { return isShown($(this)); }).find('.payment-check');
                var on = $checks.filter(':checked').length;
                $(this).find('.due-group-check').prop('checked', on > 0 && on === $checks.length).prop('indeterminate', on > 0 && on < $checks.length);
            });
            var $all = shownRows().find('.payment-check');
            var onAll = $all.filter(':checked').length;
            $table.find('.due-select-all').prop('checked', onAll > 0 && onAll === $all.length).prop('indeterminate', onAll > 0 && onAll < $all.length);
        }

        function tick($rows, on) {
            $rows.each(function () {
                $(this).find('.payment-check').prop('checked', on);
                syncRow($(this));
            });
            syncGroups();
            notify();
        }

        $table.on('change', '.payment-check', function () {
            syncRow($(this).closest('tr'));
            syncGroups();
            notify();
        });

        $table.on('change', '.due-group-check', function () {
            var group = $(this).closest('tr').attr('data-group');
            tick(shownRows().filter('[data-group="' + group + '"]'), $(this).is(':checked'));
        });

        $table.on('change', '.due-select-all', function () {
            tick(shownRows(), $(this).is(':checked'));
        });

        $table.on('input focusout', '.due-pay', notify);

        $toggle.on('click', function () {
            showFuture = !showFuture;
            layout();
            notify();
        });

        var api = {
            setMode: function (newMode) {
                mode = newMode;
                $table.find('tr.dued-row').each(function () { syncRow($(this)); });
                $wrap.find('.due-full-note').toggleClass('d-none', mode !== 'full');
                notify();
            },
            setDirection: function (newDirection) {
                direction = newDirection;
                $table.find('.payment-check, .due-group-check, .due-select-all').prop('checked', false).prop('indeterminate', false);
                $table.find('tr.dued-row').each(function () { syncRow($(this)); });
                layout();
                notify();
            },
            selected: function () {
                return shownRows().filter(function () { return $(this).find('.payment-check').is(':checked'); }).map(function () {
                    var $row = $(this);
                    var $check = $row.find('.payment-check');
                    return {
                        payable_id: $check.val(),
                        amount: LB.amountValue($row.find('.due-pay').val()),
                        outstanding: LB.amountValue($check.attr('data-outstanding')),
                        $row: $row
                    };
                }).get();
            },
            total: function () {
                var sum = 0;
                $.each(api.selected(), function (i, item) { sum += item.amount; });
                return Math.round(sum * 100) / 100;
            },
            outstanding: function () {
                var sum = 0;
                $.each(api.selected(), function (i, item) { sum += item.outstanding; });
                return Math.round(sum * 100) / 100;
            },
            /** First problem with the entered amounts, or null */
            problem: function () {
                var items = api.selected();
                if (items.length === 0) { return 'Please select at least one due.'; }
                for (var i = 0; i < items.length; i++) {
                    var name = items[i].$row.attr('data-description');
                    if (items[i].amount <= 0) { return 'Please enter an amount for ' + name + '.'; }
                    if (mode === 'partial' && items[i].amount > items[i].outstanding + 0.005) {
                        return name + ': a partial payment can be at most ' + LB.money(items[i].outstanding) + '. Use "Paid a different amount" to pay more.';
                    }
                }
                return null;
            },
            /** Payload items for /js-request/payment/settle-items */
            payload: function () {
                return $.map(api.selected(), function (item) { return { payable_id: item.payable_id, amount: item.amount.toFixed(2) }; });
            }
        };

        layout();
        return api;
    };
})();
