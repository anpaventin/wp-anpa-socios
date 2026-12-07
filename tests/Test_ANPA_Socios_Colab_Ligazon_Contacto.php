<?php
/**
 * 1.110.0: collaborators network — the signed agreement can be a link to a
 * document kept elsewhere (a Google Drive file…) instead of an upload, and
 * a contact of «Captación» can be turned into a collaborating shop, which
 * leaves it marked «Colaborador» and in another colour.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';

final class Test_ANPA_Socios_Colab_Ligazon_Contacto extends TestCase {

	const CAP   = 'includes/class-anpa-socios-colab-captacion.php';
	const ADMIN = 'includes/class-anpa-socios-colab-captacion-admin.php';

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $name, string $rel = self::CAP ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	// ── The link: pure rule ───────────────────────────────────────────

	public function test_only_a_full_https_link_is_accepted(): void {
		$drive = 'https://drive.google.com/file/d/1AbC-dEf_123/view?usp=sharing';
		$this->assertSame( array( 'valor' => $drive, 'erro' => '' ), ANPA_Socios_Colab::limpar_ligazon_acordo( "  {$drive} " ) );
		$this->assertSame( array( 'valor' => '', 'erro' => '' ), ANPA_Socios_Colab::limpar_ligazon_acordo( '' ), 'no link is fine' );
		$this->assertSame( array( 'valor' => '', 'erro' => '' ), ANPA_Socios_Colab::limpar_ligazon_acordo( '   ' ) );
		foreach ( array(
			'http://drive.google.com/x',
			'javascript:alert(1)',
			'drive.google.com/file/d/1',
			'https://',
			'https://localhost/x',
			'https://drive.google.com/a b',
			'https://drive.google.com/"x',
			'https://drive.google.com/<x>',
			'https://user:pw@drive.google.com/x',
			'ftp://x.example.org/a.pdf',
			'https://x.example.org/' . str_repeat( 'a', ANPA_Socios_Colab::LIGAZON_ACORDO_MAX ),
			array( 'https://drive.google.com/x' ),
		) as $mal ) {
			$r = ANPA_Socios_Colab::limpar_ligazon_acordo( $mal );
			$this->assertSame( '', $r['valor'], is_string( $mal ) ? $mal : 'array' );
			$this->assertNotSame( '', $r['erro'], is_string( $mal ) ? $mal : 'array' );
		}
		$this->assertSame( 500, ANPA_Socios_Colab::LIGAZON_ACORDO_MAX );
		$this->assertStringContainsString( 'https://', ANPA_Socios_Colab::limpar_ligazon_acordo( 'http://x.org' )['erro'] );
	}

	public function test_acceptance_reports_only_a_clean_link(): void {
		$base = array( 'acordo_version' => 1, 'acordo_modo' => 'papel' );
		$this->assertSame( 'https://drive.google.com/x', ANPA_Socios_Colab_Captacion::aceptacion( $base + array( 'acordo_ligazon' => 'https://drive.google.com/x' ) )['ligazon'] );
		$this->assertSame( '', ANPA_Socios_Colab_Captacion::aceptacion( $base + array( 'acordo_ligazon' => 'javascript:alert(1)' ) )['ligazon'], 'a bad stored value is never printed' );
		$this->assertSame( '', ANPA_Socios_Colab_Captacion::ligazon_acordo( array() ) );
	}

	// ── The link: schema and service ──────────────────────────────────

	public function test_schema_has_the_link_column(): void {
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const DB_VERSION     = '1.9.0';", $db );
		$this->assertStringContainsString( "acordo_ligazon varchar(500) not null default '',", $db );
		$this->assertStringContainsString( "LIKE 'acordo_ligazon'", $db, 'the version is recorded only with the column there' );
		$this->assertStringContainsString( 'if ( null === $col_ligazon ) {', $db );
	}

	public function test_acceptance_takes_a_file_or_a_link_never_both(): void {
		$v = $this->fn( 'validar_ligazon' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_ligazon_acordo( $ligazon )', $v );
		$this->assertStringContainsString( "'' !== \$l['valor'] && self::ficheiro_escollido( \$ficheiro )", $v );
		$this->assertStringContainsString( 'Sube o documento ou escribe a ligazón, non as dúas cousas.', $v );

		$r = $this->fn( 'rexistrar_aceptacion' );
		$this->assertLessThan( strpos( $r, '$wpdb->update(' ), strpos( $r, 'self::validar_ligazon( $ligazon, $ficheiro )' ), 'a bad link records nothing' );
		$this->assertStringContainsString( "'acordo_ligazon' => \$lig,", $r );
		$this->assertStringContainsString( "'acordo_ligazon_gardada' );", $r );

		$g = $this->fn( 'gardar_documento_acordo' );
		$this->assertStringContainsString( "SET acordo_ligazon = %s, acordo_doc = '', actualizado_en = %s WHERE id = %d AND acordo_modo = 'papel' AND acordo_version > 0", $g, 'a link replaces the file' );
		$this->assertStringContainsString( "self::borrar_ficheiro_acordo( (string) ( \$c['acordo_doc'] ?? '' ) );", $g, 'and the file is deleted' );
		$this->assertStringContainsString( "SET acordo_doc = %s, acordo_ligazon = '', actualizado_en", $g, 'a file replaces the link' );
		$this->assertLessThan( strpos( $g, 'self::ficheiro_escollido( $ficheiro )' ), strpos( $g, 'self::validar_ligazon(' ) );
	}

	public function test_the_link_goes_where_the_document_goes(): void {
		$this->assertStringContainsString( "SET acordo_doc = '', acordo_ligazon = '' WHERE id = %d", $this->fn( 'borrar_documento_acordo' ) );
		$this->assertStringContainsString( "acordo_doc = '', acordo_ligazon = '', volver_nonce = ''", $this->fn( 'depurar_comercio', 'includes/class-anpa-socios-colab-service.php' ), 'retention' );
		$this->assertStringContainsString( "'acordo_ligazon' => '',", $this->fn( 'volver', 'includes/class-anpa-socios-colab-curso.php' ), 'accepted on the web again: the old paper link goes' );
		$this->assertStringContainsString( "'acordo_ligazon_gardada'", $this->src( 'includes/class-anpa-socios-colab-modulo.php' ), '1.112.0: the label is in the module' );
	}

	// ── The link: screens ─────────────────────────────────────────────

	public function test_the_column_opens_the_link_safely_and_every_form_asks_for_it(): void {
		$c = $this->fn( 'celda_acordo', self::ADMIN );
		$this->assertStringContainsString( "esc_url( (string) \$a['ligazon'] ) . '\" target=\"_blank\" rel=\"noopener noreferrer\">'", $c );
		$this->assertStringContainsString( 'Ver o documento (ligazón externa)', $c );
		$this->assertLessThan( strpos( $c, "! empty( \$a['doc'] )" ), strpos( $c, "\$a['ligazon']" ), 'a link is shown before looking for a file' );

		$campo = $this->fn( 'campo_ligazon', self::ADMIN );
		$this->assertStringContainsString( 'type="url"', $campo );
		$this->assertStringContainsString( 'pattern="https://.+"', $campo );
		$this->assertStringContainsString( 'Google Drive', $campo );
		$this->assertStringContainsString( 'Comproba que só a xunta poida abrilo.', $campo );

		$this->assertStringContainsString( "self::campo_ligazon( 'colab-acordo-ligazon-' . \$id, 'ligazon', '' )", $this->fn( 'form_documento', self::ADMIN ) );
		$this->assertStringContainsString( "self::campo_documento( 'colab-acordo-doc-' . \$id, 'documento', __( 'Documento asinado', 'anpa-socios' ), false )", $this->fn( 'form_documento', self::ADMIN ), 'the file is no longer required' );
		$this->assertStringContainsString( "self::campo_ligazon( 'colab-aceptacion-ligazon-' . \$id, 'ligazon', '' )", $c );
		$f = $this->fn( 'fieldset_acordo_papel', self::ADMIN );
		$this->assertStringContainsString( "self::campo_ligazon( 'colab-acordo-ligazon', 'acordo[ligazon]', (string) ( \$valores['ligazon'] ?? '' ) )", $f );
		$this->assertStringContainsString( "self::erro_campo( \$erros, 'ligazon' )", $f );

		$a = $this->src( self::ADMIN );
		$this->assertStringContainsString( 'self::ficheiro_post(), self::ligazon_post() );', $a );
		$this->assertStringContainsString( 'self::ficheiro_post(), self::actor(), self::ligazon_post() );', $a );
		$shop = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "self::ficheiro_acordo_post(), (string) ( \$papel['ligazon'] ?? '' ) );", $shop );
		$this->assertStringContainsString( "\$e['acordo_ligazon'] = \$l['erro'];", $this->fn( 'erros_acordo_papel', 'includes/class-anpa-socios-colab-admin.php' ), 'checked before the shop is saved' );
	}

	// ── Contact → collaborating shop ──────────────────────────────────

	public function test_a_contact_is_a_collaborator_by_state_or_by_its_shop(): void {
		$this->assertTrue( ANPA_Socios_Colab_Captacion::contacto_colaborador( array( 'estado' => 'colaborador' ) ) );
		$this->assertTrue( ANPA_Socios_Colab_Captacion::contacto_colaborador( array( 'estado' => 'interesado', 'comercio_id' => 4 ) ) );
		$this->assertFalse( ANPA_Socios_Colab_Captacion::contacto_colaborador( array( 'estado' => 'interesado', 'comercio_id' => 0 ) ) );
		$this->assertFalse( ANPA_Socios_Colab_Captacion::contacto_colaborador( array() ) );
		$this->assertSame( 'Colaborador', ANPA_Socios_Colab::ESTADOS_CONTACTO['colaborador'] );
	}

	public function test_turning_a_contact_into_a_shop(): void {
		$p = $this->fn( 'pasar_a_colaborador' );
		$this->assertLessThan( strpos( $p, 'gardar_comercio(' ), strpos( $p, 'if ( self::contacto_colaborador( $c ) ) {' ), 'never twice' );
		$this->assertStringContainsString( "'anpa_colab_xa_colaborador'", $p );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_comercio(', $p, 'the same rules as any shop' );
		foreach ( array( "'nome'        => (string) ( \$c['nome'] ?? '' ),", "'categoria'   => (string) ( \$c['categoria'] ?? '' ),", "'responsable' => (string) ( \$c['persoa'] ?? '' ),", "'telefono'    => (string) ( \$c['telefono'] ?? '' )," ) as $k ) {
			$this->assertStringContainsString( $k, $p, $k );
		}
		$this->assertStringContainsString( "\$email = '' !== trim( \$email ) ? \$email : (string) ( \$c['email'] ?? '' );", $p );
		$this->assertStringContainsString( "'anpa_colab_email_dup' === \$comercio->get_error_code()", $p );
		$this->assertStringContainsString( "'estado'         => 'colaborador',", $p );
		$this->assertStringContainsString( "'comercio_id'    => \$comercio,", $p );
		$this->assertStringContainsString( "'contacto_colaborador' );", $p );
		$this->assertStringContainsString( "if ( \$benvida ) {\n\t\t\tself::avisar_benvida(", $p, 'the welcome email only when asked' );
		$this->assertStringContainsString( "'contacto_colaborador'           => 'Contacto da captación pasado a establecemento colaborador',", $this->src( 'includes/class-anpa-socios-colab-modulo.php' ), '1.112.0: the label is in the module' );
		// The welcome email does not speak of an application when there was none.
		// 1.114.0 paso 3: two templates (colab_benvida / colab_benvida_xunta).
		$pl = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-plantillas.php' );
		$this->assertStringContainsString( "! empty( \$s['id'] ) ? 'colab_benvida' : 'colab_benvida_xunta',", $pl );
		$this->assertStringContainsString( 'A xunta directiva aprobou a solicitude de %s.', $pl );
		$this->assertStringContainsString( 'A xunta directiva deu de alta a %s na rede.', $pl );
	}

	public function test_the_handler_is_gated_and_lands_on_the_new_shop(): void {
		$a = $this->src( self::ADMIN );
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_contacto_colaborador', array( __CLASS__, 'handle_contacto_colaborador' ) );", $a );
		$h = $this->fn( 'handle_contacto_colaborador', self::ADMIN );
		$this->assertStringStartsWith( "function handle_contacto_colaborador(): void {\n\t\tself::gardar( 'anpa_colab_contacto_colaborador' );", $h );
		$this->assertStringContainsString( 'sanitize_email(', $h );
		$this->assertStringContainsString( "self::volver( \$msg, 'establecementos', array(), '#colab-comercio-' . (int) \$r );", $h );
		$this->assertFalse( ANPA_Socios_Colab::accion_permitida( 'anpa_colab_contacto_colaborador', false ), 'not while the module is off' );
	}

	public function test_collaborators_stand_out_in_the_list(): void {
		$l = $this->fn( 'render_contactos', self::ADMIN );
		$this->assertStringContainsString( '$colab  = ANPA_Socios_Colab_Captacion::contacto_colaborador( $c );', $l );
		// 1.136.0: the colour moved from an inline style to the class (colab-admin.css).
		$this->assertStringContainsString( 'class="anpa-colab-contacto-colaborador"', $l, 'another colour' );
		$this->assertStringNotContainsString( 'style="background', $l );
		$this->assertStringContainsString( '.anpa-colab-contacto-colaborador td { background: #edfaef; }', (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/colab-admin.css' ), 'the class carries the colour' );
		$this->assertStringContainsString( "\$colab ? (string) ( \$estados['colaborador'] ?? 'Colaborador' )", $l, 'and the state «Colaborador»' );
		$this->assertStringContainsString( 'Os contactos que xa son establecementos colaboradores van marcados en verde', $l, 'the colour is explained, not only shown' );
		$this->assertStringContainsString( "if ( ! \$colab ) {\n\t\t\t\t\techo self::form_pasar_colaborador( \$post, \$c );", $l, 'the button only for the others' );
		$f = $this->fn( 'form_pasar_colaborador', self::ADMIN );
		$this->assertStringContainsString( 'value="anpa_colab_contacto_colaborador"', $f );
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_contacto_colaborador'", $f );
		$this->assertStringContainsString( 'type="email"', $f );
		// 1.119.0: the same box as approving and «Engadir comercio».
		$this->assertStringContainsString( '. self::casa_benvida()', $f );
		$this->assertStringContainsString( 'name="benvida" value="1" checked', $this->fn( 'casa_benvida', self::ADMIN ) );
	}
}
