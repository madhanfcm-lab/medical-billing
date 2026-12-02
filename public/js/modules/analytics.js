/* Financial analytics dashboard: draws every chart from the JSON the page embeds. Runs only on that page. */
(function () {
    'use strict';

    var instances = [];
    var inr = function (n) { return '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var inrShort = function (v) { return '₹' + Number(v).toLocaleString('en-IN'); };
    var SLOTS = [['--chart-1', '#0d9488'], ['--chart-2', '#2563eb'], ['--chart-3', '#f59e0b'], ['--chart-4', '#7c3aed'], ['--chart-5', '#64748b'], ['--chart-6', '#dc2626'], ['--chart-7', '#16a34a']];
    function defaults() { return SLOTS.map(function (s) { return css(s[0], s[1]); }); }

    function css(name, fallback) {
        var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return v || fallback;
    }

    function build(def, canvas) {
        var isDoughnut = def.type === 'doughnut';
        var datasets = def.datasets.map(function (s, i) {
            var pal = defaults(), colour = s.color || pal[i % pal.length];
            var ds = { label: s.label, data: s.data };
            if (isDoughnut) {
                ds.backgroundColor = Array.isArray(colour) ? colour : def.labels.map(function (_, k) { return pal[k % pal.length]; });
                ds.borderWidth = 3; ds.borderColor = css('--surface', '#ffffff'); ds.hoverOffset = 4;
            } else if (def.type === 'line') {
                ds.borderColor = colour; ds.backgroundColor = colour + '33'; ds.fill = true; ds.tension = .3; ds.borderWidth = 2.5; ds.pointRadius = def.labels.length > 45 ? 0 : 3; ds.pointHoverRadius = 5;
            } else {
                ds.backgroundColor = colour; ds.borderRadius = 4; ds.maxBarThickness = 44;
            }
            return ds;
        });
        var fmt = def.money ? inr : function (n) { return Number(n).toLocaleString('en-IN'); };
        var options = {
            maintainAspectRatio: false,
            interaction: { mode: isDoughnut ? 'nearest' : 'index', intersect: false },
            plugins: {
                legend: { display: isDoughnut || datasets.length > 1, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 14 } },
                tooltip: {
                    padding: 10, cornerRadius: 8,
                    callbacks: {
                        label: function (c) {
                            var v = isDoughnut ? c.parsed : c.parsed.y;
                            var text = (isDoughnut ? ' ' + c.label : ' ' + c.dataset.label) + ': ' + fmt(v);
                            if (isDoughnut) {
                                var sum = c.dataset.data.reduce(function (a, b) { return a + b; }, 0);
                                if (sum > 0) text += ' (' + Math.round(v / sum * 100) + '%)';
                            }
                            return text;
                        }
                    }
                }
            }
        };
        if (isDoughnut) {
            options.cutout = '62%';
        } else {
            options.scales = {
                y: { beginAtZero: true, border: { display: false }, grid: { color: css('--line-soft', '#eef2f6') }, ticks: { precision: 0, callback: function (v) { return def.money ? inrShort(v) : v; } } },
                x: { grid: { display: false }, ticks: { maxTicksLimit: def.type === 'line' ? 10 : 14 } }
            };
        }
        return new Chart(canvas, { type: def.type, data: { labels: def.labels, datasets: datasets }, options: options });
    }

    function render() {
        var holder = document.getElementById('analytics-data');
        if (!holder || typeof Chart === 'undefined') { return; }
        var payload;
        try { payload = JSON.parse(holder.textContent); } catch (e) { return; }
        var defs = {};
        (payload.charts || []).forEach(function (c) { defs[c.key] = c; });
        (payload.sections || []).forEach(function (s) { (s.charts || []).forEach(function (c) { defs[c.key] = c; }); });

        Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
        Chart.defaults.color = css('--ink-500', '#64748b');
        instances.forEach(function (i) { i.destroy(); });
        instances = [];
        document.querySelectorAll('canvas[data-analytics-chart]').forEach(function (canvas) {
            var def = defs[canvas.getAttribute('data-analytics-chart')];
            if (def) { instances.push(build(def, canvas)); }
        });
    }

    function init() {
        // the custom range inputs only matter for the "Custom range" preset
        var preset = document.getElementById('analyticsPreset');
        if (preset) {
            preset.addEventListener('change', function () {
                document.querySelectorAll('.analytics-custom').forEach(function (el) { el.classList.toggle('d-none', preset.value !== 'custom'); });
            });
        }
        render();
        window.addEventListener('clinic-theme-changed', render);
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
