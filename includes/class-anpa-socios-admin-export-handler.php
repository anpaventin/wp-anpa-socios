<?php
/**
 * Admin REST handler for CSV exports.
 *
 * Provides bulk data export as CSV files for the master admin.
 * This is a format variant of data the master can already access
 * through the admin REST endpoints — it does NOT expose additional
 * data. However, it is bulk personal data egress so it is gated
 * behind permission_master and logged to the audit table.
 *
 * Formula injection defense is delegated to ANPA_Socios_Csv::cell().
 *
 * @since  1.4.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV export endpoint handler.
 *
 * @since 1.4.0
 */
final class ANPA_Socios_Admin_Export_Handler {

	/**
	 * Strict whitelist of exportable entities.
	 *
	 * @since 1.4.0
	 * @var string[]
	 */
	private const ALLOWED_ENTITIES = array(
		'socios',
		'empresas',
		'actividades',
		'grupos',
		'matriculas',
		'fillos',
	);

	/**
	 * Column definitions per entity — matches the admin list endpoints.
	 *
	 * Per RF-5, exports use natural keys only — no internal DB IDs.
	 * Actividades includes empresa_email (natural key) instead of empresa_id.
	 * Matriculas includes fillo/actividade natural-key columns instead of
	 * fillo_id/activitad_id. Fillos drops socio_email (internal relation).
	 *
	 * @since 1.4.0
	 * @var array<string,string[]>
	 */
	private const ENTITY_COLUMNS = array(
		'socios'      => array( 'id_familia', 'rol_familia', 'email', 'nome', 'apelidos', 'nif', 'telefono', 'estado', 'segundo_proxenitor_nome', 'segundo_proxenitor_apelidos', 'segundo_proxenitor_email', 'segundo_proxenitor_nif', 'segundo_proxenitor_telefono', 'correo_confirmado' ),
		'empresas'    => array( 'nome', 'email', 'responsable', 'telefono', 'url_web', 'estado' ),
		'actividades' => array( 'empresa_email', 'nome', 'icono', 'descripcion', 'custo', 'estado' ),
		'grupos'      => array( 'actividade_nome', 'empresa_email', 'curso_escolar', 'grupo_nome', 'serie_uid', 'niveis_codigos', 'horario', 'franxa', 'dias', 'min_pupilos', 'max_pupilos', 'estado' ),
		// 1.74.0: plus the options and authorisations the family chose (the importer reads them back).
		'matriculas'  => array( 'proxenitor_email', 'fillo_nome', 'fillo_apelidos', 'empresa_email', 'actividade_nome', 'curso_escolar', 'grupo_nome', 'grupo_curso_range', 'grupo_franxa', 'grupo_dias', 'trimestre', 'posicion', 'comedor', 'tarde', 'observaciones', 'estado', 'autorizacion_comedor', 'tarde_transicion', 'tardes_divertidas_continua', 'recollida_autorizada', 'cesion_datos_empresa' ),
		'fillos'      => array( 'proxenitor_email', 'nome', 'apelidos', 'data_nacemento', 'curso', 'aula', 'curso_escolar', 'image_consent', 'estado' ),
	);

	/**
	 * Entities that require a JOIN to resolve natural-key columns.
	 *
	 * @since 1.34.0
	 * @var string[]
	 */
	private const JOIN_ENTITIES = array( 'actividades', 'grupos', 'matriculas', 'socios', 'fillos' );

	/**
	 * 1.74.0: sheet / file names of the .ods exports.
	 *
	 * @var array<string,string>
	 */
	private const ENTITY_LABELS = array(
		'socios'      => 'Socios',
		'empresas'    => 'Empresas',
		'actividades' => 'Actividades',
		'grupos'      => 'Grupos',
		'matriculas'  => 'Matriculas',
		'fillos'      => 'Fillos',
	);

	/**
	 * 1.74.0: .ods with the same columns as the CSV (the CSV stays the import format).
	 *
	 * @param  string                          $label   Sheet / file label.
	 * @param  string[]                        $columns Columns.
	 * @param  array<int,array<string,mixed>>  $rows    Rows.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function resposta_ods( string $label, array $columns, array $rows ) {
		$filas = array();
		foreach ( $rows as $row ) {
			$fila = array();
			foreach ( $columns as $c ) {
				$fila[] = (string) ( $row[ $c ] ?? '' );
			}
			$filas[] = $fila;
		}
		$bytes = ANPA_Socios_Ods::documento( array( array( 'nome' => $label, 'cabeceira' => $columns, 'filas' => $filas ) ) );
		if ( null === $bytes ) {
			return new WP_Error( 'anpa_admin_ods', __( 'Non se puido xerar a folla de cálculo neste servidor. Descarga o CSV.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		return ANPA_Socios_Descarga::resposta( $bytes, ANPA_Socios_Ods::MIME, ANPA_Socios_Listado_Empresa::nome_ficheiro( array( 'ANPA', $label ), current_time( 'Y-m-d' ), 'ods' ) );
	}

	/**
	 * Registers export admin routes.
	 *
	 * The /export/alumnos route is registered BEFORE the generic
	 * /export/<entity> so it takes precedence.
	 *
	 * @since  1.4.0
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/export/alumnos', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'handle_export_alumnos' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );

		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/export/(?P<entity>[a-z_]+)', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'handle_export' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
	}

	/**
	 * GET /admin/export/<entity>
	 *
	 * Returns a CSV file as a download attachment.
	 *
	 * @since  1.4.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_export( WP_REST_Request $request ) {
		$entity = (string) $request->get_param( 'entity' );

		// Strict whitelist check BEFORE any database query.
		if ( ! in_array( $entity, self::ALLOWED_ENTITIES, true ) ) {
			return new WP_Error(
				'anpa_admin_invalid_entity',
				'Entidade non válida para exportación',
				array( 'status' => 400 )
			);
		}

		$columns = self::ENTITY_COLUMNS[ $entity ];
		$rows    = self::fetch_entity_rows( $entity, $columns );

		if ( null === $rows ) {
			return new WP_Error(
				'anpa_admin_db_error',
				'Erro interno ao exportar',
				array( 'status' => 500 )
			);
		}

		if ( 'ods' === sanitize_key( (string) $request->get_param( 'formato' ) ) ) {
			ANPA_Socios_Admin_Shared::write_audit( $request, 'export', $entity, 'export_ods' );
			return self::resposta_ods( self::ENTITY_LABELS[ $entity ], $columns, $rows );
		}

		// Audit: log the export action.
		ANPA_Socios_Admin_Shared::write_audit( $request, 'export', $entity, 'export_csv' );

		$csv      = ANPA_Socios_Csv::document( $columns, $rows );
		$filename = 'anpa-' . $entity . '-' . gmdate( 'Y-m-d' ) . '.csv';

		$response = new WP_REST_Response( null, 200 );
		$response->set_headers( array(
			'Content-Type'        => 'text/csv; charset=utf-8',
			'Content-Disposition' => 'attachment; filename="' . $filename . '"',
			'Content-Length'      => (string) strlen( $csv ),
			'Cache-Control'      => 'no-store',
		) );

		// Override the standard JSON serialization: send raw CSV.
		// WP REST cannot natively stream non-JSON, so we use a filter.
		add_filter( 'rest_pre_serve_request', function ( $served, $result ) use ( $csv ) {
			if ( $result instanceof WP_HTTP_Response ) {
				$headers = $result->get_headers();
				if ( isset( $headers['Content-Type'] ) && 0 === strpos( $headers['Content-Type'], 'text/csv' ) ) {
					foreach ( $headers as $key => $value ) {
						header( "$key: $value" );
					}
					echo $csv;
					return true; // Signal that the request has been served.
				}
			}
			return $served;
		}, 10, 2 );

		return $response;
	}

	/**
	 * GET /admin/export/alumnos
	 *
	 * Returns a CSV with all active enrolments across all empresas.
	 *
	 * @since  1.5.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_export_alumnos( WP_REST_Request $request ) {
		$rows = ANPA_Socios_Alumnos_Export::rows( null );

		if ( null === $rows ) {
			return new WP_Error(
				'anpa_admin_db_error',
				'Erro interno ao exportar',
				array( 'status' => 500 )
			);
		}

		$columns  = ANPA_Socios_Alumnos_Export::columns( true );
		if ( 'ods' === sanitize_key( (string) $request->get_param( 'formato' ) ) ) {
			ANPA_Socios_Admin_Shared::write_audit( $request, 'export', (string) count( $rows ), 'export_alumnos_ods' );
			return self::resposta_ods( 'Alumnado', $columns, $rows );
		}
		$csv      = ANPA_Socios_Csv::document( $columns, $rows );
		$filename = 'alumnos-todos.csv';

		// Audit: log the export action.
		ANPA_Socios_Admin_Shared::write_audit( $request, 'export', (string) count( $rows ), 'export_alumnos_admin' );

		$response = new WP_REST_Response( null, 200 );
		$response->set_headers( array(
			'Content-Type'        => 'text/csv; charset=utf-8',
			'Content-Disposition' => 'attachment; filename="' . $filename . '"',
			'Content-Length'      => (string) strlen( $csv ),
			'Cache-Control'       => 'no-store',
		) );

		add_filter( 'rest_pre_serve_request', function ( $served, $result ) use ( $csv ) {
			if ( $result instanceof WP_HTTP_Response ) {
				$headers = $result->get_headers();
				if ( isset( $headers['Content-Type'] ) && 0 === strpos( $headers['Content-Type'], 'text/csv' ) ) {
					foreach ( $headers as $key => $value ) {
						header( "$key: $value" );
					}
					echo $csv;
					return true;
				}
			}
			return $served;
		}, 10, 2 );

		return $response;
	}

	/**
	 * Fetches all rows for the given entity.
	 *
	 * For simple entities, selects columns directly. For actividades
	 * and matriculas, uses JOINs to resolve natural-key columns.
	 *
	 * @since  1.4.0
	 * @param  string   $entity  Entity name.
	 * @param  string[] $columns Columns to select (used for simple entities).
	 * @return array[]|null Rows or null on DB error.
	 */
	private static function fetch_entity_rows( string $entity, array $columns ): ?array {
		global $wpdb;

		if ( in_array( $entity, self::JOIN_ENTITIES, true ) ) {
			return self::fetch_joined_entity( $entity );
		}

		$cols  = implode( ', ', $columns );
		$table = self::resolve_table( $entity );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- dynamic table from strict whitelist.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $cols and $table from constants.
		$rows = $wpdb->get_results( "SELECT {$cols} FROM {$table} ORDER BY 1 ASC", ARRAY_A );

		return is_array( $rows ) ? $rows : null;
	}

	/**
	 * Fetches entity rows with JOINs to resolve natural-key columns.
	 *
	 * Entities: actividades (empresa JOIN), matriculas (fillo+actividade+empresa),
	 * socios (self-JOIN for second parent), fillos (socio_email alias).
	 *
	 * @since  1.34.0
	 * @param  string $entity Entity name.
	 * @return array[]|null Rows or null on DB error.
	 */
	private static function fetch_joined_entity( string $entity ): ?array {
		global $wpdb;

		$prefix = $wpdb->prefix;

		if ( 'actividades' === $entity ) {
			$sql = "SELECT e.email AS empresa_email, a.nome, a.icono, a.descripcion, a.custo, a.estado
					FROM {$prefix}anpa_actividades a
					LEFT JOIN {$prefix}anpa_empresas e ON e.id = a.empresa_id
					ORDER BY e.email ASC, a.nome ASC";
		} elseif ( 'grupos' === $entity ) {
			$sql = "SELECT a.nome AS actividade_nome, e.email AS empresa_email,
					g.curso_escolar, g.nome AS grupo_nome, g.serie_uid,
					GROUP_CONCAT(DISTINCT n.codigo ORDER BY n.orde, n.codigo SEPARATOR ',') AS niveis_codigos,
					g.horario, g.franxa, g.dias, g.min_pupilos, g.max_pupilos, g.estado
					FROM {$prefix}anpa_grupos g
					INNER JOIN {$prefix}anpa_actividades a ON a.id = g.actividad_id
					LEFT JOIN {$prefix}anpa_empresas e ON e.id = a.empresa_id
					INNER JOIN {$prefix}anpa_grupos_niveis gn ON gn.grupo_id = g.id
					INNER JOIN {$prefix}anpa_niveis n ON n.id = gn.nivel_id
					GROUP BY g.id, a.nome, e.email, g.curso_escolar, g.nome, g.serie_uid, g.horario, g.franxa, g.dias, g.min_pupilos, g.max_pupilos, g.estado
					ORDER BY e.email ASC, a.nome ASC, g.curso_escolar ASC, g.nome ASC";
		} elseif ( 'matriculas' === $entity ) {
			// Modern matrículas reference the annual group; activitad_id can be
			// 0, so resolve the activity through the group as fallback or the
			// exported empresa_email/actividade_nome arrive empty and the
			// importer rejects the row (broken round-trip).
			$sql = "SELECT f.socio_email AS proxenitor_email, f.nome AS fillo_nome, f.apelidos AS fillo_apelidos,
					e.email AS empresa_email, act.nome AS actividade_nome,
					g.curso_escolar, g.nome AS grupo_nome, g.curso_range AS grupo_curso_range, g.franxa AS grupo_franxa,
					g.dias AS grupo_dias, m.trimestre, m.posicion, m.comedor, m.tarde, m.observaciones, m.estado,
					m.autorizacion_comedor, m.tarde_transicion, m.tardes_divertidas_continua, m.recollida_autorizada, m.cesion_datos_empresa
					FROM {$prefix}anpa_matriculas m
					LEFT JOIN {$prefix}anpa_fillos f ON f.id = m.fillo_id
					LEFT JOIN {$prefix}anpa_grupos g ON g.id = m.grupo_id
					LEFT JOIN {$prefix}anpa_actividades act ON act.id = COALESCE(NULLIF(m.activitad_id, 0), g.actividad_id)
					LEFT JOIN {$prefix}anpa_empresas e ON e.id = act.empresa_id
					ORDER BY f.socio_email ASC, f.nome ASC, f.apelidos ASC";
		} elseif ( 'socios' === $entity ) {
			$sql = "SELECT COALESCE(NULLIF(p.familia_id, 0), p.id) AS id_familia,
					p.rol_familia,
					p.email, p.nome, p.apelidos, p.nif, p.telefono, p.estado,
					s.nome AS segundo_proxenitor_nome,
					s.apelidos AS segundo_proxenitor_apelidos,
					s.email AS segundo_proxenitor_email,
					s.nif AS segundo_proxenitor_nif,
					s.telefono AS segundo_proxenitor_telefono,
					s.email_sen_confirmar AS segundo_proxenitor_sen_confirmar
					FROM {$prefix}anpa_socios p
					LEFT JOIN {$prefix}anpa_socios s
						ON COALESCE(NULLIF(s.familia_id, 0), s.id) = COALESCE(NULLIF(p.familia_id, 0), p.id)
						AND s.id <> p.id
						AND s.rol_familia = 'secundario'
					WHERE p.rol <> 'master' AND p.rol_familia = 'principal'
					ORDER BY p.email ASC";
		} elseif ( 'fillos' === $entity ) {
			// fillos_cursos holds one row PER SCHOOL YEAR per fillo (UNIQUE(fillo_id,
			// curso_escolar) — see design.md fase23 §2.4). A bare LEFT JOIN would
			// duplicate this row once per historical year once a fillo accumulates
			// more than one. Scope the join to the CURRENT course year only, so the
			// export stays one row per fillo regardless of history depth.
			$current_curso = class_exists( 'ANPA_Socios_Curso_Escolar' ) ? ANPA_Socios_Curso_Escolar::current() : '';
			$sql = $wpdb->prepare(
				"SELECT socio_email AS proxenitor_email, f.nome, f.apelidos, f.data_nacemento, f.curso, f.aula,
					COALESCE(fc.curso_escolar, '') AS curso_escolar, f.image_consent, f.estado
					FROM {$prefix}anpa_fillos f
					LEFT JOIN {$prefix}anpa_fillos_cursos fc ON fc.fillo_id = f.id AND fc.curso_escolar = %s
					ORDER BY f.socio_email ASC",
				$current_curso
			);
		} else {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- JOIN query from strict whitelist entity.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no user input in query.
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return null;
		}
		if ( 'socios' === $entity ) {
			foreach ( $rows as &$row ) {
				$row['correo_confirmado'] = self::correo_confirmado( $row['segundo_proxenitor_email'] ?? '', $row['segundo_proxenitor_sen_confirmar'] ?? 0 );
			}
			unset( $row );
		}

		return $rows;
	}

	/**
	 * 1.130.0: «Correo confirmado» of the second parent: si / non, empty when there is no second-parent email.
	 *
	 * @param  mixed $email         Second parent's email.
	 * @param  mixed $sen_confirmar socios.email_sen_confirmar of the second parent (1 = pending).
	 * @return string
	 */
	public static function correo_confirmado( $email, $sen_confirmar ): string {
		if ( null === $email || '' === (string) $email ) {
			return '';
		}
		return 1 === (int) $sen_confirmar ? 'non' : 'si';
	}

	/**
	 * Resolves the full table name for an entity.
	 *
	 * @since  1.4.0
	 * @param  string $entity Entity name (from whitelist).
	 * @return string Full table name including prefix.
	 */
	private static function resolve_table( string $entity ): string {
		global $wpdb;

		$map = array(
			'socios'      => 'anpa_socios',
			'empresas'    => 'anpa_empresas',
			'actividades' => 'anpa_actividades',
			'grupos'      => 'anpa_grupos',
			'matriculas'  => 'anpa_matriculas',
			'fillos'      => 'anpa_fillos',
		);

		return $wpdb->prefix . $map[ $entity ];
	}
}
