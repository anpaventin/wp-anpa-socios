<?php
/**
 * Collaborators network (1.104.0): public pages.
 *
 * - [anpa_colaboradores]: shops and their published offers (cacheable; 1.106.0
 *   adds client-side search and category chips, colab-directorio.js).
 * - [anpa_colaboradores_acceso]: the shop's own panel (sign in, data, offers, till QR).
 * - [anpa_colaboradores_caixa] (1.105.0 v2): the till — shop QR, family QR,
 *   apply an offer. [anpa_colaboradores_verificar] (1.104.0) renders the same.
 * - [anpa_colaboradores_adhesion] (1.109.0): «Quero colaborar», the form a
 *   business applies to join with (colab-adhesion.js).
 *
 * @since  1.104.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcodes and assets of the collaborators module.
 *
 * @since 1.104.0
 */
final class ANPA_Socios_Colab_Page {

	const SC_LISTA     = 'anpa_colaboradores';
	const SC_ACCESO    = 'anpa_colaboradores_acceso';
	const SC_CAIXA     = 'anpa_colaboradores_caixa';
	const SC_VERIFICAR = 'anpa_colaboradores_verificar';
	const SC_ADHESION  = 'anpa_colaboradores_adhesion';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_shortcode( self::SC_LISTA, array( __CLASS__, 'render_lista' ) );
		add_shortcode( self::SC_ACCESO, array( __CLASS__, 'render_acceso' ) );
		add_shortcode( self::SC_CAIXA, array( __CLASS__, 'render_caixa' ) );
		add_shortcode( self::SC_VERIFICAR, array( __CLASS__, 'render_caixa' ) );
		add_shortcode( self::SC_ADHESION, array( __CLASS__, 'render_adhesion' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
	}

	/**
	 * URL of the till page ('' when there is none yet). A 1.104.0 page with
	 * [anpa_colaboradores_verificar] still serves.
	 *
	 * @return string
	 */
	public static function url_caixa(): string {
		$url = ANPA_Socios_Hub_Page::find_page_url( self::SC_CAIXA );

		return '' !== $url ? $url : ANPA_Socios_Hub_Page::find_page_url( self::SC_VERIFICAR );
	}

	/**
	 * @deprecated 1.105.0 Use url_caixa().
	 * @return string
	 */
	public static function url_verificar(): string {
		return self::url_caixa();
	}

	/**
	 * URL of the shops' panel page ('' when there is none yet).
	 *
	 * @return string
	 */
	public static function url_acceso(): string {
		return ANPA_Socios_Hub_Page::find_page_url( self::SC_ACCESO );
	}

	/**
	 * URL of the public directory page ([anpa_colaboradores]; '' when there is none).
	 *
	 * @since  1.106.0
	 * @return string
	 */
	public static function url_directorio(): string {
		return ANPA_Socios_Hub_Page::find_page_url( self::SC_LISTA );
	}

	/**
	 * URL of the «Quero colaborar» page ([anpa_colaboradores_adhesion]; '' when there is none).
	 *
	 * @since  1.109.0
	 * @return string
	 */
	public static function url_adhesion(): string {
		return ANPA_Socios_Hub_Page::find_page_url( self::SC_ADHESION );
	}

	/**
	 * The till page is not for search engines (1.106.0).
	 *
	 * @param  array<string,mixed> $robots Robots directives.
	 * @return array<string,mixed>
	 */
	public static function robots( $robots ) {
		global $post;
		if ( ! is_array( $robots ) || ! is_singular() || ! ( $post instanceof WP_Post ) ) {
			return $robots;
		}
		$contido = (string) $post->post_content;
		if ( has_shortcode( $contido, self::SC_CAIXA ) || has_shortcode( $contido, self::SC_VERIFICAR ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	/**
	 * [anpa_colaboradores] — the public list (published offers only). 1.112.0:
	 * while the module is off, the short neutral message of the registry.
	 *
	 * @param  mixed $atts Unused.
	 * @return string
	 */
	public static function render_lista( $atts = array() ): string {
		unset( $atts );
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return ANPA_Socios_Modulos::aviso_publico();
		}
		$grupos = ANPA_Socios_Colab_Service::publicas();
		if ( array() === $grupos ) {
			return '<p class="anpa-colab-baleiro">' . esc_html__( 'Aínda non hai establecementos colaboradores con vantaxes en vigor.', 'anpa-socios' ) . '</p>' . self::ligazon_adhesion() . self::ligazon_panel();
		}
		$categorias = self::categorias();
		$usadas     = array();
		$lista      = '';
		foreach ( $grupos as $g ) {
			$c         = $g['comercio'];
			$categoria = isset( $c['categoria'] ) ? sanitize_key( (string) $c['categoria'] ) : '';
			$cat_texto = '' !== $categoria && isset( $categorias[ $categoria ] ) ? (string) $categorias[ $categoria ] : '';
			if ( '' !== $cat_texto ) {
				$usadas[ $categoria ] = $cat_texto;
			}
			// Everything the client-side search looks at, lower case and without accents.
			$texto = array( (string) $c['nome'], $cat_texto, (string) $c['descricion'] );
			foreach ( $g['ofertas'] as $o ) {
				$texto[] = (string) $o['titulo'];
				$texto[] = (string) $o['desconto'];
				$texto[] = (string) $o['descricion'];
				$texto[] = (string) $o['condicions'];
			}
			// 1.121.0: the contact button (only when there is something to show).
			$contacto = self::contacto_comercio( $c );
			$lista   .= '<article class="anpa-colab-comercio" data-categoria="' . esc_attr( '' !== $cat_texto ? $categoria : '' ) . '" data-texto="' . esc_attr( self::texto_busca( implode( ' ', $texto ) ) ) . '"><header' . ( '' !== $contacto ? ' class="anpa-colab-con-contacto"' : '' ) . '>';
			// 1.119.0: logo, name (a link to the shop's web when it has one) and
			// the category as a small tag, side by side. 1.121.0: the phone, the
			// address and the email only behind the contact button, and only when
			// the shop allows each one.
			$lista .= self::cabeceira_comercio( $c, $cat_texto ) . $contacto;
			if ( '' !== $c['descricion'] ) {
				$lista .= '<p class="anpa-colab-descricion">' . nl2br( esc_html( $c['descricion'] ) ) . '</p>';
			}
			$lista .= '</header><ul class="anpa-colab-ofertas">';
			foreach ( $g['ofertas'] as $o ) {
				// 1.119.0: only the offer's own image (the logo is next to the name).
				$imaxe  = (string) $o['imaxe_url'];
				$lista .= '<li class="anpa-colab-oferta">';
				if ( '' !== $imaxe ) {
					$lista .= '<img class="anpa-colab-oferta-imaxe" src="' . esc_url( $imaxe ) . '" alt="" loading="lazy" decoding="async">';
				}
				$lista .= '<span class="anpa-colab-desconto">' . esc_html( (string) $o['desconto'] ) . '</span>'
					. '<strong class="anpa-colab-titulo">' . esc_html( (string) $o['titulo'] ) . '</strong>'
					. '<p>' . nl2br( esc_html( (string) $o['descricion'] ) ) . '</p>';
				if ( '' !== (string) $o['condicions'] ) {
					$lista .= '<p class="anpa-colab-condicions">' . nl2br( esc_html( (string) $o['condicions'] ) ) . '</p>';
				}
				$ata = (string) $o['valida_ata'];
				if ( self::permanente( $ata ) ) {
					$vixencia = '<span class="anpa-colab-etiqueta anpa-colab-etiqueta--permanente">' . esc_html__( 'Vantaxe permanente', 'anpa-socios' ) . '</span> ';
				} else {
					/* translators: %s: date */
					$vixencia = '<span class="anpa-colab-etiqueta anpa-colab-etiqueta--promocion">' . esc_html( sprintf( __( 'Promoción ata o %s', 'anpa-socios' ), date_i18n( 'j \d\e F \d\e Y', (int) strtotime( $ata ) ) ) ) . '</span> ';
				}
				$lista .= '<p class="anpa-colab-etiquetas">' . $vixencia
					. '<span class="anpa-colab-etiqueta">' . esc_html( $o['acumulable'] ? __( 'Acumulable con outras ofertas', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' ) ) . '</span> '
					. '<span class="anpa-colab-etiqueta">' . esc_html( self::texto_usos( (int) $o['usos_familia'], (string) ( $o['usos_periodo'] ?? 'total' ) ) ) . '</span></p>';
				$lista .= '</li>';
			}
			$lista .= '</ul></article>';
		}

		// Search and category chips: hidden until colab-directorio.js runs, so
		// without JavaScript the whole list shows and nothing is broken.
		$filtros  = '<div class="anpa-colab-filtros" hidden>'
			. '<div class="anpa-colab-campo anpa-colab-busca-campo" role="search">'
			. '<label class="anpa-colab-etiqueta" for="anpa-colab-directorio-busca">' . esc_html__( 'Buscar por nome, categoría ou vantaxe', 'anpa-socios' ) . '</label>'
			. '<input type="search" id="anpa-colab-directorio-busca" class="anpa-colab-busca" autocomplete="off" spellcheck="false" enterkeyhint="search">'
			. '</div>';
		if ( array() !== $usadas ) {
			asort( $usadas );
			$filtros .= '<div class="anpa-colab-chips" role="group" aria-label="' . esc_attr__( 'Categorías', 'anpa-socios' ) . '">'
				. '<button type="button" class="anpa-colab-chip-filtro" data-categoria="" aria-pressed="true">' . esc_html__( 'Todas', 'anpa-socios' ) . '</button>';
			foreach ( $usadas as $slug => $texto ) {
				$filtros .= '<button type="button" class="anpa-colab-chip-filtro" data-categoria="' . esc_attr( (string) $slug ) . '" aria-pressed="false">' . esc_html( $texto ) . '</button>';
			}
			$filtros .= '</div>';
		}
		$filtros .= '<p class="anpa-colab-conta-resultados" aria-live="polite" aria-atomic="true"></p></div>';

		return '<div class="anpa-colab-directorio">' . $filtros
			. '<div class="anpa-colab-lista">' . $lista . '</div>'
			. '<p class="anpa-colab-sen-resultados" hidden>' . esc_html__( 'Ningún establecemento coincide coa busca.', 'anpa-socios' ) . '</p>'
			. '</div><p class="anpa-colab-nota">' . esc_html__( 'Para gozar dunha vantaxe, ensina no establecemento o carné de socio/a da túa familia («O meu carné», na área de socios): o comercio escanéao co seu móbil e comproba que sodes familia socia.', 'anpa-socios' ) . '</p>' . self::ligazon_adhesion() . self::ligazon_panel();
	}

	/**
	 * 1.119.0: the head of a shop in the public list: its logo (small, at the
	 * left, alt="" because the name is next to it), its name (a link to its web
	 * in a new tab when it has a valid http(s) one, plain text otherwise) and
	 * its category as a small tag. Never the phone nor the address.
	 *
	 * @param  array<string,mixed> $c         Shop (ANPA_Socios_Colab_Service::publicas()).
	 * @param  string              $cat_texto Category label ('' = none).
	 * @return string Escaped HTML.
	 */
	public static function cabeceira_comercio( array $c, string $cat_texto ): string {
		$nome = (string) ( $c['nome'] ?? '' );
		$logo = (string) ( $c['logo_url'] ?? '' );
		$web  = ANPA_Socios_Colab::web_publica( $c['url_web'] ?? '' );
		$h    = '<div class="anpa-colab-comercio-cab">';
		if ( '' !== $logo && '' !== esc_url( $logo ) ) {
			$h .= '<img class="anpa-colab-logo" src="' . esc_url( $logo ) . '" alt="" width="56" height="56" loading="lazy" decoding="async">';
		}
		$h .= '<div class="anpa-colab-comercio-nome"><h3>';
		$h .= '' !== $web
			/* translators: %s: shop name */
			? '<a href="' . esc_url( $web, array( 'http', 'https' ) ) . '" rel="noopener noreferrer" target="_blank" aria-label="' . esc_attr( sprintf( __( '%s (web do establecemento, ábrese nunha lapela nova)', 'anpa-socios' ), $nome ) ) . '">' . esc_html( $nome ) . '</a>'
			: esc_html( $nome );
		$h .= '</h3>';
		if ( '' !== $cat_texto ) {
			$h .= '<span class="anpa-colab-categoria">' . esc_html( $cat_texto ) . '</span>';
		}

		return $h . '</div></div>';
	}

	/** 1.121.0: the icon of the contact button (a card with a person), decorative. */
	const ICONA_CONTACTO = '<svg class="anpa-colab-icona" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M3 5h18v14H3zM8.5 12.5a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM5.5 16c.6-1.6 1.7-2.4 3-2.4s2.4.8 3 2.4M14 9.5h4M14 13h4"/></svg>';

	/** 1.121.0: the Instagram glyph, decorative (the link says «Instagram»). */
	const ICONA_INSTAGRAM = '<svg class="anpa-colab-icona" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.5" cy="6.5" r="1.2" fill="currentColor"/></svg>';

	/**
	 * 1.121.0: the shop's contact button in the public list: an icon button
	 * (details/summary, so it works with the keyboard and without JavaScript)
	 * that shows the phone, the address and the email only when the shop
	 * allows each one, and its web and Instagram. '' when there is nothing
	 * to show (then there is no button).
	 *
	 * @param  array<string,mixed> $c Shop (ANPA_Socios_Colab_Service::publicas()).
	 * @return string Escaped HTML.
	 */
	public static function contacto_comercio( array $c ): string {
		$nome  = (string) ( $c['nome'] ?? '' );
		$pub   = ANPA_Socios_Colab::contacto_publico( $c );
		$tel   = $pub['telefono'];
		$ende  = $pub['enderezo'];
		$email = $pub['email'];
		$web   = $pub['url_web'];
		$insta = $pub['instagram'];
		$fora  = ' rel="noopener noreferrer" target="_blank"';
		$items = array();
		$tel_h = ANPA_Socios_Colab::tel_href( $tel );
		if ( '' !== $tel ) {
			// The href has only digits and a leading «+» (tel_href()).
			$items[] = '<li class="anpa-colab-contacto-telefono"><span class="anpa-colab-contacto-etiqueta">' . esc_html( __( 'Teléfono', 'anpa-socios' ) ) . '</span> '
				. ( '' !== $tel_h ? '<a href="' . esc_attr( $tel_h ) . '">' . esc_html( $tel ) . '</a>' : esc_html( $tel ) ) . '</li>';
		}
		if ( '' !== $ende ) {
			$items[] = '<li class="anpa-colab-contacto-enderezo"><span class="anpa-colab-contacto-etiqueta">' . esc_html( __( 'Enderezo', 'anpa-socios' ) ) . '</span> ' . esc_html( $ende ) . '</li>';
		}
		if ( '' !== $email ) {
			$items[] = '<li class="anpa-colab-contacto-email"><span class="anpa-colab-contacto-etiqueta">' . esc_html( __( 'Correo', 'anpa-socios' ) ) . '</span> <a href="' . esc_attr( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a></li>';
		}
		if ( '' !== $web ) {
			$items[] = '<li class="anpa-colab-contacto-web"><span class="anpa-colab-contacto-etiqueta">' . esc_html( __( 'Web', 'anpa-socios' ) ) . '</span> <a href="' . esc_url( $web, array( 'http', 'https' ) ) . '"' . $fora . '>' . esc_html( (string) preg_replace( '#^https?://(www\.)?|/$#i', '', $web ) ) . '</a></li>';
		}
		if ( '' !== $insta ) {
			$usuario = '@' . trim( (string) substr( $insta, strlen( 'https://www.instagram.com/' ) ), '/' );
			/* translators: %s: Instagram user, e.g. @atuatenda */
			$items[] = '<li class="anpa-colab-contacto-instagram"><a href="' . esc_url( $insta, array( 'https' ) ) . '"' . $fora . ' aria-label="' . esc_attr( sprintf( __( 'Instagram: %s (ábrese nunha lapela nova)', 'anpa-socios' ), $usuario ) ) . '">' . self::ICONA_INSTAGRAM . '<span>' . esc_html( $usuario ) . '</span></a></li>';
		}
		if ( array() === $items ) {
			return '';
		}

		/* translators: %s: shop name */
		return '<details class="anpa-colab-contacto"><summary class="anpa-colab-contacto-boton" aria-label="' . esc_attr( sprintf( __( 'Ver os datos de contacto de %s', 'anpa-socios' ), $nome ) ) . '" title="' . esc_attr( __( 'Datos de contacto', 'anpa-socios' ) ) . '">' . self::ICONA_CONTACTO . '</summary>'
			. '<ul class="anpa-colab-contacto-datos">' . implode( '', $items ) . '</ul></details>';
	}

	/**
	 * 1.109.0: the call to action for businesses under the public list, only
	 * while the junta takes applications and the «Quero colaborar» page exists.
	 *
	 * @return string
	 */
	private static function ligazon_adhesion(): string {
		if ( ! class_exists( 'ANPA_Socios_Colab_Captacion' ) || ! ANPA_Socios_Colab_Captacion::solicitudes_abertas() ) {
			return '';
		}
		$url = self::url_adhesion();
		if ( '' === $url ) {
			return '';
		}

		return '<p class="anpa-colab-nota anpa-colab-cta-adhesion"><span class="anpa-colab-cta-texto">' . esc_html__( 'Tes un negocio?', 'anpa-socios' ) . '</span> '
			. '<a class="anpa-colab-cta-boton" href="' . esc_url( $url ) . '">' . esc_html__( 'Quero colaborar', 'anpa-socios' ) . '</a></p>';
	}

	/**
	 * A discreet line under the public list for the shops themselves: the way
	 * into their panel (1.106.0). The panel is used by a few shops, so it has
	 * no entry in the site menu. Nothing when there is no panel page.
	 *
	 * @return string
	 */
	private static function ligazon_panel(): string {
		$url = self::url_acceso();
		if ( '' === $url ) {
			return '';
		}

		return '<p class="anpa-colab-nota anpa-colab-nota-comercio">' . esc_html__( 'Es un establecemento colaborador?', 'anpa-socios' )
			. ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Entra no teu panel', 'anpa-socios' ) . '</a></p>';
	}

	/**
	 * Shop categories (slug => label), or none while the helper is missing.
	 *
	 * @return array<string,string>
	 */
	private static function categorias(): array {
		if ( ! method_exists( 'ANPA_Socios_Colab', 'categorias' ) ) {
			return array();
		}
		$c = ANPA_Socios_Colab::categorias();

		return is_array( $c ) ? $c : array();
	}

	/**
	 * Whether an offer has no end date.
	 *
	 * @param  string $valida_ata End date ('' or 0000-00-00 = none).
	 * @return bool
	 */
	private static function permanente( string $valida_ata ): bool {
		if ( method_exists( 'ANPA_Socios_Colab', 'permanente' ) ) {
			return (bool) ANPA_Socios_Colab::permanente( $valida_ata );
		}

		return '' === $valida_ata || '0000-00-00' === $valida_ata || false === strtotime( $valida_ata );
	}

	/**
	 * Lower case and without accents, for the data-texto attribute.
	 *
	 * @param  string $texto Text.
	 * @return string
	 */
	private static function texto_busca( string $texto ): string {
		$texto = remove_accents( wp_strip_all_tags( $texto ) );
		$texto = function_exists( 'mb_strtolower' ) ? mb_strtolower( $texto, 'UTF-8' ) : strtolower( $texto );

		return trim( (string) preg_replace( '/\s+/u', ' ', $texto ) );
	}

	/**
	 * Uses per family in words. 1.106.0: the limit may be per day
	 * (ANPA_Socios_Colab::texto_usos() has the wording).
	 *
	 * @param  int    $usos    Uses per family (0 = unlimited).
	 * @param  string $periodo 'total' or 'dia'.
	 * @return string
	 */
	public static function texto_usos( int $usos, string $periodo = 'total' ): string {
		return ANPA_Socios_Colab::texto_usos( $usos, $periodo );
	}

	/**
	 * [anpa_colaboradores_acceso] — the shop's panel shell (built by colab-portal.js).
	 * Private: nothing while the module is off.
	 *
	 * @param  mixed $atts Unused.
	 * @return string
	 */
	public static function render_acceso( $atts = array() ): string {
		unset( $atts );
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return '';
		}
		ANPA_Socios_Non_Cachear::marcar();
		$base = 'anpa-socios/v1/colab/';

		return '<div id="anpa-colab-portal" class="anpa-colab-app"'
			. ' data-codigo-url="' . esc_attr( rest_url( $base . 'solicitar-codigo' ) ) . '"'
			. ' data-entrar-url="' . esc_attr( rest_url( $base . 'entrar' ) ) . '"'
			. ' data-enlace-url="' . esc_attr( rest_url( $base . 'enlace' ) ) . '"' // 1.129.0: magic link of the code email.
			. ' data-me-url="' . esc_attr( rest_url( $base . 'me' ) ) . '"'
			. ' data-sair-url="' . esc_attr( rest_url( $base . 'me/session' ) ) . '"'
			. ' data-logo-url="' . esc_attr( rest_url( $base . 'me/logo' ) ) . '"'
			. ' data-proposta-url="' . esc_attr( rest_url( $base . 'me/proposta' ) ) . '"'
			. ' data-qr-url="' . esc_attr( rest_url( $base . 'me/qr' ) ) . '"'
			. ' data-colaboracion-url="' . esc_attr( rest_url( $base . 'me/colaboracion' ) ) . '"'
			. ' data-baixa-url="' . esc_attr( rest_url( $base . 'me/baixa' ) ) . '"'
			// 1.109.0: the course-start email switch, and the landing of its emailed links (public).
			. ' data-correo-curso-url="' . esc_attr( rest_url( $base . 'me/correo-curso' ) ) . '"'
			// 1.121.0: the switches to show the phone, the address and the email to the families.
			. ' data-publicar-url="' . esc_attr( rest_url( $base . 'me/publicar' ) ) . '"'
			. ' data-volver-url="' . esc_attr( rest_url( $base . 'volver' ) ) . '"'
			. ' data-ofertas-url="' . esc_attr( rest_url( $base . 'ofertas' ) ) . '"'
			. ' data-caixa-paxina="' . esc_attr( self::url_caixa() ) . '"'
			. ' data-asociacion="' . esc_attr( ANPA_Socios_Config::association_name() ) . '"'
			. ' data-ts="' . esc_attr( (string) time() ) . '"'
			// 1.115.0: the generic window badge («O teu distintivo», drawn only for a signed-in shop).
			. self::atributo_distintivo()
			// 1.119.0: the «Axuda» tab of the panel (the welcome email links to #axuda).
			. ' data-axuda="' . esc_attr( (string) wp_json_encode( self::textos_axuda() ) ) . '"'
			. ' data-contacto="' . esc_attr( ANPA_Socios_Config::contact_email() ) . '">'
			. '<noscript>' . esc_html__( 'Esta páxina precisa JavaScript.', 'anpa-socios' ) . '</noscript></div>';
	}

	/**
	 * 1.115.0: the configuration of the window badge for the shop panel, as a
	 * ` data-distintivo="…"` attribute ('' without the badge engine or the
	 * public directory page, whose address the badge QR opens). It carries no
	 * data of any shop: the same badge for all of them.
	 *
	 * @return string Escaped attribute with its leading space, or ''.
	 */
	private static function atributo_distintivo(): string {
		if ( ! class_exists( 'ANPA_Socios_Colab_Materiais' ) ) {
			return '';
		}
		$config = ANPA_Socios_Colab_Materiais::config_actual( 'panel' );
		if ( '' === $config['url'] ) {
			return '';
		}

		return ' data-distintivo="' . ANPA_Socios_Colab_Materiais::atributo( $config ) . '"';
	}

	/**
	 * 1.119.0: the texts of the «Axuda» tab of the shop panel: how it works,
	 * step by step. `ir` is the tab each step leads to (colab-portal.js draws
	 * a button «Ir a …»); the ANPA contact goes after the steps.
	 *
	 * @return array{titulo:string,intro:string,pasos:array<int,array{titulo:string,texto:string,ir:string}>}
	 */
	public static function textos_axuda(): array {
		$p = static function ( string $titulo, string $texto, string $ir ): array {
			return array( 'titulo' => $titulo, 'texto' => $texto, 'ir' => $ir );
		};

		return array(
			'titulo' => __( 'Como funciona', 'anpa-socios' ),
			'intro'  => __( 'Os pasos para ofrecer as túas vantaxes ás familias socias da ANPA.', 'anpa-socios' ),
			'pasos'  => array(
				$p(
					__( 'Completa os teus datos e o logo', 'anpa-socios' ),
					__( 'En «Os meus datos», preme «Editar os meus datos»: o nome, a categoría, a web, unha descrición e o logo. Na web o logo vai ao lado do nome, e o nome leva á túa web se a tes. Tamén o teu Instagram. O teléfono, o enderezo e o correo só se ven na web se o marcas en «Que ven as familias» (gárdase ao momento). Os cambios revísaos a ANPA antes de verse na web.', 'anpa-socios' ),
					'datos'
				),
				$p(
					__( 'Crea a túa vantaxe', 'anpa-socios' ),
					__( 'En «As túas ofertas», preme «Nova oferta» e escolle o tipo (porcentaxe de desconto, desconto en euros, prezo especial, agasallo ou outra vantaxe), o valor e un título. En «Máis opcións» podes poñerlle datas (sen datas é permanente), un límite de usos por familia (un ao día ou un número en total; se non, sen límite) e unha imaxe.', 'anpa-socios' ),
					'vantaxes'
				),
				$p(
					__( 'A ANPA revísaa e avísate', 'anpa-socios' ),
					__( 'A xunta directiva revisa a vantaxe e avísate por correo. Cando está aprobada xa vale no teu establecemento, e na web anúnciase coas novidades seguintes.', 'anpa-socios' ),
					''
				),
				$p(
					__( 'Pon o distintivo á vista', 'anpa-socios' ),
					__( 'En «Materiais» tes o distintivo para o escaparate ou a porta, e a folla de mostrador co xeito de comprobar o carné: imprímea e déixaa xunto á caixa.', 'anpa-socios' ),
					'materiais'
				),
				$p(
					__( 'Comproba o carné no mostrador', 'anpa-socios' ),
					__( 'A familia ensina o carné de socio/a co seu QR. Escanéao coa cámara do teu móbil: se pon «Familia socia válida», aplica a vantaxe. Non verás nomes nin datos da familia.', 'anpa-socios' ),
					''
				),
				$p(
					__( 'Vantaxes con límite de usos', 'anpa-socios' ),
					__( 'Abre a páxina de caixa co QR privado do teu comercio (en «QR da caixa»; non o deixes á vista do público), escanea o carné e preme «Aplicar». Se te equivocas, podes desfacelo durante uns minutos. As vantaxes sen límite non hai que rexistralas.', 'anpa-socios' ),
					'qr'
				),
				$p(
					__( 'Cambiar ou retirar unha vantaxe, ou deixar a Rede', 'anpa-socios' ),
					__( 'En «As túas ofertas», «Editar» cambia unha vantaxe (os cambios revísaos a ANPA) e «Retirar» quítaa da web. Para deixar a Rede, ou poñer a data ata a que colaboras, vai a «Colaboración».', 'anpa-socios' ),
					'colaboracion'
				),
			),
		);
	}

	/**
	 * [anpa_colaboradores_caixa] and [anpa_colaboradores_verificar] — the till
	 * shell (built by colab-caixa.js). The codes arrive in the URL fragment and
	 * only travel in a header or a POST body.
	 *
	 * @param  mixed $atts Unused.
	 * @return string
	 */
	public static function render_caixa( $atts = array() ): string {
		unset( $atts );
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return '';
		}
		ANPA_Socios_Non_Cachear::marcar();
		$base = 'anpa-socios/v1/colab/caixa';

		return '<div id="anpa-colab-caixa" class="anpa-colab-app"'
			. ' data-caixa-url="' . esc_attr( rest_url( $base ) ) . '"'
			. ' data-familia-url="' . esc_attr( rest_url( $base . '/familia' ) ) . '"'
			. ' data-aplicar-url="' . esc_attr( rest_url( $base . '/aplicar' ) ) . '"'
			. ' data-desfacer-url="' . esc_attr( rest_url( $base . '/desfacer' ) ) . '"'
			// 1.120.0: the undo time (from the constant) and how to reach the ANPA after it.
			. ' data-desfacer-minutos="' . (int) ANPA_Socios_Colab::minutos_desfacer() . '"'
			. ' data-contacto-email="' . esc_attr( ANPA_Socios_Config::contact_email() ) . '"'
			. ' data-contacto-telefono="' . esc_attr( ANPA_Socios_Config::contact_phone_text() ) . '"'
			. ' data-verificar-url="' . esc_attr( rest_url( 'anpa-socios/v1/colab/verificar' ) ) . '"'
			. ' data-publicas-url="' . esc_attr( rest_url( 'anpa-socios/v1/colab/publicas' ) ) . '"'
			. ' data-acceso-paxina="' . esc_attr( self::url_acceso() ) . '"'
			. ' data-directorio-paxina="' . esc_attr( self::url_directorio() ) . '"'
			. ' data-asociacion="' . esc_attr( ANPA_Socios_Config::association_name() ) . '">'
			. '<noscript>' . esc_html__( 'Esta páxina precisa JavaScript.', 'anpa-socios' ) . '</noscript></div>';
	}

	/**
	 * [anpa_colaboradores_adhesion] — 1.109.0: the «Quero colaborar» shell
	 * (built by colab-adhesion.js). Never cached (the form carries a fresh
	 * signed stamp). While the junta does not take applications it prints
	 * a short notice and no form. 1.112.0: while the module is off, the
	 * short neutral message of the registry.
	 *
	 * @param  mixed $atts Unused.
	 * @return string
	 */
	public static function render_adhesion( $atts = array() ): string {
		unset( $atts );
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return ANPA_Socios_Modulos::aviso_publico();
		}
		ANPA_Socios_Non_Cachear::marcar();
		ANPA_Socios_Colab_DB::asegurar();
		$contacto = ANPA_Socios_Config::contact_email();
		if ( ! class_exists( 'ANPA_Socios_Colab_Captacion' ) || ! ANPA_Socios_Colab_Captacion::solicitudes_abertas() ) {
			$aviso = '<p class="anpa-colab-nota anpa-colab-adhesion-pechada">' . esc_html__( 'A adhesión de novos establecementos aínda non está aberta.', 'anpa-socios' );
			if ( '' !== $contacto ) {
				/* translators: %s: contact email */
				$aviso .= ' ' . esc_html( sprintf( __( 'Se queres colaborar, escribe a %s.', 'anpa-socios' ), $contacto ) );
			}

			return $aviso . '</p>';
		}
		$base = 'anpa-socios/v1/colab/adhesion';

		return '<div id="anpa-colab-adhesion" class="anpa-colab-app"'
			. ' data-adhesion-url="' . esc_attr( rest_url( $base ) ) . '"'
			. ' data-verificar-url="' . esc_attr( rest_url( $base . '/verificar' ) ) . '"'
			. ' data-asociacion="' . esc_attr( ANPA_Socios_Config::association_name() ) . '"'
			. ' data-contacto="' . esc_attr( $contacto ) . '">'
			. '<noscript>' . esc_html__( 'Esta páxina precisa JavaScript.', 'anpa-socios' ) . '</noscript></div>';
	}

	/**
	 * Styles and scripts, only on pages that carry one of the shortcodes.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		global $post;
		if ( ! is_singular() || ! ( $post instanceof WP_Post ) || ! ANPA_Socios_Colab_DB::activo() ) {
			return;
		}
		$contido  = (string) $post->post_content;
		$lista    = has_shortcode( $contido, self::SC_LISTA );
		$acceso   = has_shortcode( $contido, self::SC_ACCESO );
		$caixa    = has_shortcode( $contido, self::SC_CAIXA ) || has_shortcode( $contido, self::SC_VERIFICAR );
		$adhesion = has_shortcode( $contido, self::SC_ADHESION ); // 1.109.0: «Quero colaborar».
		if ( ! $lista && ! $acceso && ! $caixa && ! $adhesion ) {
			return;
		}
		if ( $adhesion ) {
			self::enqueue_script( 'anpa-colab-adhesion', 'assets/js/colab-adhesion.js', array( self::registrar_acordo() ) );
		}
		self::enqueue_style();
		if ( $lista ) {
			// Filtering of the (cached) public directory; the list works without it.
			self::enqueue_script( 'anpa-colab-directorio', 'assets/js/colab-directorio.js' );
		}
		if ( $acceso ) {
			$deps = array( self::registrar_qr(), ANPA_Socios_Assets::tabs_script() );
			// 1.115.0: the badge engine for «O teu distintivo».
			if ( class_exists( 'ANPA_Socios_Colab_Materiais' ) ) {
				$deps[] = ANPA_Socios_Colab_Materiais::rexistrar_script();
			}
			self::enqueue_script( 'anpa-colab-portal', 'assets/js/colab-portal.js', $deps );
		}
		if ( $caixa ) {
			$deps   = array( self::registrar_qr() );
			$lector = self::registrar_lector();
			if ( '' !== $lector ) {
				$deps[] = $lector;
			}
			self::enqueue_script( 'anpa-colab-caixa', 'assets/js/colab-caixa.js', $deps );
		}
	}

	/**
	 * The module stylesheet (also used by the card in the member area).
	 *
	 * @return void
	 */
	public static function enqueue_style(): void {
		$path = ANPA_SOCIOS_PLUGIN_DIR . 'assets/css/colab.css';
		wp_enqueue_style( 'anpa-colab', plugins_url( 'assets/css/colab.css', ANPA_SOCIOS_PLUGIN_FILE ), array( ANPA_Socios_Assets::base_style() ), file_exists( $path ) ? (int) filemtime( $path ) : ANPA_SOCIOS_VERSION );
	}

	/**
	 * Registers the vendored QR generator (MIT) for the member card and the shop QR.
	 *
	 * @return string Script handle.
	 */
	public static function registrar_qr(): string {
		$path = ANPA_SOCIOS_PLUGIN_DIR . 'assets/js/vendor/qrcode-generator.js';
		wp_register_script( 'anpa-qrcode', plugins_url( 'assets/js/vendor/qrcode-generator.js', ANPA_SOCIOS_PLUGIN_FILE ), array(), file_exists( $path ) ? (int) filemtime( $path ) : ANPA_SOCIOS_VERSION, true );

		return 'anpa-qrcode';
	}

	/**
	 * 1.117.0: registers the agreement renderer (the public form and the
	 * preview in Colaboradores → Axustes share it).
	 *
	 * @return string Script handle.
	 */
	public static function registrar_acordo(): string {
		$rel  = 'assets/js/colab-acordo.js';
		$path = ANPA_SOCIOS_PLUGIN_DIR . $rel;
		wp_register_script( 'anpa-colab-acordo', plugins_url( $rel, ANPA_SOCIOS_PLUGIN_FILE ), array(), file_exists( $path ) ? (int) filemtime( $path ) : ANPA_SOCIOS_VERSION, true );

		return 'anpa-colab-acordo';
	}

	/**
	 * Registers the vendored QR decoder for the till's in-page scanner (used
	 * where BarcodeDetector is missing), when the file is there.
	 *
	 * @return string Script handle, or '' when there is no decoder file.
	 */
	public static function registrar_lector(): string {
		$rel  = 'assets/js/vendor/qr-lector.js';
		$path = ANPA_SOCIOS_PLUGIN_DIR . $rel;
		if ( ! file_exists( $path ) ) {
			return '';
		}
		wp_register_script( 'anpa-qr-lector', plugins_url( $rel, ANPA_SOCIOS_PLUGIN_FILE ), array(), (int) filemtime( $path ), true );

		return 'anpa-qr-lector';
	}

	/**
	 * @param  string             $handle Script handle.
	 * @param  string             $rel    Path inside the plugin.
	 * @param  array<int,string>  $deps   Extra dependencies.
	 * @return void
	 */
	private static function enqueue_script( string $handle, string $rel, array $deps = array() ): void {
		$path = ANPA_SOCIOS_PLUGIN_DIR . $rel;
		wp_enqueue_script( $handle, plugins_url( $rel, ANPA_SOCIOS_PLUGIN_FILE ), array_merge( array( 'wp-i18n' ), $deps ), file_exists( $path ) ? (int) filemtime( $path ) : ANPA_SOCIOS_VERSION, true );
		wp_set_script_translations( $handle, 'anpa-socios', ANPA_SOCIOS_PLUGIN_DIR . 'languages' );
	}
}
