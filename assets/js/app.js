/* KLD Library: sidebar, confirm boxes, table search + paging, and real book covers. */
(function () {
    'use strict';

    /* ---------- sidebar (phones) ---------- */
    var menuBtn = document.getElementById('menuBtn');
    var sidebar = document.getElementById('sidebar');
    if (menuBtn && sidebar) {
        menuBtn.addEventListener('click', function () { sidebar.classList.toggle('open'); });
    }

    /* ---------- light / dark mode ---------- */
    var root = document.documentElement;
    function themePref() { try { return localStorage.getItem('kldTheme') || 'light'; } catch (e) { return 'light'; } }
    function isDark(pref) { return pref === 'dark' || (pref === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches); }
    function paintThemeUi() {
        var dark = root.getAttribute('data-bs-theme') === 'dark';
        var label = document.getElementById('themeLabel'), icon = document.getElementById('themeIcon');
        if (label) { label.textContent = dark ? 'Light mode' : 'Dark mode'; }
        if (icon) { icon.className = 'bi ' + (dark ? 'bi-sun' : 'bi-moon-stars'); }
        var radios = document.querySelectorAll('input[name="themePref"]');
        Array.prototype.forEach.call(radios, function (r) { r.checked = (r.value === themePref()); });
    }
    function setTheme(pref) {
        try { localStorage.setItem('kldTheme', pref); } catch (e) { /* ignore */ }
        root.setAttribute('data-bs-theme', isDark(pref) ? 'dark' : 'light');
        paintThemeUi();
        if (document.querySelector('canvas')) { window.location.reload(); }   // redraw charts in the new colours
    }
    window.kldSetTheme = setTheme;
    var toggle = document.getElementById('themeToggle');
    if (toggle) { toggle.addEventListener('click', function () { setTheme(root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark'); }); }
    paintThemeUi();

    /* ---------- confirm before risky buttons ---------- */
    document.addEventListener('submit', function (ev) {
        var msg = ev.target.getAttribute && ev.target.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) { ev.preventDefault(); }
    });

    /* ---------- table search + paging ---------- */
    var PAGE = 10;
    function enhance(table) {
        var body = table.tBodies[0];
        if (!body) { return; }
        var rows = Array.prototype.slice.call(body.rows).filter(function (r) {
            return !(r.cells.length === 1 || (r.cells[0] && r.cells[0].colSpan > 1));
        });
        if (rows.length < 1) { return; }

        var wrap = table.parentNode;
        var top = document.createElement('div');
        top.className = 'tt-top';
        var input = document.createElement('input');
        input.type = 'search';
        input.className = 'form-control';
        input.placeholder = 'Search this table...';
        var count = document.createElement('span');
        count.className = 'tt-count';
        top.appendChild(input);
        top.appendChild(count);
        wrap.insertBefore(top, table);

        var empty = document.createElement('div');
        empty.className = 'text-center text-muted py-3';
        empty.style.display = 'none';
        empty.textContent = 'No records match your search.';
        wrap.appendChild(empty);

        var pager = document.createElement('div');
        pager.className = 'tt-pager';
        var prev = document.createElement('button');
        prev.type = 'button'; prev.className = 'btn btn-sm btn-outline-kld'; prev.textContent = 'Previous';
        var next = document.createElement('button');
        next.type = 'button'; next.className = 'btn btn-sm btn-outline-kld'; next.textContent = 'Next';
        var info = document.createElement('span');
        pager.appendChild(prev); pager.appendChild(info); pager.appendChild(next);
        wrap.appendChild(pager);

        var texts = rows.map(function (r) { return r.textContent.toLowerCase(); });
        var page = 1, matches = rows.slice();

        function render() {
            var pages = Math.max(1, Math.ceil(matches.length / PAGE));
            if (page > pages) { page = pages; }
            rows.forEach(function (r) { r.style.display = 'none'; });
            matches.slice((page - 1) * PAGE, page * PAGE).forEach(function (r) { r.style.display = ''; });
            count.textContent = matches.length + ' of ' + rows.length + ' records';
            empty.style.display = matches.length === 0 ? 'block' : 'none';
            pager.style.display = pages > 1 ? 'flex' : 'none';
            info.textContent = 'Page ' + page + ' of ' + pages;
            prev.disabled = page <= 1;
            next.disabled = page >= pages;
        }
        input.addEventListener('input', function () {
            var words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
            matches = rows.filter(function (r, i) {
                return words.every(function (w) { return texts[i].indexOf(w) !== -1; });
            });
            page = 1;
            render();
        });
        prev.addEventListener('click', function () { page--; render(); });
        next.addEventListener('click', function () { page++; render(); });
        render();
    }
    Array.prototype.forEach.call(document.querySelectorAll('table.js-table'), enhance);

    /* ---------- real book covers ----------
     * 1) cover the librarian set  2) Open Library by title + author (title must match)  3) Open Library by ISBN.
     * If nothing is found, the designed cover (icon + title + author) stays. */
    var PREFIX = 'kldCover1:', DAY = 86400000;
    function norm(s) { return (s || '').toLowerCase().replace(/[^a-z0-9 ]+/g, ' ').replace(/\s+/g, ' ').trim(); }
    function titleOk(want, got) {
        var a = norm(want), b = norm(got);
        if (!a || !b) { return false; }
        return a === b || b.indexOf(a) === 0 || a.indexOf(b) === 0;
    }
    function readCache(k) {
        try { var o = JSON.parse(localStorage.getItem(PREFIX + k)); return o && Date.now() < o.exp ? o : null; } catch (e) { return null; }
    }
    function writeCache(k, url) {
        try { localStorage.setItem(PREFIX + k, JSON.stringify({ url: url, exp: Date.now() + (url ? 30 : 1) * DAY })); } catch (e) { /* ignore */ }
    }
    function loads(url) {
        return new Promise(function (resolve) {
            var p = new Image();
            p.onload = function () { resolve(p.naturalWidth > 1 && p.naturalHeight > 1); };
            p.onerror = function () { resolve(false); };
            p.src = url;
        });
    }
    function search(query) {
        return fetch('https://openlibrary.org/search.json?' + query + '&limit=6&fields=title,cover_i')
            .then(function (r) { return r.ok ? r.json() : { docs: [] }; })
            .catch(function () { return { docs: [] }; });
    }
    function pick(data, title) {
        var docs = (data && data.docs) || [];
        for (var i = 0; i < docs.length; i++) {
            if (docs[i].cover_i && titleOk(title, docs[i].title)) {
                return 'https://covers.openlibrary.org/b/id/' + docs[i].cover_i + '-L.jpg?default=false';
            }
        }
        return '';
    }
    function lookup(title, author) {
        var t = encodeURIComponent(title), a = encodeURIComponent(author || '');
        return search('title=' + t + (a ? '&author=' + a : '')).then(function (d) {
            var url = pick(d, title);
            return url ? url : search('title=' + t).then(function (d2) { return pick(d2, title); });
        });
    }
    function show(img, url) { img.onload = function () { img.style.display = 'block'; }; img.src = url; }

    function resolve(img) {
        var title = img.getAttribute('data-title') || '', author = img.getAttribute('data-author') || '';
        var isbn = img.getAttribute('data-isbn') || '', explicit = img.getAttribute('data-src') || '';
        var key = norm(title) + '|' + norm(author);
        function tryIsbn() {
            if (!isbn) { return Promise.resolve(); }
            var url = 'https://covers.openlibrary.org/b/isbn/' + isbn + '-L.jpg?default=false';
            return loads(url).then(function (ok) { if (ok) { show(img, url); } });
        }
        function tryLookup() {
            var c = readCache(key);
            if (c) {
                if (!c.url) { return tryIsbn(); }
                return loads(c.url).then(function (ok) { return ok ? show(img, c.url) : tryIsbn(); });
            }
            return lookup(title, author).then(function (url) {
                if (!url) { writeCache(key, ''); return tryIsbn(); }
                return loads(url).then(function (ok) {
                    if (ok) { writeCache(key, url); show(img, url); } else { writeCache(key, ''); return tryIsbn(); }
                });
            });
        }
        if (explicit) { return loads(explicit).then(function (ok) { return ok ? show(img, explicit) : tryLookup(); }); }
        return tryLookup();
    }
    var covers = Array.prototype.slice.call(document.querySelectorAll('img.cover-auto'));
    var next = 0;
    function worker() {
        if (next >= covers.length) { return; }
        resolve(covers[next++]).catch(function () {}).then(worker);
    }
    for (var w = 0; w < 3; w++) { worker(); }
})();
