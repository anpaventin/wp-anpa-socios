<?php
/**
 * Collaborators network (1.104.0): the junta's screen.
 *
 * One wp-admin page (ANPA → Colaboradores): the module switch, the shops,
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

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_anpa_colab_axustes', array( __CLASS__, 'handle_axustes' ) );
		add_action( 'admin_post_anpa_colab_comercio', array( __CLASS__, 'handle_comercio' ) );
		add_action( 'admin_post_anpa_colab_comercio_estado', array( __CLASS__, 'handle_comercio_estado' ) );
		add_action( 'admin_post_anpa_colab_oferta', array( __CLASS__, 'handle_oferta' ) );
		add_action( 'admin_post_anpa_colab_proposta', array( __CLASS__, 'handle_proposta' ) );
		add_action( 'admin_post_anpa_colab_oferta_editar', array( __CLASS__, 'handle_oferta_editar' ) );
		add_action( 'admin_post_anpa_colab_renovar_usos', array( __CLASS__, 'handle_renovar_usos' ) );
		add_action( 'admin_post_anpa_colab_consultas_csv', array( __CLASS__, 'handle_consultas_csv' ) );
		add_action( 'admin_post_anpa_colab_consultas_filtrar', array( __CLASS__, 'handle_consultas_filtrar' ) );
	}

	/**
	 * Submenu entry under the plugin menu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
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
	}

	/**
	 * Back to the page with a notice (PRG). 1.108.0: to the tab where the
	 * task was done, so the notice shows there.
	 *
	 * @param  string              $msg   Notice key.
	 * @param  string              $vista Tab key (see pestanas_base()).
	 * @param  array<string,mixed> $extra Extra query args.
	 * @return void
	 */
	private static function volver( string $msg, string $vista, array $extra = array() ): void {
		wp_safe_redirect( add_query_arg( array_merge( array( 'colab_msg' => $msg ), $extra ), self::url( $vista ) ) );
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
	 * Saves the module switch, the approval hours and the card logo.
	 *
	 * @return void
	 */
	public static function handle_axustes(): void {
		self::gardar( 'anpa_colab_axustes' );
		$activo = ! empty( $_POST['activo'] ) ? '1' : '0';
		$horas  = isset( $_POST['horas'] ) ? max( 0, min( 720, (int) wp_unslash( $_POST['horas'] ) ) ) : ANPA_Socios_Colab::HORAS_APROBACION;
		$logo   = isset( $_POST['logo_carne'] ) ? max( 0, (int) wp_unslash( $_POST['logo_carne'] ) ) : 0;
		if ( $logo > 0 && ! wp_attachment_is_image( $logo ) ) {
			$logo = 0;
		}
		// 1.106.0: how long the till stays open on a device, and how long the
		// card checks and uses are kept (0 = for ever).
		$caixa = isset( $_POST['caixa_horas'] ) ? max( 1, min( 720, (int) wp_unslash( $_POST['caixa_horas'] ) ) ) : ANPA_Socios_Colab_DB::caixa_horas();
		$meses = isset( $_POST['consultas_meses'] ) ? max( 0, min( 120, (int) wp_unslash( $_POST['consultas_meses'] ) ) ) : ANPA_Socios_Colab_DB::consultas_meses();
		if ( '1' === $activo ) {
			ANPA_Socios_Colab_DB::instalar();
		}
		update_option( ANPA_Socios_Colab_DB::OPTION_ACTIVO, $activo, false );
		update_option( ANPA_Socios_Colab_DB::OPTION_HORAS, $horas, false );
		update_option( ANPA_Socios_Colab_DB::OPTION_LOGO_CARNE, $logo, false );
		update_option( ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS, $caixa, false );
		update_option( ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES, $meses, false );
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'colaboradores', 'axustes', '1' === $activo ? 'colab_activado' : 'colab_desactivado' );
		ANPA_Socios_Colab_Service::limpar_cache();
		self::volver( 'axustes', 'axustes' );
	}

	/**
	 * Creates a shop or changes its name / login email. The rest of its data
	 * is the shop's own (sent as a proposal from its panel).
	 *
	 * @return void
	 */
	public static function handle_comercio(): void {
		self::gardar( 'anpa_colab_comercio' );
		$id = isset( $_POST['id'] ) ? (int) wp_unslash( $_POST['id'] ) : 0;
		$in = isset( $_POST['comercio'] ) && is_array( $_POST['comercio'] ) ? wp_unslash( $_POST['comercio'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by limpar_comercio().
		$cru = (array) $in;
		$in  = array_intersect_key( (array) $in, array( 'nome' => 1, 'email' => 1 ) );
		// 1.106.0: the category, only one of the listed ones ('' = none).
		$cat             = isset( $cru['categoria'] ) && is_scalar( $cru['categoria'] ) ? sanitize_key( (string) $cru['categoria'] ) : '';
		$in['categoria'] = array_key_exists( $cat, ANPA_Socios_Colab::categorias() ) ? $cat : '';
		$r               = ANPA_Socios_Colab::limpar_comercio( $in );
		if ( array() !== $r['erros'] ) {
			set_transient( 'anpa_colab_form_' . get_current_user_id(), array( 'datos' => $r['datos'], 'erros' => $r['erros'] ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'comercio_erro', 'establecementos', $id > 0 ? array( 'editar' => $id ) : array() );
		}
		$res = ANPA_Socios_Colab_Service::gardar_comercio( $r['datos'], $id );
		if ( is_wp_error( $res ) ) {
			set_transient( 'anpa_colab_form_' . get_current_user_id(), array( 'datos' => $r['datos'], 'erros' => array( 'email' => $res->get_error_message() ) ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'comercio_erro', 'establecementos', $id > 0 ? array( 'editar' => $id ) : array() );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'comercio_colab', (string) $res, $id > 0 ? 'update' : 'create' );
		self::volver( 'comercio', 'establecementos' );
	}

	/**
	 * Activates or deactivates a shop.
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
	 * Approves, rejects or withdraws an offer.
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
			$c = array(
				'ofertas'   => count( ANPA_Socios_Colab_Service::ofertas( ANPA_Socios_Colab::PENDENTE ) ),
				'propostas' => count( ANPA_Socios_Colab_Service::propostas_pendentes() ),
			);
		}

		return $c;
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
			$html .= ' <span aria-hidden="true">(' . (int) $n . ')</span><span class="screen-reader-text">' . esc_html( sprintf( _n( '(%d pendente)', '(%d pendentes)', $n, 'anpa-socios' ), $n ) ) . '</span>';
		}

		return $html;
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

		echo '<div class="wrap"><h1>' . esc_html__( 'Rede de colaboradores', 'anpa-socios' ) . '</h1>';
		self::render_aviso();

		echo '<nav class="nav-tab-wrapper" style="margin-bottom:12px" aria-label="' . esc_attr__( 'Seccións da rede de colaboradores', 'anpa-socios' ) . '">';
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
			echo '<div class="notice notice-warning inline" style="max-width:860px"><p><strong>' . esc_html__( 'A rede de colaboradores está desactivada.', 'anpa-socios' ) . '</strong> ' . esc_html__( 'Os comercios non poden entrar, non hai carné na área de socios e as páxinas do módulo non amosan nada.', 'anpa-socios' ) . ' <a href="' . esc_url( self::url( 'axustes' ) ) . '">' . esc_html__( 'Activala en Axustes', 'anpa-socios' ) . '</a></p></div>';
			return;
		}
		$contas  = self::contas();
		$agardan = (int) ANPA_Socios_Colab_Service::pendentes_de_saida();

		echo '<h2>' . esc_html__( 'Pendente para a xunta', 'anpa-socios' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:860px"><tbody>';
		$filas = array(
			array( __( 'Ofertas pendentes de aprobación', 'anpa-socios' ), (int) $contas['ofertas'], '', 'vantaxes', __( 'Revisar en Vantaxes', 'anpa-socios' ) ),
			array( __( 'Datos de comercios pendentes de aprobación', 'anpa-socios' ), (int) $contas['propostas'], '', 'establecementos', __( 'Revisar en Establecementos', 'anpa-socios' ) ),
			array( __( 'Vantaxes aprobadas pendentes de anunciar', 'anpa-socios' ), $agardan, self::texto_difusion(), 'difusion', __( 'Ir a Difusión', 'anpa-socios' ) ),
		);
		foreach ( $filas as $f ) {
			echo '<tr><th scope="row">' . esc_html( $f[0] ) . '</th><td style="text-align:right"><strong>' . (int) $f[1] . '</strong></td><td>' . ( '' !== $f[2] ? esc_html( $f[2] ) : '' ) . '</td><td><a href="' . esc_url( self::url( $f[3] ) ) . '">' . esc_html( $f[4] ) . '</a></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		}
		echo '</tbody></table>';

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

		echo '<h2>' . esc_html__( 'A rede en cifras', 'anpa-socios' ) . '</h2>';
		$cifras = array(
			array( __( 'Comercios activos', 'anpa-socios' ), $activos, 'establecementos' ),
			array( __( 'Vantaxes en vigor', 'anpa-socios' ), $en_vigor, 'vantaxes' ),
			array( __( 'Consultas do carné (últimos 30 días)', 'anpa-socios' ), (int) ( $e['consultas'] ?? 0 ), 'consultas' ),
			array( __( 'Usos aplicados (últimos 30 días)', 'anpa-socios' ), (int) ( $e['usos'] ?? 0 ), 'consultas' ),
		);
		echo '<table class="widefat striped" style="max-width:520px"><tbody>';
		foreach ( $cifras as $f ) {
			echo '<tr><th scope="row"><a href="' . esc_url( self::url( $f[2] ) ) . '">' . esc_html( $f[0] ) . '</a></th><td style="text-align:right">' . (int) $f[1] . '</td></tr>';
		}
		echo '</tbody></table>';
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
	 * 1.108.0: «Axustes» — the module switch and settings, the card logo and,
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
		echo '<h2>' . esc_html__( 'Axustes do módulo', 'anpa-socios' ) . '</h2>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_axustes">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_axustes' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Estado', 'anpa-socios' ) . '</th><td><label><input type="checkbox" name="activo" value="1"' . checked( $activo, true, false ) . '> ' . esc_html__( 'Activar a rede de colaboradores', 'anpa-socios' ) . '</label><p class="description">' . esc_html__( 'Mentres estea desactivada, os comercios non poden entrar, non hai carné na área de socios e as páxinas do módulo non amosan nada.', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-horas">' . esc_html__( 'Aprobación automática', 'anpa-socios' ) . '</label></th><td><input type="number" id="colab-horas" name="horas" min="0" max="720" step="1" class="small-text" value="' . (int) ANPA_Socios_Colab_DB::horas_aprobacion() . '"> ' . esc_html__( 'horas', 'anpa-socios' ) . '<p class="description">' . esc_html__( 'Unha oferta ou uns datos enviados por un comercio apróbanse sós cando pasan estas horas sen que ninguén os revise. Unha oferta aprobada está en vigor dende ese momento e anúnciase na seguinte publicación das vantaxes. Con 0, só se aproban cando o fai a xunta.', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-caixa-horas">' . esc_html__( 'Horas que dura a caixa aberta nun dispositivo', 'anpa-socios' ) . '</label></th><td><input type="number" id="colab-caixa-horas" name="caixa_horas" min="1" max="720" step="1" class="small-text" value="' . (int) ANPA_Socios_Colab_DB::caixa_horas() . '"> ' . esc_html__( 'horas', 'anpa-socios' ) . '<p class="description">' . esc_html__( 'Despois dese tempo, o comercio ten que escanear de novo o seu QR para abrir a caixa nese dispositivo (de 1 a 720).', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-consultas-meses">' . esc_html__( 'Meses que se conservan as consultas e os usos', 'anpa-socios' ) . '</label></th><td><input type="number" id="colab-consultas-meses" name="consultas_meses" min="0" max="120" step="1" class="small-text" value="' . (int) ANPA_Socios_Colab_DB::consultas_meses() . '"> ' . esc_html__( 'meses', 'anpa-socios' ) . '<p class="description">' . esc_html__( 'As consultas do carné e os usos máis antigos bórranse sós. Con 0 consérvanse sempre.', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-logo-carne">' . esc_html__( 'Logo do carné', 'anpa-socios' ) . '</label></th><td>';
		if ( '' !== $logo_url ) {
			echo '<img src="' . esc_url( $logo_url ) . '" alt="" style="max-height:64px;display:block;margin-bottom:6px">';
		}
		echo '<input type="number" id="colab-logo-carne" name="logo_carne" min="0" step="1" class="small-text" value="' . (int) $logo_id . '"> <button type="button" class="button" data-colab-media="colab-logo-carne">' . esc_html__( 'Escoller da mediateca', 'anpa-socios' ) . '</button>'
			. '<p class="description">' . esc_html__( 'Imaxe que leva o carné das familias. Con 0 úsase o logo do sitio.', 'anpa-socios' ) . '</p></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Gardar axustes', 'anpa-socios' ), 'primary', 'submit', false );
		echo '</form>';

		if ( ! $activo ) {
			return;
		}

		// ── Pages the module needs ─────────────────────────────────────
		echo '<h2>' . esc_html__( 'Páxinas', 'anpa-socios' ) . '</h2><table class="widefat striped" style="max-width:860px"><tbody>';
		$paxinas = array(
			ANPA_Socios_Colab_Page::SC_LISTA  => array( __( 'Lista pública de comercios e ofertas (por exemplo en «Vantaxes de ser socio/a»).', 'anpa-socios' ), ANPA_Socios_Hub_Page::find_page_url( ANPA_Socios_Colab_Page::SC_LISTA ) ),
			ANPA_Socios_Colab_Page::SC_ACCESO => array( __( 'Panel dos comercios: entran co seu correo, envían os seus datos e as ofertas e ven o QR do comercio.', 'anpa-socios' ), ANPA_Socios_Colab_Page::url_acceso() ),
			ANPA_Socios_Colab_Page::SC_CAIXA  => array( __( 'Caixa: a páxina que abren o QR do comercio e o carné das familias para aplicar as ofertas.', 'anpa-socios' ), ANPA_Socios_Colab_Page::url_caixa() ),
		);
		foreach ( $paxinas as $sc => $def ) {
			echo '<tr><td><code>[' . esc_html( $sc ) . ']</code></td><td>' . esc_html( $def[0] ) . '</td><td>'
				. ( '' !== $def[1] ? '<a href="' . esc_url( $def[1] ) . '">' . esc_html__( 'Ver páxina', 'anpa-socios' ) . '</a>' : '<strong style="color:#b32d2e">' . esc_html__( 'Falta: crea unha páxina con este shortcode', 'anpa-socios' ) . '</strong>' )
				. '</td></tr>';
		}
		echo '</tbody></table>';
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
		echo '<h2>' . esc_html__( 'Datos pendentes de aprobación', 'anpa-socios' ) . ' (' . count( $pend ) . ')</h2>';
		if ( array() === $pend ) {
			echo '<p>' . esc_html__( 'Non hai datos de comercios pendentes.', 'anpa-socios' ) . '</p>';
			return;
		}
		$nomes = array(
			'nome'        => __( 'Nome do comercio', 'anpa-socios' ),
			'responsable' => __( 'Persoa de contacto', 'anpa-socios' ),
			'telefono'    => __( 'Teléfono', 'anpa-socios' ),
			'url_web'     => __( 'Web', 'anpa-socios' ),
			'enderezo'    => __( 'Enderezo', 'anpa-socios' ),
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
			echo '<div class="card" style="max-width:860px"><h3>' . esc_html( (string) $c['nome'] ) . ' <small>(' . esc_html( (string) $c['email'] ) . ')</small></h3>';
			echo '<p>' . esc_html( $cando ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th></th><th>' . esc_html__( 'Agora', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Proposto', 'anpa-socios' ) . '</th></tr></thead><tbody>';
			foreach ( $nomes as $k => $etiqueta ) {
				$agora  = (string) ( $c[ $k ] ?? '' );
				$novo   = (string) ( $p['campos'][ $k ] ?? '' );
				if ( 'categoria' === $k ) {
					// A proposal sent before 1.106.0 has no category: it keeps the current one.
					$novo  = array_key_exists( $k, (array) $p['campos'] ) ? $novo : $agora;
					$agora = (string) ( $cats[ $agora ] ?? '—' );
					$novo  = (string) ( $cats[ $novo ] ?? '—' );
				}
				$estilo = $agora !== $novo ? ' style="background:#fcf9e8"' : '';
				echo '<tr' . $estilo . '><th scope="row">' . esc_html( $etiqueta ) . '</th><td>' . nl2br( esc_html( $agora ) ) . '</td><td>' . nl2br( esc_html( $novo ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute.
			}
			$logo_agora = ANPA_Socios_Colab_Service::imaxe_url( (int) $c['logo_id'], 'thumbnail' );
			$logo_novo  = ANPA_Socios_Colab_Service::imaxe_url( (int) $p['logo_id'], 'thumbnail' );
			echo '<tr' . ( (int) $c['logo_id'] !== (int) $p['logo_id'] ? ' style="background:#fcf9e8"' : '' ) . '><th scope="row">' . esc_html__( 'Logo', 'anpa-socios' ) . '</th><td>' . self::miniatura( $logo_agora ) . '</td><td>' . self::miniatura( $logo_novo ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() escapes.
			echo '</tbody></table>';
			echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_proposta"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><input type="hidden" name="enviada" value="' . (int) $c['proposta_ts'] . '">';
			wp_nonce_field( 'anpa_colab_proposta' );
			echo '<p><label>' . esc_html__( 'Motivo (se non se aproban; envíaselle ao comercio)', 'anpa-socios' ) . '<br><input type="text" name="motivo" class="large-text" maxlength="300"></label></p>';
			echo '<p><button type="submit" name="resolver" value="aprobar" class="button button-primary">' . esc_html__( 'Aprobar os datos', 'anpa-socios' ) . '</button> ';
			echo '<button type="submit" name="resolver" value="rexeitar" class="button">' . esc_html__( 'Non aprobar', 'anpa-socios' ) . '</button></p></form></div>';
		}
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
		echo '<h2>' . esc_html__( 'Ofertas pendentes de aprobación', 'anpa-socios' ) . ' (' . count( $pend ) . ')</h2>';
		if ( array() === $pend ) {
			echo '<p>' . esc_html__( 'Non hai ofertas pendentes.', 'anpa-socios' ) . '</p>';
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
			echo '<div class="card" style="max-width:860px">';
			if ( '' !== $imaxe ) {
				echo '<img src="' . esc_url( $imaxe ) . '" alt="" style="float:right;max-width:96px;max-height:96px;margin-left:12px">';
			}
			echo '<h3>' . esc_html( (string) $o['titulo'] ) . ' — ' . esc_html( self::vantaxe( $o ) ) . '</h3>';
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
			echo '<button type="submit" name="resolver" value="rexeitar" class="button">' . esc_html__( 'Non aprobar', 'anpa-socios' ) . '</button></p></form></div>';
		}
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
		echo '<h2>' . esc_html__( 'Comercios', 'anpa-socios' ) . '</h2>';
		$lista = ANPA_Socios_Colab_Service::comercios();
		$cats  = ANPA_Socios_Colab::categorias();
		if ( array() !== $lista ) {
			echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Categoría', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Correo de acceso', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Datos', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Estado', 'anpa-socios' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $lista as $c ) {
				$activo = 'activo' === (string) $c['estado'];
				$datos  = (int) $c['proposta_ts'] > 0
					? __( 'Pendentes de aprobación', 'anpa-socios' )
					: ( 1 === (int) $c['cubertos'] ? __( 'Aprobados', 'anpa-socios' ) : __( 'Aínda sen enviar', 'anpa-socios' ) );
				$cat    = (string) ( $cats[ (string) ( $c['categoria'] ?? '' ) ] ?? '—' );
				echo '<tr><td>' . self::miniatura( ANPA_Socios_Colab_Service::imaxe_url( (int) $c['logo_id'], 'thumbnail' ), 32 ) . ' <strong>' . esc_html( (string) $c['nome'] ) . '</strong></td><td>' . esc_html( $cat ) . '</td><td>' . esc_html( (string) $c['email'] ) . '</td><td>' . esc_html( $datos ) . '</td><td>' . esc_html( $activo ? __( 'Activo', 'anpa-socios' ) : __( 'Desactivado', 'anpa-socios' ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() escapes.
				echo '<a class="button button-small" href="' . esc_url( add_query_arg( 'editar', (int) $c['id'], self::url( 'establecementos' ) ) ) . '#colab-comercio">' . esc_html__( 'Editar', 'anpa-socios' ) . '</a> ';
				echo '<form method="post" action="' . $post . '" style="display:inline"><input type="hidden" name="action" value="anpa_colab_comercio_estado"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><input type="hidden" name="estado" value="' . ( $activo ? 'inactivo' : 'activo' ) . '">';
				wp_nonce_field( 'anpa_colab_comercio_estado' );
				echo '<button type="submit" class="button button-small">' . esc_html( $activo ? __( 'Desactivar', 'anpa-socios' ) : __( 'Activar', 'anpa-socios' ) ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}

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
		echo '<h3 id="colab-comercio">' . esc_html( $editar > 0 ? __( 'Editar comercio', 'anpa-socios' ) : __( 'Engadir comercio', 'anpa-socios' ) ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Só o nome, o correo de acceso e a categoría. O comercio entra no seu panel con ese correo (recibe un código en cada acceso, sen contrasinal) e enche alí os seus datos e o seu logo, que revisades antes de publicalos. Dálle a ligazón da páxina do panel.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_comercio"><input type="hidden" name="id" value="' . (int) $editar . '">';
		wp_nonce_field( 'anpa_colab_comercio' );
		echo '<table class="form-table" role="presentation"><tbody>';
		$campos = array(
			'nome'  => array( __( 'Nome do comercio', 'anpa-socios' ), 'text', 120 ),
			'email' => array( __( 'Correo de acceso', 'anpa-socios' ), 'email', 190 ),
		);
		foreach ( $campos as $k => $def ) {
			echo '<tr><th scope="row"><label for="colab-' . esc_attr( $k ) . '">' . esc_html( $def[0] ) . '</label></th><td><input type="' . esc_attr( $def[1] ) . '" id="colab-' . esc_attr( $k ) . '" name="comercio[' . esc_attr( $k ) . ']" value="' . esc_attr( $v( $k ) ) . '" class="regular-text" maxlength="' . (int) $def[2] . '" required>';
			if ( isset( $erros[ $k ] ) ) {
				echo '<p style="color:#b32d2e">' . esc_html( (string) $erros[ $k ] ) . '</p>';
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
			echo '<p style="color:#b32d2e">' . esc_html( (string) $erros['categoria'] ) . '</p>';
		}
		echo '</td></tr>';
		echo '</tbody></table>';
		submit_button( $editar > 0 ? __( 'Gardar comercio', 'anpa-socios' ) : __( 'Engadir comercio', 'anpa-socios' ), 'secondary', 'submit', false );
		echo '</form>';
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
		echo '<h2 id="colab-oferta-editar">' . esc_html( $viva ? __( 'Corrixir a oferta', 'anpa-socios' ) : __( 'Recuperar a oferta', 'anpa-socios' ) ) . '</h2>';
		echo '<p>' . esc_html( (string) $o['comercio_nome'] ) . ' · ' . esc_html( ANPA_Socios_Colab::etiqueta_estado( (string) $o['estado'], (int) $o['publicada_ts'] > 0 ) ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Ao gardar, a oferta queda aprobada e en vigor ao momento (mentres as datas o permitan) e avísase ao comercio. Se aínda non se anunciou, anunciarase na seguinte publicación. Para que unha oferta caducada volva estar en vigor, cambia ou borra a data de fin.', 'anpa-socios' ) . '</p>';
		// 1.106.0: after a failed save, what was typed and each error.
		$erros = array();
		$garda = get_transient( 'anpa_colab_oferta_form_' . get_current_user_id() );
		if ( is_array( $garda ) && (int) ( $garda['id'] ?? 0 ) === $id ) {
			delete_transient( 'anpa_colab_oferta_form_' . get_current_user_id() );
			$o     = array_merge( $o, (array) ( $garda['datos'] ?? array() ) );
			$erros = (array) ( $garda['erros'] ?? array() );
		}
		$erro  = static function ( string $k ) use ( $erros ): string {
			return isset( $erros[ $k ] ) ? '<p style="color:#b32d2e">' . esc_html( (string) $erros[ $k ] ) . '</p>' : '';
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
		echo '<h2>' . esc_html__( 'Todas as ofertas', 'anpa-socios' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A xunta pode corrixir calquera oferta, retirala da web ou recuperar unha retirada, non aprobada ou caducada.', 'anpa-socios' ) . '</p>';
		if ( array() === $todas ) {
			echo '<p>' . esc_html__( 'Aínda non hai ofertas.', 'anpa-socios' ) . '</p>';
			return;
		}
		self::render_renovar( $post, $todas );
		echo '<table class="widefat striped" style="max-width:1200px"><thead><tr><th></th><th>' . esc_html__( 'Oferta', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Estado', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Vixencia', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Condicións de uso', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Resolta por', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Usos (30 días / total)', 'anpa-socios' ) . '</th><th></th></tr></thead><tbody>';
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
			}
			$limite = (int) $o['usos_familia'] > 0;
			$imaxe = ANPA_Socios_Colab_Service::imaxe_url( (int) $o['imaxe_id'], 'thumbnail' );
			if ( '' === $imaxe ) {
				$imaxe = ANPA_Socios_Colab_Service::imaxe_url( (int) ( $o['comercio_logo_id'] ?? 0 ), 'thumbnail' );
			}
			echo '<tr><td>' . self::miniatura( $imaxe, 40 ) . '</td><td><strong>' . esc_html( (string) $o['titulo'] ) . '</strong><br>' . esc_html( self::vantaxe( $o ) ) . '</td><td>' . esc_html( (string) $o['comercio_nome'] ) . '</td><td>' . esc_html( $estado ) . ( '' !== $anuncio ? '<br><small>' . esc_html( $anuncio ) . '</small>' : '' ) . '</td><td>' . esc_html( self::vixencia( $o ) ) . '</td><td>' . esc_html( ANPA_Socios_Colab_Page::texto_usos( (int) $o['usos_familia'], (string) ( $o['usos_periodo'] ?? 'total' ) ) ) . '<br>' . esc_html( 1 === (int) $o['acumulable'] ? __( 'Acumulable', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' ) ) . '</td><td>' . esc_html( $por ) . '</td><td>' . (int) $u['mes'] . ' / ' . (int) $u['total'] . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- miniatura() escapes.
			if ( ANPA_Socios_Colab::APROBADA === (string) $o['estado'] ) {
				echo '<form method="post" action="' . $post . '" style="display:inline"><input type="hidden" name="action" value="anpa_colab_oferta"><input type="hidden" name="id" value="' . (int) $o['id'] . '">';
				wp_nonce_field( 'anpa_colab_oferta' );
				echo '<button type="submit" name="resolver" value="retirar" class="button button-small">' . esc_html__( 'Retirar da web', 'anpa-socios' ) . '</button></form> ';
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
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Un uso é unha oferta cun límite por familia aplicada por un comercio na súa caixa ao carné dunha familia socia. As ofertas sen límite non rexistran usos. O detalle por familia só se ve en «Usos e consultas».', 'anpa-socios' ) . '</p>';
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
			echo '<div id="colab-renovar" class="notice notice-warning inline" style="max-width:860px"><p><strong>';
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
	private static function miniatura( string $url, int $lado = 96 ): string {
		if ( '' === $url ) {
			return '—';
		}

		return '<img src="' . esc_url( $url ) . '" alt="" style="max-width:' . (int) $lado . 'px;max-height:' . (int) $lado . 'px;vertical-align:middle">';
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

		echo '<h2>' . esc_html__( 'Usos e consultas', 'anpa-socios' ) . '</h2>';
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'Cada vez que se consulta un carné queda gardado coa súa familia, para ter estatísticas e para revisar posibles erros. Só a administración ve este rexistro. Unha consulta do carné é un posible uso dun desconto, non un uso confirmado: o comercio pode consultar o carné sen aplicar ningunha vantaxe. As vantaxes sen límite nunca se rexistran como usos.', 'anpa-socios' ) . '</p>';

		// ── Filters ────────────────────────────────────────────────────
		// Sent by POST and turned into a clean URL by handle_consultas_filtrar():
		// an email typed here must never end up in a URL (server logs, history).
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:12px 0">';
		echo '<input type="hidden" name="action" value="anpa_colab_consultas_filtrar">';
		wp_nonce_field( 'anpa_colab_consultas_filtrar' );
		echo '<label>' . esc_html__( 'Dende', 'anpa-socios' ) . ' <input type="date" name="dende" value="' . esc_attr( $f['dende'] ) . '"></label> ';
		echo '<label>' . esc_html__( 'ata', 'anpa-socios' ) . ' <input type="date" name="ata" value="' . esc_attr( $f['ata'] ) . '"></label> ';
		echo '<label>' . esc_html__( 'Familia', 'anpa-socios' ) . ' <input type="text" name="familia" class="regular-text" style="width:16em" maxlength="190" placeholder="' . esc_attr__( 'Nº de familia ou correo', 'anpa-socios' ) . '" value="' . esc_attr( $f['familia_txt'] ) . '"></label> ';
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
		echo '<h3>' . esc_html( sprintf( __( 'Resumo do %1$s ao %2$s', 'anpa-socios' ), wp_date( 'j/n/Y', $f['dende_ts'] ), wp_date( 'j/n/Y', $f['ata_ts'] ) ) ) . '</h3>';
		$cifras = array(
			__( 'Consultas do carné', 'anpa-socios' )         => (int) ( $e['consultas'] ?? 0 ),
			__( 'Delas, co carné válido', 'anpa-socios' )     => (int) ( $e['validas'] ?? 0 ),
			__( 'Delas, co carné non válido', 'anpa-socios' ) => (int) ( $e['non_validas'] ?? 0 ),
			__( 'Usos aplicados', 'anpa-socios' )             => (int) ( $e['usos'] ?? 0 ),
			__( 'Usos desfeitos', 'anpa-socios' )             => (int) ( $e['desfeitos'] ?? 0 ),
			__( 'Familias distintas', 'anpa-socios' )         => (int) ( $e['familias'] ?? 0 ),
		);
		echo '<table class="widefat striped" style="max-width:520px"><tbody>';
		foreach ( $cifras as $etiqueta => $n ) {
			echo '<tr><th scope="row">' . esc_html( $etiqueta ) . '</th><td style="text-align:right">' . (int) $n . '</td></tr>';
		}
		echo '</tbody></table>';
		$por_comercio = is_array( $e['por_comercio'] ?? null ) ? $e['por_comercio'] : array();
		if ( array() !== $por_comercio ) {
			echo '<h4>' . esc_html__( 'Por comercio', 'anpa-socios' ) . '</h4><table class="widefat striped" style="max-width:720px"><thead><tr><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th style="text-align:right">' . esc_html__( 'Consultas do carné', 'anpa-socios' ) . '</th><th style="text-align:right">' . esc_html__( 'Usos aplicados', 'anpa-socios' ) . '</th></tr></thead><tbody>';
			foreach ( $por_comercio as $p ) {
				$p = (array) $p;
				echo '<tr><td>' . esc_html( self::nome_comercio( array( 'comercio_id' => $p['comercio_id'] ?? 0, 'comercio_nome' => $p['nome'] ?? '' ) ) ) . '</td><td style="text-align:right">' . (int) ( $p['consultas'] ?? 0 ) . '</td><td style="text-align:right">' . (int) ( $p['usos'] ?? 0 ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		// ── The log ────────────────────────────────────────────────────
		echo '<h3>' . esc_html__( 'Rexistro', 'anpa-socios' ) . '</h3>';
		if ( $f['baleiro'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Non se atopou ningunha familia con ese número ou correo.', 'anpa-socios' ) . '</p></div>';
			return;
		}
		$total   = ANPA_Socios_Colab_Service::consultas_total( $f['filtros'] );
		$paxinas = max( 1, (int) ceil( $total / self::CONSULTAS_PAXINA ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$paxina = isset( $_GET['paxina'] ) ? absint( wp_unslash( $_GET['paxina'] ) ) : 1;
		$paxina = max( 1, min( $paxinas, $paxina ) );
		$filas  = $total > 0 ? ANPA_Socios_Colab_Service::consultas( $f['filtros'], self::CONSULTAS_PAXINA, ( $paxina - 1 ) * self::CONSULTAS_PAXINA ) : array();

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
			return;
		}

		echo '<table class="widefat striped" style="max-width:1300px"><thead><tr><th>' . esc_html__( 'Data e hora', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Familia', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Comercio', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Vantaxe', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Tipo', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Resultado', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Orixe', 'anpa-socios' ) . '</th></tr></thead><tbody>';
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
			echo '<tr><td>' . esc_html( wp_date( 'j/n/Y H:i', (int) ( $c['creado_ts'] ?? 0 ) ) ) . '</td><td>' . $celda . '</td><td>' . esc_html( self::nome_comercio( $c ) ) . '</td><td>' . esc_html( '' !== (string) ( $c['oferta_titulo'] ?? '' ) ? (string) $c['oferta_titulo'] : '—' ) . '</td><td>' . esc_html( self::etiqueta_consulta( 'tipo', (string) ( $c['tipo'] ?? '' ) ) ) . '</td><td' . ( $valida ? '' : ' style="color:#b32d2e"' ) . '>' . esc_html( self::etiqueta_consulta( 'resultado', (string) ( $c['resultado'] ?? '' ) ) ) . '</td><td>' . esc_html( self::etiqueta_consulta( 'orixe', (string) ( $c['orixe'] ?? '' ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $celda is built from escaped parts.
		}
		echo '</tbody></table>';

		if ( $paxinas > 1 ) {
			echo '<p class="tablenav-pages" style="margin-top:8px">';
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
			'axustes'            => array( 'success', __( 'Axustes gardados.', 'anpa-socios' ) ),
			'comercio'           => array( 'success', __( 'Comercio gardado.', 'anpa-socios' ) ),
			'comercio_erro'      => array( 'error', __( 'Revisa os datos do comercio.', 'anpa-socios' ) ),
			'oferta_aprobar'     => array( 'success', __( 'Oferta aprobada: xa está en vigor e anunciarase na seguinte publicación das vantaxes. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_rexeitar'    => array( 'success', __( 'Oferta non aprobada. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_retirar'     => array( 'success', __( 'Oferta retirada da web. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_editada'     => array( 'success', __( 'Oferta gardada e aprobada. Avisouse ao comercio.', 'anpa-socios' ) ),
			'oferta_campos'      => array( 'error', __( 'Non se gardou: revisa os campos marcados da oferta.', 'anpa-socios' ) ),
			'usos_renovados'     => array( 'success', __( 'Usos renovados: as familias que xa a usaron poden usala de novo. O historial consérvase.', 'anpa-socios' ) ),
			'usos_non_renovados' => array( 'error', __( 'Non se renovaron os usos: a oferta non existe ou non ten límite de usos por familia.', 'anpa-socios' ) ),
			'oferta_xa'          => array( 'warning', __( 'Non se fixo nada: esa oferta xa estaba resolta (por outra persoa ou pola aprobación automática) ou o comercio cambiouna mentres a revisabas. Revísaa de novo.', 'anpa-socios' ) ),
			'proposta_aprobar'   => array( 'success', __( 'Datos do comercio aprobados. Avisouse ao comercio.', 'anpa-socios' ) ),
			'proposta_rexeitar'  => array( 'success', __( 'Datos do comercio non aprobados. Avisouse ao comercio.', 'anpa-socios' ) ),
			'proposta_xa'        => array( 'warning', __( 'Non se fixo nada: eses datos xa estaban resoltos ou o comercio cambiounos mentres os revisabas. Revísaos de novo.', 'anpa-socios' ) ),
			'erro'               => array( 'error', __( 'Non se puido completar a operación.', 'anpa-socios' ) ),
		);
		if ( isset( $m[ $k ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $m[ $k ][0] ) . ' is-dismissible"><p>' . esc_html( $m[ $k ][1] ) . '</p></div>';
		}
	}
}
