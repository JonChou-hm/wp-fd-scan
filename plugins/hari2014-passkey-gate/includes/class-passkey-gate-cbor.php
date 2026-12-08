<?php
/**
 * Minimal, strict CBOR decoder (RFC 8949) for WebAuthn payloads.
 *
 * Byte strings and text strings are both returned as PHP strings.
 * Indefinite-length items are rejected (WebAuthn uses canonical CBOR).
 *
 * @package PasskeyGate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CBOR decoder.
 */
class Passkey_Gate_CBOR {

	const MAX_DEPTH = 16;
	const MAX_ITEMS = 4096;

	/**
	 * Raw data.
	 *
	 * @var string
	 */
	private $data;

	/**
	 * Current offset.
	 *
	 * @var int
	 */
	private $pos = 0;

	/**
	 * Length of data.
	 *
	 * @var int
	 */
	private $len;

	/**
	 * Item counter (DoS guard).
	 *
	 * @var int
	 */
	private $items = 0;

	/**
	 * Constructor.
	 *
	 * @param string $data   Binary data.
	 * @param int    $offset Start offset.
	 */
	private function __construct( $data, $offset = 0 ) {
		$this->data = $data;
		$this->pos  = $offset;
		$this->len  = strlen( $data );
	}

	/**
	 * Decode a complete CBOR document (no trailing bytes allowed).
	 *
	 * @param string $data Binary data.
	 * @return mixed
	 * @throws Exception On malformed input.
	 */
	public static function decode( $data ) {
		$d     = new self( $data );
		$value = $d->read_item( 0 );
		if ( $d->pos !== $d->len ) {
			throw new Exception( 'CBOR: trailing data' );
		}
		return $value;
	}

	/**
	 * Decode one item starting at an offset and report the end offset.
	 *
	 * @param string $data   Binary data.
	 * @param int    $offset Start offset.
	 * @param int    $end    Receives the end offset.
	 * @return mixed
	 * @throws Exception On malformed input.
	 */
	public static function decode_in_place( $data, $offset, &$end ) {
		$d     = new self( $data, $offset );
		$value = $d->read_item( 0 );
		$end   = $d->pos;
		return $value;
	}

	/**
	 * Read bytes.
	 *
	 * @param int $n Number of bytes.
	 * @return string
	 * @throws Exception On out-of-bounds read.
	 */
	private function take( $n ) {
		if ( $n < 0 || $this->pos + $n > $this->len ) {
			throw new Exception( 'CBOR: unexpected end of data' );
		}
		$out        = substr( $this->data, $this->pos, $n );
		$this->pos += $n;
		return $out;
	}

	/**
	 * Read the argument of an initial byte.
	 *
	 * @param int $info Additional info (low 5 bits).
	 * @return int
	 * @throws Exception On unsupported encoding.
	 */
	private function read_arg( $info ) {
		if ( $info < 24 ) {
			return $info;
		}
		switch ( $info ) {
			case 24:
				return ord( $this->take( 1 ) );
			case 25:
				return unpack( 'n', $this->take( 2 ) )[1];
			case 26:
				return unpack( 'N', $this->take( 4 ) )[1];
			case 27:
				$v = unpack( 'J', $this->take( 8 ) )[1];
				if ( $v < 0 ) {
					throw new Exception( 'CBOR: integer too large' );
				}
				return $v;
		}
		throw new Exception( 'CBOR: unsupported length encoding' );
	}

	/**
	 * Read one item.
	 *
	 * @param int $depth Nesting depth.
	 * @return mixed
	 * @throws Exception On malformed input.
	 */
	private function read_item( $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			throw new Exception( 'CBOR: nesting too deep' );
		}
		if ( ++$this->items > self::MAX_ITEMS ) {
			throw new Exception( 'CBOR: too many items' );
		}
		$ib    = ord( $this->take( 1 ) );
		$major = $ib >> 5;
		$info  = $ib & 0x1f;

		if ( 31 === $info ) {
			throw new Exception( 'CBOR: indefinite length not supported' );
		}

		switch ( $major ) {
			case 0:
				return $this->read_arg( $info );
			case 1:
				return -1 - $this->read_arg( $info );
			case 2:
			case 3:
				$n = $this->read_arg( $info );
				return $this->take( $n );
			case 4:
				$n = $this->read_arg( $info );
				if ( $n > $this->len - $this->pos ) {
					throw new Exception( 'CBOR: array too long' );
				}
				$arr = array();
				for ( $i = 0; $i < $n; $i++ ) {
					$arr[] = $this->read_item( $depth + 1 );
				}
				return $arr;
			case 5:
				$n = $this->read_arg( $info );
				if ( $n > $this->len - $this->pos ) {
					throw new Exception( 'CBOR: map too long' );
				}
				$map = array();
				for ( $i = 0; $i < $n; $i++ ) {
					$k = $this->read_item( $depth + 1 );
					if ( ! is_int( $k ) && ! is_string( $k ) ) {
						throw new Exception( 'CBOR: unsupported map key' );
					}
					if ( array_key_exists( $k, $map ) ) {
						throw new Exception( 'CBOR: duplicate map key' );
					}
					$map[ $k ] = $this->read_item( $depth + 1 );
				}
				return $map;
			case 6:
				$this->read_arg( $info ); // Tag number ignored.
				return $this->read_item( $depth + 1 );
			case 7:
				switch ( $info ) {
					case 20:
						return false;
					case 21:
						return true;
					case 22:
					case 23:
						return null;
					case 25:
						$this->take( 2 );
						return 0.0; // Half floats are not used by WebAuthn.
					case 26:
						return unpack( 'G', $this->take( 4 ) )[1];
					case 27:
						return unpack( 'E', $this->take( 8 ) )[1];
				}
				throw new Exception( 'CBOR: unsupported simple value' );
		}
		throw new Exception( 'CBOR: invalid major type' );
	}
}
