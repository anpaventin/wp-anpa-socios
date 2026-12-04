<?php
/**
 * 1.114.0 (plantillas, paso 3): the emails of the collaborators network as
 * editable templates (Axustes xerais → Correos e avisos → Plantillas dos
 * correos, group «Colaboradores»).
 *
 * The module contributes them through `anpa_socios_plantillas`
 * (ANPA_Socios_Plantillas_Modulos): they are listed, editable and sent from
 * the store only while the module is on. Their default texts reproduce the
 * emails the module sent until 1.113.0 byte for byte (the snapshot tests
 * render the old builders and these templates with the same values).
 *
 * What changes from one email to the next is a variable. Two kinds:
 * - text variables (shop name, offer title, a reason…), escaped by the
 *   renderer;
 * - «…_html» blocks the code builds and escapes itself (a link that only
 *   exists when the access page is set, the list of offers, the buttons of
 *   the start-of-course email). They are inserted as they are.
 * An optional sentence is a text variable alone in its paragraph: when it
 * is empty the paragraph is dropped (as the old builders did not write it).
 *
 * Left fixed (not templates): the junta's notices of the module (they also
 * go to Telegram, whose copy only carries a fixed title and a line without
 * names), and the code that confirms the address of a new application
 * («Quero colaborar»), which, like the access codes and the till QR of a
 * shop, is a key. The code to enter a shop's panel is the audience
 * `colab` of the code email (verification_code_colab), contributed here.
 *
 * @since   1.114.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Templates of the collaborators network.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Colab_Plantillas {

	/** Module id (ANPA_Socios_Colab_Modulo::ID). */
	const MODULO = 'colaboradores';

	/**
	 * `anpa_socios_plantillas`: adds the network's templates (on or off: the
	 * seam shows them only while the module is on).
	 *
	 * @param  mixed $plantillas Contributions so far.
	 * @return array<string,array<string,mixed>>
	 */
	public static function engadir( $plantillas ): array {
		$plantillas = is_array( $plantillas ) ? $plantillas : array();
		foreach ( self::definicions() as $id => $def ) {
			if ( ! isset( $plantillas[ $id ] ) ) {
				$plantillas[ $id ] = $def;
			}
		}
		return $plantillas;
	}

	/**
	 * Every template of the module, in the order of the process.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function definicions(): array {
		$grupo  = __( 'Colaboradores', 'anpa-socios' );
		$dubida = '<p>' . __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ) . '</p>';
		$dubida_t = __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' );
		$volver = '<p>' . __( 'Se queres volver á Rede de Colaboradores, escribe á ANPA a %s.', 'anpa-socios' ) . '</p>';
		$volver_t = __( 'Se queres volver á Rede de Colaboradores, escribe á ANPA a %s.', 'anpa-socios' );
		$a_quen = __( 'O establecemento, no seu correo.', 'anpa-socios' );
		$soli   = __( 'Quen fixo a solicitude, no correo que escribiu.', 'anpa-socios' );
		$c      = self::comuns();

		$d = array();

		// ── Code to enter a shop's panel (audience «colab» of the code email) ──
		$d['verification_code_colab'] = array(
			'subject'       => array( __( 'O código para entrar no panel do teu establecemento — %s', 'anpa-socios' ), array( 'association_name' ) ),
			'html'          => array(
				'<p>' . __( 'Ola:', 'anpa-socios' ) . '</p>'
				. '<p>' . __( 'Pediches entrar no panel do teu establecemento na Rede de Colaboradores de %s. Este é o código:', 'anpa-socios' ) . '</p>'
				. '<p><strong>%s</strong></p>'
				. '<p>' . __( 'Escríbeo na páxina onde o pediches. Caduca en 15 minutos.', 'anpa-socios' ) . '</p>'
				. '%s'
				. '<p>' . __( 'Se non o pediches, ignora este correo: sen o código ninguén pode entrar.', 'anpa-socios' ) . '</p>',
				array( 'association_name', 'codigo', 'enlace_html' ),
			),
			'text'          => array(
				__( 'Ola:', 'anpa-socios' ) . "\n\n" . __( 'Pediches entrar no panel do teu establecemento na Rede de Colaboradores de %s. Este é o código: %s', 'anpa-socios' ) . "\n\n" . __( 'Escríbeo na páxina onde o pediches. Caduca en 15 minutos.', 'anpa-socios' ),
				array( 'association_name', 'codigo' ),
			),
			'titulo'        => __( 'Código para entrar no panel do establecemento', 'anpa-socios' ),
			'cando'         => __( 'Cada vez que un establecemento colaborador pide un código para entrar no seu panel.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'O código de seis cifras para entrar no panel, que caduca aos 15 minutos.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'codigo' ) ),
		);

		// ── «Quero colaborar» ────────────────────────────────────────────
		$d['colab_xa_colaborador'] = array(
			'subject'       => array( __( 'Xa es establecemento colaborador — %s', 'anpa-socios' ), array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Xa es establecemento colaborador', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'Alguén enviou unha solicitude para ser establecemento colaborador con este correo, pero este correo xa é dun establecemento colaborador. Non fai falta facer nada máis.', 'anpa-socios' ) . '</p>'
				. '%s' . $dubida,
				array( 'panel_html', 'contact_email' ),
			),
			'text'          => array( __( 'Este correo xa é dun establecemento colaborador. Non fai falta facer nada máis.', 'anpa-socios' ) . "\n\n%s\n\n" . $dubida_t, array( 'panel_html', 'contact_email' ) ),
			'titulo'        => __( 'Solicitude dun establecemento que xa colabora', 'anpa-socios' ),
			'cando'         => __( 'Cando no formulario «Quero colaborar» se escribe o correo dun establecemento que xa está na Rede.', 'anpa-socios' ),
			'destinatarios' => __( 'Ese correo (o do establecemento).', 'anpa-socios' ),
			'descricion'    => __( 'Avisa de que xa é colaborador e leva a ligazón ao seu panel.', 'anpa-socios' ),
		);
		// 1.119.0: no version number for the shop («Aceptaches o acordo de
		// colaboración»); the agreement goes attached as a PDF. The variables
		// keep their order (a template the junta edited still renders), so the
		// text takes them by position (%1$s, %3$s). A template nobody edited
		// takes the new text by itself; an edited one stays as it is.
		$grazas = str_replace( '%s', '%1$s', __( 'Grazas! A solicitude de %s para ser establecemento colaborador xa está na xunta directiva. Revisarémola e responderémosche por correo.', 'anpa-socios' ) );
		$d['colab_solicitude_recibida'] = array(
			'subject'       => array( __( 'Recibimos a túa solicitude', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Recibimos a túa solicitude', 'anpa-socios' ) . '</h2>'
				. '<p>' . $grazas . '</p>'
				. '<p>' . __( 'Aceptaches o acordo de colaboración.', 'anpa-socios' ) . '</p>'
				. str_replace( '%s', '%3$s', $dubida ),
				array( 'comercio', 'acordo_version', 'contact_email' ),
			),
			'text'          => array(
				$grazas . "\n\n" . __( 'Aceptaches o acordo de colaboración.', 'anpa-socios' ) . "\n\n" . str_replace( '%s', '%3$s', $dubida_t ),
				array( 'comercio', 'acordo_version', 'contact_email' ),
			),
			'titulo'        => __( 'Solicitude para colaborar recibida', 'anpa-socios' ),
			'cando'         => __( 'Cando un establecemento confirma co código a súa solicitude de «Quero colaborar».', 'anpa-socios' ),
			'destinatarios' => $soli,
			'descricion'    => __( 'Confirma que a solicitude chegou á xunta e leva adxunto, en PDF, o acordo que aceptou.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'comercio' ) ),
		);
		$d['colab_solicitude_correccions'] = array(
			'subject'       => array( __( 'A túa solicitude precisa algunha corrección', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'A túa solicitude precisa algunha corrección', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva revisou a túa solicitude para ser establecemento colaborador e precisa que corrixas ou completes algún dato. Responde a este correo coas correccións e actualizarémola.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>' . $dubida,
				array( 'motivo_frase', 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva revisou a túa solicitude para ser establecemento colaborador e precisa que corrixas ou completes algún dato. Responde a este correo coas correccións e actualizarémola.', 'anpa-socios' ) . "\n\n%s\n\n" . $dubida_t, array( 'motivo_frase', 'contact_email' ) ),
			'titulo'        => __( 'Solicitude para colaborar: faltan datos', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta pide correccións nunha solicitude en Colaboradores → Captación.', 'anpa-socios' ),
			'destinatarios' => $soli,
			'descricion'    => __( 'Pide que corrixa ou complete a solicitude, co motivo que escribiu a xunta.', 'anpa-socios' ),
		);
		$d['colab_solicitude_rexeitada'] = array(
			'subject'       => array( __( 'A túa solicitude non se aprobou', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'A túa solicitude non se aprobou', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva revisou a túa solicitude para ser establecemento colaborador e, polo momento, non a aprobou.', 'anpa-socios' ) . '</p>'
				. $dubida,
				array( 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva revisou a túa solicitude para ser establecemento colaborador e, polo momento, non a aprobou.', 'anpa-socios' ) . "\n\n" . $dubida_t, array( 'contact_email' ) ),
			'titulo'        => __( 'Solicitude para colaborar non aprobada', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta rexeita unha solicitude sen escribir ningunha mensaxe.', 'anpa-socios' ),
			'destinatarios' => $soli,
			'descricion'    => __( 'Di que a solicitude non se aprobou polo momento.', 'anpa-socios' ),
		);
		$d['colab_solicitude_rexeitada_mensaxe'] = array(
			'subject'       => array( __( 'A túa solicitude non se aprobou', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array( '<h2>' . __( 'A túa solicitude non se aprobou', 'anpa-socios' ) . '</h2>%s', array( 'mensaxe_html' ) ),
			'text'          => array( '%s', array( 'mensaxe_html' ) ),
			'titulo'        => __( 'Solicitude para colaborar non aprobada (coa mensaxe da xunta)', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta rexeita unha solicitude coa mensaxe estándar de rexeitamento (que se cambia en Captación) ou cunha escrita por ela.', 'anpa-socios' ),
			'destinatarios' => $soli,
			'descricion'    => __( 'O título e, debaixo, a mensaxe da xunta tal como se escribiu.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'mensaxe_html' ) ),
		);
		foreach ( array(
			'colab_benvida'       => array(
				__( 'A xunta directiva aprobou a solicitude de %s. Xa es establecemento colaborador.', 'anpa-socios' ),
				__( 'Benvida ao establecemento (solicitude aprobada)', 'anpa-socios' ),
				__( 'Cando a xunta aproba unha solicitude de «Quero colaborar».', 'anpa-socios' ),
			),
			'colab_benvida_xunta' => array(
				__( 'A xunta directiva deu de alta a %s na rede. Xa es establecemento colaborador.', 'anpa-socios' ),
				__( 'Benvida ao establecemento (alta feita pola xunta)', 'anpa-socios' ),
				__( 'Cando a xunta dá de alta un establecemento a partir dun contacto ou dun acordo en papel.', 'anpa-socios' ),
			),
		) as $id => $v ) {
			// 1.119.0: shorter, with the three first steps and the link to the
			// step-by-step help of the panel («Axuda», axuda_html).
			$d[ $id ] = array(
				'subject'       => array( __( 'Benvida á rede de establecementos colaboradores', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
				'html'          => array(
					'<h2>' . __( 'Benvida á rede de establecementos colaboradores', 'anpa-socios' ) . '</h2>'
					. '<p>' . $v[0] . '</p>'
					. '<p>' . __( 'A Rede de Colaboradores dá a coñecer o teu establecemento ás familias socias da ANPA: ti ofreces unha vantaxe e elas ensinan o seu carné de socio/a para usala.', 'anpa-socios' ) . '</p>'
					. '<h3>' . __( 'Como entrar', 'anpa-socios' ) . '</h3>'
					. '<p>' . __( 'Entra no teu panel co correo %s: cada vez enviámosche un código para entrar, sen contrasinais.', 'anpa-socios' ) . '</p>'
					. '%s'
					. '<h3>' . __( 'Os tres primeiros pasos', 'anpa-socios' ) . '</h3>'
					. '<ol><li>' . __( 'Completa os datos do teu establecemento e o logo.', 'anpa-socios' ) . '</li>'
					. '<li>' . __( 'Crea a túa primeira vantaxe para as familias socias.', 'anpa-socios' ) . '</li>'
					. '<li>' . __( 'Agarda a aprobación: a xunta revísaa e avísate por correo.', 'anpa-socios' ) . '</li></ol>'
					. '<p>%s</p>'
					. '<p>' . __( 'No teu panel tes a axuda paso a paso: como comprobar o carné no mostrador, o distintivo para o escaparate e todo o demais.', 'anpa-socios' ) . '</p>'
					. '%s'
					. '<p>' . __( 'O QR de caixa que tes no panel é privado: é a clave do teu establecemento. Non o publiques nin o compartas fóra do teu persoal.', 'anpa-socios' ) . '</p>'
					. $dubida,
					array( 'comercio', 'email_comercio', 'panel_html', 'proposta_frase', 'axuda_html', 'contact_email' ),
				),
				'text'          => array(
					$v[0] . "\n\n" . __( 'Entra no teu panel co correo %s: cada vez enviámosche un código para entrar, sen contrasinais.', 'anpa-socios' ) . "\n\n%s\n\n"
					. __( 'Os tres primeiros pasos: completa os datos do teu establecemento e o logo; crea a túa primeira vantaxe; agarda a aprobación da xunta.', 'anpa-socios' ) . "\n\n%s\n\n"
					. __( 'No teu panel tes a axuda paso a paso:', 'anpa-socios' ) . "\n%s\n\n" . $dubida_t,
					array( 'comercio', 'email_comercio', 'panel_html', 'proposta_frase', 'axuda_html', 'contact_email' ),
				),
				'titulo'        => $v[1],
				'cando'         => $v[2],
				'destinatarios' => $a_quen,
				'descricion'    => __( 'Que é a Rede, como entrar no panel, os tres primeiros pasos, a ligazón á axuda do panel e que o QR de caixa é privado.', 'anpa-socios' ),
				'obrigatorias'  => array( 'html' => array( 'email_comercio', 'panel_html' ) ),
			);
		}

		// ── Shops in the network ────────────────────────────────────────
		$d['colab_reactivado_xunta']   = self::simple(
			__( 'O teu comercio volve estar na Rede de Colaboradores', 'anpa-socios' ),
			__( 'A xunta directiva activou de novo o teu comercio. Podes entrar no teu panel coma sempre e as túas vantaxes volven estar dispoñibles para as familias socias.', 'anpa-socios' ),
			__( 'Establecemento activado de novo pola xunta', 'anpa-socios' ),
			__( 'Cando a xunta reactiva un establecemento que estaba de baixa.', 'anpa-socios' ),
			__( 'Di que volve estar na Rede e que as súas vantaxes volven valer.', 'anpa-socios' ),
			false
		);
		$d['colab_reactivado_ligazon'] = self::simple(
			__( 'Grazas por volver á Rede de Colaboradores', 'anpa-socios' ),
			__( 'O teu comercio volve estar na Rede de Colaboradores. Podes entrar no teu panel coma sempre para revisar os teus datos e publicar as vantaxes para as familias socias.', 'anpa-socios' ),
			__( 'Establecemento que volve coa ligazón do comezo de curso', 'anpa-socios' ),
			__( 'Cando un establecemento preme «Quero volver colaborar» no correo de comezo de curso.', 'anpa-socios' ),
			__( 'Agradece que volva e lembra que pode entrar no seu panel.', 'anpa-socios' ),
			false
		);
		$d['colab_datos_aprobados']    = self::simple(
			__( 'Os datos do teu comercio están aprobados', 'anpa-socios' ),
			__( 'A xunta directiva aprobou os datos e o logo que enviaches. Xa son os que ven as familias.', 'anpa-socios' ),
			__( 'Datos do establecemento aprobados', 'anpa-socios' ),
			__( 'Cando a xunta aproba os datos ou o logo que un establecemento enviou dende o seu panel (ou se aproban sós polo prazo).', 'anpa-socios' ),
			__( 'Di que os datos novos xa son os que ven as familias.', 'anpa-socios' ),
			true
		);
		$d['colab_datos_rexeitados']   = self::simple(
			__( 'Os datos do teu comercio non se aprobaron', 'anpa-socios' ),
			__( 'A xunta directiva revisou os datos que enviaches e non os aprobou. Podes corrixilos e envialos de novo desde o teu panel.', 'anpa-socios' ),
			__( 'Datos do establecemento non aprobados', 'anpa-socios' ),
			__( 'Cando a xunta non aproba os datos ou o logo que un establecemento enviou.', 'anpa-socios' ),
			__( 'Di que non se aprobaron, co motivo se a xunta o escribiu.', 'anpa-socios' ),
			true
		);
		$d['colab_oferta_editada'] = array(
			'subject'       => array( __( 'A xunta actualizou unha oferta túa', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'A xunta actualizou unha oferta túa', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva revisou e actualizou a oferta «%s», que queda aprobada. Podes ver como quedou no teu panel; se algo non é correcto, cámbiaa alí ou retíraa.', 'anpa-socios' ) . '</p>'
				. $dubida,
				array( 'oferta', 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva revisou e actualizou a oferta «%s», que queda aprobada. Podes ver como quedou no teu panel; se algo non é correcto, cámbiaa alí ou retíraa.', 'anpa-socios' ) . "\n\n" . $dubida_t, array( 'oferta', 'contact_email' ) ),
			'titulo'        => __( 'Vantaxe corrixida pola xunta', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta corrixe unha vantaxe dun establecemento.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que vantaxe se cambiou e que pode revisala no panel.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'oferta' ) ),
		);
		$d['colab_oferta_aprobada'] = array(
			'subject'       => array( __( 'A túa oferta está aprobada', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'A túa oferta está aprobada', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A oferta «%s» está aprobada e xa está en vigor para as familias socias. %s.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>' . $dubida,
				array( 'oferta', 'anuncio', 'motivo_frase', 'contact_email' ),
			),
			'text'          => array( __( 'A oferta «%s» está aprobada e xa está en vigor para as familias socias. %s.', 'anpa-socios' ) . "\n\n%s\n\n" . $dubida_t, array( 'oferta', 'anuncio', 'motivo_frase', 'contact_email' ) ),
			'titulo'        => __( 'Vantaxe aprobada', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta aproba unha vantaxe dun establecemento (ou se aproba soa polo prazo).', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que a vantaxe xa vale e cando se anuncia na web.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'oferta' ) ),
		);
		$d['colab_oferta_rexeitada'] = array(
			'subject'       => array( __( 'A túa oferta non se publicou', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'A túa oferta non se publicou', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva revisou a oferta «%s» e non a aprobou. Podes corrixila e enviala de novo desde o teu panel.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>' . $dubida,
				array( 'oferta', 'motivo_frase', 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva revisou a oferta «%s» e non a aprobou. Podes corrixila e enviala de novo desde o teu panel.', 'anpa-socios' ) . "\n\n%s\n\n" . $dubida_t, array( 'oferta', 'motivo_frase', 'contact_email' ) ),
			'titulo'        => __( 'Vantaxe non aprobada', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta non aproba unha vantaxe dun establecemento.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que vantaxe non se publicou, co motivo se a xunta o escribiu.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'oferta' ) ),
		);
		$d['colab_oferta_retirada'] = array(
			'subject'       => array( __( 'A túa oferta foi retirada', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'A túa oferta foi retirada', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva retirou a oferta «%s» da web.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>' . $dubida,
				array( 'oferta', 'motivo_frase', 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva retirou a oferta «%s» da web.', 'anpa-socios' ) . "\n\n%s\n\n" . $dubida_t, array( 'oferta', 'motivo_frase', 'contact_email' ) ),
			'titulo'        => __( 'Vantaxe retirada pola xunta', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta retira da web unha vantaxe dun establecemento.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que vantaxe se retirou, co motivo se a xunta o escribiu.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'oferta' ) ),
		);
		// 1.120.0: the changes a shop sent to an offer in force.
		$d['colab_oferta_cambios_aprobados'] = array(
			'subject'       => array( __( 'Os cambios da túa vantaxe están aprobados', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Os cambios da túa vantaxe están aprobados', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva aprobou os cambios que enviaches na vantaxe «%s». Desde agora as familias xa a ven cos datos novos.', 'anpa-socios' ) . '</p>'
				. $dubida,
				array( 'oferta', 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva aprobou os cambios que enviaches na vantaxe «%s». Desde agora as familias xa a ven cos datos novos.', 'anpa-socios' ) . "\n\n" . $dubida_t, array( 'oferta', 'contact_email' ) ),
			'titulo'        => __( 'Cambios dunha vantaxe aprobados', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta aproba os cambios que un establecemento fixo nunha vantaxe en vigor (ou se aproban sós polo prazo).', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que os cambios xa son os que ven as familias.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'oferta' ) ),
		);
		$d['colab_oferta_cambios_rexeitados'] = array(
			'subject'       => array( __( 'Os cambios da túa vantaxe non se aprobaron', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Os cambios da túa vantaxe non se aprobaron', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva revisou os cambios que enviaches na vantaxe «%s» e non os aprobou. A vantaxe segue en vigor como estaba. Podes corrixir os cambios ou descartalos desde o teu panel.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>' . $dubida,
				array( 'oferta', 'motivo_frase', 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva revisou os cambios que enviaches na vantaxe «%s» e non os aprobou. A vantaxe segue en vigor como estaba. Podes corrixir os cambios ou descartalos desde o teu panel.', 'anpa-socios' ) . "\n\n%s\n\n" . $dubida_t, array( 'oferta', 'motivo_frase', 'contact_email' ) ),
			'titulo'        => __( 'Cambios dunha vantaxe non aprobados', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta non aproba os cambios que un establecemento fixo nunha vantaxe en vigor.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que a vantaxe segue como estaba, co motivo se a xunta o escribiu.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'oferta' ) ),
		);

		// ── Leaving the network ─────────────────────────────────────────
		$d['colab_baixa_xunta'] = array(
			'subject'       => array( __( 'A ANPA rematou a colaboración co teu comercio', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'A ANPA rematou a colaboración co teu comercio', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A xunta directiva da ANPA decidiu rematar a colaboración co teu comercio na Rede de Colaboradores. Desde agora as túas vantaxes xa non están dispoñibles para as familias socias e o panel do comercio queda pechado.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p><p>%s</p>' . $dubida,
				array( 'motivo_frase', 'texto_xunta', 'contact_email' ),
			),
			'text'          => array( __( 'A xunta directiva da ANPA decidiu rematar a colaboración co teu comercio na Rede de Colaboradores. Desde agora as túas vantaxes xa non están dispoñibles para as familias socias e o panel do comercio queda pechado.', 'anpa-socios' ) . "\n\n%s\n\n%s\n\n" . $dubida_t, array( 'motivo_frase', 'texto_xunta', 'contact_email' ) ),
			'titulo'        => __( 'Baixa dun establecemento decidida pola xunta', 'anpa-socios' ),
			'cando'         => __( 'Cando a xunta dá de baixa un establecemento en Colaboradores → Establecementos.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que a colaboración rematou, co motivo e a explicación que escribiu a xunta.', 'anpa-socios' ),
		);
		$d['colab_baixa_propia'] = array(
			'subject'       => array( __( 'O teu comercio deixou a Rede de Colaboradores', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'O teu comercio deixou a Rede de Colaboradores', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'Confirmamos que o teu comercio xa non está na Rede de Colaboradores: as túas vantaxes deixaron de estar dispoñibles para as familias socias e o panel do comercio queda pechado. Grazas pola túa colaboración.', 'anpa-socios' ) . '</p>'
				. $volver,
				array( 'contact_email' ),
			),
			'text'          => array( __( 'Confirmamos que o teu comercio xa non está na Rede de Colaboradores: as túas vantaxes deixaron de estar dispoñibles para as familias socias e o panel do comercio queda pechado. Grazas pola túa colaboración.', 'anpa-socios' ) . "\n\n" . $volver_t, array( 'contact_email' ) ),
			'titulo'        => __( 'Baixa pedida polo establecemento', 'anpa-socios' ),
			'cando'         => __( 'Cando un establecemento deixa a Rede dende o seu panel ou a xunta o dá de baixa porque o pediu.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Confirma a baixa, agradece a colaboración e explica como volver.', 'anpa-socios' ),
		);
		$d['colab_baixa_remate'] = array(
			'subject'       => array( __( 'Rematou a colaboración do teu comercio', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Rematou a colaboración do teu comercio', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A colaboración do teu comercio coa Rede de Colaboradores tiña como último día o %s e xa rematou. As túas vantaxes deixaron de estar dispoñibles para as familias socias. Grazas pola túa colaboración.', 'anpa-socios' ) . '</p>'
				. $volver,
				array( 'data_remate', 'contact_email' ),
			),
			'text'          => array( __( 'A colaboración do teu comercio coa Rede de Colaboradores tiña como último día o %s e xa rematou. As túas vantaxes deixaron de estar dispoñibles para as familias socias. Grazas pola túa colaboración.', 'anpa-socios' ) . "\n\n" . $volver_t, array( 'data_remate', 'contact_email' ) ),
			'titulo'        => __( 'Fin da colaboración na data de remate', 'anpa-socios' ),
			'cando'         => __( 'O día despois do último día de colaboración que ten o establecemento.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que a colaboración rematou nesa data e como volver.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'data_remate' ) ),
		);
		$d['colab_baixa_remate_sen_data'] = array(
			'subject'       => array( __( 'Rematou a colaboración do teu comercio', 'anpa-socios' ) . ' — %s', array( 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Rematou a colaboración do teu comercio', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'A colaboración do teu comercio coa Rede de Colaboradores rematou. As túas vantaxes deixaron de estar dispoñibles para as familias socias. Grazas pola túa colaboración.', 'anpa-socios' ) . '</p>'
				. $volver,
				array( 'contact_email' ),
			),
			'text'          => array( __( 'A colaboración do teu comercio coa Rede de Colaboradores rematou. As túas vantaxes deixaron de estar dispoñibles para as familias socias. Grazas pola túa colaboración.', 'anpa-socios' ) . "\n\n" . $volver_t, array( 'contact_email' ) ),
			'titulo'        => __( 'Fin da colaboración (sen data gardada)', 'anpa-socios' ),
			'cando'         => __( 'Como o anterior, no caso raro de que o establecemento non teña gardado o último día.', 'anpa-socios' ),
			'destinatarios' => $a_quen,
			'descricion'    => __( 'Di que a colaboración rematou e como volver.', 'anpa-socios' ),
		);

		// ── Start of the course ─────────────────────────────────────────
		$d['colab_curso_activo'] = array(
			'subject'       => array( __( 'Comeza o curso escolar %1$s — %2$s', 'anpa-socios' ), array( 'curso_escolar', 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Comeza o curso escolar %s', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'Ola, %s:', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>'
				. '<p>' . __( 'O teu establecemento segue na Rede de Colaboradores da ANPA. Grazas por seguir connosco!', 'anpa-socios' ) . '</p>'
				. '%s'
				. '<p>' . __( 'Podes crear vantaxes novas agora ou preparalas para as próximas campañas (Nadal, Entroido, final de curso…) desde o teu panel.', 'anpa-socios' ) . '</p>'
				. '<p>' . __( 'Lembra amosar no teu establecemento que es colaborador da ANPA co distintivo ou o cartel «Establecemento colaborador»: así as familias saben que poden aproveitar as túas vantaxes e anímanse a participar.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>'
				. '%s'
				. '<p style="font-size:12px;color:#646970">' . __( 'Se non queres seguir recibindo estes correos ou queres deixar de colaborar, podes facelo na área de colaboradores.', 'anpa-socios' ) . '%s</p>',
				array( 'curso_escolar', 'comercio', 'curso_frase', 'vantaxes_html', 'remate_frase', 'boton_html', 'area_html' ),
			),
			'text'          => array(
				__( 'Ola, %s:', 'anpa-socios' ) . "\n\n%s\n\n" . __( 'O teu establecemento segue na Rede de Colaboradores da ANPA. Grazas por seguir connosco!', 'anpa-socios' ) . "\n\n%s\n\n%s",
				array( 'comercio', 'curso_frase', 'vantaxes_html', 'remate_frase' ),
			),
			'titulo'        => __( 'Comezo de curso: establecemento que segue', 'anpa-socios' ),
			'cando'         => __( 'Ao comezar o curso (soa ou co botón de Colaboradores → Comezo de curso).', 'anpa-socios' ),
			'destinatarios' => __( 'Cada establecemento activo, no seu correo.', 'anpa-socios' ),
			'descricion'    => __( 'Agradece que siga, lista as súas vantaxes en vigor e lembra a data de remate e o panel.', 'anpa-socios' ),
		);
		$d['colab_curso_volver'] = array(
			'subject'       => array( __( 'Novo curso %1$s: volve á Rede de Colaboradores — %2$s', 'anpa-socios' ), array( 'curso_escolar', 'association_name' ) ),
			'html'          => array(
				'<h2>' . __( 'Comeza un novo curso escolar', 'anpa-socios' ) . '</h2>'
				. '<p>' . __( 'Ola, %s:', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>'
				. '<p>' . __( 'O teu establecemento formou parte da Rede de Colaboradores da ANPA e gustaríanos contar de novo contigo: as familias socias aproveitan as vantaxes dos establecementos colaboradores, e o teu volvería aparecer no directorio da web.', 'anpa-socios' ) . '</p>'
				. '<p>' . __( 'Se queres volver colaborar, só tes que premer o botón. O teu panel volverá estar aberto para que revises os teus datos e publiques as túas vantaxes.', 'anpa-socios' ) . '</p>'
				. '<p>%s</p>'
				. '%s'
				. $dubida
				. '%s',
				array( 'comercio', 'curso_frase', 'acordo_frase', 'boton_html', 'contact_email', 'sen_correo_html' ),
			),
			'text'          => array(
				__( 'Ola, %s:', 'anpa-socios' ) . "\n\n%s\n\n" . __( 'Se queres volver colaborar, só tes que premer o botón. O teu panel volverá estar aberto para que revises os teus datos e publiques as túas vantaxes.', 'anpa-socios' ) . "\n\n%s\n\n" . $dubida_t,
				array( 'comercio', 'curso_frase', 'boton_html', 'contact_email' ),
			),
			'titulo'        => __( 'Comezo de curso: invitación a volver', 'anpa-socios' ),
			'cando'         => __( 'Ao comezar o curso, aos establecementos que deixaron a Rede e aceptan recibir este correo.', 'anpa-socios' ),
			'destinatarios' => __( 'Cada establecemento de baixa que pode volver, no seu correo.', 'anpa-socios' ),
			'descricion'    => __( 'Invítao a volver cun botón (a ligazón vale un tempo e unha vez) e outro para non recibir máis este correo.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'boton_html' ) ),
		);

		// ── Families ────────────────────────────────────────────────────
		$d['colab_difusion'] = array(
			'subject'       => array( '%s', array( 'titulo' ) ),
			'html'          => array(
				'<h1 style="font-size:22px">%s</h1>'
				. '<p>%s</p>'
				. '%s'
				. '<p style="margin-top:24px">' . __( 'Estas ofertas son exclusivas para as familias socias da ANPA: para usalas, amosa o carné de socio/a no establecemento.', 'anpa-socios' ) . '%s</p>'
				. '<p style="font-size:13px;color:#666">' . __( 'Se non queres recibir este correo coas vantaxes dos colaboradores, podes desactivalo na área de socios, en «O meu carné de socio/a».', 'anpa-socios' ) . '%s</p>',
				array( 'titulo', 'intro', 'ofertas_html', 'telegram_html', 'area_html' ),
			),
			'text'          => array(
				"%s\n\n%s\n\n%s\n\n" . __( 'Estas ofertas son exclusivas para as familias socias da ANPA: para usalas, amosa o carné de socio/a no establecemento.', 'anpa-socios' ),
				array( 'titulo', 'intro', 'ofertas_html' ),
			),
			'titulo'        => __( 'Vantaxes dos colaboradores: correo ás familias', 'anpa-socios' ),
			'cando'         => __( 'Cando se publican as vantaxes na web e toca enviar o correo (como moito un ao mes; ver Colaboradores → Difusión).', 'anpa-socios' ),
			'destinatarios' => __( 'As familias socias que non o desactivaron, en copia oculta (o correo vai dirixido á xunta).', 'anpa-socios' ),
			'descricion'    => __( 'O título e a introdución da publicación, as vantaxes de cada establecemento e como usalas.', 'anpa-socios' ),
			'obrigatorias'  => array( 'html' => array( 'ofertas_html' ) ),
		);

		foreach ( $d as $id => $def ) {
			$d[ $id ] = array_merge(
				array(
					'modulo'       => self::MODULO,
					'grupo_titulo' => $grupo,
					'mostras'      => array_intersect_key( $c['mostras'], array_flip( self::nomes( $def ) ) ),
					'etiquetas'    => array_intersect_key( $c['etiquetas'], array_flip( self::nomes( $def ) ) ),
				),
				$def
			);
		}
		return $d;
	}

	/**
	 * A shop email with a title, one paragraph, an optional reason and the
	 * contact line.
	 *
	 * @param  string $titulo  Heading and start of the subject.
	 * @param  string $texto   Paragraph.
	 * @param  string $nome    Title on the templates screen.
	 * @param  string $cando   When it is sent.
	 * @param  string $desc    One line.
	 * @param  bool   $motivo  It may carry the junta's reason.
	 * @return array<string,mixed>
	 */
	private static function simple( string $titulo, string $texto, string $nome, string $cando, string $desc, bool $motivo ): array {
		$dubida = __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' );
		$vars   = $motivo ? array( 'motivo_frase', 'contact_email' ) : array( 'contact_email' );
		return array(
			'subject'       => array( $titulo . ' — %s', array( 'association_name' ) ),
			'html'          => array( '<h2>' . $titulo . '</h2><p>' . $texto . '</p>' . ( $motivo ? '<p>%s</p>' : '' ) . '<p>' . $dubida . '</p>', $vars ),
			'text'          => array( $texto . "\n\n" . ( $motivo ? "%s\n\n" : '' ) . $dubida, $vars ),
			'titulo'        => $nome,
			'cando'         => $cando,
			'destinatarios' => __( 'O establecemento, no seu correo.', 'anpa-socios' ),
			'descricion'    => $desc,
		);
	}

	/**
	 * Variable names of a definition.
	 *
	 * @param  array<string,mixed> $def Definition.
	 * @return array<int,string>
	 */
	private static function nomes( array $def ): array {
		$out = array();
		foreach ( array( 'subject', 'html', 'text' ) as $campo ) {
			$out = array_merge( $out, (array) ( $def[ $campo ][1] ?? array() ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Sample values (fictitious shop, offers and links) and labels of the
	 * module's variables.
	 *
	 * @return array{mostras:array<string,string>,etiquetas:array<string,string>}
	 */
	private static function comuns(): array {
		$panel = 'https://example.org/colaboradores/';
		return array(
			'mostras'   => array(
				'comercio'        => 'Libraría O Exemplo',
				'email_comercio'  => 'libraria@example.com',
				'acordo_version'  => '2',
				'oferta'          => '10 % en material escolar',
				'anuncio'         => 'Anunciarase na web o xoves 4 ás 16:00',
				'motivo_frase'    => 'Motivo: falta a data de validez.',
				'texto_xunta'     => 'Grazas polos anos de colaboración.',
				'proposta_frase'  => 'Na solicitude propuxeches: «10 % en material escolar».',
				'data_remate'     => '30/06/2027',
				'curso_frase'     => 'Xa comezou o curso escolar 2026/2027 na ANPA. As actividades extraescolares comezan o 1 de outubro.',
				'remate_frase'    => 'Colaboras coa Rede ata o 30/06/2027. Se queres, podes cambiar esta data no teu panel.',
				'acordo_frase'    => 'Ao volver, aceptas o acordo de colaboración vixente da Rede de Colaboradores.',
				'titulo'          => 'Vantaxes para as familias socias',
				'intro'           => 'Estas son as vantaxes dos establecementos colaboradores para este mes.',
				'codigo'          => '482915',
				'panel_html'      => '<p><a href="' . $panel . '">' . __( 'Entrar no panel do establecemento', 'anpa-socios' ) . '</a></p>',
				'axuda_html'      => '<p><a href="' . $panel . '#axuda">' . __( 'Ver a axuda do panel', 'anpa-socios' ) . '</a></p>',
				'mensaxe_html'    => '<p>' . __( 'Grazas polo voso interese. Polo momento a rede está completa na vosa actividade.', 'anpa-socios' ) . '</p>',
				'vantaxes_html'   => '<p>' . __( 'Estas son as vantaxes que tes en vigor para as familias socias:', 'anpa-socios' ) . '</p><ul><li><strong>Desconto en material escolar</strong> — 10 %</li></ul>',
				'boton_html'      => self::boton( $panel, __( 'Ir ao meu panel', 'anpa-socios' ) ),
				'area_html'       => ' <a href="' . $panel . '">' . __( 'Área de colaboradores', 'anpa-socios' ) . '</a>',
				'sen_correo_html' => '<p style="font-size:12px;color:#646970"><a href="' . $panel . '">' . __( 'Non quero recibir máis este correo', 'anpa-socios' ) . '</a></p>',
				'ofertas_html'    => '<div class="anpa-colab-pub-comercio" style="border-top:2px solid #e5e5e5;margin-top:24px;padding-top:12px"><h2 style="font-size:20px;margin:0 0 6px">Libraría O Exemplo</h2><div class="anpa-colab-pub-oferta" style="margin:12px 0;padding:12px;border:1px solid #e5e5e5;border-radius:8px"><h3 style="font-size:17px;margin:0 0 4px">Material escolar</h3><p style="margin:0 0 6px"><strong>10 %</strong></p></div></div>',
				'telegram_html'   => ' ' . __( 'Únete á canle de Telegram da ANPA para non perder ningunha oferta:', 'anpa-socios' ) . ' <a href="https://t.me/exemplo" rel="noopener">https://t.me/exemplo</a>',
			),
			'etiquetas' => array(
				'comercio'        => __( 'Nome do establecemento', 'anpa-socios' ),
				'email_comercio'  => __( 'Correo do establecemento', 'anpa-socios' ),
				'acordo_version'  => __( 'Versión do acordo aceptada', 'anpa-socios' ),
				'oferta'          => __( 'Título da vantaxe', 'anpa-socios' ),
				'anuncio'         => __( 'Cando se anuncia na web (frase)', 'anpa-socios' ),
				'motivo_frase'    => __( 'Motivo da xunta (frase, se o hai)', 'anpa-socios' ),
				'texto_xunta'     => __( 'Explicación da xunta (se a hai)', 'anpa-socios' ),
				'proposta_frase'  => __( 'O que propuxo na solicitude (frase, se o hai)', 'anpa-socios' ),
				'data_remate'     => __( 'Último día da colaboración', 'anpa-socios' ),
				'curso_frase'     => __( 'Comezo do curso e das actividades (frase)', 'anpa-socios' ),
				'remate_frase'    => __( 'Ata cando colabora (frase, se hai data)', 'anpa-socios' ),
				'acordo_frase'    => __( 'Aviso do acordo vixente (frase, se o hai)', 'anpa-socios' ),
				'titulo'          => __( 'Título da publicación', 'anpa-socios' ),
				'intro'           => __( 'Introdución da publicación', 'anpa-socios' ),
				'panel_html'      => __( 'Ligazón ao panel do establecemento (bloque)', 'anpa-socios' ),
				'axuda_html'      => __( 'Ligazón á axuda do panel (bloque)', 'anpa-socios' ),
				'mensaxe_html'    => __( 'Mensaxe da xunta (bloque)', 'anpa-socios' ),
				'vantaxes_html'   => __( 'Lista das vantaxes en vigor (bloque)', 'anpa-socios' ),
				'boton_html'      => __( 'Botón (bloque)', 'anpa-socios' ),
				'area_html'       => __( 'Ligazón á área (bloque)', 'anpa-socios' ),
				'sen_correo_html' => __( 'Ligazón para non recibir máis este correo (bloque)', 'anpa-socios' ),
				'ofertas_html'    => __( 'Vantaxes de cada establecemento (bloque)', 'anpa-socios' ),
				'telegram_html'   => __( 'Frase da canle de Telegram (bloque, se hai canle)', 'anpa-socios' ),
			),
		);
	}

	// ── Rendering and sending ──────────────────────────────────────────

	/**
	 * Subject and HTML body of one email (template id + values): the stored
	 * template (or its default) while the module is on; the built-in default
	 * otherwise, so an email the module sends is never lost.
	 *
	 * @param  array{0:string,1:array<string,string>} $par Template id and values.
	 * @return array{subject:string,html:string}
	 */
	public static function render( array $par ): array {
		$id  = (string) ( $par[0] ?? '' );
		$ctx = (array) ( $par[1] ?? array() );
		if ( ANPA_Socios_Email_Template_Store::existe( $id ) ) {
			return ANPA_Socios_Email::render_plantilla( $id, $ctx );
		}
		$def = self::definicions()[ $id ] ?? null;
		if ( null === $def ) {
			return array( 'subject' => '', 'html' => '' );
		}
		return ANPA_Socios_Email::render_plantilla(
			$id,
			$ctx,
			array( 'subject' => $def['subject'][0], 'html' => $def['html'][0], 'text' => $def['text'][0] ),
			array( 'subject' => $def['subject'][1], 'html' => $def['html'][1], 'text' => $def['text'][1] )
		);
	}

	/**
	 * The same as render(), with the keys the start-of-course email uses.
	 *
	 * @param  array{0:string,1:array<string,string>} $par Template id and values.
	 * @return array{asunto:string,html:string}
	 */
	public static function asunto_html( array $par ): array {
		$m = self::render( $par );
		return array( 'asunto' => $m['subject'], 'html' => $m['html'] );
	}

	/**
	 * Renders and sends one email from the association identity (signature
	 * and plain-text part). Best-effort: never throws.
	 *
	 * @param  string                                  $to            Recipient.
	 * @param  array{0:string,1:array<string,string>}  $par           Template id and values.
	 * @param  string[]                                $extra_headers Extra headers (Bcc batch).
	 * @param  string                                  $prefixo       Subject prefix (test sends).
	 * @param  string[]                                $adxuntos      1.119.0: paths of files to attach.
	 * @return bool
	 */
	public static function enviar( string $to, array $par, array $extra_headers = array(), string $prefixo = '', array $adxuntos = array() ): bool {
		try {
			$m = self::render( $par );
			if ( '' === trim( $m['subject'] ) || '' === trim( $m['html'] ) ) {
				return false;
			}
			return ANPA_Socios_Email::enviar_simple( $to, $prefixo . $m['subject'], $m['html'], $extra_headers, $adxuntos );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	// ── Values of each email (what the old builders computed) ──────────

	/**
	 * A paragraph with a link, or '' without a URL.
	 *
	 * @param  string $url   URL.
	 * @param  string $texto Label.
	 * @return string Escaped HTML.
	 */
	public static function ligazon_html( string $url, string $texto ): string {
		return '' !== $url ? '<p><a href="' . esc_url( $url ) . '">' . esc_html( $texto ) . '</a></p>' : '';
	}

	/**
	 * «Motivo: …» or ''.
	 *
	 * @param  string $motivo Reason.
	 * @return string
	 */
	public static function motivo_frase( string $motivo ): string {
		/* translators: %s: reason */
		return '' !== $motivo ? sprintf( __( 'Motivo: %s', 'anpa-socios' ), $motivo ) : '';
	}

	/**
	 * A link drawn as a button (the start-of-course email).
	 *
	 * @param  string $url   URL.
	 * @param  string $texto Label.
	 * @return string Escaped HTML.
	 */
	public static function boton( string $url, string $texto ): string {
		return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:12px 22px;background:#1d6b3a;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold">' . esc_html( $texto ) . '</a></p>';
	}

	/**
	 * The address is already an active shop.
	 *
	 * @param  string $url Access page ('' = none).
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function xa_colaborador( string $url ): array {
		return array( 'colab_xa_colaborador', array( 'panel_html' => self::ligazon_html( $url, __( 'Entrar no panel do teu establecemento', 'anpa-socios' ) ) ) );
	}

	/**
	 * The junta received the application.
	 *
	 * @param  array<string,mixed> $s Application.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function solicitude_recibida( array $s ): array {
		return array(
			'colab_solicitude_recibida',
			array(
				'comercio'       => (string) ( $s['nome'] ?? '' ),
				'acordo_version' => (string) (int) ( $s['acordo_version'] ?? 0 ),
			),
		);
	}

	/**
	 * Corrections asked, or rejected (with the junta's message or without).
	 *
	 * @param  bool   $correccions Corrections asked (false = rejected).
	 * @param  string $motivo      Reason / junta's message.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function resolucion_solicitude( bool $correccions, string $motivo ): array {
		if ( $correccions ) {
			return array( 'colab_solicitude_correccions', array( 'motivo_frase' => self::motivo_frase( $motivo ) ) );
		}
		if ( '' === $motivo ) {
			return array( 'colab_solicitude_rexeitada', array() );
		}
		// 1.109.0: the junta's message (the standard one, edited) is the whole body.
		$html = '';
		foreach ( preg_split( '/\n{2,}/', $motivo ) as $p ) {
			$html .= '<p>' . nl2br( esc_html( $p ) ) . '</p>';
		}
		return array( 'colab_solicitude_rexeitada_mensaxe', array( 'mensaxe_html' => $html ) );
	}

	/**
	 * Welcome email of an approved shop.
	 *
	 * @param  array<string,mixed> $s   Application (id, nome, email, vantaxe).
	 * @param  string              $url Access page ('' = none).
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function benvida( array $s, string $url ): array {
		$vantaxe = (string) ( $s['vantaxe'] ?? '' );
		return array(
			! empty( $s['id'] ) ? 'colab_benvida' : 'colab_benvida_xunta',
			array(
				'comercio'       => (string) ( $s['nome'] ?? '' ),
				'email_comercio' => (string) ( $s['email'] ?? '' ),
				'panel_html'     => self::ligazon_html( $url, __( 'Entrar no panel do establecemento', 'anpa-socios' ) ),
				/* translators: %s: what the shop proposed to offer */
				'proposta_frase' => '' !== $vantaxe ? sprintf( __( 'Na solicitude propuxeches: «%s».', 'anpa-socios' ), $vantaxe ) : '',
				// 1.119.0: the «Axuda» tab of the panel (colab-portal.js opens #axuda).
				'axuda_html'     => self::ligazon_html( '' !== $url ? explode( '#', $url, 2 )[0] . '#axuda' : '', __( 'Ver a axuda do panel', 'anpa-socios' ) ),
			),
		);
	}

	/**
	 * The shop is active again.
	 *
	 * @param  bool $ligazon By the link of the start-of-course email.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function reactivado( bool $ligazon ): array {
		return array( $ligazon ? 'colab_reactivado_ligazon' : 'colab_reactivado_xunta', array() );
	}

	/**
	 * The junta changed one of the shop's offers.
	 *
	 * @param  string $oferta Offer title.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function oferta_editada( string $oferta ): array {
		return array( 'colab_oferta_editada', array( 'oferta' => $oferta ) );
	}

	/**
	 * What happened to the shop's data proposal.
	 *
	 * @param  bool   $aprobar Approved.
	 * @param  string $motivo  Reason.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function datos( bool $aprobar, string $motivo ): array {
		return array( $aprobar ? 'colab_datos_aprobados' : 'colab_datos_rexeitados', array( 'motivo_frase' => self::motivo_frase( $motivo ) ) );
	}

	/**
	 * What happened to an offer.
	 *
	 * @param  string $estado  ANPA_Socios_Colab::APROBADA, REXEITADA or any other (withdrawn).
	 * @param  string $oferta  Offer title.
	 * @param  string $anuncio When it is announced (approved only).
	 * @param  string $motivo  Reason.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function oferta( string $estado, string $oferta, string $anuncio, string $motivo ): array {
		$ctx = array( 'oferta' => $oferta, 'motivo_frase' => self::motivo_frase( $motivo ) );
		if ( 'aprobada' === $estado ) {
			return array( 'colab_oferta_aprobada', $ctx + array( 'anuncio' => $anuncio ) );
		}
		return array( 'rexeitada' === $estado ? 'colab_oferta_rexeitada' : 'colab_oferta_retirada', $ctx );
	}

	/**
	 * 1.120.0: what happened to the changes a shop sent to an offer in force.
	 *
	 * @param  bool   $aprobar Approved.
	 * @param  string $oferta  Offer title.
	 * @param  string $motivo  Reason (rejections).
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function oferta_cambios( bool $aprobar, string $oferta, string $motivo ): array {
		if ( $aprobar ) {
			return array( 'colab_oferta_cambios_aprobados', array( 'oferta' => $oferta ) );
		}
		return array( 'colab_oferta_cambios_rexeitados', array( 'oferta' => $oferta, 'motivo_frase' => self::motivo_frase( $motivo ) ) );
	}

	/**
	 * The shop is out of the network.
	 *
	 * @param  string $tipo   'xunta', 'propia' or 'remate'.
	 * @param  string $label  Label of the reason chosen by the junta ('' = none).
	 * @param  string $texto  Written reason.
	 * @param  string $ata    Last day (Y-m-d) or ''.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function baixa( string $tipo, string $label, string $texto, string $ata ): array {
		if ( 'xunta' === $tipo ) {
			return array( 'colab_baixa_xunta', array( 'motivo_frase' => self::motivo_frase( $label ), 'texto_xunta' => $texto ) );
		}
		if ( 'propia' === $tipo ) {
			return array( 'colab_baixa_propia', array() );
		}
		if ( '' === $ata ) {
			return array( 'colab_baixa_remate_sen_data', array() );
		}
		return array( 'colab_baixa_remate', array( 'data_remate' => substr( $ata, 8, 2 ) . '/' . substr( $ata, 5, 2 ) . '/' . substr( $ata, 0, 4 ) ) );
	}

	/**
	 * «Xa comezou o curso…» with the first day of the activities when known.
	 *
	 * @param  string $curso  Course.
	 * @param  string $inicio YYYY-MM-DD or ''.
	 * @return string
	 */
	public static function curso_frase( string $curso, string $inicio ): string {
		/* translators: %s: school year */
		$t  = sprintf( __( 'Xa comezou o curso escolar %s na ANPA.', 'anpa-socios' ), $curso );
		$dm = ANPA_Socios_Colab::dia_mes( $inicio );
		if ( '' !== $dm ) {
			/* translators: %s: day and month («1 de outubro») */
			$t .= ' ' . sprintf( __( 'As actividades extraescolares comezan o %s.', 'anpa-socios' ), $dm );
		}
		return $t;
	}

	/**
	 * The start-of-course email to a shop in the network.
	 *
	 * @param  array<string,mixed>                            $c        Shop (nome, colabora_ata).
	 * @param  array<int,array{titulo:string,desconto:string}> $vantaxes Advantages in force.
	 * @param  string                                         $curso    Course.
	 * @param  string                                         $inicio   First day of the activities or ''.
	 * @param  string                                         $panel    Access page ('' = none).
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function curso_activo( array $c, array $vantaxes, string $curso, string $inicio, string $panel ): array {
		if ( array() !== $vantaxes ) {
			$lista = '<p>' . esc_html__( 'Estas son as vantaxes que tes en vigor para as familias socias:', 'anpa-socios' ) . '</p><ul>';
			foreach ( $vantaxes as $v ) {
				$etq    = (string) ( $v['desconto'] ?? '' );
				$lista .= '<li><strong>' . esc_html( (string) ( $v['titulo'] ?? '' ) ) . '</strong>' . ( '' !== $etq ? ' — ' . esc_html( $etq ) : '' ) . '</li>';
			}
			$lista .= '</ul>';
		} else {
			$lista = '<p>' . esc_html__( 'Agora mesmo non tes ningunha vantaxe en vigor.', 'anpa-socios' ) . '</p>';
		}
		$ata = ANPA_Socios_Colab::data( (string) ( $c['colabora_ata'] ?? '' ) );
		return array(
			'colab_curso_activo',
			array(
				'curso_escolar' => $curso,
				'comercio'      => (string) ( $c['nome'] ?? '' ),
				'curso_frase'   => self::curso_frase( $curso, $inicio ),
				'vantaxes_html' => $lista,
				/* translators: %s: last day of the collaboration (d/m/Y) */
				'remate_frase'  => '' !== $ata ? sprintf( __( 'Colaboras coa Rede ata o %s. Se queres, podes cambiar esta data no teu panel.', 'anpa-socios' ), substr( $ata, 8, 2 ) . '/' . substr( $ata, 5, 2 ) . '/' . substr( $ata, 0, 4 ) ) : '',
				'boton_html'    => '' !== $panel ? self::boton( $panel, __( 'Ir ao meu panel', 'anpa-socios' ) ) : '',
				'area_html'     => '' !== $panel ? ' <a href="' . esc_url( $panel ) . '">' . esc_html__( 'Área de colaboradores', 'anpa-socios' ) . '</a>' : '',
			),
		);
	}

	/**
	 * The start-of-course email that invites a shop back.
	 *
	 * @param  array<string,mixed> $c      Shop (nome).
	 * @param  string              $curso  Course.
	 * @param  string              $inicio First day of the activities or ''.
	 * @param  string              $volver Signed «come back» link ('' = none).
	 * @param  string              $sen    Signed «no more emails» link ('' = none).
	 * @param  bool                $acordo An agreement is in force.
	 * @param  int                 $dias   Days the link is valid.
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function curso_volver( array $c, string $curso, string $inicio, string $volver, string $sen, bool $acordo, int $dias ): array {
		$boton = '';
		if ( '' !== $volver ) {
			/* translators: %d: days */
			$boton = self::boton( $volver, __( 'Quero volver colaborar', 'anpa-socios' ) )
				. '<p>' . esc_html( sprintf( __( 'A ligazón vale durante %d días e só se pode usar unha vez.', 'anpa-socios' ), $dias ) ) . '</p>';
		}
		return array(
			'colab_curso_volver',
			array(
				'curso_escolar'   => $curso,
				'comercio'        => (string) ( $c['nome'] ?? '' ),
				'curso_frase'     => self::curso_frase( $curso, $inicio ),
				'acordo_frase'    => $acordo ? __( 'Ao volver, aceptas o acordo de colaboración vixente da Rede de Colaboradores.', 'anpa-socios' ) : '',
				'boton_html'      => $boton,
				'sen_correo_html' => '' !== $sen ? '<p style="font-size:12px;color:#646970"><a href="' . esc_url( $sen ) . '">' . esc_html__( 'Non quero recibir máis este correo', 'anpa-socios' ) . '</a></p>' : '',
			),
		);
	}

	/**
	 * The families' email with the advantages.
	 *
	 * @param  string $ofertas_html ANPA_Socios_Colab_Publicacion::ofertas_html().
	 * @param  array<string,string> $cal      Title and intro.
	 * @param  string               $telegram Telegram channel URL ('' = no sentence).
	 * @param  string               $area     Members' area URL ('' = no link).
	 * @return array{0:string,1:array<string,string>}
	 */
	public static function difusion( string $ofertas_html, array $cal, string $telegram, string $area ): array {
		$tele = '';
		if ( '' !== $telegram ) {
			$tele = ' ' . esc_html__( 'Únete á canle de Telegram da ANPA para non perder ningunha oferta:', 'anpa-socios' ) . ' <a href="' . esc_url( $telegram ) . '" rel="noopener">' . esc_html( $telegram ) . '</a>';
		}
		$ligazon = '';
		if ( '' !== $area ) {
			$ligazon = ' <a href="' . esc_url( $area ) . '">' . esc_html__( 'Ir á área de socios', 'anpa-socios' ) . '</a>';
		}
		return array(
			'colab_difusion',
			array(
				'titulo'        => (string) ( $cal['titulo'] ?? '' ),
				'intro'         => (string) ( $cal['intro'] ?? '' ),
				'ofertas_html'  => $ofertas_html,
				'telegram_html' => $tele,
				'area_html'     => $ligazon,
			),
		);
	}
}
