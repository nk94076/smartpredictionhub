/*
 * Reviews (/reviews hub + review pages + platform pages): sorting, member reviews, top-5 sidebar,
 * "all reviews" drawer and the right-side "Write a review" drawer. Guests can write first; they are asked to
 * sign in / register only when they press Publish (assets/sph-auth.js). Data: /api/reviews.php.
 */
(function () {
    'use strict';

    // ---------- /reviews: sort cards
    var sortBar = document.getElementById('rv-sort');
    var grid = document.getElementById('rv-grid');
    if (sortBar && grid) {
        sortBar.addEventListener('click', function (e) {
            var b = e.target.closest('button[data-sort]');
            if (!b) return;
            var k = b.getAttribute('data-sort');
            sortBar.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
            Array.prototype.slice.call(grid.children)
                .sort(function (a, c) {
                    var d = parseFloat(c.getAttribute('data-' + k)) - parseFloat(a.getAttribute('data-' + k));
                    return d || parseFloat(c.getAttribute('data-score')) - parseFloat(a.getAttribute('data-score'));
                })
                .forEach(function (n) { grid.appendChild(n); });
        });
    }

    var box = document.getElementById('member-reviews');
    var topBox = document.getElementById('rv-top');
    var host = box || topBox;
    if (!host) return;
    var slug = host.getAttribute('data-platform');
    var pname = host.getAttribute('data-name');
    var API = '/api/reviews.php';
    var DRAFT = 'sph_review_draft:' + slug;
    var list = document.getElementById('rv-list');
    var state = null;

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function stars(avg) {
        var o = '';
        for (var i = 1; i <= 5; i++) o += '<i class="' + (avg >= i ? 'fa-solid fa-star' : (avg >= i - 0.5 ? 'fa-solid fa-star-half-stroke' : 'fa-regular fa-star')) + '"></i>';
        return o;
    }
    function initials(n) { var w = String(n).trim().split(/\s+/); return (w[0] || '?').charAt(0).toUpperCase() + (w[1] ? w[1].charAt(0).toUpperCase() : ''); }
    function item(r, compact) {
        var body = compact && r.body.length > 160 ? r.body.slice(0, 157) + '…' : r.body;
        return '<article class="rv-item' + (compact ? ' compact' : '') + '"><span class="rv-av">' + esc(initials(r.name)) + '</span><div class="rv-item-main">'
            + '<div class="rv-item-head"><strong>' + esc(r.name) + '</strong><span class="rv-verified"><i class="fa-solid fa-circle-check"></i> Member</span><time>' + esc(r.date) + '</time></div>'
            + '<span class="pp-stars">' + stars(r.rating) + '</span>'
            + (r.title ? '<h4>' + esc(r.title) + '</h4>' : '')
            + '<p>' + esc(body).replace(/\n/g, '<br>') + '</p></div></article>';
    }
    function emptyHtml() {
        return '<div class="rv-empty"><i class="fa-regular fa-comments"></i><p>No member reviews yet. Have you used ' + esc(pname) + '? Be the first to share your experience.</p>'
            + '<button type="button" class="pp-btn primary" data-write-review><i class="fa-regular fa-pen-to-square"></i> Write the first review</button></div>';
    }

    // ---------- drawers
    function drawer(title, html) {
        var w = document.createElement('div');
        w.className = 'dr-wrap';
        w.innerHTML = '<div class="dr-backdrop" data-dclose></div><aside class="dr-panel" role="dialog" aria-modal="true" aria-label="' + esc(title) + '">'
            + '<div class="dr-head"><h3>' + esc(title) + '</h3><button type="button" class="sa-x" data-dclose aria-label="Close">×</button></div><div class="dr-body">' + html + '</div></aside>';
        document.body.appendChild(w);
        document.documentElement.classList.add('sa-lock');
        function close() { w.remove(); document.documentElement.classList.remove('sa-lock'); document.removeEventListener('keydown', key); }
        function key(e) { if (e.key === 'Escape' && !document.querySelector('.sa-wrap')) close(); }
        document.addEventListener('keydown', key);
        w.addEventListener('click', function (e) { if (e.target.hasAttribute('data-dclose')) close(); });
        return { el: w, body: w.querySelector('.dr-body'), close: close };
    }

    function openAll() {
        if (!state) return;
        var d = drawer('All ' + pname + ' reviews (' + state.stats.count + ')', '<div class="rv-sum dr-sum">' + summaryHtml() + '</div><div class="rv-list">'
            + (state.reviews.length ? state.reviews.map(function (r) { return item(r, false); }).join('') : emptyHtml()) + '</div>'
            + '<button type="button" class="pp-btn primary block" data-write-review><i class="fa-regular fa-pen-to-square"></i> Write a review</button>');
        d.body.addEventListener('click', function (e) { if (e.target.closest('[data-write-review]')) { d.close(); openWrite(); } });
    }

    function openWrite(draft, autoSubmit) {
        var me = state ? state.me : { signed_in: false };
        var r = draft || (me.review ? { rating: me.review.rating, title: me.review.title, body: me.review.body } : { rating: 0, title: '', body: '' });
        var starsHtml = '';
        for (var i = 5; i >= 1; i--) starsHtml += '<input type="radio" name="rating" id="dvs' + i + '" value="' + i + '"' + (+r.rating === i ? ' checked' : '') + '><label for="dvs' + i + '" title="' + i + ' star' + (i > 1 ? 's' : '') + '"><i class="fa-solid fa-star"></i></label>';
        var status = '';
        if (me.review && !draft) {
            var rv = me.review;
            status = '<div class="rv-msg ' + (rv.status === 'revoked' ? 'err' : 'ok') + '">' + esc(rv.status === 'published' ? 'Your review is live. You can update it here.'
                : rv.status === 'pending' ? 'Your review is waiting for approval.' : 'Your review was removed by our team' + (rv.revoke_reason ? ': ' + rv.revoke_reason : '') + '. Edit and save it to send it for another check.') + '</div>';
        }
        var d = drawer(me.review ? 'Edit your ' + pname + ' review' : 'Review ' + pname,
            status + '<form class="rv-form" novalidate>'
            + (me.signed_in ? '<p class="rv-as">Posting as <strong>' + esc(me.name) + '</strong></p>' : '<p class="rv-as">Write your review — you can sign in or create a free account when you publish.</p>')
            + '<div class="rv-field"><span class="rv-label">Your rating</span><div class="rv-star-input">' + starsHtml + '</div></div>'
            + '<label class="rv-field"><span class="rv-label">Title <small>optional</small></span><input type="text" name="title" maxlength="120" value="' + esc(r.title) + '" placeholder="Sum up your experience"></label>'
            + '<label class="rv-field"><span class="rv-label">Your review <small><span data-count>0</span>/800</small></span><textarea name="body" rows="8" maxlength="800" placeholder="Fees, deposits, withdrawals, markets, support… What should other traders know?">' + esc(r.body) + '</textarea></label>'
            + '<label class="rv-check"><input type="checkbox" name="own"' + (me.review || draft ? ' checked' : '') + '> This review is based on my own experience.</label>'
            + '<div class="rv-msg err" data-err hidden></div>'
            + '<div class="rv-form-foot"><button type="submit" class="pp-btn primary">' + (me.review ? 'Update my review' : 'Publish review') + ' <i class="fa-solid fa-arrow-right"></i></button>'
            + (me.review ? '<button type="button" class="rv-del">Delete my review</button>' : '')
            + '</div><p class="rv-note">' + (state && state.require_approval ? 'Reviews appear after a quick check by our team.' : 'Your review goes live right away.')
            + ' Only your first name and last initial are shown.</p></form>');
        var form = d.body.querySelector('form');
        var ta = form.elements.body;
        var cnt = form.querySelector('[data-count]');
        function upd() { cnt.textContent = ta.value.length; }
        ta.addEventListener('input', upd); upd();
        function fail(m) { var e = form.querySelector('[data-err]'); e.textContent = m; e.hidden = !m; }
        function values() {
            return { rating: (form.querySelector('input[name=rating]:checked') || {}).value || 0, title: form.elements.title.value.trim(), body: ta.value.trim() };
        }
        function submit() {
            var v = values();
            if (!+v.rating) return fail('Please choose a star rating.');
            if (v.body.length < 20) return fail('Please write at least 20 characters about your experience.');
            if (!form.elements.own.checked) return fail('Please confirm the review is based on your own experience.');
            fail('');
            var btn = form.querySelector('button[type=submit]');
            var save = function () { try { sessionStorage.setItem(DRAFT, JSON.stringify(v)); } catch (e) { /* private mode */ } };
            save(); // kept until it is posted
            btn.disabled = true;
            window.SPHAuth.require({ reason: 'Sign in to publish your review', onGoogle: save, hash: '#write-review', doneText: 'Publishing your review…' })
                .then(function () { return load(); })
                .then(function () { return send({ action: 'save', platform: slug, rating: v.rating, title: v.title, body: v.body }); })
                .then(function (j) {
                    btn.disabled = false;
                    if (!j.ok) return fail(j.error || 'Something went wrong. Please try again.');
                    try { sessionStorage.removeItem(DRAFT); } catch (e) { /* ignore */ }
                    d.close();
                    load(j.message || 'Thanks! Your review was saved.');
                })
                .catch(function () { btn.disabled = false; fail('Network error. Please try again.'); });
        }
        form.addEventListener('submit', function (e) { e.preventDefault(); submit(); });
        var del = form.querySelector('.rv-del');
        if (del) del.addEventListener('click', function () {
            if (!confirm('Delete your ' + pname + ' review?')) return;
            send({ action: 'delete', platform: slug }).then(function (j) { d.close(); load(j.ok ? 'Your review was deleted.' : j.error); });
        });
        if (me.admin_view) { form.querySelector('button[type=submit]').disabled = true; fail('You are viewing this account as an admin — reviews cannot be posted.'); }
        if (autoSubmit) setTimeout(submit, 200);
        setTimeout(function () { (form.querySelector('input[name=rating]:checked') ? ta : form.querySelector('.rv-star-input label')).focus(); }, 80);
    }

    function send(fields) {
        var fd = new FormData();
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        fd.append('csrf', state.csrf);
        return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }

    // ---------- render
    function summaryHtml() {
        var s = state.stats, has = s.count > 0, dist = '';
        [5, 4, 3, 2, 1].forEach(function (n) {
            var c = (s.dist && s.dist[n]) || 0, pct = s.count ? Math.round(c / s.count * 100) : 0;
            dist += '<div class="rv-dist-row"><span>' + n + ' <i class="fa-solid fa-star"></i></span><i><b style="width:' + pct + '%"></b></i><em>' + c + '</em></div>';
        });
        return '<div class="rv-sum-score"><strong>' + (has ? s.avg.toFixed(1) : '–') + '</strong><span class="pp-stars">' + stars(has ? s.avg : 0) + '</span><small>'
            + s.count + (s.count === 1 ? ' review' : ' reviews') + '</small></div><div class="rv-dist">' + dist + '</div>';
    }
    function toast(msg) {
        if (!msg) return;
        var t = document.createElement('div');
        t.className = 'rv-toast'; t.setAttribute('role', 'status'); t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(function () { t.classList.add('out'); }, 3200);
        setTimeout(function () { t.remove(); }, 3800);
    }
    function render(flash) {
        var s = state.stats, has = s.count > 0;
        var sum = document.getElementById('rv-sum');
        if (sum) sum.innerHTML = summaryHtml();
        var hero = document.getElementById('rv-hero-rating');
        if (hero) hero.innerHTML = '<span class="pp-stars">' + stars(has ? s.avg : 0) + '</span><b>' + (has ? s.avg.toFixed(1) : '–') + '</b><a href="#member-reviews">'
            + (has ? s.count + ' member review' + (s.count === 1 ? '' : 's') : 'No member reviews yet') + '</a>';
        if (list) {
            list.innerHTML = state.reviews.length ? state.reviews.slice(0, 6).map(function (r) { return item(r, false); }).join('')
                + (state.reviews.length > 6 ? '<button type="button" class="pp-btn block" data-all-reviews>Show all ' + state.reviews.length + ' reviews</button>' : '') : emptyHtml();
        }
        if (topBox) {
            var top = state.reviews.slice().sort(function (a, b) { return (b.rating - a.rating) || (b.body.length - a.body.length); }).slice(0, 5);
            topBox.querySelector('[data-top-list]').innerHTML = top.length ? top.map(function (r) { return item(r, true); }).join('')
                : '<p class="muted">No reviews yet — be the first.</p>';
            var all = topBox.querySelector('[data-all-reviews]');
            if (all) { all.hidden = !state.reviews.length; all.innerHTML = 'All reviews (' + state.reviews.length + ') <i class="fa-solid fa-arrow-right"></i>'; }
            var cnt = topBox.querySelector('[data-top-count]');
            if (cnt) cnt.textContent = has ? s.avg.toFixed(1) + ' ★ · ' + s.count + (s.count === 1 ? ' review' : ' reviews') : '';
        }
        var mine = document.querySelectorAll('[data-write-label]');
        mine.forEach(function (b) { b.textContent = state.me.review ? 'Edit my review' : 'Write a review'; });
        toast(flash);
    }

    function load(flash) {
        return fetch(API + '?platform=' + encodeURIComponent(slug), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) return;
                state = d;
                render(flash);
                return d;
            })
            .catch(function () { if (list) list.innerHTML = '<p class="muted">Reviews could not be loaded. Please refresh the page.</p>'; });
    }

    document.addEventListener('click', function (e) {
        var w = e.target.closest('[data-write-review]');
        if (w) { e.preventDefault(); if (state) openWrite(); return; }
        var a = e.target.closest('[data-all-reviews]');
        if (a) { e.preventDefault(); openAll(); }
    });

    load().then(function () {
        // back from Google sign-in (or a page reload) with an unsent review: post it now
        var draft = null;
        try { draft = JSON.parse(sessionStorage.getItem(DRAFT) || 'null'); } catch (e) { draft = null; }
        if (draft && state && state.me.signed_in) openWrite(draft, true);
        else if (location.hash === '#write-review' && box) openWrite(draft || undefined);
    });
})();
