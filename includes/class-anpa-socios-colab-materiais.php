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
 * 1.118.0: three more printable pieces in the same tab, drawn by the same
 * engine over the illustrations of assets/img/colab/materiais/: the poster
 * to recruit shops (A4 and A3, QR to «Quero colaborar»), the counter sheet
 * «Como comprobar o carné» (A6, also offered in the shop panel) and the
 * image for social networks (1080 × 1350 px). Every text of every piece,
 * the badge included, is editable in Colaboradores → Axustes («Textos dos
 * materiais»): one catalogue (catalogo()) defines them and a single option
 * (OPT_TEXTOS, autoload off) keeps only the changed ones. The association
 * name, the contact email, the website and the logo are never part of those
 * texts: they come from the plugin settings and each piece has its own
 * place for them.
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
	 * 1.118.0: the sizes of the other pieces. The A4 poster and the A6 sheet
	 * at 300 dpi (210 mm → 2480 px, 297 mm → 3508 px, 105 mm → 1240 px,
	 * 148 mm → 1748 px). The A3 poster at 250 dpi (2923 × 4134 px, about
	 * 12 Mpx): at 300 dpi it would be 17.4 Mpx, more than the canvas some
	 * browsers allow (Safari on iPhone and iPad stops at 16.7 Mpx). The image
	 * for social networks is 1080 × 1350 px (4:5).
	 */
	const FORMATOS_PEZAS = array(
		'cartel_a4' => array( 'ancho_mm' => 210, 'alto_mm' => 297, 'ancho_px' => 2480, 'alto_px' => 3508, 'ppp' => 300 ),
		'cartel_a3' => array( 'ancho_mm' => 297, 'alto_mm' => 420, 'ancho_px' => 2923, 'alto_px' => 4134, 'ppp' => 250 ),
		'mostrador' => array( 'ancho_mm' => 105, 'alto_mm' => 148, 'ancho_px' => 1240, 'alto_px' => 1748, 'ppp' => 300 ),
		'redes'     => array( 'ancho_px' => 1080, 'alto_px' => 1350 ),
	);

	/** 1.118.0: the illustrations (assets/img/colab/materiais/), by key. */
	const IMAXES = array(
		'cartel'         => 'cartel.png',
		'redes'          => 'redes.png',
		'icona_carne'    => 'icona-carne.png',
		'icona_escanear' => 'icona-escanear.png',
		'icona_desconto' => 'icona-desconto.png',
	);

	/** 1.118.0: the edited texts of the materials (only the changed ones; autoload off). */
	const OPT_TEXTOS = 'anpa_colab_materiais_textos';

	/** 1.118.0: admin-post action (also the nonce action) that saves them. */
	const ACCION_TEXTOS = 'anpa_colab_textos_materiais';

	/** 1.118.0: id of their block in Axustes. */
	const ANCORA_TEXTOS = 'colab-materiais-textos';

	/** 1.118.0: notice key after saving them. */
	const AVISO_TEXTOS = 'materiais_textos';

	/** 1.124.0: the chosen palette and the replaced illustrations (autoload off). */
	const OPT_ASPECTO = 'anpa_colab_materiais_aspecto';

	/** 1.124.0: admin-post action (also the nonce action) that saves them. */
	const ACCION_ASPECTO = 'anpa_colab_aspecto_materiais';

	/** 1.124.0: id of their block in Axustes. */
	const ANCORA_ASPECTO = 'colab-materiais-aspecto';

	/** 1.124.0: notice key after saving them (with a suffix when the image is refused). */
	const AVISO_ASPECTO = 'materiais_aspecto';

	/** 1.124.0: the largest image the browser may load for a material (the engine's limit). */
	const IMAXE_MAX = 3 * 1024 * 1024;

	/** 1.124.0: the illustrations the junta may replace (keys of IMAXES). */
	const IMAXES_PROPIAS = array( 'cartel', 'redes' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'anpa_colab_admin_pestanas', array( __CLASS__, 'engadir_pestana' ), 10, 2 );
		// 1.118.0: the «Textos dos materiais» block of Axustes.
		add_action( 'admin_post_' . self::ACCION_TEXTOS, array( __CLASS__, 'handle_textos' ) );
		add_filter( 'anpa_colab_admin_avisos', array( __CLASS__, 'avisos' ) );
		// 1.124.0: the «Cores e imaxe dos materiais» block of Axustes.
		add_action( 'admin_post_' . self::ACCION_ASPECTO, array( __CLASS__, 'handle_aspecto' ) );
		add_filter( 'anpa_colab_admin_avisos', array( __CLASS__, 'avisos_aspecto' ) );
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

	// ── The editable texts (1.118.0) ──────────────────────────────────

	/**
	 * The groups of the «Textos dos materiais» block, in order.
	 *
	 * @return array<string,string> Group key => title.
	 */
	public static function pezas(): array {
		return array(
			'distintivo' => __( 'Distintivo «Establecemento colaborador»', 'anpa-socios' ),
			'captacion'  => __( 'Cartel de captación e imaxe para redes', 'anpa-socios' ),
			'mostrador'  => __( 'Folla de mostrador «Como comprobar o carné»', 'anpa-socios' ),
		);
	}

	/**
	 * Every editable text of the materials: its group, its label in Axustes,
	 * the text of the plugin (translatable; the same string as elsewhere in
	 * the plugin when it already exists), the longest text that fits its place
	 * and the most lines it is drawn on. The association name, the contact
	 * email, the website and the logo are not here: they come from the
	 * settings and each piece draws them in a place of its own.
	 *
	 * @return array<string,array{peza:string,etiqueta:string,defecto:string,max:int,linhas:int}>
	 */
	public static function catalogo(): array {
		$t = static function ( string $peza, string $etiqueta, string $defecto, int $max, int $linhas ): array {
			return array( 'peza' => $peza, 'etiqueta' => $etiqueta, 'defecto' => $defecto, 'max' => $max, 'linhas' => $linhas );
		};

		return array(
			// The window badge (A5 and 12 × 12 cm).
			'distintivo_titular'      => $t( 'distintivo', __( 'Titular', 'anpa-socios' ), __( 'Establecemento colaborador', 'anpa-socios' ), 40, 2 ),
			'distintivo_vantaxes'     => $t( 'distintivo', __( 'Liña baixo o titular', 'anpa-socios' ), __( 'Vantaxes para as familias socias da ANPA', 'anpa-socios' ), 60, 2 ),
			'distintivo_carne'        => $t( 'distintivo', __( 'Recordatorio do carné', 'anpa-socios' ), __( 'Amosa o teu carné de socio/a', 'anpa-socios' ), 40, 2 ),
			'distintivo_consulta'     => $t( 'distintivo', __( 'Chamada baixo o QR', 'anpa-socios' ), __( 'Consulta aquí as vantaxes', 'anpa-socios' ), 36, 1 ),
			// The recruiting poster and the image for social networks.
			'captacion_rede'          => $t( 'captacion', __( 'Liña baixo o nome da ANPA (tamén na folla de mostrador)', 'anpa-socios' ), __( 'Rede de colaboradores', 'anpa-socios' ), 40, 1 ),
			'captacion_titular'       => $t( 'captacion', __( 'Titular (cartel e redes)', 'anpa-socios' ), __( 'Tes un negocio na contorna?', 'anpa-socios' ), 50, 2 ),
			'cartel_subtitulo'        => $t( 'captacion', __( 'Subtítulo do cartel', 'anpa-socios' ), __( 'Faite establecemento colaborador da ANPA e chega ás familias do cole', 'anpa-socios' ), 110, 3 ),
			'cartel_etiqueta_1'       => $t( 'captacion', __( 'Etiqueta 1 do cartel', 'anpa-socios' ), __( 'Adhesión gratuíta', 'anpa-socios' ), 28, 1 ),
			'cartel_etiqueta_2'       => $t( 'captacion', __( 'Etiqueta 2 do cartel', 'anpa-socios' ), __( 'Ti decides a vantaxe', 'anpa-socios' ), 28, 1 ),
			'cartel_etiqueta_3'       => $t( 'captacion', __( 'Etiqueta 3 do cartel', 'anpa-socios' ), __( 'Saes na web da ANPA', 'anpa-socios' ), 28, 1 ),
			'cartel_chamada'          => $t( 'captacion', __( 'Chamada da franxa verde do cartel', 'anpa-socios' ), __( 'Quero colaborar', 'anpa-socios' ), 30, 1 ),
			'cartel_escanea'          => $t( 'captacion', __( 'Liña baixo a chamada (antes da web e o correo)', 'anpa-socios' ), __( 'Escanea o código ou escríbenos', 'anpa-socios' ), 60, 1 ),
			'cartel_condicions'       => $t( 'captacion', __( 'Nota ao pé do cartel', 'anpa-socios' ), __( 'Sen cotas, comisións, doazóns nin achegas. Podes darte de baixa cando queiras.', 'anpa-socios' ), 150, 2 ),
			'redes_subtitulo'         => $t( 'captacion', __( 'Subtítulo da imaxe para redes', 'anpa-socios' ), __( 'Faite establecemento colaborador da ANPA: é gratis', 'anpa-socios' ), 90, 3 ),
			// The counter sheet (A6).
			'mostrador_titulo'        => $t( 'mostrador', __( 'Título', 'anpa-socios' ), __( 'Como comprobar o carné', 'anpa-socios' ), 40, 2 ),
			'mostrador_paso_1_titulo' => $t( 'mostrador', __( 'Paso 1: título', 'anpa-socios' ), __( 'Pide o carné de socio/a', 'anpa-socios' ), 40, 2 ),
			'mostrador_paso_1_texto'  => $t( 'mostrador', __( 'Paso 1: texto', 'anpa-socios' ), __( 'A familia ensínao no móbil ou impreso.', 'anpa-socios' ), 100, 3 ),
			'mostrador_paso_2_titulo' => $t( 'mostrador', __( 'Paso 2: título', 'anpa-socios' ), __( 'Escanea o código QR', 'anpa-socios' ), 40, 2 ),
			'mostrador_paso_2_texto'  => $t( 'mostrador', __( 'Paso 2: texto', 'anpa-socios' ), __( 'Coa cámara do teu móbil. Non hai que instalar nada.', 'anpa-socios' ), 100, 3 ),
			'mostrador_paso_3_titulo' => $t( 'mostrador', __( 'Paso 3: título', 'anpa-socios' ), __( 'Aplica a vantaxe', 'anpa-socios' ), 40, 2 ),
			/* translators: %s: «Familia socia válida», what the till shows for a valid card */
			'mostrador_paso_3_texto'  => $t( 'mostrador', __( 'Paso 3: texto', 'anpa-socios' ), sprintf( __( 'Só se na pantalla sae «%s».', 'anpa-socios' ), __( 'Familia socia válida', 'anpa-socios' ) ), 100, 3 ),
			'mostrador_nota_1'        => $t( 'mostrador', __( 'Nota 1', 'anpa-socios' ), __( 'Non verás nomes nin datos da familia: é así a propósito.', 'anpa-socios' ), 160, 3 ),
			'mostrador_nota_2'        => $t( 'mostrador', __( 'Nota 2', 'anpa-socios' ), __( 'Se o carné non é válido, non apliques a vantaxe. A familia pode abrir o seu carné actual na área de socios.', 'anpa-socios' ), 160, 3 ),
			/* translators: %s: «Aplicar», the button of the till */
			'mostrador_nota_3'        => $t( 'mostrador', __( 'Nota 3', 'anpa-socios' ), sprintf( __( 'Se a túa vantaxe ten límite de usos, abre antes a caixa co teu QR privado e preme «%s».', 'anpa-socios' ), __( 'Aplicar', 'anpa-socios' ) ), 160, 3 ),
			'mostrador_nota_4'        => $t( 'mostrador', __( 'Nota 4', 'anpa-socios' ), __( 'Para cambiar a vantaxe ou os teus datos, entra no teu panel co teu correo.', 'anpa-socios' ), 160, 3 ),
			'mostrador_dubidas'       => $t( 'mostrador', __( 'Texto antes do correo de contacto, ao pé', 'anpa-socios' ), __( 'Dúbidas:', 'anpa-socios' ), 30, 1 ),
		);
	}

	/**
	 * A text as it is kept: plain (no tags, no control characters, one
	 * space between words) and at most `$max` characters.
	 *
	 * @param  mixed $raw Raw value.
	 * @param  int   $max Longest text.
	 * @return string
	 */
	public static function limpar_texto( $raw, int $max ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$t = sanitize_text_field( (string) $raw );
		$t = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $t );
		$t = trim( (string) preg_replace( '/\s+/u', ' ', $t ) );

		return trim( mb_substr( $t, 0, max( 1, $max ) ) );
	}

	/**
	 * The texts the junta changed, cleaned again on reading (an unknown key,
	 * an empty value or one equal to the plugin's text is left out).
	 *
	 * @return array<string,string>
	 */
	public static function textos_gardados(): array {
		return self::limpar_envio( get_option( self::OPT_TEXTOS, array() ) );
	}

	/**
	 * What is kept from a set of texts (the posted form, the stored option):
	 * only the keys of the catalogue whose cleaned text is not empty and
	 * differs from the plugin's own.
	 *
	 * @param  mixed $in Key => raw text.
	 * @return array<string,string>
	 */
	public static function limpar_envio( $in ): array {
		$out = array();
		if ( ! is_array( $in ) ) {
			return $out;
		}
		foreach ( self::catalogo() as $k => $d ) {
			if ( ! array_key_exists( $k, $in ) ) {
				continue;
			}
			$t = self::limpar_texto( $in[ $k ], $d['max'] );
			if ( '' !== $t && $t !== $d['defecto'] ) {
				$out[ $k ] = $t;
			}
		}

		return $out;
	}

	/**
	 * Every text of the materials as it is drawn: the junta's one or else the
	 * plugin's.
	 *
	 * @param  array<string,string>|null $gardados Changed texts (null = the stored ones).
	 * @return array<string,string>
	 */
	public static function valores( ?array $gardados = null ): array {
		$gardados = null === $gardados ? self::textos_gardados() : self::limpar_envio( $gardados );
		$out      = array();
		foreach ( self::catalogo() as $k => $d ) {
			$out[ $k ] = $gardados[ $k ] ?? $d['defecto'];
		}

		return $out;
	}

	/**
	 * Saves the texts (capability + nonce; PRG back to the block).
	 *
	 * @return void
	 */
	public static function handle_textos(): void {
		self::gardia( self::ACCION_TEXTOS );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce checked in gardia(); every value is cleaned by limpar_envio().
		$in = isset( $_POST['textos'] ) && is_array( $_POST['textos'] ) ? wp_unslash( $_POST['textos'] ) : array();
		update_option( self::OPT_TEXTOS, self::limpar_envio( (array) $in ), false );
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'colaboradores', 'materiais', 'colab_materiais_textos' );
		wp_safe_redirect( add_query_arg( 'colab_msg', self::AVISO_TEXTOS, ANPA_Socios_Colab_Admin::url( 'axustes' ) ) . '#' . self::ANCORA_TEXTOS );
		exit;
	}

	/**
	 * Its notice in the page (filter `anpa_colab_admin_avisos`).
	 *
	 * @param  mixed $avisos Extra notices.
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function avisos( $avisos ): array {
		$avisos                       = is_array( $avisos ) ? $avisos : array();
		$avisos[ self::AVISO_TEXTOS ] = array( 'success', __( 'Textos dos materiais gardados.', 'anpa-socios' ) );

		return $avisos;
	}

	/**
	 * Capability + nonce, and nothing while the module is off.
	 *
	 * @param  string $accion Nonce action.
	 * @return void
	 */
	private static function gardia( string $accion ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Non tes permiso para facer isto.', 'anpa-socios' ) );
		}
		check_admin_referer( $accion );
		ANPA_Socios_Colab_Admin::rexeitar_se_apagado( $accion );
	}

	/** @return string Email of the signed-in admin (audit actor). */
	private static function actor(): string {
		$u = wp_get_current_user();
		return ( $u instanceof WP_User ) ? strtolower( (string) $u->user_email ) : '';
	}

	/**
	 * «Textos dos materiais» in Colaboradores → Axustes (called there while
	 * the module is on): one field per text, grouped by piece, the plugin's
	 * text shown under each one; an empty field means the plugin's text.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	public static function render_textos( string $post ): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$gardados = self::textos_gardados();
		$catalogo = self::catalogo();

		ANPA_Socios_Colab_Admin::card_open( __( 'Textos dos materiais', 'anpa-socios' ), self::ANCORA_TEXTOS );
		echo '<div class="anpa-colab-bloque">';
		echo '<p>' . esc_html__( 'Os textos do distintivo, do cartel de captación, da imaxe para redes e da folla de mostrador (pestana Materiais). Debaixo de cada campo está o texto de fábrica: se deixas o campo baleiro, úsase ese. Só texto, sen formato; se un texto non cabe no seu oco, sae máis pequeno e, se aínda así non cabe, recórtase con «…».', 'anpa-socios' ) . '</p>';
		echo '<p>' . esc_html__( 'O nome da ANPA e o correo de contacto saen dos Axustes xerais, a web do enderezo do sitio e o logo do «Logo do carné» (máis arriba): non se escriben aquí, porque cada material ten o seu sitio para eles.', 'anpa-socios' )
			. ' <a href="' . esc_url( ANPA_Socios_Colab_Admin::url( self::VISTA ) ) . '">' . esc_html__( 'Ver os materiais', 'anpa-socios' ) . '</a></p>';
		echo '</div>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="' . esc_attr( self::ACCION_TEXTOS ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( self::ACCION_TEXTOS );
		foreach ( self::pezas() as $peza => $titulo ) {
			echo '<h3>' . esc_html( $titulo ) . '</h3><table class="form-table" role="presentation"><tbody>';
			foreach ( $catalogo as $k => $d ) {
				if ( $peza !== $d['peza'] ) {
					continue;
				}
				$id    = 'colab-material-' . str_replace( '_', '-', $k );
				$valor = $gardados[ $k ] ?? '';
				$comun = ' id="' . esc_attr( $id ) . '" name="textos[' . esc_attr( $k ) . ']" maxlength="' . (int) $d['max'] . '" placeholder="' . esc_attr( $d['defecto'] ) . '" aria-describedby="' . esc_attr( $id . '-axuda' ) . '"';
				echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $d['etiqueta'] ) . '</label></th><td>';
				if ( $d['max'] > 60 ) {
					echo '<textarea' . $comun . ' rows="2" class="large-text">' . esc_textarea( $valor ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above.
				} else {
					echo '<input type="text"' . $comun . ' class="regular-text" value="' . esc_attr( $valor ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above.
				}
				/* translators: 1: the plugin's text, 2: most characters */
				echo '<p class="description" id="' . esc_attr( $id . '-axuda' ) . '">' . esc_html( sprintf( __( 'De fábrica: «%1$s». Ata %2$d caracteres.', 'anpa-socios' ), $d['defecto'], (int) $d['max'] ) ) . '</p></td></tr>';
			}
			echo '</tbody></table>';
		}
		submit_button( __( 'Gardar os textos', 'anpa-socios' ), 'primary', 'submit', false );
		echo '</form>';
		ANPA_Socios_Colab_Admin::card_close();
	}


	// ── Colours and background image (1.124.0) ────────────────────────

	/**
	 * The palettes on offer, by key. The roles are the colours the engine
	 * draws: principal (headers, titles), escuro (dark text), acento (lines
	 * and icons), fondo (page), suave (pills and foot) and texto. White stays
	 * #ffffff. Every palette meets WCAG AA (4.5:1): principal on white,
	 * escuro, acento and texto on fondo, and escuro on suave. «tema» comes
	 * from the active theme and is offered only when it has a usable colour.
	 *
	 * @return array<string,array{etiqueta:string,cores:array<string,string>}>
	 */
	public static function paletas(): array {
		$p = array(
			'actual'   => array(
				'etiqueta' => __( 'Verde e terracota (a actual)', 'anpa-socios' ),
				'cores'    => array( 'principal' => '#1d4f42', 'escuro' => '#153d34', 'acento' => '#a0492f', 'fondo' => '#f8f0e4', 'suave' => '#bfe3f7', 'texto' => '#1f1f1f' ),
			),
			'marino'   => array(
				'etiqueta' => __( 'Azul mariño e mostaza', 'anpa-socios' ),
				'cores'    => array( 'principal' => '#1f3a5f', 'escuro' => '#14273f', 'acento' => '#a05414', 'fondo' => '#f7f3e8', 'suave' => '#cfe0f2', 'texto' => '#1f1f1f' ),
			),
			'tomate'   => array(
				'etiqueta' => __( 'Vermello e crema', 'anpa-socios' ),
				'cores'    => array( 'principal' => '#9b2226', 'escuro' => '#6a1518', 'acento' => '#905700', 'fondo' => '#fff4e3', 'suave' => '#f8d9c4', 'texto' => '#1f1f1f' ),
			),
			'petroleo' => array(
				'etiqueta' => __( 'Petróleo e coral', 'anpa-socios' ),
				'cores'    => array( 'principal' => '#0b4f5c', 'escuro' => '#073841', 'acento' => '#b7472a', 'fondo' => '#f3f7f6', 'suave' => '#c9e7e3', 'texto' => '#1f1f1f' ),
			),
			'carbon'   => array(
				'etiqueta' => __( 'Negro e amarelo (alto contraste)', 'anpa-socios' ),
				'cores'    => array( 'principal' => '#222222', 'escuro' => '#111111', 'acento' => '#8a5a00', 'fondo' => '#fffbea', 'suave' => '#ffe7a3', 'texto' => '#111111' ),
			),
		);
		$tema = self::cores_do_tema();
		if ( null !== $tema ) {
			$p['tema'] = array( 'etiqueta' => __( 'Cores do tema', 'anpa-socios' ), 'cores' => $tema );
		}

		return $p;
	}

	/**
	 * #rgb or #rrggbb as lower case #rrggbb (null for anything else).
	 *
	 * @param  mixed $c Colour.
	 * @return string|null
	 */
	private static function hex( $c ): ?string {
		if ( ! is_string( $c ) || 1 !== preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $c, $m ) ) {
			return null;
		}
		$h = strtolower( $m[1] );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}

		return '#' . $h;
	}

	/**
	 * @param  string $h #rrggbb.
	 * @return array<int,int> Red, green, blue (0–255).
	 */
	private static function rgb( string $h ): array {
		return array( (int) hexdec( substr( $h, 1, 2 ) ), (int) hexdec( substr( $h, 3, 2 ) ), (int) hexdec( substr( $h, 5, 2 ) ) );
	}

	/** WCAG relative luminance of #rrggbb. */
	private static function luminancia( string $h ): float {
		$l = array();
		foreach ( self::rgb( $h ) as $v ) {
			$v   = $v / 255;
			$l[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
	}

	/** WCAG contrast ratio of two #rrggbb colours. */
	public static function contraste( string $a, string $b ): float {
		$x = self::luminancia( $a );
		$y = self::luminancia( $b );

		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/**
	 * A colour mixed with another (share 0–1 of `$con`).
	 *
	 * @param  string $h   #rrggbb.
	 * @param  string $con #rrggbb.
	 * @param  float  $x   Share of `$con`.
	 * @return string
	 */
	private static function mesturar( string $h, string $con, float $x ): string {
		$a = self::rgb( $h );
		$b = self::rgb( $con );
		$m = static function ( int $i ) use ( $a, $b, $x ): int {
			return max( 0, min( 255, (int) round( $a[ $i ] + ( $b[ $i ] - $a[ $i ] ) * $x ) ) );
		};

		return sprintf( '#%02x%02x%02x', $m( 0 ), $m( 1 ), $m( 2 ) );
	}

	/**
	 * Darkens a colour, step by step, until it has 4.5:1 against every
	 * background (black always does).
	 *
	 * @param  string            $h      #rrggbb.
	 * @param  array<int,string> $fondos Backgrounds.
	 * @return string
	 */
	private static function escurecer( string $h, array $fondos ): string {
		for ( $i = 0; $i < 100; $i++ ) {
			$ok = true;
			foreach ( $fondos as $f ) {
				if ( self::contraste( $h, $f ) < 4.5 ) {
					$ok = false;
				}
			}
			if ( $ok ) {
				break;
			}
			$h = self::mesturar( $h, '#000000', 0.06 );
		}

		return $h;
	}

	/**
	 * Hue (degrees) and saturation (0–1) of #rrggbb.
	 *
	 * @param  string $h #rrggbb.
	 * @return array{0:float,1:float}
	 */
	private static function tom_e_saturacion( string $h ): array {
		list( $r, $g, $b ) = array_map( static fn( $v ) => $v / 255, self::rgb( $h ) );
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;
		if ( $d < 0.00001 ) {
			return array( 0.0, 0.0 );
		}
		$s = $d / ( 1 - abs( 2 * $l - 1 ) );
		if ( $max === $r ) {
			$t = fmod( ( $g - $b ) / $d, 6 );
		} elseif ( $max === $g ) {
			$t = ( $b - $r ) / $d + 2;
		} else {
			$t = ( $r - $g ) / $d + 4;
		}

		return array( fmod( $t * 60 + 360, 360 ), $s );
	}

	/**
	 * The palette derived from the active theme (null = no usable colour).
	 * Colours come from the theme palette, then the default one; greys,
	 * white and black are skipped. Every role is then made to meet the
	 * contrast rule of paletas().
	 *
	 * @return array<string,string>|null
	 */
	private static function cores_do_tema(): ?array {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return null;
		}
		$lista = wp_get_global_settings( array( 'color', 'palette' ) );
		if ( ! is_array( $lista ) ) {
			return null;
		}
		$cores = array();
		foreach ( array( 'theme', 'default' ) as $origen ) {
			foreach ( is_array( $lista[ $origen ] ?? null ) ? $lista[ $origen ] : array() as $c ) {
				$h = is_array( $c ) ? self::hex( $c['color'] ?? null ) : null;
				if ( null !== $h && self::tom_e_saturacion( $h )[1] >= 0.25 && ! in_array( $h, $cores, true ) ) {
					$cores[] = $h;
				}
			}
			if ( array() !== $cores ) {
				break;
			}
		}
		if ( array() === $cores ) {
			return null;
		}
		// A colour that already works as the principal is preferred; else the first, darkened.
		$principal = $cores[0];
		foreach ( $cores as $h ) {
			if ( self::contraste( $h, '#ffffff' ) >= 4.5 ) {
				$principal = $h;
				break;
			}
		}
		$principal = self::escurecer( $principal, array( '#ffffff' ) );
		$fondo     = self::mesturar( $principal, '#ffffff', 0.92 );
		$suave     = self::mesturar( $principal, '#ffffff', 0.78 );
		$escuro    = self::escurecer( self::mesturar( $principal, '#000000', 0.3 ), array( $fondo, $suave ) );
		$acento    = '#a0492f';
		$tom       = self::tom_e_saturacion( $principal )[0];
		foreach ( $cores as $h ) {
			$d = abs( self::tom_e_saturacion( $h )[0] - $tom );
			if ( min( $d, 360 - $d ) >= 30 ) {
				$acento = $h;
				break;
			}
		}

		return array(
			'principal' => $principal,
			'escuro'    => $escuro,
			'acento'    => self::escurecer( $acento, array( $fondo ) ),
			'fondo'     => $fondo,
			'suave'     => $suave,
			'texto'     => '#1f1f1f',
		);
	}

	/**
	 * A palette key checked against the whitelist: anything else (and «tema»
	 * when the theme has no usable colour) is «actual».
	 *
	 * @param  mixed $k Raw key.
	 * @return string
	 */
	public static function limpar_paleta( $k ): string {
		return is_string( $k ) && array_key_exists( $k, self::paletas() ) ? $k : 'actual';
	}

	/**
	 * What is stored, read back cleaned: the palette when it is not the
	 * current one, and the ids of the replaced illustrations.
	 *
	 * @return array<string,string|int>
	 */
	public static function aspecto_gardado(): array {
		$in  = get_option( self::OPT_ASPECTO, array() );
		$out = array();
		if ( ! is_array( $in ) ) {
			return $out;
		}
		$paleta = self::limpar_paleta( $in['paleta'] ?? 'actual' );
		if ( 'actual' !== $paleta ) {
			$out['paleta'] = $paleta;
		}
		foreach ( self::IMAXES_PROPIAS as $k ) {
			$id = isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (int) $in[ $k ] : 0;
			if ( $id > 0 ) {
				$out[ $k ] = $id;
			}
		}

		return $out;
	}

	/** @return string The palette in use (a key of paletas()). */
	public static function paleta_gardada(): string {
		$a = self::aspecto_gardado();

		return (string) ( $a['paleta'] ?? 'actual' );
	}

	/** @return array<string,string> The colours in use. */
	public static function cores_actuais(): array {
		return self::paletas()[ self::paleta_gardada() ]['cores'];
	}

	/**
	 * Colours as the engine gets them: the six roles, each #rrggbb, else the
	 * current palette's (so nothing but a plain hex reaches the page).
	 *
	 * @param  mixed $cores Roles => colour.
	 * @return array<string,string>
	 */
	private static function limpar_cores( $cores ): array {
		$base = self::paletas()['actual']['cores'];
		if ( ! is_array( $cores ) ) {
			return $base;
		}
		$out = array();
		foreach ( $base as $rol => $h ) {
			$c = self::hex( $cores[ $rol ] ?? null );
			if ( null === $c ) {
				return $base;
			}
			$out[ $rol ] = $c;
		}

		return $out;
	}

	/**
	 * Why an image is refused, by its type and size in bytes: 'tipo' (not a
	 * JPG, PNG or WebP), 'peso' (over IMAXE_MAX) or '' (fine).
	 *
	 * @param  string $mime  MIME type.
	 * @param  int    $bytes Size.
	 * @return string
	 */
	public static function erro_imaxe_dados( string $mime, int $bytes ): string {
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return 'tipo';
		}

		return $bytes > self::IMAXE_MAX ? 'peso' : '';
	}

	/**
	 * Why an attachment cannot be the background ('' = fine; 0 = the default
	 * image, always fine). The size is the original file's: it is the one
	 * the browser loads.
	 *
	 * @param  int $id Attachment id.
	 * @return string
	 */
	public static function erro_imaxe( int $id ): string {
		if ( $id <= 0 ) {
			return '';
		}
		$mime = function_exists( 'get_post_mime_type' ) ? get_post_mime_type( $id ) : false;
		$file = function_exists( 'get_attached_file' ) ? get_attached_file( $id ) : false;
		if ( ! is_string( $mime ) || ! is_string( $file ) || ! is_file( $file ) ) {
			return 'tipo';
		}

		return self::erro_imaxe_dados( $mime, (int) filesize( $file ) );
	}

	/**
	 * What is saved from the posted form: the palette (whitelisted) and the
	 * attachment ids (0 or anything else = the default image). One refused
	 * image refuses everything: nothing is kept.
	 *
	 * @param  mixed $in Posted fields (paleta, imaxe_cartel, imaxe_redes).
	 * @return array{aspecto:array<string,string|int>,erro:string}
	 */
	public static function preparar_aspecto( $in ): array {
		$in      = is_array( $in ) ? $in : array();
		$aspecto = array();
		$paleta  = self::limpar_paleta( $in['paleta'] ?? 'actual' );
		if ( 'actual' !== $paleta ) {
			$aspecto['paleta'] = $paleta;
		}
		foreach ( self::IMAXES_PROPIAS as $k ) {
			$raw = $in[ 'imaxe_' . $k ] ?? '';
			$id  = is_string( $raw ) && 1 === preg_match( '/^\d{1,9}$/', trim( $raw ) ) ? (int) trim( $raw ) : 0;
			if ( $id <= 0 ) {
				continue;
			}
			$erro = self::erro_imaxe( $id );
			if ( '' !== $erro ) {
				return array( 'aspecto' => array(), 'erro' => $erro );
			}
			$aspecto[ $k ] = $id;
		}

		return array( 'aspecto' => $aspecto, 'erro' => '' );
	}

	/**
	 * The URLs of the illustrations the junta replaced (key => URL).
	 *
	 * @return array<string,string>
	 */
	public static function imaxes_propias(): array {
		$out = array();
		foreach ( self::aspecto_gardado() as $k => $id ) {
			if ( 'paleta' === $k || ! function_exists( 'wp_get_attachment_url' ) ) {
				continue;
			}
			$u = wp_get_attachment_url( (int) $id );
			if ( is_string( $u ) && 1 === preg_match( '#^https?://#i', $u ) ) {
				$out[ $k ] = $u;
			}
		}

		return $out;
	}

	/**
	 * Saves the palette and the images (capability + nonce; PRG back to the
	 * block). A refused image saves nothing and says why.
	 *
	 * @return void
	 */
	public static function handle_aspecto(): void {
		self::gardia( self::ACCION_ASPECTO );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce checked in gardia(); preparar_aspecto() whitelists the palette and reads the ids as digits.
		$r = self::preparar_aspecto( wp_unslash( $_POST ) );
		if ( '' === $r['erro'] ) {
			update_option( self::OPT_ASPECTO, $r['aspecto'], false );
			ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'colaboradores', 'materiais', 'colab_materiais_aspecto' );
		}
		$aviso = '' === $r['erro'] ? self::AVISO_ASPECTO : self::AVISO_ASPECTO . '_' . $r['erro'];
		wp_safe_redirect( add_query_arg( 'colab_msg', $aviso, ANPA_Socios_Colab_Admin::url( 'axustes' ) ) . '#' . self::ANCORA_ASPECTO );
		exit;
	}

	/**
	 * Its notices (filter `anpa_colab_admin_avisos`).
	 *
	 * @param  mixed $avisos Extra notices.
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function avisos_aspecto( $avisos ): array {
		$avisos                                  = is_array( $avisos ) ? $avisos : array();
		$avisos[ self::AVISO_ASPECTO ]           = array( 'success', __( 'Cores e imaxes dos materiais gardadas.', 'anpa-socios' ) );
		$avisos[ self::AVISO_ASPECTO . '_tipo' ] = array( 'error', __( 'A imaxe ten que ser un JPG, un PNG ou un WebP da mediateca. Non se gardou nada.', 'anpa-socios' ) );
		$avisos[ self::AVISO_ASPECTO . '_peso' ] = array( 'error', __( 'A imaxe pesa máis de 3 MB. Escolle outra máis lixeira (ou redúcea na mediateca). Non se gardou nada.', 'anpa-socios' ) );

		return $avisos;
	}

	/**
	 * «Cores e imaxe dos materiais» in Colaboradores → Axustes (called there
	 * while the module is on, after the texts): one radio per palette with
	 * its swatches, and the two illustrations from the media library.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	public static function render_aspecto( string $post ): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$gardado = self::aspecto_gardado();
		$actual  = self::paleta_gardada();
		$nomes   = array(
			'principal' => __( 'principal', 'anpa-socios' ),
			'escuro'    => __( 'escuro', 'anpa-socios' ),
			'acento'    => __( 'acento', 'anpa-socios' ),
			'fondo'     => __( 'fondo', 'anpa-socios' ),
			'suave'     => __( 'suave', 'anpa-socios' ),
		);

		ANPA_Socios_Colab_Admin::card_open( __( 'Cores e imaxe dos materiais', 'anpa-socios' ), self::ANCORA_ASPECTO );
		echo '<div class="anpa-colab-bloque">';
		echo '<p>' . esc_html__( 'Escolle as cores de todos os materiais (distintivo, cartel, imaxe para redes e folla de mostrador). Valen tamén para os que imprimen os establecementos dende o seu panel. Todas as combinacións manteñen o texto lexible, tamén ao imprimir.', 'anpa-socios' ) . '</p>';
		echo '<p>' . esc_html__( 'Podes cambiar a ilustración do cartel e da imaxe para redes por unha imaxe da mediateca (JPG, PNG ou WebP, de 3 MB como moito): énchese o oco recortándoa, sen deformala. Co número 0 volve a ilustración de fábrica.', 'anpa-socios' ) . '</p>';
		echo '</div>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="' . esc_attr( self::ACCION_ASPECTO ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( self::ACCION_ASPECTO );
		echo '<fieldset class="anpa-colab-paletas"><legend class="screen-reader-text">' . esc_html__( 'Cores dos materiais', 'anpa-socios' ) . '</legend>';
		foreach ( self::paletas() as $k => $d ) {
			$id = 'colab-paleta-' . $k;
			echo '<p class="anpa-colab-paleta"><label for="' . esc_attr( $id ) . '"><input type="radio" name="paleta" id="' . esc_attr( $id ) . '" value="' . esc_attr( $k ) . '"' . ( $k === $actual ? ' checked' : '' ) . '> ';
			echo '<span class="anpa-colab-mostras">';
			foreach ( $nomes as $rol => $nome ) {
				$hex = $d['cores'][ $rol ];
				echo '<span class="anpa-colab-mostra" title="' . esc_attr( $nome . ' ' . $hex ) . '" style="background:' . esc_attr( $hex ) . '"></span>';
			}
			echo '</span> <strong>' . esc_html( $d['etiqueta'] ) . '</strong></label></p>';
		}
		echo '</fieldset>';
		echo '<table class="form-table" role="presentation"><tbody>';
		$imaxes = array(
			'cartel' => __( 'Imaxe do cartel de captación', 'anpa-socios' ),
			'redes'  => __( 'Imaxe para redes sociais', 'anpa-socios' ),
		);
		foreach ( $imaxes as $k => $etiqueta ) {
			$id     = 'colab-imaxe-' . $k;
			$valor  = (int) ( $gardado[ $k ] ?? 0 );
			$previa = $valor > 0 && function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( $valor, 'thumbnail' ) : '';
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $etiqueta ) . '</label></th><td>';
			if ( is_string( $previa ) && '' !== $previa ) {
				echo '<img src="' . esc_url( $previa ) . '" alt="" class="anpa-colab-logo-carne">';
			}
			echo '<input type="number" id="' . esc_attr( $id ) . '" name="imaxe_' . esc_attr( $k ) . '" min="0" step="1" class="small-text" value="' . (int) $valor . '"> <button type="button" class="button" data-colab-media="' . esc_attr( $id ) . '">' . esc_html__( 'Escoller da mediateca', 'anpa-socios' ) . '</button>';
			echo '<p class="description">' . esc_html__( 'Con 0 úsase a ilustración de fábrica.', 'anpa-socios' ) . '</p></td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Gardar cores e imaxes', 'anpa-socios' ), 'primary', 'submit', false );
		echo '</form>';
		ANPA_Socios_Colab_Admin::card_close();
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
	 * The translated texts the engine draws or shows. The badge carries no
	 * data of any shop or family. 1.118.0: its four texts are the editable
	 * ones (catalogo(), «Textos dos materiais» in Axustes).
	 *
	 * @param  string                    $contexto 'admin' (Materiais) or 'panel' (the shop's panel).
	 * @param  array<string,string>|null $valores  Texts of the materials (null = the site's, valores()).
	 * @return array<string,string>
	 */
	public static function textos( string $contexto = 'admin', ?array $valores = null ): array {
		$v = self::valores( $valores );
		$t = array(
			'titular'         => (string) ( $v['distintivo_titular'] ?? '' ),
			'vantaxes'        => (string) ( $v['distintivo_vantaxes'] ?? '' ),
			'carne'           => (string) ( $v['distintivo_carne'] ?? '' ),
			'consulta'        => (string) ( $v['distintivo_consulta'] ?? '' ),
			// 1.120.1: the network line of the badge (between two terracotta lines), the same text as the poster's.
			'rede'            => (string) ( $v['captacion_rede'] ?? '' ),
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
	 * @param  array<string,string>|null $valores 1.118.0: texts of the materials (null = the site's).
	 * @param  array<string,string>|null $cores   1.124.0: colours by role (null = the site's palette).
	 * @return array<string,mixed>
	 */
	public static function config( string $asociacion, string $logo, string $url, string $dominio, string $contexto = 'admin', ?array $valores = null, ?array $cores = null ): array {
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
			'textos'     => self::textos( $contexto, $valores ),
			'cores'      => self::limpar_cores( null === $cores ? self::cores_actuais() : $cores ),
		);
	}

	/**
	 * The configuration with the site's values. 1.118.0: in the shop panel it
	 * also carries the counter sheet (`mostrador`, config_pezas()).
	 *
	 * @param  string $contexto 'admin' or 'panel'.
	 * @return array<string,mixed>
	 */
	public static function config_actual( string $contexto = 'admin' ): array {
		$config = self::config(
			ANPA_Socios_Config::association_name(),
			ANPA_Socios_Colab_Service::logo_carne_url(),
			ANPA_Socios_Colab_Page::url_directorio(),
			self::dominio( home_url( '/' ) ),
			$contexto
		);
		if ( 'panel' === $contexto ) {
			$config['mostrador'] = self::config_pezas_actual( 'panel' );
		}

		return $config;
	}

	/**
	 * 1.118.0: the address the poster QR opens: «Quero colaborar» or, while
	 * that page does not exist, the public directory ('' = neither).
	 *
	 * @param  string $adhesion   URL of «Quero colaborar».
	 * @param  string $directorio URL of the public directory.
	 * @return string
	 */
	public static function url_cartel( string $adhesion, string $directorio ): string {
		foreach ( array( $adhesion, $directorio ) as $u ) {
			if ( 1 === preg_match( '#^https?://#i', trim( $u ) ) ) {
				return trim( $u );
			}
		}

		return '';
	}

	/**
	 * 1.118.0: an address as it is printed for typing it by hand: host and
	 * path, no scheme and no final slash (`anpa.gal/colaboradores`); only the
	 * host when the path has other characters ('' without a host).
	 *
	 * @param  string $url URL.
	 * @return string
	 */
	public static function enderezo_curto( string $url ): string {
		$host = self::dominio( $url );
		if ( '' === $host ) {
			return '';
		}
		$ruta = parse_url( trim( $url ), PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- plain path, no WP context needed.
		$ruta = is_string( $ruta ) ? rtrim( $ruta, '/' ) : '';

		return ( '' !== $ruta && 1 === preg_match( '#^(/[A-Za-z0-9._~\-]+)+$#', $ruta ) ) ? $host . $ruta : $host;
	}

	/**
	 * 1.118.0: the URLs of the illustrations (key => URL).
	 *
	 * @return array<string,string>
	 */
	public static function imaxes_url(): array {
		$out = array();
		foreach ( self::IMAXES as $k => $f ) {
			$out[ $k ] = plugins_url( 'assets/img/colab/materiais/' . $f, ANPA_SOCIOS_PLUGIN_FILE );
		}

		return $out;
	}

	/**
	 * 1.118.0: the engine configuration of the poster, the counter sheet and
	 * the image for networks (pure: every value is given). The contact data
	 * are the settings' ones, never a text of the materials.
	 *
	 * @param  string               $asociacion Association name.
	 * @param  string               $logo       Logo URL ('' = none).
	 * @param  string               $url        Address the poster QR opens ('' = none).
	 * @param  string               $dominio    Website host.
	 * @param  string               $correo     Contact email ('' = none).
	 * @param  array<string,string> $imaxes     Illustration URLs by key (IMAXES).
	 * @param  array<string,string> $valores    Texts of the materials (valores()).
	 * @param  string               $contexto   'admin' or 'panel' (the panel only gets the counter sheet).
	 * @param  array<string,string>|null $cores   1.124.0: colours by role (null = the site's palette).
	 * @param  array<string,string>|null $propias 1.124.0: URLs of the illustrations the junta replaced (null = the site's).
	 * @return array<string,mixed>
	 */
	public static function config_pezas( string $asociacion, string $logo, string $url, string $dominio, string $correo, array $imaxes, array $valores, string $contexto = 'admin', ?array $cores = null, ?array $propias = null ): array {
		$panel  = 'panel' === $contexto;
		$correo = trim( $correo );
		$segura = static function ( $u ): string {
			return is_string( $u ) && 1 === preg_match( '#^https?://#i', $u ) ? $u : '';
		};
		$imx     = array();
		$propias = null === $propias ? self::imaxes_propias() : $propias;
		$mudadas = array();
		foreach ( array_keys( self::IMAXES ) as $k ) {
			if ( $panel && 0 !== strpos( $k, 'icona_' ) ) {
				continue;
			}
			$imx[ $k ] = $segura( $imaxes[ $k ] ?? '' );
			// 1.124.0: the junta's image takes the place of the cartel and redes ones.
			if ( in_array( $k, self::IMAXES_PROPIAS, true ) && '' !== $segura( $propias[ $k ] ?? '' ) ) {
				$imx[ $k ] = $segura( $propias[ $k ] );
				$mudadas[] = $k;
			}
		}
		$textos = array();
		foreach ( self::catalogo() as $k => $d ) {
			if ( $panel && 'mostrador' !== $d['peza'] && 'captacion_rede' !== $k ) {
				continue;
			}
			$textos[ $k ] = (string) ( $valores[ $k ] ?? $d['defecto'] );
		}
		$url = $panel ? '' : $segura( $url );

		return array(
			'asociacion' => trim( $asociacion ),
			'logo'       => $segura( $logo ),
			'url'        => $url,
			'enderezo'   => self::enderezo_curto( $url ),
			'dominio'    => $dominio,
			'correo'     => false !== filter_var( $correo, FILTER_VALIDATE_EMAIL ) ? $correo : '',
			'imaxes'     => $imx,
			'formatos'   => $panel ? array_intersect_key( self::FORMATOS_PEZAS, array( 'mostrador' => 1 ) ) : self::FORMATOS_PEZAS,
			'boton'      => $panel ? 'anpa-colab-boton anpa-colab-boton--secundario' : 'button',
			'aviso'      => $panel ? 'anpa-colab-aviso' : 'notice notice-warning inline',
			'textos'     => array_merge( $textos, self::textos_pezas( $contexto ) ),
			// 1.124.0: the colours and the replaced illustrations.
			'cores'      => self::limpar_cores( null === $cores ? self::cores_actuais() : $cores ),
			'imaxes_propias' => $mudadas,
		);
	}

	/**
	 * 1.118.0: the configuration of the pieces with the site's values.
	 *
	 * @param  string $contexto 'admin' or 'panel'.
	 * @return array<string,mixed>
	 */
	public static function config_pezas_actual( string $contexto = 'admin' ): array {
		return self::config_pezas(
			ANPA_Socios_Config::association_name(),
			ANPA_Socios_Colab_Service::logo_carne_url(),
			self::url_cartel( ANPA_Socios_Colab_Page::url_adhesion(), ANPA_Socios_Colab_Page::url_directorio() ),
			self::dominio( home_url( '/' ) ),
			ANPA_Socios_Config::contact_email(),
			self::imaxes_url(),
			self::valores(),
			$contexto
		);
	}

	/**
	 * 1.118.0: the interface texts of the pieces (buttons, formats, notices).
	 *
	 * @param  string $contexto 'admin' or 'panel'.
	 * @return array<string,string>
	 */
	public static function textos_pezas( string $contexto = 'admin' ): array {
		$t = array(
			'png'                        => __( 'Descargar PNG', 'anpa-socios' ),
			'svg'                        => __( 'Descargar SVG', 'anpa-socios' ),
			'imprimir'                   => __( 'Imprimir', 'anpa-socios' ),
			'preparando'                 => __( 'Preparando a vista previa…', 'anpa-socios' ),
			'formato_cartel_a4'          => __( 'A4 (210 × 297 mm)', 'anpa-socios' ),
			'formato_cartel_a3'          => __( 'A3 (297 × 420 mm)', 'anpa-socios' ),
			'formato_mostrador'          => __( 'A6 (105 × 148 mm)', 'anpa-socios' ),
			'formato_redes'              => __( '1080 × 1350 px (Instagram e Facebook)', 'anpa-socios' ),
			'vista_cartel'               => __( 'Vista previa do cartel de captación de establecementos', 'anpa-socios' ),
			'vista_mostrador'            => __( 'Vista previa da folla de mostrador para comprobar o carné', 'anpa-socios' ),
			'vista_redes'                => __( 'Vista previa da imaxe para redes sociais', 'anpa-socios' ),
			'titulo_impresion_cartel'    => __( 'Cartel de captación de establecementos', 'anpa-socios' ),
			'titulo_impresion_mostrador' => __( 'Folla de mostrador', 'anpa-socios' ),
			'sen_logo'                   => __( 'Non se puido cargar o logo da ANPA, así que sae sen el. Revisa o «Logo do carné» en Colaboradores → Axustes.', 'anpa-socios' ),
			'sen_imaxe'                  => __( 'Non se puido cargar a ilustración, así que sae sen ela.', 'anpa-socios' ),
			'erro_qr'                    => __( 'Non se puido xerar o código QR neste navegador.', 'anpa-socios' ),
			'erro_png'                   => __( 'Non se puido preparar a imaxe neste navegador. Proba a descargar o SVG.', 'anpa-socios' ),
			'erro_imprimir'              => __( 'Non se puido abrir a impresión. Descarga o PNG ou o SVG e imprímeo dende o ordenador.', 'anpa-socios' ),
		);
		if ( 'panel' === $contexto ) {
			$t['sen_logo']     = __( 'Non se puido cargar o logo da ANPA, así que sae sen el.', 'anpa-socios' );
			$t['bloque_axuda'] = __( 'Para o persoal do teu establecemento: explica en tres pasos como comprobar o carné das familias socias. Imprímea en A6 (105 × 148 mm) ao 100 % de escala e déixaa xunto á caixa.', 'anpa-socios' );
		}

		return $t;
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

		// 1.118.0: where the texts and the contact data come from.
		echo '<div class="notice notice-info inline anpa-colab-bloque"><p>'
			. esc_html__( 'Os textos, as cores e a imaxe de fondo de todos os materiais cámbianse en Colaboradores → Axustes («Textos dos materiais» e «Cores e imaxe dos materiais»). O nome da ANPA e o correo de contacto saen dos Axustes xerais, a web do enderezo do sitio e o logo do «Logo do carné».', 'anpa-socios' )
			. ' <a href="' . esc_url( ANPA_Socios_Colab_Admin::url( 'axustes' ) . '#' . self::ANCORA_TEXTOS ) . '">' . esc_html__( 'Cambiar os textos', 'anpa-socios' ) . '</a> · <a href="' . esc_url( ANPA_Socios_Colab_Admin::url( 'axustes' ) . '#' . self::ANCORA_ASPECTO ) . '">' . esc_html__( 'Cambiar as cores', 'anpa-socios' ) . '</a></p></div>';

		ANPA_Socios_Colab_Admin::card_open( __( 'Distintivo «Establecemento colaborador»', 'anpa-socios' ) );
		echo '<div class="anpa-colab-bloque">';
		$p( __( 'O distintivo é un cartel igual para todos os establecementos da Rede. Imprímese e entrégase a cada establecemento cando entra na Rede, para que o poña á vista (no escaparate, na porta ou xunto á caixa): así as familias socias saben que alí teñen vantaxes.', 'anpa-socios' ) );
		$p( __( 'O seu QR leva á páxina pública de establecementos colaboradores, onde están todas as vantaxes en vigor. Non leva datos de ningún establecemento nin de ningunha familia: serve para todos e non caduca.', 'anpa-socios' ) );
		$p( __( 'Hai dous formatos: folla A5 vertical (148 × 210 mm) e adhesivo cadrado de 12 × 12 cm. Para facer varios, descarga o PNG (300 ppp) ou o SVG e lévao a unha imprenta, ou imprime as copias que precises con «Imprimir» (escolle ese tamaño de papel e o 100 % de escala). Cada establecemento pode descargalo tamén dende o seu panel.', 'anpa-socios' ) );
		echo '</div>';
		echo '<noscript><div class="notice notice-info inline anpa-colab-bloque"><p>' . esc_html__( 'Para ver, descargar ou imprimir o distintivo e os códigos QR fai falta JavaScript. Os enderezos aos que levan os QR están máis abaixo.', 'anpa-socios' ) . '</p></div></noscript>';

		if ( '' === $config['url'] ) {
			/* translators: %s: shortcode */
			self::aviso_falta( ANPA_Socios_Colab_Page::SC_LISTA, __( 'O QR do distintivo leva á páxina pública de establecementos colaboradores, e aínda non hai ningunha páxina co shortcode %s. Créaa e volve aquí.', 'anpa-socios' ) );
		} else {
			echo '<div class="anpa-colab-distintivo" data-anpa-distintivo="distintivo" data-config="' . self::atributo( $config ) . '"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- atributo() escapes.
		}
		ANPA_Socios_Colab_Admin::card_close();

		// 1.118.0: the poster, the counter sheet and the image for networks.
		self::render_pezas( $url_adh, $url_dir );

		ANPA_Socios_Colab_Admin::card_open( __( 'Só os códigos QR', 'anpa-socios' ) );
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
				. '<input type="text" id="' . esc_attr( $id ) . '" class="large-text code anpa-colab-url" readonly value="' . esc_attr( $url ) . '"></p>';
			echo '<div class="anpa-colab-qr" data-anpa-distintivo="qr" data-qr-url="' . esc_attr( $url ) . '" data-qr-ficheiro="' . esc_attr( $q[3] ) . '" data-config="' . self::atributo( $config ) . '"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- atributo() escapes.
		}
		ANPA_Socios_Colab_Admin::card_close();
	}

	/**
	 * 1.118.0: the recruiting poster (A4 and A3), the counter sheet (A6) and
	 * the image for networks, each with its preview and buttons. The poster
	 * and the image need «Quero colaborar» or, failing it, the public
	 * directory; without either, a notice takes the place of the buttons.
	 *
	 * @param  string $url_adh URL of «Quero colaborar» ('' = none).
	 * @param  string $url_dir URL of the public directory ('' = none).
	 * @return void
	 */
	private static function render_pezas( string $url_adh, string $url_dir ): void {
		$pezas = self::config_pezas_actual( 'admin' );
		$p     = static function ( string $texto ): void {
			echo '<p>' . esc_html( $texto ) . '</p>';
		};
		$host  = static function ( string $peza, array $pezas ): void {
			echo '<div class="anpa-colab-material" data-anpa-distintivo="peza" data-peza="' . esc_attr( $peza ) . '" data-config="' . self::atributo( $pezas ) . '"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- atributo() escapes.
		};
		/* translators: %s: shortcode */
		$falta = __( 'O QR do cartel leva ao formulario «Quero colaborar» ou, se aínda non existe, á páxina pública de establecementos colaboradores, e aínda non hai ningunha das dúas. Crea unha páxina co shortcode %s e volve aquí.', 'anpa-socios' );
		$sen_adhesion = '' === self::url_cartel( $url_adh, '' ) && '' !== $pezas['url'];

		ANPA_Socios_Colab_Admin::card_open( __( 'Cartel de captación de establecementos', 'anpa-socios' ), 'colab-material-cartel' );
		echo '<div class="anpa-colab-bloque">';
		$p( __( 'Para pór en tendas, bares e locais da contorna e convidalos a entrar na Rede. O seu QR leva ao formulario «Quero colaborar» e na franxa verde saen a web e o correo de contacto da ANPA.', 'anpa-socios' ) );
		$p( __( 'Hai dous tamaños, A4 e A3: o PNG do A4 sae a 300 ppp e o do A3 a 250 ppp (2923 × 4134 px, o máis grande que admiten todos os navegadores); para a imprenta, mellor o SVG, que é vectorial. Ao imprimir, escolle ese tamaño de papel e o 100 % de escala.', 'anpa-socios' ) );
		echo '</div>';
		if ( '' === $pezas['url'] ) {
			self::aviso_falta( ANPA_Socios_Colab_Page::SC_ADHESION, $falta );
		} else {
			if ( $sen_adhesion ) {
				echo '<div class="notice notice-info inline anpa-colab-bloque"><p>' . esc_html__( 'Aínda non hai páxina «Quero colaborar», así que o QR do cartel e o enderezo da imaxe para redes levan á páxina de establecementos colaboradores.', 'anpa-socios' ) . '</p></div>';
			}
			$host( 'cartel', $pezas );
		}
		ANPA_Socios_Colab_Admin::card_close();

		ANPA_Socios_Colab_Admin::card_open( __( 'Folla de mostrador «Como comprobar o carné»', 'anpa-socios' ), 'colab-material-mostrador' );
		echo '<div class="anpa-colab-bloque">';
		$p( __( 'Para o persoal de cada establecemento: explica en tres pasos como comprobar o carné das familias socias, con notas ao pé e o correo de contacto da ANPA para as dúbidas. É unha folla A6 (105 × 148 mm) para deixar xunto á caixa; cada establecemento pode descargala tamén dende o seu panel.', 'anpa-socios' ) );
		echo '</div>';
		$host( 'mostrador', $pezas );
		ANPA_Socios_Colab_Admin::card_close();

		ANPA_Socios_Colab_Admin::card_open( __( 'Imaxe para redes sociais', 'anpa-socios' ), 'colab-material-redes' );
		echo '<div class="anpa-colab-bloque">';
		$p( __( 'Unha imaxe de 1080 × 1350 px (o formato vertical de Instagram e Facebook) para anunciar nas redes que se buscan establecementos colaboradores. Leva o enderezo da páxina «Quero colaborar» para escribilo a man; na publicación, pon tamén a ligazón.', 'anpa-socios' ) );
		echo '</div>';
		if ( '' === $pezas['url'] ) {
			self::aviso_falta( ANPA_Socios_Colab_Page::SC_ADHESION, $falta );
		} else {
			$host( 'redes', $pezas );
		}
		ANPA_Socios_Colab_Admin::card_close();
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
		echo '<div class="notice notice-warning inline anpa-colab-bloque"><p>'
			. esc_html( sprintf( $texto, '[' . $shortcode . ']' ) ) . ' '
			. '<a href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '">' . esc_html__( 'Crear unha páxina', 'anpa-socios' ) . '</a> · '
			. '<a href="' . esc_url( ANPA_Socios_Colab_Admin::url( 'axustes' ) ) . '">' . esc_html__( 'Ver as páxinas do módulo en Axustes', 'anpa-socios' ) . '</a>'
			. '</p></div>';
	}
}
