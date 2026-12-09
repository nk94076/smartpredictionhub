/* Newsletter forms ("Stay informed", email + Subscribe) → /api/subscribe.php */
(function () {
  function isSubscribeForm(f) {
    if (!f || f.tagName !== 'FORM' || f.hasAttribute('data-no-subscribe')) return false;
    var a = f.getAttribute('action');
    var email = f.querySelector('input[type="email"]');
    if (!email || f.querySelector('input[type="password"]')) return false;
    return f.classList.contains('stay-email-form') || a === '#' || a === '' || a === null;
  }
  function note(f, text, ok) {
    var el = f.querySelector('.sph-sub-msg');
    if (!el) {
      el = document.createElement('small');
      el.className = 'sph-sub-msg';
      el.setAttribute('role', 'status');
      el.style.cssText = 'display:block;width:100%;margin-top:8px;font-weight:600';
      f.appendChild(el);
    }
    el.style.color = ok ? '#10B981' : '#F43F5E';
    el.textContent = text;
  }
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!isSubscribeForm(f)) return;
    e.preventDefault();
    var input = f.querySelector('input[type="email"]');
    var btn = f.querySelector('button[type="submit"],button:not([type])');
    if (btn) btn.disabled = true;
    fetch('/api/subscribe.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: input.value, page: location.pathname, website: (f.querySelector('input[name="website"]') || {}).value || '' })
    }).then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (d) {
        note(f, d.ok ? (d.message || 'Thanks — you are subscribed.') : (d.error || 'Could not subscribe. Please try again.'), !!d.ok);
        if (d.ok) input.value = '';
      })
      .catch(function () { note(f, 'Network error. Please try again.', false); })
      .finally(function () { if (btn) btn.disabled = false; });
  });
})();
