<?php
/**
 * WebAuthn relying-party logic (registration + authentication).
 *
 * Pure PHP, uses ext-openssl (ES256, RS256) and optionally ext-sodium (EdDSA).
 * Attestation conveyance "none": the authenticator model is not verified,
 * which is the recommended setting for consumer passkeys.
 *
 * @package PasskeyGate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WebAuthn helper.
 */
class Passkey_Gate_WebAuthn {

	const ALG_ES256 = -7;
	const ALG_RS256 = -257;
	const ALG_EDDSA = -8;

	const FLAG_UP = 0x01;
	const FLAG_UV = 0x04;
	const FLAG_AT = 0x40;
	const FLAG_ED = 0x80;

	/**
	 * Base64url encode.
	 *
	 * @param string $bin Binary.
	 * @return string
	 */
	public static function b64u_encode( $bin ) {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Strict base64url decode.
	 *
	 * @param string $str Encoded string.
	 * @return string|false
	 */
	public static function b64u_decode( $str ) {
		if ( ! is_string( $str ) || '' === $str || ! preg_match( '/^[A-Za-z0-9_-]+$/', $str ) ) {
			return false;
		}
		$pad = strlen( $str ) % 4;
		if ( 1 === $pad ) {
			return false;
		}
		if ( $pad ) {
			$str .= str_repeat( '=', 4 - $pad );
		}
		return base64_decode( strtr( $str, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	/**
	 * Relying party ID (registrable domain of the site).
	 *
	 * @return string
	 */
	public static function rp_id() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return (string) apply_filters( 'passkey_gate_rp_id', strtolower( (string) $host ) );
	}

	/**
	 * Allowed origins (home + site URL, e.g. with and without www).
	 *
	 * @return string[]
	 */
	public static function allowed_origins() {
		$origins = array();
		foreach ( array( home_url(), site_url() ) as $url ) {
			$p = wp_parse_url( $url );
			if ( empty( $p['scheme'] ) || empty( $p['host'] ) ) {
				continue;
			}
			$o = strtolower( $p['scheme'] . '://' . $p['host'] );
			if ( ! empty( $p['port'] ) ) {
				$o .= ':' . (int) $p['port'];
			}
			$origins[] = $o;
		}
		return array_values( array_unique( (array) apply_filters( 'passkey_gate_allowed_origins', $origins ) ) );
	}

	/**
	 * Supported COSE algorithms.
	 *
	 * @return int[]
	 */
	public static function supported_algs() {
		$algs = array( self::ALG_ES256 );
		if ( function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			$algs[] = self::ALG_EDDSA;
		}
		$algs[] = self::ALG_RS256;
		return $algs;
	}

	/**
	 * Parse and validate clientDataJSON.
	 *
	 * @param string $client_data_json Raw JSON.
	 * @param string $type             Expected type.
	 * @param string $challenge        Expected challenge (binary).
	 * @return void
	 * @throws Exception On failure.
	 */
	private static function check_client_data( $client_data_json, $type, $challenge ) {
		if ( strlen( $client_data_json ) > 4096 ) {
			throw new Exception( 'clientData zu groß' );
		}
		$cd = json_decode( $client_data_json, true );
		if ( ! is_array( $cd ) || ! isset( $cd['type'], $cd['challenge'], $cd['origin'] ) ) {
			throw new Exception( 'clientData ungültig' );
		}
		if ( $cd['type'] !== $type ) {
			throw new Exception( 'falscher Vorgangstyp' );
		}
		$got = self::b64u_decode( (string) $cd['challenge'] );
		if ( false === $got || ! hash_equals( $challenge, $got ) ) {
			throw new Exception( 'Challenge stimmt nicht' );
		}
		if ( ! in_array( strtolower( (string) $cd['origin'] ), self::allowed_origins(), true ) ) {
			throw new Exception( 'Origin nicht erlaubt' );
		}
		if ( ! empty( $cd['crossOrigin'] ) ) {
			throw new Exception( 'Cross-Origin nicht erlaubt' );
		}
	}

	/**
	 * Parse authenticator data header.
	 *
	 * @param string $auth_data Binary.
	 * @param bool   $require_uv Require user verification.
	 * @return array{flags:int,count:int}
	 * @throws Exception On failure.
	 */
	private static function check_auth_data_header( $auth_data, $require_uv ) {
		if ( strlen( $auth_data ) < 37 ) {
			throw new Exception( 'authData zu kurz' );
		}
		if ( ! hash_equals( hash( 'sha256', self::rp_id(), true ), substr( $auth_data, 0, 32 ) ) ) {
			throw new Exception( 'RP-ID stimmt nicht' );
		}
		$flags = ord( $auth_data[32] );
		if ( ! ( $flags & self::FLAG_UP ) ) {
			throw new Exception( 'Benutzeranwesenheit fehlt' );
		}
		if ( $require_uv && ! ( $flags & self::FLAG_UV ) ) {
			throw new Exception( 'Benutzerverifizierung fehlt' );
		}
		return array(
			'flags' => $flags,
			'count' => unpack( 'N', substr( $auth_data, 33, 4 ) )[1],
		);
	}

	/**
	 * Verify a registration response.
	 *
	 * @param string $client_data_json  Raw clientDataJSON.
	 * @param string $attestation_obj   Raw attestationObject.
	 * @param string $challenge         Expected challenge (binary).
	 * @param bool   $require_uv        Require UV flag.
	 * @return array{credential_id:string,public_key:string,alg:int,sign_count:int,aaguid:string}
	 * @throws Exception On failure.
	 */
	public static function verify_registration( $client_data_json, $attestation_obj, $challenge, $require_uv ) {
		self::check_client_data( $client_data_json, 'webauthn.create', $challenge );

		if ( strlen( $attestation_obj ) > 16384 ) {
			throw new Exception( 'attestationObject zu groß' );
		}
		$att = Passkey_Gate_CBOR::decode( $attestation_obj );
		if ( ! is_array( $att ) || ! isset( $att['authData'] ) || ! is_string( $att['authData'] ) ) {
			throw new Exception( 'attestationObject ungültig' );
		}
		$ad  = $att['authData'];
		$hdr = self::check_auth_data_header( $ad, $require_uv );
		if ( ! ( $hdr['flags'] & self::FLAG_AT ) ) {
			throw new Exception( 'Keine Zugangsdaten enthalten' );
		}
		if ( strlen( $ad ) < 55 ) {
			throw new Exception( 'authData zu kurz' );
		}
		$aaguid = substr( $ad, 37, 16 );
		$id_len = unpack( 'n', substr( $ad, 53, 2 ) )[1];
		if ( $id_len < 16 || $id_len > 1023 || strlen( $ad ) < 55 + $id_len + 1 ) {
			throw new Exception( 'Credential-ID ungültig' );
		}
		$cred_id = substr( $ad, 55, $id_len );
		$end     = 0;
		$cose    = Passkey_Gate_CBOR::decode_in_place( $ad, 55 + $id_len, $end );
		if ( strlen( $ad ) !== $end && ! ( $hdr['flags'] & self::FLAG_ED ) ) {
			throw new Exception( 'authData hat überzählige Bytes' );
		}
		list( $pem, $alg ) = self::cose_to_key( $cose );

		$hex = bin2hex( $aaguid );
		return array(
			'credential_id' => $cred_id,
			'public_key'    => $pem,
			'alg'           => $alg,
			'sign_count'    => $hdr['count'],
			'aaguid'        => substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 ),
		);
	}

	/**
	 * Verify an authentication assertion.
	 *
	 * @param string $client_data_json Raw clientDataJSON.
	 * @param string $auth_data        Raw authenticatorData.
	 * @param string $signature        Raw signature.
	 * @param string $challenge        Expected challenge (binary).
	 * @param string $public_key       Stored key (PEM or raw Ed25519 in base64).
	 * @param int    $alg              COSE algorithm.
	 * @param int    $stored_count     Stored signature counter.
	 * @param bool   $require_uv       Require UV flag.
	 * @return int New signature counter.
	 * @throws Exception On failure.
	 */
	public static function verify_assertion( $client_data_json, $auth_data, $signature, $challenge, $public_key, $alg, $stored_count, $require_uv ) {
		self::check_client_data( $client_data_json, 'webauthn.get', $challenge );
		$hdr = self::check_auth_data_header( $auth_data, $require_uv );

		if ( strlen( $signature ) > 1024 || strlen( $auth_data ) > 4096 ) {
			throw new Exception( 'Antwort zu groß' );
		}
		$signed = $auth_data . hash( 'sha256', $client_data_json, true );

		$alg = (int) $alg;
		if ( self::ALG_EDDSA === $alg ) {
			if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
				throw new Exception( 'EdDSA nicht verfügbar' );
			}
			$raw = base64_decode( $public_key, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $raw || 32 !== strlen( $raw ) || 64 !== strlen( $signature ) || ! sodium_crypto_sign_verify_detached( $signature, $signed, $raw ) ) {
				throw new Exception( 'Signatur ungültig' );
			}
		} elseif ( self::ALG_ES256 === $alg || self::ALG_RS256 === $alg ) {
			$key = openssl_pkey_get_public( $public_key );
			if ( false === $key || 1 !== openssl_verify( $signed, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
				throw new Exception( 'Signatur ungültig' );
			}
		} else {
			throw new Exception( 'Algorithmus nicht unterstützt' );
		}

		$count = (int) $hdr['count'];
		if ( ( $count > 0 || $stored_count > 0 ) && $count <= (int) $stored_count ) {
			throw new Exception( 'Signaturzähler zurückgesetzt – möglicher geklonter Schlüssel' );
		}
		return $count;
	}

	/**
	 * Convert a COSE key to a storable public key.
	 *
	 * @param mixed $cose Decoded COSE map.
	 * @return array{0:string,1:int} [key, alg]
	 * @throws Exception On unsupported keys.
	 */
	private static function cose_to_key( $cose ) {
		if ( ! is_array( $cose ) || ! isset( $cose[1], $cose[3] ) ) {
			throw new Exception( 'Öffentlicher Schlüssel ungültig' );
		}
		$kty = $cose[1];
		$alg = $cose[3];
		if ( ! in_array( $alg, self::supported_algs(), true ) ) {
			throw new Exception( 'Algorithmus nicht unterstützt' );
		}

		if ( 2 === $kty && self::ALG_ES256 === $alg ) {
			if ( ( $cose[-1] ?? null ) !== 1 || ! is_string( $cose[-2] ?? null ) || ! is_string( $cose[-3] ?? null ) || 32 !== strlen( $cose[-2] ) || 32 !== strlen( $cose[-3] ) ) {
				throw new Exception( 'EC-Schlüssel ungültig' );
			}
			$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . "\x04" . $cose[-2] . $cose[-3];
			$pem = self::pem( $der );
			if ( false === openssl_pkey_get_public( $pem ) ) {
				throw new Exception( 'EC-Punkt ungültig' );
			}
			return array( $pem, $alg );
		}

		if ( 3 === $kty && self::ALG_RS256 === $alg ) {
			$n = $cose[-1] ?? null;
			$e = $cose[-2] ?? null;
			if ( ! is_string( $n ) || ! is_string( $e ) || strlen( $n ) < 256 || strlen( $n ) > 1024 || strlen( $e ) > 8 ) {
				throw new Exception( 'RSA-Schlüssel ungültig' );
			}
			$rsa = self::der_seq( self::der_int( $n ) . self::der_int( $e ) );
			$spk = self::der_seq( self::der_seq( hex2bin( '06092a864886f70d0101010500' ) ) . "\x03" . self::der_len( strlen( $rsa ) + 1 ) . "\x00" . $rsa );
			$pem = self::pem( $spk );
			if ( false === openssl_pkey_get_public( $pem ) ) {
				throw new Exception( 'RSA-Schlüssel ungültig' );
			}
			return array( $pem, $alg );
		}

		if ( 1 === $kty && self::ALG_EDDSA === $alg ) {
			if ( ( $cose[-1] ?? null ) !== 6 || ! is_string( $cose[-2] ?? null ) || 32 !== strlen( $cose[-2] ) ) {
				throw new Exception( 'Ed25519-Schlüssel ungültig' );
			}
			return array( base64_encode( $cose[-2] ), $alg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		throw new Exception( 'Schlüsseltyp nicht unterstützt' );
	}

	/**
	 * PEM wrap.
	 *
	 * @param string $der DER.
	 * @return string
	 */
	private static function pem( $der ) {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * DER length.
	 *
	 * @param int $len Length.
	 * @return string
	 */
	private static function der_len( $len ) {
		if ( $len < 128 ) {
			return chr( $len );
		}
		$b = ltrim( pack( 'N', $len ), "\x00" );
		return chr( 0x80 | strlen( $b ) ) . $b;
	}

	/**
	 * DER sequence.
	 *
	 * @param string $c Content.
	 * @return string
	 */
	private static function der_seq( $c ) {
		return "\x30" . self::der_len( strlen( $c ) ) . $c;
	}

	/**
	 * DER unsigned integer.
	 *
	 * @param string $bytes Big-endian bytes.
	 * @return string
	 */
	private static function der_int( $bytes ) {
		$bytes = ltrim( $bytes, "\x00" );
		if ( '' === $bytes || ord( $bytes[0] ) > 0x7f ) {
			$bytes = "\x00" . $bytes;
		}
		return "\x02" . self::der_len( strlen( $bytes ) ) . $bytes;
	}
}
