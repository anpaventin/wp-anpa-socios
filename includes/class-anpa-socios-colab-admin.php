<?php
/**
 * Collaborators network (1.104.0): the junta's screen.
 *
 * One wp-admin page (ANPA → Colaboradores): the module settings, the shops,
 * the shop data waiting for approval, the offers waiting for approval and
 * every offer. Server-rendered forms with admin-post handlers (capability +
 * nonce on each one). Other parts of the module add their own sections
 * through the `anpa_colab_admin_seccions` action.
 *
 * 1.106.0: a second view of the same page, «Usos e consultas» (`&vista=consultas`),
 * where only the admin sees every card check and use linked to its family,
 * with statistics and a CSV of the current filter.
 *
 * 1.108.0: the page is split into tabs in the order of the process (`&vista=`):
 * Resumo (default), Establecementos, Vantaxes, Difusión (the only place the
 * `anpa_colab_admin_seccions` sections are printed), Usos e consultas and
 * Axustes. Each handler goes back to its tab. Other code adds tabs through
 * the `anpa_colab_admin_pestanas` filter (see pestanas()).
 *
 * 1.109.0: «Captación» comes from ANPA_Socios_Colab_Captacion_Admin, which
 * also prints a Resumo line, the «Acordo» column of the shops and the
 * agreement block of Axustes (called here only when that class exists) and
 * adds its notices through the `anpa_colab_admin_avisos` filter. Axustes also
 * holds the «Correo de comezo de curso» block (ANPA_Socios_Colab_Curso, only
 * when that class exists) with its three handlers.
 *
 * 1.112.0: the module switch moved to Axustes xerais → Módulos (the core
 * registry, ANPA_Socios_Modulos); the menu entry exists only while the
 * module is on (an old URL then shows the registry's neutral page).
 *
 * @since  1.104.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page of the collaborators module.
 *
 * @since 1.104.0
 */
final class ANPA_Socios_Colab_Admin {

	const CAP = 'manage_options';

	/** 1.106.0: rows per page in «Usos e consultas». */
	const CONSULTAS_PAXINA = 50;

	/** 1.106.0: most rows in one CSV download. */
	const CONSULTAS_CSV_MAX = 5000;

	/** 1.108.0: the tab shown when `vista` is empty or unknown. */
	const VISTA_DEFECTO = 'resumo';

	/** 1.109.0: fragment of the «Correo de comezo de curso» block in Axustes. */
	const ANCORA_CURSO = '#colab-curso';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_anpa_colab_axustes', array( __CLASS__, 'handle_axustes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'aviso_editor_imaxe' ) );
		// 1.134.0: the module's box of the «Inicio» page.
		add_filter( 'anpa_socios_inicio_caixas', array( __CLASS__, 'inicio_caixas' ) );
		// 1.135.0: and its group of the «Cifras da ANPA» figures.
		add_filter( 'anpa_socios_inicio_cifras_grupos', array( __CLASS__, 'inicio_cifras_grupos' ) );
		add_action( 'admin_post_anpa_colab_comercio', array( __CLASS__, 'handle_comercio' ) );
		// 1.109.0: the old one-click switch stays registered (forms already open), but it is no longer printed.
		add_action( 'admin_post_anpa_colab_comercio_estado', array( __CLASS__, 'handle_comercio_estado' ) );
		add_action( 'admin_post_anpa_colab_comercio_baixa', array( __CLASS__, 'handle_comercio_baixa' ) );
		add_action( 'admin_post_anpa_colab_comercio_reactivar', array( __CLASS__, 'handle_comercio_reactivar' ) );
		add_action( 'admin_post_anpa_colab_oferta', array( __CLASS__, 'handle_oferta' ) );
		add_action( 'admin_post_anpa_colab_proposta', array( __CLASS__, 'handle_proposta' ) );
		add_action( 'admin_post_anpa_colab_oferta_editar', array( __CLASS__, 'handle_oferta_editar' ) );
		add_action( 'admin_post_anpa_colab_renovar_usos', array( __CLASS__, 'handle_renovar_usos' ) );
		add_action( 'admin_post_anpa_colab_consultas_csv', array( __CLASS__, 'handle_consultas_csv' ) );
		add_action( 'admin_post_anpa_colab_consultas_filtrar', array( __CLASS__, 'handle_consultas_filtrar' ) );
		// 1.120.0: the junta gives one use back to one family («Anular este uso»).
		add_action( 'admin_post_anpa_colab_anular_uso', array( __CLASS__, 'handle_anular_uso' ) );
		// 1.109.0: the course-start email to the shops (block «Correo de comezo de curso» in Axustes).
		add_action( 'admin_post_anpa_colab_curso_axustes', array( __CLASS__, 'handle_curso_axustes' ) );
		add_action( 'admin_post_anpa_colab_curso_proba', array( __CLASS__, 'handle_curso_proba' ) );
		add_action( 'admin_post_anpa_colab_curso_enviar', array( __CLASS__, 'handle_curso_enviar' ) );
	}

	/**
	 * Submenu entry under the plugin menu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		// 1.112.0: no entry while the module is off (the registry serves the old URL).
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return;
		}
		add_submenu_page(
			ANPA_Socios_Admin_Settings::OVERVIEW_SLUG,
			esc_html__( 'Colaboradores', 'anpa-socios' ),
			esc_html__( 'Colaboradores', 'anpa-socios' ),
			self::CAP,
			ANPA_Socios_Colab_Service::ADMIN_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * The media picker for the card logo, only on this page.
	 *
	 * @param  string $hook Admin page hook.
	 * @return void
	 */
	public static function enqueue( $hook ): void {
		if ( false === strpos( (string) $hook, ANPA_Socios_Colab_Service::ADMIN_SLUG ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		wp_enqueue_media();
		// 1.123.0: sort, search and pages of the lists (the Xestión helpers, admin-table.js).
		$taboa = ANPA_SOCIOS_PLUGIN_DIR . 'assets/js/admin-table.js';
		wp_enqueue_script( 'anpa-socios-admin-table', plugins_url( 'assets/js/admin-table.js', ANPA_SOCIOS_PLUGIN_FILE ), array(), file_exists( $taboa ) ? (string) filemtime( $taboa ) : ANPA_SOCIOS_VERSION, true );
		$js = ANPA_SOCIOS_PLUGIN_DIR . 'assets/js/colab-taboa.js';
		wp_enqueue_script( 'anpa-socios-colab-taboa', plugins_url( 'assets/js/colab-taboa.js', ANPA_SOCIOS_PLUGIN_FILE ), array( 'anpa-socios-admin-table' ), file_exists( $js ) ? (string) filemtime( $js ) : ANPA_SOCIOS_VERSION, true );
		$css = ANPA_SOCIOS_PLUGIN_DIR . 'assets/css/colab-admin.css';
		wp_enqueue_style( 'anpa-socios-colab-admin', plugins_url( 'assets/css/colab-admin.css', ANPA_SOCIOS_PLUGIN_FILE ), array( 'anpa-socios-admin-ui' ), file_exists( $css ) ? (string) filemtime( $css ) : ANPA_SOCIOS_VERSION );
		wp_add_inline_script(
			'media-editor',
			"document.addEventListener('click',function(e){var b=e.target.closest('[data-colab-media]');if(!b||!window.wp||!wp.media){return;}e.preventDefault();"
			. "var i=document.getElementById(b.getAttribute('data-colab-media'));var f=wp.media({library:{type:'image'},multiple:false});"
			. "f.on('select',function(){var a=f.state().get('selection').first().toJSON();i.value=String(a.id||0);});f.open();});"
		);
	}

	/**
	 * Capability + nonce gate for every handler.
	 *
	 * @param  string $accion Nonce action.
	 * @return void
	 */
	private static function gardar( string $accion ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Non tes permiso para facer isto.', 'anpa-socios' ) );
		}
		check_admin_referer( $accion );
		self::rexeitar_se_apagado( $accion );
	}

	/**
	 * 1.110.0: with the module off, only the settings and the agreement can be
	 * saved; any other handler (a form left open, a crafted request) goes back
	 * to Axustes with a notice and changes nothing. Called after the
	 * capability and nonce checks by every admin-post handler of the module.
	 *
	 * @param  string $accion Action (the nonce action of the handler).
	 * @return void
	 */
	public static function rexeitar_se_apagado( string $accion ): void {
		if ( ANPA_Socios_Colab::accion_permitida( $accion, ANPA_Socios_Colab_DB::activo() ) ) {
			return;
		}
		wp_safe_redirect( add_query_arg( 'colab_msg', 'modulo_apagado', self::url( 'axustes' ) ) );
		exit;
	}

	/**
	 * Back to the page with a notice (PRG). 1.108.0: to the tab where the
	 * task was done, so the notice shows there.
	 *
	 * @param  string              $msg   Notice key.
	 * @param  string              $vista Tab key (see pestanas_base()).
	 * @param  array<string,mixed> $extra Extra query args.
	 * @param  string              $ancora 1.109.0: fragment of the block ('' or '#…').
	 * @return void
	 */
	private static function volver( string $msg, string $vista, array $extra = array(), string $ancora = '' ): void {
		wp_safe_redirect( add_query_arg( array_merge( array( 'colab_msg' => $msg ), $extra ), self::url( $vista ) ) . $ancora );
		exit;
	}

	/**
	 * @return string Email of the signed-in admin (audit actor).
	 */
	private static function actor(): string {
		$u = wp_get_current_user();
		return ( $u instanceof WP_User ) ? strtolower( (string) $u->user_email ) : '';
	}

	/**
	 * 1.109.0: keeps a notice text built at run time (a service error) for the
	 * current user for a few minutes; the redirect carries only the `aviso` key.
	 *
	 * @param  string $tipo  'success', 'warning', 'error' or 'info'.
	 * @param  string $texto Plain text (escaped when printed).
	 * @return void
	 */
	private static function gardar_aviso( string $tipo, string $texto ): void {
		set_transient( 'anpa_colab_aviso_' . get_current_user_id(), array( 'tipo' => $tipo, 'texto' => $texto ), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * 1.109.0: the last day of a shop's collaboration ('' = no end date).
	 *
	 * @param  mixed $c Shop row (or null).
	 * @return string YYYY-MM-DD or ''.
	 */
	private static function ata_de( $c ): string {
		return is_array( $c ) ? ANPA_Socios_Colab::data( $c['colabora_ata'] ?? '' ) : '';
	}

	/**
	 * Saves the approval hours, the till hours, the checks log months and the
	 * card logo. 1.112.0: the module switch is no longer here (Axustes xerais
	 * → Módulos); a field `activo` posted by a form printed before the update
	 * is ignored.
	 *
	 * @return void
	 */
	public static function handle_axustes(): void {
		self::gardar( 'anpa_colab_axustes' );
		// 1.113.0: the three numbers go through numero_axuste() (the same clamps the setup wizard uses).
		$horas  = isset( $_POST['horas'] ) ? self::numero_axuste( ANPA_Socios_Colab_DB::OPTION_HORAS, wp_unslash( $_POST['horas'] ) ) : ANPA_Socios_Colab::HORAS_APROBACION; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to an int.
		$logo   = isset( $_POST['logo_carne'] ) ? max( 0, (int) wp_unslash( $_POST['logo_carne'] ) ) : 0;
		if ( $logo > 0 && ! wp_attachment_is_image( $logo ) ) {
			$logo = 0;
		}
		// 1.106.0: how long the till stays open on a device, and how long the
		// card checks and uses are kept (0 = for ever).
		$caixa = isset( $_POST['caixa_horas'] ) ? self::numero_axuste( ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS, wp_unslash( $_POST['caixa_horas'] ) ) : ANPA_Socios_Colab_DB::caixa_horas(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to an int.
		$meses = isset( $_POST['consultas_meses'] ) ? self::numero_axuste( ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES, wp_unslash( $_POST['consultas_meses'] ) ) : ANPA_Socios_Colab_DB::consultas_meses(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to an int.
		update_option( ANPA_Socios_Colab_DB::OPTION_HORAS, $horas, false );
		update_option( ANPA_Socios_Colab_DB::OPTION_LOGO_CARNE, $logo, false );
		update_option( ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS, $caixa, false );
		update_option( ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES, $meses, false );
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'colaboradores', 'axustes', 'colab_axustes' );
		ANPA_Socios_Colab_Service::limpar_cache();
		self::volver( 'axustes', 'axustes' );
	}

	/**
	 * 1.113.0: the clamp of each number of Axustes (approval hours 0–720,
	 * till hours 1–720, months of the card checks 0–120).
	 *
	 * @param  string $opcion Option name.
	 * @param  mixed  $raw    Posted or recommended value.
	 * @return int
	 */
	public static function numero_axuste( string $opcion, $raw ): int {
		$n = is_scalar( $raw ) ? (int) $raw : 0; // As the form always read it: «12 » and «12abc» give 12.
		switch ( $opcion ) {
			case ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS:
				return max( 1, min( 720, $n ) );
			case ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES:
				return max( 0, min( 120, $n ) );
			default:
				return max( 0, min( 720, $n ) );
		}
	}

	/**
	 * 1.113.0: the setup wizard applies one number of Axustes in place,
	 * through the same clamp, with the same audit line and cache refresh as
	 * the form (the caller checked the capability and its own nonce).
	 *
	 * @param  mixed  $valor Recommended value (from the catalogue).
	 * @param  string $clave Option name.
	 * @return true|string True, or why it was not applied.
	 */
	public static function aplicar_axuste( $valor, string $clave ) {
		if ( ! in_array( $clave, array( ANPA_Socios_Colab_DB::OPTION_HORAS, ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS, ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES ), true ) ) {
			return __( 'Este axuste non se pode cambiar dende o asistente.', 'anpa-socios' );
		}
		if ( ! current_user_can( self::CAP ) ) {
			return __( 'Non tes permiso para facer isto.', 'anpa-socios' );
		}
		update_option( $clave, self::numero_axuste( $clave, $valor ), false );
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'colaboradores', 'axustes', 'colab_axustes' );
		ANPA_Socios_Colab_Service::limpar_cache();

		return true;
	}

	/**
	 * Creates a shop or changes its name / login email. The rest of its data
	 * is the shop's own (sent as a proposal from its panel).
	 *
	 * 1.109.0: with it, optionally, the agreement signed on paper (who, the
	 * day, the signed document). It is recorded after the shop is saved: an
	 * error there leaves the shop saved and shows a notice.
	 *
	 * @return void
	 */
	public static function handle_comercio(): void {
		self::gardar( 'anpa_colab_comercio' );
		$id = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;
		$in = isset( $_POST['comercio'] ) && is_array( $_POST['comercio'] ) ? wp_unslash( $_POST['comercio'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by limpar_comercio().
		$cru = (array) $in;
		$in  = array_intersect_key( (array) $in, array( 'nome' => 1, 'email' => 1, 'enderezo' => 1, 'lugar' => 1, 'parroquia' => 1, 'concello' => 1, 'provincia' => 1 ) );
		// 1.106.0: the category, only one of the listed ones ('' = none).
		$cat             = isset( $cru['categoria'] ) && is_scalar( $cru['categoria'] ) ? sanitize_key( (string) $cru['categoria'] ) : '';
		$in['categoria'] = array_key_exists( $cat, ANPA_Socios_Colab::categorias() ) ? $cat : '';
		// 1.109.0: the last day of the collaboration ('' = no end date), checked by fixar_remate().
		$ata             = isset( $cru['colabora_ata'] ) && is_scalar( $cru['colabora_ata'] ) ? trim( sanitize_text_field( (string) $cru['colabora_ata'] ) ) : '';
		$r               = ANPA_Socios_Colab::limpar_comercio( $in );
		// 1.109.0: the agreement signed on paper (only when it applies to this shop).
		$papel        = self::acordo_papel_post();
		$papel_aplica = ! empty( $papel['si'] ) && self::acordo_papel_aplica( $id );
		$erros_papel  = $papel_aplica ? self::erros_acordo_papel( $papel ) : array();
		if ( array() !== $r['erros'] || array() !== $erros_papel ) {
			set_transient( 'anpa_colab_form_' . get_current_user_id(), array( 'datos' => array_merge( $r['datos'], array( 'colabora_ata' => $ata ) ), 'erros' => array_merge( $r['erros'], $erros_papel ), 'acordo' => $papel ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'comercio_erro', 'establecementos', $id > 0 ? array( 'editar' => $id ) : array() );
		}
		$antes = $id > 0 ? self::ata_de( ANPA_Socios_Colab_Service::comercio( $id ) ) : '';
		$res   = ANPA_Socios_Colab_Service::gardar_comercio( $r['datos'], $id );
		if ( is_wp_error( $res ) ) {
			set_transient( 'anpa_colab_form_' . get_current_user_id(), array( 'datos' => array_merge( $r['datos'], array( 'colabora_ata' => $ata ) ), 'erros' => array( 'email' => $res->get_error_message() ), 'acordo' => $papel ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'comercio_erro', 'establecementos', $id > 0 ? array( 'editar' => $id ) : array() );
		}
		// 1.123.0: the address (street, lugar, parroquia, concello, provincia) the form sent.
		ANPA_Socios_Colab_Service::gardar_enderezo( (int) $res, $r['datos'] );
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'comercio_colab', (string) $res, $id > 0 ? 'update' : 'create' );
		// The rest is saved already: an error below only leaves that part as it was.
		$avisos = array();
		// 1.121.0: what of its contact the shop shows to the families (only the
		// edit form has the switches; an unticked box is not sent).
		if ( $id > 0 && ! empty( $cru['publicar_form'] ) ) {
			$pub = array();
			foreach ( array_keys( ANPA_Socios_Colab::PUBLICAR ) as $k ) {
				$pub[ $k ] = ! empty( $cru[ $k ] );
			}
			if ( ! ANPA_Socios_Colab_Service::gardar_publicar( (int) $res, $pub, self::actor(), 'admin' ) ) {
				$avisos[] = __( 'Gardáronse os datos do comercio, pero non o que se amosa ás familias (teléfono, enderezo, correo).', 'anpa-socios' );
			}
		}
		$form   = array( 'datos' => array_merge( $r['datos'], array( 'colabora_ata' => $ata ) ), 'erros' => array() );
		if ( $ata !== $antes ) {
			$fx = ANPA_Socios_Colab_Service::fixar_remate( (int) $res, $ata, self::actor() );
			if ( is_wp_error( $fx ) ) {
				$msx                           = trim( (string) $fx->get_error_message() );
				$form['erros']['colabora_ata'] = $msx;
				/* translators: %s: why the end date was not saved */
				$avisos[] = sprintf( __( 'Gardáronse os datos do comercio, pero non a data de fin: %s', 'anpa-socios' ), '' !== $msx ? $msx : __( 'non se puido completar a operación.', 'anpa-socios' ) );
			}
		}
		$papel_ok = false;
		if ( $papel_aplica ) {
			$ac = ANPA_Socios_Colab_Captacion::rexistrar_aceptacion( (int) $res, (string) $papel['persoa'], self::actor(), (string) $papel['data'], self::ficheiro_acordo_post(), (string) ( $papel['ligazon'] ?? '' ) );
			if ( true === $ac ) {
				$papel_ok = true;
			} else {
				$msx            = is_wp_error( $ac ) ? trim( (string) $ac->get_error_message() ) : '';
				$form['acordo'] = $papel;
				/* translators: %s: why the acceptance was not recorded */
				$avisos[] = sprintf( __( 'Gardouse o comercio, pero non a aceptación do acordo en papel: %s Podes rexistrala de novo aquí ou na columna «Acordo».', 'anpa-socios' ), '' !== $msx ? $msx : __( 'non se puido completar a operación.', 'anpa-socios' ) );
			}
		}
		// 1.119.0: the welcome email of a new shop, when its box stays ticked.
		$benvida = $id <= 0 ? self::benvida_alta( $r['datos'] ) : array();
		if ( array() !== $avisos ) {
			set_transient( 'anpa_colab_form_' . get_current_user_id(), $form, 5 * MINUTE_IN_SECONDS );
			self::gardar_aviso( 'warning', implode( ' ', $avisos ) . ( array() !== $benvida ? ' ' . $benvida[1] : '' ) );
			self::volver( 'aviso', 'establecementos', array( 'editar' => (int) $res ) );
		}
		if ( array() !== $benvida ) {
			self::gardar_aviso( $benvida[0], ( $papel_ok ? __( 'Comercio gardado e aceptación do acordo en papel rexistrada.', 'anpa-socios' ) : __( 'Comercio gardado.', 'anpa-socios' ) ) . ' ' . $benvida[1] );
			self::volver( 'aviso', 'establecementos' );
		}
		self::volver( $papel_ok ? 'comercio_acordo' : 'comercio', 'establecementos' );
	}

	/**
	 * 1.119.0: «Engadir comercio» sends the welcome email (the same as an
	 * approved application or a contact) when «Enviarlle o correo de benvida»
	 * stays ticked, and says in one sentence what happened.
	 *
	 * @param  array<string,string> $datos Saved shop (nome, email).
	 * @return array{0:string,1:string} Notice type and sentence.
	 */
	private static function benvida_alta( array $datos ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		if ( empty( $_POST['benvida'] ) || ! class_exists( 'ANPA_Socios_Colab_Captacion' ) ) {
			return array( 'success', __( 'Non se lle enviou o correo de benvida: dálle ti a ligazón da páxina do panel.', 'anpa-socios' ) );
		}
		$email = (string) ( $datos['email'] ?? '' );
		if ( ANPA_Socios_Colab_Captacion::avisar_benvida( array( 'nome' => (string) ( $datos['nome'] ?? '' ), 'email' => $email, 'vantaxe' => '' ) ) ) {
			/* translators: %s: the shop's login email */
			return array( 'success', sprintf( __( 'Enviouse o correo de benvida a %s.', 'anpa-socios' ), $email ) );
		}
		return array( 'warning', __( 'Non se puido enviar o correo de benvida: revisa o correo do comercio ou dálle ti a ligazón da páxina do panel.', 'anpa-socios' ) );
	}

	/**
	 * 1.109.0: the «Acordo de colaboración» fields of the shop form: whether
	 * it was signed on paper, who signed it and the day.
	 *
	 * 1.110.0: and the link to the signed document kept elsewhere.
	 *
	 * @return array{si:bool,persoa:string,data:string,ligazon:string}
	 */
	private static function acordo_papel_post(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by gardar(); cleaned below.
		$in     = isset( $_POST['acordo'] ) && is_array( $_POST['acordo'] ) ? (array) wp_unslash( $_POST['acordo'] ) : array();
		$persoa = isset( $in['persoa'] ) && is_scalar( $in['persoa'] ) ? trim( sanitize_text_field( (string) $in['persoa'] ) ) : '';
		$data   = isset( $in['data'] ) && is_scalar( $in['data'] ) ? trim( sanitize_text_field( (string) $in['data'] ) ) : '';
		// Checked by ANPA_Socios_Colab::limpar_ligazon_acordo(); only the length is cut here.
		$lig = isset( $in['ligazon'] ) && is_scalar( $in['ligazon'] ) ? trim( (string) $in['ligazon'] ) : '';

		return array(
			'ligazon' => substr( $lig, 0, ANPA_Socios_Colab::LIGAZON_ACORDO_MAX + 1 ),
			'si'     => ! empty( $in['si'] ),
			'persoa' => function_exists( 'mb_substr' ) ? mb_substr( $persoa, 0, 120 ) : substr( $persoa, 0, 120 ),
			'data'   => '' === $data || 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data ) ? $data : 'x',
		);
	}

	/**
	 * 1.109.0: whether the paper agreement fields apply to a shop: an
	 * agreement is published and the shop (new, or being edited) has not
	 * accepted any version yet.
	 *
	 * @param  int $id Shop id (0 = new).
	 * @return bool
	 */
	private static function acordo_papel_aplica( int $id ): bool {
		if ( ! class_exists( 'ANPA_Socios_Colab_Captacion' ) || null === ANPA_Socios_Colab_Captacion::acordo_vixente() ) {
			return false;
		}
		if ( $id <= 0 ) {
			return true;
		}
		$c = ANPA_Socios_Colab_Service::comercio( $id );

		return is_array( $c ) && 0 === (int) ANPA_Socios_Colab_Captacion::aceptacion( $c )['version'];
	}

	/**
	 * 1.109.0: what is wrong in the paper agreement fields (checked before
	 * the shop is saved, so a missing name never leaves half a record).
	 *
	 * @param  array{si:bool,persoa:string,data:string,ligazon?:string} $p Fields.
	 * @return array<string,string> Errors by field ('acordo_persoa', 'acordo_data', 'acordo_ligazon').
	 */
	private static function erros_acordo_papel( array $p ): array {
		$e = array();
		if ( '' === (string) $p['persoa'] ) {
			$e['acordo_persoa'] = __( 'Escribe o nome da persoa que asinou o acordo.', 'anpa-socios' );
		}
		if ( ANPA_Socios_Colab_Captacion::ts_sinatura( (string) $p['data'], ANPA_Socios_Colab_Service::hoxe(), wp_timezone(), time() ) <= 0 ) {
			$e['acordo_data'] = __( 'A data da sinatura non é válida: ten que ser unha data de hoxe ou anterior.', 'anpa-socios' );
		}
		// 1.110.0: the link to the document, or a file, never both.
		$l = ANPA_Socios_Colab::limpar_ligazon_acordo( (string) ( $p['ligazon'] ?? '' ) );
		if ( '' !== $l['erro'] ) {
			$e['acordo_ligazon'] = $l['erro'];
		} elseif ( '' !== $l['valor'] && array() !== self::ficheiro_acordo_post() && UPLOAD_ERR_NO_FILE !== (int) self::ficheiro_acordo_post()['error'] ) {
			$e['acordo_ligazon'] = __( 'Sube o documento ou escribe a ligazón, non as dúas cousas.', 'anpa-socios' );
		}

		return $e;
	}

	/**
	 * 1.109.0: the signed document chosen in the shop form (a single file).
	 * It is checked by ANPA_Socios_Colab_Captacion; the name the browser
	 * sent is used for nothing.
	 *
	 * @return array<string,mixed>
	 */
	private static function ficheiro_acordo_post(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by gardar(); validated by the service.
		$f = isset( $_FILES['acordo_documento'] ) && is_array( $_FILES['acordo_documento'] ) ? $_FILES['acordo_documento'] : array();
		if ( ! is_scalar( $f['tmp_name'] ?? null ) || ! is_scalar( $f['error'] ?? null ) ) {
			return array();
		}

		return array(
			'tmp_name' => (string) $f['tmp_name'],
			'error'    => (int) $f['error'],
		);
	}

	/**
	 * Activates or deactivates a shop.
	 *
	 * 1.109.0: kept only for forms printed before the update; the list now
	 * uses handle_comercio_baixa() (with a reason) and handle_comercio_reactivar().
	 *
	 * @return void
	 */
	public static function handle_comercio_estado(): void {
		self::gardar( 'anpa_colab_comercio_estado' );
		$id     = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;
		$estado = isset( $_POST['estado'] ) && 'activo' === sanitize_key( wp_unslash( $_POST['estado'] ) ) ? 'activo' : 'inactivo';
		if ( ! ANPA_Socios_Colab_Service::estado_comercio( $id, $estado ) ) {
			self::volver( 'erro', 'establecementos' );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'comercio_colab', (string) $id, 'comercio_' . $estado );
		self::volver( 'comercio', 'establecementos' );
	}

	/**
	 * 1.109.0: the junta removes a shop, always with a reason (one of the
	 * list, or «Outro motivo» with a text). The service sends the shop the
	 * email with the reason and takes its advantages out.
	 *
	 * @return void
	 */
	public static function handle_comercio_baixa(): void {
		self::gardar( 'anpa_colab_comercio_baixa' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by gardar(); cleaned by limpar_baixa().
		$id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$in = array(
			'motivo' => isset( $_POST['motivo'] ) && is_scalar( $_POST['motivo'] ) ? sanitize_key( wp_unslash( (string) $_POST['motivo'] ) ) : '',
			'texto'  => isset( $_POST['texto'] ) && is_scalar( $_POST['texto'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['texto'] ) ) : '',
		);
		// phpcs:enable
		if ( $id <= 0 ) {
			self::volver( 'erro', 'establecementos' );
		}
		$r = ANPA_Socios_Colab::limpar_baixa( $in );
		if ( array() !== $r['erros'] ) {
			// What was typed comes back to the open form (never in the URL).
			set_transient( 'anpa_colab_baixa_form_' . get_current_user_id(), array( 'id' => $id, 'datos' => $r['datos'], 'erros' => $r['erros'] ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'comercio_baixa_campos', 'establecementos', array( 'baixa' => $id ) );
		}
		$motivo = (string) $r['datos']['motivo'];
		if ( ! ANPA_Socios_Colab_Service::dar_baixa_comercio( $id, ANPA_Socios_Colab::tipo_de_motivo( $motivo ), $motivo, (string) $r['datos']['texto'], self::actor() ) ) {
			self::volver( 'comercio_baixa_xa', 'establecementos' );
		}
		self::volver( 'comercio_baixa', 'establecementos' );
	}

	/**
	 * 1.109.0: a shop that left (or was removed) comes back to the network.
	 *
	 * @return void
	 */
	public static function handle_comercio_reactivar(): void {
		self::gardar( 'anpa_colab_comercio_reactivar' );
		$id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( $id <= 0 || ! ANPA_Socios_Colab_Service::reactivar_comercio( $id, self::actor() ) ) {
			self::volver( 'comercio_reactivar_xa', 'establecementos' );
		}
		self::volver( 'comercio_reactivado', 'establecementos' );
	}

	/**
	 * Approves, rejects or withdraws an offer. 1.120.0: also approves or
	 * rejects the pending changes of an approved offer (`aprobar_cambios`,
	 * `rexeitar_cambios`), only the version shown.
	 *
	 * @return void
	 */
	public static function handle_oferta(): void {
		self::gardar( 'anpa_colab_oferta' );
		$id     = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;
		$accion = isset( $_POST['resolver'] ) ? sanitize_key( wp_unslash( $_POST['resolver'] ) ) : '';
		$motivo = isset( $_POST['motivo'] ) ? sanitize_text_field( wp_unslash( $_POST['motivo'] ) ) : '';
		// 1.105.0: the version of the offer this form was showing.
		$vista = isset( $_POST['enviada'] ) ? max( 0, (int) wp_unslash( $_POST['enviada'] ) ) : 0;
		if ( in_array( $accion, array( 'aprobar_cambios', 'rexeitar_cambios' ), true ) ) {
			if ( $vista <= 0 || ! ANPA_Socios_Colab_Service::resolver_edicion( $id, 'aprobar_cambios' === $accion, self::actor(), $motivo, $vista ) ) {
				self::volver( 'oferta_xa', 'vantaxes' );
			}
			self::volver( 'oferta_' . $accion, 'vantaxes' );
		}
		$mapa   = array(
			'aprobar'  => ANPA_Socios_Colab::APROBADA,
			'rexeitar' => ANPA_Socios_Colab::REXEITADA,
			'retirar'  => ANPA_Socios_Colab::RETIRADA,
		);
		if ( ! isset( $mapa[ $accion ] ) || ! ANPA_Socios_Colab_Service::resolver( $id, $mapa[ $accion ], self::actor(), $motivo, $vista ) ) {
			// Someone else (or the 24 h rule) resolved it first, or the shop edited it.
			self::volver( 'oferta_xa', 'vantaxes' );
		}
		self::volver( 'oferta_' . $accion, 'vantaxes' );
	}

	/**
	 * The junta corrects an offer (and brings back a withdrawn, rejected or
	 * expired one): it ends approved.
	 *
	 * @return void
	 */
	public static function handle_oferta_editar(): void {
		self::gardar( 'anpa_colab_oferta_editar' );
		$id = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;
		$in = isset( $_POST['oferta'] ) && is_array( $_POST['oferta'] ) ? wp_unslash( $_POST['oferta'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by limpar_oferta().
		$in = self::limite_usos( array_map( static function ( $v ) {
			return is_scalar( $v ) ? (string) $v : '';
		}, (array) $in ) );
		$r  = ANPA_Socios_Colab::limpar_oferta( $in );
		if ( array() !== $r['erros'] ) {
			// 1.106.0: the form comes back with what was typed and each error.
			set_transient( 'anpa_colab_oferta_form_' . get_current_user_id(), array( 'id' => $id, 'datos' => $r['datos'], 'erros' => $r['erros'] ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'oferta_campos', 'vantaxes', array( 'oferta' => $id ) );
		}
		if ( is_wp_error( ANPA_Socios_Colab_Service::editar_oferta_xunta( $id, $r['datos'], self::actor() ) ) ) {
			self::volver( 'oferta_xa', 'vantaxes' );
		}
		self::volver( 'oferta_editada', 'vantaxes' );
	}

	/**
	 * 1.106.0: the «Límite de usos» choice of the junta's form (`usos_modo`:
	 * 'sen', 'dia' or 'total') as usos_familia / usos_periodo. Without the
	 * choice the fields are left as they came.
	 *
	 * @param  array<string,string> $in Form fields.
	 * @return array<string,string>
	 */
	private static function limite_usos( array $in ): array {
		$modo = (string) ( $in['usos_modo'] ?? '' );
		unset( $in['usos_modo'] );
		if ( 'sen' === $modo ) {
			$in['usos_familia'] = '0';
			$in['usos_periodo'] = 'total';
		} elseif ( 'dia' === $modo ) {
			$in['usos_familia'] = '1';
			$in['usos_periodo'] = 'dia';
		} elseif ( 'total' === $modo ) {
			$in['usos_periodo'] = 'total';
			if ( (int) ( $in['usos_familia'] ?? 0 ) <= 0 ) {
				$in['usos_familia'] = '1';
			}
		}

		return $in;
	}

	/**
	 * 1.106.0: the families get the uses of a limited offer back from now on
	 * (the history is kept; the service audits it).
	 *
	 * @return void
	 */
	public static function handle_renovar_usos(): void {
		self::gardar( 'anpa_colab_renovar_usos' );
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( $id <= 0 || ! ANPA_Socios_Colab_Service::renovar_usos( $id, self::actor() ) ) {
			self::volver( 'usos_non_renovados', 'vantaxes' );
		}
		self::volver( 'usos_renovados', 'vantaxes' );
	}

	/**
	 * 1.106.0: the log filter form. It arrives by POST and leaves as a clean
	 * GET URL, so an email typed as the family filter is resolved here and
	 * never written into a URL: only the family number travels.
	 *
	 * @return void
	 */
	public static function handle_consultas_filtrar(): void {
		self::gardar( 'anpa_colab_consultas_filtrar' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$p = static function ( string $k ): string {
			return isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $k ] ) ) : '';
		};
		// phpcs:enable
		$args = array( 'vista' => 'consultas' );
		foreach ( array( 'dende', 'ata' ) as $k ) {
			$d = ANPA_Socios_Colab::data( $p( $k ) );
			if ( '' !== $d ) {
				$args[ $k ] = $d;
			}
		}
		$familia = $p( 'familia' );
		if ( '' !== $familia ) {
			// The URL carries the family number only (0 = nobody with that email or number).
			if ( false !== strpos( $familia, '@' ) ) {
				$args['familia'] = self::familia_por_email( sanitize_email( $familia ) );
			} else {
				$args['familia'] = 1 === preg_match( '/^\d{1,10}$/', $familia ) ? absint( $familia ) : 0;
			}
		}
		$comercio = absint( $p( 'comercio' ) );
		if ( $comercio > 0 ) {
			$args['comercio'] = $comercio;
		}
		$tipo = sanitize_key( $p( 'tipo' ) );
		if ( in_array( $tipo, array( 'consulta', 'uso', 'desfeito' ), true ) ) {
			$args['tipo'] = $tipo;
		}
		$resultado = sanitize_key( $p( 'resultado' ) );
		if ( in_array( $resultado, array( 'valida', 'non_valida' ), true ) ) {
			$args['resultado'] = $resultado;
		}
		wp_safe_redirect( add_query_arg( $args, ANPA_Socios_Colab_Service::admin_url() ) );
		exit;
	}

	/**
	 * 1.106.0: CSV of the card checks and uses of the current filter. No
	 * family email in it: family number and adult names only.
	 *
	 * @return void
	 */
	public static function handle_consultas_csv(): void {
		self::gardar( 'anpa_colab_consultas_csv' );
		$f = self::filtros_consultas();
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="colaboradores-consultas-' . gmdate( 'Ymd' ) . '.csv"' );
			header( 'X-Content-Type-Options: nosniff' );
		}
		$out = ANPA_Socios_Csv::UTF8_BOM . ANPA_Socios_Csv::row(
			array(
				__( 'Data e hora', 'anpa-socios' ),
				__( 'Nº de familia', 'anpa-socios' ),
				__( 'Persoas adultas', 'anpa-socios' ),
				__( 'Comercio', 'anpa-socios' ),
				__( 'Vantaxe', 'anpa-socios' ),
				__( 'Tipo', 'anpa-socios' ),
				__( 'Resultado', 'anpa-socios' ),
				__( 'Orixe', 'anpa-socios' ),
			)
		);
		$filas = $f['baleiro'] ? array() : ANPA_Socios_Colab_Service::consultas( $f['filtros'], self::CONSULTAS_CSV_MAX, 0 );
		foreach ( $filas as $c ) {
			$familia = (int) ( $c['familia_id'] ?? 0 );
			$out    .= ANPA_Socios_Csv::row(
				array(
					wp_date( 'Y-m-d H:i', (int) ( $c['creado_ts'] ?? 0 ) ),
					$familia > 0 ? (string) $familia : '',
					$familia > 0 ? implode( ' / ', self::nomes( $familia ) ) : __( 'Código non recoñecido', 'anpa-socios' ),
					self::nome_comercio( $c ),
					(string) ( $c['oferta_titulo'] ?? '' ),
					self::etiqueta_consulta( 'tipo', (string) ( $c['tipo'] ?? '' ) ),
					self::etiqueta_consulta( 'resultado', (string) ( $c['resultado'] ?? '' ) ),
					self::etiqueta_consulta( 'orixe', (string) ( $c['orixe'] ?? '' ) ),
				)
			);
		}
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, cells encoded by ANPA_Socios_Csv::row().
		exit;
	}

	/**
	 * 1.120.0: the junta cancels one use applied by mistake (no time limit):
	 * the family gets it back, the row keeps who and when, and it is audited.
	 * Back to «Usos e consultas» with the same filters.
	 *
	 * @return void
	 */
	public static function handle_anular_uso(): void {
		self::gardar( 'anpa_colab_anular_uso' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$id     = isset( $_POST['uso'] ) ? absint( wp_unslash( $_POST['uso'] ) ) : 0;
		$motivo = isset( $_POST['motivo'] ) && is_scalar( $_POST['motivo'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['motivo'] ) ) : '';
		$volta  = array( 'vista' => 'consultas' );
		foreach ( array( 'dende', 'ata' ) as $k ) {
			$d = isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? ANPA_Socios_Colab::data( sanitize_text_field( wp_unslash( (string) $_POST[ $k ] ) ) ) : '';
			if ( '' !== $d ) {
				$volta[ $k ] = $d;
			}
		}
		foreach ( array( 'familia', 'comercio' ) as $k ) {
			$n = isset( $_POST[ $k ] ) ? absint( wp_unslash( $_POST[ $k ] ) ) : 0;
			if ( $n > 0 ) {
				$volta[ $k ] = $n;
			}
		}
		// phpcs:enable
		$ok = $id > 0 && ANPA_Socios_Colab_Service::anular_uso( $id, self::actor(), $motivo );
		wp_safe_redirect( add_query_arg( array_merge( $volta, array( 'colab_msg' => $ok ? 'uso_anulado' : 'uso_non_anulado' ) ), ANPA_Socios_Colab_Service::admin_url() ) );
		exit;
	}

	/**
	 * Approves or rejects the data a shop proposed, only the version shown.
	 *
	 * @return void
	 */
	public static function handle_proposta(): void {
		self::gardar( 'anpa_colab_proposta' );
		$id     = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;
		$accion = isset( $_POST['resolver'] ) ? sanitize_key( wp_unslash( $_POST['resolver'] ) ) : '';
		$motivo = isset( $_POST['motivo'] ) ? sanitize_text_field( wp_unslash( $_POST['motivo'] ) ) : '';
		$vista  = isset( $_POST['enviada'] ) ? max( 0, (int) wp_unslash( $_POST['enviada'] ) ) : 0;
		if ( $vista <= 0 || ! in_array( $accion, array( 'aprobar', 'rexeitar' ), true ) || ! ANPA_Socios_Colab_Service::resolver_proposta( $id, 'aprobar' === $accion, self::actor(), $motivo, $vista ) ) {
			self::volver( 'proposta_xa', 'establecementos' );
		}
		self::volver( 'proposta_' . $accion, 'establecementos' );
	}

	// ── 1.109.0: course-start email to the shops ──────────────────────

	/**
	 * @return bool Whether the server side of the course-start email is loaded.
	 */
	private static function curso_disponible(): bool {
		return class_exists( 'ANPA_Socios_Colab_Curso' );
	}

	/**
	 * 1.109.0: turns the automatic course-start email on or off. Turning it
	 * on sends nothing for the course already running (the service decides).
	 *
	 * @return void
	 */
	public static function handle_curso_axustes(): void {
		self::gardar( 'anpa_colab_curso_axustes' );
		if ( ! self::curso_disponible() ) {
			self::volver( 'erro', 'axustes', array(), self::ANCORA_CURSO );
		}
		$on = ! empty( $_POST['activado'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		ANPA_Socios_Colab_Curso::activar( $on, self::actor() );
		self::volver( $on ? 'curso_activado' : 'curso_desactivado', 'axustes', array(), self::ANCORA_CURSO );
	}

	/**
	 * 1.109.0: sends one sample of the course-start email (`tipo`: 'activo' or
	 * 'volver') to the signed-in admin only.
	 *
	 * @return void
	 */
	public static function handle_curso_proba(): void {
		self::gardar( 'anpa_colab_curso_proba' );
		if ( ! self::curso_disponible() ) {
			self::volver( 'erro', 'axustes', array(), self::ANCORA_CURSO );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$tipo = isset( $_POST['tipo'] ) && is_scalar( $_POST['tipo'] ) ? sanitize_key( wp_unslash( (string) $_POST['tipo'] ) ) : '';
		$tipo = 'volver' === $tipo ? 'volver' : 'activo';
		$to   = self::actor();
		if ( '' === $to || ! is_email( $to ) || ! ANPA_Socios_Colab_Curso::enviar_proba( $to, $tipo ) ) {
			self::volver( 'curso_proba_erro', 'axustes', array(), self::ANCORA_CURSO );
		}
		self::volver( 'curso_proba', 'axustes', array(), self::ANCORA_CURSO );
	}

	/**
	 * 1.109.0: «Enviar agora» — the email of the course whose start was
	 * notified, to every shop that has not had it yet. Needs the «Si, enviar
	 * agora» box and the course the form was showing; the counts come back as
	 * a run-time notice.
	 *
	 * @return void
	 */
	public static function handle_curso_enviar(): void {
		self::gardar( 'anpa_colab_curso_enviar' );
		if ( ! self::curso_disponible() ) {
			self::volver( 'erro', 'axustes', array(), self::ANCORA_CURSO );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$confirmo = ! empty( $_POST['confirmo'] );
		$visto    = isset( $_POST['curso'] ) && is_scalar( $_POST['curso'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['curso'] ) ) : '';
		// phpcs:enable
		if ( ! $confirmo ) {
			self::volver( 'curso_confirmar', 'axustes', array(), self::ANCORA_CURSO );
		}
		$curso = (string) ANPA_Socios_Colab_Curso::curso_notificado();
		if ( '' === $curso || $visto !== $curso ) {
			// No course started, or it changed while the form was open.
			self::volver( 'curso_sen_curso', 'axustes', array(), self::ANCORA_CURSO );
		}
		$r       = (array) ANPA_Socios_Colab_Curso::enviar( $curso, self::actor() );
		$activos = (int) ( $r['activos'] ?? 0 );
		$invit   = (int) ( $r['invitados'] ?? 0 );
		$erros   = (int) ( $r['erros'] ?? 0 );
		/* translators: 1: school year, 2: emails to active shops, 3: invitations to come back */
		$texto = sprintf( __( 'Correo do curso %1$s: %2$d enviados a establecementos activos e %3$d invitacións a volver.', 'anpa-socios' ), $curso, $activos, $invit );
		if ( $erros > 0 ) {
			/* translators: %d: emails that could not be sent */
			$texto .= ' ' . sprintf( _n( 'Non se puido enviar %d correo.', 'Non se puideron enviar %d correos.', $erros, 'anpa-socios' ), $erros );
		} elseif ( 0 === $activos + $invit ) {
			/* translators: %s: school year */
			$texto = sprintf( __( 'Non se enviou nada: todos os establecementos xa recibiran o correo do curso %s ou non lles corresponde.', 'anpa-socios' ), $curso );
		}
		self::gardar_aviso( $erros > 0 ? 'warning' : ( 0 === $activos + $invit ? 'info' : 'success' ), $texto );
		self::volver( 'aviso', 'axustes', array(), self::ANCORA_CURSO );
	}

	/**
	 * 1.108.0: URL of one tab of the page ('' or 'resumo' = the page itself).
	 *
	 * @param  string $vista Tab key.
	 * @return string Unescaped URL.
	 */
	public static function url( string $vista = '' ): string {
		$base = ANPA_Socios_Colab_Service::admin_url();

		return ( '' === $vista || self::VISTA_DEFECTO === $vista ) ? $base : add_query_arg( 'vista', $vista, $base );
	}

	/**
	 * 1.108.0: the tabs of the module itself, in the order of the process.
	 * Each one: label, order, the callback that prints it (it gets the escaped
	 * admin-post URL) and how many things wait in it (shown on the label).
	 *
	 * 1.109.0 is meant to add «Captación» (`captacion`, order 20) between
	 * Resumo and Establecementos through the `anpa_colab_admin_pestanas` filter.
	 *
	 * @param  bool                                $activo Whether the module is on (off = only Resumo and Axustes).
	 * @param  array{ofertas?:int,propostas?:int} $contas What waits for the junta (see contas()).
	 * @return array<string,array{etiqueta:string,orde:int,render:callable,pendentes:int}>
	 */
	private static function pestanas_base( bool $activo, array $contas = array() ): array {
		$contas = array_merge( array( 'ofertas' => 0, 'propostas' => 0 ), $contas );
		$todas  = array(
			'resumo'          => array( 'etiqueta' => __( 'Resumo', 'anpa-socios' ), 'orde' => 10, 'render' => array( __CLASS__, 'render_vista_resumo' ), 'pendentes' => 0 ),
			'establecementos' => array( 'etiqueta' => __( 'Establecementos', 'anpa-socios' ), 'orde' => 30, 'render' => array( __CLASS__, 'render_vista_establecementos' ), 'pendentes' => (int) $contas['propostas'] ),
			'vantaxes'        => array( 'etiqueta' => __( 'Vantaxes', 'anpa-socios' ), 'orde' => 40, 'render' => array( __CLASS__, 'render_vista_vantaxes' ), 'pendentes' => (int) $contas['ofertas'] ),
			'difusion'        => array( 'etiqueta' => __( 'Difusión', 'anpa-socios' ), 'orde' => 50, 'render' => array( __CLASS__, 'render_vista_difusion' ), 'pendentes' => 0 ),
			'consultas'       => array( 'etiqueta' => __( 'Usos e consultas', 'anpa-socios' ), 'orde' => 60, 'render' => array( __CLASS__, 'render_vista_consultas' ), 'pendentes' => 0 ),
			'axustes'         => array( 'etiqueta' => __( 'Axustes', 'anpa-socios' ), 'orde' => 70, 'render' => array( __CLASS__, 'render_vista_axustes' ), 'pendentes' => 0 ),
		);
		if ( ! $activo ) {
			return array_intersect_key( $todas, array( 'resumo' => 1, 'axustes' => 1 ) );
		}

		return $todas;
	}

	/**
	 * 1.108.0: the tabs shown, with the ones other code adds.
	 *
	 * @param  bool $activo Whether the module is on.
	 * @return array<string,array{etiqueta:string,orde:int,render:callable,pendentes:int}>
	 */
	private static function pestanas( bool $activo ): array {
		$base = self::pestanas_base( $activo, $activo ? self::contas() : array() );
		if ( ! $activo ) {
			return $base;
		}

		/**
		 * 1.108.0: more tabs on ANPA → Colaboradores (only while the module is on).
		 * Add an entry keyed by its `vista` value:
		 * array( 'etiqueta' => string, 'orde' => int, 'render' => callable( string $post ): void, 'pendentes' => int ).
		 * Core tabs: resumo 10, establecementos 30, vantaxes 40, difusion 50,
		 * consultas 60, axustes 70; they cannot be replaced or removed. The page
		 * checks the capability before any tab is printed.
		 *
		 * @param array $pestanas Tabs by key.
		 * @param bool  $activo   Whether the module is on (always true here).
		 */
		return self::limpar_pestanas( $base, apply_filters( 'anpa_colab_admin_pestanas', $base, $activo ) );
	}

	/**
	 * 1.108.0: keeps the core tabs as they are, adds the valid extra ones
	 * (a key that sanitize_key() leaves unchanged, a label and a callable) and
	 * sorts them all by `orde`.
	 *
	 * @param  array<string,array<string,mixed>> $base      Core tabs.
	 * @param  mixed                             $filtradas What the filter returned.
	 * @return array<string,array{etiqueta:string,orde:int,render:callable,pendentes:int}>
	 */
	private static function limpar_pestanas( array $base, $filtradas ): array {
		$extra = array();
		foreach ( is_array( $filtradas ) ? $filtradas : array() as $k => $p ) {
			$k = (string) $k;
			if ( '' === $k || isset( $base[ $k ] ) || sanitize_key( $k ) !== $k || ! is_array( $p ) ) {
				continue;
			}
			$etiqueta = isset( $p['etiqueta'] ) && is_scalar( $p['etiqueta'] ) ? trim( (string) $p['etiqueta'] ) : '';
			if ( '' === $etiqueta || ! isset( $p['render'] ) || ! is_callable( $p['render'] ) ) {
				continue;
			}
			$extra[ $k ] = array(
				'etiqueta'  => $etiqueta,
				'orde'      => isset( $p['orde'] ) ? (int) $p['orde'] : 100,
				'render'    => $p['render'],
				'pendentes' => isset( $p['pendentes'] ) ? max( 0, (int) $p['pendentes'] ) : 0,
			);
		}
		$out = array_merge( $base, $extra );
		// Stable sort: equal orders keep core first, then the order they were added.
		uasort(
			$out,
			static function ( array $a, array $b ): int {
				return $a['orde'] <=> $b['orde'];
			}
		);

		return $out;
	}

	/**
	 * 1.108.0: the tab asked for, or Resumo when it is not one of the tabs.
	 *
	 * @param  string                            $pedida   Raw `vista` value.
	 * @param  array<string,array<string,mixed>> $pestanas Tabs shown.
	 * @return string Tab key.
	 */
	private static function vista( string $pedida, array $pestanas ): string {
		$k = sanitize_key( $pedida );

		return ( '' !== $k && isset( $pestanas[ $k ] ) ) ? $k : self::VISTA_DEFECTO;
	}

	/**
	 * 1.108.0: what waits for the junta, read once per request.
	 *
	 * @return array{ofertas:int,propostas:int}
	 */
	private static function contas(): array {
		static $c = null;
		if ( null === $c ) {
			// 1.120.0: the pending changes of approved offers count with the pending offers.
			$c = array(
				'ofertas'   => count( ANPA_Socios_Colab_Service::ofertas( ANPA_Socios_Colab::PENDENTE ) ) + count( ANPA_Socios_Colab_Service::edicions_pendentes() ),
				'propostas' => count( ANPA_Socios_Colab_Service::propostas_pendentes() ),
			);
		}

		return $c;
	}

	/**
	 * 1.134.0: filter `anpa_socios_inicio_caixas` — adds «Colaboradores» to
	 * the «Inicio» page, before «Estado do sistema» (the last box), only while
	 * the module is on.
	 *
	 * @param  mixed $caixas Boxes of Inicio.
	 * @return mixed
	 */
	public static function inicio_caixas( $caixas ) {
		if ( ! is_array( $caixas ) || ! ANPA_Socios_Colab_DB::activo() ) {
			return $caixas;
		}
		$caixa    = array(
			'id'         => 'colaboradores',
			'titulo'     => __( 'Colaboradores', 'anpa-socios' ),
			'callback'   => array( __CLASS__, 'inicio_filas' ),
			'capability' => self::CAP,
			'layout'     => 'lista',
			'span'       => 'half',
			'ligazon'    => array( __CLASS__, 'inicio_ligazon' ),
		);
		$ultima   = array_pop( $caixas );
		$caixas[] = $caixa;
		if ( null !== $ultima ) {
			$caixas[] = $ultima;
		}

		return $caixas;
	}

	/**
	 * 1.135.0: filter `anpa_socios_inicio_cifras_grupos` — appends the
	 * «Colaboradores» group to the figures of «Inicio», only while the module is
	 * on. Counts: Service::contar_comercios_vixentes() and
	 * Service::contar_ofertas_activas() (what the public list shows).
	 *
	 * @param  mixed $grupos Groups of figures.
	 * @return mixed
	 */
	public static function inicio_cifras_grupos( $grupos ) {
		if ( ! is_array( $grupos ) || ! ANPA_Socios_Colab_DB::activo() ) {
			return $grupos;
		}
		$grupos[] = array(
			'id'     => 'colaboradores',
			'titulo' => __( 'Colaboradores', 'anpa-socios' ),
			'filas'  => array(
				array( 'label' => __( 'Empresas colaboradoras', 'anpa-socios' ), 'valor' => number_format( ANPA_Socios_Colab_Service::contar_comercios_vixentes(), 0, ',', '.' ) ),
				array( 'label' => __( 'Ofertas activas', 'anpa-socios' ), 'valor' => number_format( ANPA_Socios_Colab_Service::contar_ofertas_activas(), 0, ',', '.' ) ),
			),
		);

		return $grupos;
	}

	/**
	 * 1.134.0: header link of the box.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function inicio_ligazon(): array {
		return array( __( 'Abrir', 'anpa-socios' ), ANPA_Socios_Colab_Service::admin_url() );
	}

	/**
	 * 1.134.0: rows of the «Inicio» box. Counts: Captacion_Admin::pendentes()
	 * (applications), Service::ofertas( PENDENTE ) + edicions_pendentes() (as
	 * the Resumo), Captacion::contar_logos_pendentes(), and the contacts per
	 * state (Captacion::contar_por_estado(): every state, 0 included, with the
	 * labels of the Captación tab, each linking to the list filtered by it).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function inicio_filas(): array {
		$captacion = self::url( ANPA_Socios_Colab_Captacion_Admin::VISTA );
		$ruta_cap  = __( 'Colaboradores → Captación', 'anpa-socios' );
		$ofertas   = count( ANPA_Socios_Colab_Service::ofertas( ANPA_Socios_Colab::PENDENTE ) ) + count( ANPA_Socios_Colab_Service::edicions_pendentes() );
		$estados   = array();
		$por       = ANPA_Socios_Colab_Captacion::contar_por_estado();
		foreach ( ANPA_Socios_Colab::ESTADOS_CONTACTO as $slug => $etiqueta ) {
			$estados[] = array(
				'label' => (string) $etiqueta,
				'valor' => (int) ( $por[ $slug ] ?? 0 ),
				'url'   => add_query_arg( 'estado_contacto', $slug, $captacion ) . '#colab-contactos',
			);
		}

		return array(
			array( 'label' => __( 'Novas solicitudes', 'anpa-socios' ), 'valor' => (int) ANPA_Socios_Colab_Captacion_Admin::pendentes(), 'route' => $ruta_cap, 'url' => $captacion, 'accion' => true ),
			array( 'label' => __( 'Vantaxes por revisar', 'anpa-socios' ), 'valor' => $ofertas, 'route' => __( 'Colaboradores → Vantaxes', 'anpa-socios' ), 'url' => self::url( 'vantaxes' ), 'accion' => true ),
			array( 'label' => __( 'Logos por descargar', 'anpa-socios' ), 'valor' => (int) ANPA_Socios_Colab_Captacion::contar_logos_pendentes(), 'route' => $ruta_cap, 'url' => $captacion . '#colab-contactos', 'accion' => true ),
			array( 'label' => __( 'Contactos de captación', 'anpa-socios' ), 'valor' => array_sum( array_column( $estados, 'valor' ) ), 'route' => $ruta_cap, 'estados' => $estados ),
		);
	}

	/**
	 * 1.108.0: label of a tab, with a visible counter and its screen-reader text.
	 *
	 * @param  array<string,mixed> $p Tab.
	 * @return string Escaped HTML.
	 */
	private static function etiqueta_pestana( array $p ): string {
		$html = esc_html( (string) $p['etiqueta'] );
		$n    = (int) ( $p['pendentes'] ?? 0 );
		if ( $n > 0 ) {
			/* translators: %d: things waiting for the junta in this tab */
			$html .= ' <span class="anpa-ui-badge anpa-ui-badge--warn"><span aria-hidden="true">' . (int) $n . '</span><span class="screen-reader-text">' . esc_html( sprintf( _n( '(%d pendente)', '(%d pendentes)', $n, 'anpa-socios' ), $n ) ) . '</span></span>';
		}

		return $html;
	}

	/**
	 * 1.136.0: page header of the common look (admin-ui.css): the h1, a lead
	 * line, and WP's own place for its notices.
	 *
	 * @param  string $titulo Page title (h1).
	 * @param  string $lead   One line saying what the page is for.
	 * @return void
	 */
	private static function cabeceira( string $titulo, string $lead ): void {
		echo '<div class="anpa-ui-header"><h1>' . esc_html( $titulo ) . '</h1><p class="anpa-ui-header__lead">' . esc_html( $lead ) . '</p></div><hr class="wp-header-end">';
	}

	/**
	 * 1.136.0: opens a section card (common look). The optional id keeps the
	 * anchors the handlers redirect to (#colab-curso, #colab-comercio...).
	 * Public (not private) so the other Colaboradores classes (Captación,
	 * Publicación, Materiais) print the same card, and likewise card_close()
	 * and badge().
	 *
	 * @param  string $titulo Card title (h2).
	 * @param  string $id     Anchor id of the title ('' = none).
	 * @return void
	 */
	public static function card_open( string $titulo, string $id = '' ): void {
		echo '<section class="anpa-ui-card"><h2' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . esc_html( $titulo ) . '</h2><div class="anpa-ui-card__body">';
	}

	/**
	 * 1.136.0: closes the card opened by card_open().
	 *
	 * @return void
	 */
	public static function card_close(): void {
		echo '</div></section>';
	}

	/**
	 * 1.136.0: badge modifier of an estado: activo / aprobada → ok, pendente /
	 * pendente_revision → warn, rexeitada / baixa / caducada → err, the rest neutral.
	 *
	 * @param  string $slug Estado.
	 * @return string ok | warn | err | neutral.
	 */
	private static function tipo_badge( string $slug ): string {
		if ( in_array( $slug, array( 'activo', 'aprobada' ), true ) ) {
			return 'ok';
		}
		if ( in_array( $slug, array( 'pendente', 'pendente_revision' ), true ) ) {
			return 'warn';
		}
		if ( in_array( $slug, array( 'rexeitada', 'baixa', 'caducada' ), true ) ) {
			return 'err';
		}

		return 'neutral';
	}

	/**
	 * 1.136.0: an estado as a badge: its own text, with a mark (✓ ! ✕) so the
	 * colour is never the only cue.
	 *
	 * @param  string $texto Visible text (plain).
	 * @param  string $slug  Estado, see tipo_badge().
	 * @return string Escaped HTML.
	 */
	public static function badge( string $texto, string $slug ): string {
		$tipo  = self::tipo_badge( $slug );
		$marca = array( 'ok' => '✓', 'warn' => '!', 'err' => '✕' );

		return '<span class="anpa-ui-badge anpa-ui-badge--' . $tipo . '">' . ( isset( $marca[ $tipo ] ) ? '<span aria-hidden="true">' . $marca[ $tipo ] . '</span> ' : '' ) . esc_html( $texto ) . '</span>';
	}

	/**
	 * The page. 1.108.0: one tab per step of the process (`&vista=`); an
	 * unknown tab falls back to Resumo.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		$activo   = ANPA_Socios_Colab_DB::activo();
		$post     = esc_url( admin_url( 'admin-post.php' ) );
		$pestanas = self::pestanas( $activo );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$vista = self::vista( isset( $_GET['vista'] ) && is_scalar( $_GET['vista'] ) ? wp_unslash( (string) $_GET['vista'] ) : '', $pestanas );

		echo '<div class="wrap anpa-cfg">';
		self::cabeceira( __( 'Rede de colaboradores', 'anpa-socios' ), __( 'Comercios que ofrecen vantaxes ás familias socias.', 'anpa-socios' ) );
		self::render_aviso();

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Seccións da rede de colaboradores', 'anpa-socios' ) . '">';
		foreach ( $pestanas as $k => $p ) {
			$actual = $k === $vista;
			echo '<a href="' . esc_url( self::url( (string) $k ) ) . '" class="nav-tab' . ( $actual ? ' nav-tab-active' : '' ) . '"' . ( $actual ? ' aria-current="page"' : '' ) . '>' . self::etiqueta_pestana( $p ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- etiqueta_pestana() escapes.
		}
		echo '</nav>';

		call_user_func( $pestanas[ $vista ]['render'], $post );
		echo '</div>';
	}

	/**
	 * 1.108.0: «Resumo» — what waits for the junta, each line linking to the
	 * tab where it is solved, and four figures. While the module is off, a
	 * notice pointing to Axustes.
	 *
	 * @param  string $post Escaped admin-post URL (unused).
	 * @return void
	 */
	private static function render_vista_resumo( string $post ): void {
		unset( $post );
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'A rede de colaboradores está desactivada.', 'anpa-socios' ) . '</strong> ' . esc_html__( 'Os comercios non poden entrar, non hai carné na área de socios e as páxinas do módulo non amosan nada.', 'anpa-socios' ) . ' <a href="' . esc_url( ANPA_Socios_Modulos::url_modulos() ) . '">' . esc_html__( 'Activala en Axustes xerais → Módulos', 'anpa-socios' ) . '</a></p></div>';
			return;
		}
		$contas  = self::contas();
		$agardan = (int) ANPA_Socios_Colab_Service::pendentes_de_saida();

		self::card_open( __( 'Pendente para a xunta', 'anpa-socios' ) );
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table anpa-colab-kv"><tbody>';
		$filas = array(
			array( __( 'Ofertas pendentes de aprobación', 'anpa-socios' ), (int) $contas['ofertas'], '', 'vantaxes', __( 'Revisar en Vantaxes', 'anpa-socios' ) ),
			array( __( 'Datos de comercios pendentes de aprobación', 'anpa-socios' ), (int) $contas['propostas'], '', 'establecementos', __( 'Revisar en Establecementos', 'anpa-socios' ) ),
			array( __( 'Vantaxes aprobadas pendentes de anunciar', 'anpa-socios' ), $agardan, self::texto_difusion(), 'difusion', __( 'Ir a Difusión', 'anpa-socios' ) ),
		);
		// 1.109.0: applications of the «Quero colaborar» form, first (Captación comes first).
		if ( class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) && ANPA_Socios_Colab_Captacion_Admin::disponible() ) {
			array_unshift( $filas, ANPA_Socios_Colab_Captacion_Admin::fila_resumo() );
		}
		foreach ( $filas as $f ) {
			echo '<tr><th scope="row">' . esc_html( $f[0] ) . '</th><td class="anpa-ui-num"><strong>' . (int) $f[1] . '</strong></td><td>' . ( '' !== $f[2] ? esc_html( $f[2] ) : '' ) . '</td><td><a href="' . esc_url( self::url( $f[3] ) ) . '">' . esc_html( $f[4] ) . '</a></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		}
		echo '</tbody></table></div>';
		self::card_close();

		// Figures: the existing reads, nothing new.
		$activos = 0;
		foreach ( ANPA_Socios_Colab_Service::comercios() as $c ) {
			if ( 'activo' === (string) ( $c['estado'] ?? '' ) ) {
				++$activos;
			}
		}
		$en_vigor = 0;
		foreach ( ANPA_Socios_Colab_Service::publicas() as $g ) {
			$en_vigor += count( (array) ( $g['ofertas'] ?? array() ) );
		}
		// Same period as the default of «Usos e consultas»: today and the 29 days before.
		$dende_ts = ( new DateTimeImmutable( wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ) . ' 00:00:00', wp_timezone() ) )->getTimestamp();
		$e        = ANPA_Socios_Colab_Service::estatisticas_consultas( $dende_ts, time() );

		self::card_open( __( 'A rede en cifras', 'anpa-socios' ) );
		$cifras = array(
			array( __( 'Comercios activos', 'anpa-socios' ), $activos, 'establecementos' ),
			array( __( 'Vantaxes en vigor', 'anpa-socios' ), $en_vigor, 'vantaxes' ),
			array( __( 'Consultas do carné (últimos 30 días)', 'anpa-socios' ), (int) ( $e['consultas'] ?? 0 ), 'consultas' ),
			array( __( 'Usos aplicados (últimos 30 días)', 'anpa-socios' ), (int) ( $e['usos'] ?? 0 ), 'consultas' ),
		);
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table anpa-colab-kv"><tbody>';
		foreach ( $cifras as $f ) {
			echo '<tr><th scope="row"><a href="' . esc_url( self::url( $f[2] ) ) . '">' . esc_html( $f[0] ) . '</a></th><td class="anpa-ui-num">' . (int) $f[1] . '</td></tr>';
		}
		echo '</tbody></table></div>';
		self::card_close();
	}

	/**
	 * 1.108.0: the next publication moment of the advantages, in words, or
	 * «Difusión desactivada».
	 *
	 * @return string
	 */
	private static function texto_difusion(): string {
		if ( ! class_exists( 'ANPA_Socios_Colab_Publicacion' ) || 'desactivada' === ANPA_Socios_Colab_Publicacion::modo() ) {
			return __( 'Difusión desactivada', 'anpa-socios' );
		}
		$proxima = ANPA_Socios_Colab_Publicacion::seguinte_saida();
		if ( $proxima <= 0 ) {
			return __( 'Ningún mes está marcado para publicar', 'anpa-socios' );
		}

		/* translators: %s: next moment («o xoves 3 ás 16:00») */
		return sprintf( __( 'Próxima publicación: %s', 'anpa-socios' ), ANPA_Socios_Colab_Calendario::texto_saida( $proxima, wp_timezone() ) );
	}

	/**
	 * 1.108.0: «Establecementos» — shop data waiting for approval, the shops
	 * and the add / edit form.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_vista_establecementos( string $post ): void {
		self::render_propostas( $post );
		self::render_comercios( $post );
	}

	/**
	 * 1.108.0: «Vantaxes» — offers waiting for approval, the correction /
	 * recovery form, every offer and «Renovar usos».
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_vista_vantaxes( string $post ): void {
		self::render_pendentes( $post );
		self::render_cambios_pendentes( $post );
		self::render_oferta_editar( $post );
		self::render_ofertas( $post );
	}

	/**
	 * 1.108.0: «Difusión» — the only place the module's extra sections (the
	 * diffusion of the advantages) are printed.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_vista_difusion( string $post ): void {
		/**
		 * More sections of the module, printed in the «Difusión» tab only
		 * (the diffusion of the advantages, ANPA_Socios_Colab_Publicacion).
		 *
		 * @param string $post Escaped admin-post.php URL for the forms.
		 */
		do_action( 'anpa_colab_admin_seccions', $post );
	}

	/**
	 * 1.108.0: «Usos e consultas» (unchanged since 1.106.0).
	 *
	 * @param  string $post Escaped admin-post URL (render_consultas() builds its own).
	 * @return void
	 */
	private static function render_vista_consultas( string $post ): void {
		unset( $post );
		self::render_consultas();
	}

	/**
	 * 1.108.0: «Axustes» — the module settings, the card logo and,
	 * while the module is on, the pages it needs.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_vista_axustes( string $post ): void {
		$activo = ANPA_Socios_Colab_DB::activo();

		// ── Module settings ────────────────────────────────────────────
		$logo_id  = ANPA_Socios_Colab_DB::logo_carne_id();
		$logo_url = ANPA_Socios_Colab_Service::logo_carne_url();
		self::card_open( __( 'Axustes do módulo', 'anpa-socios' ) );
		// 1.112.0: the switch lives in Axustes xerais → Módulos.
		echo '<p class="description">' . esc_html__( 'Para apagar ou activar a rede de colaboradores, vai a Axustes xerais → Módulos.', 'anpa-socios' ) . ' <a href="' . esc_url( ANPA_Socios_Modulos::url_modulos() ) . '">' . esc_html__( 'Ir a Módulos', 'anpa-socios' ) . '</a></p>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_axustes">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_axustes' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="colab-horas">' . esc_html__( 'Aprobación automática', 'anpa-socios' ) . '</label></th><td><input type="number" id="colab-horas" name="horas" min="0" max="720" step="1" class="small-text" value="' . (int) ANPA_Socios_Colab_DB::horas_aprobacion() . '"> ' . esc_html__( 'horas', 'anpa-socios' ) . '<p class="description">' . esc_html__( 'Unha oferta ou uns datos enviados por un comercio apróbanse sós cando pasan estas horas sen que ninguén os revise. Unha oferta aprobada está en vigor dende ese momento e anúnciase na seguinte publicación das vantaxes. Con 0, só se aproban cando o fai a xunta.', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-caixa-horas">' . esc_html__( 'Horas que dura a caixa aberta nun dispositivo', 'anpa-socios' ) . '</label></th><td><input type="number" id="colab-caixa-horas" name="caixa_horas" min="1" max="720" step="1" class="small-text" value="' . (int) ANPA_Socios_Colab_DB::caixa_horas() . '"> ' . esc_html__( 'horas', 'anpa-socios' ) . '<p class="description">' . esc_html__( 'Despois dese tempo, o comercio ten que escanear de novo o seu QR para abrir a caixa nese dispositivo (de 1 a 720).', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-consultas-meses">' . esc_html__( 'Meses que se conservan as consultas e os usos', 'anpa-socios' ) . '</label></th><td><input type="number" id="colab-consultas-meses" name="consultas_meses" min="0" max="120" step="1" class="small-text" value="' . (int) ANPA_Socios_Colab_DB::consultas_meses() . '"> ' . esc_html__( 'meses', 'anpa-socios' ) . '<p class="description">' . esc_html__( 'As consultas do carné e os usos máis antigos bórranse sós. Con 0 consérvanse sempre.', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-logo-carne">' . esc_html__( 'Logo do carné', 'anpa-socios' ) . '</label></th><td>';
		if ( '' !== $logo_url ) {
			echo '<img class="anpa-colab-logo-carne" src="' . esc_url( $logo_url ) . '" alt="">';
		}
		echo '<input type="number" id="colab-logo-carne" name="logo_carne" min="0" step="1" class="small-text" value="' . (int) $logo_id . '"> <button type="button" class="button" data-colab-media="colab-logo-carne">' . esc_html__( 'Escoller da mediateca', 'anpa-socios' ) . '</button>'
			. '<p class="description">' . esc_html__( 'Imaxe que leva o carné das familias. Con 0 úsase o logo do sitio.', 'anpa-socios' ) . '</p></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Gardar axustes', 'anpa-socios' ), 'primary', 'submit', false );
		echo '</form>';
		self::card_close();

		// 1.109.0: the collaboration agreement and the «Quero colaborar» form.
		if ( class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) ) {
			ANPA_Socios_Colab_Captacion_Admin::render_acordo( $post );
		}

		if ( ! $activo ) {
			return;
		}

		// 1.109.0: the course-start email to the shops.
		self::render_curso( $post );

		// 1.118.0: the texts of the printable materials (the «Materiais» tab).
		if ( class_exists( 'ANPA_Socios_Colab_Materiais' ) ) {
			ANPA_Socios_Colab_Materiais::render_textos( $post );
			// 1.124.0: their colours and background images.
			ANPA_Socios_Colab_Materiais::render_aspecto( $post );
		}

		// ── Pages the module needs ─────────────────────────────────────
		self::card_open( __( 'Páxinas', 'anpa-socios' ) );
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><tbody>';
		$paxinas = array(
			ANPA_Socios_Colab_Page::SC_LISTA  => array( __( 'Lista pública de comercios e ofertas (por exemplo en «Vantaxes de ser socio/a»).', 'anpa-socios' ), ANPA_Socios_Hub_Page::find_page_url( ANPA_Socios_Colab_Page::SC_LISTA ) ),
			ANPA_Socios_Colab_Page::SC_ACCESO => array( __( 'Panel dos comercios: entran co seu correo, envían os seus datos e as ofertas e ven o QR do comercio.', 'anpa-socios' ), ANPA_Socios_Colab_Page::url_acceso() ),
			ANPA_Socios_Colab_Page::SC_CAIXA  => array( __( 'Caixa: a páxina que abren o QR do comercio e o carné das familias para aplicar as ofertas.', 'anpa-socios' ), ANPA_Socios_Colab_Page::url_caixa() ),
		);
		foreach ( $paxinas as $sc => $def ) {
			echo '<tr><td><code>[' . esc_html( $sc ) . ']</code></td><td>' . esc_html( $def[0] ) . '</td><td>'
				. ( '' !== $def[1] ? '<a href="' . esc_url( $def[1] ) . '">' . esc_html__( 'Ver páxina', 'anpa-socios' ) . '</a>' : '<strong class="anpa-ui-danger-text">' . esc_html__( 'Falta: crea unha páxina con este shortcode', 'anpa-socios' ) . '</strong>' )
				. '</td></tr>';
		}
		echo '</tbody></table></div>';
		self::card_close();
	}

	/**
	 * 1.109.0: «Correo de comezo de curso aos establecementos» in Axustes —
	 * who gets what, the state, who would get it now, the switch, the two
	 * samples, a test email and «Enviar agora». Nothing when the server side
	 * (ANPA_Socios_Colab_Curso) is not loaded. No JavaScript needed.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_curso( string $post ): void {
		if ( ! self::curso_disponible() || ! current_user_can( self::CAP ) ) {
			return;
		}
		$activado = (bool) ANPA_Socios_Colab_Curso::activado();
		$curso    = (string) ANPA_Socios_Colab_Curso::curso_notificado();
		$avisado  = (string) ANPA_Socios_Colab_Curso::avisado();
		$pendente = (bool) ANPA_Socios_Colab_Curso::pendente();
		$d        = array_merge( array( 'activos' => 0, 'invitados' => 0, 'excluidos_xunta' => 0, 'sen_correo' => 0 ), (array) ANPA_Socios_Colab_Curso::destinatarios() );

		self::card_open( __( 'Correo de comezo de curso aos establecementos', 'anpa-socios' ), 'colab-curso' );
		echo '<div class="anpa-colab-bloque">';
		echo '<p>' . esc_html__( 'Cando a xunta preme «Notificar comezo do curso» en Extraescolares → Curso e prazos, cada establecemento recibe un só correo:', 'anpa-socios' ) . '</p><ul class="anpa-colab-lista">';
		echo '<li>' . esc_html__( 'Os establecementos activos: que comezou o curso, que seguen na Rede coas vantaxes que teñen, e unha invitación a crear vantaxes novas (agora ou para as próximas campañas) e a amosar na tenda que colaboran.', 'anpa-socios' ) . '</li>';
		echo '<li>' . esc_html__( 'Os que se deron de baixa eles mesmos ou cuxa data de fin xa pasou: unha invitación a volver, coa ligazón «Quero volver colaborar».', 'anpa-socios' ) . '</li>';
		echo '<li>' . esc_html__( 'Os dados de baixa pola xunta: non reciben nada.', 'anpa-socios' ) . '</li></ul>';
		echo '<p class="description">' . esc_html__( 'Ao pé do correo explícase que, se un establecemento non quere recibilo ou quere deixar de colaborar, pode facelo na área de colaboradores.', 'anpa-socios' ) . '</p>';

		// State.
		$estado   = array();
		$estado[] = $activado ? __( 'Envío automático: activado.', 'anpa-socios' ) : __( 'Envío automático: desactivado.', 'anpa-socios' );
		/* translators: %s: school year, e.g. 2026/2027 */
		$estado[] = '' !== $avisado ? sprintf( __( 'Curso xa avisado: %s.', 'anpa-socios' ), $avisado ) : __( 'Aínda non se enviou ningún.', 'anpa-socios' );
		if ( $pendente ) {
			$estado[] = __( 'Enviarase na próxima hora.', 'anpa-socios' );
		} elseif ( $activado && '' === $curso ) {
			$estado[] = __( 'Sairá cando a xunta notifique o comezo do curso.', 'anpa-socios' );
		}
		echo '<p><strong>' . esc_html__( 'Estado:', 'anpa-socios' ) . '</strong> ' . esc_html( implode( ' ', $estado ) ) . '</p>';

		// Who would get it now.
		$quen = array(
			/* translators: %d: number of shops */
			sprintf( _n( '%d establecemento activo', '%d establecementos activos', (int) $d['activos'], 'anpa-socios' ), (int) $d['activos'] ),
			/* translators: %d: number of shops */
			sprintf( _n( '%d convidado a volver', '%d convidados a volver', (int) $d['invitados'], 'anpa-socios' ), (int) $d['invitados'] ),
			/* translators: %d: number of shops */
			sprintf( _n( '%d dado de baixa pola xunta (non o recibe)', '%d dados de baixa pola xunta (non o reciben)', (int) $d['excluidos_xunta'], 'anpa-socios' ), (int) $d['excluidos_xunta'] ),
			/* translators: %d: number of shops */
			sprintf( _n( '%d que pediu non recibilo', '%d que pediron non recibilo', (int) $d['sen_correo'], 'anpa-socios' ), (int) $d['sen_correo'] ),
		);
		echo '<p><strong>' . esc_html__( 'Recibiríano agora:', 'anpa-socios' ) . '</strong> ' . esc_html( implode( ' · ', $quen ) ) . '</p>';

		// Form 1: the switch.
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_curso_axustes">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_curso_axustes' );
		echo '<p><label><input type="checkbox" name="activado" value="1" aria-describedby="colab-curso-axuda"' . checked( $activado, true, false ) . '> ' . esc_html__( 'Enviar este correo automaticamente ao comezo de cada curso', 'anpa-socios' ) . '</label></p>';
		echo '<p class="description" id="colab-curso-axuda">' . esc_html__( 'Ao activalo non se envía nada do curso que xa está en marcha.', 'anpa-socios' ) . '</p>';
		submit_button( __( 'Gardar', 'anpa-socios' ), 'secondary', 'submit', false );
		echo '</form>';

		// The two samples (never touch the database).
		$mostras = array(
			'activo' => __( 'Ver o correo para os establecementos activos', 'anpa-socios' ),
			'volver' => __( 'Ver o correo de invitación a volver', 'anpa-socios' ),
		);
		foreach ( $mostras as $tipo => $etiqueta ) {
			$m = (array) ANPA_Socios_Colab_Curso::mostra( $tipo );
			echo '<details class="anpa-colab-detalle"><summary>' . esc_html( $etiqueta ) . '</summary><div class="anpa-colab-mostra-correo">';
			echo '<p><strong>' . esc_html__( 'Asunto:', 'anpa-socios' ) . '</strong> ' . esc_html( (string) ( $m['asunto'] ?? '' ) ) . '</p>';
			echo wp_kses_post( (string) ( $m['html'] ?? '' ) );
			echo '</div></details>';
		}

		// Form 2: a test email to the signed-in admin.
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_curso_proba">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_curso_proba' );
		echo '<p><label for="colab-curso-proba-tipo">' . esc_html__( 'Correo de proba', 'anpa-socios' ) . '</label> <select id="colab-curso-proba-tipo" name="tipo">';
		echo '<option value="activo">' . esc_html__( 'Para os establecementos activos', 'anpa-socios' ) . '</option>';
		echo '<option value="volver">' . esc_html__( 'Invitación a volver', 'anpa-socios' ) . '</option>';
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Enviarme unha proba', 'anpa-socios' ) . '</button></p>';
		/* translators: %s: email of the signed-in admin */
		echo '<p class="description">' . esc_html( sprintf( __( 'Envíase só a %s. Non lle chega a ningún establecemento.', 'anpa-socios' ), self::actor() ) ) . '</p>';
		echo '</form>';

		// Form 3: send now (only once the course start was notified).
		if ( '' !== $curso ) {
			echo '<details class="anpa-colab-detalle"><summary><strong>' . esc_html__( 'Enviar agora', 'anpa-socios' ) . '</strong></summary>';
			echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_curso_enviar"><input type="hidden" name="curso" value="' . esc_attr( $curso ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
			wp_nonce_field( 'anpa_colab_curso_enviar' );
			/* translators: %s: school year, e.g. 2026/2027 */
			echo '<p>' . esc_html( sprintf( __( 'Envía o correo do curso %s a todos os establecementos que aínda non o recibiron.', 'anpa-socios' ), $curso ) ) . '</p>';
			if ( isset( $d['pendentes'] ) ) {
				/* translators: %d: shops that have not had this course's email yet */
				echo '<p class="description">' . esc_html( sprintf( _n( 'Agora mesmo falta %d por recibilo.', 'Agora mesmo faltan %d por recibilo.', (int) $d['pendentes'], 'anpa-socios' ), (int) $d['pendentes'] ) ) . '</p>';
			}
			echo '<p><label><input type="checkbox" name="confirmo" value="1" required> ' . esc_html__( 'Si, enviar agora', 'anpa-socios' ) . '</label></p>';
			submit_button( __( 'Enviar agora', 'anpa-socios' ), 'primary', 'submit', false );
			echo '</form></details>';
		}
		echo '</div>';
		self::card_close();
	}

	/**
	 * Shop data waiting for the junta: what is public now next to what the
	 * shop proposes.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_propostas( string $post ): void {
		$pend  = ANPA_Socios_Colab_Service::propostas_pendentes();
		$horas = ANPA_Socios_Colab_DB::horas_aprobacion();
		self::card_open( __( 'Datos pendentes de aprobación', 'anpa-socios' ) . ' (' . count( $pend ) . ')' );
		if ( array() === $pend ) {
			echo '<p>' . esc_html__( 'Non hai datos de comercios pendentes.', 'anpa-socios' ) . '</p>';
			self::card_close();
			return;
		}
		$nomes = array(
			'nome'        => __( 'Nome do comercio', 'anpa-socios' ),
			'responsable' => __( 'Persoa de contacto', 'anpa-socios' ),
			'telefono'    => __( 'Teléfono', 'anpa-socios' ),
			'url_web'     => __( 'Web', 'anpa-socios' ),
			'instagram'   => __( 'Instagram', 'anpa-socios' ),
			'enderezo'    => __( 'Enderezo', 'anpa-socios' ),
			'lugar'       => __( 'Lugar', 'anpa-socios' ),
			'parroquia'   => __( 'Parroquia', 'anpa-socios' ),
			'concello'    => __( 'Concello', 'anpa-socios' ),
			'provincia'   => __( 'Provincia', 'anpa-socios' ),
			'descricion'  => __( 'Descrición', 'anpa-socios' ),
			'categoria'   => __( 'Categoría', 'anpa-socios' ),
		);
		$cats  = ANPA_Socios_Colab::categorias();
		foreach ( $pend as $c ) {
			$p = ANPA_Socios_Colab_Service::proposta( $c );
			if ( null === $p ) {
				continue;
			}
			$cando = $horas > 0 && 1 !== (int) $c['proposta_manual']
				/* translators: %s: date and time */
				? sprintf( __( 'Aprobaranse sós o %s se ninguén os revisa.', 'anpa-socios' ), wp_date( 'j/n/Y H:i', (int) $c['proposta_ts'] + $horas * 3600 ) )
				: __( 'Non se aprobarán sós: ten que revisalos a xunta.', 'anpa-socios' );
			echo '<div class="anpa-colab-item"><h3 class="anpa-ui-subhead">' . esc_html( (string) $c['nome'] ) . ' <small>(' . esc_html( (string) $c['email'] ) . ')</small></h3>';
			echo '<p>' . esc_html( $cando ) . '</p>';
			echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th></th><th>' . esc_html__( 'Agora', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Proposto', 'anpa-socios' ) . '</th></tr></thead><tbody>';
			foreach ( $nomes as $k => $etiqueta ) {
				$agora  = (string) ( $c[ $k ] ?? '' );
				$novo   = (string) ( $p['campos'][ $k ] ?? '' );
				if ( 'categoria' === $k ) {
					// A proposal sent before 1.106.0 has no category: it keeps the current one.
					$novo  = array_key_exists( $k, (array) $p['campos'] ) ? $novo : $agora;
					$agora = (string) ( $cats[ $agora ] ?? '—' );
					$novo  = (string) ( $cats[ $novo ] ?? '—' );
				}
				$estilo = $agora !== $novo ? ' class="anpa-colab-cambia"' : '';
				echo '<tr' . $estilo . '><th scope="row">' . esc_html( $etiqueta ) . '</th><td>' . nl2br( esc_html( $agora ) ) . '</td><td>' . nl2br( esc_html( $novo ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute.
			}
			$logo_agora = ANPA_Socios_Colab_Service::imaxe_url( (int) $c['logo_id'], 'thumbnail' );
			$logo_novo  = ANPA_Socios_Colab_Service::imaxe_url( (int) $p['logo_id'], 'thumbnail' );
			echo '<tr' . ( (int) $c['logo_id'] !== (int) $p['logo_id'] ? ' class="anpa-colab-cambia"' : '' ) . '><th scope="row">' . esc_html__( 'Logo', 'anpa-socios' ) . '</th><td>' . self::miniatura( $logo_agora ) . '</td><td>' . self::miniatura( $logo_novo ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() escapes.
			echo '</tbody></table></div>';
			echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_proposta"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><input type="hidden" name="enviada" value="' . (int) $c['proposta_ts'] . '">';
			wp_nonce_field( 'anpa_colab_proposta' );
			echo '<p><label>' . esc_html__( 'Motivo (se non se aproban; envíaselle ao comercio)', 'anpa-socios' ) . '<br><input type="text" name="motivo" class="large-text" maxlength="300"></label></p>';
			echo '<p><button type="submit" name="resolver" value="aprobar" class="button button-primary">' . esc_html__( 'Aprobar os datos', 'anpa-socios' ) . '</button> ';
			echo '<button type="submit" name="resolver" value="rexeitar" class="button button-link-delete">' . esc_html__( 'Non aprobar', 'anpa-socios' ) . '</button></p></form></div>';
		}
		self::card_close();
	}

	/**
	 * Offers waiting for the junta.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_pendentes( string $post ): void {
		$pend  = ANPA_Socios_Colab_Service::ofertas( ANPA_Socios_Colab::PENDENTE );
		$horas = ANPA_Socios_Colab_DB::horas_aprobacion();
		self::card_open( __( 'Ofertas pendentes de aprobación', 'anpa-socios' ) . ' (' . count( $pend ) . ')' );
		if ( array() === $pend ) {
			echo '<p>' . esc_html__( 'Non hai ofertas pendentes.', 'anpa-socios' ) . '</p>';
			self::card_close();
			return;
		}
		foreach ( $pend as $o ) {
			$cando = $horas > 0 && 1 !== (int) ( $o['so_manual'] ?? 0 )
				/* translators: %s: date and time */
				? sprintf( __( 'Aprobarase soa o %s se ninguén a revisa.', 'anpa-socios' ), wp_date( 'j/n/Y H:i', (int) $o['enviada_ts'] + $horas * 3600 ) )
				: ( $horas > 0
					? __( 'Non se aprobará soa (a este comercio non se lle aprobou unha oferta hai pouco): ten que aprobala a xunta.', 'anpa-socios' )
					: __( 'Non estará en vigor ata que a aprobes.', 'anpa-socios' ) );
			$imaxe = ANPA_Socios_Colab_Service::imaxe_url( (int) $o['imaxe_id'], 'thumbnail' );
			echo '<div class="anpa-colab-item">';
			if ( '' !== $imaxe ) {
				echo '<img class="anpa-colab-imaxe-dta" src="' . esc_url( $imaxe ) . '" alt="">';
			}
			echo '<h3 class="anpa-ui-subhead">' . esc_html( (string) $o['titulo'] ) . ' — ' . esc_html( self::vantaxe( $o ) ) . '</h3>';
			echo '<p><strong>' . esc_html( (string) $o['comercio_nome'] ) . '</strong> · ' . esc_html( $cando ) . '</p>';
			echo '<p>' . nl2br( esc_html( (string) $o['descricion'] ) ) . '</p>';
			if ( '' !== (string) $o['condicions'] ) {
				echo '<p><em>' . nl2br( esc_html( (string) $o['condicions'] ) ) . '</em></p>';
			}
			echo '<p>' . esc_html( self::vixencia( $o ) ) . ' · ' . esc_html( 1 === (int) $o['acumulable'] ? __( 'Acumulable con outras ofertas', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' ) ) . ' · ' . esc_html( ANPA_Socios_Colab_Page::texto_usos( (int) $o['usos_familia'], (string) ( $o['usos_periodo'] ?? 'total' ) ) ) . ( '' === $imaxe ? ' · ' . esc_html__( 'Sen imaxe (usarase o logo do comercio)', 'anpa-socios' ) : '' ) . '</p>';
			echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_oferta"><input type="hidden" name="id" value="' . (int) $o['id'] . '"><input type="hidden" name="enviada" value="' . (int) $o['enviada_ts'] . '">';
			wp_nonce_field( 'anpa_colab_oferta' );
			echo '<p><label>' . esc_html__( 'Motivo (se non se aproba; envíaselle ao comercio)', 'anpa-socios' ) . '<br><input type="text" name="motivo" class="large-text" maxlength="300"></label></p>';
			echo '<p><button type="submit" name="resolver" value="aprobar" class="button button-primary">' . esc_html__( 'Aprobar', 'anpa-socios' ) . '</button> ';
			echo '<button type="submit" name="resolver" value="rexeitar" class="button button-link-delete">' . esc_html__( 'Non aprobar', 'anpa-socios' ) . '</button></p></form></div>';
		}
		self::card_close();
	}

	/**
	 * 1.120.0: the changes shops sent to offers in force, field by field
	 * (now → proposed). The offer stays in force as it is until they are
	 * approved. Approving or not acts only on the version shown.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_cambios_pendentes( string $post ): void {
		$pend = ANPA_Socios_Colab_Service::edicions_pendentes();
		if ( array() === $pend ) {
			return; // Nothing to show: no extra heading while there are none.
		}
		$horas  = ANPA_Socios_Colab_DB::horas_aprobacion();
		$nomes  = array(
			'titulo'       => __( 'Título', 'anpa-socios' ),
			'tipo'         => __( 'Tipo de vantaxe', 'anpa-socios' ),
			'desconto'     => __( 'Vantaxe', 'anpa-socios' ),
			'descricion'   => __( 'Descrición', 'anpa-socios' ),
			'condicions'   => __( 'Condicións', 'anpa-socios' ),
			'valida_dende' => __( 'Válida dende', 'anpa-socios' ),
			'valida_ata'   => __( 'Válida ata', 'anpa-socios' ),
			'usos'         => __( 'Límite de usos', 'anpa-socios' ),
			'acumulable'   => __( 'Acumulable', 'anpa-socios' ),
		);
		$tipos  = self::tipos_vantaxe();
		$valor  = static function ( string $k, array $f ) use ( $tipos ): string {
			switch ( $k ) {
				case 'tipo':
					return (string) ( $tipos[ (string) $f['tipo'] ] ?? $f['tipo'] );
				case 'valida_dende':
				case 'valida_ata':
					return '' !== (string) $f[ $k ] ? wp_date( 'j/n/Y', strtotime( (string) $f[ $k ] . ' 12:00:00' ) ) : '—';
				case 'usos':
					return ANPA_Socios_Colab_Page::texto_usos( (int) $f['usos_familia'], (string) $f['usos_periodo'] );
				case 'acumulable':
					return 1 === (int) $f['acumulable'] ? __( 'Si', 'anpa-socios' ) : __( 'Non', 'anpa-socios' );
				default:
					return (string) ( $f[ $k ] ?? '' );
			}
		};
		self::card_open( __( 'Cambios pendentes de aprobación', 'anpa-socios' ) . ' (' . count( $pend ) . ')' );
		echo '<p class="description anpa-ui-help">' . esc_html__( 'Vantaxes en vigor que o establecemento cambiou. Mentres non se aproban, as familias seguen véndoas como estaban. Ao aprobar, os cambios pasan a ser a vantaxe en vigor (a mesma vantaxe, cos mesmos usos: aprobar non renova os usos e o límite novo cóntase sobre os xa feitos). Se non se aproban, o establecemento recibe o motivo e a vantaxe segue como estaba.', 'anpa-socios' ) . '</p>';
		foreach ( $pend as $o ) {
			$e = ANPA_Socios_Colab_Service::edicion( $o );
			if ( null === $e ) {
				continue;
			}
			$agora = ANPA_Socios_Colab::campos_edicion( $o );
			$novo  = $e['campos'];
			$cando = $horas > 0 && 1 !== (int) ( $o['edicion_manual'] ?? 0 )
				/* translators: %s: date and time */
				? sprintf( __( 'Aprobaranse sós o %s se ninguén os revisa.', 'anpa-socios' ), wp_date( 'j/n/Y H:i', (int) $o['edicion_ts'] + $horas * 3600 ) )
				: __( 'Non se aprobarán sós: ten que revisalos a xunta.', 'anpa-socios' );
			echo '<div class="anpa-colab-item"><h3 class="anpa-ui-subhead">' . esc_html( (string) $o['titulo'] ) . ' <small>(' . esc_html( (string) $o['comercio_nome'] ) . ')</small></h3>';
			echo '<p>' . esc_html( $cando ) . '</p>';
			echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th></th><th>' . esc_html__( 'Agora (en vigor)', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Cambios propostos', 'anpa-socios' ) . '</th></tr></thead><tbody>';
			foreach ( $nomes as $k => $etiqueta ) {
				$a      = $valor( $k, $agora );
				$d      = $valor( $k, $novo );
				$estilo = $a !== $d ? ' class="anpa-colab-cambia"' : '';
				echo '<tr' . $estilo . '><th scope="row">' . esc_html( $etiqueta ) . '</th><td>' . nl2br( esc_html( $a ) ) . '</td><td>' . nl2br( esc_html( $d ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute.
			}
			$img_agora = ANPA_Socios_Colab_Service::imaxe_url( (int) $agora['imaxe_id'], 'thumbnail' );
			$img_novo  = ANPA_Socios_Colab_Service::imaxe_url( (int) $novo['imaxe_id'], 'thumbnail' );
			echo '<tr' . ( (int) $agora['imaxe_id'] !== (int) $novo['imaxe_id'] ? ' class="anpa-colab-cambia"' : '' ) . '><th scope="row">' . esc_html__( 'Imaxe', 'anpa-socios' ) . '</th><td>' . ( '' !== $img_agora ? self::miniatura( $img_agora ) : esc_html__( 'O logo do comercio', 'anpa-socios' ) ) . '</td><td>' . ( '' !== $img_novo ? self::miniatura( $img_novo ) : esc_html__( 'O logo do comercio', 'anpa-socios' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() escapes.
			echo '</tbody></table></div>';
			echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_oferta"><input type="hidden" name="id" value="' . (int) $o['id'] . '"><input type="hidden" name="enviada" value="' . (int) $o['edicion_ts'] . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
			wp_nonce_field( 'anpa_colab_oferta' );
			echo '<p><label>' . esc_html__( 'Motivo (se non se aproban; envíaselle ao comercio)', 'anpa-socios' ) . '<br><input type="text" name="motivo" class="large-text" maxlength="300"></label></p>';
			echo '<p><button type="submit" name="resolver" value="aprobar_cambios" class="button button-primary">' . esc_html__( 'Aprobar os cambios', 'anpa-socios' ) . '</button> ';
			echo '<button type="submit" name="resolver" value="rexeitar_cambios" class="button button-link-delete">' . esc_html__( 'Non aprobar os cambios', 'anpa-socios' ) . '</button></p></form></div>';
		}
		self::card_close();
	}

	/**
	 * Shops: list and the add / edit form (name and login email only).
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_comercios( string $post ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$editar = isset( $_GET['editar'] ) ? (int) wp_unslash( $_GET['editar'] ) : 0;
		self::card_open( __( 'Comercios', 'anpa-socios' ) );
		$lista = ANPA_Socios_Colab_Service::comercios();
		$cats  = ANPA_Socios_Colab::categorias();
		// 1.109.0: the agreement each shop accepted (ANPA_Socios_Colab_Captacion_Admin).
		$acordo = class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) && ANPA_Socios_Colab_Captacion_Admin::disponible();
		if ( array() !== $lista ) {
			// 1.109.0: the removal form that came back with an error, if any.
			$baixa_form = get_transient( 'anpa_colab_baixa_form_' . get_current_user_id() );
			if ( is_array( $baixa_form ) ) {
				delete_transient( 'anpa_colab_baixa_form_' . get_current_user_id() );
			} else {
				$baixa_form = array();
			}
			echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table" data-colab-taboa><thead><tr><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Categoría', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Correo de acceso', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Datos', 'anpa-socios' ) . '</th>' . ( $acordo ? '<th>' . esc_html__( 'Acordo', 'anpa-socios' ) . '</th>' : '' ) . '<th>' . esc_html__( 'Estado', 'anpa-socios' ) . '</th><th data-sen-orde></th></tr></thead><tbody>';
			foreach ( $lista as $c ) {
				// 1.109.0: active or not, and how and why it left, from the service.
				$col    = ANPA_Socios_Colab_Service::colaboracion( $c );
				$activo = ! empty( $col['activa'] );
				$datos  = (int) $c['proposta_ts'] > 0
					? __( 'Pendentes de aprobación', 'anpa-socios' )
					: ( 1 === (int) $c['cubertos'] ? __( 'Aprobados', 'anpa-socios' ) : __( 'Aínda sen enviar', 'anpa-socios' ) );
				$cat    = (string) ( $cats[ (string) ( $c['categoria'] ?? '' ) ] ?? '—' );
				$ts     = (int) ( $col['baixa_ts'] ?? 0 );
				$estado = self::texto_estado( $col, ANPA_Socios_Colab::motivos_baixa(), $ts > 0 ? wp_date( 'j/n/Y', $ts ) : '' );
				// Badge: active → ok; left by the junta or by itself → baixa (err); ended → caducada (err); unknown → neutral.
				$slug_estado = $activo ? 'activo' : ( in_array( (string) ( $col['baixa_tipo'] ?? '' ), array( 'xunta', 'propia' ), true ) ? 'baixa' : ( 'remate' === (string) ( $col['baixa_tipo'] ?? '' ) ? 'caducada' : 'desactivado' ) );
				echo '<tr id="colab-comercio-' . (int) $c['id'] . '"><td>' . self::miniatura( ANPA_Socios_Colab_Service::imaxe_url( (int) $c['logo_id'], 'thumbnail' ), 32 ) . self::editar_imaxe( (int) $c['logo_id'] ) . ' <strong>' . esc_html( (string) $c['nome'] ) . '</strong></td><td>' . esc_html( $cat ) . '</td><td>' . esc_html( (string) $c['email'] ) . '</td><td>' . esc_html( $datos ) . '</td>' . ( $acordo ? '<td>' . ANPA_Socios_Colab_Captacion_Admin::celda_acordo( $c, $post ) . '</td>' : '' ) . '<td>' . self::badge( $estado['estado'], $slug_estado ) . ( '' !== $estado['motivo'] ? '<br><small>' . esc_html( $estado['motivo'] ) . '</small>' : '' ) . '</td><td class="anpa-ui-table__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura(), editar_imaxe(), badge() and celda_acordo() escape.
				echo '<a class="button button-small" href="' . esc_url( add_query_arg( 'editar', (int) $c['id'], self::url( 'establecementos' ) ) ) . '#colab-comercio">' . esc_html__( 'Editar', 'anpa-socios' ) . '</a> ';
				if ( $activo ) {
					self::render_baixa_form( $post, (int) $c['id'], (int) ( $baixa_form['id'] ?? 0 ) === (int) $c['id'] ? $baixa_form : array() );
				} else {
					self::render_reactivar_form( $post, (int) $c['id'], 'xunta' === (string) ( $col['baixa_tipo'] ?? '' ) );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		self::card_close();

		$c     = $editar > 0 ? ANPA_Socios_Colab_Service::comercio( $editar ) : null;
		$garda = get_transient( 'anpa_colab_form_' . get_current_user_id() );
		$erros = array();
		if ( is_array( $garda ) ) {
			delete_transient( 'anpa_colab_form_' . get_current_user_id() );
			$c     = array_merge( is_array( $c ) ? $c : array(), (array) $garda['datos'] );
			$erros = (array) $garda['erros'];
		}
		$v = static function ( string $k ) use ( $c ): string {
			return is_array( $c ) ? (string) ( $c[ $k ] ?? '' ) : '';
		};
		self::card_open( $editar > 0 ? __( 'Editar comercio', 'anpa-socios' ) : __( 'Engadir comercio', 'anpa-socios' ), 'colab-comercio' );
		echo '<p class="description">' . esc_html__( 'Só o nome, o correo de acceso, a categoría e o enderezo. O comercio entra no seu panel con ese correo (recibe un código en cada acceso, sen contrasinal) e enche alí os seus datos e o seu logo, que revisades antes de publicalos.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . $post . '" enctype="multipart/form-data"><input type="hidden" name="action" value="anpa_colab_comercio"><input type="hidden" name="id" value="' . (int) $editar . '">';
		wp_nonce_field( 'anpa_colab_comercio' );
		echo '<table class="form-table" role="presentation"><tbody>';
		$campos = array(
			'nome'  => array( __( 'Nome do comercio', 'anpa-socios' ), 'text', 120 ),
			'email' => array( __( 'Correo de acceso', 'anpa-socios' ), 'email', 190 ),
		);
		foreach ( $campos as $k => $def ) {
			echo '<tr><th scope="row"><label for="colab-' . esc_attr( $k ) . '">' . esc_html( $def[0] ) . '</label></th><td><input type="' . esc_attr( $def[1] ) . '" id="colab-' . esc_attr( $k ) . '" name="comercio[' . esc_attr( $k ) . ']" value="' . esc_attr( $v( $k ) ) . '" class="regular-text" maxlength="' . (int) $def[2] . '" required>';
			if ( isset( $erros[ $k ] ) ) {
				echo '<p class="anpa-ui-danger-text">' . esc_html( (string) $erros[ $k ] ) . '</p>';
			}
			echo '</td></tr>';
		}
		// 1.106.0: the category the public list groups the shops by.
		echo '<tr><th scope="row"><label for="colab-categoria">' . esc_html__( 'Categoría', 'anpa-socios' ) . '</label></th><td><select id="colab-categoria" name="comercio[categoria]"><option value="">' . esc_html__( 'Sen categoría', 'anpa-socios' ) . '</option>';
		foreach ( $cats as $slug => $nome ) {
			echo '<option value="' . esc_attr( (string) $slug ) . '"' . selected( $v( 'categoria' ), (string) $slug, false ) . '>' . esc_html( (string) $nome ) . '</option>';
		}
		echo '</select>';
		if ( isset( $erros['categoria'] ) ) {
			echo '<p class="anpa-ui-danger-text">' . esc_html( (string) $erros['categoria'] ) . '</p>';
		}
		echo '</td></tr>';
		// 1.123.0: the address: street, lugar, parroquia, concello and provincia (the ANPA's while empty).
		if ( class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) ) {
			echo ANPA_Socios_Colab_Captacion_Admin::filas_enderezo( 'comercio', 'colab', is_array( $c ) ? $c : array(), $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filas_enderezo() escapes.
		}
		// 1.109.0: the last day of the collaboration (empty = no end date).
		$erro_ata = isset( $erros['colabora_ata'] ) ? (string) $erros['colabora_ata'] : '';
		echo '<tr><th scope="row"><label for="colab-colabora-ata">' . esc_html__( 'Colabora ata (opcional)', 'anpa-socios' ) . '</label></th><td><input type="date" id="colab-colabora-ata" name="comercio[colabora_ata]" value="' . esc_attr( ANPA_Socios_Colab::data( $v( 'colabora_ata' ) ) ) . '" aria-describedby="colab-colabora-ata-axuda' . ( '' !== $erro_ata ? ' colab-colabora-ata-erro' : '' ) . '"' . ( '' !== $erro_ata ? ' aria-invalid="true"' : '' ) . '>';
		echo '<p class="description" id="colab-colabora-ata-axuda">' . esc_html__( 'Baleiro quere dicir sen data de fin. Ao pasar ese día, o establecemento sae da Rede só.', 'anpa-socios' ) . '</p>';
		if ( '' !== $erro_ata ) {
			echo '<p id="colab-colabora-ata-erro" class="anpa-ui-danger-text">' . esc_html( $erro_ata ) . '</p>';
		}
		echo '</td></tr>';
		// 1.123.0: the shop's logo, with «Editar imaxe» (the shop re-uploads it in its panel).
		if ( $editar > 0 && is_array( $c ) && (int) ( $c['logo_id'] ?? 0 ) > 0 ) {
			echo '<tr><th scope="row">' . esc_html__( 'Logo', 'anpa-socios' ) . '</th><td>' . self::miniatura( ANPA_Socios_Colab_Service::imaxe_url( (int) $c['logo_id'], 'thumbnail' ), 120 ) . self::editar_imaxe( (int) $c['logo_id'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() and editar_imaxe() escape.
		}
		// 1.121.0: what of its contact the shop shows to the families (the shop
		// sets it in its panel; the junta can too). Only for an existing shop.
		if ( $editar > 0 && is_array( $c ) ) {
			$etiquetas = array(
				'publicar_telefono' => __( 'Amosar o teléfono ás familias', 'anpa-socios' ),
				'publicar_enderezo' => __( 'Amosar o enderezo ás familias', 'anpa-socios' ),
				'publicar_email'    => __( 'Amosar o correo ás familias', 'anpa-socios' ),
			);
			echo '<tr><th scope="row">' . esc_html__( 'Que ven as familias', 'anpa-socios' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Que ven as familias', 'anpa-socios' ) . '</legend><input type="hidden" name="comercio[publicar_form]" value="1">';
			foreach ( $etiquetas as $k => $etiqueta ) {
				echo '<label class="anpa-colab-bloque-l"><input type="checkbox" name="comercio[' . esc_attr( $k ) . ']" value="1"' . checked( 1 === (int) ( $c[ $k ] ?? 0 ), true, false ) . '> ' . esc_html( $etiqueta ) . '</label>';
			}
			echo '<p class="description">' . esc_html__( 'Vense no botón de contacto do establecemento (páxina de establecementos, carné e publicación). O establecemento cámbiao no seu panel. A web e o Instagram vense sempre que os teña.', 'anpa-socios' ) . '</p></fieldset></td></tr>';
		}
		echo '</tbody></table>';
		// 1.109.0: the agreement signed on paper, only while one is published and
		// this shop has not accepted any version yet.
		if ( class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) && self::acordo_papel_aplica( $editar ) ) {
			$papel = is_array( $garda ) && isset( $garda['acordo'] ) && is_array( $garda['acordo'] ) ? $garda['acordo'] : array();
			echo ANPA_Socios_Colab_Captacion_Admin::fieldset_acordo_papel( $papel, array_filter( array( 'persoa' => (string) ( $erros['acordo_persoa'] ?? '' ), 'data' => (string) ( $erros['acordo_data'] ?? '' ), 'ligazon' => (string) ( $erros['acordo_ligazon'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fieldset_acordo_papel() escapes.
		}
		// 1.119.0: a new shop gets the welcome email unless the box is unticked.
		if ( $editar <= 0 && class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) ) {
			echo ANPA_Socios_Colab_Captacion_Admin::casa_benvida(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- casa_benvida() escapes.
		}
		submit_button( $editar > 0 ? __( 'Gardar comercio', 'anpa-socios' ) : __( 'Engadir comercio', 'anpa-socios' ), 'primary', 'submit', false );
		echo '</form>';
		self::card_close();
	}

	/**
	 * 1.109.0: the «Estado» cell of a shop in words: «Activo» (with its end
	 * date when it has one), or how it left with the date, and the reason
	 * underneath (shortened). A shop switched off before 1.109.0 has no type:
	 * «Desactivado».
	 *
	 * @param  array<string,mixed>  $col        ANPA_Socios_Colab_Service::colaboracion().
	 * @param  array<string,string> $motivos    ANPA_Socios_Colab::motivos_baixa().
	 * @param  string               $data_baixa Day it left, already formatted ('' = unknown).
	 * @return array{estado:string,motivo:string} Plain text (escaped when printed).
	 */
	private static function texto_estado( array $col, array $motivos, string $data_baixa ): array {
		if ( ! empty( $col['activa'] ) ) {
			$ata = ANPA_Socios_Colab::data( $col['ata'] ?? '' );
			if ( '' === $ata ) {
				return array( 'estado' => __( 'Activo', 'anpa-socios' ), 'motivo' => '' );
			}

			/* translators: %s: last day of the collaboration (d/m/Y) */
			return array( 'estado' => sprintf( __( 'Activo · ata o %s', 'anpa-socios' ), substr( $ata, 8, 2 ) . '/' . substr( $ata, 5, 2 ) . '/' . substr( $ata, 0, 4 ) ), 'motivo' => '' );
		}
		$tipos = array(
			'xunta'  => __( 'Baixa pola xunta', 'anpa-socios' ),
			'propia' => __( 'Baixa propia', 'anpa-socios' ),
			'remate' => __( 'Colaboración rematada', 'anpa-socios' ),
		);
		$tipo  = (string) ( $col['baixa_tipo'] ?? '' );
		if ( ! isset( $tipos[ $tipo ] ) ) {
			return array( 'estado' => __( 'Desactivado', 'anpa-socios' ), 'motivo' => '' );
		}
		$estado = $tipos[ $tipo ] . ( '' !== $data_baixa ? ' · ' . $data_baixa : '' );
		if ( 'remate' === $tipo ) {
			return array( 'estado' => $estado, 'motivo' => '' );
		}
		$slug     = (string) ( $col['baixa_motivo'] ?? '' );
		$etiqueta = trim( (string) ( $col['baixa_motivo_texto'] ?? '' ) );
		if ( '' === $etiqueta ) {
			$etiqueta = (string) ( $motivos[ $slug ] ?? '' );
		}
		$texto  = trim( (string) ( $col['baixa_texto'] ?? '' ) );
		$motivo = '' !== $etiqueta && '' !== $texto && $etiqueta !== $texto ? $etiqueta . ': ' . $texto : ( '' !== $texto ? $texto : $etiqueta );

		return array( 'estado' => $estado, 'motivo' => self::curto( $motivo, 120 ) );
	}

	/**
	 * 1.109.0: «Dar de baixa» of one active shop, folded (no JavaScript): a
	 * reason from the list (required) and a text (required for «Outro motivo»).
	 *
	 * @param  string              $post  Escaped admin-post URL.
	 * @param  int                 $id    Shop id.
	 * @param  array<string,mixed> $garda What came back after an error (datos, erros), or empty.
	 * @return void
	 */
	private static function render_baixa_form( string $post, int $id, array $garda ): void {
		$datos  = (array) ( $garda['datos'] ?? array() );
		$erros  = (array) ( $garda['erros'] ?? array() );
		$motivo = (string) ( $datos['motivo'] ?? '' );
		$base   = 'colab-baixa-' . $id;
		$erro   = static function ( string $k ) use ( $erros, $base ): string {
			return isset( $erros[ $k ] ) ? '<p id="' . esc_attr( $base . '-' . $k . '-erro' ) . '" class="anpa-ui-danger-text anpa-colab-estreita">' . esc_html( (string) $erros[ $k ] ) . '</p>' : '';
		};
		$attrs  = static function ( string $k, string $describedby = '' ) use ( $erros, $base ): string {
			$ids = trim( $describedby . ( isset( $erros[ $k ] ) ? ' ' . $base . '-' . $k . '-erro' : '' ) );
			return ( '' !== $ids ? ' aria-describedby="' . esc_attr( $ids ) . '"' : '' ) . ( isset( $erros[ $k ] ) ? ' aria-invalid="true"' : '' );
		};
		echo '<details class="anpa-colab-baixa"' . ( array() !== $garda ? ' open' : '' ) . '><summary>' . esc_html__( 'Dar de baixa', 'anpa-socios' ) . '</summary>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_comercio_baixa"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_comercio_baixa' );
		echo '<p class="anpa-colab-estreita"><label for="' . esc_attr( $base . '-motivo' ) . '">' . esc_html__( 'Motivo', 'anpa-socios' ) . '</label><br><select id="' . esc_attr( $base . '-motivo' ) . '" name="motivo" required' . $attrs( 'motivo' ) . '><option value="">' . esc_html__( 'Escolle o motivo', 'anpa-socios' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs() escapes.
		foreach ( ANPA_Socios_Colab::motivos_baixa() as $slug => $etiqueta ) {
			echo '<option value="' . esc_attr( (string) $slug ) . '"' . selected( $motivo, (string) $slug, false ) . '>' . esc_html( (string) $etiqueta ) . '</option>';
		}
		echo '</select></p>' . $erro( 'motivo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<p class="anpa-colab-estreita"><label for="' . esc_attr( $base . '-texto' ) . '">' . esc_html__( 'Explicación', 'anpa-socios' ) . '</label><br><textarea id="' . esc_attr( $base . '-texto' ) . '" name="texto" rows="3" class="large-text" maxlength="' . (int) ANPA_Socios_Colab::BAIXA_TEXTO_MAX . '"' . $attrs( 'texto', $base . '-texto-axuda' ) . '>' . esc_textarea( (string) ( $datos['texto'] ?? '' ) ) . '</textarea></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs() escapes.
		echo '<p class="description anpa-colab-estreita" id="' . esc_attr( $base . '-texto-axuda' ) . '">' . esc_html__( 'Obrigatorio se escolles “Outro motivo”. Envíase ao establecemento.', 'anpa-socios' ) . '</p>' . $erro( 'texto' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<p class="anpa-colab-estreita"><strong>' . esc_html__( 'O establecemento recibirá un correo co motivo e as súas vantaxes deixarán de estar dispoñibles.', 'anpa-socios' ) . '</strong></p>';
		echo '<p class="anpa-colab-estreita"><button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Dar de baixa', 'anpa-socios' ) . '</button></p></form></details>';
	}

	/**
	 * 1.109.0: «Reactivar» of a shop that is not active. The junta decides, so
	 * nothing more is asked; a shop the junta removed gets a reminder note.
	 *
	 * @param  string $post      Escaped admin-post URL.
	 * @param  int    $id        Shop id.
	 * @param  bool   $pola_xunta Whether the junta removed it.
	 * @return void
	 */
	private static function render_reactivar_form( string $post, int $id, bool $pola_xunta ): void {
		echo '<form method="post" action="' . $post . '" class="anpa-colab-inline"><input type="hidden" name="action" value="anpa_colab_comercio_reactivar"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_comercio_reactivar' );
		echo '<button type="submit" class="button button-small">' . esc_html__( 'Reactivar', 'anpa-socios' ) . '</button></form>';
		if ( $pola_xunta ) {
			echo '<p class="description anpa-colab-estreita">' . esc_html__( 'Dado de baixa pola xunta: non recibe os correos automáticos de comezo de curso.', 'anpa-socios' ) . '</p>';
		}
	}

	/**
	 * 1.109.0: a text on one line, cut to a length with «…» when longer.
	 *
	 * @param  string $t   Text.
	 * @param  int    $max Characters.
	 * @return string
	 */
	private static function curto( string $t, int $max ): string {
		$t   = trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $t ) : strlen( $t );
		if ( $len <= $max ) {
			return $t;
		}

		return rtrim( function_exists( 'mb_substr' ) ? mb_substr( $t, 0, $max - 1 ) : substr( $t, 0, $max - 1 ) ) . '…';
	}

	/**
	 * Every offer, with the option to withdraw the approved ones.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_oferta_editar( string $post ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which offer to show.
		$id = isset( $_GET['oferta'] ) ? (int) wp_unslash( $_GET['oferta'] ) : 0;
		if ( $id <= 0 ) {
			return;
		}
		$o = null;
		foreach ( ANPA_Socios_Colab_Service::ofertas() as $fila ) {
			if ( (int) $fila['id'] === $id ) {
				$o = $fila;
				break;
			}
		}
		if ( null === $o ) {
			return;
		}
		$viva = ANPA_Socios_Colab::APROBADA === (string) $o['estado'];
		self::card_open( $viva ? __( 'Corrixir a oferta', 'anpa-socios' ) : __( 'Recuperar a oferta', 'anpa-socios' ), 'colab-oferta-editar' );
		echo '<p>' . esc_html( (string) $o['comercio_nome'] ) . ' · ' . esc_html( ANPA_Socios_Colab::etiqueta_estado( (string) $o['estado'], (int) $o['publicada_ts'] > 0 ) ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Ao gardar, a oferta queda aprobada e en vigor ao momento (mentres as datas o permitan) e avísase ao comercio. Se aínda non se anunciou, anunciarase na seguinte publicación. Para que unha oferta caducada volva estar en vigor, cambia ou borra a data de fin.', 'anpa-socios' ) . '</p>';
		if ( (int) $o['imaxe_id'] > 0 ) {
			echo '<p>' . self::miniatura( ANPA_Socios_Colab_Service::imaxe_url( (int) $o['imaxe_id'], 'thumbnail' ), 96 ) . self::editar_imaxe( (int) $o['imaxe_id'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() and editar_imaxe() escape.
		}
		// 1.106.0: after a failed save, what was typed and each error.
		$erros = array();
		$garda = get_transient( 'anpa_colab_oferta_form_' . get_current_user_id() );
		if ( is_array( $garda ) && (int) ( $garda['id'] ?? 0 ) === $id ) {
			delete_transient( 'anpa_colab_oferta_form_' . get_current_user_id() );
			$o     = array_merge( $o, (array) ( $garda['datos'] ?? array() ) );
			$erros = (array) ( $garda['erros'] ?? array() );
		}
		$erro  = static function ( string $k ) use ( $erros ): string {
			return isset( $erros[ $k ] ) ? '<p class="anpa-ui-danger-text">' . esc_html( (string) $erros[ $k ] ) . '</p>' : '';
		};
		$tipo  = in_array( (string) ( $o['tipo'] ?? '' ), ANPA_Socios_Colab::TIPOS, true ) ? (string) $o['tipo'] : 'outra';
		$valor = (float) ( $o['valor'] ?? 0 );
		$valor = $valor > 0 ? rtrim( rtrim( number_format( $valor, 2, '.', '' ), '0' ), '.' ) : '';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_oferta_editar"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_oferta_editar' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="colab-of-titulo">' . esc_html__( 'Título', 'anpa-socios' ) . '</label></th><td><input type="text" id="colab-of-titulo" name="oferta[titulo]" class="regular-text" maxlength="80" required value="' . esc_attr( (string) $o['titulo'] ) . '">' . $erro( 'titulo' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<tr><th scope="row"><label for="colab-of-tipo">' . esc_html__( 'Tipo de vantaxe', 'anpa-socios' ) . '</label></th><td><select id="colab-of-tipo" name="oferta[tipo]">';
		foreach ( self::tipos_vantaxe() as $k => $etiqueta ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $tipo, $k, false ) . '>' . esc_html( $etiqueta ) . '</option>';
		}
		echo '</select>' . $erro( 'tipo' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<tr><th scope="row"><label for="colab-of-valor">' . esc_html__( 'Valor', 'anpa-socios' ) . '</label></th><td><input type="number" id="colab-of-valor" name="oferta[valor]" min="0" max="9999.99" step="0.01" class="small-text" value="' . esc_attr( $valor ) . '"><p class="description">' . esc_html__( 'Para «Porcentaxe de desconto» (de 1 a 100), «Desconto en euros» e «Prezo especial» (en euros). O texto da vantaxe xérase só.', 'anpa-socios' ) . '</p>' . $erro( 'valor' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<tr><th scope="row"><label for="colab-of-desconto">' . esc_html__( 'Texto da vantaxe', 'anpa-socios' ) . '</label></th><td><input type="text" id="colab-of-desconto" name="oferta[desconto]" class="regular-text" maxlength="60" value="' . esc_attr( (string) $o['desconto'] ) . '"><p class="description">' . esc_html__( 'Só para «Agasallo» e «Outra vantaxe» (por exemplo «2x1» ou «Envío gratis»). Nos outros tipos substitúese polo texto xerado.', 'anpa-socios' ) . '</p>' . $erro( 'desconto' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<tr><th scope="row"><label for="colab-of-descricion">' . esc_html__( 'Descrición breve', 'anpa-socios' ) . '</label></th><td><textarea id="colab-of-descricion" name="oferta[descricion]" rows="3" class="large-text" maxlength="300" required>' . esc_textarea( (string) $o['descricion'] ) . '</textarea>' . $erro( 'descricion' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<tr><th scope="row"><label for="colab-of-condicions">' . esc_html__( 'Condicións', 'anpa-socios' ) . '</label></th><td><textarea id="colab-of-condicions" name="oferta[condicions]" rows="2" class="large-text" maxlength="300">' . esc_textarea( (string) $o['condicions'] ) . '</textarea></td></tr>';
		$data = static function ( $v ): string {
			$v = (string) $v;
			return ( '' === $v || '0000-00-00' === $v ) ? '' : $v;
		};
		echo '<tr><th scope="row">' . esc_html__( 'Vixencia', 'anpa-socios' ) . '</th><td><label>' . esc_html__( 'Dende', 'anpa-socios' ) . ' <input type="date" name="oferta[valida_dende]" value="' . esc_attr( $data( $o['valida_dende'] ) ) . '"></label> <label>' . esc_html__( 'ata', 'anpa-socios' ) . ' <input type="date" name="oferta[valida_ata]" value="' . esc_attr( $data( $o['valida_ata'] ) ) . '"></label><p class="description">' . esc_html__( 'Sen datas, a oferta non ten fin ata que se retire.', 'anpa-socios' ) . '</p>' . $erro( 'valida_dende' ) . $erro( 'valida_ata' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '<tr><th scope="row"><label for="colab-of-acumulable">' . esc_html__( 'Acumulable con outras ofertas', 'anpa-socios' ) . '</label></th><td><select id="colab-of-acumulable" name="oferta[acumulable]"><option value="0"' . selected( (int) $o['acumulable'], 0, false ) . '>' . esc_html__( 'Non', 'anpa-socios' ) . '</option><option value="1"' . selected( (int) $o['acumulable'], 1, false ) . '>' . esc_html__( 'Si', 'anpa-socios' ) . '</option></select></td></tr>';
		// 1.106.0: «Sen límite» first and by default; a limit is chosen on
		// purpose, one a day or a number in total (see limite_usos()).
		$usos = max( 0, min( ANPA_Socios_Colab::MAX_USOS_FAMILIA, (int) ( $o['usos_familia'] ?? 0 ) ) );
		$modo = $usos <= 0 ? 'sen' : ( 'dia' === (string) ( $o['usos_periodo'] ?? 'total' ) ? 'dia' : 'total' );
		echo '<tr><th scope="row">' . esc_html__( 'Límite de usos', 'anpa-socios' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Límite de usos', 'anpa-socios' ) . '</legend>';
		echo '<label><input type="radio" name="oferta[usos_modo]" value="sen"' . checked( $modo, 'sen', false ) . '> ' . esc_html__( 'Sen límite', 'anpa-socios' ) . '</label><br>';
		echo '<label><input type="radio" name="oferta[usos_modo]" value="dia"' . checked( $modo, 'dia', false ) . '> ' . esc_html__( 'Un uso ao día por familia', 'anpa-socios' ) . '</label><br>';
		echo '<label><input type="radio" name="oferta[usos_modo]" value="total"' . checked( $modo, 'total', false ) . '> ' . esc_html__( 'Un número en total', 'anpa-socios' ) . '</label> ';
		echo '<label for="colab-of-usos" class="screen-reader-text">' . esc_html__( 'Usos por familia en total', 'anpa-socios' ) . '</label><select id="colab-of-usos" name="oferta[usos_familia]">';
		$numero = 'total' === $modo ? $usos : 1;
		for ( $n = 1; $n <= ANPA_Socios_Colab::MAX_USOS_FAMILIA; $n++ ) {
			/* translators: %d: uses per family */
			echo '<option value="' . (int) $n . '"' . selected( $numero, $n, false ) . '>' . esc_html( sprintf( _n( '%d uso por familia', '%d usos por familia', $n, 'anpa-socios' ), $n ) ) . '</option>';
		}
		echo '</select></fieldset><p class="description">' . esc_html__( 'Sen límite: a familia pode usala cantas veces queira e non se rexistran usos. Cun límite (un uso ao día ou un número en total), o comercio aplica a vantaxe na caixa e cóntanse os usos de cada familia.', 'anpa-socios' ) . '</p>' . $erro( 'usos_familia' ) . $erro( 'usos_periodo' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $erro() escapes.
		echo '</tbody></table>';
		submit_button( $viva ? __( 'Gardar a oferta', 'anpa-socios' ) : __( 'Gardar e recuperar a oferta', 'anpa-socios' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( self::url( 'vantaxes' ) ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></form>';
		self::card_close();
	}

	/**
	 * Every offer, with what the junta can do with each.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_ofertas( string $post ): void {
		$todas = ANPA_Socios_Colab_Service::ofertas();
		$usos  = ANPA_Socios_Colab_Service::usos();
		$hoxe  = current_time( 'Y-m-d' );
		self::card_open( __( 'Todas as ofertas', 'anpa-socios' ) );
		echo '<p class="description">' . esc_html__( 'A xunta pode corrixir calquera oferta, retirala da web ou recuperar unha retirada, non aprobada ou caducada.', 'anpa-socios' ) . '</p>';
		if ( array() === $todas ) {
			echo '<p>' . esc_html__( 'Aínda non hai ofertas.', 'anpa-socios' ) . '</p>';
			self::card_close();
			return;
		}
		self::render_renovar( $post, $todas );
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table" data-colab-taboa><thead><tr><th data-sen-orde></th><th>' . esc_html__( 'Oferta', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Estado', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Vixencia', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Condicións de uso', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Resolta por', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Usos (30 días / total)', 'anpa-socios' ) . '</th><th data-sen-orde></th></tr></thead><tbody>';
		foreach ( $todas as $o ) {
			$u         = $usos[ (int) $o['id'] ] ?? array( 'total' => 0, 'mes' => 0 );
			$por       = (string) $o['resolta_por'];
			$por       = 'auto' === $por ? __( 'Automática', 'anpa-socios' ) : ( 'comercio' === $por ? __( 'O comercio', 'anpa-socios' ) : $por );
			$publicada = (int) $o['publicada_ts'] > 0;
			$estado    = ANPA_Socios_Colab::etiqueta_estado( (string) $o['estado'], $publicada );
			$anuncio   = '';
			if ( ANPA_Socios_Colab::APROBADA === (string) $o['estado'] ) {
				// 1.106.0: approved = in force at once; publicada_ts only says
				// whether a publication already announced it.
				if ( ! ANPA_Socios_Colab::vixente( (string) $o['valida_dende'], (string) $o['valida_ata'], $hoxe ) ) {
					$estado .= ' — ' . __( 'fóra de datas', 'anpa-socios' );
				}
				/* translators: %s: date */
				$anuncio = $publicada ? sprintf( __( 'Anunciada o %s', 'anpa-socios' ), wp_date( 'j/n/Y', (int) $o['publicada_ts'] ) ) : __( 'Pendente de anunciar', 'anpa-socios' );
				// 1.120.0: the shop sent changes; this version stays in force meanwhile.
				if ( (int) ( $o['edicion_ts'] ?? 0 ) > 0 ) {
					$estado .= ' · ' . __( 'cambios pendentes de aprobación', 'anpa-socios' );
				}
			}
			$limite = (int) $o['usos_familia'] > 0;
			$imaxe = ANPA_Socios_Colab_Service::imaxe_url( (int) $o['imaxe_id'], 'thumbnail' );
			$imaxe_id = (int) $o['imaxe_id'];
			if ( '' === $imaxe ) {
				$imaxe    = ANPA_Socios_Colab_Service::imaxe_url( (int) ( $o['comercio_logo_id'] ?? 0 ), 'thumbnail' );
				$imaxe_id = (int) ( $o['comercio_logo_id'] ?? 0 );
			}
			echo '<tr><td>' . self::miniatura( $imaxe, 40 ) . ( '' !== $imaxe ? self::editar_imaxe( $imaxe_id ) : '' ) . '</td><td><strong>' . esc_html( (string) $o['titulo'] ) . '</strong><br>' . esc_html( self::vantaxe( $o ) ) . '</td><td>' . esc_html( (string) $o['comercio_nome'] ) . '</td><td>' . self::badge( $estado, (string) $o['estado'] ) . ( '' !== $anuncio ? '<br><small>' . esc_html( $anuncio ) . '</small>' : '' ) . '</td><td data-orde="' . esc_attr( (string) $o['valida_dende'] ) . '">' . esc_html( self::vixencia( $o ) ) . '</td><td>' . esc_html( ANPA_Socios_Colab_Page::texto_usos( (int) $o['usos_familia'], (string) ( $o['usos_periodo'] ?? 'total' ) ) ) . '<br>' . esc_html( 1 === (int) $o['acumulable'] ? __( 'Acumulable', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' ) ) . '</td><td>' . esc_html( $por ) . '</td><td data-orde="' . (int) $u['total'] . '">' . (int) $u['mes'] . ' / ' . (int) $u['total'] . '</td><td class="anpa-ui-table__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() and badge() escape.
			if ( ANPA_Socios_Colab::APROBADA === (string) $o['estado'] ) {
				echo '<form method="post" action="' . $post . '" class="anpa-colab-inline"><input type="hidden" name="action" value="anpa_colab_oferta"><input type="hidden" name="id" value="' . (int) $o['id'] . '">';
				wp_nonce_field( 'anpa_colab_oferta' );
				echo '<button type="submit" name="resolver" value="retirar" class="button button-small button-link-delete">' . esc_html__( 'Retirar da web', 'anpa-socios' ) . '</button></form> ';
			}
			if ( ANPA_Socios_Colab::PENDENTE !== (string) $o['estado'] ) {
				echo '<a class="button button-small" href="' . esc_url( add_query_arg( 'oferta', (int) $o['id'], self::url( 'vantaxes' ) ) . '#colab-oferta-editar' ) . '">' . esc_html( ANPA_Socios_Colab::APROBADA === (string) $o['estado'] ? __( 'Corrixir', 'anpa-socios' ) : __( 'Recuperar', 'anpa-socios' ) ) . '</a> ';
			}
			if ( $limite ) {
				// 1.106.0: a confirmation step first (no JavaScript).
				echo '<a class="button button-small" href="' . esc_url( add_query_arg( 'renovar', (int) $o['id'], self::url( 'vantaxes' ) ) . '#colab-renovar' ) . '">' . esc_html__( 'Renovar usos', 'anpa-socios' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html__( 'Un uso é unha oferta cun límite por familia aplicada por un comercio na súa caixa ao carné dunha familia socia. As ofertas sen límite non rexistran usos. O detalle por familia só se ve en «Usos e consultas».', 'anpa-socios' ) . '</p>';
		self::card_close();
	}

	/**
	 * 1.106.0: the confirmation box of «Renovar usos», above every offer.
	 *
	 * @param  string                         $post  Escaped admin-post URL.
	 * @param  array<int,array<string,mixed>> $todas Every offer.
	 * @return void
	 */
	private static function render_renovar( string $post, array $todas ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which offer to confirm.
		$id = isset( $_GET['renovar'] ) ? absint( wp_unslash( $_GET['renovar'] ) ) : 0;
		if ( $id <= 0 ) {
			return;
		}
		foreach ( $todas as $o ) {
			if ( (int) $o['id'] !== $id || (int) $o['usos_familia'] <= 0 ) {
				continue;
			}
			echo '<div id="colab-renovar" class="notice notice-warning inline"><p><strong>';
			/* translators: 1: offer title, 2: shop name */
			echo esc_html( sprintf( __( 'Renovar os usos de «%1$s» (%2$s)?', 'anpa-socios' ), (string) $o['titulo'], (string) $o['comercio_nome'] ) );
			echo '</strong></p><p>' . esc_html__( 'As familias que xa a usaron poderán usala de novo. Non se borra o historial.', 'anpa-socios' ) . ' ' . esc_html( ANPA_Socios_Colab_Page::texto_usos( (int) $o['usos_familia'], (string) ( $o['usos_periodo'] ?? 'total' ) ) ) . '</p>';
			echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_renovar_usos"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
			wp_nonce_field( 'anpa_colab_renovar_usos' );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Si, renovar os usos', 'anpa-socios' ) . '</button> <a class="button" href="' . esc_url( self::url( 'vantaxes' ) ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></p></form></div>';
			return;
		}
	}

	/**
	 * A small image, or a dash.
	 *
	 * @param  string $url  Image URL ('' = none).
	 * @param  int    $lado Max side in pixels.
	 * @return string Escaped HTML.
	 */
	/**
	 * 1.123.0: «Editar imaxe» — a link to the attachment's own WordPress image
	 * editor (crop, scale, rotate), only for the colab admin and only when
	 * there is an image. The editor keeps the attachment id (and so its colab
	 * meta) and the lists read the current file, so the thumbnail updates.
	 *
	 * @param  int $id Attachment id (0 = none).
	 * @return string Escaped HTML ('' = no action).
	 */
	public static function editar_imaxe( int $id ): string {
		if ( $id <= 0 || ! current_user_can( self::CAP ) ) {
			return '';
		}

		// The way back is the screen the board came from (form, list), never an outside address.
		$volver = (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passed through esc_url/wp_validate_redirect.
		$href   = admin_url( 'post.php?post=' . $id . '&action=edit&image-editor' );
		if ( '' !== $volver ) {
			$href = add_query_arg( 'anpa_volver', rawurlencode( $volver ), $href );
		}

		return '<br><a class="button-link anpa-colab-editar-imaxe" href="' . esc_url( $href ) . '">' . esc_html__( 'Editar imaxe', 'anpa-socios' ) . '</a>';
	}

	/**
	 * 1.123.0: on the attachment screen of a colab image, a way back to
	 * Colaboradores (the native editor has none).
	 */
	public static function aviso_editor_imaxe(): void {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which attachment is open.
		$id = isset( $_GET['post'] ) ? (int) wp_unslash( $_GET['post'] ) : 0;
		if ( 'post.php' !== $pagenow || $id <= 0 || ! current_user_can( self::CAP ) || '' === (string) get_post_meta( $id, ANPA_Socios_Colab_Service::META_COMERCIO, true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only return address, validated below.
		$volver = isset( $_GET['anpa_volver'] ) ? rawurldecode( (string) wp_unslash( $_GET['anpa_volver'] ) ) : '';
		// Only a path on this site (no host, no «//»), and only a Colaboradores screen.
		$volver = ( 0 === strpos( $volver, '/' ) && 0 !== strpos( $volver, '//' ) ) ? (string) wp_validate_redirect( $volver, '' ) : '';
		if ( '' === $volver || false === strpos( $volver, 'page=anpa-socios-colab' ) ) {
			$volver = self::url( 'establecementos' );
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Imaxe dos colaboradores.', 'anpa-socios' ) . ' <a href="' . esc_url( $volver ) . '">' . esc_html__( 'Volver a Colaboradores', 'anpa-socios' ) . '</a></p></div>';
	}

	private static function miniatura( string $url, int $lado = 96 ): string {
		if ( '' === $url ) {
			return '—';
		}

		return '<img src="' . esc_url( $url ) . '" alt="" style="max-width:' . (int) $lado . 'px;max-height:' . (int) $lado . 'px" class="anpa-colab-mini">';
	}

	/**
	 * Validity dates of an offer in words.
	 *
	 * @param  array<string,mixed> $o Offer row.
	 * @return string
	 */
	private static function vixencia( array $o ): string {
		$d = (string) ( $o['valida_dende'] ?? '' );
		$a = (string) ( $o['valida_ata'] ?? '' );
		$f = static function ( string $x ): string {
			return ( '' === $x || '0000-00-00' === $x ) ? '' : date_i18n( 'j/n/Y', (int) strtotime( $x ) );
		};
		if ( '' === $f( $d ) && '' === $f( $a ) ) {
			return __( 'Sen data de fin', 'anpa-socios' );
		}
		if ( '' === $f( $a ) ) {
			/* translators: %s: date */
			return sprintf( __( 'Dende o %s', 'anpa-socios' ), $f( $d ) );
		}
		if ( '' === $f( $d ) ) {
			/* translators: %s: date */
			return sprintf( __( 'Ata o %s', 'anpa-socios' ), $f( $a ) );
		}
		/* translators: 1: start date, 2: end date */
		return sprintf( __( 'Do %1$s ao %2$s', 'anpa-socios' ), $f( $d ), $f( $a ) );
	}

	/**
	 * 1.106.0: the advantage of an offer as people read it.
	 *
	 * @param  array<string,mixed> $o Offer row.
	 * @return string
	 */
	private static function vantaxe( array $o ): string {
		$tipo = (string) ( $o['tipo'] ?? '' );
		if ( ! in_array( $tipo, ANPA_Socios_Colab::TIPOS, true ) ) {
			return (string) ( $o['desconto'] ?? '' );
		}

		return ANPA_Socios_Colab::etiqueta_vantaxe( $tipo, (float) ( $o['valor'] ?? 0 ), (string) ( $o['desconto'] ?? '' ) );
	}

	/**
	 * 1.106.0: kinds of advantage for the junta's form.
	 *
	 * @return array<string,string> Kind => label.
	 */
	private static function tipos_vantaxe(): array {
		$m   = array(
			'porcentaxe' => __( 'Porcentaxe de desconto', 'anpa-socios' ),
			'euros'      => __( 'Desconto en euros', 'anpa-socios' ),
			'prezo'      => __( 'Prezo especial', 'anpa-socios' ),
			'agasallo'   => __( 'Agasallo', 'anpa-socios' ),
			'outra'      => __( 'Outra vantaxe', 'anpa-socios' ),
		);
		$out = array();
		foreach ( ANPA_Socios_Colab::TIPOS as $k ) {
			$out[ $k ] = $m[ $k ] ?? $k;
		}

		return $out;
	}

	// ── Usos e consultas (1.106.0) ────────────────────────────────────

	/**
	 * Labels of a card check row.
	 *
	 * @param  string $campo 'tipo', 'resultado' or 'orixe'.
	 * @param  string $valor Stored value.
	 * @return string
	 */
	private static function etiqueta_consulta( string $campo, string $valor ): string {
		$m = array(
			'tipo'      => array(
				'consulta' => __( 'Consulta do carné (posible uso)', 'anpa-socios' ),
				'uso'      => __( 'Uso aplicado', 'anpa-socios' ),
				'desfeito' => __( 'Uso desfeito', 'anpa-socios' ),
			),
			'resultado' => array(
				'valida'     => __( 'Carné válido', 'anpa-socios' ),
				'non_valida' => __( 'Carné non válido', 'anpa-socios' ),
			),
			'orixe'     => array(
				'publica' => __( 'Sen identificar o comercio', 'anpa-socios' ),
				'caixa'   => __( 'Caixa do comercio', 'anpa-socios' ),
			),
		);

		return (string) ( $m[ $campo ][ $valor ] ?? $valor );
	}

	/**
	 * Shop of a card check row ('' or 0 = not identified).
	 *
	 * @param  array<string,mixed> $c Row.
	 * @return string
	 */
	private static function nome_comercio( array $c ): string {
		$nome = (string) ( $c['comercio_nome'] ?? '' );

		return ( (int) ( $c['comercio_id'] ?? 0 ) <= 0 || '' === $nome ) ? __( 'Sen identificar', 'anpa-socios' ) : $nome;
	}

	/**
	 * Adult names of a family, read once per request.
	 *
	 * @param  int $familia_id Family id.
	 * @return array<int,string>
	 */
	private static function nomes( int $familia_id ): array {
		static $cache = array();
		if ( ! isset( $cache[ $familia_id ] ) ) {
			$cache[ $familia_id ] = $familia_id > 0 ? ANPA_Socios_Colab_Service::nomes_familia( $familia_id ) : array();
		}

		return $cache[ $familia_id ];
	}

	/**
	 * Read of the members table (admin only): the family an email belongs to,
	 * to filter the log by it. Returns the family id only, never more.
	 *
	 * @param  string $email Email typed by the admin.
	 * @return int Family id (0 = none).
	 */
	private static function familia_por_email( string $email ): int {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only, one prepared value.
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(NULLIF(familia_id, 0), id) FROM ' . ANPA_Socios_DB::tabela_socios() . " WHERE email = %s AND rol <> 'master' ORDER BY id ASC LIMIT 1", $email ) );

		return max( 0, (int) $id );
	}

	/**
	 * Filters of the log from the query string, cleaned and whitelisted.
	 *
	 * @return array{filtros:array<string,int|string>,args:array<string,int|string>,dende:string,ata:string,dende_ts:int,ata_ts:int,familia_txt:string,baleiro:bool}
	 */
	private static function filtros_consultas(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters (the CSV checks its own nonce).
		$g = static function ( string $k ): string {
			return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $k ] ) ) : '';
		};
		// phpcs:enable
		$hoxe  = wp_date( 'Y-m-d' );
		$ata   = ANPA_Socios_Colab::data( $g( 'ata' ) );
		$ata   = '' !== $ata ? $ata : $hoxe;
		$dende = ANPA_Socios_Colab::data( $g( 'dende' ) );
		$dende = '' !== $dende ? $dende : wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS );
		if ( $dende > $ata ) {
			list( $dende, $ata ) = array( $ata, $dende );
		}
		$tz       = wp_timezone();
		$dende_ts = ( new DateTimeImmutable( $dende . ' 00:00:00', $tz ) )->getTimestamp();
		$ata_ts   = ( new DateTimeImmutable( $ata . ' 23:59:59', $tz ) )->getTimestamp();

		$filtros = array( 'dende_ts' => $dende_ts, 'ata_ts' => $ata_ts );
		$args    = array( 'vista' => 'consultas', 'dende' => $dende, 'ata' => $ata );
		$baleiro = false;

		// Family: its number, or an email the admin types (resolved here; links
		// carry the number, never the email).
		$familia_txt = $g( 'familia' );
		$familia     = 0;
		if ( '' !== $familia_txt ) {
			if ( 1 === preg_match( '/^\d{1,10}$/', $familia_txt ) ) {
				$familia = absint( $familia_txt );
			} elseif ( false !== strpos( $familia_txt, '@' ) ) {
				$familia_txt = sanitize_email( $familia_txt );
				$familia     = self::familia_por_email( $familia_txt );
			}
			$baleiro = $familia <= 0; // A family that does not exist: nothing to show.
		}
		if ( $familia > 0 ) {
			$filtros['familia_id'] = $familia;
			$args['familia']       = $familia;
		}
		$comercio = absint( $g( 'comercio' ) );
		if ( $comercio > 0 ) {
			$filtros['comercio_id'] = $comercio;
			$args['comercio']       = $comercio;
		}
		$tipo = sanitize_key( $g( 'tipo' ) );
		if ( in_array( $tipo, array( 'consulta', 'uso', 'desfeito' ), true ) ) {
			$filtros['tipo'] = $tipo;
			$args['tipo']    = $tipo;
		}
		$resultado = sanitize_key( $g( 'resultado' ) );
		if ( in_array( $resultado, array( 'valida', 'non_valida' ), true ) ) {
			$filtros['resultado'] = $resultado;
			$args['resultado']    = $resultado;
		}

		return array(
			'filtros'     => $filtros,
			'args'        => $args,
			'dende'       => $dende,
			'ata'         => $ata,
			'dende_ts'    => $dende_ts,
			'ata_ts'      => $ata_ts,
			'familia_txt' => $familia_txt,
			'baleiro'     => $baleiro,
		);
	}

	/**
	 * The «Usos e consultas» view: statistics of the period, filters, the log
	 * and its CSV. Only the admin sees it (same capability as the page).
	 *
	 * @return void
	 */
	private static function render_consultas(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$f    = self::filtros_consultas();
		$base = add_query_arg( $f['args'], ANPA_Socios_Colab_Service::admin_url() );

		self::card_open( __( 'Usos e consultas', 'anpa-socios' ) );
		echo '<p class="description anpa-ui-help">' . esc_html__( 'Cada vez que se consulta un carné queda gardado coa súa familia, para ter estatísticas e para revisar posibles erros. Só a administración ve este rexistro. Unha consulta do carné é un posible uso dun desconto, non un uso confirmado: o comercio pode consultar o carné sen aplicar ningunha vantaxe. As vantaxes sen límite nunca se rexistran como usos.', 'anpa-socios' ) . '</p>';

		// ── Filters ────────────────────────────────────────────────────
		// Sent by POST and turned into a clean URL by handle_consultas_filtrar():
		// an email typed here must never end up in a URL (server logs, history).
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="anpa-colab-filtros">';
		echo '<input type="hidden" name="action" value="anpa_colab_consultas_filtrar">';
		wp_nonce_field( 'anpa_colab_consultas_filtrar' );
		echo '<label>' . esc_html__( 'Dende', 'anpa-socios' ) . ' <input type="date" name="dende" value="' . esc_attr( $f['dende'] ) . '"></label> ';
		echo '<label>' . esc_html__( 'ata', 'anpa-socios' ) . ' <input type="date" name="ata" value="' . esc_attr( $f['ata'] ) . '"></label> ';
		echo '<label>' . esc_html__( 'Familia', 'anpa-socios' ) . ' <input type="text" name="familia" class="regular-text anpa-colab-familia" maxlength="190" placeholder="' . esc_attr__( 'Nº de familia ou correo', 'anpa-socios' ) . '" value="' . esc_attr( $f['familia_txt'] ) . '"></label> ';
		$comercio = (int) ( $f['filtros']['comercio_id'] ?? 0 );
		echo '<label>' . esc_html__( 'Comercio', 'anpa-socios' ) . ' <select name="comercio"><option value="0">' . esc_html__( 'Todos', 'anpa-socios' ) . '</option>';
		foreach ( ANPA_Socios_Colab_Service::comercios() as $c ) {
			echo '<option value="' . (int) $c['id'] . '"' . selected( $comercio, (int) $c['id'], false ) . '>' . esc_html( (string) $c['nome'] ) . '</option>';
		}
		echo '</select></label> ';
		$tipo = (string) ( $f['filtros']['tipo'] ?? '' );
		echo '<label>' . esc_html__( 'Tipo', 'anpa-socios' ) . ' <select name="tipo"><option value="">' . esc_html__( 'Todos', 'anpa-socios' ) . '</option>';
		foreach ( array( 'consulta', 'uso', 'desfeito' ) as $k ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $tipo, $k, false ) . '>' . esc_html( self::etiqueta_consulta( 'tipo', $k ) ) . '</option>';
		}
		echo '</select></label> ';
		$resultado = (string) ( $f['filtros']['resultado'] ?? '' );
		echo '<label>' . esc_html__( 'Resultado', 'anpa-socios' ) . ' <select name="resultado"><option value="">' . esc_html__( 'Todos', 'anpa-socios' ) . '</option>';
		foreach ( array( 'valida', 'non_valida' ) as $k ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $resultado, $k, false ) . '>' . esc_html( self::etiqueta_consulta( 'resultado', $k ) ) . '</option>';
		}
		echo '</select></label> ';
		submit_button( __( 'Filtrar', 'anpa-socios' ), 'secondary', '', false );
		echo ' <a class="button-link" href="' . esc_url( add_query_arg( 'vista', 'consultas', ANPA_Socios_Colab_Service::admin_url() ) ) . '">' . esc_html__( 'Quitar os filtros', 'anpa-socios' ) . '</a>';
		echo '</form>';

		// ── Summary of the period ──────────────────────────────────────
		$e = ANPA_Socios_Colab_Service::estatisticas_consultas( $f['dende_ts'], $f['ata_ts'] );
		/* translators: 1: start date, 2: end date */
		echo '<h3 class="anpa-ui-subhead">' . esc_html( sprintf( __( 'Resumo do %1$s ao %2$s', 'anpa-socios' ), wp_date( 'j/n/Y', $f['dende_ts'] ), wp_date( 'j/n/Y', $f['ata_ts'] ) ) ) . '</h3>';
		$cifras = array(
			__( 'Consultas do carné', 'anpa-socios' )         => (int) ( $e['consultas'] ?? 0 ),
			__( 'Delas, co carné válido', 'anpa-socios' )     => (int) ( $e['validas'] ?? 0 ),
			__( 'Delas, co carné non válido', 'anpa-socios' ) => (int) ( $e['non_validas'] ?? 0 ),
			__( 'Usos aplicados', 'anpa-socios' )             => (int) ( $e['usos'] ?? 0 ),
			__( 'Usos desfeitos', 'anpa-socios' )             => (int) ( $e['desfeitos'] ?? 0 ),
			__( 'Familias distintas', 'anpa-socios' )         => (int) ( $e['familias'] ?? 0 ),
		);
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table anpa-colab-kv"><tbody>';
		foreach ( $cifras as $etiqueta => $n ) {
			echo '<tr><th scope="row">' . esc_html( $etiqueta ) . '</th><td class="anpa-ui-num">' . (int) $n . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$por_comercio = is_array( $e['por_comercio'] ?? null ) ? $e['por_comercio'] : array();
		if ( array() !== $por_comercio ) {
			echo '<h3 class="anpa-ui-subhead">' . esc_html__( 'Por comercio', 'anpa-socios' ) . '</h3><div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th class="anpa-ui-num">' . esc_html__( 'Consultas do carné', 'anpa-socios' ) . '</th><th class="anpa-ui-num">' . esc_html__( 'Usos aplicados', 'anpa-socios' ) . '</th></tr></thead><tbody>';
			foreach ( $por_comercio as $p ) {
				$p = (array) $p;
				echo '<tr><td>' . esc_html( self::nome_comercio( array( 'comercio_id' => $p['comercio_id'] ?? 0, 'comercio_nome' => $p['nome'] ?? '' ) ) ) . '</td><td class="anpa-ui-num">' . (int) ( $p['consultas'] ?? 0 ) . '</td><td class="anpa-ui-num">' . (int) ( $p['usos'] ?? 0 ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}

		// ── The log ────────────────────────────────────────────────────
		echo '<h3 class="anpa-ui-subhead">' . esc_html__( 'Rexistro', 'anpa-socios' ) . '</h3>';
		if ( $f['baleiro'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Non se atopou ningunha familia con ese número ou correo.', 'anpa-socios' ) . '</p></div>';
			self::card_close();
			return;
		}
		$total   = ANPA_Socios_Colab_Service::consultas_total( $f['filtros'] );
		$paxinas = max( 1, (int) ceil( $total / self::CONSULTAS_PAXINA ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$paxina = isset( $_GET['paxina'] ) ? absint( wp_unslash( $_GET['paxina'] ) ) : 1;
		$paxina = max( 1, min( $paxinas, $paxina ) );
		$filas  = $total > 0 ? ANPA_Socios_Colab_Service::consultas( $f['filtros'], self::CONSULTAS_PAXINA, ( $paxina - 1 ) * self::CONSULTAS_PAXINA ) : array();

		// 1.120.0: the confirmation of «Anular este uso», above the log.
		self::render_anular_uso( $f['args'], $base );

		$csv = wp_nonce_url( add_query_arg( array_merge( $f['args'], array( 'action' => 'anpa_colab_consultas_csv' ) ), admin_url( 'admin-post.php' ) ), 'anpa_colab_consultas_csv' );
		/* translators: %d: number of rows */
		echo '<p>' . esc_html( sprintf( _n( '%d rexistro co filtro actual.', '%d rexistros co filtro actual.', $total, 'anpa-socios' ), $total ) ) . ' ';
		if ( $total > 0 ) {
			echo '<a class="button" href="' . esc_url( $csv ) . '">' . esc_html__( 'Descargar CSV', 'anpa-socios' ) . '</a>';
			if ( $total > self::CONSULTAS_CSV_MAX ) {
				/* translators: %d: most rows in the file */
				echo ' <span class="description">' . esc_html( sprintf( __( 'O ficheiro leva só os %d máis recentes: acurta o período para ver o resto.', 'anpa-socios' ), self::CONSULTAS_CSV_MAX ) ) . '</span>';
			}
		}
		echo '</p>';
		if ( array() === $filas ) {
			echo '<p>' . esc_html__( 'Non hai consultas nin usos con este filtro.', 'anpa-socios' ) . '</p>';
			self::card_close();
			return;
		}

		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th>' . esc_html__( 'Data e hora', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Familia', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Vantaxe', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Tipo', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Resultado', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Orixe', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Estado do uso', 'anpa-socios' ) . '</th></tr></thead><tbody>';
		foreach ( $filas as $c ) {
			$c       = (array) $c;
			$familia = (int) ( $c['familia_id'] ?? 0 );
			if ( $familia > 0 ) {
				$nomes = self::nomes( $familia );
				/* translators: %d: family number */
				$num   = sprintf( __( 'familia nº %d', 'anpa-socios' ), $familia );
				$celda = ( array() !== $nomes ? esc_html( implode( ' / ', $nomes ) ) . '<br>' : '' )
					. '<a href="' . esc_url( add_query_arg( array( 'familia' => $familia, 'paxina' => false ), $base ) ) . '">' . esc_html( $num ) . '</a>';
			} else {
				$celda = '<em>' . esc_html__( 'Código non recoñecido', 'anpa-socios' ) . '</em>';
			}
			$valida = 'valida' === (string) ( $c['resultado'] ?? '' );
			echo '<tr><td>' . esc_html( wp_date( 'j/n/Y H:i', (int) ( $c['creado_ts'] ?? 0 ) ) ) . '</td><td>' . $celda . '</td><td>' . esc_html( self::nome_comercio( $c ) ) . '</td><td>' . esc_html( '' !== (string) ( $c['oferta_titulo'] ?? '' ) ? (string) $c['oferta_titulo'] : '—' ) . '</td><td>' . esc_html( self::etiqueta_consulta( 'tipo', (string) ( $c['tipo'] ?? '' ) ) ) . '</td><td>' . self::badge( self::etiqueta_consulta( 'resultado', (string) ( $c['resultado'] ?? '' ) ), $valida ? 'activo' : 'rexeitada' ) . '</td><td>' . esc_html( self::etiqueta_consulta( 'orixe', (string) ( $c['orixe'] ?? '' ) ) ) . '</td><td>' . self::celda_uso( $c, $base ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $celda, badge() and celda_uso() are built from escaped parts.
		}
		echo '</tbody></table></div>';

		if ( $paxinas > 1 ) {
			echo '<p class="tablenav-pages anpa-ui-mt-sm">';
			if ( $paxina > 1 ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( 'paxina', $paxina - 1, $base ) ) . '">' . esc_html__( '« Anterior', 'anpa-socios' ) . '</a> ';
			}
			/* translators: 1: current page, 2: number of pages */
			echo '<span>' . esc_html( sprintf( __( 'Páxina %1$d de %2$d', 'anpa-socios' ), $paxina, $paxinas ) ) . '</span>';
			if ( $paxina < $paxinas ) {
				echo ' <a class="button" href="' . esc_url( add_query_arg( 'paxina', $paxina + 1, $base ) ) . '">' . esc_html__( 'Seguinte »', 'anpa-socios' ) . '</a>';
			}
			echo '</p>';
		}
		self::card_close();
	}

	/**
	 * 1.120.0: the state of the use a 'uso' row of the log is about, with
	 * «Anular este uso» while it still counts.
	 *
	 * @param  array<string,mixed> $c    Log row (ANPA_Socios_Colab_Service::consultas()).
	 * @param  string              $base Unescaped URL of the log with the current filters.
	 * @return string Escaped HTML.
	 */
	private static function celda_uso( array $c, string $base ): string {
		$uso = (int) ( $c['uso_id'] ?? 0 );
		if ( 'uso' !== (string) ( $c['tipo'] ?? '' ) || $uso <= 0 ) {
			return '—';
		}
		switch ( (string) ( $c['uso_estado'] ?? '' ) ) {
			case 'activo':
				return self::badge( __( 'Conta', 'anpa-socios' ), 'activo' ) . ' <a class="button button-small button-link-delete" href="' . esc_url( add_query_arg( 'anular', $uso, $base ) . '#colab-anular-uso' ) . '">' . esc_html__( 'Anular este uso', 'anpa-socios' ) . '</a>';
			case 'anulado':
				/* translators: 1: who, 2: date and time */
				return esc_html( sprintf( __( 'Anulado por %1$s o %2$s', 'anpa-socios' ), (string) ( $c['anulado_por'] ?? '' ), wp_date( 'j/n/Y H:i', (int) ( $c['anulado_ts'] ?? 0 ) ) ) );
			case 'desfeito':
				return esc_html__( 'Desfeito na caixa', 'anpa-socios' );
		}

		return '—';
	}

	/**
	 * 1.120.0: the confirmation box of «Anular este uso» (no JavaScript).
	 *
	 * @param  array<string,mixed> $args Current filters (vista, dende, ata, familia, comercio...).
	 * @param  string              $base Unescaped URL of the log with the current filters.
	 * @return void
	 */
	private static function render_anular_uso( array $args, string $base ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which use to confirm.
		$id = isset( $_GET['anular'] ) ? absint( wp_unslash( $_GET['anular'] ) ) : 0;
		if ( $id <= 0 ) {
			return;
		}
		$u = ANPA_Socios_Colab_Service::uso( $id );
		if ( null === $u || (int) $u['desfeito_ts'] > 0 ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Non se fixo nada: ese uso xa estaba desfeito ou anulado, ou non existe.', 'anpa-socios' ) . '</p></div>';
			return;
		}
		$volta = remove_query_arg( 'anular', $base );
		echo '<div id="colab-anular-uso" class="notice notice-warning inline"><p><strong>';
		/* translators: 1: offer title, 2: shop name, 3: family number, 4: date and time */
		echo esc_html( sprintf( __( 'Anular o uso de «%1$s» (%2$s) da familia nº %3$d do %4$s?', 'anpa-socios' ), '' !== $u['oferta_titulo'] ? $u['oferta_titulo'] : '—', self::nome_comercio( $u ), (int) $u['familia_id'], wp_date( 'j/n/Y H:i', (int) $u['creado_ts'] ) ) );
		echo '</strong></p><p>' . esc_html__( 'A familia recupera ese uso. O uso non se borra: queda no rexistro como anulado, con quen o anulou e cando.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="anpa_colab_anular_uso"><input type="hidden" name="uso" value="' . (int) $id . '">';
		wp_nonce_field( 'anpa_colab_anular_uso' );
		foreach ( array( 'dende', 'ata', 'familia', 'comercio' ) as $k ) {
			if ( isset( $args[ $k ] ) && '' !== (string) $args[ $k ] ) {
				echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $args[ $k ] ) . '">';
			}
		}
		echo '<p><label>' . esc_html__( 'Motivo (opcional)', 'anpa-socios' ) . ' <input type="text" name="motivo" class="regular-text" maxlength="300"></label></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Si, anular este uso', 'anpa-socios' ) . '</button> <a class="button" href="' . esc_url( $volta ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></p></form></div>';
	}

	/**
	 * Notice after a redirect.
	 *
	 * @return void
	 */
	private static function render_aviso(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice key.
		$k = isset( $_GET['colab_msg'] ) ? sanitize_key( wp_unslash( $_GET['colab_msg'] ) ) : '';
		$m = array(
			'axustes'               => array( 'success', __( 'Axustes gardados.', 'anpa-socios' ) ),
			'comercio'              => array( 'success', __( 'Comercio gardado.', 'anpa-socios' ) ),
			// 1.109.0: saved with its agreement signed on paper.
			'comercio_acordo'       => array( 'success', __( 'Comercio gardado e aceptación do acordo en papel rexistrada.', 'anpa-socios' ) ),
			'comercio_erro'         => array( 'error', __( 'Revisa os datos do comercio.', 'anpa-socios' ) ),
			'oferta_aprobar'        => array( 'success', __( 'Oferta aprobada: xa está en vigor e anunciarase na seguinte publicación das vantaxes. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_rexeitar'       => array( 'success', __( 'Oferta non aprobada. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_retirar'        => array( 'success', __( 'Oferta retirada da web. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_editada'        => array( 'success', __( 'Oferta gardada e aprobada. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_campos'         => array( 'error', __( 'Non se gardou: revisa os campos marcados da oferta.', 'anpa-socios' ) ),
			'usos_renovados'        => array( 'success', __( 'Usos renovados: as familias que xa a usaron poden usala de novo. O historial consérvase.', 'anpa-socios' ) ),
			'usos_non_renovados'    => array( 'error', __( 'Non se renovaron os usos: a oferta non existe ou non ten límite de usos por familia.', 'anpa-socios' ) ),
			// 1.120.0: the changes a shop sent to an offer in force, and a use cancelled by the junta.
			'oferta_aprobar_cambios'  => array( 'success', __( 'Cambios aprobados: xa son a vantaxe en vigor (cos mesmos usos). Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_rexeitar_cambios' => array( 'success', __( 'Cambios non aprobados: a vantaxe segue en vigor como estaba. Avisouse ao comercio.', 'anpa-socios' ) ),
			'uso_anulado'             => array( 'success', __( 'Uso anulado: a familia recupera ese uso. Queda anotado no rexistro quen o anulou e cando.', 'anpa-socios' ) ),
			'uso_non_anulado'         => array( 'warning', __( 'Non se fixo nada: ese uso xa estaba desfeito ou anulado, ou non existe.', 'anpa-socios' ) ),
			'oferta_xa'             => array( 'warning', __( 'Non se fixo nada: esa oferta xa estaba resolta (por outra persoa ou pola aprobación automática) ou o comercio cambiouna mentres a revisabas. Revísaa de novo.', 'anpa-socios' ) ),
			'proposta_aprobar'      => array( 'success', __( 'Datos do comercio aprobados. Avisouse ao comercio.', 'anpa-socios' ) ),
			'proposta_rexeitar'     => array( 'success', __( 'Datos do comercio non aprobados. Avisouse ao comercio.', 'anpa-socios' ) ),
			'proposta_xa'           => array( 'warning', __( 'Non se fixo nada: eses datos xa estaban resoltos ou o comercio cambiounos mentres os revisabas. Revísaos de novo.', 'anpa-socios' ) ),
			'erro'                  => array( 'error', __( 'Non se puido completar a operación.', 'anpa-socios' ) ),
			// 1.110.0: a handler refused because the module is off.
			'modulo_apagado'        => array( 'warning', __( 'Non se fixo nada: a rede de colaboradores está desactivada. Actívaa en Axustes xerais → Módulos para poder facelo.', 'anpa-socios' ) ),
			// 1.109.0: removals and reactivations of shops.
			'comercio_baixa'        => array( 'success', __( 'Establecemento dado de baixa: envióuselle un correo co motivo e as súas vantaxes deixaron de estar dispoñibles.', 'anpa-socios' ) ),
			'comercio_baixa_campos' => array( 'error', __( 'Non se deu de baixa: revisa o motivo marcado.', 'anpa-socios' ) ),
			'comercio_baixa_xa'     => array( 'warning', __( 'Non se fixo nada: ese establecemento xa estaba de baixa ou non existe.', 'anpa-socios' ) ),
			'comercio_reactivado'   => array( 'success', __( 'Establecemento reactivado: volve formar parte da Rede e avisóuselle por correo.', 'anpa-socios' ) ),
			'comercio_reactivar_xa' => array( 'warning', __( 'Non se fixo nada: ese establecemento xa estaba activo ou non existe.', 'anpa-socios' ) ),
			// 1.109.0: the course-start email to the shops.
			'curso_activado'        => array( 'success', __( 'Activado: o correo sairá só ao comezo de cada curso. Do curso que xa está en marcha non se envía nada.', 'anpa-socios' ) ),
			'curso_desactivado'     => array( 'success', __( 'Desactivado: o correo de comezo de curso non se enviará só.', 'anpa-socios' ) ),
			'curso_proba'           => array( 'success', __( 'Enviouse a proba ao teu correo.', 'anpa-socios' ) ),
			'curso_proba_erro'      => array( 'error', __( 'Non se puido enviar a proba. Revisa que a túa conta teña un correo válido.', 'anpa-socios' ) ),
			'curso_confirmar'       => array( 'warning', __( 'Non se enviou nada: marca «Si, enviar agora» para confirmar.', 'anpa-socios' ) ),
			'curso_sen_curso'       => array( 'warning', __( 'Non se enviou nada: aínda non se notificou o comezo do curso ou o curso cambiou mentres tiñas a páxina aberta. Revísao de novo.', 'anpa-socios' ) ),
		);
		// 1.109.0: a text built by a handler (a service error), kept for this user only.
		if ( 'aviso' === $k ) {
			$chave = 'anpa_colab_aviso_' . get_current_user_id();
			$a     = get_transient( $chave );
			if ( is_array( $a ) && isset( $a['texto'] ) && '' !== (string) $a['texto'] ) {
				delete_transient( $chave );
				$m['aviso'] = array( in_array( (string) ( $a['tipo'] ?? '' ), array( 'success', 'warning', 'error', 'info' ), true ) ? (string) $a['tipo'] : 'info', (string) $a['texto'] );
			}
		}
		/**
		 * 1.109.0: notices of other parts of the module (key => array( type, text )).
		 * The core ones above cannot be replaced.
		 *
		 * @param array  $avisos Extra notices.
		 * @param string $k      Key shown now.
		 */
		$m = array_merge( (array) apply_filters( 'anpa_colab_admin_avisos', array(), $k ), $m );
		if ( isset( $m[ $k ] ) && is_array( $m[ $k ] ) && isset( $m[ $k ][0], $m[ $k ][1] ) && is_scalar( $m[ $k ][0] ) && is_scalar( $m[ $k ][1] ) ) {
			echo '<div class="notice notice-' . esc_attr( $m[ $k ][0] ) . ' is-dismissible"><p>' . esc_html( $m[ $k ][1] ) . '</p></div>';
		}
	}
}
