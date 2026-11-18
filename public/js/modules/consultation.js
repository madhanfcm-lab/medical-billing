/* Consultation forms (agent B-1): live BMI, Enter-to-next-field, Ctrl+S draft, repeating lines, finalize confirm, therapy chart and dialogs. */
(function () {
    'use strict';
    if (!window.jQuery) return;
    var $ = window.jQuery;

    // ---- BMI (same formula as the server: kg / m2, one decimal) ----
    function bmiCategory(b) { return b < 18.5 ? 'Underweight' : b < 25 ? 'Normal' : b < 30 ? 'Overweight' : 'Obese'; }
    function updateBmi($form) {
        var w = parseFloat($form.find('#f-weight_kg').val()), h = parseFloat($form.find('#f-height_cm').val());
        var $out = $form.find('[data-cons-computed="bmi"]'), $note = $form.find('[data-cons-computed-note]');
        if (!$out.length) return;
        if (w > 0 && h > 0) {
            var b = Math.round(w / Math.pow(h / 100, 2) * 10) / 10;
            $out.val(b.toFixed(1));
            $note.text(bmiCategory(b));
        } else { $out.val(''); $note.text(''); }
    }

    function grow(el) { el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight + 2, 400) + 'px'; }

    $(function () {
        var $form = $('[data-cons-form]');
        if ($form.length) {
            updateBmi($form);
            $form.on('input', '#f-weight_kg, #f-height_cm', function () { updateBmi($form); });
            $form.find('[data-cons-grow]').each(function () { grow(this); });
            $form.on('input', '[data-cons-grow]', function () { grow(this); });

            // Enter moves to the next field (a form full of numbers should not submit by accident); textareas and buttons keep their own Enter.
            $form.on('keydown', 'input:not([type=submit])', function (e) {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                var fields = $form.find('input:not([readonly]):not([type=hidden]), select, textarea').filter(':visible');
                var i = fields.index(this);
                if (i > -1 && i < fields.length - 1) fields.eq(i + 1).trigger('focus');
            });
            // Ctrl+S / Cmd+S saves the draft.
            $(document).on('keydown', function (e) {
                if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); $form.find('[data-cons-draft]').trigger('click'); }
            });
            // The first empty field gets the cursor.
            var $first = $form.find('input:not([readonly]):not([type=hidden]), select, textarea').filter(':visible').first();
            if ($first.length && !$form.find('.is-invalid').length) $first.trigger('focus');
            else $form.find('.is-invalid').first().trigger('focus');

            $form.on('click', '[data-cons-final]', function (e) {
                var btn = this;
                if (btn.dataset.confirmed) return;
                e.preventDefault();
                var go = function () { btn.dataset.confirmed = '1'; btn.click(); };
                if (window.Swal) {
                    Swal.fire({ title: 'Finalize this consultation?', text: btn.getAttribute('data-confirm-text'), icon: 'question', showCancelButton: true, confirmButtonText: 'Finalize' })
                        .then(function (r) { if (r.isConfirmed) go(); });
                } else if (window.confirm('Finalize this consultation?')) { go(); }
            });
        }

        // ---- repeating lines ----
        $(document).on('click', '[data-cons-add-row]', function () {
            var $box = $(this).closest('[data-cons-rows]');
            var i = parseInt($box.attr('data-next'), 10) || 0;
            if ($box.find('[data-cons-row]').length >= (parseInt($box.attr('data-max'), 10) || 30)) return;
            var html = $box.find('[data-cons-row-template]').html().replace(/__INDEX__/g, i);
            var $row = $(html);
            $row.find('[data-cons-default-today]').each(function () { if (!this.value) this.value = new Date().toISOString().slice(0, 10); });
            $box.find('[data-cons-rows-list]').append($row);
            $box.attr('data-next', i + 1);
            $row.find('input,select').filter(':visible').first().trigger('focus');
        });
        $(document).on('click', '[data-cons-remove-row]', function () {
            var $row = $(this).closest('[data-cons-row]'), $box = $row.closest('[data-cons-rows]');
            if ($box.find('[data-cons-row]').length > 1) $row.remove();
            else $row.find('input,select').val('');
        });

        // ---- therapy chart ----
        var canvas = document.getElementById('therapyChart');
        if (canvas && window.Chart) {
            var points = JSON.parse(canvas.getAttribute('data-therapy-chart') || '[]');
            var chart = null;
            var draw = function () {
                var css = getComputedStyle(document.documentElement);
                var text = css.getPropertyValue('--ink-600').trim() || '#475569', grid = css.getPropertyValue('--line').trim() || '#e2e8f0';
                var bad = css.getPropertyValue('--bad-600').trim() || '#dc2626', ok = css.getPropertyValue('--brand-600').trim() || '#0d9488';
                if (chart) chart.destroy();
                chart = new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: points.map(function (p) { return '#' + p.no; }),
                        datasets: [
                            { label: 'Pain before', data: points.map(function (p) { return p.before; }), borderColor: bad, backgroundColor: bad, tension: .25, pointRadius: 4 },
                            { label: 'Pain after', data: points.map(function (p) { return p.after; }), borderColor: ok, backgroundColor: ok, tension: .25, pointRadius: 4, borderDash: [6, 4] }
                        ]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        scales: {
                            y: { min: 0, max: 10, ticks: { stepSize: 1, color: text }, grid: { color: grid }, title: { display: true, text: 'Pain (0-10)', color: text } },
                            x: { ticks: { color: text }, grid: { color: grid }, title: { display: true, text: 'Session', color: text } }
                        },
                        plugins: {
                            legend: { labels: { color: text } },
                            tooltip: { callbacks: { title: function (items) { var p = points[items[0].dataIndex]; return 'Session ' + p.no + ' · ' + p.date; } } }
                        }
                    }
                });
            };
            draw();
            window.addEventListener('clinic-theme-changed', draw);
        }

        // ---- therapy session dialog: new / edit ----
        var $modal = $('#sessionModal');
        if ($modal.length) {
            var $f = $modal.find('form'), store = $f.attr('data-store-action');
            $(document).on('click', '[data-therapy-new]', function () {
                $f.attr('action', store); $f.find('[data-therapy-method]').val('POST'); $modal.find('[data-therapy-title]').text('Log session');
                $f[0].reset();
                $f.find('[name=session_date]').val(new Date().toISOString().slice(0, 10));
            });
            $(document).on('click', '[data-therapy-edit]', function () {
                var v = JSON.parse(this.getAttribute('data-values') || '{}');
                $f.attr('action', this.getAttribute('data-action')); $f.find('[data-therapy-method]').val('PUT'); $modal.find('[data-therapy-title]').text('Edit session');
                $f.find('[name=session_date]').val(v.session_date); $f.find('[name=pain_before]').val(v.pain_before); $f.find('[name=pain_after]').val(v.pain_after);
                $f.find('[name=exercises]').val(v.exercises || ''); $f.find('[name=notes]').val(v.notes || ''); $f.find('[name=visit_id]').val(v.visit_id || '');
                $f.find('[name="modalities[]"]').each(function () { this.checked = (v.modalities || []).indexOf(this.value) > -1; });
            });
            if ($modal.hasClass('therapy-reopen') && window.bootstrap) new bootstrap.Modal($modal[0]).show();
        }
    });
})();
