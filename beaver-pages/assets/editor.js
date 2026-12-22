/* Beaver Pages, the editor screen: sections to add at the left, the real page in the middle, settings at the right. */
(function () {
  'use strict';
  const M = window.BP;
  const { h, icon, ib, bt, call, dialog, confirmBox, ask, toast, thumb, mark, rail } = window.BPUI;
  const SHARE = 'x:head~image'; // the photo of a shared link, class-head.php
  const obj = (o) => (Array.isArray(o) || !o ? {} : o); // PHP sends an empty list for an empty object
  const copy = (v) => JSON.parse(JSON.stringify(v));
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
  const tidy = (s) => ({ f: obj(s && s.f), x: obj(s && s.x), layout: (s && s.layout) || null, blocks: (s && s.blocks) || null });
  let C = M.content; // what is on the site
  let S = tidy(M.draft && M.draft.state); // what changed since
  let P = null; // the page in the middle: its sections and coded words (BP_PAGE, class-page.php)
  let base = (M.draft && M.draft.base) || C.modified, rev = (M.draft && M.draft.rev) || '', over = false;
  const tabId = Math.random().toString(36).slice(2) + Date.now().toString(36);
  const isLive = () => !['draft', 'pending'].includes(C.status); // also private and planned pages: publishing does not change who sees them
  const media = Object.assign({}, obj(M.media), obj(C.media));
  const posts = Object.assign({}, obj(M.posts), obj(C.posts));
  const engine = obj(M.engine), types = {}, owner = {};
  M.types.forEach((t) => { types[t.name] = t; t.start = obj(t.start); });
  const OFF = { label: 'Section that is switched off', fields: [], start: {} }; // its plugin or theme is not active now: kept as it is
  const typeOf = (b) => types[b.type] || OFF;
  Object.entries(engine).forEach(([k, s]) => s.fields.forEach((f) => { owner[f.name] = k; }));

  /* ---------------------------------------------------------------- *
   * Paths: 'f:field.0.title' (the theme's own fields), 'x:section~t1a2b' (other words on the page), 'b:<block>.title'
   * ---------------------------------------------------------------- */
  const blocks = () => S.blocks || C.blocks;
  const block = (key) => blocks().find((b) => 'add:' + b.uid === key);
  const sec = (key) => P && P.sections.find((s) => s.key === key);
  /** Same rules as Beaver_Pages_Page::order() and render(). */
  const order = (saved) => {
    const coded = P ? P.sections.map((s) => s.key) : [], adds = blocks().map((b) => 'add:' + b.uid);
    let rows = [];
    (saved || []).forEach((r) => { if ((coded.includes(r[0]) || adds.includes(r[0])) && !rows.some((x) => x[0] === r[0])) rows.push([r[0], !!r[1]]); });
    coded.forEach((k, i) => {
      if (rows.some((r) => r[0] === k)) return;
      let at = saved ? 0 : rows.length;
      for (let b = i - 1; b >= 0; b--) { const j = rows.findIndex((r) => r[0] === coded[b]); if (j > -1) { at = j + 1; break; } }
      rows.splice(at, 0, [k, true]);
    });
    adds.forEach((k) => { if (!rows.some((r) => r[0] === k)) rows.push([k, true]); });
    if (coded.length) rows = [[coded[0], true]].concat(rows.filter((r) => r[0] !== coded[0]));
    return rows;
  };
  const layout = () => order(S.layout || C.layout);
  const split = (path) => { const p = path.slice(2).split('.'); return { scope: path[0], head: p[0], rest: p.slice(1) }; };
  const sectionOf = (path) => {
    const p = split(path);
    if (p.scope === 'b') return 'add:' + p.head;
    if (p.scope === 'x') return p.head.split('~')[0];
    const s = P && P.sections.find((x) => x.engine.includes(owner[p.head]));
    return s ? s.key : '';
  };
  const get = (path) => {
    const p = split(path);
    let v;
    if (p.scope === 'b') v = (block('add:' + p.head) || {}).data;
    else if (p.scope === 'f') v = p.head in S.f ? S.f[p.head] : obj(C.values)[p.head];
    else { const x = S.x[p.head] || obj(C.x)[p.head]; v = x ? x.v : P ? obj(P.x)[p.head] : ''; }
    p.rest.forEach((k) => { v = v === null || v === undefined ? undefined : v[k]; });
    return v;
  };
  const defOf = (path) => {
    const p = split(path);
    if (p.scope === 'x') return ((sec(sectionOf(path)) || { fields: [] }).fields.find((f) => f.name === p.head)) || {};
    const b = p.scope === 'b' ? block('add:' + p.head) : null;
    let list = b ? typeOf(b).fields : (engine[owner[p.head]] || { fields: [] }).fields, def = null;
    (b ? p.rest : [p.head].concat(p.rest)).forEach((k) => {
      if (/^\d+$/.test(k)) return;
      const d = (list || []).find((x) => x.name === k);
      if (d) { def = d; list = d.sub; }
    });
    return def || {};
  };
  const mayBeEmpty = (path) => path[0] === 'b' || (path[0] === 'f' && !!defOf(path).opt);

  /* ---------------------------------------------------------------- *
   * Changes, undo, draft
   * ---------------------------------------------------------------- */
  const undo = [], redo = [];
  let lastPath = '', lastAt = 0;
  const before = (path) => {
    const now = Date.now();
    if (path && path === lastPath && now - lastAt < 1500) { lastAt = now; return; }
    lastPath = path || ''; lastAt = now;
    undo.push(JSON.stringify(S));
    if (undo.length > 100) undo.shift();
    redo.length = 0;
  };
  const settle = () => {
    Object.keys(S.f).forEach((k) => { if (same(S.f[k], obj(C.values)[k])) delete S.f[k]; });
    Object.keys(S.x).forEach((k) => {
      const c = obj(C.x)[k];
      if (same(S.x[k].v, c ? c.v : P ? obj(P.x)[k] : undefined)) delete S.x[k];
    });
    if (S.blocks && same(S.blocks, C.blocks)) S.blocks = null;
    if (S.layout && !S.blocks && same(order(S.layout), order(C.layout))) S.layout = null;
    bar();
    later();
  };
  const set = (path, value) => {
    if (same(get(path), value)) return false;
    before(path);
    const p = split(path);
    let root, keys;
    if (p.scope === 'b') {
      S.blocks = copy(blocks());
      root = S.blocks.find((b) => b.uid === p.head);
      keys = ['data'].concat(p.rest);
    } else if (p.scope === 'f') {
      S.f = Object.assign({}, S.f, { [p.head]: copy(get('f:' + p.head) === undefined ? null : get('f:' + p.head)) });
      root = S.f;
      keys = [p.head].concat(p.rest);
    } else {
      const coded = obj(P && P.x)[p.head], o = (S.x[p.head] || obj(C.x)[p.head] || { o: coded && typeof coded === 'object' ? coded.title : String(coded === undefined ? '' : coded) }).o;
      const c = obj(P && P.ctx)[p.head]; // what stands around these words, to find them again
      S.x = Object.assign({}, S.x, { [p.head]: Object.assign({ o, v: copy(get('x:' + p.head)) }, c ? { c } : {}) });
      root = S.x[p.head];
      keys = ['v'].concat(p.rest);
    }
    keys.slice(0, -1).forEach((k) => { if (root[k] === null || typeof root[k] !== 'object') root[k] = {}; root = root[k]; });
    root[keys[keys.length - 1]] = value;
    settle();
    return true;
  };
  const changed = () => Object.keys(S.f).length + Object.keys(S.x).length > 0 || S.layout !== null || S.blocks !== null;

  let saved = JSON.stringify(S), busy = null, timer = 0, failed = '';
  /** What is sent: the changes, and what is in each section now (class-page.php, rekey). */
  const pack = () => Object.assign({}, S, { secs: P ? obj(P.secs) : obj(M.draft && M.draft.state.secs) });
  /* A copy on this computer of what is not saved yet: the power or the connection can go away. Offered again in ready(). */
  const RESCUE = 'bp-rescue:' + M.rest + M.me + ':' + M.id;
  let kept = null, waitKeep = 0;
  try { kept = JSON.parse(window.localStorage.getItem(RESCUE)); } catch (e) { /* none */ }
  const rescue = () => {
    clearTimeout(waitKeep); waitKeep = 0;
    try {
      if (JSON.stringify(S) === saved) window.localStorage.removeItem(RESCUE);
      else window.localStorage.setItem(RESCUE, JSON.stringify({ at: Date.now(), rev, s: S }));
    } catch (e) { /* no room or not allowed: then only the draft on the site */ }
  };
  const flush = async () => {
    clearTimeout(timer);
    while (JSON.stringify(S) !== saved || busy) {
      if (busy) { await busy; continue; }
      const now = JSON.stringify(S);
      busy = call(M.id + '/draft', { state: pack(), base, rev, tab: tabId, force: over }).then((r) => { saved = now; failed = ''; over = false; rev = r.rev; M.frame = r.frame; M.view = r.view; }, (e) => {
        failed = e.message;
        if (e.code === 'newer') clash(e.message, () => { over = true; later(); });
        else if (!e.status || e.status === 503) { clearTimeout(timer); timer = setTimeout(() => flush().catch(() => {}), 10000); } // no connection: tried again by itself
      }).finally(() => { busy = null; rescue(); bar(); });
      bar();
      await busy;
      if (failed) throw { message: failed };
    }
  };
  /** Two people, or two tabs, on one page: nothing is written over without asking. */
  const clash = (text, mine) => {
    if (document.querySelector('.bp-dlg')) return;
    const close = dialog('There is a newer version', [h('p', {}, text + ' Choose which version to go on with. The other one is removed.'), h('div', { class: 'bp-dlg__f' },
      bt('Open the newer one', '', () => { saved = JSON.stringify(S); rescue(); window.location.reload(); }), bt('Keep mine', 'bp-b--red', () => { close(); mine(); }))]);
  };
  const later = () => { waitKeep = waitKeep || setTimeout(rescue, 250); clearTimeout(timer); timer = setTimeout(() => flush().catch((e) => toast(e.message)), 700); };
  window.addEventListener('beforeunload', (e) => { rescue(); if (JSON.stringify(S) !== saved) e.preventDefault(); });

  /* ---------------------------------------------------------------- *
   * The page in the middle
   * ---------------------------------------------------------------- */
  const stage = h('div', { class: 'bp-stage' });
  const load = h('div', { class: 'bp-load' });
  const canvas = h('div', { class: 'bp-canvas' }, stage);
  let frame = null, device = window.innerWidth < 600 ? 'phone' : window.innerWidth < 900 ? 'tablet' : 'desktop', loading = 0, waitReload = 0, scale = 1, wantScroll = false;
  const F = () => (frame && frame.contentWindow && frame.contentWindow.BPFrame) || null;
  const fit = () => {
    const W = canvas.clientWidth, H = canvas.clientHeight;
    const want = { desktop: Math.max(1280, W), tablet: 820, phone: 412 }[device];
    const tall = { desktop: Infinity, tablet: 1180, phone: 915 }[device];
    const edge = device === 'desktop' || window.innerWidth < 900 ? 0 : 20;
    scale = Math.min(1, (W - edge * 2) / want);
    stage.style.cssText = `width:${want}px;height:${Math.min(tall, (H - edge * 2) / scale)}px;transform:scale(${scale});left:${(W - want * scale) / 2}px;top:${edge}px`;
    stage.dataset.device = device;
  };
  new ResizeObserver(fit).observe(canvas);
  const takePage = (p, fresh) => {
    const was = P && JSON.stringify([P.sections, P.x]);
    P = p;
    // The theme moved sections since these changes were made: the server found them again under other keys.
    if (P.was) { C.x = obj(P.was.x); C.layout = P.was.layout; }
    if (P.mine && fresh) { S.x = obj(P.mine.x); S.layout = P.mine.layout; undo.length = redo.length = 0; }
    P.sections.forEach((s) => s.fields.forEach((f) => { if (f.type === 'image') media['x:' + f.name] = obj(P.media)[f.name]; }));
    media[SHARE] = P.share || '';
    if (JSON.stringify([P.sections, P.x]) === was) return;
    settle();
    if (view === 'sections') left();
    if (!right.contains(document.activeElement) || !was) panel();
  };
  let newKey = false;
  /** The theme or a redirect plugin sends visitors of this page to another one: there is nothing to edit here. */
  const sentOn = (win) => {
    let to = '', id = 0;
    try {
      if (/[?&]beaver_pages=/.test(win.location.search)) return false;
      to = win.location.href;
      id = +((win.document.body.className.match(/\bpage-id-(\d+)/) || win.document.body.className.match(/\bpostid-(\d+)/) || [])[1] || 0);
    } catch (e) { to = ''; } // a page of another site: the browser does not tell which one
    const close = dialog('Visitors do not see this page', [
      h('p', {}, to ? 'This site sends everybody who opens it to another page:' : 'This site sends everybody who opens it to another website.'), to ? h('p', {}, h('b', {}, to)) : null,
      h('p', {}, 'Changes here would never be seen. The theme or a redirect plugin does this.'),
      h('div', { class: 'bp-dlg__f' }, bt('All pages', id && id !== M.id ? '' : 'bp-b--main', () => { location.href = M.pages; }), id && id !== M.id ? bt('Edit that page', 'bp-b--main', () => { location.href = M.pages + '&edit=' + id; }) : bt('Close', '', () => close()))]);
    return true;
  };
  const reload = async () => {
    const me = ++loading;
    load.hidden = false;
    try { await flush(); } catch (e) { load.hidden = true; return toast(e.message); }
    if (me !== loading) return;
    const now = JSON.stringify(S), next = h('iframe', { title: 'The page', class: 'bp-next', src: M.frame + '&t=' + Date.now() });
    next.addEventListener('load', () => {
      if (me !== loading) return next.remove();
      const old = frame, y = old && old.contentWindow ? old.contentWindow.scrollY : 0, win = next.contentWindow;
      load.hidden = true;
      if (sentOn(win)) return next.remove();
      if ((!win.BPFrame || !win.BP_PAGE) && !newKey) { // the key in the address is a day old (a computer that slept): saving brings a new one
        newKey = true; saved = ''; next.remove();
        return reload();
      }
      newKey = false;
      if (!win.BPFrame || !win.BP_PAGE) { next.remove(); return toast('The page did not load in the editor. Try again, or open the page to see what is wrong.', ['Open the page', () => go(C.live)]); }
      win.scrollTo({ top: y, behavior: 'instant' });
      frame = next;
      next.classList.remove('bp-next');
      if (old) old.remove();
      takePage(win.BP_PAGE, JSON.stringify(S) === now);
      F().select(current, wantScroll, true);
      wantScroll = false;
      if (!old) ready();
      if (JSON.stringify(S) !== now) reload();
    });
    stage.append(next);
  };
  const reloadSoon = (ms) => { clearTimeout(waitReload); waitReload = setTimeout(reload, ms || 600); };
  const go = (url) => window.open(url, '_blank', 'noopener');

  /* ---------------------------------------------------------------- *
   * Sections: order, hide, copy, delete, add
   * ---------------------------------------------------------------- */
  let current = '';
  const typeName = (b) => typeOf(b).label;
  const labelOf = (key) => { const b = block(key); if (!b) return (sec(key) || { label: key }).label; return String(b.data.title || '').trim() || typeName(b); };
  const fixed = (key) => !!(sec(key) || {}).fixed;
  const shown = () => layout().filter((r) => r[1]).map((r) => r[0]);
  const info = (key) => {
    const v = shown(), i = v.indexOf(key), top = v.length && fixed(v[0]) ? 1 : 0;
    return { label: labelOf(key), move: i >= top, added: key.startsWith('add:'), first: i === top, last: i === v.length - 1, shut: !narrow() && document.body.dataset.side === 'off', pen: !!AI };
  };
  const arrange = (rows, bl) => {
    before();
    S.layout = rows;
    if (bl) S.blocks = bl;
    settle();
    if (!F() || !F().order(shown())) reload();
    left(); panel();
  };
  const move = (key, to) => { // to = place among all rows, counted without the moved one
    const rows = copy(layout()), i = rows.findIndex((r) => r[0] === key), r = rows.splice(i, 1)[0];
    rows.splice(Math.max(to, rows.length && fixed(rows[0][0]) ? 1 : 0), 0, r);
    if (!same(rows, layout())) arrange(rows);
  };
  const act = (what, key) => {
    const rows = copy(layout()), i = rows.findIndex((r) => r[0] === key), v = shown(), at = v.indexOf(key);
    const back = ['Undo', () => step(undo, redo)];
    if (what === 'set') return aside(true);
    if (what === 'pen') { // the text that was clicked last, else the whole section
      const f = lastText && sectionOf(lastText) === key ? defOf(lastText) : null;
      return f && writable(f, lastText) ? rewrite(f, lastText) : rewriteAll(key);
    }
    if (what === 'up' || what === 'down') {
      const other = v[at + (what === 'up' ? -1 : 1)];
      if (!other || fixed(other)) return;
      const r = rows.splice(i, 1)[0], j = rows.findIndex((x) => x[0] === other);
      rows.splice(what === 'up' ? j : j + 1, 0, r);
      arrange(rows);
      if (F()) F().select(key, true);
    } else if (what === 'hide' || what === 'show') {
      rows[i][1] = what === 'show';
      if (what === 'hide' && current === key) current = '';
      if (what === 'show') { current = key; wantScroll = true; }
      arrange(rows);
      if (what === 'show' && F()) F().select(key, true);
      if (what === 'hide') toast(labelOf(key) + ' is hidden.', back);
    } else if (what === 'del') {
      const name = labelOf(key);
      if (current === key) current = '';
      arrange(rows.filter((r) => r[0] !== key), copy(blocks()).filter((b) => 'add:' + b.uid !== key));
      toast(name + ' was deleted.', back);
    } else if (what === 'dup') {
      const bl = copy(blocks()), j = bl.findIndex((b) => 'add:' + b.uid === key), twin = copy(bl[j]);
      twin.uid = newId();
      bl.splice(j + 1, 0, twin);
      rows.splice(i + 1, 0, ['add:' + twin.uid, true]);
      current = 'add:' + twin.uid; wantScroll = true;
      arrange(rows, bl);
    }
  };
  let lastText = '', count = 0;
  const newId = () => 'p' + Date.now().toString(36) + (count++).toString(36) + Math.random().toString(36).slice(2, 5);

  /* A new section shows at once what it looks like: start words, and photos of this site, a different one each time. */
  let photoNo = blocks().length;
  const fill = (type, over) => {
    const data = Object.assign(copy(types[type].start), over || {});
    const walk = (fields, d) => fields.forEach((f) => {
      if (f.type === 'image' && d[f.name] && M.photos.length) d[f.name] = M.photos[photoNo++ % M.photos.length];
      if (f.type === 'repeater') (d[f.name] || []).forEach((r) => walk(f.sub || [], r));
    });
    walk(types[type].fields, data);
    return { uid: newId(), type, data };
  };
  const leaves = (v, out) => { if (typeof v === 'string') out.push(v); else if (v && typeof v === 'object') Object.values(v).forEach((x) => leaves(x, out)); return out; };
  const examples = new Set(M.types.flatMap((t) => leaves(t.start, [])).filter((s) => /^(<p>)?(For example|Write )|^\$0,000$/.test(s)));
  const left_over = (b) => leaves(b.data, []).some((s) => examples.has(s.trim()));

  const addSection = (type, near, off, ready) => { // ready = content of a saved or pasted section
    const rows = copy(layout()), b = ready ? { uid: newId(), type, data: copy(ready) } : fill(type);
    let i = near ? rows.findIndex((r) => r[0] === near) + (off ? 1 : 0) : rows.length;
    if (rows.length && fixed(rows[0][0])) i = Math.max(1, i);
    rows.splice(i, 0, ['add:' + b.uid, true]);
    current = 'add:' + b.uid; wantScroll = true; place = null;
    arrange(rows, copy(blocks()).concat(b));
    fold_away();
  };
  const startWith = (id) => {
    const s = M.starters.find((x) => x.id === id);
    if (!s || blocks().length) return;
    const bl = s.blocks.map((b, i) => fill(b.type, Object.assign({}, obj(b.data), i ? {} : { title: C.title })));
    before();
    S.blocks = bl;
    S.layout = bl.map((b) => ['add:' + b.uid, true]);
    settle(); left(); panel(); reload();
  };

  /* ---------------------------------------------------------------- *
   * Left: sections to add, or the sections of this page
   * ---------------------------------------------------------------- */
  let view = 'add', place = null; // place = [section, 0 above | 1 below] chosen with a plus on the page
  const leftBox = h('aside', { class: 'bp-left', 'aria-label': 'Sections' });
  const closed = {};
  const left = () => {
    const y = leftBox.dataset.view === view ? leftBox.scrollTop : 0;
    leftBox.dataset.view = view;
    leftBox.replaceChildren(...(view === 'add' ? tiles() : list()).filter(Boolean));
    leftBox.scrollTop = y;
    Object.entries(tabs).forEach(([k, b]) => b.setAttribute('aria-pressed', String(k === view && document.body.dataset.left !== 'off')));
  };
  /* The panel lies over the page, so the page keeps its size; it goes away when the work goes on in the page. On a very wide screen it stands beside it. */
  const fold_away = () => { if (window.innerWidth >= 900 && window.innerWidth < 1800 && document.body.dataset.left !== 'off') { document.body.dataset.left = 'off'; left(); } };
  const shut = () => { place = null; document.body.dataset.left = 'off'; document.body.dataset.sheet = ''; left(); };
  const headed = (t) => h('div', { class: 'bp-top' }, h('h2', { class: 'bp-h' }, t), ib('close', 'Close this panel', shut));
  const show = (v) => { // the same button again closes the panel
    const off = v === view && document.body.dataset.left !== 'off' && !narrow();
    view = v;
    document.body.dataset.left = off ? 'off' : 'on';
    document.body.dataset.sheet = narrow() && document.body.dataset.sheet === 'left' && v === leftBox.dataset.view ? '' : 'left';
    left();
  };
  const tabs = {
    add: h('button', { type: 'button', onclick: () => { place = null; show('add'); } }, icon('add'), h('span', {}, 'Add')),
    sections: h('button', { type: 'button', onclick: () => show('sections') }, icon('layers'), h('span', {}, 'Sections')),
  };
  const group = (name, kids) => {
    const d = h('details', { class: 'bp-group' }, h('summary', {}, name, icon('down')), kids);
    d.open = !closed[name];
    d.addEventListener('toggle', () => { closed[name] = !d.open; });
    return d;
  };
  const tiles = () => {
    const names = [...new Set(M.types.filter((t) => !t.few).map((t) => t.group))], hidden = layout().filter((r) => !r[1]).map((r) => r[0]);
    return [
      headed('Add a section'),
      place ? h('p', { class: 'bp-place' }, h('span', {}, 'It goes ' + (place[1] ? 'below ' : 'above ') + (place[0] ? labelOf(place[0]) : 'the page') + '.'), ib('close', 'Choose another place', () => { place = null; left(); }))
        : h('p', { class: 'bp-note' }, 'Drag one onto the page, or click it' + (current ? ' to add it below the selected section.' : ' to add it at the end.')),
      M.saved.length ? group('Saved sections', h('div', { class: 'bp-tiles' }, M.saved.map((s) => h('div', { class: 'bp-kept' }, tile({ name: s.type, label: s.name, data: s.data }),
        M.canSave ? ib('close', 'Remove ' + s.name + ' from the saved sections', () => confirmBox('Remove this saved section?', '"' + s.name + '" goes from this list. Pages that use it keep it.', 'Remove', async () => { try { M.saved = (await call('saved', { remove: s.id })).saved; left(); } catch (e) { toast(e.message); } }, true)) : null)))) : null,
      ...names.map((g) => group(g, h('div', { class: 'bp-tiles' }, M.types.filter((t) => t.group === g && !t.few).map(tile)))),
      h('button', { type: 'button', class: 'bp-b bp-b--wide bp-paste', onclick: pasteBox }, icon('paste'), 'Paste from another site'),
      hidden.length ? group('Hidden on this page', h('ul', { class: 'bp-list' }, hidden.map((k) => row(k, false)))) : null,
    ];
  };
  const tile = (t) => {
    const el = h('button', { type: 'button', class: 'bp-tile', 'data-type': t.name, title: t.label, onclick: () => { const at = place || (current ? [current, 1] : ['', 1]); addSection(t.name, at[0], at[1], t.data); } }, h('span', { class: 'bp-tile__p', html: thumb(t.name) }), h('span', {}, t.label));
    el.addEventListener('pointerdown', (e) => carry(e, el, t));
    return el;
  };
  /* Sections to use again, on this site or on another one */
  const keepBox = (b) => ask('Save this section', { value: labelOf('add:' + b.uid), yes: 'Save', note: 'You find it under Add, on every page of this site. It is a copy: changing one page later does not change the others.' }, async (v) => {
    M.saved = (await call('saved', { name: v, type: b.type, data: b.data })).saved;
    left();
    toast('Saved. You find it under Add.');
  });
  const carryOff = async (b) => {
    try {
      const code = (await call('export', { type: b.type, data: b.data })).code;
      const by = h('textarea', { rows: 5, readonly: true, class: 'bp-code', 'aria-label': 'The copied section' });
      by.value = code;
      try { await navigator.clipboard.writeText(code); toast('Copied. On the other site: Add, then Paste from another site.'); } catch (e) { dialog('Copy this section', [h('p', {}, 'Copy all of this text. On the other site: Add, then Paste from another site.'), by]); by.select(); }
    } catch (e) { toast(e.message); }
  };
  const pasteBox = () => {
    const by = h('textarea', { rows: 5, class: 'bp-code', placeholder: 'Press Ctrl+V here', 'aria-label': 'The copied section' });
    const to = place || (current ? [current, 1] : ['', 1]);
    const ok = bt('Add section', 'bp-b--main', async () => {
      if (!by.value.trim()) return toast('Paste the copied section first.');
      ok.disabled = true; ok.textContent = 'Bringing photos over...';
      try {
        const r = await call('import', { code: by.value });
        Object.assign(media, obj(r.media)); Object.assign(posts, obj(r.posts));
        close();
        addSection(r.type, to[0], to[1], obj(r.data));
        if (r.notes.length) dialog('Please check this section', [h('ul', { class: 'bp-notes' }, r.notes.map((n) => h('li', {}, n)))]);
      } catch (e) { toast(e.message); ok.disabled = false; ok.textContent = 'Add section'; }
    });
    const close = dialog('Paste from another site', [h('p', {}, 'On the other site, open the section and press "Copy to another site". Then paste it here. Its photos come along, and it takes the look of this site.'), by, h('div', { class: 'bp-dlg__f' }, bt('Cancel', '', () => close()), ok)]);
    by.focus();
  };
  /** A click that follows letting go of a drag must not count. */
  const eat = () => { const f = (c) => { c.stopPropagation(); c.preventDefault(); }; window.addEventListener('click', f, true); setTimeout(() => window.removeEventListener('click', f, true), 0); };
  /* Dragging a tile onto the page. The pointer stays with the tile, also above the page (another document). */
  const carry = (e, el, t) => {
    if (e.button || e.pointerType === 'touch') return; // a finger taps, or scrolls the panel
    const x0 = e.clientX, y0 = e.clientY;
    let ghost = null, at = null, pos = null, tick = 0;
    const look = () => {
      const r = stage.getBoundingClientRect(), on = pos[0] > Math.max(r.left, leftBox.getBoundingClientRect().right) && pos[0] < r.right && pos[1] > r.top && pos[1] < r.bottom;
      at = F() ? F().drop(on ? (pos[1] - r.top) / scale : null) : null;
    };
    const mv = (m) => {
      pos = [m.clientX, m.clientY];
      if (!ghost) {
        if (Math.hypot(m.clientX - x0, m.clientY - y0) < 6) return;
        el.setPointerCapture(e.pointerId);
        ghost = h('div', { class: 'bp-ghost', html: thumb(t.name) });
        document.body.append(ghost);
        document.body.classList.add('is-dragging');
        tick = setInterval(look, 40); // also scrolls while the pointer rests near an edge
      }
      ghost.style.transform = `translate(${m.clientX - 40}px,${m.clientY - 20}px)`;
    };
    const end = (m) => {
      ['pointermove', 'pointerup', 'pointercancel'].forEach((n, i) => el.removeEventListener(n, i ? end : mv));
      clearInterval(tick);
      if (!ghost) return;
      ghost.remove();
      document.body.classList.remove('is-dragging');
      eat();
      look();
      const to = at;
      if (F()) F().drop(null);
      if (m.type === 'pointerup' && to) addSection(t.name, to[0], to[1], t.data);
    };
    el.addEventListener('pointermove', mv);
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', end);
  };

  const row = (key, on) => {
    const added = key.startsWith('add:'), fix = fixed(key), note = added ? typeName(block(key)) : !on ? 'Hidden' : '';
    const el = h('li', { class: 'bp-row' + (on ? '' : ' is-off') + (key === current ? ' is-now' : ''), 'data-key': key },
      h('span', { class: 'bp-grip', title: fix ? null : 'Drag to move' }, fix || !on ? null : icon('grip')),
      h('button', { type: 'button', class: 'bp-row__t', onclick: () => (on ? pick(key, true) : act('show', key)) }, h('span', {}, labelOf(key)), note && note !== labelOf(key) ? h('small', {}, note) : null),
      fix ? null : added ? ib('del', 'Delete ' + labelOf(key), () => act('del', key)) : ib(on ? 'eye' : 'off', (on ? 'Hide ' : 'Show ') + labelOf(key), () => act(on ? 'hide' : 'show', key)));
    if (!fix && on) el.addEventListener('pointerdown', (e) => grab(e, el, key));
    return el;
  };
  const list = () => [
    headed('Sections on this page'),
    h('p', { class: 'bp-note' }, 'Drag a section to move it. The eye hides it.'),
    h('ul', { class: 'bp-list' }, layout().map((r) => row(r[0], r[1]))),
    P && !layout().length ? h('p', { class: 'bp-note' }, 'No sections yet.') : null,
    h('button', { type: 'button', class: 'bp-b bp-b--wide', onclick: () => { place = null; view = 'add'; left(); } }, icon('plus'), 'Add a section'),
  ];
  /* Moving a row with mouse or finger: the row stays in the list, a line shows where it will land. */
  const grab = (e, el, key) => {
    if (e.button || e.target.closest('.bp-ib')) return;
    if (e.pointerType !== 'mouse' && !e.target.closest('.bp-grip')) return; // a finger on the name scrolls the list
    const y0 = e.clientY, rows = [...leftBox.querySelectorAll('.bp-row')].filter((x) => x.querySelector('.bp-grip svg'));
    let on = false, at = null;
    const over = (y) => {
      rows.forEach((x) => x.classList.remove('is-over', 'is-under'));
      at = null;
      const hit = rows.find((x, i) => { const b = x.getBoundingClientRect(); return y < b.bottom || i === rows.length - 1; });
      const b = hit.getBoundingClientRect(), low = y > b.top + b.height / 2;
      if (hit !== el) { at = { key: hit.dataset.key, low }; hit.classList.add(low ? 'is-under' : 'is-over'); }
      const s = leftBox.getBoundingClientRect();
      if (y < s.top + 40) leftBox.scrollTop -= 12; else if (y > s.bottom - 40) leftBox.scrollTop += 12;
    };
    const mv = (m) => { if (!on && Math.abs(m.clientY - y0) < 5) return; on = true; el.classList.add('is-drag'); document.body.classList.add('is-dragging'); over(m.clientY); };
    const end = (m) => {
      ['pointermove', 'pointerup', 'pointercancel'].forEach((n, i) => window.removeEventListener(n, i ? end : mv));
      document.body.classList.remove('is-dragging');
      [el].concat(rows).forEach((x) => x.classList.remove('is-drag', 'is-over', 'is-under'));
      if (!on) return;
      eat();
      if (m.type === 'pointerup' && at) { const rest = layout().map((x) => x[0]).filter((k) => k !== key); move(key, rest.indexOf(at.key) + (at.low ? 1 : 0)); }
    };
    window.addEventListener('pointermove', mv);
    window.addEventListener('pointerup', end);
    window.addEventListener('pointercancel', end);
  };

  /* ---------------------------------------------------------------- *
   * Right: settings of the selected section, or of the page
   * ---------------------------------------------------------------- */
  const right = h('aside', { class: 'bp-side', 'aria-label': 'Settings' });
  let tab = 'content';
  /* The settings beside the page can be closed, for the page in full width. The choice is kept on this computer. */
  const narrow = () => window.innerWidth < 900;
  const aside = (on) => {
    const was = document.body.dataset.side;
    document.body.dataset.side = on ? 'on' : 'off';
    if (on && was === 'off') panel(); // boxes measure their height when they are seen
    bSide.setAttribute('aria-pressed', String(on));
    bSide.title = on ? 'Close the settings, for a wider page' : 'Open the settings';
    bSide.setAttribute('aria-label', bSide.title);
    try { window.localStorage.setItem('bp-side', on ? 'on' : 'off'); } catch (e) { /* only a habit */ }
    if (F()) F().tools();
  };
  const bSide = ib('side', '', () => aside(document.body.dataset.side === 'off'));
  const panel = (path) => {
    if (current && P && !sec(current) && !block(current)) current = '';
    const y = right.dataset.key === current ? right.scrollTop : 0;
    right.dataset.key = current;
    right.replaceChildren(...(current ? settings(current) : pageSettings()).filter(Boolean));
    right.scrollTop = y;
    if (path) point(path);
  };
  const point = (path, focus) => {
    const find = () => [...right.querySelectorAll('[data-path]')].find((e) => e.dataset.path === path);
    let el = find();
    if (!el && tab !== 'content') { tab = 'content'; panel(); el = find(); }
    right.querySelectorAll('.is-on').forEach((e) => e.classList.remove('is-on'));
    if (!el) return;
    for (let d = el.closest('details'); d; d = d.parentElement.closest('details')) d.open = true;
    const box = el.closest('.bp-f') || el;
    box.classList.add('is-on');
    box.scrollIntoView({ block: 'nearest' });
    if (focus && el.focus) el.focus();
  };
  const pick = (key, scroll, path, focus) => {
    const other = current !== key;
    current = key;
    if (F()) F().select(key, scroll);
    if (other) { panel(); if (!place) left(); if (!narrow()) document.body.dataset.sheet = ''; }
    if (path && focus && !narrow() && document.body.dataset.side === 'off') aside(true);
    if (path) point(path, focus);
  };
  const unpick = () => { current = ''; if (F()) F().select(''); panel(); left(); };

  const line = (ic, label, run, at) => h(at && at.href ? 'a' : 'button', Object.assign(at && at.href ? {} : { type: 'button', onclick: run }, at || {}), icon(ic), h('span', {}, label));

  /* Title and description for Google: shown as Google shows them, with the room there is. */
  const google = () => {
    if (!P) return null;
    const T = 'x:head~title', D = 'x:head~desc', path = String(C.live).replace(/^https?:\/\//, '').replace(/[?#].*$/, '').split('/').filter(Boolean);
    const t = h('input', { type: 'text', id: 'bp-gt', 'data-path': T }), d = h('textarea', { id: 'bp-gd', rows: 3, 'data-path': D }), tn = h('span', {}), dn = h('span', {}), st = h('b', {}), sd = h('p', {});
    t.value = get(T) || ''; d.value = get(D) || '';
    const room = (el, n, min, max) => { el.textContent = !n ? 'Empty: made from the page' : n + ' letters. ' + (n > max ? 'Google will cut the end off.' : n < min ? 'There is room for more.' : 'Good length.'); el.dataset.s = !n || (n >= min && n <= max) ? 'ok' : 'wait'; };
    const draw = () => { st.textContent = t.value || C.title; sd.textContent = d.value || 'Google picks some words from the page.'; room(tn, t.value.trim().length, 30, 60); room(dn, d.value.trim().length, 70, 160); };
    t.addEventListener('input', () => { set(T, t.value); draw(); });
    d.addEventListener('input', () => { grow(d); set(D, d.value); draw(); });
    draw();
    const box = h('details', { class: 'bp-item bp-fold bp-google' }, h('summary', {}, icon('search'), h('span', {}, 'How it looks in Google')),
      h('div', { class: 'bp-gcard', 'aria-hidden': 'true' }, h('small', {}, path.join(' \u203a ')), st, sd),
      h('div', { class: 'bp-f' }, named(h('label', { for: 'bp-gt' }, 'Title'), { type: 'text', name: 'title', label: 'Title for Google', max: 60 }, T), t, h('p', { class: 'bp-note' }, tn)),
      h('div', { class: 'bp-f' }, named(h('label', { for: 'bp-gd' }, 'Description'), { type: 'textarea', name: 'desc', label: 'Description for Google', max: 155 }, D), d, h('p', { class: 'bp-note' }, dn)),
      h('p', { class: 'bp-note' }, 'Say what the page is about, with the words people search for. Give every page its own title. Google decides in the end what it shows.'));
    box.open = googleOpen;
    box.addEventListener('toggle', () => { googleOpen = box.open; if (box.open) grow(d); });
    return box;
  };
  let googleOpen = false;
  /* The photo that WhatsApp, Facebook and others show with a link to this page. */
  const shared = () => {
    if (!P) return null;
    const v = Number(get(SHARE)) || 0, mine = 'head~image' in S.x || 'head~image' in obj(C.x), url = (media[v] || {}).url || media[SHARE];
    const box = h('details', { class: 'bp-item bp-fold bp-share' }, h('summary', {}, icon('external'), h('span', {}, 'When somebody shares the link')),
      h('button', { type: 'button', class: 'bp-ph', 'data-path': SHARE, 'aria-label': 'Choose the photo of a shared link', onclick: () => choosePhoto(SHARE) }, url ? h('img', { src: url, alt: '', loading: 'lazy' }) : h('span', {}, 'Choose a photo')),
      mine && v ? bt("Use the site's own photo", 'bp-b--small', () => { if (set(SHARE, 'head~image' in obj(C.x) ? 0 : Number(obj(P.x)['head~image']) || 0)) { reload(); panel(); } }) : null,
      h('p', { class: 'bp-note' }, 'WhatsApp, Facebook and others show this photo with the title and description above. A wide photo without words on it works best.'));
    box.open = sharedOpen;
    box.addEventListener('toggle', () => { sharedOpen = box.open; });
    return box;
  };
  let sharedOpen = false;

  const settings = (key) => {
    const i = info(key), b = block(key), s = sec(key);
    const top = h('div', { class: 'bp-top' }, h('h2', { class: 'bp-h' }, b ? typeName(b) : s ? s.label : ''), ib('close', 'Close section settings', unpick));
    const acts = i.move ? h('div', { class: 'bp-acts' }, ib('up', 'Move up', () => act('up', key), { disabled: i.first }), ib('down', 'Move down', () => act('down', key), { disabled: i.last }),
      i.added ? [ib('dup', 'Copy section', () => act('dup', key)), ib('del', 'Delete section', () => act('del', key))] : ib('off', 'Hide section', () => act('hide', key))) : null;
    const pen = AI && textsIn(key).length > 1 ? h('button', { type: 'button', class: 'bp-b bp-b--wide bp-b--pen', onclick: () => rewriteAll(key) }, icon('pen'), 'Rewrite this section') : null;
    if (b && !types[b.type]) return [top, acts, h('p', { class: 'bp-note' }, 'The plugin or theme that shows this section is switched off, so visitors do not see it. What is in it is kept. It comes back when that plugin is switched on again.')];
    if (b) {
      const all = types[b.type].fields, style = all.filter((f) => f.style), rest = all.filter((f) => !f.style), p = 'b:' + b.uid + '.';
      const foot = h('div', { class: 'bp-menu' }, M.canSave ? line('keep', 'Save to use again', () => keepBox(block(key))) : null, line('dup', 'Copy to another site', () => carryOff(block(key))));
      if (!style.length) return [top, acts, pen, ...rest.map((f) => field(f, p + f.name)), foot];
      const seg = h('div', { class: 'bp-seg', role: 'group', 'aria-label': 'Settings' }, [['content', 'Content'], ['style', 'Style']].map(([t, l]) => h('button', { type: 'button', 'aria-pressed': String(tab === t), onclick: () => { tab = t; panel(); } }, l)));
      return [top, acts, seg, tab === 'style' ? null : pen, ...(tab === 'style' ? style : rest).map((f) => field(f, p + f.name)),
        tab === 'style' ? h('p', { class: 'bp-note bp-sep' }, 'Letters, sizes, colours and buttons follow this site\'s own design, so every section matches.') : foot];
    }
    if (!s) return [top];
    const own = s.engine.filter((k) => engine[k]), xs = s.fields.map((f) => field(f, 'x:' + f.name));
    const note = own.map((k) => engine[k].note).find(Boolean);
    const main = own.length === 1 ? engine[own[0]].fields.map((f) => field(f, 'f:' + f.name)) : own.map((k) => fold(engine[k].label, engine[k].fields.map((f) => field(f, 'f:' + f.name))));
    return [top, acts, note ? h('p', { class: 'bp-note' }, note) : null, pen, ...main,
      ...(own.length && xs.length ? [fold('Other words and photos here (' + xs.length + ')', xs)] : xs),
      !own.length && !xs.length ? h('p', { class: 'bp-note' }, 'This section shows other pages of the site. Change its words on those pages: click a card to open the page it comes from.') : null];
  };
  const fold = (name, kids) => h('details', { class: 'bp-item bp-fold' }, h('summary', {}, icon('next'), h('span', {}, name)), kids);

  /** Nothing selected: the page itself. */
  const pageSettings = () => {
    const live = isLive(), used = P ? P.sections.flatMap((s) => s.engine) : [], free = P ? Object.keys(engine).filter((k) => !used.includes(k)) : [];
    const t = h('input', { type: 'text', id: 'bp-pt', oninput: () => { ok.hidden = false; } }), u = h('input', { type: 'text', id: 'bp-pu', placeholder: 'made-from-the-name', oninput: () => { ok.hidden = false; } });
    t.value = C.title; u.value = C.slug;
    const ok = bt('Save', 'bp-b--main bp-b--small', async () => {
      ok.disabled = true;
      try { await flush(); const r = await call(M.id + '/page', { title: t.value, slug: u.value }); C = r.content; base = C.modified; name.textContent = C.title; if (changed()) { saved = ''; later(); } panel(); reload(); toast('Saved.'); } catch (e) { toast(e.message); ok.disabled = false; }
    }, { hidden: true });
    return [
      h('div', { class: 'bp-top' }, h('h2', { class: 'bp-h' }, 'This ' + M.kind)),
      h('p', { class: 'bp-note' }, M.canPublish ? 'Click any words or photo on the page to change them.' : 'Click any words or photo on the page to change them. Somebody with the right to publish puts it on the site.'),
      M.canPublish ? h('div', { class: 'bp-f' }, h('label', { for: 'bp-pt' }, 'Name'), t) : null,
      M.canPublish && !live ? h('div', { class: 'bp-f' }, h('label', { for: 'bp-pu' }, 'Address'), u, h('p', { class: 'bp-note' }, 'The last part of the link. It cannot be changed here once the page is on the site.')) : null,
      h('div', { class: 'bp-f' }, ok),
      google(),
      shared(),
      h('div', { class: 'bp-menu' },
        live ? line('external', 'See it on the site', null, { href: C.live, target: '_blank' }) : null,
        line('undo', 'Throw away my changes', () => confirmBox('Throw away your changes?', 'Everything since the last publish is removed.' + (live ? ' The page on the site stays as it is.' : ''), 'Throw away', () => { before(); S = tidy(null); settle(); left(); panel(); reload(); toast('Your changes were removed.', ['Undo', () => step(undo, redo)]); }, true), { disabled: !changed() }),
        (C.versions || []).length ? line('back', 'Earlier versions (' + C.versions.length + ')', versions) : null,
        C.status === 'publish' && M.canPublish && !M.front ? line('off', 'Take off the site', () => confirmBox('Take this ' + M.kind + ' off the site?', 'Visitors can no longer open it. It stays here as a draft, and Publish puts it back.', 'Take off', () => takeOff(false), true)) : null,
        line('page', 'Match the site\'s look again', () => measure(true)),
        line('wp', 'Open the WordPress Edit screen', null, { href: M.back })),
      free.length ? h('div', { class: 'bp-more' }, h('h3', {}, 'More settings of this ' + M.kind), free.map((k) => fold(engine[k].label, [engine[k].note ? h('p', { class: 'bp-note' }, engine[k].note) : null].concat(engine[k].fields.map((f) => field(f, 'f:' + f.name))).filter(Boolean)))) : null,
    ];
  };
  const takeOff = async (force) => {
    try {
      await flush();
      const r = await call(M.id + '/hide', { force });
      C = r.content; base = C.modified; panel(); bar();
      toast('It is off the site.');
    } catch (e) {
      if (e.code === 'needed') confirmBox('This page is still needed', e.message, 'Take off anyway', () => takeOff(true), true);
      else toast(e.message);
    }
  };
  /** The page as it was before each of the last publishes: look at it, or put it back. */
  const versions = () => {
    const close = dialog('Earlier versions', [h('p', { class: 'bp-note' }, 'The page as it was before each of the last changes on the site, the newest first.'),
      h('div', { class: 'bp-vers' }, C.versions.map((v) => h('div', {}, h('span', {}, h('b', {}, 'Before ' + v.when), h('small', {}, (v.back ? 'Then an earlier version was brought back' : 'Then it was published') + (v.who ? ' by ' + v.who : ''))),
        h('a', { class: 'bp-b bp-b--small', href: M.view + '&bpv=' + v.id, target: '_blank', rel: 'noopener', 'aria-label': 'Look at the version before ' + v.when }, 'Look'),
        M.canPublish ? bt('Bring back', 'bp-b--small', () => { close(); confirmBox('Bring back this version?', 'The page goes back to how it was before ' + v.when + '.' + (changed() ? ' Changes you have not published are removed.' : '') + ' What is on the site now is kept in this list.', 'Bring it back', () => restore(false, v.id), true); }, { 'aria-label': 'Bring back the version before ' + v.when }) : null)))]);
  };
  const restore = async (force, version) => {
    try {
      await flush();
      const r = await call(M.id + '/restore', { force: !!force, version });
      takeContent(r.content); current = ''; left(); panel(); reload(); bar();
      toast('The earlier version is back on the site.', ['View page', () => go(C.live)]);
    } catch (e) {
      if (e.code === 'later') confirmBox('Newer changes would be lost', e.message + ' Going back also removes those changes.', 'Go back anyway', () => restore(true, version), true);
      else toast(e.message);
    }
  };
  const measure = async (say) => {
    if (say) toast('Reading the look of the site...');
    try {
      const r = await call('look', { look: await window.BPLook(M.home) });
      if (r.css && F()) F().look(r.css);
      if (say) toast(r.css ? 'Added sections now match the site.' : 'The look could not be read; the plain one is used.');
    } catch (e) { if (say) toast(e.message); }
  };

  /* ---------------------------------------------------------------- *
   * Fields
   * ---------------------------------------------------------------- */
  let ids = 0;
  /* A pasted video or map (class-embed.php) is made by the server: the page is loaded again to show it. */
  const embeds = (v) => /youtu\.?be|vimeo\.com|google\.[a-z.]+\/maps|maps\.google\.|openstreetmap\.org|(<|&lt;)iframe|\[embed/i.test(v || '');
  const typed = (path, v) => { if (set(path, v) && (!v || !F() || !F().text(path, strip(v)) || embeds(v))) reloadSoon(embeds(v) ? 1200 : 0); };
  /* "Rewrite" (rewrite.js): on every text box, on the whole section, and on the page itself. */
  const AI = M.ai && (M.ai.on || M.ai.settings);
  const writable = (f, path) => {
    const v = get(path), k = /(^|_)(url|link|email|phone|tel|map|video|code|date|price|icon|id|slug|shortcode)$|^to$/i;
    return !!AI && !f.style && ['text', 'textarea', 'wysiwyg'].includes(f.type) && !k.test(f.name || '') && (v === undefined || v === null || typeof v === 'string') && !/^\s*(https?:\/\/\S+|[^\s@]+@[^\s@]+|[\d\s.,:+$\u20ac%\/-]+|\[[^\]]+\])\s*$/.test(v || '');
  };
  const item = (f, path) => {
    const v = strip(String(get(path) || ''));
    return { path, text: v, label: f.label || 'Text', kind: f.type === 'wysiwyg' || /<(p|a|strong|em|br|ul|li|span|b|i)\b/i.test(v) ? 'html' : f.type === 'text' ? 'line' : 'text', max: f.max || 0 };
  };
  /** The chosen versions go into the draft: one step back with Undo, however many texts there are. */
  const write = (list) => {
    const n = undo.length;
    lastPath = '';
    list.forEach(([path, v]) => typed(path, /^\*\*[^*]*\*\*$/.test(String(get(path) || '')) ? '**' + v + '**' : v));
    undo.splice(n + 1);
    panel(list.length === 1 ? list[0][0] : undefined);
    toast(list.length === 1 ? 'The new text is on the page.' : list.length + ' new texts are on the page.', ['Undo', () => step(undo, redo)]);
  };
  const nameOf = (path) => { const k = sectionOf(path); return k && (sec(k) || block(k)) ? labelOf(k) : ''; };
  const rewrite = (f, path) => window.BPWrite([item(f, path)], nameOf(path), write);
  const penOf = (f, path) => (writable(f, path) ? h('button', { type: 'button', class: 'bp-pen', title: 'Other versions of this text', 'aria-label': 'Rewrite: ' + f.label, onclick: () => rewrite(f, path) }, icon('pen'), 'Rewrite') : null);
  /** Every text of a section, also those in lists. */
  const textsIn = (key) => {
    const out = [], walk = (fields, base) => fields.forEach((f) => {
      const path = base + f.name;
      if (f.type === 'repeater') (get(path) || []).forEach((r, i) => walk((f.sub || []).map((s) => Object.assign({}, s, { label: (f.label ? f.label + ' ' + (i + 1) + ', ' : '') + s.label })), path + '.' + i + '.'));
      else if (writable(f, path) && String(get(path) || '').trim()) out.push(item(f, path));
    });
    const b = block(key), s = sec(key);
    if (b) walk(typeOf(b).fields, 'b:' + b.uid + '.');
    else if (s) { s.engine.filter((k) => engine[k]).forEach((k) => walk(engine[k].fields, 'f:')); walk(s.fields, 'x:'); }
    return out;
  };
  const rewriteAll = (key) => {
    const l = textsIn(key);
    if (!l.length) return toast('This section has no texts of its own.');
    if (l.length > 40) toast('This section is long: the first 40 texts are rewritten.');
    window.BPWrite(l.slice(0, 40), labelOf(key), write);
  };
  const strip = (v) => (/^\*\*[^*]*\*\*$/.test(v) ? v.slice(2, -2) : v); // the themes' mark for a highlighted word
  const named = (label, f, path) => { const pen = penOf(f, path); return pen ? h('div', { class: 'bp-lab' }, label, pen) : label; };
  const wrap = (f, path, ...kids) => {
    kids[0].id = kids[0].id || 'bpf' + ++ids;
    const more = path[0] === 'x' && P && P.shared.includes(split(path).head);
    return h('div', { class: 'bp-f bp-f--' + f.type + (f.half ? ' bp-f--half' : '') + (f.style ? ' bp-f--row' : '') }, named(h('label', { for: kids[0].id }, f.label), f, path), ...kids, f.help ? h('p', { class: 'bp-note' }, f.help) : null,
      more ? h('p', { class: 'bp-note' }, 'These words come from the site\'s settings. Here you change them for this page only.') : null);
  };
  const needed = (path, el) => { // an emptied text the design needs comes back
    let was = '';
    el.addEventListener('focus', () => { was = el.value; });
    el.addEventListener('blur', () => { if (!el.value.trim() && was.trim() && !mayBeEmpty(path)) { el.value = was; typed(path, was); } });
  };
  /* The photo library of WordPress: loaded when the first photo is chosen, its files in their own order. */
  let lib = null;
  const library = () => lib || (lib = (async () => {
    const r = await fetch(M.library, { credentials: 'same-origin' }), html = await r.text();
    if (!r.ok || r.redirected) throw new Error(r.status === 403 ? 'Your account cannot use the photo library.' : 'You are logged out. Log in again in another tab, then choose the photo.');
    const doc = new DOMParser().parseFromString(html, 'text/html'), first = document.querySelector('link[rel=stylesheet]');
    for (const el of [...doc.head.children, ...doc.body.children]) {
      if (el.tagName !== 'SCRIPT') { // styles stand before the editor's own
        if (/^(LINK|STYLE)$/.test(el.tagName)) first.before(document.importNode(el, true)); else document.body.append(document.importNode(el, true));
        continue;
      }
      const s = document.createElement('script');
      [...el.attributes].forEach((a) => s.setAttribute(a.name, a.value));
      s.textContent = el.textContent;
      const there = !el.src ? null : new Promise((ok, no) => { s.onload = ok; s.onerror = () => no(new Error('The photo library did not load. Check your connection and try again.')); });
      document.body.append(s);
      await there;
    }
    if (!window.wp || !window.wp.media) throw new Error('The photo library did not load. Try again.');
  })().catch((e) => { lib = null; throw e instanceof TypeError ? new Error('No connection. Try again when you are online.') : e; }));
  /* The description of a photo is kept in the photo library. It is asked for once, when a photo has none. */
  const hasAlt = (path) => path !== SHARE && defOf(path).label !== 'Photo behind';
  const describe = (id, path) => ask('What is on this photo?', { hint: 'For example: elephants at a river in Tarangire', yes: 'Save', no: 'Skip', note: 'One short sentence. Google reads it, and so do people who cannot see the photo. It is kept with the photo, for every page that shows it.' }, async (v) => {
    if (!v) throw { message: 'Write what is on the photo, or press Skip.' };
    media[id].alt = (await call('alt', { id, alt: v })).alt;
    panel(path);
  });
  const choosePhoto = async (path) => {
    if (!window.wp || !window.wp.media) {
      if (lib) return; // a second click while it loads
      const slow = setTimeout(() => toast('Opening your photos...'), 400);
      try { await library(); } catch (e) { return toast(e.message); } finally { clearTimeout(slow); }
    }
    const fr = window.wp.media({ title: 'Choose a photo', library: { type: 'image' }, multiple: false, button: { text: 'Use this photo' } });
    const now = Number(get(path)) || 0;
    fr.on('open', () => { fr.content.mode('browse'); if (now) { const a = window.wp.media.attachment(now); a.fetch(); fr.state().get('selection').reset([a]); } });
    fr.on('select', () => {
      const a = fr.state().get('selection').first().toJSON(), z = a.sizes || {};
      media[a.id] = { thumb: (z.medium || z.full || a).url, url: (z.large || z.full || a).url, alt: String(a.alt || '').trim() };
      if (set(path, a.id)) { reload(); panel(path); }
      if (!media[a.id].alt && hasAlt(path)) describe(a.id, path);
    });
    fr.open();
  };
  const field = (f, path) => {
    const v = get(path);
    switch (f.type) {
      case 'textarea': {
        const el = h('textarea', { 'data-path': path, rows: Math.max(2, f.rows || 2), oninput: () => { grow(el); typed(path, el.value); } });
        el.value = v || '';
        requestAnimationFrame(() => grow(el));
        needed(path, el);
        return wrap(f, path, el);
      }
      case 'select': {
        const c = f.choices || [];
        if (c.length > 1 && c.length < 5 && !f.half) {
          const el = h('div', { class: f.swatch ? 'bp-swatch' : 'bp-seg', role: 'group', 'aria-label': f.label, 'data-path': path }, c.map(([k, t]) => h('button', { type: 'button', 'data-v': k, title: t, 'aria-pressed': String((v || c[0][0]) === k), onclick: () => { if (set(path, k)) { reload(); panel(); } } }, f.swatch ? h('i', {}) : null, h('span', {}, t))));
          return wrap(f, path, el);
        }
        const el = h('select', { 'data-path': path, onchange: () => { if (set(path, el.value)) reload(); } }, c.map(([k, t]) => h('option', { value: k }, t)));
        el.value = v || '';
        return wrap(f, path, el);
      }
      case 'true_false': {
        const el = h('input', { type: 'checkbox', 'data-path': path, onchange: () => { if (set(path, el.checked)) reload(); } });
        el.checked = !!v;
        return h('label', { class: 'bp-f bp-check' }, el, f.label);
      }
      case 'image': {
        const url = (media[v] || {}).thumb || (path[0] === 'x' ? media[path] : '');
        return h('div', { class: 'bp-f' }, h('span', { class: 'bp-l' }, f.label),
          h('button', { type: 'button', class: 'bp-ph', 'data-path': path, 'aria-label': 'Choose a photo: ' + f.label, onclick: () => choosePhoto(path) }, url ? h('img', { src: url, alt: '', loading: 'lazy' }) : h('span', {}, 'Choose a photo')),
          v && media[v] && hasAlt(path) ? (media[v].alt ? h('p', { class: 'bp-note' }, 'Description: ' + media[v].alt) : media[v].alt === '' ? bt('Describe this photo', 'bp-b--small', () => describe(v, path)) : null) : null,
          v && path[0] === 'b' ? bt('Remove photo', 'bp-b--small', () => { if (set(path, 0)) { reload(); panel(path); } }) : null,
          f.help ? h('p', { class: 'bp-note' }, f.help) : null);
      }
      case 'icon': return iconField(f, path);
      case 'link': return linkField(f, path);
      case 'wysiwyg': return richField(f, path);
      case 'relationship':
      case 'post_object': return postsField(f, path);
      case 'repeater': return listField(f, path);
      case 'checkbox': {
        const now = () => get(path) || [];
        return h('div', { class: 'bp-f' }, h('span', { class: 'bp-l' }, f.label), (f.choices || []).map(([k, t]) => { const el = h('input', { type: 'checkbox', onchange: () => { if (set(path, (f.choices || []).map((c) => c[0]).filter((c) => (c === k ? el.checked : now().includes(c))))) reload(); } }); el.checked = now().includes(k); return h('label', { class: 'bp-check' }, el, t); }));
      }
      default: {
        const el = h('input', { type: f.type === 'number' ? 'number' : 'text', 'data-path': path, oninput: () => typed(path, el.value) });
        el.value = v === undefined || v === null || typeof v === 'object' ? '' : v;
        needed(path, el);
        return wrap(f, path, el);
      }
    }
  };
  const grow = (el) => { el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight + 2, 320) + 'px'; };
  /* Icons: a library with a search, read when it is opened for the first time. The page gets only the drawing that was chosen. */
  let icons = null;
  const known = obj(M.icons.known), draw = (d) => { const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), p = document.createElementNS('http://www.w3.org/2000/svg', 'path'); s.setAttribute('viewBox', '0 0 24 24'); p.setAttribute('d', d); s.append(p); return h('span', { class: 'bp-glyph', 'aria-hidden': 'true' }, s); };
  const iconName = (v) => (v === 'none' ? 'No icon' : known[v] ? known[v][0] : (v.split('|')[0].replace(/^brand-/, '').replace(/-/g, ' ').replace(/^./, (c) => c.toUpperCase())) || 'Tick');
  const iconField = (f, path) => {
    const v = String(get(path) || 'check'), d = v === 'none' ? '' : v.split('|')[1] || (known[v] || known.check)[1];
    return h('div', { class: 'bp-f' }, h('span', { class: 'bp-l' }, f.label), h('button', { type: 'button', class: 'bp-post bp-iconb', 'data-path': path, 'aria-label': 'Choose an icon. Now: ' + iconName(v), onclick: () => chooseIcon(path) }, draw(d), h('span', {}, iconName(v)), h('small', {}, 'Change')));
  };
  const chooseIcon = async (path) => {
    try { if (!icons) { const r = await fetch(M.icons.all); if (!r.ok) throw 0; icons = Object.entries(await r.json()); } } catch (e) { return toast('The icons did not load. Try again.'); }
    const now = String(get(path) || ''), box = h('div', { class: 'bp-icons' }), q = h('input', { type: 'search', placeholder: 'Search: tent, car, beach, phone...', 'aria-label': 'Search icons' });
    const put = (v) => { close(); if (set(path, v)) { reload(); panel(path); } };
    const one = (v, name, d) => h('button', { type: 'button', title: name, 'aria-label': name, 'aria-pressed': String(v === now), onclick: () => put(v) }, draw(d));
    const show = () => {
      const w = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean), hits = icons.filter(([n, i]) => w.every((x) => (n + ' ' + i[0] + ' ' + i[1]).toLowerCase().includes(x)));
      if (w[0]) hits.sort((a, b) => b[0].includes(w[0]) - a[0].includes(w[0])); // the name before the other words
      const sets = w.length ? [['', hits]] : [...new Set(hits.map((x) => x[1][0]))].map((g) => [g, hits.filter((x) => x[1][0] === g)]);
      box.replaceChildren(...sets.flatMap(([g, l]) => [g ? h('h3', {}, g) : '', h('div', {}, l.map(([n, i]) => one(n + '|' + i[2], iconName(n), i[2])))]));
      if (!hits.length) box.append(h('p', { class: 'bp-note' }, 'No icon with that word. Try a simpler one, in English.'));
      else if (!w.length) box.prepend(h('h3', {}, 'Used most'), h('div', {}, Object.entries(known).map(([n, i]) => one(n, i[0], i[1])), h('button', { type: 'button', class: 'bp-noicon', 'aria-pressed': String(now === 'none'), onclick: () => put('none') }, 'No icon')));
      box.scrollTop = 0;
    };
    q.addEventListener('input', show);
    show();
    const close = dialog('Choose an icon', [q, box]);
    box.closest('dialog').classList.add('bp-dlg--big');
    q.focus();
  };
  const linkField = (f, path) => {
    const v = get(path) || {}, part = (k, x) => { const now = Object.assign({ title: '', url: '', target: '' }, get(path), { [k]: x }); if (set(path, now)) { if (!(k === 'title' && x && now.url && F() && F().text(path + '.title', x))) reloadSoon(); } };
    const t = h('input', { type: 'text', 'data-path': path + '.title', placeholder: 'Words on the button', 'aria-label': f.label + ': words', oninput: () => part('title', t.value) });
    if (path[0] === 'x') { let was = ''; t.addEventListener('focus', () => { was = t.value; }); t.addEventListener('blur', () => { if (!t.value.trim()) { t.value = was; part('title', was); } }); }
    const u = h('input', { type: 'text', list: 'bp-links', placeholder: 'Page or address', 'aria-label': f.label + ': address', onchange: () => { const hit = M.links.find((l) => l[0] === u.value); if (hit) u.value = hit[1]; part('url', u.value.trim()); } });
    const n = h('input', { type: 'checkbox', onchange: () => part('target', n.checked ? '_blank' : '') });
    t.value = v.title || ''; u.value = v.url || ''; n.checked = v.target === '_blank';
    return h('div', { class: 'bp-f' }, h('span', { class: 'bp-l' }, f.label), t, u, h('label', { class: 'bp-check' }, n, 'Open in a new tab'));
  };
  const richField = (f, path) => {
    const el = h('div', { class: 'bp-rich', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': f.label, 'data-path': path });
    el.innerHTML = clean(get(path) || '');
    el.addEventListener('input', () => typed(path, el.innerHTML));
    el.addEventListener('paste', (e) => { e.preventDefault(); document.execCommand('insertText', false, e.clipboardData.getData('text/plain')); });
    const cmd = (c, a) => { el.focus(); document.execCommand('defaultParagraphSeparator', false, 'p'); document.execCommand(c, false, a); typed(path, el.innerHTML); };
    const keep = { onmousedown: (e) => e.preventDefault() };
    return h('div', { class: 'bp-f' }, named(h('span', { class: 'bp-l' }, f.label), f, path),
      h('div', { class: 'bp-tools' },
        h('button', Object.assign({ type: 'button', class: 'bp-ib', title: 'Bold', 'aria-label': 'Bold', onclick: () => cmd('bold') }, keep), h('b', {}, 'B')),
        h('button', Object.assign({ type: 'button', class: 'bp-ib', title: 'Italic', 'aria-label': 'Italic', onclick: () => cmd('italic') }, keep), h('i', {}, 'I')),
        ib('list', 'List', () => cmd('insertUnorderedList'), keep),
        ib('link', 'Link', () => {
          const s = window.getSelection(), r = s.rangeCount && el.contains(s.anchorNode) ? s.getRangeAt(0).cloneRange() : null;
          if (!r || r.collapsed) return toast('Select the words for the link first.');
          ask('Link to', { list: 'bp-links', hint: 'Page or address' }, (u) => { const hit = M.links.find((l) => l[0] === u); setTimeout(() => { el.focus(); s.removeAllRanges(); s.addRange(r); cmd(u ? 'createLink' : 'unlink', hit ? hit[1] : u); }, 0); });
        }, keep)),
      el, f.help ? h('p', { class: 'bp-note' }, f.help) : null);
  };
  /* Stored text is shown in this screen too: without anything that could run. */
  const clean = (html) => {
    const d = new DOMParser().parseFromString(html, 'text/html');
    d.querySelectorAll('script,style,object,embed,form,link,meta,base,svg,math,template,noscript').forEach((x) => x.remove());
    d.querySelectorAll('*').forEach((x) => [...x.attributes].forEach((a) => { 
      const v = a.value.replace(/[\s\u0000-\u001f]/g, '');
      if (/^(on|srcdoc$)/i.test(a.name) || /^(javascript|vbscript):/i.test(v) || (x.nodeName === 'IFRAME' && a.name === 'src' && !/^(https?:)?\/\//i.test(v))) x.removeAttribute(a.name); // a map or video from its own site may stay
    }));
    return d.body.innerHTML;
  };
  const postsField = (f, path) => {
    const now = () => [].concat(get(path) || []).map(Number).filter(Boolean), put = (v) => { if (set(path, v)) { reload(); panel(path); } };
    const out = h('div', { class: 'bp-found' }), type = [].concat(f.post_type || ['page']).join(','), max = f.type === 'post_object' ? 1 : f.max;
    let t = 0;
    const find = async () => {
      try {
        const hits = await call('find?type=' + encodeURIComponent(type) + '&q=' + encodeURIComponent(q.value));
        out.replaceChildren(...hits.filter((p) => !now().includes(p.id)).map((p) => h('button', { type: 'button', class: 'bp-post', onclick: () => { posts[p.id] = p; put(now().concat(p.id)); } }, p.thumb ? h('img', { src: p.thumb, alt: '' }) : h('span', { class: 'bp-post__n' }), h('span', {}, p.title), icon('plus'))));
        if (!out.childElementCount) out.append(h('p', { class: 'bp-note' }, 'Nothing found.'));
      } catch (e) { toast(e.message); }
    };
    const q = h('input', { type: 'search', placeholder: 'Search by name to add one', 'aria-label': f.label + ': search', 'data-path': path, onfocus: () => { if (!out.childElementCount) find(); }, oninput: () => { clearTimeout(t); t = setTimeout(find, 300); } });
    return h('div', { class: 'bp-f' }, h('span', { class: 'bp-l' }, f.label),
      now().map((id, i) => h('div', { class: 'bp-post' }, posts[id] && posts[id].thumb ? h('img', { src: posts[id].thumb, alt: '' }) : h('span', { class: 'bp-post__n' }), h('span', {}, (posts[id] || { title: 'No. ' + id }).title),
        i ? ib('up', 'Move up', () => { const v = now(); v.splice(i - 1, 0, v.splice(i, 1)[0]); put(v); }) : null, ib('close', 'Remove', () => put(now().filter((x) => x !== id))))),
      max && now().length >= max ? (max > 1 ? h('p', { class: 'bp-note' }, 'That is the most this section can show (' + max + ').') : null) : [q, out], f.help ? h('p', { class: 'bp-note' }, f.help) : null);
  };
  const listField = (f, path) => {
    const rows = get(path) || [], fixedSize = f.min && f.max && f.min === f.max, sub = f.sub || [];
    const put = (v, openAt) => { if (set(path, v)) { reload(); opened = path + '.' + openAt; panel(); } };
    const label = (r) => { const t = (sub.find((s) => ['text', 'textarea'].includes(s.type) && r[s.name]) || {}).name; return t ? String(r[t]).slice(0, 60) : ''; };
    const like = path[0] === 'b' && block('add:' + split(path).head) ? ((types[block('add:' + split(path).head).type].start || {})[f.name] || [])[0] : null;
    return h('div', { class: 'bp-f' }, h('span', { class: 'bp-l' }, f.label),
      rows.map((r, i) => {
        const p = path + '.' + i, sum = h('span', {}, label(r) || 'No. ' + (i + 1));
        const d = h('details', { class: 'bp-item' }, h('summary', {}, icon('next'), sum),
          sub.map((s) => field(s, p + '.' + s.name)),
          h('div', { class: 'bp-item__a' }, i ? ib('up', 'Move up', () => { const v = copy(get(path)); v.splice(i - 1, 0, v.splice(i, 1)[0]); put(v, i - 1); }) : null,
            i < rows.length - 1 ? ib('down', 'Move down', () => { const v = copy(get(path)); v.splice(i + 1, 0, v.splice(i, 1)[0]); put(v, i + 1); }) : null,
            !fixedSize && rows.length > Math.max(1, f.min || 0) ? ib('del', 'Remove', () => { const v = copy(get(path)); v.splice(i, 1); put(v, -1); }) : null));
        d.addEventListener('input', () => { sum.textContent = label(get(path)[i] || {}) || 'No. ' + (i + 1); });
        if (opened === p) d.open = true;
        return d;
      }),
      !fixedSize && (!f.max || rows.length < f.max) ? bt(f.button || 'Add', 'bp-b--small', () => {
        const v = copy(get(path) || []);
        let r = copy(like || v[v.length - 1] || {});
        if (!like) sub.forEach((s) => { if (s.type === 'text') r[s.name] = s.name === 'url' ? r[s.name] : 'Write a short title'; else if (s.type === 'textarea') r[s.name] = 'Write your own words here.'; else if (s.type === 'wysiwyg') r[s.name] = '<p>Write your own words here.</p>'; });
        if ('day' in r) r.day = 'Day ' + (v.length + 1);
        sub.forEach((s) => { if (s.type === 'image' && r[s.name] && M.photos.length) r[s.name] = M.photos[photoNo++ % M.photos.length]; });
        v.push(r);
        put(v, v.length - 1);
      }) : null,
      f.help ? h('p', { class: 'bp-note' }, f.help) : null);
  };
  let opened = '';
  examples.add('Write a short title').add('Write your own words here.').add('<p>Write your own words here.</p>');

  /* ---------------------------------------------------------------- *
   * Top bar
   * ---------------------------------------------------------------- */
  const state = h('span', { class: 'bp-state', role: 'status' }), name = h('b', {}, C.title);
  const bUndo = h('button', { type: 'button', class: 'bp-ib', title: 'Undo (Ctrl+Z)', 'aria-label': 'Undo', onclick: () => step(undo, redo) }, icon('undo')), bRedo = h('button', { type: 'button', class: 'bp-ib', title: 'Redo (Ctrl+Y)', 'aria-label': 'Redo', onclick: () => step(redo, undo) }, icon('redo'));
  const bPub = bt('Publish', 'bp-b--main', () => publish());
  const bar = () => {
    const live = isLive();
    bUndo.disabled = !undo.length; bRedo.disabled = !redo.length;
    bPub.disabled = (!changed() && live) || working || !M.canPublish;
    const t = failed ? ['bad', 'Not saved'] : JSON.stringify(S) !== saved ? ['wait', 'Saving...'] : changed() || !live ? ['wait', live ? 'Draft saved. Not on the site yet' : 'Not on the site yet'] : ['ok', { private: 'Saved. Private page, only for your team', future: 'Saved. Goes on the site on its planned date' }[C.status] || 'Same as on the site'];
    state.textContent = t[1]; state.dataset.s = t[0];
  };
  const step = (from, to) => {
    if (!from.length) return;
    const old = S;
    to.push(JSON.stringify(S));
    S = tidy(JSON.parse(from.pop()));
    lastPath = '';
    settle(); left(); panel();
    if (!(same(old.f, S.f) && same(old.x, S.x) && same(old.blocks, S.blocks) && F() && F().order(shown()))) reload();
  };
  let working = false;
  const takeContent = (c) => { C = c; Object.assign(media, obj(c.media)); Object.assign(posts, obj(c.posts)); S = tidy(null); saved = JSON.stringify(S); base = C.modified; rev = ''; undo.length = redo.length = 0; failed = ''; };
  /* Words of this version that the page on the site does not have: those need a translation on a site in several languages. */
  const NOTEXT = 'script,style,noscript,template,textarea,svg,iframe,code,[data-no-translation],[translate=no],.notranslate';
  const textsOf = (html) => {
    const d = new DOMParser().parseFromString(html, 'text/html'), out = new Set(), add = (t) => { const s = String(t || '').replace(/\s+/g, ' ').trim(); if (/\p{L}/u.test(s)) out.add(s); };
    const w = d.createTreeWalker(d.querySelector('main') || d.body, NodeFilter.SHOW_TEXT);
    while (w.nextNode()) if (!w.currentNode.parentElement.closest(NOTEXT)) add(w.currentNode.data);
    add(d.title);
    const m = d.querySelector('meta[name=description]');
    if (m) add(m.content);
    return out;
  };
  const untranslated = async () => {
    const read = async (url) => { const r = await fetch(url, { credentials: 'same-origin', cache: 'no-store' }); if (!r.ok) throw 0; return textsOf(await r.text()); };
    const now = await read(M.view), was = C.status === 'publish' ? await read(C.live) : new Set();
    const fresh = [...now].filter((t) => !was.has(t));
    return fresh.length ? (await call(M.id + '/words', { texts: fresh })).missing : [];
  };
  const list2 = (a) => (a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' and ' + a[a.length - 1]);
  /** said = what the person already answered: {words, typed, lang, name: rename the page too?}. */
  const publish = async (force, said) => {
    if (F()) F().blur();
    said = said || {};
    const go_on = (more, f) => publish(f === undefined ? force : f, Object.assign({}, said, more));
    const now = shown(), rest = blocks().filter((b) => now.includes('add:' + b.uid) && left_over(b));
    if (rest.length && !said.words) return confirmBox('Example words are still there', 'These sections still hold example words: ' + rest.map((b) => labelOf('add:' + b.uid)).join(', ') + '. Visitors would see them.', 'Publish anyway', () => go_on({ words: true }), true);
    const mail = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v || ''), forms = M.askTo ? blocks().filter((b) => b.type === 'ask' && now.includes('add:' + b.uid) && !mail(b.data.to)) : [];
    if (forms.length) return ask('Where do the messages go?', { hint: 'name@yourcompany.com', yes: 'Save and go on', value: forms[0].data.to || '', note: 'Messages from the enquiry form are sent to this email address. They are also kept under Beaver Pages, Enquiries.' }, async (v) => {
      if (!mail(v)) throw { message: 'Write a full email address, for example info@yourcompany.com.' };
      forms.forEach((b) => set('b:' + b.uid + '.to', v));
      panel();
      setTimeout(() => go_on({}), 0);
    });
    if ((C.typed || []).length && !said.typed) return confirmBox('Words typed in WordPress', [h('p', {}, 'Somebody typed these words in the text box of WordPress. Visitors do not see them there, and publishing removes them. To keep them, press Cancel, copy them and put them in a section here.'), h('ul', { class: 'bp-notes bp-words' }, C.typed.map((t) => h('li', {}, t)))], 'Publish without them', () => go_on({ typed: true }), true);
    const main = P && P.name && S.x[P.name], called = main && typeof main.v === 'string' && main.v.trim();
    if (called && called !== C.title && !same(called, (obj(C.x)[P.name] || {}).v) && said.name === undefined) {
      const answer = (v) => { close(); go_on({ name: v }); };
      const close = dialog('Rename the page too?', [h('p', {}, 'You changed the main heading to "' + called + '". The page itself is called "' + C.title + '". That name is used in menus, cards, links on other pages and in Google.'),
        h('div', { class: 'bp-dlg__f' }, bt('Rename the page too', '', () => answer(true)), bt('Only this heading', 'bp-b--main', () => answer(false)))]);
      return;
    }
    working = true; bar();
    try {
      await flush();
      if (M.langs && !M.langs.itself && !said.lang) {
        let miss = null;
        try { miss = await untranslated(); } catch (e) { /* asked below */ }
        if (!miss || miss.length) {
          working = false; bar();
          const L = M.langs, then = L.whole ? 'visitors in those languages see this whole page in ' + L.own + '.' : 'visitors in those languages see these words in ' + L.own + '.';
          if (!miss) return confirmBox('Translations not checked', 'This site is also in ' + list2(L.others) + '. It could not be checked whether every new text has a translation. If one is missing, ' + then, 'Publish anyway', () => go_on({ lang: true }));
          const langs = [...new Set(miss.flatMap((m) => m[1]))], copyAll = bt('Copy the words', '', async () => { try { await navigator.clipboard.writeText(miss.map((m) => m[0]).join('\n')); toast('Copied.'); } catch (e) { toast('Your browser did not allow copying.'); } });
          const close = dialog(miss.length === 1 ? 'One text has no translation' : miss.length + ' texts have no translation', [h('p', {}, 'Missing in ' + list2(langs) + '. Until they are translated, ' + then),
            h('ul', { class: 'bp-notes bp-words' }, miss.map((m) => h('li', {}, m[0], m[1].length < langs.length ? h('small', {}, ' (' + m[1].join(', ') + ')') : null))),
            h('div', { class: 'bp-dlg__f' }, copyAll, bt('Not yet', '', () => close()), bt('Publish anyway', 'bp-b--red', () => { close(); go_on({ lang: true }); }))]);
          return;
        }
      }
      const r = await call(M.id + '/publish', { state: pack(), base, rev, tab: tabId, force: !!force, alive: P ? Object.keys(obj(P.x)) : null, own: P ? P.own : [], name: said.name ? P.name : '' });
      takeContent(r.content);
      reload(); left(); panel();
      toast(C.status === 'private' ? 'Saved. This page is private: only your team sees it.' : C.status === 'future' ? 'Saved. The page goes on the site on its planned date.' : 'Published. It is live on ' + M.site + '.' + (M.langs && M.langs.itself ? ' New words are translated in a few minutes.' : ''), ['View page', () => go(C.live)]);
      if (r.check && r.check.length) dialog('Please check the words', [h('p', {}, 'It is published. The text contains: ' + r.check.join(', ') + '. Keep such words only if they are true and you can show it.')]);
    } catch (e) {
      if (e.code === 'changed') confirmBox('This page was changed somewhere else', 'Somebody saved this page after you started. Publishing keeps your version of the parts you changed and leaves the rest as it is now.', 'Publish mine', () => go_on({}, true));
      else if (e.code === 'newer') clash(e.message, () => go_on({}, true));
      else toast(e.message);
    }
    working = false; bar();
  };
  const devices = h('div', { class: 'bp-dev', role: 'group', 'aria-label': 'Screen size' }, [['desktop', 'Computer'], ['tablet', 'Tablet'], ['phone', 'Phone']].map(([d, t]) => ib(d, t, () => { device = d; [...devices.children].forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.d === d))); fit(); }, { 'data-d': d, 'aria-pressed': String(d === device) })));
  const key = (e) => {
    if (!(e.ctrlKey || e.metaKey) || e.altKey) return false;
    const k = e.key.toLowerCase();
    if (k === 'z' && !e.shiftKey) { step(undo, redo); return true; }
    if (k === 'y' || (k === 'z' && e.shiftKey)) { step(redo, undo); return true; }
    if (k === 's') { flush().then(() => toast('Draft saved. Press Publish to put it on the site.'), (x) => toast(x.message)); return true; }
    return false;
  };
  document.addEventListener('keydown', (e) => { if (e.target.closest('.media-modal,dialog')) return; if (key(e)) e.preventDefault(); else if (e.key === 'Escape' && document.body.dataset.left !== 'off') shut(); });

  /* ---------------------------------------------------------------- *
   * What the page may ask (frame.js)
   * ---------------------------------------------------------------- */
  window.BPHost = {
    info, act, key, mayBeEmpty, photo: choosePhoto,
    add: (k, off) => { place = [k, off]; view = 'add'; document.body.dataset.left = 'on'; document.body.dataset.sheet = 'left'; left(); leftBox.scrollTop = 0; },
    select: (k, path, focus) => { if (k) { if (place) { place = null; left(); } fold_away(); lastText = path || ''; if (narrow()) document.body.dataset.sheet = 'right'; pick(k, false, path, focus); } },
    text: (path, v, el) => {
      const was = String(get(path) || '');
      if (/^\*\*[^*]*\*\*$/.test(was)) v = '**' + v + '**';
      if (!set(path, v)) return;
      if (F()) F().text(path, strip(v), el);
      if (el && el.hasAttribute('data-bp-html') && embeds(v)) reloadSoon(1200);
      const inp = [...right.querySelectorAll('[data-path]')].find((x) => x.dataset.path === path);
      if (inp) { if (inp.classList.contains('bp-rich')) inp.innerHTML = clean(v); else { inp.value = v; if (inp.nodeName === 'TEXTAREA') grow(inp); } }
    },
    outside: () => toast('The menu and the footer are on every page.', ['Open menus', () => go(M.menus)]),
    number: () => toast('This is a setting of the ' + M.kind + '. Cards, lists and search engines use it too.', ['Change it there', () => go(M.back)]),
    review: () => toast('These are words of guests, from a reviews widget. They are not changed here.'),
    live: async (url) => { try { const r = await call('from?url=' + encodeURIComponent(url)); if (r.edit) toast('This comes from: ' + r.title, ['Edit it there', () => go(r.edit)]); } catch (e) { /* only a hint */ } },
  };

  /** After the page shows for the first time. */
  const ready = () => {
    if (M.start) {
      window.history.replaceState(null, '', window.location.href.replace(/&start=[^&]*/, ''));
      if (M.ours && !changed()) startWith(M.start);
    }
    if (M.written && !changed() && !blocks().length) { // words typed in wp-admin before: a section, so they stay on the page
      addSection('free', '', 1, Object.assign(copy(types.free.start), { title: '', intro: '', text: M.written }));
      toast('The text you wrote in WordPress is now a section here.');
    }
    const old = kept && kept.s ? tidy(kept.s) : null;
    kept = null;
    if (old && !same(old, S)) {
      const close = dialog('Changes that did not reach the site', [h('p', {}, 'You made changes here that could not be saved before this page was closed. This computer kept them.'),
        h('div', { class: 'bp-dlg__f' }, bt('Remove them', '', () => close()), bt('Bring them back', 'bp-b--main', () => { close(); before(); S = old; settle(); left(); panel(); reload(); toast('Your changes are back in the draft.', ['Undo', () => step(undo, redo)]); }))]);
    }
    if (!layout().length && !narrow()) show('add'); // an empty page starts with its first section
    if (!Object.keys(obj(M.look)).length) measure(false);
  };

  ['soft', 'dark'].forEach((k) => { if (obj(M.look)[k]) document.body.style.setProperty('--site-' + k, M.look[k]); });
  document.body.dataset.left = 'off';
  document.body.dataset.sheet = '';
  let side = '';
  try { side = window.localStorage.getItem('bp-side'); } catch (e) { /* then it is open */ }
  aside(side !== 'off');
  const preview = () => { const w = window.open('', '_blank'); flush().then(() => { w.location = M.view; }, (e) => { w.close(); toast(e.message); }); };
  const toPage = () => { unpick(); if (narrow()) document.body.dataset.sheet = document.body.dataset.sheet === 'right' ? '' : 'right'; else { fold_away(); aside(true); } };
  document.getElementById('bp').append(
    h('header', { class: 'bp-bar' },
      h('div', { class: 'bp-lead' }, mark(),
        rail([h('a', { href: M.pages }, icon('pages'), h('span', {}, 'All pages')), tabs.add, tabs.sections, h('button', { type: 'button', onclick: toPage }, icon('page'), h('span', {}, 'Page'))]),
        h('div', { class: 'bp-name' }, name, state)),
      devices,
      h('div', { class: 'bp-right' }, h('div', { class: 'bp-steps' }, bUndo, bRedo), bSide, h('button', { type: 'button', class: 'bp-b', onclick: preview }, 'Preview'), bPub), load),
    h('div', { class: 'bp-body' }, leftBox, h('main', { class: 'bp-mid', 'aria-label': 'The page' }, canvas), right),
    h('datalist', { id: 'bp-links' }, M.links.map((l) => h('option', { value: l[1] }, l[0] + (l[2] ? ' (' + l[2] + ')' : '')))));
  if (M.more) { // a big site: the list of links holds the newest pages, the rest is looked up while typing
    let t = 0;
    document.addEventListener('input', (e) => {
      if (e.target.getAttribute('list') !== 'bp-links') return;
      const w = e.target.value.trim();
      clearTimeout(t);
      if (w.length > 1 && !/^(https?:|\/|#|mailto:|tel:)/.test(w)) t = setTimeout(() => call('links?q=' + encodeURIComponent(w)).then((r) => {
        const have = new Set(M.links.map((l) => l[1]));
        r.links.filter((l) => !have.has(l[1])).forEach((l) => { M.links.push(l); document.getElementById('bp-links').append(h('option', { value: l[1] }, l[0] + (l[2] ? ' (' + l[2] + ')' : ''))); });
      }, () => {}), 300);
    });
  }
  bar(); left(); panel(); fit(); reload();
  if (M.lockedBy) toast(M.lockedBy + ' is working on this page right now. Agree who publishes.');
  else if (M.draft && base !== C.modified) toast('This page was saved somewhere else after this draft was started.');
  else if (M.draft && C.status === 'publish') toast('Your draft is open. It is not on the site yet.');
})();
