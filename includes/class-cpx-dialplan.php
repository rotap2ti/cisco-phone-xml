<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plano de discagem.
 *
 * Sintaxe canônica usada na tela (a mesma do firmware MPP):
 *   0-9 * #   dígitos/teclas literais
 *   X ou x    qualquer dígito (0-9)
 *   [2-9]     um dígito dentro do conjunto/faixa
 *   .         repete zero ou mais vezes o item anterior (ex.: 0X. = 0 seguido de qualquer qtd de dígitos)
 *
 * Cada regra: match, timeout (-1 = padrão global), rewrite (só SCCP/SIP), user (Phone|IP), note, enabled.
 * O mesmo conjunto gera <DIALTEMPLATE> (dialplan.xml) e a string Dial_Plan do MPP/SPA.
 */
final class CPX_Dialplan {

	const OPTION    = 'cpx_dialplan';
	const MAX_RULES = 200;

	public static function defaults() {
		return array(
			'timeout' => 3,
			'lower'   => 1, // escreve X como x no dialplan.xml (SCCP/SIP)
			'rules'   => self::preset( 'brasil' ),
		);
	}

	/** Predefinições para o usuário começar rápido. */
	public static function presets() {
		return array(
			'brasil'  => 'Brasil (emergência, fixo, celular, ramais 3-4 dígitos)',
			'ramais'  => 'Somente ramais internos (3 a 5 dígitos)',
			'saida0'  => 'Brasil com prefixo 0 para linha externa',
			'aberto'  => 'Aberto (qualquer sequência de dígitos)',
		);
	}

	public static function preset( $name ) {
		$r = function ( $match, $note, $timeout = -1, $rewrite = '' ) {
			return array( 'match' => $match, 'timeout' => $timeout, 'rewrite' => $rewrite, 'user' => 'Phone', 'note' => $note, 'enabled' => 1 );
		};
		switch ( $name ) {
			case 'ramais':
				return array(
					$r( 'XXX', 'Ramal de 3 dígitos' ),
					$r( 'XXXX', 'Ramal de 4 dígitos' ),
					$r( 'XXXXX', 'Ramal de 5 dígitos' ),
					$r( '*XX', 'Código de serviço (*97, *72 …)' ),
				);
			case 'saida0':
				return array(
					$r( '911', 'Teste' ),
					$r( '190', 'Polícia', 0 ),
					$r( '192', 'SAMU', 0 ),
					$r( '193', 'Bombeiros', 0 ),
					$r( '0[2-9]XXXXXXX', 'Externa fixo 8 díg.' ),
					$r( '0[2-9]XXXXXXXX', 'Externa fixo c/ DDD' ),
					$r( '0[6-9]XXXXXXXXX', 'Externa celular c/ DDD' ),
					$r( '0XX[2-9]XXXXXXX', 'Externa DDD + fixo' ),
					$r( 'XXXX', 'Ramal de 4 dígitos' ),
					$r( 'XXX', 'Ramal de 3 dígitos' ),
					$r( '*XX', 'Código de serviço' ),
				);
			case 'aberto':
				return array( $r( 'X.', 'Qualquer sequência de dígitos (usa o timeout)' ) );
			case 'brasil':
			default:
				return array(
					$r( '190', 'Polícia', 0 ),
					$r( '192', 'SAMU', 0 ),
					$r( '193', 'Bombeiros', 0 ),
					$r( '[2-9]XXXXXXX', 'Fixo local 8 dígitos' ),
					$r( '[2-9]XXXXXXXX', 'Celular local 9 dígitos' ),
					$r( '0XX[2-9]XXXXXXX', 'DDD + fixo' ),
					$r( '0XX9XXXXXXXX', 'DDD + celular' ),
					$r( '*XX', 'Código de serviço (*97, *72 …)' ),
					$r( 'XXXX', 'Ramal de 4 dígitos' ),
					$r( 'XXX', 'Ramal de 3 dígitos' ),
				);
		}
	}

	/** Lê a config; na primeira vez migra o texto antigo de Configurações. */
	public static function get() {
		$saved = get_option( self::OPTION, null );
		if ( is_array( $saved ) && isset( $saved['rules'] ) ) {
			return array_merge( self::defaults(), $saved );
		}
		$d   = self::defaults();
		$old = trim( (string) CPX_Settings::get( 'dialplan' ) );
		if ( '' !== $old ) {
			$rules = array();
			foreach ( preg_split( '/\s+/', $old, -1, PREG_SPLIT_NO_EMPTY ) as $m ) {
				if ( self::valid_pattern( $m ) ) {
					$rules[] = array( 'match' => $m, 'timeout' => -1, 'rewrite' => '', 'user' => 'Phone', 'note' => '', 'enabled' => 1 );
				}
			}
			if ( $rules ) {
				$d['rules'] = $rules;
			}
		}
		$t = (int) CPX_Settings::get( 'dialplan_timeout' );
		if ( $t >= 0 && $t <= 30 ) {
			$d['timeout'] = $t;
		}
		return $d;
	}

	public static function valid_pattern( $p ) {
		return (bool) preg_match( '/^[0-9Xx*#+.\[\]\-]{1,64}$/', (string) $p ) && self::balanced( $p );
	}

	private static function balanced( $p ) {
		$open = false;
		for ( $i = 0, $n = strlen( $p ); $i < $n; $i++ ) {
			if ( '[' === $p[ $i ] ) {
				if ( $open ) {
					return false;
				}
				$open = true;
			} elseif ( ']' === $p[ $i ] ) {
				if ( ! $open ) {
					return false;
				}
				$open = false;
			}
		}
		return ! $open;
	}

	/**
	 * Valida e grava o que veio do formulário.
	 *
	 * @param array $in  { timeout, lower, rules: [ {match,timeout,rewrite,user,note,enabled} ] }
	 * @return array|WP_Error
	 */
	public static function save( array $in ) {
		$timeout = isset( $in['timeout'] ) ? (int) $in['timeout'] : 3;
		if ( $timeout < 0 || $timeout > 30 ) {
			return new WP_Error( 'dp', 'O timeout padrão deve estar entre 0 e 30 segundos.' );
		}
		$rules = array();
		$seen  = array();
		$raw   = isset( $in['rules'] ) && is_array( $in['rules'] ) ? array_values( $in['rules'] ) : array();
		foreach ( $raw as $i => $r ) {
			$m = isset( $r['match'] ) ? trim( (string) $r['match'] ) : '';
			if ( '' === $m ) {
				continue;
			}
			$n = $i + 1;
			if ( ! self::valid_pattern( $m ) ) {
				return new WP_Error( 'dp', sprintf( 'Regra %d: padrão "%s" inválido. Use dígitos, * # X [ ] - e . (colchetes pareados).', $n, esc_html( $m ) ) );
			}
			$t = ( isset( $r['timeout'] ) && '' !== trim( (string) $r['timeout'] ) ) ? (int) $r['timeout'] : -1;
			if ( $t < -1 || $t > 30 ) {
				return new WP_Error( 'dp', sprintf( 'Regra %d: timeout deve ficar entre 0 e 30 (ou vazio para usar o padrão).', $n ) );
			}
			$rw = isset( $r['rewrite'] ) ? trim( (string) $r['rewrite'] ) : '';
			if ( '' !== $rw && ! preg_match( '/^[0-9*#+]{1,32}$/', $rw ) ) {
				return new WP_Error( 'dp', sprintf( 'Regra %d: o prefixo de reescrita só aceita dígitos, * # +.', $n ) );
			}
			$key = strtolower( $m );
			if ( isset( $seen[ $key ] ) ) {
				return new WP_Error( 'dp', sprintf( 'Regra %d: o padrão "%s" está repetido (regra %d).', $n, esc_html( $m ), $seen[ $key ] ) );
			}
			$seen[ $key ] = $n;
			$rules[]      = array(
				'match'   => $m,
				'timeout' => $t,
				'rewrite' => $rw,
				'user'    => ( isset( $r['user'] ) && 'IP' === $r['user'] ) ? 'IP' : 'Phone',
				'note'    => isset( $r['note'] ) ? sanitize_text_field( $r['note'] ) : '',
				'enabled' => ! empty( $r['enabled'] ) ? 1 : 0,
			);
			if ( count( $rules ) > self::MAX_RULES ) {
				return new WP_Error( 'dp', 'Máximo de ' . self::MAX_RULES . ' regras.' );
			}
		}
		$data = array( 'timeout' => $timeout, 'lower' => empty( $in['lower'] ) ? 0 : 1, 'rules' => $rules );
		update_option( self::OPTION, $data, false );
		return $data;
	}

	public static function active_rules() {
		$d = self::get();
		return array_values( array_filter( $d['rules'], function ( $r ) { return ! empty( $r['enabled'] ); } ) );
	}

	/** String Dial_Plan do MPP/SPA: (a|b|c). MPP usa "x" minúsculo como curinga. */
	public static function mpp_string() {
		$items = array();
		foreach ( self::active_rules() as $r ) {
			$items[] = str_replace( 'X', 'x', $r['match'] );
		}
		return $items ? '(' . implode( '|', $items ) . ')' : '';
	}

	/** Conteúdo do dialplan.xml (SCCP/SIP). */
	public static function xml() {
		$d = self::get();
		$w = new XMLWriter();
		$w->openMemory();
		$w->setIndent( true );
		$w->setIndentString( '  ' );
		$w->startDocument( '1.0', 'UTF-8' );
		$w->startElement( 'DIALTEMPLATE' );
		foreach ( self::active_rules() as $r ) {
			$match = $d['lower'] ? str_replace( 'X', 'x', $r['match'] ) : str_replace( 'x', 'X', $r['match'] );
			$t     = ( $r['timeout'] >= 0 ) ? $r['timeout'] : (int) $d['timeout'];
			$w->startElement( 'TEMPLATE' );
			$w->writeAttribute( 'MATCH', $match );
			$w->writeAttribute( 'Timeout', (string) $t );
			if ( '' !== $r['rewrite'] ) {
				$w->writeAttribute( 'Rewrite', $r['rewrite'] );
			}
			$w->writeAttribute( 'User', $r['user'] );
			$w->endElement();
		}
		$w->endElement();
		$w->endDocument();
		return $w->outputMemory();
	}

	/** Converte um padrão para PCRE ancorado (usado no testador). */
	public static function to_regex( $p ) {
		$re   = '';
		$last = null; // último átomo, p/ aplicar "."
		$n    = strlen( $p );
		for ( $i = 0; $i < $n; $i++ ) {
			$c = $p[ $i ];
			if ( '[' === $c ) {
				$j = strpos( $p, ']', $i );
				if ( false === $j ) {
					return null;
				}
				$set  = substr( $p, $i + 1, $j - $i - 1 );
				$atom = '[' . preg_replace( '/[^0-9*#+\-]/', '', str_replace( array( 'x', 'X' ), '0-9', $set ) ) . ']';
				$i    = $j;
			} elseif ( 'x' === $c || 'X' === $c ) {
				$atom = '[0-9]';
			} elseif ( '.' === $c ) {
				if ( null === $last ) {
					$re  .= '[0-9*#+]*';
				} else {
					$re .= '*'; // quantifica o átomo anterior (já está no $re)
				}
				$last = null;
				continue;
			} else {
				$atom = preg_quote( $c, '/' );
			}
			$re  .= $atom;
			$last = $atom;
		}
		return '/^' . $re . '$/';
	}

	/**
	 * Testa um número contra as regras ativas, na ordem.
	 *
	 * @return array { matched: bool, rule: array|null, result: string, partial: array }
	 */
	public static function test( $number ) {
		$number  = preg_replace( '/[^0-9*#+]/', '', (string) $number );
		$partial = array();
		foreach ( self::active_rules() as $i => $r ) {
			$re = self::to_regex( $r['match'] );
			if ( ! $re ) {
				continue;
			}
			if ( @preg_match( $re, $number ) ) {
				return array( 'matched' => true, 'rule' => $r, 'index' => $i + 1, 'number' => $number, 'result' => $r['rewrite'] . $number );
			}
		}
		return array( 'matched' => false, 'rule' => null, 'number' => $number, 'result' => $number );
	}
}
