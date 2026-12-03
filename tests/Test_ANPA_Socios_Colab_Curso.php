<?php
/**
 * 1.109.0: collaborators network — the start-of-course email to the shops
 * (signed «come back» / «no more emails» links) and the retention of a
 * removed shop's data 24 months after its removal.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Curso extends TestCase {

	const SEGREDO = 'segredo-de-proba';

	const NONCE = '0123456789abcdef0123456789abcdef';

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	/**
	 * @param  string $s    Source.
	 * @param  string $from Start marker.
	 * @param  string $to   End marker (after $from).
	 * @return string
	 */
	private function tramo( string $s, string $from, string $to ): string {
		$i = strpos( $s, $from );
		$this->assertNotFalse( $i, $from );
		$j = strpos( $s, $to, (int) $i + strlen( $from ) );
		$this->assertNotFalse( $j, $to );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function curso( string $nome ): string {
		return $this->tramo( $this->src( 'includes/class-anpa-socios-colab-curso.php' ), 'function ' . $nome . '(', "\n\t}\n" );
	}

	private function svc( string $nome ): string {
		return $this->tramo( $this->src( 'includes/class-anpa-socios-colab-service.php' ), 'function ' . $nome . '(', "\n\t}\n" );
	}

	private function rest( string $nome ): string {
		return $this->tramo( $this->src( 'includes/class-anpa-socios-colab-rest.php' ), 'function ' . $nome . '(', "\n\t}\n" );
	}

	// ── Pure rules: link tokens ───────────────────────────────────────

	public function test_token_round_trip(): void {
		$t = ANPA_Socios_Colab::token_volver( 42, 'volver', 2000000000, self::NONCE, self::SEGREDO );
		$this->assertMatchesRegularExpression( '/^42\.volver\.2000000000\.[0-9a-f]{32}\.[0-9a-f]{64}$/', $t );
		$p = ANPA_Socios_Colab::ler_token_volver( $t );
		$this->assertSame( array( 'id' => 42, 'accion' => 'volver', 'caduca' => 2000000000, 'nonce' => self::NONCE, 'mac' => substr( $t, -64 ) ), $p );
		$this->assertSame( array( 'id' => 42, 'nonce' => self::NONCE ), ANPA_Socios_Colab::token_volver_valido( $t, 'volver', self::SEGREDO, 1900000000 ) );

		$s = ANPA_Socios_Colab::token_volver( 42, 'sen_correo', 2000000000, self::NONCE, self::SEGREDO );
		$this->assertSame( array( 'id' => 42, 'nonce' => self::NONCE ), ANPA_Socios_Colab::token_volver_valido( $s, 'sen_correo', self::SEGREDO, 1900000000 ) );
		$this->assertNotSame( substr( $t, -64 ), substr( $s, -64 ), 'the action is signed' );
	}

	public function test_token_expires(): void {
		$t = ANPA_Socios_Colab::token_volver( 7, 'volver', 1000, self::NONCE, self::SEGREDO );
		$this->assertNotNull( ANPA_Socios_Colab::token_volver_valido( $t, 'volver', self::SEGREDO, 1000 ), 'valid on its last second' );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( $t, 'volver', self::SEGREDO, 1001 ) );
	}

	public function test_token_wrong_action_key_or_tampering(): void {
		$t = ANPA_Socios_Colab::token_volver( 7, 'volver', 2000000000, self::NONCE, self::SEGREDO );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( $t, 'sen_correo', self::SEGREDO, 1 ), 'wrong action' );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( $t, 'volver', 'outro-segredo', 1 ), 'wrong key' );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( str_replace( '7.volver.', '8.volver.', $t ), 'volver', self::SEGREDO, 1 ), 'other shop' );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( str_replace( '.2000000000.', '.2000000001.', $t ), 'volver', self::SEGREDO, 1 ), 'longer life' );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( str_replace( '7.volver.', '7.sen_correo.', $t ), 'sen_correo', self::SEGREDO, 1 ), 'other action, same mac' );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( str_replace( self::NONCE, str_repeat( 'f', 32 ), $t ), 'volver', self::SEGREDO, 1 ), 'other nonce' );
		$ultimo = substr( $t, -1 );
		$this->assertNull( ANPA_Socios_Colab::token_volver_valido( substr( $t, 0, -1 ) . ( '0' === $ultimo ? '1' : '0' ), 'volver', self::SEGREDO, 1 ), 'mac changed' );
	}

	public function test_token_shapes(): void {
		$this->assertSame( '', ANPA_Socios_Colab::token_volver( 0, 'volver', 2000000000, self::NONCE, self::SEGREDO ) );
		$this->assertSame( '', ANPA_Socios_Colab::token_volver( 1, 'outra', 2000000000, self::NONCE, self::SEGREDO ) );
		$this->assertSame( '', ANPA_Socios_Colab::token_volver( 1, 'volver', 0, self::NONCE, self::SEGREDO ) );
		$this->assertSame( '', ANPA_Socios_Colab::token_volver( 1, 'volver', 2000000000, 'curto', self::SEGREDO ) );
		$this->assertSame( '', ANPA_Socios_Colab::token_volver( 1, 'volver', 2000000000, strtoupper( self::NONCE ), self::SEGREDO ) );
		foreach ( array( null, 12, array(), '', 'x', '1.volver.2.' . self::NONCE, '01.volver.2000000000.' . self::NONCE . '.' . str_repeat( 'a', 64 ), str_repeat( '1', 300 ), '1.volver.2000000000.' . self::NONCE . '.' . str_repeat( 'A', 64 ), ' 1.volver.2000000000.' . self::NONCE . '.' . str_repeat( 'a', 64 ) ) as $mal ) {
			$this->assertNull( ANPA_Socios_Colab::ler_token_volver( $mal ) );
			$this->assertNull( ANPA_Socios_Colab::token_volver_valido( $mal, 'volver', self::SEGREDO, 1 ) );
		}
		$this->assertSame( array( 'volver', 'sen_correo' ), ANPA_Socios_Colab::ACCIONS_VOLVER );
	}

	// ── Pure rules: who gets which email ──────────────────────────────

	public function test_destination_of_each_shop(): void {
		$h = '2026-09-20';
		$this->assertSame( 'activo', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'activo', 'baixa_tipo' => '', 'correo_curso' => 1, 'colabora_ata' => '' ), $h ) );
		$this->assertSame( 'activo', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'activo', 'colabora_ata' => '2026-09-20' ), $h ), 'its last day is still in force' );
		$this->assertSame( '', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'activo', 'colabora_ata' => '2026-09-19' ), $h ), 'past its last day' );
		$this->assertSame( 'sen_correo', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'activo', 'correo_curso' => '0' ), $h ) );
		$this->assertSame( 'volver', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'inactivo', 'baixa_tipo' => 'propia', 'correo_curso' => 1 ), $h ) );
		$this->assertSame( 'volver', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'inactivo', 'baixa_tipo' => 'remate', 'correo_curso' => 1 ), $h ) );
		$this->assertSame( 'sen_correo', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'inactivo', 'baixa_tipo' => 'remate', 'correo_curso' => 0 ), $h ) );
		$this->assertSame( 'xunta', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'inactivo', 'baixa_tipo' => 'xunta', 'correo_curso' => 1 ), $h ), 'never invited' );
		$this->assertSame( 'xunta', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'inactivo', 'baixa_tipo' => 'xunta', 'correo_curso' => 0 ), $h ) );
		$this->assertSame( '', ANPA_Socios_Colab::destino_curso( array( 'estado' => 'inactivo', 'baixa_tipo' => '', 'correo_curso' => 1 ), $h ), 'legacy inactive shop' );
	}

	public function test_retention_cut(): void {
		$this->assertSame( 24, ANPA_Socios_Colab::MESES_TRAS_BAIXA );
		$agora = ( new DateTimeImmutable( '2028-11-30 12:00:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$corte = ( new DateTimeImmutable( '2026-11-30 12:00:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$this->assertSame( $corte, ANPA_Socios_Colab::corte_retencion( $agora ) );
		$this->assertTrue( ANPA_Socios_Colab::retencion_vencida( $corte - 1, $agora ) );
		$this->assertFalse( ANPA_Socios_Colab::retencion_vencida( $corte, $agora ) );
		$this->assertFalse( ANPA_Socios_Colab::retencion_vencida( $corte + 86400, $agora ) );
		$this->assertFalse( ANPA_Socios_Colab::retencion_vencida( 0, $agora ), 'a legacy removal without a time is never purged' );
	}

	public function test_day_and_month_in_words(): void {
		$this->assertSame( '1 de outubro', ANPA_Socios_Colab::dia_mes( '2026-10-01' ) );
		$this->assertSame( '15 de setembro', ANPA_Socios_Colab::dia_mes( '2026-09-15' ) );
		$this->assertSame( '31 de decembro', ANPA_Socios_Colab::dia_mes( '2026-12-31' ) );
		$this->assertSame( '', ANPA_Socios_Colab::dia_mes( '' ) );
		$this->assertSame( '', ANPA_Socios_Colab::dia_mes( '2026-02-30' ) );
	}

	// ── Schema, wiring and wipe ───────────────────────────────────────

	public function test_schema_columns_and_hourly_wiring(): void {
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const DB_VERSION     = '1.8.0';", $db, 'still the unreleased schema version' );
		$cm = $this->tramo( $db, "dbDelta( 'CREATE TABLE ' . self::comercios()", '{$cc};' );
		foreach ( array(
			'correo_curso tinyint(1) unsigned not null default 1,',
			"curso_avisado varchar(9) not null default '',",
			"volver_nonce char(32) not null default '',",
			'depurado tinyint(1) unsigned not null default 0,',
		) as $c ) {
			$this->assertStringContainsString( $c, $cm );
		}
		$ins = $this->tramo( $db, 'public static function instalar', "\n\t}\n" );
		$this->assertStringContainsString( "LIKE 'depurado'", $ins );
		$this->assertStringContainsString( 'if ( null === $col_depurado ) {', $ins );
		$this->assertLessThan( strpos( $ins, 'update_option( self::VERSION_OPTION' ), strpos( $ins, 'null === $col_depurado' ) );

		$lim = $this->tramo( $db, 'public static function limpar_caducados', "\n\t}\n" );
		$v   = strpos( $lim, 'if ( self::DB_VERSION !== (string) get_option( self::VERSION_OPTION' );
		$r   = strpos( $lim, 'ANPA_Socios_Colab_Service::rematar_colaboracions();' );
		$p   = strpos( $lim, 'ANPA_Socios_Colab_Service::purgar_baixas();' );
		$c   = strpos( $lim, 'ANPA_Socios_Colab_Curso::executar_se_toca();' );
		$this->assertNotFalse( $p );
		$this->assertNotFalse( $c );
		$this->assertLessThan( $r, $v );
		$this->assertLessThan( $p, $r, 'retention after the end dates' );
		$this->assertLessThan( $c, $r, 'the email after the end dates' );

		$plugin = $this->src( 'anpa-socios.php' );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-curso.php';", $plugin );
		$this->assertLessThan( strpos( $plugin, 'class-anpa-socios-colab-curso.php' ), strpos( $plugin, 'class-anpa-socios-colab-captacion.php' ) );

		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::OPTION_ACTIVADO,', $b );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::OPTION_AVISADO,', $b );
	}

	public function test_audit_labels(): void {
		// 1.112.0: the module's labels live in the module (anpa_socios_auditoria_etiquetas).
		$a = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		foreach ( array( 'comercio_volta_ligazon', 'correo_curso_alta', 'correo_curso_baixa', 'colab_curso_correo_activado', 'colab_curso_correo_desactivado', 'colab_curso_enviado', 'comercio_eliminado_retencion', 'comercio_depurado' ) as $k ) {
			$this->assertMatchesRegularExpression( "/'" . $k . "'\s+=> '[^']+',/", $a, $k );
		}
	}

	// ── The class ─────────────────────────────────────────────────────

	public function test_contract_of_the_class(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-curso.php' );
		$this->assertStringContainsString( 'final class ANPA_Socios_Colab_Curso {', $s );
		$this->assertStringContainsString( "const OPTION_ACTIVADO = 'anpa_colab_curso_correo';", $s );
		$this->assertStringContainsString( "const OPTION_AVISADO = 'anpa_colab_curso_avisado';", $s );
		$this->assertStringContainsString( 'const LOTE = 25;', $s );
		$this->assertStringContainsString( 'const DIAS_LIGAZON = 30;', $s );
		foreach ( array(
			'public static function activado(): bool',
			'public static function activar( bool $on, string $por ): void',
			'public static function curso_notificado(): string',
			'public static function avisado(): string',
			'public static function pendente(): bool',
			'public static function destinatarios(): array',
			'public static function correo( array $comercio, string $curso ): array',
			'public static function mostra( string $tipo ): array',
			'public static function enviar_proba( string $to, string $tipo ): bool',
			'public static function enviar( string $curso, string $por ): array',
			'public static function executar_se_toca(): int',
			'public static function volver( string $token, string $accion )',
		) as $sig ) {
			$this->assertStringContainsString( $sig, $s, $sig );
		}
		$this->assertStringContainsString( "wp_salt( 'auth' ) . '|anpa_colab_curso_volver'", $this->curso( 'segredo' ) );
		$this->assertStringContainsString( "'1' === (string) get_option( self::OPTION_ACTIVADO, '0' )", $this->curso( 'activado' ), 'off by default' );
	}

	public function test_switch_and_pending(): void {
		$a = $this->curso( 'activar' );
		$this->assertStringContainsString( "update_option( self::OPTION_ACTIVADO, \$on ? '1' : '0', false );", $a );
		$this->assertStringContainsString( '! self::a_medias( $curso )', $a, 'a sending half-way goes on' );
		$this->assertStringContainsString( 'update_option( self::OPTION_AVISADO, $curso, false );', $a, 'no retroactive sending' );
		$this->assertStringContainsString( 'write_audit_actor(', $a );

		$n = $this->curso( 'curso_notificado' );
		$this->assertStringContainsString( 'ANPA_Socios_Curso_Activo::get()', $n );
		// 1.112.0: the module's own record of the notified course (written on
		// anpa_socios_curso_notificado); the Extraescolares option is read once,
		// by name, for a course notified before the update.
		$this->assertStringContainsString( 'get_option( self::OPTION_NOTIFICADO, null )', $n );
		$this->assertStringContainsString( 'get_option( self::OPTION_PRAZO_INICIAL_ANTIGA, array() )', $n );
		$this->assertStringContainsString( 'isset( $all[ $curso ] )', $n );
		$this->assertStringContainsString( 'update_option( self::OPTION_NOTIFICADO, $gardado, false );', $n, 'read once' );
		$this->assertStringNotContainsString( 'ANPA_Socios_Admin_Trimestres_Handler', $n, 'no Extraescolares class' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::curso_notificado( (string) $gardado, $curso )', $n );
		$r = $this->curso( 'rexistrar_notificado' );
		$this->assertStringContainsString( 'update_option( self::OPTION_NOTIFICADO, $curso, false );', $r );
		$this->assertStringNotContainsString( 'procesar(', $r, 'only recorded: the hourly job sends' );
		$this->assertSame( '2026/2027', ANPA_Socios_Colab::curso_notificado( '2026/2027', '2026/2027' ) );
		$this->assertSame( '', ANPA_Socios_Colab::curso_notificado( '2025/2026', '2026/2027' ), 'an old notification does not count' );
		$this->assertSame( '', ANPA_Socios_Colab::curso_notificado( '', '2026/2027' ) );
		$this->assertSame( '', ANPA_Socios_Colab::curso_notificado( '', '' ) );

		$p = $this->curso( 'pendente' );
		$this->assertStringContainsString( 'self::activado()', $p );
		$this->assertStringContainsString( "'' !== \$curso && \$curso !== self::avisado()", $p );

		$h = $this->curso( 'executar_se_toca' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::activo()', $h, 'nothing while the module is off' );
		$this->assertStringContainsString( 'self::procesar( $curso, self::LOTE )', $h );
		$this->assertStringContainsString( 'if ( 0 === self::restantes( $curso ) ) {', $h );
		$this->assertStringContainsString( 'update_option( self::OPTION_AVISADO, $curso, false );', $h );

		$e = $this->curso( 'enviar' );
		$this->assertStringContainsString( "array( 'activos' => 0, 'invitados' => 0, 'erros' => 0 )", $e );
		$this->assertStringContainsString( 'update_option( self::OPTION_AVISADO, $curso, false );', $e );
		$this->assertStringContainsString( "'colab_curso_enviado'", $e );
	}

	public function test_batch_marks_before_sending(): void {
		$p = $this->curso( 'procesar' );
		$u = strpos( $p, 'SET curso_avisado = %s WHERE id = %d AND curso_avisado <> %s' );
		$m = strpos( $p, 'ANPA_Socios_Email::enviar_simple(' );
		$this->assertNotFalse( $u );
		$this->assertNotFalse( $m );
		$this->assertLessThan( $m, $u, 'marked BEFORE the email: a crash never mails twice' );
		$this->assertStringContainsString( 'if ( 1 !== (int) $n ) {', $p, 'two runs at once: only one mails' );
		$this->assertStringContainsString( "'' === ANPA_Socios_Colab_Page::url_acceso()", $p, 'no access page: no «come back» email (an error)' );
		$w = $this->curso( 'onde_destinatarios' );
		$this->assertStringContainsString( 'correo_curso = 1', $w );
		$this->assertStringContainsString( "baixa_tipo IN ( 'propia', 'remate' )", $w, 'never xunta nor legacy shops' );
		$this->assertStringNotContainsString( 'xunta', $w );

		$d = $this->curso( 'destinatarios' );
		foreach ( array( "'activos'", "'invitados'", "'excluidos_xunta'", "'sen_correo'" ) as $k ) {
			$this->assertStringContainsString( $k, $d );
		}
		$this->assertStringContainsString( 'ANPA_Socios_Colab::destino_curso(', $d );
	}

	public function test_emails(): void {
		$c = $this->curso( 'correo' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::destino_curso(', $c );
		$this->assertStringContainsString( "\$panel . '#volver=' . ANPA_Socios_Colab::token_volver(", $c, 'the token in the URL fragment' );
		$this->assertStringContainsString( "\$panel . '#sen-correo=' . ANPA_Socios_Colab::token_volver(", $c );
		$this->assertStringContainsString( 'self::novo_nonce(', $c );
		$this->assertStringContainsString( 'time() + self::DIAS_LIGAZON * DAY_IN_SECONDS', $c );
		$this->assertStringContainsString( 'bin2hex( random_bytes( 16 ) )', $this->curso( 'novo_nonce' ) );

		// 1.114.0 paso 3: the bodies are the templates colab_curso_activo / colab_curso_volver.
		$pl = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-plantillas.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Plantillas::curso_activo(', $c );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Plantillas::curso_volver(', $c );
		$a = $this->tramo( $pl, "\$d['colab_curso_activo'] = array(", "\$d['colab_curso_volver']" ) . $this->tramo( $pl, 'public static function curso_activo(', "\n\t}\n" );
		$this->assertStringContainsString( 'Se non queres seguir recibindo estes correos ou queres deixar de colaborar, podes facelo na área de colaboradores.', $a );
		$this->assertStringContainsString( 'Establecemento colaborador', $a );
		$this->assertStringContainsString( 'podes cambiar esta data no teu panel', $a );
		$this->assertStringNotContainsString( 'volver', $a, 'no activation link for a shop in the network' );

		$v = $this->tramo( $pl, "\$d['colab_curso_volver'] = array(", '// ── Families' ) . $this->tramo( $pl, 'public static function curso_volver(', "\n\t}\n" );
		$this->assertStringContainsString( 'Quero volver colaborar', $v );
		$this->assertStringContainsString( 'Non quero recibir máis este correo', $v );
		foreach ( array( $a, $v ) as $h ) {
			$this->assertStringNotContainsString( "'<li>' . \$v['titulo']", $h );
			$this->assertDoesNotMatchRegularExpression( '/\. \$c\[\'nome\'\]/', $h, 'everything interpolated is escaped' );
		}
		$this->assertStringContainsString( 'esc_html( (string) ( $v[\'titulo\'] ?? \'\' ) )', $a );
		$this->assertStringContainsString( "esc_url( \$url )", $this->tramo( $pl, 'public static function boton(', "\n\t}\n" ) );

		$m = $this->curso( 'mostra' );
		$this->assertStringContainsString( "'#'", $m, 'links that do not work' );
		$this->assertStringNotContainsString( 'wpdb', $m, 'never touches the DB' );
		$this->assertStringNotContainsString( 'novo_nonce', $m );
		$this->assertStringContainsString( "'[PROBA] ' . \$m['asunto']", $this->curso( 'enviar_proba' ) );
	}

	public function test_come_back_link(): void {
		$v = $this->curso( 'volver' );
		$this->assertStringContainsString( "new WP_Error( 'anpa_colab_ligazon', __( 'Esta ligazón xa non vale. Se precisas axuda, escribe á ANPA.', 'anpa-socios' ), array( 'status' => 400 ) )", $v );
		$this->assertSame( 1, substr_count( $v, 'new WP_Error(' ), 'one generic error for every failure' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::token_volver_valido( $token, $accion, self::segredo(), time() )', $v );
		$this->assertStringContainsString( "hash_equals( (string) \$c['volver_nonce'], \$t['nonce'] )", $v, 'constant time' );
		$this->assertStringContainsString( "SET volver_nonce = '' WHERE id = %d AND volver_nonce = %s", $v, 'single use' );
		$this->assertStringContainsString( "in_array( (string) \$c['baixa_tipo'], array( 'propia', 'remate' ), true )", $v, 'never a shop removed by the junta' );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Service::reactivar_comercio( \$t['id'], 'ligazon' )", $v );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::acordo_vixente()', $v );
		foreach ( array( "'acordo_version' => \$acordo['version'],", "'acordo_hash'    => \$acordo['hash'],", "'acordo_ts'      => time(),", "'acordo_persoa'" ) as $k ) {
			$this->assertStringContainsString( $k, $v );
		}
		$this->assertStringContainsString( "'correo_curso' => 0", $v );
		$this->assertStringContainsString( "'correo_curso_baixa'", $v );
		$this->assertStringContainsString( "'comercio_volta_ligazon'", $v );
		$this->assertStringContainsString( 'self::avisar_xunta_volta(', $v, 'the junta is told' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS,', $this->curso( 'avisar_xunta_volta' ) );
		$i = strpos( $v, "if ( 'volver' === \$accion && ! \$podes ) {" );
		$this->assertNotFalse( $i );
		$this->assertLessThan( strpos( $v, "SET volver_nonce = ''" ), $i, 'the state is checked before the link is spent' );
	}

	// ── Service ───────────────────────────────────────────────────────

	public function test_reactivation_clears_the_link_and_the_purge_flag(): void {
		$sb = $this->svc( 'sen_baixa' );
		$this->assertStringContainsString( "\$datos['volver_nonce'] = '';", $sb );
		$this->assertStringContainsString( "\$datos['depurado']     = 0;", $sb );
		$r = $this->svc( 'reactivar_comercio' );
		$this->assertStringContainsString( "\$ligazon = 'ligazon' === \$por;", $r );
		$this->assertStringContainsString( "write_audit_actor( strtolower( (string) \$c['email'] ), 'comercio',", $r, 'the link is the shop itself' );
	}

	public function test_retention(): void {
		$p = $this->svc( 'purgar_baixas' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::corte_retencion( time() )', $p );
		$this->assertStringContainsString( "WHERE estado = 'inactivo' AND baixa_ts > 0 AND baixa_ts < %d AND depurado = 0", $p, 'never a legacy row without a removal time' );
		$this->assertStringContainsString( 'LIMIT 20', $p );
		$this->assertStringContainsString( "'xunta' === (string) \$c['baixa_tipo'] ? self::depurar_comercio( \$c ) : self::eliminar_por_retencion( \$c )", $p );

		$e = $this->svc( 'eliminar_por_retencion' );
		$this->assertStringContainsString( "WHERE id = %d AND estado = 'inactivo' AND depurado = 0 AND baixa_ts = %d", $e, 'a shop reactivated meanwhile is never deleted' );
		$this->assertStringContainsString( 'self::borrar_ofertas_comercio(', $e );
		$this->assertStringContainsString( 'self::borrar_imaxes_comercio( $c );', $e );
		$this->assertStringContainsString( 'self::pechar_sesions(', $e, 'sessions and login codes' );
		$this->assertStringContainsString( 'DELETE FROM {$s} WHERE id IN', $e, 'its applications' );
		// 1.117.0: and one still «Colaborador» goes back to «Contactado».
		$this->assertStringContainsString( "UPDATE {\$ct} SET comercio_id = 0, estado = IF( estado = 'colaborador', 'contactado', estado ) WHERE comercio_id = %d", $e, 'contacts keep the row, lose the link' );
		$this->assertStringNotContainsString( 'usos()', $e, 'the uses log keeps its rows' );
		$this->assertStringNotContainsString( 'consultas()', $e, 'the checks log keeps its rows' );
		$this->assertStringContainsString( "'comercio_eliminado_retencion'", $e );
		$this->assertStringContainsString( "write_audit_actor( 'sistema', 'sistema',", $e );

		$d = $this->svc( 'depurar_comercio' );
		foreach ( array( "responsable = ''", "telefono = ''", "url_web = ''", "instagram = ''", 'publicar_telefono = 0', 'publicar_enderezo = 0', 'publicar_email = 0', "enderezo = ''", "descricion = ''", 'logo_id = 0', 'proposta = NULL', 'proposta_ts = 0', "proposta_motivo = ''", "acordo_persoa = ''", "volver_nonce = ''", 'depurado = 1' ) as $k ) {
			$this->assertStringContainsString( $k, $d, $k );
		}
		foreach ( array( 'nome =', 'email =', 'categoria =', 'acordo_version =', 'acordo_hash =', 'baixa_tipo =' ) as $k ) {
			// 1.121.0: «publicar_email = 0» is a switch, not the email.
			$this->assertDoesNotMatchRegularExpression( '/(?<![a-z_])' . preg_quote( $k, '/' ) . '/', $d, 'kept: ' . $k );
		}
		$this->assertStringContainsString( 'self::borrar_ofertas_comercio(', $d );
		$this->assertStringContainsString( "'comercio_depurado'", $d );

		$this->assertStringContainsString( 'self::borrar_imaxe_non_aprobada(', $this->svc( 'borrar_ofertas_comercio' ), 'only the module\'s own images' );
		$this->assertStringContainsString( 'self::borrar_imaxe_non_aprobada(', $this->svc( 'borrar_imaxes_comercio' ) );
	}

	// ── REST ──────────────────────────────────────────────────────────

	public function test_rest_routes(): void {
		$r   = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$reg = $this->tramo( $r, 'public static function register_routes', "\n\t}\n" );
		$this->assertStringContainsString( "register_rest_route( self::NS, '/colab/me/correo-curso', array(\n\t\t\t'methods'             => WP_REST_Server::CREATABLE,\n\t\t\t'callback'            => array( __CLASS__, 'handle_correo_curso' ),\n\t\t\t'permission_callback' => \$tenda,", $reg );
		$this->assertStringContainsString( "register_rest_route( self::NS, '/colab/volver', array(\n\t\t\t'methods'             => WP_REST_Server::CREATABLE,\n\t\t\t'callback'            => array( __CLASS__, 'handle_volver' ),\n\t\t\t'permission_callback' => \$publico,", $reg );
		$this->assertStringContainsString( 'const VOLVER_IP = 20;', $r );

		$c = $this->rest( 'handle_correo_curso' );
		$this->assertStringContainsString( "self::corpo( \$request, 'recibir' )", $c );
		$this->assertStringContainsString( 'is_bool( $recibir )', $c );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::recibir( $id, $recibir,', $c );
		$this->assertStringContainsString( 'new WP_REST_Response( self::panel( $id ), 200 )', $c );

		$v = $this->rest( 'handle_volver' );
		$this->assertStringContainsString( "self::limite_ip( 'anpa_colab_volver_ip_', self::VOLVER_IP, 10 * MINUTE_IN_SECONDS )", $v );
		$this->assertStringContainsString( 'return self::erro_limite();', $v );
		$this->assertStringContainsString( "self::corpo( \$request, 'token' )", $v, 'from the body, never the query string' );
		$this->assertStringContainsString( "'anpa_colab_ligazon'", $v );
		$this->assertStringContainsString( "array( 'ok' => true, 'accion' => \$accion )", $v );

		$this->assertStringContainsString( "'correo_curso'       => 0 !== (int) ( \$c['correo_curso'] ?? 1 ),", $this->rest( 'panel' ) );
	}
	/**
	 * Review hardening: the campaign and the links act on the shop as it is
	 * at that moment, and the statements themselves enforce who may come back.
	 */
	public function test_campaign_and_links_enforce_the_state_in_the_statement(): void {
		$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-curso.php' );
		$this->assertStringContainsString( "\$c = ANPA_Socios_Colab_Service::comercio( (int) \$c['id'] );", $src, 'the row is read again after it is marked' );
		$this->assertStringContainsString( "SET volver_nonce = %s WHERE id = %d AND estado = 'inactivo' AND baixa_tipo IN ('propia','remate')", $src, 'a nonce only on a shop that may come back' );
		$this->assertStringContainsString( "\$onde = 'volver' === \$accion ? \" AND estado = 'inactivo' AND baixa_tipo IN ('propia','remate')\" : '';", $src, 'the single-use statement checks the state' );
		$this->assertStringContainsString( "if ( '' === \$nonce ) {", $src, 'no invitation without a stored nonce' );
	}
}
