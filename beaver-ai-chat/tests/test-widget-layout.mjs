// Browser test for the 2.1.1 widget layout, through the Chrome DevTools
// protocol against a local site that has the chat switched on:
//
//     node tests/test-widget-layout.mjs http://site/base/ rounded|square [shots-dir]
//
// The second argument is the corner style the site is expected to show:
// "rounded" for a site that saved its settings before 2.1.1, "square" for one
// that chose square (or a new install).
//
// Chat requests never reach the AI service: the browser answers them itself
// with a fixed reply, so the test costs nothing and needs no API balance.
// Needs google-chrome and Node 22+. Chrome is started on port 9335 and
// killed at the end, also when a check fails.

import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const [url, corners, shots] = process.argv.slice(2);
if (!url || !['rounded', 'square'].includes(corners)) {
	console.error('Usage: node test-widget-layout.mjs http://site/base/ rounded|square [shots-dir]');
	process.exit(1);
}

const profile = mkdtempSync(join(tmpdir(), 'bac-chrome-'));
const chrome = spawn('google-chrome', ['--headless=new', '--remote-debugging-port=9335', `--user-data-dir=${profile}`, '--no-first-run', '--disable-gpu', '--window-size=1280,900', 'about:blank'], { stdio: 'ignore' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

let passed = 0;
let failed = 0;
const check = (ok, label) => {
	ok ? passed++ : failed++;
	console.log(`  ${ok ? 'ok  ' : 'FAIL'} ${label}`);
};

let ws;
try {
	let target;
	for (let i = 0; i < 50 && !target; i++) {
		await sleep(200);
		try {
			target = (await (await fetch('http://127.0.0.1:9335/json')).json()).find((t) => t.type === 'page');
		} catch {}
	}
	ws = new WebSocket(target.webSocketDebuggerUrl);
	await new Promise((r) => ws.addEventListener('open', r));

	let id = 0;
	const pending = new Map();
	const errors = [];
	let chatCalls = 0;
	const send = (method, params = {}) => new Promise((r) => {
		const i = ++id;
		pending.set(i, r);
		ws.send(JSON.stringify({ id: i, method, params }));
	});
	ws.addEventListener('message', (m) => {
		const d = JSON.parse(m.data);
		if (d.id && pending.has(d.id)) {
			pending.get(d.id)(d);
			pending.delete(d.id);
		} else if (d.method === 'Runtime.exceptionThrown') {
			errors.push(d.params.exceptionDetails.exception?.description || d.params.exceptionDetails.text);
		} else if (d.method === 'Fetch.requestPaused') {
			// The chat endpoint: answer here, never forward to the site.
			chatCalls++;
			send('Fetch.fulfillRequest', {
				requestId: d.params.requestId,
				responseCode: 200,
				responseHeaders: [{ name: 'Content-Type', value: 'application/json' }],
				body: Buffer.from(JSON.stringify({ reply: 'A short test reply about safaris.' })).toString('base64'),
			});
		}
	});
	const js = async (expression) => (await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })).result?.result?.value;
	const shot = async (name) => {
		if (!shots) return;
		const s = await send('Page.captureScreenshot', { format: 'png' });
		writeFileSync(join(shots, name), Buffer.from(s.result.data, 'base64'));
	};
	const rect = (sel) => js(`(() => { const e = document.querySelector(${JSON.stringify(sel)}); if (!e) return null; const r = e.getBoundingClientRect(); return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, width: r.width, height: r.height, shown: !!(e.offsetWidth || e.offsetHeight) }; })()`);

	await send('Runtime.enable');
	await send('Page.enable');
	await send('Fetch.enable', { patterns: [{ urlPattern: '*beaver-ai-chat/v1/chat*', requestStage: 'Request' }] });

	const open = async (width, height, mobile) => {
		await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
		await send('Page.navigate', { url });
		for (let i = 0; i < 80; i++) {
			await sleep(150);
			if ((await js('document.readyState')) === 'complete') break;
		}
		await sleep(800);
		await js(`document.getElementById('bac-launch').click(); true`);
		await sleep(700);
	};

	console.log('Before the first question (desktop)');
	await open(1280, 900, false);
	check(await js(`document.getElementById('bac-root').classList.contains('bac-open')`), 'the launcher opens the panel');
	check(await js(`document.getElementById('bac-root').classList.contains('bac-fresh')`), 'the panel starts in the "fresh" layout');
	const greet = await rect('#bac-panel .bac-log');
	const chips = await rect('#bac-panel .bac-chips');
	const form = await rect('#bac-panel .bac-compose');
	const note = await rect('#bac-panel .bac-notice');
	const panel = await rect('#bac-panel');
	check(chips && chips.shown && greet && chips.top - greet.bottom < 30, 'suggestions sit right under the greeting');
	check(form && panel && panel.bottom - form.bottom < 120, 'the message box stays at the bottom of the panel');
	check(note && note.shown && note.top >= form.bottom - 1, 'the AI notice is one line under the message box');
	check(note && note.height < 40, 'the notice is small (one or two short lines)');
	check(!(await js(`!!document.querySelector('[data-bac-notice-close], .bac-notice-x')`)), 'there is nothing to dismiss');
	const radius = await js(`getComputedStyle(document.getElementById('bac-panel')).borderTopLeftRadius`);
	check(corners === 'square' ? radius === '0px' : radius !== '0px', `the panel corners are ${corners} (${radius})`);
	await shot('bac-fresh.png');

	console.log('\nAfter the first question');
	await js(`(() => { const i = document.querySelector('[data-bac-input]'); i.value = 'What is the best month for the migration?'; document.querySelector('[data-bac-form]').requestSubmit(); return true; })()`);
	await sleep(1500);
	check(chatCalls === 1, 'one chat request, answered inside the browser');
	check(await js(`[...document.querySelectorAll('#bac-panel .bac-bubble')].some(b => b.textContent.includes('A short test reply'))`), 'the reply is shown');
	check(!(await js(`document.getElementById('bac-root').classList.contains('bac-fresh')`)), 'the fresh layout is gone');
	check(!(await rect('#bac-panel .bac-chips'))?.shown, 'the suggestions are gone');
	const hasCta = await js(`!!(window.BAC_CONFIG && (BAC_CONFIG.cta || BAC_CONFIG.whatsapp))`);
	if (hasCta) {
		const cta = await rect('#bac-panel .bac-cta');
		const btn = await rect('#bac-panel .bac-cta .bac-btn-primary');
		const form2 = await rect('#bac-panel .bac-compose');
		check(cta && cta.shown && cta.bottom <= form2.top + 1, 'the quote bar sits above the message box');
		check(btn && cta && btn.width > cta.width * 0.8, 'it spans the panel');
		check(btn && btn.height <= 50, 'its label is on one line');
		check(await js(`!!document.querySelector('#bac-panel .bac-cta .bac-btn-primary svg')`), 'it has the arrow');
		await shot('bac-after.png');

		// WhatsApp beside it: a square icon, the quote label still one line.
		await js(`document.querySelector('[data-bac-wa]').hidden = false; true`);
		const wa = await rect('#bac-panel .bac-cta .bac-btn-wa');
		const btn2 = await rect('#bac-panel .bac-cta .bac-btn-primary');
		check(wa && Math.abs(wa.width - 44) <= 1, 'a WhatsApp button beside it is a 44px square');
		check(btn2 && btn2.height <= 50, 'and the quote label stays on one line');
	} else {
		console.log('  skip quote bar checks: no quote button or WhatsApp on this site');
	}

	console.log('\nPhone');
	await open(390, 844, true);
	const p = await rect('#bac-panel');
	check(p && Math.abs(p.width - 390) <= 1, 'the panel is full screen');
	const n = await rect('#bac-panel .bac-notice');
	check(n && n.shown && n.bottom <= 844, 'the notice is on screen');
	check(await js(`document.documentElement.scrollWidth <= window.innerWidth`), 'no sideways scroll');
	await shot('bac-phone.png');

	check(errors.length === 0, `no JavaScript errors${errors.length ? ': ' + errors.join(' | ') : ''}`);
} finally {
	try {
		ws?.close();
	} catch {}
	chrome.kill('SIGKILL');
	await sleep(300);
	rmSync(profile, { recursive: true, force: true });
	console.log(`\n${passed} passed, ${failed} failed`);
	process.exitCode = failed ? 1 : 0;
}
