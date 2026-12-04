<?php
/**
 * 1.119.0: the junta's procedure for the collaborators network, as a help
 * section of its own («Rede de colaboradores: procedemento para a xunta
 * directiva»), printed right before the module's reference section while
 * the module is on (ANPA_Socios_Colab_Modulo::axuda_seccions()).
 *
 * It walks the whole process in the order the junta lives it, from the
 * first contact with a shop to the card at the counter, and it can be
 * printed on its own: the «Imprimir o procedemento» button marks the root
 * element and a print stylesheet hides the rest of the Axuda page and the
 * wp-admin chrome. Without JavaScript the button stays hidden and the
 * browser prints the whole page as before.
 *
 * html() is pure (links and the contact e-mail are given), so the tests
 * render it without WordPress.
 *
 * @since   1.119.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The procedure section of the Axuda page.
 *
 * @since 1.119.0
 */
final class ANPA_Socios_Colab_Procedemento {

	/** Slug of the help section (also the id of its <section>). */
	const ID = 'colaboradores-procedemento';

	/** Class put on <html> while the procedure is being printed. */
	const CLASE_IMPRIMIR = 'anpa-imprimir-procedemento';

	/**
	 * The parts of the procedure: anchor => title, in order (the index).
	 *
	 * @return array<string,string>
	 */
	public static function apartados(): array {
		return array(
			'colab-proc-que-e'        => __( 'Que é a Rede e que non é', 'anpa-socios' ),
			'colab-proc-quen'         => __( 'Quen fai que', 'anpa-socios' ),
			'colab-proc-antes'        => __( 'Antes de empezar (unha soa vez)', 'anpa-socios' ),
			'colab-proc-paso-1'       => __( 'Paso 1. Primeiro contacto', 'anpa-socios' ),
			'colab-proc-paso-2'       => __( 'Paso 2. Alta e acordo', 'anpa-socios' ),
			'colab-proc-paso-3'       => __( 'Paso 3. Datos e vantaxes', 'anpa-socios' ),
			'colab-proc-paso-4'       => __( 'Paso 4. Distintivo e explicación ao persoal', 'anpa-socios' ),
			'colab-proc-paso-5'       => __( 'Paso 5. Difusión ás familias', 'anpa-socios' ),
			'colab-proc-paso-6'       => __( 'Paso 6. O carné da familia', 'anpa-socios' ),
			'colab-proc-paso-7'       => __( 'Paso 7. Uso no mostrador', 'anpa-socios' ),
			'colab-proc-incidencias'  => __( 'Incidencias habituais', 'anpa-socios' ),
			'colab-proc-seguimento'   => __( 'Seguimento, comezo de curso e baixas', 'anpa-socios' ),
			'colab-proc-folla'        => __( 'Folla para o establecemento', 'anpa-socios' ),
			'colab-proc-decisions'    => __( 'Decisións que a xunta ten que tomar antes de comezar', 'anpa-socios' ),
		);
	}

	/**
	 * The admin screens the procedure links to (unescaped URLs).
	 *
	 * @return array<string,string>
	 */
	public static function ligazons(): array {
		$tab  = static function ( string $vista, string $ancora = '' ): string {
			return ANPA_Socios_Colab_Admin::url( $vista ) . ( '' !== $ancora ? '#' . $ancora : '' );
		};
		$xeral = static function ( string $tab ): string {
			return admin_url( 'admin.php?page=' . ANPA_Socios_Admin_Settings::SETTINGS_SLUG . '&tab=' . $tab );
		};

		return array(
			'resumo'              => $tab( 'resumo' ),
			'solicitudes'         => $tab( 'captacion', 'colab-solicitudes' ),
			'contactos'           => $tab( 'captacion', 'colab-contactos' ),
			'establecementos'     => $tab( 'establecementos' ),
			'vantaxes'            => $tab( 'vantaxes' ),
			'difusion'            => $tab( 'difusion', 'colab-publicacion' ),
			'consultas'           => $tab( 'consultas' ),
			'materiais'           => $tab( 'materiais' ),
			'materiais_mostrador' => $tab( 'materiais', 'colab-material-mostrador' ),
			'axustes'             => $tab( 'axustes' ),
			'axustes_acordo'      => $tab( 'axustes', 'colab-acordo' ),
			'axustes_curso'       => $tab( 'axustes', 'colab-curso' ),
			'axustes_textos'      => $tab( 'axustes', ANPA_Socios_Colab_Materiais::ANCORA_TEXTOS ),
			'asociacion'          => $xeral( 'asociacion' ),
			'correos'             => $xeral( 'correos' ),
		);
	}

	/**
	 * `render` of the help section: the core prints the frame and the title.
	 *
	 * @return void
	 */
	public static function render(): void {
		echo self::html( self::ligazons(), (string) ANPA_Socios_Config::contact_email() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes every piece.
	}

	/**
	 * The body of the section.
	 *
	 * @param  array<string,string> $l      Links by key (ligazons()); a missing key prints no link.
	 * @param  string               $correo Contact e-mail of the association ('' = not mentioned).
	 * @return string Escaped HTML.
	 */
	public static function html( array $l, string $correo ): string {
		$id  = self::ID;
		$out = '';
		// A link to a screen, or '' when there is no URL for it.
		$a = static function ( string $k, string $texto ) use ( $l ): string {
			$url = isset( $l[ $k ] ) ? esc_url( (string) $l[ $k ] ) : '';

			return '' !== $url ? '<span class="anpa-proc-ir"> <a href="' . $url . '">' . esc_html( $texto ) . '</a></span>' : '';
		};
		$li = static function ( string $texto, string $ligazon = '' ): string {
			return '<li>' . esc_html( $texto ) . $ligazon . '</li>';
		};
		$p  = static function ( string $texto, string $ligazon = '' ): string {
			return '<p>' . esc_html( $texto ) . $ligazon . '</p>';
		};
		$h3 = static function ( string $ancora ): string {
			$t = self::apartados();

			return '<h3 id="' . esc_attr( $ancora ) . '">' . esc_html( (string) ( $t[ $ancora ] ?? '' ) ) . '</h3>';
		};
		$h4 = static function ( string $texto ): string {
			return '<h4>' . esc_html( $texto ) . '</h4>';
		};
		$taboa = static function ( array $cab, array $filas ): string {
			$h = '<table class="widefat striped anpa-proc-taboa"><thead><tr>';
			foreach ( $cab as $c ) {
				$h .= '<th scope="col">' . esc_html( (string) $c ) . '</th>';
			}
			$h .= '</tr></thead><tbody>';
			foreach ( $filas as $f ) {
				$h .= '<tr><th scope="row">' . esc_html( (string) array_shift( $f ) ) . '</th>';
				foreach ( $f as $c ) {
					$h .= '<td>' . esc_html( (string) $c ) . '</td>';
				}
				$h .= '</tr>';
			}

			return $h . '</tbody></table>';
		};

		$out .= self::estilos();
		$out .= $p( __( 'O procedemento que segue a xunta para levar a Rede de colaboradores, do primeiro contacto cun establecemento ata o uso do carné no mostrador. A sección seguinte, «Rede de colaboradores: comercios, vantaxes e carné», é a referencia de cada pantalla.', 'anpa-socios' ) );
		// Hidden until the script below shows it (without JavaScript it could not print only this).
		$out .= '<p class="anpa-proc-accions"><button type="button" class="button" data-anpa-imprimir-procedemento hidden>' . esc_html( __( 'Imprimir o procedemento', 'anpa-socios' ) ) . '</button></p>';

		// Index.
		$out .= '<nav class="anpa-proc-indice" aria-label="' . esc_attr( __( 'Índice do procedemento', 'anpa-socios' ) ) . '"><ol>';
		foreach ( self::apartados() as $ancora => $titulo ) {
			$out .= '<li><a href="#' . esc_attr( $ancora ) . '">' . esc_html( $titulo ) . '</a></li>';
		}
		$out .= '</ol></nav>';

		// 1. What it is.
		$out .= $h3( 'colab-proc-que-e' ) . '<ul>';
		$out .= $li( __( 'A Rede é un acordo entre a ANPA e os establecementos da contorna para ofrecer vantaxes ás familias socias.', 'anpa-socios' ) );
		$out .= $li( __( 'É gratuíta para o establecemento: sen cotas, sen comisións e sen doazóns.', 'anpa-socios' ) );
		$out .= $li( __( 'O caso habitual é un desconto estable, sen límite de usos, que se aplica ensinando o carné de socio/a. Tamén caben promocións con data de fin ou con usos limitados (un uso ao día ou un número de usos en total).', 'anpa-socios' ) );
		$out .= $li( __( 'O establecemento nunca ve datos das familias: ao escanear o carné só ve «Familia socia válida» (ou «Carné non válido») e as vantaxes.', 'anpa-socios' ) );
		$out .= $li( __( 'A xunta decide quen entra: aproba as solicitudes, os datos de cada establecemento e as súas vantaxes.', 'anpa-socios' ) );
		$out .= $li( __( 'Non é unha campaña para captar socios a base de descontos: é unha vantaxe máis para as familias que xa son socias.', 'anpa-socios' ) );
		$out .= '</ul>';

		// 2. Who does what.
		$out .= $h3( 'colab-proc-quen' );
		$out .= $taboa(
			array( __( 'Quen', 'anpa-socios' ), __( 'Que fai', 'anpa-socios' ), __( 'Onde', 'anpa-socios' ) ),
			array(
				array( __( 'Xunta directiva', 'anpa-socios' ), __( 'Fala cos establecementos, aproba as altas, os datos e as vantaxes, entrega o distintivo, decide a difusión e fai o seguimento.', 'anpa-socios' ), __( 'ANPA → Colaboradores, no escritorio da web: Resumo, Captación, Establecementos, Vantaxes, Difusión, Usos e consultas, Materiais e Axustes.', 'anpa-socios' ) ),
				array( __( 'Establecemento', 'anpa-socios' ), __( 'Acepta o acordo, completa os seus datos e o logo, crea as súas vantaxes e aplícaas ás familias que ensinan o carné.', 'anpa-socios' ), __( 'O seu panel na web (entra co seu correo e un código), a caixa (a páxina que abre o QR do seu panel) e o mostrador.', 'anpa-socios' ) ),
				array( __( 'Familia socia', 'anpa-socios' ), __( 'Ensina o carné no establecemento e goza da vantaxe.', 'anpa-socios' ), __( 'Área de socios → «O meu carné de socio/a», no móbil ou impreso.', 'anpa-socios' ) ),
			)
		);
		$out .= $p( __( 'Convén nomear unha persoa responsable da Rede e unha suplente, as dúas con acceso de administración á web: revisan o Resumo e Captación, responden aos establecementos e reciben os avisos.', 'anpa-socios' ) );

		// 3. Before starting.
		$out .= $h3( 'colab-proc-antes' ) . '<ol>';
		$out .= $li( __( 'Cubrir os datos da ANPA en Axustes xerais → Asociación: nome da asociación, enderezo, NIF, datos de rexistro (opcionais) e correo de contacto. O acordo e os materiais collen os datos de aí.', 'anpa-socios' ), $a( 'asociacion', __( 'Ir a Asociación', 'anpa-socios' ) ) );
		$out .= $li( __( 'Revisar e publicar o acordo de colaboración (Colaboradores → Axustes → «Acordo de colaboración»). Mentres non hai acordo publicado, o formulario trae un texto de fábrica que se pode cambiar como se queira; «Restablecer o texto orixinal» volve poñelo e «Ver como quedará» ensina o resultado. Os datos da ANPA colócanse no texto ao premer «Publicar o acordo», e esa versión queda con eles aínda que despois cambien.', 'anpa-socios' ), $a( 'axustes_acordo', __( 'Ir ao acordo', 'anpa-socios' ) ) );
		$out .= $li( __( 'Decidir se o acordo se acepta só na web (no formulario «Quero colaborar») ou tamén en papel. Non hai que marcar nada: un acordo en papel rexístrase na ficha de cada establecemento.', 'anpa-socios' ) );
		$out .= $li( __( 'Se se queren solicitudes polo formulario: crear unha páxina da web co shortcode [anpa_colaboradores_adhesion] (a páxina «Quero colaborar») e marcar «Admitir solicitudes pola web» en Colaboradores → Axustes. Non se pode abrir sen acordo publicado. En Axustes → «Páxinas» compróbase que existen a páxina de establecementos, a do panel e a da caixa.', 'anpa-socios' ), $a( 'axustes_acordo', __( 'Ir ao formulario', 'anpa-socios' ) ) );
		$out .= $li( __( 'Revisar a «Aprobación automática» en Colaboradores → Axustes: 24 horas por defecto; con 0, os datos e as vantaxes só se aproban a man.', 'anpa-socios' ), $a( 'axustes', __( 'Ir a Axustes', 'anpa-socios' ) ) );
		$out .= $li( __( 'Escoller o modo de difusión en Colaboradores → Difusión. Vén «Desactivada»: mentres estea así non se anuncia nada só (ver o paso 5).', 'anpa-socios' ), $a( 'difusion', __( 'Ir a Difusión', 'anpa-socios' ) ) );
		$out .= $li( __( 'Revisar os avisos á xunta en Axustes xerais → Correos e avisos: solicitudes novas, vantaxes e datos pendentes de aprobar, baixas e voltas de establecementos e resumo das publicacións, por correo, por Telegram ou polos dous.', 'anpa-socios' ), $a( 'correos', __( 'Ir a Correos e avisos', 'anpa-socios' ) ) );
		$out .= $li( __( 'Revisar os textos, as cores e a imaxe de fondo dos materiais (Colaboradores → Axustes → «Textos dos materiais» e «Cores e imaxe dos materiais») e imprimir os distintivos e os carteis de captación en Colaboradores → Materiais.', 'anpa-socios' ), $a( 'materiais', __( 'Ir a Materiais', 'anpa-socios' ) ) );
		$out .= $li( __( 'Facer unha proba completa cun establecemento ficticio e un correo da xunta: alta, entrada no panel, unha vantaxe, a súa aprobación e a comprobación dun carné. Ao rematar, darlle de baixa.', 'anpa-socios' ) );
		$out .= '</ol>';

		// 4. Step 1.
		$out .= $h3( 'colab-proc-paso-1' ) . '<ol>';
		$out .= $li( __( 'Visitar ou chamar ao establecemento e explicarlle tres ideas: é gratis; el decide a vantaxe que ofrece; non recibe datos das familias.', 'anpa-socios' ) );
		$out .= $li( __( 'Anotalo en Colaboradores → Captación → Contactos («Engadir contacto»): quen contactou, cando, o estado (Pendente de contactar, Contactado, Interesado, Non interesado, Solicitou a alta ou Colaborador) e as observacións. Así ninguén insiste a quen xa dixo que non.', 'anpa-socios' ), $a( 'contactos', __( 'Ir a Contactos', 'anpa-socios' ) ) );
		$out .= $li( __( 'Para meter moitos de vez (por exemplo a lista dunha asociación de comerciantes), «Importar CSV» en Captación → Contactos: unha folla de cálculo gardada como CSV, coa primeira fila de cabeceira (nome obrigatorio; categoria, actividade, persoa, telefono, email, web, instagram, logo, enderezo (rúa e número), lugar, parroquia, concello, provincia, descricion, observacions e fonte opcionais; unha cela baleira nunca borra o que xa está gardado; «logo» é o enlace a unha imaxe, que se descarga unha soa vez despois de importar e, se non dá tempo, rematas co botón «Descargar logos pendentes»). Primeiro vese unha vista previa e non se garda nada ata confirmar. Non se crea nada duplicado: os que xa son establecemento ou teñen solicitude e as filas repetidas son erros; os que xa están en captación só se actualizan se a xunta marca «Actualizar os datos» (mantense o estado e o historial).', 'anpa-socios' ), $a( 'contactos', __( 'Ir a Contactos', 'anpa-socios' ) ) );
		$out .= $li( __( 'Deixarlle o cartel de captación (Materiais) ou o enderezo da páxina «Quero colaborar».', 'anpa-socios' ) );
		$out .= $li( __( 'Pedirlle un correo que lea a miúdo. É imprescindible: o establecemento entra no seu panel cun código que recibe nese correo.', 'anpa-socios' ) );
		$out .= '</ol>';

		// 5. Step 2.
		$out .= $h3( 'colab-proc-paso-2' );
		$out .= $h4( __( 'Vía A: o establecemento pide a alta na web', 'anpa-socios' ) ) . '<ol>';
		$out .= $li( __( 'Envía o formulario «Quero colaborar»: os seus datos, a vantaxe que ofrecería e a aceptación do acordo.', 'anpa-socios' ) );
		$out .= $li( __( 'Confirma o seu correo cun código. Ata entón a xunta non ve nada; unha solicitude sen confirmar bórrase ás 48 horas.', 'anpa-socios' ) );
		$out .= $li( __( 'A solicitude chega a Colaboradores → Captación → Solicitudes. A xunta pode «Editar» (corrixir un dato), «Aprobar», «Pedir correccións» (escribindo que hai que corrixir) ou «Rexeitar a solicitude» coa mensaxe estándar, que se pode cambiar antes de enviala.', 'anpa-socios' ), $a( 'solicitudes', __( 'Ir a Solicitudes', 'anpa-socios' ) ) );
		$out .= $li( __( 'Ao aprobala créase o establecemento. A casa «Enviarlle o correo de benvida co acceso ao seu panel e a axuda» vén marcada: o correo leva a ligazón ao panel e á súa «Axuda» paso a paso. Se se desmarca, non se envía e hai que darlle a ligazón da páxina do panel.', 'anpa-socios' ) );
		$out .= '</ol>';
		$out .= $h4( __( 'Vía B: a xunta dá de alta o establecemento', 'anpa-socios' ) ) . '<ol>';
		$out .= $li( __( 'Dende Captación → Contactos, «Pasar a establecemento colaborador»: créase o establecemento cos datos do contacto. A mesma casa do correo de benvida vén marcada; se se desmarca, non se envía.', 'anpa-socios' ), $a( 'contactos', __( 'Ir a Contactos', 'anpa-socios' ) ) );
		$out .= $li( __( 'Ou dende Colaboradores → Establecementos, «Engadir comercio» (nome, correo de acceso e categoría), coa mesma casa do correo de benvida, marcada. Despois de gardar, o aviso di se o correo se enviou.', 'anpa-socios' ), $a( 'establecementos', __( 'Ir a Establecementos', 'anpa-socios' ) ) );
		$out .= $li( __( 'Se asinou o acordo en papel, na ficha márcase «Asinou o acordo en papel» coa persoa e a data, e súbese o documento (PDF, JPG ou PNG) ou pégase a ligazón onde está gardado. Tamén se pode facer despois con «Rexistrar aceptación» na columna «Acordo».', 'anpa-socios' ) );
		$out .= '</ol>';
		$out .= $p( __( 'Nas dúas vías, a colaboración non ten data de fin. Só se se pon unha data en «Colabora ata» (na solicitude, no panel do establecemento ou na súa ficha) o establecemento sae da Rede ao pasar ese día.', 'anpa-socios' ) );

		// 6. Step 3.
		$out .= $h3( 'colab-proc-paso-3' ) . '<ol>';
		$out .= $li( __( 'O establecemento entra no seu panel: escribe o seu correo, preme «Enviar código», escribe o código de 6 cifras que lle chega e preme «Entrar». No mesmo correo hai tamén un botón con unha ligazón que caduca aos 15 minutos: premelo abre unha páxina cun botón «Entrar» e dá o mesmo acceso que o código (usar un dos dous inutiliza o outro).', 'anpa-socios' ) );
		$out .= $li( __( 'A primeira vez completa os seus datos (persoa de contacto, teléfono, enderezo con lugar, parroquia, concello e provincia, web, descrición e categoría) e o logo, e envíaos con «Enviar para aprobación». A persoa de contacto é só para a ANPA. O teléfono, o enderezo e o correo só se ven na web se o establecemento o marca no seu panel, en «Que ven as familias»; a xunta tamén pode cambialo en Establecementos. A web e o Instagram vense sempre, no botón de contacto. Na web sae o logo ao lado do nome, e o nome leva á súa web. Para recortar ou redimensionar un logo, a xunta preme «Editar imaxe» ao lado del (en Captación → Contactos, Establecementos ou Vantaxes): ábrese o editor de imaxes de WordPress e, ao gardar, volve pola ligazón «Volver a Colaboradores». Se ten dúbidas, no panel ten a pestana «Axuda».', 'anpa-socios' ) );
		$out .= $li( __( 'En «As túas ofertas» preme «Nova oferta»: escolle o tipo (porcentaxe de desconto, desconto en euros, prezo especial, agasallo ou outra vantaxe), a cantidade ou o texto, un título e unha descrición curta. En «Máis opcións» pode poñer datas (sen datas, a vantaxe é permanente), un límite de usos por familia (un uso ao día ou un número en total), se é acumulable, condicións e unha imaxe.', 'anpa-socios' ) );
		$out .= $li( __( 'A xunta aproba os datos en Colaboradores → Establecementos («Aprobar os datos» ou «Non aprobar», cun motivo) e as vantaxes en Colaboradores → Vantaxes («Aprobar» ou «Non aprobar», cun motivo). Se ninguén os revisa, apróbanse sós ás horas da «Aprobación automática»; a pantalla avisa cando un caso ten que esperar pola xunta.', 'anpa-socios' ), $a( 'vantaxes', __( 'Ir a Vantaxes', 'anpa-socios' ) ) );
		$out .= $li( __( 'Unha vantaxe está en vigor dende que se aproba: xa se pode usar no establecemento e sae na páxina de establecementos colaboradores.', 'anpa-socios' ) );
		$out .= $li( __( 'En Vantaxes a xunta pode «Corrixir» unha vantaxe, «Retirar da web» ou «Recuperar» unha retirada, non aprobada ou caducada.', 'anpa-socios' ) );
		$out .= '</ol>';

		// 7. Step 4.
		$out .= $h3( 'colab-proc-paso-4' ) . '<ol>';
		$out .= $li( __( 'Entregarlle o distintivo «Establecemento colaborador» (Materiais), en folla A5 ou en adhesivo de 12 × 12 cm, para que o poña á vista: no escaparate, na porta ou xunto á caixa.', 'anpa-socios' ), $a( 'materiais', __( 'Ir a Materiais', 'anpa-socios' ) ) );
		$out .= $li( __( 'Entregarlle a folla de mostrador «Como comprobar o carné» (A6). É para o persoal e vai xunto á caixa, do lado de dentro: non é un cartel para o público.', 'anpa-socios' ) );
		$out .= $li( __( 'Facer unha comprobación de proba co persoal: escanear un carné, por exemplo o dunha persoa da xunta, e ver que sae «Familia socia válida».', 'anpa-socios' ) );
		$out .= $li( __( 'Se ten vantaxes con límite de usos, ensinarlle a abrir a caixa co QR privado do seu panel («O QR do meu comercio»). Ese QR non se pon á vista do público.', 'anpa-socios' ) );
		$out .= $li( __( 'O establecemento tamén pode descargar o distintivo e a folla de mostrador dende o seu panel («O teu distintivo»).', 'anpa-socios' ) );
		$out .= '</ol>';

		// 8. Step 5.
		$out .= $h3( 'colab-proc-paso-5' );
		$out .= $p( __( 'A vantaxe xa se pode usar dende que se aproba. A difusión só decide cando se anuncia ás familias. O modo escóllese en Colaboradores → Difusión:', 'anpa-socios' ), $a( 'difusion', __( 'Ir a Difusión', 'anpa-socios' ) ) );
		$out .= $taboa(
			array( __( 'Modo', 'anpa-socios' ), __( 'Cando se publica', 'anpa-socios' ) ),
			array(
				array( __( 'Desactivada (vén así)', 'anpa-socios' ), __( 'Non se publica nada só: só a man, cos botóns da pestana.', 'anpa-socios' ) ),
				array( __( 'Semanal', 'anpa-socios' ), __( 'O día e a hora fixados de cada semana, só se hai vantaxes novas aprobadas dende a última publicación.', 'anpa-socios' ) ),
				array( __( 'Mensual', 'anpa-socios' ), __( 'O primeiro día fixado de cada mes (por exemplo, o primeiro xoves), sempre que haxa vantaxes en vigor, sexan novas ou non.', 'anpa-socios' ) ),
			)
		);
		$out .= '<ul>';
		$out .= $li( __( 'Cada publicación é unha entrada na web con todas as vantaxes en vigor e o establecemento que as ofrece.', 'anpa-socios' ) );
		$out .= $li( __( 'Na táboa «Meses» márcase en que meses se publica e en cales vai tamén un correo ás familias socias. O correo sae como máximo unha vez ao mes, e non o reciben as familias que o desactivaron no seu carné.', 'anpa-socios' ) );
		$out .= $li( __( '«Ver como quedaría» ensina a entrada antes de publicala e «Enviarme unha proba» manda o correo só a quen o pide.', 'anpa-socios' ) );
		$out .= $li( __( '«Publicar agora» anuncia as vantaxes aprobadas que aínda non saíron. «Publicación especial coas ofertas en vigor» (botón «Publicar a entrada especial») publica todas as que están en vigor, co título, o texto e a imaxe que se escollan. As dúas funcionan en calquera modo.', 'anpa-socios' ) );
		$out .= '</ul>';

		// 9. Step 6.
		$out .= $h3( 'colab-proc-paso-6' ) . '<ol>';
		$out .= $li( __( 'A familia entra na área de socios e abre «O meu carné de socio/a».', 'anpa-socios' ) );
		$out .= $li( __( 'Pode levalo no móbil, «Descargar carné» ou «Imprimir».', 'anpa-socios' ) );
		$out .= $li( __( 'Debaixo do carné ve as vantaxes en vigor e os usos que lle quedan, e pode escoller se quere recibilas por correo.', 'anpa-socios' ) );
		$out .= $li( __( 'Se o perde ou cre que alguén o usa, preme «Renovar carné»: o anterior deixa de valer, tamén o impreso.', 'anpa-socios' ) );
		$out .= $li( __( 'O carné vale mentres a familia sexa socia; se causa baixa, deixa de valer ao momento.', 'anpa-socios' ) );
		$out .= '</ol>';

		// 10. Step 7.
		$out .= $h3( 'colab-proc-paso-7' );
		$out .= $h4( __( 'Vantaxe sen límite de usos (o caso habitual)', 'anpa-socios' ) ) . '<ol>';
		$out .= $li( __( 'A familia ensina o carné, no móbil ou impreso.', 'anpa-socios' ) );
		$out .= $li( __( 'O persoal escanea o QR coa cámara do móbil, sen instalar nada nin identificarse.', 'anpa-socios' ) );
		$out .= $li( __( 'Se sae «Familia socia válida», aplica a vantaxe. Non hai que rexistrar nada.', 'anpa-socios' ) );
		$out .= '</ol>';
		$out .= $h4( __( 'Vantaxe con límite de usos', 'anpa-socios' ) ) . '<ol>';
		$out .= $li( __( 'O establecemento abre a caixa escaneando o QR privado do seu panel. Queda aberta nese dispositivo as horas fixadas en Axustes (12 por defecto).', 'anpa-socios' ) );
		$out .= $li( __( 'Escanea o carné da familia, escolle a oferta e preme «Aplicar»: réstase un uso.', 'anpa-socios' ) );
		/* translators: %d: minutes to undo a use */
		$out .= $li( sprintf( __( 'Se se equivocou, pode «Desfacer» durante %d minutos. Despois, a xunta pode anular ese uso en Usos e consultas.', 'anpa-socios' ), ANPA_Socios_Colab::minutos_desfacer() ) );
		$out .= '</ol><ul>';
		$out .= $li( __( 'O establecemento nunca ve nomes nin datos da familia: só se o carné é válido e, coa caixa aberta, os usos que lle quedan das súas vantaxes.', 'anpa-socios' ) );
		$out .= $li( __( 'Cada comprobación queda rexistrada en Usos e consultas, que só ve a xunta, como «Consulta do carné (posible uso)»; tamén os usos aplicados e desfeitos.', 'anpa-socios' ), $a( 'consultas', __( 'Ir a Usos e consultas', 'anpa-socios' ) ) );
		$out .= '</ul>';

		// 11. Incidents.
		$out .= $h3( 'colab-proc-incidencias' );
		$out .= $taboa(
			array( __( 'Que pasa', 'anpa-socios' ), __( 'Que facer', 'anpa-socios' ) ),
			array(
				array( __( 'Sae «Carné non válido»', 'anpa-socios' ), __( 'Non se aplica a vantaxe. Pode ser un carné renovado ou dunha familia que xa non é socia: a familia abre o seu carné actual na área de socios. Se segue sen valer, a xunta comproba que a familia está de alta.', 'anpa-socios' ) ),
				array( __( 'A familia non atopa o carné', 'anpa-socios' ), __( 'Está na área de socios, en «O meu carné de socio/a». Para entrar precisa o correo co que se deu de alta, onde recibe un código.', 'anpa-socios' ) ),
				array( __( 'O móbil non abre a cámara ou non le o QR', 'anpa-socios' ), __( 'Na páxina da caixa hai «Escanear o carné» e, se o navegador non deixa usar a cámara, «Ou escribe o código do carné»: os 12 caracteres que hai debaixo do QR do carné.', 'anpa-socios' ) ),
				array( __( 'O establecemento non recibe o código', 'anpa-socios' ), __( 'Chega en poucos minutos ao correo de acceso: que mire o correo lixo. Se o correo está mal, a xunta corríxeo en Establecementos («Editar», «Correo de acceso»).', 'anpa-socios' ) ),
				array( __( 'Alguén ensina un carné que non é seu', 'anpa-socios' ), __( 'O carné acredita que a familia é socia, non quen o leva: pódese ensinar dende outro móbil ou nunha foto. Se a familia cre que alguén usa o seu carné, que prema «Renovar carné» e o anterior deixa de valer.', 'anpa-socios' ) ),
				/* translators: %d: minutes to undo a use */
				array( __( 'Restouse un uso por erro', 'anpa-socios' ), sprintf( __( 'Durante %d minutos, «Desfacer» na caixa. Despois, o establecemento pídello á ANPA (a caixa amosa o correo e o teléfono de contacto) e a xunta busca o uso en Usos e consultas e preme «Anular este uso»: a familia recupera ese uso e queda anotado quen o anulou e cando. «Renovar usos» en Vantaxes devolve os usos desa vantaxe a todas as familias, sen borrar o historial.', 'anpa-socios' ), ANPA_Socios_Colab::minutos_desfacer() ) ),
				array( __( 'O establecemento quere cambiar a vantaxe', 'anpa-socios' ), __( 'Edítaa no seu panel («Editar»): se está en vigor, segue véndose como estaba e os cambios quedan pendentes ata que a xunta os aproba en Vantaxes («Cambios pendentes de aprobación»); o establecemento pode retirala xa mentres agarda. Ou a xunta corríxea en Vantaxes («Corrixir») e queda aprobada ao momento.', 'anpa-socios' ) ),
				array( __( 'Perdeuse o distintivo', 'anpa-socios' ), __( 'Imprímese outro en Materiais, ou descárgao o establecemento no seu panel. É igual para todos e non caduca.', 'anpa-socios' ) ),
				array( __( 'Chega spam polo formulario', 'anpa-socios' ), __( 'Pechar o formulario desmarcando «Admitir solicitudes pola web» en Colaboradores → Axustes ata que pase. Se chegan demasiadas solicitudes seguidas, o formulario ponse en pausa só e a xunta recibe un aviso.', 'anpa-socios' ) ),
			)
		);

		// 12. Follow-up, start of the course and leaving.
		$out .= $h3( 'colab-proc-seguimento' ) . '<ul>';
		$out .= $li( __( 'Resumo: o que agarda pola xunta (solicitudes, datos e vantaxes por aprobar, vantaxes sen anunciar) e as cifras da Rede.', 'anpa-socios' ), $a( 'resumo', __( 'Ir ao Resumo', 'anpa-socios' ) ) );
		$out .= $li( __( 'Usos e consultas: as consultas do carné e os usos por período, familia, comercio, tipo e resultado, con descarga en CSV.', 'anpa-socios' ), $a( 'consultas', __( 'Ir a Usos e consultas', 'anpa-socios' ) ) );
		$out .= $li( __( 'Correo de comezo de curso aos establecementos (Colaboradores → Axustes): vén desactivado. Se se activa, ao premer «Notificar comezo do curso» en Extraescolares → Curso e prazos, os establecementos activos reciben as súas vantaxes e unha invitación a crear outras; os que se deron de baixa eles mesmos ou remataron pola data, unha invitación a volver; os dados de baixa pola xunta, nada. Hai vista previa, «Enviarme unha proba» e «Enviar agora».', 'anpa-socios' ), $a( 'axustes_curso', __( 'Ir ao correo de comezo de curso', 'anpa-socios' ) ) );
		$out .= $li( __( 'Ao comezo de cada curso, repasar en Vantaxes as que seguen en vigor, en Establecementos as datas «Colabora ata» e en Difusión o modo e os meses marcados.', 'anpa-socios' ) );
		$out .= $li( __( 'Baixa pola xunta: en Establecementos, «Dar de baixa» cun motivo da lista (con «Outro motivo» hai que escribir a explicación). O establecemento recibe un correo co motivo e as súas vantaxes deixan de estar dispoñibles. «Reactivar» devólveo á Rede coas vantaxes que tiña.', 'anpa-socios' ), $a( 'establecementos', __( 'Ir a Establecementos', 'anpa-socios' ) ) );
		$out .= $li( __( 'Baixa propia: o establecemento pode darse de baixa no seu panel («A túa colaboración» → «Darse de baixa da Rede»).', 'anpa-socios' ) );
		$out .= $li( __( 'Data de remate: con «Colabora ata», ao pasar ese día o establecemento sae da Rede só e recibe un correo.', 'anpa-socios' ) );
		$out .= $li( __( 'Conservación: os datos dun establecemento bórranse aos 24 meses da baixa (dos dados de baixa pola xunta só quedan o nome, o correo, a categoría e o motivo). As consultas do carné bórranse pasados os meses fixados en Axustes (24 por defecto); só as ve a administración e non se garda a dirección IP.', 'anpa-socios' ) );
		$out .= '</ul>';

		// 13. The sheet for the shop.
		$out .= $h3( 'colab-proc-folla' );
		$folla = __( 'Para o persoal de cada establecemento está a folla A6 «Como comprobar o carné», en Colaboradores → Materiais; cada establecemento tamén a pode descargar dende o seu panel. O seu texto cámbiase en Axustes → «Textos dos materiais».', 'anpa-socios' );
		if ( '' !== trim( $correo ) ) {
			/* translators: %s: contact e-mail of the association */
			$folla .= ' ' . sprintf( __( 'Ao pé leva o correo de contacto da ANPA (agora, %s), que se cambia en Axustes xerais → Asociación.', 'anpa-socios' ), trim( $correo ) );
		}
		$out .= $p( $folla, $a( 'materiais_mostrador', __( 'Ver a folla de mostrador', 'anpa-socios' ) ) );

		// 14. Decisions.
		$out .= $h3( 'colab-proc-decisions' ) . '<ol>';
		$out .= $li( __( 'Aprobar a Rede e este procedemento.', 'anpa-socios' ) );
		$out .= $li( __( 'Aprobar o texto do acordo de colaboración.', 'anpa-socios' ) );
		$out .= $li( __( 'Decidir se o acordo se acepta só na web ou tamén en papel.', 'anpa-socios' ) );
		$out .= $li( __( 'Nomear a persoa responsable da Rede e a suplente.', 'anpa-socios' ) );
		$out .= $li( __( 'Escoller o modo de difusión e os meses con correo ás familias.', 'anpa-socios' ) );
		$out .= $li( __( 'Decidir se se envía o correo de comezo de curso aos establecementos.', 'anpa-socios' ) );
		$out .= $li( __( 'Se a ANPA ten canle de Telegram, poñer a súa ligazón para o pé das publicacións (Difusión → «Outros axustes» → «Canle de Telegram da ANPA»).', 'anpa-socios' ) );
		$out .= '</ol>';

		return $out . self::script();
	}

	/**
	 * Styles of the section, with the print stylesheet that keeps only it
	 * while the root carries CLASE_IMPRIMIR.
	 *
	 * @return string
	 */
	private static function estilos(): string {
		$s = '#' . self::ID;
		$r = 'html.' . self::CLASE_IMPRIMIR;

		return '<style>
			' . $s . ' .anpa-proc-indice { background: #f6f7f7; border-left: 4px solid #e67e22; padding: .6em 1em; margin: .8em 0 1.2em; }
			' . $s . ' .anpa-proc-indice ol { columns: 2; column-gap: 2em; margin: 0 0 0 1.4em; }
			' . $s . ' .anpa-proc-indice li { break-inside: avoid; margin-bottom: .2em; }
			' . $s . ' h3 { border-top: 1px solid #dcdcde; padding-top: .9em; margin-top: 1.4em; scroll-margin-top: 48px; }
			' . $s . ' h4 { margin: .9em 0 .3em; font-size: .95em; }
			' . $s . ' .anpa-proc-taboa th[scope="row"] { width: 28%; font-weight: 600; vertical-align: top; }
			' . $s . ' .anpa-proc-taboa td, ' . $s . ' .anpa-proc-taboa th { padding: .5em .8em; vertical-align: top; line-height: 1.5; }
			@media (max-width: 782px) { ' . $s . ' .anpa-proc-indice ol { columns: 1; } }
			@media print {
				' . $r . ' { padding-top: 0 !important; }
				' . $r . ' #wpadminbar, ' . $r . ' #adminmenumain, ' . $r . ' #adminmenuback, ' . $r . ' #adminmenuwrap,
				' . $r . ' #wpfooter, ' . $r . ' #screen-meta, ' . $r . ' #screen-meta-links,
				' . $r . ' #wpbody-content > :not(.wrap), ' . $r . ' .anpa-docs > :not(.anpa-docs-content),
				' . $r . ' .anpa-docs-content > :not(' . $s . '), ' . $r . ' ' . $s . ' .anpa-proc-accions, ' . $r . ' ' . $s . ' .anpa-proc-ir { display: none !important; }
				' . $r . ' body, ' . $r . ' #wpwrap, ' . $r . ' #wpcontent, ' . $r . ' #wpbody, ' . $r . ' #wpbody-content { background: #fff !important; margin: 0 !important; padding: 0 !important; }
				' . $r . ' .anpa-docs { max-width: none !important; margin: 0 !important; }
				' . $r . ' ' . $s . ' { border: 0 !important; box-shadow: none !important; padding: 0 !important; margin: 0 !important; max-width: none !important; min-width: 0 !important; font-size: 11pt; color: #000; }
				' . $r . ' ' . $s . ' a { color: inherit; text-decoration: none; }
				' . $r . ' ' . $s . ' h2, ' . $r . ' ' . $s . ' h3, ' . $r . ' ' . $s . ' h4 { break-after: avoid; page-break-after: avoid; }
				' . $r . ' ' . $s . ' tr, ' . $r . ' ' . $s . ' li { break-inside: avoid; page-break-inside: avoid; }
				' . $r . ' ' . $s . ' .anpa-proc-indice { background: none; }
			}
		</style>';
	}

	/**
	 * The print button: shown only with JavaScript; it marks the root, prints
	 * and removes the mark afterwards. No markup is built here.
	 *
	 * @return string
	 */
	private static function script(): string {
		return '<script>
(function () {
	var boton = document.querySelector("[data-anpa-imprimir-procedemento]");
	if (!boton || typeof window.print !== "function") { return; }
	var raiz = document.documentElement;
	var clase = "' . self::CLASE_IMPRIMIR . '";
	boton.hidden = false;
	boton.addEventListener("click", function () {
		raiz.classList.add(clase);
		window.print();
	});
	window.addEventListener("afterprint", function () { raiz.classList.remove(clase); });
}());
</script>';
	}
}
