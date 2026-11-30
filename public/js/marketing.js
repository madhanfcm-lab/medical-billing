(function () {
    var root = document.documentElement;
    var themeBtn = document.getElementById('themeToggle');
    function syncTheme() { if (themeBtn) { themeBtn.setAttribute('aria-pressed', root.getAttribute('data-theme') === 'dark' ? 'true' : 'false'); } }
    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('mk-theme', next); } catch (e) {}
            syncTheme();
        });
        syncTheme();
    }

    var toggle = document.getElementById('navToggle');
    var nav = document.getElementById('siteNav');
    function setNav(open) { if (!toggle || !nav) { return; } nav.classList.toggle('open', open); toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    if (toggle && nav) {
        toggle.addEventListener('click', function () { setNav(!nav.classList.contains('open')); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setNav(false); } });
        nav.addEventListener('click', function (e) { if (e.target.closest('a')) { setNav(false); } });
    }

    // Module explorer tabs (all panels are visible without JavaScript)
    document.querySelectorAll('[data-explorer]').forEach(function (box) {
        var tabs = [].slice.call(box.querySelectorAll('[role=tab]'));
        var panels = [].slice.call(box.querySelectorAll('[role=tabpanel]'));
        function show(i) {
            tabs.forEach(function (t, n) { t.setAttribute('aria-selected', n === i ? 'true' : 'false'); t.tabIndex = n === i ? 0 : -1; });
            panels.forEach(function (p, n) { p.hidden = n !== i; });
        }
        tabs.forEach(function (t, i) {
            t.addEventListener('click', function () { show(i); });
            t.addEventListener('keydown', function (e) {
                var n = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : null;
                if (n !== null) { n = (n + tabs.length) % tabs.length; show(n); tabs[n].focus(); e.preventDefault(); }
            });
        });
        box.classList.add('ready'); show(0);
    });

    // Prevent a double submit
    document.querySelectorAll('form[data-once]').forEach(function (f) {
        f.addEventListener('submit', function () {
            var b = f.querySelector('button[type=submit]');
            if (b) { setTimeout(function () { b.disabled = true; b.textContent = 'Sending…'; }, 0); }
        });
    });
})();
