<?php
/**
 * DadsFam AI for email — DNS reasoning.
 *
 * Checking that an SPF record exists is easy and tells you little. This
 * reads what the records actually say:
 *
 *  - SPF is evaluated the way receivers do (RFC 7208): includes followed,
 *    the ten-lookup limit counted, ip4/ip6/a/mx mechanisms and CIDR ranges
 *    matched, so it can answer "does my SPF really let my mail server send
 *    for my domain?" — and spot two SPF records, "+all", or a record that
 *    has outgrown the lookup limit.
 *  - DKIM selectors are found by asking for the ones each provider uses,
 *    so nobody has to know what a selector is.
 *  - DMARC is read for its policy, and checked against how this site's
 *    email is actually sent, to say whether a strict policy will turn the
 *    site's own email away.
 *  - Recipient domains are checked for typing mistakes ("gmial.com").
 *
 * Only DNS lookups through this server's own resolver; nothing is sent to
 * any service.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and reasons about mail DNS.
 */
final class DFSMTP_Brain_DNS {

	/** Lookups SPF may make before receivers give up on it (RFC 7208 §4.6.4). */
	const SPF_LOOKUP_LIMIT = 10;

	/** @var array<string,array> Per-request DNS cache. */
	private static array $cache = array();

	/**
	 * How each provider sends, and what its DNS should contain.
	 *
	 * "mailbox" providers send with your own address as the envelope sender,
	 * so your SPF has to name them; "relay" providers use their own bounce
	 * address and line DMARC up through DKIM signed with your domain.
	 *
	 * @return array<string,array{type:string,spf:string[],dkim:string[]}>
	 */
	public static function providers(): array {
		return array(
			'gmail'      => array(
				'type' => 'mailbox',
				'spf'  => array( '_spf.google.com' ),
				'dkim' => array( 'google' ),
			),
			'outlook'    => array(
				'type' => 'mailbox',
				'spf'  => array( 'spf.protection.outlook.com' ),
				'dkim' => array( 'selector1', 'selector2' ),
			),
			'zoho'       => array(
				'type' => 'mailbox',
				'spf'  => array( 'zoho.com', 'zohomail.com', 'zoho.eu', 'zoho.in' ),
				'dkim' => array( 'zmail', 'zoho', 'default' ),
			),
			'yahoo'      => array(
				'type' => 'mailbox',
				'spf'  => array( '_spf.mail.yahoo.com' ),
				'dkim' => array( 's2048', 's1024' ),
			),
			'hostinger'  => array(
				'type' => 'mailbox',
				'spf'  => array( '_spf.mail.hostinger.com' ),
				'dkim' => array( 'hostingermail1', 'hostingermail2', 'hostingermail3', 'default' ),
			),
			'sendgrid'   => array(
				'type' => 'relay',
				'spf'  => array( 'sendgrid.net' ),
				'dkim' => array( 's1', 's2', 'smtpapi' ),
			),
			'mailgun'    => array(
				'type' => 'relay',
				'spf'  => array( 'mailgun.org' ),
				'dkim' => array( 'krs', 'mx', 'pic', 'k1', 'smtp', 'mailo', 'email' ),
			),
			'ses'        => array(
				'type' => 'relay',
				'spf'  => array( 'amazonses.com' ),
				'dkim' => array(),
			),
			'brevo'      => array(
				'type' => 'relay',
				'spf'  => array( 'spf.brevo.com', 'spf.sendinblue.com' ),
				'dkim' => array( 'brevo1', 'brevo2', 'mail' ),
			),
			'postmark'   => array(
				'type' => 'relay',
				'spf'  => array( 'spf.mtasv.net' ),
				'dkim' => array(),
			),
			'sparkpost'  => array(
				'type' => 'relay',
				'spf'  => array( 'sparkpostmail.com' ),
				'dkim' => array( 'scph0123', 'scph1', 'sp' ),
			),
			// SMTP Senpai (2.3.1) signs with DKIM on your own domain. The SPF
			// include and DKIM selector are shown per account and are not
			// published, so none is assumed: SPF is not judged against the
			// relay's address, and DKIM is found by the usual search.
			'smtpsenpai' => array(
				'type' => 'relay',
				'spf'  => array(),
				'dkim' => array(),
			),
			'cpanel'     => array(
				'type' => 'mailbox',
				'spf'  => array(),
				'dkim' => array( 'default' ),
			),
			'smtp'       => array(
				'type' => 'mailbox',
				'spf'  => array(),
				'dkim' => array( 'default' ),
			),
		);
	}

	/**
	 * Selectors worth trying on any domain, after the provider's own.
	 *
	 * @return string[]
	 */
	public static function common_selectors(): array {
		return array( 'default', 'google', 'selector1', 'selector2', 'k1', 'k2', 'k3', 's1', 's2', 'dkim', 'mail', 'smtp', 'email', 'key1', 'sig1', 'x', 'mxvault', 'everlytickey1', 'mandrill', 'mailjet', 'zmail', 'krs', 'pm', 'protonmail', 'fm1', 'brevo1', 'mg', 'ses', 'dk' );
	}

	/**
	 * Which provider a host belongs to, when the provider setting does not say.
	 *
	 * @param string $host     SMTP host.
	 * @param string $provider Saved provider slug.
	 * @return string Provider key from providers().
	 */
	public static function provider_for( string $host, string $provider = '' ): string {
		$known = self::providers();
		if ( '' !== $provider && 'smtp' !== $provider && isset( $known[ $provider ] ) ) {
			return $provider;
		}
		$host = strtolower( $host );
		$map  = array(
			'gmail'      => '/gmail|google/',
			'outlook'    => '/office365|outlook|microsoft|hotmail|live\.com/',
			'zoho'       => '/zoho/',
			'yahoo'      => '/yahoo|aol/',
			'hostinger'  => '/hostinger/',
			'sendgrid'   => '/sendgrid/',
			'mailgun'    => '/mailgun/',
			'ses'        => '/amazonaws/',
			'brevo'      => '/brevo|sendinblue/',
			'postmark'   => '/postmark/',
			'sparkpost'  => '/sparkpost/',
			'smtpsenpai' => '/mailsenpai/',
		);
		foreach ( $map as $key => $pattern ) {
			if ( preg_match( $pattern, $host ) ) {
				return $key;
			}
		}
		return '' !== $provider && isset( $known[ $provider ] ) ? $provider : 'smtp';
	}

	// ── Raw lookups ──────────────────────────────────────────────────────────

	/**
	 * Forget the lookups made so far in this request, so a full check reads
	 * DNS as it is now (2.3.0).
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * DNS records of one type, cached for the request.
	 *
	 * @param string $name Name to look up.
	 * @param int    $type DNS_TXT, DNS_MX, DNS_A, DNS_AAAA or DNS_CNAME.
	 * @return array
	 */
	public static function records( string $name, int $type ): array {
		$name = strtolower( rtrim( trim( $name ), '.' ) );
		$key  = $type . '|' . $name;
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		/**
		 * Short-circuits a DNS lookup (used by tests, and by hosts whose PHP
		 * cannot resolve). Return an array of dns_get_record()-shaped rows.
		 *
		 * @since 2.2.0
		 *
		 * @param array|null $pre  Rows, or null to look up normally.
		 * @param string     $name Name.
		 * @param int        $type DNS_* type.
		 */
		$pre = apply_filters( 'dfsmtp_brain_dns_pre', null, $name, $type );
		if ( is_array( $pre ) ) {
			self::$cache[ $key ] = $pre;
			return $pre;
		}

		$out = array();
		if ( '' !== $name && function_exists( 'dns_get_record' ) && preg_match( '/^[a-z0-9._\-]+$/', $name ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- "no such record" is a normal answer, not a fault.
			$res = @dns_get_record( $name, $type );
			$out = is_array( $res ) ? $res : array();
		}
		self::$cache[ $key ] = $out;
		return $out;
	}

	/**
	 * TXT strings at a name (multi-part records joined, as receivers do).
	 *
	 * @param string $name Name.
	 * @return string[]
	 */
	public static function txt( string $name ): array {
		$out = array();
		foreach ( self::records( $name, DNS_TXT ) as $r ) {
			if ( ! empty( $r['entries'] ) && is_array( $r['entries'] ) ) {
				$out[] = implode( '', $r['entries'] );
			} elseif ( isset( $r['txt'] ) ) {
				$out[] = (string) $r['txt'];
			}
		}
		return $out;
	}

	/**
	 * IPv4 and IPv6 addresses of a name.
	 *
	 * @param string $name Name.
	 * @return string[]
	 */
	public static function addresses( string $name ): array {
		$out = array();
		foreach ( self::records( $name, DNS_A ) as $r ) {
			if ( ! empty( $r['ip'] ) ) {
				$out[] = (string) $r['ip'];
			}
		}
		foreach ( self::records( $name, DNS_AAAA ) as $r ) {
			if ( ! empty( $r['ipv6'] ) ) {
				$out[] = (string) $r['ipv6'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Mail servers for a domain, best first.
	 *
	 * @param string $domain Domain.
	 * @return string[]
	 */
	public static function mx( string $domain ): array {
		$rows = self::records( $domain, DNS_MX );
		usort( $rows, static fn( $a, $b ) => (int) ( $a['pri'] ?? 0 ) <=> (int) ( $b['pri'] ?? 0 ) );
		return array_values( array_filter( array_map( static fn( $r ) => strtolower( (string) ( $r['target'] ?? '' ) ), $rows ) ) );
	}

	// ── SPF ──────────────────────────────────────────────────────────────────

	/**
	 * Every SPF record published for a domain.
	 *
	 * @param string $domain Domain.
	 * @return string[]
	 */
	public static function spf_records( string $domain ): array {
		return array_values( array_filter( self::txt( $domain ), static fn( $t ) => (bool) preg_match( '/^v=spf1(\s|$)/i', trim( $t ) ) ) );
	}

	/**
	 * Evaluate SPF for an IP and domain, the way a receiving server does.
	 *
	 * @param string $ip     Sending IP.
	 * @param string $domain Domain in the envelope sender.
	 * @return array{result:string,lookups:int,matched:string,includes:string[],problems:string[]}
	 */
	public static function spf_check( string $ip, string $domain ): array {
		$state = array(
			'lookups'  => 0,
			'includes' => array(),
			'problems' => array(),
			'void'     => 0,
		);
		$res   = self::spf_eval( $ip, strtolower( $domain ), $state, 0 );
		return array(
			'result'   => $res['result'],
			'lookups'  => $state['lookups'],
			'matched'  => $res['matched'],
			'includes' => array_values( array_unique( $state['includes'] ) ),
			'problems' => array_values( array_unique( $state['problems'] ) ),
		);
	}

	/**
	 * Every domain an SPF record pulls in, and how many lookups it costs,
	 * without needing an IP (for "does it include Google?").
	 *
	 * @param string $domain Domain.
	 * @return array{includes:string[],lookups:int,problems:string[]}
	 */
	public static function spf_tree( string $domain ): array {
		$check = self::spf_check( '192.0.2.1', $domain ); // TEST-NET-1: never authorised anywhere.
		return array(
			'includes' => $check['includes'],
			'lookups'  => $check['lookups'],
			'problems' => $check['problems'],
		);
	}

	/**
	 * One level of SPF evaluation.
	 *
	 * @param string $ip     IP.
	 * @param string $domain Domain.
	 * @param array  $state  Shared counters.
	 * @param int    $depth  Include depth.
	 * @return array{result:string,matched:string}
	 */
	private static function spf_eval( string $ip, string $domain, array &$state, int $depth ): array {
		if ( $depth > 10 ) {
			$state['problems'][] = 'loop';
			return array(
				'result'  => 'permerror',
				'matched' => '',
			);
		}
		$records = self::spf_records( $domain );
		if ( empty( $records ) ) {
			return array(
				'result'  => 'none',
				'matched' => '',
			);
		}
		if ( count( $records ) > 1 ) {
			$state['problems'][] = 'multiple:' . $domain;
			return array(
				'result'  => 'permerror',
				'matched' => '',
			);
		}

		$terms    = preg_split( '/\s+/', trim( (string) $records[0] ) );
		$redirect = '';
		foreach ( array_slice( (array) $terms, 1 ) as $term ) {
			if ( '' === $term ) {
				continue;
			}
			if ( 0 === stripos( $term, 'redirect=' ) ) {
				$redirect = strtolower( substr( $term, 9 ) );
				continue;
			}
			if ( false !== strpos( $term, '=' ) && ! preg_match( '/^[+\-~?]?(?:include|a|mx|ptr|ip4|ip6|exists|all)\b/i', $term ) ) {
				continue; // exp= and unknown modifiers.
			}

			$qual = '+';
			if ( in_array( $term[0], array( '+', '-', '~', '?' ), true ) ) {
				$qual = $term[0];
				$term = substr( $term, 1 );
			}
			$mech = strtolower( (string) preg_replace( '/[:\/].*$/', '', $term ) );
			$arg  = '';
			if ( false !== strpos( $term, ':' ) ) {
				$arg = substr( $term, strpos( $term, ':' ) + 1 );
			}
			$cidr4 = 32;
			$cidr6 = 128;
			if ( preg_match( '#/(\d{1,3})(?://(\d{1,3}))?$#', $term, $m ) && 'ip4' !== $mech && 'ip6' !== $mech ) {
				$cidr4 = (int) $m[1];
				$cidr6 = isset( $m[2] ) ? (int) $m[2] : 128;
				$arg   = (string) preg_replace( '#/\d{1,3}(?://\d{1,3})?$#', '', $arg );
			}
			$target = '' !== $arg ? strtolower( $arg ) : $domain;

			$hit = false;
			switch ( $mech ) {
				case 'all':
					if ( '+' === $qual ) {
						$state['problems'][] = 'plus_all';
					}
					$hit = true;
					break;
				case 'ip4':
				case 'ip6':
					$hit = self::ip_in_range( $ip, $arg );
					break;
				case 'a':
					++$state['lookups'];
					foreach ( self::addresses( $target ) as $addr ) {
						if ( self::ip_in_range( $ip, $addr . '/' . ( false !== strpos( $addr, ':' ) ? $cidr6 : $cidr4 ) ) ) {
							$hit = true;
							break;
						}
					}
					break;
				case 'mx':
					++$state['lookups'];
					foreach ( array_slice( self::mx( $target ), 0, 10 ) as $mx_host ) {
						foreach ( self::addresses( $mx_host ) as $addr ) {
							if ( self::ip_in_range( $ip, $addr . '/' . ( false !== strpos( $addr, ':' ) ? $cidr6 : $cidr4 ) ) ) {
								$hit = true;
								break 2;
							}
						}
					}
					break;
				case 'include':
					++$state['lookups'];
					$state['includes'][] = $target;
					if ( $state['lookups'] > self::SPF_LOOKUP_LIMIT ) {
						$state['problems'][] = 'too_many_lookups';
						return array(
							'result'  => 'permerror',
							'matched' => '',
						);
					}
					$inner = self::spf_eval( $ip, $target, $state, $depth + 1 );
					if ( 'none' === $inner['result'] ) {
						$state['problems'][] = 'include_missing:' . $target;
					}
					$hit = ( 'pass' === $inner['result'] );
					break;
				case 'exists':
					++$state['lookups'];
					$hit = ! empty( self::records( $target, DNS_A ) );
					break;
				case 'ptr':
					++$state['lookups'];
					$state['problems'][] = 'ptr';
					break;
			}

			if ( $state['lookups'] > self::SPF_LOOKUP_LIMIT ) {
				$state['problems'][] = 'too_many_lookups';
				return array(
					'result'  => 'permerror',
					'matched' => '',
				);
			}

			if ( $hit ) {
				$results = array(
					'+' => 'pass',
					'-' => 'fail',
					'~' => 'softfail',
					'?' => 'neutral',
				);
				return array(
					'result'  => $results[ $qual ],
					'matched' => $qual . $term,
				);
			}
		}

		if ( '' !== $redirect ) {
			++$state['lookups'];
			$state['includes'][] = $redirect;
			return self::spf_eval( $ip, $redirect, $state, $depth + 1 );
		}

		return array(
			'result'  => 'neutral',
			'matched' => '',
		);
	}

	/**
	 * Whether an IP falls in a range ("203.0.113.0/24", "2001:db8::/32" or a plain IP).
	 *
	 * @param string $ip    IP.
	 * @param string $range Range.
	 * @return bool
	 */
	public static function ip_in_range( string $ip, string $range ): bool {
		$range = trim( $range );
		$bits  = null;
		if ( false !== strpos( $range, '/' ) ) {
			list( $range, $b ) = explode( '/', $range, 2 );
			$bits              = (int) $b;
		}
		$a = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input simply does not match.
		$b = @inet_pton( $range ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input simply does not match.
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$max  = strlen( $a ) * 8;
		$bits = null === $bits ? $max : max( 0, min( $max, $bits ) );
		$full = intdiv( $bits, 8 );
		if ( substr( $a, 0, $full ) !== substr( $b, 0, $full ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		return ( $a[ $full ] & $mask ) === ( $b[ $full ] & $mask );
	}

	// ── DKIM ─────────────────────────────────────────────────────────────────

	/**
	 * Find the DKIM selectors a domain publishes.
	 *
	 * @param string   $domain    Domain.
	 * @param string[] $preferred Selectors to try first (the provider's own, the saved one).
	 * @param int      $max       Most lookups to spend.
	 * @return array<int,array{selector:string,via:string}>
	 */
	public static function find_dkim( string $domain, array $preferred = array(), int $max = 34 ): array {
		$try   = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_merge( $preferred, self::common_selectors() ) ) ) ) );
		$found = array();
		foreach ( array_slice( $try, 0, $max ) as $sel ) {
			$name = $sel . '._domainkey.' . $domain;
			foreach ( self::txt( $name ) as $txt ) {
				if ( preg_match( '/(?:^|;)\s*(?:v=dkim1|k=rsa|k=ed25519|p=)/i', $txt ) ) {
					$found[] = array(
						'selector' => $sel,
						'via'      => 'txt',
					);
					continue 2;
				}
			}
			// Providers often publish a CNAME pointing at their own key.
			$cname = self::records( $name, DNS_CNAME );
			if ( ! empty( $cname[0]['target'] ) ) {
				$found[] = array(
					'selector' => $sel,
					'via'      => 'cname:' . strtolower( (string) $cname[0]['target'] ),
				);
			}
		}
		return $found;
	}

	// ── DMARC ────────────────────────────────────────────────────────────────

	/**
	 * The organisational domain ("shop.example.co.za" → "example.co.za").
	 *
	 * @param string $domain Domain.
	 * @return string
	 */
	public static function org_domain( string $domain ): string {
		$domain = strtolower( trim( $domain, '.' ) );
		$labels = explode( '.', $domain );
		$count  = count( $labels );
		if ( $count <= 2 ) {
			return $domain;
		}
		$two = $labels[ $count - 2 ] . '.' . $labels[ $count - 1 ];
		$sld = array( 'co.za', 'org.za', 'net.za', 'web.za', 'gov.za', 'ac.za', 'nom.za', 'co.uk', 'org.uk', 'me.uk', 'ltd.uk', 'plc.uk', 'ac.uk', 'gov.uk', 'com.au', 'net.au', 'org.au', 'co.nz', 'org.nz', 'net.nz', 'co.in', 'com.br', 'com.mx', 'co.jp', 'com.sg', 'com.my', 'co.ke', 'com.ng', 'co.zw', 'com.na', 'co.bw', 'co.ls', 'co.mz', 'com.ar', 'com.tr', 'co.il', 'com.hk', 'com.cn', 'com.tw', 'co.kr' );
		return in_array( $two, $sld, true ) ? implode( '.', array_slice( $labels, -3 ) ) : $two;
	}

	/**
	 * The DMARC policy that applies to a domain, if any.
	 *
	 * @param string $domain From-address domain.
	 * @return array{found:bool,record:string,at:string,p:string,sp:string,pct:int,rua:string,adkim:string,aspf:string}
	 */
	public static function dmarc( string $domain ): array {
		$out = array(
			'found'  => false,
			'record' => '',
			'at'     => '',
			'p'      => '',
			'sp'     => '',
			'pct'    => 100,
			'rua'    => '',
			'adkim'  => 'r',
			'aspf'   => 'r',
		);
		$org = self::org_domain( $domain );
		foreach ( array_unique( array( $domain, $org ) ) as $name ) {
			foreach ( self::txt( '_dmarc.' . $name ) as $txt ) {
				if ( ! preg_match( '/^v=dmarc1/i', trim( $txt ) ) ) {
					continue;
				}
				$out['found']  = true;
				$out['record'] = trim( $txt );
				$out['at']     = '_dmarc.' . $name;
				foreach ( explode( ';', $txt ) as $tag ) {
					$parts = array_map( 'trim', explode( '=', $tag, 2 ) );
					if ( 2 !== count( $parts ) ) {
						continue;
					}
					$k = strtolower( $parts[0] );
					$v = $parts[1];
					if ( in_array( $k, array( 'p', 'sp', 'adkim', 'aspf' ), true ) ) {
						$out[ $k ] = strtolower( $v );
					} elseif ( 'pct' === $k ) {
						$out['pct'] = max( 0, min( 100, (int) $v ) );
					} elseif ( 'rua' === $k ) {
						$out['rua'] = $v;
					}
				}
				if ( '' === $out['sp'] ) {
					$out['sp'] = $out['p'];
				}
				// A subdomain without its own record follows the parent's sp=.
				if ( $name !== $domain && $domain !== $org ) {
					$out['p'] = $out['sp'];
				}
				return $out;
			}
		}
		return $out;
	}

	// ── Recipient typos ──────────────────────────────────────────────────────

	/**
	 * Mailbox domains people mistype most, worldwide and in South Africa.
	 *
	 * @return string[]
	 */
	public static function popular_domains(): array {
		return array( 'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'ymail.com', 'rocketmail.com', 'hotmail.com', 'hotmail.co.uk', 'hotmail.co.za', 'outlook.com', 'outlook.co.za', 'live.com', 'live.co.za', 'live.co.uk', 'msn.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'gmx.com', 'gmx.net', 'mail.com', 'protonmail.com', 'proton.me', 'zoho.com', 'yandex.com', 'comcast.net', 'verizon.net', 'att.net', 'btinternet.com', 'sky.com', 'web.de', 'mweb.co.za', 'telkomsa.net', 'vodamail.co.za', 'webmail.co.za', 'iafrica.com', 'absamail.co.za', 'cybersmart.co.za', 'afrihost.co.za', 'lantic.net', 'polka.co.za', 'xsinet.co.za', 'netactive.co.za' );
	}

	/**
	 * The domain someone most likely meant, when this one looks like a typo.
	 *
	 * @param string   $domain    Recipient domain.
	 * @param string[] $known_ok  Domains this site has delivered to.
	 * @return string The likely intended domain, or '' when it looks fine.
	 */
	public static function typo_of( string $domain, array $known_ok = array() ): string {
		$domain = strtolower( trim( $domain ) );
		if ( '' === $domain || false === strpos( $domain, '.' ) ) {
			return '';
		}
		$popular = self::popular_domains();
		if ( in_array( $domain, $popular, true ) ) {
			return '';
		}
		$best      = '';
		$best_dist = 99;
		foreach ( $popular as $p ) {
			$d = self::distance( $domain, $p );
			if ( $d < $best_dist ) {
				$best      = $p;
				$best_dist = $d;
			}
		}
		// One slip for most domains, two for long ones; a domain this site
		// already delivers to regularly is somebody's real company.
		$allowed = strlen( $best ) >= 11 ? 2 : 1;
		if ( '' === $best || $best_dist > $allowed || in_array( $domain, $known_ok, true ) ) {
			return '';
		}
		return $best;
	}

	/**
	 * Optimal string alignment distance (Damerau–Levenshtein with adjacent swaps).
	 *
	 * @param string $a First.
	 * @param string $b Second.
	 * @return int
	 */
	public static function distance( string $a, string $b ): int {
		$la = strlen( $a );
		$lb = strlen( $b );
		if ( 0 === $la ) {
			return $lb;
		}
		if ( 0 === $lb ) {
			return $la;
		}
		if ( abs( $la - $lb ) > 3 ) {
			return 99;
		}
		$d = array();
		for ( $i = 0; $i <= $la; $i++ ) {
			$d[ $i ][0] = $i;
		}
		for ( $j = 0; $j <= $lb; $j++ ) {
			$d[0][ $j ] = $j;
		}
		for ( $i = 1; $i <= $la; $i++ ) {
			for ( $j = 1; $j <= $lb; $j++ ) {
				$cost          = ( $a[ $i - 1 ] === $b[ $j - 1 ] ) ? 0 : 1;
				$d[ $i ][ $j ] = min( $d[ $i - 1 ][ $j ] + 1, $d[ $i ][ $j - 1 ] + 1, $d[ $i - 1 ][ $j - 1 ] + $cost );
				if ( $i > 1 && $j > 1 && $a[ $i - 1 ] === $b[ $j - 2 ] && $a[ $i - 2 ] === $b[ $j - 1 ] ) {
					$d[ $i ][ $j ] = min( $d[ $i ][ $j ], $d[ $i - 2 ][ $j - 2 ] + 1 );
				}
			}
		}
		return (int) $d[ $la ][ $lb ];
	}
}
