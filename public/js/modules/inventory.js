/* Inventory module: the "items and quantities" line editor shared by usage, purchase and transfer forms,
   and the adjustment form's field switching. Everything is prefixed inventory- / inv. */
(function () {
    'use strict';

    function money(n) {
        return '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function refreshRow($row) {
        var $opt = $row.find('.inventory-line-item option:selected');
        var hasItem = !!$opt.val();
        $row.find('.inventory-line-unit').text(hasItem ? ($opt.data('unit') || '') : '');
        $row.find('.inventory-lot-batch').toggleClass('d-none', !(hasItem && $opt.data('batch') == 1));
        $row.find('.inventory-lot-expiry').toggleClass('d-none', !(hasItem && $opt.data('expiry') == 1));
        $row.find('.inventory-lot-none').toggleClass('d-none', !hasItem || $opt.data('batch') == 1 || $opt.data('expiry') == 1);
        var avail = $opt.data('available');
        if (typeof avail !== 'undefined') {
            $row.find('.inventory-line-available').text(hasItem ? 'In stock: ' + avail + ' ' + ($opt.data('unit') || '') : '');
        }
    }

    function recalc($wrap) {
        var total = 0;
        $wrap.find('.inventory-line').each(function () {
            var q = parseFloat($(this).find('.inventory-line-qty').val()) || 0;
            var c = parseFloat($(this).find('.inventory-line-cost').val()) || 0;
            total += Math.round(q * c * 100) / 100;
        });
        var $sub = $('#inventorySubtotal');
        if ($sub.length) {
            var tax = parseFloat($('#tax_amount').val()) || 0;
            $sub.text(money(total));
            $('#inventoryGrand').text(money(total + tax));
        }
    }

    function addLine($wrap) {
        var tpl = document.getElementById('inventoryLineTemplate').innerHTML;   // a <template>: jQuery .html() would return nothing
        var n = parseInt($wrap.data('next') || $wrap.find('.inventory-line').length, 10);
        $wrap.data('next', n + 1);
        var $row = $($.trim(tpl.replace(/__i__/g, n)));
        $wrap.find('.inventory-lines-body').append($row);
        refreshRow($row);
        return $row;
    }

    $(function () {
        var $wrap = $('.inventory-lines');
        if ($wrap.length) {
            $wrap.find('.inventory-line').each(function () { refreshRow($(this)); });
            $wrap.data('next', $wrap.find('.inventory-line').length);
            recalc($wrap);

            $('#inventoryAddLine').on('click', function () { addLine($wrap).find('.inventory-line-item').trigger('focus'); });
            $wrap.on('click', '.inventory-line-remove', function () {
                if ($wrap.find('.inventory-line').length > 1) { $(this).closest('.inventory-line').remove(); recalc($wrap); }
            });
            $wrap.on('change', '.inventory-line-item', function () {
                var $row = $(this).closest('.inventory-line');
                var $opt = $(this).find('option:selected');
                var $cost = $row.find('.inventory-line-cost');
                if ($cost.length && !$cost.val() && $opt.data('cost') !== undefined) { $cost.val($opt.data('cost')); }
                refreshRow($row);
                recalc($wrap);
            });
            $wrap.on('input', '.inventory-line-qty, .inventory-line-cost', function () { recalc($wrap); });
            $('#tax_amount').on('input', function () { recalc($wrap); });
        }

        // Adjustment form: show cost and lot fields for additions, and the batch picker for removals
        var $adj = $('#inventoryAdjustForm');
        if ($adj.length) {
            var sync = function () {
                var $type = $adj.find('#type option:selected');
                var adds = $type.data('dir') === 1;
                var $opt = $adj.find('#item_id option:selected');
                $adj.find('.inventory-adj-in').toggleClass('d-none', !adds);
                $adj.find('.inventory-adj-out').toggleClass('d-none', adds || !$type.val());
                $adj.find('.inventory-adj-batch').toggleClass('d-none', !($opt.data('batch') == 1 && adds));
                $adj.find('.inventory-adj-expiry').toggleClass('d-none', !($opt.data('expiry') == 1 && adds));
                $adj.find('#batch_id option').each(function () {
                    var show = !$(this).val() || String($(this).data('item')) === String($opt.val());
                    $(this).prop('hidden', !show).prop('disabled', !show);
                });
                if ($adj.find('#batch_id option:selected').prop('disabled')) { $adj.find('#batch_id').val(''); }
                $adj.find('.inventory-adj-unit').text($opt.val() ? ($opt.data('unit') || '') : '');
                if (adds && !$adj.find('#unit_cost').val() && $opt.data('cost') !== undefined) { $adj.find('#unit_cost').attr('placeholder', window.t('Usual cost') + ' ' + $opt.data('cost')); }
            };
            $adj.on('change', '#type, #item_id', sync);
            sync();
        }
    });
})();
