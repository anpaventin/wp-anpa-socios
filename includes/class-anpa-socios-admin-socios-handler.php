<?php
/**
 * Admin REST handler for the socio domain.
 *
 * @since  1.3.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes and callbacks for the `/admin/socio*` endpoints.
 *
 * @since 1.3.0
 */
final class ANPA_Socios_Admin_Socios_Handler {

	/**
	 * Registers socio admin routes.
	 *
	 * @since  1.3.0
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/socios', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_socios' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/socio/(?P<email>[^/]+)', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_socio' ),
				'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
			),
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'update_socio' ),
				'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
			),
		) );
		// 1.84.0: «Cambiar correo» from the member's edit panel.
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/socio/(?P<email>[^/]+)/email', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'cambiar_email' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		// 1.80.0: «Dar de baixa» from the member's edit panel (no request needed).
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/socio/(?P<email>[^/]+)/baixa/directa', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'baixa_directa' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/socio/(?P<email>[^/]+)/baixa/confirm', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'confirm_baixa' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		// 1.129.0: «Reenviar confirmación» to a second parent whose address is not confirmed.
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/socio/(?P<email>[^/]+)/p2/reenviar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'reenviar_confirmacion_p2' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/socios/stats', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'socios_stats' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/config', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_config' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
	}

	/**
	 * GET /admin/socios
	 *
	 * @since  1.3.0
	 * @return WP_REST_Response
	 */
	public static function list_socios(): WP_REST_Response {
		global $wpdb;

		$table = $wpdb->prefix . 'anpa_socios';

		// Exclude the master account: it is an operational admin, not a socio,
		// so it must not appear as "one more socio" in the listing.
		$rows = $wpdb->get_results(
			"SELECT id, email, nome, apelidos, telefono, nif, estado, familia_id, rol_familia, baixa_estado, baixa_solicitada_en, creado_en, actualizado_en, email_sen_confirmar FROM {$table} WHERE rol <> 'master' ORDER BY email ASC",
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		// Build a familia_id → members index to attach second parent info.
		$by_familia = array();
		foreach ( $rows as $r ) {
			$fam = ! empty( $r['familia_id'] ) ? (int) $r['familia_id'] : (int) $r['id'];
			$by_familia[ $fam ][] = $r;
		}

		// Emit ONE row per family: the principal only, enriched with the secundario.
		$result = array();
		foreach ( $rows as $row ) {
			// Only emit principals (head of family).
			if ( $row['rol_familia'] !== 'principal' ) {
				continue;
			}

			$fam = ! empty( $row['familia_id'] ) ? (int) $row['familia_id'] : (int) $row['id'];
			$row['segundo_proxenitor'] = null;
			if ( isset( $by_familia[ $fam ] ) && count( $by_familia[ $fam ] ) > 1 ) {
				foreach ( $by_familia[ $fam ] as $member ) {
					if ( (int) $member['id'] !== (int) $row['id'] ) {
						$row['segundo_proxenitor'] = array(
							'nome'     => $member['nome'],
							'apelidos' => $member['apelidos'],
							'email'    => $member['email'] ?: null,
							'nif'      => $member['nif'] ?: null,
							'telefono' => $member['telefono'] ?: null,
							'email_sen_confirmar' => 1 === (int) ( $member['email_sen_confirmar'] ?? 0 ),
						);
						break;
					}
				}
			}
			// Remove internal ids and legacy rol from response.
			unset( $row['id'], $row['familia_id'], $row['rol_familia'] );
			$result[] = $row;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * GET /admin/socio/<email>
	 *
	 * @since  1.3.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_socio( WP_REST_Request $request ) {
		global $wpdb;

		// rawurldecode guards against environments where the percent-encoded
		// "@" (%40) in the path segment reaches us undecoded. Safety does not
		// rely on the decode being a no-op: whatever it yields must still pass
		// sanitise_email() (strtolower + trim + FILTER_VALIDATE_EMAIL) and is
		// only ever used in a prepared statement (%s).
		$email = ANPA_Socios_Admin_Payload::sanitise_email( rawurldecode( (string) $request->get_param( 'email' ) ) );
		if ( null === $email ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Email inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT email, nome, apelidos, telefono, nif, estado, rol, baixa_estado, baixa_solicitada_en, creado_en, actualizado_en FROM {$wpdb->prefix}anpa_socios WHERE email = %s",
				$email
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'anpa_admin_socio_not_found', __( 'Socio non atopado', 'anpa-socios' ), array( 'status' => 404 ) );
		}

		// Attach segundo_proxenitor so the admin edit form can prefill.
		$fam_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, familia_id FROM {$wpdb->prefix}anpa_socios WHERE email = %s",
				$email
			),
			ARRAY_A
		);
		$row['segundo_proxenitor'] = null;
		if ( is_array( $fam_row ) ) {
			$fam_id      = ! empty( $fam_row['familia_id'] ) ? (int) $fam_row['familia_id'] : (int) $fam_row['id'];
			$principal_id = (int) $fam_row['id'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- family-scoped lookup.
			$p2 = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT nome, apelidos, email, nif, telefono, email_sen_confirmar FROM {$wpdb->prefix}anpa_socios WHERE familia_id = %d AND id <> %d LIMIT 1",
					$fam_id,
					$principal_id
				),
				ARRAY_A
			);
			if ( is_array( $p2 ) ) {
				$row['segundo_proxenitor'] = array(
					'nome'     => $p2['nome'],
					'apelidos' => $p2['apelidos'],
					'email'    => $p2['email'] ?: null,
					'nif'      => $p2['nif'] ?: null,
					'telefono' => $p2['telefono'] ?: null,
					// 1.129.0: the junta sees whether the second parent confirmed the address.
					'email_sen_confirmar' => 1 === (int) ( $p2['email_sen_confirmar'] ?? 0 ),
				);
			}
		}

		return new WP_REST_Response( $row, 200 );
	}

	/**
	 * PATCH /admin/socio/<email>
	 *
	 * @since  1.3.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_socio( WP_REST_Request $request ) {
		global $wpdb;

		// rawurldecode: see get_socio() — tolerate an undecoded %40 in the path.
		$email = ANPA_Socios_Admin_Payload::sanitise_email( rawurldecode( (string) $request->get_param( 'email' ) ) );
		if ( null === $email ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Email inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		$body  = ANPA_Socios_Admin_Shared::json_body( $request );

		$nome     = ANPA_Socios_Admin_Payload::sanitise_optional_string( $body['nome'] ?? null, 50 );
		$apelidos = ANPA_Socios_Admin_Payload::sanitise_optional_string( $body['apelidos'] ?? null, 100 );
		$telefono = isset( $body['telefono'] ) ? (string) $body['telefono'] : null;
		$nif      = isset( $body['nif'] ) ? (string) $body['nif'] : null;
		$estado   = isset( $body['estado'] ) ? (string) $body['estado'] : null;
		$rol      = isset( $body['rol'] ) ? (string) $body['rol'] : null;

		// Normalize names, telefono, and nif before storage (Fase 18 — RF-7).
		if ( null !== $nome && '' !== $nome ) {
			$nome = ANPA_Socios_Normalize::title_case( $nome );
		}
		if ( null !== $apelidos && '' !== $apelidos ) {
			$apelidos = ANPA_Socios_Normalize::title_case( $apelidos );
		}
		if ( null !== $telefono && '' !== trim( $telefono ) ) {
			$tel_norm = ANPA_Socios_Normalize::telefono( $telefono );
			if ( null !== $tel_norm ) {
				$telefono = $tel_norm;
			}
			// If Normalize returns null, keep original — let existing flow handle it.
		}
		if ( null !== $nif && '' !== trim( $nif ) ) {
			$nif_norm = ANPA_Socios_Normalize::nif( $nif );
			if ( null !== $nif_norm ) {
				$nif = $nif_norm;
			}
			// If Normalize returns null (invalid), keep original raw value.
		}

		if ( null === $nome || null === $apelidos ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Datos inválidos', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( null !== $estado && ! in_array( $estado, array( 'activo', 'pendiente_alta', 'pendente_aprobacion', 'baixa' ), true ) ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Estado inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( null !== $rol && ! ANPA_Socios_Roles::rol_valido( $rol ) ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Rol inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		// Initial master lock: the configured master account is fully immutable
		// from the admin surface (no nome/apelidos/estado/rol change, no baixa).
		$is_root = ANPA_Socios_Roles::is_protected_admin( $email, ANPA_Socios_Config::master_email() );
		if ( $is_root ) {
			return new WP_Error( 'anpa_admin_protected_root',
				'Usuario master inicial — non é posible modificar os seus datos nin o seu estado',
				array( 'status' => 403 ) );
		}

		// True PATCH semantics: omitted estado/rol keep their CURRENT stored
		// value rather than resetting to defaults. Resetting to 'socio'/'activo'
		// on a name-only edit would silently demote co-admins and reactivate
		// socios who are in baixa — an integrity hazard. Fetch the current row
		// to resolve effective values (and to 404 cleanly on a missing socio).
		$current = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT estado, rol FROM {$wpdb->prefix}anpa_socios WHERE email = %s",
				$email
			),
			ARRAY_A
		);
		if ( ! is_array( $current ) ) {
			return new WP_Error( 'anpa_admin_socio_not_found', __( 'Socio non atopado', 'anpa-socios' ), array( 'status' => 404 ) );
		}

		$final_estado = ( null === $estado ) ? (string) $current['estado'] : $estado;
		$final_rol    = ( null === $rol ) ? (string) $current['rol'] : $rol;

		// Lockout guard: a master in 'baixa' cannot receive login codes
		// (solicitar-codigo serves only active socios), so it would lock the
		// admin out. Require demoting to socio first. (Root already returned above.)
		if ( 'baixa' === $final_estado && 'master' === $final_rol ) {
			return new WP_Error(
				'anpa_admin_master_no_baixa',
				'Non se pode poñer en baixa a un administrador. Cambia primeiro o seu rol a socio.',
				array( 'status' => 409 )
			);
		}

		// Build update data dynamically: only include telefono/nif if the admin
		// explicitly sent them (so empty-string clears a previously stored value).
		$update_data = array(
			'nome'           => $nome,
			'apelidos'       => $apelidos,
			'estado'         => $final_estado,
			'rol'            => $final_rol,
			'actualizado_en' => current_time( 'mysql' ),
		);
		$update_types = array( '%s', '%s', '%s', '%s', '%s' );
		// 1.83.0: the data retention counts from the baixa; leaving baixa stops it.
		if ( 'baixa' === $final_estado && 'baixa' !== (string) $current['estado'] ) {
			$update_data['baixa_en'] = current_time( 'mysql' );
			$update_types[]          = '%s';
		} elseif ( 'baixa' !== $final_estado && 'baixa' === (string) $current['estado'] ) {
			$update_data['baixa_en'] = null;
			$update_types[]          = '%s';
		}

		if ( null !== $telefono ) {
			$update_data['telefono'] = $telefono;
			$update_types[]          = '%s';
		}
		if ( null !== $nif ) {
			$update_data['nif'] = $nif;
			$update_types[]     = '%s';
		}

		$updated = $wpdb->update(
			$wpdb->prefix . 'anpa_socios',
			$update_data,
			array( 'email' => $email ),
			$update_types,
			array( '%s' )
		);
		if ( false === $updated ) {
			return new WP_Error( 'anpa_admin_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		// Handle optional 2nd parent data (reuses the area-rest validator).
		$p2_input = isset( $body['segundo_proxenitor'] ) ? $body['segundo_proxenitor'] : null;
		if ( is_array( $p2_input ) && ! empty( array_filter( $p2_input ) ) ) {
			$fam_row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, familia_id FROM {$wpdb->prefix}anpa_socios WHERE email = %s",
					$email
				),
				ARRAY_A
			);
			if ( is_array( $fam_row ) ) {
				$familia_id   = (int) ( ! empty( $fam_row['familia_id'] ) ? $fam_row['familia_id'] : $fam_row['id'] );
				$principal_id = (int) $fam_row['id'];
				$p2_result    = ANPA_Socios_Area_REST::save_segundo_proxenitor( $familia_id, $principal_id, $p2_input );
				if ( is_wp_error( $p2_result ) ) {
					return $p2_result;
				}
			}
		}

		ANPA_Socios_Admin_Shared::write_audit( $request, 'socio', $email, 'update' );

		return self::get_socio( $request );
	}

	/**
	 * POST /admin/socio/<email>/baixa/confirm — master-only.
	 *
	 * Confirms a pending member baixa: sets estado='baixa' (the baixa is only
	 * effective after this action) and clears the pending request flag. The
	 * protected root admin can never be given baixa.
	 *
	 * @since  1.8.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function confirm_baixa( WP_REST_Request $request ) {
		global $wpdb;

		// rawurldecode: see get_socio() — tolerate an undecoded %40 in the path.
		$email = ANPA_Socios_Admin_Payload::sanitise_email( rawurldecode( (string) $request->get_param( 'email' ) ) );
		if ( null === $email ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Email inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		// Protected root guard: the root admin can never be given baixa.
		if ( ANPA_Socios_Roles::is_protected_admin( $email, ANPA_Socios_Config::master_email() ) ) {
			return new WP_Error( 'anpa_admin_protected_root',
				'O administrador raíz non pode ser dado de baixa',
				array( 'status' => 403 ) );
		}

		// 1.62.0: the baixa covers the WHOLE family unit (principal + secondary
		// parent, each one its own socio row): every active member goes to
		// 'baixa' and each one gets the templated email listing the addresses
		// that were deregistered. The requester must still have a pending request.
		$soc_t = $wpdb->prefix . 'anpa_socios';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- precondition lookup.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, familia_id, baixa_estado, estado, baixa_solicitada_en FROM {$soc_t} WHERE email = %s", $email ), ARRAY_A );
		if ( ! is_array( $row ) || 'solicitada' !== (string) $row['baixa_estado'] || 'activo' !== (string) $row['estado'] ) {
			// Refuse rather than silently giving baixa to a socio who never requested it.
			return new WP_Error(
				'anpa_admin_no_baixa_request',
				'Este socio/a non ten unha solicitude de baixa pendente',
				array( 'status' => 409 )
			);
		}
		// 1.79.0: with the course running the baixa is only effective at its end (alta
		// conditions). Confirming it now is an explicit exception the junta must accept.
		$curso     = ANPA_Socios_Admin_Baixas_Handler::curso_para_baixas();
		$corpo     = ANPA_Socios_Admin_Shared::json_body( $request );
		$excepcion = ! empty( $corpo['excepcion'] );
		// A request made before this course started (e.g. last course, never confirmed) was
		// promised to be effective at that course's end: no exception needed now.
		$pedida_antes = '' !== (string) $curso['inicio'] && strcmp( substr( (string) ( $row['baixa_solicitada_en'] ?? '' ), 0, 10 ), (string) $curso['inicio'] ) < 0 && '' !== (string) ( $row['baixa_solicitada_en'] ?? '' );
		if ( $curso['en_marcha'] && ! $excepcion && ! $pedida_antes ) {
			return new WP_Error(
				'anpa_baixa_curso_en_marcha',
				sprintf(
					/* translators: %s: end of the course, e.g. «20 de xuño de 2027». */
					__( 'O curso está en marcha: segundo as condicións da alta, a baixa non se fai efectiva ata o remate do curso (%s). Confirmala agora sería unha excepción.', 'anpa-socios' ),
					(string) $curso['remate_texto']
				),
				array( 'status' => 409, 'remate' => (string) $curso['remate'] )
			);
		}
		// 1.80.0: shared family baixa — refuses while a child has a current enrolment,
		// then children + both parents to baixa and the «baixa efectiva» email to each.
		$r = ANPA_Socios_Baixa_Familia::executar( $request, $email, $excepcion ? 'baixa_confirm_excepcion' : 'baixa_confirm', false );
		if ( is_wp_error( $r ) ) {
			return $r;
		}

		$response = self::get_socio( $request );
		if ( $response instanceof WP_REST_Response ) {
			$data = $response->get_data();
			if ( is_array( $data ) ) {
				$data = array_merge( $data, $r );
				$response->set_data( $data );
			}
		}
		return $response;
	}

	/**
	 * POST /admin/socio/<email>/email { novo } — «Cambiar correo» (1.84.0): the
	 * member's email changes everywhere (socio row, the children they added);
	 * sessions and login codes of the old address are removed.
	 *
	 * @since  1.84.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cambiar_email( WP_REST_Request $request ) {
		global $wpdb;
		$vello = ANPA_Socios_Admin_Payload::sanitise_email( rawurldecode( (string) $request->get_param( 'email' ) ) );
		if ( null === $vello ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Email inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( ANPA_Socios_Roles::is_protected_admin( $vello, ANPA_Socios_Config::master_email() ) ) {
			return new WP_Error( 'anpa_admin_protected_root', 'Usuario master inicial — non é posible modificar os seus datos nin o seu estado', array( 'status' => 403 ) );
		}
		$soc_t = ANPA_Socios_DB::tabela_socios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- precondition lookup.
		$fila = $wpdb->get_row( $wpdb->prepare( "SELECT id, familia_id FROM {$soc_t} WHERE email = %s AND rol <> 'master'", $vello ), ARRAY_A );
		$id   = is_array( $fila ) ? (int) $fila['id'] : 0;
		if ( $id <= 0 ) {
			return new WP_Error( 'anpa_admin_socio_not_found', __( 'Socio non atopado', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$corpo = ANPA_Socios_Admin_Shared::json_body( $request );
		$novo  = ANPA_Socios_Cambio_Email::validar( (string) ( $corpo['novo'] ?? '' ), $id );
		if ( is_wp_error( $novo ) ) {
			return $novo;
		}
		if ( $novo === $vello ) {
			return new WP_Error( 'anpa_email_igual', __( 'O correo novo é igual ao actual.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction around the change.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'anpa_admin_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$ok = 1 === $wpdb->update( $soc_t, array( 'email' => $novo, 'actualizado_en' => current_time( 'mysql' ) ), array( 'id' => $id, 'email' => $vello ), array( '%s', '%s' ), array( '%d', '%s' ) )
			&& ANPA_Socios_Cambio_Email::aplicar( $vello, $novo, ANPA_Socios_Familia::resolve_familia_id( isset( $fila['familia_id'] ) ? (int) $fila['familia_id'] : null, $id ), true );
		$wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' );
		if ( ! $ok ) {
			return new WP_Error( 'anpa_admin_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		ANPA_Socios_Admin_Shared::write_audit( $request, 'socio', $novo, 'email_cambiado' );
		ANPA_Socios_Admin_Shared::write_audit( $request, 'socio', $vello, 'email_substituido' );
		return new WP_REST_Response( array( 'email' => $novo ), 200 );
	}

	/**
	 * POST /admin/socio/<email>/p2/reenviar — 1.129.0: the junta sends the confirmation email
	 * of the second parent again (same limit per second parent and hour as the family's button).
	 * <email> is the first parent's; master-only like every route of this handler.
	 *
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reenviar_confirmacion_p2( WP_REST_Request $request ) {
		global $wpdb;
		$email = ANPA_Socios_Admin_Payload::sanitise_email( rawurldecode( (string) $request->get_param( 'email' ) ) );
		if ( null === $email ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Email inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$soc_t = ANPA_Socios_DB::tabela_socios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- family-scoped lookup.
		$fila = $wpdb->get_row( $wpdb->prepare( "SELECT id, familia_id FROM {$soc_t} WHERE email = %s", $email ), ARRAY_A );
		if ( ! is_array( $fila ) ) {
			return new WP_Error( 'anpa_admin_socio_not_found', __( 'Socio non atopado', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$fam_id = (int) ( ! empty( $fila['familia_id'] ) ? $fila['familia_id'] : $fila['id'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- family-scoped lookup.
		$p2 = $wpdb->get_row( $wpdb->prepare( "SELECT id, nome, email, email_sen_confirmar FROM {$soc_t} WHERE familia_id = %d AND id <> %d LIMIT 1", $fam_id, (int) $fila['id'] ), ARRAY_A );
		if ( ! is_array( $p2 ) || empty( $p2['email'] ) || 1 !== (int) $p2['email_sen_confirmar'] ) {
			return new WP_Error( 'anpa_p2_nada_pendente', __( 'Ese correo non está pendente de confirmar.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$r = ANPA_Socios_Confirmacion_P2::reenviar( (int) $p2['id'], (string) $p2['email'], (string) $p2['nome'] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		ANPA_Socios_Admin_Shared::write_audit( $request, 'socio', (string) $p2['email'], 'proxenitor2_reenvio' );

		return new WP_REST_Response( array( 'enviado' => true, 'email' => (string) $p2['email'] ), 200 );
	}

	/**
	 * POST /admin/socio/<email>/baixa/directa — «Dar de baixa» from the member's
	 * edit panel (1.80.0). Same effect as confirming a requested baixa: refuses
	 * while a child has a current enrolment, needs the explicit exception while the
	 * course is running, then children + both parents to baixa and email to each.
	 *
	 * @since  1.80.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function baixa_directa( WP_REST_Request $request ) {
		global $wpdb;
		$email = ANPA_Socios_Admin_Payload::sanitise_email( rawurldecode( (string) $request->get_param( 'email' ) ) );
		if ( null === $email ) {
			return new WP_Error( 'anpa_admin_invalid', __( 'Email inválido', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( ANPA_Socios_Roles::is_protected_admin( $email, ANPA_Socios_Config::master_email() ) ) {
			return new WP_Error( 'anpa_admin_protected_root', 'O administrador raíz non pode ser dado de baixa', array( 'status' => 403 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- precondition lookup.
		$estado = $wpdb->get_var( $wpdb->prepare( 'SELECT estado FROM ' . ANPA_Socios_DB::tabela_socios() . ' WHERE email = %s', $email ) );
		if ( 'activo' !== $estado ) {
			return new WP_Error( 'anpa_admin_non_activo', __( 'Só se pode dar de baixa a un socio/a activo/a.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$curso     = ANPA_Socios_Admin_Baixas_Handler::curso_para_baixas();
		$excepcion = ! empty( ANPA_Socios_Admin_Shared::json_body( $request )['excepcion'] );
		if ( $curso['en_marcha'] && ! $excepcion ) {
			return new WP_Error(
				'anpa_baixa_curso_en_marcha',
				sprintf(
					/* translators: %s: end of the course. */
					__( 'O curso está en marcha: segundo as condicións da alta, a baixa non se fai efectiva ata o remate do curso (%s). Dala agora sería unha excepción.', 'anpa-socios' ),
					(string) $curso['remate_texto']
				),
				array( 'status' => 409, 'remate' => (string) $curso['remate'] )
			);
		}
		$r = ANPA_Socios_Baixa_Familia::executar( $request, $email, $excepcion ? 'baixa_directa_excepcion' : 'baixa_directa', false );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return new WP_REST_Response( $r, 200 );
	}

	/**
	 * GET /admin/socios/stats — count socios with empty telefono/nif.
	 *
	 * @since  1.21.0
	 * @return WP_REST_Response
	 */
	public static function socios_stats(): WP_REST_Response {
		global $wpdb;
		$table = $wpdb->prefix . 'anpa_socios';

		// The master account is an operational admin, not a real socio: it has
		// no NIF/telefono/banking on purpose, so it is EXCLUDED from every count
		// (incomplete-data warning and totals) — see also list_socios().
		$total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE rol <> 'master'" );
		$activos   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE estado = 'activo' AND rol <> 'master'" );
		$sem_tel   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE (telefono IS NULL OR telefono = '') AND estado = 'activo' AND rol <> 'master'" );
		$sem_nif   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE (nif IS NULL OR nif = '') AND estado = 'activo' AND rol <> 'master'" );
		$sem_ambos = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE (telefono IS NULL OR telefono = '') AND (nif IS NULL OR nif = '') AND estado = 'activo' AND rol <> 'master'" );

		return new WP_REST_Response( array(
			'total_socios'     => $total,
			'activos'          => $activos,
			'sem_telefono'     => $sem_tel,
			'sem_nif'          => $sem_nif,
			'sem_ambos'        => $sem_ambos,
		), 200 );
	}

	/**
	 * GET /admin/config — system configuration for the admin UI.
	 *
	 * Returns cursos, aulas and other dynamic values so the frontend
	 * never hardcodes them. Cursos and aulas come from the dynamic
	 * per-curso_escolar structure (falling back to CURSO_VALIDOS/GRUPO_VALIDOS
	 * when no structure is configured for the current year).
	 *
	 * @since  1.21.0
	 * @return WP_REST_Response
	 */
	public static function get_config(): WP_REST_Response {
		$curso_escolar = ANPA_Socios_Curso_Escolar::current();
		return new WP_REST_Response( array(
			'cursos'   => ANPA_Socios_Admin_Payload::dynamic_curso_validos( $curso_escolar ),
			'aulas'    => ANPA_Socios_Admin_Payload::dynamic_aula_validos( $curso_escolar ),
			'defaults' => array(
				'provincia' => ANPA_Socios_Config::default_province(),
				'poboacion' => ANPA_Socios_Config::default_town(),
			),
		), 200 );
	}
}
