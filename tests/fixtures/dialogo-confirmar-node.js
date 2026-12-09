// Runs assets/js/admin-dialogo.js against a tiny fake DOM: anpaConfirmar resolves
// false on Cancelar, Esc and a backdrop click, true on the verb button; Cancelar has the
// initial focus; texts go in as textContent; the data-anpa-confirmar submit is intercepted
// once and re-submitted with the submitter and a loop guard.
const fs = require('fs');
const path = require('path');
const assert = require('assert');

function node(tag) {
	const n = {
		tagName: tag.toUpperCase(), children: [], attrs: {}, listeners: {}, parentNode: null, className: '', disabled: false, open: false,
		appendChild(c) { c.parentNode = n; n.children.push(c); return c; },
		removeChild(c) { n.children.splice(n.children.indexOf(c), 1); c.parentNode = null; },
		setAttribute(k, v) { n.attrs[k] = String(v); },
		removeAttribute(k) { delete n.attrs[k]; },
		getAttribute(k) { return k in n.attrs ? n.attrs[k] : null; },
		hasAttribute(k) { return k in n.attrs; },
		addEventListener(t, f) { (n.listeners[t] = n.listeners[t] || []).push(f); },
		focus() { document.activeElement = n; },
		showModal() { n.open = true; },
		close() { n.open = false; },
		querySelector(sel) {
			const all = [];
			(function walk(x) { x.children.forEach((c) => { all.push(c); walk(c); }); })(n);
			return all.find((c) => c.tagName === 'BUTTON' && !c.disabled) || null;
		},
		fire(t, ev) { (n.listeners[t] || []).forEach((f) => f(ev)); },
	};
	return n;
}
const body = node('body');
const document = {
	activeElement: node('opener'), body, listeners: {},
	createElement: node,
	addEventListener(t, f) { (document.listeners[t] = document.listeners[t] || []).push(f); },
};
global.document = document;
global.window = global;
global.window.document = document;
eval(fs.readFileSync(path.join(__dirname, '../../assets/js/admin-dialogo.js'), 'utf8'));

function buttons() { const d = body.children[0]; return d.children[2].children; }
const settle = () => new Promise((r) => setImmediate(r));

(async () => {
	assert.strictEqual(typeof window.anpaDialogo, 'function');
	assert.strictEqual(typeof window.anpaConfirmar, 'function');

	// Cancelar → false, focus on Cancelar first, text as textContent.
	let p = window.anpaConfirmar({ titulo: 'Eliminar a empresa?', texto: '<b>x</b>', aceptar: 'Eliminar', perigo: true });
	let b = buttons();
	assert.strictEqual(b[0].textContent, 'Cancelar');
	assert.strictEqual(b[1].textContent, 'Eliminar');
	assert.ok(/anpa-ui-btn--danger/.test(b[1].className));
	assert.strictEqual(document.activeElement, b[0]);
	assert.strictEqual(body.children[0].children[0].textContent, 'Eliminar a empresa?');
	assert.strictEqual(body.children[0].children[1].children[0].textContent, '<b>x</b>');
	b[0].fire('click');
	assert.strictEqual(await p, false);
	assert.strictEqual(body.children.length, 0);

	// The verb → true.
	p = window.anpaConfirmar({ titulo: 't', texto: 'x', aceptar: 'Rexeitar' });
	buttons()[1].fire('click');
	assert.strictEqual(await p, true);

	// Esc and backdrop → false.
	p = window.anpaConfirmar({ titulo: 't', texto: 'x', aceptar: 'Si' });
	let dlg = body.children[0];
	dlg.fire('keydown', { key: 'Escape', preventDefault() {} });
	assert.strictEqual(await p, false);
	p = window.anpaConfirmar({ titulo: 't', texto: 'x', aceptar: 'Si' });
	dlg = body.children[0];
	dlg.fire('click', { target: dlg });
	assert.strictEqual(await p, false);

	// data-anpa-confirmar: intercepted once, then requestSubmit(submitter) with the guard.
	const submitter = node('button');
	const form = node('form');
	form.setAttribute('data-anpa-confirmar', 'Seguro?');
	form.setAttribute('data-anpa-confirmar-accion', 'Apagar');
	let prevented = 0;
	const calls = [];
	form.requestSubmit = function (s) {
		calls.push(s);
		const ev = { target: form, submitter: s, preventDefault() { prevented++; } };
		document.listeners.submit.forEach((f) => f(ev)); // the guard lets this one through
	};
	const ev = { target: form, submitter, preventDefault() { prevented++; } };
	document.listeners.submit.forEach((f) => f(ev));
	assert.strictEqual(prevented, 1);
	assert.strictEqual(calls.length, 0);
	assert.strictEqual(buttons()[1].textContent, 'Apagar');
	buttons()[0].fire('click');
	await settle();
	assert.strictEqual(calls.length, 0, 'Cancelar does not submit');
	document.listeners.submit.forEach((f) => f({ target: form, submitter, preventDefault() { prevented++; } }));
	buttons()[1].fire('click');
	await settle();
	assert.strictEqual(calls.length, 1);
	assert.strictEqual(calls[0], submitter, 'the submitter is kept');
	assert.strictEqual(prevented, 2, 'one per interception; the guarded re-submit is not prevented');
	console.log('OK');
})().catch((e) => { console.log('FAIL ' + e.message); process.exit(1); });
