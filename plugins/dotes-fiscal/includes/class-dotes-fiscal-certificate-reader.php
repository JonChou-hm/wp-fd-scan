<?php
/**
 * Reads an A1 certificate (PKCS#12, .pfx/.p12) with the PHP OpenSSL
 * extension only, and turns its failures into messages a store owner can act on.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Certificate reader.
 */
class Dotes_Fiscal_Certificate_Reader {

	/**
	 * DER of the OID 1.2.840.113549.1.12.1.6 (pbeWithSHA1And40BitRC2-CBC), the
	 * legacy cipher that many Brazilian certificate authorities still use and
	 * that OpenSSL 3 refuses by default. It is in clear text in the file header.
	 */
	const LEGACY_OID = "\x06\x0a\x2a\x86\x48\x86\xf7\x0d\x01\x0c\x01\x06";

	/**
	 * DER of the ICP-Brasil OID 2.16.76.1.3.3 (CNPJ of the holder company),
	 * found in the subjectAltName as an otherName.
	 */
	const CNPJ_OID = "\x06\x05\x60\x4c\x01\x03\x03";

	/**
	 * Reads a certificate.
	 *
	 * @param string $pfx      File contents.
	 * @param string $password Password.
	 * @return array{holder:string,cnpj:string,valid_from:int,valid_to:int,fingerprint:string,issuer:string,converted:string}|WP_Error
	 *         WP_Error codes: no_openssl, empty, not_pfx, password, legacy, no_key.
	 */
	public static function read(
		$pfx,
		#[\SensitiveParameter]
		$password
	) {
		if ( ! function_exists( 'openssl_pkcs12_read' ) ) {
			return new WP_Error( 'no_openssl', __( 'The OpenSSL extension of PHP is not available on this server. Ask your host to enable it.', 'dotes-fiscal' ) );
		}
		if ( '' === $pfx ) {
			return new WP_Error( 'empty', __( 'The certificate file is empty.', 'dotes-fiscal' ) );
		}
		if ( "\x30" !== $pfx[0] ) {
			return new WP_Error( 'not_pfx', __( 'This file is not an A1 certificate. Upload the .pfx or .p12 file you received from the certificate authority. A3 certificates (token or smart card) cannot be uploaded.', 'dotes-fiscal' ) );
		}

		while ( openssl_error_string() ) {
			// Clears earlier OpenSSL errors.
		}

		$certs     = array();
		$converted = '';
		if ( ! openssl_pkcs12_read( $pfx, $certs, (string) $password ) ) {
			$errors = '';
			while ( $error = openssl_error_string() ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Reads the OpenSSL error queue.
				$errors .= $error . "\n";
			}
			// Old cipher that this OpenSSL refuses: open it without OpenSSL and save it again with AES.
			if ( self::is_legacy( $pfx ) || false !== stripos( $errors, 'unsupported' ) ) {
				$new = Dotes_Fiscal_Pkcs12_Legacy::convert( $pfx, (string) $password );
				if ( is_wp_error( $new ) && 'password' === $new->get_error_code() ) {
					return $new;
				}
				if ( is_string( $new ) && openssl_pkcs12_read( $new, $certs, (string) $password ) ) {
					$converted = $new;
				}
			}
			if ( '' === $converted ) {
				return self::failure( $pfx, $errors );
			}
		}

		if ( empty( $certs['pkey'] ) || empty( $certs['cert'] ) ) {
			return new WP_Error( 'no_key', __( 'The file opened, but it has no private key. It is not an A1 certificate: export it again including the private key.', 'dotes-fiscal' ) );
		}

		$details = openssl_x509_parse( $certs['cert'], false );
		if ( ! is_array( $details ) ) {
			return new WP_Error( 'not_pfx', __( 'The certificate inside the file could not be read.', 'dotes-fiscal' ) );
		}

		$common = (string) ( $details['subject']['commonName'] ?? '' );
		$cnpj   = self::cnpj_from_der( self::pem_to_der( $certs['cert'] ) );
		if ( '' === $cnpj && preg_match( '/:(\d{14})\s*$/', $common, $match ) ) {
			$cnpj = $match[1];
		}

		return array(
			'holder'      => trim( (string) preg_replace( '/:\d{11,14}\s*$/', '', $common ) ),
			'cnpj'        => $cnpj,
			'valid_from'  => (int) ( $details['validFrom_time_t'] ?? 0 ),
			'valid_to'    => (int) ( $details['validTo_time_t'] ?? 0 ),
			'fingerprint' => (string) openssl_x509_fingerprint( $certs['cert'], 'sha256' ),
			'issuer'      => (string) ( $details['issuer']['commonName'] ?? '' ),
			// The file saved again with AES when the original used a cipher this server refuses.
			'converted'   => $converted,
		);
	}

	/**
	 * Explains why the file did not open.
	 *
	 * @param string $pfx    File contents.
	 * @param string $errors OpenSSL errors.
	 * @return WP_Error
	 */
	private static function failure( $pfx, $errors ) {
		$openssl3 = defined( 'OPENSSL_VERSION_NUMBER' ) && OPENSSL_VERSION_NUMBER >= 0x30000000;
		$legacy   = self::is_legacy( $pfx );

		if ( $legacy && ( $openssl3 || false !== stripos( $errors, 'unsupported' ) ) && false === stripos( $errors, 'mac verify' ) ) {
			return new WP_Error(
				'legacy',
				__( 'This certificate is protected with an old cipher (RC2-40) that the OpenSSL (version 3 or newer) of your server refuses. The password may be right: the problem is the cipher. Export the certificate again with AES on a computer, then upload the new file:', 'dotes-fiscal' ) . "\n\n"
				. "openssl pkcs12 -legacy -in original.pfx -nodes -out temp.pem\n"
				. "openssl pkcs12 -export -in temp.pem -out new.pfx -keypbe AES-256-CBC -certpbe AES-256-CBC -macalg sha256\n\n"
				. __( 'Delete temp.pem right after: it has the private key without a password. On Windows, you can also import the certificate and export it again with "AES256-SHA256" encryption.', 'dotes-fiscal' )
			);
		}
		if ( false !== stripos( $errors, 'mac verify' ) || '' === trim( $errors ) ) {
			return new WP_Error( 'password', __( 'Wrong password: the certificate did not open with it. Type the password you set when you exported or bought the certificate.', 'dotes-fiscal' ) );
		}
		return new WP_Error( 'password', __( 'The certificate could not be opened. Check the password and whether the file is complete (download it again if needed).', 'dotes-fiscal' ) );
	}

	/**
	 * Whether the PFX uses the legacy RC2-40 cipher (OID in clear text in the header).
	 *
	 * @param string $pfx PKCS#12 contents.
	 * @return bool
	 */
	public static function is_legacy( $pfx ) {
		return false !== strpos( (string) $pfx, self::LEGACY_OID );
	}

	/**
	 * DER bytes of a PEM certificate.
	 *
	 * @param string $pem PEM.
	 * @return string
	 */
	private static function pem_to_der( $pem ) {
		$body = preg_replace( '/-----[^-]+-----|\s+/', '', (string) $pem );
		return (string) base64_decode( (string) $body ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- PEM to DER.
	}

	/**
	 * Reads the length of a DER element.
	 *
	 * @param string $der    DER.
	 * @param int    $offset Position of the length byte (moved past the length).
	 * @return int -1 when malformed.
	 */
	private static function der_length( $der, &$offset ) {
		if ( ! isset( $der[ $offset ] ) ) {
			return -1;
		}
		$first = ord( $der[ $offset++ ] );
		if ( $first < 0x80 ) {
			return $first;
		}
		$bytes  = $first & 0x7f;
		$length = 0;
		for ( $i = 0; $i < $bytes; $i++ ) {
			if ( ! isset( $der[ $offset ] ) ) {
				return -1;
			}
			$length = ( $length << 8 ) | ord( $der[ $offset++ ] );
		}
		return $length;
	}

	/**
	 * CNPJ of the ICP-Brasil otherName 2.16.76.1.3.3: the OID is followed by
	 * an explicit [0] tag that wraps a string (OCTET, Printable, UTF8 or IA5)
	 * with the 14 digits.
	 *
	 * @param string $der Certificate DER.
	 * @return string '' when absent.
	 */
	public static function cnpj_from_der( $der ) {
		$position = strpos( $der, self::CNPJ_OID );
		if ( false === $position ) {
			return '';
		}
		$offset = $position + strlen( self::CNPJ_OID );
		if ( ! isset( $der[ $offset ] ) || "\xa0" !== $der[ $offset ] ) {
			return '';
		}
		++$offset;
		if ( self::der_length( $der, $offset ) < 0 || ! isset( $der[ $offset ] ) ) {
			return '';
		}
		$tag = ord( $der[ $offset++ ] );
		if ( ! in_array( $tag, array( 0x04, 0x0c, 0x13, 0x16 ), true ) ) {
			return '';
		}
		$length = self::der_length( $der, $offset );
		if ( $length <= 0 ) {
			return '';
		}
		$digits = dotes_fiscal_digits( substr( $der, $offset, $length ) );
		return 14 === strlen( $digits ) ? $digits : '';
	}

	/**
	 * Calendar days until a date in the site time zone (0 on the day itself,
	 * negative after it).
	 *
	 * @param int      $valid_to Expiry (Unix time).
	 * @param int|null $now      Now (Unix time).
	 * @return int
	 */
	public static function days_left( $valid_to, $now = null ) {
		$zone  = wp_timezone();
		$today = ( new DateTimeImmutable( '@' . ( null === $now ? time() : (int) $now ) ) )->setTimezone( $zone )->setTime( 0, 0 );
		$end   = ( new DateTimeImmutable( '@' . (int) $valid_to ) )->setTimezone( $zone )->setTime( 0, 0 );
		$diff  = $today->diff( $end );
		return (int) $diff->days * ( $diff->invert ? -1 : 1 );
	}
}
