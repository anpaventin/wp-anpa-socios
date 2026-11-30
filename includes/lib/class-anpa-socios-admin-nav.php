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
	 * @since 1.32.0
	 * @var array<string,string>
	 */
	private const SETTINGS_TABS = array(
		'xeral'        => 'Xeral',
		'cursos'       => 'Cursos',
		'localizacion' => 'Localización e idioma',
		'actualizacions' => 'Actualizacións',
		'contenido'    => 'Contido',
	);

	/**
	 * Settings tab sections. First entry per tab is the default section.
	 *
	 * @since 1.32.0
	 * @var array<string,array<string,string>>
	 */
	private const SETTINGS_SECTIONS = array(
		'xeral'        => array(
			'estado'        => 'Estado',
			'mantemento'    => 'Mantemento',
			'configuracion' => 'Configuración',
			'avisos'        => 'Avisos á xunta',
			'paxinas'       => 'Páxinas e shortcodes',
		),
		'cursos'       => array(
			'curso-escolar' => 'Curso escolar',
			'estrutura'     => 'Estrutura escolar e comedor',
		),
		'localizacion' => array(),
		'actualizacions' => array(),
		'contenido'    => array(
			'transporte'      => 'Transporte',
			'libros'          => 'Libros',
			'bos-dias'        => 'Bos Días',
			'comedor'         => 'Comedor',
			'tardes-divertidas' => 'Tardes Divertidas',
			'xunta-directiva' => 'Xunta directiva',
		),
	);

	/**
	 * Native management sections grouped by domain.
	 *
	 * Visible slugs are grouped in the same order they should appear in wp-admin:
	 * Socios, Extraescolares and Operacións.
	 *
	 * @since 1.35.0
	 * @var array<string,array{label:string,sections:array<string,string>}>
	 */
	private const MANAGEMENT_SECTIONS = array(
		'socios'           => array(
			'label'    => 'Socios',
			'sections' => array(
				'socios'      => 'Socios/as',
				'fillos'      => 'Fillos/as',
			),
		),
		// 1.73.0: Empresas goes with the activities it runs.
		'extraescolares'   => array(
			'label'    => 'Extraescolares',
			'sections' => array(
				'empresas'       => 'Empresas',
				'actividades'    => 'Actividades',
				'grupos-horarios' => 'Grupos e horarios',
				'matriculas'     => 'Matrículas',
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
		'cursos' => array(
			'crear-novo' => 'curso-escolar',
		),
	);

	/**
	 * Native wp-admin management page metadata.
	 *
	 * @since 1.32.0
	 * @var array<string,string>
	 */
	private const NATIVE_MANAGEMENT_PAGE = array(
		'slug'       => 'anpa-socios-management',
		'menu_label' => 'Xestión',
		'page_title' => 'Xestión',
	);

	/**
	 * Plugin submenu metadata in display order.
	 *
	 * @since 1.34.0
	 * @var array<string,array<string,string>>
	 */
	private const PLUGIN_SUBMENUS = array(
		'management'    => self::NATIVE_MANAGEMENT_PAGE,
		// 1.64.0: «Rexistro de envíos» (fase35 queue) retired — see openspec
		// 2026-09-15-retirada-cola-comunicacions.
		'settings'      => array(
			'slug'       => 'anpa-socios-settings',
			'menu_label' => 'Axustes',
			'page_title' => 'Axustes Xestión ANPA',
		),
		'documentation' => array(
			'slug'       => 'anpa-socios-docs',
			'menu_label' => 'Axuda',
			'page_title' => 'Axuda Xestión ANPA',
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
	 * Documentation sections for the operator help page.
	 *
	 * @since 1.32.0
	 * @var array<string,string>
	 */
	private const DOCS_SECTIONS = array(
		'posta-en-marcha'        => 'Posta en marcha',
		'ciclo-curso'            => 'Ciclo anual e checklist de setembro',
		'socios'                 => 'Socios/as: altas, aprobación, baixas e importación',
		'extraescolares'         => 'Extraescolares: grupos, matrículas e ofertas',
		'colaboradores'          => 'Rede de colaboradores: comercios, vantaxes e carné',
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
	 * @param  mixed $requested Raw requested section slug.
	 * @return string
	 */
	public static function active_management_section( $requested ): string {
		$sections = self::management_visible_sections();
		if ( is_string( $requested ) && isset( self::MANAGEMENT_SECTION_ALIASES[ $requested ] ) ) {
			$requested = self::MANAGEMENT_SECTION_ALIASES[ $requested ];
		}
		if ( is_string( $requested ) && isset( $sections[ $requested ] ) ) {
			return $requested;
		}

		return self::first_key( $sections );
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
