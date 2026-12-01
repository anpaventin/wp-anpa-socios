<?php
/**
 * FROZEN copy of the collaborators' email builders as they were in 1.113.0
 * (git 4171a45), before they became templates in 1.114.0 «plantillas paso 3».
 * Only the data sources (DB rows, the access page, the next batch, the
 * course dates) became parameters; the strings and the HTML are verbatim.
 * Do not change it: the snapshot tests compare the new templates with it
 * byte for byte.
 *
 * Each method returns array( subject before decoding, HTML body ).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

final class ANPA_Test_Colab_Correos_1113 {

	// ── class-anpa-socios-colab-captacion.php ─────────────────────────

	public static function avisar_xa_colaborador( string $url ): array {
		$html = '<h2>' . esc_html__( 'Xa es establecemento colaborador', 'anpa-socios' ) . '</h2>'
			. '<p>' . esc_html__( 'Alguén enviou unha solicitude para ser establecemento colaborador con este correo, pero este correo xa é dun establecemento colaborador. Non fai falta facer nada máis.', 'anpa-socios' ) . '</p>';
		if ( '' !== $url ) {
			$html .= '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Entrar no panel do teu establecemento', 'anpa-socios' ) . '</a></p>';
		}
		/* translators: %s: contact email */
		$html .= '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		/* translators: %s: association name */
		return array( sprintf( __( 'Xa es establecemento colaborador — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html );
	}

	public static function avisar_solicitante_recibida( array $s ): array {
		$titulo = __( 'Recibimos a túa solicitude', 'anpa-socios' );
		$html   = '<h2>' . esc_html( $titulo ) . '</h2>'
			/* translators: %s: business name */
			. '<p>' . esc_html( sprintf( __( 'Grazas! A solicitude de %s para ser establecemento colaborador xa está na xunta directiva. Revisarémola e responderémosche por correo.', 'anpa-socios' ), (string) $s['nome'] ) ) . '</p>'
			/* translators: %d: agreement version */
			. '<p>' . esc_html( sprintf( __( 'Aceptaches a versión %d do acordo de colaboración.', 'anpa-socios' ), (int) $s['acordo_version'] ) ) . '</p>'
			/* translators: %s: contact email */
			. '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	public static function avisar_resolucion( array $s, bool $correccions, string $motivo ): array {
		if ( $correccions ) {
			$titulo = __( 'A túa solicitude precisa algunha corrección', 'anpa-socios' );
			$texto  = __( 'A xunta directiva revisou a túa solicitude para ser establecemento colaborador e precisa que corrixas ou completes algún dato. Responde a este correo coas correccións e actualizarémola.', 'anpa-socios' );
		} else {
			$titulo = __( 'A túa solicitude non se aprobou', 'anpa-socios' );
			$texto  = __( 'A xunta directiva revisou a túa solicitude para ser establecemento colaborador e, polo momento, non a aprobou.', 'anpa-socios' );
		}
		$html = '<h2>' . esc_html( $titulo ) . '</h2>';
		if ( ! $correccions && '' !== $motivo ) {
			// 1.109.0: the junta's message (the standard one, edited) is the whole body.
			foreach ( preg_split( '/\n{2,}/', $motivo ) as $p ) {
				$html .= '<p>' . nl2br( esc_html( $p ) ) . '</p>';
			}
			return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
		}
		$html .= '<p>' . esc_html( $texto ) . '</p>';
		if ( '' !== $motivo ) {
			/* translators: %s: reason */
			$html .= '<p>' . esc_html( sprintf( __( 'Motivo: %s', 'anpa-socios' ), $motivo ) ) . '</p>';
		}
		/* translators: %s: contact email */
		$html .= '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	public static function avisar_benvida( array $s, string $url ): array {
		$titulo = __( 'Benvida á rede de establecementos colaboradores', 'anpa-socios' );
		$html   = '<h2>' . esc_html( $titulo ) . '</h2>'
			/* translators: %s: business name */
			. '<p>' . esc_html( sprintf( ! empty( $s['id'] ) ? __( 'A xunta directiva aprobou a solicitude de %s. Xa es establecemento colaborador.', 'anpa-socios' ) : __( 'A xunta directiva deu de alta a %s na rede. Xa es establecemento colaborador.', 'anpa-socios' ), (string) $s['nome'] ) ) . '</p>'
			. '<h3>' . esc_html__( '1. Entra no teu panel', 'anpa-socios' ) . '</h3>'
			/* translators: %s: shop email */
			. '<p>' . esc_html( sprintf( __( 'Entra co correo %s: cada vez enviámosche un código para entrar, sen contrasinais.', 'anpa-socios' ), (string) $s['email'] ) ) . '</p>';
		if ( '' !== $url ) {
			$html .= '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Entrar no panel do establecemento', 'anpa-socios' ) . '</a></p>';
		}
		$html .= '<h3>' . esc_html__( '2. Crea a túa vantaxe', 'anpa-socios' ) . '</h3>'
			. '<p>' . esc_html__( 'O primeiro paso é crear no panel a vantaxe que ofreces ás familias socias. A xunta revisaraa e, cando estea aprobada, aparecerá na web. No panel tamén podes engadir o logo do teu establecemento.', 'anpa-socios' ) . '</p>';
		if ( '' !== (string) $s['vantaxe'] ) {
			/* translators: %s: what the shop proposed to offer */
			$html .= '<p>' . esc_html( sprintf( __( 'Na solicitude propuxeches: «%s».', 'anpa-socios' ), (string) $s['vantaxe'] ) ) . '</p>';
		}
		$html .= '<h3>' . esc_html__( '3. Como se comproba o carné', 'anpa-socios' ) . '</h3>'
			. '<p>' . esc_html__( 'Cada familia socia ten un carné cun QR. Escanéao co teu móbil: a web dirache se é dunha familia socia e que vantaxes lle quedan no teu establecemento.', 'anpa-socios' ) . '</p>'
			. '<p>' . esc_html__( 'O QR de caixa que tes no panel é privado: é a clave do teu establecemento. Non o publiques nin o compartas fóra do teu persoal.', 'anpa-socios' ) . '</p>'
			/* translators: %s: contact email */
			. '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	// ── class-anpa-socios-colab-service.php ───────────────────────────

	public static function reactivar_comercio( bool $ligazon ): array {
		$titulo = $ligazon ? __( 'Grazas por volver á Rede de Colaboradores', 'anpa-socios' ) : __( 'O teu comercio volve estar na Rede de Colaboradores', 'anpa-socios' );
		$texto  = $ligazon
			? __( 'O teu comercio volve estar na Rede de Colaboradores. Podes entrar no teu panel coma sempre para revisar os teus datos e publicar as vantaxes para as familias socias.', 'anpa-socios' )
			: __( 'A xunta directiva activou de novo o teu comercio. Podes entrar no teu panel coma sempre e as túas vantaxes volven estar dispoñibles para as familias socias.', 'anpa-socios' );
		$html   = '<h2>' . esc_html( $titulo ) . '</h2>'
			. '<p>' . esc_html( $texto ) . '</p>'
			/* translators: %s: contact email */
			. '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	public static function avisar_comercio_edicion( array $r ): array {
		$titulo = __( 'A xunta actualizou unha oferta túa', 'anpa-socios' );
		/* translators: %s: offer title */
		$html = '<h2>' . esc_html( $titulo ) . '</h2><p>' . esc_html( sprintf( __( 'A xunta directiva revisou e actualizou a oferta «%s», que queda aprobada. Podes ver como quedou no teu panel; se algo non é correcto, cámbiaa alí ou retíraa.', 'anpa-socios' ), (string) $r['titulo'] ) ) . '</p>';
		/* translators: %s: contact email */
		$html .= '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	public static function avisar_comercio_proposta( bool $aprobar, string $motivo ): array {
		$titulo = $aprobar ? __( 'Os datos do teu comercio están aprobados', 'anpa-socios' ) : __( 'Os datos do teu comercio non se aprobaron', 'anpa-socios' );
		$texto  = $aprobar
			? __( 'A xunta directiva aprobou os datos e o logo que enviaches. Xa son os que ven as familias.', 'anpa-socios' )
			: __( 'A xunta directiva revisou os datos que enviaches e non os aprobou. Podes corrixilos e envialos de novo desde o teu panel.', 'anpa-socios' );
		$html   = '<h2>' . esc_html( $titulo ) . '</h2><p>' . esc_html( $texto ) . '</p>';
		if ( '' !== $motivo ) {
			/* translators: %s: reason */
			$html .= '<p>' . esc_html( sprintf( __( 'Motivo: %s', 'anpa-socios' ), $motivo ) ) . '</p>';
		}
		/* translators: %s: contact email */
		$html .= '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	/** $lote = what self::texto_lote( self::seguinte_lote( time() ) ) returned. */
	public static function avisar_comercio_resolucion( array $r, string $estado, string $motivo, string $lote ): array {
		if ( ANPA_Socios_Colab::APROBADA === $estado ) {
			$titulo = __( 'A túa oferta está aprobada', 'anpa-socios' );
			/* translators: 1: offer title, 2: when it is announced («Anunciarase na web o xoves 3 ás 16:00») */
			$texto = sprintf( __( 'A oferta «%1$s» está aprobada e xa está en vigor para as familias socias. %2$s.', 'anpa-socios' ), (string) $r['titulo'], $lote );
		} elseif ( ANPA_Socios_Colab::REXEITADA === $estado ) {
			$titulo = __( 'A túa oferta non se publicou', 'anpa-socios' );
			/* translators: %s: offer title */
			$texto = sprintf( __( 'A xunta directiva revisou a oferta «%s» e non a aprobou. Podes corrixila e enviala de novo desde o teu panel.', 'anpa-socios' ), (string) $r['titulo'] );
		} else {
			$titulo = __( 'A túa oferta foi retirada', 'anpa-socios' );
			/* translators: %s: offer title */
			$texto = sprintf( __( 'A xunta directiva retirou a oferta «%s» da web.', 'anpa-socios' ), (string) $r['titulo'] );
		}
		$html = '<h2>' . esc_html( $titulo ) . '</h2><p>' . esc_html( $texto ) . '</p>';
		if ( '' !== $motivo ) {
			/* translators: %s: reason */
			$html .= '<p>' . esc_html( sprintf( __( 'Motivo: %s', 'anpa-socios' ), $motivo ) ) . '</p>';
		}
		/* translators: %s: contact email */
		$html .= '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	public static function avisar_comercio_baixa( array $c, string $tipo, string $motivo, string $texto ): array {
		/* translators: %s: contact email */
		$volver = sprintf( __( 'Se queres volver á Rede de Colaboradores, escribe á ANPA a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() );
		if ( 'xunta' === $tipo ) {
			$titulo = __( 'A ANPA rematou a colaboración co teu comercio', 'anpa-socios' );
			$html   = '<h2>' . esc_html( $titulo ) . '</h2>'
				. '<p>' . esc_html__( 'A xunta directiva da ANPA decidiu rematar a colaboración co teu comercio na Rede de Colaboradores. Desde agora as túas vantaxes xa non están dispoñibles para as familias socias e o panel do comercio queda pechado.', 'anpa-socios' ) . '</p>';
			$label  = (string) ( ANPA_Socios_Colab::motivos_baixa()[ $motivo ] ?? '' );
			if ( '' !== $label ) {
				/* translators: %s: reason */
				$html .= '<p>' . esc_html( sprintf( __( 'Motivo: %s', 'anpa-socios' ), $label ) ) . '</p>';
			}
			if ( '' !== $texto ) {
				$html .= '<p>' . esc_html( $texto ) . '</p>';
			}
			/* translators: %s: contact email */
			$html .= '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		} elseif ( 'propia' === $tipo ) {
			$titulo = __( 'O teu comercio deixou a Rede de Colaboradores', 'anpa-socios' );
			$html   = '<h2>' . esc_html( $titulo ) . '</h2>'
				. '<p>' . esc_html__( 'Confirmamos que o teu comercio xa non está na Rede de Colaboradores: as túas vantaxes deixaron de estar dispoñibles para as familias socias e o panel do comercio queda pechado. Grazas pola túa colaboración.', 'anpa-socios' ) . '</p>'
				. '<p>' . esc_html( $volver ) . '</p>';
		} else {
			$titulo = __( 'Rematou a colaboración do teu comercio', 'anpa-socios' );
			$ata    = ANPA_Socios_Colab::data( (string) ( $c['colabora_ata'] ?? '' ) );
			$texto  = '' !== $ata
				/* translators: %s: last day of the collaboration (d/m/Y) */
				? sprintf( __( 'A colaboración do teu comercio coa Rede de Colaboradores tiña como último día o %s e xa rematou. As túas vantaxes deixaron de estar dispoñibles para as familias socias. Grazas pola túa colaboración.', 'anpa-socios' ), substr( $ata, 8, 2 ) . '/' . substr( $ata, 5, 2 ) . '/' . substr( $ata, 0, 4 ) )
				: __( 'A colaboración do teu comercio coa Rede de Colaboradores rematou. As túas vantaxes deixaron de estar dispoñibles para as familias socias. Grazas pola túa colaboración.', 'anpa-socios' );
			$html   = '<h2>' . esc_html( $titulo ) . '</h2><p>' . esc_html( $texto ) . '</p><p>' . esc_html( $volver ) . '</p>';
		}
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	// ── class-anpa-socios-colab-curso.php ─────────────────────────────

	public static function asunto( string $tipo, string $curso ): string {
		return 'volver' === $tipo
			/* translators: 1: school year, 2: association name */
			? sprintf( __( 'Novo curso %1$s: volve á Rede de Colaboradores — %2$s', 'anpa-socios' ), $curso, ANPA_Socios_Config::association_name() )
			/* translators: 1: school year, 2: association name */
			: sprintf( __( 'Comeza o curso escolar %1$s — %2$s', 'anpa-socios' ), $curso, ANPA_Socios_Config::association_name() );
	}

	private static function parrafo_curso( string $curso, string $inicio ): string {
		/* translators: %s: school year */
		$t  = sprintf( __( 'Xa comezou o curso escolar %s na ANPA.', 'anpa-socios' ), $curso );
		$dm = ANPA_Socios_Colab::dia_mes( $inicio );
		if ( '' !== $dm ) {
			/* translators: %s: day and month («1 de outubro») */
			$t .= ' ' . sprintf( __( 'As actividades extraescolares comezan o %s.', 'anpa-socios' ), $dm );
		}

		return '<p>' . esc_html( $t ) . '</p>';
	}

	private static function boton( string $url, string $texto ): string {
		return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:12px 22px;background:#1d6b3a;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold">' . esc_html( $texto ) . '</a></p>';
	}

	public static function html_activo( array $c, array $vantaxes, string $curso, string $inicio, string $panel ): string {
		/* translators: %s: school year */
		$h  = '<h2>' . esc_html( sprintf( __( 'Comeza o curso escolar %s', 'anpa-socios' ), $curso ) ) . '</h2>';
		/* translators: %s: shop name */
		$h .= '<p>' . esc_html( sprintf( __( 'Ola, %s:', 'anpa-socios' ), (string) ( $c['nome'] ?? '' ) ) ) . '</p>';
		$h .= self::parrafo_curso( $curso, $inicio );
		$h .= '<p>' . esc_html__( 'O teu establecemento segue na Rede de Colaboradores da ANPA. Grazas por seguir connosco!', 'anpa-socios' ) . '</p>';
		if ( array() !== $vantaxes ) {
			$h .= '<p>' . esc_html__( 'Estas son as vantaxes que tes en vigor para as familias socias:', 'anpa-socios' ) . '</p><ul>';
			foreach ( $vantaxes as $v ) {
				$etq = (string) ( $v['desconto'] ?? '' );
				$h  .= '<li><strong>' . esc_html( (string) ( $v['titulo'] ?? '' ) ) . '</strong>' . ( '' !== $etq ? ' — ' . esc_html( $etq ) : '' ) . '</li>';
			}
			$h .= '</ul>';
		} else {
			$h .= '<p>' . esc_html__( 'Agora mesmo non tes ningunha vantaxe en vigor.', 'anpa-socios' ) . '</p>';
		}
		$h .= '<p>' . esc_html__( 'Podes crear vantaxes novas agora ou preparalas para as próximas campañas (Nadal, Entroido, final de curso…) desde o teu panel.', 'anpa-socios' ) . '</p>';
		$h .= '<p>' . esc_html__( 'Lembra amosar no teu establecemento que es colaborador da ANPA co distintivo ou o cartel «Establecemento colaborador»: así as familias saben que poden aproveitar as túas vantaxes e anímanse a participar.', 'anpa-socios' ) . '</p>';
		$ata = ANPA_Socios_Colab::data( (string) ( $c['colabora_ata'] ?? '' ) );
		if ( '' !== $ata ) {
			/* translators: %s: last day of the collaboration (d/m/Y) */
			$h .= '<p>' . esc_html( sprintf( __( 'Colaboras coa Rede ata o %s. Se queres, podes cambiar esta data no teu panel.', 'anpa-socios' ), substr( $ata, 8, 2 ) . '/' . substr( $ata, 5, 2 ) . '/' . substr( $ata, 0, 4 ) ) ) . '</p>';
		}
		if ( '' !== $panel ) {
			$h .= self::boton( $panel, __( 'Ir ao meu panel', 'anpa-socios' ) );
		}
		$h .= '<p style="font-size:12px;color:#646970">' . esc_html__( 'Se non queres seguir recibindo estes correos ou queres deixar de colaborar, podes facelo na área de colaboradores.', 'anpa-socios' );
		if ( '' !== $panel ) {
			$h .= ' <a href="' . esc_url( $panel ) . '">' . esc_html__( 'Área de colaboradores', 'anpa-socios' ) . '</a>';
		}

		return $h . '</p>';
	}

	public static function html_volver( array $c, string $curso, string $inicio, string $volver, string $sen, bool $acordo, int $dias ): string {
		$h  = '<h2>' . esc_html__( 'Comeza un novo curso escolar', 'anpa-socios' ) . '</h2>';
		/* translators: %s: shop name */
		$h .= '<p>' . esc_html( sprintf( __( 'Ola, %s:', 'anpa-socios' ), (string) ( $c['nome'] ?? '' ) ) ) . '</p>';
		$h .= self::parrafo_curso( $curso, $inicio );
		$h .= '<p>' . esc_html__( 'O teu establecemento formou parte da Rede de Colaboradores da ANPA e gustaríanos contar de novo contigo: as familias socias aproveitan as vantaxes dos establecementos colaboradores, e o teu volvería aparecer no directorio da web.', 'anpa-socios' ) . '</p>';
		$h .= '<p>' . esc_html__( 'Se queres volver colaborar, só tes que premer o botón. O teu panel volverá estar aberto para que revises os teus datos e publiques as túas vantaxes.', 'anpa-socios' ) . '</p>';
		if ( $acordo ) {
			$h .= '<p>' . esc_html__( 'Ao volver, aceptas o acordo de colaboración vixente da Rede de Colaboradores.', 'anpa-socios' ) . '</p>';
		}
		if ( '' !== $volver ) {
			$h .= self::boton( $volver, __( 'Quero volver colaborar', 'anpa-socios' ) );
			/* translators: %d: days */
			$h .= '<p>' . esc_html( sprintf( __( 'A ligazón vale durante %d días e só se pode usar unha vez.', 'anpa-socios' ), $dias ) ) . '</p>';
		}
		/* translators: %s: contact email */
		$h .= '<p>' . esc_html( sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) ) . '</p>';
		if ( '' !== $sen ) {
			$h .= '<p style="font-size:12px;color:#646970"><a href="' . esc_url( $sen ) . '">' . esc_html__( 'Non quero recibir máis este correo', 'anpa-socios' ) . '</a></p>';
		}

		return $h;
	}

	// ── class-anpa-socios-colab-publicacion.php ───────────────────────

	/** correo_html(): the subject was $cal['titulo']. */
	public static function correo_html( array $grupos, array $cal, int $ano, string $tele, string $area ): array {
		return array( (string) $cal['titulo'], '<h1 style="font-size:22px">' . esc_html( (string) $cal['titulo'] ) . '</h1>' . self::contido_html( $grupos, $cal, $ano, $tele, true, $area ) );
	}

	public static function contido_html( array $grupos, array $cal, int $ano, string $telegram, bool $correo, string $area_url ): string {
		$h = '<p>' . esc_html( (string) ( $cal['intro'] ?? '' ) ) . '</p>';
		foreach ( $grupos as $g ) {
			$c       = (array) ( $g['comercio'] ?? array() );
			$nome    = (string) ( $c['nome'] ?? '' );
			$logo    = ANPA_Socios_Colab_Publicacion::url_segura( (string) ( $c['logo_url'] ?? '' ) );
			$web     = ANPA_Socios_Colab_Publicacion::url_segura( (string) ( $c['url_web'] ?? '' ) );
			$enderezo = trim( (string) ( $c['enderezo'] ?? '' ) );

			$h .= '<div class="anpa-colab-pub-comercio" style="border-top:2px solid #e5e5e5;margin-top:24px;padding-top:12px">';
			$h .= '<h2 style="font-size:20px;margin:0 0 6px">';
			if ( '' !== $logo ) {
				$h .= '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $nome ) . '" width="48" height="48" style="width:48px;height:48px;object-fit:contain;vertical-align:middle;margin-right:8px"> ';
			}
			$h .= esc_html( $nome ) . '</h2>';
			$datos = array();
			if ( '' !== $enderezo ) {
				$datos[] = esc_html( $enderezo );
			}
			if ( '' !== $web ) {
				$datos[] = '<a href="' . esc_url( $web ) . '" rel="noopener">' . esc_html__( 'Páxina web', 'anpa-socios' ) . '</a>';
			}
			if ( array() !== $datos ) {
				$h .= '<p style="margin:0 0 10px;color:#555">' . implode( ' · ', $datos ) . '</p>';
			}

			foreach ( (array) ( $g['ofertas'] ?? array() ) as $o ) {
				$o      = (array) $o;
				$titulo = (string) ( $o['titulo'] ?? '' );
				$imaxe  = ANPA_Socios_Colab_Publicacion::url_segura( (string) ( $o['imaxe_url'] ?? '' ) );
				$imaxe  = '' !== $imaxe ? $imaxe : $logo;
				$desc   = trim( (string) ( $o['descricion'] ?? '' ) );
				$cond   = trim( (string) ( $o['condicions'] ?? '' ) );
				$usos   = isset( $o['usos_familia'] ) ? (int) $o['usos_familia'] : 1;
				$per    = 'dia' === (string) ( $o['usos_periodo'] ?? 'total' ) ? 'dia' : 'total';

				$h .= '<div class="anpa-colab-pub-oferta" style="margin:12px 0;padding:12px;border:1px solid #e5e5e5;border-radius:8px">';
				if ( '' !== $imaxe ) {
					$h .= '<p style="margin:0 0 8px"><img src="' . esc_url( $imaxe ) . '" alt="' . esc_attr( $titulo ) . '" width="120" style="max-width:120px;height:auto"></p>';
				}
				$h .= '<h3 style="font-size:17px;margin:0 0 4px">' . esc_html( $titulo ) . '</h3>';
				$h .= '<p style="margin:0 0 6px"><strong>' . esc_html( (string) ( $o['desconto'] ?? '' ) ) . '</strong></p>';
				if ( '' !== $desc ) {
					$h .= '<p style="margin:0 0 6px">' . nl2br( esc_html( $desc ), false ) . '</p>';
				}
				if ( '' !== $cond ) {
					$h .= '<p style="margin:0 0 6px"><em>' . esc_html__( 'Condicións:', 'anpa-socios' ) . '</em> ' . esc_html( $cond ) . '</p>';
				}
				$h .= '<ul style="margin:0;padding-left:20px">';
				$h .= '<li>' . esc_html( ANPA_Socios_Colab_Calendario::vixencia( (string) ( $o['valida_ata'] ?? '' ), $ano ) ) . '</li>';
				$h .= '<li>' . ( ! empty( $o['acumulable'] ) ? esc_html__( 'Acumulable con outras ofertas', 'anpa-socios' ) : esc_html__( 'Non acumulable con outras ofertas', 'anpa-socios' ) ) . '</li>';
				$h .= '<li>' . esc_html( ANPA_Socios_Colab_Calendario::usos_texto( $usos, $per ) ) . '</li>';
				$h .= '</ul></div>';
			}
			$h .= '</div>';
		}

		$peche = esc_html__( 'Estas ofertas son exclusivas para as familias socias da ANPA: para usalas, amosa o carné de socio/a no establecemento.', 'anpa-socios' );
		if ( '' !== $telegram ) {
			$peche .= ' ' . esc_html__( 'Únete á canle de Telegram da ANPA para non perder ningunha oferta:', 'anpa-socios' ) . ' <a href="' . esc_url( $telegram ) . '" rel="noopener">' . esc_html( $telegram ) . '</a>';
		}
		$h .= '<p style="margin-top:24px">' . $peche . '</p>';

		if ( $correo ) {
			$baixa = esc_html__( 'Se non queres recibir este correo coas vantaxes dos colaboradores, podes desactivalo na área de socios, en «O meu carné de socio/a».', 'anpa-socios' );
			$area  = ANPA_Socios_Colab_Publicacion::url_segura( $area_url );
			if ( '' !== $area ) {
				$baixa .= ' <a href="' . esc_url( $area ) . '">' . esc_html__( 'Ir á área de socios', 'anpa-socios' ) . '</a>';
			}
			$h .= '<p style="font-size:13px;color:#666">' . $baixa . '</p>';
		}
		return $h;
	}
}
