<?php
/**
 * Collaborators network (1.121.0): «Importar CSV» of the contacts registry.
 *
 * Pure rules, no WordPress: reads the text of a CSV file (UTF-8, optional
 * BOM, `,` or `;` found from the header row, quoted fields), recognises the
 * columns by their Galician or Spanish names, maps the category (by slug or
 * label, or guessed from the activity) and builds the notes. Every row is
 * then checked by ANPA_Socios_Colab::limpar_contacto(), the same rule as
 * the «Engadir contacto» form. The admin screen
 * (ANPA_Socios_Colab_Captacion_Admin) adds the duplicates found in the
 * database and saves the chosen rows with ANPA_Socios_Colab_Captacion::gardar_contacto().
 *
 * @since  1.121.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parsing and mapping of the contacts CSV.
 *
 * @since 1.121.0
 */
final class ANPA_Socios_Colab_Importar {

	/** Rows of data a file may have (the header not counted). */
	const MAX_FILAS = 500;

	/** Size of the file, in bytes. */
	const MAX_BYTES = 1048576;

	/** Length of the notes of a contact (ANPA_Socios_Colab::limpar_contacto()). */
	const OBSERVACIONS_MAX = 1000;

	/** Column => the header names it is recognised by (normalised: no accents, only a-z0-9). */
	const CABECEIRAS = array(
		'nome'         => array( 'nome', 'nombre', 'establecemento', 'establecimiento', 'empresa', 'negocio' ),
		'categoria'    => array( 'categoria' ),
		'actividade'   => array( 'actividade', 'actividad' ),
		'persoa'       => array( 'persoa', 'persona', 'contacto', 'persoadecontacto', 'personadecontacto' ),
		'telefono'     => array( 'telefono', 'tel', 'tlf', 'movil', 'mobil' ),
		'email'        => array( 'email', 'correo', 'mail', 'correoelectronico' ),
		'web'          => array( 'web', 'paxinaweb', 'paginaweb', 'url' ),
		'instagram'    => array( 'instagram' ),
		'descricion'   => array( 'descricion', 'descripcion' ),
		'observacions' => array( 'observacions', 'observaciones', 'notas' ),
		'fonte'        => array( 'fonte', 'fuente' ),
		// 1.122.0: the link of the logo (an image), downloaded once after the import.
		'logo'         => array( 'logo', 'logotipo', 'logourl', 'imaxe', 'imagen' ),
		// 1.123.0: the address: street line, lugar, parish, concello and province.
		'enderezo'     => array( 'enderezo', 'direccion', 'address', 'rua' ),
		'lugar'        => array( 'lugar', 'localidade', 'nucleo' ),
		'parroquia'    => array( 'parroquia' ),
		'concello'     => array( 'concello', 'municipio', 'ayuntamiento', 'concelho' ),
		'provincia'    => array( 'provincia' ),
	);

	/**
	 * Category => stems of the activity that point to it (normalised text,
	 * matched at the start of a word; with a final `=` only the whole word),
	 * in the order they are tried: the
	 * first one that matches wins (an «Academia de baile» is sport, a
	 * «Clínica de estética» is beauty).
	 */
	const PALABRAS = array(
		'beleza'       => array( 'peitea', 'perruq', 'peluq', 'barber', 'estetic', 'cosmet', 'beleza', 'belleza', 'manicur' ),
		'saude'        => array( 'clinic', 'dental', 'dentist', 'optic', 'fisio', 'saude', 'salud', 'herbolar', 'terapeut', 'farmac', 'podolog', 'psicolog', 'osteopat', 'nutric', 'veterinar' ),
		'hostalaria'   => array( 'restaura', 'bar=', 'bares=', 'cafeter', 'cafe', 'pizzer', 'churrer', 'asador', 'taberna', 'tapas', 'hamburgues', 'meson', 'hotel', 'hostal', 'hostel', 'catering', 'xeader', 'helader', 'pulper', 'marisquer' ),
		'alimentacion' => array( 'carnic', 'carnicer', 'panad', 'alimentac', 'froit', 'frut', 'peixer', 'pescader', 'supermerc', 'ultramar', 'pasteler', 'confeiter', 'charcut', 'xamon', 'jamon' ),
		'moda'         => array( 'moda', 'roupa', 'ropa', 'zapater', 'calzado', 'merceri', 'xoier', 'joyer', 'bisuter', 'boutique', 'textil', 'lencer' ),
		'libraria'     => array( 'librar', 'librer', 'papeler' ),
		'xoguetes'     => array( 'xoguet', 'juguet', 'xogos', 'juegos', 'golosin', 'agasall', 'regalo' ),
		'deporte'      => array( 'deport', 'entrena', 'fit', 'ximnas', 'gimnas', 'danza', 'baile', 'yoga', 'pilates', 'ciclis', 'bicicl', 'artes marciais', 'artes marciales' ),
		'fogar'        => array( 'fogar', 'hogar', 'decorac', 'xardin', 'jardin', 'electrodom', 'cerraxer', 'cerrajer', 'ferrax', 'ferreter', 'mobl', 'muebl', 'carpinter', 'fontaner', 'reforma', 'colchon' ),
		'ocio'         => array( 'aventura', 'parque infantil', 'ocio', 'cine', 'teatro', 'escape room', 'ludotec', 'festas infantis', 'fiestas infantiles' ),
		'servizos'     => array( 'consult', 'xestor', 'gestor', 'avogad', 'abogad', 'axencia', 'agencia', 'inmobil', 'informat', 'limpez', 'limpiez', 'asegurad', 'seguro', 'academia', 'asesor', 'autoescol', 'autoescuel', 'fotograf', 'imprent', 'transport', 'taller', 'mecanic', 'electricid', 'servizo', 'servicio', 'arquitect', 'enxeñ', 'ingenier', 'publicidad', 'marketing', 'deseño', 'diseno', 'disen', 'formacion' ),
	);

	/**
	 * Reads a CSV file.
	 *
	 * @param  string $texto Contents of the file.
	 * @return array{erro:string,filas:array<int,array{linha:int,datos:array<string,string>,actividade:string,categoria_adivinada:bool,erros:array<string,string>}>}
	 *         `erro` ('' = read) rejects the whole file; `filas` are the rows
	 *         of data, each one with its own `erros`.
	 */
	public static function ler( string $texto ): array {
		if ( strlen( $texto ) > self::MAX_BYTES ) {
			return self::erro( 'O ficheiro é demasiado grande: como moito 1 MB.' );
		}
		if ( false !== strpos( $texto, "\0" ) ) {
			return self::erro( 'O ficheiro non é un CSV (texto separado por comas ou por punto e coma).' );
		}
		$texto = self::utf8( $texto );
		if ( '' === trim( $texto ) ) {
			return self::erro( 'O ficheiro está baleiro.' );
		}
		$sep    = self::separador( $texto );
		$linhas = self::rexistros( $texto, $sep );
		$cab    = array_shift( $linhas );
		$cols   = array();
		foreach ( (array) $cab as $i => $h ) {
			$k = self::columna( (string) $h );
			if ( '' !== $k && ! in_array( $k, $cols, true ) ) {
				$cols[ $i ] = $k;
			}
		}
		if ( array() === $cols ) {
			return self::erro( 'A primeira fila ten que ser a cabeceira cos nomes das columnas (nome, categoria, actividade, persoa, telefono, email, web, instagram, logo, enderezo, lugar, parroquia, concello, provincia, descricion, observacions, fonte).' );
		}
		if ( ! in_array( 'nome', $cols, true ) ) {
			return self::erro( 'Falta a columna «nome» (ou «nombre») na cabeceira.' );
		}
		$filas = array();
		foreach ( $linhas as $n => $campos ) {
			$raw = array();
			foreach ( $cols as $i => $k ) {
				$raw[ $k ] = isset( $campos[ $i ] ) ? trim( (string) $campos[ $i ] ) : '';
			}
			if ( '' === implode( '', $raw ) ) {
				continue; // Empty rows are skipped.
			}
			if ( count( $filas ) >= self::MAX_FILAS ) {
				return self::erro( sprintf( 'O ficheiro ten máis de %d filas: divídeo en varios ficheiros.', self::MAX_FILAS ) );
			}
			$filas[] = self::fila( $raw, (int) $n + 2 );
		}
		if ( array() === $filas ) {
			return self::erro( 'O ficheiro só ten a cabeceira: non hai ningunha fila para importar.' );
		}

		return array( 'erro' => '', 'filas' => self::marcar_repetidas( $filas ) );
	}

	/**
	 * The column a header name stands for ('' = not recognised).
	 *
	 * @param  string $h Header name as written.
	 * @return string
	 */
	public static function columna( string $h ): string {
		$n = str_replace( ' ', '', self::normalizar( $h ) );
		foreach ( self::CABECEIRAS as $k => $nomes ) {
			if ( in_array( $n, $nomes, true ) ) {
				return $k;
			}
		}

		return '';
	}

	/**
	 * The separator of the file, from its first line: `;` when it has more
	 * semicolons than commas outside quotes, `,` otherwise.
	 *
	 * @param  string $texto File contents (UTF-8, no BOM).
	 * @return string
	 */
	public static function separador( string $texto ): string {
		$linha = (string) strtok( str_replace( "\r", "\n", $texto ), "\n" );
		$linha = (string) preg_replace( '/"[^"]*"/', '', $linha );

		return substr_count( $linha, ';' ) > substr_count( $linha, ',' ) ? ';' : ',';
	}

	/**
	 * The category of a row: the one written (slug or label, any case and
	 * accents) or, when it is empty or unknown, the one guessed from the
	 * category text and the activity; `outros` when nothing matches.
	 *
	 * @param  string $categoria  Category as written.
	 * @param  string $actividade Activity as written.
	 * @return array{0:string,1:bool} Slug and whether it was guessed.
	 */
	public static function categoria( string $categoria, string $actividade = '' ): array {
		$c = self::normalizar( $categoria );
		if ( '' !== $c ) {
			foreach ( ANPA_Socios_Colab::categorias() as $slug => $etiqueta ) {
				if ( $c === $slug || $c === self::normalizar( (string) $etiqueta ) ) {
					return array( (string) $slug, false );
				}
			}
		}

		return array( self::adivinar( $categoria . ' ' . $actividade ), true );
	}

	/**
	 * The category a free text (an activity) points to, `outros` when none.
	 *
	 * @param  string $texto Activity.
	 * @return string
	 */
	public static function adivinar( string $texto ): string {
		$t = self::normalizar( $texto );
		if ( '' === $t ) {
			return 'outros';
		}
		foreach ( self::PALABRAS as $slug => $raices ) {
			foreach ( $raices as $r ) {
				$enteira = '=' === substr( $r, -1 );
				$patron  = '/(?<![a-z0-9])' . preg_quote( self::normalizar( rtrim( $r, '=' ) ), '/' ) . ( $enteira ? '(?![a-z0-9])' : '' ) . '/';
				if ( 1 === preg_match( $patron, $t ) ) {
					return $slug;
				}
			}
		}

		return 'outros';
	}

	/**
	 * The notes of an imported contact: «Actividade: …», the description,
	 * «Fonte: …» and the notes of the file, one per line. The description is
	 * the part that gets shortened so the whole stays within OBSERVACIONS_MAX.
	 *
	 * @param  string $actividade   Activity.
	 * @param  string $descricion   Short description.
	 * @param  string $fonte        Where the data come from.
	 * @param  string $observacions Notes of the file.
	 * @return string
	 */
	public static function observacions( string $actividade, string $descricion, string $fonte, string $observacions ): string {
		$actividade   = ANPA_Socios_Colab::texto( $actividade, 200 );
		$descricion   = ANPA_Socios_Colab::texto( $descricion, 5000 );
		$fonte        = ANPA_Socios_Colab::texto( $fonte, 300 );
		$observacions = ANPA_Socios_Colab::parrafo( $observacions, self::OBSERVACIONS_MAX );
		$antes        = '' !== $actividade ? array( 'Actividade: ' . $actividade ) : array();
		$despois      = array();
		if ( '' !== $fonte ) {
			$despois[] = 'Fonte: ' . $fonte;
		}
		if ( '' !== $observacions ) {
			$despois[] = $observacions;
		}
		if ( '' !== $descricion ) {
			$resto = self::OBSERVACIONS_MAX - self::lonx( implode( "\n", array_merge( $antes, $despois ) ) ) - ( array() === $antes && array() === $despois ? 0 : 1 );
			if ( self::lonx( $descricion ) > $resto ) {
				$descricion = $resto > 1 ? rtrim( self::cortar( $descricion, $resto - 1 ) ) . '…' : '';
			}
		}
		$partes = array_merge( $antes, '' !== $descricion ? array( $descricion ) : array(), $despois );

		return self::cortar( implode( "\n", $partes ), self::OBSERVACIONS_MAX );
	}

	/** 1.121.0 (S1b): fields an import may change in an existing contact. */
	const CAMPOS_ACTUALIZAR = array( 'nome', 'categoria', 'persoa', 'telefono', 'email', 'web', 'instagram', 'logo_orixe', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia' );

	/**
	 * The state of a row in the preview (S1b):
	 *  - 'erro': the row is wrong, repeats an earlier row of the file, or
	 *    matches a shop or an application (never importable);
	 *  - 'actualizar' / 'sen_cambios': it matches a contact of the registry
	 *    (`$contacto`, the full record), which is never created again; the
	 *    changes an update would make (empty = 'sen_cambios');
	 *  - 'nova': nothing matches.
	 *
	 * @param  array<string,mixed>            $fila     Row from ler().
	 * @param  array<int,mixed>               $dups     Duplicates found in the database (`tipo`, `id`, `nome`).
	 * @param  array<string,mixed>            $contacto Full record of the matching contact (array() = none or gone).
	 * @return array{0:string,1:string,2:array<string,array{0:string,1:string}>} State, text and changes.
	 */
	public static function estado( array $fila, array $dups = array(), array $contacto = array() ): array {
		$erros = (array) ( $fila['erros'] ?? array() );
		if ( array() !== $erros ) {
			return array( 'erro', 'Erro: ' . implode( ' ', array_map( 'strval', $erros ) ), array() );
		}
		if ( (int) ( $fila['repetida'] ?? 0 ) > 0 ) {
			return array( 'erro', sprintf( 'Erro: repetida da liña %d', (int) $fila['repetida'] ), array() );
		}
		$por = array();
		foreach ( $dups as $d ) {
			if ( is_array( $d ) && ! isset( $por[ (string) ( $d['tipo'] ?? '' ) ] ) ) {
				$por[ (string) ( $d['tipo'] ?? '' ) ] = (string) ( $d['nome'] ?? '' );
			}
		}
		if ( isset( $por['comercio'] ) ) {
			return array( 'erro', 'Erro: xa é establecemento colaborador «' . $por['comercio'] . '»', array() );
		}
		if ( isset( $por['solicitude'] ) ) {
			return array( 'erro', 'Erro: xa hai unha solicitude de «' . $por['solicitude'] . '»', array() );
		}
		if ( isset( $por['contacto'] ) || array() !== $contacto ) {
			$nome    = '' !== (string) ( $contacto['nome'] ?? '' ) ? (string) $contacto['nome'] : (string) ( $por['contacto'] ?? '' );
			$cambios = array() !== $contacto ? self::cambios( $contacto, $fila ) : array();

			return array( array() === $cambios ? 'sen_cambios' : 'actualizar', 'Xa está en captación: «' . $nome . '»' . ( array() === $cambios ? ' — Sen cambios' : '' ), $cambios );
		}

		return array( 'nova', 'Nova', array() );
	}

	/**
	 * What an import row would change in an existing contact: field =>
	 * array( old, new ), only where the incoming value is not empty and is
	 * different. A guessed category only fills an empty one (a written one
	 * replaces); the notes of the row are added after the existing ones.
	 *
	 * @param  array<string,mixed> $actual Contact record.
	 * @param  array<string,mixed> $fila   Row from ler().
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function cambios( array $actual, array $fila ): array {
		$novo = (array) ( $fila['datos'] ?? array() );
		$out  = array();
		foreach ( self::CAMPOS_ACTUALIZAR as $k ) {
			$v = trim( (string) ( $novo[ $k ] ?? '' ) );
			$a = (string) ( $actual[ $k ] ?? '' );
			if ( '' === $v || $v === $a ) {
				continue;
			}
			if ( 'email' === $k && strtolower( $v ) === strtolower( $a ) ) {
				continue;
			}
			if ( 'categoria' === $k && ! empty( $fila['categoria_adivinada'] ) && '' !== $a ) {
				continue;
			}
			$out[ $k ] = array( $a, $v );
		}
		$obs = self::observacions_engadidas( (string) ( $actual['observacions'] ?? '' ), (string) ( $novo['observacions'] ?? '' ) );
		if ( $obs !== (string) ( $actual['observacions'] ?? '' ) ) {
			$out['observacions'] = array( (string) ( $actual['observacions'] ?? '' ), $obs );
		}

		return $out;
	}

	/**
	 * The full record to save over an existing contact: the contact as it is
	 * with the changes of cambios(); its state, who contacted it and when
	 * are kept (the links to an application or a shop are not touched by
	 * ANPA_Socios_Colab_Captacion::gardar_contacto()).
	 *
	 * @param  array<string,mixed> $actual Contact record.
	 * @param  array<string,mixed> $fila   Row from ler().
	 * @return array<string,mixed>
	 */
	public static function fusionar( array $actual, array $fila ): array {
		$d = array(
			'estado'         => (string) ( $actual['estado'] ?? '' ),
			'contactado_por' => (string) ( $actual['contactado_por'] ?? '' ),
			'contactado_ts'  => (int) ( $actual['contactado_ts'] ?? 0 ),
			'observacions'   => (string) ( $actual['observacions'] ?? '' ),
		);
		foreach ( self::CAMPOS_ACTUALIZAR as $k ) {
			$d[ $k ] = (string) ( $actual[ $k ] ?? '' );
		}
		foreach ( self::cambios( $actual, $fila ) as $k => $par ) {
			$d[ $k ] = $par[1];
		}

		return $d;
	}

	/**
	 * What the confirmation does (S1b), checked again against the database
	 * through `$agora` (row => array( state, text, changes, contact record )
	 * as of now): a ticked new row is created only if it is still new; a
	 * ticked update is made only if the row still matches the same contact
	 * (`contacto_id` kept by the preview) and still changes something. Rows
	 * not ticked, errors and anything that changed meanwhile are left out.
	 *
	 * @param  array<int,array<string,mixed>> $filas Rows kept by the preview.
	 * @param  array<int,bool>                $sel   Ticked new rows (index => true).
	 * @param  array<int,bool>                $act   Ticked updates (index => true).
	 * @param  callable                       $agora Current state of a row.
	 * @return array<int,array{0:string,1:int,2:array<string,mixed>}> ('crear', 0, data) or ('actualizar', contact id, full record).
	 */
	public static function plan( array $filas, array $sel, array $act, callable $agora ): array {
		$out = array();
		foreach ( $filas as $i => $fila ) {
			$crear = ! empty( $sel[ $i ] );
			$mudar = ! empty( $act[ $i ] );
			if ( ( ! $crear && ! $mudar ) || ! is_array( $fila ) || array() !== (array) ( $fila['erros'] ?? array() ) || (int) ( $fila['repetida'] ?? 0 ) > 0 ) {
				continue;
			}
			$st       = (array) $agora( $fila );
			$estado   = (string) ( $st[0] ?? '' );
			$contacto = is_array( $st[3] ?? null ) ? $st[3] : array();
			if ( $crear && 'nova' === $estado ) {
				$datos           = (array) ( $fila['datos'] ?? array() );
				$datos['estado'] = 'pendente';
				$out[]           = array( 'crear', 0, $datos );
			} elseif ( $mudar && 'actualizar' === $estado && (int) ( $contacto['id'] ?? 0 ) > 0 && (int) ( $contacto['id'] ?? 0 ) === (int) ( $fila['contacto_id'] ?? 0 ) ) {
				$out[] = array( 'actualizar', (int) $contacto['id'], self::fusionar( $contacto, $fila ) );
			}
		}

		return $out;
	}

	/**
	 * The notes of a contact with the notes of an import added after them
	 * (the existing text first, the whole cut at OBSERVACIONS_MAX). Nothing
	 * is added when the existing notes already have them.
	 *
	 * @param  string $actual Existing notes.
	 * @param  string $novas  Notes of the import row.
	 * @return string
	 */
	public static function observacions_engadidas( string $actual, string $novas ): string {
		$novas = trim( $novas );
		if ( '' === $novas || false !== strpos( $actual, $novas ) ) {
			return $actual;
		}
		$todo = '' === trim( $actual ) ? $novas : rtrim( $actual ) . "\n" . $novas;

		return self::cortar( $todo, self::OBSERVACIONS_MAX );
	}

	/**
	 * An example file: the header row and one row.
	 *
	 * @return string
	 */
	public static function exemplo(): string {
		return "nome;categoria;actividade;persoa;telefono;email;web;instagram;logo;enderezo;lugar;parroquia;concello;provincia;descricion;observacions;fonte\n"
			. "Café Exemplo;;Cafetería;Ana Pérez;981 000 000;ola@cafeexemplo.gal;https://cafeexemplo.gal;@cafeexemplo;https://cafeexemplo.gal/logo.png;Rúa Maior 1;O Milladoiro;;Ames;A Coruña;\"Cafés e bolería caseira\";;XEA https://www.xuntanzadeempresariosdeames.gal/asociados/\n";
	}

	// ── Helpers ───────────────────────────────────────────────────────

	/**
	 * One row of data: mapped, its notes built and checked by limpar_contacto().
	 *
	 * @param  array<string,string> $raw   Cells by column.
	 * @param  int                  $linha Line of the file (the header is 1).
	 * @return array{linha:int,datos:array<string,string>,actividade:string,categoria_adivinada:bool,erros:array<string,string>}
	 */
	private static function fila( array $raw, int $linha ): array {
		$actividade             = (string) ( $raw['actividade'] ?? '' );
		list( $cat, $adivinada ) = self::categoria( (string) ( $raw['categoria'] ?? '' ), $actividade );
		$in = array(
			'nome'         => (string) ( $raw['nome'] ?? '' ),
			'categoria'    => $cat,
			'persoa'       => (string) ( $raw['persoa'] ?? '' ),
			'telefono'     => (string) ( $raw['telefono'] ?? '' ),
			'email'        => (string) ( $raw['email'] ?? '' ),
			'web'          => (string) ( $raw['web'] ?? '' ),
			'instagram'    => (string) ( $raw['instagram'] ?? '' ),
			'logo_orixe'   => (string) ( $raw['logo'] ?? '' ),
			'enderezo'     => (string) ( $raw['enderezo'] ?? '' ),
			'lugar'        => (string) ( $raw['lugar'] ?? '' ),
			'parroquia'    => (string) ( $raw['parroquia'] ?? '' ),
			'concello'     => (string) ( $raw['concello'] ?? '' ),
			'provincia'    => (string) ( $raw['provincia'] ?? '' ),
			'estado'       => 'pendente',
			'observacions' => self::observacions( $actividade, (string) ( $raw['descricion'] ?? '' ), (string) ( $raw['fonte'] ?? '' ), (string) ( $raw['observacions'] ?? '' ) ),
		);
		$erros = array();
		if ( self::lonx( trim( $in['telefono'] ) ) > 30 ) {
			$erros['telefono'] = 'O teléfono é demasiado longo (como moito 30 caracteres).';
		}
		$r     = ANPA_Socios_Colab::limpar_contacto( $in );
		$datos = array();
		foreach ( (array) ( $r['datos'] ?? array() ) as $k => $v ) {
			if ( 'contactado_ts' !== $k ) {
				$datos[ $k ] = (string) $v;
			}
		}
		// The web and Instagram: as limpar_contacto() leaves them when it knows them.
		foreach ( array( 'web', 'instagram' ) as $k ) {
			if ( ! array_key_exists( $k, $datos ) ) {
				$datos[ $k ] = ANPA_Socios_Colab::texto( $in[ $k ], 190 );
			}
		}

		return array(
			'linha'               => $linha,
			'datos'               => $datos,
			'actividade'          => ANPA_Socios_Colab::texto( $actividade, 200 ),
			'categoria_adivinada' => $adivinada,
			'erros'               => array_merge( $erros, array_map( 'strval', (array) ( $r['erros'] ?? array() ) ) ),
		);
	}

	/**
	 * Marks the rows whose name or email is in an earlier row of the file
	 * (`repetida` = that line; an error in estado(), only the first counts).
	 * A row with errors is never imported, so it does not count as the first.
	 *
	 * @param  array<int,array<string,mixed>> $filas Rows.
	 * @return array<int,array<string,mixed>>
	 */
	private static function marcar_repetidas( array $filas ): array {
		$vistos = array();
		foreach ( $filas as $i => $f ) {
			$claves = array();
			$norm   = ANPA_Socios_Colab::normalizar_nome( (string) ( $f['datos']['nome'] ?? '' ) );
			$email  = (string) ( $f['datos']['email'] ?? '' );
			if ( '' !== $norm ) {
				$claves[] = 'n:' . $norm;
			}
			if ( '' !== $email ) {
				$claves[] = 'e:' . $email;
			}
			$filas[ $i ]['repetida'] = 0;
			if ( array() !== (array) ( $f['erros'] ?? array() ) ) {
				continue;
			}
			foreach ( $claves as $c ) {
				if ( isset( $vistos[ $c ] ) && 0 === $filas[ $i ]['repetida'] ) {
					$filas[ $i ]['repetida'] = $vistos[ $c ];
				}
			}
			foreach ( $claves as $c ) {
				if ( ! isset( $vistos[ $c ] ) ) {
					$vistos[ $c ] = (int) $f['linha'];
				}
			}
		}

		return $filas;
	}

	/**
	 * The records of the file (fgetcsv: quoted fields, line breaks inside quotes).
	 *
	 * @param  string $texto UTF-8 text.
	 * @param  string $sep   Separator.
	 * @return array<int,array<int,string>>
	 */
	private static function rexistros( string $texto, string $sep ): array {
		$h = fopen( 'php://temp', 'r+' );
		if ( false === $h ) {
			return array();
		}
		fwrite( $h, $texto );
		rewind( $h );
		$out = array();
		while ( false !== ( $r = fgetcsv( $h, 0, $sep, '"', '' ) ) ) {
			$out[] = array_map( 'strval', array_map( static function ( $v ) {
				return null === $v ? '' : $v;
			}, (array) $r ) );
		}
		fclose( $h );

		return $out;
	}

	/**
	 * UTF-8 without BOM (a file saved by a spreadsheet as Windows-1252 is converted).
	 *
	 * @param  string $t Raw bytes.
	 * @return string
	 */
	private static function utf8( string $t ): string {
		if ( 0 === strncmp( $t, "\xEF\xBB\xBF", 3 ) ) {
			$t = substr( $t, 3 );
		}
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $t, 'UTF-8' ) ) {
			$t = (string) mb_convert_encoding( $t, 'UTF-8', 'Windows-1252' );
		}

		return $t;
	}

	/**
	 * Lower case, no accents, only a-z, 0-9 and single spaces.
	 *
	 * @param  string $s Text.
	 * @return string
	 */
	private static function normalizar( string $s ): string {
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		$s = strtr(
			$s,
			array(
				'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
				'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
				'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
				'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
				'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
				'ñ' => 'n', 'ç' => 'c',
			)
		);

		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
	}

	/**
	 * Length in characters.
	 *
	 * @param  string $s Text.
	 * @return int
	 */
	private static function lonx( string $s ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	/**
	 * The first characters of a text.
	 *
	 * @param  string $s   Text.
	 * @param  int    $max Characters.
	 * @return string
	 */
	private static function cortar( string $s, int $max ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, max( 0, $max ), 'UTF-8' ) : substr( $s, 0, max( 0, $max ) );
	}

	/**
	 * A rejected file.
	 *
	 * @param  string $texto Message.
	 * @return array{erro:string,filas:array<int,mixed>}
	 */
	private static function erro( string $texto ): array {
		return array( 'erro' => $texto, 'filas' => array() );
	}
}
