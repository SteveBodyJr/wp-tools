/* Beaver Pages, the screen "AI writing": which AI services are connected, in which order, and the site's own voices. */
(function () {
  'use strict';
  const M = window.BP;
  const { h, icon, ib, bt, call, dialog, confirmBox, toast, mark } = window.BPUI;
  let D = M.ai;
  const box = h('div', { class: 'bp-table' }), own = h('div', { class: 'bp-cards' }), used = h('p', { class: 'bp-note' });
  const save = async (what) => { D = await call('ai', Object.assign({ do: 'save' }, what)); draw(); };
  const tried = (p) => p.catch((e) => toast(e.message));

  const test = async (s, b) => {
    const was = b.textContent;
    b.disabled = true; b.textContent = 'Testing...';
    try { const r = await call('ai', { do: 'test', id: s.id }); toast(s.name + ' works. It answered in ' + r.seconds + ' seconds.'); } catch (e) { toast(s.name + ': ' + e.message); }
    b.disabled = false; b.textContent = was;
    tried(save({}));
  };
  const edit = (s) => {
    const key = h('input', { type: 'password', id: 'bp-key', autocomplete: 'off', spellcheck: 'false', placeholder: s.end ? 'Saved, it ends with ' + s.end : 'Paste the key here' });
    const model = h('input', { type: 'text', id: 'bp-model', list: 'bp-models', value: s.model, placeholder: 'Chosen for you when you save', spellcheck: 'false' }), list = h('datalist', { id: 'bp-models' });
    const url = h('input', { type: 'text', id: 'bp-url', value: s.url, placeholder: 'https://...' });
    const look = async (b) => {
      b.disabled = true;
      try {
        if (key.value.trim() || s.id === 'custom') await save({ id: s.id, key: key.value, url: s.id === 'custom' ? url.value : undefined });
        key.value = '';
        const l = (await call('ai', { do: 'models', id: s.id })).models;
        list.replaceChildren(...l.map((m) => h('option', { value: m })));
        model.value = ''; model.focus();
        toast(l.length + ' models found. Click the field, or type a part of the name.');
      } catch (e) { toast(e.message); }
      b.disabled = false;
    };
    const ok = bt('Save and test', 'bp-b--main', async () => {
      ok.disabled = true;
      try {
        await save({ id: s.id, key: key.value, model: model.value.trim(), url: s.id === 'custom' ? url.value : undefined, off: false });
        const r = await call('ai', { do: 'test', id: s.id });
        close();
        toast(s.name + ' is ready. It answered in ' + r.seconds + ' seconds.');
        await save({});
      } catch (e) { toast(e.message); ok.disabled = false; }
    });
    const close = dialog(s.name, [s.tip ? h('p', { class: 'bp-note' }, s.tip) : null,
      s.id === 'custom' ? h('div', { class: 'bp-f' }, h('label', { for: 'bp-url' }, 'Address'), url) : null,
      h('div', { class: 'bp-f' }, h('label', { for: 'bp-key' }, 'Key'), key, h('p', { class: 'bp-note' }, 'It is stored encrypted on this site. ', s.keys ? h('a', { href: s.keys, target: '_blank', rel: 'noopener' }, 'Get a key') : null)),
      h('div', { class: 'bp-f' }, h('label', { for: 'bp-model' }, 'Model'), model, list, bt('Show the models', 'bp-b--small bp-b--under', (e) => look(e.currentTarget))),
      h('div', { class: 'bp-dlg__f' }, s.from === 'own' ? bt('Remove the key', 'bp-b--red', () => { close(); confirmBox('Remove this key?', s.name + ' is no longer asked by this plugin.', 'Remove', () => tried(save({ id: s.id, forget: true })), true); }) : null, bt('Cancel', '', () => close()), ok)]);
    (s.id === 'custom' ? url : key).focus();
  };
  const row = (s, i, on) => h('div', { class: 'bp-serv' },
    h('div', {}, h('b', {}, s.name), h('small', {}, s.set ? (s.model || 'No model chosen') + (s.from !== 'own' && s.from ? ', with the key of ' + s.from : '') : s.lost ? 'The key has to be typed again: this site was moved or its security keys changed' : s.off && (s.end || s.url) ? 'Switched off' : 'Not connected')),
    s.rest ? h('span', { class: 'bp-tag', title: s.rest }, 'Resting: ' + s.rest) : s.set ? h('span', { class: 'bp-tag bp-tag--ok' }, i === 0 ? 'Asked first' : 'Takes over') : h('span', {}),
    h('div', { class: 'bp-serv__a' },
      s.set && on.length > 1 ? [ib('up', 'Ask ' + s.name + ' earlier', () => { const o = on.map((x) => x.id); o.splice(i - 1, 0, o.splice(i, 1)[0]); tried(save({ order: o })); }, { disabled: i === 0 }), ib('down', 'Ask ' + s.name + ' later', () => { const o = on.map((x) => x.id); o.splice(i + 1, 0, o.splice(i, 1)[0]); tried(save({ order: o })); }, { disabled: i === on.length - 1 })] : null,
      s.set ? bt('Test', 'bp-b--small', (e) => test(s, e.currentTarget)) : null,
      s.set ? bt('Switch off', 'bp-b--small', () => tried(save({ id: s.id, off: true }))) : s.off && (s.end || s.url) ? bt('Switch on', 'bp-b--small', () => tried(save({ id: s.id, off: false }))) : null,
      bt(s.set ? 'Change' : 'Connect', 'bp-b--small', () => edit(s))));

  /* Voices */
  const voice = (v) => {
    const name = h('input', { type: 'text', id: 'bp-vn', value: v.name || '', maxlength: 60, placeholder: 'For example: Mama Neema from reservations' });
    const how = h('textarea', { id: 'bp-vh', rows: 6, maxlength: 1500, placeholder: 'Describe the person and how they write: tone, length of sentences, words they like, words they never use.' }), ex = h('textarea', { id: 'bp-vs', rows: 5, maxlength: 4000, placeholder: 'Paste a text that sounds right: an email, a post, a page.' });
    how.value = v.how || ''; ex.value = v.sample || '';
    const learn = async (b, text) => {
      const was = b.textContent;
      b.disabled = true; b.textContent = 'Reading...';
      try { const r = await call('ai', { do: 'learn', sample: text }); how.value = r.how; if (!ex.value.trim()) ex.value = r.sample; if (!name.value.trim()) name.value = 'Our own voice'; toast('Read it and change what you like, then save.'); } catch (e) { toast(e.message); }
      b.disabled = false; b.textContent = was;
    };
    const ok = bt('Save voice', 'bp-b--main', async () => {
      if (!name.value.trim()) { name.focus(); return toast('Give the voice a name.'); }
      if (!how.value.trim() && !ex.value.trim()) { how.focus(); return toast('Describe how it sounds, or paste an example.'); }
      ok.disabled = true;
      const now = { id: v.id, name: name.value, how: how.value, sample: ex.value };
      try { await save({ voices: v.id ? D.voices.map((x) => (x.id === v.id ? now : x)) : D.voices.concat(now) }); close(); toast('Saved. You find it at the top of the list when you rewrite.'); } catch (e) { toast(e.message); ok.disabled = false; }
    });
    const close = dialog(v.id ? 'Your voice' : 'New voice', [h('div', { class: 'bp-f' }, h('label', { for: 'bp-vn' }, 'Name'), name), h('div', { class: 'bp-f' }, h('label', { for: 'bp-vh' }, 'How it sounds'), how, bt('Learn from this website', 'bp-b--small bp-b--under', (e) => learn(e.currentTarget, ''))),
      h('div', { class: 'bp-f' }, h('label', { for: 'bp-vs' }, 'Example'), ex, bt('Learn from this example', 'bp-b--small bp-b--under', (e) => (ex.value.trim().length < 120 ? toast('Paste a few paragraphs first.') : learn(e.currentTarget, ex.value)))),
      h('div', { class: 'bp-dlg__f' }, bt('Cancel', '', () => close()), ok)]);
    ok.closest('dialog').classList.add('bp-dlg--big');
    name.focus();
  };
  const card = (v, mine) => h('div', { class: 'bp-card' }, h('b', {}, v.name), h('p', {}, v.note), h('div', {}, mine
    ? [bt('Change', 'bp-b--small', () => voice(v)), bt('Delete', 'bp-b--small', () => confirmBox('Delete this voice?', 'Texts written with "' + v.name + '" stay as they are.', 'Delete', () => tried(save({ voices: D.voices.filter((x) => x.id !== v.id) })), true))]
    : bt('Make it my own', 'bp-b--small', () => voice({ name: 'Our ' + v.name.toLowerCase(), how: v.how.slice(0, 1500) }))));

  const draw = () => {
    const on = D.services.filter((s) => s.set);
    box.replaceChildren(...on.map((s, i) => row(s, i, on)), ...D.services.filter((s) => !s.set).map((s) => row(s, -1, on)));
    own.replaceChildren(...D.voices.map((v) => card(v, true)), h('button', { type: 'button', class: 'bp-card bp-card--new', onclick: () => voice({}) }, icon('plus'), h('b', {}, 'New voice'), h('p', {}, 'Your own way of speaking, from a description, an example or this website')));
    used.textContent = D.used + ' of ' + D.most + ' questions used today. The limit protects you from surprises on the bill.';
  };
  const borrow = h('input', { type: 'checkbox', onchange: () => tried(save({ borrow: borrow.checked })) });
  borrow.checked = D.borrow;
  document.getElementById('bp').append(
    h('header', { class: 'bp-bar' }, h('div', { class: 'bp-lead' }, mark(), h('div', { class: 'bp-name' }, h('b', {}, 'AI writing'), h('span', { class: 'bp-state' }, M.site))), h('div', { class: 'bp-right' }, h('a', { class: 'bp-b', href: M.pages }, icon('pages'), 'All pages'))),
    h('main', { class: 'bp-scroll' }, h('div', { class: 'bp-wide' },
      h('h1', { class: 'bp-h' }, 'AI services'), h('p', { class: 'bp-intro' }, 'Connect one or more. They are asked from the top down: when one is slow, full or out of credit, the next one takes over by itself.'), box,
      D.canBorrow ? h('label', { class: 'bp-check' }, borrow, 'Also use the keys saved in Beaver Press and Beaver AI Chat') : null, used,
      h('h2', { class: 'bp-h bp-h--next' }, 'Your own voices'), own,
      h('h2', { class: 'bp-h bp-h--next' }, 'Ready voices'), h('p', { class: 'bp-intro' }, 'Everybody who edits pages can choose these. Make one your own to change how it writes.'), h('div', { class: 'bp-cards' }, M.voices.map((v) => card(v, false))))));
  draw();
})();
