<?php
/**
 * Collaborators network (1.104.0): pure rules for shops, their offers and the
 * member card. No WordPress dependency, no I/O. Unit-testable with PHPUnit.
 *
 * The module is self-contained: its own tables, its own shop sessions and
 * login codes, and it never reads or writes the activity companies
 * (anpa_empresas). A shop only ever learns «valid» or «not valid».
 *
 * 1.105.0 (v2): one permanent card code per family and one key per shop, both
 * derived from a secret (nothing secret is stored, only keyed digests to find
 * them), offers with uses per family, and shop data sent as proposals.
 *
 * 1.106.0: an offer has a type and a value (usually a permanent, unlimited
 * percentage), shops have a category, and an approved offer is in force at
 * once (the weekly publication only announces it).
 *
 * 1.109.0: applications to join («Quero colaborar»), the contacts registry,
 * the collaboration agreement and the signed stamp of the public form; the
 * signed links of the start-of-course email and the retention after a removal.
 *
 * @since  1.104.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Pure rules of the collaborators module.
 *
 * @since 1.104.0
 */
final class ANPA_Socios_Colab {

	const PENDENTE  = 'pendente';
	const APROBADA  = 'aprobada';
	const REXEITADA = 'rexeitada';
	const RETIRADA  = 'retirada';

	/** Offer states. */
	const ESTADOS = array( self::PENDENTE, self::APROBADA, self::REXEITADA, self::RETIRADA );

	/** Hours after which a pending offer approves itself (0 = only by hand). */
	const HORAS_APROBACION = 24;

	/**
	 * 1.110.0: the admin-post actions that still work while the module is off:
	 * exactly the forms the «Axustes» tab prints (1.112.0: the switch itself
	 * is in Axustes xerais → Módulos, and with the module off its page shows
	 * the registry's neutral message; this list still guards the handlers) (the settings,
	 * the agreement, the «Quero colaborar» switch and the standard rejection
	 * text). Everything else (shops, offers, emails, applications, contacts,
	 * exports, publication) is refused until the module is turned on.
	 */
	const ACCIONS_CON_MODULO_APAGADO = array(
		'anpa_colab_axustes',
		'anpa_colab_acordo',
		'anpa_colab_adhesion',
		'anpa_colab_rexeitamento',
	);

	/**
	 * 1.110.0: whether an admin-post action may run with the module in this state.
	 *
	 * @param  string $accion Action (the nonce action of the handler).
	 * @param  bool   $activo Whether the module is on.
	 * @return bool
	 */
	public static function accion_permitida( string $accion, bool $activo ): bool {
		return $activo || in_array( $accion, self::ACCIONS_CON_MODULO_APAGADO, true );
	}

	/** 1.110.0: longest link to a signed agreement kept elsewhere (a Drive file…). */
	const LIGAZON_ACORDO_MAX = 500;

	/**
	 * 1.110.0: cleans the link to a signed agreement kept outside the site
	 * (Google Drive, Nextcloud…): only https, a host, no spaces nor quotes,
	 * LIGAZON_ACORDO_MAX characters at most. '' = no link.
	 *
	 * @param  mixed $v Raw value.
	 * @return array{valor:string,erro:string}
	 */
	public static function limpar_ligazon_acordo( $v ): array {
		if ( ! is_scalar( $v ) ) {
			return array( 'valor' => '', 'erro' => 'A ligazón ao documento non é válida.' );
		}
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return array( 'valor' => '', 'erro' => '' );
		}
		$mal = array( 'valor' => '', 'erro' => 'A ligazón ao documento ten que ser un enderezo web completo que empece por https://.' );
		if ( strlen( $v ) > self::LIGAZON_ACORDO_MAX ) {
			return array( 'valor' => '', 'erro' => 'A ligazón ao documento é demasiado longa (' . self::LIGAZON_ACORDO_MAX . ' caracteres como máximo).' );
		}
		if ( 1 === preg_match( '/[\s"\'<>`\\\\]/', $v ) || 0 !== strncasecmp( $v, 'https://', 8 ) || false === filter_var( $v, FILTER_VALIDATE_URL ) ) {
			return $mal;
		}
		$host = parse_url( $v, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper.
		if ( ! is_string( $host ) || false === strpos( $host, '.' ) || null !== parse_url( $v, PHP_URL_USER ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper.
			return $mal;
		}

		return array( 'valor' => $v, 'erro' => '' );
	}

	/** Times a shop may send or edit offers per hour (1.105.0). */
	const GARDADOS_HORA = 20;

	/** Days a rejection keeps a shop's new offers out of the automatic approval. */
	const DIAS_SO_MANUAL = 30;

	/** Offers a shop may keep that are not withdrawn. */
	const MAX_OFERTAS = 10;

	/** Characters of a code (Crockford base32: no I, L, O, U). */
	const ALFABETO = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

	/** Length of a family card code (12 × 5 bits = 60 bits). */
	const FAMILIA_LONXITUDE = 12;

	/** Length of a shop key (26 × 5 bits = 130 bits). */
	const CLAVE_LONXITUDE = 26;

	/** Highest number of uses per family an offer may set (0 = unlimited). */
	const MAX_USOS_FAMILIA = 99;

	/**
	 * 1.106.0: what the uses limit counts. 'total' = for the whole life of
	 * the offer (since its uses were last renewed), 'dia' = each local day.
	 */
	const PERIODOS = array( 'total', 'dia' );

	/** Longest offer description, in characters. */
	const MAX_DESCRICION = 300;

	/**
	 * Seconds a shop may undo a use it applied. 1.120.0: 15 minutes (it was
	 * 10); every text that tells the time is built from this value.
	 */
	const DESFACER_SEGUNDOS = 900;

	/** 1.120.0: longest reason the junta writes when it cancels a use. */
	const MOTIVO_ANULACION_MAX = 300;

	/**
	 * 1.120.0: the fields of an offer a shop's pending changes carry (the
	 * approved version stays in force until the junta approves them).
	 */
	const CAMPOS_EDICION = array( 'titulo', 'tipo', 'valor', 'desconto', 'descricion', 'condicions', 'valida_dende', 'valida_ata', 'acumulable', 'usos_familia', 'usos_periodo', 'imaxe_id' );

	/**
	 * 1.106.0: kinds of advantage. 'porcentaxe', 'euros' and 'prezo' carry a
	 * value and their label is generated; 'agasallo' and 'outra' are text.
	 */
	const TIPOS = array( 'porcentaxe', 'euros', 'prezo', 'agasallo', 'outra' );

	/** 1.106.0: highest money value (euros off or special price). */
	const MAX_EUROS = 9999.99;

	/**
	 * 1.106.0: seconds in which a second identical card check (same family,
	 * shop, result and device) is not logged again.
	 */
	const CONSULTA_REPETIDA_SEGUNDOS = 600;

	/**
	 * 1.109.0: states of a shop's application to join («Quero colaborar»).
	 * 'sen_verificar' is never shown to the junta: the applicant has not yet
	 * confirmed the email address.
	 */
	const ESTADOS_SOLICITUDE = array(
		'sen_verificar' => 'Sen verificar o correo',
		'pendente'      => 'Pendente de revisar',
		'correccions'   => 'Pedíronse correccións',
		'aprobada'      => 'Aprobada',
		'rexeitada'     => 'Rexeitada',
	);

	/** 1.109.0: states of a business in the junta's contacts registry. */
	const ESTADOS_CONTACTO = array(
		'pendente'       => 'Pendente de contactar',
		'contactado'     => 'Contactado',
		'interesado'     => 'Interesado',
		'non_interesado' => 'Non interesado',
		'solicitou'      => 'Solicitou a alta',
		'colaborador'    => 'Colaborador',
	);

	/** 1.109.0: shortest and longest collaboration agreement, in characters. */
	const ACORDO_MIN = 200;
	const ACORDO_MAX = 20000;

	/**
	 * 1.109.0: a signed form stamp is valid this many seconds after it was
	 * issued (a person needs some time to fill the form)…
	 */
	const SELO_MIN_SEGUNDOS = 5;

	/** …and until this many seconds after it. */
	const SELO_MAX_SEGUNDOS = 7200;

	/**
	 * 1.109.0: how a shop left the network. 'xunta' = removed by the junta
	 * (never invited again), 'propia' = it left by itself, 'remate' = its
	 * collaboration reached the end date it had.
	 */
	const TIPOS_BAIXA = array( 'xunta', 'propia', 'remate' );

	/** 1.109.0: longest message sent when an application is rejected. */
	const REXEITAMENTO_MAX = 600;

	/** 1.109.0: longest written reason of a removal. */
	const BAIXA_TEXTO_MAX = 500;

	/** 1.109.0: an end date may be at most this many years ahead. */
	const REMATE_ANOS_MAX = 10;

	/**
	 * 1.109.0: months a removed shop's data is kept after its removal. Then a
	 * shop that left by itself (or by its end date) is deleted, and one the
	 * junta removed keeps only what lets the junta recognise it.
	 */
	const MESES_TRAS_BAIXA = 24;

	/**
	 * 1.109.0: what a signed link of the start-of-course email does: come back
	 * to the network, or stop receiving that email.
	 */
	const ACCIONS_VOLVER = array( 'volver', 'sen_correo' );

	/**
	 * One line of plain text: no tags, no control characters, single spaces.
	 *
	 * @param  mixed $v   Raw value.
	 * @param  int   $max Maximum length in characters.
	 * @return string
	 */
	public static function texto( $v, int $max ): string {
		$s = is_scalar( $v ) ? (string) $v : '';
		$s = strip_tags( $s );
		$s = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $s );
		$s = trim( (string) preg_replace( '/\s+/u', ' ', $s ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
	}

	/**
	 * Several lines of plain text: no tags, line breaks kept (at most two in a row).
	 *
	 * @param  mixed $v   Raw value.
	 * @param  int   $max Maximum length in characters.
	 * @return string
	 */
	public static function parrafo( $v, int $max ): string {
		$s = is_scalar( $v ) ? (string) $v : '';
		$s = strip_tags( $s );
		$s = str_replace( array( "\r\n", "\r" ), "\n", $s );
		$s = (string) preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $s );
		$s = (string) preg_replace( '/[ \t]+/u', ' ', $s );
		$s = trim( (string) preg_replace( '/\n{3,}/', "\n\n", $s ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
	}

	/**
	 * A date typed as YYYY-MM-DD, or '' when empty or not a real date.
	 *
	 * @param  mixed $v Raw value.
	 * @return string
	 */
	public static function data( $v ): string {
		$s = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) ) {
			return '';
		}

		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $s : '';
	}

	/**
	 * A yes/no typed or sent in any usual form.
	 *
	 * @param  mixed $v Raw value.
	 * @return bool
	 */
	public static function si( $v ): bool {
		if ( is_bool( $v ) ) {
			return $v;
		}
		if ( ! is_scalar( $v ) ) {
			return false;
		}

		return in_array( strtolower( trim( (string) $v ) ), array( '1', 'true', 'si', 'sí', 'yes', 'on' ), true );
	}

	/**
	 * Cleans and checks an offer sent by a shop.
	 *
	 * 1.105.0 (v2): `acumulable` (0/1, default 0) and `usos_familia` (0–99,
	 * 0 = unlimited). The image is never taken from here: it only arrives as
	 * an upload.
	 *
	 * 1.106.0: `usos_familia` missing or empty = 0 (unlimited, the usual
	 * case). `tipo` (one of TIPOS) and `valor`: without a type, an offer with
	 * a typed advantage is 'outra' (as every offer before 1.106.0) and one
	 * without it is 'porcentaxe'. For 'porcentaxe', 'euros' and 'prezo' the
	 * value is required («7,5» or «7.5») and `desconto` is generated
	 * (etiqueta_vantaxe()); for 'agasallo' and 'outra' the value is 0 and
	 * `desconto` is the typed text.
	 *
	 * 1.106.0: `usos_periodo` (one of PERIODOS) says whether the limit is in
	 * total or per day; missing or empty = 'total'. A daily limit always has
	 * a number (0 or missing becomes one use a day), and an offer with no
	 * limit is always stored as 'total'.
	 *
	 * @param  array<string,mixed> $in Raw fields.
	 * @return array{datos:array<string,string|int|float>,erros:array<string,string>}
	 */
	public static function limpar_oferta( array $in ): array {
		$usos_cru = $in['usos_familia'] ?? null;
		$usos     = 0;
		$usos_ok  = true;
		if ( null !== $usos_cru && '' !== $usos_cru ) {
			if ( is_int( $usos_cru ) || ( is_string( $usos_cru ) && 1 === preg_match( '/^\s*\d{1,3}\s*$/', $usos_cru ) ) ) {
				$usos    = (int) $usos_cru;
				$usos_ok = $usos >= 0 && $usos <= self::MAX_USOS_FAMILIA;
			} else {
				$usos_ok = false;
			}
		}
		$usos        = $usos_ok ? $usos : 0;
		$periodo_cru = $in['usos_periodo'] ?? null;
		$periodo     = is_scalar( $periodo_cru ) ? strtolower( trim( (string) $periodo_cru ) ) : '';
		$periodo     = '' === $periodo ? 'total' : $periodo;
		$periodo_ok  = ( null === $periodo_cru || is_scalar( $periodo_cru ) ) && in_array( $periodo, self::PERIODOS, true );
		if ( ! $periodo_ok ) {
			$periodo = 'total';
		} elseif ( 'dia' === $periodo && $usos_ok && 0 === $usos ) {
			$usos = 1;
		}
		if ( 0 === $usos ) {
			$periodo = 'total';
		}
		$texto    = self::texto( $in['desconto'] ?? '', 60 );
		$tipo_cru = is_scalar( $in['tipo'] ?? null ) ? strtolower( trim( (string) $in['tipo'] ) ) : '';
		if ( '' === $tipo_cru ) {
			$tipo_cru = '' !== $texto ? 'outra' : 'porcentaxe';
		}
		$tipo_ok   = in_array( $tipo_cru, self::TIPOS, true );
		$tipo      = $tipo_ok ? $tipo_cru : 'outra';
		$con_valor = in_array( $tipo, array( 'porcentaxe', 'euros', 'prezo' ), true );
		$valor     = $con_valor ? self::valor( $in['valor'] ?? null ) : 0.0;
		$valor_ok  = true;
		if ( $con_valor ) {
			$max      = 'porcentaxe' === $tipo ? 100.0 : self::MAX_EUROS;
			$valor_ok = null !== $valor && $valor > 0 && $valor <= $max;
		}
		$valor = ( $con_valor && $valor_ok ) ? (float) $valor : 0.0;
		if ( $con_valor ) {
			$desconto = $valor_ok ? self::etiqueta_vantaxe( $tipo, $valor, '' ) : '';
		} else {
			$desconto = $texto;
		}
		$d = array(
			'titulo'       => self::texto( $in['titulo'] ?? '', 80 ),
			'tipo'         => $tipo,
			'valor'        => $valor,
			'desconto'     => $desconto,
			'descricion'   => self::parrafo( $in['descricion'] ?? '', self::MAX_DESCRICION ),
			'condicions'   => self::parrafo( $in['condicions'] ?? '', 400 ),
			'valida_dende' => self::data( $in['valida_dende'] ?? '' ),
			'valida_ata'   => self::data( $in['valida_ata'] ?? '' ),
			'acumulable'   => self::si( $in['acumulable'] ?? false ) ? 1 : 0,
			'usos_familia' => $usos,
			'usos_periodo' => $periodo,
		);
		$e = array();
		if ( self::lonxitude( $d['titulo'] ) < 5 ) {
			$e['titulo'] = 'Escribe un título de polo menos 5 caracteres.';
		}
		if ( ! $tipo_ok ) {
			$e['tipo'] = 'Escolle o tipo de vantaxe.';
		} elseif ( ! $valor_ok ) {
			$e['valor'] = 'porcentaxe' === $tipo
				? 'Indica unha porcentaxe maior que 0 e ata 100.'
				: 'Indica un importe en euros maior que 0 (por exemplo «5» ou «2,50»).';
		} elseif ( '' === $d['desconto'] ) {
			$e['desconto'] = 'agasallo' === $tipo
				? 'Indica o agasallo (por exemplo «Un marcapáxinas»).'
				: 'Indica o desconto ou a vantaxe (por exemplo «10 %» ou «2x1»).';
		}
		if ( self::lonxitude( $d['descricion'] ) < 10 ) {
			$e['descricion'] = 'Describe a oferta (polo menos 10 caracteres).';
		}
		foreach ( array( 'valida_dende', 'valida_ata' ) as $campo ) {
			$cru = is_scalar( $in[ $campo ] ?? '' ) ? trim( (string) ( $in[ $campo ] ?? '' ) ) : '';
			if ( '' !== $cru && '' === $d[ $campo ] ) {
				$e[ $campo ] = 'A data non é válida.';
			}
		}
		if ( '' !== $d['valida_dende'] && '' !== $d['valida_ata'] && $d['valida_ata'] < $d['valida_dende'] ) {
			$e['valida_ata'] = 'A data final non pode ser anterior á inicial.';
		}
		if ( ! $usos_ok ) {
			$e['usos_familia'] = 'Os usos por familia van de 1 a 99 (ou ilimitados).';
		}
		if ( ! $periodo_ok ) {
			$e['usos_periodo'] = 'O período do límite non é válido.';
		}

		return array( 'datos' => $d, 'erros' => $e );
	}

	/**
	 * A typed amount («7,5», «7.5», 10) or null when it is not one: at most
	 * four whole digits and two decimals.
	 *
	 * @param  mixed $v Raw value.
	 * @return float|null
	 */
	public static function valor( $v ): ?float {
		if ( is_int( $v ) ) {
			$v = (string) $v;
		} elseif ( is_float( $v ) ) {
			$v = is_finite( $v ) ? number_format( $v, 2, '.', '' ) : '';
		}
		if ( ! is_string( $v ) || 1 !== preg_match( '/^\s*(\d{1,4})(?:[.,](\d{1,2}))?\s*$/', $v, $m ) ) {
			return null;
		}

		return round( (float) ( $m[1] . '.' . ( $m[2] ?? '0' ) ), 2 );
	}

	/**
	 * The advantage as people read it: «10 %», «7,5 %», «5 €», «2,50 €»,
	 * «Prezo especial: 12 €». A gift or another advantage is its own text.
	 *
	 * @param  string $tipo  One of TIPOS.
	 * @param  float  $valor Percentage or euros.
	 * @param  string $texto Typed text (gift or other advantage).
	 * @return string
	 */
	public static function etiqueta_vantaxe( string $tipo, float $valor, string $texto ): string {
		if ( 'porcentaxe' === $tipo ) {
			return self::numero( $valor, false ) . ' %';
		}
		if ( 'euros' === $tipo ) {
			return self::numero( $valor, true ) . ' €';
		}
		if ( 'prezo' === $tipo ) {
			return 'Prezo especial: ' . self::numero( $valor, true ) . ' €';
		}

		return self::texto( $texto, 60 );
	}

	/**
	 * Whether an offer has no end date.
	 *
	 * @param  string $ata YYYY-MM-DD, '' or '0000-00-00'.
	 * @return bool
	 */
	public static function permanente( string $ata ): bool {
		$ata = trim( $ata );

		return '' === $ata || '0000-00-00' === $ata;
	}

	/**
	 * Shop categories in the order they are shown (1.106.0).
	 *
	 * @return array<string,string> Slug => label.
	 */
	public static function categorias(): array {
		return array(
			'alimentacion' => 'Alimentación',
			'hostalaria'   => 'Hostalaría',
			'moda'         => 'Moda e calzado',
			'libraria'     => 'Libraría e papelaría',
			'xoguetes'     => 'Xoguetes e agasallos',
			'deporte'      => 'Deporte',
			'saude'        => 'Saúde e óptica',
			'beleza'       => 'Beleza e perruquería',
			'fogar'        => 'Fogar e ferraxaría',
			'ocio'         => 'Ocio e cultura',
			'servizos'     => 'Servizos',
			'outros'       => 'Outros',
		);
	}

	/**
	 * Cleans and checks a shop typed by the junta.
	 *
	 * 1.106.0: `categoria` ('' or a slug of categorias()) is in `datos` only
	 * when the input has the key, so a form or a client that does not send it
	 * never clears the shop's category.
	 *
	 * 1.120.0: the phone is kept as typed here (the junta's paths: approving
	 * an application, a contact that becomes a shop, the shop form), so older
	 * data never blocks the junta. Where the shop types it («Quero colaborar»
	 * and its panel) it must be a Spanish number: see telefono_estrito().
	 *
	 * @param  array<string,mixed> $in Raw fields.
	 * @return array{datos:array<string,string>,erros:array<string,string>}
	 */
	public static function limpar_comercio( array $in ): array {
		$email = strtolower( self::texto( $in['email'] ?? '', 190 ) );
		$web   = self::texto( $in['url_web'] ?? '', 512 );
		$d     = array(
			'nome'        => self::texto( $in['nome'] ?? '', 120 ),
			'email'       => $email,
			'responsable' => self::texto( $in['responsable'] ?? '', 60 ),
			'telefono'    => self::texto( $in['telefono'] ?? '', 30 ),
			'url_web'     => $web,
			'enderezo'    => self::texto( $in['enderezo'] ?? '', 200 ),
			'descricion'  => self::parrafo( $in['descricion'] ?? '', 400 ),
		);
		$d     = self::completar_lugar( $in, $d );
		$e     = array();
		if ( self::lonxitude( $d['nome'] ) < 2 ) {
			$e['nome'] = 'Escribe o nome do comercio.';
		}
		if ( false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$e['email'] = 'O correo non é válido.';
		}
		if ( '' !== $web && 1 !== preg_match( '#^https?://[^\s]+$#i', $web ) ) {
			$e['url_web'] = 'A web debe comezar por http:// ou https://.';
		}
		// 1.121.0: the Instagram link, only when the form sent it (an edit
		// without it keeps it), stored as https://www.instagram.com/<handle>/.
		if ( array_key_exists( 'instagram', $in ) ) {
			list( $d['instagram'], $erro ) = self::limpar_instagram( $in['instagram'] );
			if ( '' !== $erro ) {
				$e['instagram'] = $erro;
			}
		}
		if ( array_key_exists( 'categoria', $in ) ) {
			$cat            = is_scalar( $in['categoria'] ) ? strtolower( trim( (string) $in['categoria'] ) ) : '';
			$d['categoria'] = ( '' === $cat || isset( self::categorias()[ $cat ] ) ) ? $cat : '';
			if ( ( null !== $in['categoria'] && ! is_scalar( $in['categoria'] ) ) || ( '' !== $cat && '' === $d['categoria'] ) ) {
				$e['categoria'] = 'Escolle unha categoría da lista.';
			}
		}

		return array( 'datos' => $d, 'erros' => $e );
	}

	/** 1.119.0: the message of a phone that is not a Spanish number. */
	const ERRO_TELEFONO = 'Escribe un teléfono español de 9 cifras que comece por 6, 7, 8 ou 9 (por exemplo, 981 123 456 ou 600 123 456).';

	/**
	 * 1.119.0: a Spanish phone number: 9 digits starting with 6, 7, 8 or 9.
	 * Spaces, dots, dashes and brackets are allowed, and so is the prefix +34
	 * or 0034; the number is kept as «981 123 456». '' is no number (whether
	 * it is required is decided by the caller). Twin of telefonoNormal() in
	 * assets/js/colab-adhesion.js.
	 *
	 * @param  mixed $v Raw value.
	 * @return array{valor:string,erro:string} On error, `valor` is the cleaned text as typed.
	 */
	public static function limpar_telefono( $v ): array {
		$t = self::texto( $v, 30 );
		if ( '' === $t ) {
			return array( 'valor' => '', 'erro' => '' );
		}
		$s = (string) preg_replace( '/[\s.\-()\x{00A0}\x{202F}]+/u', '', $t );
		if ( 1 === preg_match( '/^(?:\+|00)34(\d{9})$/', $s, $m ) ) {
			$s = $m[1];
		}
		if ( 1 !== preg_match( '/^[6789]\d{8}$/', $s ) ) {
			return array( 'valor' => $t, 'erro' => self::ERRO_TELEFONO );
		}

		return array( 'valor' => substr( $s, 0, 3 ) . ' ' . substr( $s, 3, 3 ) . ' ' . substr( $s, 6, 3 ), 'erro' => '' );
	}

	/**
	 * 1.120.0: where the shop types its phone («Quero colaborar» and its
	 * panel), a phone that is there must be a Spanish number: `$d['telefono']`
	 * becomes «981 123 456», or `$e['telefono']` gets ERRO_TELEFONO. An empty
	 * phone is left alone (whether it is required is decided by the caller).
	 *
	 * @param  array<string,string> $d Clean fields (limpar_comercio()).
	 * @param  array<string,string> $e Errors so far.
	 * @return array{0:array<string,string>,1:array<string,string>} [datos, erros].
	 */
	private static function telefono_estrito( array $d, array $e ): array {
		if ( ! array_key_exists( 'telefono', $d ) ) {
			return array( $d, $e );
		}
		$tel           = self::limpar_telefono( $d['telefono'] );
		$d['telefono'] = $tel['valor'];
		if ( '' !== $tel['erro'] ) {
			$e['telefono'] = $tel['erro'];
		}

		return array( $d, $e );
	}

	/**
	 * 1.119.0: the shop data that cannot be left empty in «Quero colaborar»:
	 * the phone (for the ANPA, not published), the address and, when the form
	 * has it, the category. Only the empty ones: the format of the phone is
	 * checked by telefono_estrito().
	 *
	 * @param  array<string,string> $d             Clean fields.
	 * @param  bool                 $con_categoria Whether the category is asked.
	 * @return array<string,string> Field => message.
	 */
	public static function obrigatorios_comercio( array $d, bool $con_categoria ): array {
		$e = array();
		if ( $con_categoria && '' === (string) ( $d['categoria'] ?? '' ) ) {
			$e['categoria'] = 'Escolle a categoría do establecemento.';
		}
		if ( '' === (string) ( $d['telefono'] ?? '' ) ) {
			$e['telefono'] = 'Escribe o teléfono do establecemento.';
		}
		if ( '' === (string) ( $d['enderezo'] ?? '' ) ) {
			$e['enderezo'] = 'Escribe o enderezo do establecemento.';
		}

		return $e;
	}

	/**
	 * Fields a shop may propose about itself (never the login email: only the
	 * junta changes it).
	 *
	 * @return array<int,string>
	 */
	public static function campos_perfil(): array {
		return array( 'nome', 'responsable', 'telefono', 'url_web', 'instagram', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia', 'descricion', 'categoria' );
	}

	/**
	 * 1.123.0: the places the module knows. Only the concello of the ANPA has
	 * its parishes and the lugares that point to one (an official parish is
	 * what tells O Milladoiro from Bertamiráns); in any other concello the
	 * parish and the lugar are free text.
	 */
	const CONCELLOS = array(
		'Ames' => array(
			'parroquias' => array( 'Agrón', 'A Ameixenda', 'Ames', 'Biduído', 'Bugallido', 'Covas', 'Lens', 'Ortoño', 'Piñeiro', 'Tapia', 'Trasmonte' ),
			'lugares'    => array(
				'O Milladoiro' => 'Biduído',
				'Bertamiráns'  => 'Ortoño',
			),
		),
	);

	/** 1.123.0: the key of CONCELLOS a typed concello is ('' = not a known one). */
	private static function concello_coñecido( string $concello ): string {
		$n = self::normalizar_nome( $concello );
		foreach ( array_keys( self::CONCELLOS ) as $k ) {
			if ( self::normalizar_nome( (string) $k ) === $n && '' !== $n ) {
				return (string) $k;
			}
		}

		return '';
	}

	/** 1.123.0: the concello the ANPA is in (its setting; '' when not set). */
	private static function concello_defecto(): string {
		return class_exists( 'ANPA_Socios_Config' ) ? ANPA_Socios_Config::default_town() : '';
	}

	/**
	 * 1.123.0: the official parishes of a concello (array() when it is not a known one).
	 *
	 * @param  string $concello Concello as typed.
	 * @return array<int,string>
	 */
	public static function parroquias( string $concello ): array {
		$k = self::concello_coñecido( $concello );

		return '' !== $k ? self::CONCELLOS[ $k ]['parroquias'] : array();
	}

	/**
	 * 1.123.0: the known lugares of a concello and their parish.
	 *
	 * @param  string $concello Concello as typed.
	 * @return array<string,string> Lugar => parish.
	 */
	public static function lugares( string $concello ): array {
		$k = self::concello_coñecido( $concello );

		return '' !== $k ? self::CONCELLOS[ $k ]['lugares'] : array();
	}

	/**
	 * 1.123.0: the parish of a known lugar ('' when it is not one). An empty
	 * concello is the ANPA's own.
	 *
	 * @param  string $lugar    Lugar as typed.
	 * @param  string $concello Concello as typed ('' = the ANPA's).
	 * @return string
	 */
	public static function parroquia_do_lugar( string $lugar, string $concello = '' ): string {
		$n = self::normalizar_nome( $lugar );
		if ( '' === $n ) {
			return '';
		}
		foreach ( self::lugares( '' !== trim( $concello ) ? $concello : self::concello_defecto() ) as $nome => $parroquia ) {
			if ( self::normalizar_nome( (string) $nome ) === $n ) {
				return (string) $parroquia;
			}
		}

		return '';
	}

	/**
	 * 1.123.0: what the forms need about places: the province and the concello
	 * of the ANPA (the defaults of a new address, editable) and, by concello,
	 * its parishes and known lugares.
	 *
	 * @return array{provincia:string,concello:string,concellos:array<string,array{parroquias:array<int,string>,lugares:array<string,string>}>}
	 */
	public static function datos_enderezo(): array {
		return array(
			'provincia' => class_exists( 'ANPA_Socios_Config' ) ? ANPA_Socios_Config::default_province() : '',
			'concello'  => self::concello_defecto(),
			'concellos' => self::CONCELLOS,
		);
	}

	/**
	 * 1.123.0: the place fields of an address (lugar, parroquia, concello,
	 * provincia), each one only when the input has the key (a form without
	 * them keeps the stored ones). A known lugar fills an empty parish.
	 *
	 * @param  array<string,mixed>   $in Raw fields.
	 * @param  array<string,mixed>   $d  Clean fields so far.
	 * @return array<string,mixed>
	 */
	private static function completar_lugar( array $in, array $d ): array {
		foreach ( array( 'lugar' => 80, 'parroquia' => 80, 'concello' => 80, 'provincia' => 60 ) as $k => $max ) {
			if ( array_key_exists( $k, $in ) ) {
				$d[ $k ] = self::texto( $in[ $k ], $max );
			}
		}
		if ( array_key_exists( 'lugar', $in ) && '' === (string) ( $d['parroquia'] ?? '' ) ) {
			$p = self::parroquia_do_lugar( (string) $d['lugar'], (string) ( $d['concello'] ?? '' ) );
			if ( '' !== $p ) {
				$d['parroquia'] = $p;
			}
		}

		return $d;
	}

	/** 1.121.0: the message of an Instagram link that is not one. */
	const ERRO_INSTAGRAM = 'O Instagram non é válido: escribe o teu usuario (por exemplo, @atuatenda) ou a ligazón https://www.instagram.com/atuatenda/.';

	/** 1.121.0: first parts of an instagram.com address that are not a profile. */
	const INSTAGRAM_NON_PERFIL = array( 'p', 'reel', 'reels', 'tv', 'stories', 'explore', 'accounts', 'direct', 'about', 'legal', 'developer' );

	/**
	 * 1.121.0: an Instagram profile typed in any usual form — '@handle',
	 * 'handle', 'instagram.com/handle' or 'https://www.instagram.com/handle/?igsh=…'
	 * — as https://www.instagram.com/<handle>/, or '' when it is not one. The
	 * handle has 1 to 30 letters, digits, dots or underscores, neither starts
	 * nor ends with a dot and has no two dots in a row; it is kept in lower
	 * case (Instagram does not tell case apart).
	 *
	 * @param  mixed $v Raw value.
	 * @return string
	 */
	public static function instagram( $v ): string {
		$s = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( '' === $s || strlen( $s ) > 300 ) {
			return '';
		}
		if ( 1 === preg_match( '#^(?:https?://)?(?:(?:www|m)\.)?instagram\.com(/[^?\#\s]*)?(?:[?\#]\S*)?$#i', $s, $m ) ) {
			$partes = array_values( array_filter( explode( '/', (string) ( $m[1] ?? '' ) ), 'strlen' ) );
			if ( 1 !== count( $partes ) || in_array( strtolower( $partes[0] ), self::INSTAGRAM_NON_PERFIL, true ) ) {
				return '';
			}
			$s = $partes[0];
		} elseif ( '@' === $s[0] ) {
			$s = substr( $s, 1 );
		}
		if ( 1 !== preg_match( '/^[A-Za-z0-9._]{1,30}$/', $s ) || '.' === $s[0] || '.' === substr( $s, -1 ) || false !== strpos( $s, '..' ) ) {
			return '';
		}

		return 'https://www.instagram.com/' . strtolower( $s ) . '/';
	}

	/**
	 * 1.121.0: an optional Instagram field: [stored value, error ('' = none)].
	 * Empty is no link; anything else that is not a profile is an error.
	 *
	 * @param  mixed $v Raw value.
	 * @return array{0:string,1:string}
	 */
	public static function limpar_instagram( $v ): array {
		$t = self::texto( $v, 190 );
		if ( '' === $t ) {
			return array( '', '' );
		}
		$u = self::instagram( $t );

		return '' === $u ? array( $t, self::ERRO_INSTAGRAM ) : array( $u, '' );
	}

	/**
	 * Cleans and checks the data a shop proposes about itself.
	 *
	 * 1.106.0: a field the shop did not send (only `categoria` can be missing)
	 * is left out of `datos`; the proposal then keeps its current value.
	 *
	 * @param  array<string,mixed> $in Raw fields.
	 * @return array{datos:array<string,string>,erros:array<string,string>}
	 */
	public static function limpar_perfil( array $in ): array {
		$r = self::limpar_comercio( array_merge( $in, array( 'email' => 'comercio@example.com' ) ) );
		$d = array();
		foreach ( self::campos_perfil() as $k ) {
			if ( array_key_exists( $k, $r['datos'] ) ) {
				$d[ $k ] = (string) $r['datos'][ $k ];
			}
		}
		unset( $r['erros']['email'] );
		// 1.120.0: a phone the shop types must be a Spanish number (it may still
		// leave it empty here: only «Quero colaborar» requires it).
		list( $d, $erros ) = self::telefono_estrito( $d, $r['erros'] );

		return array( 'datos' => $d, 'erros' => $erros );
	}

	/**
	 * Whether a pending offer (or a shop's data proposal) has waited long
	 * enough to approve itself.
	 *
	 * @param  int $enviada_ts Unix time it was sent (or last edited).
	 * @param  int $horas      Configured hours (0 or less = never by itself).
	 * @param  int $agora      Reference time.
	 * @return bool
	 */
	public static function aprobacion_vencida( int $enviada_ts, int $horas, int $agora ): bool {
		if ( $horas <= 0 || $enviada_ts <= 0 ) {
			return false;
		}

		return $agora >= $enviada_ts + $horas * 3600;
	}

	// ── 1.120.0: undoing a use ─────────────────────────────────────────

	/**
	 * Minutes a shop may undo a use (from DESFACER_SEGUNDOS, for the texts).
	 *
	 * @return int
	 */
	public static function minutos_desfacer(): int {
		return max( 1, intdiv( self::DESFACER_SEGUNDOS, 60 ) );
	}

	/**
	 * Whether the shop may still undo a use applied at $creado_ts. The same
	 * rule as the statement of the service (`creado_ts >= agora - prazo`):
	 * at exactly the limit it may, one second later it may not.
	 *
	 * @param  int $creado_ts When the use was applied (Unix).
	 * @param  int $agora     Reference time (Unix).
	 * @return bool
	 */
	public static function pode_desfacer( int $creado_ts, int $agora ): bool {
		return $creado_ts > 0 && $creado_ts >= $agora - self::DESFACER_SEGUNDOS;
	}

	// ── 1.120.0: a shop's changes to an approved offer ─────────────────

	/**
	 * The values of the edition fields of an offer row (or of clean form
	 * fields), in the shape they are compared and stored in: strings for the
	 * texts and dates ('' = none), a float for `valor`, ints for the rest.
	 *
	 * @param  array<string,mixed> $o Offer row or clean fields.
	 * @return array<string,string|int|float>
	 */
	public static function campos_edicion( array $o ): array {
		$out = array();
		foreach ( self::CAMPOS_EDICION as $k ) {
			$v = $o[ $k ] ?? null;
			switch ( $k ) {
				case 'valor':
					$out[ $k ] = round( (float) ( is_scalar( $v ) ? $v : 0 ), 2 );
					break;
				case 'acumulable':
					$out[ $k ] = 1 === (int) ( is_scalar( $v ) ? $v : 0 ) ? 1 : 0;
					break;
				case 'usos_familia':
				case 'imaxe_id':
					$out[ $k ] = max( 0, (int) ( is_scalar( $v ) ? $v : 0 ) );
					break;
				case 'valida_dende':
				case 'valida_ata':
					$d         = is_scalar( $v ) ? (string) $v : '';
					$out[ $k ] = ( '' === $d || '0000-00-00' === $d ) ? '' : $d;
					break;
				case 'usos_periodo':
					$out[ $k ] = ( 'dia' === ( is_scalar( $v ) ? (string) $v : '' ) && (int) ( $o['usos_familia'] ?? 0 ) > 0 ) ? 'dia' : 'total';
					break;
				default:
					$out[ $k ] = is_scalar( $v ) ? (string) $v : '';
			}
		}

		return $out;
	}

	/**
	 * Reads the pending changes stored on an offer (`edicion` column). A
	 * field missing from the stored JSON keeps the value in force.
	 *
	 * @param  mixed                $json   Stored JSON (or null).
	 * @param  array<string,mixed> $actual The offer row in force.
	 * @return array{campos:array<string,string|int|float>,enviada_ts:int}|null
	 */
	public static function edicion_ler( $json, array $actual ): ?array {
		$j = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : null;
		if ( ! is_array( $j ) || ! isset( $j['campos'] ) || ! is_array( $j['campos'] ) ) {
			return null;
		}
		$base = self::campos_edicion( $actual );
		$mix  = array();
		foreach ( self::CAMPOS_EDICION as $k ) {
			$mix[ $k ] = array_key_exists( $k, $j['campos'] ) && ( is_scalar( $j['campos'][ $k ] ) || null === $j['campos'][ $k ] ) ? $j['campos'][ $k ] : $base[ $k ];
		}

		return array(
			'campos'     => self::campos_edicion( $mix ),
			'enviada_ts' => max( 0, (int) ( $j['enviada_ts'] ?? 0 ) ),
		);
	}

	/**
	 * The JSON stored for pending changes.
	 *
	 * @param  array<string,mixed> $campos Edition fields.
	 * @param  int                 $ts     When they were sent (their version).
	 * @return string
	 */
	public static function edicion_json( array $campos, int $ts ): string {
		return (string) json_encode( array( 'campos' => self::campos_edicion( $campos ), 'enviada_ts' => $ts ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * The offer columns the approved changes are written to (dates as NULL
	 * when empty, as the table stores them).
	 *
	 * @param  array<string,mixed> $campos Edition fields.
	 * @return array<string,string|int|float|null>
	 */
	public static function edicion_columnas( array $campos ): array {
		$c = self::campos_edicion( $campos );
		foreach ( array( 'valida_dende', 'valida_ata' ) as $k ) {
			$c[ $k ] = '' === $c[ $k ] ? null : $c[ $k ];
		}

		return $c;
	}

	/**
	 * Field by field, what the pending changes change: key => [before, after].
	 *
	 * @param  array<string,mixed> $antes   The offer in force (row or fields).
	 * @param  array<string,mixed> $despois The pending fields.
	 * @return array<string,array{0:string|int|float,1:string|int|float}>
	 */
	public static function diferenzas_edicion( array $antes, array $despois ): array {
		$a   = self::campos_edicion( $antes );
		$d   = self::campos_edicion( $despois );
		$out = array();
		foreach ( self::CAMPOS_EDICION as $k ) {
			if ( $a[ $k ] !== $d[ $k ] ) {
				$out[ $k ] = array( $a[ $k ], $d[ $k ] );
			}
		}

		return $out;
	}

	/**
	 * Whether an offer in this state takes a shop's edit as pending changes
	 * (the approved version stays in force) instead of going back to pending.
	 *
	 * @param  string $estado Offer state.
	 * @return bool
	 */
	public static function edita_con_cambios_pendentes( string $estado ): bool {
		return self::APROBADA === $estado;
	}

	/**
	 * Whether an offer is inside its validity dates today.
	 *
	 * @param  string $dende YYYY-MM-DD or ''.
	 * @param  string $ata   YYYY-MM-DD or ''.
	 * @param  string $hoxe  YYYY-MM-DD.
	 * @return bool
	 */
	public static function vixente( string $dende, string $ata, string $hoxe ): bool {
		if ( '' !== $dende && '0000-00-00' !== $dende && $hoxe < $dende ) {
			return false;
		}

		return '' === $ata || '0000-00-00' === $ata || $hoxe <= $ata;
	}

	/**
	 * 1.117.0: what to do when the junta approves an application (or passes
	 * a contact to collaborating shop) with a login email that may already
	 * belong to a shop:
	 *
	 * - 'nova'   no shop has it: a new one is created;
	 * - 'volver' a shop that left by itself or by its end date: that shop
	 *            is reactivated and gets the new data (never a second one);
	 * - 'xunta'  a shop the junta removed (or an inactive one of unknown
	 *            removal): nothing happens, the junta reactivates it by hand
	 *            if it wants it back;
	 * - 'activo' a shop in the network: nothing happens (duplicate email).
	 *
	 * @param  array<string,mixed>|null $c Shop row (estado, baixa_tipo) or null.
	 * @return string
	 */
	public static function volta_comercio( ?array $c ): string {
		if ( null === $c ) {
			return 'nova';
		}
		if ( 'inactivo' !== (string) ( $c['estado'] ?? '' ) ) {
			return 'activo';
		}

		return in_array( (string) ( $c['baixa_tipo'] ?? '' ), array( 'propia', 'remate' ), true ) ? 'volver' : 'xunta';
	}

	/**
	 * 1.117.0: whether a contact of the registry counts as a collaborating
	 * shop. A contact linked to a shop follows that shop: it counts while the
	 * shop is in the network (`comercio_activo`) and not once it left,
	 * whatever its state says. Otherwise its state decides («Colaborador»).
	 * When the row does not say whether the shop is in the network (no
	 * `comercio_activo`), the link alone counts, as until 1.116.0.
	 *
	 * @param  array<string,mixed> $c Contact row.
	 * @return bool
	 */
	public static function contacto_colaborador( array $c ): bool {
		if ( (int) ( $c['comercio_id'] ?? 0 ) > 0 ) {
			return (bool) ( $c['comercio_activo'] ?? true );
		}

		return 'colaborador' === (string) ( $c['estado'] ?? '' );
	}

	/**
	 * 1.117.0: ids of the offers of a publication that were never announced
	 * (`publicada_ts` 0). Only these are marked announced, and only once the
	 * post exists: an approved offer that does not start yet is not in the
	 * groups (not in force), so it waits for the first publication after its
	 * start.
	 *
	 * @param  array<int,array<string,mixed>> $grupos ANPA_Socios_Colab_Service::publicas().
	 * @return array<int,int>
	 */
	public static function sen_anunciar( array $grupos ): array {
		$ids = array();
		foreach ( $grupos as $g ) {
			foreach ( (array) ( $g['ofertas'] ?? array() ) as $o ) {
				$id = (int) ( $o['id'] ?? 0 );
				if ( $id > 0 && (int) ( $o['publicada_ts'] ?? 0 ) <= 0 ) {
					$ids[ $id ] = $id;
				}
			}
		}

		return array_values( $ids );
	}

	/**
	 * Uses left for a family: null when the offer has no limit.
	 *
	 * @param  int $usos_familia Uses per family (0 = unlimited).
	 * @param  int $usados       Uses the family already had (not undone).
	 * @return int|null
	 */
	public static function restan( int $usos_familia, int $usados ): ?int {
		if ( $usos_familia <= 0 ) {
			return null;
		}

		return max( 0, $usos_familia - max( 0, $usados ) );
	}

	/**
	 * The uses limit as people read it (1.106.0): «Sen límite de usos», «Un
	 * uso por familia», «3 usos por familia», «Un uso ao día por familia»…
	 *
	 * @param  int    $usos    Uses per family (0 = unlimited).
	 * @param  string $periodo One of PERIODOS ('total' when unknown).
	 * @return string
	 */
	public static function texto_usos( int $usos, string $periodo = 'total' ): string {
		if ( $usos <= 0 ) {
			return 'Sen límite de usos';
		}
		if ( 'dia' === $periodo ) {
			return 1 === $usos ? 'Un uso ao día por familia' : sprintf( '%d usos ao día por familia', $usos );
		}

		return 1 === $usos ? 'Un uso por familia' : sprintf( '%d usos por familia', $usos );
	}

	/**
	 * Unix time of local midnight of the day of a moment (1.106.0), for the
	 * daily uses limit. A day with a DST change still starts at its own 00:00.
	 *
	 * @param  int           $agora Unix time.
	 * @param  \DateTimeZone $tz    Site time zone.
	 * @return int
	 */
	public static function inicio_dia( int $agora, \DateTimeZone $tz ): int {
		$d = ( new \DateTimeImmutable( '@' . $agora ) )->setTimezone( $tz )->setTime( 0, 0, 0 );

		return $d->getTimestamp();
	}

	/**
	 * The first characters of a keyed hash, in the code alphabet.
	 *
	 * @param  string $mensaxe What is derived (e.g. "familia|12|1").
	 * @param  string $segredo Secret key.
	 * @param  int    $lonx    Characters wanted (at most 51).
	 * @return string
	 */
	public static function derivar( string $mensaxe, string $segredo, int $lonx ): string {
		$bin  = hash_hmac( 'sha256', $mensaxe, $segredo, true );
		$bits = '';
		$n    = strlen( $bin );
		for ( $i = 0; $i < $n; $i++ ) {
			$bits .= str_pad( decbin( ord( $bin[ $i ] ) ), 8, '0', STR_PAD_LEFT );
		}
		$lonx = max( 1, min( intdiv( strlen( $bits ), 5 ), $lonx ) );
		$out  = '';
		for ( $i = 0; $i < $lonx; $i++ ) {
			$out .= self::ALFABETO[ (int) bindec( substr( $bits, $i * 5, 5 ) ) ];
		}

		return $out;
	}

	/**
	 * The card code of a family (same family + version = same code).
	 *
	 * @param  int    $familia_id Family id.
	 * @param  int    $version    Card version (renewing bumps it).
	 * @param  string $segredo    Secret key.
	 * @return string
	 */
	public static function codigo_familia( int $familia_id, int $version, string $segredo ): string {
		return self::derivar( 'familia|' . $familia_id . '|' . $version, $segredo, self::FAMILIA_LONXITUDE );
	}

	/**
	 * The key of a shop (same shop + version = same key).
	 *
	 * @param  int    $comercio_id Shop id.
	 * @param  int    $version     QR version (renewing bumps it).
	 * @param  string $segredo     Secret key.
	 * @return string
	 */
	public static function clave_comercio( int $comercio_id, int $version, string $segredo ): string {
		return self::derivar( 'comercio|' . $comercio_id . '|' . $version, $segredo, self::CLAVE_LONXITUDE );
	}

	/**
	 * Keyed digest a code is looked up by (the code itself is never stored).
	 *
	 * @param  string $codigo  Code, stored form.
	 * @param  string $segredo Secret key.
	 * @return string 64 hex characters.
	 */
	public static function digest( string $codigo, string $segredo ): string {
		return hash_hmac( 'sha256', $codigo, $segredo );
	}

	/**
	 * A typed or scanned code in its stored form, or '' when it cannot be one.
	 * Case, spaces and hyphens do not matter; O reads as 0, I and L as 1.
	 *
	 * @param  mixed $v    Raw value.
	 * @param  int   $lonx Expected length (family code by default).
	 * @return string
	 */
	public static function normalizar_codigo( $v, int $lonx = self::FAMILIA_LONXITUDE ): string {
		$s = is_scalar( $v ) ? strtoupper( (string) $v ) : '';
		if ( strlen( $s ) > 80 ) {
			return '';
		}
		$s = (string) preg_replace( '/[\s\-]+/', '', $s );
		$s = strtr( $s, array( 'O' => '0', 'I' => '1', 'L' => '1' ) );
		if ( strlen( $s ) !== $lonx || strlen( $s ) !== strspn( $s, self::ALFABETO ) ) {
			return '';
		}

		return $s;
	}

	/**
	 * A code as shown to people: groups of four (XXXX-XXXX-XXXX).
	 *
	 * @param  string $codigo Stored form.
	 * @return string
	 */
	public static function formatar_codigo( string $codigo ): string {
		return implode( '-', str_split( $codigo, 4 ) );
	}

	/**
	 * Next weekly batch moment at or after a time.
	 *
	 * @param  int          $agora  Reference Unix time.
	 * @param  int          $dia    ISO weekday (1 = Monday … 7 = Sunday).
	 * @param  int          $hora   Hour 0–23.
	 * @param  int          $minuto Minute 0–59.
	 * @param  DateTimeZone $tz     Site timezone.
	 * @return int Unix time.
	 */
	public static function proximo_lote( int $agora, int $dia, int $hora, int $minuto, DateTimeZone $tz ): int {
		$dia    = max( 1, min( 7, $dia ) );
		$hora   = max( 0, min( 23, $hora ) );
		$minuto = max( 0, min( 59, $minuto ) );
		$d      = ( new DateTimeImmutable( '@' . $agora ) )->setTimezone( $tz );
		$diff   = ( $dia - (int) $d->format( 'N' ) + 7 ) % 7;
		$c      = $d->modify( '+' . $diff . ' days' )->setTime( $hora, $minuto, 0 );
		if ( $c->getTimestamp() < $agora ) {
			$c = $c->modify( '+7 days' )->setTime( $hora, $minuto, 0 );
		}

		return $c->getTimestamp();
	}

	/**
	 * Label of an offer state for people.
	 *
	 * 1.106.0: an approved offer is in force at once; `$publicada` only says
	 * whether a publication already announced it.
	 *
	 * @param  string $estado    State.
	 * @param  bool   $publicada For an approved offer: whether it was already announced.
	 * @return string
	 */
	public static function etiqueta_estado( string $estado, bool $publicada = true ): string {
		if ( self::APROBADA === $estado && ! $publicada ) {
			return 'Aprobada: en vigor, pendente de anunciar';
		}
		$m = array(
			self::PENDENTE  => 'Pendente de aprobación',
			self::APROBADA  => 'Aprobada: en vigor',
			self::REXEITADA => 'Non aprobada',
			self::RETIRADA  => 'Retirada',
		);

		return $m[ $estado ] ?? $estado;
	}

	/**
	 * 1.109.0: cleans and checks an application sent with the public form
	 * «Quero colaborar». The shop rules (limpar_comercio()) do the shared
	 * fields; `categoria` is always in `datos` ('' when not chosen).
	 *
	 * 1.109.0: optional `colabora_ata` (last day of the collaboration, '' =
	 * no end date), checked against `$hoxe` (UTC today when '').
	 *
	 * 1.120.0: with `$obrigatorios` (what the shop sends from the public
	 * form) the category, the phone (a Spanish number) and the address are
	 * required (obrigatorios_comercio(), telefono_estrito()). Without it (the
	 * junta, correcting an application in Captación) they may be empty and
	 * the phone is kept as typed, as on the junta's other paths: an older
	 * application never blocks it.
	 *
	 * @param  array<string,mixed> $in           Raw fields.
	 * @param  string              $hoxe         Today, YYYY-MM-DD ('' = UTC today).
	 * @param  bool                $obrigatorios Whether category, phone and address are required.
	 * @return array{datos:array<string,string>,erros:array<string,string>}
	 */
	public static function limpar_solicitude( array $in, string $hoxe = '', bool $obrigatorios = false ): array {
		$r = self::limpar_comercio( array_merge( $in, array( 'categoria' => $in['categoria'] ?? '' ) ) );
		$d = $r['datos'];
		$e = $r['erros'];
		if ( $obrigatorios ) {
			list( $d, $e ) = self::telefono_estrito( $d, $e );
			$e            += self::obrigatorios_comercio( $d, true );
		}

		$d['cargo']   = self::texto( $in['cargo'] ?? '', 60 );
		$d['vantaxe'] = self::parrafo( $in['vantaxe'] ?? '', 400 );
		if ( self::lonxitude( $d['responsable'] ) < 2 ) {
			$e['responsable'] = 'Escribe o nome da persoa de contacto.';
		}
		if ( '' === $d['email'] ) {
			$e['email'] = 'Escribe o correo electrónico.';
		}
		if ( self::lonxitude( $d['vantaxe'] ) < 5 ) {
			$e['vantaxe'] = 'Conta que vantaxe ofrecerías ás familias socias (polo menos 5 caracteres).';
		}
		$ata = self::limpar_data_remate( $in['colabora_ata'] ?? '', '' !== $hoxe ? $hoxe : gmdate( 'Y-m-d' ) );
		if ( '' !== $ata['erro'] ) {
			$e['colabora_ata'] = $ata['erro'];
		}
		$d['colabora_ata'] = $ata['valor'];
		// 1.121.0: `instagram` after the web, only when sent (a correction
		// form without it keeps the stored one).
		$orde = array( 'nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'url_web', 'instagram', 'descricion', 'vantaxe', 'colabora_ata' );
		$out  = array();
		foreach ( $orde as $k ) {
			if ( 'instagram' === $k && ! array_key_exists( 'instagram', $d ) ) {
				continue;
			}
			$out[ $k ] = (string) ( $d[ $k ] ?? '' );
			// 1.123.0: the place of the address follows the street, when sent.
			if ( 'enderezo' === $k ) {
				foreach ( array( 'lugar', 'parroquia', 'concello', 'provincia' ) as $l ) {
					if ( array_key_exists( $l, $d ) ) {
						$out[ $l ] = (string) $d[ $l ];
					}
				}
			}
		}

		return array( 'datos' => $out, 'erros' => $e );
	}

	/**
	 * 1.117.0: free-text fields of «Quero colaborar» the spam rules read (the
	 * shop's own «Web» field is not one: it holds its address).
	 */
	const SOLICITUDE_CAMPOS_TEXTO = array( 'nome', 'responsable', 'cargo', 'enderezo', 'descricion', 'vantaxe' );

	/** 1.117.0: web addresses allowed in all those fields together. */
	const SOLICITUDE_URLS_MAX = 2;

	/**
	 * 1.117.0: new applications the whole site takes per hour and per day
	 * (any IP, any address). A real ANPA gets a few a year; a botnet with many
	 * IPs must not be able to mail codes to strangers or fill the table.
	 */
	const ADHESION_GLOBAL_HORA = 20;
	const ADHESION_GLOBAL_DIA  = 60;

	/**
	 * 1.117.0: content rules against spam in an application, read on the RAW
	 * fields (before tags are stripped): more than SOLICITUDE_URLS_MAX web
	 * addresses in the free-text fields, HTML links or BBCode, the same text
	 * in every filled field, or a name made of digits or mostly symbols. The
	 * messages are for a real person, like any other validation error.
	 *
	 * @param  array<string,mixed> $in Raw fields.
	 * @return array<string,string> Errors by field ([] = nothing found).
	 */
	public static function spam_solicitude( array $in ): array {
		$campos = array();
		foreach ( self::SOLICITUDE_CAMPOS_TEXTO as $k ) {
			$campos[ $k ] = isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : '';
		}
		$e = array();

		// Markup: an HTML link, BBCode or an href.
		foreach ( $campos as $k => $v ) {
			if ( 1 === preg_match( '/<\s*a[\s>]|\[\/?(?:url|link)\b|href\s*=/iu', $v ) ) {
				$e[ $k ] = 'Escribe só texto, sen ligazóns nin código.';
			}
		}

		// Web addresses: a couple are fine (a social profile…), more is spam.
		$urls = array();
		foreach ( $campos as $k => $v ) {
			$n = preg_match_all( '~(?:https?://|www\.)\S+~iu', $v );
			if ( $n > 0 ) {
				$urls[ $k ] = (int) $n;
			}
		}
		if ( array_sum( $urls ) > self::SOLICITUDE_URLS_MAX ) {
			foreach ( array_keys( $urls ) as $k ) {
				$e[ $k ] = $e[ $k ] ?? 'Hai demasiadas ligazóns. Pon a web do establecemento no campo «Web» e quita as demais.';
			}
		}

		// The same text in every filled field (at least three of them).
		$cheos = array();
		foreach ( $campos as $k => $v ) {
			$n = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $v ) ) ) : strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $v ) ) );
			if ( '' !== $n ) {
				$cheos[ $k ] = $n;
			}
		}
		if ( count( $cheos ) >= 3 && 1 === count( array_unique( $cheos ) ) ) {
			foreach ( array_keys( $cheos ) as $k ) {
				$e[ $k ] = $e[ $k ] ?? 'Cada campo leva o seu dato: escribiches o mesmo texto en todos.';
			}
		}

		// Names: not only digits, and at least half letters.
		$nomes = array(
			'nome'        => 'Escribe o nome do establecemento con letras.',
			'responsable' => 'Escribe o nome da persoa de contacto con letras.',
		);
		foreach ( $nomes as $k => $msx ) {
			if ( ! isset( $e[ $k ] ) && self::nome_sospeitoso( $campos[ $k ] ) ) {
				$e[ $k ] = $msx;
			}
		}

		return $e;
	}

	/**
	 * 1.117.0: whether a name is only digits or has more symbols than letters
	 * (spaces do not count). An empty name is left to the normal checks.
	 *
	 * @param  string $nome Raw name.
	 * @return bool
	 */
	public static function nome_sospeitoso( string $nome ): bool {
		$s = (string) preg_replace( '/\s+/u', '', strip_tags( $nome ) );
		if ( '' === $s ) {
			return false;
		}
		if ( 1 === preg_match( '/^\d+$/u', $s ) ) {
			return true;
		}
		$letras = preg_match_all( '/\p{L}/u', $s );
		$total  = self::lonxitude( $s );

		return ( $total - (int) $letras ) * 2 > $total;
	}

	/**
	 * 1.117.0: the site-wide cap of new applications (ADHESION_GLOBAL_HORA in
	 * the last hour, ADHESION_GLOBAL_DIA in the last 24 hours). Pure: the
	 * caller keeps the history and holds a lock around read and write.
	 *
	 * @param  array<int,mixed> $hist  Times of the applications taken (Unix).
	 * @param  int              $agora Now.
	 * @return array{pasa:bool,periodo:string,hist:array<int,int>} `periodo` is
	 *         'hora' or 'dia' when it does not pass ('' when it does); `hist`
	 *         is the history to store (with `$agora` when it passes).
	 */
	public static function tope_adhesions( array $hist, int $agora ): array {
		$dia = array();
		foreach ( $hist as $ts ) {
			$ts = (int) $ts;
			if ( $ts > $agora - 86400 && $ts <= $agora ) {
				$dia[] = $ts;
			}
		}
		$hora = 0;
		foreach ( $dia as $ts ) {
			if ( $ts > $agora - 3600 ) {
				++$hora;
			}
		}
		if ( count( $dia ) >= self::ADHESION_GLOBAL_DIA ) {
			return array( 'pasa' => false, 'periodo' => 'dia', 'hist' => $dia );
		}
		if ( $hora >= self::ADHESION_GLOBAL_HORA ) {
			return array( 'pasa' => false, 'periodo' => 'hora', 'hist' => $dia );
		}
		$dia[] = $agora;

		return array( 'pasa' => true, 'periodo' => '', 'hist' => $dia );
	}

	/**
	 * 1.109.0: reasons the junta may give when it removes a shop, in the
	 * order they are shown.
	 *
	 * @return array<string,string> Slug => label.
	 */
	public static function motivos_baixa(): array {
		return array(
			'non_aplica' => 'Deixou de aplicar as vantaxes publicadas',
			'incumpre'   => 'Incumpriu o acordo de colaboración',
			'queixas'    => 'Queixas reiteradas das familias',
			'datos'      => 'Os datos ou as vantaxes non se corresponden coa realidade',
			'pechou'     => 'O establecemento pechou ou cambiou de actividade',
			'peticion'   => 'A petición do establecemento',
			'outro'      => 'Outro motivo',
		);
	}

	/**
	 * 1.109.0: the type of removal a reason means: asked by the shop
	 * ('propia') or decided by the junta ('xunta').
	 *
	 * @param  string $motivo Slug of motivos_baixa().
	 * @return string
	 */
	public static function tipo_de_motivo( string $motivo ): string {
		return 'peticion' === $motivo ? 'propia' : 'xunta';
	}

	/**
	 * 1.109.0: cleans and checks the reason of a removal by the junta.
	 *
	 * @param  array<string,mixed> $in Raw fields: motivo, texto.
	 * @return array{datos:array{motivo:string,texto:string},erros:array<string,string>}
	 */
	public static function limpar_baixa( array $in ): array {
		$motivo = is_scalar( $in['motivo'] ?? null ) ? strtolower( trim( (string) $in['motivo'] ) ) : '';
		$texto  = self::texto( $in['texto'] ?? '', self::BAIXA_TEXTO_MAX );
		$e      = array();
		if ( ! isset( self::motivos_baixa()[ $motivo ] ) ) {
			$motivo      = '';
			$e['motivo'] = 'Escolle o motivo da baixa.';
		}
		if ( 'outro' === $motivo && self::lonxitude( $texto ) < 3 ) {
			$e['texto'] = 'Escribe o motivo da baixa.';
		}

		return array(
			'datos' => array( 'motivo' => $motivo, 'texto' => $texto ),
			'erros' => $e,
		);
	}

	/**
	 * 1.109.0: cleans and checks the last day of a collaboration. '' (or
	 * null) means it has no end date.
	 *
	 * @param  mixed  $in   Raw value.
	 * @param  string $hoxe Today, YYYY-MM-DD.
	 * @return array{valor:string,erro:string}
	 */
	public static function limpar_data_remate( $in, string $hoxe ): array {
		if ( null === $in || ( is_scalar( $in ) && '' === trim( (string) $in ) ) ) {
			return array( 'valor' => '', 'erro' => '' );
		}
		$d = is_scalar( $in ) ? self::data( trim( (string) $in ) ) : '';
		if ( '' === $d ) {
			return array( 'valor' => '', 'erro' => 'A data de fin non é unha data válida.' );
		}
		if ( $d < $hoxe ) {
			return array( 'valor' => '', 'erro' => 'A data de fin non pode ser anterior a hoxe.' );
		}
		$max = '' !== self::data( $hoxe )
			? ( new \DateTimeImmutable( $hoxe . ' 00:00:00', new \DateTimeZone( 'UTC' ) ) )->modify( '+' . self::REMATE_ANOS_MAX . ' years' )->format( 'Y-m-d' )
			: '';
		if ( '' !== $max && $d > $max ) {
			return array( 'valor' => '', 'erro' => sprintf( 'A data de fin non pode ser máis de %d anos despois de hoxe.', self::REMATE_ANOS_MAX ) );
		}

		return array( 'valor' => $d, 'erro' => '' );
	}

	/**
	 * 1.109.0: whether a collaboration has ended (its last day has passed).
	 *
	 * @param  string $ata  Last day included, YYYY-MM-DD or ''.
	 * @param  string $hoxe Today, YYYY-MM-DD.
	 * @return bool
	 */
	public static function colaboracion_rematada( string $ata, string $hoxe ): bool {
		if ( '' === $ata || '0000-00-00' === $ata ) {
			return false;
		}

		return $ata < $hoxe;
	}

	/**
	 * 1.109.0: the collaboration period as people read it.
	 *
	 * @param  string $ata Last day included, YYYY-MM-DD or ''.
	 * @return string
	 */
	public static function texto_colaboracion( string $ata ): string {
		$d = self::data( $ata );
		if ( '' === $d ) {
			return 'Sen data de fin';
		}

		return 'Ata o ' . substr( $d, 8, 2 ) . '/' . substr( $d, 5, 2 ) . '/' . substr( $d, 0, 4 );
	}

	/**
	 * 1.109.0: the standard message sent when an application to join is not
	 * accepted (the junta may change it, and edit it before each sending).
	 *
	 * @return string
	 */
	public static function mensaxe_rexeitamento_defecto(): string {
		return "Grazas polo voso interese en colaborar coa ANPA.\n\n"
			.'Despois de revisar a solicitude, a xunta directiva decidiu non incorporar polo de agora o voso establecemento á Rede de Colaboradores. '
			. 'Se tedes calquera dúbida, podedes responder a este correo.';
	}

	/**
	 * 1.109.0: cleans and checks a business of the junta's contacts registry.
	 *
	 * `contactado_ts` comes as a 'Y-m-d' date (midnight of that day in `$tz`,
	 * UTC when none), as a Unix time, or empty (0). `contactado_por` is in
	 * `datos` only when the input has the key.
	 *
	 * @param  array<string,mixed> $in Raw fields.
	 * @param  \DateTimeZone|null  $tz Time zone of the typed date.
	 * @return array{datos:array<string,string|int>,erros:array<string,string>}
	 */
	public static function limpar_contacto( array $in, ?\DateTimeZone $tz = null ): array {
		$email  = strtolower( self::texto( $in['email'] ?? '', 190 ) );
		$estado = is_scalar( $in['estado'] ?? null ) ? strtolower( trim( (string) $in['estado'] ) ) : '';
		$estado = '' === $estado ? 'pendente' : $estado;
		$cat    = is_scalar( $in['categoria'] ?? null ) ? strtolower( trim( (string) $in['categoria'] ) ) : '';
		$d      = array(
			'nome'          => self::texto( $in['nome'] ?? '', 120 ),
			'categoria'     => ( '' === $cat || isset( self::categorias()[ $cat ] ) ) ? $cat : '',
			'persoa'        => self::texto( $in['persoa'] ?? '', 60 ),
			'telefono'      => self::texto( $in['telefono'] ?? '', 30 ),
			'email'         => $email,
			'estado'        => isset( self::ESTADOS_CONTACTO[ $estado ] ) ? $estado : 'pendente',
			'contactado_ts' => 0,
			'observacions'  => self::parrafo( $in['observacions'] ?? '', 1000 ),
		);
		// 1.123.0: the address (street and place), only when sent.
		if ( array_key_exists( 'enderezo', $in ) ) {
			$d['enderezo'] = self::texto( $in['enderezo'], 200 );
		}
		$d      = self::completar_lugar( $in, $d );
		$e      = array();
		if ( self::lonxitude( $d['nome'] ) < 2 ) {
			$e['nome'] = 'Escribe o nome do establecemento.';
		}
		if ( '' !== $cat && '' === $d['categoria'] ) {
			$e['categoria'] = 'Escolle unha categoría da lista.';
		}
		if ( '' !== $email && false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$e['email'] = 'O correo non é válido.';
		}
		if ( ! isset( self::ESTADOS_CONTACTO[ $estado ] ) ) {
			$e['estado'] = 'Escolle un estado da lista.';
		}
		$cru = $in['contactado_ts'] ?? ( $in['contactado_data'] ?? '' );
		if ( is_int( $cru ) || ( is_string( $cru ) && 1 === preg_match( '/^\s*\d{9,10}\s*$/', $cru ) ) ) {
			$d['contactado_ts'] = max( 0, (int) $cru );
		} elseif ( is_scalar( $cru ) && '' !== trim( (string) $cru ) ) {
			$data = self::data( $cru );
			if ( '' === $data ) {
				$e['contactado_ts'] = 'A data non é válida.';
			} else {
				$dt                 = \DateTimeImmutable::createFromFormat( '!Y-m-d', $data, $tz ?? new \DateTimeZone( 'UTC' ) );
				$d['contactado_ts'] = $dt instanceof \DateTimeImmutable ? max( 0, $dt->getTimestamp() ) : 0;
			}
		}
		if ( array_key_exists( 'contactado_por', $in ) ) {
			$d['contactado_por'] = self::texto( $in['contactado_por'], 190 );
		}
		// 1.121.0: the web and the Instagram of the business, only when sent
		// (a form without them keeps the stored ones).
		if ( array_key_exists( 'web', $in ) ) {
			$d['web'] = self::texto( $in['web'], 512 );
			if ( '' !== $d['web'] && '' === self::web_publica( $d['web'] ) ) {
				$e['web'] = 'A web debe comezar por http:// ou https://.';
			}
		}
		if ( array_key_exists( 'instagram', $in ) ) {
			list( $d['instagram'], $erro ) = self::limpar_instagram( $in['instagram'] );
			if ( '' !== $erro ) {
				$e['instagram'] = $erro;
			}
		}
		// 1.122.0: the link of the logo (still to download, or the one it came
		// from) and the «Logo para revisar» mark, only when sent.
		if ( array_key_exists( 'logo_orixe', $in ) ) {
			$d['logo_orixe'] = self::texto( $in['logo_orixe'], self::LIGAZON_IMAXE_MAX );
			if ( '' !== $d['logo_orixe'] && '' === self::web_publica( $d['logo_orixe'] ) ) {
				$e['logo_orixe'] = 'O enlace á imaxe ten que comezar por http:// ou https://.';
			}
		}
		if ( array_key_exists( 'logo_revisar', $in ) ) {
			$d['logo_revisar'] = self::si( $in['logo_revisar'] ) ? 1 : 0;
		}

		return array( 'datos' => $d, 'erros' => $e );
	}

	/** 1.122.0: longest image link kept (the column `logo_orixe`). */
	const LIGAZON_IMAXE_MAX = 500;

	/**
	 * 1.122.0: whether a logo is doubtful and the junta should look at it:
	 * more than twice as wide as tall, or the name of the file it came from
	 * looks like a screenshot. A doubtful logo is loaded anyway.
	 *
	 * @param  int    $ancho Width in pixels of the original.
	 * @param  int    $alto  Height in pixels of the original.
	 * @param  string $nome  Name of the file or the link it came from.
	 * @return bool
	 */
	public static function imaxe_dubidosa( int $ancho, int $alto, string $nome ): bool {
		return $ancho > 2 * $alto || 1 === preg_match( '/captura|screenshot|pantalla|whatsapp/i', $nome );
	}

	/**
	 * 1.109.0: a business name in the form duplicates are found by: lower
	 * case, no accents, no punctuation, no legal suffix at the end (S.L.,
	 * S.A., S.L.U., S.Coop., C.B.…), single spaces.
	 *
	 * @param  string $s Name.
	 * @return string
	 */
	public static function normalizar_nome( string $s ): string {
		$s = self::texto( $s, 200 );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		$s = strtr(
			$s,
			array(
				'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
				'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
				'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
				'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
				'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
				'ñ' => 'n', 'ç' => 'c', 'ª' => 'a', 'º' => 'o',
			)
		);
		$s      = trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
		$tokens = '' === $s ? array() : explode( ' ', $s );
		// Legal forms, as the tokens they leave once the punctuation is gone.
		$sufixos = array(
			array( 's', 'l', 'u' ),
			array( 's', 'l', 'l' ),
			array( 's', 'a', 'u' ),
			array( 's', 'l' ),
			array( 's', 'a' ),
			array( 's', 'c' ),
			array( 'c', 'b' ),
			array( 's', 'coop' ),
			array( 'slu' ),
			array( 'sll' ),
			array( 'sau' ),
			array( 'sl' ),
			array( 'sa' ),
			array( 'scoop' ),
			array( 'coop' ),
			array( 'cb' ),
		);
		do {
			$quitado = false;
			foreach ( $sufixos as $suf ) {
				$n = count( $suf );
				if ( count( $tokens ) > $n && array_slice( $tokens, -$n ) === $suf ) {
					$tokens  = array_slice( $tokens, 0, -$n );
					$quitado = true;
					break;
				}
			}
		} while ( $quitado );

		return substr( implode( ' ', $tokens ), 0, 120 );
	}

	/**
	 * 1.109.0: cleans the collaboration agreement the junta publishes: plain
	 * text (tags stripped, line breaks kept), at most ACORDO_MAX characters.
	 *
	 * @param  string $texto Raw text.
	 * @return array{texto:string,erro:string}
	 */
	public static function limpar_acordo( string $texto ): array {
		$t = self::parrafo( $texto, self::ACORDO_MAX );
		$e = self::lonxitude( $t ) < self::ACORDO_MIN
			? sprintf( 'O texto do acordo debe ter polo menos %d caracteres.', self::ACORDO_MIN )
			: '';

		return array( 'texto' => $t, 'erro' => $e );
	}

	/** 1.117.0: longest clause title («7. Sen custo.») recognised as such. */
	const ACORDO_TITULO_CLAUSULA_MAX = 80;

	/**
	 * 1.117.0: the structure of the agreement for display. The stored text is
	 * still plain text; this only reads it:
	 *  - the first non-empty line is the title (unless it is a clause);
	 *  - a line «N. Title. rest» is a clause (number and title in bold);
	 *  - other lines are paragraphs; consecutive lines continue the block
	 *    above (joined with "\n") and empty lines close it;
	 *  - «**text**» on one line is bold; an unclosed «**» or an empty pair
	 *    stays as literal text. No markup is ever read from the text.
	 *
	 * Mirrored line by line by bloques() in assets/js/colab-acordo.js: both
	 * must give the same structure (tests/fixtures/acordo-casos.json).
	 *
	 * @param  string $texto Agreement text.
	 * @return array<int,array{tipo:string,numero?:string,titulo?:string,anacos:array<int,array{texto:string,forte:bool}>}>
	 */
	public static function acordo_bloques( string $texto ): array {
		$linhas   = preg_split( '/\r\n|\r|\n/', $texto );
		$bloques  = array();
		$aberto   = false; // Whether the last block takes more lines.
		$primeira = true;
		foreach ( is_array( $linhas ) ? $linhas : array() as $linha ) {
			$linha = (string) preg_replace( '/^[ \t]+|[ \t]+$/', '', (string) $linha );
			if ( '' === $linha ) {
				$aberto = false;
				continue;
			}
			$clausula = self::acordo_clausula( $linha );
			if ( $primeira && null === $clausula ) {
				$bloques[] = array( 'tipo' => 'titulo', 'anacos' => self::acordo_anacos( $linha ) );
				$primeira  = false;
				$aberto    = false;
				continue;
			}
			$primeira = false;
			if ( null !== $clausula ) {
				$bloques[] = $clausula;
				$aberto    = true;
				continue;
			}
			if ( $aberto && array() !== $bloques ) {
				$i                       = count( $bloques ) - 1;
				$bloques[ $i ]['anacos'] = self::acordo_xuntar( array_merge( $bloques[ $i ]['anacos'], array( array( 'texto' => "\n", 'forte' => false ) ), self::acordo_anacos( $linha ) ) );
				continue;
			}
			$bloques[] = array( 'tipo' => 'paragrafo', 'anacos' => self::acordo_anacos( $linha ) );
			$aberto    = true;
		}

		return $bloques;
	}

	/**
	 * 1.117.0: the agreement as HTML (see acordo_bloques()): every piece of
	 * text escaped; only <h4>, <p>, <strong> and <br> are written here.
	 *
	 * @param  string $texto Agreement text.
	 * @return string HTML.
	 */
	public static function acordo_html( string $texto ): string {
		$esc = static function ( string $s ): string {
			return function_exists( 'esc_html' ) ? (string) esc_html( $s ) : htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
		};
		$out = '';
		foreach ( self::acordo_bloques( $texto ) as $b ) {
			$corpo = '';
			foreach ( $b['anacos'] as $a ) {
				$t      = str_replace( "\n", '<br>', $esc( $a['texto'] ) );
				$corpo .= $a['forte'] && 'titulo' !== $b['tipo'] ? '<strong>' . $t . '</strong>' : $t;
			}
			if ( 'titulo' === $b['tipo'] ) {
				$out .= '<h4 class="anpa-acordo-titulo">' . $corpo . '</h4>';
			} elseif ( 'clausula' === $b['tipo'] ) {
				$out .= '<p class="anpa-acordo-clausula"><strong class="anpa-acordo-clausula-titulo">' . $esc( $b['numero'] . '. ' . $b['titulo'] . '.' ) . '</strong>' . ( '' !== $corpo ? ' ' . $corpo : '' ) . '</p>';
			} else {
				$out .= '<p class="anpa-acordo-parrafo">' . $corpo . '</p>';
			}
		}

		return '' !== $out ? '<div class="anpa-acordo">' . $out . '</div>' : '';
	}

	/**
	 * 1.117.0: the agreement without the bold marks, for places that only
	 * take plain text (the «**» of a closed pair go; everything else stays).
	 *
	 * @param  string $texto Agreement text.
	 * @return string
	 */
	public static function acordo_sen_marcas( string $texto ): string {
		$linhas = preg_split( '/\r\n|\r|\n/', $texto );
		$out    = array();
		foreach ( is_array( $linhas ) ? $linhas : array() as $linha ) {
			$out[] = implode( '', array_column( self::acordo_anacos( (string) $linha, false ), 'texto' ) );
		}

		return implode( "\n", $out );
	}

	// ── 1.118.0: factory text and variables of the agreement ─────────

	/**
	 * 1.118.0: the variables an agreement text may carry => the datum each one
	 * takes ('' = {{anpa_datos}}, composed from the NIF, registry and address).
	 */
	const ACORDO_VARIABLES = array(
		'anpa_nome'     => 'nome',
		'anpa_correo'   => 'correo',
		'anpa_nif'      => 'nif',
		'anpa_enderezo' => 'enderezo',
		'anpa_rexistro' => 'rexistro',
		'anpa_datos'    => '',
	);

	/** 1.118.0: what {{anpa_datos}} needs to be published (the registry entry is optional). */
	const ACORDO_DATOS_OBRIGATORIOS = array( 'nif', 'enderezo' );

	/** 1.118.0: longest value of one variable. */
	const ACORDO_VALOR_MAX = 200;

	/** 1.118.0: a variable as written in the text (mirrored in colab-acordo.js). */
	const ACORDO_RE_VARIABLE = '/\{\{([^{}\n]*)\}\}/';

	/**
	 * 1.118.0: the agreement the plugin proposes, with its variables
	 * unresolved. One translatable string per block (title, introduction,
	 * each clause and the contact line), joined by an empty line.
	 *
	 * @return string
	 */
	public static function acordo_fabrica(): string {
		// Translators: keep every {{…}} exactly as it is; they are replaced by the association's data on publishing.
		$b = array(
			__( 'Acordo de colaboración coa Rede de colaboradores da {{anpa_nome}}', 'anpa-socios' ),
			__( 'Este acordo regula a colaboración entre a {{anpa_nome}}{{anpa_datos}} (a ANPA) e o establecemento que solicita sumarse á súa Rede de colaboradores (o establecemento).', 'anpa-socios' ),
			__( '1. Obxecto. O establecemento **ofrece unha ou varias vantaxes ás familias socias** da ANPA. A ANPA **dá a coñecer o establecemento e as súas vantaxes** entre as familias.', 'anpa-socios' ),
			__( '2. Alta. Pode sumarse calquera establecemento da contorna. O establecemento solicita a alta pola web da ANPA. **A xunta directiva revisa a solicitude e decide en última instancia**: pode aprobala, pedir correccións ou, se non a considera adecuada, denegala; en todo caso comunícallo ao establecemento.', 'anpa-socios' ),
			__( '3. Vantaxes. **O establecemento decide libremente as súas vantaxes e condicións**, e pode cambialas ou retiralas cando queira dende o seu panel. Os cambios publícanse despois de que a ANPA os revise. Mentres unha vantaxe estea publicada, **o establecemento comprométese a aplicala** ás familias socias.', 'anpa-socios' ),
			__( '4. Ofertas non acumulables. As vantaxes **non se acumulan** a outras ofertas, rebaixas ou promocións, salvo que o establecemento indique o contrario.', 'anpa-socios' ),
			__( '5. Comprobación da familia. A familia identifícase co **carné de socia da ANPA**. O establecemento compróbao escaneando o código do carné: a web indica se a familia é socia. O establecemento **pode non aplicar a vantaxe se a familia non presenta un carné válido**.', 'anpa-socios' ),
			__( '6. Difusión. A ANPA publica na súa web o nome, o logo, a categoría, a ligazón á web e ao Instagram, a descrición e as vantaxes do establecemento, e o seu teléfono, enderezo e correo **só se o establecemento o autoriza no seu panel**, e pode difundilos polas súas canles de comunicación. O establecemento pode anunciar que colabora coa ANPA e usar o **distintivo de establecemento colaborador** mentres dure o acordo.', 'anpa-socios' ),
			__( '7. Sen custo. **A adhesión é gratuíta. Non hai cotas, comisións nin achegas económicas** entre as partes.', 'anpa-socios' ),
			__( '8. Datos. O establecemento autoriza a ANPA a publicar os datos comerciais que el mesmo facilita (nome, logo, categoría, web, Instagram, descrición e vantaxes). **O teléfono, o enderezo e o correo do establecemento publícanse só se o establecemento o autoriza no seu panel**, e pode retirar a autorización alí cando queira. **Os datos da persoa de contacto (nome e cargo) non se publican**: a ANPA, como responsable, úsaos só para xestionar a Rede e enviar os avisos relacionados con ela, coa base deste acordo, e consérvaos mentres dure a colaboración e, tras a baixa, 24 meses como máximo. Os dereitos de acceso, rectificación, supresión e os demais exércense escribindo a {{anpa_correo}}; a política de privacidade da web dá máis detalle. **O establecemento non recibe datos persoais das familias** e non llelos pedirá para aplicar unha vantaxe. O código de acceso á caixa é persoal do establecemento e **non debe estar á vista do público**.', 'anpa-socios' ),
			__( '9. Responsabilidade. **Cada establecemento responde dos seus produtos, servizos e vantaxes.** A ANPA non intervén nas vendas nin garante un número de clientes. Este acordo **non supón exclusividade** nin relación laboral ou mercantil entre as partes.', 'anpa-socios' ),
			__( '10. Duración e baixa. **O acordo non ten data de fin**, salvo que a xunta directiva ou o establecemento indiquen a data na que remata a colaboración. **O establecemento pode darse de baixa en calquera momento, sen custo**, dende o seu panel ou por correo. A ANPA pode dar de baixa un establecemento que deixe de aplicar as vantaxes publicadas ou incumpra este acordo: comunicaralle os motivos por correo e as súas vantaxes deixarán de estar dispoñibles. A cada comezo de curso, a ANPA avisa por correo a cada establecemento de que segue na Rede e das vantaxes que ten publicadas, e convídao a crear outras novas. O establecemento pode deixar de recibir ese correo dende o seu panel. Se a colaboración xa rematou por decisión do establecemento ou pola data de fin, o correo pregúntalle se quere volver colaborar.', 'anpa-socios' ),
			__( '11. Dúbidas e cambios. A xunta directiva resolve as dúbidas sobre a aplicación deste acordo. **Se a ANPA modifica o texto, avisará os establecementos**, que poderán darse de baixa se non están conformes.', 'anpa-socios' ),
			__( '12. Aceptación. O acordo pode aceptarse **na web**, ao enviar a solicitude, ou **en papel**, asinándoo. Quen o acepta declara que pode actuar en nome do establecemento. Quedan rexistradas a versión aceptada, a data e a persoa que a aceptou. Se se asina en papel, a ANPA pode gardar unha copia do documento asinado, que non se publica.', 'anpa-socios' ),
			__( 'Contacto da ANPA: {{anpa_correo}}', 'anpa-socios' ),
		);

		return implode( "\n\n", $b );
	}

	/**
	 * 1.118.0: one value as it may go into the agreement: one plain line,
	 * without tags, «*», «{» or «}», ACORDO_VALOR_MAX characters at most.
	 *
	 * @param  mixed $v Raw value.
	 * @return string
	 */
	public static function acordo_valor( $v ): string {
		$s = is_scalar( $v ) ? strip_tags( (string) $v ) : '';
		$s = str_replace( array( '*', '{', '}' ), '', $s );
		$s = trim( (string) preg_replace( '/[\s\x00-\x1F\x7F]+/u', ' ', $s ) );

		return trim( function_exists( 'mb_substr' ) ? mb_substr( $s, 0, self::ACORDO_VALOR_MAX ) : substr( $s, 0, self::ACORDO_VALOR_MAX ) );
	}

	/**
	 * 1.118.0: the phrase of {{anpa_datos}} with the data there are, ready to
	 * follow the name: «, con NIF X», «, inscrita no Rexistro…» (or
	 * «, inscrita: Y» when the text does not start with «Rexistro») and
	 * «, con enderezo en Z», joined with «e» (two) or «, e» (three). '' when
	 * there is none.
	 *
	 * @param  string $nif      Cleaned NIF.
	 * @param  string $rexistro Cleaned registry entry.
	 * @param  string $enderezo Cleaned address.
	 * @return string
	 */
	public static function acordo_frase_datos( string $nif, string $rexistro, string $enderezo ): string {
		$p = array();
		if ( '' !== $nif ) {
			/* translators: %s: tax id of the association */
			$p[] = sprintf( __( 'con NIF %s', 'anpa-socios' ), $nif );
		}
		if ( '' !== $rexistro ) {
			$p[] = 0 === stripos( $rexistro, 'rexistro' )
				/* translators: %s: registry entry, starting with «Rexistro…» */
				? sprintf( __( 'inscrita no %s', 'anpa-socios' ), $rexistro )
				/* translators: %s: registry entry */
				: sprintf( __( 'inscrita: %s', 'anpa-socios' ), $rexistro );
		}
		if ( '' !== $enderezo ) {
			/* translators: %s: postal address of the association */
			$p[] = sprintf( __( 'con enderezo en %s', 'anpa-socios' ), $enderezo );
		}
		switch ( count( $p ) ) {
			case 0:
				return '';
			case 1:
				return ', ' . $p[0];
			case 2:
				/* translators: 1, 2: two pieces of data of the association */
				return ', ' . sprintf( __( '%1$s e %2$s', 'anpa-socios' ), $p[0], $p[1] );
			default:
				/* translators: 1, 2, 3: three pieces of data of the association */
				return ', ' . sprintf( __( '%1$s, %2$s, e %3$s', 'anpa-socios' ), $p[0], $p[1], $p[2] );
		}
	}

	/**
	 * 1.118.0: the value of every variable from the association's data
	 * (nome, correo, nif, enderezo, rexistro), each one cleaned. Only the ones
	 * with a value; anpa_datos when there is at least one datum for it.
	 *
	 * @param  array<string,mixed> $datos Data of the association.
	 * @return array<string,string> Variable name => value.
	 */
	public static function acordo_valores( array $datos ): array {
		$d = array();
		foreach ( array( 'nome', 'correo', 'nif', 'enderezo', 'rexistro' ) as $k ) {
			$d[ $k ] = self::acordo_valor( $datos[ $k ] ?? '' );
		}
		$out = array();
		foreach ( self::ACORDO_VARIABLES as $var => $k ) {
			$v = '' === $k ? self::acordo_frase_datos( $d['nif'], $d['rexistro'], $d['enderezo'] ) : $d[ $k ];
			if ( '' !== $v ) {
				$out[ $var ] = $v;
			}
		}

		return $out;
	}

	/**
	 * 1.118.0: puts the values in the text. A variable is «{{name}}» (spaces
	 * around the name allowed, any case); one without a value, or unknown,
	 * stays as it is. Mirrored by resolver() in assets/js/colab-acordo.js
	 * (tests/fixtures/acordo-variables.json).
	 *
	 * @param  string               $texto   Text with variables.
	 * @param  array<string,string> $valores Variable name => value (acordo_valores()).
	 * @return string
	 */
	public static function acordo_substituir( string $texto, array $valores ): string {
		return (string) preg_replace_callback(
			self::ACORDO_RE_VARIABLE,
			static function ( array $m ) use ( $valores ): string {
				$nome = strtolower( (string) preg_replace( '/^[ \t]+|[ \t]+$/', '', $m[1] ) );
				$v    = $valores[ $nome ] ?? '';

				return isset( self::ACORDO_VARIABLES[ $nome ] ) && is_string( $v ) && '' !== $v ? $v : $m[0];
			},
			$texto
		);
	}

	/**
	 * 1.118.0: the text with the association's data in place of its
	 * variables (what is published and frozen in a version).
	 *
	 * @param  string              $texto Text with variables.
	 * @param  array<string,mixed> $datos Data of the association (nome, correo, nif, enderezo, rexistro).
	 * @return string
	 */
	public static function acordo_resolver( string $texto, array $datos ): string {
		return self::acordo_substituir( $texto, self::acordo_valores( $datos ) );
	}

	/**
	 * 1.118.0: what stops the text from being published: the data its
	 * variables need and are empty ('nome', 'correo', 'nif', 'enderezo',
	 * 'rexistro'; {{anpa_datos}} needs ACORDO_DATOS_OBRIGATORIOS) and the
	 * unknown variables, written as they are («{{x}}»). Empty = it can go.
	 *
	 * @param  string              $texto Text with variables.
	 * @param  array<string,mixed> $datos Data of the association.
	 * @return array<int,string>
	 */
	public static function acordo_faltan( string $texto, array $datos ): array {
		$out = array();
		if ( false === preg_match_all( self::ACORDO_RE_VARIABLE, $texto, $m, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $m as $x ) {
			$nome = strtolower( (string) preg_replace( '/^[ \t]+|[ \t]+$/', '', $x[1] ) );
			if ( ! isset( self::ACORDO_VARIABLES[ $nome ] ) ) {
				$out[] = $x[0];
				continue;
			}
			$precisa = '' === self::ACORDO_VARIABLES[ $nome ] ? self::ACORDO_DATOS_OBRIGATORIOS : array( self::ACORDO_VARIABLES[ $nome ] );
			foreach ( $precisa as $k ) {
				if ( '' === self::acordo_valor( $datos[ $k ] ?? '' ) ) {
					$out[] = $k;
				}
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * 1.118.0: whether a text carries any variable.
	 *
	 * @param  string $texto Text.
	 * @return bool
	 */
	public static function acordo_ten_variables( string $texto ): bool {
		return 1 === preg_match( self::ACORDO_RE_VARIABLE, $texto );
	}

	/**
	 * 1.118.0: the stored model of the agreement in force: the text with
	 * variables it came from and the hash of the version it produced, as a
	 * JSON string (so that it travels in the backup as one plain value).
	 *
	 * @param  string $hash   sha256 of the published text.
	 * @param  string $modelo Text with variables.
	 * @return string|null Null when there is nothing to keep.
	 */
	public static function acordo_modelo_gardar( string $hash, string $modelo ): ?string {
		$modelo = self::parrafo( $modelo, self::ACORDO_MAX );
		if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $hash ) || ! self::acordo_ten_variables( $modelo ) ) {
			return null;
		}
		$j = json_encode( array( 'hash' => $hash, 'modelo' => $modelo ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		return is_string( $j ) ? $j : null;
	}

	/**
	 * 1.118.0: reads a stored model (see acordo_modelo_gardar()).
	 *
	 * @param  mixed $raw Stored value.
	 * @return array{hash:string,modelo:string}|null
	 */
	public static function acordo_modelo_ler( $raw ): ?array {
		$d = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $d ) || ! is_string( $d['hash'] ?? null ) || ! is_string( $d['modelo'] ?? null ) ) {
			return null;
		}
		$modelo = self::parrafo( $d['modelo'], self::ACORDO_MAX );
		if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $d['hash'] ) || ! self::acordo_ten_variables( $modelo ) ) {
			return null;
		}

		return array( 'hash' => $d['hash'], 'modelo' => $modelo );
	}

	/**
	 * 1.117.0: a clause line «N. Title. rest» as a block, or null.
	 *
	 * @param  string $linha Trimmed line.
	 * @return array{tipo:string,numero:string,titulo:string,anacos:array<int,array{texto:string,forte:bool}>}|null
	 */
	private static function acordo_clausula( string $linha ): ?array {
		if ( 1 !== preg_match( '/^(\d{1,3})\.[ \t]+([^.]+)\.(?:[ \t]+(.*))?$/su', $linha, $m ) ) {
			return null;
		}
		$titulo = implode( '', array_column( self::acordo_anacos( (string) preg_replace( '/^[ \t]+|[ \t]+$/', '', $m[2] ) ), 'texto' ) );
		if ( '' === $titulo || 1 !== preg_match( '/\p{L}/u', $titulo ) || self::lonxitude( $titulo ) > self::ACORDO_TITULO_CLAUSULA_MAX ) {
			return null;
		}

		return array(
			'tipo'   => 'clausula',
			'numero' => $m[1],
			'titulo' => $titulo,
			'anacos' => self::acordo_anacos( (string) ( $m[3] ?? '' ) ),
		);
	}

	/**
	 * 1.117.0: one line cut into plain and bold pieces («**…**» on that line).
	 *
	 * @param  string $s     Line.
	 * @param  bool   $xunta Merge neighbours of the same kind.
	 * @return array<int,array{texto:string,forte:bool}>
	 */
	private static function acordo_anacos( string $s, bool $xunta = true ): array {
		$out = array();
		$buf = '';
		$i   = 0;
		$n   = strlen( $s );
		while ( $i < $n ) {
			$a = strpos( $s, '**', $i );
			if ( false === $a ) {
				break;
			}
			$b = strpos( $s, '**', $a + 2 );
			if ( false === $b ) {
				break;
			}
			$dentro = substr( $s, $a + 2, $b - $a - 2 );
			if ( '' === trim( $dentro, " \t" ) ) {
				// An empty pair («****», «** **») stays as plain text.
				$buf .= substr( $s, $i, $b + 2 - $i );
				$i    = $b + 2;
				continue;
			}
			$buf .= substr( $s, $i, $a - $i );
			if ( '' !== $buf ) {
				$out[] = array( 'texto' => $buf, 'forte' => false );
				$buf   = '';
			}
			$out[] = array( 'texto' => $dentro, 'forte' => true );
			$i     = $b + 2;
		}
		$buf .= (string) substr( $s, $i );
		if ( '' !== $buf ) {
			$out[] = array( 'texto' => $buf, 'forte' => false );
		}

		return $xunta ? self::acordo_xuntar( $out ) : $out;
	}

	/**
	 * 1.117.0: merges neighbouring pieces of the same kind and drops empty ones.
	 *
	 * @param  array<int,array{texto:string,forte:bool}> $anacos Pieces.
	 * @return array<int,array{texto:string,forte:bool}>
	 */
	private static function acordo_xuntar( array $anacos ): array {
		$out = array();
		foreach ( $anacos as $a ) {
			if ( '' === $a['texto'] ) {
				continue;
			}
			$k = count( $out ) - 1;
			if ( $k >= 0 && $out[ $k ]['forte'] === $a['forte'] ) {
				$out[ $k ]['texto'] .= $a['texto'];
			} else {
				$out[] = $a;
			}
		}

		return $out;
	}

	/**
	 * 1.109.0: a signed form stamp: the time it was issued and a keyed hash of it.
	 *
	 * @param  int    $ts      Unix time it is issued at.
	 * @param  string $segredo Secret key.
	 * @return string
	 */
	public static function selo( int $ts, string $segredo ): string {
		return $ts . '.' . hash_hmac( 'sha256', 'adhesion|' . $ts, $segredo );
	}

	/**
	 * 1.109.0: whether a form stamp is genuine, at least SELO_MIN_SEGUNDOS
	 * old and at most SELO_MAX_SEGUNDOS.
	 *
	 * @param  mixed  $selo    Stamp sent back by the form.
	 * @param  string $segredo Secret key.
	 * @param  int    $agora   Reference time.
	 * @return bool
	 */
	public static function selo_valido( $selo, string $segredo, int $agora ): bool {
		if ( ! is_string( $selo ) || 1 !== preg_match( '/^(\d{1,12})\.([0-9a-f]{64})$/', $selo, $m ) ) {
			return false;
		}
		$ts = (int) $m[1];
		if ( ! hash_equals( hash_hmac( 'sha256', 'adhesion|' . $ts, $segredo ), $m[2] ) ) {
			return false;
		}
		$idade = $agora - $ts;

		return $idade >= self::SELO_MIN_SEGUNDOS && $idade <= self::SELO_MAX_SEGUNDOS;
	}

	/**
	 * 1.109.0: the signed link token of the start-of-course email:
	 * «<id>.<accion>.<caduca_ts>.<nonce>.<hmac-sha256>». The nonce is the
	 * random one stored on the shop row (single use: the row is emptied when
	 * the link is used), so a token is only valid while the row still has it.
	 *
	 * @param  int    $comercio_id Shop id.
	 * @param  string $accion      One of ACCIONS_VOLVER.
	 * @param  int    $caduca      Unix time it stops being valid.
	 * @param  string $nonce       32 hex characters stored on the shop.
	 * @param  string $segredo     Secret key.
	 * @return string '' when an argument cannot be part of a token.
	 */
	public static function token_volver( int $comercio_id, string $accion, int $caduca, string $nonce, string $segredo ): string {
		if ( $comercio_id <= 0 || $caduca <= 0 || ! in_array( $accion, self::ACCIONS_VOLVER, true ) || 1 !== preg_match( '/^[0-9a-f]{32}$/', $nonce ) ) {
			return '';
		}

		return $comercio_id . '.' . $accion . '.' . $caduca . '.' . $nonce . '.' . self::mac_volver( $comercio_id, $accion, $caduca, $nonce, $segredo );
	}

	/**
	 * 1.109.0: the parts of a link token, or null when it does not have the
	 * shape of one (nothing is verified here).
	 *
	 * @param  mixed $token Raw value.
	 * @return array{id:int,accion:string,caduca:int,nonce:string,mac:string}|null
	 */
	public static function ler_token_volver( $token ): ?array {
		if ( ! is_string( $token ) || strlen( $token ) > 200 ) {
			return null;
		}
		if ( 1 !== preg_match( '/^([1-9]\d{0,18})\.(volver|sen_correo)\.([1-9]\d{0,11})\.([0-9a-f]{32})\.([0-9a-f]{64})$/', $token, $m ) ) {
			return null;
		}

		return array(
			'id'     => (int) $m[1],
			'accion' => $m[2],
			'caduca' => (int) $m[3],
			'nonce'  => $m[4],
			'mac'    => $m[5],
		);
	}

	/**
	 * 1.109.0: a link token checked: genuine (constant-time comparison), for
	 * this action and not expired. The caller still compares the nonce with
	 * the one stored on the shop.
	 *
	 * @param  mixed  $token   Raw value.
	 * @param  string $accion  Action the request asks for.
	 * @param  string $segredo Secret key.
	 * @param  int    $agora   Reference time.
	 * @return array{id:int,nonce:string}|null
	 */
	public static function token_volver_valido( $token, string $accion, string $segredo, int $agora ): ?array {
		$t = self::ler_token_volver( $token );
		if ( null === $t ) {
			return null;
		}
		$ok = hash_equals( self::mac_volver( $t['id'], $t['accion'], $t['caduca'], $t['nonce'], $segredo ), $t['mac'] );
		if ( ! $ok || $t['accion'] !== $accion || $agora > $t['caduca'] ) {
			return null;
		}

		return array( 'id' => $t['id'], 'nonce' => $t['nonce'] );
	}

	/**
	 * 1.112.0: the course whose start-of-course email may go out: the active
	 * course, only when it is the one the junta notified last.
	 *
	 * @param  string $notificado Last notified course ('' = none).
	 * @param  string $activo     Active course ('' = none).
	 * @return string The course or ''.
	 */
	public static function curso_notificado( string $notificado, string $activo ): string {
		return ( '' !== $activo && $notificado === $activo ) ? $activo : '';
	}

	/**
	 * 1.109.0: which start-of-course email a shop gets, if any:
	 * 'activo' (in the network), 'volver' (out by itself or by its end date:
	 * invited back), 'xunta' (removed by the junta: never), 'sen_correo'
	 * (opted out) or '' (legacy inactive shop without a type, or an active
	 * shop already past its last day).
	 *
	 * @param  array<string,mixed> $c    Shop row (estado, baixa_tipo, correo_curso, colabora_ata).
	 * @param  string              $hoxe Today, YYYY-MM-DD.
	 * @return string
	 */
	public static function destino_curso( array $c, string $hoxe ): string {
		$estado = (string) ( $c['estado'] ?? '' );
		$tipo   = (string) ( $c['baixa_tipo'] ?? '' );
		$recibe = 0 !== (int) ( $c['correo_curso'] ?? 1 );
		if ( 'activo' === $estado ) {
			if ( self::colaboracion_rematada( (string) ( $c['colabora_ata'] ?? '' ), $hoxe ) ) {
				return '';
			}

			return $recibe ? 'activo' : 'sen_correo';
		}
		if ( 'xunta' === $tipo ) {
			return 'xunta';
		}
		if ( in_array( $tipo, array( 'propia', 'remate' ), true ) ) {
			return $recibe ? 'volver' : 'sen_correo';
		}

		return '';
	}

	/**
	 * 1.109.0: Unix time before which a removal is older than MESES_TRAS_BAIXA.
	 *
	 * @param  int $agora Reference time.
	 * @return int
	 */
	public static function corte_retencion( int $agora ): int {
		return ( new \DateTimeImmutable( '@' . $agora ) )->modify( '-' . self::MESES_TRAS_BAIXA . ' months' )->getTimestamp();
	}

	/**
	 * 1.109.0: whether a removal is old enough for the shop's data to go. A
	 * removal without a time (legacy rows) never is.
	 *
	 * @param  int $baixa_ts Unix time of the removal (0 = unknown).
	 * @param  int $agora    Reference time.
	 * @return bool
	 */
	public static function retencion_vencida( int $baixa_ts, int $agora ): bool {
		return $baixa_ts > 0 && $baixa_ts < self::corte_retencion( $agora );
	}

	/**
	 * 1.109.0: a date as day and month in words («15 de setembro»), '' when
	 * it is not a date.
	 *
	 * @param  string $ymd YYYY-MM-DD.
	 * @return string
	 */
	public static function dia_mes( string $ymd ): string {
		$d = self::data( $ymd );
		if ( '' === $d ) {
			return '';
		}
		$meses = array( 'xaneiro', 'febreiro', 'marzo', 'abril', 'maio', 'xuño', 'xullo', 'agosto', 'setembro', 'outubro', 'novembro', 'decembro' );

		return (int) substr( $d, 8, 2 ) . ' de ' . $meses[ (int) substr( $d, 5, 2 ) - 1 ];
	}

	/**
	 * Keyed hash of a link token's parts.
	 *
	 * @param  int    $id      Shop id.
	 * @param  string $accion  Action.
	 * @param  int    $caduca  Expiry.
	 * @param  string $nonce   Nonce.
	 * @param  string $segredo Secret key.
	 * @return string 64 hex characters.
	 */
	private static function mac_volver( int $id, string $accion, int $caduca, string $nonce, string $segredo ): string {
		return hash_hmac( 'sha256', 'volver|' . $id . '|' . $accion . '|' . $caduca . '|' . $nonce, $segredo );
	}

	/**
	 * A number with a decimal comma: a whole number without decimals; money
	 * with two decimals, anything else without trailing zeros.
	 *
	 * @param  float $n     Number.
	 * @param  bool  $moeda Money (two decimals when not whole).
	 * @return string
	 */
	private static function numero( float $n, bool $moeda ): string {
		$n = round( $n, 2 );
		if ( abs( $n - round( $n ) ) < 0.001 ) {
			return (string) (int) round( $n );
		}
		$s = number_format( $n, 2, ',', '' );

		return $moeda ? $s : rtrim( rtrim( $s, '0' ), ',' );
	}

	/**
	 * @param  string $s Text.
	 * @return int Length in characters.
	 */
	private static function lonxitude( string $s ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s ) : strlen( $s );
	}

	/** 1.121.0: the shop's switches to show a contact datum to the families (column => datum). */
	const PUBLICAR = array(
		'publicar_telefono' => 'telefono',
		'publicar_enderezo' => 'enderezo',
		'publicar_email'    => 'email',
	);

	/**
	 * 1.121.0: what of a shop's contact the public and the families see:
	 * the phone, the address and the email only when the shop switched each
	 * one on in its panel (off by default; '' otherwise), and always the web
	 * (web_publica()) and the Instagram (instagram()) when it has them. Every
	 * public output (page, REST, member card, publication) takes them from
	 * here and never from the row.
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @return array{telefono:string,enderezo:string,email:string,url_web:string,instagram:string}
	 */
	public static function contacto_publico( array $c ): array {
		$out = array();
		foreach ( self::PUBLICAR as $flag => $k ) {
			$v         = 1 === (int) ( is_scalar( $c[ $flag ] ?? null ) ? $c[ $flag ] : 0 ) ? self::texto( $c[ $k ] ?? '', 'email' === $k ? 190 : 200 ) : '';
			$out[ $k ] = ( 'email' === $k && '' !== $v && false === filter_var( $v, FILTER_VALIDATE_EMAIL ) ) ? '' : $v;
		}
		$out['enderezo'] = self::enderezo_publico( $out['enderezo'], $c );
		$out['url_web']   = self::web_publica( $c['url_web'] ?? '' );
		$out['instagram'] = self::instagram( $c['instagram'] ?? '' );

		return $out;
	}

	/**
	 * 1.123.0: the address the families see: the street, the lugar and, when
	 * it is not the ANPA's own, the concello. '' without a street.
	 *
	 * @param  string              $rua Street line (already allowed to be seen).
	 * @param  array<string,mixed> $c   Shop row (lugar, concello).
	 * @return string
	 */
	private static function enderezo_publico( string $rua, array $c ): string {
		if ( '' === $rua ) {
			return '';
		}
		$partes   = array( $rua );
		$lugar    = self::texto( $c['lugar'] ?? '', 80 );
		$concello = self::texto( $c['concello'] ?? '', 80 );
		if ( '' !== $lugar ) {
			$partes[] = $lugar;
		}
		if ( '' !== $concello && self::normalizar_nome( $concello ) !== self::normalizar_nome( self::concello_defecto() ) ) {
			$partes[] = $concello;
		}

		return implode( ', ', $partes );
	}

	/**
	 * 1.121.0: a phone as a tel: link target (digits and a leading +), or ''.
	 *
	 * @param  string $tel Phone as shown.
	 * @return string
	 */
	public static function tel_href( string $tel ): string {
		$n = (string) preg_replace( '/[^\d+]/', '', $tel );
		$n = '' !== $n ? $n[0] . str_replace( '+', '', substr( $n, 1 ) ) : '';

		return strlen( str_replace( '+', '', $n ) ) >= 3 ? 'tel:' . $n : '';
	}

	/**
	 * 1.119.0: the shop's website as families and the public see it: an
	 * http(s) address with a host and without spaces, quotes or angle
	 * brackets, or '' (then the shop name is shown as plain text).
	 *
	 * @param  mixed $u Stored address.
	 * @return string
	 */
	public static function web_publica( $u ): string {
		$u = is_scalar( $u ) ? trim( (string) $u ) : '';
		if ( '' === $u || 1 !== preg_match( '#^https?://[^\s<>"\'`]+$#i', $u ) ) {
			return '';
		}
		$esquema = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) );
		$host    = (string) parse_url( $u, PHP_URL_HOST );

		return in_array( $esquema, array( 'http', 'https' ), true ) && '' !== $host ? $u : '';
	}
}
