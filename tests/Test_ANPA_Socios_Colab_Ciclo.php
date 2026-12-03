<?php
/**
 * 1.109.0: collaborators network — the life cycle of a collaboration: the
 * optional end date, removals by the junta (with a reason), by the shop
 * itself and by the end date, reactivation, and the standard rejection
 * message of an application.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Ciclo extends TestCase {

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

	private function svc( string $nome ): string {
		return $this->tramo( $this->src( 'includes/class-anpa-socios-colab-service.php' ), 'function ' . $nome . '(', "\n\t}\n" );
	}

	private function rest( string $nome ): string {
		return $this->tramo( $this->src( 'includes/class-anpa-socios-colab-rest.php' ), 'function ' . $nome . '(', "\n\t}\n" );
	}

	private function cap( string $nome ): string {
		return $this->tramo( $this->src( 'includes/class-anpa-socios-colab-captacion.php' ), 'function ' . $nome . '(', "\n\t}\n" );
	}

	private function solicitude(): array {
		return array(
			'nome'        => 'Panadería Pérez',
			'responsable' => 'Ana Pérez',
			'email'       => 'ana@example.com',
			'vantaxe'     => '10 % en todo',
		);
	}

	// ── Pure rules ────────────────────────────────────────────────────

	public function test_removal_types_and_limits(): void {
		$this->assertSame( array( 'xunta', 'propia', 'remate' ), ANPA_Socios_Colab::TIPOS_BAIXA );
		foreach ( ANPA_Socios_Colab::TIPOS_BAIXA as $t ) {
			$this->assertLessThanOrEqual( 8, strlen( $t ), 'baixa_tipo varchar(8)' );
		}
		$this->assertSame( 600, ANPA_Socios_Colab::REXEITAMENTO_MAX );
		$this->assertSame( 500, ANPA_Socios_Colab::BAIXA_TEXTO_MAX );
	}

	public function test_removal_reasons(): void {
		$m = ANPA_Socios_Colab::motivos_baixa();
		$this->assertSame( array( 'non_aplica', 'incumpre', 'queixas', 'datos', 'pechou', 'peticion', 'outro' ), array_keys( $m ) );
		$this->assertSame( 'Deixou de aplicar as vantaxes publicadas', $m['non_aplica'] );
		$this->assertSame( 'Incumpriu o acordo de colaboración', $m['incumpre'] );
		$this->assertSame( 'Queixas reiteradas das familias', $m['queixas'] );
		$this->assertSame( 'Os datos ou as vantaxes non se corresponden coa realidade', $m['datos'] );
		$this->assertSame( 'O establecemento pechou ou cambiou de actividade', $m['pechou'] );
		$this->assertSame( 'A petición do establecemento', $m['peticion'] );
		$this->assertSame( 'Outro motivo', $m['outro'] );
		foreach ( array_keys( $m ) as $k ) {
			$this->assertLessThanOrEqual( 12, strlen( $k ), 'baixa_motivo varchar(12)' );
		}
		$this->assertSame( 'propia', ANPA_Socios_Colab::tipo_de_motivo( 'peticion' ) );
		foreach ( array( 'non_aplica', 'incumpre', 'queixas', 'datos', 'pechou', 'outro', '', 'x' ) as $k ) {
			$this->assertSame( 'xunta', ANPA_Socios_Colab::tipo_de_motivo( $k ), $k );
		}
	}

	public function test_removal_is_cleaned(): void {
		$r = ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'queixas' ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( array( 'motivo' => 'queixas', 'texto' => '' ), $r['datos'] );

		$r = ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => ' Queixas ', 'texto' => " Moitas\n<b>queixas</b> " ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 'Moitas queixas', $r['datos']['texto'], 'plain text' );

		$this->assertSame( array( 'motivo' ), array_keys( ANPA_Socios_Colab::limpar_baixa( array() )['erros'] ) );
		$this->assertSame( array( 'motivo' ), array_keys( ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'inventado' ) )['erros'] ) );
		$this->assertSame( '', ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'inventado' ) )['datos']['motivo'] );
		$this->assertSame( array( 'motivo' ), array_keys( ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => array( 'queixas' ) ) )['erros'] ) );

		$this->assertSame( array( 'texto' ), array_keys( ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'outro' ) )['erros'] ), '«other» needs a text' );
		$this->assertSame( array( 'texto' ), array_keys( ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'outro', 'texto' => '  ' ) )['erros'] ) );
		$r = ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'outro', 'texto' => str_repeat( 'á', 900 ) ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 500, mb_strlen( $r['datos']['texto'] ) );
	}

	public function test_end_date_is_cleaned(): void {
		$hoxe = '2026-11-30';
		$this->assertSame( array( 'valor' => '', 'erro' => '' ), ANPA_Socios_Colab::limpar_data_remate( '', $hoxe ), 'no end date' );
		$this->assertSame( array( 'valor' => '', 'erro' => '' ), ANPA_Socios_Colab::limpar_data_remate( null, $hoxe ) );
		$this->assertSame( array( 'valor' => '', 'erro' => '' ), ANPA_Socios_Colab::limpar_data_remate( '  ', $hoxe ) );
		$this->assertSame( array( 'valor' => '2026-11-30', 'erro' => '' ), ANPA_Socios_Colab::limpar_data_remate( '2026-11-30', $hoxe ), 'today is the last day included' );
		$this->assertSame( array( 'valor' => '2027-06-30', 'erro' => '' ), ANPA_Socios_Colab::limpar_data_remate( ' 2027-06-30 ', $hoxe ) );
		$this->assertSame( '2036-11-30', ANPA_Socios_Colab::limpar_data_remate( '2036-11-30', $hoxe )['valor'], 'ten years at most' );
		foreach ( array( '2026-11-29', '2036-12-01', '2027-02-30', '30/06/2027', '2027-6-30', 'mañá', array( '2027-06-30' ) ) as $mal ) {
			$r = ANPA_Socios_Colab::limpar_data_remate( $mal, $hoxe );
			$this->assertSame( '', $r['valor'], is_string( $mal ) ? $mal : 'array' );
			$this->assertNotSame( '', $r['erro'], is_string( $mal ) ? $mal : 'array' );
		}
		$this->assertStringContainsString( 'anterior a hoxe', ANPA_Socios_Colab::limpar_data_remate( '2026-01-01', $hoxe )['erro'] );
		$this->assertStringContainsString( '10 anos', ANPA_Socios_Colab::limpar_data_remate( '2040-01-01', $hoxe )['erro'] );
		$this->assertSame( '2028-02-29', ANPA_Socios_Colab::limpar_data_remate( '2028-02-29', $hoxe )['valor'], 'a real leap day' );
	}

	public function test_collaboration_ended_and_text(): void {
		$this->assertFalse( ANPA_Socios_Colab::colaboracion_rematada( '', '2026-11-30' ), 'no end date never ends' );
		$this->assertFalse( ANPA_Socios_Colab::colaboracion_rematada( '0000-00-00', '2026-11-30' ) );
		$this->assertFalse( ANPA_Socios_Colab::colaboracion_rematada( '2026-11-30', '2026-11-30' ), 'the last day is included' );
		$this->assertFalse( ANPA_Socios_Colab::colaboracion_rematada( '2027-06-30', '2026-11-30' ) );
		$this->assertTrue( ANPA_Socios_Colab::colaboracion_rematada( '2026-11-29', '2026-11-30' ) );

		$this->assertSame( 'Sen data de fin', ANPA_Socios_Colab::texto_colaboracion( '' ) );
		$this->assertSame( 'Sen data de fin', ANPA_Socios_Colab::texto_colaboracion( 'non' ) );
		$this->assertSame( 'Ata o 30/06/2027', ANPA_Socios_Colab::texto_colaboracion( '2027-06-30' ) );
		$this->assertSame( 'Ata o 01/09/2026', ANPA_Socios_Colab::texto_colaboracion( '2026-09-01' ) );
	}

	public function test_default_rejection_message(): void {
		$m = ANPA_Socios_Colab::mensaxe_rexeitamento_defecto();
		$this->assertLessThan( 400, mb_strlen( $m ) );
		$this->assertLessThanOrEqual( ANPA_Socios_Colab::REXEITAMENTO_MAX, mb_strlen( $m ) );
		foreach ( array( 'Grazas', 'xunta directiva', 'Rede de Colaboradores', 'podedes responder a este correo' ) as $c ) {
			$this->assertStringContainsString( $c, $m );
		}
		$this->assertStringNotContainsString( '@', $m, 'no hard-coded address' );
		$this->assertSame( $m, ANPA_Socios_Colab::parrafo( $m, ANPA_Socios_Colab::REXEITAMENTO_MAX ), 'survives the cleaning unchanged' );
	}

	public function test_application_end_date(): void {
		$r = ANPA_Socios_Colab::limpar_solicitude( $this->solicitude(), '2026-11-30' );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( '', $r['datos']['colabora_ata'], 'optional' );

		$r = ANPA_Socios_Colab::limpar_solicitude( array_merge( $this->solicitude(), array( 'colabora_ata' => '2027-06-30' ) ), '2026-11-30' );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( '2027-06-30', $r['datos']['colabora_ata'] );

		$r = ANPA_Socios_Colab::limpar_solicitude( array_merge( $this->solicitude(), array( 'colabora_ata' => '2026-01-01' ) ), '2026-11-30' );
		$this->assertSame( array( 'colabora_ata' ), array_keys( $r['erros'] ) );
		$this->assertSame( '', $r['datos']['colabora_ata'] );

		$r = ANPA_Socios_Colab::limpar_solicitude( array_merge( $this->solicitude(), array( 'colabora_ata' => '2099-01-01' ) ) );
		$this->assertSame( array( 'colabora_ata' ), array_keys( $r['erros'] ), 'without a date, checked against UTC today' );
	}

	// ── Schema ────────────────────────────────────────────────────────

	public function test_schema(): void {
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const DB_VERSION     = '1.9.0';", $db, 'never released: the same version' );
		$cut = static function ( string $from ) use ( $db ): string {
			$i = (int) strpos( $db, $from );
			return substr( $db, $i, (int) strpos( $db, ') {$cc};', $i ) - $i );
		};
		$cm = $cut( "dbDelta( 'CREATE TABLE ' . self::comercios()" );
		foreach ( array( "colabora_ata char(10) not null default '',", "baixa_tipo varchar(8) not null default '',", "baixa_motivo varchar(12) not null default '',", "baixa_texto varchar(500) not null default '',", 'baixa_ts int(10) unsigned not null default 0,', "baixa_por varchar(190) not null default '',", 'key colabora_ata (colabora_ata),' ) as $c ) {
			$this->assertStringContainsString( $c, $cm );
		}
		$so = $cut( "dbDelta( 'CREATE TABLE ' . self::solicitudes()" );
		$this->assertStringContainsString( "colabora_ata char(10) not null default '',", $so );
		$this->assertStringContainsString( "motivo varchar(600) not null default '',", $so, 'room for the whole rejection message' );

		$ins = $this->tramo( $db, 'public static function instalar', "\n\t}\n" );
		$this->assertStringContainsString( "LIKE 'baixa_tipo'", $ins, 'the version waits for the new columns' );
		$this->assertStringContainsString( 'if ( null === $col_baixa || null === $col_sol_ata ) {', $ins );
		$this->assertLessThan( strpos( $ins, 'update_option( self::VERSION_OPTION' ), strpos( $ins, 'null === $col_baixa' ) );

		$lim = $this->tramo( $db, 'public static function limpar_caducados', "\n\t}\n" );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::rematar_colaboracions();', $lim, 'from the hourly clean-up' );
		$this->assertLessThan( strpos( $lim, 'rematar_colaboracions' ), strpos( $lim, 'if ( self::DB_VERSION !== (string) get_option( self::VERSION_OPTION' ), 'never before the columns exist' );
	}

	// ── Service ───────────────────────────────────────────────────────

	public function test_in_force_everywhere(): void {
		$v = $this->svc( 'en_vigor' );
		$this->assertStringContainsString( "'activo' === (string) ( \$c['estado'] ?? '' )", $v );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::colaboracion_rematada(', $v );
		$this->assertStringContainsString( 'self::hoxe()', $v );
		$this->assertStringContainsString( "wp_date( 'Y-m-d' )", $this->svc( 'hoxe' ), 'site time zone' );

		$ca = $this->svc( 'comercio_activo' );
		$this->assertStringContainsString( 'estado, colabora_ata FROM', $ca );
		$this->assertStringContainsString( 'self::en_vigor( $row )', $ca, 'sign-in and every shop session' );
		$cl = $this->svc( 'comercio_por_clave' );
		$this->assertStringContainsString( 'colabora_ata, qr_digest', $cl );
		$this->assertStringContainsString( '! self::en_vigor( $row )', $cl, 'till key' );
		$pu = $this->svc( 'publicas' );
		$this->assertStringContainsString( 'c.colabora_ata FROM', $pu );
		$this->assertStringContainsString( "self::en_vigor( array( 'estado' => \$r['comercio_estado'], 'colabora_ata' => \$r['colabora_ata'] ) )", $pu, 'public list and family offers' );
		$this->assertStringContainsString( "unset( \$r['comercio_estado'], \$r['colabora_ata'], \$r['c_telefono'], \$r['c_enderezo'], \$r['c_lugar'], \$r['c_concello'], \$r['c_email'], \$r['publicar_telefono'], \$r['publicar_enderezo'], \$r['publicar_email'], \$r['instagram'] );", $pu, 'nothing new leaves the list (1.121.0: nor the raw contact columns)' );
		$this->assertStringContainsString( 'self::publicas()', $this->svc( 'ofertas_familia' ) );
	}

	public function test_end_date_is_set(): void {
		$fn = $this->svc( 'fixar_remate' );
		$this->assertStringContainsString( "public static function fixar_remate( int \$id, string \$ata, string \$por, string \$quen = 'admin' )", $this->src( 'includes/class-anpa-socios-colab-service.php' ) );
		$this->assertStringContainsString( 'if ( null === $c ) {', $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_data_remate( $ata, self::hoxe() )', $fn );
		$this->assertStringContainsString( "new WP_Error( 'anpa_colab_datos_invalidos', \$r['erro'], array( 'status' => 400, 'fields' => array( 'ata' => \$r['erro'] ) ) )", $fn );
		$this->assertStringContainsString( "'remate_fixado' );", $fn );
		$this->assertStringContainsString( 'self::limpar_cache();', $fn );
		$this->assertStringContainsString( 'self::avisar_xunta_remate(', $fn, 'the junta is told when the shop changes it' );
		$this->assertStringContainsString( "\$propio = 'comercio' === \$quen;", $fn );
		// By the channels of the notice (email and/or Telegram), never straight to the inbox.
		$this->assertStringContainsString( 'self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS,', $this->svc( 'avisar_xunta_remate' ) );
		$this->assertStringNotContainsString( 'master_email()', $this->svc( 'avisar_xunta_remate' ) );
	}

	public function test_removal(): void {
		$fn = $this->svc( 'dar_baixa_comercio' );
		$this->assertStringContainsString( 'in_array( $tipo, ANPA_Socios_Colab::TIPOS_BAIXA, true )', $fn );
		$this->assertStringContainsString( "if ( null === \$c || 'activo' !== (string) \$c['estado'] ) {", $fn, 'only an active shop' );
		foreach ( array( "'estado'         => 'inactivo',", "'baixa_tipo'     => \$tipo,", "'baixa_motivo'   => \$motivo,", "'baixa_texto'    => \$texto,", "'baixa_ts'       => time(),", "'baixa_por'      =>" ) as $c ) {
			$this->assertStringContainsString( $c, $fn );
		}
		$this->assertStringContainsString( "array( 'id' => \$id, 'estado' => 'activo' )", $fn, 'one conditional update: two clicks remove once' );
		$this->assertStringContainsString( 'if ( 1 !== (int) $n ) {', $fn );
		$this->assertLessThan( strpos( $fn, 'self::pechar_sesions(' ), strpos( $fn, 'if ( 1 !== (int) $n ) {' ) );
		$this->assertStringContainsString( "self::pechar_sesions( (string) \$c['email'] );", $fn );
		$this->assertStringContainsString( 'self::limpar_cache();', $fn );
		$this->assertStringContainsString( "'comercio_baixa_' . \$tipo", $fn );
		$this->assertStringContainsString( 'self::avisar_comercio_baixa( $c, $tipo, $motivo, $texto );', $fn, 'the shop is ALWAYS told' );
		$this->assertStringContainsString( "if ( 'propia' === \$tipo && \$propio ) {", $fn );
		$this->assertStringContainsString( 'self::avisar_xunta_baixa(', $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::texto( $texto, ANPA_Socios_Colab::BAIXA_TEXTO_MAX )', $fn );

		$m = $this->svc( 'avisar_comercio_baixa' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::motivos_baixa()[ $motivo ]', $m, 'the reason label' );
		// 1.114.0 paso 3: templates colab_baixa_* (sent with the signature and the plain-text part).
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Plantillas::enviar( (string) $c[\'email\'], ANPA_Socios_Colab_Plantillas::baixa(', $m );
		$pl = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-plantillas.php' );
		$b  = substr( $pl, (int) strpos( $pl, 'public static function baixa(' ) );
		$b  = substr( $b, 0, (int) strpos( $b, "\n\t}\n" ) );
		$this->assertStringContainsString( "if ( 'xunta' === \$tipo ) {", $b );
		$this->assertStringContainsString( "'texto_xunta' => \$texto", $b, 'and the written text' );
		$this->assertStringContainsString( "if ( 'propia' === \$tipo ) {", $b );
		$this->assertStringContainsString( 'xa non están dispoñibles', $pl );
		$this->assertStringContainsString( 'Se queres volver á Rede de Colaboradores, escribe á ANPA a %s.', $pl, 'how to come back' );
		$this->assertStringNotContainsString( 'clave', $m . $b, 'no secret in the email' );
	}

	public function test_reactivation_and_legacy_state(): void {
		$fn = $this->svc( 'reactivar_comercio' );
		$this->assertStringContainsString( "'inactivo' !== (string) \$c['estado']", $fn );
		$this->assertStringContainsString( 'self::sen_baixa( $c )', $fn );
		$this->assertStringContainsString( "array( 'id' => \$id, 'estado' => 'inactivo' )", $fn );
		$this->assertStringContainsString( "'comercio_reactivado' );", $fn );
		$this->assertStringContainsString( 'self::limpar_cache();', $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Plantillas::enviar( (string) $c[\'email\'], ANPA_Socios_Colab_Plantillas::reactivado( $ligazon ) );', $fn, '1.114.0 paso 3: template' );
		$sb = $this->svc( 'sen_baixa' );
		$this->assertStringContainsString( "array( 'baixa_tipo' => '', 'baixa_motivo' => '', 'baixa_texto' => '', 'baixa_ts' => 0, 'baixa_por' => '' )", $sb );
		$this->assertStringContainsString( "\$datos['colabora_ata'] = '';", $sb, 'a past end date is dropped' );

		$ec = $this->svc( 'estado_comercio' );
		$this->assertStringContainsString( 'public static function estado_comercio( int $id, string $estado ): bool {', $this->src( 'includes/class-anpa-socios-colab-service.php' ), 'signature kept' );
		$this->assertStringContainsString( 'self::sen_baixa( $c )', $ec );
		$this->assertStringContainsString( "'baixa_tipo' => 'xunta', 'baixa_motivo' => ''", $ec );
		$this->assertStringNotContainsString( 'enviar_simple', $ec, 'the legacy path sends no email' );
	}

	public function test_hourly_end_of_collaborations(): void {
		$fn = $this->svc( 'rematar_colaboracions' );
		$this->assertStringContainsString( "WHERE estado = 'activo' AND colabora_ata <> '' AND colabora_ata < %s", $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::colaboracion_rematada(', $fn );
		$this->assertStringContainsString( "self::dar_baixa_comercio( (int) \$r['id'], 'remate', '', '', 'auto' )", $fn );
		$this->assertStringContainsString( "write_audit_actor( 'sistema', 'sistema',", $this->svc( 'dar_baixa_comercio' ), 'the automatic removal is audited as the system' );
	}

	public function test_collaboration_payload(): void {
		$fn = $this->svc( 'colaboracion' );
		foreach ( array( "'activa'", "'ata'", "'texto'              => ANPA_Socios_Colab::texto_colaboracion( \$ata ),", "'baixa_tipo'", "'baixa_motivo'", "'baixa_motivo_texto'", "'baixa_texto'", "'baixa_ts'", "'pode_volver'        => ! \$activa && in_array( \$tipo, array( 'propia', 'remate' ), true )," ) as $c ) {
			$this->assertStringContainsString( $c, $fn );
		}
		$this->assertStringContainsString( "'SELECT * FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE id = %d'", $this->svc( 'comercio' ), 'rows carry the new columns' );
		$this->assertStringContainsString( "'SELECT * FROM ' . ANPA_Socios_Colab_DB::comercios() . ' ORDER BY nome ASC'", $this->svc( 'comercios' ) );
	}

	// ── Applications ──────────────────────────────────────────────────

	public function test_rejection_message_and_application_end_date(): void {
		$c = $this->src( 'includes/class-anpa-socios-colab-captacion.php' );
		$this->assertStringContainsString( "const OPTION_REXEITAMENTO = 'anpa_colab_msg_rexeitamento';", $c );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::mensaxe_rexeitamento_defecto()', $this->cap( 'mensaxe_rexeitamento' ) );
		$g = $this->cap( 'gardar_mensaxe_rexeitamento' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::parrafo( $texto, ANPA_Socios_Colab::REXEITAMENTO_MAX )', $g );
		$this->assertStringContainsString( 'delete_option( self::OPTION_REXEITAMENTO );', $g, "'' goes back to the default" );
		$this->assertStringContainsString( 'write_audit_actor(', $g );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::parrafo( $motivo, ANPA_Socios_Colab::REXEITAMENTO_MAX )', $this->cap( 'rexeitar_solicitude' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::OPTION_REXEITAMENTO,', $this->src( 'includes/class-anpa-socios-backup.php' ) );

		$this->assertStringContainsString( 'colabora_ata', $this->tramo( $c, 'const COLUMNAS', ';' ) );
		$this->assertStringContainsString( "'colabora_ata'     => \$d['colabora_ata'],", $this->cap( 'crear_solicitude' ) );
		$ed = $this->cap( 'editar_solicitude' );
		$this->assertStringContainsString( 'colabora_ata = %s', $ed );
		$this->assertStringContainsString( "array_key_exists( 'colabora_ata', \$datos )", $ed, 'an edit without the field keeps it' );
		$ap = $this->cap( 'aprobar_solicitude' );
		$this->assertStringContainsString( "ANPA_Socios_Colab::limpar_data_remate( (string) \$s['colabora_ata'], ANPA_Socios_Colab_Service::hoxe() )", $ap, 'copied only while still valid' );
		$this->assertStringContainsString( "'colabora_ata'   => \$ata['valor'],", $ap );
	}

	// ── REST ──────────────────────────────────────────────────────────

	public function test_shop_panel_routes(): void {
		$r   = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$reg = $this->tramo( $r, 'public static function register_routes', "\n\t}\n" );
		foreach ( array( 'colaboracion' => 'handle_colaboracion', 'baixa' => 'handle_baixa' ) as $ruta => $h ) {
			$this->assertStringContainsString( "register_rest_route( self::NS, '/colab/me/{$ruta}', array(\n\t\t\t'methods'             => WP_REST_Server::CREATABLE,\n\t\t\t'callback'            => array( __CLASS__, '{$h}' ),\n\t\t\t'permission_callback' => \$tenda,", $reg, $ruta );
		}
		$co = $this->rest( 'handle_colaboracion' );
		$this->assertStringContainsString( "self::corpo( \$request, 'ata' )", $co );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Service::fixar_remate( \$id,", $co );
		$this->assertStringContainsString( "'comercio' );", $co );
		$this->assertStringContainsString( 'new WP_REST_Response( self::panel( $id ), 200 )', $co );

		$ba = $this->rest( 'handle_baixa' );
		$this->assertStringContainsString( "if ( true !== self::corpo( \$request, 'confirmo' ) ) {", $ba );
		$this->assertStringContainsString( "'anpa_colab_datos_invalidos'", $ba );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Service::dar_baixa_comercio( \$id, 'propia', 'peticion', '',", $ba );
		$this->assertStringContainsString( "array( 'baixa' => true )", $ba );

		$pa = $this->rest( 'panel' );
		$this->assertStringContainsString( "'colabora_ata'       => ANPA_Socios_Colab::data(", $pa );
		$this->assertStringContainsString( "'colaboracion_texto' => ANPA_Socios_Colab::texto_colaboracion(", $pa );

		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_solicitude( $body, ANPA_Socios_Colab_Service::hoxe(), true )', $this->rest( 'handle_adhesion_enviar' ) );
	}
}
