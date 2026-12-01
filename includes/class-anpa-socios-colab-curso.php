<?php
/**
 * Collaborators network (1.109.0): the start-of-course email to the shops.
 *
 * - When the junta notifies the start of the school year (extracurricular
 *   module, «Notificar comezo do curso»), the module's hourly job tells the
 *   shops, once per course and in batches: a shop in the network gets what
 *   it has in force and an invitation to publish more; a shop that left by
 *   itself (or by its end date) is invited back with a signed link.
 * - Never to a shop the junta removed, to a legacy inactive shop without a
 *   removal type, nor to a shop that opted out (`correo_curso` = 0).
 * - The automatic sending is a switch, off by default. Turning it on after
 *   the course was notified sends nothing for that course (no retroactive
 *   sending); the junta has its own «send now».
 * - Link tokens travel in the URL fragment, change state only on POST, are
 *   signed with a key derived from wp_salt('auth'), expire, and are single
 *   use through a random nonce stored on the shop (never the token itself).
 *
 * @since  1.109.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Start-of-course email to the collaborating shops.
 *
 * @since 1.109.0
 */
final class ANPA_Socios_Colab_Curso {

	/** '1' = the hourly job sends the email ('0' or missing = off). */
	const OPTION_ACTIVADO = 'anpa_colab_curso_correo';

	/** Course (e.g. «2026/2027») whose email is already handled. */
	const OPTION_AVISADO = 'anpa_colab_curso_avisado';

	/** 1.112.0: last course whose start the junta notified ('' = none). */
	const OPTION_NOTIFICADO = 'anpa_colab_curso_notificado';

	/** 1.112.0: the Extraescolares option read once for a course notified before the update. */
	const OPTION_PRAZO_INICIAL_ANTIGA = 'anpa_socios_prazo_inicial';

	/** Emails per hourly run. */
	const LOTE = 25;

	/** Days the links of the «come back» email are valid. */
	const DIAS_LIGAZON = 30;

	/**
	 * Whether the automatic sending is on.
	 *
	 * @return bool
	 */
	public static function activado(): bool {
		return '1' === (string) get_option( self::OPTION_ACTIVADO, '0' );
	}

	/**
	 * Turns the automatic sending on or off. Turning it on when the active
	 * course was already notified records that course as handled (nothing is
	 * sent for it), unless a sending for it is half-way (it then goes on).
	 *
	 * @param  bool   $on  On.
	 * @param  string $por Admin email.
	 * @return void
	 */
	public static function activar( bool $on, string $por ): void {
		$antes = self::activado();
		update_option( self::OPTION_ACTIVADO, $on ? '1' : '0', false );
		if ( $on && ! $antes ) {
			$curso = self::curso_notificado();
			if ( '' !== $curso && self::avisado() !== $curso && ! self::a_medias( $curso ) ) {
				update_option( self::OPTION_AVISADO, $curso, false );
			}
		}
		if ( $on !== $antes ) {
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'colab', 'curso_correo', $on ? 'colab_curso_correo_activado' : 'colab_curso_correo_desactivado' );
		}
	}

	/**
	 * The active course when its start has been notified, else ''.
	 *
	 * 1.112.0: the module keeps its own record (OPTION_NOTIFICADO), written
	 * when Extraescolares fires `anpa_socios_curso_notificado`. A site whose
	 * course was notified before the update has no record yet: the first
	 * read takes it, once, from the 1.93.0 option of the initial enrolment
	 * period (by name), so the hourly path goes on for that course.
	 *
	 * @return string
	 */
	public static function curso_notificado(): string {
		$curso = class_exists( 'ANPA_Socios_Curso_Activo' ) ? ANPA_Socios_Curso_Activo::get() : null;
		if ( ! is_string( $curso ) || '' === $curso ) {
			return '';
		}
		$gardado = get_option( self::OPTION_NOTIFICADO, null );
		if ( null === $gardado || false === $gardado ) {
			$all     = get_option( self::OPTION_PRAZO_INICIAL_ANTIGA, array() );
			$gardado = ( is_array( $all ) && isset( $all[ $curso ] ) && is_array( $all[ $curso ] ) ) ? $curso : '';
			update_option( self::OPTION_NOTIFICADO, $gardado, false );
		}

		return ANPA_Socios_Colab::curso_notificado( (string) $gardado, $curso );
	}

	/**
	 * `anpa_socios_curso_notificado`: the junta notified the start of a
	 * course (Extraescolares). Only recorded here: the hourly job sends the
	 * emails in batches, and OPTION_AVISADO plus each shop's curso_avisado
	 * make a second notification of the same course send nothing.
	 *
	 * @param  mixed $curso Course («2026/2027»).
	 * @return void
	 */
	public static function rexistrar_notificado( $curso ): void {
		$curso = is_string( $curso ) ? trim( $curso ) : '';
		if ( self::curso_valido( $curso ) ) {
			update_option( self::OPTION_NOTIFICADO, $curso, false );
		}
	}

	/**
	 * Course whose email is already handled ('' = none).
	 *
	 * @return string
	 */
	public static function avisado(): string {
		return (string) get_option( self::OPTION_AVISADO, '' );
	}

	/**
	 * Whether the hourly job has something to send.
	 *
	 * @return bool
	 */
	public static function pendente(): bool {
		if ( ! self::activado() ) {
			return false;
		}
		$curso = self::curso_notificado();

		return '' !== $curso && $curso !== self::avisado();
	}

	/**
	 * Who would get which email now (and, in `pendentes`, how many of those
	 * have not been told for the notified course yet).
	 *
	 * @return array{activos:int,invitados:int,excluidos_xunta:int,sen_correo:int,pendentes:int}
	 */
	public static function destinatarios(): array {
		global $wpdb;
		$out = array( 'activos' => 0, 'invitados' => 0, 'excluidos_xunta' => 0, 'sen_correo' => 0, 'pendentes' => 0 );
		if ( ! self::esquema() ) {
			return $out;
		}
		$curso = self::curso_notificado();
		$hoxe  = ANPA_Socios_Colab_Service::hoxe();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, no input.
		$rows = $wpdb->get_results( 'SELECT estado, baixa_tipo, correo_curso, colabora_ata, curso_avisado FROM ' . ANPA_Socios_Colab_DB::comercios(), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$d = ANPA_Socios_Colab::destino_curso( $r, $hoxe );
			if ( 'activo' === $d ) {
				++$out['activos'];
			} elseif ( 'volver' === $d ) {
				++$out['invitados'];
			} elseif ( 'xunta' === $d ) {
				++$out['excluidos_xunta'];
			} elseif ( 'sen_correo' === $d ) {
				++$out['sen_correo'];
			}
			if ( '' !== $curso && in_array( $d, array( 'activo', 'volver' ), true ) && (string) $r['curso_avisado'] !== $curso ) {
				++$out['pendentes'];
			}
		}

		return $out;
	}

	/**
	 * The email a shop gets for a course. For the «come back» email a new
	 * nonce is stored on the shop (the links of an older email stop working).
	 *
	 * @param  array<string,mixed> $comercio Shop row.
	 * @param  string              $curso    Course.
	 * @return array{tipo:string,asunto:string,html:string} `tipo` '' when the shop gets none.
	 */
	public static function correo( array $comercio, string $curso ): array {
		$tipo   = ANPA_Socios_Colab::destino_curso( $comercio, ANPA_Socios_Colab_Service::hoxe() );
		$inicio = self::inicio_actividades( $curso );
		$panel  = ANPA_Socios_Colab_Page::url_acceso();
		if ( 'activo' === $tipo ) {
			// 1.114.0 (paso 3): template colab_curso_activo.
			return array( 'tipo' => 'activo' ) + ANPA_Socios_Colab_Plantillas::asunto_html( ANPA_Socios_Colab_Plantillas::curso_activo( $comercio, self::vantaxes( (int) $comercio['id'] ), $curso, $inicio, $panel ) );
		}
		if ( 'volver' !== $tipo ) {
			return array( 'tipo' => '', 'asunto' => '', 'html' => '' );
		}
		$volver = '';
		$sen    = '';
		$nonce  = self::novo_nonce( (int) $comercio['id'] );
		if ( '' === $nonce ) {
			return array( 'tipo' => '', 'asunto' => '', 'html' => '' ); // Its state changed meanwhile: no invitation.
		}
		if ( '' !== $panel ) {
			$caduca = time() + self::DIAS_LIGAZON * DAY_IN_SECONDS;
			$volver = $panel . '#volver=' . ANPA_Socios_Colab::token_volver( (int) $comercio['id'], 'volver', $caduca, $nonce, self::segredo() );
			$sen    = $panel . '#sen-correo=' . ANPA_Socios_Colab::token_volver( (int) $comercio['id'], 'sen_correo', $caduca, $nonce, self::segredo() );
		}

		// 1.114.0 (paso 3): template colab_curso_volver.
		return array( 'tipo' => 'volver' ) + ANPA_Socios_Colab_Plantillas::asunto_html( ANPA_Socios_Colab_Plantillas::curso_volver( $comercio, $curso, $inicio, $volver, $sen, null !== ANPA_Socios_Colab_Captacion::acordo_vixente(), self::DIAS_LIGAZON ) );
	}

	/**
	 * The email of a type for a fictitious shop, with sample advantages and
	 * links that do not work ('#'), for the junta's preview. Nothing is read
	 * from or written to the module's tables.
	 *
	 * @param  string $tipo 'activo' or 'volver'.
	 * @return array{tipo:string,asunto:string,html:string}
	 */
	public static function mostra( string $tipo ): array {
		$tipo  = 'volver' === $tipo ? 'volver' : 'activo';
		$ano   = (int) wp_date( 'Y' );
		$ano   = (int) wp_date( 'n' ) >= 7 ? $ano : $ano - 1;
		$curso = $ano . '/' . ( $ano + 1 );
		$c     = array(
			'id'           => 0,
			'nome'         => __( 'Libraría O Exemplo', 'anpa-socios' ),
			'colabora_ata' => ( $ano + 1 ) . '-06-30',
		);
		if ( 'activo' === $tipo ) {
			$vantaxes = array(
				array( 'titulo' => __( 'Desconto en material escolar', 'anpa-socios' ), 'desconto' => '10 %' ),
				array( 'titulo' => __( 'Agasallo coa primeira compra do curso', 'anpa-socios' ), 'desconto' => __( 'Un marcapáxinas', 'anpa-socios' ) ),
			);

			return array( 'tipo' => 'activo' ) + ANPA_Socios_Colab_Plantillas::asunto_html( ANPA_Socios_Colab_Plantillas::curso_activo( $c, $vantaxes, $curso, $ano . '-10-01', '#' ) );
		}

		return array( 'tipo' => 'volver' ) + ANPA_Socios_Colab_Plantillas::asunto_html( ANPA_Socios_Colab_Plantillas::curso_volver( $c, $curso, $ano . '-10-01', '#', '#', true, self::DIAS_LIGAZON ) );
	}

	/**
	 * Sends the preview of a type to an address, «[PROBA] » before the subject.
	 *
	 * @param  string $to   Address.
	 * @param  string $tipo 'activo' or 'volver'.
	 * @return bool
	 */
	public static function enviar_proba( string $to, string $tipo ): bool {
		$to = strtolower( trim( $to ) );
		if ( false === filter_var( $to, FILTER_VALIDATE_EMAIL ) ) {
			return false;
		}
		$m = self::mostra( $tipo );

		return ANPA_Socios_Email::enviar_simple( $to, '[PROBA] ' . $m['asunto'], $m['html'] );
	}

	/**
	 * The junta's «send now»: every shop not told yet for the course, with no
	 * batch limit. The course is then recorded as handled.
	 *
	 * @param  string $curso Course.
	 * @param  string $por   Admin email.
	 * @return array{activos:int,invitados:int,erros:int}
	 */
	public static function enviar( string $curso, string $por ): array {
		$out = array( 'activos' => 0, 'invitados' => 0, 'erros' => 0 );
		if ( ! self::esquema() || ! self::curso_valido( $curso ) ) {
			return $out;
		}
		// Pages of 100 until nobody is left; a page that marks nobody ends it
		// (a failing statement must not loop for ever).
		do {
			$r                 = self::procesar( $curso, 100 );
			$out['activos']   += $r['activos'];
			$out['invitados'] += $r['invitados'];
			$out['erros']     += $r['erros'];
		} while ( $r['marcados'] > 0 );
		update_option( self::OPTION_AVISADO, $curso, false );
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'curso', $curso, 'colab_curso_enviado' );
		self::avisar_xunta_enviado( $curso, $out['activos'], $out['invitados'] );

		return $out;
	}

	/**
	 * Summary for the junta once the campaign of a course is over (channels
	 * of the notice «Publicacións e correos da Rede»). The hourly path sends
	 * in batches, so it gives no counts.
	 *
	 * @param  string $curso     Course.
	 * @param  int    $activos   Mails to active shops (0 = not known).
	 * @param  int    $invitados Invitations to come back.
	 * @return void
	 */
	private static function avisar_xunta_enviado( string $curso, int $activos, int $invitados ): void {
		$linha = $activos + $invitados > 0
			/* translators: 1: course, 2: active shops, 3: shops invited to come back */
			? sprintf( __( 'Curso %1$s: enviouse a %2$d establecementos activos e a %3$d convidados a volver.', 'anpa-socios' ), $curso, $activos, $invitados )
			/* translators: %s: course */
			: sprintf( __( 'Curso %s: rematou o envío aos establecementos.', 'anpa-socios' ), $curso );
		$titulo = __( 'Correo de comezo de curso aos establecementos colaboradores', 'anpa-socios' );
		$html   = '<h2>' . esc_html( $titulo ) . '</h2><p>' . esc_html( $linha ) . '</p>';
		ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_CORREOS, $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html, $titulo, $linha, 'axustes' );
	}

	/**
	 * Hourly: when pendente(), up to LOTE emails to the shops not told yet for
	 * the notified course; once nobody is left the course is handled.
	 *
	 * @return int Emails sent.
	 */
	public static function executar_se_toca(): int {
		if ( ! self::esquema() || ! ANPA_Socios_Colab_DB::activo() || ! self::pendente() ) {
			return 0;
		}
		$curso = self::curso_notificado();
		if ( ! self::curso_valido( $curso ) ) {
			return 0;
		}
		$r = self::procesar( $curso, self::LOTE );
		if ( 0 === self::restantes( $curso ) ) {
			update_option( self::OPTION_AVISADO, $curso, false );
			ANPA_Socios_Admin_Shared::write_audit_actor( 'sistema', 'sistema', 'curso', $curso, 'colab_curso_enviado' );
			self::avisar_xunta_enviado( $curso, 0, 0 );
		}

		return $r['activos'] + $r['invitados'];
	}

	/**
	 * A shop wants (or no longer wants) the start-of-course email (its panel).
	 *
	 * @param  int    $comercio_id Shop id (from the session).
	 * @param  bool   $recibir     Receive it.
	 * @param  string $por         Shop email.
	 * @return bool
	 */
	public static function recibir( int $comercio_id, bool $recibir, string $por ): bool {
		global $wpdb;
		if ( $comercio_id <= 0 || ! self::esquema() ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$n = $wpdb->update( ANPA_Socios_Colab_DB::comercios(), array( 'correo_curso' => $recibir ? 1 : 0, 'actualizado_en' => current_time( 'mysql' ) ), array( 'id' => $comercio_id ), array( '%d', '%s' ), array( '%d' ) );
		if ( false === $n ) {
			return false;
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'comercio', 'comercio_colab', (string) $comercio_id, $recibir ? 'correo_curso_alta' : 'correo_curso_baixa' );

		return true;
	}

	/**
	 * A signed link of the «come back» email, sent back by the access page
	 * with a POST. Every failure gets the same answer.
	 *
	 * @param  string $token  Token from the URL fragment.
	 * @param  string $accion 'volver' or 'sen_correo'.
	 * @return true|WP_Error
	 */
	public static function volver( string $token, string $accion ) {
		global $wpdb;
		$erro = new WP_Error( 'anpa_colab_ligazon', __( 'Esta ligazón xa non vale. Se precisas axuda, escribe á ANPA.', 'anpa-socios' ), array( 'status' => 400 ) );
		if ( ! self::esquema() || ! in_array( $accion, ANPA_Socios_Colab::ACCIONS_VOLVER, true ) ) {
			return $erro;
		}
		$t = ANPA_Socios_Colab::token_volver_valido( $token, $accion, self::segredo(), time() );
		if ( null === $t ) {
			return $erro;
		}
		$c = ANPA_Socios_Colab_Service::comercio( $t['id'] );
		if ( null === $c || 32 !== strlen( (string) $c['volver_nonce'] ) || ! hash_equals( (string) $c['volver_nonce'], $t['nonce'] ) ) {
			return $erro;
		}
		$podes = 'inactivo' === (string) $c['estado'] && in_array( (string) $c['baixa_tipo'], array( 'propia', 'remate' ), true );
		if ( 'volver' === $accion && ! $podes ) {
			return $erro;
		}
		// Single use: one conditional statement on the nonce read.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$onde = 'volver' === $accion ? " AND estado = 'inactivo' AND baixa_tipo IN ('propia','remate')" : '';
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . " SET volver_nonce = '' WHERE id = %d AND volver_nonce = %s" . $onde, $t['id'], $t['nonce'] ) );
		if ( 1 !== (int) $n ) {
			return $erro;
		}
		$email = strtolower( (string) $c['email'] );
		if ( 'sen_correo' === $accion ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->update( ANPA_Socios_Colab_DB::comercios(), array( 'correo_curso' => 0, 'actualizado_en' => current_time( 'mysql' ) ), array( 'id' => $t['id'] ), array( '%d', '%s' ), array( '%d' ) );
			ANPA_Socios_Admin_Shared::write_audit_actor( $email, 'comercio', 'comercio_colab', (string) $t['id'], 'correo_curso_baixa' );

			return true;
		}
		if ( ! ANPA_Socios_Colab_Service::reactivar_comercio( $t['id'], 'ligazon' ) ) {
			return $erro;
		}
		$acordo = ANPA_Socios_Colab_Captacion::acordo_vixente();
		if ( null !== $acordo ) {
			$persoa = '' !== (string) ( $c['acordo_persoa'] ?? '' ) ? (string) $c['acordo_persoa'] : (string) ( $c['responsable'] ?? '' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->update(
				ANPA_Socios_Colab_DB::comercios(),
				array(
					'acordo_version' => $acordo['version'],
					'acordo_hash'    => $acordo['hash'],
					'acordo_ts'      => time(),
					'acordo_persoa'  => ANPA_Socios_Colab::texto( '' !== $persoa ? $persoa : $email, 120 ),
					// 1.109.0: accepted on the web now; a signed paper of an
					// earlier acceptance is no longer this shop's agreement.
					'acordo_modo'    => 'web',
					'acordo_doc'     => '',
					'acordo_ligazon' => '',
				),
				array( 'id' => $t['id'] ),
				array( '%d', '%s', '%d', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			ANPA_Socios_Colab_Captacion::borrar_ficheiro_acordo( (string) ( $c['acordo_doc'] ?? '' ) );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( $email, 'comercio', 'comercio_colab', (string) $t['id'], 'comercio_volta_ligazon' );
		self::avisar_xunta_volta( (string) $c['nome'], null !== $acordo ? (int) $acordo['version'] : 0 );

		return true;
	}

	// ── Helpers ───────────────────────────────────────────────────────

	/**
	 * Sends to up to `$max` shops not told yet for the course. Each shop is
	 * marked BEFORE its email (one conditional statement): a crash or two
	 * runs at once never mail a shop twice.
	 *
	 * @param  string $curso Course.
	 * @param  int    $max   Shops per call.
	 * @return array{activos:int,invitados:int,erros:int,marcados:int}
	 */
	private static function procesar( string $curso, int $max ): array {
		global $wpdb;
		$out = array( 'activos' => 0, 'invitados' => 0, 'erros' => 0, 'marcados' => 0 );
		$t   = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE " . self::onde_destinatarios() . ' ORDER BY id ASC LIMIT %d', $curso, max( 1, $max ) ), ARRAY_A );
		$hoxe = ANPA_Socios_Colab_Service::hoxe();
		foreach ( is_array( $rows ) ? $rows : array() as $c ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$n = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET curso_avisado = %s WHERE id = %d AND curso_avisado <> %s", $curso, (int) $c['id'], $curso ) );
			if ( 1 !== (int) $n ) {
				continue;
			}
			++$out['marcados'];
			// Read again: the junta may have removed or reactivated the shop since
			// the page was loaded, and a removed shop must never be mailed.
			$c = ANPA_Socios_Colab_Service::comercio( (int) $c['id'] );
			if ( null === $c ) {
				continue;
			}
			$destino = ANPA_Socios_Colab::destino_curso( $c, $hoxe );
			if ( ! in_array( $destino, array( 'activo', 'volver' ), true ) ) {
				continue; // E.g. an active shop already past its last day.
			}
			if ( 'volver' === $destino && '' === ANPA_Socios_Colab_Page::url_acceso() ) {
				++$out['erros']; // No page to come back from: the email would have no button.
				continue;
			}
			$m = self::correo( $c, $curso );
			if ( '' === $m['tipo'] || ! ANPA_Socios_Email::enviar_simple( (string) $c['email'], $m['asunto'], $m['html'] ) ) {
				++$out['erros'];
				continue;
			}
			++$out[ 'activo' === $m['tipo'] ? 'activos' : 'invitados' ];
		}

		return $out;
	}

	/**
	 * Shops still to be told for a course.
	 *
	 * @param  string $curso Course.
	 * @return int
	 */
	private static function restantes( string $curso ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE ' . self::onde_destinatarios(), $curso ) );
	}

	/**
	 * WHERE of the shops that may get the email and were not told for the
	 * course (one %s placeholder: the course). The final word is
	 * ANPA_Socios_Colab::destino_curso().
	 *
	 * @return string
	 */
	private static function onde_destinatarios(): string {
		return "correo_curso = 1 AND curso_avisado <> %s AND ( estado = 'activo' OR ( estado = 'inactivo' AND baixa_tipo IN ( 'propia', 'remate' ) ) )";
	}

	/**
	 * Whether a sending for the course was started and not finished.
	 *
	 * @param  string $curso Course.
	 * @return bool
	 */
	private static function a_medias( string $curso ): bool {
		global $wpdb;
		if ( ! self::esquema() ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE curso_avisado = %s', $curso ) ) > 0;
	}

	/**
	 * A new random nonce stored on the shop ('' when it could not be stored).
	 *
	 * @param  int $id Shop id.
	 * @return string
	 */
	private static function novo_nonce( int $id ): string {
		global $wpdb;
		if ( $id <= 0 ) {
			return '';
		}
		$nonce = bin2hex( random_bytes( 16 ) );
		// Only on a shop that may come back by itself: never on an active one
		// nor on one the junta removed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . " SET volver_nonce = %s WHERE id = %d AND estado = 'inactivo' AND baixa_tipo IN ('propia','remate')", $nonce, $id ) );

		return 1 === (int) $n ? $nonce : '';
	}

	/**
	 * Approved offers of a shop in force today (title and advantage label).
	 *
	 * @param  int $id Shop id.
	 * @return array<int,array{titulo:string,desconto:string}>
	 */
	private static function vantaxes( int $id ): array {
		$hoxe = ANPA_Socios_Colab_Service::hoxe();
		$out  = array();
		foreach ( ANPA_Socios_Colab_Service::ofertas_de( $id ) as $o ) {
			if ( ANPA_Socios_Colab::APROBADA === (string) $o['estado'] && ANPA_Socios_Colab::vixente( (string) $o['valida_dende'], (string) $o['valida_ata'], $hoxe ) ) {
				$out[] = array( 'titulo' => (string) $o['titulo'], 'desconto' => (string) $o['desconto'] );
			}
		}

		return array_reverse( $out ); // Oldest first.
	}

	/**
	 * First day of the activities of a course, when the junta gave it.
	 *
	 * @param  string $curso Course.
	 * @return string YYYY-MM-DD or ''.
	 */
	private static function inicio_actividades( string $curso ): string {
		if ( ! class_exists( 'ANPA_Socios_Admin_Trimestres_Handler' ) ) {
			return '';
		}
		$p = ANPA_Socios_Admin_Trimestres_Handler::prazo_inicial( $curso );

		return ANPA_Socios_Colab::data( (string) $p['inicio_actividades'] );
	}

	/**
	 * Tells the junta a shop came back with the link.
	 *
	 * @param  string $nome    Shop name.
	 * @param  int    $version Agreement version it accepted (0 = none in force).
	 * @return void
	 */
	private static function avisar_xunta_volta( string $nome, int $version ): void {
		/* translators: %s: shop name */
		$t = sprintf( __( '%s volveu á Rede de Colaboradores coa ligazón do correo de comezo de curso. O seu comercio está activo de novo.', 'anpa-socios' ), $nome );
		if ( $version > 0 ) {
			/* translators: %d: agreement version */
			$t .= ' ' . sprintf( __( 'Aceptou a versión %d do acordo de colaboración.', 'anpa-socios' ), $version );
		}
		$html = '<h2>' . esc_html__( 'Un comercio volveu á Rede de Colaboradores', 'anpa-socios' ) . '</h2>'
			. '<p>' . esc_html( $t ) . '</p>'
			. '<p><a href="' . esc_url( ANPA_Socios_Colab_Service::admin_url() ) . '">' . esc_html__( 'Ver os establecementos', 'anpa-socios' ) . '</a></p>';
		/* translators: %s: association name */
		ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS, sprintf( __( 'Un colaborador volveu — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Un establecemento volveu á Rede de colaboradores', 'anpa-socios' ), __( 'Volveu a través da ligazón do correo de comezo de curso.', 'anpa-socios' ), 'establecementos' );
	}

	/**
	 * A course string that fits `curso_avisado` (e.g. «2026/2027»).
	 *
	 * @param  string $curso Course.
	 * @return bool
	 */
	private static function curso_valido( string $curso ): bool {
		return 1 === preg_match( '#^\d{4}/\d{4}$#', $curso );
	}

	/**
	 * Whether the module's tables are at this version.
	 *
	 * @return bool
	 */
	private static function esquema(): bool {
		return ANPA_Socios_Colab_DB::DB_VERSION === (string) get_option( ANPA_Socios_Colab_DB::VERSION_OPTION, '' );
	}

	/**
	 * Key of the link tokens (never stored, never sent).
	 *
	 * @return string
	 */
	private static function segredo(): string {
		return wp_salt( 'auth' ) . '|anpa_colab_curso_volver';
	}
}
