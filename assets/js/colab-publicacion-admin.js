/**
 * Collaborators network (1.105.0): «Difusión das vantaxes» settings
 * (1.107.0: was «Publicación semanal»).
 *
 * Media-library picker for the seasonal image overrides, the «Restaurar os
 * textos orixinais» buttons (they only empty the fields: an empty field
 * already means the original text, so saving works without JavaScript) and
 * the confirmation of «Publicar agora». Only attributes and values are set.
 *
 * @package ANPA_Socios
 */
( function () {
	'use strict';

	function previa( campo ) {
		return document.getElementById( campo + '-previa' );
	}

	function escoller( boton ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		var campo = boton.getAttribute( 'data-campo' );
		var frame = window.wp.media( {
			title: boton.getAttribute( 'data-titulo' ) || '',
			button: { text: boton.getAttribute( 'data-boton' ) || '' },
			library: { type: 'image' },
			multiple: false
		} );
		frame.on( 'select', function () {
			var sel = frame.state().get( 'selection' ).first();
			if ( ! sel ) {
				return;
			}
			var a = sel.toJSON();
			var input = document.getElementById( campo );
			var img = previa( campo );
			if ( input ) {
				input.value = String( parseInt( a.id, 10 ) || 0 );
			}
			if ( img ) {
				var url = ( a.sizes && a.sizes.medium && a.sizes.medium.url ) ? a.sizes.medium.url : a.url;
				img.setAttribute( 'src', url || '' );
				img.style.display = url ? '' : 'none';
			}
		} );
		frame.open();
	}

	function restaurar( boton ) {
		var campo = boton.getAttribute( 'data-campo' );
		var input = document.getElementById( campo );
		var img = previa( campo );
		if ( input ) {
			input.value = '0';
		}
		if ( img ) {
			var orixinal = img.getAttribute( 'data-orixinal' ) || '';
			img.setAttribute( 'src', orixinal );
			img.style.display = orixinal ? '' : 'none';
		}
	}

	function limpar( boton ) {
		( boton.getAttribute( 'data-campos' ) || '' ).split( ' ' ).forEach( function ( id ) {
			var campo = id ? document.getElementById( id ) : null;
			if ( campo ) {
				campo.value = '';
			}
		} );
	}

	document.addEventListener( 'click', function ( ev ) {
		var t = ev.target;
		if ( ! ( t instanceof Element ) ) {
			return;
		}
		var b = t.closest( '.anpa-colab-pub-escoller' );
		if ( b ) {
			ev.preventDefault();
			escoller( b );
			return;
		}
		b = t.closest( '.anpa-colab-pub-restaurar' );
		if ( b ) {
			ev.preventDefault();
			restaurar( b );
			return;
		}
		b = t.closest( '.anpa-colab-pub-limpar' );
		if ( b ) {
			ev.preventDefault();
			limpar( b );
		}
	} );

	// 1.136.0: the common dialog (admin-dialogo.js); window.confirm only if that script is missing.
	function confirmar( opts ) {
		if ( 'function' === typeof window.anpaConfirmar ) {
			return window.anpaConfirmar( opts );
		}
		return Promise.resolve( window.confirm( opts.texto ) );
	}

	var omitir = false; // the native re-submit after «yes» must not ask again.
	document.addEventListener( 'submit', function ( ev ) {
		var f = ev.target;
		if ( omitir || ! ( f instanceof HTMLFormElement ) || ! f.classList.contains( 'anpa-colab-pub-agora' ) ) {
			return;
		}
		var msg = f.getAttribute( 'data-confirmar' ) || '';
		if ( ! msg ) {
			return;
		}
		ev.preventDefault();
		var sub = ev.submitter || null;
		confirmar( {
			titulo: f.getAttribute( 'data-confirmar-titulo' ) || '',
			texto: msg,
			aceptar: f.getAttribute( 'data-confirmar-accion' ) || ''
		} ).then( function ( ok ) {
			if ( ! ok ) {
				return;
			}
			omitir = true;
			try {
				if ( 'function' === typeof f.requestSubmit ) {
					f.requestSubmit( sub || undefined );
				} else {
					f.submit();
				}
			} finally {
				omitir = false;
			}
		} );
	} );
}() );
