<?php
/**
 * 1.114.0: the «embedded» mode of the plugin's admin screens (the rules are
 * in ANPA_Socios_Incrustado).
 *
 * With `anpa_incrustado=1` a screen of the plugin is printed as always but
 * without the admin menu, the toolbar, the footer and the top tabs, so the
 * setup wizard can show it in a floating window. Nothing else changes: the
 * same capability, the same forms, the same nonces and handlers. The flag is
 * kept on the redirect that follows a save (wp_redirect), and inside the
 * window the links to other screens of the plugin keep it too; any other
 * link opens in a new tab.
 *
 * @since   1.114.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks of the embedded mode.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Incrustado_Page {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_redirect', array( __CLASS__, 'manter_na_redireccion' ), 20 );
		add_action( 'admin_head', array( __CLASS__, 'estilos' ) );
		add_action( 'admin_footer', array( __CLASS__, 'script' ) );
	}

	/**
	 * Whether this request is a plugin screen shown embedded.
	 *
	 * @return bool
	 */
	public static function activo(): bool {
		global $pagenow;
		if ( ! is_admin() || 'admin.php' !== (string) $pagenow ) {
			return false;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only presentation flag.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$raw  = isset( $_GET[ ANPA_Socios_Incrustado::PARAM ] ) && is_string( $_GET[ ANPA_Socios_Incrustado::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ ANPA_Socios_Incrustado::PARAM ] ) ) : '';
		// phpcs:enable

		return 1 === preg_match( ANPA_Socios_Incrustado::PATRON_PAGE, $page ) && ANPA_Socios_Incrustado::pedido( $raw );
	}

	/**
	 * wp_redirect: a form saved from an embedded screen goes back embedded.
	 *
	 * @param  mixed $location Redirect target.
	 * @return mixed
	 */
	public static function manter_na_redireccion( $location ) {
		if ( ! is_string( $location ) || ! is_admin() ) {
			return $location;
		}
		$referer = wp_get_raw_referer();

		return ANPA_Socios_Incrustado::manter( $location, is_string( $referer ) ? $referer : '', admin_url( '' ) );
	}

	/**
	 * admin_head: without the admin around the screen.
	 *
	 * @return void
	 */
	public static function estilos(): void {
		if ( ! self::activo() ) {
			return;
		}
		echo '<style id="anpa-incrustado">
			html.wp-toolbar { padding-top: 0 !important; }
			#wpadminbar, #adminmenumain, #adminmenuback, #adminmenuwrap, #wpfooter, #screen-meta, #screen-meta-links,
			.update-nag, .anpa-asistente-aviso, .anpa-cfg > .nav-tab-wrapper { display: none !important; }
			#wpcontent, #wpfooter { margin-left: 0 !important; }
			#wpcontent { padding-left: 16px !important; padding-right: 16px; }
			#wpbody-content { padding-bottom: 24px !important; }
			.wrap { margin-top: 8px; }
		</style>';
	}

	/**
	 * admin_footer: inside the window, links to the plugin's screens stay
	 * embedded and any other link opens in a new tab.
	 *
	 * @return void
	 */
	public static function script(): void {
		if ( ! self::activo() ) {
			return;
		}
		$param = ANPA_Socios_Incrustado::PARAM;
		echo "<script>(function(){var P='" . esc_js( $param ) . "',R=/^anpa-socios(-[a-z0-9-]+)?$/;document.addEventListener('click',function(ev){var a=ev.target&&ev.target.closest?ev.target.closest('a[href]'):null;if(!a||a.target||(a.getAttribute('href')||'').charAt(0)==='#'){return;}var u;try{u=new URL(a.href,location.href);}catch(e){return;}if(u.origin===location.origin&&/\\/wp-admin\\/admin\\.php$/.test(u.pathname)&&R.test(u.searchParams.get('page')||'')){u.searchParams.set(P,'1');a.href=u.toString();return;}a.target='_blank';a.rel='noopener noreferrer';},true);})();</script>";
	}
}
