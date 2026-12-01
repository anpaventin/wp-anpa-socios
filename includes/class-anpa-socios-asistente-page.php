<?php
/**
 * 1.113.0: the setup wizard («asistente de configuración»).
 *
 * A hidden admin page (slug SLUG, out of the menu, «Axustes xerais» kept
 * open) that goes through the settings catalogue one step per theme:
 * Asociación, Socios, Correos e avisos, Seguridade e copias, Módulos and one
 * step per module that is on. For each option it shows what it does, its
 * current value and the recommended one with the reason, and offers
 * «Deixar como está» (always the default) or «Aplicar o recomendado» — only
 * for the entries whose catalogue names a setter (`aplicar`), which are the
 * very setters the settings screens use. Everything else (a secret, a file,
 * a form of several fields, a decision with consequences) is shown with its
 * state and a button that opens its own screen in a new tab.
 *
 * - No JavaScript: one POST per step to admin-post (ACCION, capability +
 *   nonce per step), redirect back with only step ids and message keys; the
 *   texts built at run time (what changed, errors) travel in short per-user
 *   transients.
 * - It opens by itself ONLY on a site recorded as brand new at activation
 *   (ao_activar(), before the tables exist), once the banking key setup is
 *   done, and only once. Otherwise it is launched by hand (Axustes xerais →
 *   Estado e actualizacións and Módulos, Axuda). On the plugin's own screens
 *   a discreet notice offers it (dismissal remembered); after an update with
 *   new options, another one offers only those.
 * - It never reads nor shows a secret: the banking key and Telegram are only
 *   «configured / not configured».
 *
 * The rules are pure, in ANPA_Socios_Asistente.
 *
 * @since   1.113.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The setup wizard screen, its handlers, its notice and its entry points.
 *
 * @since 1.113.0
 */
final class ANPA_Socios_Asistente_Page {

	const CAP = 'manage_options';

	/** Hidden admin page. */
	const SLUG = 'anpa-socios-asistente';

	/** admin-post action of a step (nonce: ACCION . '_' . step id). */
	const ACCION = 'anpa_socios_asistente';

	/** admin-post action that dismisses the notice (nonce: the same name). */
	const ACCION_DESCARTAR = 'anpa_socios_asistente_descartar';

	/** admin_menu priority (after «Axustes xerais», 40). */
	const MENU_PRIORITY = 45;

	/** Per-user transient with the changes of the current run (texts). */
	const TRANSIENT_CAMBIOS = 'anpa_socios_asistente_cambios_';

	/** Per-user transient with the errors of the last step (texts). */
	const TRANSIENT_ERROS = 'anpa_socios_asistente_erros_';

	/**
	 * The new entries of this request (built once), or null.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static $novas = null;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), self::MENU_PRIORITY );
		add_action( 'admin_post_' . self::ACCION, array( __CLASS__, 'handle_paso' ) );
		add_action( 'admin_post_' . self::ACCION_DESCARTAR, array( __CLASS__, 'handle_descartar' ) );
		add_action( 'admin_init', array( __CLASS__, 'abrir_so' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_aviso' ) );
	}

	/**
	 * Plugin activation (hooked before the tables are created): records that
	 * the site is brand new — no schema version and no wizard state yet. An
	 * existing site (any earlier version) is never recorded, so nothing is
	 * written for it.
	 *
	 * @return void
	 */
	public static function ao_activar(): void {
		global $wpdb;
		$gardado = get_option( ANPA_Socios_Asistente::OPCION, null );
		$clave   = null !== get_option( ANPA_Socios_Banking_Key::OPTION_PUBKEY, null );
		$socios  = false;
		$taboa   = ANPA_Socios_DB::tabela_socios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off check at activation.
		if ( $taboa === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $taboa ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, no input.
			$socios = null !== $wpdb->get_var( "SELECT 1 FROM {$taboa} LIMIT 1" );
		}
		if ( ! ANPA_Socios_Asistente::instalacion_nova( get_option( ANPA_Socios_DB::VERSION_OPTION, null ), $gardado, $clave, $socios ) ) {
			return;
		}
		$estado         = ANPA_Socios_Asistente::estado( array() );
		$estado['nova'] = true;
		update_option( ANPA_Socios_Asistente::OPCION, $estado, false );
	}

	/**
	 * URL of the wizard.
	 *
	 * @param  string $paso Step id, PASO_FIN or '' (a fresh start at step 1).
	 * @param  string $so   '' or ANPA_Socios_Asistente::SO_NOVAS.
	 * @param  string $msg  Message key or ''.
	 * @return string Unescaped URL.
	 */
	public static function url( string $paso = '', string $so = '', string $msg = '' ): string {
		$args = array( 'page' => self::SLUG );
		if ( '' !== $paso ) {
			$args['paso'] = $paso;
		}
		if ( ANPA_Socios_Asistente::SO_NOVAS === $so ) {
			$args['so'] = $so;
		}
		if ( '' !== $msg ) {
			$args['anpa_msg'] = $msg;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	// ── Menu ───────────────────────────────────────────────────────────

	/**
	 * admin_menu: the page exists but is out of the menu (like the email
	 * templates page).
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		add_submenu_page(
			ANPA_Socios_Admin_Settings::OVERVIEW_SLUG,
			esc_html__( 'Asistente de configuración', 'anpa-socios' ),
			esc_html__( 'Asistente de configuración', 'anpa-socios' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_page' )
		);
		remove_submenu_page( ANPA_Socios_Admin_Settings::OVERVIEW_SLUG, self::SLUG );
		add_filter( 'parent_file', array( __CLASS__, 'menu_pai' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'menu_fillo' ) );
	}

	/**
	 * Whether the current admin request is the wizard page.
	 *
	 * @return bool
	 */
	private static function na_paxina(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET['page'] ) && is_string( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * On the wizard the plugin's menu stays open and the page has a title.
	 *
	 * @param  mixed $parent_file Parent menu slug.
	 * @return mixed
	 */
	public static function menu_pai( $parent_file ) {
		if ( ! self::na_paxina() ) {
			return $parent_file;
		}
		global $title;
		if ( empty( $title ) ) {
			$title = __( 'Asistente de configuración', 'anpa-socios' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the page has no menu entry to take it from.
		}

		return ANPA_Socios_Admin_Settings::OVERVIEW_SLUG;
	}

	/**
	 * On the wizard «Axustes xerais» is the highlighted entry.
	 *
	 * @param  mixed $submenu_file Submenu slug.
	 * @return mixed
	 */
	public static function menu_fillo( $submenu_file ) {
		return self::na_paxina() ? ANPA_Socios_Admin_Settings::SETTINGS_SLUG : $submenu_file;
	}

	// ── When it is offered ─────────────────────────────────────────────

	/**
	 * admin_init: on a brand-new site, the first plugin screen opened after
	 * the banking key setup goes to the wizard (once: opening it is recorded
	 * before the redirect).
	 *
	 * @return void
	 */
	public static function abrir_so(): void {
		global $pagenow;
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] || ! current_user_can( self::CAP ) ) {
			return;
		}
		$page = self::page_actual();
		if ( self::SLUG === $page || ! ANPA_Socios_Asistente::pantalla_do_plugin( (string) $pagenow, $page ) ) {
			return;
		}
		if ( ! ANPA_Socios_Modulos::debe_amosarse_asistente() ) {
			return;
		}
		self::gardar_estado( ANPA_Socios_Asistente::abrir( ANPA_Socios_Modulos::estado_asistente() ) );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * The `page` query arg of the request.
	 *
	 * @return string
	 */
	private static function page_actual(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	}

	/**
	 * The notice that would show now ('' = none), see ANPA_Socios_Asistente::aviso().
	 *
	 * @return string
	 */
	public static function aviso_actual(): string {
		$setup = ANPA_Socios_Banking_Key::is_configured();
		if ( ! $setup ) {
			return '';
		}
		$estado = ANPA_Socios_Modulos::estado_asistente();
		$novas  = array();
		// Nothing can be new when it was finished at this very version: the
		// catalogue is built only after an update, and once per request.
		if ( $estado['feito'] && ( ! defined( 'ANPA_SOCIOS_VERSION' ) || ANPA_SOCIOS_VERSION !== $estado['version'] ) ) {
			if ( null === self::$novas ) {
				self::$novas = ANPA_Socios_Asistente::novas( ANPA_Socios_Asistente::entradas( ANPA_Socios_Modulos::pasos_asistente() ), $estado['version'] );
			}
			$novas = self::$novas;
		}

		return ANPA_Socios_Asistente::aviso( $estado, $setup, $novas );
	}

	/**
	 * admin_notices: the discreet notice, only on the plugin's own screens
	 * (never on the wizard itself), with «Non amosar máis» (remembered).
	 *
	 * @return void
	 */
	public static function render_aviso(): void {
		global $pagenow;
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$page = self::page_actual();
		if ( self::SLUG === $page || ! ANPA_Socios_Asistente::pantalla_do_plugin( (string) $pagenow, $page ) ) {
			return;
		}
		$aviso = self::aviso_actual();
		if ( '' === $aviso ) {
			return;
		}
		$novas = ANPA_Socios_Asistente::AVISO_REVISAR !== $aviso;
		echo '<div class="notice notice-info anpa-asistente-aviso">';
		echo '<p>' . esc_html(
			$novas
				? __( 'A última actualización trouxo opcións novas. O asistente de configuración pode repasar só esas, cun valor recomendado para cada unha.', 'anpa-socios' )
				: __( 'Hai un asistente que repasa a configuración paso a paso e recomenda un valor para cada opción. Non cambia nada sen que o escollas.', 'anpa-socios' )
		) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 .6em">';
		echo '<a class="button button-primary" href="' . esc_url( self::url( '', $novas ? ANPA_Socios_Asistente::SO_NOVAS : '' ) ) . '">' . esc_html( $novas ? __( 'Repasar as opcións novas', 'anpa-socios' ) : __( 'Abrir o asistente', 'anpa-socios' ) ) . '</a> ';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACCION_DESCARTAR ) . '">';
		echo '<input type="hidden" name="volver" value="' . esc_attr( $page ) . '">';
		wp_nonce_field( self::ACCION_DESCARTAR );
		echo '<button type="submit" class="button">' . esc_html__( 'Non amosar máis este aviso', 'anpa-socios' ) . '</button>';
		echo '</form></div>';
	}

	/**
	 * admin-post: dismisses the notice that shows now (computed here, never
	 * taken from the request) and goes back to the screen it was on.
	 *
	 * @return void
	 */
	public static function handle_descartar(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		check_admin_referer( self::ACCION_DESCARTAR );
		$aviso = self::aviso_actual();
		if ( '' !== $aviso ) {
			self::gardar_estado( ANPA_Socios_Asistente::descartar( ANPA_Socios_Modulos::estado_asistente(), $aviso ) );
		}
		$volver = isset( $_POST['volver'] ) && is_string( $_POST['volver'] ) ? sanitize_key( wp_unslash( $_POST['volver'] ) ) : '';
		if ( ! ANPA_Socios_Asistente::pantalla_do_plugin( 'admin.php', $volver ) || self::SLUG === $volver ) {
			$volver = ANPA_Socios_Admin_Settings::SETTINGS_SLUG;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . $volver ) );
		exit;
	}

	// ── State and steps ────────────────────────────────────────────────

	/**
	 * Stores the wizard state (only when it changes).
	 *
	 * @param  array<string,mixed> $estado State.
	 * @return void
	 */
	private static function gardar_estado( array $estado ): void {
		$estado = ANPA_Socios_Asistente::estado( $estado );
		if ( $estado === ANPA_Socios_Modulos::estado_asistente() && is_array( get_option( ANPA_Socios_Asistente::OPCION, null ) ) ) {
			return;
		}
		update_option( ANPA_Socios_Asistente::OPCION, $estado, false );
	}

	/**
	 * The mode of the request ('' or SO_NOVAS).
	 *
	 * @param  mixed $raw Raw value.
	 * @return string
	 */
	private static function so( $raw ): string {
		return is_string( $raw ) && ANPA_Socios_Asistente::SO_NOVAS === sanitize_key( wp_unslash( $raw ) ) ? ANPA_Socios_Asistente::SO_NOVAS : '';
	}

	/**
	 * The steps of this run with the current values (only the new options in
	 * SO_NOVAS mode).
	 *
	 * @param  string $so Mode.
	 * @return array<int,array<string,mixed>>
	 */
	private static function pasos( string $so ): array {
		$pasos = ANPA_Socios_Modulos::pasos_asistente();
		if ( ANPA_Socios_Asistente::SO_NOVAS === $so ) {
			$pasos = ANPA_Socios_Asistente::filtrar_novas( $pasos, ANPA_Socios_Modulos::estado_asistente()['version'] );
		}

		return $pasos;
	}

	/**
	 * Email of the signed-in admin (audit actor).
	 *
	 * @return string
	 */
	private static function actor(): string {
		$u = wp_get_current_user();

		return ( $u instanceof WP_User ) ? strtolower( (string) $u->user_email ) : '';
	}

	/**
	 * The changes of this run (texts).
	 *
	 * @return array<int,array<string,string>>
	 */
	private static function cambios(): array {
		$c = get_transient( self::TRANSIENT_CAMBIOS . get_current_user_id() );

		return is_array( $c ) ? $c : array();
	}

	// ── The page ───────────────────────────────────────────────────────

	/**
	 * The wizard: one step, or the summary (paso=fin). Without `paso` it is
	 * a fresh start: step 1, the changes list emptied, the opening recorded.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation (step ids and message keys).
		$paso_id = isset( $_GET['paso'] ) && is_string( $_GET['paso'] ) ? sanitize_key( wp_unslash( $_GET['paso'] ) ) : '';
		$so      = self::so( $_GET['so'] ?? '' );
		$msg     = isset( $_GET['anpa_msg'] ) && is_string( $_GET['anpa_msg'] ) ? sanitize_key( wp_unslash( $_GET['anpa_msg'] ) ) : '';
		// phpcs:enable

		if ( '' === $paso_id ) {
			delete_transient( self::TRANSIENT_CAMBIOS . get_current_user_id() );
			self::gardar_estado( ANPA_Socios_Asistente::abrir( ANPA_Socios_Modulos::estado_asistente() ) );
		}

		echo '<div class="wrap anpa-asistente">';
		echo self::estilos(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
		echo '<h1>' . esc_html__( 'Asistente de configuración', 'anpa-socios' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Repasa a configuración paso a paso. En cada opción ves que fai, o valor que ten agora e o recomendado co porqué. Non se cambia nada que non escollas: «Deixar como está» vén sempre marcado, e podes saltar calquera paso.', 'anpa-socios' ) . '</p>';
		$estado = ANPA_Socios_Modulos::estado_asistente();
		if ( ANPA_Socios_Asistente::SO_NOVAS === $so ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html(
				'' !== $estado['version']
					/* translators: %s: plugin version */
					? sprintf( __( 'Só as opcións novas desde a versión %s.', 'anpa-socios' ), $estado['version'] )
					: __( 'Só as opcións novas.', 'anpa-socios' )
			) . '</p></div>';
		}
		self::render_mensaxe( $msg );

		$pasos = self::pasos( $so );
		if ( ANPA_Socios_Asistente::PASO_FIN === $paso_id || array() === $pasos ) {
			self::render_resumo( $pasos, $so, $estado );
		} else {
			self::render_paso( $pasos, ANPA_Socios_Asistente::posicion( $pasos, $paso_id ), $so );
		}
		echo '</div>';
	}

	/**
	 * The notice of the last action (message key in the URL; the errors in
	 * a per-user transient).
	 *
	 * @param  string $msg Message key.
	 * @return void
	 */
	private static function render_mensaxe( string $msg ): void {
		$map = array(
			'gardado'     => array( 'success', __( 'Gardado. Os cambios xa están aplicados.', 'anpa-socios' ) ),
			'sen_cambios' => array( 'info', __( 'Non se cambiou nada neste paso.', 'anpa-socios' ) ),
			'saltado'     => array( 'info', __( 'Paso saltado: non se cambiou nada.', 'anpa-socios' ) ),
			'erro'        => array( 'error', __( 'Algunha opción non se puido gardar:', 'anpa-socios' ) ),
		);
		if ( ! isset( $map[ $msg ] ) ) {
			return;
		}
		echo '<div class="notice notice-' . esc_attr( $map[ $msg ][0] ) . ' inline"><p>' . esc_html( $map[ $msg ][1] ) . '</p>';
		if ( 'erro' === $msg ) {
			$erros = get_transient( self::TRANSIENT_ERROS . get_current_user_id() );
			delete_transient( self::TRANSIENT_ERROS . get_current_user_id() );
			if ( is_array( $erros ) && array() !== $erros ) {
				echo '<ul class="ul-disc">';
				foreach ( $erros as $erro ) {
					echo '<li>' . esc_html( (string) $erro ) . '</li>';
				}
				echo '</ul>';
			}
		}
		echo '</div>';
	}

	/**
	 * The progress list: every step and the summary, the current one marked.
	 *
	 * @param  array<int,array<string,mixed>> $pasos  Steps.
	 * @param  int                            $actual Current number (from 1; total + 1 = the summary).
	 * @return void
	 */
	private static function render_progreso( array $pasos, int $actual ): void {
		echo '<nav class="anpa-asistente-progreso" aria-label="' . esc_attr__( 'Pasos do asistente', 'anpa-socios' ) . '"><ol>';
		$n = 0;
		foreach ( $pasos as $p ) {
			++$n;
			echo '<li' . ( $n === $actual ? ' aria-current="step" class="actual"' : ( $n < $actual ? ' class="feito"' : '' ) ) . '>' . esc_html( (string) $p['grupo'] ) . '</li>';
		}
		echo '<li' . ( $actual > $n ? ' aria-current="step" class="actual"' : '' ) . '>' . esc_html__( 'Resumo', 'anpa-socios' ) . '</li>';
		echo '</ol></nav>';
	}

	/**
	 * One step: its options and the buttons.
	 *
	 * @param  array<int,array<string,mixed>>                                         $pasos Steps.
	 * @param  array{id:string,indice:int,total:int,anterior:string,seguinte:string} $pos   ANPA_Socios_Asistente::posicion().
	 * @param  string                                                                 $so    Mode.
	 * @return void
	 */
	private static function render_paso( array $pasos, array $pos, string $so ): void {
		$paso = ANPA_Socios_Asistente::paso_por_id( $pasos, $pos['id'] );
		if ( null === $paso ) {
			return;
		}
		self::render_progreso( $pasos, $pos['indice'] );
		echo '<p class="anpa-asistente-conta">' . esc_html(
			/* translators: 1: step number, 2: number of steps, 3: step title */
			sprintf( __( 'Paso %1$d de %2$d: %3$s', 'anpa-socios' ), $pos['indice'], $pos['total'], (string) $paso['grupo'] )
		) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACCION ) . '">';
		echo '<input type="hidden" name="paso" value="' . esc_attr( $paso['id'] ) . '">';
		echo '<input type="hidden" name="so" value="' . esc_attr( $so ) . '">';
		wp_nonce_field( self::ACCION . '_' . $paso['id'] );
		echo '<div class="card anpa-asistente-paso">';
		echo '<h2>' . esc_html( (string) $paso['grupo'] ) . '</h2>';
		if ( ANPA_Socios_Asistente::PASO_MODULOS === $paso['id'] ) {
			echo '<p>' . esc_html__( 'Os socios e socias son a base do plugin; cada módulo engade unha parte que a asociación usa ou non. Apagar un módulo non borra os seus datos.', 'anpa-socios' ) . '</p>';
			foreach ( ANPA_Socios_Modulos::todos() as $def ) {
				if ( '' === $def['opcion_activo'] ) {
					echo '<p><strong>' . esc_html( (string) $def['nome'] ) . ':</strong> ' . esc_html__( 'sempre activo.', 'anpa-socios' ) . ' ' . esc_html( (string) $def['descricion'] ) . '</p>';
				}
			}
		}
		$sub = (string) $paso['grupo'];
		foreach ( $paso['entradas'] as $e ) {
			if ( '' !== $paso['modulo'] && (string) $e['grupo'] !== $sub ) {
				$sub = (string) $e['grupo'];
				echo '<h3>' . esc_html( $sub ) . '</h3>';
			}
			self::render_entrada( $e );
		}
		echo '</div>';

		echo '<p class="anpa-asistente-botons">';
		if ( '' !== $pos['anterior'] ) {
			echo '<a class="button" href="' . esc_url( self::url( $pos['anterior'], $so ) ) . '">' . esc_html__( 'Volver', 'anpa-socios' ) . '</a> ';
		}
		echo '<button type="submit" class="button button-primary" name="accion" value="gardar">' . esc_html__( 'Gardar e seguir', 'anpa-socios' ) . '</button> ';
		echo '<button type="submit" class="button" name="accion" value="saltar">' . esc_html__( 'Saltar este paso', 'anpa-socios' ) . '</button>';
		echo '</p></form>';
	}

	/**
	 * One option: what it does, now, recommended and why, and the choice (or
	 * the button that opens its own screen).
	 *
	 * @param  array<string,mixed> $e Valid entry.
	 * @return void
	 */
	private static function render_entrada( array $e ): void {
		$clave = (string) $e['clave'];
		echo '<fieldset class="anpa-asistente-opcion" id="opcion-' . esc_attr( $clave ) . '">';
		echo '<legend>' . esc_html( (string) $e['etiqueta'] ) . '</legend>';
		if ( ! empty( $e['obrigatorio'] ) && ANPA_Socios_Asistente::baleiro( $e['valor'] ) ) {
			echo '<p class="anpa-asistente-falta"><strong>' . esc_html__( 'Obrigatorio:', 'anpa-socios' ) . '</strong> ' . esc_html__( 'aínda sen configurar.', 'anpa-socios' ) . '</p>';
		}
		echo '<p>' . esc_html( (string) $e['axuda'] ) . '</p>';
		echo '<dl class="anpa-asistente-valores">';
		echo '<dt>' . esc_html__( 'Agora', 'anpa-socios' ) . '</dt><dd>' . esc_html( ANPA_Socios_Asistente::texto_valor( $e, $e['valor'] ) ) . '</dd>';
		$rec = ANPA_Socios_Asistente::texto_recomendado( $e );
		if ( '' !== $rec ) {
			echo '<dt>' . esc_html__( 'Recomendado', 'anpa-socios' ) . '</dt><dd><strong>' . esc_html( $rec ) . '.</strong> ' . esc_html( (string) $e['motivo'] ) . '</dd>';
		} else {
			echo '<dt>' . esc_html__( 'Que ter en conta', 'anpa-socios' ) . '</dt><dd>' . esc_html( (string) $e['motivo'] ) . '</dd>';
		}
		echo '</dl>';

		if ( 'aplicar' !== ANPA_Socios_Asistente::modo( $e ) ) {
			echo '<p><a class="button" href="' . esc_url( (string) $e['onde'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Abrir a pantalla onde se cambia', 'anpa-socios' ) . '<span class="screen-reader-text"> ' . esc_html__( '(ábrese nunha pestana nova)', 'anpa-socios' ) . '</span></a></p>';
			echo '<p class="description">' . esc_html__( 'Este axuste cámbiase na súa pantalla: o asistente non o toca.', 'anpa-socios' ) . '</p>';
			echo '</fieldset>';
			return;
		}
		$escollas = ANPA_Socios_Asistente::escollas( $e );
		if ( 1 === count( $escollas ) ) {
			echo '<p class="description">' . esc_html__( 'Xa está como se recomenda: non hai nada que cambiar.', 'anpa-socios' ) . '</p>';
			echo '</fieldset>';
			return;
		}
		$etiquetas = array(
			ANPA_Socios_Asistente::DEIXAR      => __( 'Deixar como está', 'anpa-socios' ),
			/* translators: %s: recommended value */
			ANPA_Socios_Asistente::RECOMENDADO => sprintf( __( 'Aplicar o recomendado (%s)', 'anpa-socios' ), $rec ),
			ANPA_Socios_Asistente::ACTIVAR     => true === $e['recomendado'] ? __( 'Activar o módulo (recomendado)', 'anpa-socios' ) : __( 'Activar o módulo', 'anpa-socios' ),
			ANPA_Socios_Asistente::APAGAR      => __( 'Apagar o módulo', 'anpa-socios' ),
		);
		foreach ( $escollas as $i => $escolla ) {
			$id = 'escolla-' . $clave . '-' . $escolla;
			echo '<p class="anpa-asistente-escolla"><input type="radio" name="escolla[' . esc_attr( $clave ) . ']" id="' . esc_attr( $id ) . '" value="' . esc_attr( $escolla ) . '"' . checked( 0 === $i, true, false ) . '> <label for="' . esc_attr( $id ) . '">' . esc_html( $etiquetas[ $escolla ] ) . '</label></p>';
		}
		echo '</fieldset>';
	}

	/**
	 * The end: what changed in this run, the steps skipped, the mandatory
	 * settings still unset (each with a link to where it is set) and «Rematar».
	 *
	 * @param  array<int,array<string,mixed>> $pasos  Steps (current values).
	 * @param  string                         $so     Mode.
	 * @param  array<string,mixed>            $estado State.
	 * @return void
	 */
	private static function render_resumo( array $pasos, string $so, array $estado ): void {
		$r = ANPA_Socios_Asistente::resumo( ANPA_Socios_Modulos::pasos_asistente(), self::cambios(), $estado['saltados'] );
		self::render_progreso( $pasos, count( $pasos ) + 1 );
		echo '<div class="card anpa-asistente-paso">';
		echo '<h2>' . esc_html__( 'Resumo', 'anpa-socios' ) . '</h2>';
		if ( array() === $pasos ) {
			echo '<p>' . esc_html__( 'Non hai opcións que repasar.', 'anpa-socios' ) . '</p>';
		}
		echo '<h3>' . esc_html__( 'O que se cambiou', 'anpa-socios' ) . '</h3>';
		if ( array() === $r['cambios'] ) {
			echo '<p>' . esc_html__( 'Non se cambiou nada.', 'anpa-socios' ) . '</p>';
		} else {
			echo '<ul class="ul-disc">';
			foreach ( $r['cambios'] as $c ) {
				echo '<li><strong>' . esc_html( $c['etiqueta'] ) . ':</strong> ' . esc_html( $c['antes'] ) . ' → ' . esc_html( $c['despois'] ) . '</li>';
			}
			echo '</ul>';
		}
		if ( array() !== $r['saltados'] ) {
			echo '<h3>' . esc_html__( 'Pasos saltados', 'anpa-socios' ) . '</h3><ul class="ul-disc">';
			foreach ( $r['saltados'] as $s ) {
				echo '<li><a href="' . esc_url( self::url( $s['id'], $so ) ) . '">' . esc_html( $s['grupo'] ) . '</a></li>';
			}
			echo '</ul>';
		}
		echo '<h3>' . esc_html__( 'O obrigatorio que aínda falta', 'anpa-socios' ) . '</h3>';
		if ( array() === $r['pendentes'] ) {
			echo '<p>' . esc_html__( 'Está todo o obrigatorio configurado.', 'anpa-socios' ) . '</p>';
		} else {
			echo '<ul class="ul-disc">';
			foreach ( $r['pendentes'] as $p ) {
				echo '<li><strong>' . esc_html( $p['etiqueta'] ) . '</strong> — <a href="' . esc_url( $p['onde'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Abrir onde se configura', 'anpa-socios' ) . '<span class="screen-reader-text"> ' . esc_html__( '(ábrese nunha pestana nova)', 'anpa-socios' ) . '</span></a></li>';
			}
			echo '</ul>';
		}
		echo '</div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACCION ) . '">';
		echo '<input type="hidden" name="paso" value="' . esc_attr( ANPA_Socios_Asistente::PASO_FIN ) . '">';
		echo '<input type="hidden" name="so" value="' . esc_attr( $so ) . '">';
		wp_nonce_field( self::ACCION . '_' . ANPA_Socios_Asistente::PASO_FIN );
		echo '<p class="anpa-asistente-botons">';
		if ( array() !== $pasos ) {
			$ultimo = end( $pasos );
			echo '<a class="button" href="' . esc_url( self::url( (string) $ultimo['id'], $so ) ) . '">' . esc_html__( 'Volver', 'anpa-socios' ) . '</a> ';
		}
		echo '<button type="submit" class="button button-primary" name="accion" value="rematar">' . esc_html__( 'Rematar', 'anpa-socios' ) . '</button>';
		echo '</p></form>';
	}

	// ── Handlers ───────────────────────────────────────────────────────

	/**
	 * admin-post: one step. «gardar» applies the options where «Aplicar o
	 * recomendado» (or, for a module, «Activar»/«Apagar») was chosen, through
	 * ANPA_Socios_Modulos::aplicar_entrada() — the same setters as the
	 * settings screens — with the value taken from the catalogue; «saltar»
	 * records the step and changes nothing; «rematar» (the summary) stores the
	 * version. Back with only a step id and a message key in the URL.
	 *
	 * @return void
	 */
	public static function handle_paso(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		$id = isset( $_POST['paso'] ) && is_string( $_POST['paso'] ) ? sanitize_key( wp_unslash( $_POST['paso'] ) ) : '';
		check_admin_referer( self::ACCION . '_' . $id );
		$so     = self::so( $_POST['so'] ?? '' );
		$accion = isset( $_POST['accion'] ) && is_string( $_POST['accion'] ) ? sanitize_key( wp_unslash( $_POST['accion'] ) ) : '';
		$estado = ANPA_Socios_Modulos::estado_asistente();
		$uid    = get_current_user_id();

		if ( ANPA_Socios_Asistente::PASO_FIN === $id ) {
			if ( 'rematar' !== $accion ) {
				self::volver( self::url( ANPA_Socios_Asistente::PASO_FIN, $so ) );
			}
			self::gardar_estado( ANPA_Socios_Asistente::rematar( $estado, defined( 'ANPA_SOCIOS_VERSION' ) ? ANPA_SOCIOS_VERSION : '' ) );
			delete_transient( self::TRANSIENT_CAMBIOS . $uid );
			self::volver( add_query_arg( array( 'tab' => 'estado', 'anpa_msg' => 'asistente_rematado' ), admin_url( 'admin.php?page=' . ANPA_Socios_Admin_Settings::SETTINGS_SLUG ) ) );
		}

		$pasos_agora = self::pasos( $so );
		$paso        = ANPA_Socios_Asistente::paso_por_id( $pasos_agora, $id );
		if ( null === $paso ) {
			// The step went away (e.g. its module was turned off elsewhere): the
			// first step by its id (or the summary), never a fresh start that
			// would empty the list of changes.
			$primeiro = ANPA_Socios_Asistente::posicion( $pasos_agora, '' )['id'];
			self::volver( self::url( '' !== $primeiro ? $primeiro : ANPA_Socios_Asistente::PASO_FIN, $so ) );
		}
		$msg = 'saltado';
		if ( 'saltar' === $accion ) {
			self::gardar_estado( ANPA_Socios_Asistente::saltar( $estado, $id ) );
		} else {
			$escollas = isset( $_POST['escolla'] ) && is_array( $_POST['escolla'] ) ? wp_unslash( $_POST['escolla'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is compared with the entry's own choices.
			$cambios  = self::cambios();
			$erros    = array();
			$feitos   = 0;
			foreach ( $paso['entradas'] as $e ) {
				$raw   = isset( $escollas[ $e['clave'] ] ) && is_string( $escollas[ $e['clave'] ] ) ? sanitize_key( $escollas[ $e['clave'] ] ) : ANPA_Socios_Asistente::DEIXAR;
				$valor = ANPA_Socios_Asistente::valor_escollido( $e, $raw );
				if ( null === $valor ) {
					continue;
				}
				$r = ANPA_Socios_Modulos::aplicar_entrada( $e, $valor, self::actor() );
				if ( true === $r ) {
					++$feitos;
					$cambios[] = array(
						'etiqueta' => (string) $e['etiqueta'],
						'antes'    => ANPA_Socios_Asistente::texto_valor( $e, $e['valor'] ),
						'despois'  => ANPA_Socios_Asistente::texto_valor( $e, $valor ),
					);
				} else {
					$erros[] = (string) $e['etiqueta'] . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : (string) $r );
				}
			}
			set_transient( self::TRANSIENT_CAMBIOS . $uid, $cambios, HOUR_IN_SECONDS );
			self::gardar_estado( ANPA_Socios_Asistente::gardado( ANPA_Socios_Modulos::estado_asistente(), $id ) );
			if ( array() !== $erros ) {
				set_transient( self::TRANSIENT_ERROS . $uid, $erros, 5 * MINUTE_IN_SECONDS );
				self::volver( self::url( $id, $so, 'erro' ) );
			}
			$msg = $feitos > 0 ? 'gardado' : 'sen_cambios';
		}
		// The steps again: turning a module on in «Módulos» adds its own step next.
		$pasos = self::pasos( $so );
		$pos   = ANPA_Socios_Asistente::posicion( $pasos, $id );
		$seg   = $pos['id'] === $id ? $pos['seguinte'] : ANPA_Socios_Asistente::PASO_FIN;
		self::volver( self::url( $seg, $so, $msg ) );
	}

	/**
	 * Redirect and stop.
	 *
	 * @param  string $url Unescaped URL.
	 * @return void
	 */
	private static function volver( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}

	// ── Entry points ───────────────────────────────────────────────────

	/**
	 * Notices of Axustes xerais, for ANPA_Socios_Admin_Settings::render_flash().
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function avisos(): array {
		return array(
			'asistente_rematado' => array( 'success', __( 'Asistente rematado. Podes lanzalo de novo cando queiras dende esta pestana ou dende Módulos.', 'anpa-socios' ) ),
		);
	}

	/**
	 * The block of Axustes xerais → Estado e actualizacións.
	 *
	 * @return void
	 */
	public static function render_bloque(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$estado = ANPA_Socios_Modulos::estado_asistente();
		echo '<h2>' . esc_html__( 'Asistente de configuración', 'anpa-socios' ) . '</h2>';
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'Repasa a configuración paso a paso: en cada opción di que fai, o valor que ten agora e o recomendado co porqué. Non cambia nada sen que o escollas.', 'anpa-socios' ) . '</p>';
		echo '<p>' . esc_html(
			$estado['feito'] && '' !== $estado['version']
				/* translators: %s: plugin version */
				? sprintf( __( 'Rematouse por última vez coa versión %s.', 'anpa-socios' ), $estado['version'] )
				: __( 'Aínda non se rematou nunca.', 'anpa-socios' )
		) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Lanzar o asistente', 'anpa-socios' ) . '</a></p>';
	}

	/**
	 * The little CSS the wizard needs (WordPress admin styles do the rest).
	 *
	 * @return string
	 */
	private static function estilos(): string {
		return '<style>
			.anpa-asistente .card.anpa-asistente-paso { max-width: 860px; padding: .4em 1.4em 1em; }
			.anpa-asistente-progreso ol { display: flex; flex-wrap: wrap; gap: .3em .6em; margin: 1em 0 .4em; padding: 0; list-style: none; counter-reset: paso; }
			.anpa-asistente-progreso li { counter-increment: paso; margin: 0; padding: .2em .7em; border-radius: 3px; background: #f0f0f1; color: #50575e; font-size: .9em; }
			.anpa-asistente-progreso li::before { content: counter(paso) ". "; }
			.anpa-asistente-progreso li.feito { background: #edfaef; color: #00591a; }
			.anpa-asistente-progreso li.actual { background: #2271b1; color: #fff; font-weight: 600; }
			.anpa-asistente-conta { font-size: 1.05em; font-weight: 600; margin: .4em 0; }
			.anpa-asistente-opcion { border-top: 1px solid #e2e4e7; margin: 0; padding: .8em 0 .4em; }
			.anpa-asistente-opcion legend { font-weight: 600; font-size: 1.05em; padding: .6em 0 0; }
			.anpa-asistente-valores { display: grid; grid-template-columns: max-content 1fr; gap: .2em 1em; margin: .4em 0; }
			.anpa-asistente-valores dt { font-weight: 600; }
			.anpa-asistente-valores dd { margin: 0; }
			.anpa-asistente-escolla { margin: .2em 0; }
			.anpa-asistente-falta { color: #b32d2e; }
			.anpa-asistente-botons { margin-top: 1.2em; }
			@media (max-width: 600px) { .anpa-asistente-valores { grid-template-columns: 1fr; } }
		</style>';
	}
}
