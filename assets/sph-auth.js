/*
 * Sign-in pop-up used on review and forum pages. Nothing is asked up front: when a guest submits a review or a
 * comment, SPHAuth.require() opens this pop-up — email first, then "sign in" for existing members or
 * "create account" for new ones (or Continue with Google). After that the original action continues.
 *   SPHAuth.state()                       -> Promise<{signed_in, user, csrf, google}>
 *   SPHAuth.require({reason, onGoogle})   -> Promise<state> once the visitor is signed in
 */
(function () {
    'use strict';
    if (window.SPHAuth) return;
    var API = '/api/auth.php';
    var cached = null;

    (function css() {
        if (document.querySelector('link[data-sph-auth]')) return;
        var l = document.createElement('link');
        l.rel = 'stylesheet'; l.href = '/assets/sph-auth.css?v=3'; l.setAttribute('data-sph-auth', '1');
        document.head.appendChild(l);
    })();

    function state(refresh) {
        if (cached && !refresh) return Promise.resolve(cached);
        return fetch(API, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { cached = d; return d; });
    }
    function post(fields) {
        var fd = new FormData();
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        fd.append('csrf', cached ? cached.csrf : '');
        return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    var GOOGLE_SVG = '<svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.3 0-9.7-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>';

    function require(opts) {
        opts = opts || {};
        return state(true).then(function (s) {
            if (s.signed_in) return s;
            return new Promise(function (resolve) { open(opts, resolve); });
        });
    }

    function open(opts, resolve) {
        var wrap = document.createElement('div');
        wrap.className = 'sa-wrap';
        wrap.innerHTML = '<div class="sa-backdrop" data-close></div><div class="sa-box" role="dialog" aria-modal="true" aria-labelledby="sa-title">'
            + '<button type="button" class="sa-x" data-close aria-label="Close">×</button><div class="sa-body"></div></div>';
        document.body.appendChild(wrap);
        document.documentElement.classList.add('sa-lock');
        var body = wrap.querySelector('.sa-body');
        var lastFocus = document.activeElement;
        var email = '';

        function close() {
            wrap.remove();
            document.documentElement.classList.remove('sa-lock');
            document.removeEventListener('keydown', onKey);
            if (lastFocus && lastFocus.focus) lastFocus.focus();
        }
        function onKey(e) { if (e.key === 'Escape') close(); }
        document.addEventListener('keydown', onKey);
        wrap.addEventListener('click', function (e) { if (e.target.hasAttribute('data-close')) close(); });

        function googleBtn() {
            if (!cached || !cached.google) return '';
            return '<a class="sa-google" href="#" data-google>' + GOOGLE_SVG + '<span>Continue with Google</span></a><div class="sa-or"><span>or use your email</span></div>';
        }
        function bindGoogle() {
            var g = body.querySelector('[data-google]');
            if (!g) return;
            g.addEventListener('click', function (e) {
                e.preventDefault();
                if (opts.onGoogle) { try { opts.onGoogle(); } catch (err) { /* ignore */ } }
                var next = location.pathname + location.search + (opts.hash || '');
                location.href = '/user/google.php?next=' + encodeURIComponent(next);
            });
        }
        function err(msg) {
            var e = body.querySelector('.sa-err');
            e.textContent = msg || ''; e.hidden = !msg;
        }
        function busy(btn, on) { btn.disabled = on; btn.classList.toggle('busy', on); }
        function done() {
            state(true).then(function (s) {
                if (s.user && window.SPHShowUser) window.SPHShowUser(s.user);
                body.innerHTML = '<div class="sa-done"><i class="fa-solid fa-circle-check"></i><h3>You are signed in</h3><p>' + esc(opts.doneText || 'Finishing your post…') + '</p></div>';
                setTimeout(function () { close(); resolve(s); }, 650);
            });
        }

        function stepEmail() {
            body.innerHTML = '<span class="sa-ic"><i class="fa-solid fa-user-plus"></i></span>'
                + '<h3 id="sa-title">' + esc(opts.reason || 'Sign in to continue') + '</h3>'
                + '<p class="sa-sub">Your text is kept — it is posted as soon as you are signed in.</p>'
                + googleBtn()
                + '<form class="sa-form" novalidate><label><span>Email address</span><input type="email" name="email" autocomplete="email" required value="' + esc(email) + '" placeholder="you@example.com"></label>'
                + '<p class="sa-err" role="alert" hidden></p><button type="submit" class="sa-btn">Continue <i class="fa-solid fa-arrow-right"></i></button></form>'
                + '<p class="sa-fine">New here? We will create your free account in the next step.</p>';
            bindGoogle();
            var f = body.querySelector('form');
            setTimeout(function () { f.email.focus(); }, 30);
            f.addEventListener('submit', function (e) {
                e.preventDefault();
                email = f.email.value.trim();
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return err('Please enter a valid email address.');
                var b = f.querySelector('button'); busy(b, true);
                post({ action: 'check', email: email }).then(function (r) {
                    busy(b, false);
                    if (!r.ok) return err(r.error);
                    if (r.exists && r.google_only) stepGoogleOnly();
                    else if (r.exists) stepLogin();
                    else stepRegister();
                }).catch(function () { busy(b, false); err('Network error. Please try again.'); });
            });
        }
        function back() { var a = body.querySelector('[data-back]'); if (a) a.addEventListener('click', function (e) { e.preventDefault(); stepEmail(); }); }

        function stepLogin() {
            body.innerHTML = '<span class="sa-ic"><i class="fa-solid fa-lock"></i></span><h3 id="sa-title">Welcome back</h3>'
                + '<p class="sa-sub">Sign in as <b>' + esc(email) + '</b> · <a href="#" data-back>change</a></p>'
                + '<form class="sa-form" novalidate><label><span>Password</span><input type="password" name="password" autocomplete="current-password" required></label>'
                + '<p class="sa-err" role="alert" hidden></p><button type="submit" class="sa-btn">Sign in &amp; post <i class="fa-solid fa-arrow-right"></i></button></form>'
                + '<p class="sa-fine"><a href="/user/forgot.php" target="_blank" rel="noopener">Forgot your password?</a></p>';
            back();
            var f = body.querySelector('form');
            setTimeout(function () { f.password.focus(); }, 30);
            f.addEventListener('submit', function (e) {
                e.preventDefault();
                var b = f.querySelector('button'); busy(b, true);
                post({ action: 'login', email: email, password: f.password.value }).then(function (r) {
                    busy(b, false);
                    if (!r.ok) return err(r.error);
                    cached = r; done();
                }).catch(function () { busy(b, false); err('Network error. Please try again.'); });
            });
        }
        function stepGoogleOnly() {
            body.innerHTML = '<span class="sa-ic"><i class="fa-brands fa-google"></i></span><h3 id="sa-title">Sign in with Google</h3>'
                + '<p class="sa-sub"><b>' + esc(email) + '</b> uses Google to sign in · <a href="#" data-back>change</a></p>' + googleBtn().replace(/<div class="sa-or">.*<\/div>$/, '');
            back(); bindGoogle();
        }
        function stepRegister() {
            body.innerHTML = '<span class="sa-ic"><i class="fa-solid fa-wand-magic-sparkles"></i></span><h3 id="sa-title">Create your free account</h3>'
                + '<p class="sa-sub">For <b>' + esc(email) + '</b> · <a href="#" data-back>change</a></p>'
                + '<form class="sa-form" novalidate><div class="sa-hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>'
                + '<label><span>Your name</span><input type="text" name="name" autocomplete="name" maxlength="100" required placeholder="e.g. Rahul Sharma"></label>'
                + '<label><span>Choose a password</span><input type="password" name="password" autocomplete="new-password" minlength="8" required placeholder="At least 8 characters"></label>'
                + '<label class="sa-check"><input type="checkbox" name="updates" value="1"> Send me occasional market research updates</label>'
                + '<p class="sa-err" role="alert" hidden></p><button type="submit" class="sa-btn">Create account &amp; post <i class="fa-solid fa-arrow-right"></i></button></form>'
                + '<p class="sa-fine">Only your first name and last initial are shown publicly. We will email you a link to confirm your address.</p>';
            back();
            var f = body.querySelector('form');
            setTimeout(function () { f.elements.namedItem('name').focus(); }, 30);
            f.addEventListener('submit', function (e) {
                e.preventDefault();
                if (f.elements.namedItem('name').value.trim().length < 2) return err('Please enter your name.');
                if (f.password.value.length < 8) return err('Password must be at least 8 characters.');
                var b = f.querySelector('button'); busy(b, true);
                post({ action: 'register', email: email, name: f.elements.namedItem('name').value.trim(), password: f.password.value, website: f.website.value, updates: f.updates.checked ? '1' : '' }).then(function (r) {
                    busy(b, false);
                    if (!r.ok) return err(r.error);
                    cached = r; done();
                }).catch(function () { busy(b, false); err('Network error. Please try again.'); });
            });
        }
        stepEmail();
    }

    window.SPHAuth = { state: state, require: require };
})();
