/* Beaver Pages, the first screen: start a new page from a ready plan, or open one that exists. */
(function () {
  'use strict';
  const M = window.BP;
  const { h, icon, bt, call, ask, toast, thumb, rail } = window.BPUI;
  const make = (title, body) => ask(title, { hint: 'Name of the page', yes: 'Create page', note: 'It stays hidden from visitors until you publish it.' }, async (v) => {
    if (!v) throw { message: 'Give the page a name first.' };
    const r = await call('new', Object.assign({ title: v }, body));
    window.location = r.url;
  });
  const plans = M.starters.map((s) => h('button', { type: 'button', class: 'bp-plan', 'data-start': s.id, onclick: () => make(s.label, { start: s.id }) },
    h('span', { class: 'bp-plan__p', html: s.blocks.slice(0, 4).map((b) => thumb(b.type)).join('') }), h('b', {}, s.label), h('span', {}, s.note)));

  const list = h('div', { class: 'bp-table' }), count = h('span', { class: 'bp-note' });
  let more = false;
  const draw = () => {
    const w = q.value.trim().toLowerCase(), hits = M.list.filter((p) => !w || p.title.toLowerCase().includes(w) || p.path.includes(w)), few = more || w ? hits : hits.slice(0, 12);
    count.textContent = M.list.length + (M.list.length === 1 ? ' page' : ' pages');
    list.replaceChildren(...few.map((p) => h('div', { class: 'bp-line' },
      h('a', { href: p.url }, h('b', {}, p.title), h('small', {}, p.front ? 'Homepage' : p.path)),
      p.draft && p.live ? h('span', { class: 'bp-tag' }, 'Unpublished changes') : !p.live ? h('span', { class: 'bp-tag' }, 'Not on the site') : h('span', {}),
      h('small', {}, p.when),
      p.ours ? bt('Copy', 'bp-b--small', () => make('Copy of ' + p.title, { copy: p.id })) : h('span', {}),
      h('a', { class: 'bp-b bp-b--small', href: p.url, 'aria-label': 'Edit ' + p.title }, 'Edit'))));
    if (!few.length) list.append(h('p', { class: 'bp-note' }, 'No page with that name.'));
    if (few.length < hits.length) list.append(bt('Show all ' + hits.length, '', () => { more = true; draw(); }));
  };
  const q = h('input', { type: 'search', placeholder: 'Find a page', 'aria-label': 'Find a page', oninput: draw });

  document.getElementById('bp').append(
    rail([h('a', { href: M.pages, 'aria-pressed': 'true' }, icon('pages'), h('span', {}, 'Pages')), h('a', { href: M.admin }, icon('wp'), h('span', {}, 'WordPress'))]),
    h('div', { class: 'bp-main' },
      h('header', { class: 'bp-bar' }, h('div', { class: 'bp-name' }, h('b', {}, 'Pages'), h('span', { class: 'bp-state' }, M.site)), h('div', { class: 'bp-right' }, h('a', { class: 'bp-b', href: M.admin }, 'Exit'))),
      h('div', { class: 'bp-scroll' }, h('div', { class: 'bp-wide' },
        h('h2', { class: 'bp-h' }, 'Start a new page'), h('div', { class: 'bp-plans' }, plans),
        h('div', { class: 'bp-find' }, h('h2', { class: 'bp-h' }, 'Edit a page'), count, q), list))));
  draw();
  void toast;
})();
