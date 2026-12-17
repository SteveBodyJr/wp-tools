/* Beaver Pages: small parts shared by the editor (editor.js) and the list of pages (pages.js). No framework. */
(function () {
  'use strict';
  const M = window.BP;
  const h = (tag, at, ...kids) => {
    const el = document.createElement(tag);
    Object.entries(at || {}).forEach(([k, v]) => {
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'html') el.innerHTML = v;
      else if (k in el && typeof v === 'boolean') el[k] = v;
      else if (v !== null && v !== undefined && v !== false) el.setAttribute(k, v);
    });
    el.append(...kids.flat(2).filter((c) => c !== null && c !== undefined && c !== false));
    return el;
  };
  const PATHS = {
    back: 'M15 5l-7 7 7 7', undo: 'M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3', redo: 'M15 14l5-5-5-5M20 9H10a6 6 0 0 0 0 12h3',
    desktop: 'M3 5h18v11H3zM9 20h6M12 16v4', tablet: 'M6 3h12v18H6zM11 18h2', phone: 'M8 3h8v18H8zM11 18h2',
    plus: 'M12 5v14M5 12h14', add: 'M4 4h16v16H4zM12 8.500v7M8.500 12h7', close: 'M6 6l12 12M18 6 6 18', grip: 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
    eye: 'M3 12s3-7 9-7 9 7 9 7-3 7-9 7-9-7-9-7zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6', off: 'M4 4l16 16M9.5 5.4A9.8 9.8 0 0 1 12 5c6 0 9 7 9 7a15 15 0 0 1-2.6 3.6M6.2 6.6A15 15 0 0 0 3 12s3 7 9 7a9 9 0 0 0 4.4-1.1',
    del: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13', dup: 'M8 8h12v12H8zM16 8V4H4v12h4', up: 'M6 15l6-6 6 6', down: 'M6 9l6 6 6-6', next: 'M9 5l7 7-7 7',
    link: 'M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 6 6l1-1', list: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01', external: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
    layers: 'M4 5h16v5H4zM4 14h16v5H4z', side: 'M3 5h18v14H3zM15 5v14', pen: 'M4 20l1-4.500L16.500 4l3.500 3.500L8.500 19zM14 6.500l3.500 3.500M13 20h7', page: 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6', pages: 'M8 3h12v14H8zM16 17v4H4V7h4', wp: 'M4 12h12M11 7l5 5-5 5M14 4h6v16h-6', keep: 'M6 3h12v18l-6-4-6 4z', paste: 'M9 4H5v17h14V4h-4M9 2.500h6V6H9zM12 10v7M8.500 13.500h7', search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14M16.500 16.500 21 21',
  };
  const icon = (n) => { const s = h('span', { class: 'bp-i', 'aria-hidden': 'true' }); s.innerHTML = '<svg viewBox="0 0 24 24"><path d="' + PATHS[n] + '"/></svg>'; return s; };
  const ib = (n, label, onclick, at) => h('button', Object.assign({ type: 'button', class: 'bp-ib', title: label, 'aria-label': label, onclick }, at || {}), icon(n));
  const bt = (label, cls, onclick, at) => h('button', Object.assign({ type: 'button', class: 'bp-b ' + (cls || ''), onclick }, at || {}), label);

  const call = async (what, body, again) => {
    let r;
    try {
      r = await fetch(M.rest + what, { method: body ? 'POST' : 'GET', headers: { 'X-WP-Nonce': M.nonce, 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
    } catch (e) { throw { message: 'No connection. Your changes are still here; try again in a moment.' }; }
    const data = await r.json().catch(() => ({}));
    if (r.status === 403 && data.code === 'rest_cookie_invalid_nonce' && !again && window.ajaxurl) {
      // The key of this screen is a day old, or somebody signed in again in another tab: ask for a new one, nothing is lost.
      const n = await fetch(window.ajaxurl + '?action=rest-nonce', { credentials: 'same-origin' }).then((x) => (x.ok ? x.text() : ''), () => '');
      if (/^[a-z0-9]{6,20}$/i.test(n) && n !== M.nonce) { M.nonce = n; return call(what, body, true); }
    }
    if (!r.ok) throw { status: r.status, code: data.code, message: r.status === 401 || (r.status === 403 && data.code === 'rest_cookie_invalid_nonce') ? 'You were signed out. Open wp-admin in another tab and sign in, then go on here. Do not close this page yet: your last changes are only here.' : data.message || 'Something went wrong on the server.' };
    return data;
  };

  /* Dialogs and messages */
  const dialog = (title, body) => {
    const d = h('dialog', { class: 'bp-dlg', 'aria-label': title }, h('div', { class: 'bp-dlg__h' }, h('h2', {}, title), ib('close', 'Close', () => d.close())), ...body.filter(Boolean));
    d.addEventListener('close', () => d.remove());
    d.addEventListener('mousedown', (e) => { if (e.target === d) d.close(); });
    document.body.append(d);
    d.showModal();
    return () => d.close();
  };
  const confirmBox = (title, text, yes, run, red) => { const close = dialog(title, [...(Array.isArray(text) ? text : [h('p', {}, text)]), h('div', { class: 'bp-dlg__f' }, bt('Cancel', '', () => close()), bt(yes, red ? 'bp-b--red' : 'bp-b--main', () => { close(); run(); }))]); };
  /** One line to fill in. `done` may return a promise; the box stays open while it runs. */
  const ask = (title, o, done) => {
    const i = h('input', { type: 'text', list: o.list, value: o.value || '', placeholder: o.hint || '', 'aria-label': title });
    const go = async () => { ok.disabled = true; try { await done(i.value.trim()); close(); } catch (e) { toast(e.message); ok.disabled = false; } };
    const ok = bt(o.yes || 'Use', 'bp-b--main', go);
    i.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !ok.disabled) go(); });
    const close = dialog(title, [o.note ? h('p', {}, o.note) : null, i, h('div', { class: 'bp-dlg__f' }, bt(o.no || 'Cancel', '', () => close()), ok)]);
    i.select();
  };
  const toasts = h('div', { class: 'bp-toast', role: 'status' });
  let hide = 0;
  const toast = (text, action) => {
    if (!toasts.isConnected) document.body.append(toasts);
    toasts.replaceChildren(h('span', {}, text), action ? h('button', { type: 'button', onclick: () => { toasts.classList.remove('is-on'); action[1](); } }, action[0]) : '');
    requestAnimationFrame(() => toasts.classList.add('is-on'));
    clearTimeout(hide);
    hide = setTimeout(() => toasts.classList.remove('is-on'), action ? 8000 : 5000);
  };

  /* Small drawings of the sections */
  const R = (x, y, w, hh, c) => `<rect x="${x}" y="${y}" width="${w}" height="${hh}" rx="2" class="${c || 'l'}"/>`;
  const pic = (x, y, w, hh) => R(x, y, w, hh, 'p') + `<path class="m" d="M${x + w * 0.12} ${y + hh * 0.82}l${w * 0.26} ${-hh * 0.42} ${w * 0.16} ${hh * 0.2} ${w * 0.12} ${-hh * 0.12} ${w * 0.22} ${hh * 0.34}z"/>`;
  const head = R(36, 8, 48, 5, 'd');
  const three = (x0, f) => [x0, x0 + 36, x0 + 72].map(f).join('');
  const cards = three(8, (x) => pic(x, 20, 32, 22) + R(x, 46, 24, 4, 'd') + R(x, 53, 32, 3) + R(x, 60, 14, 5, 'a'));
  const THUMB = {
    hero: pic(0, 0, 120, 72) + R(12, 22, 56, 8, 'd') + R(12, 35, 44, 3, 'd') + R(12, 45, 26, 9, 'a'),
    text_photo: pic(8, 10, 48, 52) + R(64, 16, 40, 6, 'd') + R(64, 28, 48, 3) + R(64, 34, 48, 3) + R(64, 40, 32, 3) + R(64, 50, 24, 8, 'a'),
    free: R(28, 10, 40, 5, 'd') + [22, 29, 36, 43, 50].map((y, i) => R(28, y, i === 4 ? 36 : 64, 3)).join(''),
    photos: head + [8, 35, 62, 89].map((x) => pic(x, 24, 23, 32)).join(''),
    cards: head + three(8, (x) => pic(x, 20, 32, 44) + R(x + 5, 54, 22, 5, 'w')),
    tiles: head + three(8, (x) => `<circle cx="${x + 16}" cy="29" r="7" class="a"/>` + R(x + 5, 41, 22, 4, 'd') + R(x + 2, 49, 28, 3) + R(x + 6, 55, 20, 3)),
    steps: head + [10, 38, 66, 94].map((x) => R(x, 24, 8, 8, 'a') + R(x, 38, 18, 4, 'd') + R(x, 46, 18, 3) + R(x, 52, 14, 3)).join(''),
    faq: head + [22, 34, 46, 58].map((y) => R(20, y, 80, 8, 'p') + R(24, y + 2.5, 44, 3, 'd')).join(''),
    note: R(16, 18, 88, 38, 'p') + R(16, 18, 4, 38, 'a') + R(28, 26, 24, 4, 'd') + R(28, 36, 66, 3) + R(28, 43, 52, 3),
    cta: R(0, 8, 120, 56, 'd') + R(34, 20, 52, 6, 'w') + R(28, 32, 64, 3, 'w') + R(46, 43, 28, 9, 'a'),
    ask: R(8, 10, 34, 6, 'd') + R(8, 21, 38, 3) + R(8, 27, 30, 3) + pic(8, 36, 40, 26) + R(58, 10, 25, 9, 'p') + R(87, 10, 25, 9, 'p') + R(58, 23, 54, 9, 'p') + R(58, 36, 54, 15, 'p') + R(58, 55, 24, 8, 'a'),
    facts: [6, 34, 62, 90].map((x) => `<circle cx="${x + 12}" cy="26" r="6" class="a"/>` + R(x + 2, 38, 20, 3) + R(x, 45, 24, 5, 'd')).join(''),
    days: [8, 30, 52].map((y) => R(10, y, 14, 12, 'a') + R(30, y, 34, 4, 'd') + R(30, y + 7, 46, 3) + pic(86, y, 24, 14)).join(''),
    included: head + [22, 32, 42, 52].map((y) => `<circle cx="15" cy="${y + 2}" r="2.500" class="a"/><circle cx="71" cy="${y + 2}" r="2.500" class="m"/>` + R(21, y, 32, 4) + R(77, y, 32, 4)).join(''),
    prices: head + [22, 35, 48].map((y) => R(22, y, 34, 5, 'd') + R(82, y, 16, 5, 'a') + R(22, y + 9, 76, 1)).join(''),
    months: head + [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11].map((i) => R(8 + (i % 6) * 18, 22 + Math.floor(i / 6) * 22, 15, 18, i > 4 && i < 10 ? 'a' : 'p')).join(''),
    trips: cards,
    places: head + [8, 35, 62, 89].map((x) => pic(x, 20, 23, 36) + R(x, 60, 18, 4, 'd')).join(''),
    stays: head + [8, 64].map((x) => pic(x, 20, 48, 30) + R(x, 54, 32, 4, 'd') + R(x, 61, 22, 3)).join(''),
    posts: head + three(8, (x) => pic(x, 20, 32, 18) + R(x, 42, 14, 3, 'a') + R(x, 49, 30, 4, 'd') + R(x, 57, 32, 3)),
  };
  const thumb = (name) => '<svg viewBox="0 0 120 72" aria-hidden="true">' + (THUMB[name] || (/^own_/.test(name) ? THUMB.cards : THUMB.free)) + '</svg>';

  const mark = () => h('a', { class: 'bp-mark', href: M.pages, title: 'All pages', 'aria-label': 'All pages', html: '<svg viewBox="0 0 96 96" width="30" height="30" aria-hidden="true"><path fill="#1d2327" d="M33 4h41a10 10 0 0 1 10 10v58a10 10 0 0 1-10 10h-1V33L54 14H23a10 10 0 0 1 10-10z"/><path fill="#2271b1" fill-rule="evenodd" d="M20 19h31v9a10 10 0 0 0 10 10h7v44a10 10 0 0 1-10 10H20a8 8 0 0 1-8-8V27a8 8 0 0 1 8-8zM26.35 44.92H34.68V84.12H26.35C25 84.12 23.9 83.02 23.9 81.67V47.37C23.9 46.02 25 44.92 26.35 44.92ZM37.62 44.92H48.89C53.9 44.92 57.95 48.98 57.95 53.98C57.95 58.99 53.9 63.05 48.89 63.05H37.62V44.92ZM48.4 51.05C46.78 51.04 45.46 52.36 45.46 53.98C45.46 55.61 46.78 56.93 48.4 56.92C50.02 56.92 51.34 55.61 51.34 53.98C51.34 52.36 50.02 51.05 48.4 51.05ZM37.62 65.99H52.08C57.08 65.99 61.14 70.05 61.14 75.06C61.14 80.06 57.08 84.12 52.08 84.12H37.62V65.99ZM56 20l11 12.5h-7a4 4 0 0 1-4-4z"/></svg>' });
  const rail = (items) => h('nav', { class: 'bp-rail', 'aria-label': 'Editor' }, items);

  window.BPUI = { h, icon, ib, bt, call, dialog, confirmBox, ask, toast, thumb, mark, rail };
})();
