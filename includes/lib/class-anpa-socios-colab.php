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

	/** Seconds a shop may undo a use it applied. */
	const DESFACER_SEGUNDOS = 600;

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
		if ( array_key_exists( 'categoria', $in ) ) {
			$cat            = is_scalar( $in['categoria'] ) ? strtolower( trim( (string) $in['categoria'] ) ) : '';
			$d['categoria'] = ( '' === $cat || isset( self::categorias()[ $cat ] ) ) ? $cat : '';
			if ( ( null !== $in['categoria'] && ! is_scalar( $in['categoria'] ) ) || ( '' !== $cat && '' === $d['categoria'] ) ) {
				$e['categoria'] = 'Escolle unha categoría da lista.';
			}
		}

		return array( 'datos' => $d, 'erros' => $e );
	}

	/**
	 * Fields a shop may propose about itself (never the login email: only the
	 * junta changes it).
	 *
	 * @return array<int,string>
	 */
	public static function campos_perfil(): array {
		return array( 'nome', 'responsable', 'telefono', 'url_web', 'enderezo', 'descricion', 'categoria' );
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

		return array( 'datos' => $d, 'erros' => $r['erros'] );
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
}
