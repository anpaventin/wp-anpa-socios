<?php
/**
 * Socio-facing REST endpoints for extraescolar enrolment (fase7 PR-7d).
 *
 * Authorization reuses the canonical member-area session
 * (`ANPA_Socios_Area_REST::permission_area_session`). Every mutation is
 * scoped to the authenticated socio's own fillos (no IDOR): a fillo id from
 * the client is only honoured when it belongs to the caller's email.
 *
 * @since  1.9.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parent self-enrolment surface.
 *
 * @since 1.9.0
 */
final class ANPA_Socios_Extraescolares_REST {

	/**
	 * REST namespace shared with the member area.
	 *
	 * @since 1.9.0
	 * @var string
	 */
	const REST_NAMESPACE = 'anpa-socios/v1';

	/**
	 * Registers the socio enrolment routes.
	 *
	 * @since  1.9.0
	 * @return void
	 */
	public static function register_routes(): void {
		// 1.127.0: no routes while the module is off (as the collaborators module).
		if ( ! ANPA_Socios_Extraescolares_Modulo::activo() ) {
			return;
		}
		register_rest_route( self::REST_NAMESPACE, '/area/extraescolares', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_oferta' ),
			'permission_callback' => array( 'ANPA_Socios_Area_REST', 'permission_area_session' ),
			'args'                => array(
				'fillo_id' => array(
					'required'          => false,
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
				),
			),
		) );
		register_rest_route( self::REST_NAMESPACE, '/area/fillo/(?P<id>\d+)/matricula', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'enrol' ),
			'permission_callback' => array( 'ANPA_Socios_Area_REST', 'permission_area_session' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/area/me/matriculas', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_minhas' ),
			'permission_callback' => array( 'ANPA_Socios_Area_REST', 'permission_area_session' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/area/matricula/(?P<id>\d+)/baixa', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'request_baixa' ),
			'permission_callback' => array( 'ANPA_Socios_Area_REST', 'permission_area_session' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/area/matricula/(?P<id>\d+)/baixa/cancel', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'cancel_baixa' ),
			'permission_callback' => array( 'ANPA_Socios_Area_REST', 'permission_area_session' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/area/matricula/(?P<id>\d+)/oferta/aceptar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'accept_oferta' ),
			'permission_callback' => array( 'ANPA_Socios_Area_REST', 'permission_area_session' ),
		) );
		// 1.85.0: turn the offered place down (stays on the list, at the end).
		register_rest_route( self::REST_NAMESPACE, '/area/matricula/(?P<id>\d+)/oferta/rexeitar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'rexeitar_oferta' ),
			'permission_callback' => array( 'ANPA_Socios_Area_REST', 'permission_area_session' ),
		) );
	}

	/**
	 * GET /area/extraescolares — active activities + their open groups with
	 * current occupancy, for the enrolment picker.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function list_oferta( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$act_t = ANPA_Socios_DB::tabela_actividades();

		$gru_t = ANPA_Socios_DB::tabela_grupos();
		$mat_t = ANPA_Socios_DB::tabela_matriculas();
		$curso = ANPA_Socios_Curso_Activo::get();
		if ( null === $curso ) {
			return new WP_REST_Response( array(), 200 );
		}
		// 1.68.0: with the course active but the trimester window CLOSED the offer
		// is still listed; enrol() then creates the request as «pendente_aprobacion»
		// for the junta. The response says so, so the area can warn the family.
		// 1.93.0: «abertas» here = the family enrols directly (no approval). With enrolments open all
		// year every request waits for approval, so the area shows the pending notice.
		$abertas = self::course_is_open( $curso ) && ! ANPA_Socios_Config::inscricions_todo_curso();

		$fillo_id    = (int) $request->get_param( 'fillo_id' );
		$curso_fillo = null;
		$nivel_fillo_id = null;
		$sen_curso   = false;
		$sql         = "SELECT DISTINCT a.id, a.nome, a.descripcion FROM {$act_t} a INNER JOIN {$gru_t} offered ON offered.actividad_id = a.id AND offered.curso_escolar = %s AND offered.estado IN ('aberto','sen_minimo') WHERE a.estado = 'activo' AND a.sen_inscricion = 0";
		$params      = array( $curso );

		// R-F1: optional fillo_id filters out already-enrolled activities.
		if ( $fillo_id > 0 ) {
			$familia_id = self::current_familia_id( $request );
			if ( $familia_id > 0 && null !== self::fetch_owned_fillo( $fillo_id, $familia_id ) ) {
				// 1.68.0: an enrolment that is not «baixa» hides the activity whatever its
				// trimester (a T1 place carries on in T2; the old per-trimester filter let
				// the same child enrol twice).
				$sql      .= " AND NOT EXISTS (SELECT 1 FROM {$mat_t} WHERE activitad_id = a.id AND fillo_id = %d AND estado <> 'baixa')";
				$params[]  = $fillo_id;

				$fc_t   = ANPA_Socios_DB::tabela_fillos_cursos();
				$fc_row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT curso, nivel_id FROM {$fc_t} WHERE fillo_id = %d AND curso_escolar = %s LIMIT 1",
						$fillo_id,
						$curso
					),
					ARRAY_A
				);
				if ( is_array( $fc_row ) ) {
					$curso_fillo = (string) $fc_row['curso'];
					$nivel_fillo_id = (int) ( $fc_row['nivel_id'] ?? 0 );
				} else {
					$sen_curso = true;
				}
			}
		}

		$sql .= ' ORDER BY nome ASC';
		$acts = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		$acts = is_array( $acts ) ? $acts : array();

		$out = array();
		foreach ( $acts as $act ) {
			$grupos = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, nome, horario, curso_escolar, franxa, dias, max_pupilos, estado FROM {$gru_t} WHERE actividad_id = %d AND curso_escolar = %s AND estado IN ('aberto','sen_minimo') ORDER BY franxa ASC, nome ASC, id ASC",
					(int) $act['id'],
					$curso
				),
				ARRAY_A
			);
			$grupos = is_array( $grupos ) ? $grupos : array();
			if ( array() === $grupos ) {
				continue;
			}

			$grupo_out = array();
			foreach ( $grupos as $g ) {
				$grupo_niveis = ANPA_Socios_DB::get_niveis_for_grupo( (int) $g['id'] );
				if ( array() === $grupo_niveis ) {
					continue;
				}
				if ( $nivel_fillo_id > 0 && ! in_array( $nivel_fillo_id, $grupo_niveis, true ) ) {
					continue;
				}

				$gate_payload = array(
					'estado'          => 'aberto',
					'cursos'          => array( (string) $g['curso_escolar'] ),
					'niveis_por_ano' => array( (string) $g['curso_escolar'] => $grupo_niveis ),
					'franxa'          => (string) $g['franxa'],
					'dias'            => (string) $g['dias'],
				);
				$meal_conflicts = ANPA_Socios_Grupo_Comedor_Gate::conflicts_for_series( $gate_payload, false );
				if ( is_wp_error( $meal_conflicts ) || array() !== $meal_conflicts ) {
					continue;
				}

				$activos = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(1) FROM {$mat_t} WHERE grupo_id = %d AND estado = 'activo'",
						(int) $g['id']
					)
				);
				$grupo_out[] = array(
					'id'          => (int) $g['id'],
					'nome'        => $g['nome'],
					'horario'     => $g['horario'],
					'horario_label' => ANPA_Socios_Grupo_Serie::horario_label( (string) $g['horario'] ),
					'franxa'      => $g['franxa'],
					'dias'        => $g['dias'],
					'max_pupilos' => (int) $g['max_pupilos'],
					'activos'     => $activos,
					'cheo'        => (int) $g['max_pupilos'] > 0 && $activos >= (int) $g['max_pupilos'],
				);
			}

			if ( array() === $grupo_out ) {
				continue;
			}

			$out[] = array(
				'id'          => (int) $act['id'],
				'nome'        => $act['nome'],
				'descripcion' => $act['descripcion'],
				'grupos'      => $grupo_out,
			);
		}

		if ( $sen_curso || ! $abertas ) {
			$resp = array(
				'activities'         => $out,
				'matriculas_abertas' => $abertas,
			);
			if ( $sen_curso ) {
				$resp['sen_curso'] = $fillo_id;
			}
			return new WP_REST_Response( $resp, 200 );
		}

		return new WP_REST_Response( $out, 200 );
	}

	/**
	 * POST /area/fillo/<id>/matricula — enrol a fillo into a chosen group.
	 *
	 * Body: { actividad_id, grupo_id }. Immediate `activo` when the group is
	 * open and below capacity; otherwise `lista_espera` with the next position.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function enrol( WP_REST_Request $request ) {
		global $wpdb;

		$email = self::current_email( $request );
		if ( '' === $email ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}

		$familia_id = self::current_familia_id( $request );
		if ( 0 === $familia_id ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}

		$fillo_id = (int) $request->get_param( 'id' );
		$fillo    = self::fetch_owned_fillo( $fillo_id, $familia_id );
		if ( null === $fillo ) {
			return self::err( 'anpa_extra_not_found', 'Non atopado', 404 );
		}

		// Banking gate: a family without COMPLETE SEPA banking details (IBAN,
		// titular NIF, address and authorization) cannot enrol children in
		// activities, since enrolment implies the direct-debit charge.
		if ( ! ANPA_Socios_Domiciliacion::is_complete( $familia_id ) ) {
			return self::err(
				'anpa_extra_sen_banca',
				'Para matricular en actividades debes ter os datos bancarios completos. Vai a «Conta / IBAN», cúbreos e garda antes de continuar.',
				409
			);
		}

		$body         = self::json_body( $request );
		$actividad_id = isset( $body['actividad_id'] ) ? (int) $body['actividad_id'] : 0;
		$grupo_id     = isset( $body['grupo_id'] ) ? (int) $body['grupo_id'] : 0;
		if ( $actividad_id <= 0 || $grupo_id <= 0 ) {
			return self::err( 'anpa_extra_invalid_payload', 'Escolle a actividade e o grupo (día e hora) antes de confirmar.', 400 );
		}

		$gru_t = ANPA_Socios_DB::tabela_grupos();
		$grupo = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT g.id, g.actividad_id, g.curso_escolar, g.nome, g.horario, g.franxa, g.dias, g.max_pupilos, g.estado
				 FROM {$gru_t} g
				 WHERE g.id = %d",
				$grupo_id
			),
			ARRAY_A
		);
		if ( ! is_array( $grupo ) || (int) $grupo['actividad_id'] !== $actividad_id ) {
			return self::err( 'anpa_extra_grupo', 'Grupo non válido para esa actividade', 400 );
		}
		if ( ! self::course_is_active( (string) $grupo['curso_escolar'] ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}

		// Curso fit: use anpa_fillos_cursos for the group's curso_escolar.
		// If the fillo has no assignment for that course, enrolment is blocked
		// until the family/admin assigns curso+aula explicitly.
		$curso_act  = (string) $grupo['curso_escolar'];
		$fc_t       = ANPA_Socios_DB::tabela_fillos_cursos();
		$fc_row     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT curso, aula, nivel_id FROM {$fc_t} WHERE fillo_id = %d AND curso_escolar = %s LIMIT 1",
				$fillo_id,
				$curso_act
			),
			ARRAY_A
		);
		if ( is_array( $fc_row ) ) {
			// Dynamic fit: the annual fillo level must be explicitly linked to the group.
			$nivel_id = (int) ( $fc_row['nivel_id'] ?? 0 );
			if ( $nivel_id <= 0 || ! in_array( $nivel_id, ANPA_Socios_DB::get_niveis_for_grupo( $grupo_id ), true ) ) {
				return self::err( 'anpa_extra_curso', 'O curso do alumno/a non encaixa neste grupo', 400 );
			}
			// 1.54.0: the classroom letter is mandatory to enrol (it was cleared for
			// every child on 2026-09-11 and after each level change).
			if ( '' === trim( (string) ( $fc_row['aula'] ?? '' ) ) ) {
				return self::err( 'anpa_extra_sen_aula', 'Este alumno/a non ten indicada a aula (letra da clase) do curso actual. Vai a «Fillos/as», pulsa «Editar», escolle o curso e a aula e garda antes de matricular.', 409 );
			}
		} else {
			// R-H1: no assignment for this course → reject with specific error.
			return self::err(
				'anpa_fillo_sen_curso',
				'Este alumno/a non ten curso asignado para o curso escolar actual. Asigna o seu curso e grupo antes de continuar.',
				409
			);
		}

		// 1.68.0: the trimester follows the course's operative dates — the same rule
		// as the enrolment window — instead of the calendar month.
		$trimestre = self::trimestre_actual( $curso_act );
		$mat_t     = ANPA_Socios_DB::tabela_matriculas();
		$gn_t      = ANPA_Socios_DB::tabela_grupos_niveis();

		// Serialize concurrent enrolments for this group so the capacity check is
		// atomic (prevents two requests both taking the last seat). The group row
		// is locked FOR UPDATE for the duration of the transaction.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::err( 'anpa_extra_db', 'Erro interno ao matricular', 500 );
		}
		$modo = self::lock_open_course_mode( $curso_act );
		if ( is_wp_error( $modo ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $modo;
		}
		// 1.68.0: course active but window closed → the request waits for the junta.
		$pendente = ( 'pendente' === $modo );
		// 1.93.0: enrolments open all year → every new request waits for approval
		// (the junta's or the automatic one), also during the initial free period.
		if ( ANPA_Socios_Config::inscricions_todo_curso() ) {
			$pendente = true;
		}

		$wpdb->last_error = '';
		$locked = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, curso_escolar, horario, franxa, dias, max_pupilos, estado, aviso_comezo_en FROM {$gru_t} WHERE id = %d FOR UPDATE", $grupo_id ),
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Erro interno ao matricular', 500 );
		}
		if ( ! is_array( $locked ) || $curso_act !== (string) $locked['curso_escolar'] ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_grupo', 'Grupo non válido', 400 );
		}
		if ( ANPA_Socios_Grupo_Serie::ESTADO_DESHABILITADO === (string) $locked['estado'] ) {
			// 1.50.0: «pechado» still queues new requests; «deshabilitado» rejects them outright.
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_grupo_deshabilitado', 'Este grupo está deshabilitado e non admite matrículas.', 409 );
		}
		// 1.72.0: a group already created (reopened before the 2nd/3rd trimester) takes
		// new requests like an out-of-window one: pending the junta's approval.
		if ( ANPA_Socios_Aviso_Matricula::grupo_creado( ANPA_Socios_Season::ESTADO_ACTIVO, null === ( $locked['aviso_comezo_en'] ?? null ) ? null : (string) $locked['aviso_comezo_en'] ) ) {
			$pendente = true;
		}
		// 1.87.0: an activity that needs no enrolment takes none.
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT sen_inscricion FROM ' . ANPA_Socios_DB::tabela_actividades() . ' WHERE id = %d', $actividad_id ) ) > 0 ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_sen_inscricion', 'Esta actividade non precisa inscrición.', 409 );
		}
		// 1.85.0: a group «sen mínimo» (not created yet) takes requests for the junta to approve.
		if ( ANPA_Socios_Grupo_Serie::ESTADO_SEN_MINIMO === (string) $locked['estado'] ) {
			$pendente = true;
		}

		$wpdb->last_error = '';
		$locked_niveis = $wpdb->get_col( $wpdb->prepare(
			"SELECT nivel_id FROM {$gn_t} WHERE grupo_id = %d ORDER BY nivel_id FOR UPDATE",
			$grupo_id
		) );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $locked_niveis ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Non se puideron comprobar os niveis do grupo', 500 );
		}
		$locked_niveis = array_map( 'intval', $locked_niveis );
		if ( ! in_array( $nivel_id, $locked_niveis, true ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_curso', 'O curso do alumno/a non encaixa neste grupo', 409 );
		}

		$autorizacions = self::validate_authorisations( $body, (string) $locked['horario'], (string) $locked['franxa'] );
		if ( is_wp_error( $autorizacions ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $autorizacions;
		}

		$gate_payload = array(
			'estado'          => 'aberto',
			'cursos'          => array( (string) $locked['curso_escolar'] ),
			'niveis_por_ano' => array( (string) $locked['curso_escolar'] => array( $nivel_id ) ),
			'franxa'          => (string) $locked['franxa'],
			'dias'            => (string) $locked['dias'],
		);
		$meal_conflicts = ANPA_Socios_Grupo_Comedor_Gate::conflicts_for_series( $gate_payload );
		if ( is_wp_error( $meal_conflicts ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Non se puido comprobar a dispoñibilidade horaria', 500 );
		}
		if ( array() !== $meal_conflicts ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_grupo_comedor_conflict', 'Este grupo coincide co horario de comedor do nivel seleccionado.', 409 );
		}

		// One non-baixa matrícula per fillo + activity (under lock). 1.68.0: whatever
		// the trimester — a place taken in T1 is still taken in T2.
		$wpdb->last_error = '';
		$existing_result  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM {$mat_t} WHERE fillo_id = %d AND activitad_id = %d AND estado <> 'baixa'",
				$fillo_id,
				$actividad_id
			)
		);
		if ( '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Erro interno ao matricular', 500 );
		}
		$existing = (int) $existing_result;
		if ( $existing > 0 ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_dup', 'Este alumno/a xa está matriculado nesta actividade', 409 );
		}

		// Capacity gate → activo or lista_espera. 1.68.0: every place of the group counts,
		// not only the current trimester's. 1.85.0: an outstanding offer and an accepted
		// offer waiting for the junta keep their place (ANPA_Socios_Lista_Espera::ocupadas).
		$wpdb->last_error = '';
		$activos          = ANPA_Socios_Lista_Espera::ocupadas( $grupo_id );
		if ( '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Erro interno ao matricular', 500 );
		}
		// 1.85.0: while somebody waits for this group, a newcomer queues behind them.
		// 1.87.0: max 0 = no limit.
		$full = ( 'pechado' === (string) $locked['estado'] ) || ( (int) $locked['max_pupilos'] > 0 && $activos >= (int) $locked['max_pupilos'] ) || ANPA_Socios_Lista_Espera::en_espera( $grupo_id ) > 0;

		$estado = $pendente ? ANPA_Socios_Matricula_Estado::PENDENTE_APROBACION : ( $full ? 'lista_espera' : 'activo' );
		// 1.85.0: «posición» = place in THIS group's waiting list (only waiting rows have one).
		$posicion = 'lista_espera' === $estado ? ANPA_Socios_Lista_Espera::seguinte_posicion( $grupo_id ) : null;

		$fields = array(
			'grupo_id'                   => $grupo_id,
			'estado'                     => $estado,
			'posicion'                   => $posicion,
			'baixa_en'                   => null,
			'autorizacion_comedor'       => $autorizacions['autorizacion_comedor'],
			'tarde_transicion'           => $autorizacions['tarde_transicion'],
			'tardes_divertidas_continua' => $autorizacions['tardes_divertidas_continua'],
			'recollida_autorizada'       => $autorizacions['recollida_autorizada'],
			'cesion_datos_empresa'       => $autorizacions['cesion_datos_empresa'],
			'actualizado_en'             => current_time( 'mysql' ),
			// 1.93.0: a reused baixa row must not carry an old offer (it would count as a held
			// place and be approved past the limit) nor an old company-reported baixa date.
			'oferta_token'               => null,
			'oferta_expira'              => null,
			'oferta_aceptada_en'         => null,
			'baixa_efectiva_en'          => null,
		);

		// A prior 'baixa' row for the same (fillo, activity, trimester) collides
		// with the unique key on INSERT — reactivate it instead of failing.
		$wpdb->last_error = '';
		$baixa_result     = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$mat_t} WHERE fillo_id = %d AND activitad_id = %d AND trimestre = %d AND estado = 'baixa' LIMIT 1",
				$fillo_id,
				$actividad_id,
				$trimestre
			)
		);
		if ( '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Erro interno ao matricular', 500 );
		}
		$baixa_id = (int) $baixa_result;

		if ( $baixa_id > 0 ) {
			$ok     = $wpdb->update( $mat_t, $fields, array( 'id' => $baixa_id ) );
			$mat_id = $baixa_id;
			// 1.93.0: it is a new request: its waiting time (automatic approval, order in Aprobacións) starts now.
			if ( false !== $ok ) {
				$ok = $wpdb->query( $wpdb->prepare( "UPDATE {$mat_t} SET creado_en = NOW() WHERE id = %d", $baixa_id ) );
			}
		} else {
			$insert_data = array_merge(
				array(
					'fillo_id'     => $fillo_id,
					'activitad_id' => $actividad_id,
					'trimestre'    => $trimestre,
				),
				$fields
			);
			$ok     = $wpdb->insert( $mat_t, $insert_data );
			$mat_id = (int) $wpdb->insert_id;
		}

		if ( false === $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Erro interno ao matricular', 500 );
		}

		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db', 'Erro interno ao matricular', 500 );
		}

		ANPA_Socios_Admin_Shared::write_audit_actor( $email, 'socio', 'matricula', (string) $mat_id, $pendente ? 'matricula_pendente' : 'matricula_creada_' . $estado );

		if ( $pendente ) {
			// 1.68.0: tell the family the request waits for the junta (both parents).
			// 1.93.0: with the group's real state; never a word about the automatic approval.
			$alumno     = self::pupil_name( $fillo_id );
			$actividade = self::activity_name( $actividad_id );
			$grupo_lbl  = ANPA_Socios_Admin_Matriculas_Handler::grupo_label( (string) $grupo['nome'], (string) $locked['horario'], (string) $locked['franxa'], (string) $locked['dias'] );
			$emails     = ANPA_Socios_Admin_Matriculas_Handler::familia_emails_por_fillo( $fillo_id );
			$frase      = ANPA_Socios_Email::estado_grupo_familia( $grupo_id, ANPA_Socios_Estado_Grupo_Texto::PENDENTE );
			foreach ( array() === $emails ? array( $email ) : $emails as $to ) {
				ANPA_Socios_Email::enviar_matricula_pendente( $to, $alumno, $actividade, $grupo_lbl, $frase );
			}
			// 1.92.0: and the junta (email and/or Telegram, Axustes xerais → Correos e avisos).
			ANPA_Socios_Email::enviar_aviso_matricula_pendente_xunta( $email, $alumno, $actividade, $grupo_lbl, false, $grupo_id );
		} else {
			// 1.93.0: a direct enrolment (free period of the per-trimester mode) is confirmed too.
			ANPA_Socios_Admin_Matriculas_Handler::enviar_confirmacion( $mat_id, $grupo_id, $estado, (int) $posicion );
		}

		return new WP_REST_Response( array(
			'id'        => $mat_id,
			'estado'    => $estado,
			'posicion'  => $pendente ? null : $posicion,
			'trimestre' => $trimestre,
			'pendente'  => $pendente,
		), 201 );
	}

	/**
	 * GET /area/me/matriculas — the socio's fillos' enrolments.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_minhas( WP_REST_Request $request ) {
		global $wpdb;

		$familia_id = self::current_familia_id( $request );
		if ( 0 === $familia_id ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}

		$mat_t   = ANPA_Socios_DB::tabela_matriculas();
		$fil_t   = ANPA_Socios_DB::tabela_fillos();
		$act_t   = ANPA_Socios_DB::tabela_actividades();
		$gru_t   = ANPA_Socios_DB::tabela_grupos();

		$curso_filter = $request->get_param( 'curso_escolar' );
		$sql  = "SELECT m.id, m.estado, m.posicion, m.trimestre, m.grupo_id, m.oferta_aceptada_en,
			        f.id AS fillo_id, f.nome AS fillo_nome, f.apelidos AS fillo_apelidos,
			        a.nome AS actividade, g.curso_escolar, g.nome AS grupo_nome, g.horario, g.franxa, g.dias
			 FROM {$mat_t} m
			 INNER JOIN {$fil_t} f ON f.id = m.fillo_id
			 LEFT JOIN {$act_t} a ON a.id = m.activitad_id
			 LEFT JOIN {$gru_t} g ON g.id = m.grupo_id
			 WHERE f.familia_id = %d";
		$params = array( $familia_id );

		if ( $curso_filter && ANPA_Socios_Curso_Escolar::is_valid( $curso_filter ) ) {
			$sql    .= ' AND g.curso_escolar = %s';
			$params[] = $curso_filter;
		}

		$sql  .= ' ORDER BY m.id DESC';
		$rows  = $wpdb->get_results(
			$wpdb->prepare( $sql, $params ),
			ARRAY_A
		);

		$data = is_array( $rows ) ? $rows : array();


		// Send only the current course plus school years where this family has
		// enrolments. Past years should be selectable only when there is actual
		// history for the family.
		$current = ANPA_Socios_Curso_Activo::get();
		$cursos  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT g.curso_escolar
				 FROM {$mat_t} m
				 INNER JOIN {$fil_t} f ON f.id = m.fillo_id
				 LEFT JOIN {$gru_t} g ON g.id = m.grupo_id
				 WHERE f.familia_id = %d AND g.curso_escolar IS NOT NULL AND g.curso_escolar <> ''
				 ORDER BY g.curso_escolar DESC",
				$familia_id
			)
		);
		$base_courses = null === $current ? array() : array( $current );
		$cursos       = is_array( $cursos ) ? array_values( array_unique( array_merge( $base_courses, $cursos ) ) ) : $base_courses;

		return new WP_REST_Response(
			array(
				'matriculas'          => $data,
				'current'             => $current,
				'available_courses'   => $cursos,
			),
			200
		);
	}

	// ──────────────────────────────────────────────
	// fase7 PR-7f: socio baixa / cancel / accept offer
	// ──────────────────────────────────────────────

	/**
	 * POST /area/matricula/<id>/baixa — request baixa of an enrolment.
	 *
	 * Active enrolment → estado=baixa_solicitada + email the junta (effective on
	 * admin confirm). A waitlisted/offered enrolment leaves immediately (baixa)
	 * and the group's waitlist is renumbered (offer advances if it was offered).
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function request_baixa( WP_REST_Request $request ) {
		global $wpdb;

		$email = self::current_email( $request );
		if ( '' === $email ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}

		$familia_id = self::current_familia_id( $request );
		if ( 0 === $familia_id ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}

		$mat = self::fetch_owned_matricula( (int) $request->get_param( 'id' ), $familia_id );
		if ( null === $mat ) {
			return self::err( 'anpa_extra_not_found', 'Non atopado', 404 );
		}
		// 1.68.0: a request still pending the junta's approval is simply withdrawn
		// (no seat was taken, nobody to notify). Allowed while the course is active,
		// window open or not — that is precisely when pending requests exist.
		if ( ANPA_Socios_Matricula_Estado::pode_retirar( (string) $mat['estado'] ) ) {
			return self::retirar_pendente( $mat, $email );
		}
		// 1.93.0: a family may ask for a baixa (or leave the waiting list) whenever the course is
		// active, free period open or not; the effects depend on the group (Baixa_Extraescolar_Efectos).
		if ( ! self::course_is_active( (string) ( $mat['curso_escolar'] ?? '' ) ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}

		$mat_t = ANPA_Socios_DB::tabela_matriculas();
		$id    = (int) $mat['id'];
		$curso = (string) ( $mat['curso_escolar'] ?? '' );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		$course_error = self::lock_open_course_mode( $curso );
		if ( is_wp_error( $course_error ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $course_error;
		}
		$grupo_id    = (int) $mat['grupo_id'];
		$group_error = self::lock_group_course( $grupo_id, $curso );
		if ( is_wp_error( $group_error ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $group_error;
		}
		$wpdb->last_error = '';
		$locked_mat = self::fetch_owned_matricula( $id, $familia_id, true );
		if ( '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		if ( ! is_array( $locked_mat ) || $grupo_id !== (int) $locked_mat['grupo_id'] ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}
		$mat = $locked_mat;

		if ( 'activo' === $mat['estado'] ) {
			$updated = $wpdb->update(
				$mat_t,
				array( 'estado' => 'baixa_solicitada', 'actualizado_en' => current_time( 'mysql' ) ),
				array( 'id' => $id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			if ( false === $updated ) {
				$wpdb->query( 'ROLLBACK' );
				return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				$wpdb->query( 'ROLLBACK' );
				return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
			}
			// 1.91.0: a family request is never a company-reported (self-effective) baixa.
			ANPA_Socios_Baixa_Programada_Service::limpar( $id );
			$alumno_nome     = self::pupil_name( (int) $mat['fillo_id'] );
			$actividade_nome = self::activity_name( (int) $mat['activitad_id'] );
			ANPA_Socios_Email::enviar_aviso_baixa_extraescolar( $email, $alumno_nome, $actividade_nome );
			// 1.62.0: acknowledge to the family — manual process, a few days, confirmation email will follow.
			ANPA_Socios_Email::enviar_baixa_extraescolar_solicitada( $email, $alumno_nome, $actividade_nome );
			ANPA_Socios_Admin_Shared::write_audit_actor( $email, 'socio', 'matricula', (string) $id, 'matricula_baixa_solicitada' );
			return new WP_REST_Response( array( 'id' => $id, 'estado' => 'baixa_solicitada' ), 200 );
		}

		if ( in_array( $mat['estado'], array( 'lista_espera', 'oferta' ), true ) ) {
			$wpdb->last_error = '';
			$affected = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$mat_t} SET estado = 'baixa', baixa_en = %s, oferta_token = NULL, oferta_expira = NULL, actualizado_en = %s WHERE id = %d AND estado IN ('lista_espera','oferta')",
					current_time( 'mysql' ),
					current_time( 'mysql' ),
					$id
				)
			);
			if ( false === $affected || '' !== (string) $wpdb->last_error ) {
				$wpdb->query( 'ROLLBACK' );
				return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
			}
			if ( 1 !== (int) $affected ) {
				$wpdb->query( 'ROLLBACK' );
				return self::err( 'anpa_extra_estado', 'Esta matrícula xa non admite baixa neste estado', 409 );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				$wpdb->query( 'ROLLBACK' );
				return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
			}
			// 1.85.0: the group's waiting list closes the gap (positions per group).
			ANPA_Socios_Lista_Espera::renumerar( (int) $mat['grupo_id'] );
			if ( 'oferta' === $mat['estado'] ) {
				ANPA_Socios_Extraescolar_Offers::offer_next( (int) $mat['grupo_id'], (int) $mat['trimestre'], (int) $id );
			}
			ANPA_Socios_Admin_Shared::write_audit_actor( $email, 'socio', 'matricula', (string) $id, 'matricula_baixa' );
			return new WP_REST_Response( array( 'id' => $id, 'estado' => 'baixa' ), 200 );
		}

		$wpdb->query( 'ROLLBACK' );
		return self::err( 'anpa_extra_estado', 'Esta matrícula non admite baixa neste estado', 409 );
	}

	/**
	 * POST /area/matricula/<id>/baixa/cancel — cancel a pending baixa request.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cancel_baixa( WP_REST_Request $request ) {
		global $wpdb;

		$familia_id = self::current_familia_id( $request );
		if ( 0 === $familia_id ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}

		$mat = self::fetch_owned_matricula( (int) $request->get_param( 'id' ), $familia_id );
		if ( null === $mat || 'baixa_solicitada' !== $mat['estado'] ) {
			return self::err( 'anpa_extra_not_found', 'Non atopado', 404 );
		}
		// 1.91.0: a baixa the company reported (the family says it is a mistake) can be
		// cancelled while the course is active, window open or not: the place was kept.
		// 1.93.0: the same for a baixa the family asked for (it was blocked with the window closed).
		$programada = ANPA_Socios_Baixa_Programada_Service::e_programada( (int) $mat['id'] );
		if ( ! self::course_is_active( (string) ( $mat['curso_escolar'] ?? '' ) ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}
		$curso = (string) ( $mat['curso_escolar'] ?? '' );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		$course_error = self::lock_open_course_mode( $curso );
		if ( is_wp_error( $course_error ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $course_error;
		}
		$grupo_id    = (int) $mat['grupo_id'];
		$group_error = self::lock_group_course( $grupo_id, $curso );
		if ( is_wp_error( $group_error ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $group_error;
		}
		$wpdb->last_error = '';
		$locked_mat = self::fetch_owned_matricula( (int) $mat['id'], $familia_id, true );
		if ( '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		if ( ! is_array( $locked_mat )
			|| $grupo_id !== (int) $locked_mat['grupo_id']
			|| 'baixa_solicitada' !== (string) $locked_mat['estado'] ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_not_found', 'Non atopado', 404 );
		}
		$mat = $locked_mat;

		$updated = $wpdb->update(
			ANPA_Socios_DB::tabela_matriculas(),
			array( 'estado' => 'activo', 'actualizado_en' => current_time( 'mysql' ) ),
			array( 'id' => (int) $mat['id'] ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		if ( false === $updated ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}

		ANPA_Socios_Admin_Shared::write_audit_actor( self::current_email( $request ), 'socio', 'matricula', (string) $mat['id'], 'matricula_baixa_cancelada' );
		ANPA_Socios_Baixa_Programada_Service::limpar( (int) $mat['id'] );
		ANPA_Socios_Baixa_Programada_Service::anulada( (int) $mat['id'], $programada, self::current_email( $request ), 'socio' );
		return new WP_REST_Response( array( 'id' => (int) $mat['id'], 'estado' => 'activo' ), 200 );
	}

	/**
	 * POST /area/matricula/<id>/oferta/aceptar — accept a waitlist offer.
	 *
	 * Gated by the authenticated area session + ownership + estado=oferta +
	 * not expired (the offer is single-use: accepting flips it to activo).
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	/**
	 * POST /area/matricula/<id>/oferta/rexeitar — the family turns the offered
	 * place down (1.85.0): it stays on the waiting list, at the end, and the
	 * place goes to the next one.
	 *
	 * @since  1.85.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rexeitar_oferta( WP_REST_Request $request ) {
		$familia_id = self::current_familia_id( $request );
		if ( 0 === $familia_id ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}
		$mat = self::fetch_owned_matricula( (int) $request->get_param( 'id' ), $familia_id );
		if ( null === $mat || 'oferta' !== $mat['estado'] ) {
			return self::err( 'anpa_extra_not_found', 'Non atopado', 404 );
		}
		if ( ! ANPA_Socios_Extraescolar_Offers::decline_and_advance( (int) $mat['id'], 'rexeitada', self::current_email( $request ), 'socio' ) ) {
			return self::err( 'anpa_extra_oferta_estado', 'A oferta xa non está dispoñible', 409 );
		}
		return new WP_REST_Response( array( 'id' => (int) $mat['id'], 'estado' => 'lista_espera' ), 200 );
	}

	public static function accept_oferta( WP_REST_Request $request ) {
		global $wpdb;

		$familia_id = self::current_familia_id( $request );
		if ( 0 === $familia_id ) {
			return self::err( 'anpa_extra_invalid', 'Sesión inválida ou caducada', 401 );
		}

		$mat = self::fetch_owned_matricula( (int) $request->get_param( 'id' ), $familia_id );
		if ( null === $mat || 'oferta' !== $mat['estado'] ) {
			return self::err( 'anpa_extra_not_found', 'Non atopado', 404 );
		}
		// 1.71.0: an offer is a freed place the family is entitled to: it can be accepted
		// while the course is active, also mid-course with the enrolment window closed.
		if ( ! self::course_is_active( (string) ( $mat['curso_escolar'] ?? '' ) ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}

		$curso = (string) ( $mat['curso_escolar'] ?? '' );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		// Locks the course (and the trimester window) row; 'abertas' or 'pendente' both mean an active course.
		$course_error = self::lock_open_course_mode( $curso );
		if ( is_wp_error( $course_error ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $course_error;
		}
		$grupo_id    = (int) $mat['grupo_id'];
		$group_error = self::lock_group_course( $grupo_id, $curso );
		if ( is_wp_error( $group_error ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $group_error;
		}
		$wpdb->last_error = '';
		$locked_mat = self::fetch_owned_matricula( (int) $mat['id'], $familia_id, true );
		if ( '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		if ( ! is_array( $locked_mat )
			|| $grupo_id !== (int) $locked_mat['grupo_id']
			|| 'oferta' !== (string) $locked_mat['estado'] ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_not_found', 'Non atopado', 404 );
		}
		$mat = $locked_mat;

		// Expiry check (server-authoritative).
		$expira = isset( $mat['oferta_expira'] ) ? strtotime( (string) $mat['oferta_expira'] . ' UTC' ) : 0;
		if ( ! $expira || $expira < time() ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_oferta_expirada', 'A oferta caducou', 409 );
		}

		$mat_t = ANPA_Socios_DB::tabela_matriculas();
		$wpdb->last_error = '';
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$mat_t} SET estado = 'pendente_aprobacion', oferta_token = NULL, oferta_expira = NULL, oferta_aceptada_en = %s, actualizado_en = %s WHERE id = %d AND estado = 'oferta'",
				current_time( 'mysql' ),
				current_time( 'mysql' ),
				(int) $mat['id']
			)
		);
		if ( false === $updated || '' !== (string) $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		if ( 1 !== (int) $updated ) {
			// Lost the race (e.g. cron expired it concurrently).
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_oferta_estado', 'A oferta xa non está dispoñible', 409 );
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( self::current_email( $request ), 'socio', 'matricula', (string) $mat['id'], 'oferta_aceptada' );
		ANPA_Socios_Lista_Espera::renumerar( $grupo_id );

		// 1.85.0: the place is kept and the junta approves it (Operacións → Aprobacións);
		// the approval tells the family, the company and the canteen.
		// 1.92.0: the junta is told now (email and/or Telegram, Axustes xerais → Correos e avisos).
		// 1.93.0: with the automatic approval on, an accepted offer needs no wait: approved now
		// (the family, the company and the canteen are told by aprobar()).
		if ( ANPA_Socios_Config::matricula_aprobacion_automatica() ) {
			$auto = ANPA_Socios_Admin_Matriculas_Handler::aprobar( (int) $mat['id'], 'system', 'system', true );
			if ( ! is_wp_error( $auto ) ) {
				ANPA_Socios_Admin_Shared::write_audit_actor( 'system', 'system', 'matricula', (string) $mat['id'], 'aprobada_automatica' );
				return new WP_REST_Response( array( 'id' => (int) $mat['id'], 'estado' => (string) $auto['estado'] ), 200 );
			}
		}
		ANPA_Socios_Email::enviar_aviso_matricula_pendente_xunta(
			self::current_email( $request ),
			self::pupil_name( (int) $mat['fillo_id'] ),
			self::activity_name( (int) $mat['activitad_id'] ),
			self::grupo_label_por_id( $grupo_id ),
			true,
			$grupo_id
		);
		return new WP_REST_Response( array( 'id' => (int) $mat['id'], 'estado' => ANPA_Socios_Matricula_Estado::PENDENTE_APROBACION ), 200 );
	}

	/**
	 * Fetches a matrícula only if it belongs to the authenticated socio's family.
	 *
	 * @since  1.9.0
	 * @param  int  $id         Matrícula id.
	 * @param  int  $familia_id Owning family id.
	 * @param  bool $for_update Lock the row in the caller-owned transaction.
	 * @return array<string,mixed>|null
	 */
	private static function fetch_owned_matricula( int $id, int $familia_id, bool $for_update = false ): ?array {
		if ( $id <= 0 || $familia_id <= 0 ) {
			return null;
		}

		global $wpdb;
		$mat_t = ANPA_Socios_DB::tabela_matriculas();
		$fil_t = ANPA_Socios_DB::tabela_fillos();
		if ( $for_update ) {
			$sql = "SELECT m.id, m.fillo_id, m.activitad_id, m.grupo_id, m.trimestre, m.estado, m.oferta_expira
				 FROM {$mat_t} m INNER JOIN {$fil_t} f ON f.id = m.fillo_id
				 WHERE m.id = %d AND f.familia_id = %d LIMIT 1 FOR UPDATE";
		} else {
			$sql = "SELECT m.id, m.fillo_id, m.activitad_id, m.grupo_id, m.trimestre, m.estado, m.oferta_expira, g.curso_escolar
				 FROM {$mat_t} m INNER JOIN {$fil_t} f ON f.id = m.fillo_id
				 LEFT JOIN " . ANPA_Socios_DB::tabela_grupos() . " g ON g.id = m.grupo_id
				 WHERE m.id = %d AND f.familia_id = %d LIMIT 1";
		}
		$row   = $wpdb->get_row(
			$wpdb->prepare( $sql, $id, $familia_id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * 1.92.0: group label (name, schedule) by id, for the junta notice.
	 *
	 * @param  int $grupo_id Group id.
	 * @return string
	 */
	private static function grupo_label_por_id( int $grupo_id ): string {
		global $wpdb;
		if ( $grupo_id <= 0 ) {
			return '';
		}
		$g = $wpdb->get_row(
			$wpdb->prepare( 'SELECT nome, horario, franxa, dias FROM ' . ANPA_Socios_DB::tabela_grupos() . ' WHERE id = %d', $grupo_id ),
			ARRAY_A
		);
		if ( ! is_array( $g ) ) {
			return '';
		}
		return ANPA_Socios_Admin_Matriculas_Handler::grupo_label( (string) $g['nome'], (string) $g['horario'], (string) $g['franxa'], (string) $g['dias'] );
	}

	/**
	 * Pupil display name by id (for the junta email).
	 *
	 * @since  1.9.0
	 * @param  int $fillo_id Fillo id.
	 * @return string
	 */
	private static function pupil_name( int $fillo_id ): string {
		global $wpdb;
		$fil_t = ANPA_Socios_DB::tabela_fillos();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT nome, apelidos FROM {$fil_t} WHERE id = %d", $fillo_id ),
			ARRAY_A
		);

		return is_array( $row ) ? trim( ( $row['nome'] ?? '' ) . ' ' . ( $row['apelidos'] ?? '' ) ) : '';
	}

	/**
	 * Activity name by id (for the junta email).
	 *
	 * @since  1.9.0
	 * @param  int $actividad_id Activity id.
	 * @return string
	 */
	private static function activity_name( int $actividad_id ): string {
		global $wpdb;
		$act_t = ANPA_Socios_DB::tabela_actividades();

		return (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT nome FROM {$act_t} WHERE id = %d", $actividad_id )
		);
	}

	// ──────────────────────────────────────────────
	// Helpers
	// ──────────────────────────────────────────────

	/**
	 * Validates the enrolment authorisations required by the selected slot.
	 *
	 * Payload contract:
	 * - Always required: cesion_datos_empresa=true.
	 * - Comedor period: autorizacion_comedor='si'|'non'.
	 * - Tarde slot: tarde_transicion='comedor'|'familia'. Optional booleans:
	 *   tardes_divertidas_continua, recollida_autorizada.
	 *
	 * @since  1.15.0
	 * @param  array<string,mixed> $body    Request body.
	 * @param  string              $horario Canonical group period.
	 * @param  string              $franxa  Legacy group time slot fallback.
	 * @return array<string,int|string>|WP_Error
	 */
	private static function validate_authorisations( array $body, string $horario, string $franxa ) {
		$cesion = ! empty( $body['cesion_datos_empresa'] );
		if ( ! $cesion ) {
			return self::err( 'anpa_extra_cesion_datos', 'É obrigatorio autorizar a cesión dos datos necesarios á empresa da actividade.', 400 );
		}

		$is_comedor = self::is_comedor_slot( $horario, $franxa );
		$out        = array(
			'autorizacion_comedor'       => 'na',
			'tarde_transicion'           => 'na',
			'tardes_divertidas_continua' => 0,
			'recollida_autorizada'       => 0,
			'cesion_datos_empresa'       => 1,
		);

		if ( $is_comedor ) {
			$aut_comedor = isset( $body['autorizacion_comedor'] ) ? sanitize_text_field( (string) $body['autorizacion_comedor'] ) : '';
			if ( ! in_array( $aut_comedor, array( 'si', 'non' ), true ) ) {
				return self::err( 'anpa_extra_aut_comedor', 'Nas actividades de comedor é obrigatorio indicar se autorizas ao persoal de comedor a facilitar a participación.', 400 );
			}
			$out['autorizacion_comedor'] = $aut_comedor;
			return $out;
		}

		$tarde_transicion = isset( $body['tarde_transicion'] ) ? sanitize_text_field( (string) $body['tarde_transicion'] ) : '';
		if ( ! in_array( $tarde_transicion, array( 'comedor', 'familia' ), true ) ) {
			return self::err( 'anpa_extra_tarde_transicion', 'Nas actividades de tarde é obrigatorio indicar se o neno/a vén do comedor ou se a familia o levará á actividade.', 400 );
		}

		$out['tarde_transicion']           = $tarde_transicion;
		$out['tardes_divertidas_continua'] = ! empty( $body['tardes_divertidas_continua'] ) ? 1 : 0;
		$out['recollida_autorizada']       = ! empty( $body['recollida_autorizada'] ) ? 1 : 0;

		return $out;
	}

	/**
	 * Returns whether a group slot belongs to the comedor period.
	 *
	 * @since  1.15.0
	 * The canonical period is authoritative. The old time cutoff is retained
	 * only for legacy rows that have no recognized period; it never feeds the
	 * meal-availability conflict gate.
	 *
	 * @param  string $horario Canonical period (`maña`, `manha`, `tarde`).
	 * @param  string $franxa  Legacy slot like 14:20-15:10.
	 * @return bool
	 */
	private static function is_comedor_slot( string $horario, string $franxa ): bool {
		if ( 'manha' === $horario ) {
			return true;
		}
		if ( in_array( $horario, array( 'maña', 'tarde' ), true ) ) {
			return false;
		}
		if ( ! preg_match( '/^(\d{2}):(\d{2})-/', $franxa, $m ) ) {
			return false;
		}
		$minutes = ( (int) $m[1] * 60 ) + (int) $m[2];

		return $minutes < ( 16 * 60 + 10 );
	}

	/**
	 * Authenticated socio email stashed by the permission callback.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return string
	 */
	private static function current_email( WP_REST_Request $request ): string {
		$profile = $request->get_param( '_anpa_area_profile' );
		if ( ! is_array( $profile ) || empty( $profile['email'] ) ) {
			return '';
		}

		return strtolower( trim( (string) $profile['email'] ) );
	}

	/**
	 * Returns the resolved familia_id for the authenticated socio.
	 *
	 * @since  1.21.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return int Resolved familia_id, or 0 when unavailable.
	 */
	private static function current_familia_id( WP_REST_Request $request ): int {
		$profile = $request->get_param( '_anpa_area_profile' );
		if ( ! is_array( $profile ) ) {
			return 0;
		}

		return ANPA_Socios_Familia::resolve_from_profile( $profile );
	}

	/**
	 * Fetches a fillo only if owned by the socio's family and not in baixa.
	 *
	 * @since  1.9.0
	 * @param  int $id         Fillo id.
	 * @param  int $familia_id Owning family id.
	 * @return array<string,mixed>|null
	 */
	private static function fetch_owned_fillo( int $id, int $familia_id ): ?array {
		if ( $id <= 0 || $familia_id <= 0 ) {
			return null;
		}

		global $wpdb;
		$table = ANPA_Socios_DB::tabela_fillos();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, curso FROM {$table} WHERE id = %d AND familia_id = %d AND estado <> 'baixa' LIMIT 1",
				$id,
				$familia_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Returns whether a course accepts new enrolment/baixa changes.
	 *
	 * @since  1.10.0
	 * @param  string $curso Curso escolar.
	 * @return bool
	 */
	private static function course_is_open( string $curso ): bool {
		if ( ! ANPA_Socios_Curso_Escolar::is_valid( $curso ) ) {
			return false;
		}
		global $wpdb;
		$table = ANPA_Socios_DB::tabela_cursos();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only course gate lookup.
		$wpdb->last_error = '';
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . ANPA_Socios_Matricula_Gate_Repo::CURSO_COLUMNS . " FROM {$table} WHERE curso_escolar = %s", $curso ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $row ) ) {
			return false;
		}

		// 1.51.0 (E3) single rule: active course AND the current trimester's
		// window (derived from the operative dates) is open. Fails closed when
		// the trimester rows are missing. The legacy matriculas_abertas column is
		// only a derived cache and is never consulted here.
		$gate = ANPA_Socios_Matricula_Gate_Repo::avaliar_fila( $row );

		return $gate['abertas'];
	}

	/**
	 * Whether the course row exists and is «activo» (window state not considered).
	 *
	 * @since  1.68.0
	 * @param  string $curso Course.
	 * @return bool
	 */
	private static function course_is_active( string $curso ): bool {
		$row = self::course_row( $curso );
		return is_array( $row ) && ANPA_Socios_Season::ESTADO_ACTIVO === (string) ( $row['estado'] ?? '' );
	}

	/**
	 * Withdraws a request that is still pending the junta's approval: no seat was
	 * taken and nobody has to be notified. Allowed while the course is active,
	 * window open or not — that is precisely when pending requests exist.
	 *
	 * @since  1.68.0
	 * @param  array<string,mixed> $mat   Owned matrícula row (estado pendente_aprobacion).
	 * @param  string              $email Actor (family) email for the audit row.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function retirar_pendente( array $mat, string $email ) {
		global $wpdb;
		if ( ! self::course_is_active( (string) ( $mat['curso_escolar'] ?? '' ) ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}
		$mat_t            = ANPA_Socios_DB::tabela_matriculas();
		// 1.85.0: an accepted offer kept a place; withdrawing it frees the place for the next one.
		$de_oferta        = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT oferta_aceptada_en IS NOT NULL FROM {$mat_t} WHERE id = %d", (int) $mat['id'] ) );
		$wpdb->last_error = '';
		$affected         = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$mat_t} SET estado = 'baixa', baixa_en = %s, oferta_aceptada_en = NULL, actualizado_en = %s WHERE id = %d AND estado = %s",
				current_time( 'mysql' ),
				current_time( 'mysql' ),
				(int) $mat['id'],
				ANPA_Socios_Matricula_Estado::PENDENTE_APROBACION
			)
		);
		if ( false === $affected || '' !== (string) $wpdb->last_error ) {
			return self::err( 'anpa_extra_db_error', 'Erro interno', 500 );
		}
		if ( 1 !== (int) $affected ) {
			return self::err( 'anpa_extra_estado', 'Esta matrícula xa non está pendente de aprobación', 409 );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( $email, 'socio', 'matricula', (string) $mat['id'], 'matricula_retirada' );
		if ( $de_oferta ) {
			ANPA_Socios_Extraescolar_Offers::offer_next( (int) $mat['grupo_id'], (int) $mat['trimestre'], (int) $mat['id'] );
		}
		return new WP_REST_Response( array( 'id' => (int) $mat['id'], 'estado' => 'baixa', 'retirada' => true ), 200 );
	}

	/**
	 * Current trimester of a course by its operative dates (month fallback).
	 *
	 * @since  1.68.0
	 * @param  string $curso Course.
	 * @return int
	 */
	private static function trimestre_actual( string $curso ): int {
		// 1.85.0: the active trimester (dates only when none is active), same as the gate.
		return ANPA_Socios_Matricula_Gate_Repo::trimestre_vixente( $curso );
	}

	/**
	 * @since  1.68.0
	 * @param  string $curso Course.
	 * @return array<string,mixed>|null
	 */
	private static function course_row( string $curso ): ?array {
		if ( ! ANPA_Socios_Curso_Escolar::is_valid( $curso ) ) {
			return null;
		}
		global $wpdb;
		$table            = ANPA_Socios_DB::tabela_cursos();
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only course lookup.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . ANPA_Socios_Matricula_Gate_Repo::CURSO_COLUMNS . " FROM {$table} WHERE curso_escolar = %s", $curso ), ARRAY_A );
		return ( '' === (string) $wpdb->last_error && is_array( $row ) ) ? $row : null;
	}

	/**
	 * Locks and revalidates the authoritative course row inside a transaction.
	 * 1.93.0: no endpoint needs the window open any more (family baixas only need an
	 * active course); kept as the strict variant of lock_open_course_mode().
	 *
	 * @param  string $curso Course being mutated.
	 * @return WP_Error|null Null when the course is active and enrolments are open.
	 */
	private static function lock_open_course( string $curso ) {
		$modo = self::lock_open_course_mode( $curso );
		if ( is_wp_error( $modo ) ) {
			return $modo;
		}
		return 'abertas' === $modo ? null : self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
	}

	/**
	 * Locks the course row and the current trimester's window row and says how
	 * a new enrolment must be treated: «abertas» (normal), «pendente» (course
	 * active, window closed → request pending the junta, 1.68.0) or an error
	 * (course not active, trimesters not initialised, DB error).
	 *
	 * @since  1.68.0
	 * @param  string $curso Course being mutated.
	 * @return string|WP_Error 'abertas'|'pendente'
	 */
	private static function lock_open_course_mode( string $curso ) {
		if ( ! ANPA_Socios_Curso_Escolar::is_valid( $curso ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}

		global $wpdb;
		$table = ANPA_Socios_DB::tabela_cursos();
		$wpdb->last_error = '';
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT ' . ANPA_Socios_Matricula_Gate_Repo::CURSO_COLUMNS . " FROM {$table} WHERE curso_escolar = %s FOR UPDATE", $curso ),
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error ) {
			return self::err( 'anpa_extra_db', 'Non se puido comprobar o estado do curso', 500 );
		}
		if ( ! is_array( $row ) || ANPA_Socios_Season::ESTADO_ACTIVO !== (string) ( $row['estado'] ?? '' ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}

		// 1.51.0 (E3): lock the current trimester's window row too, so an admin
		// closing the window cannot race a family enrolment.
		$trimestre        = ANPA_Socios_Matricula_Gate::trimestre_vixente( $row, class_exists( 'ANPA_Socios_Trimestre_Repo' ) ? ANPA_Socios_Trimestre_Repo::for_curso( $curso ) : array() );
		$ct               = ANPA_Socios_DB::tabela_curso_trimestres();
		$wpdb->last_error = '';
		$win = $wpdb->get_row(
			$wpdb->prepare( "SELECT estado, ventana_estado FROM {$ct} WHERE curso_escolar = %s AND trimestre = %d FOR UPDATE", $curso, $trimestre ),
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error ) {
			return self::err( 'anpa_extra_db', 'Non se puido comprobar a ventá de matrícula do trimestre', 500 );
		}
		$gate = ANPA_Socios_Matricula_Gate::avaliar( $row, array( $trimestre => array(
			'presente'       => is_array( $win ),
			'estado'         => (string) ( $win['estado'] ?? '' ),
			'ventana_estado' => (string) ( $win['ventana_estado'] ?? ANPA_Socios_Ventana_Estado::PECHADA ),
		) ) );
		if ( $gate['abertas'] ) {
			return 'abertas';
		}
		if ( ANPA_Socios_Matricula_Gate::MOTIVO_VENTANA_PECHADA === $gate['motivo'] ) {
			return 'pendente';
		}
		return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
	}

	/**
	 * Locks a group and verifies that it still belongs to the expected course.
	 *
	 * @param  int    $grupo_id Group id from the preflight matrícula.
	 * @param  string $curso    Expected annual course.
	 * @return WP_Error|null
	 */
	private static function lock_group_course( int $grupo_id, string $curso ) {
		global $wpdb;
		$table = ANPA_Socios_DB::tabela_grupos();
		$wpdb->last_error = '';
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT curso_escolar FROM {$table} WHERE id = %d FOR UPDATE", $grupo_id ),
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error ) {
			return self::err( 'anpa_extra_db', 'Non se puido comprobar o grupo', 500 );
		}
		if ( ! is_array( $row ) || $curso !== (string) ( $row['curso_escolar'] ?? '' ) ) {
			return self::err( 'anpa_extra_curso_pechado', 'Este curso está pechado para novas matrículas ou baixas.', 409 );
		}

		return null;
	}

	/**
	 * Decodes the JSON request body.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return array<string,mixed>
	 */
	private static function json_body( WP_REST_Request $request ): array {
		$body = $request->get_json_params();

		return is_array( $body ) ? $body : array();
	}

	/**
	 * Builds a WP_Error.
	 *
	 * @since  1.9.0
	 * @param  string $code    Error code.
	 * @param  string $message Message.
	 * @param  int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function err( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
