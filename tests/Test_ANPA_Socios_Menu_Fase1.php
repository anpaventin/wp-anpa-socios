<?php
/**
 * 1.111.0 (menu phase 1): one entry per module. The settings of the old
 * «Axustes → Xeral → Configuración» are split between Axustes xerais and
 * Extraescolares → Axustes without changing any option; the web contents
 * have their own entry; the email templates are grouped by module with
 * titles; the links the plugin prints point to the new places.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-plantillas-catalogo.php';

final class Test_ANPA_Socios_Menu_Fase1 extends TestCase {

	const SETTINGS = 'includes/class-anpa-socios-admin-settings.php';

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $name, string $rel = self::SETTINGS ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	// ── Email templates ───────────────────────────────────────────────

	public function test_every_template_has_a_group_and_a_title(): void {
		preg_match_all( "/^\t\t\t'([a-z_0-9]+)' => array\\($/m", $this->src( 'includes/lib/class-anpa-socios-email-template-store.php' ), $m );
		$ids = $m[1];
		$this->assertCount( 45, $ids );
		$g = ANPA_Socios_Plantillas_Catalogo::agrupar( $ids );
		$this->assertSame( array( 'xeral', 'socios', 'extraescolares' ), array_keys( $g ), 'none left in «Outros»' );
		$this->assertSame( 45, array_sum( array_map( static function ( array $x ): int {
			return count( $x['plantillas'] );
		}, $g ) ) );
		$this->assertSame( array(), array_diff( array_keys( ANPA_Socios_Plantillas_Catalogo::PLANTILLAS ), $ids ), 'no title for a template that does not exist' );
		foreach ( ANPA_Socios_Plantillas_Catalogo::PLANTILLAS as $id => $def ) {
			$this->assertArrayHasKey( $def[0], ANPA_Socios_Plantillas_Catalogo::GRUPOS, $id );
			$this->assertNotSame( '', trim( $def[1] ), $id );
			$this->assertStringNotContainsString( '_', $def[1], $id . ': a title, not a code' );
		}
	}

	public function test_an_unknown_template_is_never_hidden(): void {
		$g = ANPA_Socios_Plantillas_Catalogo::agrupar( array( 'aprobacion', 'plantilla_nova' ) );
		$this->assertSame( array( 'socios', 'outros' ), array_keys( $g ) );
		$this->assertSame( array( 'plantilla_nova' => 'plantilla_nova' ), $g['outros']['plantillas'] );
		$this->assertSame( 'Alta aprobada', ANPA_Socios_Plantillas_Catalogo::titulo( 'aprobacion' ) );
		$this->assertSame( 'x_y', ANPA_Socios_Plantillas_Catalogo::titulo( 'x_y' ) );
		$this->assertSame( array(), ANPA_Socios_Plantillas_Catalogo::agrupar( array() ) );
	}

	public function test_templates_page_is_grouped_and_reached_from_correos(): void {
		$page = $this->src( 'includes/class-anpa-socios-email-templates-page.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Plantillas_Catalogo::agrupar( $ids )', $page );
		$this->assertStringContainsString( "<section class=\"anpa-ui-card\"><h2>' . esc_html( \$grupo['titulo'] ) . '</h2>", $page );
		$this->assertStringContainsString( 'ANPA_Socios_Plantillas_Catalogo::titulo( $id )', $page, 'the edit form says which email it is' );
		$this->assertStringContainsString( 'page=anpa-socios-settings&tab=correos', $page, 'a way back' );
		$this->assertStringContainsString( 'self::ocultar_do_menu( ANPA_Socios_Email_Templates_Page::SLUG );', $this->src( self::SETTINGS ) );
		$this->assertStringNotContainsString( 'remove_submenu_page( self::OVERVIEW_SLUG, ANPA_Socios_Email_Templates_Page::SLUG );', $this->src( self::SETTINGS ), '1.114.0: removing it made WordPress refuse the page' );
		$this->assertStringContainsString( "add_action( 'admin_head', array( __CLASS__, 'quitar_ocultas_do_menu' ) );", $this->src( self::SETTINGS ), 'hidden after the access check, before the menu is printed' );
		$this->assertStringContainsString( "ANPA_Socios_Admin_Nav::paxina_slug( 'plantillas' )", $this->fn( 'render_config_correos' ) );
		foreach ( array( 'anpa-socios.php', 'tests/bootstrap.php' ) as $f ) {
			$this->assertStringContainsString( 'class-anpa-socios-plantillas-catalogo.php', $this->src( $f ), $f );
		}
	}

	// ── The old Configuración form, split ─────────────────────────────

	/**
	 * @param  string $html Source of a form method.
	 * @return array<int,string> Field names posted.
	 */
	private function campos( string $html ): array {
		preg_match_all( '/name="([a-z_]+)"/', $html, $m );

		return array_values( array_diff( array_unique( $m[1] ), array( 'action', 'tab', 'section' ) ) );
	}

	/**
	 * 1.114.0: the rows the settings forms share with the setup wizard
	 * (fila_campo()), in the order given.
	 *
	 * @param  array<int,string> $ids Field ids.
	 * @return string Their source.
	 */
	private function filas( array $ids ): string {
		$f   = $this->fn( 'fila_campo' );
		$out = '';
		foreach ( $ids as $id ) {
			$i = strpos( $f, "case '" . $id . "':" );
			$this->assertNotFalse( $i, $id );
			$out .= substr( $f, (int) $i, (int) strpos( $f, 'break;', (int) $i ) - (int) $i );
		}

		return $out;
	}

	public function test_every_old_field_has_exactly_one_new_home(): void {
		// 1.118.0: + the address (until then only in the install wizard), the NIF and the registry entry.
		// 1.120.0: + the contact phone, after the contact email.
		$this->assertStringContainsString( "foreach ( array( 'master_email', 'association_name', 'contact_email', 'contact_phone', 'association_address', 'association_nif', 'association_registry', 'menu_name' ) as \$campo ) {", $this->fn( 'render_config_asociacion' ) );
		$this->assertStringContainsString( "foreach ( array( 'google_contacts_email', 'instrucions_url', 'landing_page_id' ) as \$campo ) {", $this->fn( 'render_config_socios' ) );
		$this->assertStringContainsString( "self::fila_campo( 'email_signature' );", $this->fn( 'render_config_correos' ) );
		$asoc  = $this->campos( $this->fn( 'render_config_asociacion' ) . $this->filas( array( 'master_email', 'association_name', 'contact_email', 'contact_phone', 'association_address', 'association_nif', 'association_registry', 'menu_name' ) ) );
		$soc   = $this->campos( $this->fn( 'render_config_socios' ) . $this->filas( array( 'google_contacts_email', 'instrucions_url' ) ) );
		$cor   = $this->campos( $this->fn( 'render_config_correos' ) . $this->filas( array( 'email_signature' ) ) );
		$extra = $this->campos( $this->fn( 'render_config_extraescolares' ) );
		$this->assertSame( array( 'master_email', 'association_name', 'contact_email', 'contact_phone', 'association_address', 'association_nif', 'association_registry', 'menu_name' ), $asoc );
		$this->assertSame( array( 'require_approval_form', 'require_approval', 'google_contacts_email', 'instrucions_url' ), $soc );
		$this->assertStringContainsString( "'name'              => 'landing_page_id',", $this->filas( array( 'landing_page_id' ) ), 'the members page too' );
		$this->assertContains( 'email_signature', $cor );
		$this->assertStringContainsString( 'self::render_avisos_xunta();', $this->fn( 'render_config_correos' ) );
		$this->assertStringContainsString( 'self::render_telegram_rows();', $this->fn( 'render_config_correos' ) );
		$this->assertSame( array( 'volver', 'matricula_aprobacion_auto', 'matricula_aprobacion_horas', 'comedor_email', 'extraescolares_url' ), $extra );
		$this->assertStringContainsString( "self::dia_mes_html( 'data_inicio_actividades'", $this->fn( 'render_config_extraescolares' ) );
		$this->assertStringContainsString( "self::dia_mes_html( 'data_remate_actividades'", $this->fn( 'render_config_extraescolares' ) );
		$this->assertStringContainsString( 'id="anpa-aprobacion-matriculas"', $this->fn( 'render_config_extraescolares' ), 'the anchor the course panel links to' );
		// Nothing printed twice.
		$todos = array_merge( $asoc, $soc, $cor, $extra );
		$this->assertSame( $todos, array_values( array_unique( $todos ) ) );
		$this->assertStringNotContainsString( "'Configuración'", $this->src( self::SETTINGS ), 'the old mixed form is gone' );
	}

	public function test_saving_one_form_never_clears_the_others(): void {
		$this->assertStringContainsString( 'self::redirect_msg( self::gardar_axustes( $_POST ) );', $this->fn( 'handle_save_settings' ) );
		$h = $this->fn( 'gardar_axustes' );
		$this->assertStringNotContainsString( '$_POST', $h, '1.114.0: only what it is given (the form, or the fields the wizard printed)' );
		$this->assertStringContainsString( "if ( array_key_exists( 'require_approval_form', \$post ) ) {", $h, 'an unticked box counts only from its own form' );
		$this->assertStringNotContainsString( "array_key_exists( 'association_name', \$post ) ) {\n\t\t\tupdate_option( ANPA_Socios_Config::OPTION_APPROVAL", $h );
		$this->assertStringContainsString( "if ( array_key_exists( 'matricula_aprobacion_horas', \$post ) ) {", $h );
		$this->assertStringContainsString( "if ( array_key_exists( 'avisos_xunta_form', \$post ) ) {", $h );
		$l = $this->fn( 'gardar_localizacion' );
		$this->assertStringContainsString( 'if ( array_key_exists( $nome, $post ) ) {', $l, '1.114.0: the location form too' );
	}

	public function test_each_form_goes_back_to_where_it_was(): void {
		$r = $this->fn( 'redirect_msg' );
		$this->assertStringContainsString( "'extraescolares' === sanitize_key( wp_unslash( \$_POST['volver'] ) )", $r );
		$this->assertStringContainsString( "array( 'vista' => 'axustes' )", $r );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Nav::settings_location( $tab, $section )', $r, 'old tab names posted by an open form' );
		$this->assertStringContainsString( 'self::CONTIDOS_SLUG', $r );
		$this->assertStringContainsString( "echo '<input type=\"hidden\" name=\"tab\" value=\"asociacion\">';", $this->fn( 'render_tab_localizacion' ) );
		$this->assertStringContainsString( "self::fila_campo( 'localizacion' );", $this->fn( 'render_tab_localizacion' ) );
		$f = $this->fn( 'render_subsection_ferramentas' );
		$this->assertSame( 2, substr_count( $f, 'value="curso-centro"' ) );
		$this->assertSame( 2, substr_count( $f, 'value="ferramentas"' ) );
		$this->assertStringContainsString( "'tab' => 'curso-centro', 'section' => \$section", $this->src( self::SETTINGS ) );
	}

	public function test_tabs_dispatch_to_the_new_screens(): void {
		$t = $this->fn( 'render_tabs' );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Nav::settings_location( $requested_tab, $requested_section )', $t );
		foreach ( array( "case 'socios':", "case 'curso-centro':", "case 'correos':", "case 'seguranza':", "case 'estado':", "case 'asociacion':" ) as $k ) {
			$this->assertStringContainsString( $k, $t, $k );
		}
		$this->assertStringContainsString( "self::render_subsection_ferramentas(", $t );
		$s = $this->fn( 'render_seguranza' );
		$this->assertStringNotContainsString( 'ferramentas', $s, 'the course tools moved to Curso e centro' );
		$this->assertStringContainsString( 'self::render_subsection_copias( $post_url );', $s );
		// 1.136.0: the h1 is printed by cabeceira() (header + lead line).
		$this->assertStringContainsString( "self::cabeceira( __( 'Axustes xerais', 'anpa-socios' )", $this->src( self::SETTINGS ) );
	}

	// ── Contidos da web ───────────────────────────────────────────────

	public function test_contents_have_their_own_page(): void {
		$p = $this->fn( 'render_contidos_page' );
		$this->assertStringContainsString( "current_user_can( self::CAP )", $p );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Nav::active_contidos_section(', $p );
		$this->assertStringContainsString( 'self::render_tab_contenido( $section );', $p );
		$this->assertStringContainsString( 'self::render_flash();', $p );
		$this->assertStringContainsString( "admin_url( 'admin.php?page=' . self::CONTIDOS_SLUG )", $this->fn( 'handle_save_contenido' ) );
		$this->assertStringContainsString( "'page' => ANPA_Socios_Admin_Settings::CONTIDOS_SLUG, 'section' => 'xunta-directiva'", $this->src( 'includes/class-anpa-socios-xunta-directiva-page.php' ) );
		$l = $this->fn( 'redirect_legacy_settings' );
		$this->assertStringContainsString( "'contidos' !== \$onde['paxina']", $l );
		$this->assertStringContainsString( "\$args['anpa_msg'] = \$msg;", $l, 'the notice survives the redirect' );
	}

	// ── Links and texts ───────────────────────────────────────────────

	public function test_links_the_plugin_prints_point_to_the_new_places(): void {
		$this->assertStringContainsString( "admin_url( 'admin.php?page=anpa-socios-extraescolares&section=curso-prazos' )", $this->src( 'includes/class-anpa-socios-season-service.php' ) );
		$this->assertStringContainsString( "admin_url( 'admin.php?page=anpa-socios-extraescolares&vista=axustes#anpa-aprobacion-matriculas' )", $this->src( 'includes/class-anpa-socios-admin-trimestres-handler.php' ) );
		$this->assertStringContainsString( "'extraescolares' === ANPA_Socios_Admin_Nav::paxina_da_seccion( \$section )", $this->src( 'includes/class-anpa-socios-telegram-xunta.php' ) );
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertStringContainsString( "'Cambiar en Extraescolares → Axustes'", $js );
		$this->assertStringContainsString( "cfg.extraescolaresaxustes", $js );
		$this->assertStringNotContainsString( "page=anpa-socios-settings&tab=cursos'", $js );
		$this->assertStringNotContainsString( "page=anpa-socios-settings&tab=xeral'", $js );
	}

	public function test_no_screen_text_sends_to_the_old_places(): void {
		$vellos = array( 'Axustes → Xeral', 'Axustes → Cursos', 'Axustes → Contido', 'Axustes → Mantemento', 'Axustes → Copias', 'Axustes → Actualizacións', 'Axustes → Plantillas', 'Xestión → Extraescolares' );
		$atopados = array();
		foreach ( array_merge( glob( dirname( __DIR__ ) . '/includes/*.php' ), glob( dirname( __DIR__ ) . '/includes/lib/*.php' ), array( dirname( __DIR__ ) . '/assets/js/admin-management.js' ) ) as $f ) {
			foreach ( preg_split( '/\R/', (string) file_get_contents( $f ) ) as $n => $linea ) {
				$t = ltrim( $linea );
				if ( '' === $t || 0 === strpos( $t, '//' ) || 0 === strpos( $t, '*' ) || 0 === strpos( $t, '/*' ) ) {
					continue; // Comments may tell the history.
				}
				foreach ( $vellos as $v ) {
					if ( false !== strpos( $linea, $v ) ) {
						$atopados[] = basename( $f ) . ':' . ( $n + 1 ) . ' ' . $v;
					}
				}
			}
		}
		$this->assertSame( array(), $atopados );
	}

	public function test_help_describes_the_menu(): void {
		$d = $this->fn( 'render_docs_page' );
		// 1.133.0: the first module of the menu is «Socios» (was «Xestión»).
		$this->assertStringContainsString( 'O menú ten unha entrada por módulo: Socios', $d );
		$this->assertStringContainsString( 'Extraescolares → Axustes: aprobación automática das inscricións', $d );
		$this->assertStringContainsString( '«Notificar comezo do curso» en Extraescolares → Curso e prazos', $d );
	}
}
