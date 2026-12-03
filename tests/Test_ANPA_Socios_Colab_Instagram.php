<?php
/**
 * 1.121.0 (S2, S3): the Instagram link of shops, applications and
 * contacts, the web of a contact and the shop's switches to show its phone,
 * address and email to the families.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Instagram extends TestCase {

	const ERRO = 'O Instagram non é válido: escribe o teu usuario (por exemplo, @atuatenda) ou a ligazón https://www.instagram.com/atuatenda/.';

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $nome ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	// ── The helper ────────────────────────────────────────────────────

	public function test_every_usual_form_of_a_profile_is_normalised(): void {
		foreach ( array(
			'@atuatenda',
			'atuatenda',
			' AtuaTenda ',
			'instagram.com/atuatenda',
			'www.instagram.com/atuatenda/',
			'https://www.instagram.com/atuatenda/?igsh=MWx0ZXo5',
			'http://instagram.com/atuatenda',
			'https://m.instagram.com/atuatenda#top',
		) as $in ) {
			$this->assertSame( 'https://www.instagram.com/atuatenda/', ANPA_Socios_Colab::instagram( $in ), $in );
		}
		$this->assertSame( 'https://www.instagram.com/a.b_c9/', ANPA_Socios_Colab::instagram( '@a.b_c9' ) );
		$this->assertSame( 'https://www.instagram.com/' . str_repeat( 'a', 30 ) . '/', ANPA_Socios_Colab::instagram( str_repeat( 'a', 30 ) ), '30 characters' );
		$this->assertSame( 'https://www.instagram.com/x/', ANPA_Socios_Colab::instagram( 'x' ), '1 character' );
	}

	public function test_what_is_not_a_profile_gives_nothing(): void {
		foreach ( array(
			'', '@', str_repeat( 'a', 31 ), '.tenda', 'tenda.', 'te..nda', 'tenda lúa', 'tenda-lua', 'tenda@lua',
			'https://www.instagram.com/', 'https://www.instagram.com/p/Cx12/', 'https://www.instagram.com/reel/Cx12/',
			'https://www.instagram.com/tenda/fotos/', 'https://example.com/tenda', 'https://instagram.com.example.com/tenda',
			'javascript:alert(1)', '<b>tenda</b>', '"tenda"', array( 'tenda' ),
		) as $in ) {
			$this->assertSame( '', ANPA_Socios_Colab::instagram( $in ), is_scalar( $in ) ? (string) $in : 'array' );
		}
	}

	// ── Where it is typed ─────────────────────────────────────────────

	public function test_the_shop_form_normalises_or_refuses_it(): void {
		$base = array( 'nome' => 'Tenda', 'email' => 'a@example.com' );
		$this->assertArrayNotHasKey( 'instagram', ANPA_Socios_Colab::limpar_comercio( $base )['datos'], 'not sent = not changed' );
		$r = ANPA_Socios_Colab::limpar_comercio( $base + array( 'instagram' => '@Tenda.Lua' ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 'https://www.instagram.com/tenda.lua/', $r['datos']['instagram'] );
		$this->assertSame( '', ANPA_Socios_Colab::limpar_comercio( $base + array( 'instagram' => '  ' ) )['datos']['instagram'], 'empty = no link, no error' );
		$m = ANPA_Socios_Colab::limpar_comercio( $base + array( 'instagram' => 'tenda lúa' ) );
		$this->assertSame( array( 'instagram' => self::ERRO ), $m['erros'] );
		$this->assertSame( 'tenda lúa', $m['datos']['instagram'], 'shown back as typed' );
	}

	public function test_the_shop_proposes_it_from_its_panel(): void {
		$this->assertSame( array( 'nome', 'responsable', 'telefono', 'url_web', 'instagram', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia', 'descricion', 'categoria' ), ANPA_Socios_Colab::campos_perfil() );
		$r = ANPA_Socios_Colab::limpar_perfil( array( 'nome' => 'Tenda', 'instagram' => 'instagram.com/tenda' ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 'https://www.instagram.com/tenda/', $r['datos']['instagram'] );
		$this->assertArrayNotHasKey( 'instagram', ANPA_Socios_Colab::limpar_perfil( array( 'nome' => 'Tenda' ) )['datos'], 'an older client keeps the stored one' );
		$this->assertSame( array( 'instagram' => self::ERRO ), ANPA_Socios_Colab::limpar_perfil( array( 'nome' => 'Tenda', 'instagram' => 'https://www.instagram.com/p/x/' ) )['erros'] );
	}

	public function test_quero_colaborar_takes_it_after_the_web(): void {
		$in = array(
			'nome' => 'Tenda Lúa', 'categoria' => 'moda', 'responsable' => 'Ana', 'email' => 'ana@example.com', 'telefono' => '981 123 456',
			'enderezo' => 'Rúa 1', 'url_web' => 'https://lua.gal', 'instagram' => '@tendalua', 'vantaxe' => '10 % en todo',
		);
		$r  = ANPA_Socios_Colab::limpar_solicitude( $in, '2026-01-01', true );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( array( 'nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'url_web', 'instagram', 'descricion', 'vantaxe', 'colabora_ata' ), array_keys( $r['datos'] ) );
		$this->assertSame( 'https://www.instagram.com/tendalua/', $r['datos']['instagram'] );
		$m = ANPA_Socios_Colab::limpar_solicitude( array_merge( $in, array( 'instagram' => 'tenda..lua' ) ), '2026-01-01', true );
		$this->assertSame( array( 'instagram' => self::ERRO ), $m['erros'] );
		$this->assertSame( '', ANPA_Socios_Colab::limpar_solicitude( array_merge( $in, array( 'instagram' => '' ) ), '2026-01-01', true )['datos']['instagram'], 'optional' );
	}

	public function test_a_contact_keeps_its_web_and_instagram(): void {
		$r = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar Sol', 'web' => 'https://sol.gal', 'instagram' => '@BarSol' ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 'https://sol.gal', $r['datos']['web'] );
		$this->assertSame( 'https://www.instagram.com/barsol/', $r['datos']['instagram'] );
		$m = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar Sol', 'web' => 'www.sol.gal', 'instagram' => 'bar sol' ) );
		$this->assertSame( array( 'web' => 'A web debe comezar por http:// ou https://.', 'instagram' => self::ERRO ), $m['erros'] );
		$sen = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar Sol' ) );
		$this->assertArrayNotHasKey( 'web', $sen['datos'], 'not sent = not changed' );
		$this->assertArrayNotHasKey( 'instagram', $sen['datos'] );
	}
}
