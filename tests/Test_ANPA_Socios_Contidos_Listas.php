<?php
/**
 * 1.111.0: «Contidos da web» — the lists of a section (documents, links and
 * the books / menus of Libros and Comedor) are part of the section's form.
 *
 * Since they were added they had been printed AFTER the closing </form>:
 * their rows were never sent, so they could not be saved, and every save of
 * the section stored empty documents and links. Found by saving each
 * settings form unchanged on the test container.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Contidos_Listas extends TestCase {

	private function fn( string $nome ): string {
		$s = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $nome );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	public function test_the_lists_are_printed_inside_the_form(): void {
		$s = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$i = strpos( $s, "self::render_documentos_form( \$config['documentos'] ?? [], \$post_url );" );
		$this->assertNotFalse( $i );
		$antes   = substr( $s, 0, (int) $i );
		$despois = substr( $s, (int) $i, 900 );
		// The form that holds the title and the text is still open here…
		$this->assertGreaterThan( strrpos( $antes, "echo '</form>';" ), strrpos( $antes, 'class="anpa-form">' ), 'the section form is open when the lists are printed' );
		// …and closes after the links, the marker and the button.
		$this->assertLessThan( strpos( $despois, "echo '</form>';" ), strpos( $despois, 'self::render_enlaces_form(' ) );
		$this->assertLessThan( strpos( $despois, "echo '</form>';" ), strpos( $despois, 'name=\"listas\" value=\"1\"' ) );
		$this->assertLessThan( strpos( $despois, "echo '</form>';" ), strpos( $despois, "submit_button( __( 'Gardar cambios', 'anpa-socios' ) );" ) );
		// The books and menus too.
		$this->assertLessThan( $i, strpos( $s, "self::render_libros_items_form( \$config['items'] ?? [], \$post_url );" ) );
		$this->assertGreaterThan( strrpos( $antes, "echo '</form>';" ), strpos( $s, "self::render_libros_items_form( \$config['items'] ?? [], \$post_url );" ) );
	}

	public function test_a_save_without_the_lists_leaves_them_alone(): void {
		$h = $this->fn( 'handle_save_contenido' );
		$this->assertStringContainsString( "\$listas = ! empty( \$_POST['listas'] );", $h );
		// No list key in the data unless the form carried the lists: the
		// config merge then keeps what was stored.
		$base = substr( $h, 0, (int) strpos( $h, '$listas = ' ) );
		$this->assertStringNotContainsString( "'documentos'", $base );
		$this->assertStringNotContainsString( "'enlaces'", $base );
		$this->assertStringContainsString( "if ( \$listas && isset( \$_POST['documentos'] ) && is_array( \$_POST['documentos'] ) ) {", $h );
		$this->assertStringContainsString( "if ( \$listas && isset( \$_POST['enlaces'] ) && is_array( \$_POST['enlaces'] ) ) {", $h );
		$this->assertStringContainsString( "if ( \$listas && in_array( \$categoria, array( 'libros', 'comedor' ), true ) && isset( \$_POST['items'] )", $h );
		// With the lists, an emptied list is stored as empty (rows removed by the junta).
		$this->assertStringContainsString( "\$data['documentos'] = array();", $h );
		$this->assertStringContainsString( "\$data['items'] = array();", $h );
	}

	public function test_new_rows_cannot_reuse_the_index_of_an_existing_row(): void {
		$s = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$this->assertSame( 0, substr_count( $s, 'var index = table.querySelectorAll("tr").length;' ) );
		$this->assertSame( 4, substr_count( $s, 'var index = "n" + Date.now() + Math.floor(Math.random() * 1000);' ) );
	}
}
