<?php
/**
 * 1.117.0: «Quero colaborar» against bots and spam — content rules on the
 * raw fields and the site-wide cap of new applications (on top of the stamp,
 * honeypot, per-IP and per-address limits and the email code of 1.109.0).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Antispam extends TestCase {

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

	private function boa(): array {
		return array(
			'nome'        => 'Panadería Pérez',
			'responsable' => 'Ana Pérez',
			'cargo'       => 'Titular',
			'email'       => 'ana@example.com',
			'enderezo'    => 'Rúa Nova 1',
			'url_web'     => 'https://panaderia.example.com/?a=1&b=2',
			'descricion'  => 'Pan de leña dende 1950. Tamén en https://instagram.com/panaderia',
			'vantaxe'     => '10 % en todo',
		);
	}

	// ── Content ───────────────────────────────────────────────────────

	public function test_a_real_application_passes(): void {
		$this->assertSame( array(), ANPA_Socios_Colab::spam_solicitude( $this->boa() ) );
		// Real names with digits or a symbol.
		foreach ( array( 'H&M', 'C&A', '100 Montaditos', '7-Eleven', 'Café 2000', 'O Recuncho d\'Ana', 'Ferraxería Nº 1' ) as $n ) {
			$this->assertFalse( ANPA_Socios_Colab::nome_sospeitoso( $n ), $n );
		}
		// The «Web» field is not counted, however long.
		$in            = $this->boa();
		$in['url_web'] = 'https://a.example.com https://b.example.com https://c.example.com';
		$this->assertSame( array(), ANPA_Socios_Colab::spam_solicitude( $in ) );
	}

	public function test_more_than_two_links_in_the_text(): void {
		$in               = $this->boa();
		$in['descricion'] = 'Visita https://a.example.com e www.b.example.com';
		$this->assertSame( array(), ANPA_Socios_Colab::spam_solicitude( $in ), 'two are fine' );
		$in['vantaxe'] = 'Desconto en http://c.example.com';
		$e             = ANPA_Socios_Colab::spam_solicitude( $in );
		$this->assertSame( array( 'descricion', 'vantaxe' ), array_keys( $e ), 'three in all, marked where they are' );
		$this->assertStringContainsString( 'campo «Web»', $e['vantaxe'] );
	}

	public function test_markup_and_bbcode(): void {
		foreach ( array( '<a href="x">compra</a>', '< A HREF=x>', '[url=http://x]x[/url]', '[URL]x[/URL]', '[link]x', 'href = "x"', 'texto [/url]' ) as $mal ) {
			$in            = $this->boa();
			$in['vantaxe'] = $mal;
			$e             = ANPA_Socios_Colab::spam_solicitude( $in );
			$this->assertSame( 'Escribe só texto, sen ligazóns nin código.', $e['vantaxe'] ?? '', $mal );
		}
		$in            = $this->boa();
		$in['vantaxe'] = 'Un 5 % se a compra é > 20 € e <50 €; abrimos ás 9';
		$this->assertSame( array(), ANPA_Socios_Colab::spam_solicitude( $in ), 'ordinary symbols are fine' );
	}

	public function test_same_text_everywhere(): void {
		$in = array_fill_keys( ANPA_Socios_Colab::SOLICITUDE_CAMPOS_TEXTO, 'Best Casino Bonus' );
		$e  = ANPA_Socios_Colab::spam_solicitude( $in );
		$this->assertSame( ANPA_Socios_Colab::SOLICITUDE_CAMPOS_TEXTO, array_keys( $e ) );
		$this->assertStringContainsString( 'o mesmo texto en todos', $e['vantaxe'] );
		// Case and spacing do not hide it; two equal fields are fine.
		$e = ANPA_Socios_Colab::spam_solicitude( array( 'nome' => 'Xoán Ríos', 'responsable' => 'xoán  ríos', 'vantaxe' => ' XOÁN RÍOS ' ) );
		$this->assertCount( 3, $e );
		$this->assertSame( array(), ANPA_Socios_Colab::spam_solicitude( array( 'nome' => 'Xoán Ríos', 'responsable' => 'Xoán Ríos', 'vantaxe' => '10 % en todo' ) ) );
	}

	public function test_odd_names(): void {
		foreach ( array( '123456', '12 34', '$$$ !!!', '@@@ab', '+34 600 000 000', '***' ) as $n ) {
			$this->assertTrue( ANPA_Socios_Colab::nome_sospeitoso( $n ), $n );
		}
		$this->assertFalse( ANPA_Socios_Colab::nome_sospeitoso( '' ), 'empty is for the normal checks' );
		$in                = $this->boa();
		$in['nome']        = '99999';
		$in['responsable'] = '!!??..';
		$e                 = ANPA_Socios_Colab::spam_solicitude( $in );
		$this->assertSame( 'Escribe o nome do establecemento con letras.', $e['nome'] );
		$this->assertSame( 'Escribe o nome da persoa de contacto con letras.', $e['responsable'] );
		$this->assertSame( array(), ANPA_Socios_Colab::spam_solicitude( array( 'nome' => array( 'x' ), 'vantaxe' => 5 ) ), 'odd types are just empty' );
	}

	// ── Site-wide cap ─────────────────────────────────────────────────

	public function test_cap_per_hour_and_day(): void {
		$this->assertSame( 20, ANPA_Socios_Colab::ADHESION_GLOBAL_HORA );
		$this->assertSame( 60, ANPA_Socios_Colab::ADHESION_GLOBAL_DIA );
		$agora = 1_800_000_000;
		$hist  = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$r = ANPA_Socios_Colab::tope_adhesions( $hist, $agora - 1000 + $i );
			$this->assertTrue( $r['pasa'] );
			$hist = $r['hist'];
		}
		$r = ANPA_Socios_Colab::tope_adhesions( $hist, $agora );
		$this->assertSame( array( false, 'hora' ), array( $r['pasa'], $r['periodo'] ) );
		$this->assertCount( 20, $r['hist'], 'a refused one is not counted' );
		// An hour later it takes them again.
		$this->assertTrue( ANPA_Socios_Colab::tope_adhesions( $hist, $agora + 2700 )['pasa'] );

		// 60 spread over the day: the day cap, until the oldest is 24 h old.
		$dia = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$dia[] = $agora - 80000 + $i * 1000;
		}
		$r = ANPA_Socios_Colab::tope_adhesions( $dia, $agora + 5000 );
		$this->assertSame( array( false, 'dia' ), array( $r['pasa'], $r['periodo'] ) );
		$this->assertTrue( ANPA_Socios_Colab::tope_adhesions( $dia, $agora + 6401 )['pasa'] );
		// Old, future or odd entries are dropped from what is stored.
		$r = ANPA_Socios_Colab::tope_adhesions( array( $agora - 90000, $agora + 50, 'x', $agora - 10 ), $agora );
		$this->assertSame( array( $agora - 10, $agora ), $r['hist'] );
	}

	// ── Wiring ────────────────────────────────────────────────────────

	public function test_rest_wiring(): void {
		$f = $this->fn( 'includes/class-anpa-socios-colab-rest.php', 'handle_adhesion_enviar' );
		$this->assertStringContainsString( "\$erro = \$r['erros'] + ANPA_Socios_Colab::spam_solicitude( \$body );", $f, 'raw fields, usual field errors' );
		$spam  = strpos( $f, 'spam_solicitude' );
		$email = strpos( $f, 'self::ADHESION_EMAIL_DIA' );
		$tope  = strpos( $f, 'self::tope_global_adhesions()' );
		$crear = strpos( $f, 'ANPA_Socios_Colab_Captacion::crear_solicitude(' );
		$this->assertTrue( $spam < $email && $email < $tope && $tope < $crear, 'validation, per address, site-wide, then the row' );
		// Over the cap: the honeypot's answer, no row, no email.
		$bloque = substr( $f, (int) $tope, (int) $crear - (int) $tope );
		$this->assertStringContainsString( "return new WP_REST_Response( array( 'token' => bin2hex( random_bytes( 32 ) ) ), 200 );", $bloque );
		$this->assertStringNotContainsString( 'enviar', $bloque );

		$g = $this->fn( 'includes/class-anpa-socios-colab-rest.php', 'tope_global_adhesions' );
		// 1.131.0: the lock is the shared helper (fails closed); the read and both writes are inside its step.
		$this->assertLessThan( strpos( $g, 'get_transient( self::TOPE_GLOBAL_TRANSIENT )' ), strpos( $g, 'ANPA_Socios_Rate_Limiter::baixo_bloqueo(' ) );
		$this->assertLessThan( strpos( $g, '} );' ), strpos( $g, 'set_transient( $chave, 1,' ), 'the once-per-period mark inside the lock' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::tope_adhesions(', $g );
		$this->assertStringContainsString( "'dia' === \$r['periodo'] ? DAY_IN_SECONDS : HOUR_IN_SECONDS", $g );
		$this->assertLessThan( strpos( $g, 'avisar_xunta_tope' ), strpos( $g, '} );' ), 'the email goes after the lock' );
	}

	public function test_notice_to_the_junta(): void {
		$a = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'avisar_xunta_tope' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_SOLICITUDE,', $a );
		$this->assertStringContainsString( '«Admitir solicitudes pola web»', $a );
		$this->assertStringContainsString( 'ata a hora seguinte', $a );
		$this->assertStringNotContainsString( '$_', $a, 'nothing from the request' );
		$this->assertStringContainsString( 'Se aínda así chega spam, pecha o formulario en Axustes → «Admitir solicitudes pola web»', $this->src( 'includes/class-anpa-socios-colab-modulo.php' ) );
		$this->assertStringNotContainsString( 'recaptcha', strtolower( $this->src( 'assets/js/colab-adhesion.js' ) ) );
	}
}
