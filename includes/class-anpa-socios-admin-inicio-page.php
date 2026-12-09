<?php
/**
 * «Inicio» of the plugin menu (1.134.0): what matters most and what waits for
 * the junta, in one screen. It is the top-level page (`?page=anpa-socios`)
 * and the first entry of the submenu.
 *
 * Built server-side, no REST endpoint: it only reads figures other screens
 * already compute. The boxes are a small registry in the style of the
 * Paid Memberships Pro dashboard (title, callback, capability, optional
 * header link); each callback returns rows and the layout of the box draws
 * them. Look: design/inicio-admin artboard 05 (B, «Atención primeiro»).
 *
 * @since  1.134.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inicio admin page.
 *
 * @since 1.134.0
 */
final class ANPA_Socios_Admin_Inicio_Page {

	/** The page is the plugin's top-level slug. */
	const SLUG = 'anpa-socios';

	const CAP = 'manage_options';

	/** Moment (timestamp) the last backup was built; not autoloaded. */
	const OPTION_ULTIMA_COPIA = 'anpa_socios_ultima_copia';

	/**
	 * Hooks owned by this page.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * The stylesheet of the admin screens, only on this page.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( self::SLUG !== $page ) {
			return;
		}
		$css = ANPA_SOCIOS_PLUGIN_DIR . 'assets/css/admin-management.css';
		wp_enqueue_style(
			'anpa-socios-admin-management',
			plugins_url( '', ANPA_SOCIOS_PLUGIN_FILE ) . '/assets/css/admin-management.css',
			array( 'anpa-socios-admin-ui' ),
			file_exists( $css ) ? (string) filemtime( $css ) : ANPA_SOCIOS_VERSION
		);
	}

	// ── Box registry ───────────────────────────────────────────────────

	/**
	 * The boxes, in order. Keys: id, titulo, callback (returns rows),
	 * capability, layout (pendentes|cifras|lista|estado), span (full|half),
	 * ligazon (optional callable returning array( label, url )) and nota
	 * (optional callable returning a short text for the header).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function caixas(): array {
		$out = array(
			array(
				'id'         => 'pendentes',
				'titulo'     => __( 'Pendentes da xunta', 'anpa-socios' ),
				'callback'   => array( __CLASS__, 'filas_pendentes' ),
				'capability' => self::CAP,
				'layout'     => 'pendentes',
				'span'       => 'full',
			),
			array(
				'id'         => 'cifras',
				'titulo'     => __( 'Cifras da ANPA', 'anpa-socios' ),
				'callback'   => array( __CLASS__, 'filas_cifras' ),
				'capability' => self::CAP,
				'layout'     => 'cifras',
				'span'       => 'full',
				'nota'       => array( __CLASS__, 'nota_cifras' ),
			),
		);
		$out[] = array(
			'id'         => 'estado',
			'titulo'     => __( 'Estado do sistema', 'anpa-socios' ),
			'callback'   => array( __CLASS__, 'filas_estado' ),
			'capability' => self::CAP,
			'layout'     => 'estado',
			'span'       => 'half',
		);

		/**
		 * Boxes of Inicio. A module adds its own here (the core never names a
		 * module class); same keys as above. «Estado do sistema» stays last.
		 *
		 * @param array $out Boxes.
		 */
		$filtrado = apply_filters( 'anpa_socios_inicio_caixas', $out );

		return is_array( $filtrado ) ? array_values( $filtrado ) : $out;
	}

	/**
	 * The boxes the user may see.
	 *
	 * @param  array<int,array<string,mixed>> $caixas Registry (caixas()).
	 * @param  callable                       $pode   Capability check (string → bool).
	 * @return array<int,array<string,mixed>>
	 */
	public static function caixas_visibles( array $caixas, callable $pode ): array {
		$out = array();
		foreach ( $caixas as $c ) {
			if ( call_user_func( $pode, (string) ( $c['capability'] ?? self::CAP ) ) ) {
				$out[] = $c;
			}
		}

		return $out;
	}

	// ── Page ───────────────────────────────────────────────────────────

	/**
	 * Top-level and first submenu callback.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		echo self::html_pagina( self::caixas_visibles( self::caixas(), 'current_user_can' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the html_* methods.
	}

	/**
	 * The whole page.
	 *
	 * @param  array<int,array<string,mixed>> $caixas Visible boxes.
	 * @return string Escaped HTML.
	 */
	public static function html_pagina( array $caixas ): string {
		// 1.136.0: common header (admin-ui.css), same as the Axustes screens.
		$html  = '<div class="wrap anpa-cfg anpa-inicio">';
		$html .= '<div class="anpa-ui-header"><h1>' . esc_html__( 'Inicio', 'anpa-socios' ) . '</h1><p class="anpa-ui-header__lead">' . esc_html__( 'O máis importante e o pendente de todo o menú ANPA.', 'anpa-socios' ) . '</p></div><hr class="wp-header-end">';
		$html .= '<div class="anpa-inicio-grella">';
		foreach ( $caixas as $c ) {
			$html .= self::html_caixa( $c, (array) call_user_func( $c['callback'] ) );
		}

		return $html . '</div></div>';
	}

	/**
	 * One box with its rows.
	 *
	 * @param  array<string,mixed>            $caixa Registry entry.
	 * @param  array<int,array<string,mixed>> $filas Rows (see the filas_* methods).
	 * @return string Escaped HTML.
	 */
	public static function html_caixa( array $caixa, array $filas ): string {
		$id      = sanitize_key( (string) $caixa['id'] );
		$layout  = (string) $caixa['layout'];
		$accions = array_filter( $filas, static function ( $f ) {
			return ! empty( $f['accion'] );
		} );
		$total   = 0;
		foreach ( $accions as $f ) {
			$total += (int) $f['valor'];
		}
		// A box of things to attend is calm (green) when nothing waits.
		$calmo = array() !== $accions && 0 === $total;
		$clase = 'anpa-ui-card anpa-inicio-caixa anpa-inicio-caixa--' . ( 'full' === ( $caixa['span'] ?? '' ) ? 'full' : 'half' );
		if ( array() !== $accions ) {
			$clase .= $calmo ? ' anpa-ui-card--ok' : ' anpa-ui-card--warn';
		}

		$html  = '<section class="' . esc_attr( $clase ) . '" aria-labelledby="anpa-inicio-' . esc_attr( $id ) . '"><header class="anpa-inicio-cab">';
		$html .= '<h2 id="anpa-inicio-' . esc_attr( $id ) . '">' . esc_html( (string) $caixa['titulo'] ) . '</h2>';
		if ( 'pendentes' === $layout && $total > 0 ) {
			/* translators: %d: things waiting for the junta */
			$html .= '<span class="anpa-ui-badge anpa-ui-badge--warn">' . esc_html( sprintf( __( '%d por atender', 'anpa-socios' ), $total ) ) . '</span>';
		}
		if ( ! empty( $caixa['nota'] ) && is_callable( $caixa['nota'] ) ) {
			$nota = (string) call_user_func( $caixa['nota'] );
			if ( '' !== $nota ) {
				$html .= '<span class="anpa-inicio-nota">' . esc_html( $nota ) . '</span>';
			}
		}
		if ( ! empty( $caixa['ligazon'] ) && is_callable( $caixa['ligazon'] ) ) {
			$l = (array) call_user_func( $caixa['ligazon'] );
			if ( isset( $l[0], $l[1] ) ) {
				$html .= '<a class="anpa-mgmt-btn anpa-mgmt-btn-secondary" href="' . esc_url( (string) $l[1] ) . '">' . esc_html( (string) $l[0] ) . '</a>';
			}
		}
		$html .= '</header><div class="anpa-inicio-corpo">';

		if ( 'cifras' === $layout ) {
			$html .= self::html_cifras( $filas );
		} elseif ( 'estado' === $layout ) {
			$html .= self::html_estado( $filas );
		} else {
			if ( $calmo ) {
				$html .= self::html_calma( 'pendentes' === $layout );
			}
			$html .= self::html_lista( $filas, $calmo, 'pendentes' === $layout );
		}

		return $html . '</div></section>';
	}

	/**
	 * «Nada pendente» state (artboard 06).
	 *
	 * @param  bool $xunta True for the junta box, false for Colaboradores.
	 * @return string
	 */
	private static function html_calma( bool $xunta ): string {
		$texto = $xunta
			? __( 'Non hai altas, baixas, matrículas nin cambios de Lista Gmail por atender.', 'anpa-socios' )
			: __( 'Nada por revisar.', 'anpa-socios' );

		return '<p class="anpa-inicio-calma"><span class="anpa-inicio-visto" aria-hidden="true">✓</span><span><strong>' . esc_html__( 'Nada pendente', 'anpa-socios' ) . '</strong><br>' . esc_html( $texto ) . '</span></p>';
	}

	/**
	 * Rows with a count: the ones to attend (button) and plain figures.
	 *
	 * @param  array<int,array<string,mixed>> $filas  Rows.
	 * @param  bool                           $calmo  Nothing waits: hide the rows to attend.
	 * @param  bool                           $boton  Big count and «Revisar» button (junta box).
	 * @return string
	 */
	private static function html_lista( array $filas, bool $calmo, bool $boton ): string {
		$html = '';
		foreach ( $filas as $f ) {
			if ( $calmo && ! empty( $f['accion'] ) ) {
				continue;
			}
			$n    = (int) ( $f['valor'] ?? 0 );
			$ruta = (string) ( $f['route'] ?? '' );
			$html .= '' === $html ? '<ul class="anpa-inicio-filas">' : '';
			$html .= '<li class="anpa-inicio-fila' . ( $boton ? ' anpa-inicio-fila--grande' : '' ) . '">';
			if ( $boton ) {
				$html .= '<span class="anpa-inicio-n' . ( 0 === $n ? ' anpa-inicio-n--cero' : '' ) . '">' . (int) $n . '</span>';
			}
			$html .= '<span class="anpa-inicio-texto"><strong>' . esc_html( (string) $f['label'] ) . '</strong>';
			if ( '' !== $ruta ) {
				$html .= '<span class="anpa-inicio-ruta">' . esc_html( $ruta ) . '</span>';
			}
			if ( ! empty( $f['estados'] ) ) {
				$html .= self::html_estados_contactos( (array) $f['estados'] );
			}
			$html .= '</span>';
			if ( ! $boton && ! isset( $f['estados'] ) ) {
				$html .= '<span class="anpa-inicio-n' . ( 0 === $n ? ' anpa-inicio-n--cero' : '' ) . '">' . (int) $n . '</span>';
			}
			if ( ! empty( $f['url'] ) && $n > 0 ) {
				$html .= $boton
					? '<a class="anpa-mgmt-btn" href="' . esc_url( (string) $f['url'] ) . '">' . esc_html__( 'Revisar', 'anpa-socios' ) . '</a>'
					: '<a class="anpa-inicio-ver" href="' . esc_url( (string) $f['url'] ) . '">' . esc_html__( 'Ver', 'anpa-socios' ) . '</a>';
			}
			$html .= '</li>';
		}

		return '' === $html ? '' : $html . '</ul>';
	}

	/**
	 * «Contactos de captación»: how many contacts are in each state, every
	 * state listed (the ones with none show 0), each linking to the tab.
	 *
	 * @param  array<int,array{label:string,valor:int,url:string}> $estados States in the tab's order.
	 * @return string
	 */
	private static function html_estados_contactos( array $estados ): string {
		$html = '<ul class="anpa-inicio-estados">';
		foreach ( $estados as $e ) {
			$html .= '<li' . ( 0 === (int) $e['valor'] ? ' class="anpa-inicio-estados--cero"' : '' ) . '><a href="' . esc_url( (string) $e['url'] ) . '">' . esc_html( (string) $e['label'] ) . '</a> <strong>' . (int) $e['valor'] . '</strong></li>';
		}

		return $html . '</ul>';
	}

	/**
	 * The figures, one labelled group after another (1.135.0).
	 *
	 * @param  array<int,array<string,mixed>> $grupos Groups (id, titulo, filas of label/valor).
	 * @return string
	 */
	private static function html_cifras( array $grupos ): string {
		$html = '<div class="anpa-inicio-grupos">';
		foreach ( $grupos as $g ) {
			$html .= '<div class="anpa-inicio-grupo anpa-inicio-grupo--' . esc_attr( sanitize_key( (string) $g['id'] ) ) . '"><h3 class="anpa-inicio-grupo-titulo">' . esc_html( (string) $g['titulo'] ) . '</h3><dl class="anpa-inicio-cifras">';
			foreach ( (array) $g['filas'] as $f ) {
				$html .= '<div><dt>' . esc_html( (string) $f['label'] ) . '</dt><dd>' . esc_html( (string) $f['valor'] ) . '</dd></div>';
			}
			$html .= '</dl></div>';
		}

		return $html . '</div>';
	}

	/**
	 * The system status list.
	 *
	 * @param  array<int,array<string,mixed>> $filas Rows (label, valor, tone, route, url).
	 * @return string
	 */
	private static function html_estado( array $filas ): string {
		$html = '<ul class="anpa-inicio-filas anpa-inicio-estado">';
		foreach ( $filas as $f ) {
			$tono = (string) ( $f['tone'] ?? '' );
			$ruta = (string) ( $f['route'] ?? '' );
			$html .= '<li class="anpa-inicio-fila"><span class="anpa-inicio-texto"><strong>' . esc_html( (string) $f['label'] ) . '</strong>';
			if ( '' !== $ruta ) {
				$html .= '<span class="anpa-inicio-ruta">' . ( ! empty( $f['url'] ) ? '<a href="' . esc_url( (string) $f['url'] ) . '">' . esc_html( $ruta ) . '</a>' : esc_html( $ruta ) ) . '</span>';
			}
			$html .= '</span>';
			if ( 'ok' === $tono || 'aviso' === $tono ) {
				$html .= '<span class="anpa-ui-badge anpa-ui-badge--' . ( 'ok' === $tono ? 'ok' : 'warn' ) . '"><span aria-hidden="true">' . ( 'ok' === $tono ? '✓' : '!' ) . '</span> ' . esc_html( (string) $f['valor'] ) . '</span>';
			} else {
				$html .= '<span class="anpa-inicio-valor">' . esc_html( (string) $f['valor'] ) . '</span>';
			}
			$html .= '</li>';
		}

		return $html . '</ul>';
	}

	// ── Rows: Pendentes da xunta ───────────────────────────────────────

	/**
	 * Admin URL of a section of a plugin page.
	 *
	 * @param  string $paxina  Page key of ANPA_Socios_Admin_Nav::paxina_slug().
	 * @param  string $section Section slug.
	 * @return string
	 */
	private static function url_seccion( string $paxina, string $section ): string {
		return add_query_arg(
			array(
				'page'    => ANPA_Socios_Admin_Nav::paxina_slug( $paxina ),
				'section' => $section,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * What waits for the junta. Counts: Approvals::contas_pendentes()
	 * (socios, matriculas, baixas, baixas_actividades) and
	 * Contactos_Google::cambios_pendentes().
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function filas_pendentes(): array {
		$c         = ANPA_Socios_Admin_Approvals_Handler::contas_pendentes();
		$aprobar   = self::url_seccion( 'xestion', 'aprobacions' );
		$ruta_apro = __( 'Socios → Operacións → Aprobacións', 'anpa-socios' );
		$filas     = array(
			array( 'label' => __( 'Altas de socios por aprobar', 'anpa-socios' ), 'valor' => (int) $c['socios'], 'route' => $ruta_apro, 'url' => $aprobar, 'accion' => true ),
			array( 'label' => __( 'Matrículas fóra de prazo por aprobar', 'anpa-socios' ), 'valor' => (int) $c['matriculas'], 'route' => $ruta_apro, 'url' => $aprobar, 'accion' => true ),
			array( 'label' => __( 'Baixas de socios solicitadas', 'anpa-socios' ), 'valor' => (int) $c['baixas'], 'route' => $ruta_apro, 'url' => $aprobar, 'accion' => true ),
		);
		// No row for a module that is off.
		if ( ANPA_Socios_Extraescolares_Modulo::activo() ) {
			$filas[] = array( 'label' => __( 'Baixas de extraescolares pendentes', 'anpa-socios' ), 'valor' => (int) $c['baixas_actividades'], 'route' => __( 'Extraescolares → Matrículas', 'anpa-socios' ), 'url' => self::url_seccion( 'extraescolares', 'matriculas' ), 'accion' => true );
		}
		$filas[] = array( 'label' => __( 'Cambios por exportar á Lista Gmail', 'anpa-socios' ), 'valor' => (int) ANPA_Socios_Admin_Contactos_Google_Handler::cambios_pendentes(), 'route' => __( 'Socios → Operacións → Lista Gmail', 'anpa-socios' ), 'url' => self::url_seccion( 'xestion', 'lista-gmail' ), 'accion' => true );

		return $filas;
	}

	// ── Rows: Cifras da ANPA ───────────────────────────────────────────

	/**
	 * 1.135.0: figures of the active course in labelled groups. Read from
	 * ANPA_Socios_Cifras_Page::datos() (raw counts: the «menos de 5» rule is
	 * applied only when the public block formats them, never here) and
	 * ANPA_Socios_Cifras::prazas() through datos()['prazas'].
	 *
	 * «Socios» is always there; «Extraescolares» only while that module is on.
	 * A module adds its own group through the filter
	 * `anpa_socios_inicio_cifras_grupos` (the core never names a module class).
	 *
	 * @return array<int,array{id:string,titulo:string,filas:array<int,array<string,mixed>>}>
	 */
	public static function filas_cifras(): array {
		$d      = ANPA_Socios_Cifras_Page::datos();
		$grupos = array(
			array(
				'id'     => 'socios',
				'titulo' => __( 'Socios', 'anpa-socios' ),
				'filas'  => array(
					array( 'label' => __( 'Familias socias', 'anpa-socios' ), 'valor' => self::numero( (int) $d['publicas']['familias'] ) ),
					array( 'label' => __( 'Alumnado', 'anpa-socios' ), 'valor' => self::numero( (int) $d['publicas']['alumnado'] ) ),
				),
			),
		);
		// The whole group goes while the module is off (as the members' Inicio).
		if ( ANPA_Socios_Extraescolares_Modulo::activo() ) {
			$grupos[] = array(
				'id'     => 'extraescolares',
				'titulo' => __( 'Extraescolares', 'anpa-socios' ),
				'filas'  => array(
					array( 'label' => __( 'Inscricións', 'anpa-socios' ), 'valor' => self::numero( (int) $d['publicas']['inscricions'] ) ),
					array( 'label' => __( 'Prazas libres', 'anpa-socios' ), 'valor' => self::numero( (int) $d['prazas']['prazas_libres'] ) ),
					array( 'label' => __( 'Lista de espera', 'anpa-socios' ), 'valor' => self::numero( (int) $d['socios']['espera'] ) ),
				),
			);
		}

		/**
		 * Groups of the «Cifras da ANPA» figures. A module appends its own
		 * (id, titulo, filas of label/valor).
		 *
		 * @param array $grupos Groups.
		 */
		$filtrado = apply_filters( 'anpa_socios_inicio_cifras_grupos', $grupos );

		return is_array( $filtrado ) ? array_values( $filtrado ) : $grupos;
	}

	/**
	 * «Curso 2026/2027» for the header of the figures.
	 *
	 * @return string '' without an active course.
	 */
	public static function nota_cifras(): string {
		$d = ANPA_Socios_Cifras_Page::datos();

		/* translators: %s: school year like "2026/2027" */
		return '' !== (string) $d['curso'] ? sprintf( __( 'Curso %s', 'anpa-socios' ), (string) $d['curso'] ) : '';
	}

	/**
	 * @param  int $n Count.
	 * @return string
	 */
	private static function numero( int $n ): string {
		return number_format( max( 0, $n ), 0, ',', '.' );
	}

	// ── Rows: Estado do sistema ────────────────────────────────────────

	/**
	 * What the status rows read: Modulos::pendentes_obrigatorios(),
	 * Banking_Key::is_configured(), the option of the last backup, the WP
	 * `update_plugins` transient (no remote request) and Modulos::todos().
	 *
	 * @return array{faltan:int,clave:bool,copia_ts:int,nova_version:string,modulos_activos:int,modulos_total:int}
	 */
	private static function datos_estado(): array {
		$todos   = ANPA_Socios_Modulos::todos();
		$activos = 0;
		foreach ( array_keys( $todos ) as $id ) {
			if ( ANPA_Socios_Modulos::activo( (string) $id ) ) {
				++$activos;
			}
		}

		return array(
			'faltan'          => count( ANPA_Socios_Modulos::pendentes_obrigatorios() ),
			'clave'           => ANPA_Socios_Banking_Key::is_configured(),
			'copia_ts'        => (int) get_option( self::OPTION_ULTIMA_COPIA, 0 ),
			'nova_version'    => self::version_nova( get_site_transient( 'update_plugins' ), plugin_basename( ANPA_SOCIOS_PLUGIN_FILE ), ANPA_SOCIOS_VERSION ),
			'modulos_activos' => $activos,
			'modulos_total'   => count( $todos ),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function filas_estado(): array {
		return self::filas_estado_de( self::datos_estado() );
	}

	/**
	 * Status rows from the data (pure).
	 *
	 * @param  array{faltan:int,clave:bool,copia_ts:int,nova_version:string,modulos_activos:int,modulos_total:int} $d Data (datos_estado()).
	 * @return array<int,array<string,mixed>>
	 */
	public static function filas_estado_de( array $d ): array {
		$axustes = admin_url( 'admin.php?page=' . ANPA_Socios_Admin_Nav::paxina_slug( 'settings' ) );
		$copias  = add_query_arg( array( 'tab' => 'seguranza' ), $axustes );
		$filas   = array();

		$faltan = (int) $d['faltan'];
		$filas[] = array(
			'label' => __( 'Configuración obrigatoria', 'anpa-socios' ),
			/* translators: %d: mandatory settings still unset */
			'valor' => $faltan > 0 ? sprintf( _n( 'Faltan %d axuste', 'Faltan %d axustes', $faltan, 'anpa-socios' ), $faltan ) : __( 'Completa', 'anpa-socios' ),
			'tone'  => $faltan > 0 ? 'aviso' : 'ok',
			'route' => __( 'Axustes xerais → Asistente', 'anpa-socios' ),
			'url'   => ANPA_Socios_Asistente_Page::url(),
		);
		$filas[] = array(
			'label' => __( 'Clave bancaria', 'anpa-socios' ),
			'valor' => $d['clave'] ? __( 'Configurada', 'anpa-socios' ) : __( 'Sen configurar', 'anpa-socios' ),
			'tone'  => $d['clave'] ? 'ok' : 'aviso',
			'route' => __( 'Axustes xerais', 'anpa-socios' ),
			'url'   => $axustes,
		);
		$filas[] = array(
			'label' => __( 'Última copia de seguridade', 'anpa-socios' ),
			'valor' => (int) $d['copia_ts'] > 0 ? self::data_copia( (int) $d['copia_ts'] ) : __( 'Aínda non se fixo ningunha', 'anpa-socios' ),
			'route' => __( 'Axustes xerais → Seguridade e copias', 'anpa-socios' ),
			'url'   => $copias,
		);
		$nova    = (string) $d['nova_version'];
		$filas[] = array(
			'label' => __( 'Actualización do plugin', 'anpa-socios' ),
			/* translators: %s: version like 1.134.0 */
			'valor' => '' !== $nova ? sprintf( __( 'Dispoñible %s', 'anpa-socios' ), $nova ) : __( 'Ao día', 'anpa-socios' ),
			'tone'  => '' !== $nova ? 'aviso' : 'ok',
			'route' => __( 'Plugins', 'anpa-socios' ),
			'url'   => admin_url( 'plugins.php' ),
		);
		$filas[] = array(
			'label' => __( 'Módulos activos', 'anpa-socios' ),
			/* translators: 1: modules on, 2: all modules */
			'valor' => sprintf( __( '%1$d de %2$d', 'anpa-socios' ), (int) $d['modulos_activos'], (int) $d['modulos_total'] ),
			'route' => __( 'Axustes xerais → Módulos', 'anpa-socios' ),
			'url'   => ANPA_Socios_Modulos::url_modulos(),
		);

		return $filas;
	}

	/**
	 * «dd/mm/aaaa hh:mm» in the site timezone.
	 *
	 * @param  int $ts Timestamp.
	 * @return string
	 */
	public static function data_copia( int $ts ): string {
		return wp_date( 'd/m/Y H:i', $ts );
	}

	/**
	 * The version WordPress offers for this plugin, from the `update_plugins`
	 * transient it already holds.
	 *
	 * @param  mixed  $transient `get_site_transient( 'update_plugins' )`.
	 * @param  string $basename  Plugin basename.
	 * @param  string $actual    Installed version.
	 * @return string The newer version, '' when up to date or unknown.
	 */
	public static function version_nova( $transient, string $basename, string $actual ): string {
		$resposta = is_object( $transient ) && isset( $transient->response ) && is_array( $transient->response ) ? $transient->response : array();
		$nova     = isset( $resposta[ $basename ]->new_version ) ? (string) $resposta[ $basename ]->new_version : '';

		return '' !== $nova && version_compare( $nova, $actual, '>' ) ? $nova : '';
	}
}
