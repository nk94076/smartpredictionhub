/*
 * Live user reviews on the platform review pages (/reviews, /reviews/<platform>-reviews).
 * page.php adds this script with data-platform="<slug>". Data comes from /api/reviews.php.
 *  - hero rating + "Write a review" summary show the real average and count
 *  - "What readers say" slider shows real published reviews
 *  - the review form posts for signed-in members; visitors get a sign-in / register prompt
 */
(function () {
    'use strict';
    var me = document.currentScript;
    var slug = me && me.getAttribute('data-platform');
    if (!slug) return;
    var API = '/api/reviews.php';
    var state = null;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function starsHtml(avg) {
        var out = '';
        for (var i = 1; i <= 5; i++) {
            var cls = avg >= i ? 'fa-solid fa-star' : (avg >= i - 0.5 ? 'fa-solid fa-star-half-stroke' : 'fa-regular fa-star');
            out += '<i class="' + cls + '"></i>';
        }
        return out;
    }
    function $(sel, root) { return (root || document).querySelector(sel); }

    /* ---------- rating summaries ---------- */
    function renderStats(d) {
        var s = d.stats, has = s.count > 0;
        var avg = has ? s.avg.toFixed(1) : '–';
        var countText = has ? s.count + (s.count === 1 ? ' Review' : ' Reviews') : 'No reviews yet';

        var hero = $('.hero-review-rating');
        if (hero) {
            var hs = $('.hero-review-stars', hero); if (hs) hs.innerHTML = starsHtml(has ? s.avg : 0);
            var hb = $('strong', hero); if (hb) hb.textContent = avg;
            var hc = $('span', hero); if (hc) hc.textContent = countText;
        }
        var box = $('.review-summary-box');
        if (box) {
            var bs = $('.review-summary-score strong', box); if (bs) bs.textContent = avg;
            var st = $('.review-summary-stars', box); if (st) st.innerHTML = starsHtml(has ? s.avg : 0);
            var bp = box.querySelector('div:last-child > p'); if (bp) bp.textContent = has
                ? 'Based on ' + s.count + ' reader review' + (s.count === 1 ? '' : 's')
                : 'No reader reviews yet — be the first';
        }
        // the designed review pages were copied from the Kalshi page: name the right platform in the review texts
        var intro = $('.write-review-intro > p');
        if (intro) intro.textContent = 'Have you used ' + d.platform.name + '? Share your experience to help other readers understand what the platform is really like.';
        document.querySelectorAll('.review-trust-points span').forEach(function (sp) {
            if (/checked before publishing/i.test(sp.textContent)) {
                sp.textContent = d.require_approval ? 'Reviews are checked before publishing' : 'Only registered members can post reviews';
            }
        });
        var note = $('.review-submit-note');
        if (note) note.textContent = d.require_approval
            ? 'Your review will appear after a quick check by our team.'
            : 'Your review goes live right away. You can edit or delete it later.';
    }

    /* ---------- reader reviews slider ---------- */
    function renderReviews(d) {
        var sw = $('.readerReviewsSwiper');
        var wrap = sw && $('.swiper-wrapper', sw);
        if (!wrap) return;
        var h2 = $('.reader-reviews-heading h2'); if (h2) h2.textContent = 'What readers say about ' + d.platform.name;
        var html = '';
        d.reviews.forEach(function (r) {
            var avatar = 'https://ui-avatars.com/api/?name=' + encodeURIComponent(r.name) + '&background=F1EDFF&color=5547F5';
            html += '<div class="swiper-slide"><article class="reader-review-card">'
                + '<div class="reader-review-top"><div class="reader-review-user"><img src="' + esc(avatar) + '" alt="" loading="lazy">'
                + '<div><strong>' + esc(r.name) + '</strong><span>' + esc(d.platform.name) + ' user</span></div></div>'
                + '<span class="reader-verified"><i class="fa-solid fa-circle-check"></i> Member</span></div>'
                + '<div class="reader-card-rating"><div class="reader-card-stars">' + starsHtml(r.rating) + '</div><strong>' + r.rating.toFixed(1) + '</strong></div>'
                + (r.title ? '<h3>' + esc(r.title) + '</h3>' : '')
                + '<p>' + esc(r.body).replace(/\n/g, '<br>') + '</p>'
                + '<div class="reader-review-bottom"><span><i class="fa-regular fa-calendar"></i> ' + esc(r.date) + '</span>'
                + '<span class="reader-platform-tag">' + esc(d.platform.name) + '</span></div>'
                + '</article></div>';
        });
        if (!d.reviews.length) {
            html = '<div class="swiper-slide"><article class="reader-review-card" style="text-align:center;justify-content:center">'
                + '<h3>No reviews yet</h3><p>Have you used ' + esc(d.platform.name) + '? Be the first member to share your experience.</p>'
                + '<p style="margin-top:14px"><a href="#write-review" style="color:#5547F5;font-weight:700">Write the first review →</a></p>'
                + '</article></div>';
        }
        wrap.innerHTML = html;
        if (sw.swiper) { sw.swiper.update(); sw.swiper.slideTo(0, 0); }
    }

    /* ---------- write-a-review form ---------- */
    function msgBox(card) {
        var b = $('.sph-review-msg', card);
        if (!b) {
            b = document.createElement('div');
            b.className = 'sph-review-msg';
            b.setAttribute('role', 'status');
            b.style.cssText = 'display:none;margin:0 0 16px;padding:12px 14px;border-radius:10px;font-size:15px;line-height:1.5';
            card.insertBefore(b, card.firstChild);
        }
        return b;
    }
    function showMsg(card, text, ok) {
        var b = msgBox(card);
        b.style.display = text ? 'block' : 'none';
        b.style.background = ok ? '#ECFDF5' : '#FFF1F2';
        b.style.color = ok ? '#047857' : '#BE123C';
        b.style.border = '1px solid ' + (ok ? '#A7F3D0' : '#FFE0E5');
        b.textContent = text || '';
    }

    function setRating(n) {
        var btn = document.querySelector('.review-star[data-rating="' + n + '"]');
        if (btn) btn.click();
    }

    function renderForm(d) {
        var card = $('.write-review-card');
        var form = $('#platformReviewForm');
        if (!card || !form) return;

        if (!d.me.signed_in) {
            card.innerHTML = '<div style="text-align:center;padding:18px 6px">'
                + '<div style="width:64px;height:64px;margin:0 auto 16px;border-radius:18px;display:grid;place-items:center;background:#F1EDFF;color:#5547F5;font-size:26px"><i class="fa-solid fa-user-lock"></i></div>'
                + '<h3 style="margin:0 0 8px;font-size:22px">Sign in to write a review</h3>'
                + '<p style="margin:0 auto 20px;max-width:380px;color:#6B6480;line-height:1.6">Only registered members can review ' + esc(d.platform.name) + '. It takes less than a minute to create a free account.</p>'
                + '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">'
                + '<a href="' + esc(d.login_url) + '" class="review-submit-btn" style="text-decoration:none">Sign in <i class="fa-solid fa-arrow-right"></i></a>'
                + '<a href="' + esc(d.register_url) + '" style="display:inline-flex;align-items:center;padding:0 20px;min-height:48px;border:1px solid #DED8EB;border-radius:10px;color:#17142E;font-weight:600;text-decoration:none">Create free account</a>'
                + '</div></div>';
            return;
        }

        // signed in: the account name is used, no name/email fields
        var grid = $('.review-form-grid', form);
        if (grid) {
            grid.querySelectorAll('input').forEach(function (i) { i.required = false; i.disabled = true; });
            grid.style.display = 'none';
            if (!$('.sph-posting-as', form)) {
                var p = document.createElement('p');
                p.className = 'sph-posting-as';
                p.style.cssText = 'margin:0 0 18px;color:#6B6480;font-size:15px';
                p.innerHTML = 'Posting as <strong style="color:#17142E">' + esc(d.me.name) + '</strong> · <a href="' + esc(d.dashboard_url) + '" style="color:#5547F5;font-weight:600">Manage my reviews</a>';
                grid.parentNode.insertBefore(p, grid);
            }
        }
        var r = d.me.review;
        var btn = $('.review-submit-btn', form);
        if (r) {
            setRating(r.rating);
            var t = $('#reviewTitle', form); if (t) t.value = r.title;
            var m = $('#reviewMessage', form); if (m) { m.value = r.body; m.dispatchEvent(new Event('input')); }
            if (btn) btn.innerHTML = 'Update my review <i class="fa-solid fa-arrow-right"></i>';
            var info = r.status === 'published' ? 'Your review is live. Change it below and save to update it.'
                : r.status === 'pending' ? 'Your review is waiting for approval. You can still change it.'
                : 'Your review was removed by our team' + (r.revoke_reason ? ': ' + r.revoke_reason : '') + '. Edit and save it to send it for another check.';
            showMsg(card, info, r.status !== 'revoked');
            if (!$('.sph-delete-review', form)) {
                var del = document.createElement('button');
                del.type = 'button';
                del.className = 'sph-delete-review';
                del.textContent = 'Delete my review';
                del.style.cssText = 'border:0;background:none;color:#BE123C;font-weight:600;cursor:pointer;padding:6px 0;font-size:15px';
                del.addEventListener('click', function () {
                    if (!confirm('Delete your ' + d.platform.name + ' review?')) return;
                    post({ action: 'delete', platform: slug }, card);
                });
                var row = $('.review-submit-row', form);
                if (row) row.appendChild(del);
            }
        }
        if (d.me.admin_view && btn) {
            btn.disabled = true;
            showMsg(card, 'You are viewing this account as an admin — reviews cannot be posted for the user.', false);
        }
    }

    function post(fields, card) {
        var fd = new FormData();
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        fd.append('csrf', state.csrf);
        return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (j) {
                if (!j.ok) { showMsg(card, j.error || 'Something went wrong. Please try again.', false); return; }
                if (fields.action === 'delete') {
                    try { sessionStorage.setItem('sph_review_msg', j.message); } catch (err) {}
                    location.hash = 'write-review';
                    location.reload();
                    return;
                }
                load().then(function () { showMsg($('.write-review-card'), j.message, true); });
            })
            .catch(function () { showMsg(card, 'Network error. Please try again.', false); });
    }

    // Runs before the demo handler in /assets/review.js (capture phase on document)
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.id !== 'platformReviewForm' || !state) return;
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        var card = $('.write-review-card');
        if (!state.me.signed_in) { location.href = state.login_url; return; }
        var rating = parseInt(($('#reviewRating') || {}).value || '0', 10);
        var body = (($('#reviewMessage') || {}).value || '').trim();
        var agree = form.querySelector('.review-check input[type=checkbox]');
        if (!rating) { showMsg(card, 'Please choose a star rating.', false); return; }
        if (body.length < 20) { showMsg(card, 'Please write at least 20 characters about your experience.', false); return; }
        if (agree && !agree.checked) { showMsg(card, 'Please confirm the review is based on your own experience.', false); return; }
        var btn = $('.review-submit-btn', form);
        if (btn) btn.disabled = true;
        post({ action: 'save', platform: slug, rating: rating, title: (($('#reviewTitle') || {}).value || '').trim(), body: body }, card)
            .then(function () { if (btn) btn.disabled = false; });
    }, true);

    function load() {
        return fetch(API + '?platform=' + encodeURIComponent(slug), { credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (d) {
                if (!d.ok) return;
                state = d;
                renderStats(d);
                renderReviews(d);
                renderForm(d);
                var flash = null;
                try { flash = sessionStorage.getItem('sph_review_msg'); sessionStorage.removeItem('sph_review_msg'); } catch (err) {}
                if (flash) showMsg($('.write-review-card'), flash, true);
            })
            .catch(function () { /* page keeps working without live reviews */ });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', load);
    else load();
})();
