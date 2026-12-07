<?php
/**
 * Pure helper for the native admin navigation map (fase17a).
 *
 * Keeps the planned admin information architecture outside WordPress glue so
 * tabs, subsections and management sections can be unit-tested before the UI
 * is wired to wp-admin.
 *
 * @since  1.32.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Admin navigation maps + active item resolution.
 *
 * @since 1.32.0
 */
final class ANPA_Socios_Admin_Nav {

	/**
	 * Settings top-level tabs. First entry is the default tab.
	 *
	 * 1.111.0 (menu phase 1): «Axustes xerais» keeps only what serves the whole
	 * plugin; the Extraescolares settings moved to Extraescolares → Axustes and
	 * the web contents to their own entry, «Contidos da web».
	 * 1.112.0 (phase 2): «Módulos», the one place of the module switches.
	 *
	 * @since 1.32.0
	 * @var array<string,string>
	 */
	private const SETTINGS_TABS = array(
		'asociacion'   => 'Asociación',
		'socios'       => 'Socios',
		'curso-centro' => 'Curso e centro',
		'correos'      => 'Correos e avisos',
		'seguranza'    => 'Seguridade e copias',
		'modulos'      => 'Módulos',
		'estado'       => 'Estado e actualizacións',
	);

	/**
	 * Settings tab sections. First entry per tab is the default section.
	 *
	 * @since 1.32.0
	 * @var array<string,array<string,string>>
	 */
	private const SETTINGS_SECTIONS = array(
		'asociacion'   => array(),
		'socios'       => array(),
		'curso-centro' => array(
			'curso-escolar' => 'Curso escolar',
			'estrutura'     => 'Estrutura escolar e comedor',
			'ferramentas'   => 'Ferramentas do curso',
		),
		'correos'      => array(),
		'seguranza'    => array(),
		'modulos'      => array(),
		'estado'       => array(),
	);

	/**
	 * 1.111.0: sections of «Contidos da web» (formerly Axustes → Contido).
	 * 1.114.0: «Xunta directiva» first (also the section that opens by default).
	 *
	 * @var array<string,string>
	 */
	private const CONTIDOS_SECTIONS = array(
		'xunta-directiva'   => 'Xunta directiva',
		'transporte'        => 'Transporte',
		'libros'            => 'Libros',
		'bos-dias'          => 'Bos Días',
		'comedor'           => 'Comedor',
		'tardes-divertidas' => 'Tardes Divertidas',
	);

	/**
	 * 1.111.0: where every old settings tab/section lives now. Keys are
	 * "tab" or "tab/section"; values are array( page, tab, section ), page
	 * being 'settings' or 'contidos' (the section of «Contidos da web» goes in
	 * the third place). Bookmarks, emails and forms printed before the update
	 * keep landing on the right screen.
	 *
	 * @var array<string,array{0:string,1:string,2:string}>
	 */
	private const SETTINGS_LEGACY = array(
		'verificacion'              => array( 'settings', 'estado', '' ),
		'xeral'                     => array( 'settings', 'estado', '' ),
		'xeral/estado'              => array( 'settings', 'estado', '' ),
		'xeral/mantemento'          => array( 'settings', 'seguranza', '' ),
		'xeral/configuracion'       => array( 'settings', 'asociacion', '' ),
		'xeral/avisos'              => array( 'settings', 'correos', '' ),
		'xeral/paxinas'             => array( 'settings', 'socios', '' ),
		'xeral/actualizacions'      => array( 'settings', 'estado', '' ),
		'cursos'                    => array( 'settings', 'curso-centro', '' ),
		'cursos/curso-escolar'      => array( 'settings', 'curso-centro', 'curso-escolar' ),
		'cursos/crear-novo'         => array( 'settings', 'curso-centro', 'curso-escolar' ),
		'cursos/estrutura'          => array( 'settings', 'curso-centro', 'estrutura' ),
		'localizacion'              => array( 'settings', 'asociacion', '' ),
		'actualizacions'            => array( 'settings', 'estado', '' ),
		'contenido'                 => array( 'contidos', '', '' ),
	);

	/**
	 * Native management sections grouped by domain («Xestión»).
	 *
	 * 1.111.0: the Extraescolares group has its own entry (EXTRAESCOLARES_SECTIONS).
	 *
	 * @since 1.35.0
	 * @var array<string,array{label:string,sections:array<string,string>}>
	 */
	private const MANAGEMENT_SECTIONS = array(
		'socios'           => array(
			'label'    => 'Familias',
			'sections' => array(
				'socios'      => 'Socios/as',
				'fillos'      => 'Fillos/as',
			),
		),
		'operacions'       => array(
			'label'    => 'Operacións',
			'sections' => array(
				// 1.73.0: one place for everything waiting for the junta (member signups,
				// out-of-window enrolments, member baixas).
				'aprobacions'       => 'Aprobacións',
				// 1.74.0: a periodic export task, next to the other operations.
				'lista-gmail'       => 'Lista Gmail',
				// 1.84.0: every mass email in one place, with the log of the ones sent.
				'correos'           => 'Correos masivos',
				'importar-listados' => 'Importar listados',
				'auditoria'         => 'Auditoría',
			),
		),
	);

	/**
	 * 1.111.0: the sections of the «Extraescolares» entry, in the order of the
	 * daily work. «Curso e prazos» holds the yearly cycle (enrolment mode,
	 * periods, trimesters, end of course) that lived inside Matrículas.
	 *
	 * @var array<string,array{label:string,sections:array<string,string>}>
	 */
	private const EXTRAESCOLARES_SECTIONS = array(
		'extraescolares' => array(
			'label'    => 'Extraescolares',
			'sections' => array(
				'matriculas'      => 'Matrículas',
				'grupos-horarios' => 'Grupos e horarios',
				'actividades'     => 'Actividades',
				'empresas'        => 'Empresas',
				'curso-prazos'    => 'Curso e prazos',
			),
		),
	);

	/**
	 * Legacy section aliases kept for deep links / persisted state.
	 *
	 * @since 1.35.0
	 * @var array<string,string>
	 */
	private const MANAGEMENT_SECTION_ALIASES = array(
		'cursos-matriculas' => 'matriculas',
		// 1.73.0: «Baixas de socios» lives inside Aprobacións.
		'baixas'            => 'aprobacions',
	);

	private const SETTINGS_SECTION_ALIASES = array(
		'curso-centro' => array(
			'crear-novo' => 'curso-escolar',
		),
	);

	/**
	 * 1.111.0: admin pages of the plugin by key.
	 *
	 * @var array<string,string>
	 */
	private const PAXINAS = array(
		'xestion'        => 'anpa-socios-management',
		'extraescolares' => 'anpa-socios-extraescolares',
		'colaboradores'  => 'anpa-socios-colab',
		'contidos'       => 'anpa-socios-contidos',
		'settings'       => 'anpa-socios-settings',
		'plantillas'     => 'anpa-socios-templates',
		'axuda'          => 'anpa-socios-docs',
		// 1.113.0: the setup wizard (out of the menu).
		'asistente'      => 'anpa-socios-asistente',
	);

	/**
	 * Native wp-admin management page metadata.
	 *
	 * @since 1.32.0
	 * @var array<string,string>
	 */
	private const NATIVE_MANAGEMENT_PAGE = array(
		'slug'       => 'anpa-socios-management',
		'menu_label' => 'Socios',
		'page_title' => 'Socios',
	);

	/**
	 * Plugin submenu metadata in display order (1.111.0: one entry per
	 * module; «Colaboradores» is added by its module between Extraescolares
	 * and Contidos da web).
	 *
	 * @since 1.34.0
	 * @var array<string,array<string,string>>
	 */
	private const PLUGIN_SUBMENUS = array(
		'management'     => self::NATIVE_MANAGEMENT_PAGE,
		'extraescolares' => array(
			'slug'       => 'anpa-socios-extraescolares',
			'menu_label' => 'Extraescolares',
			'page_title' => 'Extraescolares',
		),
		'contidos'       => array(
			'slug'       => 'anpa-socios-contidos',
			'menu_label' => 'Contidos da web',
			'page_title' => 'Contidos da web',
		),
		'settings'       => array(
			'slug'       => 'anpa-socios-settings',
			'menu_label' => 'Axustes xerais',
			'page_title' => 'Axustes xerais',
		),
		'documentation'  => array(
			'slug'       => 'anpa-socios-docs',
			'menu_label' => 'Axuda',
			'page_title' => 'Axuda',
		),
	);

	/**
	 * Planned import targets. Kept read-only until real importers land.
	 *
	 * @since 1.32.0
	 * @var array<string,string>
	 */
	private const IMPORT_TARGETS = array(
		'socios'      => 'Socios/as',
		'fillos'      => 'Fillos/as',
		'empresas'    => 'Empresas',
		'actividades' => 'Actividades',
		'matriculas'  => 'Matrículas',
	);

	/**
	 * Export actions attached to their domain sections.
	 *
	 * @since 1.32.0
	 * @var array<string,array<string,array<string,mixed>>>
	 */
	private const MANAGEMENT_EXPORT_ACTIONS = array(
		'socios'           => array(
			'csv' => array(
				'label' => 'Socios/as CSV',
			),
			'sensitive_full' => array(
				'label'               => 'Descargar Socios IBAN',
				'requires_passphrase' => true,
			),
		),
		'fillos'           => array(
			'csv' => array(
				'label' => 'Fillos/as CSV',
			),
		),
		'empresas'         => array(
			'csv' => array(
				'label' => 'Empresas CSV',
			),
		),
		'actividades'      => array(
			'csv' => array(
				'label' => 'Actividades CSV',
			),
		),
		'matriculas'       => array(
			'csv' => array(
				'label' => 'Matrículas CSV',
			),
		),
		'importar-listados' => array(
			'csv_preview_only' => array(
				'label'      => 'Validación e vista previa',
				'write_safe' => false,
			),
		),
	);

	/**
	 * Documentation sections for the operator help page. 1.112.0: a module adds
	 * its own section through the `anpa_socios_axuda_seccions` filter (the
	 * collaborators' one moved to its module and shows only while it is on).
	 *
	 * @since 1.32.0
	 * @var array<string,string>
	 */
	private const DOCS_SECTIONS = array(
		'posta-en-marcha'        => 'Posta en marcha',
		'ciclo-curso'            => 'Ciclo anual e checklist de setembro',
		'socios'                 => 'Socios/as: altas, aprobación, baixas e importación',
		'extraescolares'         => 'Extraescolares: grupos, matrículas e ofertas',
		'comunicacions'          => 'Comunicacións: plantillas de email e Lista Gmail',
		'exportacions-copias'    => 'Exportacións e copias',
		'privacidade-seguridade' => 'Privacidade e seguridade',
		'manual-familias'        => 'Manual das familias',
		'checklist-admins'       => 'Checklist para administradores/as novos',
	);

	/**
	 * Returns settings top-level tabs.
	 *
	 * @since  1.32.0
	 * @return array<string,string>
	 */
	public static function settings_tabs(): array {
		return self::SETTINGS_TABS;
	}

	/**
	 * Returns plugin submenu metadata in display order.
	 *
	 * @since  1.34.0
	 * @return array<string,array<string,string>>
	 */
	public static function plugin_submenus(): array {
		return self::PLUGIN_SUBMENUS;
	}

	/**
	 * Whether daily management may be opened.
	 *
	 * @since  1.34.0
	 * @param  bool $setup_done Whether first-run setup is complete.
	 * @return bool
	 */
	public static function can_access_management( bool $setup_done ): bool {
		return $setup_done;
	}

	/**
	 * Whether the slug is a known settings tab.
	 *
	 * @since  1.32.0
	 * @param  mixed $slug Candidate slug.
	 * @return bool
	 */
	public static function is_settings_tab( $slug ): bool {
		return is_string( $slug ) && array_key_exists( $slug, self::SETTINGS_TABS );
	}

	/**
	 * Resolves the active settings tab.
	 *
	 * @since  1.32.0
	 * @param  mixed $requested Raw requested slug.
	 * @return string
	 */
	public static function active_settings_tab( $requested ): string {
		if ( self::is_settings_tab( $requested ) ) {
			return (string) $requested;
		}

		return self::first_key( self::SETTINGS_TABS );
	}

	/**
	 * Returns sections for a tab. Unknown tabs have no sections.
	 *
	 * @since  1.32.0
	 * @param  string $tab Settings tab slug.
	 * @return array<string,string>
	 */
	public static function settings_sections( string $tab ): array {
		return self::SETTINGS_SECTIONS[ $tab ] ?? array();
	}

	/**
	 * Whether the section slug is valid for the tab.
	 *
	 * @since  1.32.0
	 * @param  string $tab     Settings tab slug.
	 * @param  mixed  $section Candidate section slug.
	 * @return bool
	 */
	public static function is_settings_section( string $tab, $section ): bool {
		return is_string( $section ) && array_key_exists( $section, self::settings_sections( $tab ) );
	}

	/**
	 * Resolves the active section for a tab.
	 *
	 * @since  1.32.0
	 * @param  string $tab       Settings tab slug.
	 * @param  mixed  $requested Raw requested section slug.
	 * @return string
	 */
	public static function active_settings_section( string $tab, $requested ): string {
		$sections = self::settings_sections( $tab );
		if ( array() === $sections ) {
			return '';
		}

		if ( is_string( $requested ) && isset( self::SETTINGS_SECTION_ALIASES[ $tab ][ $requested ] ) ) {
			$requested = self::SETTINGS_SECTION_ALIASES[ $tab ][ $requested ];
		}

		if ( self::is_settings_section( $tab, $requested ) ) {
			return (string) $requested;
		}

		return self::first_key( $sections );
	}

	/**
	 * Returns native management sections grouped by domain.
	 *
	 * @since  1.35.0
	 * @return array<string,array{label:string,sections:array<string,string>}>
	 */
	public static function management_sections(): array {
		return self::MANAGEMENT_SECTIONS;
	}

	/**
	 * Returns the flattened visible management sections in display order.
	 *
	 * @since  1.35.0
	 * @return array<string,string>
	 */
	public static function management_visible_sections(): array {
		return self::flatten_grouped_sections( self::MANAGEMENT_SECTIONS );
	}

	/**
	 * Legacy internal aliases used for deep links / saved state.
	 *
	 * @since  1.35.0
	 * @return array<string,string>
	 */
	public static function management_section_aliases(): array {
		return self::MANAGEMENT_SECTION_ALIASES;
	}

	/**
	 * Resolves a visible management section or an internal legacy alias.
	 *
	 * 1.111.0: of one page ('xestion' or 'extraescolares'); a section of the
	 * other page falls back to this page's first one (the page redirects
	 * before, see paxina_da_seccion()).
	 *
	 * @param  mixed  $requested Raw requested section slug.
	 * @param  string $paxina    'xestion' (default) or 'extraescolares'.
	 * @return string
	 */
	public static function active_management_section( $requested, string $paxina = 'xestion' ): string {
		$sections = self::flatten_grouped_sections( self::grupos_da_paxina( $paxina ) );
		if ( is_string( $requested ) && isset( self::MANAGEMENT_SECTION_ALIASES[ $requested ] ) ) {
			$requested = self::MANAGEMENT_SECTION_ALIASES[ $requested ];
		}
		if ( is_string( $requested ) && isset( $sections[ $requested ] ) ) {
			return $requested;
		}

		return self::first_key( $sections );
	}

	/**
	 * 1.111.0: the sections of the «Extraescolares» entry.
	 *
	 * @return array<string,array{label:string,sections:array<string,string>}>
	 */
	public static function extraescolares_sections(): array {
		return self::EXTRAESCOLARES_SECTIONS;
	}

	/**
	 * 1.111.0: the grouped sections of one JS-driven page.
	 *
	 * @param  string $paxina 'xestion' or 'extraescolares'.
	 * @return array<string,array{label:string,sections:array<string,string>}>
	 */
	public static function grupos_da_paxina( string $paxina ): array {
		return 'extraescolares' === $paxina ? self::EXTRAESCOLARES_SECTIONS : self::MANAGEMENT_SECTIONS;
	}

	/**
	 * 1.111.0: which page shows a section ('xestion', 'extraescolares' or ''
	 * when it is no section at all). Old aliases are understood.
	 *
	 * @param  mixed $section Raw section slug.
	 * @return string
	 */
	public static function paxina_da_seccion( $section ): string {
		if ( ! is_string( $section ) || '' === $section ) {
			return '';
		}
		$section = self::MANAGEMENT_SECTION_ALIASES[ $section ] ?? $section;
		foreach ( array( 'xestion', 'extraescolares' ) as $p ) {
			if ( isset( self::flatten_grouped_sections( self::grupos_da_paxina( $p ) )[ $section ] ) ) {
				return $p;
			}
		}

		return '';
	}

	/**
	 * 1.111.0: every JS section with the page that shows it (for the links
	 * that jump from one page to the other).
	 *
	 * @return array<string,string> section => page key
	 */
	public static function mapa_seccions(): array {
		$out = array();
		foreach ( array( 'xestion', 'extraescolares' ) as $p ) {
			foreach ( array_keys( self::flatten_grouped_sections( self::grupos_da_paxina( $p ) ) ) as $s ) {
				$out[ $s ] = $p;
			}
		}

		return $out;
	}

	/**
	 * 1.111.0: the admin page slug of a page key ('' when unknown).
	 *
	 * @param  string $paxina Page key (xestion, extraescolares, colaboradores, contidos, settings, plantillas, axuda).
	 * @return string
	 */
	public static function paxina_slug( string $paxina ): string {
		return self::PAXINAS[ $paxina ] ?? '';
	}

	/**
	 * 1.136.0: whether the admin page slug is a screen of the plugin (Inicio
	 * included), to load the shared admin stylesheet.
	 *
	 * @param  string $slug Value of the `page` query argument.
	 * @return bool
	 */
	public static function is_plugin_page( string $slug ): bool {
		return 'anpa-socios' === $slug || in_array( $slug, self::PAXINAS, true );
	}

	/**
	 * 1.111.0: the sections of «Contidos da web».
	 *
	 * @return array<string,string>
	 */
	public static function contidos_sections(): array {
		return self::CONTIDOS_SECTIONS;
	}

	/**
	 * 1.111.0: the section of «Contidos da web» to show.
	 *
	 * @param  mixed $requested Raw requested section.
	 * @return string
	 */
	public static function active_contidos_section( $requested ): string {
		return is_string( $requested ) && isset( self::CONTIDOS_SECTIONS[ $requested ] ) ? $requested : self::first_key( self::CONTIDOS_SECTIONS );
	}

	/**
	 * 1.111.0: where a settings tab/section asked for (maybe an old one) is
	 * shown now.
	 *
	 * @param  mixed $tab     Raw tab.
	 * @param  mixed $section Raw section.
	 * @return array{paxina:string,tab:string,section:string} paxina is 'settings' or 'contidos'.
	 */
	public static function settings_location( $tab, $section ): array {
		$tab     = is_string( $tab ) ? $tab : '';
		$section = is_string( $section ) ? $section : '';
		if ( self::is_settings_tab( $tab ) ) {
			return array( 'paxina' => 'settings', 'tab' => $tab, 'section' => self::active_settings_section( $tab, $section ) );
		}
		$to = self::SETTINGS_LEGACY[ $tab . '/' . $section ] ?? ( self::SETTINGS_LEGACY[ $tab ] ?? null );
		if ( null === $to ) {
			$first = self::first_key( self::SETTINGS_TABS );
			return array( 'paxina' => 'settings', 'tab' => $first, 'section' => self::active_settings_section( $first, '' ) );
		}
		if ( 'contidos' === $to[0] ) {
			return array( 'paxina' => 'contidos', 'tab' => '', 'section' => self::active_contidos_section( $section ) );
		}

		return array( 'paxina' => 'settings', 'tab' => $to[1], 'section' => self::active_settings_section( $to[1], '' !== $to[2] ? $to[2] : $section ) );
	}

	public static function native_management_page(): array {
		return self::NATIVE_MANAGEMENT_PAGE;
	}

	/**
	 * Returns planned import targets.
	 *
	 * @since  1.32.0
	 * @return array<string,string>
	 */
	public static function import_targets(): array {
		return self::IMPORT_TARGETS;
	}

	/**
	 * Returns export/import actions attached to management domain sections.
	 *
	 * @since  1.32.0
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public static function management_export_actions(): array {
		return self::MANAGEMENT_EXPORT_ACTIONS;
	}

	/**
	 * Returns documentation sections for the Docs admin page.
	 *
	 * @since  1.32.0
	 * @return array<string,string>
	 */
	public static function docs_sections(): array {
		return self::DOCS_SECTIONS;
	}

	/**
	 * 1.112.0: the base section a module's help section follows: the one it
	 * names, or the last one when it names none of them.
	 *
	 * @param  string $despois Requested base section.
	 * @return string
	 */
	public static function docs_despois( string $despois ): string {
		if ( isset( self::DOCS_SECTIONS[ $despois ] ) ) {
			return $despois;
		}
		$keys = array_keys( self::DOCS_SECTIONS );

		return (string) end( $keys );
	}

	/**
	 * 1.112.0: the index of the Axuda page with the modules' sections, each
	 * right after the base section it follows (several in the order given).
	 *
	 * @param  array<string,array{titulo:string,despois:string}> $modulos Module sections by slug.
	 * @return array<string,string> slug => title
	 */
	public static function docs_indice( array $modulos ): array {
		$out = array();
		foreach ( self::DOCS_SECTIONS as $slug => $titulo ) {
			$out[ $slug ] = $titulo;
			foreach ( $modulos as $m => $d ) {
				if ( ! isset( $out[ (string) $m ] ) && self::docs_despois( (string) ( $d['despois'] ?? '' ) ) === $slug ) {
					$out[ (string) $m ] = (string) ( $d['titulo'] ?? $m );
				}
			}
		}

		return $out;
	}

	/**
	 * Flattens grouped navigation sections into a visible slug map.
	 *
	 * @since  1.35.0
	 * @param  array<string,array{label:string,sections:array<string,string>}> $groups Grouped section metadata.
	 * @return array<string,string>
	 */
	private static function flatten_grouped_sections( array $groups ): array {
		$flattened = array();
		foreach ( $groups as $group ) {
			if ( ! isset( $group['sections'] ) || ! is_array( $group['sections'] ) ) {
				continue;
			}
			foreach ( $group['sections'] as $slug => $label ) {
				$flattened[ (string) $slug ] = (string) $label;
			}
		}

		return $flattened;
	}

	/**
	 * First key from a non-empty ordered map.
	 *
	 * @since  1.32.0
	 * @param  array<string,string> $items Ordered map.
	 * @return string
	 */
	private static function first_key( array $items ): string {
		$keys = array_keys( $items );

		return (string) $keys[0];
	}
}
