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

		// Compared as save() will store them: pasted HTML that the filter turns
		// back into the current text is not a change either.
		$subject = sanitize_text_field( $subject );
		$html    = wp_kses_post( $html );

		$actual = ANPA_Socios_Email_Template_Store::get( $template_id );
		$text   = (string) ( $actual['text'] ?? '' );

		if ( ANPA_Socios_Email_Template_Store::sen_cambios( $actual, $subject, $html, $text ) ) {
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
		if ( '' === $email || ! ANPA_Socios_Plantillas_Catalogo::visible( $template_id ) ) {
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

		// 1.114.0: only the built-in templates (no new keys in the option).
		if ( '' === $template_id || ! ANPA_Socios_Email_Template_Store::existe( $template_id ) ) {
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
