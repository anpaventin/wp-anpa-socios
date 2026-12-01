<?php
/**
 * 1.112.0 (menu phase 2): the ground for the future setup wizard — the shape
 * of a settings catalogue entry, the catalogue of the plugin-wide settings,
 * the grouping into steps and the rule that decides when the wizard should
 * be offered. No screen yet. Pure (no WordPress beyond __()): the values and
 * the admin URL builder are passed in by ANPA_Socios_Modulos.
 *
 * An entry:
 * - clave        option name or logical id (stable),
 * - grupo        short title of the step it belongs to,
 * - etiqueta     what it is called on the screen,
 * - axuda        one plain sentence: what it does,
 * - tipo         one of TIPOS,
 * - valor        current value (read through the existing getters),
 * - recomendado  recommended value, or null when there is no clear one,
 * - motivo       why (or what to weigh when recomendado is null),
 * - onde         admin URL of the screen where it is edited today,
 * - obrigatorio  the plugin cannot work without it,
 * - opcions      (seleccion only, optional) value => label.
 *
 * @since   1.112.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings catalogue and wizard rules.
 *
 * @since 1.112.0
 */
final class ANPA_Socios_Asistente {

	/** Option with the wizard state (feito, version, saltados). */
	const OPCION = 'anpa_socios_asistente';

	/** Keys every entry has. */
	const CLAVES = array( 'clave', 'grupo', 'etiqueta', 'axuda', 'tipo', 'valor', 'recomendado', 'motivo', 'onde', 'obrigatorio' );

	/** Kinds of setting. */
	const TIPOS = array( 'interruptor', 'texto', 'correo', 'numero', 'seleccion', 'paxina', 'accion' );

	/** Step of the module switches (core level, before the modules' own steps). */
	const GRUPO_MODULOS = 'Módulos';

	/**
	 * Why an entry is not valid, or '' when it is.
	 *
	 * @param  mixed  $e          Candidate entry.
	 * @param  string $admin_base Admin base URL (admin_url( '' )).
	 * @return string '' or the first problem found.
	 */
	public static function problema( $e, string $admin_base ): string {
		if ( ! is_array( $e ) ) {
			return 'non é unha lista';
		}
		foreach ( self::CLAVES as $k ) {
			if ( ! array_key_exists( $k, $e ) ) {
				return 'falta ' . $k;
			}
		}
		foreach ( array( 'clave', 'grupo', 'etiqueta', 'axuda', 'motivo' ) as $k ) {
			if ( ! is_string( $e[ $k ] ) || '' === trim( $e[ $k ] ) ) {
				return 'baleiro ' . $k;
			}
		}
		if ( 1 !== preg_match( '/^[a-z][a-z0-9_]{1,80}$/', $e['clave'] ) ) {
			return 'clave';
		}
		if ( ! in_array( $e['tipo'], self::TIPOS, true ) ) {
			return 'tipo';
		}
		if ( ! is_bool( $e['obrigatorio'] ) ) {
			return 'obrigatorio';
		}
		if ( ! self::onde_valido( $e['onde'], $admin_base ) ) {
			return 'onde';
		}
		if ( 'seleccion' === $e['tipo'] && isset( $e['opcions'] ) && ( ! is_array( $e['opcions'] ) || array() === $e['opcions'] ) ) {
			return 'opcions';
		}

		return '';
	}

	/**
	 * Whether a URL is an admin screen of this plugin.
	 *
	 * @param  mixed  $url        Candidate.
	 * @param  string $admin_base Admin base URL (ends with «/wp-admin/»).
	 * @return bool
	 */
	public static function onde_valido( $url, string $admin_base ): bool {
		return is_string( $url ) && '' !== $admin_base && 0 === strpos( $url, $admin_base . 'admin.php?page=anpa-socios' );
	}

	/**
	 * The valid entries, each with exactly its keys (and `opcions` for a
	 * seleccion), the duplicates of a clave dropped (the first one stays).
	 *
	 * @param  mixed  $entradas   Candidate entries.
	 * @param  string $admin_base Admin base URL.
	 * @return array<int,array<string,mixed>>
	 */
	public static function limpar( $entradas, string $admin_base ): array {
		$out  = array();
		$vist = array();
		foreach ( is_array( $entradas ) ? $entradas : array() as $e ) {
			if ( '' !== self::problema( $e, $admin_base ) || isset( $vist[ $e['clave'] ] ) ) {
				continue;
			}
			$vist[ $e['clave'] ] = true;
			$limpa               = array();
			foreach ( self::CLAVES as $k ) {
				$limpa[ $k ] = $e[ $k ];
			}
			if ( 'seleccion' === $e['tipo'] && isset( $e['opcions'] ) ) {
				$limpa['opcions'] = $e['opcions'];
			}
			$out[] = $limpa;
		}

		return $out;
	}

	/**
	 * Whether a value counts as «not set».
	 *
	 * @param  mixed $v Value.
	 * @return bool
	 */
	public static function baleiro( $v ): bool {
		return null === $v || false === $v || ( is_string( $v ) && '' === trim( $v ) ) || array() === $v;
	}

	/**
	 * Claves of the mandatory entries still unset.
	 *
	 * @param  array<int,array<string,mixed>> $entradas Valid entries.
	 * @return array<int,string>
	 */
	public static function pendentes( array $entradas ): array {
		$out = array();
		foreach ( $entradas as $e ) {
			if ( ! empty( $e['obrigatorio'] ) && self::baleiro( $e['valor'] ?? null ) ) {
				$out[] = (string) $e['clave'];
			}
		}

		return $out;
	}

	/**
	 * Entries grouped into steps, in the order the groups first appear.
	 *
	 * @param  array<int,array<string,mixed>> $entradas Valid entries.
	 * @param  string                         $modulo   Module id ('' = the core).
	 * @return array<int,array{grupo:string,modulo:string,entradas:array,pendentes:int}>
	 */
	public static function agrupar( array $entradas, string $modulo = '' ): array {
		$pasos = array();
		foreach ( $entradas as $e ) {
			$g = (string) $e['grupo'];
			if ( ! isset( $pasos[ $g ] ) ) {
				$pasos[ $g ] = array( 'grupo' => $g, 'modulo' => $modulo, 'entradas' => array(), 'pendentes' => 0 );
			}
			$pasos[ $g ]['entradas'][] = $e;
		}
		foreach ( $pasos as $g => $p ) {
			$pasos[ $g ]['pendentes'] = count( self::pendentes( $p['entradas'] ) );
		}

		return array_values( $pasos );
	}

	/**
	 * The stored wizard state with every key.
	 *
	 * @param  mixed $raw Stored option.
	 * @return array{feito:bool,version:string,saltados:array<int,string>}
	 */
	public static function estado( $raw ): array {
		$raw      = is_array( $raw ) ? $raw : array();
		$saltados = array();
		foreach ( isset( $raw['saltados'] ) && is_array( $raw['saltados'] ) ? $raw['saltados'] : array() as $s ) {
			if ( is_string( $s ) && 1 === preg_match( '/^[a-z][a-z0-9_]{1,80}$/', $s ) ) {
				$saltados[] = $s;
			}
		}

		return array(
			'feito'    => ! empty( $raw['feito'] ),
			'version'  => isset( $raw['version'] ) && is_string( $raw['version'] ) ? $raw['version'] : '',
			'saltados' => array_values( array_unique( $saltados ) ),
		);
	}

	/**
	 * Whether the wizard should be offered: on a new install until it is
	 * finished, and whenever a mandatory setting is unset that the junta did
	 * not choose to skip.
	 *
	 * @param  array<string,mixed> $estado                  estado().
	 * @param  bool                $instalacion_nova        First-run setup not done yet.
	 * @param  array<int,string>   $pendentes_obrigatorios  pendentes() of the whole catalogue.
	 * @return bool
	 */
	public static function debe_amosarse( array $estado, bool $instalacion_nova, array $pendentes_obrigatorios ): bool {
		$estado = self::estado( $estado );
		if ( $instalacion_nova && ! $estado['feito'] ) {
			return true;
		}

		return array() !== array_diff( $pendentes_obrigatorios, $estado['saltados'] );
	}

	/**
	 * One entry (helper for the catalogues).
	 *
	 * @param  string $clave       Option or logical id.
	 * @param  string $grupo       Step.
	 * @param  string $etiqueta    Label.
	 * @param  string $axuda       What it does.
	 * @param  string $tipo        One of TIPOS.
	 * @param  mixed  $valor       Current value.
	 * @param  mixed  $recomendado Recommended value or null.
	 * @param  string $motivo      Why / what to weigh.
	 * @param  string $onde        Admin URL.
	 * @param  bool   $obrigatorio Mandatory.
	 * @return array<string,mixed>
	 */
	public static function entrada( string $clave, string $grupo, string $etiqueta, string $axuda, string $tipo, $valor, $recomendado, string $motivo, string $onde, bool $obrigatorio = false ): array {
		return array(
			'clave'       => $clave,
			'grupo'       => $grupo,
			'etiqueta'    => $etiqueta,
			'axuda'       => $axuda,
			'tipo'        => $tipo,
			'valor'       => $valor,
			'recomendado' => $recomendado,
			'motivo'      => $motivo,
			'onde'        => $onde,
			'obrigatorio' => $obrigatorio,
		);
	}

	/**
	 * The plugin-wide settings (Axustes xerais).
	 *
	 * @param  array<string,mixed> $v   Current values by key (see the keys read below; a missing key reads as null).
	 * @param  callable            $url Builds an admin URL from «admin.php?…».
	 * @return array<int,array<string,mixed>>
	 */
	public static function catalogo_xeral( array $v, callable $url ): array {
		$g   = static function ( string $k ) use ( $v ) {
			return array_key_exists( $k, $v ) ? $v[ $k ] : null;
		};
		$tab = static function ( string $tab ) use ( $url ): string {
			return (string) call_user_func( $url, 'admin.php?page=anpa-socios-settings&tab=' . $tab );
		};
		$asoc = __( 'Asociación', 'anpa-socios' );
		$soc  = __( 'Socios', 'anpa-socios' );
		$cor  = __( 'Correos e avisos', 'anpa-socios' );
		$seg  = __( 'Seguridade e copias', 'anpa-socios' );
		$act  = __( 'Actualizacións', 'anpa-socios' );

		return array(
			self::entrada( 'anpa_socios_association_name', $asoc, __( 'Nome da asociación', 'anpa-socios' ), __( 'Sae nos correos, nos avisos e nas páxinas da web.', 'anpa-socios' ), 'texto', $g( 'association_name' ), null, __( 'Escribe o nome co que vos coñecen as familias; non hai un valor recomendado.', 'anpa-socios' ), $tab( 'asociacion' ), true ),
			self::entrada( 'anpa_socios_master_email', $asoc, __( 'Correo do equipo administrador', 'anpa-socios' ), __( 'É a conta raíz protexida e a que recibe os avisos á xunta.', 'anpa-socios' ), 'correo', $g( 'master_email' ), null, __( 'Mellor unha conta da xunta que pase dunha xunta á seguinte, non o correo persoal de alguén.', 'anpa-socios' ), $tab( 'asociacion' ), true ),
			self::entrada( 'anpa_socios_menu_name', $asoc, __( 'Nome do menú', 'anpa-socios' ), __( 'O texto da entrada do plugin no menú de administración.', 'anpa-socios' ), 'texto', $g( 'menu_name' ), null, __( 'Só cambia o que ve a xunta no menú; se queda baleiro úsase «Xestión ANPA».', 'anpa-socios' ), $tab( 'asociacion' ) ),
			self::entrada( 'anpa_socios_default_town', $asoc, __( 'Localidade por defecto', 'anpa-socios' ), __( 'Énchese de antemán nos formularios das familias (con país, provincia e código postal).', 'anpa-socios' ), 'texto', $g( 'default_town' ), null, __( 'Pon a localidade onde vive a maioría das familias: aforra traballo ao encher os datos.', 'anpa-socios' ), $tab( 'asociacion' ) ),
			self::entrada( 'anpa_socios_landing_page_id', $soc, __( 'Páxina de socios', 'anpa-socios' ), __( 'A páxina onde as familias se dan de alta e entran na súa área.', 'anpa-socios' ), 'paxina', $g( 'landing_page_url' ), null, __( 'Sen esta páxina as familias non teñen onde entrar. O asistente de instalación créaa; aquí pódese escoller outra.', 'anpa-socios' ), $tab( 'socios' ), true ),
			self::entrada( 'anpa_socios_require_approval', $soc, __( 'Aprobación de socios novos', 'anpa-socios' ), __( 'Cada alta nova espera a que a xunta a aprobe.', 'anpa-socios' ), 'interruptor', $g( 'require_approval' ), true, __( 'Así a xunta comproba que cada familia é do centro antes de que poida matricular ou ter o carné.', 'anpa-socios' ), $tab( 'socios' ) ),
			self::entrada( 'anpa_socios_google_contacts_email', $soc, __( 'Conta de Google da xunta', 'anpa-socios' ), __( 'Só serve para que o botón da Lista Gmail abra esa conta.', 'anpa-socios' ), 'correo', $g( 'google_contacts_email' ), null, __( 'Útil só se a xunta usa a Lista Gmail e ten varias contas de Google abertas.', 'anpa-socios' ), $tab( 'socios' ) ),
			self::entrada( 'anpa_socios_instrucions_url', $soc, __( 'Entrada coas instrucións para as familias', 'anpa-socios' ), __( 'A ligazón que vai no correo de inicio de curso.', 'anpa-socios' ), 'texto', $g( 'instrucions_url' ), null, __( 'Se queda baleira, o correo leva á área de socios; unha entrada con instrucións axuda ás familias novas.', 'anpa-socios' ), $tab( 'socios' ) ),
			self::entrada( 'anpa_socios_email_signature', $cor, __( 'Firma dos correos', 'anpa-socios' ), __( 'O texto que vai ao final de todos os correos da web.', 'anpa-socios' ), 'texto', $g( 'email_signature' ), null, __( 'Pon como contactar coa xunta; non hai un texto recomendado.', 'anpa-socios' ), $tab( 'correos' ) ),
			self::entrada( 'anpa_socios_avisos_xunta_canles', $cor, __( 'Avisos á xunta', 'anpa-socios' ), __( 'Por onde chega á xunta cada aviso: correo, Telegram ou os dous.', 'anpa-socios' ), 'accion', $g( 'avisos_xunta_gardados' ), null, __( 'Os valores de fábrica xa avisan de todo o que hai que aprobar; revísaos se a xunta recibe demasiados correos.', 'anpa-socios' ), $tab( 'correos' ) ),
			self::entrada( 'anpa_socios_telegram_chat_id', $cor, __( 'Avisos por Telegram', 'anpa-socios' ), __( 'Un chat de Telegram que recibe unha liña curta de cada aviso, sen nomes.', 'anpa-socios' ), 'texto', $g( 'telegram_chat_id' ), null, __( 'Opcional. Pesa se a xunta mira antes Telegram ca o correo; Telegram non é un provedor contratado pola ANPA, por iso nunca leva datos das familias.', 'anpa-socios' ), $tab( 'correos' ) ),
			self::entrada( 'clave_bancaria', $seg, __( 'Clave bancaria', 'anpa-socios' ), __( 'Protexe os IBAN; sen ela non se poden gardar nin ler os datos bancarios.', 'anpa-socios' ), 'accion', $g( 'clave_bancaria' ), true, __( 'Xérase unha soa vez no asistente de instalación. Garda a frase fóra da web, onde só a xunta a poida ler.', 'anpa-socios' ), $tab( 'seguranza' ), true ),
			self::entrada( 'anpa_socios_meses_retencion_baixa', $seg, __( 'Conservación dos datos dos socios/as de baixa', 'anpa-socios' ), __( 'Meses que se gardan os datos dunha familia de baixa antes de borralos para sempre.', 'anpa-socios' ), 'numero', $g( 'meses_retencion_baixa' ), $g( 'meses_retencion_baixa_defecto' ), __( 'O valor de fábrica dá tempo a resolver unha baixa por erro sen gardar datos máis do necesario.', 'anpa-socios' ), $tab( 'seguranza' ) ),
			self::entrada( 'anpa_socios_meses_retencion_auditoria', $seg, __( 'Conservación do rexistro de auditoría', 'anpa-socios' ), __( 'Meses que se garda o rexistro de quen fixo que.', 'anpa-socios' ), 'numero', $g( 'meses_retencion_auditoria' ), $g( 'meses_retencion_auditoria_defecto' ), __( 'Un curso enteiro chega para revisar calquera dúbida.', 'anpa-socios' ), $tab( 'seguranza' ) ),
			self::entrada( 'copia_seguridade', $seg, __( 'Copia de seguridade', 'anpa-socios' ), __( 'Un ficheiro cifrado con todos os datos do plugin.', 'anpa-socios' ), 'accion', null, true, __( 'Descarga unha antes de cada cambio grande (importacións, actualizacións, borrados) e gárdaa fóra da web.', 'anpa-socios' ), $tab( 'seguranza' ) ),
			self::entrada( 'anpa_socios_use_prereleases', $act, __( 'Recibir versións de proba', 'anpa-socios' ), __( 'O sitio pode actualizar a versións beta antes de que sexan estables.', 'anpa-socios' ), 'interruptor', $g( 'use_prereleases' ), false, __( 'Só nun sitio de probas: unha web en uso debe recibir só versións estables.', 'anpa-socios' ), $tab( 'estado' ) ),
		);
	}
}
