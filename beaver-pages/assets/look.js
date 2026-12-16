/* Beaver Pages: reads a site's own look (headings, text, buttons, spacing, colours) from its homepage, at computer and
   phone width. Saved once (class-look.php) and given to the added sections as CSS variables. */
(function () {
  'use strict';
  const px = (v) => parseFloat(v) || 0;
  const rgb = (c) => { const m = /^rgba?\(([\d.]+)[, ]+([\d.]+)[, ]+([\d.]+)(?:[,/ ]+([\d.]+))?/.exec(c || ''); return m ? [+m[1], +m[2], +m[3], m[4] === undefined ? 1 : +m[4]] : null; };
  const lum = (c) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }; return 0.2126 * f(c[0]) + 0.7152 * f(c[1]) + 0.0722 * f(c[2]); };
  const contrast = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
  const vivid = (c) => Math.max(c[0], c[1], c[2]) - Math.min(c[0], c[1], c[2]);
  /** The value that comes back most, by weight. */
  const most = (pairs) => { const n = new Map(); pairs.forEach(([v, w]) => { if (v !== null && v !== undefined && v !== '') n.set(v, (n.get(v) || 0) + (w || 1)); }); return [...n].sort((a, b) => b[1] - a[1]).map((x) => x[0])[0]; };

  const read = (w) => {
    const d = w.document, cs = (e) => w.getComputedStyle(e);
    const main = d.querySelector('main') || d.body;
    const seen = (e) => { const r = e.getBoundingClientRect(); return r.width > 2 && r.height > 2; };
    /** The flat colour behind an element; null = a photo. */
    const behind = (e) => {
      for (let x = e; x && x.nodeType === 1; x = x.parentElement) {
        const s = cs(x), c = rgb(s.backgroundColor);
        if (/url\(/.test(s.backgroundImage)) return null;
        if (c && c[3] > 0.5) return c;
        if (/absolute|fixed/.test(s.position) && x !== e) return null;
      }
      return [255, 255, 255, 1];
    };
    const light = (e) => { const c = behind(e); return !!c && lum(c) > 0.7; };
    const list = (sel, root) => [...(root || main).querySelectorAll(sel)].filter(seen);
    const pick = (els, of) => { const v = most(els.map((e) => [of(e), 1])); return els.find((e) => of(e) === v); };

    const out = {};
    const h2 = list('h2').filter((e) => e.textContent.trim().length > 3), h2l = h2.filter(light);
    const H = pick(h2l.length ? h2l : h2, (e) => cs(e).fontSize + cs(e).fontFamily);
    if (H) {
      const s = cs(H);
      Object.assign(out, { 'h-font': s.fontFamily, hs: px(s.fontSize), 'h-weight': s.fontWeight, 'h-color': light(H) ? s.color : '', 'h-case': s.textTransform, 'h-space': s.letterSpacing === 'normal' ? '0' : (px(s.letterSpacing) / px(s.fontSize)).toFixed(3) + 'em', 'h-line': s.lineHeight === 'normal' ? '1.2' : (px(s.lineHeight) / px(s.fontSize)).toFixed(2) });
    }
    const h3 = pick(list('h3'), (e) => cs(e).fontSize);
    if (h3) out['h3-weight'] = cs(h3).fontWeight;
    if (h3) out['h3-size'] = Math.min(28, Math.max(17, px(cs(h3).fontSize))) + 'px';
    const p = list('p').filter((e) => e.textContent.trim().length > 60 && light(e)), P = pick(p, (e) => cs(e).fontSize + cs(e).color) || d.body;
    const ps = cs(P);
    Object.assign(out, { 't-font': ps.fontFamily, 't-size': Math.min(20, Math.max(15, px(ps.fontSize))) + 'px', 't-color': ps.color, 't-line': ps.lineHeight === 'normal' ? '1.6' : (px(ps.lineHeight) / px(ps.fontSize)).toFixed(2) });

    // Width of the content, space above and below sections, their backgrounds.
    const secs = [...main.querySelectorAll('section')].filter((e) => seen(e) && e.getBoundingClientRect().width > w.innerWidth * 0.8);
    const inner = list('div,section,header').filter((e) => { const m = px(cs(e).maxWidth); return m >= 960 && m <= 1560 && e.getBoundingClientRect().width < w.innerWidth - 20; });
    out.w = most(inner.map((e) => { const s = cs(e); return [Math.round(e.clientWidth - px(s.paddingLeft) - px(s.paddingRight)), 1]; }));
    if (!out.w) { // no box with a set width: from the left edge of the words to the right edge, where a section is even
      out.w = most(secs.map((e) => {
        const r = [...e.querySelectorAll('h2,h3,p,a,img,li')].filter(seen).map((x) => x.getBoundingClientRect()).filter((x) => x.width < w.innerWidth * 0.9 && x.left > 8 && x.right < w.innerWidth - 8);
        const a = Math.min(...r.map((x) => x.left)), b = Math.max(...r.map((x) => x.right));
        return [r.length > 2 && b - a > 800 && Math.abs(a - (w.innerWidth - b)) < 40 ? Math.round((b - a) / 10) * 10 : null, 1];
      }));
    }
    out.pad = most(secs.map((e) => [px(cs(e).paddingTop), 1]).filter((x) => x[0] >= 32 && x[0] <= 160));
    const grounds = secs.map((e) => [rgb(cs(e).backgroundColor), e.offsetHeight]).filter((x) => x[0] && x[0][3] > 0.9);
    const name = (c) => `rgb(${c[0]}, ${c[1]}, ${c[2]})`;
    out.soft = most(grounds.filter(([c]) => lum(c) > 0.78 && lum(c) < 0.985).map(([c, n]) => [name(c), n]));
    const foot = d.querySelector('footer'), fc = foot ? behind(foot) : null;
    out.dark = most(grounds.filter(([c]) => lum(c) < 0.12).map(([c, n]) => [name(c), n]).concat(fc && lum(fc) < 0.12 ? [[name(fc), 400]] : []));

    const own = rgb(out['h-color']);
    if (!out.dark && own && lum(own) < 0.13) out.dark = name(own); // no dark band on the site: the colour of its headings

    // The main button.
    const btns = list('a,button', d.body).filter((e) => {
      const s = cs(e), c = rgb(s.backgroundColor), r = e.getBoundingClientRect();
      return c && c[3] > 0.9 && r.height >= 34 && r.height <= 72 && r.width > 70 && r.width < 340 && px(s.paddingLeft) >= 10 && e.textContent.trim().length > 2 && e.textContent.trim().length < 40 && !e.closest('footer,[class*=cookie i],[id*=cookie i]');
    });
    const weight = (e) => { const c = rgb(cs(e).backgroundColor); return (vivid(c) > 40 ? 3 : lum(c) < 0.6 ? 1 : 0.05) * (main.contains(e) ? 2 : 1); };
    const bg = most(btns.map((e) => [cs(e).backgroundColor, weight(e)])), B = btns.filter((e) => cs(e).backgroundColor === bg).sort((a, b) => main.contains(b) - main.contains(a))[0];
    if (B) {
      const s = cs(B);
      Object.assign(out, { accent: s.backgroundColor, 'on-accent': s.color, 'b-radius': px(s.borderTopLeftRadius) > 60 ? '999px' : s.borderTopLeftRadius, 'b-pad': Math.round(Math.min(18, Math.max(10, (B.getBoundingClientRect().height - px(s.fontSize) * 1.3) / 2))) + 'px ' + Math.min(40, px(s.paddingLeft)) + 'px', 'b-font': s.fontFamily, 'b-size': s.fontSize, 'b-weight': s.fontWeight, 'b-case': s.textTransform, 'b-space': s.letterSpacing === 'normal' ? '0' : s.letterSpacing });
      const c = rgb(s.backgroundColor), dark = rgb(out.dark || 'rgb(31, 36, 40)');
      if (c && dark && contrast(c, dark) < 1.8) Object.assign(out, { 'b-dark': 'rgb(255, 255, 255)', 'on-b-dark': name(dark) }); // the same dark button would vanish on a dark section
    }
    out.radius = most(list('img').filter((e) => e.offsetWidth > 200 && e.offsetWidth < w.innerWidth * 0.7).map((e) => {
      let r = 0;
      for (let x = e, i = 0; x && i < 4 && x !== main; x = x.parentElement, i++) if (i === 0 || cs(x).overflow !== 'visible') r = Math.max(r, px(cs(x).borderTopLeftRadius));
      return [Math.min(28, r) + 'px', 1];
    }));
    return out;
  };

  /** Loads an address out of sight and measures it. */
  window.BPLook = (url) => new Promise((done, fail) => {
    const f = document.createElement('iframe');
    f.setAttribute('aria-hidden', 'true');
    f.tabIndex = -1;
    f.style.cssText = 'position:fixed;left:-4000px;top:0;width:1600px;height:1000px;border:0;visibility:hidden';
    const stop = setTimeout(() => { f.remove(); fail(new Error('The homepage took too long.')); }, 45000);
    const wait = (ms) => new Promise((r) => setTimeout(r, ms));
    f.addEventListener('load', async () => {
      try {
        await wait(400);
        const a = read(f.contentWindow);
        f.style.width = '390px';
        await wait(400);
        const b = read(f.contentWindow);
        const flex = (hi, lo) => (lo && lo < hi ? `clamp(${Math.round(lo)}px, ${(hi / 13).toFixed(2)}vw, ${Math.round(hi)}px)` : Math.round(hi) + 'px');
        const out = Object.assign({}, a);
        if (a.hs) { const hi = Math.min(60, Math.max(26, a.hs)); out['h-size'] = flex(hi, Math.min(36, b.hs || hi * 0.75)); }
        if (a.w) out.width = a.w + 'px';
        out.pad = a.pad ? flex(a.pad, Math.min(a.pad * 0.8, b.pad || 56)) : '';
        ['hs', 'w'].forEach((k) => delete out[k]);
        Object.keys(out).forEach((k) => { if (!out[k]) delete out[k]; });
        done(out);
      } catch (e) { fail(e); } finally { clearTimeout(stop); f.remove(); }
    });
    f.src = url;
    document.body.append(f);
  });
})();
