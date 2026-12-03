<?php
/**
 * Collaborators network (1.109.0): the junta's side of the recruitment of
 * shops.
 *
 * Adds the «Captación» tab to ANPA → Colaboradores (through the
 * `anpa_colab_admin_pestanas` filter, order 20, between Resumo and
 * Establecementos) with two blocks on one screen: the applications sent with
 * the public «Quero colaborar» form (approve, edit, ask for corrections,
 * reject) and the junta's own list of contacted shops. It also prints the
 * «Acordo de colaboración» block of Axustes, the «Acordo» column of the shops
 * list and the Resumo line (ANPA_Socios_Colab_Admin calls those when this
 * class exists).
 *
 * Every rule lives in ANPA_Socios_Colab_Captacion (the service) and in the
 * pure ANPA_Socios_Colab::limpar_*() functions; this class only reads the
 * forms, calls them and prints. Server-rendered forms with admin-post
 * handlers (capability + nonce on each one), PRG back to the right tab.
 *
 * @since  1.109.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens of the recruitment of shops.
 *
 * @since 1.109.0
 */
final class ANPA_Socios_Colab_Captacion_Admin {

	const CAP = 'manage_options';

	/** The tab key (`&vista=`). */
	const VISTA = 'captacion';

	/** Its place among the tabs (Resumo 10, Establecementos 30). */
	const ORDE = 20;

	/** Resolved applications shown under the waiting ones. */
	const RESOLTAS_MAX = 50;

	/** The shortcode of the public «Quero colaborar» form. */
	const SC_ADHESION = 'anpa_colaboradores_adhesion';

	/** Fields of an application the junta can correct before approving. */
	const CAMPOS_SOLICITUDE = array( 'nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia', 'url_web', 'instagram', 'descricion', 'vantaxe', 'colabora_ata' );

	/** Fields of a contact typed by the junta (the date arrives as `contactado_data`). */
	const CAMPOS_CONTACTO = array( 'nome', 'categoria', 'persoa', 'telefono', 'email', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia', 'web', 'instagram', 'logo_orixe', 'logo_revisar', 'logo_quitar', 'estado', 'contactado_por', 'contactado_data', 'observacions' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'anpa_colab_admin_pestanas', array( __CLASS__, 'engadir_pestana' ), 10, 2 );
		add_filter( 'anpa_colab_admin_avisos', array( __CLASS__, 'avisos' ), 10, 2 );
		add_action( 'admin_post_anpa_colab_solicitude', array( __CLASS__, 'handle_solicitude' ) );
		add_action( 'admin_post_anpa_colab_solicitude_editar', array( __CLASS__, 'handle_solicitude_editar' ) );
		add_action( 'admin_post_anpa_colab_contacto', array( __CLASS__, 'handle_contacto' ) );
		add_action( 'admin_post_anpa_colab_contacto_borrar', array( __CLASS__, 'handle_contacto_borrar' ) );
		// 1.110.0: a contact becomes a collaborating shop.
		add_action( 'admin_post_anpa_colab_contacto_colaborador', array( __CLASS__, 'handle_contacto_colaborador' ) );
		// 1.121.0: «Importar CSV» of contacts: upload + preview, then confirm.
		add_action( 'admin_post_anpa_colab_importar', array( __CLASS__, 'handle_importar' ) );
		add_action( 'admin_post_anpa_colab_importar_confirmar', array( __CLASS__, 'handle_importar_confirmar' ) );
		// 1.122.0: downloads the logo links of the contacts that are still pending.
		add_action( 'admin_post_anpa_colab_logos_pendentes', array( __CLASS__, 'handle_logos_pendentes' ) );
		add_action( 'admin_post_anpa_colab_acordo', array( __CLASS__, 'handle_acordo' ) );
		add_action( 'admin_post_anpa_colab_adhesion', array( __CLASS__, 'handle_adhesion' ) );
		add_action( 'admin_post_anpa_colab_aceptacion', array( __CLASS__, 'handle_aceptacion' ) );
		add_action( 'admin_post_anpa_colab_rexeitamento', array( __CLASS__, 'handle_rexeitamento' ) );
		add_action( 'admin_post_anpa_colab_acordo_subir', array( __CLASS__, 'handle_acordo_subir' ) );
		add_action( 'admin_post_anpa_colab_acordo_doc', array( __CLASS__, 'handle_acordo_doc' ) );
	}

	/**
	 * Whether the service is loaded (the admin keeps loading without it).
	 *
	 * @return bool
	 */
	public static function disponible(): bool {
		return class_exists( 'ANPA_Socios_Colab_Captacion' ) && class_exists( 'ANPA_Socios_Colab_DB' ); // The service needs the module's schema class.
	}

	/**
	 * Applications waiting for review, read once per request.
	 *
	 * @return int
	 */
	public static function pendentes(): int {
		static $n = null;
		if ( null === $n ) {
			$n = self::disponible() ? max( 0, (int) ANPA_Socios_Colab_Captacion::contar_solicitudes( 'pendente' ) ) : 0;
		}

		return $n;
	}

	/**
	 * The «Captación» tab (filter `anpa_colab_admin_pestanas`).
	 *
	 * @param  mixed $pestanas Tabs by key.
	 * @param  bool  $activo   Whether the module is on.
	 * @return mixed
	 */
	public static function engadir_pestana( $pestanas, $activo = true ) {
		if ( ! is_array( $pestanas ) || ! $activo || ! self::disponible() ) {
			return $pestanas;
		}
		$pestanas[ self::VISTA ] = array(
			'etiqueta'  => __( 'Captación', 'anpa-socios' ),
			'orde'      => self::ORDE,
			'render'    => array( __CLASS__, 'render_pestana' ),
			'pendentes' => self::pendentes(),
		);

		return $pestanas;
	}

	/**
	 * The Resumo line: applications waiting for review (same shape as the
	 * other lines of ANPA_Socios_Colab_Admin::render_vista_resumo()).
	 *
	 * @return array{0:string,1:int,2:string,3:string,4:string}
	 */
	public static function fila_resumo(): array {
		return array( __( 'Solicitudes para colaborar pendentes de revisar', 'anpa-socios' ), self::pendentes(), '', self::VISTA, __( 'Revisar en Captación', 'anpa-socios' ) );
	}

	// ── Notices ───────────────────────────────────────────────────────

	/**
	 * Notices of this part of the module (filter `anpa_colab_admin_avisos`).
	 * `cap_aviso` carries a text built by the handler (a service error, the
	 * duplicates found), kept for the current user for a few minutes.
	 *
	 * @param  mixed  $m Notices by key: array( type, text ).
	 * @param  string $k Key shown now.
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function avisos( $m, $k = '' ): array {
		$m = is_array( $m ) ? $m : array();
		$m = array_merge(
			$m,
			array(
				'cap_aprobada'           => array( 'success', __( 'Solicitude aprobada: creouse o establecemento (está en Establecementos) e enviouse o correo de benvida.', 'anpa-socios' ) ),
				'cap_correccions'        => array( 'success', __( 'Pedíronse as correccións: envióuselle o motivo por correo a quen enviou a solicitude.', 'anpa-socios' ) ),
				'cap_rexeitada'          => array( 'success', __( 'Solicitude rexeitada: envióuselle o motivo por correo a quen a enviou.', 'anpa-socios' ) ),
				'cap_solicitude_editada' => array( 'success', __( 'Solicitude corrixida. Aínda está pendente de revisar.', 'anpa-socios' ) ),
				'cap_solicitude_xa'      => array( 'warning', __( 'Non se fixo nada: esa solicitude xa non está pendente (resolveuna outra persoa ou non existe).', 'anpa-socios' ) ),
				'cap_motivo'             => array( 'error', __( 'Escribe o motivo: envíase por correo a quen enviou a solicitude.', 'anpa-socios' ) ),
				'cap_campos'             => array( 'error', __( 'Non se gardou: revisa os campos marcados.', 'anpa-socios' ) ),
				'cap_contacto_gardado'   => array( 'success', __( 'Contacto gardado.', 'anpa-socios' ) ),
				'cap_contacto_borrado'   => array( 'success', __( 'Contacto borrado.', 'anpa-socios' ) ),
				'cap_colaborador'        => array( 'success', __( 'Creouse o establecemento colaborador a partir do contacto, que queda marcado como «Colaborador». Se asinou o acordo, rexístrao na columna «Acordo».', 'anpa-socios' ) ),
				'cap_colaborador_benvida' => array( 'success', __( 'Creouse o establecemento colaborador a partir do contacto, que queda marcado como «Colaborador», e enviouse o correo de benvida. Se asinou o acordo, rexístrao na columna «Acordo».', 'anpa-socios' ) ),
				// 1.119.0: the welcome email is asked with a box, and it may fail.
				'cap_aprobada_sen_benvida'      => array( 'success', __( 'Solicitude aprobada: creouse o establecemento (está en Establecementos). Non se lle enviou o correo de benvida: dálle ti a ligazón da páxina do panel.', 'anpa-socios' ) ),
				'cap_aprobada_benvida_erro'     => array( 'warning', __( 'Solicitude aprobada: creouse o establecemento (está en Establecementos), pero non se puido enviar o correo de benvida. Revisa o correo do establecemento ou dálle ti a ligazón da páxina do panel.', 'anpa-socios' ) ),
				'cap_colaborador_benvida_erro'  => array( 'warning', __( 'Creouse o establecemento colaborador a partir do contacto, que queda marcado como «Colaborador», pero non se puido enviar o correo de benvida. Revisa o correo do establecemento ou dálle ti a ligazón da páxina do panel.', 'anpa-socios' ) ),
				'cap_sen_acordo'         => array( 'error', __( 'Primeiro hai que publicar o acordo de colaboración.', 'anpa-socios' ) ),
				'cap_aberto'             => array( 'success', __( 'O formulario «Quero colaborar» admite solicitudes pola web.', 'anpa-socios' ) ),
				'cap_pechado'            => array( 'success', __( 'O formulario «Quero colaborar» está pechado: non se admiten solicitudes pola web.', 'anpa-socios' ) ),
				'cap_persoa'             => array( 'error', __( 'Escribe o nome da persoa que aceptou o acordo.', 'anpa-socios' ) ),
				'cap_aceptacion'         => array( 'success', __( 'Aceptación do acordo rexistrada.', 'anpa-socios' ) ),
				'cap_doc_gardado'        => array( 'success', __( 'Gardouse o documento asinado (ou a ligazón onde está).', 'anpa-socios' ) ),
				'cap_doc_non'            => array( 'error', __( 'Non se atopou o documento asinado deste establecemento.', 'anpa-socios' ) ),
				'cap_non_disponible'     => array( 'error', __( 'A captación de colaboradores non está dispoñible nesta instalación.', 'anpa-socios' ) ),
				'cap_rexeitamento'       => array( 'success', __( 'Gardouse a mensaxe estándar de rexeitamento.', 'anpa-socios' ) ),
				'cap_rexeitamento_orixe' => array( 'success', __( 'A mensaxe estándar de rexeitamento volve ser o texto por defecto.', 'anpa-socios' ) ),
				'cap_rexeitamento_vacio' => array( 'error', __( 'Escribe a mensaxe ou preme «Restaurar o texto por defecto».', 'anpa-socios' ) ),
				// 1.121.0: «Importar CSV».
				'cap_importar_vista'     => array( 'info', __( 'Ficheiro lido. Revisa a vista previa e escolle as filas que queres importar: aínda non se gardou nada.', 'anpa-socios' ) ),
			)
		);
		if ( 'cap_aviso' === (string) $k && function_exists( 'get_current_user_id' ) ) {
			$chave = 'anpa_colab_cap_aviso_' . get_current_user_id();
			$a     = get_transient( $chave );
			if ( is_array( $a ) && isset( $a['texto'] ) && '' !== (string) $a['texto'] ) {
				delete_transient( $chave );
				$tipo             = in_array( (string) ( $a['tipo'] ?? '' ), array( 'success', 'warning', 'error', 'info' ), true ) ? (string) $a['tipo'] : 'info';
				$m['cap_aviso'] = array( $tipo, (string) $a['texto'] );
			}
		}

		return $m;
	}

	// ── Handler helpers ───────────────────────────────────────────────

	/**
	 * Capability + nonce gate for every handler (same as the module's own).
	 *
	 * @param  string $accion Nonce action.
	 * @return void
	 */
	private static function gardar( string $accion ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Non tes permiso para facer isto.', 'anpa-socios' ) );
		}
		check_admin_referer( $accion );
		if ( ! self::disponible() ) {
			self::volver( 'cap_non_disponible', 'resumo' );
		}
		ANPA_Socios_Colab_Admin::rexeitar_se_apagado( $accion ); // 1.110.0: only the agreement and its settings while off.
	}

	/**
	 * Back to a tab with a notice (PRG).
	 *
	 * @param  string              $msg    Notice key.
	 * @param  string              $vista  Tab key.
	 * @param  array<string,mixed> $extra  Extra query args (ids and states only).
	 * @param  string              $ancora Fragment ('' or '#…').
	 * @return void
	 */
	private static function volver( string $msg, string $vista, array $extra = array(), string $ancora = '' ): void {
		wp_safe_redirect( add_query_arg( array_merge( array( 'colab_msg' => $msg ), $extra ), ANPA_Socios_Colab_Admin::url( $vista ) ) . $ancora );
		exit;
	}

	/**
	 * Back to a tab with a notice whose text is built here.
	 *
	 * @param  string              $tipo   'success', 'warning', 'error' or 'info'.
	 * @param  string              $texto  Plain text (escaped when printed).
	 * @param  string              $vista  Tab key.
	 * @param  array<string,mixed> $extra  Extra query args.
	 * @param  string              $ancora Fragment.
	 * @return void
	 */
	private static function aviso( string $tipo, string $texto, string $vista, array $extra = array(), string $ancora = '' ): void {
		set_transient( 'anpa_colab_cap_aviso_' . get_current_user_id(), array( 'tipo' => $tipo, 'texto' => $texto ), 5 * MINUTE_IN_SECONDS );
		self::volver( 'cap_aviso', $vista, $extra, $ancora );
	}

	/**
	 * Back with the message of a WP_Error from the service.
	 *
	 * @param  WP_Error            $e      Error.
	 * @param  string              $vista  Tab key.
	 * @param  array<string,mixed> $extra  Extra query args.
	 * @param  string              $ancora Fragment.
	 * @return void
	 */
	private static function fallo( $e, string $vista, array $extra = array(), string $ancora = '' ): void {
		$texto = is_wp_error( $e ) ? trim( (string) $e->get_error_message() ) : '';
		self::aviso( 'error', '' !== $texto ? $texto : __( 'Non se puido completar a operación.', 'anpa-socios' ), $vista, $extra, $ancora );
	}

	/**
	 * @return string Email of the signed-in admin (audit actor, `$por`).
	 */
	private static function actor(): string {
		$u = wp_get_current_user();
		return ( $u instanceof WP_User ) ? strtolower( (string) $u->user_email ) : '';
	}

	/**
	 * @return string Display name of the signed-in admin («quen contactou» by default).
	 */
	private static function nome_actor(): string {
		$u = wp_get_current_user();
		return ( $u instanceof WP_User ) ? (string) $u->display_name : '';
	}

	/**
	 * An id sent by a form (absint; the service checks it exists).
	 *
	 * @param  string $k Field.
	 * @return int
	 */
	private static function id_post( string $k = 'id' ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		return isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? absint( wp_unslash( $_POST[ $k ] ) ) : 0;
	}

	/**
	 * 1.109.0: one uploaded file of a form (a single file, never a list). It
	 * is checked by ANPA_Socios_Colab_Captacion; the name the browser sent
	 * is used for nothing.
	 *
	 * @param  string $k Field.
	 * @return array<string,mixed>
	 */
	private static function ficheiro_post( string $k = 'documento' ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by the caller's gate; validated by the service.
		$f = isset( $_FILES[ $k ] ) && is_array( $_FILES[ $k ] ) ? $_FILES[ $k ] : array();
		if ( ! is_scalar( $f['tmp_name'] ?? null ) || ! is_scalar( $f['error'] ?? null ) ) {
			return array();
		}

		return array(
			'tmp_name' => (string) $f['tmp_name'],
			'error'    => (int) $f['error'],
		);
	}

	/**
	 * 1.122.0: one uploaded image of a form: the name only for its extension
	 * (the service checks the real type and never keeps the name).
	 *
	 * @param  string $k Field.
	 * @return array<string,mixed>
	 */
	private static function imaxe_post( string $k = 'logo_ficheiro' ): array {
		$f = self::ficheiro_post( $k );
		if ( array() === $f ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by the caller's gate; only the extension is read.
		$f['name'] = isset( $_FILES[ $k ]['name'] ) && is_scalar( $_FILES[ $k ]['name'] ) ? sanitize_file_name( (string) $_FILES[ $k ]['name'] ) : '';

		return $f;
	}

	/**
	 * 1.110.0: the link to a signed document sent by a form (checked by
	 * ANPA_Socios_Colab::limpar_ligazon_acordo(); only the length is cut here).
	 *
	 * @param  string $k Field.
	 * @return string
	 */
	private static function ligazon_post( string $k = 'ligazon' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$v = isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? trim( (string) wp_unslash( $_POST[ $k ] ) ) : '';

		return substr( $v, 0, ANPA_Socios_Colab::LIGAZON_ACORDO_MAX + 1 );
	}

	/**
	 * 1.109.0: the day of a signature sent by a date input: Y-m-d, '' (none
	 * = today) or 'x' (something else, rejected by the service).
	 *
	 * @param  string $k Field.
	 * @return string
	 */
	private static function data_post( string $k = 'data' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$d = isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST[ $k ] ) ) ) : '';

		return '' === $d || 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : 'x';
	}

	/**
	 * A reason typed by the junta (plain text, at most 500 characters; 1.109.0:
	 * the rejection message up to ANPA_Socios_Colab::REXEITAMENTO_MAX).
	 *
	 * @param  int    $max   Characters.
	 * @param  string $campo Form field.
	 * @return string
	 */
	private static function motivo_post( int $max = 500, string $campo = 'motivo' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$m = isset( $_POST[ $campo ] ) && is_scalar( $_POST[ $campo ] ) ? trim( sanitize_textarea_field( wp_unslash( (string) $_POST[ $campo ] ) ) ) : '';

		return self::corte( $m, $max );
	}

	/**
	 * The fields of a form group (`grupo[campo]`), only the listed ones, as
	 * strings. The cleaning is done by the ANPA_Socios_Colab::limpar_*() rules.
	 *
	 * @param  string            $grupo  Form group.
	 * @param  array<int,string> $campos Allowed fields.
	 * @return array<string,string>
	 */
	private static function campos_post( string $grupo, array $campos ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by gardar(); cleaned by ANPA_Socios_Colab::limpar_*().
		$in  = isset( $_POST[ $grupo ] ) && is_array( $_POST[ $grupo ] ) ? (array) wp_unslash( $_POST[ $grupo ] ) : array();
		$out = array();
		foreach ( $campos as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : '';
		}

		return $out;
	}

	// ── Handlers ──────────────────────────────────────────────────────

	/**
	 * Approves an application, asks for corrections or rejects it.
	 *
	 * @return void
	 */
	public static function handle_solicitude(): void {
		self::gardar( 'anpa_colab_solicitude' );
		$id = self::id_post();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$accion = isset( $_POST['resolver'] ) && is_scalar( $_POST['resolver'] ) ? sanitize_key( wp_unslash( (string) $_POST['resolver'] ) ) : '';
		$ancora = '#colab-solicitude-' . $id;
		if ( $id <= 0 || ! in_array( $accion, array( 'aprobar', 'correccions', 'rexeitar' ), true ) ) {
			self::volver( 'erro', self::VISTA, array(), '#colab-solicitudes' );
		}
		if ( 'aprobar' === $accion ) {
			// 1.119.0: the welcome email only when «Enviarlle o correo de benvida» is ticked.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
			$benvida = ! empty( $_POST['benvida'] );
			$r       = ANPA_Socios_Colab_Captacion::aprobar_solicitude( $id, self::actor(), $benvida );
			if ( is_wp_error( $r ) ) {
				self::fallo( $r, self::VISTA, array(), $ancora );
			}
			self::volver( self::clave_benvida( 'cap_aprobada', $benvida ), self::VISTA, array(), '#colab-solicitudes' );
		}
		// 1.109.0: the rejection is the (editable) standard message, longer than a reason.
		$motivo = self::motivo_post( 'rexeitar' === $accion ? ANPA_Socios_Colab::REXEITAMENTO_MAX : 500 );
		if ( '' === $motivo ) {
			self::volver( 'cap_motivo', self::VISTA, array(), $ancora );
		}
		$ok = 'correccions' === $accion
			? ANPA_Socios_Colab_Captacion::pedir_correccions( $id, $motivo, self::actor() )
			: ANPA_Socios_Colab_Captacion::rexeitar_solicitude( $id, $motivo, self::actor() );
		if ( ! $ok ) {
			self::volver( 'cap_solicitude_xa', self::VISTA, array(), '#colab-solicitudes' );
		}
		self::volver( 'correccions' === $accion ? 'cap_correccions' : 'cap_rexeitada', self::VISTA, array(), '#colab-solicitudes' );
	}

	/**
	 * Corrects the data of an application before approving it (typos).
	 *
	 * @return void
	 */
	public static function handle_solicitude_editar(): void {
		self::gardar( 'anpa_colab_solicitude_editar' );
		$id     = self::id_post();
		$ancora = '#colab-solicitude-' . $id;
		if ( $id <= 0 ) {
			self::volver( 'erro', self::VISTA, array(), '#colab-solicitudes' );
		}
		$r     = ANPA_Socios_Colab::limpar_solicitude( self::campos_post( 'solicitude', self::CAMPOS_SOLICITUDE ), ANPA_Socios_Colab_Service::hoxe() );
		$datos = (array) ( $r['datos'] ?? array() );
		$erros = (array) ( $r['erros'] ?? array() );
		if ( array() !== $erros ) {
			set_transient( 'anpa_colab_solicitude_form_' . get_current_user_id(), array( 'id' => $id, 'datos' => $datos, 'erros' => $erros ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'cap_campos', self::VISTA, array( 'solicitude' => $id ), $ancora );
		}
		$res = ANPA_Socios_Colab_Captacion::editar_solicitude( $id, $datos, self::actor() );
		if ( is_wp_error( $res ) ) {
			set_transient( 'anpa_colab_solicitude_form_' . get_current_user_id(), array( 'id' => $id, 'datos' => $datos, 'erros' => array() ), 5 * MINUTE_IN_SECONDS );
			self::fallo( $res, self::VISTA, array( 'solicitude' => $id ), $ancora );
		}
		self::volver( 'cap_solicitude_editada', self::VISTA, array(), $ancora );
	}

	/**
	 * Adds or changes a contact. When it looks like another contact, an
	 * application or a shop, it is saved anyway and the notice names them.
	 *
	 * @return void
	 */
	public static function handle_contacto(): void {
		self::gardar( 'anpa_colab_contacto' );
		$id = self::id_post();
		$in = self::campos_post( 'contacto', self::CAMPOS_CONTACTO );
		// The date input (YYYY-MM-DD, '' = not contacted yet) is read by
		// limpar_contacto() as the start of that day in the site's time zone.
		$r     = ANPA_Socios_Colab::limpar_contacto( $in, wp_timezone() );
		$datos = (array) ( $r['datos'] ?? array() );
		$erros = (array) ( $r['erros'] ?? array() );
		if ( array() !== $erros ) {
			set_transient( 'anpa_colab_contacto_form_' . get_current_user_id(), array( 'id' => $id, 'datos' => $datos, 'erros' => $erros ), 5 * MINUTE_IN_SECONDS );
			self::volver( 'cap_campos', self::VISTA, array( 'contacto' => $id ), '#colab-contacto-form' );
		}
		$res = ANPA_Socios_Colab_Captacion::gardar_contacto( $datos, $id, self::actor() );
		if ( is_wp_error( $res ) ) {
			set_transient( 'anpa_colab_contacto_form_' . get_current_user_id(), array( 'id' => $id, 'datos' => $datos, 'erros' => array() ), 5 * MINUTE_IN_SECONDS );
			self::fallo( $res, self::VISTA, array( 'contacto' => $id ), '#colab-contacto-form' );
		}
		$gardado = (int) $res;
		// 1.122.0: the logo, file or link (the contact is already saved: a failure only warns).
		$url_logo = (string) ( $datos['logo_orixe'] ?? '' );
		$res_logo = ANPA_Socios_Colab_Captacion::gardar_logo_contacto(
			$gardado,
			self::imaxe_post(),
			$url_logo,
			'' !== (string) ( $in['logo_quitar'] ?? '' )
		);
		$fila    = ANPA_Socios_Colab_Captacion::contacto( $gardado );
		$dups    = self::duplicados_propios(
			ANPA_Socios_Colab_Captacion::duplicados( (string) ( $datos['nome'] ?? '' ), (string) ( $datos['email'] ?? '' ), $gardado ),
			'contacto',
			$gardado,
			is_array( $fila ) ? $fila : array()
		);
		// 1.122.0: one notice with both warnings (aviso() redirects at once).
		$avisos = array();
		if ( array() !== $dups ) {
			/* translators: %s: list of what was found */
			$avisos[] = sprintf( __( 'xa hai algo co mesmo nome ou correo: %s', 'anpa-socios' ), self::texto_duplicados( $dups ) );
		}
		if ( is_wp_error( $res_logo ) ) {
			/* translators: %s: why the logo was not loaded */
			$avisos[] = sprintf( __( 'o logo non: %s', 'anpa-socios' ), $res_logo->get_error_message() );
		}
		if ( array() !== $avisos ) {
			/* translators: %s: the warnings, separated by a semicolon */
			self::aviso( 'warning', sprintf( __( 'Contacto gardado, pero %s.', 'anpa-socios' ), implode( '; ', array_map( static fn( $t ) => rtrim( $t, '.' ), $avisos ) ) ), self::VISTA, array(), '#colab-contactos' );
		}
		self::volver( 'cap_contacto_gardado', self::VISTA, array(), '#colab-contactos' );
	}

	/**
	 * 1.110.0: «Pasar a establecemento colaborador» of a contact: creates the
	 * shop and goes to it in Establecementos (where the agreement is recorded).
	 *
	 * @return void
	 */
	public static function handle_contacto_colaborador(): void {
		self::gardar( 'anpa_colab_contacto_colaborador' );
		$id = self::id_post();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$email   = isset( $_POST['email'] ) && is_scalar( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
		$benvida = ! empty( $_POST['benvida'] );
		// phpcs:enable
		if ( $id <= 0 ) {
			self::volver( 'erro', self::VISTA, array(), '#colab-contactos' );
		}
		$r = ANPA_Socios_Colab_Captacion::pasar_a_colaborador( $id, $email, $benvida, self::actor() );
		if ( is_wp_error( $r ) ) {
			self::fallo( $r, self::VISTA, array( 'pasar_contacto' => $id ), '#colab-contacto-' . $id );
		}
		$msg = self::clave_benvida( 'cap_colaborador', $benvida );
		self::volver( $msg, 'establecementos', array(), '#colab-comercio-' . (int) $r );
	}

	/**
	 * 1.119.0: the notice after creating a shop with or without the welcome
	 * email: `<base>_sen_benvida` (not asked), `<base>_benvida` (sent; the
	 * approval keeps its old key) or `<base>_benvida_erro` (it failed).
	 *
	 * @param  string $base    'cap_aprobada' or 'cap_colaborador'.
	 * @param  bool   $benvida The welcome email was asked.
	 * @return string
	 */
	public static function clave_benvida( string $base, bool $benvida ): string {
		if ( ! $benvida ) {
			return 'cap_colaborador' === $base ? 'cap_colaborador' : $base . '_sen_benvida';
		}
		if ( false === ANPA_Socios_Colab_Captacion::ultima_benvida() ) {
			return $base . '_benvida_erro';
		}
		return 'cap_colaborador' === $base ? 'cap_colaborador_benvida' : $base;
	}

	/**
	 * 1.119.0: the box «Enviarlle o correo de benvida» (ticked by default) of
	 * the three ways a shop is created: approving an application, a contact
	 * and «Engadir comercio».
	 *
	 * @return string Escaped HTML.
	 */
	public static function casa_benvida(): string {
		return '<p><label><input type="checkbox" name="benvida" value="1" checked> ' . esc_html__( 'Enviarlle o correo de benvida co acceso ao seu panel e a axuda', 'anpa-socios' ) . '</label></p>';
	}

	/**
	 * Deletes a contact (after the confirmation step).
	 *
	 * @return void
	 */
	public static function handle_contacto_borrar(): void {
		self::gardar( 'anpa_colab_contacto_borrar' );
		$id = self::id_post();
		if ( $id <= 0 || ! ANPA_Socios_Colab_Captacion::borrar_contacto( $id ) ) {
			self::volver( 'erro', self::VISTA, array(), '#colab-contactos' );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'contacto_colab', (string) $id, 'delete' );
		self::volver( 'cap_contacto_borrado', self::VISTA, array(), '#colab-contactos' );
	}

	/**
	 * 1.121.0: «Importar CSV», step 1: reads the uploaded file
	 * (ANPA_Socios_Colab_Importar), looks for the duplicates of each row and
	 * keeps the rows for this user under a random token for 30 minutes. It
	 * saves no contact; a rejected file stores nothing.
	 *
	 * @return void
	 */
	public static function handle_importar(): void {
		self::gardar( 'anpa_colab_importar' );
		$volta = array( 'importar' => 1 );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by gardar(); the file is checked below.
		$f    = isset( $_FILES['ficheiro'] ) && is_array( $_FILES['ficheiro'] ) ? $_FILES['ficheiro'] : array();
		$tmp  = is_scalar( $f['tmp_name'] ?? null ) ? (string) $f['tmp_name'] : '';
		$erro = is_scalar( $f['error'] ?? null ) ? (int) $f['error'] : UPLOAD_ERR_NO_FILE;
		$nome = is_scalar( $f['name'] ?? null ) ? (string) $f['name'] : '';
		$grande = __( 'O ficheiro é demasiado grande: como moito 1 MB.', 'anpa-socios' );
		if ( UPLOAD_ERR_INI_SIZE === $erro || UPLOAD_ERR_FORM_SIZE === $erro ) {
			self::aviso( 'error', $grande, self::VISTA, $volta, '#colab-importar' );
		}
		if ( UPLOAD_ERR_OK !== $erro || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			self::aviso( 'error', __( 'Escolle o ficheiro CSV que queres importar.', 'anpa-socios' ), self::VISTA, $volta, '#colab-importar' );
		}
		if ( 1 !== preg_match( '/\.csv$/i', $nome ) ) {
			self::aviso( 'error', __( 'O ficheiro non é un CSV: ten que acabar en .csv (texto separado por comas ou por punto e coma).', 'anpa-socios' ), self::VISTA, $volta, '#colab-importar' );
		}
		$tam = (int) @filesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable = rejected below.
		if ( $tam > ANPA_Socios_Colab_Importar::MAX_BYTES ) {
			self::aviso( 'error', $grande, self::VISTA, $volta, '#colab-importar' );
		}
		$texto = $tam > 0 ? (string) file_get_contents( $tmp ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded temporary file.
		$r     = ANPA_Socios_Colab_Importar::ler( $texto );
		if ( '' !== $r['erro'] ) {
			self::aviso( 'error', $r['erro'], self::VISTA, $volta, '#colab-importar' );
		}
		$filas = array();
		foreach ( $r['filas'] as $fila ) {
			// S1b: shop / application = error, contact = update proposal (with its id).
			$st                  = self::estado_importar( $fila );
			$fila['estado']      = $st[0];
			$fila['texto']       = $st[1];
			$fila['cambios']     = $st[2];
			$fila['contacto_id'] = (int) ( $st[3]['id'] ?? 0 );
			$filas[]             = $fila;
		}
		$token = wp_generate_password( 20, false, false );
		set_transient( self::chave_importar( $token ), array( 'filas' => $filas, 'ficheiro' => ANPA_Socios_Colab::texto( basename( $nome ), 120 ) ), 30 * MINUTE_IN_SECONDS );
		self::volver( 'cap_importar_vista', self::VISTA, array( 'importar_token' => $token ), '#colab-importar' );
	}

	/**
	 * 1.121.0: «Importar CSV», step 2: creates the ticked new rows and updates
	 * the ticked contacts. Only the row numbers come from the form (`sel[]`
	 * new rows, `actualizar[]` updates); the data are the ones kept
	 * server-side in step 1. S1b: everything is checked again against the
	 * database (ANPA_Socios_Colab_Importar::plan()): a new row that now
	 * matches a shop, an application or a contact is left out, and so is an
	 * update whose contact is gone or that no longer changes anything. Rows
	 * with errors (shops, applications, repeated in the file) never pass.
	 *
	 * @return void
	 */
	public static function handle_importar_confirmar(): void {
		self::gardar( 'anpa_colab_importar_confirmar' );
		$token = self::token_importar( 'post' );
		$garda = '' !== $token ? get_transient( self::chave_importar( $token ) ) : false;
		if ( ! is_array( $garda ) || ! is_array( $garda['filas'] ?? null ) ) {
			self::aviso( 'error', __( 'A vista previa caducou (dura 30 minutos) ou xa se importou. Sube o ficheiro outra vez.', 'anpa-socios' ), self::VISTA, array( 'importar' => 1 ), '#colab-importar' );
		}
		$sel = self::indices_post( 'sel' );
		$act = self::indices_post( 'actualizar' );
		if ( array() === $sel && array() === $act ) {
			self::aviso( 'warning', __( 'Non escolliches ningunha fila: non se importou nada.', 'anpa-socios' ), self::VISTA, array( 'importar_token' => $token ), '#colab-importar' );
		}
		delete_transient( self::chave_importar( $token ) ); // Used once: a second submit imports nothing.
		$filas   = (array) $garda['filas'];
		$novos   = 0;
		$mudados = 0;
		$plan    = ANPA_Socios_Colab_Importar::plan( $filas, $sel, $act, array( __CLASS__, 'estado_importar' ) );
		$gardados = array();
		foreach ( $plan as list( $que, $id, $datos ) ) {
			$res = ANPA_Socios_Colab_Captacion::gardar_contacto( $datos, $id, self::actor() );
			if ( is_wp_error( $res ) || (int) $res <= 0 ) {
				continue;
			}
			// 1.122.0: a contact with a link (new or changed) is downloaded below, if it is pending.
			if ( '' !== (string) ( $datos['logo_orixe'] ?? '' ) ) {
				$gardados[ (int) $res ] = (string) $datos['logo_orixe'];
			}
			if ( 'crear' === $que ) {
				ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'contacto_colab', (string) (int) $res, 'import' );
				++$novos;
			} else {
				ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'contacto_colab', (string) (int) $res, 'import_update' );
				++$mudados;
			}
		}
		$logos = self::logos_tras_importar( $gardados );
		/* translators: 1: contacts created, 2: contacts updated, 3: rows of the file left out */
		$texto = sprintf( __( 'Importados %1$d contactos novos; actualizados %2$d; omitidos %3$d.', 'anpa-socios' ), $novos, $mudados, count( $filas ) - $novos - $mudados ) . $logos;
		self::aviso( $novos + $mudados > 0 ? 'success' : 'warning', $texto, self::VISTA, array(), '#colab-contactos' );
	}

	/**
	 * 1.122.0: after an import, downloads the logos of the contacts that got a
	 * link, within one time budget. A contact keeps the logo it had until the
	 * new one downloads; the ones not done (a failure or no time) stay pending
	 * (ANPA_Socios_Colab_Captacion::logo_pendente()).
	 *
	 * @param  array<int,string> $gardados Contact id => its link.
	 * @return string Sentence for the notice ('' = no links).
	 */
	private static function logos_tras_importar( array $gardados ): string {
		if ( array() === $gardados ) {
			return '';
		}
		$fin = microtime( true ) + ANPA_Socios_Colab_Captacion::LOGOS_SEGUNDOS;
		foreach ( $gardados as $id => $url ) {
			if ( microtime( true ) >= $fin ) {
				break;
			}
			ANPA_Socios_Colab_Captacion::gardar_logo_contacto( (int) $id, array(), $url, false );
		}
		$resto = ANPA_Socios_Colab_Captacion::contar_logos_pendentes();
		if ( $resto <= 0 ) {
			return ' ' . __( 'Logos descargados.', 'anpa-socios' );
		}
		/* translators: %d: contacts whose logo is still to download */
		return ' ' . sprintf( __( 'Quedan %d logos por descargar: preme «Descargar logos pendentes» en Contactos.', 'anpa-socios' ), $resto );
	}

	/**
	 * 1.122.0: «Descargar logos pendentes»: downloads the pending logo links
	 * (no logo yet, or a link that is not the source of the current logo),
	 * within one time budget, and says how many remain. The ones that failed
	 * are tried again only after six hours and are reported apart.
	 *
	 * @return void
	 */
	public static function handle_logos_pendentes(): void {
		self::gardar( 'anpa_colab_logos_pendentes' );
		$r = ANPA_Socios_Colab_Captacion::descargar_logos_pendentes();
		/* translators: 1: logos downloaded, 2: links that failed, 3: contacts still pending */
		$texto = sprintf( __( 'Logos descargados: %1$d. Con erro: %2$d. Pendentes: %3$d.', 'anpa-socios' ), $r['feitos'], $r['fallados'], $r['restantes'] );
		if ( $r['bloqueados'] > 0 ) {
			/* translators: %d: links that failed and are blocked */
			$texto .= ' ' . sprintf( _n( '%d enlace fallou e volverá intentarse dentro de 6 horas.', '%d enlaces fallaron e volverán intentarse dentro de 6 horas.', $r['bloqueados'], 'anpa-socios' ), $r['bloqueados'] );
		}
		if ( $r['restantes'] > $r['bloqueados'] ) {
			$texto .= ' ' . __( 'Preme o botón outra vez para seguir.', 'anpa-socios' );
		}
		self::aviso( $r['restantes'] > 0 ? 'warning' : 'success', $texto, self::VISTA, array(), '#colab-contactos' );
	}

	/**
	 * 1.121.0: the ticked row numbers of the preview form (integers only).
	 *
	 * @param  string $k Field (`sel` or `actualizar`).
	 * @return array<int,bool>
	 */
	private static function indices_post( string $k ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by gardar(); only integers are kept.
		$cru = isset( $_POST[ $k ] ) && is_array( $_POST[ $k ] ) ? (array) wp_unslash( $_POST[ $k ] ) : array();
		$out = array();
		foreach ( $cru as $v ) {
			if ( is_scalar( $v ) && 1 === preg_match( '/^\d{1,4}$/', (string) $v ) ) {
				$out[ absint( $v ) ] = true;
			}
		}

		return $out;
	}

	/**
	 * 1.121.0 (S1b): the state of an import row against the database now:
	 * ANPA_Socios_Colab_Importar::estado() with the duplicates found and the
	 * full record of the matching contact (the one with the same email
	 * first), plus that record as the 4th item.
	 *
	 * @param  array<string,mixed> $fila Row from ANPA_Socios_Colab_Importar::ler().
	 * @return array{0:string,1:string,2:array<string,array{0:string,1:string}>,3:array<string,mixed>}
	 */
	public static function estado_importar( array $fila ): array {
		if ( array() !== (array) ( $fila['erros'] ?? array() ) || (int) ( $fila['repetida'] ?? 0 ) > 0 ) {
			return array_merge( ANPA_Socios_Colab_Importar::estado( $fila ), array( array() ) );
		}
		$d        = (array) ( $fila['datos'] ?? array() );
		$email    = strtolower( (string) ( $d['email'] ?? '' ) );
		$dups     = array();
		$contacto = array();
		foreach ( ANPA_Socios_Colab_Captacion::duplicados( (string) ( $d['nome'] ?? '' ), $email ) as $x ) {
			$tipo = (string) ( $x['tipo'] ?? '' );
			if ( 'contacto' === $tipo ) {
				$c = ANPA_Socios_Colab_Captacion::contacto( (int) ( $x['id'] ?? 0 ) );
				if ( ! is_array( $c ) ) {
					continue; // Gone meanwhile.
				}
				$mesmo = '' !== $email && strtolower( (string) ( $c['email'] ?? '' ) ) === $email;
				if ( array() === $contacto || ( $mesmo && strtolower( (string) ( $contacto['email'] ?? '' ) ) !== $email ) ) {
					$contacto = $c;
				}
				continue;
			}
			$dups[] = array( 'tipo' => $tipo, 'id' => (int) ( $x['id'] ?? 0 ), 'nome' => (string) ( $x['nome'] ?? '' ) );
		}

		return array_merge( ANPA_Socios_Colab_Importar::estado( $fila, $dups, $contacto ), array( $contacto ) );
	}

	/**
	 * 1.121.0: the transient of an import preview: per user and per token.
	 *
	 * @param  string $token Random token of the upload.
	 * @return string
	 */
	private static function chave_importar( string $token ): string {
		return 'anpa_colab_importar_' . get_current_user_id() . '_' . $token;
	}

	/**
	 * 1.121.0: the token of an import preview sent by the form ('post') or
	 * the link ('get'): 20 letters and digits, '' otherwise.
	 *
	 * @param  string $onde 'post' or 'get'.
	 * @return string
	 */
	private static function token_importar( string $onde ): string {
		// phpcs:disable WordPress.Security.NonceVerification -- POST: checked by gardar(); GET: read-only, the token only opens this user's own preview.
		$fonte = 'post' === $onde ? $_POST : $_GET;
		$t     = isset( $fonte['importar_token'] ) && is_scalar( $fonte['importar_token'] ) ? (string) wp_unslash( $fonte['importar_token'] ) : '';
		// phpcs:enable

		return 1 === preg_match( '/^[A-Za-z0-9]{20}$/', $t ) ? $t : '';
	}


	/**
	 * Publishes a new version of the agreement. Shops that accepted an older
	 * one keep it; they are not asked again.
	 *
	 * @return void
	 */
	public static function handle_acordo(): void {
		self::gardar( 'anpa_colab_acordo' );
		$chave = 'anpa_colab_acordo_form_' . get_current_user_id();
		// 1.118.0: «Restablecer o texto orixinal» without JavaScript: the factory
		// text goes back into the form; nothing is published.
		if ( ! empty( $_POST['orixinal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
			set_transient( $chave, ANPA_Socios_Colab::acordo_fabrica(), 5 * MINUTE_IN_SECONDS );
			self::aviso( 'info', __( 'O formulario ten de novo o texto orixinal do acordo. Aínda non se publicou nada: revísao e preme «Publicar».', 'anpa-socios' ), 'axustes', array(), '#colab-acordo' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked by gardar(); cleaned by limpar_acordo().
		$texto = isset( $_POST['texto'] ) && is_scalar( $_POST['texto'] ) ? (string) wp_unslash( $_POST['texto'] ) : '';
		$r     = ANPA_Socios_Colab::limpar_acordo( $texto );
		$limpo = (string) ( $r['texto'] ?? '' );
		$erro  = (string) ( $r['erro'] ?? '' );
		if ( '' !== $erro ) {
			set_transient( $chave, '' !== $limpo ? $limpo : sanitize_textarea_field( $texto ), 5 * MINUTE_IN_SECONDS );
			self::aviso( 'error', $erro, 'axustes', array(), '#colab-acordo' );
		}
		// 1.118.0: the {{variables}} take the data of Axustes xerais → Asociación now, on publishing.
		$v = ANPA_Socios_Colab_Captacion::publicar_modelo( $limpo, self::actor() );
		if ( is_wp_error( $v ) ) {
			set_transient( $chave, $limpo, 5 * MINUTE_IN_SECONDS );
			self::fallo( $v, 'axustes', array(), '#colab-acordo' );
		}
		/* translators: %d: version number */
		self::aviso( 'success', sprintf( __( 'Publicouse a versión %d do acordo de colaboración. Os comercios que xa aceptaron unha versión anterior consérvana.', 'anpa-socios' ), (int) $v ), 'axustes', array(), '#colab-acordo' );
	}

	/**
	 * Opens or closes the public «Quero colaborar» form. It cannot be opened
	 * while there is no agreement.
	 *
	 * @return void
	 */
	public static function handle_adhesion(): void {
		self::gardar( 'anpa_colab_adhesion' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$aberto = ! empty( $_POST['aberto'] );
		if ( $aberto && null === ANPA_Socios_Colab_Captacion::acordo_vixente() ) {
			self::volver( 'cap_sen_acordo', 'axustes', array(), '#colab-acordo' );
		}
		update_option( ANPA_Socios_Colab_Captacion::OPTION_ABERTO, $aberto ? '1' : '0', false );
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'colaboradores', 'adhesion', $aberto ? 'adhesion_aberta' : 'adhesion_pechada' );
		self::volver( $aberto ? 'cap_aberto' : 'cap_pechado', 'axustes', array(), '#colab-acordo' );
	}

	/**
	 * Registers that a shop the junta added by hand accepted the current
	 * agreement on paper: who signed it, the day and, optionally, the signed
	 * document (1.109.0).
	 *
	 * @return void
	 */
	public static function handle_aceptacion(): void {
		self::gardar( 'anpa_colab_aceptacion' );
		$id = self::id_post();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$persoa = isset( $_POST['persoa'] ) && is_scalar( $_POST['persoa'] ) ? self::corte( trim( sanitize_text_field( wp_unslash( (string) $_POST['persoa'] ) ) ), 120 ) : '';
		$ancora = '#colab-comercio-' . $id;
		if ( $id <= 0 ) {
			self::volver( 'erro', 'establecementos' );
		}
		if ( '' === $persoa ) {
			self::volver( 'cap_persoa', 'establecementos', array(), $ancora );
		}
		if ( null === ANPA_Socios_Colab_Captacion::acordo_vixente() ) {
			self::volver( 'cap_sen_acordo', 'establecementos', array(), $ancora );
		}
		$r = ANPA_Socios_Colab_Captacion::rexistrar_aceptacion( $id, $persoa, self::actor(), self::data_post(), self::ficheiro_post(), self::ligazon_post() );
		if ( true !== $r ) {
			self::fallo( $r, 'establecementos', array(), $ancora );
		}
		self::volver( 'cap_aceptacion', 'establecementos', array(), $ancora );
	}

	/**
	 * 1.109.0: uploads or replaces the signed document of a shop that accepted
	 * the agreement on paper.
	 *
	 * @return void
	 */
	public static function handle_acordo_subir(): void {
		self::gardar( 'anpa_colab_acordo_subir' );
		$id     = self::id_post();
		$ancora = '#colab-comercio-' . $id;
		if ( $id <= 0 ) {
			self::volver( 'erro', 'establecementos' );
		}
		$r = ANPA_Socios_Colab_Captacion::gardar_documento_acordo( $id, self::ficheiro_post(), self::actor(), self::ligazon_post() );
		if ( true !== $r ) {
			self::fallo( $r, 'establecementos', array(), $ancora );
		}
		self::volver( 'cap_doc_gardado', 'establecementos', array(), $ancora );
	}

	/**
	 * 1.109.0: sends the signed document of a shop to the admin as a download
	 * (`admin-post.php?action=anpa_colab_acordo_doc&id=…&_wpnonce=…`, the
	 * nonce bound to the shop). The file lives outside the web and is only
	 * ever read here.
	 *
	 * @return void
	 */
	public static function handle_acordo_doc(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Non tes permiso para facer isto.', 'anpa-socios' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked right below, bound to this id.
		$id = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		check_admin_referer( self::nonce_doc( $id ) );
		if ( ! self::disponible() ) {
			self::volver( 'cap_non_disponible', 'resumo' );
		}
		ANPA_Socios_Colab_Admin::rexeitar_se_apagado( 'anpa_colab_acordo_doc' ); // 1.110.0: the shops' screen is hidden while off.
		$c   = $id > 0 ? ANPA_Socios_Colab_Service::comercio( $id ) : null;
		$doc = is_array( $c ) ? ANPA_Socios_Colab_Captacion::documento_acordo( $c ) : null;
		if ( null === $doc ) {
			self::volver( 'cap_doc_non', 'establecementos', array(), $id > 0 ? '#colab-comercio-' . $id : '' );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'comercio_colab', (string) $id, 'acordo_doc_visto' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $doc['mime'] );
		header( 'Content-Disposition: attachment; filename="' . $doc['nome'] . '"' );
		header( 'Content-Length: ' . (string) (int) filesize( $doc['ruta'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		readfile( $doc['ruta'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- private file streamed to the admin.
		exit;
	}

	/**
	 * 1.109.0: the nonce action of the download link of one shop.
	 *
	 * @param  int $id Shop id.
	 * @return string
	 */
	public static function nonce_doc( int $id ): string {
		return 'anpa_colab_acordo_doc_' . $id;
	}

	/**
	 * 1.109.0: the escaped download link of a shop's signed document.
	 *
	 * @param  int $id Shop id.
	 * @return string Escaped URL.
	 */
	private static function url_doc( int $id ): string {
		return esc_url(
			add_query_arg(
				array(
					'action'   => 'anpa_colab_acordo_doc',
					'id'       => $id,
					'_wpnonce' => wp_create_nonce( self::nonce_doc( $id ) ),
				),
				admin_url( 'admin-post.php' )
			)
		);
	}

	/**
	 * 1.109.0: saves the standard message sent when an application is
	 * rejected, or goes back to the default text («Restaurar»).
	 *
	 * @return void
	 */
	public static function handle_rexeitamento(): void {
		self::gardar( 'anpa_colab_rexeitamento' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by gardar().
		$restaurar = ! empty( $_POST['restaurar'] );
		$texto     = $restaurar ? '' : self::motivo_post( ANPA_Socios_Colab::REXEITAMENTO_MAX, 'texto' );
		if ( ! $restaurar && '' === $texto ) {
			self::volver( 'cap_rexeitamento_vacio', 'axustes', array(), '#colab-rexeitamento' );
		}
		if ( ! ANPA_Socios_Colab_Captacion::gardar_mensaxe_rexeitamento( $texto, self::actor() ) ) {
			self::volver( 'erro', 'axustes', array(), '#colab-rexeitamento' );
		}
		self::volver( $restaurar ? 'cap_rexeitamento_orixe' : 'cap_rexeitamento', 'axustes', array(), '#colab-rexeitamento' );
	}

	// ── The «Captación» tab ───────────────────────────────────────────

	/**
	 * The tab: applications first, then the contacts (one screen, anchors).
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	public static function render_pestana( string $post ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		if ( ! self::disponible() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'A captación de colaboradores non está dispoñible nesta instalación.', 'anpa-socios' ) . '</p></div>';
			return;
		}
		echo '<p><a href="#colab-solicitudes">' . esc_html__( 'Solicitudes', 'anpa-socios' ) . '</a> · <a href="#colab-contactos">' . esc_html__( 'Contactos', 'anpa-socios' ) . '</a></p>';
		self::render_solicitudes( $post );
		self::render_contactos( $post );
	}

	/**
	 * Why the public form is closed, or that it is open.
	 *
	 * @return void
	 */
	private static function render_estado_formulario(): void {
		$axustes = esc_url( ANPA_Socios_Colab_Admin::url( 'axustes' ) . '#colab-acordo' );
		if ( null === ANPA_Socios_Colab_Captacion::acordo_vixente() ) {
			echo '<div class="notice notice-warning inline" style="max-width:860px"><p>' . esc_html__( 'O formulario «Quero colaborar» está pechado: aínda non hai acordo de colaboración publicado.', 'anpa-socios' ) . ' <a href="' . $axustes . '">' . esc_html__( 'Publicalo en Axustes', 'anpa-socios' ) . '</a></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			return;
		}
		if ( ! self::aberto() ) {
			echo '<div class="notice notice-warning inline" style="max-width:860px"><p>' . esc_html__( 'O formulario «Quero colaborar» está pechado: a xunta aínda non admite solicitudes pola web.', 'anpa-socios' ) . ' <a href="' . $axustes . '">' . esc_html__( 'Abrilo en Axustes', 'anpa-socios' ) . '</a></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			return;
		}
		$url = self::url_formulario();
		echo '<p>' . esc_html__( 'O formulario «Quero colaborar» admite solicitudes pola web.', 'anpa-socios' ) . ( '' !== $url ? ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Ver o formulario', 'anpa-socios' ) . '</a>' : '' ) . '</p>';
	}

	/**
	 * Applications: the waiting ones as cards, the resolved ones collapsed.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_solicitudes( string $post ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which application to edit.
		$editar = isset( $_GET['solicitude'] ) && is_scalar( $_GET['solicitude'] ) ? absint( wp_unslash( $_GET['solicitude'] ) ) : 0;
		$espera = array_merge( ANPA_Socios_Colab_Captacion::solicitudes( 'pendente' ), ANPA_Socios_Colab_Captacion::solicitudes( 'correccions' ) );

		echo '<h2 id="colab-solicitudes">' . esc_html__( 'Solicitudes para colaborar', 'anpa-socios' ) . ' (' . count( $espera ) . ')</h2>';
		self::render_estado_formulario();
		if ( array() === $espera ) {
			echo '<p>' . esc_html__( 'Non hai solicitudes pendentes de revisar.', 'anpa-socios' ) . '</p>';
		}
		foreach ( $espera as $s ) {
			self::render_solicitude( $post, (array) $s, (int) ( $s['id'] ?? 0 ) === $editar );
		}
		self::render_resoltas();
	}

	/**
	 * One waiting application: its data, the duplicates found and the actions.
	 *
	 * @param  string              $post   Escaped admin-post URL.
	 * @param  array<string,mixed> $s      Application row.
	 * @param  bool                $editar Whether its edit form is open.
	 * @return void
	 */
	private static function render_solicitude( string $post, array $s, bool $editar ): void {
		$id      = (int) ( $s['id'] ?? 0 );
		$estados = self::estados_solicitude();
		$estado  = (string) ( $s['estado'] ?? '' );
		echo '<div class="card" id="colab-solicitude-' . (int) $id . '" style="max-width:860px">';
		echo '<h3>' . esc_html( (string) ( $s['nome'] ?? '' ) ) . ' <small>(' . esc_html( (string) ( $estados[ $estado ] ?? $estado ) ) . ')</small></h3>';
		if ( 'correccions' === $estado && '' !== (string) ( $s['motivo'] ?? '' ) ) {
			echo '<p><strong>' . esc_html__( 'Correccións pedidas:', 'anpa-socios' ) . '</strong> ' . self::texto_plano( (string) $s['motivo'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- texto_plano() escapes.
		}
		$dups = self::duplicados_propios( ANPA_Socios_Colab_Captacion::duplicados( (string) ( $s['nome'] ?? '' ), (string) ( $s['email'] ?? '' ) ), 'solicitude', $id, $s );
		if ( array() !== $dups ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Xa hai un contacto / establecemento con este nome ou correo:', 'anpa-socios' ) . '</strong> ' . esc_html( self::texto_duplicados( $dups ) ) . '.</p></div>';
		}

		$responsable = trim( (string) ( $s['responsable'] ?? '' ) );
		$cargo       = trim( (string) ( $s['cargo'] ?? '' ) );
		$web         = (string) ( $s['url_web'] ?? '' );
		$acordo_v    = (int) ( $s['acordo_version'] ?? 0 );
		$aceptado    = (int) ( $s['aceptado_ts'] ?? 0 );
		$filas       = array(
			__( 'Categoría', 'anpa-socios' )            => esc_html( self::categoria( (string) ( $s['categoria'] ?? '' ) ) ),
			__( 'Persoa de contacto', 'anpa-socios' )   => esc_html( $responsable . ( '' !== $cargo ? ' (' . $cargo . ')' : '' ) ),
			__( 'Correo', 'anpa-socios' )               => esc_html( (string) ( $s['email'] ?? '' ) ),
			__( 'Teléfono', 'anpa-socios' )             => esc_html( (string) ( $s['telefono'] ?? '' ) ),
			__( 'Enderezo', 'anpa-socios' )             => self::texto_plano( (string) ( $s['enderezo'] ?? '' ) ),
			// 1.123.0: where it is (lugar, parroquia, concello, provincia).
			__( 'Lugar', 'anpa-socios' )                => esc_html( implode( ', ', array_filter( array( (string) ( $s['lugar'] ?? '' ), (string) ( $s['parroquia'] ?? '' ), (string) ( $s['concello'] ?? '' ), (string) ( $s['provincia'] ?? '' ) ), 'strlen' ) ) ),
			__( 'Web', 'anpa-socios' )                  => '' !== $web && '' !== esc_url( $web ) ? '<a href="' . esc_url( $web ) . '" rel="noopener noreferrer" target="_blank">' . esc_html( $web ) . '</a>' : '—',
			__( 'Descrición', 'anpa-socios' )           => self::texto_plano( (string) ( $s['descricion'] ?? '' ) ),
			__( 'Que propón ofrecer', 'anpa-socios' )   => self::texto_plano( (string) ( $s['vantaxe'] ?? '' ) ),
			// 1.109.0: the end date it asked for, if any.
			__( 'Colabora ata', 'anpa-socios' )         => esc_html( '' !== ANPA_Socios_Colab::data( $s['colabora_ata'] ?? '' ) ? ANPA_Socios_Colab::texto_colaboracion( (string) $s['colabora_ata'] ) : '' ),
			/* translators: 1: agreement version, 2: date and time */
			__( 'Acordo aceptado', 'anpa-socios' )      => esc_html( $acordo_v > 0 ? sprintf( __( 'Versión %1$d, o %2$s', 'anpa-socios' ), $acordo_v, self::data_hora( $aceptado ) ) : '—' ),
			__( 'Solicitude enviada', 'anpa-socios' )   => esc_html( self::data_hora( (int) ( $s['creado_ts'] ?? 0 ) ) ),
			// 1.122.0: the logo the application came with (the junta reviews it).
			__( 'Logo', 'anpa-socios' )                 => self::logo_html( (int) ( $s['logo_id'] ?? 0 ), 96 ),
		);
		echo '<table class="widefat striped"><tbody>';
		foreach ( $filas as $etiqueta => $html ) {
			echo '<tr><th scope="row" style="width:30%">' . esc_html( $etiqueta ) . '</th><td>' . ( '' !== $html ? $html : '—' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each cell escaped above.
		}
		echo '</tbody></table>';

		if ( $editar ) {
			self::render_solicitude_editar( $post, $s );
			echo '</div>';
			return;
		}

		echo '<form method="post" action="' . $post . '" style="margin-top:12px"><input type="hidden" name="action" value="anpa_colab_solicitude"><input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="resolver" value="aprobar">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_solicitude' );
		echo self::casa_benvida(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- casa_benvida() escapes.
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Aprobar', 'anpa-socios' ) . '</button> <a class="button" href="' . esc_url( add_query_arg( 'solicitude', $id, ANPA_Socios_Colab_Admin::url( self::VISTA ) ) . '#colab-solicitude-' . $id ) . '">' . esc_html__( 'Editar', 'anpa-socios' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Ao aprobala créase o establecemento co correo da solicitude. Coa casa marcada recibe o correo de benvida coa ligazón do seu panel e da axuda; se a desmarcas, non se envía e tes que darlle ti a ligazón. «Editar» serve para corrixir erros antes de aprobar.', 'anpa-socios' ) . '</p></form>';

		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_solicitude"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_solicitude' );
		echo '<p><label for="colab-motivo-' . (int) $id . '">' . esc_html__( 'Que hai que corrixir (envíase por correo a quen enviou a solicitude)', 'anpa-socios' ) . '</label><br><textarea id="colab-motivo-' . (int) $id . '" name="motivo" rows="2" class="large-text" maxlength="500" required></textarea></p>';
		echo '<p><button type="submit" name="resolver" value="correccions" class="button">' . esc_html__( 'Pedir correccións', 'anpa-socios' ) . '</button></p></form>';

		// 1.109.0: rejecting sends the standard message, which can be changed before sending.
		echo '<details style="margin-top:8px"><summary>' . esc_html__( 'Rexeitar a solicitude', 'anpa-socios' ) . '</summary>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_solicitude"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_solicitude' );
		echo '<p><label for="colab-rexeitar-' . (int) $id . '">' . esc_html__( 'Mensaxe que se envía por correo', 'anpa-socios' ) . '</label><br><textarea id="colab-rexeitar-' . (int) $id . '" name="motivo" rows="5" class="large-text" maxlength="' . (int) ANPA_Socios_Colab::REXEITAMENTO_MAX . '" required aria-describedby="colab-rexeitar-' . (int) $id . '-axuda">' . esc_textarea( ANPA_Socios_Colab_Captacion::mensaxe_rexeitamento() ) . '</textarea></p>';
		echo '<p class="description" id="colab-rexeitar-' . (int) $id . '-axuda">' . esc_html__( 'Esta é a mensaxe estándar. Podes cambiala antes de enviala.', 'anpa-socios' ) . '</p>';
		echo '<p><button type="submit" name="resolver" value="rexeitar" class="button">' . esc_html__( 'Rexeitar', 'anpa-socios' ) . '</button></p></form></details>';
		echo '</div>';
	}

	/**
	 * The edit form of a waiting application (same fields as the public one).
	 *
	 * @param  string              $post Escaped admin-post URL.
	 * @param  array<string,mixed> $s    Application row.
	 * @return void
	 */
	private static function render_solicitude_editar( string $post, array $s ): void {
		$id    = (int) ( $s['id'] ?? 0 );
		$erros = array();
		$garda = get_transient( 'anpa_colab_solicitude_form_' . get_current_user_id() );
		if ( is_array( $garda ) && (int) ( $garda['id'] ?? 0 ) === $id ) {
			delete_transient( 'anpa_colab_solicitude_form_' . get_current_user_id() );
			$s     = array_merge( $s, (array) ( $garda['datos'] ?? array() ) );
			$erros = (array) ( $garda['erros'] ?? array() );
		}
		echo '<h4>' . esc_html__( 'Corrixir a solicitude', 'anpa-socios' ) . '</h4>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_solicitude_editar"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_solicitude_editar' );
		echo '<table class="form-table" role="presentation"><tbody>';
		$campos = array(
			'nome'        => array( __( 'Nome do comercio', 'anpa-socios' ), 'text', 120, true ),
			'responsable' => array( __( 'Persoa de contacto', 'anpa-socios' ), 'text', 60, true ),
			'cargo'       => array( __( 'Cargo', 'anpa-socios' ), 'text', 60, false ),
			'email'       => array( __( 'Correo', 'anpa-socios' ), 'email', 190, true ),
			'telefono'    => array( __( 'Teléfono', 'anpa-socios' ), 'text', 30, false ),
			'enderezo'    => array( __( 'Enderezo', 'anpa-socios' ), 'text', 200, false ),
			'url_web'     => array( __( 'Web', 'anpa-socios' ), 'url', 512, false ),
			'instagram'   => array( __( 'Instagram', 'anpa-socios' ), 'text', 190, false ),
		);
		foreach ( $campos as $k => $def ) {
			if ( 'enderezo' === $k ) {
				echo self::filas_enderezo( 'solicitude', 'colab-sol-' . $id, $s, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filas_enderezo() escapes.
				continue;
			}
			echo self::fila_input( 'solicitude', 'colab-sol-' . $id . '-' . $k, $k, $def[0], $def[1], (int) $def[2], (string) ( $s[ $k ] ?? '' ), (bool) $def[3], $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
			if ( 'nome' === $k ) {
				echo self::fila_categoria( 'solicitude', 'colab-sol-' . $id . '-categoria', (string) ( $s['categoria'] ?? '' ), $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_categoria() escapes.
			}
		}
		echo self::fila_textarea( 'solicitude', 'colab-sol-' . $id . '-descricion', 'descricion', __( 'Descrición', 'anpa-socios' ), 400, (string) ( $s['descricion'] ?? '' ), $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_textarea() escapes.
		echo self::fila_textarea( 'solicitude', 'colab-sol-' . $id . '-vantaxe', 'vantaxe', __( 'Que propón ofrecer', 'anpa-socios' ), 400, (string) ( $s['vantaxe'] ?? '' ), $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_textarea() escapes.
		// 1.109.0: the optional last day of the collaboration (empty = no end date).
		echo '<tr><th scope="row"><label for="colab-sol-' . (int) $id . '-colabora-ata">' . esc_html__( 'Colabora ata (opcional)', 'anpa-socios' ) . '</label></th><td><input type="date" id="colab-sol-' . (int) $id . '-colabora-ata" name="solicitude[colabora_ata]" value="' . esc_attr( ANPA_Socios_Colab::data( $s['colabora_ata'] ?? '' ) ) . '"><p class="description">' . esc_html__( 'Baleiro quere dicir sen data de fin.', 'anpa-socios' ) . '</p>' . self::erro_campo( $erros, 'colabora_ata' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- erro_campo() escapes.
		echo '</tbody></table>';
		submit_button( __( 'Gardar a solicitude', 'anpa-socios' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( ANPA_Socios_Colab_Admin::url( self::VISTA ) . '#colab-solicitude-' . $id ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></form>';
	}

	/**
	 * The resolved applications (approved / rejected, the latest ones).
	 *
	 * @return void
	 */
	private static function render_resoltas(): void {
		$resoltas = self::ultimas_resoltas( array_merge( ANPA_Socios_Colab_Captacion::solicitudes( 'aprobada' ), ANPA_Socios_Colab_Captacion::solicitudes( 'rexeitada' ) ) );
		$estados  = self::estados_solicitude();
		echo '<details id="colab-solicitudes-resoltas" style="max-width:1100px;margin:16px 0"><summary><strong>' . esc_html__( 'Solicitudes resoltas', 'anpa-socios' ) . '</strong> (' . count( $resoltas ) . ')</summary>';
		/* translators: %d: how many are shown */
		echo '<p class="description">' . esc_html( sprintf( __( 'As %d máis recentes. As rexeitadas bórranse 90 días despois da decisión.', 'anpa-socios' ), self::RESOLTAS_MAX ) ) . '</p>';
		if ( array() === $resoltas ) {
			echo '<p>' . esc_html__( 'Aínda non hai solicitudes resoltas.', 'anpa-socios' ) . '</p></details>';
			return;
		}
		echo '<table class="widefat striped" data-colab-taboa><thead><tr><th>' . esc_html__( 'Establecemento', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Estado', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Data', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Resolta por', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Motivo', 'anpa-socios' ) . '</th></tr></thead><tbody>';
		foreach ( $resoltas as $s ) {
			$estado = (string) ( $s['estado'] ?? '' );
			$nome   = esc_html( (string) ( $s['nome'] ?? '' ) );
			if ( 'aprobada' === $estado && (int) ( $s['comercio_id'] ?? 0 ) > 0 ) {
				$nome = '<a href="' . esc_url( ANPA_Socios_Colab_Admin::url( 'establecementos' ) ) . '">' . $nome . '</a>';
			}
			echo '<tr id="colab-solicitude-' . (int) ( $s['id'] ?? 0 ) . '"><td>' . $nome . '</td><td>' . esc_html( (string) ( $estados[ $estado ] ?? $estado ) ) . '</td><td data-orde="' . (int) ( $s['resolta_ts'] ?? 0 ) . '">' . esc_html( self::data_hora( (int) ( $s['resolta_ts'] ?? 0 ) ) ) . '</td><td>' . esc_html( '' !== (string) ( $s['resolta_por'] ?? '' ) ? (string) $s['resolta_por'] : '—' ) . '</td><td>' . ( '' !== (string) ( $s['motivo'] ?? '' ) ? self::texto_plano( (string) $s['motivo'] ) : '—' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		}
		echo '</tbody></table></details>';
	}

	/**
	 * The resolved applications, newest decision first, at most RESOLTAS_MAX.
	 *
	 * @param  array<int,array<string,mixed>> $filas Approved and rejected rows.
	 * @return array<int,array<string,mixed>>
	 */
	private static function ultimas_resoltas( array $filas ): array {
		$filas = array_values( array_filter( $filas, 'is_array' ) );
		usort(
			$filas,
			static function ( array $a, array $b ): int {
				return array( (int) ( $b['resolta_ts'] ?? 0 ), (int) ( $b['id'] ?? 0 ) ) <=> array( (int) ( $a['resolta_ts'] ?? 0 ), (int) ( $a['id'] ?? 0 ) );
			}
		);

		return array_slice( $filas, 0, self::RESOLTAS_MAX );
	}

	// ── Contacts ──────────────────────────────────────────────────────

	/**
	 * The contacts filter: the state from the link (GET) or the form, the
	 * text only from the form (POST + nonce), so a name or an e-mail typed
	 * as the search never ends up in a URL.
	 *
	 * @return array{estado:string,texto:string}
	 */
	private static function filtros_contactos(): array {
		$estado = '';
		$texto  = '';
		// phpcs:disable WordPress.Security.NonceVerification -- nonce checked below for the POST; the GET state is read-only navigation.
		$nonce = isset( $_POST['_colab_filtro_nonce'] ) && is_scalar( $_POST['_colab_filtro_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['_colab_filtro_nonce'] ) ) : '';
		if ( '' !== $nonce && wp_verify_nonce( $nonce, 'anpa_colab_contactos_filtrar' ) && current_user_can( self::CAP ) ) {
			$estado = isset( $_POST['estado_contacto'] ) && is_scalar( $_POST['estado_contacto'] ) ? sanitize_key( wp_unslash( (string) $_POST['estado_contacto'] ) ) : '';
			$texto  = isset( $_POST['texto_contacto'] ) && is_scalar( $_POST['texto_contacto'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['texto_contacto'] ) ) ) : '';
		} elseif ( isset( $_GET['estado_contacto'] ) && is_scalar( $_GET['estado_contacto'] ) ) {
			$estado = sanitize_key( wp_unslash( (string) $_GET['estado_contacto'] ) );
		}
		// phpcs:enable

		return self::filtros_limpos( $estado, $texto );
	}

	/**
	 * The contacts filter, whitelisted: a known state or '', a short text.
	 *
	 * @param  string $estado State slug.
	 * @param  string $texto  Search text.
	 * @return array{estado:string,texto:string}
	 */
	private static function filtros_limpos( string $estado, string $texto ): array {
		return array(
			'estado' => isset( self::estados_contacto()[ $estado ] ) ? $estado : '',
			'texto'  => self::corte( trim( $texto ), 100 ),
		);
	}

	/**
	 * Contacts: filter, delete confirmation, the table and the form.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_contactos( string $post ): void {
		$f       = self::filtros_contactos();
		$estados = self::estados_contacto();
		$aqui    = ANPA_Socios_Colab_Admin::url( self::VISTA );

		echo '<h2 id="colab-contactos">' . esc_html__( 'Contactos', 'anpa-socios' ) . '</h2>';
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'Os comercios cos que a xunta falou ou quere falar para que se unan á rede: quen os contactou, cando e como quedou. Só os ve a xunta.', 'anpa-socios' ) . '</p>';
		// 1.121.0: «Importar CSV» takes the place of the list while it is open.
		if ( self::render_importar( $post ) ) {
			return;
		}

		echo '<form method="post" action="' . esc_url( $aqui . '#colab-contactos' ) . '" style="margin:12px 0">';
		wp_nonce_field( 'anpa_colab_contactos_filtrar', '_colab_filtro_nonce', false );
		echo '<label>' . esc_html__( 'Estado', 'anpa-socios' ) . ' <select name="estado_contacto"><option value="">' . esc_html__( 'Todos', 'anpa-socios' ) . '</option>';
		foreach ( $estados as $slug => $etiqueta ) {
			echo '<option value="' . esc_attr( (string) $slug ) . '"' . selected( $f['estado'], (string) $slug, false ) . '>' . esc_html( (string) $etiqueta ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label>' . esc_html__( 'Buscar', 'anpa-socios' ) . ' <input type="search" name="texto_contacto" maxlength="100" value="' . esc_attr( $f['texto'] ) . '" placeholder="' . esc_attr__( 'Nome, persoa, correo…', 'anpa-socios' ) . '"></label> ';
		submit_button( __( 'Filtrar', 'anpa-socios' ), 'secondary', '', false );
		echo ' <a class="button-link" href="' . esc_url( $aqui . '#colab-contactos' ) . '">' . esc_html__( 'Quitar os filtros', 'anpa-socios' ) . '</a>';
		echo ' <a class="button" href="' . esc_url( add_query_arg( 'contacto', 0, $aqui ) . '#colab-contacto-form' ) . '">' . esc_html__( 'Engadir contacto', 'anpa-socios' ) . '</a>';
		echo ' <a class="button" href="' . esc_url( add_query_arg( 'importar', 1, $aqui ) . '#colab-importar' ) . '">' . esc_html__( 'Importar CSV', 'anpa-socios' ) . '</a>';
		echo '</form>';
		// 1.122.0: links of logos that are still to download (a CSV import that ran out of time).
		$pendentes = ANPA_Socios_Colab_Captacion::contar_logos_pendentes();
		if ( $pendentes > 0 ) {
			echo '<form method="post" action="' . $post . '" style="margin:0 0 12px"><input type="hidden" name="action" value="anpa_colab_logos_pendentes">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
			wp_nonce_field( 'anpa_colab_logos_pendentes' );
			/* translators: %d: contacts whose logo link is still to download */
			echo esc_html( sprintf( _n( 'Hai %d logo por descargar. ', 'Hai %d logos por descargar. ', $pendentes, 'anpa-socios' ), $pendentes ) ) . '<button type="submit" class="button">' . esc_html__( 'Descargar logos pendentes', 'anpa-socios' ) . '</button></form>';
		}

		self::render_contacto_borrar( $post );

		$filtros = array();
		if ( '' !== $f['estado'] ) {
			$filtros['estado'] = $f['estado'];
		}
		if ( '' !== $f['texto'] ) {
			$filtros['texto'] = $f['texto'];
		}
		$lista = ANPA_Socios_Colab_Captacion::contactos( $filtros );
		// 1.110.0: the contacts that became collaborating shops stand out.
		echo '<p class="description"><span style="display:inline-block;width:12px;height:12px;background:#d8f3dc;border-left:4px solid #1e7e34;vertical-align:middle"></span> ' . esc_html__( 'Os contactos que xa son establecementos colaboradores van marcados en verde, co estado «Colaborador».', 'anpa-socios' ) . '</p>';
		if ( array() === $lista ) {
			echo '<p>' . esc_html( array() === $filtros ? __( 'Aínda non hai contactos.', 'anpa-socios' ) : __( 'Non hai contactos con este filtro.', 'anpa-socios' ) ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:1300px" data-colab-taboa><thead><tr><th>' . esc_html__( 'Establecemento', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Categoría', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Lugar', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Persoa', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Teléfono', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Correo', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Estado', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Contactou', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Cando', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Observacións', 'anpa-socios' ) . '</th><th data-sen-orde></th></tr></thead><tbody>';
			foreach ( $lista as $c ) {
				$c      = (array) $c;
				$id     = (int) ( $c['id'] ?? 0 );
				$estado = (string) ( $c['estado'] ?? '' );
				$cando  = (int) ( $c['contactado_ts'] ?? 0 );
				$colab  = ANPA_Socios_Colab_Captacion::contacto_colaborador( $c );
				$etiq   = $colab ? (string) ( $estados['colaborador'] ?? 'Colaborador' ) : (string) ( $estados[ $estado ] ?? $estado );
				echo '<tr id="colab-contacto-' . (int) $id . '"' . ( $colab ? ' class="anpa-colab-contacto-colaborador" style="background:#d8f3dc;box-shadow:inset 4px 0 0 #1e7e34"' : '' ) . '><td>' . self::logo_html( (int) ( $c['logo_id'] ?? 0 ), 32, false ) . '<strong>' . esc_html( (string) ( $c['nome'] ?? '' ) ) . '</strong>' . self::ligazons_contacto( $c ) . '</td><td>' . esc_html( self::categoria( (string) ( $c['categoria'] ?? '' ) ) ) . '</td><td>' . esc_html( '' !== (string) ( $c['lugar'] ?? '' ) ? (string) $c['lugar'] : (string) ( $c['parroquia'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $c['persoa'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $c['telefono'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $c['email'] ?? '' ) ) . '</td><td data-orde="' . (int) array_search( $colab ? 'colaborador' : $estado, array_keys( $estados ), true ) . '">' . ( $colab ? '<strong style="color:#1e7e34">' . esc_html( $etiq ) . '</strong>' : esc_html( $etiq ) ) . '</td><td>' . esc_html( (string) ( $c['contactado_por'] ?? '' ) ) . '</td><td data-orde="' . (int) $cando . '">' . esc_html( $cando > 0 ? wp_date( 'j/n/Y', $cando ) : '—' ) . '</td><td>' . esc_html( self::curto( (string) ( $c['observacions'] ?? '' ), 80 ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- logo_html() and ligazons_contacto() escape.
				echo '<a class="button button-small" href="' . esc_url( add_query_arg( 'contacto', $id, $aqui ) . '#colab-contacto-form' ) . '">' . esc_html__( 'Editar', 'anpa-socios' ) . '</a> ';
				echo '<a class="button button-small" href="' . esc_url( add_query_arg( 'borrar_contacto', $id, $aqui ) . '#colab-contacto-borrar' ) . '">' . esc_html__( 'Borrar', 'anpa-socios' ) . '</a>';
				if ( ! $colab ) {
					echo self::form_pasar_colaborador( $post, $c ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form_pasar_colaborador() escapes.
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		self::render_contacto_form( $post );
	}

	/**
	 * 1.110.0: the collapsed «Pasar a establecemento colaborador» form of a
	 * contact: the login email of the shop (the contact's, editable) and
	 * whether to send the welcome email.
	 *
	 * @param  string              $post Escaped admin-post URL.
	 * @param  array<string,mixed> $c    Contact row.
	 * @return string Escaped HTML.
	 */
	private static function form_pasar_colaborador( string $post, array $c ): string {
		$id = (int) ( $c['id'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: reopen after an error.
		$aberto = isset( $_GET['pasar_contacto'] ) && is_scalar( $_GET['pasar_contacto'] ) && absint( wp_unslash( $_GET['pasar_contacto'] ) ) === $id;

		return '<details style="margin-top:6px"' . ( $aberto ? ' open' : '' ) . '><summary>' . esc_html__( 'Pasar a establecemento colaborador', 'anpa-socios' ) . '</summary>'
			. '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_contacto_colaborador"><input type="hidden" name="id" value="' . $id . '">'
			. wp_nonce_field( 'anpa_colab_contacto_colaborador', '_wpnonce', true, false )
			. '<p class="description">' . esc_html__( 'Créase o establecemento cos datos deste contacto e o contacto queda marcado como «Colaborador». Despois, en Establecementos, podes rexistrar que asinou o acordo.', 'anpa-socios' ) . '</p>'
			. '<p><label for="colab-pasar-email-' . $id . '">' . esc_html__( 'Correo para entrar no panel', 'anpa-socios' ) . '</label><br><input type="email" id="colab-pasar-email-' . $id . '" name="email" value="' . esc_attr( (string) ( $c['email'] ?? '' ) ) . '" maxlength="190" required></p>'
			. self::casa_benvida()
			. '<p><button type="submit" class="button button-small button-primary">' . esc_html__( 'Crear o establecemento', 'anpa-socios' ) . '</button></p></form></details>';
	}

	/**
	 * Links of a contact to its application or its shop.
	 *
	 * @param  array<string,mixed> $c Contact row.
	 * @return string Escaped HTML ('' = none).
	 */
	private static function ligazons_contacto( array $c ): string {
		$out = array();
		$sol = (int) ( $c['solicitude_id'] ?? 0 );
		$com = (int) ( $c['comercio_id'] ?? 0 );
		if ( $sol > 0 ) {
			$out[] = '<a href="' . esc_url( ANPA_Socios_Colab_Admin::url( self::VISTA ) . '#colab-solicitude-' . $sol ) . '">' . esc_html__( 'Ver a solicitude', 'anpa-socios' ) . '</a>';
		}
		if ( $com > 0 ) {
			// 1.117.0: a shop that left the network is no longer «already» one.
			$texto = ANPA_Socios_Colab_Captacion::contacto_colaborador( $c ) ? __( 'Xa é establecemento colaborador', 'anpa-socios' ) : __( 'Foi establecemento colaborador (agora de baixa)', 'anpa-socios' );
			$out[] = '<a href="' . esc_url( ANPA_Socios_Colab_Admin::url( 'establecementos' ) ) . '">' . esc_html( $texto ) . '</a>';
		}

		// 1.122.0: a doubtful logo, for the junta to look at.
		if ( ! empty( $c['logo_revisar'] ) ) {
			$out[] = '<strong>' . esc_html__( 'Logo para revisar', 'anpa-socios' ) . '</strong>';
		}

		return array() === $out ? '' : '<br><small>' . implode( ' · ', $out ) . '</small>';
	}

	/**
	 * The confirmation box of «Borrar» (no JavaScript).
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_contacto_borrar( string $post ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which contact to confirm.
		$id = isset( $_GET['borrar_contacto'] ) && is_scalar( $_GET['borrar_contacto'] ) ? absint( wp_unslash( $_GET['borrar_contacto'] ) ) : 0;
		$c  = $id > 0 ? ANPA_Socios_Colab_Captacion::contacto( $id ) : null;
		if ( ! is_array( $c ) ) {
			return;
		}
		echo '<div id="colab-contacto-borrar" class="notice notice-warning inline" style="max-width:860px"><p><strong>';
		/* translators: %s: business name */
		echo esc_html( sprintf( __( 'Borrar o contacto «%s»?', 'anpa-socios' ), (string) ( $c['nome'] ?? '' ) ) );
		echo '</strong></p><p>' . esc_html__( 'Bórrase da lista de contactos. Non se pode desfacer. A solicitude ou o establecemento ligados, se os hai, non se tocan.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_contacto_borrar"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_contacto_borrar' );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Si, borrar o contacto', 'anpa-socios' ) . '</button> <a class="button" href="' . esc_url( ANPA_Socios_Colab_Admin::url( self::VISTA ) . '#colab-contactos' ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></p></form></div>';
	}

	/**
	 * «Engadir contacto» / edit form, collapsed unless asked for.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_contacto_form( string $post ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which contact to edit.
		$pedido = isset( $_GET['contacto'] ) && is_scalar( $_GET['contacto'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which contact to edit.
		$id    = $pedido ? absint( wp_unslash( $_GET['contacto'] ) ) : 0;
		$c     = $id > 0 ? ANPA_Socios_Colab_Captacion::contacto( $id ) : null;
		$id    = is_array( $c ) ? $id : 0;
		$c     = is_array( $c ) ? $c : array( 'contactado_por' => self::nome_actor() );
		$erros = array();
		$garda = get_transient( 'anpa_colab_contacto_form_' . get_current_user_id() );
		if ( is_array( $garda ) && (int) ( $garda['id'] ?? 0 ) === $id ) {
			delete_transient( 'anpa_colab_contacto_form_' . get_current_user_id() );
			$c      = array_merge( $c, (array) ( $garda['datos'] ?? array() ) );
			$erros  = (array) ( $garda['erros'] ?? array() );
			$pedido = true;
		}
		$ts   = (int) ( $c['contactado_ts'] ?? 0 );
		$data = $ts > 0 ? wp_date( 'Y-m-d', $ts ) : '';

		echo '<details id="colab-contacto-form" style="max-width:860px;margin:16px 0"' . ( $pedido ? ' open' : '' ) . '><summary><strong>' . esc_html( $id > 0 ? __( 'Editar contacto', 'anpa-socios' ) : __( 'Engadir contacto', 'anpa-socios' ) ) . '</strong></summary>';
		echo '<form method="post" action="' . $post . '" enctype="multipart/form-data"><input type="hidden" name="action" value="anpa_colab_contacto"><input type="hidden" name="id" value="' . (int) $id . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_contacto' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo self::fila_input( 'contacto', 'colab-ct-nome', 'nome', __( 'Establecemento', 'anpa-socios' ), 'text', 120, (string) ( $c['nome'] ?? '' ), true, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
		echo self::fila_categoria( 'contacto', 'colab-ct-categoria', (string) ( $c['categoria'] ?? '' ), $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_categoria() escapes.
		echo self::fila_input( 'contacto', 'colab-ct-persoa', 'persoa', __( 'Persoa de contacto', 'anpa-socios' ), 'text', 60, (string) ( $c['persoa'] ?? '' ), false, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
		echo self::fila_input( 'contacto', 'colab-ct-telefono', 'telefono', __( 'Teléfono', 'anpa-socios' ), 'text', 30, (string) ( $c['telefono'] ?? '' ), false, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
		echo self::fila_input( 'contacto', 'colab-ct-email', 'email', __( 'Correo', 'anpa-socios' ), 'email', 190, (string) ( $c['email'] ?? '' ), false, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
		// 1.123.0: the address: street, lugar, parroquia, concello and provincia.
		echo self::filas_enderezo( 'contacto', 'colab-ct', $c, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filas_enderezo() escapes.
		// 1.121.0: web and Instagram of the contact.
		echo self::fila_input( 'contacto', 'colab-ct-web', 'web', __( 'Web', 'anpa-socios' ), 'url', 512, (string) ( $c['web'] ?? '' ), false, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
		echo self::fila_input( 'contacto', 'colab-ct-instagram', 'instagram', __( 'Instagram', 'anpa-socios' ), 'text', 190, (string) ( $c['instagram'] ?? '' ), false, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
		// 1.122.0: the logo, a file or a link, and the «Logo para revisar» mark.
		$logo_id = (int) ( $c['logo_id'] ?? 0 );
		$previa  = $logo_id > 0 ? wp_get_attachment_image_url( $logo_id, 'thumbnail' ) : '';
		echo '<tr><th scope="row"><label for="colab-ct-logo-ficheiro">' . esc_html__( 'Logo', 'anpa-socios' ) . '</label></th><td>';
		if ( is_string( $previa ) && '' !== $previa ) {
			echo '<p><img src="' . esc_url( $previa ) . '" alt="' . esc_attr__( 'Logo actual', 'anpa-socios' ) . '" style="max-width:120px;max-height:120px">' . ANPA_Socios_Colab_Admin::editar_imaxe( $logo_id ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- editar_imaxe() escapes.
			echo '<p><label><input type="checkbox" name="contacto[logo_quitar]" value="1"> ' . esc_html__( 'Quitar o logo', 'anpa-socios' ) . '</label></p>';
		}
		echo '<input type="file" id="colab-ct-logo-ficheiro" name="logo_ficheiro" accept="image/jpeg,image/png,image/webp"> ' . esc_html__( 'ou un enlace á imaxe:', 'anpa-socios' ) . ' <input type="url" id="colab-ct-logo-orixe" name="contacto[logo_orixe]" maxlength="500" class="regular-text" value="' . esc_attr( (string) ( $c['logo_orixe'] ?? '' ) ) . '">' . self::erro_campo( $erros, 'logo_orixe' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- erro_campo() escapes.
		echo '<p class="description">' . esc_html__( 'JPG, PNG ou WebP. O enlace descárgase unha soa vez e a imaxe pásase ao establecemento cando se faga colaborador.', 'anpa-socios' ) . '</p>';
		echo '<p><label><input type="checkbox" name="contacto[logo_revisar]" value="1"' . checked( ! empty( $c['logo_revisar'] ), true, false ) . '> ' . esc_html__( 'Logo para revisar', 'anpa-socios' ) . '</label></p>';
		echo '</td></tr>';
		$estado = (string) ( $c['estado'] ?? '' );
		echo '<tr><th scope="row"><label for="colab-ct-estado">' . esc_html__( 'Estado', 'anpa-socios' ) . '</label></th><td><select id="colab-ct-estado" name="contacto[estado]">';
		foreach ( self::estados_contacto() as $slug => $etiqueta ) {
			echo '<option value="' . esc_attr( (string) $slug ) . '"' . selected( $estado, (string) $slug, false ) . '>' . esc_html( (string) $etiqueta ) . '</option>';
		}
		echo '</select>' . self::erro_campo( $erros, 'estado' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- erro_campo() escapes.
		echo self::fila_input( 'contacto', 'colab-ct-por', 'contactado_por', __( 'Quen contactou', 'anpa-socios' ), 'text', 190, (string) ( $c['contactado_por'] ?? '' ), false, $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_input() escapes.
		echo '<tr><th scope="row"><label for="colab-ct-data">' . esc_html__( 'Data do contacto', 'anpa-socios' ) . '</label></th><td><input type="date" id="colab-ct-data" name="contacto[contactado_data]" value="' . esc_attr( $data ) . '">' . self::erro_campo( $erros, 'contactado_ts' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- erro_campo() escapes.
		echo self::fila_textarea( 'contacto', 'colab-ct-observacions', 'observacions', __( 'Observacións', 'anpa-socios' ), 1000, (string) ( $c['observacions'] ?? '' ), $erros ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fila_textarea() escapes.
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Se xa hai un contacto, unha solicitude ou un establecemento co mesmo nome ou correo, gárdase igual e avísase.', 'anpa-socios' ) . '</p>';
		submit_button( $id > 0 ? __( 'Gardar contacto', 'anpa-socios' ) : __( 'Engadir contacto', 'anpa-socios' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( ANPA_Socios_Colab_Admin::url( self::VISTA ) . '#colab-contactos' ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></form></details>';
	}

	// ── Contacts: «Importar CSV» (1.121.0) ────────────────────────────

	/**
	 * The import screen when asked for (`&importar=1`) or the preview of an
	 * uploaded file (`&importar_token=…`).
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return bool Whether it was printed (the contacts list is then left out).
	 */
	private static function render_importar( string $post ): bool {
		$token = self::token_importar( 'get' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: open the screen.
		$pedido = isset( $_GET['importar'] ) || '' !== $token;
		if ( ! $pedido ) {
			return false;
		}
		$aqui = ANPA_Socios_Colab_Admin::url( self::VISTA );
		echo '<div id="colab-importar" class="card" style="max-width:1300px">';
		if ( '' !== $token ) {
			$garda = get_transient( self::chave_importar( $token ) );
			if ( is_array( $garda ) && is_array( $garda['filas'] ?? null ) ) {
				self::render_importar_vista( $post, $token, $garda );
				echo '</div>';
				return true;
			}
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'A vista previa caducou (dura 30 minutos) ou xa se importou. Sube o ficheiro outra vez.', 'anpa-socios' ) . '</p></div>';
		}
		$exemplo = 'data:text/csv;charset=utf-8,' . rawurlencode( "\xEF\xBB\xBF" . ANPA_Socios_Colab_Importar::exemplo() );
		echo '<h3>' . esc_html__( 'Importar contactos dun ficheiro CSV', 'anpa-socios' ) . '</h3>';
		echo '<p>' . esc_html__( 'Sobe unha folla de cálculo gardada como CSV (UTF-8, separada por comas ou por punto e coma). A primeira fila ten que ser a cabeceira cos nomes das columnas, en galego ou en castelán; a orde non importa e as columnas que falten quedan baleiras. Como moito 500 filas e 1 MB.', 'anpa-socios' ) . '</p>';
		echo '<ul style="list-style:disc;margin-left:20px">';
		foreach ( array(
			__( 'nome (ou nombre): o nome do establecemento; é a única obrigatoria.', 'anpa-socios' ),
			__( 'categoria: unha das categorías da rede (o nome ou o código). Se está baleira, propóñese a partir da actividade.', 'anpa-socios' ),
			__( 'actividade (ou actividad): o que fai o comercio, por exemplo «Cafetería» ou «Clínica dental».', 'anpa-socios' ),
			__( 'persoa (persona ou contacto), telefono, email (ou correo), web e instagram.', 'anpa-socios' ),
			__( 'enderezo (direccion, address ou rúa): a rúa e o número; lugar (localidade ou núcleo), parroquia, concello (municipio) e provincia. Se o lugar é O Milladoiro ou Bertamiráns e non hai parroquia, énchese soa. Unha cela baleira nunca borra o que xa está gardado.', 'anpa-socios' ),
			__( 'logo: o enlace a unha imaxe (JPG, PNG ou WebP). Descárgase unha soa vez despois de importar; se non dá tempo, preme «Descargar logos pendentes».', 'anpa-socios' ),
			__( 'descricion (descripción), observacions (observaciones) e fonte (fuente): van ás observacións do contacto xunto coa actividade.', 'anpa-socios' ),
		) as $linha ) {
			echo '<li>' . esc_html( $linha ) . '</li>';
		}
		echo '</ul>';
		echo '<p><a href="' . esc_attr( $exemplo ) . '" download="contactos-exemplo.csv">' . esc_html__( 'Descargar un CSV de exemplo coa cabeceira', 'anpa-socios' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Primeiro vese unha vista previa: non se garda nada ata que premas «Importar». Os contactos novos quedan no estado «Pendente».', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . $post . '" enctype="multipart/form-data"><input type="hidden" name="action" value="anpa_colab_importar">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_importar' );
		echo '<p><label for="colab-importar-ficheiro">' . esc_html__( 'Ficheiro CSV', 'anpa-socios' ) . '</label><br><input type="file" id="colab-importar-ficheiro" name="ficheiro" accept=".csv,text/csv" required></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Ver a vista previa', 'anpa-socios' ) . '</button> <a class="button" href="' . esc_url( $aqui . '#colab-contactos' ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></p></form></div>';

		return true;
	}

	/**
	 * The preview of an uploaded file (S1b): one row per line with its state.
	 * New rows have a ticked box «sel[]»; rows already in captación show the
	 * changes an update would make and an unticked box «actualizar[]» (none
	 * when «Sen cambios»); errors (shops, applications, repeated rows, wrong
	 * data) have no box at all.
	 *
	 * @param  string              $post  Escaped admin-post URL.
	 * @param  string              $token Token of the upload.
	 * @param  array<string,mixed> $garda What step 1 kept.
	 * @return void
	 */
	private static function render_importar_vista( string $post, string $token, array $garda ): void {
		$filas  = (array) $garda['filas'];
		$contas = array( 'nova' => 0, 'actualizar' => 0, 'sen_cambios' => 0, 'erro' => 0 );
		$nomes  = array(
			'nome'         => __( 'Nome', 'anpa-socios' ),
			'categoria'    => __( 'Categoría', 'anpa-socios' ),
			'persoa'       => __( 'Persoa', 'anpa-socios' ),
			'telefono'     => __( 'Teléfono', 'anpa-socios' ),
			'email'        => __( 'Correo', 'anpa-socios' ),
			'web'          => __( 'Web', 'anpa-socios' ),
			'instagram'    => __( 'Instagram', 'anpa-socios' ),
			'logo_orixe'   => __( 'Logo (enlace)', 'anpa-socios' ),
			'enderezo'     => __( 'Enderezo', 'anpa-socios' ),
			'lugar'        => __( 'Lugar', 'anpa-socios' ),
			'parroquia'    => __( 'Parroquia', 'anpa-socios' ),
			'concello'     => __( 'Concello', 'anpa-socios' ),
			'provincia'    => __( 'Provincia', 'anpa-socios' ),
			'observacions' => __( 'Observacións', 'anpa-socios' ),
		);
		$cor    = array( 'nova' => '#1e7e34', 'actualizar' => '#996800', 'sen_cambios' => '#50575e', 'erro' => '#b32d2e' );
		$corpo  = '';
		foreach ( $filas as $i => $f ) {
			$f       = (array) $f;
			$d       = (array) ( $f['datos'] ?? array() );
			$estado  = (string) ( $f['estado'] ?? 'erro' );
			$estado  = isset( $contas[ $estado ] ) ? $estado : 'erro';
			$texto   = (string) ( $f['texto'] ?? '' );
			$cambios = (array) ( $f['cambios'] ?? array() );
			$linha   = (int) ( $f['linha'] ?? 0 );
			++$contas[ $estado ];
			$cat = esc_html( self::categoria( (string) ( $d['categoria'] ?? '' ) ) );
			if ( ! empty( $f['categoria_adivinada'] ) && '' !== (string) ( $f['actividade'] ?? '' ) ) {
				/* translators: %s: activity written in the file */
				$cat .= '<br><small>' . esc_html( sprintf( __( 'proposta pola actividade «%s»', 'anpa-socios' ), (string) $f['actividade'] ) ) . '</small>';
			}
			$caixa = '';
			if ( 'nova' === $estado ) {
				/* translators: %d: line of the file */
				$caixa = '<input type="checkbox" name="sel[]" value="' . (int) $i . '" class="anpa-colab-importar-sel" checked aria-label="' . esc_attr( sprintf( __( 'Importar a liña %d', 'anpa-socios' ), $linha ) ) . '">';
			}
			$est = '<span style="color:' . esc_attr( $cor[ $estado ] ) . '">' . esc_html( $texto ) . '</span>';
			if ( 'actualizar' === $estado ) {
				$est .= '<ul style="margin:4px 0 4px 16px;list-style:disc">';
				foreach ( $cambios as $k => $par ) {
					$vello = (string) ( $par[0] ?? '' );
					$novo  = (string) ( $par[1] ?? '' );
					if ( 'categoria' === $k ) {
						$vello = '' !== $vello ? self::categoria( $vello ) : '';
						$novo  = self::categoria( $novo );
					}
					$est .= '<li><strong>' . esc_html( (string) ( $nomes[ $k ] ?? $k ) ) . ':</strong> ' . esc_html( self::curto( '' !== $vello ? $vello : '—', 120 ) ) . ' → ' . esc_html( self::curto( $novo, 'observacions' === $k ? 300 : 120 ) ) . '</li>';
				}
				/* translators: %d: line of the file */
				$est .= '</ul><label><input type="checkbox" name="actualizar[]" value="' . (int) $i . '" class="anpa-colab-importar-act" aria-label="' . esc_attr( sprintf( __( 'Actualizar os datos coa liña %d', 'anpa-socios' ), $linha ) ) . '"> ' . esc_html__( 'Actualizar os datos', 'anpa-socios' ) . '</label>';
			}
			$corpo .= '<tr><td>' . $caixa . '</td>'
				. '<td>' . $linha . '</td>'
				. '<td><strong>' . esc_html( (string) ( $d['nome'] ?? '' ) ) . '</strong></td>'
				. '<td>' . $cat . '</td>'
				. '<td>' . esc_html( (string) ( $d['telefono'] ?? '' ) ) . '</td>'
				. '<td>' . esc_html( (string) ( $d['email'] ?? '' ) ) . '</td>'
				. '<td>' . esc_html( (string) ( $d['web'] ?? '' ) ) . '</td>'
				. '<td>' . esc_html( (string) ( $d['instagram'] ?? '' ) ) . '</td>'
				. '<td>' . self::logo_ligazon( (string) ( $d['logo_orixe'] ?? '' ) ) . '</td>'
				. '<td>' . $est . '</td></tr>';
		}
		echo '<h3>' . esc_html__( 'Vista previa da importación', 'anpa-socios' ) . '</h3>';
		/* translators: 1: file name, 2: rows, 3: new, 4: already in captación, 5: with errors */
		echo '<p>' . esc_html( sprintf( __( '%1$s: %2$d filas — %3$d novas, %4$d xa en captación, %5$d con erros.', 'anpa-socios' ), '' !== (string) ( $garda['ficheiro'] ?? '' ) ? (string) $garda['ficheiro'] : 'CSV', count( $filas ), $contas['nova'], $contas['actualizar'] + $contas['sen_cambios'], $contas['erro'] ) ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Non se crea nada duplicado. As filas novas van marcadas. As que xa están en captación non se crean outra vez: se traen datos distintos, vese que cambiaría e só se actualiza o contacto se marcas «Actualizar os datos» (o estado e o historial do contacto mantéñense; as observacións novas engádense ao final). Son erros, e non se poden importar, as filas dun establecemento colaborador ou dunha solicitude xa existente (mesmo nome ou correo), as repetidas no ficheiro (conta a primeira) e as que teñen datos mal: corríxeas no ficheiro e sóbeo outra vez. Ao importar compróbase todo de novo.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_importar_confirmar"><input type="hidden" name="importar_token" value="' . esc_attr( $token ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_importar_confirmar' );
		echo '<div style="max-height:600px;overflow:auto"><table class="widefat striped"><thead><tr><th><span class="screen-reader-text">' . esc_html__( 'Importar', 'anpa-socios' ) . '</span></th><th>' . esc_html__( 'Liña', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Establecemento', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Categoría', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Teléfono', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Correo', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Web', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Instagram', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Logo', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Estado', 'anpa-socios' ) . '</th></tr></thead><tbody>';
		echo $corpo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every cell escaped above.
		echo '</tbody></table></div>';
		/* translators: 1: new rows ticked, 2: updates ticked */
		$modelo = __( 'Importar %1$d novos e actualizar %2$d', 'anpa-socios' );
		echo '<p><button type="submit" class="button button-primary" id="colab-importar-boton" data-modelo="' . esc_attr( $modelo ) . '">' . esc_html( sprintf( $modelo, $contas['nova'], 0 ) ) . '</button> <a class="button" href="' . esc_url( add_query_arg( 'importar', 1, ANPA_Socios_Colab_Admin::url( self::VISTA ) ) . '#colab-importar' ) . '">' . esc_html__( 'Subir outro ficheiro', 'anpa-socios' ) . '</a> <a class="button" href="' . esc_url( ANPA_Socios_Colab_Admin::url( self::VISTA ) . '#colab-contactos' ) . '">' . esc_html__( 'Cancelar', 'anpa-socios' ) . '</a></p></form>';
		// The counts of the button follow both kinds of box (without JavaScript it shows the new rows; nothing ticked = the handler warns).
		echo '<script>(function(){var b=document.getElementById("colab-importar-boton");if(!b){return;}var s=document.querySelectorAll(".anpa-colab-importar-sel"),a=document.querySelectorAll(".anpa-colab-importar-act");function k(l){var n=0;l.forEach(function(x){if(x.checked){n++;}});return n;}function n(){var i=k(s),u=k(a);b.textContent=b.getAttribute("data-modelo").replace("%1$d",i).replace("%2$d",u);b.disabled=0===i+u;}s.forEach(function(x){x.addEventListener("change",n);});a.forEach(function(x){x.addEventListener("change",n);});n();})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed literal (the «$» are the placeholders of the text).
	}

	// ── Axustes: the agreement ────────────────────────────────────────

	/**
	 * «Acordo de colaboración» in Axustes: the version in force, the form to
	 * publish a new one, the older versions and the switch of the public form.
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	public static function render_acordo( string $post ): void {
		if ( ! current_user_can( self::CAP ) || ! self::disponible() ) {
			return;
		}
		$a      = ANPA_Socios_Colab_Captacion::acordo_vixente();
		$actual = is_array( $a ) ? (int) ( $a['version'] ?? 0 ) : 0;

		echo '<h2 id="colab-acordo">' . esc_html__( 'Acordo de colaboración', 'anpa-socios' ) . '</h2>';
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'O texto que acepta cada comercio ao enviar o formulario «Quero colaborar». Gárdase que versión aceptou e cando.', 'anpa-socios' ) . '</p>';
		if ( ! is_array( $a ) ) {
			echo '<p><strong>' . esc_html__( 'Aínda non hai acordo: o formulario "Quero colaborar" está pechado.', 'anpa-socios' ) . '</strong></p>';
		} else {
			/* translators: 1: version, 2: date and time, 3: who published it */
			echo '<p>' . esc_html( sprintf( __( 'En vigor: versión %1$d, publicada o %2$s por %3$s.', 'anpa-socios' ), $actual, self::data_hora( (int) ( $a['creado_ts'] ?? 0 ) ), '' !== (string) ( $a['creado_por'] ?? '' ) ? (string) $a['creado_por'] : '—' ) ) . '</p>';
			// 1.117.0: with its structure (title, clauses) and the «**bold**» marks.
			echo '<details style="max-width:860px"><summary>' . esc_html__( 'Ver o texto en vigor', 'anpa-socios' ) . '</summary><div class="anpa-acordo-caixa">' . ANPA_Socios_Colab::acordo_html( (string) ( $a['texto'] ?? '' ) ) . '</div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- acordo_html() escapes every piece of text.
		}
		self::estilos_acordo();

		// 1.118.0: the data of the association the {{variables}} take, and the
		// text with variables the version in force came from (when it had any).
		$datos   = ANPA_Socios_Colab_Captacion::datos_acordo();
		$valores = ANPA_Socios_Colab::acordo_valores( $datos );
		$modelo  = ANPA_Socios_Colab_Captacion::modelo_vixente( $a );
		$fabrica = ANPA_Socios_Colab::acordo_fabrica();
		$url_asoc = admin_url( 'admin.php?page=' . ANPA_Socios_Admin_Settings::SETTINGS_SLUG . '&tab=asociacion' );
		if ( is_array( $a ) && null !== $modelo ) {
			$hoxe = ANPA_Socios_Colab::limpar_acordo( ANPA_Socios_Colab::acordo_resolver( $modelo, $datos ) );
			if ( $hoxe['texto'] !== (string) ( $a['texto'] ?? '' ) ) {
				echo '<div class="notice notice-warning inline" style="max-width:860px"><p>' . esc_html__( 'Os datos da ANPA cambiaron dende que se publicou este acordo. Se queres que o acordo os recolla, publica unha versión nova.', 'anpa-socios' ) . '</p></div>';
			}
		}

		// Publish a new version (after an error, what was typed comes back).
		// 1.118.0: otherwise the text with variables of the version in force,
		// its published text or, with no agreement yet, the factory text.
		$chave = 'anpa_colab_acordo_form_' . get_current_user_id();
		$texto = get_transient( $chave );
		if ( is_string( $texto ) ) {
			delete_transient( $chave );
		} elseif ( null !== $modelo ) {
			$texto = $modelo;
		} else {
			$texto = is_array( $a ) ? (string) ( $a['texto'] ?? '' ) : $fabrica;
		}
		if ( ! is_array( $a ) && $texto === $fabrica ) {
			echo '<div class="notice notice-info inline" style="max-width:860px"><p>' . esc_html__( 'Este é o texto proposto para o acordo. Podes cambialo como queiras antes de publicalo. Os datos da ANPA ({{anpa_nome}} e os demais) cóllense de Axustes xerais → Asociación no momento de publicar.', 'anpa-socios' ) . '</p></div>';
		}
		$faltan = ANPA_Socios_Colab::acordo_faltan( ANPA_Socios_Colab::limpar_acordo( $texto )['texto'], $datos );
		if ( array() !== $faltan ) {
			echo '<div class="notice notice-warning inline" style="max-width:860px"><p>' . esc_html( ANPA_Socios_Colab_Captacion::mensaxe_faltan( $faltan, true ) ) . ' <a href="' . esc_url( $url_asoc ) . '">' . esc_html__( 'Ir a Axustes xerais → Asociación', 'anpa-socios' ) . '</a></p></div>';
		}
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_acordo">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_acordo' );
		echo '<p><label for="colab-acordo-texto"><strong>' . esc_html( is_array( $a ) ? __( 'Publicar unha versión nova', 'anpa-socios' ) : __( 'Publicar o acordo', 'anpa-socios' ) ) . '</strong></label><br><textarea id="colab-acordo-texto" name="texto" rows="14" class="large-text" style="max-width:860px" required aria-describedby="colab-acordo-formato colab-acordo-vars-axuda">' . esc_textarea( $texto ) . '</textarea></p>';
		// 1.117.0: the only formatting there is, and a preview drawn by colab-acordo.js.
		echo '<p class="description" id="colab-acordo-formato" style="max-width:860px">' . esc_html__( 'Para resaltar algo, ponlle dous asteriscos a cada lado: **así**. A primeira liña é o título e cada cláusula empeza por “1. Título.”', 'anpa-socios' ) . '</p>';
		self::render_variables_acordo( $datos, $valores, $url_asoc );
		// 1.118.0: the preview shows the variables with today's data (passed to colab-acordo.js).
		echo '<details class="anpa-acordo-vista" data-anpa-acordo-vista="colab-acordo-texto" data-anpa-acordo-valores="' . esc_attr( (string) wp_json_encode( (object) $valores ) ) . '" style="max-width:860px;margin:8px 0"><summary>' . esc_html__( 'Ver como quedará', 'anpa-socios' ) . '</summary><div class="anpa-acordo-caixa" data-anpa-acordo-saida aria-live="polite"><p>' . esc_html__( 'A vista previa precisa JavaScript.', 'anpa-socios' ) . '</p></div></details>';
		if ( class_exists( 'ANPA_Socios_Colab_Page' ) ) {
			wp_enqueue_script( ANPA_Socios_Colab_Page::registrar_acordo() );
		}
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'Os saltos de liña consérvanse e non se admite HTML. Ao publicar créase unha versión nova: os comercios que xa aceptaron unha versión anterior consérvana e non se lles pide aceptala de novo; as solicitudes que cheguen dende agora aceptan a nova.', 'anpa-socios' ) . '</p>';
		submit_button( is_array( $a ) ? __( 'Publicar a versión nova', 'anpa-socios' ) : __( 'Publicar o acordo', 'anpa-socios' ), 'secondary', 'submit', false );
		// 1.118.0: back to the factory text, in the form only. With JavaScript it
		// is filled in place (asking first if the text was changed); without it,
		// the handler puts it back in the form. Nothing is published.
		echo ' <button type="submit" name="orixinal" value="1" class="button" formnovalidate data-anpa-acordo-orixinal="colab-acordo-texto" data-anpa-acordo-texto="' . esc_attr( $fabrica ) . '" data-anpa-acordo-confirmar="' . esc_attr__( 'Vas substituír o texto do formulario polo texto orixinal e perderás os cambios que non publicaches. Non se publica nada ata que premas «Publicar». Seguir?', 'anpa-socios' ) . '">' . esc_html__( 'Restablecer o texto orixinal', 'anpa-socios' ) . '</button>';
		echo '</form>';

		// Older versions.
		$anteriores = array();
		foreach ( ANPA_Socios_Colab_Captacion::acordos() as $v ) {
			if ( is_array( $v ) && (int) ( $v['version'] ?? 0 ) !== $actual ) {
				$anteriores[] = $v;
			}
		}
		if ( array() !== $anteriores ) {
			echo '<details style="max-width:860px;margin:12px 0"><summary>' . esc_html__( 'Versións anteriores', 'anpa-socios' ) . ' (' . count( $anteriores ) . ')</summary><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Versión', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Publicada', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Por', 'anpa-socios' ) . '</th><th>' . esc_html__( 'Texto', 'anpa-socios' ) . '</th></tr></thead><tbody>';
			foreach ( $anteriores as $v ) {
				// 1.117.0: the text each shop accepted, drawn like the one in force.
				echo '<tr><td>' . (int) ( $v['version'] ?? 0 ) . '</td><td>' . esc_html( self::data_hora( (int) ( $v['creado_ts'] ?? 0 ) ) ) . '</td><td>' . esc_html( '' !== (string) ( $v['creado_por'] ?? '' ) ? (string) $v['creado_por'] : '—' ) . '</td><td><details><summary>' . esc_html__( 'Ver o texto', 'anpa-socios' ) . '</summary><div class="anpa-acordo-caixa">' . ANPA_Socios_Colab::acordo_html( (string) ( $v['texto'] ?? '' ) ) . '</div></details></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- acordo_html() escapes every piece of text.
			}
			echo '</tbody></table></details>';
		}

		// The public form: open / closed, and where it is.
		$aberto = is_array( $a ) && self::aberto();
		echo '<h3>' . esc_html__( 'Formulario «Quero colaborar»', 'anpa-socios' ) . '</h3>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_adhesion">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_adhesion' );
		echo '<p><label><input type="checkbox" name="aberto" value="1"' . checked( $aberto, true, false ) . disabled( is_array( $a ), false, false ) . '> ' . esc_html__( 'Admitir solicitudes pola web', 'anpa-socios' ) . '</label></p>';
		echo '<p class="description" style="max-width:860px">' . esc_html( is_array( $a ) ? __( 'Cando está pechado, a páxina do formulario explica que agora non se admiten solicitudes. As solicitudes chegan á pestana Captación para que as revisedes.', 'anpa-socios' ) : __( 'Non se pode abrir mentres non haxa acordo publicado.', 'anpa-socios' ) ) . '</p>';
		submit_button( __( 'Gardar', 'anpa-socios' ), 'secondary', 'submit', false );
		echo '</form>';
		$url = self::url_formulario();
		if ( '' !== $url ) {
			echo '<p>' . esc_html__( 'Páxina do formulario:', 'anpa-socios' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></p>';
		} else {
			/* translators: %s: shortcode */
			echo '<p>' . esc_html( sprintf( __( 'Para que o formulario apareza na web, crea unha páxina co shortcode %s.', 'anpa-socios' ), '[' . self::SC_ADHESION . ']' ) ) . '</p>';
		}

		self::render_rexeitamento( $post );
	}

	/**
	 * 1.118.0: the variables the agreement can carry, each one with its value
	 * today (or «sen cubrir» and the way to Axustes xerais → Asociación). The
	 * buttons write the variable at the cursor (colab-acordo.js; without it
	 * they do nothing and the list still says what there is).
	 *
	 * @param  array<string,string> $datos    Data of the association (datos_acordo()).
	 * @param  array<string,string> $valores  Variable name => value (acordo_valores()).
	 * @param  string               $url_asoc Axustes xerais → Asociación.
	 * @return void
	 */
	private static function render_variables_acordo( array $datos, array $valores, string $url_asoc ): void {
		$etiquetas = array(
			'anpa_nome'     => __( 'Nome da asociación', 'anpa-socios' ),
			'anpa_correo'   => __( 'Correo de contacto', 'anpa-socios' ),
			'anpa_nif'      => __( 'NIF', 'anpa-socios' ),
			'anpa_enderezo' => __( 'Enderezo', 'anpa-socios' ),
			'anpa_rexistro' => __( 'Datos de rexistro (opcional)', 'anpa-socios' ),
			'anpa_datos'    => __( 'NIF, rexistro e enderezo nunha frase, detrás do nome', 'anpa-socios' ),
		);
		echo '<p class="description" id="colab-acordo-vars-axuda" style="max-width:860px">' . esc_html__( 'Datos da ANPA que podes poñer no texto (preme un para escribilo onde está o cursor). Ao publicar substitúense polo seu valor en Axustes xerais → Asociación, e a versión publicada queda con eses datos aínda que despois cambien:', 'anpa-socios' ) . '</p>';
		echo '<ul class="anpa-acordo-vars" style="max-width:860px;margin:4px 0 8px">';
		foreach ( $etiquetas as $var => $etiqueta ) {
			$chave = '{{' . $var . '}}';
			$valor = (string) ( $valores[ $var ] ?? '' );
			// {{anpa_datos}} needs the NIF and the address; the registry entry is optional.
			$falta = '' === $valor;
			if ( 'anpa_datos' === $var ) {
				foreach ( ANPA_Socios_Colab::ACORDO_DATOS_OBRIGATORIOS as $k ) {
					$falta = $falta || '' === ANPA_Socios_Colab::acordo_valor( $datos[ $k ] ?? '' );
				}
			}
			/* translators: 1: label of the datum, 2: {{name}} */
			$aria = sprintf( __( 'Engadir %1$s (%2$s)', 'anpa-socios' ), $etiqueta, $chave );
			echo '<li><button type="button" class="button button-small" data-anpa-acordo-var="' . esc_attr( $var ) . '" data-anpa-acordo-campo="colab-acordo-texto" aria-label="' . esc_attr( $aria ) . '"><code>' . esc_html( $chave ) . '</code></button> ' . esc_html( $etiqueta ) . ' → ';
			if ( '' !== $valor ) {
				echo '<span>' . esc_html( 'anpa_datos' === $var ? '«' . $valor . '»' : $valor ) . '</span>';
			} else {
				echo '<em>' . esc_html__( '(sen cubrir)', 'anpa-socios' ) . '</em>';
			}
			if ( $falta ) {
				echo ' <a href="' . esc_url( $url_asoc ) . '">' . esc_html__( 'Cubrir en Axustes xerais → Asociación', 'anpa-socios' ) . '</a>';
			} elseif ( 'anpa_correo' === $var && '' === trim( (string) get_option( ANPA_Socios_Config::OPTION_CONTACT_EMAIL, '' ) ) ) {
				// 1.118.0: no contact email of its own: the root admin's is used.
				echo ' <em>' . esc_html__( '(o do administrador raíz)', 'anpa-socios' ) . '</em> <a href="' . esc_url( $url_asoc . '#cfg-contact' ) . '">' . esc_html__( 'Pór un correo de contacto en Axustes xerais → Asociación', 'anpa-socios' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * 1.109.0: «Mensaxe estándar de rexeitamento» in Axustes, next to the
	 * agreement: the text every rejection starts from (editable each time).
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	private static function render_rexeitamento( string $post ): void {
		echo '<h3 id="colab-rexeitamento">' . esc_html__( 'Mensaxe estándar de rexeitamento', 'anpa-socios' ) . '</h3>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="anpa_colab_rexeitamento">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( 'anpa_colab_rexeitamento' );
		echo '<p><label for="colab-rexeitamento-texto">' . esc_html__( 'Texto que se propón ao rexeitar unha solicitude', 'anpa-socios' ) . '</label><br><textarea id="colab-rexeitamento-texto" name="texto" rows="6" class="large-text" style="max-width:860px" maxlength="' . (int) ANPA_Socios_Colab::REXEITAMENTO_MAX . '" aria-describedby="colab-rexeitamento-axuda">' . esc_textarea( ANPA_Socios_Colab_Captacion::mensaxe_rexeitamento() ) . '</textarea></p>';
		/* translators: %d: maximum characters */
		echo '<p class="description" id="colab-rexeitamento-axuda" style="max-width:860px">' . esc_html( sprintf( __( 'Envíase por correo a quen enviou a solicitude. A xunta pode cambiala antes de cada envío. Só texto, ata %d caracteres.', 'anpa-socios' ), ANPA_Socios_Colab::REXEITAMENTO_MAX ) ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Gardar', 'anpa-socios' ) . '</button> <button type="submit" name="restaurar" value="1" class="button-link" formnovalidate>' . esc_html__( 'Restaurar o texto por defecto', 'anpa-socios' ) . '</button></p></form>';
	}

	// ── Establecementos: the agreement of each shop ───────────────────

	/**
	 * The «Acordo» cell of a shop: the version it accepted, when and how (on
	 * the web or on paper) and who, or «Sen rexistrar» with the form to
	 * register it (shops added by hand). 1.109.0: for paper, the signed
	 * document (a download link, or a form to upload / replace it).
	 *
	 * @param  array<string,mixed> $comercio Shop row.
	 * @param  string              $post     Escaped admin-post URL.
	 * @return string Escaped HTML.
	 */
	public static function celda_acordo( array $comercio, string $post ): string {
		if ( ! self::disponible() ) {
			return '—';
		}
		$a  = ANPA_Socios_Colab_Captacion::aceptacion( $comercio );
		$v  = (int) ( $a['version'] ?? 0 );
		$id = (int) ( $comercio['id'] ?? 0 );
		if ( $v > 0 ) {
			$persoa = trim( (string) ( $a['persoa'] ?? '' ) );
			$ts     = (int) ( $a['ts'] ?? 0 );
			$modo   = (string) ( $a['modo'] ?? '' );
			$como   = array(
				'web'   => __( 'na web', 'anpa-socios' ),
				'papel' => __( 'en papel', 'anpa-socios' ),
			);
			$html   = esc_html( 'v' . $v . ( $ts > 0 ? ' · ' . wp_date( 'j/n/Y', $ts ) : '' ) . ( isset( $como[ $modo ] ) ? ' · ' . $como[ $modo ] : '' ) ) . ( '' !== $persoa ? '<br><small>' . esc_html( $persoa ) . '</small>' : '' );
			if ( 'papel' !== $modo || $id <= 0 ) {
				return $html;
			}
			// 1.110.0: the document kept elsewhere (a Drive link…).
			if ( '' !== (string) ( $a['ligazon'] ?? '' ) ) {
				return $html . '<br><a href="' . esc_url( (string) $a['ligazon'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Ver o documento (ligazón externa)', 'anpa-socios' ) . '</a>'
					. self::form_documento( $post, $id, __( 'Substituír', 'anpa-socios' ) );
			}
			if ( ! empty( $a['doc'] ) ) {
				if ( null !== ANPA_Socios_Colab_Captacion::documento_acordo( $comercio ) ) {
					return $html . '<br><a href="' . self::url_doc( $id ) . '">' . esc_html__( 'Ver o documento', 'anpa-socios' ) . '</a>'
						. self::form_documento( $post, $id, __( 'Substituír', 'anpa-socios' ) );
				}

				// 1.110.0: the row names a document but the file is not on this
				// server (a restored backup carries the rows, never the files).
				return $html . '<br><small>' . esc_html__( 'O documento asinado non está neste servidor (as copias de seguranza non levan os ficheiros). Podes subilo de novo.', 'anpa-socios' ) . '</small>'
					. self::form_documento( $post, $id, __( 'Subir o documento asinado', 'anpa-socios' ) );
			}

			return $html . self::form_documento( $post, $id, __( 'Subir o documento asinado', 'anpa-socios' ) );
		}
		$html = esc_html__( 'Sen rexistrar', 'anpa-socios' );
		$vix  = ANPA_Socios_Colab_Captacion::acordo_vixente();
		if ( ! is_array( $vix ) || $id <= 0 ) {
			return $html;
		}
		/* translators: %d: agreement version */
		$axuda = sprintf( __( 'Rexistra que o comercio asinou en papel a versión %d en vigor (para os que engadiu a xunta a man).', 'anpa-socios' ), (int) ( $vix['version'] ?? 0 ) );
		$hoxe  = ANPA_Socios_Colab_Service::hoxe();

		return $html . '<details><summary>' . esc_html__( 'Rexistrar aceptación', 'anpa-socios' ) . '</summary>'
			. '<form method="post" action="' . $post . '" enctype="multipart/form-data"><input type="hidden" name="action" value="anpa_colab_aceptacion"><input type="hidden" name="id" value="' . (int) $id . '">'
			. wp_nonce_field( 'anpa_colab_aceptacion', '_wpnonce', true, false )
			. '<p class="description">' . esc_html( $axuda ) . '</p>'
			. '<p><label for="colab-aceptacion-' . (int) $id . '">' . esc_html__( 'Persoa que o asinou', 'anpa-socios' ) . '</label><br><input type="text" id="colab-aceptacion-' . (int) $id . '" name="persoa" maxlength="120" required></p>'
			. '<p><label for="colab-aceptacion-data-' . (int) $id . '">' . esc_html__( 'Data da sinatura', 'anpa-socios' ) . '</label><br><input type="date" id="colab-aceptacion-data-' . (int) $id . '" name="data" value="' . esc_attr( $hoxe ) . '" max="' . esc_attr( $hoxe ) . '" required></p>'
			. self::campo_documento( 'colab-aceptacion-doc-' . $id, 'documento', __( 'Documento asinado (opcional)', 'anpa-socios' ), false )
			. self::campo_ligazon( 'colab-aceptacion-ligazon-' . $id, 'ligazon', '' )
			. '<p><button type="submit" class="button button-small">' . esc_html__( 'Rexistrar', 'anpa-socios' ) . '</button></p></form></details>';
	}

	/**
	 * 1.109.0: the small form that uploads (or replaces) the signed document
	 * of a shop, collapsed.
	 *
	 * @param  string $post    Escaped admin-post URL.
	 * @param  int    $id      Shop id.
	 * @param  string $resumo  Text of the <summary>.
	 * @return string Escaped HTML.
	 */
	private static function form_documento( string $post, int $id, string $resumo ): string {
		return '<details><summary>' . esc_html( $resumo ) . '</summary>'
			. '<form method="post" action="' . $post . '" enctype="multipart/form-data"><input type="hidden" name="action" value="anpa_colab_acordo_subir"><input type="hidden" name="id" value="' . (int) $id . '">'
			. wp_nonce_field( 'anpa_colab_acordo_subir', '_wpnonce', true, false )
			. self::campo_documento( 'colab-acordo-doc-' . $id, 'documento', __( 'Documento asinado', 'anpa-socios' ), false )
			. self::campo_ligazon( 'colab-acordo-ligazon-' . $id, 'ligazon', '' )
			. '<p><button type="submit" class="button button-small">' . esc_html__( 'Gardar', 'anpa-socios' ) . '</button></p></form></details>';
	}

	/**
	 * 1.110.0: the link input of a signed document kept elsewhere, with its hint.
	 *
	 * @param  string $html_id Element id.
	 * @param  string $nome    Field name.
	 * @param  string $valor   Value sent before (after an error).
	 * @return string Escaped HTML.
	 */
	public static function campo_ligazon( string $html_id, string $nome, string $valor ): string {
		return '<p><label for="' . esc_attr( $html_id ) . '">' . esc_html__( 'Ou ligazón ao documento', 'anpa-socios' ) . '</label><br>'
			. '<input type="url" id="' . esc_attr( $html_id ) . '" name="' . esc_attr( $nome ) . '" value="' . esc_attr( $valor ) . '" class="regular-text" maxlength="' . (int) ANPA_Socios_Colab::LIGAZON_ACORDO_MAX . '" placeholder="https://" pattern="https://.+" aria-describedby="' . esc_attr( $html_id ) . '-axuda"></p>'
			. '<p class="description" id="' . esc_attr( $html_id ) . '-axuda">' . esc_html__( 'Se o documento está gardado noutro sitio (por exemplo, en Google Drive), pega aquí a ligazón. Comproba que só a xunta poida abrilo. Sube o ficheiro ou pon a ligazón, non as dúas cousas.', 'anpa-socios' ) . '</p>';
	}

	/**
	 * 1.109.0: the file input of a signed document, with its hint.
	 *
	 * @param  string $html_id   Element id.
	 * @param  string $nome      Field name.
	 * @param  string $etiqueta  Label.
	 * @param  bool   $requirido Required.
	 * @return string Escaped HTML.
	 */
	public static function campo_documento( string $html_id, string $nome, string $etiqueta, bool $requirido ): string {
		return '<p><label for="' . esc_attr( $html_id ) . '">' . esc_html( $etiqueta ) . '</label><br>'
			. '<input type="file" id="' . esc_attr( $html_id ) . '" name="' . esc_attr( $nome ) . '" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" aria-describedby="' . esc_attr( $html_id ) . '-axuda"' . ( $requirido ? ' required' : '' ) . '></p>'
			. '<p class="description" id="' . esc_attr( $html_id ) . '-axuda">' . esc_html__( 'PDF, JPG ou PNG, 5 MB como máximo. Gárdase de forma privada: só a administración pode velo.', 'anpa-socios' ) . '</p>';
	}

	/**
	 * 1.109.0: the «Acordo de colaboración» fieldset of the shop form (only
	 * while an agreement is published and the shop has no acceptance yet;
	 * the caller checks that).
	 *
	 * @param  array<string,mixed> $valores 'si', 'persoa', 'data' sent before (after an error).
	 * @param  array<string,mixed> $erros   Errors by field ('persoa', 'data').
	 * @return string Escaped HTML.
	 */
	public static function fieldset_acordo_papel( array $valores, array $erros ): string {
		$hoxe = ANPA_Socios_Colab_Service::hoxe();
		$data = (string) ( $valores['data'] ?? '' );
		$data = '' !== $data ? $data : $hoxe;

		return '<fieldset id="colab-acordo-papel" style="max-width:760px;border:1px solid #c3c4c7;padding:8px 16px;margin:12px 0"><legend><strong>' . esc_html__( 'Acordo de colaboración', 'anpa-socios' ) . '</strong></legend>'
			. '<p class="description">' . esc_html__( 'Se o establecemento asinou o acordo en papel, márcao aquí. Se non, pode aceptalo máis tarde e rexistralo na columna «Acordo».', 'anpa-socios' ) . '</p>'
			. '<p><label><input type="checkbox" name="acordo[si]" value="1"' . checked( ! empty( $valores['si'] ), true, false ) . '> ' . esc_html__( 'Asinou o acordo en papel', 'anpa-socios' ) . '</label></p>'
			. '<p><label for="colab-acordo-persoa">' . esc_html__( 'Persoa que o asinou', 'anpa-socios' ) . '</label><br><input type="text" id="colab-acordo-persoa" name="acordo[persoa]" value="' . esc_attr( (string) ( $valores['persoa'] ?? '' ) ) . '" class="regular-text" maxlength="120" aria-describedby="colab-acordo-persoa-axuda"></p>'
			. '<p class="description" id="colab-acordo-persoa-axuda">' . esc_html__( 'Obrigatorio se marcaches que o asinou.', 'anpa-socios' ) . '</p>'
			. self::erro_campo( $erros, 'persoa' )
			. '<p><label for="colab-acordo-data">' . esc_html__( 'Data da sinatura', 'anpa-socios' ) . '</label><br><input type="date" id="colab-acordo-data" name="acordo[data]" value="' . esc_attr( $data ) . '" max="' . esc_attr( $hoxe ) . '"></p>'
			. self::erro_campo( $erros, 'data' )
			. self::campo_documento( 'colab-acordo-documento', 'acordo_documento', __( 'Documento asinado (opcional)', 'anpa-socios' ), false )
			. self::campo_ligazon( 'colab-acordo-ligazon', 'acordo[ligazon]', (string) ( $valores['ligazon'] ?? '' ) )
			. self::erro_campo( $erros, 'ligazon' )
			. '</fieldset>';
	}

	// ── Small helpers ─────────────────────────────────────────────────

	/**
	 * @return bool Whether the junta opened the public form (option only).
	 */
	private static function aberto(): bool {
		return '1' === (string) get_option( ANPA_Socios_Colab_Captacion::OPTION_ABERTO, '0' );
	}

	/**
	 * @return string URL of the page with the public form ('' = none yet).
	 */
	private static function url_formulario(): string {
		if ( ! class_exists( 'ANPA_Socios_Colab_Page' ) || ! method_exists( 'ANPA_Socios_Colab_Page', 'url_adhesion' ) ) {
			return '';
		}

		return (string) ANPA_Socios_Colab_Page::url_adhesion();
	}

	/**
	 * Labels of the application states.
	 *
	 * @return array<string,string>
	 */
	private static function estados_solicitude(): array {
		if ( defined( 'ANPA_Socios_Colab::ESTADOS_SOLICITUDE' ) ) {
			return (array) constant( 'ANPA_Socios_Colab::ESTADOS_SOLICITUDE' );
		}

		return array(
			'pendente'      => __( 'Pendente', 'anpa-socios' ),
			'correccions'   => __( 'Correccións pedidas', 'anpa-socios' ),
			'aprobada'      => __( 'Aprobada', 'anpa-socios' ),
			'rexeitada'     => __( 'Rexeitada', 'anpa-socios' ),
			'sen_verificar' => __( 'Sen verificar', 'anpa-socios' ),
		);
	}

	/**
	 * Labels of the contact states.
	 *
	 * @return array<string,string>
	 */
	private static function estados_contacto(): array {
		if ( defined( 'ANPA_Socios_Colab::ESTADOS_CONTACTO' ) ) {
			return (array) constant( 'ANPA_Socios_Colab::ESTADOS_CONTACTO' );
		}

		return array();
	}

	/**
	 * Category label ('—' = none or unknown).
	 *
	 * @param  string $slug Category.
	 * @return string
	 */
	private static function categoria( string $slug ): string {
		$cats = ANPA_Socios_Colab::categorias();

		return (string) ( $cats[ $slug ] ?? '—' );
	}

	/**
	 * What duplicados() found, without the row itself and the rows it is
	 * already linked to.
	 *
	 * @param  mixed               $dups Rows from duplicados().
	 * @param  string              $tipo 'contacto' or 'solicitude' (the row being checked).
	 * @param  int                 $id   Its id.
	 * @param  array<string,mixed> $fila The row (for its links).
	 * @return array<int,array{tipo:string,id:int,nome:string,estado:string}>
	 */
	private static function duplicados_propios( $dups, string $tipo, int $id, array $fila = array() ): array {
		$ligados = array(
			$tipo        => $id,
			'contacto'   => 'contacto' === $tipo ? $id : (int) ( $fila['contacto_id'] ?? 0 ),
			'solicitude' => 'solicitude' === $tipo ? $id : (int) ( $fila['solicitude_id'] ?? 0 ),
			'comercio'   => (int) ( $fila['comercio_id'] ?? 0 ),
		);
		$out = array();
		foreach ( is_array( $dups ) ? $dups : array() as $d ) {
			if ( ! is_array( $d ) ) {
				continue;
			}
			$t = (string) ( $d['tipo'] ?? '' );
			$i = (int) ( $d['id'] ?? 0 );
			if ( ! in_array( $t, array( 'contacto', 'solicitude', 'comercio' ), true ) || ( $ligados[ $t ] > 0 && $ligados[ $t ] === $i ) ) {
				continue;
			}
			$out[] = array( 'tipo' => $t, 'id' => $i, 'nome' => (string) ( $d['nome'] ?? '' ), 'estado' => (string) ( $d['estado'] ?? '' ) );
		}

		return $out;
	}

	/**
	 * The duplicates in words: «contacto «X», establecemento «Y»».
	 *
	 * @param  array<int,array{tipo:string,id:int,nome:string,estado:string}> $dups Duplicates.
	 * @return string Plain text.
	 */
	private static function texto_duplicados( array $dups ): string {
		$tipos = array(
			'contacto'   => __( 'contacto', 'anpa-socios' ),
			'solicitude' => __( 'solicitude', 'anpa-socios' ),
			'comercio'   => __( 'establecemento', 'anpa-socios' ),
		);
		$out   = array();
		foreach ( $dups as $d ) {
			$out[] = ( $tipos[ $d['tipo'] ] ?? $d['tipo'] ) . ' «' . $d['nome'] . '»';
		}

		return implode( ', ', $out );
	}

	/**
	 * 1.117.0: the look of the agreement in Axustes (in force, older versions
	 * and the preview): the same structure as the public form, admin-sized.
	 * Fixed CSS, no input.
	 *
	 * @return void
	 */
	private static function estilos_acordo(): void {
		echo '<style>'
			. '.anpa-acordo-caixa{background:#fff;border:1px solid #dcdcde;padding:12px 16px;max-height:32rem;overflow-y:auto;max-width:72ch}'
			. '.anpa-acordo-caixa .anpa-acordo{font-size:14px;line-height:1.6;color:#1d2327}'
			. '.anpa-acordo-caixa .anpa-acordo-titulo{font-size:1.15em;font-weight:700;margin:0 0 .75em;line-height:1.3}'
			. '.anpa-acordo-caixa .anpa-acordo p{margin:0 0 .85em;font-size:inherit;line-height:inherit;overflow-wrap:anywhere}'
			. '.anpa-acordo-caixa .anpa-acordo p:last-child{margin-bottom:0}'
			. '.anpa-acordo-caixa .anpa-acordo-clausula-titulo{color:#000}'
			. '</style>';
	}

	/**
	 * Plain text as HTML: escaped, with its line breaks.
	 *
	 * @param  string $t Text.
	 * @return string Escaped HTML.
	 */
	private static function texto_plano( string $t ): string {
		return nl2br( esc_html( $t ) );
	}

	/**
	 * 1.122.0: the logo of a contact or an application as a thumbnail.
	 *
	 * @param  int  $id    Attachment id (0 = none).
	 * @param  int  $lado  Max side in pixels.
	 * @param  bool $texto Say «Sen logo» when there is none (false = nothing).
	 * @return string Escaped HTML.
	 */
	private static function logo_html( int $id, int $lado, bool $texto = true ): string {
		$url = ANPA_Socios_Colab_Service::imaxe_url( $id, 'thumbnail' );
		if ( '' === $url ) {
			return $texto ? esc_html__( 'Sen logo', 'anpa-socios' ) : '';
		}

		return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr__( 'Logo', 'anpa-socios' ) . '" style="max-width:' . (int) $lado . 'px;max-height:' . (int) $lado . 'px;vertical-align:middle;margin-right:6px">';
	}

	/**
	 * 1.122.0: the link of a logo in the import preview (only http / https).
	 *
	 * @param  string $url Link as read from the file.
	 * @return string Escaped HTML ('—' = none).
	 */
	private static function logo_ligazon( string $url ): string {
		$ok = ANPA_Socios_Colab::web_publica( $url );

		return '' === $ok ? '—' : '<a href="' . esc_url( $ok ) . '" rel="noopener noreferrer" target="_blank">' . esc_html__( 'Logo', 'anpa-socios' ) . '</a>';
	}

	/**
	 * A text cut to a length, with «…» when it was longer.
	 *
	 * @param  string $t   Text.
	 * @param  int    $max Characters.
	 * @return string
	 */
	private static function curto( string $t, int $max ): string {
		$t   = trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $t ) : strlen( $t );

		return $len > $max ? rtrim( self::corte( $t, $max - 1 ) ) . '…' : $t;
	}

	/**
	 * A text cut to a length (multibyte-safe).
	 *
	 * @param  string $t   Text.
	 * @param  int    $max Characters.
	 * @return string
	 */
	private static function corte( string $t, int $max ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $t, 0, $max ) : substr( $t, 0, $max );
	}

	/**
	 * Date and time, or '—'.
	 *
	 * @param  int $ts Timestamp.
	 * @return string
	 */
	private static function data_hora( int $ts ): string {
		return $ts > 0 ? wp_date( 'j/n/Y H:i', $ts ) : '—';
	}

	/**
	 * The error of a field, or ''.
	 *
	 * @param  array<string,mixed> $erros Errors by field.
	 * @param  string              $k     Field.
	 * @return string Escaped HTML.
	 */
	private static function erro_campo( array $erros, string $k ): string {
		return isset( $erros[ $k ] ) ? '<p style="color:#b32d2e">' . esc_html( (string) $erros[ $k ] ) . '</p>' : '';
	}

	/**
	 * 1.123.0: the address rows of a form table: Enderezo (street and number),
	 * Lugar (a text with the known lugares), Parroquia (a select of the parishes
	 * when the concello is a known one, a text otherwise), Concello and Provincia
	 * (the ANPA's own while empty, editable). A little script fills the parish
	 * when a known lugar is typed and swaps the parish field with the concello.
	 *
	 * @param  string              $grupo   Form group (`name="grupo[campo]"`).
	 * @param  string              $base    Prefix of the element ids.
	 * @param  array<string,mixed> $v       Current values.
	 * @param  array<string,mixed> $erros   Errors by field.
	 * @param  bool                $enderezo Whether the street row is printed too.
	 * @return string Escaped HTML.
	 */
	public static function filas_enderezo( string $grupo, string $base, array $v, array $erros, bool $enderezo = true ): string {
		$datos    = ANPA_Socios_Colab::datos_enderezo();
		$concello = '' !== trim( (string) ( $v['concello'] ?? '' ) ) ? (string) $v['concello'] : $datos['concello'];
		$provin   = '' !== trim( (string) ( $v['provincia'] ?? '' ) ) ? (string) $v['provincia'] : $datos['provincia'];
		$lugar    = (string) ( $v['lugar'] ?? '' );
		$parro    = (string) ( $v['parroquia'] ?? '' );
		$lista    = ANPA_Socios_Colab::parroquias( $concello );
		$lugares  = ANPA_Socios_Colab::lugares( $concello );
		$nome     = static function ( string $k ) use ( $grupo ): string {
			return esc_attr( $grupo . '[' . $k . ']' );
		};
		$out = '';
		if ( $enderezo ) {
			$out .= '<tr><th scope="row"><label for="' . esc_attr( $base . '-enderezo' ) . '">' . esc_html__( 'Enderezo (rúa e número)', 'anpa-socios' ) . '</label></th><td><input type="text" id="' . esc_attr( $base . '-enderezo' ) . '" name="' . $nome( 'enderezo' ) . '" value="' . esc_attr( (string) ( $v['enderezo'] ?? '' ) ) . '" class="regular-text" maxlength="200">' . self::erro_campo( $erros, 'enderezo' ) . '</td></tr>';
		}
		$opcions = '';
		foreach ( array_keys( $lugares ) as $nl ) {
			$opcions .= '<option value="' . esc_attr( (string) $nl ) . '">';
		}
		$out .= '<tr data-anpa-enderezo="' . esc_attr( (string) wp_json_encode( $datos['concellos'] ) ) . '" data-grupo="' . esc_attr( $grupo ) . '"><th scope="row"><label for="' . esc_attr( $base . '-lugar' ) . '">' . esc_html__( 'Lugar', 'anpa-socios' ) . '</label></th><td><input type="text" id="' . esc_attr( $base . '-lugar' ) . '" name="' . $nome( 'lugar' ) . '" value="' . esc_attr( $lugar ) . '" class="regular-text" maxlength="80" list="' . esc_attr( $base . '-lugares' ) . '"><datalist id="' . esc_attr( $base . '-lugares' ) . '">' . $opcions . '</datalist>' . self::erro_campo( $erros, 'lugar' ) . '<p class="description">' . esc_html__( 'Núcleo ou lugar (por exemplo, O Milladoiro ou Bertamiráns). Se é un dos coñecidos, a parroquia énchese soa.', 'anpa-socios' ) . '</p></td></tr>';
		// Parish: a select when the concello is a known one (what is stored stays even if it is not in the list), a text otherwise; the script swaps them.
		$sel = '<select id="' . esc_attr( $base . '-parroquia' ) . '" name="' . $nome( 'parroquia' ) . '"' . ( array() === $lista ? ' disabled hidden' : '' ) . '><option value="">' . esc_html__( 'Escolle a parroquia', 'anpa-socios' ) . '</option>';
		$fora = '' !== $parro && ! in_array( $parro, $lista, true );
		foreach ( array_merge( $lista, $fora ? array( $parro ) : array() ) as $p ) {
			$sel .= '<option value="' . esc_attr( (string) $p ) . '"' . selected( $parro, (string) $p, false ) . '>' . esc_html( (string) $p ) . '</option>';
		}
		$sel .= '</select>';
		$txt  = '<input type="text" id="' . esc_attr( $base . '-parroquia-texto' ) . '" name="' . $nome( 'parroquia' ) . '" value="' . esc_attr( $parro ) . '" class="regular-text" maxlength="80"' . ( array() !== $lista ? ' disabled hidden' : '' ) . '>';
		$out .= '<tr><th scope="row"><label for="' . esc_attr( $base . '-parroquia' ) . '">' . esc_html__( 'Parroquia', 'anpa-socios' ) . '</label></th><td>' . $sel . $txt . self::erro_campo( $erros, 'parroquia' ) . '</td></tr>';
		$out .= '<tr><th scope="row"><label for="' . esc_attr( $base . '-concello' ) . '">' . esc_html__( 'Concello', 'anpa-socios' ) . '</label></th><td><input type="text" id="' . esc_attr( $base . '-concello' ) . '" name="' . $nome( 'concello' ) . '" value="' . esc_attr( $concello ) . '" class="regular-text" maxlength="80">' . self::erro_campo( $erros, 'concello' ) . '</td></tr>';
		$out .= '<tr><th scope="row"><label for="' . esc_attr( $base . '-provincia' ) . '">' . esc_html__( 'Provincia', 'anpa-socios' ) . '</label></th><td><input type="text" id="' . esc_attr( $base . '-provincia' ) . '" name="' . $nome( 'provincia' ) . '" value="' . esc_attr( $provin ) . '" class="regular-text" maxlength="60">' . self::erro_campo( $erros, 'provincia' ) . '<p class="description">' . esc_html__( 'Concello e provincia veñen cubertos cos da ANPA; cámbiaos se o establecemento é doutro lugar.', 'anpa-socios' ) . '</p></td></tr>';

		return $out . self::script_enderezo();
	}

	/**
	 * 1.123.0: the script of filas_enderezo(), printed once per page.
	 *
	 * @return string Inline script.
	 */
	private static function script_enderezo(): string {
		static $feito = false;
		if ( $feito ) {
			return '';
		}
		$feito = true;

		return '<script>(function(){function n(s){return String(s||"").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g,"").replace(/[^a-z0-9]+/g," ").trim();}'
			. 'function init(r){var m;try{m=JSON.parse(r.getAttribute("data-anpa-enderezo"))}catch(e){return}var f=r.closest("form"),g=r.getAttribute("data-grupo");if(!f){return}'
			. 'function q(k,t){return f.querySelector((t||"")+"[name=\\""+g+"["+k+"]\\"]")}'
			. 'var lu=q("lugar"),co=q("concello"),ps=q("parroquia","select"),pt=q("parroquia","input");if(!lu||!co||!ps||!pt){return}'
			. 'function cd(){var c=n(co.value),k=null;Object.keys(m).forEach(function(x){if(n(x)===c){k=m[x]}});return k}'
			. 'function pv(){return ps.disabled?pt.value:ps.value}'
			. 'function sp(v){if(ps.disabled){pt.value=v;return}for(var i=0;i<ps.options.length;i++){if(ps.options[i].value===v){ps.value=v;return}}var o=document.createElement("option");o.value=v;o.textContent=v;ps.appendChild(o);ps.value=v}'
			. 'function modo(){var c=cd(),v=pv(),sel=!!c;ps.disabled=!sel;ps.hidden=!sel;pt.disabled=sel;pt.hidden=sel;if(sel){var h={};for(var i=ps.options.length-1;i>0;i--){ps.remove(i)}c.parroquias.forEach(function(p){var o=document.createElement("option");o.value=p;o.textContent=p;ps.appendChild(o)});sp(v)}else{pt.value=v}}'
			. 'lu.addEventListener("input",function(){var c=cd();if(!c||pv()){return}var k=n(lu.value);Object.keys(c.lugares).forEach(function(x){if(n(x)===k){sp(c.lugares[x])}})});'
			. 'co.addEventListener("change",modo)}'
			. 'function go(){var l=document.querySelectorAll("tr[data-anpa-enderezo]");for(var i=0;i<l.length;i++){init(l[i])}}'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",go)}else{go()}})();</script>';
	}

	/**
	 * One input row of a form table.
	 *
	 * @param  string              $grupo     Form group.
	 * @param  string              $html_id   Element id.
	 * @param  string              $k         Field.
	 * @param  string              $etiqueta  Label.
	 * @param  string              $tipo      Input type.
	 * @param  int                 $max       Max length.
	 * @param  string              $valor     Value.
	 * @param  bool                $requirido Required.
	 * @param  array<string,mixed> $erros     Errors by field.
	 * @return string Escaped HTML.
	 */
	private static function fila_input( string $grupo, string $html_id, string $k, string $etiqueta, string $tipo, int $max, string $valor, bool $requirido, array $erros ): string {
		return '<tr><th scope="row"><label for="' . esc_attr( $html_id ) . '">' . esc_html( $etiqueta ) . '</label></th><td><input type="' . esc_attr( $tipo ) . '" id="' . esc_attr( $html_id ) . '" name="' . esc_attr( $grupo . '[' . $k . ']' ) . '" value="' . esc_attr( $valor ) . '" class="regular-text" maxlength="' . (int) $max . '"' . ( $requirido ? ' required' : '' ) . '>' . self::erro_campo( $erros, $k ) . '</td></tr>';
	}

	/**
	 * One textarea row of a form table.
	 *
	 * @param  string              $grupo    Form group.
	 * @param  string              $html_id  Element id.
	 * @param  string              $k        Field.
	 * @param  string              $etiqueta Label.
	 * @param  int                 $max      Max length.
	 * @param  string              $valor    Value.
	 * @param  array<string,mixed> $erros    Errors by field.
	 * @return string Escaped HTML.
	 */
	private static function fila_textarea( string $grupo, string $html_id, string $k, string $etiqueta, int $max, string $valor, array $erros ): string {
		return '<tr><th scope="row"><label for="' . esc_attr( $html_id ) . '">' . esc_html( $etiqueta ) . '</label></th><td><textarea id="' . esc_attr( $html_id ) . '" name="' . esc_attr( $grupo . '[' . $k . ']' ) . '" rows="3" class="large-text" maxlength="' . (int) $max . '">' . esc_textarea( $valor ) . '</textarea>' . self::erro_campo( $erros, $k ) . '</td></tr>';
	}

	/**
	 * The category select row.
	 *
	 * @param  string              $grupo   Form group.
	 * @param  string              $html_id Element id.
	 * @param  string              $valor   Current category.
	 * @param  array<string,mixed> $erros   Errors by field.
	 * @return string Escaped HTML.
	 */
	private static function fila_categoria( string $grupo, string $html_id, string $valor, array $erros ): string {
		$html = '<tr><th scope="row"><label for="' . esc_attr( $html_id ) . '">' . esc_html__( 'Categoría', 'anpa-socios' ) . '</label></th><td><select id="' . esc_attr( $html_id ) . '" name="' . esc_attr( $grupo . '[categoria]' ) . '"><option value="">' . esc_html__( 'Sen categoría', 'anpa-socios' ) . '</option>';
		foreach ( ANPA_Socios_Colab::categorias() as $slug => $nome ) {
			$html .= '<option value="' . esc_attr( (string) $slug ) . '"' . selected( $valor, (string) $slug, false ) . '>' . esc_html( (string) $nome ) . '</option>';
		}

		return $html . '</select>' . self::erro_campo( $erros, 'categoria' ) . '</td></tr>';
	}
}
