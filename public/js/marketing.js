// Marketing site: mobile menu and light/dark toggle. The site works without this script.
(function () {
    var root = document.documentElement;
    var toggle = document.getElementById('navToggle');
    var nav = document.getElementById('siteNav');
    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && nav.classList.contains('is-open')) {
                nav.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.focus();
            }
        });
    }
    var theme = document.getElementById('themeToggle');
    if (theme) {
        var sync = function () { theme.setAttribute('aria-pressed', root.getAttribute('data-theme') === 'dark' ? 'true' : 'false'); };
        sync();
        theme.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('mk-theme', next); } catch (e) {}
            sync();
        });
    }
    var status = document.getElementById('formStatus');
    if (status) { status.focus(); }
})();
