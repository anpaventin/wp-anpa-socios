<?php
/**
 * 1.130.0 (S8): the second parent's «pendente de confirmar» state is visible in the
 * admin socios list and in the socios CSV export («correo_confirmado», last column).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once __DIR__ . '/../includes/class-anpa-socios-admin-export-handler.php';

final class Test_ANPA_Socios_Socios_P2_Pendente_Vista extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function node(): string {
		if ( ! function_exists( 'shell_exec' ) ) {
			return '';
		}
		$w = (string) shell_exec( ( '\\' === DIRECTORY_SEPARATOR ? 'where node 2>NUL' : 'command -v node 2>/dev/null' ) );
		$l = trim( (string) strtok( $w, "\r\n" ) );

		return '' !== $l && is_file( $l ) ? $l : '';
	}

	/** Runs the list marker helper with a fake DOM; returns the text it appended ('' if none). */
	private function marker( string $sp_json ): string {
		$node = $this->node();
		if ( '' === $node ) {
			$this->markTestSkipped( 'node is not available' );
		}
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertSame( 1, preg_match( '/\tfunction marcarP2Pendente\(.*?\n\t\}\n/s', $js, $m ), 'marcarP2Pendente helper not found' );
		$script = "var document={createElement:function(){return {className:'',textContent:''};}};"
			. 'var td={kids:[],appendChild:function(e){this.kids.push(e);}};'
			. $m[0]
			. 'marcarP2Pendente(td,' . $sp_json . ');'
			. "process.stdout.write('ok:'+td.kids.map(function(k){return k.className+'|'+k.textContent;}).join(';'));";
		$file   = tempnam( sys_get_temp_dir(), 'anpa-p2-' );
		file_put_contents( $file, $script );
		$out = (string) shell_exec( escapeshellarg( $node ) . ' ' . escapeshellarg( $file ) );
		unlink( $file );
		return $out;
	}

	public function test_list_marker_appears_for_flagged_p2(): void {
		$this->assertSame( 'ok:anpa-p2-pendente| pendente de confirmar', $this->marker( '{"email":"p2@example.com","email_sen_confirmar":true}' ) );
	}

	public function test_list_marker_absent_for_confirmed_p2(): void {
		$this->assertSame( 'ok:', $this->marker( '{"email":"p2@example.com","email_sen_confirmar":false}' ) );
	}

	public function test_list_marker_absent_without_p2_email(): void {
		$this->assertSame( 'ok:', $this->marker( '{"email":null,"email_sen_confirmar":true}' ) );
		$this->assertSame( 'ok:', $this->marker( 'null' ) );
	}

	public function test_list_wires_marker_into_p2_email_cell_without_new_column(): void {
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertStringContainsString( "SOCIOS_COLS.indexOf('segundo_proxenitor_email')", $js );
		$this->assertStringContainsString( 'marcarP2Pendente(', $js );
		$this->assertStringContainsString( ".anpa-p2-pendente", $this->src( 'assets/css/admin-management.css' ) );
		$this->assertSame( 10, substr_count( substr( $js, (int) strpos( $js, 'var SOCIOS_COLS' ), 260 ), "'," ) + 1, 'SOCIOS_COLS must keep its 10 columns' );
	}

	public function test_export_has_correo_confirmado_as_last_column_and_keeps_previous_positions(): void {
		$cols = ( new ReflectionClass( ANPA_Socios_Admin_Export_Handler::class ) )->getConstant( 'ENTITY_COLUMNS' );
		$prev = array( 'id_familia', 'rol_familia', 'email', 'nome', 'apelidos', 'nif', 'telefono', 'estado', 'segundo_proxenitor_nome', 'segundo_proxenitor_apelidos', 'segundo_proxenitor_email', 'segundo_proxenitor_nif', 'segundo_proxenitor_telefono' );
		$this->assertSame( array_merge( $prev, array( 'correo_confirmado' ) ), $cols['socios'] );
	}

	public function test_export_value_is_si_non_and_empty_without_p2_email(): void {
		$f = array( 'ANPA_Socios_Admin_Export_Handler', 'correo_confirmado' );
		$this->assertSame( 'non', $f( 'p2@example.com', 1 ) );
		$this->assertSame( 'si', $f( 'p2@example.com', 0 ) );
		$this->assertSame( '', $f( '', 1 ) );
		$this->assertSame( '', $f( null, null ) );
	}

	public function test_export_roundtrip_ignores_the_extra_column(): void {
		$cols = ( new ReflectionClass( ANPA_Socios_Admin_Export_Handler::class ) )->getConstant( 'ENTITY_COLUMNS' );
		$row  = array( 'id_familia' => 'F1', 'rol_familia' => 'principal', 'email' => 'familia@example.com', 'nome' => 'Noa', 'apelidos' => 'Exemplo', 'nif' => '00000000T', 'telefono' => '600000000', 'estado' => 'activo', 'segundo_proxenitor_email' => 'p2@example.com', 'correo_confirmado' => 'non' );
		$vals = array_map( static function ( string $c ) use ( $row ): string { return (string) ( $row[ $c ] ?? '' ); }, $cols['socios'] );
		$csv  = implode( ',', $cols['socios'] ) . "\n" . implode( ',', $vals ) . "\n";

		$parsed = ANPA_Socios_Csv_Import::parse( $csv );
		$res    = ANPA_Socios_Csv_Import::analyze( 'socios', $parsed );

		$this->assertCount( 1, $res['to_insert'] );
		$this->assertSame( array(), $res['errors'] );
		$this->assertSame( 'familia@example.com', $parsed[0]['email'] );
		$this->assertSame( 'p2@example.com', $parsed[0]['segundo_proxenitor_email'] );
	}
}
