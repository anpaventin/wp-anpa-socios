<?php
/**
 * 1.123.0 (S3): «Editar imaxe» — a link to WordPress' own image editor for
 * the colab images (contact logo, shop logo, offer image), for the colab
 * admin only, without any stored image URL or extra size guard.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Colab_Editar_Imaxe extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function admin(): string {
		return $this->src( 'includes/class-anpa-socios-colab-admin.php' );
	}

	private function metodo( string $src, string $nome ): string {
		$i = strpos( $src, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$f = strpos( $src, "\n\t}\n", (int) $i );

		return substr( $src, (int) $i, (int) $f - (int) $i );
	}

	public function test_action_links_to_the_attachment_editor_and_needs_image_and_capability(): void {
		$m = $this->metodo( $this->admin(), 'editar_imaxe' );
		$this->assertStringContainsString( "if ( \$id <= 0 || ! current_user_can( self::CAP ) ) {\n\t\t\treturn '';", $m );
		$this->assertStringContainsString( "admin_url( 'post.php?post=' . \$id . '&action=edit&image-editor' )", $m );
		$this->assertStringContainsString( "esc_html__( 'Editar imaxe', 'anpa-socios' )", $m );
		$this->assertStringContainsString( "const CAP = 'manage_options';", $this->admin() );
	}

	public function test_comercios_list_and_form_offer_list_and_edit_have_the_action(): void {
		$a = $this->admin();
		$this->assertStringContainsString( "self::editar_imaxe( (int) \$c['logo_id'] ) . ' <strong>'", $a );
		$this->assertStringContainsString( "self::editar_imaxe( (int) \$c['logo_id'] ) . '</td></tr>'", $a );
		$this->assertStringContainsString( "( '' !== \$imaxe ? self::editar_imaxe( \$imaxe_id ) : '' )", $a );
		$this->assertStringContainsString( "self::editar_imaxe( (int) \$o['imaxe_id'] ) . '</p>'", $a );
		$this->assertStringContainsString( "\$imaxe_id = (int) ( \$o['comercio_logo_id'] ?? 0 );", $a );
		$this->assertStringContainsString( 'if ( (int) $o[\'imaxe_id\'] > 0 ) {', $a );
	}

	public function test_contact_form_has_the_action_only_inside_the_existing_logo_branch(): void {
		$f = $this->src( 'includes/class-anpa-socios-colab-captacion-admin.php' );
		$i = strpos( $f, 'if ( is_string( $previa ) && \'\' !== $previa ) {' );
		$this->assertNotFalse( $i );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Admin::editar_imaxe( $logo_id )', substr( $f, (int) $i, 600 ) );
		$this->assertSame( 1, substr_count( $f, 'ANPA_Socios_Colab_Admin::editar_imaxe(' ) );
	}

	public function test_back_link_on_colab_attachments_only_for_the_colab_admin(): void {
		$a = $this->admin();
		$this->assertStringContainsString( "add_action( 'admin_notices', array( __CLASS__, 'aviso_editor_imaxe' ) );", $a );
		$m = $this->metodo( $a, 'aviso_editor_imaxe' );
		$this->assertStringContainsString( "'post.php' !== \$pagenow", $m );
		$this->assertStringContainsString( 'current_user_can( self::CAP )', $m );
		$this->assertStringContainsString( 'META_COMERCIO', $m );
		$this->assertStringContainsString( "self::url( 'establecementos' )", $m );
	}

	public function test_back_link_returns_to_the_screen_of_origin_only_inside_colaboradores(): void {
		$a = $this->admin();
		$this->assertStringContainsString( "add_query_arg( 'anpa_volver'", $this->metodo( $a, 'editar_imaxe' ) );
		$m = $this->metodo( $a, 'aviso_editor_imaxe' );
		// A path on this site only: no host, no «//», validated, and a Colaboradores screen; else the default.
		$this->assertStringContainsString( "0 === strpos( \$volver, '/' ) && 0 !== strpos( \$volver, '//' )", $m );
		$this->assertStringContainsString( 'wp_validate_redirect( $volver', $m );
		$this->assertStringContainsString( "strpos( \$volver, 'page=anpa-socios-colab' )", $m );
		$this->assertStringContainsString( 'esc_url( $volver )', $m );
	}

	public function test_images_are_read_from_the_attachment_not_cached(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$m = $this->metodo( $s, 'imaxe_url' );
		$this->assertStringContainsString( 'wp_get_attachment_image_url( $id, $size )', $m );
		$this->assertStringNotContainsString( 'wp_get_attachment_image_url', $this->metodo( $this->src( 'includes/class-anpa-socios-colab-admin.php' ), 'editar_imaxe' ) );
	}
}
