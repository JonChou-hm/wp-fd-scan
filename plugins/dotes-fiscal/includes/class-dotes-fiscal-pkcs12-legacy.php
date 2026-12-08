<?php
/**
 * Opens a PKCS#12 (.pfx/.p12) protected with the legacy PKCS#12 ciphers
 * (RC2-40, RC2-128, 3DES) without OpenSSL, and saves it again with the
 * OpenSSL of the server, which on OpenSSL 3 uses AES-256. Used only when
 * OpenSSL refuses the file because of the cipher: OpenSSL 3 and newer leave
 * RC2 out of the default provider, and many A1 certificates still come with
 * it. The user then uploads the file as it is, with no command line.
 *
 * Everything happens in memory, during the upload. The integrity code (MAC)
 * is checked with the password before anything is decrypted, so a wrong
 * password or a damaged file is refused as before.
 *
 * Formats: RFC 7292 (PKCS#12), the key derivation of its appendix B, and
 * RC2 from RFC 2268. DER and BER (indefinite lengths, constructed strings,
 * as some Windows exports) are read.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legacy PKCS#12 reader and AES re-export.
 */
class Dotes_Fiscal_Pkcs12_Legacy {

	const OID_DATA           = '1.2.840.113549.1.7.1';
	const OID_ENCRYPTED_DATA = '1.2.840.113549.1.7.6';
	const OID_KEY_BAG        = '1.2.840.113549.1.12.10.1.1';
	const OID_SHROUDED_BAG   = '1.2.840.113549.1.12.10.1.2';
	const OID_CERT_BAG       = '1.2.840.113549.1.12.10.1.3';
	const OID_X509           = '1.2.840.113549.1.9.22.1';
	const OID_SHA1           = '1.3.14.3.2.26';
	const OID_SHA256         = '2.16.840.1.101.3.4.2.1';

	/**
	 * PKCS#12 PBE algorithms: OID => [cipher, key bytes, effective RC2 bits].
	 */
	const PBE = array(
		'1.2.840.113549.1.12.1.3' => array( 'des3', 24, 0 ),
		'1.2.840.113549.1.12.1.4' => array( 'des3-2key', 16, 0 ),
		'1.2.840.113549.1.12.1.5' => array( 'rc2', 16, 128 ),
		'1.2.840.113549.1.12.1.6' => array( 'rc2', 5, 40 ),
	);

	/**
	 * RC2 PITABLE (RFC 2268, section 2).
	 */
	const PITABLE = 'd978f9c419ddb5ed28e9fd794aa0d89dc67e37832b76538e624c6488448bfba2179a59f587b34f1361456d8d09817d32bd8f40eb86b77b0bf09521225c6b4e8254d66593ce60b21c7356c014a78cf1dc1275ca1f3bbee4d1423dd430a33cb6266fbf0eda4669075727f21d9bbc944303f811c7f690ef3ee706c3d52fc8661ed708e8eade8052eef784aa72ac354d6a2a961ad2715a1549744b9fd05e0418a4ecc2e0416e0f51cbcc2491af50a1f47039997c3a8523b8b47afc02365b255597312d5dfa98e38a92ae05df2910676cbac9d300e6cfe19ea82c6316013f58e289a90d38341bab33ffb0bb480c5fb9b1cd2ec5f3db47e5a59c770aa62068fe7fc1ad';

	/**
	 * Opens the legacy file and saves it again with the OpenSSL of the server.
	 *
	 * @param string $pfx      File contents.
	 * @param string $password Password.
	 * @return string|WP_Error New PKCS#12 (same password). Codes: password, legacy_failed.
	 */
	public static function convert(
		$pfx,
		#[\SensitiveParameter]
		$password
	) {
		try {
			$parts = self::open( (string) $pfx, (string) $password );
		} catch ( Dotes_Fiscal_Pkcs12_Password $e ) {
			return new WP_Error( 'password', __( 'Wrong password: the certificate did not open with it. Type the password you set when you exported or bought the certificate.', 'dotes-fiscal' ) );
		} catch ( Exception $e ) {
			return new WP_Error( 'legacy_failed', $e->getMessage() );
		}

		$key  = openssl_pkey_get_private( $parts['key'] );
		$leaf = null;
		$rest = array();
		foreach ( $parts['certs'] as $pem ) {
			if ( null === $leaf && false !== $key && openssl_x509_check_private_key( $pem, $key ) ) {
				$leaf = $pem;
			} else {
				$rest[] = $pem;
			}
		}
		if ( false === $key || null === $leaf ) {
			self::wipe( $parts['key'] );
			return new WP_Error( 'legacy_failed', 'no key or no matching certificate' );
		}

		$out  = '';
		$args = array() === $rest ? array() : array( 'extracerts' => $rest );
		$ok   = openssl_pkcs12_export( $leaf, $out, $key, (string) $password, $args );
		self::wipe( $parts['key'] );
		if ( ! $ok || '' === $out ) {
			return new WP_Error( 'legacy_failed', 'export failed' );
		}
		return $out;
	}

	/**
	 * Private key (PEM, PKCS#8) and certificates (PEM) of a PKCS#12.
	 *
	 * @param string $pfx      File contents.
	 * @param string $password Password.
	 * @return array{key:string,certs:list<string>}
	 * @throws Dotes_Fiscal_Pkcs12_Password When the MAC does not match the password.
	 * @throws Exception When the file is malformed or uses an unknown algorithm.
	 */
	public static function open(
		$pfx,
		#[\SensitiveParameter]
		$password
	) {
		$pfx_seq = self::children( self::node( $pfx, 0 ) );
		if ( count( $pfx_seq ) < 2 ) {
			throw new Exception( 'not a PFX' );
		}
		$auth_safe = self::children( $pfx_seq[1] );
		if ( self::OID_DATA !== self::oid( $auth_safe[0] ) ) {
			throw new Exception( 'authSafe is not data' );
		}
		$content = self::octets( self::children( $auth_safe[1] )[0] );

		$passwords = self::password_variants( $password );
		if ( ! isset( $pfx_seq[2] ) ) {
			throw new Exception( 'no MAC' );
		}
		$bmp = self::check_mac( $pfx_seq[2], $content, $passwords );

		$key   = '';
		$certs = array();
		foreach ( self::children( self::node( $content, 0 ) ) as $info ) {
			$parts = self::children( $info );
			$type  = self::oid( $parts[0] );
			if ( self::OID_DATA === $type ) {
				$safe = self::octets( self::children( $parts[1] )[0] );
			} elseif ( self::OID_ENCRYPTED_DATA === $type ) {
				$encrypted = self::children( self::children( $parts[1] )[0] );
				$eci       = self::children( $encrypted[1] );
				$safe      = self::decrypt( $eci[1], self::octets( $eci[2] ), $bmp );
			} else {
				continue;
			}
			foreach ( self::children( self::node( $safe, 0 ) ) as $bag ) {
				$items = self::children( $bag );
				$bag_id = self::oid( $items[0] );
				$value  = self::children( $items[1] )[0];
				if ( self::OID_SHROUDED_BAG === $bag_id && '' === $key ) {
					$epki = self::children( $value );
					$key  = self::decrypt( $epki[0], self::octets( $epki[1] ), $bmp );
				} elseif ( self::OID_KEY_BAG === $bag_id && '' === $key ) {
					$key = self::raw( $value );
				} elseif ( self::OID_CERT_BAG === $bag_id ) {
					$cert = self::children( $value );
					if ( self::OID_X509 === self::oid( $cert[0] ) ) {
						$certs[] = "-----BEGIN CERTIFICATE-----\n" . chunk_split( base64_encode( self::octets( self::children( $cert[1] )[0] ) ), 64, "\n" ) . "-----END CERTIFICATE-----\n";
					}
				}
			}
		}
		if ( '' === $key || array() === $certs ) {
			throw new Exception( 'no key or no certificate' );
		}
		$pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split( base64_encode( $key ), 64, "\n" ) . "-----END PRIVATE KEY-----\n";
		self::wipe( $key );
		return array(
			'key'   => $pem,
			'certs' => $certs,
		);
	}

	/**
	 * Checks the MAC and returns the password encoding that matched.
	 *
	 * @param array        $mac_node  MacData node.
	 * @param string       $content   authSafe content octets.
	 * @param list<string> $passwords BMPString candidates.
	 * @return string
	 * @throws Dotes_Fiscal_Pkcs12_Password When no candidate matches.
	 * @throws Exception When the MAC algorithm is unknown.
	 */
	private static function check_mac( $mac_node, $content, $passwords ) {
		$mac    = self::children( $mac_node );
		$digest = self::children( $mac[0] );
		$alg    = self::oid( self::children( $digest[0] )[0] );
		$want   = self::octets( $digest[1] );
		$salt   = self::octets( $mac[1] );
		$iter   = isset( $mac[2] ) ? self::integer( $mac[2] ) : 1;
		if ( self::OID_SHA1 === $alg ) {
			list( $hash, $u, $v ) = array( 'sha1', 20, 64 );
		} elseif ( self::OID_SHA256 === $alg ) {
			list( $hash, $u, $v ) = array( 'sha256', 32, 64 );
		} else {
			throw new Exception( 'unknown MAC algorithm ' . esc_html( $alg ) );
		}
		foreach ( $passwords as $bmp ) {
			$key = self::kdf( $hash, $u, $v, $bmp, $salt, 3, $iter, $u );
			if ( hash_equals( $want, hash_hmac( $hash, $content, $key, true ) ) ) {
				return $bmp;
			}
		}
		throw new Dotes_Fiscal_Pkcs12_Password( 'mac' );
	}

	/**
	 * Decrypts with a PKCS#12 PBE algorithm.
	 *
	 * @param array  $alg_node AlgorithmIdentifier node.
	 * @param string $data     Ciphertext.
	 * @param string $bmp      Password (BMPString).
	 * @return string
	 * @throws Exception When the algorithm is unknown or the padding is wrong.
	 */
	private static function decrypt( $alg_node, $data, $bmp ) {
		$alg = self::children( $alg_node );
		$oid = self::oid( $alg[0] );
		if ( ! isset( self::PBE[ $oid ] ) ) {
			throw new Exception( 'unsupported cipher ' . esc_html( $oid ) );
		}
		list( $cipher, $key_len, $bits ) = self::PBE[ $oid ];
		$params                         = self::children( $alg[1] );
		$salt                           = self::octets( $params[0] );
		$iter                           = self::integer( $params[1] );
		$key                            = self::kdf( 'sha1', 20, 64, $bmp, $salt, 1, $iter, $key_len );
		$iv                             = self::kdf( 'sha1', 20, 64, $bmp, $salt, 2, $iter, 8 );
		if ( 'rc2' === $cipher ) {
			$plain = self::rc2_cbc_decrypt( $data, $key, $bits, $iv );
		} else {
			if ( 'des3-2key' === $cipher ) {
				$key .= substr( $key, 0, 8 );
			}
			$plain = openssl_decrypt( $data, 'des-ede3-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv );
			if ( false === $plain ) {
				throw new Exception( '3DES not available' );
			}
		}
		$pad = ord( substr( $plain, -1 ) );
		if ( $pad < 1 || $pad > 8 || substr( $plain, -$pad ) !== str_repeat( chr( $pad ), $pad ) ) {
			throw new Exception( 'bad padding' );
		}
		return substr( $plain, 0, -$pad );
	}

	/**
	 * Password as BMPString (UTF-16BE plus two zero bytes). An empty password
	 * is tried both ways, as the implementations differ.
	 *
	 * @param string $password Password.
	 * @return list<string>
	 */
	private static function password_variants( $password ) {
		if ( '' === $password ) {
			return array( "\0\0", '' );
		}
		$utf16 = function_exists( 'mb_convert_encoding' ) ? (string) mb_convert_encoding( $password, 'UTF-16BE', 'UTF-8' ) : (string) preg_replace( '/(.)/s', "\0$1", $password );
		return array( $utf16 . "\0\0" );
	}

	/**
	 * PKCS#12 key derivation (RFC 7292, appendix B.2).
	 *
	 * @param string $hash Hash algorithm.
	 * @param int    $u    Hash output bytes.
	 * @param int    $v    Hash block bytes.
	 * @param string $bmp  Password (BMPString).
	 * @param string $salt Salt.
	 * @param int    $id   1 key, 2 IV, 3 MAC.
	 * @param int    $iter Iterations.
	 * @param int    $n    Output bytes.
	 * @return string
	 */
	public static function kdf( $hash, $u, $v, $bmp, $salt, $id, $iter, $n ) {
		$d    = str_repeat( chr( $id ), $v );
		$fill = static function ( $s ) use ( $v ) {
			if ( '' === $s ) {
				return '';
			}
			$len = $v * (int) ceil( strlen( $s ) / $v );
			return substr( str_repeat( $s, (int) ceil( $len / strlen( $s ) ) ), 0, $len );
		};
		$i   = $fill( $salt ) . $fill( $bmp );
		$out = '';
		while ( strlen( $out ) < $n ) {
			$a = hash( $hash, $d . $i, true );
			for ( $r = 1; $r < $iter; $r++ ) {
				$a = hash( $hash, $a, true );
			}
			$out .= $a;
			if ( strlen( $out ) >= $n ) {
				break;
			}
			$b     = substr( str_repeat( $a, (int) ceil( $v / $u ) ), 0, $v );
			$new_i = '';
			for ( $j = 0, $blocks = strlen( $i ) / $v; $j < $blocks; $j++ ) {
				$block = substr( $i, $j * $v, $v );
				$carry = 1;
				$sum   = '';
				for ( $k = $v - 1; $k >= 0; $k-- ) {
					$x     = ord( $block[ $k ] ) + ord( $b[ $k ] ) + $carry;
					$sum   = chr( $x & 0xff ) . $sum;
					$carry = $x >> 8;
				}
				$new_i .= $sum;
			}
			$i = $new_i;
		}
		return substr( $out, 0, $n );
	}

	/**
	 * RC2 in CBC mode, decryption (RFC 2268), without removing the padding.
	 *
	 * @param string $data Ciphertext (multiple of 8 bytes).
	 * @param string $key  Key.
	 * @param int    $bits Effective key bits.
	 * @param string $iv   IV (8 bytes).
	 * @return string
	 * @throws Exception When the length is not a multiple of 8.
	 */
	public static function rc2_cbc_decrypt( $data, $key, $bits, $iv ) {
		if ( 0 !== strlen( $data ) % 8 || '' === $data ) {
			throw new Exception( 'bad RC2 length' );
		}
		$k    = self::rc2_expand( $key, $bits );
		$out  = '';
		$prev = $iv;
		for ( $p = 0, $n = strlen( $data ); $p < $n; $p += 8 ) {
			$block = substr( $data, $p, 8 );
			$out  .= self::rc2_decrypt_block( $block, $k ) ^ $prev;
			$prev  = $block;
		}
		return $out;
	}

	/**
	 * RC2 key expansion.
	 *
	 * @param string $key  Key.
	 * @param int    $bits Effective key bits.
	 * @return list<int> 64 words.
	 */
	private static function rc2_expand( $key, $bits ) {
		$pi = array_values( unpack( 'C*', (string) hex2bin( self::PITABLE ) ) );
		$l  = array_values( unpack( 'C*', $key ) );
		$t  = count( $l );
		for ( $i = $t; $i < 128; $i++ ) {
			$l[ $i ] = $pi[ ( $l[ $i - 1 ] + $l[ $i - $t ] ) & 0xff ];
		}
		$t8              = (int) ( ( $bits + 7 ) / 8 );
		$tm              = 0xff >> ( 8 * $t8 - $bits );
		$l[ 128 - $t8 ] = $pi[ $l[ 128 - $t8 ] & $tm ];
		for ( $i = 127 - $t8; $i >= 0; $i-- ) {
			$l[ $i ] = $pi[ $l[ $i + 1 ] ^ $l[ $i + $t8 ] ];
		}
		$k = array();
		for ( $i = 0; $i < 64; $i++ ) {
			$k[ $i ] = $l[ 2 * $i ] | ( $l[ 2 * $i + 1 ] << 8 );
		}
		return $k;
	}

	/**
	 * Decrypts one RC2 block.
	 *
	 * @param string    $block 8 bytes.
	 * @param list<int> $k     Expanded key.
	 * @return string
	 */
	public static function rc2_decrypt_block( $block, $k ) {
		$r      = array_values( unpack( 'v4', $block ) );
		$shifts = array( 1, 2, 3, 5 );
		$j      = 63;
		$mix    = static function () use ( &$r, &$j, $k, $shifts ) {
			for ( $i = 3; $i >= 0; $i-- ) {
				$s       = $shifts[ $i ];
				$r[ $i ] = ( ( $r[ $i ] >> $s ) | ( $r[ $i ] << ( 16 - $s ) ) ) & 0xffff;
				$r[ $i ] = ( $r[ $i ] - $k[ $j ] - ( $r[ ( $i + 3 ) % 4 ] & $r[ ( $i + 2 ) % 4 ] ) - ( ( ~$r[ ( $i + 3 ) % 4 ] ) & $r[ ( $i + 1 ) % 4 ] ) ) & 0xffff;
				--$j;
			}
		};
		$mash   = static function () use ( &$r, $k ) {
			for ( $i = 3; $i >= 0; $i-- ) {
				$r[ $i ] = ( $r[ $i ] - $k[ $r[ ( $i + 3 ) % 4 ] & 63 ] ) & 0xffff;
			}
		};
		foreach ( array( 5, 0, 6, 0, 5 ) as $rounds ) {
			if ( 0 === $rounds ) {
				$mash();
				continue;
			}
			for ( $x = 0; $x < $rounds; $x++ ) {
				$mix();
			}
		}
		return pack( 'v4', $r[0], $r[1], $r[2], $r[3] );
	}

	// DER/BER ------------------------------------------------------------------

	/**
	 * Reads the element at an offset.
	 *
	 * @param string $der    Encoded data.
	 * @param int    $offset Start.
	 * @return array{tag:int,constructed:bool,start:int,end:int,next:int,data:string,indefinite:bool}
	 * @throws Exception When malformed.
	 */
	private static function node( $der, $offset ) {
		if ( ! isset( $der[ $offset + 1 ] ) ) {
			throw new Exception( 'truncated' );
		}
		$tag         = ord( $der[ $offset ] );
		$constructed = (bool) ( $tag & 0x20 );
		$p           = $offset + 1;
		$first       = ord( $der[ $p++ ] );
		if ( 0x80 === $first ) {
			if ( ! $constructed ) {
				throw new Exception( 'indefinite primitive' );
			}
			$start = $p;
			$q     = $p;
			while ( true ) {
				if ( ! isset( $der[ $q + 1 ] ) ) {
					throw new Exception( 'unterminated' );
				}
				if ( "\0\0" === substr( $der, $q, 2 ) ) {
					break;
				}
				$q = self::node( $der, $q )['next'];
			}
			return array(
				'tag'         => $tag,
				'constructed' => true,
				'start'       => $start,
				'end'         => $q,
				'next'        => $q + 2,
				'data'        => $der,
				'indefinite'  => true,
			);
		}
		if ( $first < 0x80 ) {
			$len = $first;
		} else {
			$bytes = $first & 0x7f;
			if ( $bytes > 4 ) {
				throw new Exception( 'length too big' );
			}
			$len = 0;
			for ( $i = 0; $i < $bytes; $i++ ) {
				if ( ! isset( $der[ $p ] ) ) {
					throw new Exception( 'truncated length' );
				}
				$len = ( $len << 8 ) | ord( $der[ $p++ ] );
			}
		}
		if ( $p + $len > strlen( $der ) ) {
			throw new Exception( 'truncated value' );
		}
		return array(
			'tag'         => $tag,
			'constructed' => $constructed,
			'start'       => $p,
			'end'         => $p + $len,
			'next'        => $p + $len,
			'data'        => $der,
			'indefinite'  => false,
		);
	}

	/**
	 * Children of a constructed element.
	 *
	 * @param array $node Node.
	 * @return list<array>
	 * @throws Exception When it is not constructed.
	 */
	private static function children( $node ) {
		if ( ! $node['constructed'] ) {
			throw new Exception( 'not constructed' );
		}
		$list = array();
		for ( $p = $node['start']; $p < $node['end']; ) {
			$child  = self::node( $node['data'], $p );
			$list[] = $child;
			$p      = $child['next'];
		}
		return $list;
	}

	/**
	 * Value bytes of a primitive element.
	 *
	 * @param array $node Node.
	 * @return string
	 */
	private static function raw( $node ) {
		if ( $node['indefinite'] ) {
			return substr( $node['data'], $node['start'] - 2, $node['next'] - $node['start'] + 2 );
		}
		if ( $node['constructed'] ) {
			// Whole TLV (a SEQUENCE inside a bag, for example).
			$head = self::header_start( $node );
			return substr( $node['data'], $head, $node['end'] - $head );
		}
		return substr( $node['data'], $node['start'], $node['end'] - $node['start'] );
	}

	/**
	 * Offset of the tag byte of a definite-length node.
	 *
	 * @param array $node Node.
	 * @return int
	 */
	private static function header_start( $node ) {
		$len = $node['end'] - $node['start'];
		if ( $len < 0x80 ) {
			return $node['start'] - 2;
		}
		$bytes = 0;
		for ( $x = $len; $x > 0; $x >>= 8 ) {
			++$bytes;
		}
		return $node['start'] - 2 - $bytes;
	}

	/**
	 * Contents of an OCTET STRING (or an implicit [0]), primitive or constructed.
	 *
	 * @param array $node Node.
	 * @return string
	 */
	private static function octets( $node ) {
		if ( ! $node['constructed'] ) {
			return substr( $node['data'], $node['start'], $node['end'] - $node['start'] );
		}
		$out = '';
		foreach ( self::children( $node ) as $child ) {
			$out .= self::octets( $child );
		}
		return $out;
	}

	/**
	 * OBJECT IDENTIFIER in dotted form.
	 *
	 * @param array $node Node.
	 * @return string
	 * @throws Exception When it is not an OID.
	 */
	private static function oid( $node ) {
		if ( 0x06 !== $node['tag'] ) {
			throw new Exception( 'expected OID' );
		}
		$bytes = array_values( unpack( 'C*', substr( $node['data'], $node['start'], $node['end'] - $node['start'] ) ) );
		$parts = array( (int) ( $bytes[0] / 40 ), $bytes[0] % 40 );
		$value = 0;
		for ( $i = 1, $n = count( $bytes ); $i < $n; $i++ ) {
			$value = ( $value << 7 ) | ( $bytes[ $i ] & 0x7f );
			if ( ! ( $bytes[ $i ] & 0x80 ) ) {
				$parts[] = $value;
				$value   = 0;
			}
		}
		return implode( '.', $parts );
	}

	/**
	 * INTEGER (small, non-negative).
	 *
	 * @param array $node Node.
	 * @return int
	 * @throws Exception When it is not an INTEGER or is too big.
	 */
	private static function integer( $node ) {
		if ( 0x02 !== $node['tag'] || $node['end'] - $node['start'] > 4 ) {
			throw new Exception( 'expected small INTEGER' );
		}
		$value = 0;
		for ( $p = $node['start']; $p < $node['end']; $p++ ) {
			$value = ( $value << 8 ) | ord( $node['data'][ $p ] );
		}
		return $value;
	}

	/**
	 * Overwrites a secret in memory when libsodium is available.
	 *
	 * @param string $secret Secret.
	 */
	private static function wipe( &$secret ) {
		if ( function_exists( 'sodium_memzero' ) && is_string( $secret ) && '' !== $secret ) {
			sodium_memzero( $secret );
		}
	}
}

/**
 * The MAC of the file does not match the password.
 */
class Dotes_Fiscal_Pkcs12_Password extends Exception {
}
