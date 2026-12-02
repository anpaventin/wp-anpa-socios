<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 1.120.0: the shop panel shows the changes of an offer in force (the
 * approved version keeps showing meanwhile), lets the shop withdraw the old
 * version or discard the changes, and shows the ANPA contact.
 */
final class Test_ANPA_Socios_Colab_Portal_Cambios extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	public function test_panel_shows_the_pending_changes_with_the_contact(): void {
		$js = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringNotContainsString( 'innerHTML', $js );
		$this->assertStringContainsString( "var cambios = o.estado === 'aprobada' && o.cambios ? o.cambios : null;", $js );
		$this->assertStringContainsString( 'Mentres a xunta non os revisa, as familias seguen vendo a versión aprobada que tes enriba.', $js );
		$this->assertStringContainsString( 'A xunta non aprobou os teus últimos cambios.', $js );
		$this->assertStringContainsString( "var c = (panel && panel.contacto_anpa) || {};", $js );
		$this->assertStringContainsString( 'Se precisas falar coa ANPA:', $js );
		$this->assertStringContainsString( "tel ? sprintf( __( 'teléfono %s', 'anpa-socios' ), tel ) : null", $js, 'the phone only when there is one' );
	}

	public function test_both_actions_use_the_server_routes(): void {
		$js = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringContainsString( "accionCambios('POST', urls.ofertas + '/' + id + '/cambios/retirar-actual',", $js );
		$this->assertStringContainsString( "accionCambios('DELETE', urls.ofertas + '/' + id + '/cambios',", $js );
		$rest = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$this->assertStringContainsString( "'/colab/ofertas/(?P<id>\d+)/cambios/retirar-actual'", $rest );
		$this->assertStringContainsString( "'/colab/ofertas/(?P<id>\d+)/cambios'", $rest );
		$this->assertStringContainsString( "'contacto_anpa'    => array(", $rest );
	}

	public function test_editing_an_offer_in_force_says_the_old_one_keeps_showing(): void {
		$js = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringNotContainsString( 'a oferta deixa de estar publicada ata que se aprobe de novo', $js );
		$this->assertStringContainsString( 'Ao gardar os cambios, as familias seguen vendo a versión aprobada ata que a xunta aprobe os cambios.', $js );
		$this->assertStringContainsString( 'Cambios gardados. Mentres a xunta directiva non os revisa, segue véndose a versión aprobada.', $js );
	}
}
