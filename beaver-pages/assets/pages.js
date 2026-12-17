/* Beaver Pages, the first screen: start a new page from a ready plan, or open one that exists. */
(function () {
  'use strict';
  const M = window.BP;
  const { h, icon, bt, call, ask, toast, thumb, mark } = window.BPUI;
  const make = (title, body) => ask(title, { hint: 'Name of the page', yes: 'Create page', note: 'It stays hidden from visitors until you publish it.' }, async (v) => {
    if (!v) throw { message: 'Give the page a name first.' };
    const r = await call('new', Object.assign({ title: v }, body));
    window.location = r.url;
  });
  const plans = M.starters.map((s) => h('button', { type: 'button', class: 'bp-plan', 'data-start': s.id, onclick: () => make(s.label, { start: s.id }) },
    h('span', { class: 'bp-plan__p' }, h('span', { html: s.blocks.slice(0, 4).map((b) => thumb(b.type)).join('') })), h('b', {}, s.label), h('span', {}, s.note)));

  const list = h('div', { class: 'bp-table' }), count = h('span', { class: 'bp-note' });
  let more = false, kind = '';
  const kinds = [...new Set(M.list.map((p) => p.kind))];
  const draw = () => {
    const w = q.value.trim().toLowerCase(), hits = M.list.filter((p) => (!kind || p.kind === kind) && w.split(/\s+/).every((x) => p.title.toLowerCase().includes(x) || p.path.includes(x))), few = more || w ? hits : hits.slice(0, 12);
    count.textContent = M.more ? (w ? hits.length + ' found' : 'The newest ones. Search finds every page.') : hits.length + (hits.length === M.list.length ? '' : ' of ' + M.list.length);
    list.replaceChildren(...few.map((p) => h('div', { class: 'bp-line' + (p.ours ? ' is-ours' : '') },
      h('a', { href: p.url }, h('b', {}, p.title), h('small', {}, (kinds.length > 1 && !kind ? p.kind + ', ' : '') + (p.front ? 'Homepage' : p.path))),
      p.draft && p.live ? h('span', { class: 'bp-tag' }, 'Unpublished changes') : !p.live ? h('span', { class: 'bp-tag' }, 'Not on the site') : h('span', {}),
      h('small', {}, p.when),
      p.ours ? bt('Copy', 'bp-b--small', () => make('Copy of ' + p.title, { copy: p.id })) : h('span', {}),
      h('a', { class: 'bp-b bp-b--small', href: p.url, 'aria-label': 'Edit ' + p.title }, 'Edit'))));
    if (!few.length) list.append(h('p', { class: 'bp-note' }, 'No page with that name.'));
    if (few.length < hits.length) list.append(bt('Show all ' + hits.length, '', () => { more = true; draw(); }));
  };
  /* A big site: the list holds the newest pages of each kind, the rest is asked from the server by title. */
  let wait = 0;
  const seek = () => {
    draw();
    clearTimeout(wait);
    const w = q.value.trim();
    if (M.more && w.length > 1) wait = setTimeout(() => call('pages?q=' + encodeURIComponent(w)).then((r) => {
      const have = new Set(M.list.map((p) => p.id)), fresh = r.list.filter((p) => !have.has(p.id));
      if (fresh.length) { M.list = M.list.concat(fresh); draw(); }
    }, (e) => toast(e.message)), 300);
  };
  const q = h('input', { type: 'search', placeholder: 'Find a page', 'aria-label': 'Find a page', oninput: seek });

  const chips = kinds.length > 1 ? h('div', { class: 'bp-kinds', role: 'group', 'aria-label': 'What to show' }, [''].concat(kinds).map((k) => h('button', { type: 'button', 'aria-pressed': String(!k), onclick: (e) => { kind = k; more = false; [...chips.children].forEach((b) => b.setAttribute('aria-pressed', String(b === e.currentTarget))); draw(); } }, k || 'All'))) : null;

  document.getElementById('bp').append(
    h('header', { class: 'bp-bar' }, h('div', { class: 'bp-lead' }, mark(), h('div', { class: 'bp-name' }, h('b', {}, 'Beaver Pages'), h('span', { class: 'bp-state' }, M.site))),
      h('div', { class: 'bp-right' }, M.ai ? h('a', { class: 'bp-b bp-b--bare', href: M.ai }, icon('pen'), 'AI writing') : null, h('a', { class: 'bp-b', href: M.admin }, icon('wp'), 'Back to WordPress'))),
    h('main', { class: 'bp-scroll' }, h('div', { class: 'bp-wide' },
      M.notice ? h('p', { class: 'bp-warn' }, M.notice[0] + ' ', h('a', { href: M.notice[1] }, 'Open the enquiries')) : null,
      h('h1', { class: 'bp-h' }, 'Start a new page'), h('div', { class: 'bp-plans' }, plans),
      h('div', { class: 'bp-find' }, h('h2', { class: 'bp-h' }, 'Edit a page'), count, h('label', {}, icon('search'), q)), chips, list)));
  draw();
})();
