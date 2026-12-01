<?php
/**
 * Admin actions for email template management (fase36, PR-36s4).
 *
 * Every action is a POST to admin-post.php guarded by BOTH a capability check
 * (manage_options) and a per-action nonce, and always redirects back with a
 * result code instead of rendering.
 *
 * 1.114.0: «Restaurar» is a real POST form (it used to be a GET link to a
 * handler that did not exist), a save without changes does not mark the
 * template as edited, «Envíame unha proba» sends the stored template only to
 * the signed-in admin, and saves, restores and test sends leave an audit row.
 * Paso 2: the form holds {{name}} (converted back before saving), a save
 * that loses a required data is refused keeping the typed text, and an
 * admin-ajax endpoint renders the live preview of the unsaved texts.
 *
 * @since  1.39.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ANPA_Socios_Email_Template_Actions {

	/** Capability required by every action. */
	const CAP = 'manage_options';

	/** Action names. */
	const ACTION_SAVE    = 'anpa_save_template';
	const ACTION_RESTORE = 'anpa_restore_template';
	const ACTION_PROBA   = 'anpa_proba_template';

	/** 1.114.0 (paso 2): admin-ajax action and nonce of the live preview. */
	const ACTION_PREVIA = 'anpa_plantilla_previa';
	const NONCE_PREVIA  = 'anpa_plantilla_previa';

	/** 1.114.0 (paso 2): how long the text of a refused save is kept (seconds). */
	const BORRADOR_SEGUNDOS = 900;

	/** Nonce action (shared by every template form). */
	const NONCE_ACTION = 'anpa_save_template';

	/** Nonce field name. */
	const NONCE_FIELD = 'anpa_template_nonce';

	/** 1.114.0: audit rows (target_tipo «plantilla», target_id = template id). */
	const AUDIT_TIPO       = 'plantilla';
	const AUDIT_GARDADA    = 'plantilla_gardada';
	const AUDIT_RESTAURADA = 'plantilla_restaurada';
	const AUDIT_PROBA      = 'plantilla_proba';

	/**
	 * Registers the admin-post handlers.
	 *
	 * @since  1.39.0
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_RESTORE, array( __CLASS__, 'handle_restore' ) );
		add_action( 'admin_post_' . self::ACTION_PROBA, array( __CLASS__, 'handle_proba' ) );
		// 1.114.0 (paso 2): signed-in users only (no hook for visitors).
		add_action( 'wp_ajax_' . self::ACTION_PREVIA, array( __CLASS__, 'handle_previa' ) );
	}

	/**
	 * Saves a template customization. 1.114.0: the plain text is no longer on
	 * the form; the stored one is kept as it is. Saving the same texts changes
	 * nothing (the template stays «Orixinal» if it was).
	 *
	 * @since  1.39.0
	 * @return void
	 */
	public static function handle_save(): void {
		$template_id = self::authorize( self::ACTION_SAVE );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by authorize().
		$subject = isset( $_POST['template_subject'] ) ? (string) wp_unslash( $_POST['template_subject'] ) : '';
		$html    = isset( $_POST['template_html'] ) ? (string) wp_unslash( $_POST['template_html'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$actual = ANPA_Socios_Email_Template_Store::get( $template_id );
		$text   = (string) ( $actual['text'] ?? '' );

		// 1.114.0 (paso 2): the form holds {{name}}; back to sprintf, then
		// sanitised as save() will store it, compared, and checked for the
		// data the email cannot lose. A refused save keeps the typed text.
		$p = self::preparar_gardado( $template_id, $subject, $html, $actual );
		if ( 'rexeitada' === $p['estado'] ) {
			self::gardar_borrador( $template_id, $subject, $html, $p['erro'] );
			self::redirect_back( 'rexeitada', 'error', $template_id );
		}
		$subject = $p['subject'];
		$html    = $p['html'];

		if ( 'sen_cambios' === $p['estado'] || ANPA_Socios_Email_Template_Store::sen_cambios( $actual, $subject, $html, $text ) ) {
			self::redirect_back( 'sen_cambios', '', $template_id );
		}

		$result = ANPA_Socios_Email_Template_Store::save( $template_id, $subject, $html, $text );

		if ( $result ) {
			self::audit( $template_id, self::AUDIT_GARDADA );
			self::redirect_back( 'saved', '', $template_id );
		} else {
			self::redirect_back( 'error', 'error', $template_id );
		}
	}

	/**
	 * 1.114.0 (paso 2): what a save of the edited ({{name}}) texts would do.
	 * Stores nothing.
	 *
	 * - 'rexeitada': a {{…}} that is not a data of this email, badly written
	 *   braces, or a required data (ANPA_Socios_Plantillas_Obrigatorias)
	 *   missing; 'erro' says which, in Galician.
	 * - 'sen_cambios': the texts are the stored ones, or render exactly the
	 *   same (sample values and one unique marker per variable), so an
	 *   untouched save of an old-style customised template changes nothing.
	 * - 'gardar': 'subject' and 'html' are the sprintf texts to store.
	 *
	 * The unchanged check comes before the required one: an old customised
	 * copy that already lacked a required data is not refused while nobody
	 * changes it.
	 *
	 * @since  1.114.0
	 * @param  string              $template_id Template id.
	 * @param  string              $subject     Subject as typed ({{name}} form).
	 * @param  string              $html        HTML body as typed ({{name}} form).
	 * @param  array<string,mixed> $actual      Stored template (Store::get()).
	 * @return array{estado:string,subject:string,html:string,erro:string}
	 */
	public static function preparar_gardado( string $template_id, string $subject, string $html, array $actual ): array {
		$vars    = ANPA_Socios_Email_Template_Store::get_variables( $template_id );
		$default = ANPA_Socios_Email_Template_Store::get_default( $template_id );
		$out     = array( 'estado' => 'rexeitada', 'subject' => '', 'html' => '', 'erro' => '' );

		$campos = array(
			'subject' => array( $subject, __( 'Asunto', 'anpa-socios' ) ),
			'html'    => array( $html, __( 'Texto do correo', 'anpa-socios' ) ),
		);
		$printf = array();
		foreach ( $campos as $campo => $d ) {
			$r = ANPA_Socios_Plantillas_Conversor::a_printf(
				$d[0],
				$vars[ $campo ] ?? array(),
				array( (string) ( $actual[ $campo ] ?? '' ), (string) ( $default[ $campo ] ?? '' ) )
			);
			if ( empty( $r['ok'] ) ) {
				$out['erro'] = $d[1] . ': ' . (string) ( $r['erro'] ?? '' );
				return $out;
			}
			$printf[ $campo ] = (string) $r['texto'];
		}

		// As save() will store them: pasted HTML that the filter turns back into
		// the current text is not a change either.
		$out['subject'] = sanitize_text_field( $printf['subject'] );
		$out['html']    = wp_kses_post( $printf['html'] );
		$text           = (string) ( $actual['text'] ?? '' );

		if ( ANPA_Socios_Email_Template_Store::sen_cambios( $actual, $out['subject'], $out['html'], $text )
			|| self::equivalentes( $template_id, $actual, $out['subject'], $out['html'] ) ) {
			$out['estado'] = 'sen_cambios';
			return $out;
		}

		$faltan = array();
		foreach ( array( 'subject', 'html' ) as $campo ) {
			$nomes  = ANPA_Socios_Plantillas_Conversor::nomes( ANPA_Socios_Plantillas_Conversor::a_chaves( $out[ $campo ], $vars[ $campo ] ?? array() ) );
			$faltan = array_merge( $faltan, ANPA_Socios_Plantillas_Obrigatorias::faltan( $template_id, $campo, $nomes ) );
		}
		if ( array() !== $faltan ) {
			$out['erro'] = self::mensaxe_faltan( $template_id, array_values( array_unique( $faltan ) ) );
			return $out;
		}

		$out['estado'] = 'gardar';
		return $out;
	}

	/**
	 * 1.114.0 (paso 2): the notice of a save refused for a missing required data.
	 *
	 * @param  string            $template_id Template id.
	 * @param  array<int,string> $faltan      Missing variable names.
	 * @return string
	 */
	public static function mensaxe_faltan( string $template_id, array $faltan ): string {
		$partes = array();
		foreach ( $faltan as $n ) {
			$partes[] = '«' . ANPA_Socios_Plantillas_Mostras::etiqueta( $n, $template_id ) . '» (' . ANPA_Socios_Plantillas_Conversor::chave( $n ) . ')';
		}
		/* translators: %s: list of the missing data */
		return sprintf( __( 'Sen este dato o correo non serve para o que é: %s. Volve poñelo no texto do correo co seu botón.', 'anpa-socios' ), implode( ', ', $partes ) );
	}

	/**
	 * 1.114.0 (paso 2): whether the new texts render exactly like the stored
	 * ones, both with the sample values and with one unique marker per
	 * variable (so two texts that only agree on the samples are not equal).
	 *
	 * @param  string              $template_id Template id.
	 * @param  array<string,mixed> $actual      Stored template.
	 * @param  string              $subject     New subject (sprintf form, sanitised).
	 * @param  string              $html        New HTML body (sprintf form, sanitised).
	 * @return bool
	 */
	public static function equivalentes( string $template_id, array $actual, string $subject, string $html ): bool {
		$vars     = ANPA_Socios_Email_Template_Store::get_variables( $template_id );
		$text     = (string) ( $actual['text'] ?? '' );
		$antes    = array( 'subject' => (string) ( $actual['subject'] ?? '' ), 'html' => (string) ( $actual['html'] ?? '' ), 'text' => $text );
		$despois  = array( 'subject' => $subject, 'html' => $html, 'text' => $text );
		$mostras  = ANPA_Socios_Plantillas_Mostras::contexto( $template_id, $vars );
		$marcas   = array();
		foreach ( array_keys( $mostras ) as $i => $n ) {
			$marcas[ $n ] = ( 'login_url' === $n || '_url' === substr( $n, -4 ) ) ? 'https://marca' . $i . '.example.org/' . $n : 'zqmarca' . $i . 'zq';
		}
		foreach ( array( $mostras, $marcas ) as $ctx ) {
			$a = ANPA_Socios_Email_Template_Renderer::render( $template_id, $ctx, $antes );
			$b = ANPA_Socios_Email_Template_Renderer::render( $template_id, $ctx, $despois );
			if ( $a['subject'] !== $b['subject'] || $a['html'] !== $b['html'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * 1.114.0 (paso 2): keeps the typed text of a refused save for the
	 * signed-in user, for a few minutes, so the form shows it again.
	 *
	 * @param  string $template_id Template id.
	 * @param  string $subject     Subject as typed.
	 * @param  string $html        HTML body as typed.
	 * @param  string $erro        Reason.
	 * @return void
	 */
	private static function gardar_borrador( string $template_id, string $subject, string $html, string $erro ): void {
		set_transient(
			self::clave_borrador( $template_id ),
			array( 'subject' => $subject, 'html' => $html, 'erro' => $erro ),
			self::BORRADOR_SEGUNDOS
		);
	}

	/**
	 * 1.114.0 (paso 2): the kept text of a refused save (read once), or null.
	 *
	 * @param  string $template_id Template id.
	 * @return array{subject:string,html:string,erro:string}|null
	 */
	public static function tomar_borrador( string $template_id ): ?array {
		$clave = self::clave_borrador( $template_id );
		$b     = get_transient( $clave );
		if ( ! is_array( $b ) ) {
			return null;
		}
		delete_transient( $clave );
		return array(
			'subject' => (string) ( $b['subject'] ?? '' ),
			'html'    => (string) ( $b['html'] ?? '' ),
			'erro'    => (string) ( $b['erro'] ?? '' ),
		);
	}

	/**
	 * Transient key of the kept text: per user and template.
	 *
	 * @param  string $template_id Template id.
	 * @return string
	 */
	private static function clave_borrador( string $template_id ): string {
		return 'anpa_plantilla_borrador_' . (int) get_current_user_id() . '_' . sanitize_key( $template_id );
	}

	/**
	 * 1.114.0 (paso 2) admin-ajax: live preview of the UNSAVED texts. Only
	 * for manage_options with the preview nonce. Stores nothing, sends nothing.
	 *
	 * @since  1.114.0
	 * @return void
	 */
	public static function handle_previa(): void {
		$pode  = current_user_can( self::CAP );
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$valid = $pode && false !== wp_verify_nonce( $nonce, self::NONCE_PREVIA );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above (previa() refuses without it).
		$template_id = isset( $_POST['template_id'] ) ? sanitize_key( wp_unslash( $_POST['template_id'] ) ) : '';
		$subject     = isset( $_POST['template_subject'] ) ? (string) wp_unslash( $_POST['template_subject'] ) : '';
		$html        = isset( $_POST['template_html'] ) ? (string) wp_unslash( $_POST['template_html'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$r = self::previa( $pode, $valid, $template_id, $subject, $html );
		if ( $r['ok'] ) {
			wp_send_json_success( $r['datos'] );
		}
		wp_send_json_error( $r['datos'], $r['status'] );
	}

	/**
	 * 1.114.0 (paso 2): the answer of the preview endpoint.
	 *
	 * ok=false with status 403 without permission or nonce, 400 for an unknown
	 * template; ok=false with status 200 and datos.erro for a text that does
	 * not convert (shown instead of the preview); ok=true with datos.subject,
	 * datos.html (full document with the signature) and datos.avisos (the
	 * required data missing, if any).
	 *
	 * @since  1.114.0
	 * @param  bool                      $pode        The user has manage_options.
	 * @param  bool                      $nonce_ok    The preview nonce is valid.
	 * @param  string                    $template_id Template id.
	 * @param  string                    $subject     Subject as typed ({{name}} form).
	 * @param  string                    $html        HTML body as typed ({{name}} form).
	 * @param  array<string,string>|null $reais       Real values (null = this site's).
	 * @return array{ok:bool,status:int,datos:array<string,mixed>}
	 */
	public static function previa( bool $pode, bool $nonce_ok, string $template_id, string $subject, string $html, ?array $reais = null ): array {
		if ( ! $pode ) {
			return array( 'ok' => false, 'status' => 403, 'datos' => array( 'erro' => __( 'Acceso non permitido.', 'anpa-socios' ) ) );
		}
		if ( ! $nonce_ok ) {
			return array( 'ok' => false, 'status' => 403, 'datos' => array( 'erro' => __( 'Erro de seguridade: recarga a páxina.', 'anpa-socios' ) ) );
		}
		if ( '' === $template_id || ! ANPA_Socios_Email_Template_Store::na_lista( $template_id ) ) {
			return array( 'ok' => false, 'status' => 400, 'datos' => array( 'erro' => __( 'Plantilla non válida.', 'anpa-socios' ) ) );
		}

		$vars    = ANPA_Socios_Email_Template_Store::get_variables( $template_id );
		$actual  = ANPA_Socios_Email_Template_Store::get( $template_id );
		$default = ANPA_Socios_Email_Template_Store::get_default( $template_id );
		$printf  = array();
		$avisos  = array();
		foreach ( array( 'subject' => array( $subject, __( 'Asunto', 'anpa-socios' ) ), 'html' => array( $html, __( 'Texto do correo', 'anpa-socios' ) ) ) as $campo => $d ) {
			// The same models as the save, so an untouched stored copy previews
			// exactly as it is sent.
			$r = ANPA_Socios_Plantillas_Conversor::a_printf(
				$d[0],
				$vars[ $campo ] ?? array(),
				array( (string) ( $actual[ $campo ] ?? '' ), (string) ( $default[ $campo ] ?? '' ) )
			);
			if ( empty( $r['ok'] ) ) {
				return array( 'ok' => false, 'status' => 200, 'datos' => array( 'erro' => $d[1] . ': ' . (string) ( $r['erro'] ?? '' ) ) );
			}
			$printf[ $campo ] = (string) $r['texto'];
			$avisos           = array_merge( $avisos, ANPA_Socios_Plantillas_Obrigatorias::faltan( $template_id, $campo, ANPA_Socios_Plantillas_Conversor::nomes( $d[0] ) ) );
		}

		$p = ANPA_Socios_Email::previsualizar_plantilla(
			$template_id,
			sanitize_text_field( $printf['subject'] ),
			wp_kses_post( $printf['html'] ),
			$reais
		);

		return array(
			'ok'     => true,
			'status' => 200,
			'datos'  => array(
				'subject' => $p['subject'],
				'html'    => $p['html'],
				'avisos'  => array() === $avisos ? '' : self::mensaxe_faltan( $template_id, array_values( array_unique( $avisos ) ) ),
			),
		);
	}

	/**
	 * Restores a template to its built-in text (stored as untouched).
	 *
	 * @since  1.39.0
	 * @return void
	 */
	public static function handle_restore(): void {
		$template_id = self::authorize( self::ACTION_RESTORE );

		if ( ! ANPA_Socios_Email_Template_Store::restore( $template_id ) ) {
			self::redirect_back( 'error', 'error' );
		}
		self::audit( $template_id, self::AUDIT_RESTAURADA );

		self::redirect_back( 'restored', '' );
	}

	/**
	 * 1.114.0 «Envíame unha proba»: the STORED template (not unsaved changes),
	 * with sample values and the real association name, contact and links,
	 * through the real send path (signature and plain-text part included),
	 * ONLY to the signed-in admin's own address, subject prefixed «[PROBA] ».
	 *
	 * @since  1.114.0
	 * @return void
	 */
	public static function handle_proba(): void {
		$template_id = self::authorize( self::ACTION_PROBA );

		$email = self::destinatario_proba( self::actor() );
		if ( '' === $email || ! ANPA_Socios_Email_Template_Store::na_lista( $template_id ) ) {
			self::redirect_back( 'proba_erro', 'error', $template_id );
		}

		$ok = false;
		try {
			$ok = ANPA_Socios_Email::enviar_proba_plantilla( $email, $template_id );
		} catch ( \Throwable $e ) {
			$ok = false;
		}
		if ( $ok ) {
			self::audit( $template_id, self::AUDIT_PROBA );
		}

		self::redirect_back( $ok ? 'proba_ok' : 'proba_erro', $ok ? '' : 'error', $template_id );
	}

	/**
	 * 1.114.0: the address the test goes to: the signed-in admin's own, never
	 * one typed in a form. '' when it is not a valid address.
	 *
	 * @param  string $user_email Email of the signed-in user.
	 * @return string
	 */
	public static function destinatario_proba( string $user_email ): string {
		$email = strtolower( trim( $user_email ) );
		return ( '' !== $email && false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ) ? $email : '';
	}

	/**
	 * Checks capability + nonce and returns a known template ID.
	 *
	 * @since  1.39.0
	 * @param  string $action Action name (all template forms share one nonce).
	 * @return string         Template ID.
	 */
	private static function authorize( string $action ): string {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}

		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Erro de seguridade.', 'anpa-socios' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$template_id = isset( $_POST['template_id'] ) ? sanitize_key( wp_unslash( $_POST['template_id'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// 1.114.0: only the templates the screen lists (no new keys in the option;
		// nothing hidden, such as an untouched old `verification_code` or a
		// template of a module that is off, changes through a crafted POST).
		if ( '' === $template_id || ! ANPA_Socios_Email_Template_Store::na_lista( $template_id ) ) {
			wp_die( esc_html__( 'Plantilla non válida.', 'anpa-socios' ) );
		}

		return $template_id;
	}

	/** @return string Email of the signed-in admin. */
	private static function actor(): string {
		$u = wp_get_current_user();
		return ( $u instanceof WP_User ) ? strtolower( (string) $u->user_email ) : '';
	}

	/**
	 * 1.114.0: one audit row for a template action. Best-effort: never throws.
	 *
	 * @param  string $template_id Template id.
	 * @param  string $accion      Audit action.
	 * @return void
	 */
	private static function audit( string $template_id, string $accion ): void {
		if ( ! class_exists( 'ANPA_Socios_Admin_Shared' ) ) {
			return;
		}
		try {
			ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', self::AUDIT_TIPO, $template_id, $accion );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Redirects back to the templates page with a result code.
	 *
	 * @since  1.39.0
	 * @param  string $msg  Message code.
	 * @param  string $code Optional error code.
	 * @param  string $edit 1.114.0: template whose edit form to reopen ('' = the list).
	 * @return void
	 */
	private static function redirect_back( string $msg, string $code = '', string $edit = '' ): void {
		$args = array(
			'page'      => ANPA_Socios_Email_Templates_Page::SLUG,
			'anpa_msg'  => $msg,
			'anpa_code' => $code,
		);
		if ( '' !== $edit ) {
			$args['edit'] = $edit;
		}
		$redirect = add_query_arg( $args, admin_url( 'admin.php' ) );

		wp_safe_redirect( $redirect );
		exit;
	}
}
