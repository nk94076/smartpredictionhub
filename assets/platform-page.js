/* Platform page (/prediction-markets/<slug>): interactive history chart (SVG, no library), event tabs, logo fallback. */
(function () {
    'use strict';

    // broken logos -> initials
    document.querySelectorAll('img.pp-logo, img.pfu-logo').forEach(function (img) {
        img.addEventListener('error', function () {
            var s = document.createElement('span');
            s.className = img.className + ' ph';
            s.style.width = img.width + 'px'; s.style.height = img.height + 'px';
            s.style.fontSize = Math.round(img.width * 0.36) + 'px';
            s.textContent = img.getAttribute('data-initials') || '';
            img.replaceWith(s);
        }, { once: true });
    });

    // event tabs
    document.querySelectorAll('.pp-ev-tabs').forEach(function (tabs) {
        var card = tabs.closest('.pp-card');
        tabs.addEventListener('click', function (e) {
            var b = e.target.closest('button[data-tab]');
            if (!b) return;
            tabs.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
            card.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== b.getAttribute('data-tab'); });
        });
    });

    var root = document.getElementById('pp-chart');
    if (!root) return;
    var box = document.getElementById('pp-chart-box');
    var sum = document.getElementById('pp-chart-sum');
    var metricEl = document.getElementById('pp-metric');
    var rangeEl = document.getElementById('pp-range');
    var data = null, metric = 'volume', range = 90;
    var LABEL = { volume: 'Volume', oi: 'Open interest', fees: 'Fees' };
    var NS = 'http://www.w3.org/2000/svg';

    function money(v) {
        var a = Math.abs(v);
        if (a >= 1e9) return '$' + (v / 1e9).toFixed(a >= 1e10 ? 1 : 2) + 'B';
        if (a >= 1e6) return '$' + (v / 1e6).toFixed(a >= 1e8 ? 0 : 1) + 'M';
        if (a >= 1e3) return '$' + (v / 1e3).toFixed(0) + 'K';
        return '$' + Math.round(v);
    }
    function day(ts, long) {
        return new Date(ts * 1000).toLocaleDateString('en-US', long ? { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' } : { month: 'short', day: 'numeric', timeZone: 'UTC' });
    }
    function el(name, attrs) {
        var n = document.createElementNS(NS, name);
        for (var k in attrs) n.setAttribute(k, attrs[k]);
        return n;
    }
    function pctHtml(v) {
        if (v === null || !isFinite(v)) return '';
        return ' · <span class="pfu-chg ' + (v >= 0 ? 'up' : 'down') + '">' + (v >= 0 ? '+' : '') + v.toFixed(1) + '%</span>';
    }

    function series() {
        var all = (data && data[metric]) || [];
        return range ? all.slice(-range) : all;
    }

    function summary(pts) {
        var all = data[metric] || [];
        if (!pts.length) { sum.textContent = 'No ' + LABEL[metric].toLowerCase() + ' data for this platform.'; return; }
        if (metric === 'oi') {
            var first = pts[0][1], last = pts[pts.length - 1][1];
            sum.innerHTML = 'Latest <b>' + money(last) + '</b> on ' + day(pts[pts.length - 1][0], true) + (first > 0 ? pctHtml((last - first) / first * 100) + ' over this range' : '');
            return;
        }
        var tot = 0; pts.forEach(function (p) { tot += p[1]; });
        var prev = range ? all.slice(-2 * range, -range) : [];
        var ptot = 0; prev.forEach(function (p) { ptot += p[1]; });
        sum.innerHTML = 'Total <b>' + money(tot) + '</b> · daily average ' + money(tot / pts.length)
            + (prev.length === range && ptot > 0 ? pctHtml((tot - ptot) / ptot * 100) + ' vs previous ' + range + ' days' : '');
    }

    function draw() {
        var pts = series();
        summary(pts);
        box.innerHTML = '';
        if (pts.length < 2) { box.innerHTML = '<div class="pp-chart-empty">Not enough data to draw a chart.</div>'; return; }
        var W = box.clientWidth || 800, H = box.clientHeight || 300;
        var pad = { l: 58, r: 14, t: 14, b: 28 };
        var iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
        var max = 0; pts.forEach(function (p) { if (p[1] > max) max = p[1]; });
        if (max <= 0) max = 1;
        // nice max
        var mag = Math.pow(10, Math.floor(Math.log10(max))), nm = Math.ceil(max / mag * 4) / 4 * mag;
        var bars = metric !== 'oi' && pts.length <= 120;
        var n = pts.length;
        var x = function (i) { return pad.l + (bars ? (i + 0.5) * iw / n : i * iw / (n - 1)); };
        var y = function (v) { return pad.t + ih - v / nm * ih; };

        var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, width: W, height: H, role: 'img', 'aria-label': LABEL[metric] + ' chart' });
        var defs = el('defs', {});
        var grad = el('linearGradient', { id: 'ppg', x1: 0, y1: 0, x2: 0, y2: 1 });
        grad.appendChild(el('stop', { offset: '0%', 'stop-color': '#6366F1', 'stop-opacity': '.35' }));
        grad.appendChild(el('stop', { offset: '100%', 'stop-color': '#6366F1', 'stop-opacity': '0' }));
        defs.appendChild(grad); svg.appendChild(defs);

        for (var g = 0; g <= 4; g++) {
            var gv = nm * g / 4, gy = y(gv);
            svg.appendChild(el('line', { x1: pad.l, x2: W - pad.r, y1: gy, y2: gy, class: 'pp-grid' }));
            var t = el('text', { x: pad.l - 8, y: gy + 4, 'text-anchor': 'end', class: 'pp-axis' }); t.textContent = money(gv); svg.appendChild(t);
        }
        var ticks = Math.min(6, n);
        for (var k = 0; k < ticks; k++) {
            var ix = Math.round(k * (n - 1) / (ticks - 1 || 1));
            var tx = el('text', { x: x(ix), y: H - 8, 'text-anchor': k === 0 ? 'start' : (k === ticks - 1 ? 'end' : 'middle'), class: 'pp-axis' });
            tx.textContent = day(pts[ix][0], n > 400); svg.appendChild(tx);
        }

        if (bars) {
            var bw = Math.max(1, iw / n * 0.72);
            pts.forEach(function (p, i) {
                svg.appendChild(el('rect', { x: x(i) - bw / 2, y: y(p[1]), width: bw, height: Math.max(0, pad.t + ih - y(p[1])), rx: Math.min(3, bw / 3), class: 'pp-bar' }));
            });
        } else {
            var d = '';
            pts.forEach(function (p, i) { d += (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(p[1]).toFixed(1); });
            svg.appendChild(el('path', { d: d + 'L' + x(n - 1).toFixed(1) + ' ' + (pad.t + ih) + 'L' + x(0).toFixed(1) + ' ' + (pad.t + ih) + 'Z', fill: 'url(#ppg)' }));
            svg.appendChild(el('path', { d: d, class: 'pp-line' }));
        }

        var cross = el('line', { y1: pad.t, y2: pad.t + ih, class: 'pp-cross', visibility: 'hidden' });
        var dot = el('circle', { r: 5, class: 'pp-dot', visibility: 'hidden' });
        svg.appendChild(cross); svg.appendChild(dot);
        var hit = el('rect', { x: pad.l, y: pad.t, width: iw, height: ih, fill: 'transparent' });
        svg.appendChild(hit);
        box.appendChild(svg);
        var tip = document.createElement('div');
        tip.className = 'pp-tip'; tip.hidden = true;
        box.appendChild(tip);

        function show(clientX) {
            var r = svg.getBoundingClientRect();
            var px = (clientX - r.left) * (W / r.width);
            var i = bars ? Math.floor((px - pad.l) / (iw / n)) : Math.round((px - pad.l) / (iw / (n - 1)));
            i = Math.max(0, Math.min(n - 1, i));
            var cx = x(i), cy = y(pts[i][1]);
            cross.setAttribute('x1', cx); cross.setAttribute('x2', cx); cross.setAttribute('visibility', 'visible');
            dot.setAttribute('cx', cx); dot.setAttribute('cy', cy); dot.setAttribute('visibility', 'visible');
            var prev = i > 0 ? pts[i - 1][1] : null;
            tip.innerHTML = '<small>' + day(pts[i][0], true) + '</small><strong>' + money(pts[i][1]) + '</strong><span>' + LABEL[metric]
                + (prev ? pctHtml((pts[i][1] - prev) / prev * 100).replace(' · ', ' ') : '') + '</span>';
            tip.hidden = false;
            var left = cx / W * r.width;
            tip.style.left = Math.min(Math.max(left, 70), r.width - 70) + 'px';
            tip.style.top = Math.max(cy / H * r.height - 12, 8) + 'px';
        }
        function hide() { cross.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden'); tip.hidden = true; }
        hit.addEventListener('pointermove', function (e) { show(e.clientX); });
        hit.addEventListener('pointerdown', function (e) { show(e.clientX); });
        hit.addEventListener('pointerleave', hide);
    }

    metricEl.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-m]');
        if (!b || b.disabled) return;
        metric = b.getAttribute('data-m');
        metricEl.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
        draw();
    });
    rangeEl.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-r]');
        if (!b) return;
        range = parseInt(b.getAttribute('data-r'), 10);
        rangeEl.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
        draw();
    });

    fetch('/api/platform-history.php?slug=' + encodeURIComponent(root.getAttribute('data-slug')))
        .then(function (r) { return r.json(); })
        .then(function (d) {
            data = d;
            var first = null;
            metricEl.querySelectorAll('button').forEach(function (b) {
                var has = (d[b.getAttribute('data-m')] || []).length > 1;
                b.hidden = !has;
                if (has && !first) first = b;
            });
            if (!first) { box.innerHTML = '<div class="pp-chart-empty">DefiLlama has no history for this platform yet.</div>'; sum.textContent = ''; return; }
            metric = first.getAttribute('data-m');
            metricEl.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === first); });
            draw();
            var t;
            window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(draw, 150); });
        })
        .catch(function () { box.innerHTML = '<div class="pp-chart-empty">The chart could not be loaded. Please refresh the page.</div>'; sum.textContent = ''; });
})();
