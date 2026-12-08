/* Visitor tracking (Admin → Analytics) + shows the signed-in member in the site header. Loaded on every public page. */
(function () {
    'use strict';
    try {
        var p = new URLSearchParams(location.search);
        var data = {
            p: (location.pathname + location.search).slice(0, 500),
            t: (document.title || '').slice(0, 250),
            r: (document.referrer || '').slice(0, 500),
            us: p.get('utm_source') || '', um: p.get('utm_medium') || '', uc: p.get('utm_campaign') || '', ut: p.get('utm_term') || '',
            gc: p.has('gclid') ? 1 : 0, fc: p.has('fbclid') ? 1 : 0,
            sw: screen.width || 0, sh: screen.height || 0,
            l: (navigator.language || '').slice(0, 20)
        };
        fetch('/api/track.php', { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) { if (j && j.user) showUser(j.user); })
            .catch(function () {});
    } catch (e) { /* tracking never breaks the page */ }

    // Replace the header "Sign in" button with the member's name + dashboard link
    window.SPHShowUser = showUser;
    function showUser(u) {
        window.SPH_USER = u;
        document.querySelectorAll('a[href="/user/login.php"]').forEach(function (a) {
            if (a.closest('form')) return;
            a.href = '/user/account.php';
            a.title = 'My dashboard';
            var first = String(u.name || '').split(' ')[0] || 'Account';
            a.textContent = '';
            var av;
            if (u.avatar) { av = document.createElement('img'); av.src = u.avatar; av.alt = ''; av.referrerPolicy = 'no-referrer'; }
            else { av = document.createElement('span'); av.textContent = first.charAt(0).toUpperCase(); }
            av.style.cssText = 'width:24px;height:24px;border-radius:50%;margin-right:8px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.2);font-size:12px;font-weight:700;object-fit:cover';
            a.appendChild(av);
            a.appendChild(document.createTextNode(first));
            a.style.paddingLeft = '14px'; a.style.paddingRight = '16px';
        });
    }
})();
