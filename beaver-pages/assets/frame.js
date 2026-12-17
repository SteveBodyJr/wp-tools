/* Beaver Pages, inside the page: texts are edited where they stand, sections get an outline and buttons. The marks come
   from the server (class-page.php): <bp-t data-bp-t>, data-bp-html, data-bp-p, data-bp-photo and <!--bp+key-->. */
(function () {
  'use strict';
  var host = window.parent !== window && window.parent.BPHost;
  if (!host) return;
  var n;
  try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* old browser: line breaks */ }

  /* Notices and chat buttons that float over the page would sit on the work. */
  var clear = function () {
    document.querySelectorAll('[class*="cookie" i],[id*="cookie" i],[class*="consent" i],[id*="consent" i],iframe[title*="chat" i],[class*="popup" i]').forEach(function (el) {
      if (getComputedStyle(el).position === 'fixed') el.style.setProperty('display', 'none', 'important');
    });
  };
  clear();
  setTimeout(clear, 1500);

  /* ---- sections ---- */
  var secs = {}, flow = null; // key -> {a: first comment, b: last comment, off: fragment when hidden}
  var cw = document.createTreeWalker(document.body, NodeFilter.SHOW_COMMENT);
  while ((n = cw.nextNode())) {
    if (n.data.slice(0, 3) === 'bp+') { secs[n.data.slice(3)] = { a: n }; flow = flow || n.parentNode; }
    else if (n.data.slice(0, 3) === 'bp-') { var o = secs[n.data.slice(3)]; if (o) o.b = n; }
  }
  var range = function (key) {
    var s = secs[key], out = [];
    if (!s || !s.b) return out;
    for (var x = s.a; x; x = x.nextSibling) { out.push(x); if (x === s.b) break; }
    return out;
  };
  var elems = function (key) {
    return secs[key] && !secs[key].off ? range(key).filter(function (x) { return x.nodeType === 1 && !/^(SCRIPT|STYLE|LINK|NOSCRIPT|TEMPLATE)$/.test(x.nodeName); }) : [];
  };
  var empty = function (t) { var d = document.createElement('div'); d.className = 'bp-empty'; d.textContent = t; return d; };
  Object.keys(secs).forEach(function (k) {
    if (secs[k].b && !elems(k).length) secs[k].b.before(empty(host.info(k).label + ': nothing to show yet. Fill it in on the right.'));
  });
  if (!flow) {
    var main = document.querySelector('main'), first = empty('This page is empty. Click here, or choose a section on the left.');
    if (main) main.append(first);
    first.addEventListener('click', function () { host.add('', 1); });
  }
  var keyAt = function (el) {
    if (!flow || el === flow || !flow.contains(el)) return '';
    while (el.parentNode !== flow) el = el.parentNode;
    return Object.keys(secs).find(function (k) { return elems(k).indexOf(el) > -1; }) || '';
  };
  var rect = function (key) {
    var t = Infinity, b = -Infinity;
    elems(key).forEach(function (e) { var r = e.getBoundingClientRect(); if (r.height) { t = Math.min(t, r.top); b = Math.max(b, r.bottom); } });
    return b > t ? { t: t, b: b } : null;
  };

  /* ---- outline and section buttons ---- */
  var layer = document.createElement('div');
  layer.style.cssText = 'position:fixed;inset:0;z-index:2147483000;pointer-events:none';
  var root = layer.attachShadow({ mode: 'open' });
  var svg = function (d) { return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; };
  var IC = {
    up: svg('<path d="m6 15 6-6 6 6"/>'),
    down: svg('<path d="m6 9 6 6 6-6"/>'),
    hide: svg('<path d="M4 4l16 16M9.5 5.4A9.8 9.8 0 0 1 12 5c6 0 9 7 9 7a15 15 0 0 1-2.6 3.6M6.2 6.6A15 15 0 0 0 3 12s3 7 9 7a9 9 0 0 0 4.4-1.1M9.9 9.9a3 3 0 0 0 4.2 4.2"/>'),
    dup: svg('<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>'),
    del: svg('<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>'),
    pen: svg('<path d="M4 20l1-4.500L16.500 4l3.500 3.500L8.500 19zM14 6.500l3.500 3.500M13 20h7"/>'),
    set: svg('<path d="M3 5h18v14H3zM15 5v14"/>'),
    plus: svg('<path d="M12 5v14M5 12h14"/>')
  };
  root.innerHTML = '<style>*{box-sizing:border-box}.o{position:absolute;left:0;right:0;border:2px solid #2271b1;display:none}.o.h{border-width:1px;border-color:rgba(34, 113, 177,.55)}' +
    '.bar{position:absolute;left:12px;display:none;align-items:center;background:#fff;color:#1d2327;pointer-events:auto;font:500 13px/1 system-ui,sans-serif;box-shadow:0 0 0 1px #d5dae0,0 6px 18px rgba(20,30,45,.16)}' +
    '.bar b{font-weight:600;padding:0 14px 0 12px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:38px;border-right:1px solid #e3e7eb}' +
    'button{all:unset;box-sizing:border-box;cursor:pointer;display:grid;place-items:center;width:38px;height:38px;color:#3c4754}.bar button:hover{background:#e8f1f9;color:#135e96}button:focus-visible{outline:2px solid #2271b1;outline-offset:-2px}button[disabled]{opacity:.3;pointer-events:none}' +
    '.add{position:absolute;left:50%;margin:-17px 0 0 -17px;width:34px;height:34px;border-radius:50%;background:#2271b1;color:#fff;pointer-events:auto;display:none;box-shadow:0 0 0 3px #fff,0 4px 12px 3px rgba(20,30,45,.18)}.add:hover{background:#135e96}.add:focus-visible{outline-offset:4px}' +
    '.drop{position:absolute;left:0;right:0;height:4px;margin-top:-2px;background:#2271b1;display:none}</style>' +
    '<div class="o h"></div><div class="o s"></div><div class="bar" role="toolbar" aria-label="Section"></div>' +
    '<button class="add t" aria-label="Add a section above" title="Add a section here">' + IC.plus + '</button><button class="add b" aria-label="Add a section below" title="Add a section here">' + IC.plus + '</button><div class="drop"></div>';
  document.body.appendChild(layer);
  var q = function (s) { return root.querySelector(s); }, hov = '', sel = '';
  var put = function (el, r) { el.style.display = r ? 'block' : 'none'; if (r) { el.style.top = r.t + 'px'; el.style.height = (r.b - r.t) + 'px'; } };
  /* Height of a menu that stays at the top while scrolling: the buttons keep below it. */
  var lid = function () {
    var el = document.elementFromPoint(window.innerWidth / 2, 2), h = 0;
    for (; el && el !== document.body; el = el.parentElement) if (/fixed|sticky/.test(getComputedStyle(el).position)) h = Math.max(h, el.getBoundingClientRect().bottom);
    return h > 0 && h < window.innerHeight / 3 ? h : 0;
  };
  var draw = function () {
    var r = sel && rect(sel), H = window.innerHeight, bar = q('.bar'), L = r ? lid() : 0, on = r && r.b > L + 20 && r.t < H - 20;
    put(q('.s'), r);
    put(q('.h'), hov && hov !== sel ? rect(hov) : null);
    bar.style.display = on ? 'flex' : 'none';
    // Above the section, so it never covers the words being typed; at the right side when there is no room above.
    var over = on && r.t - 46 > L;
    bar.style.left = over ? '12px' : 'auto';
    bar.style.right = over ? 'auto' : '12px';
    if (on) bar.style.top = (over ? r.t - 44 : Math.min(Math.max(r.t + 10, L + 10), Math.max(r.b - 50, L + 10))) + 'px';
    var i = sel ? host.info(sel) : {};
    ['t', 'b'].forEach(function (s) {
      var y = r && r[s], b = q('.add.' + s), ok = r && y > L - 30 && y < H + 10 && (i.move || s === 'b');
      b.style.display = ok ? 'grid' : 'none';
      b.style.left = s === 't' && window.innerWidth < 600 ? (over ? 'calc(100% - 32px)' : '32px') : ''; // beside the section bar on a phone
      if (ok) b.style.top = Math.min(Math.max(y, L + 24), H - 22) + 'px';
    });
  };
  var btn = function (a, t, off) { return '<button data-a="' + a + '" title="' + t + '" aria-label="' + t + '"' + (off ? ' disabled' : '') + '>' + IC[a] + '</button>'; };
  var tools = function () {
    if (sel) {
      var i = host.info(sel), b = q('.bar');
      b.innerHTML = '<b></b>' + (i.move ? btn('up', 'Move up', i.first) + btn('down', 'Move down', i.last) + (i.added ? btn('dup', 'Copy') + btn('del', 'Delete') : btn('hide', 'Hide')) : '') + (i.pen ? btn('pen', 'Rewrite the text') : '') + (i.shut ? btn('set', 'Settings of this section') : '');
      b.firstChild.textContent = i.label;
    }
    draw();
  };
  root.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b) return;
    e.stopPropagation();
    if (b.classList.contains('add')) host.add(sel, b.classList.contains('t') ? 0 : 1);
    else host.act(b.getAttribute('data-a'), sel);
  });
  var raf = 0, soon = function () { if (!raf) raf = requestAnimationFrame(function () { raf = 0; draw(); }); };
  window.addEventListener('scroll', soon, { passive: true, capture: true });
  window.addEventListener('resize', soon);
  new ResizeObserver(soon).observe(document.body);
  document.addEventListener('mouseover', function (e) { var k = e.target === layer ? hov : keyAt(e.target); if (k !== hov) { hov = k; soon(); } });
  document.documentElement.addEventListener('mouseleave', function () { hov = ''; soon(); });

  /* ---- clicks: nothing on the page opens or sends while editing ---- */
  var stop = function (e) { e.preventDefault(); };
  document.addEventListener('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); }, true);
  document.addEventListener('dragstart', stop, true);
  document.addEventListener('auxclick', stop, true);
  document.addEventListener('mousedown', function (e) { if (e.target.nodeName === 'SELECT' || (e.target.closest('button') && e.target.closest('[data-bp-t]'))) e.preventDefault(); }, true);
  /* A button keeps the cursor to itself, so it is put into its words by hand. */
  var caret = function (s, e) {
    if (document.activeElement === s && e.detail < 2) return;
    s.focus();
    var g = window.getSelection(), p = document.caretRangeFromPoint ? document.caretRangeFromPoint(e.clientX, e.clientY) : null, r = document.createRange();
    r.selectNodeContents(s);
    if (e.detail < 2) { if (p && s.contains(p.startContainer)) r = p; else r.collapse(false); }
    g.removeAllRanges();
    g.addRange(r);
  };
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (t === layer || t.closest('.bp-empty')) return t.closest('.bp-empty') && keyAt(t) ? host.select(keyAt(t)) : undefined;
    var text = t.closest('[data-bp-t],[data-bp-html]'), panel = t.closest('[data-bp-p]'), key = keyAt(t), a = t.closest('a[href]'), tab = t.closest('[role=tab],summary,button[aria-expanded],button[aria-controls]');
    if (a || t.closest('label') || t.closest('button[type=submit],form button:not([type])') || (text && t.closest('summary'))) e.preventDefault();
    if (!tab) e.stopPropagation(); // tabs and questions keep working, so every part can be reached
    if (text && t.closest('button')) caret(text, e);
    if (text) return host.select(key, text.getAttribute('data-bp-t') || text.getAttribute('data-bp-html'));
    if (panel) return host.select(key, panel.getAttribute('data-bp-p'), true);
    if (t.closest('[data-bp-n]')) { host.select(key); return host.number(); }
    var card = t.closest('[data-bp-c]'); // a card of a trip, or a review: printed by another plugin
    if (card) { host.select(key); return card.getAttribute('data-bp-c') ? host.live(card.getAttribute('data-bp-c')) : host.review(); }
    var ph = t.closest('[data-bp-photo]');
    if (ph) { host.select(key, ph.getAttribute('data-bp-photo')); return host.photo(ph.getAttribute('data-bp-photo')); }
    if (!key) return host.outside();
    // A photo under a shade or under the words: shown in the panel.
    var under = document.elementsFromPoint(e.clientX, e.clientY).find(function (x) { return x.hasAttribute('data-bp-photo') && keyAt(x) === key; });
    host.select(key, under ? under.getAttribute('data-bp-photo') : undefined);
    if (a && /^https?:/.test(a.href)) host.live(a.href);
  }, true);

  /* ---- typing ---- */
  var was = '';
  var mine = function (e, s) { return e.target.closest ? e.target.closest(s || '[data-bp-t]') : null; };
  var words = function (s) { return s.textContent.replace(/ /g, ' '); };
  document.addEventListener('focusin', function (e) { var s = mine(e); if (s) was = words(s); });
  document.addEventListener('input', function (e) {
    var s = mine(e, '[data-bp-t],[data-bp-html]');
    if (!s) return;
    if (s.hasAttribute('data-bp-t')) host.text(s.getAttribute('data-bp-t'), words(s), s);
    else host.text(s.getAttribute('data-bp-html'), s.innerHTML, s);
    soon();
  });
  document.addEventListener('focusout', function (e) {
    var s = mine(e);
    // An emptied text that the design needs comes back.
    if (s && !s.textContent.trim() && !host.mayBeEmpty(s.getAttribute('data-bp-t'))) { s.textContent = was; host.text(s.getAttribute('data-bp-t'), was, s); }
  });
  document.addEventListener('paste', function (e) {
    var s = mine(e, '[data-bp-t],[data-bp-html]');
    if (!s) return;
    e.preventDefault();
    var t = e.clipboardData.getData('text/plain') || '';
    document.execCommand('insertText', false, s.hasAttribute('data-bp-t') ? t.replace(/\s+/g, ' ') : t);
  }, true);
  document.addEventListener('keydown', function (e) {
    var s = mine(e);
    if (host.key(e)) { e.preventDefault(); e.stopPropagation(); return; }
    if (e.key === 'Escape' && document.activeElement) { document.activeElement.blur(); return; }
    if (!s) return;
    if (e.key === 'Enter') { e.preventDefault(); s.blur(); }
    // A space inside a button would press it, and the arrow keys would change tab.
    if (e.key === ' ') { e.preventDefault(); document.execCommand('insertText', false, ' '); }
    e.stopPropagation();
  }, true);
  document.addEventListener('keyup', function (e) { if (e.key === ' ' && mine(e)) e.preventDefault(); }, true);

  /* ---- what the editor screen may ask ---- */
  window.BPFrame = {
    tools: tools,
    /** Put sections in this order and show only these; false = not possible without loading the page again. */
    order: function (keys) {
      var all = Object.keys(secs), live = all.filter(function (k) { return !secs[k].off; });
      if (!live.length || keys.some(function (k) { return !secs[k]; }) || all.some(function (k) { return !secs[k].b; }) || live.some(function (k) { return secs[k].a.parentNode !== flow; })) return false;
      var first = live.reduce(function (x, k) { return secs[k].a.compareDocumentPosition(x) & Node.DOCUMENT_POSITION_FOLLOWING ? secs[k].a : x; }, secs[live[0]].a);
      var pin = document.createComment('bp'), frag = {};
      first.before(pin);
      all.forEach(function (k) {
        frag[k] = secs[k].off || document.createDocumentFragment();
        if (!secs[k].off) range(k).forEach(function (x) { frag[k].append(x); });
      });
      all.forEach(function (k) { secs[k].off = keys.indexOf(k) < 0 ? frag[k] : null; });
      keys.forEach(function (k) { pin.before(frag[k]); });
      pin.remove();
      if (sel && secs[sel] && secs[sel].off) sel = '';
      tools();
      return true;
    },
    text: function (path, v, from) {
      var p = CSS.escape(path), hit = document.querySelectorAll('[data-bp-t="' + p + '"],[data-bp-html="' + p + '"]');
      hit.forEach(function (s) { if (s === from) return; if (s.hasAttribute('data-bp-t')) s.textContent = v; else s.innerHTML = v; });
      soon();
      return hit.length > 0;
    },
    select: function (key, scroll, jump) {
      sel = key || '';
      tools();
      var r = scroll && sel && rect(sel);
      if (r && (r.t < 0 || r.t > window.innerHeight * 0.6)) window.scrollTo({ top: window.scrollY + r.t - Math.max(lid(), 60) - 10, behavior: jump ? 'instant' : 'smooth' });
    },
    /** A new section held over the page at height y: the line shows where it lands. null = gone. Returns [key, 0 above | 1 below]. */
    drop: function (y) {
      var line = q('.drop'), keys = Object.keys(secs).filter(function (k) { return rect(k); });
      if (y === null || (!keys.length && flow)) { line.style.display = 'none'; return null; }
      if (y < 60) window.scrollBy({ top: -18, behavior: 'instant' }); else if (y > window.innerHeight - 60) window.scrollBy({ top: 18, behavior: 'instant' });
      if (!keys.length) return ['', 1];
      keys.sort(function (a, b) { return rect(a).t - rect(b).t; });
      var k = keys.find(function (x) { return y < rect(x).b; }) || keys[keys.length - 1], r = rect(k), low = y > (r.t + r.b) / 2 || !host.info(k).move ? 1 : 0;
      line.style.display = 'block';
      line.style.top = Math.min(Math.max(low ? r.b : r.t, 4), window.innerHeight - 4) + 'px';
      return [k, low];
    },
    look: function (css) { var s = document.getElementById('bpx-look'); if (s) s.textContent = css; soon(); },
    blur: function () { if (document.activeElement) document.activeElement.blur(); }
  };
})();
