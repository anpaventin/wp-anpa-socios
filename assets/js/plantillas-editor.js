/**
 * 1.114.0 (plantillas, paso 2): editor of an email template.
 *
 * - Data buttons insert {{name}} at the cursor of their field.
 * - Toolbar (body only) wraps the selection in <p>, <strong> or <a href="">.
 * - «Desfacer ata o gardado» puts back the stored texts (no request).
 * - Live preview: the unsaved subject and body go to admin-ajax
 *   (anpa_plantilla_previa, nonce + manage_options), which renders them as
 *   the real send does; the HTML is shown in a sandboxed iframe (no scripts).
 *   Nothing is stored or sent.
 *
 * Without this script the form still works (no preview, buttons inert).
 * Plain script, no build step.
 */
( function () {
	'use strict';

	var cfg = window.anpaPlantillas || null;
	var form = document.getElementById( 'anpa-plantilla-form' );
	if ( ! form || ! cfg ) {
		return;
	}
	var asunto = document.getElementById( 'template_subject' );
	var corpo = document.getElementById( 'template_html' );
	var estado = document.getElementById( 'anpa-plantilla-estado' );
	if ( ! asunto || ! corpo ) {
		return;
	}
	var textos = cfg.textos || {};

	function avisar( msg ) {
		if ( estado ) {
			estado.textContent = '';
			window.setTimeout( function () {
				estado.textContent = msg;
			}, 50 );
		}
	}

	function cambiado( el ) {
		var ev;
		try {
			ev = new Event( 'input', { bubbles: true } );
		} catch ( e ) {
			ev = document.createEvent( 'Event' );
			ev.initEvent( 'input', true, true );
		}
		el.dispatchEvent( ev );
	}

	/**
	 * Writes antes + selection + despois in place of the selection and leaves
	 * the cursor at `cursor` characters from the start of the insertion
	 * (or after it when cursor is null).
	 */
	function inserir( el, antes, despois, cursor ) {
		var ini = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
		var fin = typeof el.selectionEnd === 'number' ? el.selectionEnd : ini;
		var sel = el.value.substring( ini, fin );
		var novo = antes + sel + despois;
		el.focus();
		if ( typeof el.setRangeText === 'function' ) {
			el.setRangeText( novo, ini, fin, 'end' );
		} else {
			el.value = el.value.substring( 0, ini ) + novo + el.value.substring( fin );
		}
		var pos = null === cursor ? ini + novo.length : ini + cursor;
		if ( null !== cursor && '' !== sel && antes.indexOf( 'href=""' ) === -1 ) {
			pos = ini + novo.length;
		}
		el.setSelectionRange( pos, pos );
		cambiado( el );
	}

	// Data buttons.
	Array.prototype.forEach.call( form.querySelectorAll( '[data-anpa-var]' ), function ( b ) {
		b.addEventListener( 'click', function () {
			var el = document.getElementById( b.getAttribute( 'data-anpa-campo' ) );
			if ( el ) {
				inserir( el, '{' + '{' + b.getAttribute( 'data-anpa-var' ) + '}' + '}', '', null );
			}
		} );
	} );

	// Toolbar (body only).
	var barra = form.querySelector( '.anpa-toolbar' );
	if ( barra ) {
		barra.hidden = false;
		Array.prototype.forEach.call( barra.querySelectorAll( '[data-anpa-etiqueta]' ), function ( b ) {
			b.addEventListener( 'click', function () {
				var t = b.getAttribute( 'data-anpa-etiqueta' );
				if ( 'a' === t ) {
					// Cursor between the quotes of href, to type the address.
					inserir( corpo, '<a href="">', '</a>', 9 );
				} else {
					inserir( corpo, '<' + t + '>', '</' + t + '>', t.length + 2 );
				}
			} );
		} );
	}

	// 1.136.0: the common dialog (admin-dialogo.js); window.confirm only if that script is missing.
	function confirmar( opts ) {
		if ( 'function' === typeof window.anpaConfirmar ) {
			return window.anpaConfirmar( opts );
		}
		return Promise.resolve( window.confirm( opts.texto ) );
	}

	// «Desfacer ata o gardado».
	var desfacer = document.getElementById( 'anpa-desfacer' );
	if ( desfacer ) {
		desfacer.hidden = false;
		desfacer.addEventListener( 'click', function () {
			var gA = asunto.getAttribute( 'data-gardado' ) || '';
			var gC = corpo.getAttribute( 'data-gardado' ) || '';
			if ( asunto.value === gA && corpo.value === gC ) {
				return;
			}
			var desfai = function () {
				asunto.value = gA;
				corpo.value = gC;
				cambiado( corpo );
				avisar( textos.desfeito || '' );
				corpo.focus();
			};
			if ( ! textos.confirmarDesfacer ) {
				desfai();
				return;
			}
			confirmar( {
				titulo: textos.confirmarDesfacerTitulo || '',
				texto: textos.confirmarDesfacer,
				aceptar: textos.confirmarDesfacerAccion || '',
				perigo: true
			} ).then( function ( ok ) {
				if ( ok ) {
					desfai();
				}
			} );
		} );
	}

	// Live preview.
	var caixa = document.getElementById( 'anpa-plantilla-previa' );
	var marco = document.getElementById( 'anpa-previa-marco' );
	var asuntoPrevia = document.getElementById( 'anpa-previa-asunto' );
	var erro = document.getElementById( 'anpa-previa-erro' );
	var aviso = document.getElementById( 'anpa-previa-aviso' );
	var idInput = form.querySelector( 'input[name="template_id"]' );
	if ( ! caixa || ! marco || ! window.fetch || ! window.FormData || ! idInput ) {
		return;
	}
	caixa.hidden = false;

	var temporizador = null;
	var pedido = 0;

	function amosar( el, msg ) {
		if ( ! el ) {
			return;
		}
		el.hidden = ! msg;
		var p = el.querySelector( 'p' );
		if ( p ) {
			p.textContent = msg || '';
		}
	}

	function actualizar() {
		var n = ++pedido;
		var datos = new window.FormData();
		datos.append( 'action', cfg.action );
		datos.append( 'nonce', cfg.nonce );
		datos.append( 'template_id', idInput.value );
		datos.append( 'template_subject', asunto.value );
		datos.append( 'template_html', corpo.value );
		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: datos } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( r ) {
				if ( n !== pedido ) {
					return; // A newer request is on its way.
				}
				var d = ( r && r.data ) || {};
				if ( r && r.success ) {
					amosar( erro, '' );
					amosar( aviso, d.avisos || '' );
					marco.hidden = false;
					marco.srcdoc = d.html || '';
					if ( asuntoPrevia ) {
						asuntoPrevia.textContent = d.subject || '';
					}
				} else {
					// The error replaces the preview.
					amosar( erro, d.erro || textos.erroRede || '' );
					amosar( aviso, '' );
					marco.hidden = true;
					if ( asuntoPrevia ) {
						asuntoPrevia.textContent = '';
					}
				}
			} )
			.catch( function () {
				if ( n === pedido ) {
					amosar( erro, textos.erroRede || '' );
				}
			} );
	}

	function programar() {
		if ( temporizador ) {
			window.clearTimeout( temporizador );
		}
		temporizador = window.setTimeout( actualizar, 600 );
	}

	asunto.addEventListener( 'input', programar );
	corpo.addEventListener( 'input', programar );
	actualizar();
}() );
