// Runs assets/js/anpa-confirmar.js against a tiny fake DOM: AnpaConfirmar.abrir resolves false
// on Cancelar, Esc and a backdrop click, true on the verb button; Cancelar has the initial focus;
// texts go in as textContent; the labels are wired; without <dialog> (or when showModal throws)
// the answer is the native confirm; an existing window.anpaConfirmar is never replaced.
const fs = require('fs');
const path = require('path');
const assert = require('assert');

function node(tag) {
	const n = {
		tagName: tag.toUpperCase(), children: [], attrs: {}, listeners: {}, parentNode: null, className: '', id: '', textContent: '', open: false,
		appendChild(c) { c.parentNode = n; n.children.push(c); return c; },
		removeChild(c) { n.children.splice(n.children.indexOf(c), 1); c.parentNode = null; },
		setAttribute(k, v) { n.attrs[k] = String(v); },
		removeAttribute(k) { delete n.attrs[k]; },
		addEventListener(t, f) { (n.listeners[t] = n.listeners[t] || []).push(f); },
		focus() { document.activeElement = n; },
		showModal() { if (global.__showModalFalla) { throw new Error('boom'); } n.open = true; },
		close() { n.open = false; },
		fire(t, ev) { (n.listeners[t] || []).forEach((f) => f(ev)); },
	};
	if (tag !== 'dialog') { delete n.showModal; }
	if (tag === 'dialog' && global.__sinShowModal) { delete n.showModal; }
	return n;
}
const body = node('body');
const document = { activeElement: node('opener'), body, createElement: node };
const opener = document.activeElement;
global.document = document;
global.window = global;
global.window.document = document;
global.HTMLDialogElement = function () {};
let nativas = [];
let nativaResposta = true;
global.confirm = (t) => { nativas.push(t); return nativaResposta; };
const previo = function () {};
global.anpaConfirmar = previo;

const codigo = fs.readFileSync(path.join(__dirname, '../../assets/js/anpa-confirmar.js'), 'utf8');
eval(codigo);

const botons = () => body.children[0].children[2].children;

(async () => {
	assert.strictEqual(typeof window.AnpaConfirmar.abrir, 'function');
	assert.strictEqual(window.anpaConfirmar, previo, 'an existing anpaConfirmar is never replaced');

	// Cancelar → false; focus on Cancelar; textContent; aria wiring; danger class.
	let p = window.AnpaConfirmar.abrir({ titulo: 'Retirar oferta?', texto: '<b>x</b>', aceptar: 'Retirar oferta', perigo: true });
	let d = body.children[0];
	let b = botons();
	assert.strictEqual(d.open, true);
	assert.strictEqual(b[0].textContent, 'Cancelar');
	assert.strictEqual(b[1].textContent, 'Retirar oferta');
	assert.ok(/--perigo/.test(b[1].className));
	assert.strictEqual(document.activeElement, b[0]);
	assert.strictEqual(d.children[0].textContent, 'Retirar oferta?');
	assert.strictEqual(d.children[1].textContent, '<b>x</b>');
	assert.strictEqual(d.attrs['aria-labelledby'], d.children[0].id);
	assert.strictEqual(d.attrs['aria-describedby'], d.children[1].id);
	b[0].fire('click');
	assert.strictEqual(await p, false);
	assert.strictEqual(body.children.length, 0);
	assert.strictEqual(document.activeElement, opener, 'focus returns to the opener');

	// The verb → true; not danger when perigo is false.
	p = window.AnpaConfirmar.abrir({ titulo: 't', texto: 'x', aceptar: 'Pechar caixa', perigo: false });
	assert.ok(!/--perigo/.test(botons()[1].className));
	botons()[1].fire('click');
	assert.strictEqual(await p, true);

	// Esc (cancel event and keydown) and backdrop → false.
	p = window.AnpaConfirmar.abrir({ titulo: 't', texto: 'x', aceptar: 'Si' });
	let evPrevented = false;
	body.children[0].fire('cancel', { preventDefault() { evPrevented = true; } });
	assert.strictEqual(await p, false);
	assert.ok(evPrevented);
	p = window.AnpaConfirmar.abrir({ titulo: 't', texto: 'x', aceptar: 'Si' });
	body.children[0].fire('keydown', { key: 'Escape', preventDefault() {} });
	assert.strictEqual(await p, false);
	p = window.AnpaConfirmar.abrir({ titulo: 't', texto: 'x', aceptar: 'Si' });
	d = body.children[0];
	d.fire('click', { target: botons()[1] });
	assert.strictEqual(body.children.length, 1, 'a click inside does not close it');
	d.fire('click', { target: d });
	assert.strictEqual(await p, false);

	// No native confirm while the dialog works.
	assert.deepStrictEqual(nativas, []);

	// showModal throws → native confirm decides; nothing is left in the page.
	global.__showModalFalla = true;
	nativaResposta = false;
	assert.strictEqual(await window.AnpaConfirmar.abrir({ titulo: 't', texto: 'Seguro?', aceptar: 'Si' }), false);
	nativaResposta = true;
	assert.strictEqual(await window.AnpaConfirmar.abrir({ titulo: 't', texto: 'Seguro?', aceptar: 'Si' }), true);
	assert.deepStrictEqual(nativas, ['Seguro?', 'Seguro?']);
	assert.strictEqual(body.children.length, 0);
	global.__showModalFalla = false;

	// No showModal on <dialog> → native confirm.
	global.__sinShowModal = true;
	nativas = [];
	assert.strictEqual(await window.AnpaConfirmar.abrir({ titulo: 't', texto: 'Outra?', aceptar: 'Si' }), true);
	assert.deepStrictEqual(nativas, ['Outra?']);
	global.__sinShowModal = false;

	// No HTMLDialogElement → native confirm.
	delete global.HTMLDialogElement;
	nativas = [];
	nativaResposta = false;
	assert.strictEqual(await window.AnpaConfirmar.abrir({ titulo: 't', texto: 'Terceira?', aceptar: 'Si' }), false);
	assert.deepStrictEqual(nativas, ['Terceira?']);

	console.log('OK');
})().catch((e) => { console.error(e); process.exit(1); });
