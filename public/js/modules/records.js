/* Patient medical records (Phase 4): fills the add/edit dialogs and handles the prescription lines. */
(function () {
    'use strict';
    if (!window.jQuery) return;
    var $ = window.jQuery;

    var rxFields = [
        ['drug', window.t('Medicine'), 150], ['dosage', window.t('Dose'), 100], ['frequency', window.t('Frequency'), 100], ['duration', window.t('Duration'), 100], ['instructions', 'Instructions', 255]
    ];

    function addRxRow($box, values) {
        var i = $box.data('next') || 0;
        $box.data('next', i + 1);
        var $row = $('<div class="records-rx-row"></div>');
        rxFields.forEach(function (f) {
            var $in = $('<input type="text" class="form-control form-control-sm">')
                .attr({ name: 'items[' + i + '][' + f[0] + ']', placeholder: f[1], maxlength: f[2], 'aria-label': f[1] })
                .val(values && values[f[0]] != null ? values[f[0]] : '');
            if (f[0] === 'drug') $in.attr('data-records-drug', '1');
            if (f[0] === 'instructions') $in.addClass('records-rx-instr');
            $row.append($in);
        });
        $row.append('<button type="button" class="btn btn-sm btn-light text-danger" data-records-remove-item title="Remove medicine" aria-label="Remove medicine"><i class="bi bi-x-lg"></i></button>');
        $box.append($row);
    }

    function setItems($form, items) {
        var $box = $form.find('[data-records-items]');
        if (!$box.length) return;
        $box.empty().data('next', 0);
        var list = $.isArray(items) && items.length ? items : (items && typeof items === 'object' ? $.map(items, function (v) { return v; }) : [{}]);
        list.forEach(function (it) { addRxRow($box, it); });
        if (!list.length) addRxRow($box, {});
    }

    function fill($form, values) {
        $.each(values || {}, function (name, value) {
            if (name === 'items') return;
            var $el = $form.find('[name="' + name + '"]').not('[type=hidden][name=_method]').not('[name=_token]');
            if (!$el.length) return;
            if ($el.is(':checkbox')) { $el.prop('checked', !!value && value !== '0' && value !== 0); return; }
            if ($el.is(':file')) return;
            $el.val(value == null ? '' : value);
        });
    }

    function open(modalId, action, method, title, values) {
        var $modal = $('#' + modalId);
        if (!$modal.length) return;
        var $form = $modal.find('form').first();
        $form[0].reset();
        $form.attr('action', action);
        $form.find('[name=_method]').val(method || 'POST');
        $form.find('[name=_action]').val(action);
        if (title) $modal.find('[data-records-title]').text(title);
        $form.find('[data-records-items]').empty();
        fill($form, values);
        if ($form.find('[data-records-items]').length) setItems($form, values && values.items);
        bootstrap.Modal.getOrCreateInstance($modal[0]).show();
    }

    $(document).on('click', '[data-records-open]', function () {
        var $b = $(this), values = $b.attr('data-values');
        try { values = values ? JSON.parse(values) : {}; } catch (e) { values = {}; }
        open($b.data('records-open'), $b.data('action'), $b.data('method'), $b.data('title'), values);
    });

    $(document).on('click', '[data-records-add-item]', function () {
        addRxRow($(this).closest('form').find('[data-records-items]'), {});
    });
    $(document).on('click', '[data-records-remove-item]', function () {
        var $box = $(this).closest('[data-records-items]');
        $(this).closest('.records-rx-row').remove();
        if (!$box.children().length) addRxRow($box, {});
    });

    // Keep the chosen tab in the address, so a reload or a back button returns to it.
    $(document).on('shown.bs.tab', '[data-records-tab]', function () {
        if (history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', $(this).data('records-tab'));
            history.replaceState(null, '', url.toString());
        }
    });

    // After a validation error, reopen the dialog the person was in with what they typed.
    $(function () {
        var old = window.recordsOld;
        if (!old || !old.modal) return;
        var $modal = $('#' + old.modal);
        if (!$modal.length) return;
        var title = $modal.find('[data-records-title]').text();
        open(old.modal, old.action || '', old.method || 'POST', title, old.values || {});
    });
})();
