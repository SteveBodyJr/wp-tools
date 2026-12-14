// Browser half of the 1.2.0 token-refresh tests: real (trusted) input sent
// through the Chrome DevTools protocol against a local site's login form.
//
//     node tests/test-cached-page.mjs http://site/base OLD_STAMP [FORM_PATH]
//
// OLD_STAMP is a timestamp this site signed two hours ago, standing in for a
// page that sat in a cache. Make one with:
//
//     php -r 'require "/path/to/wordpress/wp-load.php";
//       $m = new ReflectionMethod("Beaver_Chameleon_Behavior", "stamp");
//       $m->setAccessible(true); echo $m->invoke(null, time() - 7200);'
//
// FORM_PATH, optional, is a page whose att-core form is switched on in
// Chameleon Shield. It is submitted empty, so att-core's own validator stops
// it in the browser and nothing is ever sent.
//
// The bot check below is blocked, so it adds one block to the statistics:
// save and put back beaver_chameleon_stats and beaver_chameleon_log around
// the run if that matters on the site.
//
// Needs google-chrome and Node 22+. Chrome is started on port 9335 and killed
// at the end, also when a check fails.

import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const [base, oldStamp, formPath] = process.argv.slice(2);
if (!base || !oldStamp) {
	console.error('Usage: node test-cached-page.mjs http://site/base OLD_STAMP [FORM_PATH]');
	process.exit(1);
}

const profile = mkdtempSync(join(tmpdir(), 'bc-chrome-'));
const chrome = spawn('google-chrome', ['--headless=new', '--remote-debugging-port=9335', `--user-data-dir=${profile}`, '--no-first-run', '--disable-gpu', '--window-size=1200,900', 'about:blank'], { stdio: 'ignore' });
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
	let ajaxCalls = 0;
	ws.addEventListener('message', (m) => {
		const d = JSON.parse(m.data);
		if (d.id && pending.has(d.id)) {
			pending.get(d.id)(d);
			pending.delete(d.id);
		} else if (d.method === 'Network.requestWillBeSent' && d.params.request.url.includes('admin-ajax.php') && d.params.request.url.includes('beaver_chameleon_token')) {
			ajaxCalls++;
		}
	});
	const send = (method, params = {}) => new Promise((r) => {
		const i = ++id;
		pending.set(i, r);
		ws.send(JSON.stringify({ id: i, method, params }));
	});
	const js = async (expression) => (await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })).result?.result?.value;
	await send('Network.enable');
	await send('Page.enable');
	await send('Runtime.enable');

	const open = async (url) => {
		await send('Page.navigate', { url });
		await waitLoaded();
		// wp-login.php focuses the username box 200ms after load; let that
		// happen before the visitor arrives, as it would for a person.
		await sleep(600);
		ajaxCalls = 0;
	};
	const waitLoaded = async () => {
		for (let i = 0; i < 80; i++) {
			await sleep(150);
			if ((await js('document.readyState')) === 'complete') {
				return;
			}
		}
	};
	// Waits for the page to change after a submit: the marker set on the old
	// page is gone once a new one has loaded.
	const waitNavigated = async () => {
		for (let i = 0; i < 80; i++) {
			await sleep(150);
			if ((await js('window.__bcOldPage === undefined && document.readyState === "complete"')) === true) {
				return true;
			}
		}
		return false;
	};
	const mouse = async (type, x, y) => send('Input.dispatchMouseEvent', { type, x, y, button: 'left', clickCount: 1 });
	// Scrolls instantly and measures afterwards: a theme with smooth
	// scrolling would otherwise be measured mid-scroll and the click land on
	// empty page.
	const click = async (selector) => {
		await js(`document.querySelector(${JSON.stringify(selector)}).scrollIntoView({ block: 'center', behavior: 'instant' }); true`);
		await sleep(300);
		const r = await js(`(() => { const b = document.querySelector(${JSON.stringify(selector)}).getBoundingClientRect(); return [b.x + b.width / 2, b.y + b.height / 2]; })()`);
		await mouse('mouseMoved', r[0], r[1]);
		await mouse('mousePressed', r[0], r[1]);
		await mouse('mouseReleased', r[0], r[1]);
	};
	const value = (selector) => js(`(document.querySelector(${JSON.stringify(selector)}) || {}).value`);
	const setStale = () => js(`document.querySelectorAll('.beaver-chameleon-ts').forEach(f => f.value = ${JSON.stringify(oldStamp)}); window.__bcOldPage = 1; true`);
	const login = `${base}/wp-login.php`;
	const blocked = () => js(`document.body.innerText.includes('reload the page')`);
	const loginError = () => js(`!!document.getElementById('login_error')`);

	console.log('A bot that never makes a real move');
	await open(login);
	await setStale();
	await js(`['mousemove','touchstart','keydown','pointerdown'].forEach(t => window.dispatchEvent(new Event(t))); document.getElementById('user_login').dispatchEvent(new FocusEvent('focusin', {bubbles: true})); true`);
	check((await value('.beaver-chameleon-token')) === '', 'script-made events leave the token empty');
	await js(`document.getElementById('user_login').value = 'chameleon-test-nobody'; document.getElementById('user_pass').value = 'x'; document.getElementById('loginform').requestSubmit(document.getElementById('wp-submit')); true`);
	await waitNavigated();
	check(ajaxCalls === 0, 'no refresh was asked for');
	check(await blocked(), 'the submit is blocked with the reload message');

	console.log('\nA person, after a script-made event of every kind');
	await open(login);
	await js(`['mousemove','touchstart','keydown','pointerdown'].forEach(t => window.dispatchEvent(new Event(t))); true`);
	await mouse('mouseMoved', 40, 40);
	await sleep(100);
	check((await value('.beaver-chameleon-token')) !== '', 'a real mouse move still unlocks (no listener was spent)');
	await sleep(500);
	check(ajaxCalls === 0, 'moving the mouse outside the form asks the server for nothing');

	console.log('\nA person on a cached page who fills the form in');
	await open(login);
	await setStale();
	await mouse('mouseMoved', 40, 40);
	await click('#user_login');
	await sleep(1200);
	const ts = await value('.beaver-chameleon-ts');
	check(ajaxCalls === 1, 'clicking into the form asks for a fresh pair once');
	check(ts && ts !== oldStamp, 'the page stamp is replaced');
	await send('Input.insertText', { text: 'chameleon-test-nobody' });
	await click('#user_pass');
	await send('Input.insertText', { text: 'not-a-password' });
	await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, text: '\r' });
	await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
	check(await waitNavigated(), 'Enter sends the form');
	check(ajaxCalls === 1, 'no second refresh: the pair was fresh');
	check(!(await blocked()) && (await loginError()), 'WordPress answers "unknown user", Chameleon does not block');

	console.log('\nA person on a cached page who clicks Log In straight away (autofill)');
	await open(login);
	await setStale();
	await mouse('mouseMoved', 40, 40);
	await js(`document.getElementById('user_login').value = 'chameleon-test-nobody'; document.getElementById('user_pass').value = 'x'; true`);
	await click('#wp-submit');
	check(await waitNavigated(), 'the held submit is sent again');
	check(ajaxCalls === 1, 'exactly one refresh for press and submit together');
	check(!(await blocked()) && (await loginError()), 'WordPress answers "unknown user", Chameleon does not block');

	if (formPath) {
		console.log('\nAn att-core form, sent empty');
		await open(base + formPath);
		const hasForm = await js(`!!document.querySelector('form .beaver-chameleon-token')`);
		check(hasForm, 'the page has a guarded form');
		if (hasForm) {
			await setStale();
			await mouse('mouseMoved', 40, 40);
			await js(`window.__bcForm = document.querySelector('form .beaver-chameleon-token').form; window.__bcForm.querySelectorAll('input:not([type=hidden]):not([type=submit]), textarea').forEach(f => { if (f.type === 'checkbox' || f.type === 'radio') { f.checked = false; } else { f.value = ''; } }); true`);
			await click('form:has(.beaver-chameleon-token) [type=submit]');
			await sleep(2000);
			check(ajaxCalls === 1, 'the press asks for one refresh');
			check((await js('window.__bcOldPage')) === 1, 'nothing was sent');
			check(await js(`!!window.__bcForm.querySelector('.att-fv-summary')`), "att-core's validator ran on the resent submit");
			check(await js(`!window.__bcForm.querySelector('[type=submit]').disabled`), 'the button is not left locked');
			check(await js(`window.__bcForm.querySelector('.beaver-chameleon-ts').value !== ${JSON.stringify(oldStamp)}`), 'the form carries the fresh stamp');
		}
	}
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
