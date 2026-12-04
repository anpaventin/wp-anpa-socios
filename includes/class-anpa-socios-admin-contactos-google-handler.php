<?php
/**
 * Admin REST — «Lista Gmail»: export of the active members as a Google Contacts CSV
 * plus the comparison against the previous export.
 *
 * There is no supported way to push contacts into a Gmail account from a web page
 * without Google Cloud credentials, so this is deliberately a manual, three-click
 * procedure: download the CSV → open Google Contacts → import. The plugin only
 * remembers WHAT it exported last time so it can tell the junta how many members
 * joined or left since then and whether a new import is needed.
 *
 * @since   1.58.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google Contacts CSV export + snapshot comparison.
 *
 * @since 1.58.0
 */
final class ANPA_Socios_Admin_Contactos_Google_Handler {

	/**
	 * Name of the label (group) in Google Contacts. Written into the CSV so the
	 * import assigns it; the instructions on screen use the same literal.
	 *
	 * @var string
	 */
	const LABEL = 'Socios Web ANPA';

	/**
	 * Option holding the last export: exported_en, por, total, socios[] (email, nome, apelidos).
	 *
	 * @var string
	 */
	const OPTION_SNAPSHOT = 'anpa_socios_contactos_google_snapshot';

	/**
	 * Option holding the last DOWNLOAD that the junta has not confirmed yet (same
	 * shape as the snapshot). The browser cannot tell whether it really saved the
	 * file (corporate policies block downloads silently), so nothing is recorded
	 * until «Si, gardouse» promotes this to OPTION_SNAPSHOT.
	 *
	 * @since 1.66.0
	 * @var string
	 */
	const OPTION_PENDENTE = 'anpa_socios_contactos_google_pendente';

	/**
	 * Header row of Google's own CSV format (what "Export → Google CSV" produces
	 * in Google Contacts, 2024+ layout). Import maps columns by these names, so
	 * the row is emitted verbatim and unused columns stay empty.
	 *
	 * @var string[]
	 */
	const GOOGLE_HEADERS = array(
		'First Name', 'Middle Name', 'Last Name', 'Phonetic First Name', 'Phonetic Middle Name', 'Phonetic Last Name',
		'Name Prefix', 'Name Suffix', 'Nickname', 'File As', 'Organization Name', 'Organization Title',
		'Organization Department', 'Birthday', 'Notes', 'Photo', 'Labels', 'E-mail 1 - Label', 'E-mail 1 - Value',
		'Phone 1 - Label', 'Phone 1 - Value',
	);

	/**
	 * Registers the routes (master only).
	 *
	 * @since  1.58.0
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/contactos-google/estado', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'estado' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/contactos-google/export', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'export' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		// 1.62.0: start-of-year email to the junta's inbox, for forwarding to the label.
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/contactos-google/inicio-curso', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'inicio_curso' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		// 1.66.0: the download is recorded only when the junta confirms the file was saved.
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/contactos-google/exportacion/confirmar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'confirmar_exportacion' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		// 1.82.0: the junta removed the baixas by hand in Google → counter back to 0.
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/contactos-google/baixas/eliminadas', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'baixas_eliminadas' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
		register_rest_route( ANPA_Socios_Admin_REST::REST_NAMESPACE, '/contactos-google/exportacion/descartar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'descartar_exportacion' ),
			'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' ),
		) );
	}

	/**
	 * Snapshot to record once the junta confirms the download. Keeps the time the
	 * file was produced (what it contains) and adds when it was confirmed. Pure.
	 *
	 * @since  1.66.0
	 * @param  array<string,mixed>|null $pendente      Stored OPTION_PENDENTE value.
	 * @param  string                   $confirmado_en Confirmation time (MySQL format).
	 * @return array<string,mixed>|null Null when there is nothing to record.
	 */
	public static function snapshot_desde_pendente( ?array $pendente, string $confirmado_en ): ?array {
		if ( empty( $pendente ) || empty( $pendente['socios'] ) || ! is_array( $pendente['socios'] ) ) {
			return null;
		}
		$socios = array_values( $pendente['socios'] );

		return array(
			'exportado_en'  => (string) ( $pendente['exportado_en'] ?? $confirmado_en ),
			'confirmado_en' => $confirmado_en,
			'por'           => (string) ( $pendente['por'] ?? '' ),
			'total'         => (int) ( $pendente['total'] ?? count( $socios ) ),
			'tipo'          => 'novas' === ( $pendente['tipo'] ?? '' ) ? 'novas' : 'completa',
			'exportados'    => (int) ( $pendente['exportados'] ?? count( $socios ) ),
			'socios'        => $socios,
		);
	}

	/**
	 * The snapshot once the baixas were removed by hand in Google Contacts: the
	 * exported emails that are no longer active leave it, the rest (and the new
	 * altas, which were never in it) stay as they are. Pure.
	 *
	 * @since  1.82.0
	 * @param  array<string,mixed> $snapshot Stored OPTION_SNAPSHOT value.
	 * @param  array<int,string>   $activos  Active member emails.
	 * @param  string              $agora    Time of the confirmation (MySQL format).
	 * @return array{snapshot:array<string,mixed>,eliminadas:int}
	 */
	public static function snapshot_sen_baixas( array $snapshot, array $activos, string $agora ): array {
		$vivos = array();
		foreach ( $activos as $e ) {
			$vivos[ strtolower( trim( (string) $e ) ) ] = true;
		}
		$quedan = array();
		$fora   = 0;
		foreach ( ( isset( $snapshot['socios'] ) && is_array( $snapshot['socios'] ) ) ? $snapshot['socios'] : array() as $s ) {
			if ( is_array( $s ) && isset( $vivos[ strtolower( trim( (string) ( $s['email'] ?? '' ) ) ) ] ) ) {
				$quedan[] = $s;
			} else {
				++$fora;
			}
		}
		$snapshot['socios']              = $quedan;
		$snapshot['total']               = count( $quedan );
		$snapshot['baixas_eliminadas_en'] = $agora;
		return array( 'snapshot' => $snapshot, 'eliminadas' => $fora );
	}

	/**
	 * POST /admin/contactos-google/baixas/eliminadas — the junta deleted the
	 * baixas by hand in Google Contacts: they leave the snapshot, so «Baixas
	 * desde entón» goes back to 0 (the altas are not touched).
	 *
	 * @since  1.82.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function baixas_eliminadas( WP_REST_Request $request ) {
		global $wpdb;
		$snapshot = get_option( self::OPTION_SNAPSHOT, null );
		if ( ! is_array( $snapshot ) ) {
			return new WP_Error( 'anpa_sen_exportacion', __( 'Aínda non se exportou nunca a lista: fai primeiro a exportación completa.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$soc_t = ANPA_Socios_DB::tabela_socios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only, ASCII SQL.
		$activos = $wpdb->get_col( "SELECT email FROM {$soc_t} WHERE estado = 'activo' AND rol <> 'master' AND email <> '' AND email_sen_confirmar = 0" );
		$r       = self::snapshot_sen_baixas( $snapshot, is_array( $activos ) ? $activos : array(), current_time( 'mysql' ) );
		update_option( self::OPTION_SNAPSHOT, $r['snapshot'], false );
		ANPA_Socios_Admin_Shared::write_audit( $request, 'export', 'contactos-google:' . $r['eliminadas'], 'baixas_eliminadas_google' );

		return new WP_REST_Response( array( 'eliminadas' => $r['eliminadas'] ), 200 );
	}

	/**
	 * Summary of the unconfirmed download for the panel (no member data).
	 *
	 * @since  1.66.0
	 * @return array{exportado_en:string,tipo:string,exportados:int}|null
	 */
	private static function pendente_resumo(): ?array {
		$p = get_option( self::OPTION_PENDENTE, null );
		if ( ! is_array( $p ) || empty( $p['socios'] ) ) {
			return null;
		}
		return array(
			'exportado_en' => (string) ( $p['exportado_en'] ?? '' ),
			'tipo'         => 'novas' === ( $p['tipo'] ?? '' ) ? 'novas' : 'completa',
			'exportados'   => (int) ( $p['exportados'] ?? count( $p['socios'] ) ),
		);
	}

	/**
	 * POST /admin/contactos-google/exportacion/confirmar — the junta saw the file:
	 * the pending download becomes the snapshot the panel compares against.
	 *
	 * @since  1.66.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function confirmar_exportacion( WP_REST_Request $request ) {
		$pendente = get_option( self::OPTION_PENDENTE, null );
		$snapshot = self::snapshot_desde_pendente( is_array( $pendente ) ? $pendente : null, current_time( 'mysql' ) );
		if ( null === $snapshot ) {
			return new WP_Error( 'anpa_sen_exportacion_pendente', __( 'Non hai ningunha descarga pendente de confirmar. Descarga o CSV de novo.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		update_option( self::OPTION_SNAPSHOT, $snapshot, false );
		delete_option( self::OPTION_PENDENTE );
		ANPA_Socios_Admin_Shared::write_audit( $request, 'export', 'contactos-google', 'export_confirmada' );

		return new WP_REST_Response( array( 'anotada' => true, 'tipo' => $snapshot['tipo'], 'exportados' => $snapshot['exportados'], 'total' => $snapshot['total'] ), 200 );
	}

	/**
	 * POST /admin/contactos-google/exportacion/descartar — the browser did not
	 * save the file: forget the pending download, the snapshot stays as it was.
	 *
	 * @since  1.66.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function descartar_exportacion( WP_REST_Request $request ): WP_REST_Response {
		$habia = is_array( get_option( self::OPTION_PENDENTE, null ) );
		delete_option( self::OPTION_PENDENTE );
		if ( $habia ) {
			ANPA_Socios_Admin_Shared::write_audit( $request, 'export', 'contactos-google', 'export_descartada' );
		}

		return new WP_REST_Response( array( 'descartada' => $habia ), 200 );
	}

	/**
	 * POST /admin/contactos-google/inicio-curso — sends the «inicio_curso»
	 * template to the junta's account (ONE email; WordPress never mails every
	 * family). The junta forwards it from Gmail to the «Socios Web ANPA» label.
	 *
	 * @since  1.62.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function inicio_curso( WP_REST_Request $request ): WP_REST_Response {
		$to    = ANPA_Socios_Config::master_email();
		$curso = (string) ( ANPA_Socios_Curso_Activo::get() ?? '' );
		$datas = '' !== $curso ? ANPA_Socios_Admin_Trimestres_Handler::prazo_inicial( $curso ) : array();
		// 1.93.0: dates typed in Correos masivos win over the stored ones.
		$body = ANPA_Socios_Admin_Shared::json_body( $request );
		foreach ( array( 'peche' => 'data_peche', 'inicio_actividades' => 'data_inicio_actividades' ) as $k => $campo ) {
			$v = trim( (string) ( $body[ $campo ] ?? '' ) );
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				$datas[ $k ] = $m[3] . '/' . $m[2] . '/' . $m[1];
			}
		}
		$enviado = ANPA_Socios_Email::enviar_inicio_curso( $to, $datas );
		ANPA_Socios_Admin_Shared::write_audit( $request, 'email', 'inicio_curso', $enviado ? 'inicio_curso_enviado' : 'inicio_curso_erro' );

		return new WP_REST_Response( array( 'enviado' => $enviado, 'destinatario' => $to, 'etiqueta' => self::LABEL ), $enviado ? 200 : 502 );
	}

	/**
	 * Active members that belong in the list: one row per parent with an email
	 * (each parent is its own socio row), excluding the protected admin account.
	 * A member with a PENDING baixa request is still active and is still listed:
	 * only a confirmed baixa (Baixas solicitadas → Confirmar) removes them.
	 *
	 * 1.75.0: also the phone and a note naming the family's active children
	 * (course of the active school year) for Google's «Notes» column.
	 *
	 * @since  1.58.0
	 * @return array<int,array{email:string,nome:string,apelidos:string,telefono:string,notas:string}>
	 */
	private static function socios_activos(): array {
		global $wpdb;

		$soc_t = ANPA_Socios_DB::tabela_socios();
		$rows  = $wpdb->get_results(
			"SELECT id, email, nome, apelidos, telefono, rol_familia, familia_id FROM {$soc_t}
			 WHERE estado = 'activo' AND rol <> 'master' AND email <> '' AND email_sen_confirmar = 0
			 ORDER BY apelidos ASC, nome ASC, email ASC",
			ARRAY_A
		);

		// Active children by family id and by the owning email (older rows without a family id).
		$fil_t  = ANPA_Socios_DB::tabela_fillos();
		$fc_t   = ANPA_Socios_DB::tabela_fillos_cursos();
		$curso  = class_exists( 'ANPA_Socios_Curso_Activo' ) ? (string) ANPA_Socios_Curso_Activo::get() : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only, ASCII SQL.
		$fillos = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.id, COALESCE(f.familia_id, 0) AS familia_id, LOWER(TRIM(f.socio_email)) AS socio_email, f.nome, f.apelidos,
				        COALESCE(fc.curso, f.curso, '') AS curso, COALESCE(fc.aula, f.aula, '') AS aula
				 FROM {$fil_t} f
				 LEFT JOIN {$fc_t} fc ON fc.fillo_id = f.id AND fc.curso_escolar = %s
				 WHERE f.estado = 'activo'
				 ORDER BY f.apelidos ASC, f.nome ASC",
				$curso
			),
			ARRAY_A
		);
		$por_familia = array();
		$por_email   = array();
		foreach ( is_array( $fillos ) ? $fillos : array() as $f ) {
			if ( (int) $f['familia_id'] > 0 ) {
				$por_familia[ (int) $f['familia_id'] ][ (int) $f['id'] ] = $f;
			}
			if ( '' !== (string) $f['socio_email'] ) {
				$por_email[ (string) $f['socio_email'] ][ (int) $f['id'] ] = $f;
			}
		}

		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$email   = strtolower( trim( (string) $r['email'] ) );
			$familia = (int) $r['familia_id'] > 0 ? (int) $r['familia_id'] : (int) $r['id'];
			// Union by child id: the same child may be found by family and by email.
			$seus  = ( $por_familia[ $familia ] ?? array() ) + ( $por_email[ $email ] ?? array() );
			$out[] = array(
				'email'    => $email,
				'nome'     => trim( (string) $r['nome'] ),
				'apelidos' => trim( (string) $r['apelidos'] ),
				'telefono' => trim( (string) $r['telefono'] ),
				'notas'    => self::nota_proxenitor( (string) $r['rol_familia'], array_values( $seus ) ),
			);
		}

		return $out;
	}

	/**
	 * Note for Google's «Notes» column: which parent this contact is and of whom.
	 * «1º proxenitor/a de: Uxía Pérez Souto (3º A); Brais Pérez Souto (1º)». Pure.
	 *
	 * @since  1.75.0
	 * @param  string                            $rol    rol_familia (principal | secundario).
	 * @param  array<int,array<string,string>>   $fillos Children (nome, apelidos, curso, aula).
	 * @return string '' when the family has no active child.
	 */
	public static function nota_proxenitor( string $rol, array $fillos ): string {
		$partes = array();
		foreach ( $fillos as $f ) {
			$nome  = trim( trim( (string) ( $f['nome'] ?? '' ) ) . ' ' . trim( (string) ( $f['apelidos'] ?? '' ) ) );
			$curso = trim( trim( (string) ( $f['curso'] ?? '' ) ) . ' ' . trim( (string) ( $f['aula'] ?? '' ) ) );
			if ( '' === $nome ) {
				continue;
			}
			$partes[] = '' !== $curso ? $nome . ' (' . $curso . ')' : $nome;
		}
		if ( array() === $partes ) {
			return '';
		}
		$quen = 'secundario' === $rol ? __( '2º proxenitor/a de', 'anpa-socios' ) : __( '1º proxenitor/a de', 'anpa-socios' );
		return $quen . ': ' . implode( '; ', $partes );
	}

	/**
	 * Phone for Google: trimmed, and a leading «+» written as «00» so the CSV
	 * formula guard never turns it into «'+34…» (Google would import it literally). Pure.
	 *
	 * @since  1.75.0
	 * @param  string $telefono Stored phone.
	 * @return string
	 */
	public static function telefono_google( string $telefono ): string {
		$telefono = trim( $telefono );
		return 0 === strpos( $telefono, '+' ) ? '00' . ltrim( substr( $telefono, 1 ) ) : $telefono;
	}

	/**
	 * Google Contacts URL, pinned to the junta's account when configured so a
	 * browser with several Google sessions opens the right one.
	 *
	 * @since  1.58.0
	 * @return string
	 */
	public static function google_url(): string {
		$account = ANPA_Socios_Config::google_contacts_email();

		return 'https://contacts.google.com/' . ( '' !== $account ? '?authuser=' . rawurlencode( $account ) : '' );
	}

	/**
	 * Members recorded by the last export (what Google Contacts holds), keyed by
	 * lower-case email. Pure.
	 *
	 * @since  1.61.0
	 * @param  array<string,mixed>|null $snapshot Stored option value.
	 * @return array<string,array{email:string,nome:string,apelidos:string}>
	 */
	public static function socios_do_snapshot( ?array $snapshot ): array {
		$previos = array();
		if ( null !== $snapshot && isset( $snapshot['socios'] ) && is_array( $snapshot['socios'] ) ) {
			foreach ( $snapshot['socios'] as $s ) {
				if ( is_array( $s ) && ! empty( $s['email'] ) ) {
					$previos[ strtolower( (string) $s['email'] ) ] = array(
						'email'    => strtolower( (string) $s['email'] ),
						'nome'     => (string) ( $s['nome'] ?? '' ),
						'apelidos' => (string) ( $s['apelidos'] ?? '' ),
					);
				}
			}
		}
		return $previos;
	}

	/**
	 * Members keyed by lower-case email. Pure.
	 *
	 * @since  1.61.0
	 * @param  array<int,array{email:string,nome:string,apelidos:string}> $socios Members.
	 * @return array<string,array{email:string,nome:string,apelidos:string}>
	 */
	public static function por_email( array $socios ): array {
		$map = array();
		foreach ( $socios as $s ) {
			$map[ strtolower( (string) $s['email'] ) ] = $s;
		}
		return $map;
	}

	/**
	 * Why a row is in «Altas / Baixas desde a última exportación» (1.71.0). A
	 * changed email (member's own, or the 2nd parent saved again with another
	 * address) shows up as one alta (new address) plus one baixa (old address)
	 * although nobody joined or left. Pure.
	 *
	 * @since  1.71.0
	 * @param  string                    $tipo         'alta' | 'baixa'.
	 * @param  array<string,string>|null $fila         socios row for that email (estado, creado_en, rol_familia) or null.
	 * @param  string                    $exportado_en Last confirmed export (MySQL local time).
	 * @return string Galician explanation.
	 */
	public static function motivo( string $tipo, ?array $fila, string $exportado_en ): string {
		$segundo = is_array( $fila ) && 'secundario' === (string) ( $fila['rol_familia'] ?? '' ) ? ' ' . __( '(2º proxenitor)', 'anpa-socios' ) : '';
		if ( 'alta' === $tipo ) {
			$creado = is_array( $fila ) ? (string) ( $fila['creado_en'] ?? '' ) : '';
			if ( '' !== $creado && '' !== $exportado_en && strcmp( $creado, $exportado_en ) <= 0 ) {
				return __( 'Xa era socio/a: correo novo (cambiado ou recuperado dunha baixa)', 'anpa-socios' ) . $segundo;
			}
			return __( 'Alta nova', 'anpa-socios' ) . $segundo;
		}
		if ( null === $fila ) {
			return __( 'Este correo xa non está na web: cambiouse por outro ou eliminouse', 'anpa-socios' );
		}
		if ( 'baixa' === (string) ( $fila['estado'] ?? '' ) ) {
			return __( 'Baixa confirmada', 'anpa-socios' ) . $segundo;
		}
		return sprintf( __( 'Xa non está activo/a (estado: %s)', 'anpa-socios' ), (string) ( $fila['estado'] ?? '' ) ) . $segundo;
	}

	/**
	 * Adds «motivo» to each alta / baixa row (one read-only query).
	 *
	 * @since  1.71.0
	 * @param  array<int,array<string,string>> $altas        Rows.
	 * @param  array<int,array<string,string>> $baixas       Rows.
	 * @param  string                          $exportado_en Last confirmed export.
	 * @return array{0:array<int,array<string,string>>,1:array<int,array<string,string>>}
	 */
	private static function con_motivos( array $altas, array $baixas, string $exportado_en ): array {
		global $wpdb;
		$emails = array();
		foreach ( array_merge( $altas, $baixas ) as $r ) {
			$emails[] = strtolower( trim( (string) $r['email'] ) );
		}
		$filas = array();
		if ( array() !== $emails ) {
			$soc_t = ANPA_Socios_DB::tabela_socios();
			$ph    = implode( ',', array_fill( 0, count( $emails ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only lookup, placeholders built above.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT LOWER(TRIM(email)) AS e, estado, creado_en, rol_familia FROM {$soc_t} WHERE LOWER(TRIM(email)) IN ({$ph})", ...$emails ), ARRAY_A );
			foreach ( is_array( $rows ) ? $rows : array() as $f ) {
				$filas[ (string) $f['e'] ] = $f;
			}
		}
		foreach ( $altas as &$r ) {
			$r['motivo'] = self::motivo( 'alta', $filas[ strtolower( trim( (string) $r['email'] ) ) ] ?? null, $exportado_en );
		}
		unset( $r );
		foreach ( $baixas as &$r ) {
			$r['motivo'] = self::motivo( 'baixa', $filas[ strtolower( trim( (string) $r['email'] ) ) ] ?? null, $exportado_en );
		}
		unset( $r );
		return array( $altas, $baixas );
	}

	/**
	 * Active members that were NOT in the last export (the "altas novas"), in the
	 * listing order of $actuais. Pure. With no previous export everyone is new.
	 *
	 * @since  1.61.0
	 * @param  array<int,array{email:string,nome:string,apelidos:string}>    $actuais Active members.
	 * @param  array<string,array{email:string,nome:string,apelidos:string}> $previos As socios_do_snapshot() returns.
	 * @return array<int,array{email:string,nome:string,apelidos:string}>
	 */
	public static function socios_novos( array $actuais, array $previos ): array {
		return array_values( array_diff_key( self::por_email( $actuais ), $previos ) );
	}

	/**
	 * Altas + baixas the Google label is missing: active emails not in the last
	 * export plus exported emails no longer active (same rule as estado()). Pure.
	 *
	 * @since  1.80.0
	 * @param  array<int,string>                   $emails  Active member emails.
	 * @param  array<string,array<string,string>> $previos As socios_do_snapshot() returns.
	 * @return int
	 */
	public static function conta_cambios( array $emails, array $previos ): int {
		$actuais = array();
		foreach ( $emails as $e ) {
			$e = strtolower( trim( (string) $e ) );
			if ( '' !== $e ) {
				$actuais[ $e ] = true;
			}
		}
		return count( array_diff_key( $actuais, $previos ) ) + count( array_diff_key( $previos, $actuais ) );
	}

	/**
	 * «Lista Gmail (N)» on the Xestión nav (1.80.0): contacts still to export.
	 * Only reads the emails, so it is cheap on every page load.
	 *
	 * @since  1.80.0
	 * @return int
	 */
	public static function cambios_pendentes(): int {
		global $wpdb;
		$soc_t = ANPA_Socios_DB::tabela_socios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only, ASCII SQL.
		$emails   = $wpdb->get_col( "SELECT email FROM {$soc_t} WHERE estado = 'activo' AND rol <> 'master' AND email <> '' AND email_sen_confirmar = 0" );
		$snapshot = get_option( self::OPTION_SNAPSHOT, null );
		return self::conta_cambios( is_array( $emails ) ? $emails : array(), self::socios_do_snapshot( is_array( $snapshot ) ? $snapshot : null ) );
	}

	/**
	 * Members the new snapshot must record after an export. The snapshot models
	 * what Google Contacts holds: a full export replaces the label (so it is
	 * exactly the current members), an export of the new members only ADDS them
	 * to the label (the baixas stay in Google until the full procedure is run),
	 * so the previous list is kept and the new ones appended. Pure.
	 *
	 * @since  1.61.0
	 * @param  bool                                                          $so_novas  True for the "altas novas" export.
	 * @param  array<int,array{email:string,nome:string,apelidos:string}>    $exportados Rows written to the CSV.
	 * @param  array<string,array{email:string,nome:string,apelidos:string}> $previos    Members of the previous snapshot.
	 * @return array<int,array{email:string,nome:string,apelidos:string}>
	 */
	public static function socios_tras_exportacion( bool $so_novas, array $exportados, array $previos ): array {
		if ( ! $so_novas ) {
			return array_values( $exportados );
		}
		return array_values( $previos + self::por_email( $exportados ) );
	}

	/**
	 * GET /admin/contactos-google/estado — last export vs. current members.
	 *
	 * @since  1.58.0
	 * @return WP_REST_Response
	 */
	public static function estado(): WP_REST_Response {
		global $wpdb;

		$actuais  = self::socios_activos();
		$snapshot = get_option( self::OPTION_SNAPSHOT, null );
		$snapshot = is_array( $snapshot ) ? $snapshot : null;
		$previos  = self::socios_do_snapshot( $snapshot );
		$actuais_map = self::por_email( $actuais );
		$altas  = self::socios_novos( $actuais, $previos );
		$baixas = array_values( array_diff_key( $previos, $actuais_map ) );
		// 1.71.0: say why each row is there (a changed email = one alta + one baixa).
		list( $altas, $baixas ) = self::con_motivos( $altas, $baixas, null === $snapshot ? '' : (string) ( $snapshot['exportado_en'] ?? '' ) );

		$soc_t     = ANPA_Socios_DB::tabela_socios();
		$pendentes = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$soc_t} WHERE estado = 'activo' AND baixa_estado = 'solicitada' AND rol <> 'master'" );

		return new WP_REST_Response(
			array(
				'etiqueta'          => self::LABEL,
				'conta_google'      => ANPA_Socios_Config::google_contacts_email(),
				'conta_xunta'       => ANPA_Socios_Config::master_email(),
				'google_url'        => self::google_url(),
				'total_actuais'     => count( $actuais ),
				// 1.65.0: families = who pays (one fee per family); emails = who is on the list (both parents).
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only count, ASCII SQL.
				'total_familias'    => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT COALESCE(NULLIF(familia_id, 0), id)) FROM {$soc_t} WHERE estado = 'activo' AND rol <> 'master' AND email <> ''" ),
				'ultima_exportacion' => null === $snapshot ? null : array(
					'exportado_en' => (string) ( $snapshot['exportado_en'] ?? '' ),
					'por'          => (string) ( $snapshot['por'] ?? '' ),
					'total'        => (int) ( $snapshot['total'] ?? count( $previos ) ),
					// 1.61.0: 'completa' (whole label) or 'novas' (only the new members were added).
					'tipo'         => (string) ( $snapshot['tipo'] ?? 'completa' ),
					'exportados'   => (int) ( $snapshot['exportados'] ?? ( $snapshot['total'] ?? count( $previos ) ) ),
				),
				'altas'             => $altas,
				'baixas'            => $baixas,
				'baixas_sen_confirmar' => $pendentes,
				'precisa_exportar'  => null === $snapshot || array() !== $altas || array() !== $baixas,
				// 1.80.0: the number on the «Lista Gmail (N)» nav button.
				'cambios_pendentes' => count( $altas ) + count( $baixas ),
				// 1.66.0: a download the junta has not confirmed (or discarded) yet.
				'exportacion_pendente' => self::pendente_resumo(),
				// 1.63.0: links the start-of-year email will carry (Axustes xerais → Socios, Extraescolares → Axustes).
				'instrucions_url'   => ANPA_Socios_Config::instrucions_url(),
				'extraescolares_url' => ANPA_Socios_Config::extraescolares_url(),
			),
			200
		);
	}

	/**
	 * Builds the CSV body. Public and pure so it can be unit-tested.
	 *
	 * UTF-8 WITHOUT BOM (a BOM in front of "First Name" breaks Google's header
	 * matching), CRLF rows, every cell quoted. The Labels column carries the
	 * list label plus "* myContacts" (Google's marker for the main Contacts
	 * list, present in its own exports) separated by ":::".
	 *
	 * @since  1.58.0
	 * @param  array<int,array<string,string>> $socios Members (email, nome, apelidos; telefono and notas since 1.75.0).
	 * @return string
	 */
	public static function build_csv( array $socios ): string {
		$csv = ANPA_Socios_Csv::row( self::GOOGLE_HEADERS );
		foreach ( $socios as $s ) {
			$row = array_fill( 0, count( self::GOOGLE_HEADERS ), '' );
			$row[0]  = (string) $s['nome'];
			$row[2]  = (string) $s['apelidos'];
			// 1.75.0: who this parent is and of whom (Notes), and their phone.
			$row[14] = (string) ( $s['notas'] ?? '' );
			$row[16] = self::LABEL . ' ::: * myContacts';
			$row[18] = (string) $s['email'];
			$tel     = self::telefono_google( (string) ( $s['telefono'] ?? '' ) );
			if ( '' !== $tel ) {
				$row[19] = 'Mobile';
				$row[20] = $tel;
			}
			$csv    .= ANPA_Socios_Csv::row( $row );
		}

		return $csv;
	}

	/**
	 * GET /admin/contactos-google/export — downloads the CSV and leaves the export
	 * pending of confirmation (1.66.0; before, it recorded the snapshot at once).
	 *
	 * @since  1.58.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function export( WP_REST_Request $request ): WP_REST_Response {
		$actuais = self::socios_activos();
		// 1.61.0: ?ambito=novas → only the members that joined since the last export
		// (to import them into the existing label without deleting it first).
		$so_novas = 'novas' === sanitize_key( (string) $request->get_param( 'ambito' ) );
		$snapshot = get_option( self::OPTION_SNAPSHOT, null );
		$previos  = self::socios_do_snapshot( is_array( $snapshot ) ? $snapshot : null );
		$socios   = $so_novas ? self::socios_novos( $actuais, $previos ) : $actuais;
		$csv      = self::build_csv( $socios );
		// 1.75.0: the stored list keeps only email, name and surname (no phones or children's names).
		$gardados = array_map( static function ( array $x ): array {
			return array( 'email' => (string) $x['email'], 'nome' => (string) $x['nome'], 'apelidos' => (string) $x['apelidos'] );
		}, self::socios_tras_exportacion( $so_novas, $socios, $previos ) );

		// 1.66.0: the file is served now, but it is RECORDED only when the junta confirms
		// the browser saved it (confirmar_exportacion). Until then altas/baixas stay as they are.
		$user = wp_get_current_user();
		update_option(
			self::OPTION_PENDENTE,
			array(
				'exportado_en' => current_time( 'mysql' ),
				'por'          => $user instanceof WP_User ? (string) $user->user_email : '',
				'total'        => count( $gardados ),
				'tipo'         => $so_novas ? 'novas' : 'completa',
				'exportados'   => count( $socios ),
				'socios'       => $gardados,
			),
			false
		);
		ANPA_Socios_Admin_Shared::write_audit( $request, 'export', 'contactos-google', $so_novas ? 'export_csv_novas' : 'export_csv' );

		$filename = 'socios-web-anpa-google-' . ( $so_novas ? 'novas-' : '' ) . gmdate( 'Y-m-d' ) . '.csv';
		$response = new WP_REST_Response( null, 200 );
		$response->set_headers( array(
			'Content-Type'        => 'text/csv; charset=utf-8',
			'Content-Disposition' => 'attachment; filename="' . $filename . '"',
			'Content-Length'      => (string) strlen( $csv ),
			'Cache-Control'       => 'no-store',
		) );
		// Same raw-CSV serving trick as the other exports (WP REST only speaks JSON natively).
		add_filter( 'rest_pre_serve_request', function ( $served, $result ) use ( $csv ) {
			if ( $result instanceof WP_HTTP_Response ) {
				$headers = $result->get_headers();
				if ( isset( $headers['Content-Type'] ) && 0 === strpos( $headers['Content-Type'], 'text/csv' ) ) {
					foreach ( $headers as $key => $value ) {
						header( "$key: $value" );
					}
					echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw CSV download.
					return true;
				}
			}
			return $served;
		}, 10, 2 );

		return $response;
	}
}
