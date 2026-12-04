<?php
/**
 * Admin REST handler for the new-socio approval workflow.
 *
 * When the "require approval" option is enabled, new socios are parked in
 * estado='pendente_aprobacion' by the alta flow. This handler lets the master
 * list those pending socios and approve or reject them — one at a time or
 * several together. Approving activates the socio and emails a welcome notice;
 * rejecting parks the socio in 'baixa' (so they cannot log in, without losing
 * the data captured during the alta) and emails a decision notice.
 *
 * @since  1.23.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes and callbacks for the `/admin/approvals*` endpoints.
 *
 * @since 1.23.0
 */
final class ANPA_Socios_Admin_Approvals_Handler {

	const PENDING_ESTADO = 'pendente_aprobacion';

	/**
	 * Registers the approval admin routes.
	 *
	 * @since  1.23.0
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/approvals', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_pending' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/approvals/history', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_history' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/approvals/approve', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'approve' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/approvals/reject', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'reject' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
	}

	/**
	 * GET /admin/approvals — list socios awaiting approval.
	 *
	 * @since  1.23.0
	 * @return WP_REST_Response
	 */
	/**
	 * 1.73.0: what is waiting for the junta in Operacións → Aprobacións —
	 * member signups (one per family, as list_pending()), out-of-window
	 * enrolment requests and member baixa requests. For the nav button.
	 *
	 * @since  1.73.0
	 * @return array{socios:int,matriculas:int,baixas:int,total:int,baixas_actividades:int}
	 */
	public static function contas_pendentes(): array {
		global $wpdb;
		// 1.74.0: baixas_actividades (Extraescolares → Matrículas) is reported apart, outside the total.
		$out = array( 'socios' => 0, 'matriculas' => 0, 'baixas' => 0, 'total' => 0, 'baixas_actividades' => 0 );
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return $out;
		}
		$soc_t = $wpdb->prefix . 'anpa_socios';
		$mat_t = $wpdb->prefix . 'anpa_matriculas';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only counts, ASCII SQL.
		$out['socios'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$soc_t} WHERE estado = %s AND ( familia_id IS NULL OR familia_id = id )", self::PENDING_ESTADO ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only counts, ASCII SQL.
		$out['matriculas'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$mat_t} WHERE estado = %s", ANPA_Socios_Matricula_Estado::PENDENTE_APROBACION ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only counts, ASCII SQL.
		$out['baixas'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$soc_t} WHERE baixa_estado = 'solicitada' AND estado = 'activo' AND rol <> 'master'" );
		$out['total']  = $out['socios'] + $out['matriculas'] + $out['baixas'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only count, ASCII SQL.
		// Same joins as Extraescolares → Matrículas (baixas-pendentes): no orphan rows in the count.
		$fil_t = $wpdb->prefix . 'anpa_fillos';
		$act_t = $wpdb->prefix . 'anpa_actividades';
		$out['baixas_actividades'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$mat_t} m INNER JOIN {$fil_t} f ON f.id = m.fillo_id INNER JOIN {$act_t} a ON a.id = m.activitad_id WHERE m.estado = 'baixa_solicitada'" );
		return $out;
	}

	/**
	 * 1.77.0: members (not the master account) whose email is a company's, the
	 * canteen account's or the junta's (Axustes). For the Monday review.
	 *
	 * @since  1.77.0
	 * @return array<int,array{email:string,motivo:string,nome:string}>
	 */
	public static function conflitos_correos(): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return array();
		}
		$soc_t = $wpdb->prefix . 'anpa_socios';
		$emp_t = $wpdb->prefix . 'anpa_empresas';
		$out   = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only review, ASCII SQL.
		$rows = $wpdb->get_results(
			"SELECT s.email, e.nome FROM {$soc_t} s
			 INNER JOIN {$emp_t} e ON LOWER(TRIM(e.email)) = LOWER(TRIM(s.email))
			 WHERE s.rol <> 'master' AND s.email <> '' AND s.estado <> 'baixa' AND e.estado = 'activo'",
			ARRAY_A
		);
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$out[] = array( 'email' => strtolower( (string) $r['email'] ), 'motivo' => 'empresa', 'nome' => (string) $r['nome'] );
		}
		$reservados = array(
			'comedor' => strtolower( trim( ANPA_Socios_Config::comedor_email() ) ),
			'xunta'   => strtolower( trim( ANPA_Socios_Config::master_email() ) ),
			'xunta2'  => strtolower( trim( ANPA_Socios_Config::contact_email() ) ),
		);
		$vistos = array();
		foreach ( $reservados as $motivo => $email ) {
			if ( '' === $email || isset( $vistos[ $email ] ) ) {
				continue;
			}
			$vistos[ $email ] = true;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only review, ASCII SQL.
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$soc_t} s WHERE LOWER(TRIM(s.email)) = %s AND s.rol <> 'master' AND s.estado <> 'baixa'", $email ) );
			if ( $n > 0 ) {
				$out[] = array( 'email' => $email, 'motivo' => 'comedor' === $motivo ? 'comedor' : 'xunta', 'nome' => '' );
			}
		}
		// The canteen account must not be the junta's own address (the junta would open the canteen panel).
		if ( '' !== $reservados['comedor'] && in_array( $reservados['comedor'], array( $reservados['xunta'], $reservados['xunta2'] ), true ) ) {
			$out[] = array( 'email' => $reservados['comedor'], 'motivo' => 'comedor', 'nome' => '' );
		}
		return $out;
	}

	public static function list_pending(): WP_REST_Response {
		global $wpdb;

		// One pending entry PER FAMILY, not per parent: only the family head
		// (id = familia_id, i.e. parent 1) is listed. Approving the head
		// cascades activation + welcome email to the pending 2nd parent (see
		// process() / pending_family_siblings). Legacy rows without a familia_id
		// are still shown so they are never hidden.
		$table = $wpdb->prefix . 'anpa_socios';
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT h.email, h.nome, h.apelidos, h.telefono, h.nif, h.creado_en,
				        ( SELECT GROUP_CONCAT(c.email SEPARATOR ', ')
				          FROM {$table} c
				          WHERE c.familia_id = h.familia_id AND c.email <> h.email AND c.estado = %s
				        ) AS co_proxenitores
				 FROM {$table} h
				 WHERE h.estado = %s AND ( h.familia_id IS NULL OR h.familia_id = h.id )
				 ORDER BY h.creado_en ASC",
				self::PENDING_ESTADO,
				self::PENDING_ESTADO
			),
			ARRAY_A
		);

		return new WP_REST_Response( is_array( $rows ) ? $rows : array(), 200 );
	}

	/**
	 * GET /admin/approvals/history — every junta decision made by hand (1.76.0):
	 * member signups (approved / rejected), enrolment requests (place / waiting
	 * list / rejected) and member baixas (confirmed / rejected), newest first.
	 * Built from the audit log, so it survives later changes of the rows.
	 *
	 * @since  1.34.0
	 * @return WP_REST_Response
	 */
	public static function list_history(): WP_REST_Response {
		global $wpdb;

		$audit_t = $wpdb->prefix . 'anpa_audit_log';
		$soc_t   = $wpdb->prefix . 'anpa_socios';
		$mat_t   = $wpdb->prefix . 'anpa_matriculas';
		$fil_t   = $wpdb->prefix . 'anpa_fillos';
		$gru_t   = $wpdb->prefix . 'anpa_grupos';
		$act_t   = $wpdb->prefix . 'anpa_actividades';
		$where   = ANPA_Socios_Auditoria::where_aprobacions();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- fixed ASCII SQL, no user input.
		$rows = $wpdb->get_results(
			"SELECT a.target_tipo, a.target_id, a.accion, a.timestamp, a.actor_email,
			        s.nome AS s_nome, s.apelidos AS s_apelidos, s.creado_en AS s_creado, s.baixa_solicitada_en AS s_baixa,
			        f.nome AS f_nome, f.apelidos AS f_apelidos, m.creado_en AS m_creado,
			        COALESCE(act.nome, '') AS actividade, COALESCE(g.nome, '') AS grupo
			 FROM {$audit_t} a
			 LEFT JOIN {$soc_t} s ON a.target_tipo = 'socio' AND s.email = a.target_id
			 LEFT JOIN {$mat_t} m ON a.target_tipo = 'matricula' AND m.id = CAST(a.target_id AS UNSIGNED)
			 LEFT JOIN {$fil_t} f ON f.id = m.fillo_id
			 LEFT JOIN {$gru_t} g ON g.id = m.grupo_id
			 LEFT JOIN {$act_t} act ON act.id = COALESCE(NULLIF(m.activitad_id, 0), g.actividad_id)
			 WHERE {$where}
			 ORDER BY a.id DESC
			 LIMIT 300",
			ARRAY_A
		);

		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$d = ANPA_Socios_Auditoria::aprobacion( (string) $r['accion'], (string) $r['target_tipo'] );
			if ( null === $d ) {
				continue;
			}
			if ( 'matricula' === $r['target_tipo'] ) {
				$persoa     = trim( (string) $r['f_nome'] . ' ' . (string) $r['f_apelidos'] );
				$detalle    = implode( ' · ', array_filter( array( (string) $r['actividade'], (string) $r['grupo'] ) ) );
				$solicitado = (string) $r['m_creado'];
				$persoa     = '' !== $persoa ? $persoa : 'Matrícula ' . (string) $r['target_id'];
			} else {
				$persoa     = trim( (string) $r['s_nome'] . ' ' . (string) $r['s_apelidos'] );
				$detalle    = (string) $r['target_id'];
				$solicitado = 'Alta de socio/a' === $d['tipo'] ? (string) $r['s_creado'] : (string) $r['s_baixa'];
				$persoa     = '' !== $persoa ? $persoa : (string) $r['target_id'];
			}
			$out[] = array(
				'tipo'          => $d['tipo'],
				'decision'      => $d['decision'],
				'sentido'       => $d['sentido'],
				'persoa'        => $persoa,
				'detalle'       => $detalle,
				'solicitado_en' => $solicitado,
				// The audit log stores UTC; the panel shows local time.
				'resolto_en'    => function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( (string) $r['timestamp'] ) : (string) $r['timestamp'],
				'resolto_por'   => (string) $r['actor_email'],
			);
		}

		return new WP_REST_Response( $out, 200 );
	}

	/**
	 * POST /admin/approvals/approve — activate pending socios + welcome email.
	 *
	 * @since  1.23.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function approve( WP_REST_Request $request ) {
		return self::process( $request, 'approve' );
	}

	/**
	 * POST /admin/approvals/reject — reject pending socios + decision email.
	 *
	 * @since  1.23.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reject( WP_REST_Request $request ) {
		return self::process( $request, 'reject' );
	}

	/**
	 * Shared batch processor for approve/reject.
	 *
	 * Only rows currently in 'pendente_aprobacion' are touched (the WHERE
	 * clause guards against approving/rejecting an already-active socio via a
	 * stale request). Emails are best-effort and never fail the batch.
	 *
	 * @since  1.23.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @param  string          $mode    'approve' or 'reject'.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function process( WP_REST_Request $request, string $mode ) {
		global $wpdb;

		$body   = ANPA_Socios_Admin_Shared::json_body( $request );
		$emails = isset( $body['emails'] ) && is_array( $body['emails'] ) ? $body['emails'] : array();
		if ( empty( $emails ) ) {
			return new WP_Error( 'anpa_admin_invalid', 'Non se indicou ningún socio/a.', array( 'status' => 400 ) );
		}

		$table            = $wpdb->prefix . 'anpa_socios';
		$login_url        = class_exists( 'ANPA_Socios_Admin_Settings' ) ? ANPA_Socios_Admin_Settings::landing_page_url() : '';
		$processed        = 0;
		$skipped          = array();
		$processed_emails = array();

		foreach ( $emails as $raw ) {
			$email = ANPA_Socios_Admin_Payload::sanitise_email( rawurldecode( (string) $raw ) );
			if ( null === $email ) {
				$skipped[] = (string) $raw;
				continue;
			}
			// Never touch the protected root/master account.
			if ( ANPA_Socios_Roles::is_protected_admin( $email, ANPA_Socios_Config::master_email() ) ) {
				$skipped[] = $email;
				continue;
			}

			$new_estado = ( 'approve' === $mode ) ? 'activo' : 'baixa';
			$updated    = $wpdb->update(
				$table,
				array( 'estado' => $new_estado, 'actualizado_en' => current_time( 'mysql' ) ),
				array( 'email' => $email, 'estado' => self::PENDING_ESTADO ),
				array( '%s', '%s' ),
				array( '%s', '%s' )
			);

			// 0 rows means the socio was not pending (already handled) — skip.
			if ( ! is_int( $updated ) || $updated <= 0 ) {
				$skipped[] = $email;
				continue;
			}

			++$processed;
			ANPA_Socios_Admin_Shared::write_audit( $request, 'socio', $email, 'approve' === $mode ? 'approval_approve' : 'approval_reject' );

			if ( 'approve' === $mode ) {
				ANPA_Socios_Email::enviar_aprobacion( $email, $login_url );

				// Approve the family as a unit: activate + welcome-email every
				// other pending socio sharing this one's familia_id, so the 2nd
				// parent also gets the confirmation even if the master only
				// clicked one member (fase20 second-parent fix). Best-effort
				// and never fails the batch.
				foreach ( self::pending_family_siblings( $email ) as $sibling ) {
					if ( in_array( $sibling, $processed_emails, true ) ) {
						continue;
					}
					$sib_updated = $wpdb->update(
						$table,
						array( 'estado' => 'activo', 'actualizado_en' => current_time( 'mysql' ) ),
						array( 'email' => $sibling, 'estado' => self::PENDING_ESTADO ),
						array( '%s', '%s' ),
						array( '%s', '%s' )
					);
					if ( is_int( $sib_updated ) && $sib_updated > 0 ) {
						++$processed;
						$processed_emails[] = $sibling;
						ANPA_Socios_Admin_Shared::write_audit( $request, 'socio', $sibling, 'approval_approve' );
						// 1.129.0: a second parent who has not confirmed the address only gets the confirmation email.
						if ( ! ANPA_Socios_Confirmacion_P2::sen_confirmar( $sibling ) ) {
							ANPA_Socios_Email::enviar_aprobacion( $sibling, $login_url );
						}
					}
				}
			} else {
				ANPA_Socios_Email::enviar_rexeitamento( $email );
			}
			$processed_emails[] = $email;
		}

		return new WP_REST_Response( array(
			'success'   => true,
			'processed' => $processed,
			'skipped'   => $skipped,
		), 200 );
	}

	/**
	 * Returns the emails of socios that share $email's familia_id and are still
	 * pending approval (excluding $email itself and the protected master).
	 *
	 * Used to approve a family as a unit so the 2nd parent also receives the
	 * welcome email (fase20 second-parent fix).
	 *
	 * @since  1.41.0
	 * @param  string $email Email of an approved family member.
	 * @return string[] Sibling emails still pending approval.
	 */
	private static function pending_family_siblings( string $email ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'anpa_socios';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- scoped read for family cascade.
		$familia_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT familia_id FROM {$table} WHERE email = %s",
			$email
		) );
		if ( null === $familia_id || (int) $familia_id <= 0 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- scoped read for family cascade.
		$siblings = $wpdb->get_col( $wpdb->prepare(
			"SELECT email FROM {$table} WHERE familia_id = %d AND email <> %s AND estado = %s",
			(int) $familia_id,
			$email,
			self::PENDING_ESTADO
		) );
		if ( ! is_array( $siblings ) ) {
			return array();
		}

		$master = ANPA_Socios_Config::master_email();
		return array_values( array_filter( $siblings, static function ( $s ) use ( $master ) {
			return ! ANPA_Socios_Roles::is_protected_admin( (string) $s, $master );
		} ) );
	}
}
