<?php
/**
 * Configuration resolver for the ANPA Socios plugin.
 *
 * Resolves the master email with the following precedence (highest first):
 *   1. PHP constant ANPA_SOCIOS_MASTER_EMAIL (set in wp-config.php)
 *   2. WordPress option 'anpa_socios_master_email' (set via admin UI / WP-CLI)
 *   3. Default: ANPA_Socios_Roles::MASTER_EMAIL
 *
 * The returned value is always lowercased and trimmed.
 *
 * This class depends on WordPress (get_option, defined, constant). It is
 * NOT unit-testable without a WP bootstrap; coverage is provided by
 * staging E2E tests.
 *
 * @since  1.4.1
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves plugin configuration values from constant / option / default.
 *
 * @since 1.4.1
 */
final class ANPA_Socios_Config {

	/**
	 * WordPress option key for the master email override.
	 *
	 * @since 1.4.1
	 * @var string
	 */
	const OPTION = 'anpa_socios_master_email';

	/**
	 * PHP constant name checked in wp-config.php.
	 *
	 * @since 1.4.1
	 * @var string
	 */
	const CONST_NAME = 'ANPA_SOCIOS_MASTER_EMAIL';

	/**
	 * Option: email of the person in charge of the school canteen (1.56.0).
	 * That address logs in through the company flow and sees every active
	 * enrolment of the course with the families' options and authorisations.
	 *
	 * @var string
	 */
	const OPTION_COMEDOR_EMAIL = 'anpa_socios_comedor_email';

	/**
	 * Google account of the junta used for the «Lista Gmail» (Google Contacts) procedure. Optional.
	 *
	 * @since 1.58.0
	 * @var string
	 */
	const OPTION_GOOGLE_CONTACTS_EMAIL = 'anpa_socios_google_contacts_email';

	/**
	 * 1.63.0: links used by the start-of-year email («inicio_curso»): the blog
	 * post with the instructions for families and the public activities page.
	 *
	 * @var string
	 */
	const OPTION_INSTRUCIONS_URL = 'anpa_socios_instrucions_url';
	const OPTION_EXTRAESCOLARES_URL = 'anpa_socios_extraescolares_url';
	// 1.71.0: first and last day of the extracurricular activities (Y-m-d; empty = not shown).
	const OPTION_DATA_INICIO_ACTIVIDADES = 'anpa_socios_data_inicio_actividades';
	const OPTION_DATA_REMATE_ACTIVIDADES = 'anpa_socios_data_remate_actividades';

	/**
	 * Returns the resolved master email.
	 *
	 * Precedence: wp-config constant > WP option > default constant.
	 * Always lowercased and trimmed.
	 *
	 * @since  1.4.1
	 * @return string
	 */
	public static function master_email(): string {
		// 1. PHP constant (highest priority — set in wp-config.php).
		if ( defined( self::CONST_NAME ) && '' !== trim( (string) constant( self::CONST_NAME ) ) ) {
			return strtolower( trim( (string) constant( self::CONST_NAME ) ) );
		}

		// 2. WordPress option (admin UI or WP-CLI).
		$opt = get_option( self::OPTION, '' );
		if ( is_string( $opt ) && '' !== trim( $opt ) ) {
			return strtolower( trim( $opt ) );
		}

		// 3. Fallback to the hardcoded default.
		return strtolower( ANPA_Socios_Roles::MASTER_EMAIL );
	}

	/**
	 * Option keys for fase12 identity/config.
	 *
	 * @var string
	 */
	const OPTION_ASSOCIATION  = 'anpa_socios_association_name';
	const OPTION_SIGNATURE     = 'anpa_socios_email_signature';
	const OPTION_APPROVAL      = 'anpa_socios_require_approval';
	const OPTION_CONTACT_EMAIL = 'anpa_socios_contact_email';
	const OPTION_ADDRESS       = 'anpa_socios_association_address';
	// 1.118.0: tax id and registry entry of the association (Axustes xerais → Asociación).
	const OPTION_NIF           = 'anpa_socios_association_nif';
	const OPTION_REGISTRY      = 'anpa_socios_association_registry';
	// 1.120.0: the association's contact phone (optional; Axustes xerais → Asociación).
	const OPTION_CONTACT_PHONE = 'anpa_socios_contact_phone';
	const PHONE_MAX            = 20;
	const NIF_MAX              = 12;
	const REGISTRY_MAX         = 160;
	const OPTION_FEE           = 'anpa_socios_membership_fee';
	// 1.83.0: data retention (Axustes xerais → Seguridade e copias).
	const OPTION_MESES_BAIXA     = 'anpa_socios_meses_retencion_baixa';
	const OPTION_MESES_AUDITORIA = 'anpa_socios_meses_retencion_auditoria';
	const OPTION_MENU_NAME     = 'anpa_socios_menu_name';
	// Opt-in beta channel: when '1', the self-hosted updater reads the
	// prerelease metadata channel (details-prerelease.json) instead of the
	// stable one. Default '0' so a production install NEVER receives a
	// prerelease automatically.
	const OPTION_USE_PRERELEASES = 'anpa_socios_use_prereleases';

	// Localización (multi-tenant location defaults). Language is NOT a plugin
	// setting: the plugin follows the WordPress site language (see i18n in the
	// bootstrap), so there is no custom language option here.
	const OPTION_COUNTRY       = 'anpa_socios_country';
	const OPTION_PROVINCE      = 'anpa_socios_default_province';
	const OPTION_TOWN          = 'anpa_socios_default_town';
	const OPTION_POSTAL_CODE   = 'anpa_socios_default_postal_code';


	/**
	 * Neutral location default. Empty province/town means the socio form ships
	 * no prefill until the deployer sets their area from Axustes. No single
	 * association's data is hardcoded.
	 *
	 * @var string
	 */
	const DEFAULT_COUNTRY = '';

	/**
	 * Generic default association name. Deployers set their real name via the
	 * setup wizard / Axustes (option OPTION_ASSOCIATION); this neutral default
	 * keeps the plugin free of any single association's identity so it can be
	 * published and reused by any ANPA/AMPA.
	 *
	 * @var string
	 */
	const DEFAULT_ASSOCIATION  = 'ANPA';

	/**
	 * Default sidebar menu label shown when no custom menu name is saved.
	 *
	 * @var string
	 */
	const DEFAULT_MENU_NAME = 'Xestión ANPA';

	/**
	 * Maximum length for the sidebar menu label.
	 *
	 * @var int
	 */
	const MENU_NAME_MAX_LENGTH = 30;

	/**
	 * Default membership fee shown in the alta copy (euros, per family/course).
	 *
	 * @var string
	 */
	const DEFAULT_FEE = '15';

	/**
	 * The configurable association name (variable, not hardcoded).
	 *
	 * @return string
	 */
	public static function association_name(): string {
		$value = trim( (string) get_option( self::OPTION_ASSOCIATION, '' ) );

		return '' !== $value ? $value : self::DEFAULT_ASSOCIATION;
	}

	/**
	 * Configurable sidebar menu label for the admin top-level entry.
	 *
	 * The option is trimmed, stripped of tags and limited to a reasonable
	 * length so the wp-admin sidebar stays usable even if an admin pastes a
	 * long title by mistake.
	 *
	 * @return string
	 */
	public static function menu_name(): string {
		$value = trim( (string) get_option( self::OPTION_MENU_NAME, '' ) );
		$value = trim( wp_strip_all_tags( $value ) );

		if ( '' === $value ) {
			return self::DEFAULT_MENU_NAME;
		}

		if ( function_exists( 'mb_substr' ) ) {
			$value = mb_substr( $value, 0, self::MENU_NAME_MAX_LENGTH );
		} else {
			$value = substr( $value, 0, self::MENU_NAME_MAX_LENGTH );
		}

		$value = trim( $value );

		return '' !== $value ? $value : self::DEFAULT_MENU_NAME;
	}

	/**
	 * Email of the canteen account (Axustes), lower-cased; '' when disabled.
	 *
	 * @since  1.56.0
	 * @return string
	 */
	public static function comedor_email(): string {
		return strtolower( trim( (string) get_option( self::OPTION_COMEDOR_EMAIL, '' ) ) );
	}

	/**
	 * Google account for the Google Contacts list («Lista Gmail»), '' when not set.
	 *
	 * @since  1.58.0
	 * @return string
	 */
	public static function google_contacts_email(): string {
		return strtolower( trim( (string) get_option( self::OPTION_GOOGLE_CONTACTS_EMAIL, '' ) ) );
	}

	/**
	 * 1.90.0: Telegram copy of the emails to the junta (1.92.0: Axustes xerais → Correos e avisos).
	 *
	 * @var string
	 */
	const OPTION_TELEGRAM_TOKEN = 'anpa_socios_telegram_bot_token';
	const OPTION_TELEGRAM_CHAT  = 'anpa_socios_telegram_chat_id';
	/** 1.90.0 mode; since 1.92.0 only the default of the start-of-year and mass emails. */
	const OPTION_TELEGRAM_MODO  = 'anpa_socios_telegram_modo';

	/**
	 * wp-config constants checked, in order, when Axustes has no token of its
	 * own: the plugin's own one and the usual name of a site-wide bot (the
	 * one that already publishes the news), so the same bot can be reused.
	 *
	 * @var string[]
	 */
	const TELEGRAM_TOKEN_CONSTANTS = array( 'ANPA_SOCIOS_TELEGRAM_BOT_TOKEN', 'TELEGRAM_BOT_TOKEN' );

	/**
	 * Bot token and where it came from.
	 *
	 * Precedence: the token saved in Axustes > a wp-config constant
	 * (TELEGRAM_TOKEN_CONSTANTS) > the 'anpa_socios_telegram_bot_token'
	 * filter, which a mu-plugin can use to share its bot.
	 *
	 * @since  1.90.0
	 * @return array{token:string,orixe:string} orixe: 'axustes', the constant name, 'filtro' or ''.
	 */
	public static function telegram_bot(): array {
		$opt = self::telegram_token_gardado();
		if ( '' !== $opt ) {
			return array( 'token' => $opt, 'orixe' => 'axustes' );
		}
		foreach ( self::TELEGRAM_TOKEN_CONSTANTS as $const ) {
			if ( defined( $const ) && '' !== trim( (string) constant( $const ) ) ) {
				return array( 'token' => trim( (string) constant( $const ) ), 'orixe' => $const );
			}
		}
		$filtro = function_exists( 'apply_filters' ) ? trim( (string) apply_filters( 'anpa_socios_telegram_bot_token', '' ) ) : '';
		if ( '' !== $filtro ) {
			return array( 'token' => $filtro, 'orixe' => 'filtro' );
		}
		return array( 'token' => '', 'orixe' => '' );
	}

	/** 1.128.0: prefix of the encrypted form of the saved token (nonce:cipher, base64). */
	const TELEGRAM_TOKEN_CIFRADO = 'enc1:';

	/**
	 * Saves the bot token encrypted (sodium secretbox, the same key as the banking
	 * data). Falls back to nothing saved when it cannot be encrypted: a token is
	 * never stored in clear text any more.
	 *
	 * @since  1.128.0
	 * @param  string $token Valid token.
	 * @return bool Whether it was saved.
	 */
	public static function telegram_token_gardar( string $token ): bool {
		$c = ANPA_Socios_Crypto::encrypt( trim( $token ), ANPA_Socios_Crypto::key() );
		if ( null === $c ) {
			return false;
		}
		update_option( self::OPTION_TELEGRAM_TOKEN, self::TELEGRAM_TOKEN_CIFRADO . $c['nonce'] . ':' . $c['cipher'], false );

		return true;
	}

	/**
	 * The token saved in Axustes, in clear for the sender only ('' = none or unreadable).
	 * A token saved by an earlier version (clear text) is read as it is and encrypted
	 * on the spot (migrated on read).
	 *
	 * @since  1.128.0
	 * @return string
	 */
	private static function telegram_token_gardado(): string {
		$raw = trim( (string) get_option( self::OPTION_TELEGRAM_TOKEN, '' ) );
		if ( '' === $raw ) {
			return '';
		}
		if ( 0 !== strpos( $raw, self::TELEGRAM_TOKEN_CIFRADO ) ) {
			self::telegram_token_gardar( $raw ); // Legacy clear text: encrypt it now (kept as it is if that fails).
			return $raw;
		}
		$partes = explode( ':', substr( $raw, strlen( self::TELEGRAM_TOKEN_CIFRADO ) ), 2 );
		if ( 2 !== count( $partes ) ) {
			return '';
		}
		$claro = ANPA_Socios_Crypto::decrypt( $partes[1], $partes[0], ANPA_Socios_Crypto::key() );

		return null === $claro ? '' : trim( $claro );
	}

	/**
	 * Chat that receives the junta notices ('' = Telegram off).
	 *
	 * @since  1.90.0
	 * @return string
	 */
	public static function telegram_chat_id(): string {
		return ANPA_Socios_Telegram::chat_id( (string) get_option( self::OPTION_TELEGRAM_CHAT, '' ) );
	}

	/**
	 * 1.92.0: channels of each junta notice (Axustes xerais → Correos e avisos).
	 * id => array( 'correo' => bool, 'telegram' => bool ).
	 *
	 * @var string
	 */
	const OPTION_AVISOS_XUNTA = 'anpa_socios_avisos_xunta_canles';

	/**
	 * 1.92.0: outcome of the last Telegram notices, shown in Axustes so a lost
	 * message leaves a trace: array{ok?:string, erro?:string, aviso?:string, mensaxe?:string}
	 * (ok / erro = local date and time).
	 *
	 * @var string
	 */
	const OPTION_TELEGRAM_ESTADO = 'anpa_socios_telegram_estado';

	/**
	 * Channels of every junta notice. Until the table is saved, the 1.90.0
	 * Telegram mode («todo») still decides the start-of-year and mass emails.
	 *
	 * @since  1.92.0
	 * @return array<string,array{correo:bool,telegram:bool}>
	 */
	public static function avisos_xunta_canles(): array {
		return ANPA_Socios_Avisos_Xunta::canles(
			get_option( self::OPTION_AVISOS_XUNTA, array() ),
			(string) get_option( self::OPTION_TELEGRAM_MODO, '' ),
			self::avisos_xunta_catalogo()
		);
	}

	/**
	 * 1.112.0: every junta notice — the core ones plus those the modules that
	 * are on add through the `anpa_socios_avisos_xunta_catalogo` filter.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function avisos_xunta_catalogo(): array {
		$core = ANPA_Socios_Avisos_Xunta::catalogo();
		/**
		 * Junta notices of the modules (Axustes xerais → Correos e avisos).
		 * Add entries keyed by notice id: grupo, titulo, descricion,
		 * correo_fixo, por_defecto. Core entries cannot be changed.
		 *
		 * @param array $catalogo Notices by id.
		 */
		return ANPA_Socios_Avisos_Xunta::con_modulos( function_exists( 'apply_filters' ) ? apply_filters( 'anpa_socios_avisos_xunta_catalogo', $core ) : $core );
	}

	/**
	 * Whether a junta notice goes through a channel.
	 *
	 * @since  1.92.0
	 * @param  string $id    ANPA_Socios_Avisos_Xunta notice id.
	 * @param  string $canle ANPA_Socios_Avisos_Xunta::CORREO or TELEGRAM.
	 * @return bool
	 */
	public static function aviso_xunta( string $id, string $canle ): bool {
		return ANPA_Socios_Avisos_Xunta::activo( self::avisos_xunta_canles(), $id, $canle );
	}

	/**
	 * URL of the blog post with the instructions for families ('' when not set).
	 *
	 * @since  1.63.0
	 * @return string
	 */
	public static function instrucions_url(): string {
		return trim( (string) get_option( self::OPTION_INSTRUCIONS_URL, '' ) );
	}

	/**
	 * URL of the public activities page ('' when not set).
	 *
	 * @since  1.63.0
	 * @return string
	 */
	public static function extraescolares_url(): string {
		return trim( (string) get_option( self::OPTION_EXTRAESCOLARES_URL, '' ) );
	}

	/**
	 * First day of the extracurricular activities (Y-m-d, '' when not set).
	 * 1.94.0: only the day and month are stored; the year is the active course's.
	 *
	 * @since  1.71.0
	 * @return string
	 */
	public static function data_inicio_actividades(): string {
		return self::data_actividades_no_curso( self::OPTION_DATA_INICIO_ACTIVIDADES );
	}

	/**
	 * Last day of the extracurricular activities (Y-m-d, '' when not set).
	 * 1.94.0: only the day and month are stored; the year is the active course's.
	 *
	 * @since  1.71.0
	 * @return string
	 */
	public static function data_remate_actividades(): string {
		return self::data_actividades_no_curso( self::OPTION_DATA_REMATE_ACTIVIDADES );
	}

	/**
	 * 1.94.0: stored day and month of an activity date («MM-DD», '' when not set).
	 *
	 * @param  string $option OPTION_DATA_INICIO_ACTIVIDADES or OPTION_DATA_REMATE_ACTIVIDADES.
	 * @return string
	 */
	public static function dia_mes_actividades( string $option ): string {
		return ANPA_Socios_Oferta_Publica::dia_mes_valido( (string) get_option( $option, '' ) );
	}

	/**
	 * 1.94.0: the stored day and month in the active course (or the current one).
	 *
	 * @param  string $option Option name.
	 * @return string Y-m-d or ''.
	 */
	private static function data_actividades_no_curso( string $option ): string {
		$curso = class_exists( 'ANPA_Socios_Curso_Activo' ) ? ANPA_Socios_Curso_Activo::get() : null;
		return ANPA_Socios_Oferta_Publica::data_no_curso( self::dia_mes_actividades( $option ), null !== $curso ? $curso : ANPA_Socios_Curso_Escolar::current() );
	}

	/**
	 * Whether the email is the configured canteen account.
	 *
	 * @since  1.56.0
	 * @param  string $email Email to compare (any case).
	 * @return bool
	 */
	public static function is_comedor_email( string $email ): bool {
		$comedor = self::comedor_email();

		return '' !== $comedor && $comedor === strtolower( trim( $email ) );
	}

	/**
	 * Public contact email shown to families (error messages, notices).
	 *
	 * Precedence: option anpa_socios_contact_email > the master email.
	 *
	 * @return string
	 */
	public static function contact_email(): string {
		$value = trim( (string) get_option( self::OPTION_CONTACT_EMAIL, '' ) );

		return '' !== $value ? $value : self::master_email();
	}

	/**
	 * The association's postal address for the RGPD/privacy notice.
	 *
	 * Empty by default (generic plugin ships no address); deployers set their
	 * own via Axustes. When empty the RGPD text omits the address clause.
	 *
	 * @return string
	 */
	public static function association_address(): string {
		return trim( (string) get_option( self::OPTION_ADDRESS, '' ) );
	}

	/**
	 * 1.118.0: the association's tax id (NIF), already cleaned. Empty by
	 * default. Used by the collaboration agreement and other documents.
	 *
	 * @return string
	 */
	public static function association_nif(): string {
		return self::limpar_nif( (string) get_option( self::OPTION_NIF, '' ) );
	}

	/**
	 * 1.118.0: the association's registry entry (free text, optional), e.g.
	 * «Rexistro de Asociacións da Xunta de Galicia, número 1985/001574-1».
	 *
	 * @return string
	 */
	public static function association_registry(): string {
		return self::limpar_rexistro( (string) get_option( self::OPTION_REGISTRY, '' ) );
	}

	/**
	 * 1.118.0: a NIF as it is stored: upper case, without spaces, hyphens or
	 * dots, NIF_MAX characters at most.
	 *
	 * @param  string $nif Raw value.
	 * @return string
	 */
	public static function limpar_nif( string $nif ): string {
		$nif = strtoupper( (string) preg_replace( '/[\s.\-]+/u', '', strip_tags( $nif ) ) );
		$nif = (string) preg_replace( '/[^A-Z0-9]/', '', $nif );

		return substr( $nif, 0, self::NIF_MAX );
	}

	/**
	 * 1.120.0: the association's contact phone as stored ('' = none): nine
	 * digits when it is a Spanish number, otherwise what was typed, cleaned.
	 *
	 * @return string
	 */
	public static function contact_phone(): string {
		return self::limpar_telefono( (string) get_option( self::OPTION_CONTACT_PHONE, '' ) );
	}

	/**
	 * 1.120.0: the contact phone as it is shown («981 234 567»; '' = none).
	 *
	 * @return string
	 */
	public static function contact_phone_text(): string {
		return self::telefono_texto( self::contact_phone() );
	}

	/**
	 * 1.120.0: a phone as it is stored. Spaces, dots, hyphens, slashes and
	 * brackets go, and so does the Spanish prefix (+34 or 0034): a Spanish
	 * number is stored as its nine digits. Anything else keeps only digits
	 * and a leading «+», PHONE_MAX characters at most.
	 *
	 * @param  string $tel Raw value.
	 * @return string
	 */
	public static function limpar_telefono( string $tel ): string {
		$tel = (string) preg_replace( '/[\s.\-\/()]+/u', '', strip_tags( $tel ) );
		$mais = 0 === strpos( $tel, '+' );
		$tel  = (string) preg_replace( '/\D/', '', $tel );
		if ( $mais && 0 === strpos( $tel, '34' ) && 11 === strlen( $tel ) ) {
			$tel  = substr( $tel, 2 );
			$mais = false;
		} elseif ( ! $mais && 0 === strpos( $tel, '0034' ) && 13 === strlen( $tel ) ) {
			$tel = substr( $tel, 4 );
		}
		if ( '' === $tel ) {
			return '';
		}

		return substr( ( $mais ? '+' : '' ) . $tel, 0, self::PHONE_MAX );
	}

	/**
	 * 1.120.0: whether a cleaned phone is a Spanish number: nine digits that
	 * start with 6, 7, 8 or 9. One that does not match is still saved (with
	 * a warning).
	 *
	 * @param  string $tel Cleaned phone.
	 * @return bool
	 */
	public static function telefono_valido( string $tel ): bool {
		return 1 === preg_match( '/^[6-9]\d{8}$/', $tel );
	}

	/**
	 * 1.120.0: a cleaned phone for reading: a Spanish number in groups of
	 * three («981 234 567»), anything else as it is.
	 *
	 * @param  string $tel Cleaned phone.
	 * @return string
	 */
	public static function telefono_texto( string $tel ): string {
		return self::telefono_valido( $tel ) ? substr( $tel, 0, 3 ) . ' ' . substr( $tel, 3, 3 ) . ' ' . substr( $tel, 6 ) : $tel;
	}

	/**
	 * 1.118.0: whether a cleaned NIF has the Spanish shape: a letter, seven
	 * digits and a control digit or letter (entities), or eight digits and a
	 * letter (people). Only the shape: the control character is not checked,
	 * and a value that does not match is still saved (with a warning).
	 *
	 * @param  string $nif Cleaned NIF.
	 * @return bool
	 */
	public static function nif_formato_valido( string $nif ): bool {
		return 1 === preg_match( '/^(?:[A-Z]\d{7}[0-9A-Z]|\d{8}[A-Z])$/', $nif );
	}

	/**
	 * 1.118.0: the registry text as it is stored: one plain line,
	 * REGISTRY_MAX characters at most.
	 *
	 * @param  string $texto Raw value.
	 * @return string
	 */
	public static function limpar_rexistro( string $texto ): string {
		$texto = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( $texto ) ) );

		return trim( function_exists( 'mb_substr' ) ? mb_substr( $texto, 0, self::REGISTRY_MAX ) : substr( $texto, 0, self::REGISTRY_MAX ) );
	}

	/**
	 * The annual membership fee (euros, per family and course) as a string.
	 *
	 * @return string
	 */
	/**
	 * Months a member's data is kept after the baixa (default 9).
	 *
	 * @since  1.83.0
	 * @return int
	 */
	public static function meses_retencion_baixa(): int {
		return ANPA_Socios_Retencion::meses( get_option( self::OPTION_MESES_BAIXA, '' ), ANPA_Socios_Retencion::MESES_BAIXA );
	}

	/**
	 * Months the audit log is kept (default 12).
	 *
	 * @since  1.83.0
	 * @return int
	 */
	public static function meses_retencion_auditoria(): int {
		return ANPA_Socios_Retencion::meses( get_option( self::OPTION_MESES_AUDITORIA, '' ), ANPA_Socios_Retencion::MESES_AUDITORIA );
	}

	public static function membership_fee(): string {
		$value = trim( (string) get_option( self::OPTION_FEE, '' ) );

		return '' !== $value ? $value : self::DEFAULT_FEE;
	}

	/**
	 * The configurable signature appended to plugin emails.
	 *
	 * @return string
	 */
	public static function email_signature(): string {
		return (string) get_option( self::OPTION_SIGNATURE, '' );
	}

	/**
	 * Configured country (free text; empty by default).
	 *
	 * @return string
	 */
	public static function country(): string {
		$value = trim( (string) get_option( self::OPTION_COUNTRY, '' ) );

		return '' !== $value ? $value : self::DEFAULT_COUNTRY;
	}

	/**
	 * Default province/state prefilled into the socio's Provincia field.
	 * The socio can always overwrite it.
	 *
	 * @return string
	 */
	public static function default_province(): string {
		return trim( (string) get_option( self::OPTION_PROVINCE, '' ) );
	}

	/**
	 * Default town prefilled into the socio's Poboación field.
	 * The socio can always overwrite it.
	 *
	 * @return string
	 */
	public static function default_town(): string {
		return trim( (string) get_option( self::OPTION_TOWN, '' ) );
	}

	/**
	 * Default postal code prefilled into the socio's Código Postal field.
	 * The socio can always overwrite it. Empty by default (generic plugin).
	 *
	 * @since  1.46.3
	 * @return string
	 */
	public static function default_postal_code(): string {
		return trim( (string) get_option( self::OPTION_POSTAL_CODE, '' ) );
	}

	/**
	 * Whether new socios require master approval before gaining access.
	 *
	 * @return bool
	 */
	public static function require_approval(): bool {
		return '1' === (string) get_option( self::OPTION_APPROVAL, '0' );
	}

	/** 1.93.0: how extraescolar enrolments work (Extraescolares → Matrículas). */
	const OPTION_MODO_INSCRICION = 'anpa_socios_modo_inscricion';
	/** Open all year: one initial free period at course start, then every request waits for approval. */
	const MODO_TODO_CURSO = 'todo_curso';
	/** Legacy: a free period is opened and closed each trimester. */
	const MODO_TRIMESTRAL = 'trimestral';
	/** 1.93.0: '1' = new enrolments need no junta approval: approved automatically after N hours. */
	const OPTION_MATRICULA_AUTO       = 'anpa_socios_matricula_aprobacion_auto';
	const OPTION_MATRICULA_AUTO_HORAS = 'anpa_socios_matricula_aprobacion_auto_horas';
	const MATRICULA_AUTO_HORAS_DEFAULT = 24;
	const MATRICULA_AUTO_HORAS_MAX     = 720;

	/**
	 * @since  1.93.0
	 * @return string MODO_TODO_CURSO (default) or MODO_TRIMESTRAL.
	 */
	public static function modo_inscricion(): string {
		return self::MODO_TRIMESTRAL === (string) get_option( self::OPTION_MODO_INSCRICION, self::MODO_TODO_CURSO ) ? self::MODO_TRIMESTRAL : self::MODO_TODO_CURSO;
	}

	/**
	 * @since  1.93.0
	 * @return bool Enrolments open all year (the default).
	 */
	public static function inscricions_todo_curso(): bool {
		return self::MODO_TODO_CURSO === self::modo_inscricion();
	}

	/**
	 * Whether pending enrolments are approved automatically. Only in the
	 * «todo o curso» mode: in the per-trimester mode a request outside the
	 * window is always the junta's decision.
	 *
	 * @since  1.93.0
	 * @return bool
	 */
	public static function matricula_aprobacion_automatica(): bool {
		return self::inscricions_todo_curso() && '1' === (string) get_option( self::OPTION_MATRICULA_AUTO, '0' );
	}

	/**
	 * @since  1.93.0
	 * @return int Hours a request waits before the automatic approval (1..720).
	 */
	public static function matricula_aprobacion_horas(): int {
		return self::sanitize_horas( get_option( self::OPTION_MATRICULA_AUTO_HORAS, self::MATRICULA_AUTO_HORAS_DEFAULT ) );
	}

	/**
	 * @since  1.93.0
	 * @param  mixed $v Raw value.
	 * @return int 1..MATRICULA_AUTO_HORAS_MAX, default when invalid.
	 */
	public static function sanitize_horas( $v ): int {
		$n = is_numeric( $v ) ? (int) $v : 0;
		if ( $n < 1 ) {
			return self::MATRICULA_AUTO_HORAS_DEFAULT;
		}
		return min( $n, self::MATRICULA_AUTO_HORAS_MAX );
	}

	/**
	 * Whether this install opts in to the prerelease (beta) update channel.
	 *
	 * When true, the self-hosted updater reads details-prerelease.json and can
	 * offer prerelease builds. Default false: a production install only ever
	 * sees stable releases unless the admin explicitly enables this in
	 * Axustes xerais → Estado e actualizacións.
	 *
	 * @since  1.46.0
	 * @return bool
	 */
	public static function use_prereleases(): bool {
		return '1' === (string) get_option( self::OPTION_USE_PRERELEASES, '0' );
	}

	// ── FASE37: Contido Administrativo ──────────────────────────────────────────

	/**
	 * WordPress option key for administrative content (Transporte, Libros, Servizos).
	 *
	 * @since  1.49.2
	 * @var string
	 */
	const OPTION_CONTENIDO_ADMIN = 'anpa_socios_contenido_admin';

	/**
	 * Valid content categories.
	 *
	 * @since  1.49.2
	 * @var string[]
	 */
	const CATEGORIAS_VALIDAS = [ 'transporte', 'libros', 'bos-dias', 'comedor', 'tardes-divertidas' ];

	/**
	 * Dashicons per category.
	 *
	 * @since  1.49.2
	 * @var string[]
	 */
	const ICONOS = [
		'transporte'        => 'dashicons-car',
		'libros'            => 'dashicons-book',
		'bos-dias'          => 'dashicons-sun',
		'comedor'           => 'dashicons-carrot',
		'tardes-divertidas' => 'dashicons-palmtree',
	];

	/**
	 * Default content configuration per category.
	 *
	 * @since  1.49.2
	 * @var array
	 */
	const DEFAULTS = [
		'transporte' => [
			'activo' => true, 'titulo' => '', 'contido' => '',
			'icono' => 'dashicons-car', 'documentos' => [], 'enlaces' => [], 'orden' => 1,
		],
		'libros' => [
			'activo' => true, 'titulo' => '', 'contido' => '',
			'icono' => 'dashicons-book', 'documentos' => [], 'enlaces' => [], 'items' => [], 'orden' => 2,
		],
		'bos-dias' => [
			'activo' => true, 'titulo' => '', 'contido' => '',
			'icono' => 'dashicons-sun', 'documentos' => [], 'enlaces' => [], 'orden' => 3,
		],
		'comedor' => [
			'activo' => true, 'titulo' => '', 'contido' => '',
			'icono' => 'dashicons-carrot', 'documentos' => [], 'enlaces' => [], 'items' => [], 'orden' => 4,
		],
		'tardes-divertidas' => [
			'activo' => true, 'titulo' => '', 'contido' => '',
			'icono' => 'dashicons-palmtree', 'documentos' => [], 'enlaces' => [], 'orden' => 5,
		],
	];

	/**
	 * Returns the default content configuration.
	 *
	 * @since  1.49.2
	 * @return array
	 */
	public static function contenido_admin_defaults(): array {
		return self::DEFAULTS;
	}

	/**
	 * Gets the content configuration.
	 *
	 * @since  1.49.2
	 * @param  string|null $categoria Optional. Specific category to retrieve.
	 * @return array
	 */
	public static function contenido_admin( ?string $categoria = null ): array {
		$config = get_option( self::OPTION_CONTENIDO_ADMIN, null );

		if ( ! is_array( $config ) || empty( $config ) ) {
			$config = self::contenido_admin_defaults();
		}

		if ( $categoria ) {
			return isset( $config[ $categoria ] ) ? $config[ $categoria ] : [];
		}

		return $config;
	}

	/**
	 * Updates the content configuration for a specific category.
	 *
	 * @since  1.49.2
	 * @param  string $categoria Category key.
	 * @param  array  $data      Data to merge.
	 * @return bool
	 */
	public static function update_contenido_admin( string $categoria, array $data ): bool {
		if ( ! in_array( $categoria, self::CATEGORIAS_VALIDAS, true ) ) {
			return false;
		}

		$config    = self::contenido_admin();
		$current   = isset( $config[ $categoria ] ) ? $config[ $categoria ] : self::DEFAULTS[ $categoria ];
		$defaults  = self::DEFAULTS[ $categoria ];
		$validKeys = array_keys( $defaults );

		// Filter data to only valid keys (fail-closed: ignore unknown fields).
		$filteredData = array_intersect_key( $data, array_flip( $validKeys ) );

		// Sanitize string fields.
		if ( isset( $filteredData['titulo'] ) ) {
			$filteredData['titulo'] = trim( sanitize_text_field( wp_unslash( $filteredData['titulo'] ) ) );
		}
		if ( isset( $filteredData['icono'] ) ) {
			$filteredData['icono'] = sanitize_key( wp_unslash( $filteredData['icono'] ) );
		}

		// Sanitize items array (for libros/comedor).
		if ( isset( $filteredData['items'] ) && is_array( $filteredData['items'] ) ) {
			$filteredData['items'] = self::sanitize_items( $filteredData['items'], $categoria );
		}

		// Sanitize documents array.
		if ( isset( $filteredData['documentos'] ) && is_array( $filteredData['documentos'] ) ) {
			$filteredData['documentos'] = self::sanitize_documentos( $filteredData['documentos'] );
		}

		// Sanitize links array.
		if ( isset( $filteredData['enlaces'] ) && is_array( $filteredData['enlaces'] ) ) {
			$filteredData['enlaces'] = self::sanitize_enlaces( $filteredData['enlaces'] );
		}

		$config[ $categoria ] = array_merge( $current, $filteredData );

		return update_option( self::OPTION_CONTENIDO_ADMIN, $config );
	}

	/**
	 * Sanitizes documents array (Media Library attachments).
	 *
	 * @since  1.49.2
	 * @param  array $documentos Raw documents array.
	 * @return array
	 */
	private static function sanitize_documentos( array $documentos ): array {
		$sanitized = [];
		foreach ( $documentos as $doc ) {
			if ( ! is_array( $doc ) ) {
				continue;
			}
			$id = isset( $doc['id'] ) ? absint( wp_unslash( $doc['id'] ) ) : 0;
			if ( $id <= 0 ) {
				continue;
			}
			$sanitized[] = [
				'id'    => $id,
				'url'   => isset( $doc['url'] ) ? esc_url_raw( wp_unslash( $doc['url'] ) ) : '',
				'title' => isset( $doc['title'] ) ? sanitize_text_field( wp_unslash( $doc['title'] ) ) : '',
			];
		}
		return array_values( $sanitized );
	}

	/**
	 * Sanitizes links array.
	 *
	 * @since  1.49.2
	 * @param  array $enlaces Raw links array.
	 * @return array
	 */
	private static function sanitize_enlaces( array $enlaces ): array {
		$sanitized = [];
		foreach ( $enlaces as $link ) {
			if ( ! is_array( $link ) ) {
				continue;
			}
			$url = isset( $link['url'] ) ? esc_url_raw( wp_unslash( $link['url'] ) ) : '';
			if ( '' === $url ) {
				continue;
			}
			$sanitized[] = [
				'title' => isset( $link['title'] ) ? sanitize_text_field( wp_unslash( $link['title'] ) ) : '',
				'url'   => $url,
			];
		}
		return array_values( $sanitized );
	}

	/**
	 * Sanitizes an array of structured items.
	 *
	 * @since  1.49.2
	 * @param  array  $items     Raw items array.
	 * @param  string $categoria Category key.
	 * @return array
	 */
	private static function sanitize_items( array $items, string $categoria ): array {
		$validKeys = $categoria === 'comedor'
			? [ 'fecha', 'menu', 'alerxenos' ]
			: [ 'curso', 'nivel', 'materia', 'titulo', 'editorial', 'isbn', 'prezo', 'descarga' ];

		$sanitized = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			// Filter to valid keys only.
			$filtered = array_intersect_key( $item, array_flip( $validKeys ) );
			// Sanitize each field.
			foreach ( $filtered as $key => $val ) {
				if ( $key === 'descarga' ) {
					$filtered[ $key ] = esc_url_raw( wp_unslash( $val ) );
				} else {
					$filtered[ $key ] = sanitize_text_field( wp_unslash( $val ) );
				}
			}
			// Merge with defaults to ensure all keys exist.
			$defaults = array_fill_keys( $validKeys, '' );
			$sanitized[] = array_merge( $defaults, $filtered );
		}

		// Re-index array.
		return array_values( $sanitized );
	}

	/**
	 * Deletes the content configuration.
	 *
	 * @since  1.49.2
	 * @return bool
	 */
	public static function delete_contenido_admin(): bool {
		return delete_option( self::OPTION_CONTENIDO_ADMIN );
	}
}
