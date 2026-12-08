/* Reviews: /reviews sorting and, on a review page, live member reviews + the write/edit form (data: /api/reviews.php). */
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

    // ---------- review page: member reviews
    var box = document.getElementById('member-reviews');
    if (!box) return;
    var slug = box.getAttribute('data-platform');
    var pname = box.getAttribute('data-name');
    var API = '/api/reviews.php';
    var list = document.getElementById('rv-list');
    var formBox = document.getElementById('rv-form-box');
    var state = null;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }
    function stars(avg) {
        var o = '';
        for (var i = 1; i <= 5; i++) o += '<i class="' + (avg >= i ? 'fa-solid fa-star' : (avg >= i - 0.5 ? 'fa-solid fa-star-half-stroke' : 'fa-regular fa-star')) + '"></i>';
        return o;
    }
    function initials(n) { var w = String(n).trim().split(/\s+/); return (w[0] || '?').charAt(0).toUpperCase() + (w[1] ? w[1].charAt(0).toUpperCase() : ''); }

    function renderSummary(d) {
        var s = d.stats, has = s.count > 0;
        document.getElementById('rv-avg').textContent = has ? s.avg.toFixed(1) : '–';
        document.getElementById('rv-avg-stars').innerHTML = stars(has ? s.avg : 0);
        document.getElementById('rv-count').textContent = s.count + (s.count === 1 ? ' review' : ' reviews');
        var dist = '';
        [5, 4, 3, 2, 1].forEach(function (n) {
            var c = (s.dist && s.dist[n]) || 0, pct = s.count ? Math.round(c / s.count * 100) : 0;
            dist += '<div class="rv-dist-row"><span>' + n + ' <i class="fa-solid fa-star"></i></span><i><b style="width:' + pct + '%"></b></i><em>' + c + '</em></div>';
        });
        document.getElementById('rv-dist').innerHTML = dist;
        var hero = document.getElementById('rv-hero-rating');
        if (hero) hero.innerHTML = '<span class="pp-stars">' + stars(has ? s.avg : 0) + '</span><b>' + (has ? s.avg.toFixed(1) : '–') + '</b><a href="#member-reviews">'
            + (has ? s.count + ' member review' + (s.count === 1 ? '' : 's') : 'No member reviews yet') + '</a>';
    }

    function renderList(d) {
        if (!d.reviews.length) {
            list.innerHTML = '<div class="rv-empty"><i class="fa-regular fa-comments"></i><p>No member reviews yet. Have you used ' + esc(pname) + '? Be the first to share your experience.</p></div>';
            return;
        }
        list.innerHTML = d.reviews.map(function (r) {
            return '<article class="rv-item"><span class="rv-av">' + esc(initials(r.name)) + '</span><div class="rv-item-main">'
                + '<div class="rv-item-head"><strong>' + esc(r.name) + '</strong><span class="rv-verified"><i class="fa-solid fa-circle-check"></i> Member</span><time>' + esc(r.date) + '</time></div>'
                + '<span class="pp-stars">' + stars(r.rating) + '</span>'
                + (r.title ? '<h4>' + esc(r.title) + '</h4>' : '')
                + '<p>' + esc(r.body).replace(/\n/g, '<br>') + '</p></div></article>';
        }).join('');
    }

    function msg(text, ok) {
        var m = formBox.querySelector('.rv-msg');
        if (!m) { m = document.createElement('div'); m.className = 'rv-msg'; m.setAttribute('role', 'status'); formBox.insertBefore(m, formBox.firstChild); }
        m.className = 'rv-msg ' + (ok ? 'ok' : 'err');
        m.textContent = text;
        m.hidden = !text;
    }

    function renderForm(d) {
        if (!d.me.signed_in) {
            formBox.innerHTML = '<div class="rv-signin"><span><i class="fa-solid fa-user-lock"></i></span><div><strong>Sign in to write a review</strong>'
                + '<p>Only registered members can review ' + esc(pname) + '. Creating a free account takes less than a minute.</p></div>'
                + '<div class="rv-signin-btns"><a class="pp-btn primary" href="' + esc(d.login_url) + '">Sign in</a><a class="pp-btn" href="' + esc(d.register_url) + '">Create free account</a></div></div>';
            return;
        }
        var r = d.me.review || { rating: 0, title: '', body: '' };
        var starsHtml = '';
        for (var i = 5; i >= 1; i--) starsHtml += '<input type="radio" name="rating" id="rvs' + i + '" value="' + i + '"' + (r.rating === i ? ' checked' : '') + '><label for="rvs' + i + '" title="' + i + ' star' + (i > 1 ? 's' : '') + '"><i class="fa-solid fa-star"></i></label>';
        formBox.innerHTML = '<form class="rv-form" novalidate>'
            + '<p class="rv-as">Posting as <strong>' + esc(d.me.name) + '</strong> · <a href="' + esc(d.dashboard_url) + '">Manage my reviews</a></p>'
            + '<div class="rv-field"><span class="rv-label">Your rating</span><div class="rv-star-input">' + starsHtml + '</div></div>'
            + '<label class="rv-field"><span class="rv-label">Title <small>optional</small></span><input type="text" name="title" maxlength="120" value="' + esc(r.title) + '" placeholder="Sum up your experience"></label>'
            + '<label class="rv-field"><span class="rv-label">Your review <small>20–800 characters</small></span><textarea name="body" rows="5" maxlength="800" placeholder="Fees, deposits, withdrawals, markets, support…">' + esc(r.body) + '</textarea></label>'
            + '<label class="rv-check"><input type="checkbox" name="own"' + (d.me.review ? ' checked' : '') + '> This review is based on my own experience.</label>'
            + '<div class="rv-form-foot"><button type="submit" class="pp-btn primary">' + (d.me.review ? 'Update my review' : 'Publish review') + '</button>'
            + (d.me.review ? '<button type="button" class="rv-del">Delete my review</button>' : '')
            + '<span class="rv-note">' + (d.require_approval ? 'Reviews appear after a quick check by our team.' : 'Your review goes live right away.') + '</span></div></form>';
        if (d.me.review) {
            var rv = d.me.review;
            msg(rv.status === 'published' ? 'Your review is live. You can update it below.' : rv.status === 'pending' ? 'Your review is waiting for approval.'
                : 'Your review was removed by our team' + (rv.revoke_reason ? ': ' + rv.revoke_reason : '') + '. Edit and save it to send it for another check.', rv.status !== 'revoked');
        }
        if (d.me.admin_view) { formBox.querySelector('button[type=submit]').disabled = true; msg('You are viewing this account as an admin — reviews cannot be posted.', false); }
        var form = formBox.querySelector('form');
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var rating = (form.querySelector('input[name=rating]:checked') || {}).value;
            var body = form.elements.body.value.trim();
            if (!rating) return msg('Please choose a star rating.', false);
            if (body.length < 20) return msg('Please write at least 20 characters about your experience.', false);
            if (!form.elements.own.checked) return msg('Please confirm the review is based on your own experience.', false);
            post({ action: 'save', platform: slug, rating: rating, title: form.elements.title.value.trim(), body: body }, form.querySelector('button[type=submit]'));
        });
        var del = formBox.querySelector('.rv-del');
        if (del) del.addEventListener('click', function () {
            if (confirm('Delete your ' + pname + ' review?')) post({ action: 'delete', platform: slug }, del);
        });
    }

    function post(fields, btn) {
        var fd = new FormData();
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        fd.append('csrf', state.csrf);
        if (btn) btn.disabled = true;
        fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (btn) btn.disabled = false;
                if (!j.ok) return msg(j.error || 'Something went wrong. Please try again.', false);
                load(j.message);
            })
            .catch(function () { if (btn) btn.disabled = false; msg('Network error. Please try again.', false); });
    }

    function load(flash) {
        return fetch(API + '?platform=' + encodeURIComponent(slug), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) return;
                state = d;
                renderSummary(d);
                renderList(d);
                renderForm(d);
                if (flash) msg(flash, true);
            })
            .catch(function () { list.innerHTML = '<p class="muted">Reviews could not be loaded. Please refresh the page.</p>'; });
    }
    load();
})();
