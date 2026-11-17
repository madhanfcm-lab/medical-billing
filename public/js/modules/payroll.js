/* Payroll module: structure form (component rows, preview) and the reversal pop-up. Loaded on every staff page, so everything is guarded. */
(function () {
    const inr = n => '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // ---- reversal pop-up (buttons carry data-url / data-title / data-text) ----
    $(document).on('click', '.payroll-reverse-btn', function () {
        const $b = $(this), modalEl = document.getElementById('payrollReverseModal');
        if (!modalEl) return;
        $('#payrollReverseForm').attr('action', $b.data('url')).find('textarea').val('').removeClass('is-invalid');
        $('#payrollReverseTitle').text($b.data('title') || window.t('Reverse payroll'));
        $('#payrollReverseText').text($b.data('text') || '');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
    $(document).on('submit', '#payrollReverseForm', function (e) {
        const $t = $(this).find('textarea');
        if (($t.val() || '').trim().length < 5) { e.preventDefault(); $t.addClass('is-invalid'); }
    });

    // ---- salary structure form ----
    const $form = $('#structureForm');
    if (!$form.length) return;

    let next = $('#lines .payroll-line').length;
    const rowHtml = i => `<tr class="payroll-line">
        <td><input name="lines[${i}][name]" maxlength="100" class="form-control form-control-sm" placeholder="e.g. House rent allowance" required></td>
        <td><select name="lines[${i}][kind]" class="form-select form-select-sm"><option value="earning">Earning</option><option value="deduction">Deduction</option></select></td>
        <td><select name="lines[${i}][calc_type]" class="form-select form-select-sm js-calc"><option value="fixed">Fixed amount</option><option value="percent_of_basic">% of basic</option></select></td>
        <td><input type="number" name="lines[${i}][value]" min="0" step="0.01" class="form-control form-control-sm" required></td>
        <td class="text-center"><input type="checkbox" name="lines[${i}][prorate]" value="1" class="form-check-input js-prorate" checked></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger js-remove-line" title="Remove"><i class="bi bi-x-lg"></i></button></td></tr>`;

    function syncRows() {
        $('#lines .payroll-line').each(function () {
            const pct = $(this).find('.js-calc').val() === 'percent_of_basic';
            $(this).find('.js-prorate').prop('disabled', pct).closest('td').toggleClass('opacity-50', pct);
            $(this).find('input[name$="[value]"]').attr('max', pct ? 100 : null);
        });
        $('#noLines').toggleClass('d-none', $('#lines .payroll-line').length > 0);
        preview();
    }

    function preview() {
        const basic = parseFloat($('#basic_salary').val()) || 0;
        let gross = basic, ded = 0;
        $('#lines .payroll-line').each(function () {
            const v = parseFloat($(this).find('input[name$="[value]"]').val()) || 0;
            const amount = $(this).find('.js-calc').val() === 'percent_of_basic' ? basic * v / 100 : v;
            $(this).find('select[name$="[kind]"]').val() === 'deduction' ? ded += amount : gross += amount;
        });
        $('#pvGross').text(inr(gross)); $('#pvDed').text(inr(ded)); $('#pvNet').text(inr(gross - ded));
    }

    $('#addLine').on('click', () => { $('#lines').append(rowHtml(next++)); syncRows(); $('#lines .payroll-line:last input:first').trigger('focus'); });
    $form.on('click', '.js-remove-line', function () { $(this).closest('tr').remove(); syncRows(); });
    $form.on('input change', 'input, select', syncRows);
    syncRows();
})();
