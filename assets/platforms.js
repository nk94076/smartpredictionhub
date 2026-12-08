/* All prediction markets: search, filters, sorting and expandable product groups. */
(function () {
    'use strict';
    var table = document.getElementById('pf-table');
    if (!table) return;
    var groups = Array.prototype.slice.call(table.querySelectorAll('tbody.pf-group'));
    var q = document.getElementById('pf-q');
    var geo = document.getElementById('pf-geo');
    var type = document.getElementById('pf-type');
    var active = document.getElementById('pf-active');
    var count = document.getElementById('pf-count');
    var none = document.getElementById('pf-none');
    var sortKey = 'vol30';
    var sortDir = -1;

    // broken logo -> initials
    table.querySelectorAll('img.pf-logo').forEach(function (img) {
        img.addEventListener('error', function () {
            var s = document.createElement('span');
            s.className = 'pf-logo ph';
            s.setAttribute('aria-hidden', 'true');
            s.textContent = img.getAttribute('data-initials') || '';
            img.replaceWith(s);
        }, { once: true });
    });

    // expand / collapse product groups (e.g. Polymarket US + International)
    table.addEventListener('click', function (e) {
        var btn = e.target.closest('.pf-exp');
        if (btn) {
            var open = btn.getAttribute('aria-expanded') !== 'true';
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.closest('tbody').querySelectorAll('tr.pf-child').forEach(function (tr) { tr.hidden = !open; });
            return;
        }
        var th = e.target.closest('th button[data-sort]');
        if (th) {
            var k = th.getAttribute('data-sort');
            if (k === sortKey) sortDir = -sortDir; else { sortKey = k; sortDir = k === 'name' ? 1 : -1; }
            table.querySelectorAll('thead th').forEach(function (h) {
                h.classList.remove('sorted');
                var i = h.querySelector('i'); if (i) i.remove();
            });
            th.parentNode.classList.add('sorted');
            var icon = document.createElement('i');
            icon.className = 'fa-solid fa-arrow-' + (sortDir > 0 ? 'up' : 'down');
            th.appendChild(icon);
            apply();
        }
    });

    function val(g, k) {
        if (k === 'name') return g.getAttribute('data-name');
        return parseFloat(g.getAttribute('data-' + k)) || 0;
    }

    function apply() {
        var term = (q.value || '').trim().toLowerCase();
        var gv = geo.value, tv = type.value, onlyActive = active.checked;
        groups.sort(function (a, b) {
            var pa = +a.getAttribute('data-pin'), pb = +b.getAttribute('data-pin');
            if (pa !== pb && sortKey === 'vol30' && sortDir < 0) return pb - pa;
            var x = val(a, sortKey), y = val(b, sortKey);
            if (sortKey === 'name') return sortDir * x.localeCompare(y);
            if (x !== y) return sortDir * (x - y);
            return val(b, 'vol30') - val(a, 'vol30');
        });
        var n = 0;
        groups.forEach(function (g) {
            var show = (!term || g.getAttribute('data-name').indexOf(term) !== -1)
                && (!gv || (' ' + g.getAttribute('data-geo') + ' ').indexOf(' ' + gv + ' ') !== -1)
                && (!tv || g.getAttribute('data-type') === tv)
                && (!onlyActive || term || g.getAttribute('data-active') === '1');
            g.hidden = !show;
            table.appendChild(g);
            if (show) { n++; g.querySelector('td.pf-rank').textContent = n; }
        });
        count.textContent = n + ' of ' + groups.length + ' platforms';
        none.hidden = n > 0;
    }

    [q, geo, type, active].forEach(function (el) { el.addEventListener(el === q ? 'input' : 'change', apply); });
    apply();
})();
