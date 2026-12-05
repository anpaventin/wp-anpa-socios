<?php
/**
 * In-memory $wpdb for the 1.129.0 second-parent confirmation tests: a socios table
 * (with email_sen_confirmar), the login-code table, and a log of everything written.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

final class ANPA_Socios_P2_1129_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $insert_id  = 0;
	/** @var array<int,array<string,mixed>> Socios by id. */
	public $socios   = array();
	public $codigos  = array();
	public $sesions  = array();
	public $audit    = array();
	/** Every SQL string given to query(). */
	public $queries  = array();
	/** Whether SHOW COLUMNS finds the column (migration tests). */
	public $tem_columna = false;
	private $seq = 100;

	public function prepare( $q, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return (string) preg_replace_callback( '/%[sd]/', static function ( $m ) use ( &$i, $args ) {
			$v = $args[ $i++ ] ?? '';
			return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'";
		}, (string) $q );
	}

	public function add( int $id, string $email, int $familia, string $rol_familia, int $sen_confirmar = 0, string $estado = 'activo' ): void {
		$this->socios[ $id ] = array(
			'id' => $id, 'email' => $email, 'nome' => 'Nome' . $id, 'apelidos' => 'Apelidos', 'nif' => '', 'telefono' => '',
			'estado' => $estado, 'rol' => 'socio', 'familia_id' => $familia, 'rol_familia' => $rol_familia,
			'baixa_estado' => 'none', 'baixa_solicitada_en' => '', 'creado_en' => '', 'actualizado_en' => '',
			'email_sen_confirmar' => $sen_confirmar,
		);
	}

	private function email_of( string $q ): string {
		$p = "/email = '((?:[^'" . chr( 92 ) . chr( 92 ) . "]|" . chr( 92 ) . chr( 92 ) . ".)*)'/";
		return preg_match( $p, $q, $m ) ? stripslashes( $m[1] ) : '';
	}

	private function por_email( string $e ): ?array {
		foreach ( $this->socios as $s ) {
			if ( $s['email'] === $e ) {
				return $s;
			}
		}
		return null;
	}

	public function get_row( $q, $output = null ) {
		if ( false !== strpos( $q, 'anpa_socios' ) && 1 === preg_match( '/\(\s*familia_id = (\d+) OR id = (\d+)\s*\)\s+AND id <> (\d+)/', $q, $m ) ) {
			foreach ( $this->socios as $s ) {
				if ( ( (int) $s['familia_id'] === (int) $m[1] || (int) $s['id'] === (int) $m[2] ) && (int) $s['id'] !== (int) $m[3] ) {
					return $s;
				}
			}
			return null;
		}
		if ( false !== strpos( $q, 'anpa_socios' ) && 1 === preg_match( '/familia_id = (\d+) AND id <> (\d+)/', $q, $m ) ) {
			foreach ( $this->socios as $s ) {
				if ( (int) $s['familia_id'] === (int) $m[1] && (int) $s['id'] !== (int) $m[2] ) {
					return $s;
				}
			}
			return null;
		}
		if ( false !== strpos( $q, 'anpa_socios' ) ) {
			return $this->por_email( $this->email_of( $q ) );
		}
		return null;
	}

	public function get_var( $q ) {
		// 1.130.0: the shared limiter fails closed unless GET_LOCK returns 1.
		if ( false !== strpos( (string) $q, 'GET_LOCK' ) ) {
			return 1;
		}
		if ( false !== strpos( $q, 'SHOW COLUMNS' ) ) {
			return $this->tem_columna ? 'email_sen_confirmar' : null;
		}
		if ( false !== strpos( $q, 'anpa_empresas' ) ) {
			return null;
		}
		if ( false !== strpos( $q, 'anpa_socios' ) && false !== strpos( $q, 'SELECT id' ) ) {
			$s = $this->por_email( $this->email_of( $q ) );
			if ( null !== $s && 1 === preg_match( '/AND id <> (\d+)/', $q, $m ) && (int) $s['id'] === (int) $m[1] ) {
				return null;
			}
			return null === $s ? null : (string) $s['id'];
		}
		return 0;
	}

	public function get_col( $q ) {
		$out = array();
		$so_confirmados = false !== strpos( $q, 'email_sen_confirmar = 0' );
		foreach ( $this->socios as $s ) {
			if ( 'activo' !== $s['estado'] || '' === $s['email'] || ( $so_confirmados && 0 !== (int) $s['email_sen_confirmar'] ) ) {
				continue;
			}
			if ( false !== strpos( $q, 'INNER JOIN' ) && 1 === preg_match( '/f\.id = (\d+)/', $q ) && 100 !== (int) $s['familia_id'] ) {
				continue; // The test pupil belongs to family 100.
			}
			$out[] = $s['email'];
		}
		return $out;
	}

	public function get_results( $q, $output = null ) {
		return array();
	}

	public function query( $q ) {
		$this->queries[] = $q;
		if ( 1 === preg_match( '/UPDATE wp_anpa_socios SET email_sen_confirmar = 0 WHERE id = (\d+) AND email = \'([^\']*)\' AND email_sen_confirmar = 1 AND estado <> \'baixa\'/', $q, $m ) ) {
			$id = (int) $m[1];
			if ( isset( $this->socios[ $id ] ) && $this->socios[ $id ]['email'] === stripslashes( $m[2] ) && 1 === (int) $this->socios[ $id ]['email_sen_confirmar'] && 'baixa' !== $this->socios[ $id ]['estado'] ) {
				$this->socios[ $id ]['email_sen_confirmar'] = 0;
				return 1;
			}
			return 0;
		}
		if ( 1 === preg_match( "/INSERT INTO wp_anpa_socios .*VALUES \('((?:[^'\\\\]|\\\\.)*)', '[^']*', '[^']*', '[^']*', '[^']*', (\d+), 'secundario', '(\w+)', (\d+),/s", $q, $m ) ) {
			// upsert_socio() of a second parent: email, familia, estado, flag.
			$email = stripslashes( $m[1] );
			if ( null === $this->por_email( $email ) ) {
				$this->insert_id = ++$this->seq;
				$this->add( $this->insert_id, $email, (int) $m[2], 'secundario', (int) $m[4], $m[3] );
			}
			return 1;
		}
		if ( 1 === preg_match( '/SET usado = 1 WHERE email = /', $q ) ) {
			$e = $this->email_of( $q );
			foreach ( $this->codigos as $k => $r ) {
				if ( $r['email'] === $e ) {
					$this->codigos[ $k ]['usado'] = 1;
				}
			}
		}
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		if ( false !== strpos( (string) $table, 'anpa_socios' ) ) {
			$this->insert_id = ++$this->seq;
			$data['id']      = $this->insert_id;
			$data           += array( 'email_sen_confirmar' => 0, 'apelidos' => '', 'estado' => 'activo', 'baixa_estado' => 'none' );
			$this->socios[ $this->insert_id ] = $data;
			return 1;
		}
		if ( false !== strpos( (string) $table, 'anpa_codigos_verificacion' ) ) {
			$this->insert_id = ++$this->seq;
			$data['id']      = $this->insert_id;
			$this->codigos[ $this->insert_id ] = $data;
			return 1;
		}
		if ( false !== strpos( (string) $table, 'audit' ) ) {
			$this->audit[] = $data;
			return 1;
		}
		$this->sesions[] = array( 'table' => $table, 'data' => $data );
		return 1;
	}

	public function update( $table, $data, $where, $format = null, $where_format = null ) {
		if ( false !== strpos( (string) $table, 'anpa_socios' ) && isset( $where['id'] ) && isset( $this->socios[ (int) $where['id'] ] ) ) {
			$this->socios[ (int) $where['id'] ] = $data + $this->socios[ (int) $where['id'] ];
		}
		return 1;
	}

	public function delete( $table, $where, $format = null ) {
		return 1;
	}

	public function vivos( string $email ): int {
		return count( array_filter( $this->codigos, static fn( $r ) => $r['email'] === $email && 0 === (int) $r['usado'] ) );
	}
}
