<?php
/**
 * In-memory $wpdb for the 1.129.0 magic-link tests: member/company codes, shop
 * codes, members, companies, shops and the rows inserted in the session tables.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

final class ANPA_Socios_Enlace1129_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $insert_id  = 0;
	public $codigos    = array();
	public $colab      = array();
	public $socios     = array();
	public $empresas   = array();
	public $comercios  = array();
	public $sesions    = array();
	private $seq       = 0;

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

	private function email( string $q ): string {
		// The address is the quoted value after «email = » (quotes escaped by prepare()).
		$p = "/email = '((?:[^'" . chr( 92 ) . chr( 92 ) . "]|" . chr( 92 ) . chr( 92 ) . ".)*)'/";
		return preg_match( $p, $q, $m ) ? stripslashes( $m[1] ) : '';
	}

	private function id( string $q ): int {
		return preg_match( '/WHERE id = (\d+)/', $q, $m ) ? (int) $m[1] : 0;
	}

	private function tabela( string $q ): string {
		return false !== strpos( $q, 'anpa_colab_codigos' ) ? 'colab' : 'codigos';
	}

	public function get_row( $q, $output = null ) {
		$e = $this->email( $q );
		if ( false !== strpos( $q, 'anpa_colab_comercios' ) ) {
			return $this->comercios[ $e ] ?? null;
		}
		if ( false !== strpos( $q, 'anpa_colab_codigos' ) ) {
			$r = $this->colab[ $this->id( $q ) ] ?? null;
			return $r && $r['email'] === $e && 0 === (int) $r['usado'] ? $r : null;
		}
		if ( false !== strpos( $q, 'anpa_codigos_verificacion' ) ) {
			$r = $this->codigos[ $this->id( $q ) ] ?? null;
			return $r && $r['email'] === $e && 0 === (int) $r['usado'] ? (object) $r : null;
		}
		if ( false !== strpos( $q, 'anpa_empresas' ) ) {
			return $this->empresas[ $e ] ?? null;
		}
		if ( false !== strpos( $q, 'anpa_socios' ) ) {
			return $this->socios[ $e ] ?? null;
		}
		return null;
	}

	public function get_var( $q ) {
		// 1.130.0: the shared limiter fails closed unless GET_LOCK returns 1.
		if ( false !== strpos( (string) $q, 'GET_LOCK' ) ) {
			return 1;
		}
		if ( false !== strpos( $q, 'anpa_empresas' ) ) {
			return $this->empresas[ $this->email( $q ) ]['estado'] ?? null;
		}
		return 0;
	}

	public function get_col( $q ) {
		return array();
	}

	public function query( $q ) {
		$tab = $this->tabela( $q );
		if ( 1 === preg_match( '/SET usado = 1 WHERE id = (\d+) AND usado = 0/', $q, $m ) ) {
			$k = (int) $m[1];
			if ( isset( $this->$tab[ $k ] ) && 0 === (int) $this->$tab[ $k ]['usado'] ) {
				$this->$tab[ $k ]['usado'] = 1;
				return 1;
			}
			return 0;
		}
		if ( 1 === preg_match( '/SET usado = 1 WHERE email = /', $q ) ) {
			$e = $this->email( $q );
			foreach ( $this->$tab as $k => $r ) {
				if ( $r['email'] === $e ) {
					$this->$tab[ $k ]['usado'] = 1;
				}
			}
			return 1;
		}
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		foreach ( array( 'colab' => 'anpa_colab_codigos', 'codigos' => 'anpa_codigos_verificacion' ) as $tab => $nome ) {
			if ( false !== strpos( (string) $table, $nome ) ) {
				$this->insert_id = ++$this->seq;
				$data['id']      = $this->insert_id;
				$this->$tab[ $this->insert_id ] = $data;
				return 1;
			}
		}
		$this->sesions[] = array( 'table' => $table, 'data' => $data );
		return 1;
	}

	public function delete( $table, $where, $format = null ) {
		return 1;
	}

	/** Unused codes of an address in `codigos` or `colab`. */
	public function vivos( string $tab, string $email ): int {
		return count( array_filter( $this->$tab, static fn( $r ) => $r['email'] === $email && 0 === (int) $r['usado'] ) );
	}
}
