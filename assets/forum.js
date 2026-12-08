/* SPH Forum: emoji picker, GIF picker (GIPHY search or pasted link), reply, report and confirm. */
(function () {
    'use strict';

    var EMOJI = ('😀 😂 🤣 😊 😍 😎 🤔 🙄 😅 😬 😭 😡 🤯 🥳 😴 🤑 🙏 👍 👎 👏 🙌 💪 🤝 👀 ' +
        '🔥 💯 🚀 📈 📉 💰 💸 🏆 🎯 ⚡ ✅ ❌ ⚠️ ❓ ❗ 💡 📊 🗳️ 🏛️ 🇺🇸 ⚽ 🏀 🏈 ⚾ 🎾 🏎️ ₿ 🪙 🎲 🃏 🍿 ☕ 🎉 ❤️ 💔 🤞').split(' ');

    function insertAtCursor(ta, text) {
        var s = ta.selectionStart || 0, e = ta.selectionEnd || 0, v = ta.value;
        ta.value = v.slice(0, s) + text + v.slice(e);
        ta.selectionStart = ta.selectionEnd = s + text.length;
        ta.focus();
        ta.dispatchEvent(new Event('input'));
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }

    // Only GIPHY / Tenor GIF links (same rule as forum_gif_url() on the server)
    function gifUrl(u) {
        u = (u || '').trim();
        var m = u.match(/^https:\/\/(?:www\.)?giphy\.com\/(?:gifs|stickers)\/(?:[a-z0-9-]*-)?([A-Za-z0-9]{6,40})\/?(?:\?.*)?$/i);
        if (m) return 'https://media.giphy.com/media/' + m[1] + '/giphy.gif';
        if (/^https:\/\/(?:media\d*|i)\.giphy\.com\/(?:media\/(?:v1\.[A-Za-z0-9_.=-]+\/)?)?[A-Za-z0-9]{6,40}\/[A-Za-z0-9_.-]+\.(?:gif|webp)(?:\?.*)?$/.test(u)) return u.replace(/\?.*$/, '');
        if (/^https:\/\/(?:media|c|media1)\.tenor\.com\/[A-Za-z0-9_-]{6,80}\/[A-Za-z0-9_.-]+\.(?:gif|webp)$/.test(u)) return u;
        return null;
    }

    document.querySelectorAll('.fr-editor').forEach(function (ed) {
        var ta = ed.querySelector('textarea');
        var gifInput = ed.parentNode.querySelector('input[name="gif"]');
        var preview = ed.querySelector('.fr-gif-preview');

        function setGif(url) {
            if (!gifInput || !preview) return;
            gifInput.value = url || '';
            var img = preview.querySelector('img');
            if (url) { img.src = url; preview.hidden = false; } else { img.removeAttribute('src'); preview.hidden = true; }
        }
        if (preview) preview.querySelector('.fr-gif-remove').addEventListener('click', function () { setGif(''); });

        function closePanels(except) {
            ed.querySelectorAll('.fr-panel').forEach(function (p) { if (p !== except) p.hidden = true; });
            ed.querySelectorAll('.fr-tool').forEach(function (b) { b.classList.toggle('on', !!except && b.getAttribute('data-panel') === except.getAttribute('data-for')); });
        }

        function buildEmoji(panel) {
            var grid = el('div', 'fr-emoji-grid');
            EMOJI.forEach(function (e) {
                if (!e) return;
                var b = el('button', 'fr-emoji', e);
                b.type = 'button';
                b.setAttribute('aria-label', 'Insert ' + e);
                b.addEventListener('click', function () { insertAtCursor(ta, e); });
                grid.appendChild(b);
            });
            panel.appendChild(grid);
        }

        function buildGif(panel) {
            var canSearch = panel.getAttribute('data-search') === '1';
            var row = el('div', 'fr-gif-row');
            var input = el('input');
            input.type = 'text';
            input.placeholder = canSearch ? 'Search GIFs… or paste a GIPHY / Tenor link' : 'Paste a GIPHY or Tenor GIF link';
            input.setAttribute('aria-label', input.placeholder);
            var add = el('button', 'fr-btn fr-btn-sm', canSearch ? 'Search' : 'Add GIF');
            add.type = 'button';
            row.appendChild(input);
            row.appendChild(add);
            panel.appendChild(row);
            var msg = el('p', 'fr-gif-msg', canSearch ? '' : 'On giphy.com or tenor.com open a GIF, copy its link (or right-click → Copy image address) and paste it here.');
            panel.appendChild(msg);
            var grid = el('div', 'fr-gif-grid');
            panel.appendChild(grid);
            var timer = null;

            function search(q) {
                msg.textContent = 'Loading…';
                fetch('/api/forum-gif.php?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        grid.textContent = '';
                        (d.gifs || []).forEach(function (g) {
                            var b = el('button', 'fr-gif-pick');
                            b.type = 'button';
                            b.title = g.title || 'GIF';
                            var img = el('img');
                            img.src = g.thumb; img.alt = g.title || 'GIF'; img.loading = 'lazy'; img.referrerPolicy = 'no-referrer';
                            b.appendChild(img);
                            b.addEventListener('click', function () { setGif(g.url); closePanels(null); });
                            grid.appendChild(b);
                        });
                        msg.textContent = d.error ? d.error : ((d.gifs || []).length ? (d.attribution || '') : 'No GIFs found.');
                    })
                    .catch(function () { msg.textContent = 'GIF search is not available right now.'; });
            }

            function submit() {
                var v = input.value.trim();
                var direct = gifUrl(v);
                if (direct) { setGif(direct); input.value = ''; closePanels(null); return; }
                if (/^https?:\/\//i.test(v)) { msg.textContent = 'That link is not a GIF from GIPHY or Tenor.'; return; }
                if (canSearch) search(v);
                else msg.textContent = 'Please paste a GIF link from GIPHY or Tenor.';
            }
            add.addEventListener('click', submit);
            input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); submit(); } });
            if (canSearch) {
                input.addEventListener('input', function () {
                    clearTimeout(timer);
                    var v = input.value.trim();
                    if (/^https?:\/\//i.test(v)) return;
                    timer = setTimeout(function () { search(v); }, 400);
                });
                search('');
            }
            setTimeout(function () { input.focus(); }, 0);
        }

        ed.querySelectorAll('.fr-tool[data-panel]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var panel = ed.querySelector('.fr-panel[data-for="' + btn.getAttribute('data-panel') + '"]');
                if (!panel) return;
                var open = panel.hidden;
                closePanels(open ? panel : null);
                if (open && !panel.firstChild) (panel.getAttribute('data-for') === 'emoji' ? buildEmoji : buildGif)(panel);
                panel.hidden = !open;
            });
        });
    });

    // Reply: "@Rahul S. " at the start of the comment box
    document.querySelectorAll('.fr-reply').forEach(function (b) {
        b.addEventListener('click', function () {
            var ta = document.getElementById('frComment');
            if (!ta) return;
            var tag = '@' + b.getAttribute('data-name') + ' ';
            if (ta.value.indexOf(tag) !== 0) ta.value = tag + ta.value;
            ta.scrollIntoView({ behavior: 'smooth', block: 'center' });
            ta.focus();
        });
    });

    // Report: ask for a short reason
    document.querySelectorAll('form.fr-report').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var r = window.prompt('Why are you reporting this? (spam, abuse, off-topic…)', '');
            if (r === null) { e.preventDefault(); return; }
            f.querySelector('input[name="reason"]').value = r.slice(0, 255);
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault();
        });
    });

    // Guests write first; on Post they sign in / register in a pop-up, then the post is sent.
    var DRAFT = 'sph_forum_draft:' + location.pathname;
    function fields(f) {
        var d = {};
        ['category', 'title', 'body', 'gif'].forEach(function (k) { if (f.elements[k]) d[k] = f.elements[k].value; });
        return d;
    }
    function restore(f, d) {
        Object.keys(d).forEach(function (k) { if (f.elements[k]) f.elements[k].value = d[k]; });
        var prev = f.querySelector('.fr-gif-preview');
        if (prev && d.gif) { var img = prev.querySelector('img'); img.src = d.gif; prev.hidden = false; }
    }
    document.querySelectorAll('.fr-reply-form, .fr-new, .fr-join-form').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var b = f.querySelector('button[type="submit"]');
            if (f.hasAttribute('data-guest') && window.SPHAuth) {
                e.preventDefault();
                var body = f.elements.body ? f.elements.body.value.trim() : '';
                if (!body && !(f.elements.gif && f.elements.gif.value)) { f.elements.body.focus(); return; }
                var save = function () { try { sessionStorage.setItem(DRAFT, JSON.stringify(fields(f))); } catch (err) { /* ignore */ } };
                save();
                window.SPHAuth.require({
                    reason: f.classList.contains('fr-new') ? 'Sign in to publish your discussion' : 'Sign in to post your comment',
                    onGoogle: save, hash: f.classList.contains('fr-new') ? '' : '#reply', doneText: 'Posting…'
                }).then(function (st) {
                    var c = f.querySelector('input[name="csrf"]');
                    if (c && st.csrf) c.value = st.csrf;
                    f.removeAttribute('data-guest');
                    try { sessionStorage.removeItem(DRAFT); } catch (err) { /* ignore */ }
                    if (b) b.disabled = true;
                    f.submit();
                });
                return;
            }
            try { sessionStorage.removeItem(DRAFT); } catch (err) { /* ignore */ }
            if (b) setTimeout(function () { b.disabled = true; }, 0);
        });
        // back from Google sign-in: put the text back and send it
        var saved = null;
        try { saved = JSON.parse(sessionStorage.getItem(DRAFT) || 'null'); } catch (err) { saved = null; }
        if (saved && !f.classList.contains('fr-join-form')) {
            restore(f, saved);
            if (!f.hasAttribute('data-guest')) {
                try { sessionStorage.removeItem(DRAFT); } catch (err) { /* ignore */ }
                var b2 = f.querySelector('button[type="submit"]');
                if (b2) { b2.disabled = true; b2.textContent = 'Posting…'; }
                setTimeout(function () { f.submit(); }, 300);
            }
        }
    });
})();
