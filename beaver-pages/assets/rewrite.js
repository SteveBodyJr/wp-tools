/* Beaver Pages, "Rewrite": choose who writes and how, add a wish, get other versions of one text or of a whole section.
   The server asks the AI (class-ai.php). Nothing changes until a version is chosen; then it is a normal change in the draft. */
(function () {
  'use strict';
  const M = window.BP, A = M.ai || {};
  const { h, icon, bt, call, dialog, toast } = window.BPUI;
  const plain = (s) => { const d = new DOMParser().parseFromString(String(s || '').replace(/<\/(p|li|h\d)>|<br\s*\/?>/gi, '$&\n'), 'text/html'); return d.body.textContent.replace(/\n{3,}/g, '\n\n').trim(); };
  const read = () => { try { return JSON.parse(window.localStorage.getItem('bp-voice')) || {}; } catch (e) { return {}; } };
  const keep = (v) => { try { window.localStorage.setItem('bp-voice', JSON.stringify(v)); } catch (e) { /* only a habit */ } };

  /**
   * items: [{path, text, kind: line | text | html, label, max}], section: its name, done([[path, text], ...]) puts them in.
   */
  window.BPWrite = (items, section, done) => {
    if (!A.on) {
      const shut = dialog('Connect an AI first', [h('p', {}, 'Rewriting needs an AI service, for example Claude, ChatGPT or Gemini. Connect one or more once, then every text has this button.'),
        h('div', { class: 'bp-dlg__f' }, bt('Cancel', '', () => shut()), h('a', { class: 'bp-b bp-b--main', href: A.settings, target: '_blank', rel: 'noopener' }, 'Connect an AI'))]);
      return;
    }
    const was = read(), one = items.length === 1;
    let voice = A.voices.some((v) => v.id === was.voice) ? was.voice : A.voices[0].id, styles = (was.styles || []).filter((s) => s in A.styles), busy = false, open = true;

    /* Left: who, how, wish */
    const groups = [...new Set(A.voices.map((v) => v.group))];
    const who = h('div', { class: 'bp-who', role: 'group', 'aria-label': 'Who writes' }, groups.flatMap((g) => [h('h3', {}, g), A.voices.filter((v) => v.group === g).map((v) => h('button', { type: 'button', 'data-v': v.id, 'aria-pressed': String(v.id === voice), onclick: () => { voice = v.id; mark(); } }, h('b', {}, v.name), h('small', {}, v.note)))]));
    const how = h('div', { class: 'bp-how', role: 'group', 'aria-label': 'What to change' }, Object.entries(A.styles).map(([k, t]) => h('button', { type: 'button', 'data-s': k, 'aria-pressed': String(styles.includes(k)), onclick: () => { styles = styles.includes(k) ? styles.filter((s) => s !== k) : styles.concat(k).slice(-3); mark(); } }, t)));
    const mark = () => {
      who.querySelectorAll('button').forEach((b) => { b.setAttribute('aria-pressed', String(b.dataset.v === voice)); if (b.dataset.v === voice) b.scrollIntoView({ block: 'nearest' }); });
      how.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(styles.includes(b.dataset.s))));
      keep({ voice, styles });
    };
    const wish = h('textarea', { rows: 3, id: 'bp-wish', maxlength: 1000, placeholder: 'For example: say that we pick guests up at the hotel. Or: write it in Swahili.' });
    const go = bt('Rewrite', 'bp-b--main', () => run());
    wish.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); run(); } });

    /* Right: the text now, and the versions */
    const out = h('div', { class: 'bp-out', 'aria-live': 'polite' });
    const now = (i) => h('div', { class: 'bp-now' }, h('small', {}, one ? 'Now' : i.label), h('p', {}, plain(i.text) || 'Empty'));
    const warn = (v) => (v.gone.length || v.new.length ? h('p', { class: 'bp-warn' }, [v.gone.length ? 'Left out: ' + v.gone.join(', ') + '.' : '', v.new.length ? 'Not in your text: ' + v.new.join(', ') + '.' : ''].filter(Boolean).join(' ') + ' Check this before you use it.') : null);
    const start = () => out.replaceChildren(...(one ? [now(items[0]), h('p', { class: 'bp-note' }, 'Choose who writes, then press Rewrite. You get three versions and choose one.')]
      : [h('p', { class: 'bp-note' }, items.length + ' texts of this section are rewritten together. You choose which ones to use.'), ...items.map(now)]));
    const by = (r) => h('p', { class: 'bp-note' }, 'Written by ' + r.by + ' in ' + r.seconds + ' seconds.' + (r.notes.length ? ' ' + r.notes.join(' ') : ''));
    const use = (list) => { open = false; close(); done(list); };
    const show = (r) => {
      if (one) {
        const l = r.items[0] || [];
        out.replaceChildren(now(items[0]), ...l.map((v) => h('div', { class: 'bp-way' }, h('p', {}, plain(v.text)), warn(v), bt('Use this', 'bp-b--small', () => use([[items[0].path, v.text]])))), by(r));
        return;
      }
      const rows = items.map((i, n) => ({ i, v: (r.items[n] || [])[0] })).filter((x) => x.v && x.v.text !== x.i.text);
      if (!rows.length) return out.replaceChildren(h('p', { class: 'bp-note' }, 'Nothing had to change.'));
      rows.forEach((x) => { x.c = h('input', { type: 'checkbox', 'aria-label': 'Use the new ' + x.i.label }); x.c.checked = !x.v.gone.length && !x.v.new.length; });
      out.replaceChildren(...rows.map((x) => h('label', { class: 'bp-way bp-way--pick' }, x.c, h('span', {}, h('small', {}, x.i.label), h('del', {}, plain(x.i.text)), h('p', {}, plain(x.v.text)), warn(x.v)))), by(r),
        h('div', { class: 'bp-dlg__f' }, bt('Use the ticked texts', 'bp-b--main', () => { const l = rows.filter((x) => x.c.checked).map((x) => [x.i.path, x.v.text]); if (!l.length) return toast('Tick at least one text.'); use(l); })));
    };
    const run = async () => {
      if (busy) return;
      if (items.every((i) => !i.text.trim()) && !wish.value.trim()) { wish.focus(); return toast('There is no text yet. Write what it should say.'); }
      busy = true; go.disabled = true; go.textContent = 'Writing...';
      const name = A.voices.find((v) => v.id === voice).name, wait = h('div', { class: 'bp-writing' }, h('div', { class: 'bp-load' }), h('p', { class: 'bp-note' }, name + ' is writing. This takes a few seconds.'));
      out.prepend(wait); out.scrollTop = 0;
      const slow = setTimeout(() => { wait.lastChild.textContent = 'Still writing. If this service does not answer, the next one takes over.'; }, 12000);
      try {
        const r = await call(M.id + '/rewrite', { items: items.map(({ text, kind, label, max }) => ({ text, kind, label, max })), voice, styles, wish: wish.value, ways: one ? 3 : 1, section });
        if (open) { show(r); out.scrollTop = 0; go.textContent = 'Write again'; }
      } catch (e) {
        wait.remove(); go.textContent = 'Rewrite';
        if (open) out.prepend(h('p', { class: 'bp-warn' }, e.message));
      }
      clearTimeout(slow);
      busy = false; go.disabled = false;
    };
    const close = dialog(one ? 'Rewrite: ' + items[0].label : 'Rewrite this section', [h('div', { class: 'bp-write' },
      h('div', { class: 'bp-write__l' }, h('span', { class: 'bp-l' }, 'Who writes'), who, h('span', { class: 'bp-l' }, 'What to change'), how, h('div', { class: 'bp-f' }, h('label', { for: 'bp-wish' }, 'Your own wish'), wish), go,
        A.settings ? h('a', { class: 'bp-more-link', href: A.settings, target: '_blank', rel: 'noopener' }, icon('external'), 'AI services and your own voices') : null),
      out)]);
    out.closest('dialog').classList.add('bp-dlg--write');
    out.closest('dialog').addEventListener('close', () => { open = false; });
    start();
    const on = who.querySelector('[aria-pressed=true]');
    if (on) who.scrollTop = Math.max(0, on.offsetTop - who.offsetTop - 60);
    go.focus();
  };
})();
