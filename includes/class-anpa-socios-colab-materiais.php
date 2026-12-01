<?php
/**
 * Collaborators network (1.115.0): «Materiais» — the generic window badge.
 *
 * Adds the «Materiais» tab to ANPA → Colaboradores (through the
 * `anpa_colab_admin_pestanas` filter, order 65, between «Usos e consultas»
 * and «Axustes»; only while the module is on) with:
 *
 * - the «Establecemento colaborador» badge, the same for every shop (no data
 *   of any shop or family): A5 portrait and a 12 × 12 cm square sticker,
 *   each with a preview and «Descargar PNG» (300 dpi), «Descargar SVG» and
 *   «Imprimir»; its QR opens the public directory page;
 * - the bare QR codes of the directory and of «Quero colaborar», as PNG and
 *   SVG, with their URLs, to compose posters outside the plugin.
 *
 * Everything is drawn in the browser by assets/js/colab-distintivo.js (the
 * same engine the shop panel uses for its «O teu distintivo» block); this
 * class only prints the shell, the URLs and the translated texts. Without
 * JavaScript the tab says so and still shows both URLs.
 *
 * @since  1.115.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The «Materiais» tab and the configuration of the badge engine.
 *
 * @since 1.115.0
 */
final class ANPA_Socios_Colab_Materiais {

	const CAP = 'manage_options';

	/** The tab key (`&vista=`). */
	const VISTA = 'materiais';

	/** Its place among the tabs (Usos e consultas 60, Axustes 70). */
	const ORDE = 65;

	/** Script handle of the badge engine. */
	const HANDLE = 'anpa-colab-distintivo';

	/**
	 * The two badge formats: size in millimetres and the 300 dpi PNG size.
	 * 148 mm × 300 / 25.4 = 1748 px, 210 mm → 2480 px, 120 mm → 1417 px.
	 */
	const FORMATOS = array(
		'a5'      => array( 'ancho_mm' => 148, 'alto_mm' => 210, 'ancho_px' => 1748, 'alto_px' => 2480 ),
		'cadrado' => array( 'ancho_mm' => 120, 'alto_mm' => 120, 'ancho_px' => 1417, 'alto_px' => 1417 ),
	);

	/** Smallest side of the PNG of a bare QR code. */
	const QR_PX_MIN = 1200;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'anpa_colab_admin_pestanas', array( __CLASS__, 'engadir_pestana' ), 10, 2 );
	}

	/**
	 * The «Materiais» tab (filter `anpa_colab_admin_pestanas`, which only
	 * runs while the module is on).
	 *
	 * @param  mixed $pestanas Tabs by key.
	 * @param  bool  $activo   Whether the module is on.
	 * @return mixed
	 */
	public static function engadir_pestana( $pestanas, $activo = true ) {
		if ( ! is_array( $pestanas ) || ! $activo ) {
			return $pestanas;
		}
		$pestanas[ self::VISTA ] = array(
			'etiqueta'  => __( 'Materiais', 'anpa-socios' ),
			'orde'      => self::ORDE,
			'render'    => array( __CLASS__, 'render_pestana' ),
			'pendentes' => 0,
		);

		return $pestanas;
	}

	// ── Configuration of the engine ───────────────────────────────────

	/**
	 * The host of a URL, lower case ('' when there is none). It is printed
	 * under the QR so the address can be typed by hand.
	 *
	 * @param  string $url URL.
	 * @return string
	 */
	public static function dominio( string $url ): string {
		$host = parse_url( trim( $url ), PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- plain host, no WP context needed.
		if ( ! is_string( $host ) ) {
			return '';
		}
		$host = strtolower( $host );

		return 1 === preg_match( '/^[a-z0-9.\-]+$/', $host ) ? $host : '';
	}

	/**
	 * The translated texts the engine draws or shows. The badge texts are
	 * fixed: the badge carries no data of any shop or family.
	 *
	 * @param  string $contexto 'admin' (Materiais) or 'panel' (the shop's panel).
	 * @return array<string,string>
	 */
	public static function textos( string $contexto = 'admin' ): array {
		$t = array(
			'titular'         => __( 'Establecemento colaborador', 'anpa-socios' ),
			'vantaxes'        => __( 'Vantaxes para as familias socias da ANPA', 'anpa-socios' ),
			'carne'           => __( 'Amosa o teu carné de socio/a', 'anpa-socios' ),
			'consulta'        => __( 'Consulta aquí as vantaxes', 'anpa-socios' ),
			'a5'              => __( 'A5 vertical (148 × 210 mm)', 'anpa-socios' ),
			'cadrado'         => __( 'Adhesivo cadrado (12 × 12 cm)', 'anpa-socios' ),
			'png'             => __( 'Descargar PNG', 'anpa-socios' ),
			'svg'             => __( 'Descargar SVG', 'anpa-socios' ),
			'imprimir'        => __( 'Imprimir', 'anpa-socios' ),
			/* translators: %s: format («A5 vertical (148 × 210 mm)») */
			'vista_previa'    => __( 'Vista previa do distintivo «Establecemento colaborador», %s', 'anpa-socios' ),
			/* translators: %s: address the QR code opens */
			'vista_qr'        => __( 'Código QR que leva a %s', 'anpa-socios' ),
			'preparando'      => __( 'Preparando o distintivo…', 'anpa-socios' ),
			'sen_logo'        => __( 'Non se puido cargar o logo da ANPA, así que o distintivo sae sen el. Revisa o «Logo do carné» en Colaboradores → Axustes.', 'anpa-socios' ),
			'erro_qr'         => __( 'Non se puido xerar o código QR neste navegador.', 'anpa-socios' ),
			'erro_png'        => __( 'Non se puido preparar a imaxe neste navegador. Proba a descargar o SVG.', 'anpa-socios' ),
			'erro_imprimir'   => __( 'Non se puido abrir a impresión. Descarga o PNG ou o SVG e imprímeo dende o ordenador.', 'anpa-socios' ),
			'titulo_impresion' => __( 'Distintivo «Establecemento colaborador»', 'anpa-socios' ),
		);
		if ( 'panel' === $contexto ) {
			$t['sen_logo']      = __( 'Non se puido cargar o logo da ANPA, así que o distintivo sae sen el.', 'anpa-socios' );
			$t['bloque_titulo'] = __( 'O teu distintivo', 'anpa-socios' );
			$t['bloque_axuda']  = __( 'Pon este distintivo á vista no teu establecemento (no escaparate, na porta ou xunto á caixa) para que as familias socias saiban que tes vantaxes para elas. O QR leva á páxina de establecementos colaboradores da ANPA. Podes imprimilo nunha folla A5 ou como adhesivo cadrado de 12 × 12 cm; ao imprimir, escolle ese tamaño de papel e o 100 % de escala.', 'anpa-socios' );
		}

		return $t;
	}

	/**
	 * The engine configuration (pure: every value is given).
	 *
	 * @param  string $asociacion  Association name (as on the member card).
	 * @param  string $logo        Logo URL ('' = none).
	 * @param  string $url         Address the badge QR opens (the public directory).
	 * @param  string $dominio     Website host printed under the QR.
	 * @param  string $contexto    'admin' or 'panel'.
	 * @return array<string,mixed>
	 */
	public static function config( string $asociacion, string $logo, string $url, string $dominio, string $contexto = 'admin' ): array {
		$panel = 'panel' === $contexto;

		return array(
			'asociacion' => trim( $asociacion ),
			'logo'       => 1 === preg_match( '#^https?://#i', $logo ) ? $logo : '',
			'url'        => 1 === preg_match( '#^https?://#i', $url ) ? $url : '',
			'dominio'    => $dominio,
			'formatos'   => self::FORMATOS,
			'qr_px'      => self::QR_PX_MIN,
			'boton'      => $panel ? 'anpa-colab-boton anpa-colab-boton--secundario' : 'button',
			'aviso'      => $panel ? 'anpa-colab-aviso' : 'notice notice-warning inline',
			'textos'     => self::textos( $contexto ),
		);
	}

	/**
	 * The configuration with the site's values.
	 *
	 * @param  string $contexto 'admin' or 'panel'.
	 * @return array<string,mixed>
	 */
	public static function config_actual( string $contexto = 'admin' ): array {
		return self::config(
			ANPA_Socios_Config::association_name(),
			ANPA_Socios_Colab_Service::logo_carne_url(),
			ANPA_Socios_Colab_Page::url_directorio(),
			self::dominio( home_url( '/' ) ),
			$contexto
		);
	}

	/**
	 * A configuration as an HTML attribute value: JSON with every character
	 * that matters in HTML written as \u00XX, then escaped as an attribute.
	 *
	 * @param  array<string,mixed> $config Configuration.
	 * @return string Escaped attribute value.
	 */
	public static function atributo( array $config ): string {
		return esc_attr( (string) wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Registers the badge engine (after the vendored QR generator).
	 *
	 * @return string Script handle.
	 */
	public static function rexistrar_script(): string {
		$rel  = 'assets/js/colab-distintivo.js';
		$path = ANPA_SOCIOS_PLUGIN_DIR . $rel;
		wp_register_script( self::HANDLE, plugins_url( $rel, ANPA_SOCIOS_PLUGIN_FILE ), array( ANPA_Socios_Colab_Page::registrar_qr() ), file_exists( $path ) ? (int) filemtime( $path ) : ANPA_SOCIOS_VERSION, true );

		return self::HANDLE;
	}

	// ── The tab ────────────────────────────────────────────────────────

	/**
	 * «Materiais». The page checked the capability before any tab; it is
	 * checked again here because this callback is public.
	 *
	 * @param  string $post Escaped admin-post URL (unused: nothing is saved here).
	 * @return void
	 */
	public static function render_pestana( string $post ): void {
		unset( $post );
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$url_dir = ANPA_Socios_Colab_Page::url_directorio();
		$url_adh = ANPA_Socios_Colab_Page::url_adhesion();
		$config  = self::config_actual( 'admin' );
		// In the footer: enqueued while the page body is printed.
		wp_enqueue_script( self::rexistrar_script() );

		$p = static function ( string $texto ): void {
			echo '<p>' . esc_html( $texto ) . '</p>';
		};

		echo '<h2>' . esc_html__( 'Distintivo «Establecemento colaborador»', 'anpa-socios' ) . '</h2>';
		echo '<div style="max-width:860px">';
		$p( __( 'O distintivo é un cartel igual para todos os establecementos da Rede. Imprímese e entrégase a cada establecemento cando entra na Rede, para que o poña á vista (no escaparate, na porta ou xunto á caixa): así as familias socias saben que alí teñen vantaxes.', 'anpa-socios' ) );
		$p( __( 'O seu QR leva á páxina pública de establecementos colaboradores, onde están todas as vantaxes en vigor. Non leva datos de ningún establecemento nin de ningunha familia: serve para todos e non caduca.', 'anpa-socios' ) );
		$p( __( 'Hai dous formatos: folla A5 vertical (148 × 210 mm) e adhesivo cadrado de 12 × 12 cm. Para facer varios, descarga o PNG (300 ppp) ou o SVG e lévao a unha imprenta, ou imprime as copias que precises con «Imprimir» (escolle ese tamaño de papel e o 100 % de escala). Cada establecemento pode descargalo tamén dende o seu panel.', 'anpa-socios' ) );
		echo '</div>';
		echo '<noscript><div class="notice notice-info inline" style="max-width:860px"><p>' . esc_html__( 'Para ver, descargar ou imprimir o distintivo e os códigos QR fai falta JavaScript. Os enderezos aos que levan os QR están máis abaixo.', 'anpa-socios' ) . '</p></div></noscript>';

		if ( '' === $config['url'] ) {
			/* translators: %s: shortcode */
			self::aviso_falta( ANPA_Socios_Colab_Page::SC_LISTA, __( 'O QR do distintivo leva á páxina pública de establecementos colaboradores, e aínda non hai ningunha páxina co shortcode %s. Créaa e volve aquí.', 'anpa-socios' ) );
		} else {
			echo '<div class="anpa-colab-distintivo" data-anpa-distintivo="distintivo" data-config="' . self::atributo( $config ) . '" style="margin:16px 0"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- atributo() escapes.
		}

		echo '<h2>' . esc_html__( 'Só os códigos QR', 'anpa-socios' ) . '</h2>';
		$p( __( 'Para compoñer carteis, follas ou publicacións propias fóra do plugin: o QR solto, en PNG (para imprimir ou para redes) e en SVG (vectorial, para a imprenta).', 'anpa-socios' ) );
		$qrs = array(
			'directorio' => array(
				__( 'Establecementos colaboradores (vantaxes para as familias)', 'anpa-socios' ),
				$url_dir,
				ANPA_Socios_Colab_Page::SC_LISTA,
				'qr-establecementos-colaboradores',
				/* translators: %s: shortcode */
				__( 'Aínda non hai ningunha páxina co shortcode %s (a lista pública de establecementos colaboradores).', 'anpa-socios' ),
			),
			'adhesion'   => array(
				__( '«Quero colaborar» (para captar establecementos novos)', 'anpa-socios' ),
				$url_adh,
				ANPA_Socios_Colab_Page::SC_ADHESION,
				'qr-quero-colaborar',
				/* translators: %s: shortcode */
				__( 'Aínda non hai ningunha páxina co shortcode %s (o formulario «Quero colaborar»).', 'anpa-socios' ),
			),
		);
		foreach ( $qrs as $clave => $q ) {
			echo '<h3>' . esc_html( $q[0] ) . '</h3>';
			$url = 1 === preg_match( '#^https?://#i', (string) $q[1] ) ? (string) $q[1] : '';
			if ( '' === $url ) {
				self::aviso_falta( $q[2], $q[4] );
				continue;
			}
			$id = 'anpa-colab-qr-url-' . $clave;
			echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Enderezo ao que leva o QR', 'anpa-socios' ) . '</label><br>'
				. '<input type="text" id="' . esc_attr( $id ) . '" class="large-text code" readonly value="' . esc_attr( $url ) . '" style="max-width:640px"></p>';
			echo '<div data-anpa-distintivo="qr" data-qr-url="' . esc_attr( $url ) . '" data-qr-ficheiro="' . esc_attr( $q[3] ) . '" data-config="' . self::atributo( $config ) . '" style="margin:8px 0 20px"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- atributo() escapes.
		}
	}

	/**
	 * A notice in place of the buttons when a page the QR needs is missing,
	 * with the way to create it and to the module's list of pages.
	 *
	 * @param  string $shortcode Shortcode of the missing page (without brackets).
	 * @param  string $texto     Sentence with one %s for the shortcode.
	 * @return void
	 */
	private static function aviso_falta( string $shortcode, string $texto ): void {
		echo '<div class="notice notice-warning inline" style="max-width:860px"><p>'
			. esc_html( sprintf( $texto, '[' . $shortcode . ']' ) ) . ' '
			. '<a href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '">' . esc_html__( 'Crear unha páxina', 'anpa-socios' ) . '</a> · '
			. '<a href="' . esc_url( ANPA_Socios_Colab_Admin::url( 'axustes' ) ) . '">' . esc_html__( 'Ver as páxinas do módulo en Axustes', 'anpa-socios' ) . '</a>'
			. '</p></div>';
	}
}
