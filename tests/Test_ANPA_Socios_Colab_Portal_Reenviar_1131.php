<?php
/**
 * 1.131.0 (T2, S3): the shop panel code screen offers «Reenviar código» and
 * «Usar outro correo», as the member area does since 1.129.0.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Colab_Portal_Reenviar_1131 extends TestCase {

	private function js(): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/colab-portal.js' );
	}

	private function codigo_screen(): string {
		$js = $this->js();
		$ini = strpos( $js, 'function renderCodigo(' );
		$this->assertNotFalse( $ini );
		$fin = strpos( $js, '/* ── c. Panel', $ini );
		$this->assertNotFalse( $fin );
		return substr( $js, $ini, $fin - $ini );
	}

	public function test_both_labels_present_and_old_one_gone(): void {
		$js = $this->js();
		$this->assertStringContainsString( "__( 'Reenviar código', 'anpa-socios' )", $js );
		$this->assertStringContainsString( "__( 'Usar outro correo', 'anpa-socios' )", $js );
		$this->assertStringNotContainsString( 'Pedir outro código', $js );
	}

	public function test_resend_calls_the_existing_request_route_with_the_same_email(): void {
		$s = $this->codigo_screen();
		$this->assertMatchesRegularExpression( "/api\('POST', urls\.codigo, \{ email: email,/", $s );
		$this->assertStringContainsString( "(res.data && res.data.message) || __( 'Se o correo é dun comercio colaborador, recibirás un código en breve.'", $s );
		// Server errors (429 included) are shown as they come; the user stays on the screen.
		$this->assertStringContainsString( 'showMessage(errorMessage(res), \'error\');', $s );
		$this->assertStringContainsString( "cCod.input.value = '';", $s );
		$this->assertStringContainsString( 'enfocar(cCod.input);', $s );
		$this->assertStringNotContainsString( 'urls.reenviar', $s );
	}

	public function test_usar_outro_correo_goes_back_to_the_email_screen(): void {
		$s = $this->codigo_screen();
		$this->assertMatchesRegularExpression( "/Usar outro correo.*?renderEntrar\(true, email\);/s", $s );
	}
}
