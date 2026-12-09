<?php
/**
 * Self-hosted update integration.
 *
 * anpa-socios is distributed from a PUBLIC GitHub repo
 * (anpaventin/wp-anpa-socios). GitHub is not a VCS provider natively wired
 * into plugin-update-checker's simple mode here, so we use PUC's host-agnostic
 * *self-hosted metadata* mode: the plugin fetches a plain `details.json` (raw
 * from the repo) and that JSON's `download_url` points at the release asset ZIP.
 *
 * The repo is public, so no authentication token is required. The metadata URL
 * can still be overridden per install via the ANPA_SOCIOS_UPDATE_URL constant
 * in wp-config.php (e.g. to point at a fork or mirror).
 *
 * @since  1.24.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ANPA_Socios_Updater {

	/**
	 * Default metadata URL: raw details.json on the public repo's main branch.
	 * Overridable via the ANPA_SOCIOS_UPDATE_URL constant (wp-config.php).
	 *
	 * @var string
	 */
	const METADATA_URL = 'https://raw.githubusercontent.com/anpaventin/wp-anpa-socios/main/details.json';

	/**
	 * Prerelease (beta) channel metadata URL. Only used when the install opts
	 * in via Axustes xerais → Estado e actualizacións (ANPA_Socios_Config::use_prereleases()).
	 *
	 * @var string
	 */
	const PRERELEASE_METADATA_URL = 'https://raw.githubusercontent.com/anpaventin/wp-anpa-socios/main/details-prerelease.json';

	/**
	 * Public repository URL (for the admin "update source" link).
	 *
	 * @var string
	 */
	const REPO_URL = 'https://github.com/anpaventin/wp-anpa-socios';

	/**
	 * Only release assets under this prefix are accepted as update packages
	 * (unless ANPA_SOCIOS_UPDATE_URL overrides the metadata source).
	 *
	 * @since 1.102.0
	 * @var string
	 */
	const DOWNLOAD_PREFIX = 'https://github.com/anpaventin/wp-anpa-socios/releases/download/';

	/**
	 * Plugin folder slug (must match the installed directory name).
	 *
	 * @var string
	 */
	const SLUG = 'anpa-socios';

	/**
	 * Builds the update checker. Safe to call once during bootstrap.
	 *
	 * @return void
	 */
	public static function init(): void {
		$inc = ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/plugin-update-checker/plugin-update-checker.php';
		if ( ! is_readable( $inc ) ) {
			return; // Library not vendored — fail silently, never break the site.
		}
		require_once $inc;

		$factory = '\YahnisElsts\PluginUpdateChecker\v5\PucFactory';
		if ( ! class_exists( $factory ) ) {
			$factory = '\YahnisElsts\PluginUpdateChecker\v5p7\PucFactory';
			if ( ! class_exists( $factory ) ) {
				return;
			}
		}

		// Channel resolution (highest priority first):
		//   1. ANPA_SOCIOS_UPDATE_URL constant (wp-config.php) — full override.
		//   2. Prerelease channel when the admin opted in (Axustes xerais → Estado e actualizacións).
		//   3. Stable channel (default) — production installs stay here.
		$override = defined( 'ANPA_SOCIOS_UPDATE_URL' ) && ANPA_SOCIOS_UPDATE_URL;
		if ( $override ) {
			$url = (string) ANPA_SOCIOS_UPDATE_URL;
		} elseif ( class_exists( 'ANPA_Socios_Config' ) && ANPA_Socios_Config::use_prereleases() ) {
			$url = self::PRERELEASE_METADATA_URL;
		} else {
			$url = self::METADATA_URL;
		}

		call_user_func( array( $factory, 'buildUpdateChecker' ), $url, ANPA_SOCIOS_PLUGIN_FILE, self::SLUG );

		// Pin the download source: the metadata JSON is fetched from the repo, but
		// its download_url is only trusted when it points at this repo's GitHub
		// release assets. An operator-chosen ANPA_SOCIOS_UPDATE_URL (fork or
		// mirror) is an explicit decision, so the pin is skipped then.
		if ( ! $override ) {
			add_filter( 'puc_request_info_result-' . self::SLUG, array( __CLASS__, 'pin_download_url' ), 10, 2 );
		}
		// 1.128.0: the sha256 the details JSON publishes for the package (when it does)
		// is remembered at check time and verified when WordPress downloads the zip.
		add_filter( 'puc_request_info_result-' . self::SLUG, array( __CLASS__, 'remember_download_sha256' ), 11, 2 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'verify_download' ), 10, 4 );

		// 1.63.1: the library ships Spanish but no Galician, so the «Check for
		// updates» link and its result notice on the Plugins screen stayed in
		// English on a gl_ES site. Label them in the plugin's own language (the
		// es_ES catalogue translates them for Spanish sites).
		add_filter( 'puc_manual_check_link-' . self::SLUG, array( __CLASS__, 'manual_check_link_text' ) );
		add_filter( 'puc_manual_check_message-' . self::SLUG, array( __CLASS__, 'manual_check_message' ), 10, 2 );
	}

	/**
	 * Drops the update info when its download_url is not an allowed release asset.
	 *
	 * Hooked on the library's `puc_request_info_result-{slug}` filter, which
	 * feeds both the update check and the «View details» popup. Returning null
	 * means «no update available».
	 *
	 * @since  1.102.0
	 * @param  object|null $info   Library PluginInfo, or null.
	 * @param  mixed       $result Raw HTTP result (unused).
	 * @return object|null
	 */
	public static function pin_download_url( $info, $result = null ) {
		unset( $result );
		if ( ! is_object( $info ) ) {
			return $info;
		}
		$download = isset( $info->download_url ) ? (string) $info->download_url : '';

		return self::is_allowed_download_url( $download ) ? $info : null;
	}

	/**
	 * Option that remembers the published sha256 of the package of the update on offer.
	 *
	 * @since 1.128.0
	 * @var string
	 */
	const SHA256_OPTION = 'anpa_socios_update_sha256';

	/**
	 * Remembers `download_sha256` of the details JSON together with the package URL it
	 * belongs to (the library's own update record drops unknown fields, and the download
	 * happens in another request than the check). A JSON without the field clears it,
	 * so the update is refused at download time (1.132.0). Hooked after pin_download_url().
	 *
	 * @since  1.128.0
	 * @param  object|null $info   Library PluginInfo, or null.
	 * @param  mixed       $result Raw HTTP result (unused).
	 * @return object|null The same info, untouched.
	 */
	public static function remember_download_sha256( $info, $result = null ) {
		unset( $result );
		if ( ! is_object( $info ) ) {
			return $info;
		}
		$sha = isset( $info->download_sha256 ) ? strtolower( trim( (string) $info->download_sha256 ) ) : '';
		if ( ! isset( $info->download_url ) ) {
			delete_option( self::SHA256_OPTION );
			return $info;
		}
		// An empty sha is stored too (verify_download() refuses it) so the refusal log names the version.
		update_option( self::SHA256_OPTION, array( 'url' => (string) $info->download_url, 'sha256' => $sha, 'version' => isset( $info->version ) ? (string) $info->version : '' ), false );

		return $info;
	}

	/**
	 * `upgrader_pre_download`: for the package of THIS plugin, downloads it, compares it
	 * with the sha256 the details JSON published and refuses the update (nothing is
	 * installed, a line goes to the error log) when the JSON published none, when the
	 * package is not the one announced, or when the download does not match. Packages of
	 * other plugins and local files (manual zip upload) go through untouched.
	 *
	 * @since  1.128.0
	 * @param  mixed $reply      False, or what an earlier filter answered.
	 * @param  mixed $package    Package URL.
	 * @param  mixed $upgrader   WP_Upgrader (unused).
	 * @param  mixed $hook_extra Upgrade context; `plugin` is the basename on plugin updates.
	 * @return mixed `$reply`, the path of the verified file, or a WP_Error.
	 */
	public static function verify_download( $reply, $package = '', $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		if ( false !== $reply || ! is_string( $package ) || '' === $package || ! self::is_our_package( $package, $hook_extra ) ) {
			return $reply;
		}
		$known = get_option( self::SHA256_OPTION, array() );
		$known = is_array( $known ) ? $known : array();
		if ( '' === (string) ( $known['sha256'] ?? '' ) ) {
			return self::refuse( 'sen_pegada', $known, $package, __( 'A actualización non ten publicada a pegada (SHA-256), así que non se instalou nada. Téntao de novo máis tarde ou instala a versión á man.', 'anpa-socios' ) );
		}
		if ( ( $known['url'] ?? '' ) !== $package ) {
			return self::refuse( 'url_distinta', $known, $package, __( 'A descarga da actualización non é a que anunciou o proxecto, así que non se instalou nada. Téntao de novo máis tarde ou instala a versión á man.', 'anpa-socios' ) );
		}
		$expected = (string) $known['sha256'];
		$file     = download_url( $package );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $expected ) || ! hash_equals( $expected, (string) hash_file( 'sha256', (string) $file ) ) ) {
			wp_delete_file( (string) $file );
			return self::refuse( 'pegada_non_coincide', $known, $package, __( 'A descarga da actualización non coincide coa pegada (SHA-256) que publicou o proxecto, así que non se instalou nada. Téntao de novo máis tarde ou instala a versión á man.', 'anpa-socios' ) );
		}

		return $file;
	}

	/**
	 * Whether a package being downloaded is this plugin's: a plugin update of this slug,
	 * or a URL under this repo's release assets (the same rule pin_download_url() applies).
	 *
	 * @param  string $package    Package URL or local path.
	 * @param  mixed  $hook_extra Upgrade context.
	 * @return bool
	 */
	private static function is_our_package( string $package, $hook_extra ): bool {
		$plugin = is_array( $hook_extra ) ? (string) ( $hook_extra['plugin'] ?? '' ) : '';

		return 0 === strpos( $plugin, self::SLUG . '/' ) || self::is_allowed_download_url( $package );
	}

	/**
	 * Logs a refusal (reason, version, URL without query or credentials) and builds the error.
	 *
	 * @param  string $reason  Short reason code.
	 * @param  array  $known   Remembered update record.
	 * @param  string $package Package URL.
	 * @param  string $message Galician message for the admin.
	 * @return WP_Error
	 */
	private static function refuse( string $reason, array $known, string $package, string $message ): WP_Error {
		$parts = parse_url( $package );
		$url   = is_array( $parts ) && isset( $parts['host'] ) ? ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( $parts['path'] ?? '' ) : '(non é unha URL)';
		error_log( sprintf( '[anpa-socios] Actualización refusada (%s): versión %s, paquete %s', $reason, (string) ( $known['version'] ?? '?' ), $url ) );

		return new WP_Error( 'anpa_update_sha256', $message );
	}

	/**
	 * Whether a download URL points at this repo's GitHub release assets.
	 *
	 * Pure: a strict prefix match plus rejection of path traversal, backslashes,
	 * whitespace/control characters, credentials, queries and fragments.
	 *
	 * @since  1.102.0
	 * @param  string $url Candidate download URL.
	 * @return bool
	 */
	public static function is_allowed_download_url( string $url ): bool {
		if ( 0 !== strpos( $url, self::DOWNLOAD_PREFIX ) || strlen( $url ) <= strlen( self::DOWNLOAD_PREFIX ) ) {
			return false;
		}
		if ( false !== strpos( $url, '..' ) || 1 === preg_match( '/[\\\\\s\x00-\x1f\x7f@?#%]/', $url ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Text of the manual «Check for updates» link in the plugin row.
	 *
	 * @since  1.63.1
	 * @return string
	 */
	public static function manual_check_link_text(): string {
		return __( 'Comprobar actualizacións', 'anpa-socios' );
	}

	/**
	 * Result notice after a manual check (statuses defined by the library).
	 *
	 * @since  1.63.1
	 * @param  string $message Library message (already escaped).
	 * @param  string $status  'no_update' | 'update_available' | 'error' | other.
	 * @return string
	 */
	public static function manual_check_message( $message, $status ): string {
		switch ( (string) $status ) {
			case 'no_update':
				return esc_html__( 'ANPA Socios está actualizado: non hai ningunha versión nova.', 'anpa-socios' );
			case 'update_available':
				return esc_html__( 'Hai unha nova versión de ANPA Socios dispoñible. Actualízao desde esta mesma páxina de Plugins.', 'anpa-socios' );
			case 'error':
				return esc_html__( 'Non se puido comprobar se hai actualizacións de ANPA Socios. Téntao de novo nuns minutos.', 'anpa-socios' );
			default:
				return (string) $message;
		}
	}
}
