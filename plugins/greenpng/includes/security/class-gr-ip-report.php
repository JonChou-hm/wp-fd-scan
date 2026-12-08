<?php
/**
 * IP analysis: everything the plugin knows about one address in one
 * place — country, announcing network and company, hosting provider,
 * crawler verdict, reputation, the owner's lists and bans, recent
 * firewall history, and which rule would decide a request from it —
 * with a plain risk verdict and the reasons behind it. Runs locally;
 * the only network work is the reverse DNS check, and only when the
 * caller asks for a crawler verdict.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Abuseipdb;
use GreenPNG\Core\Gr_Asn_Db;
use GreenPNG\Core\Gr_Geoip;
use GreenPNG\Core\Gr_Ip_Catalog;
use GreenPNG\Core\Gr_Ip_Lists;
use GreenPNG\Storage\Gr_Security_Log_Repository;

/**
 * Builds IP analysis reports.
 */
final class Gr_Ip_Report {

    /** Risk levels. */
    public const RISK_LOW    = 'low';
    public const RISK_MEDIUM = 'medium';
    public const RISK_HIGH   = 'high';

    /**
     * Analyzes one address.
     *
     * @param string $ip       Address.
     * @param string $ua       Optional user agent, for the crawler verdict and the device.
     * @param string $path     Path to simulate the firewall decision for.
     * @param bool   $live_dns Run the reverse DNS check now instead of reading the cache.
     * @return array<string, mixed>
     */
    public static function analyze( string $ip, string $ua = '', string $path = '/', bool $live_dns = false ): array {
        $ip = trim( $ip );
        if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            return array( 'valid' => false );
        }

        $public  = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
        $hosting = Gr_Idc_Registry::match( $ip );
        $crawler = Gr_Ip_Lists::classify( $ip, $ua, $live_dns && '' !== $ua );
        $network = Gr_Asn_Db::lookup( $ip, true );
        $source  = null !== $network ? 'full' : '';
        if ( null === $network || 0 === $network['asn'] ) {
            $range   = $crawler['range'];
            $number  = (int) ( $hosting['asn'] ?? ( null !== $range ? $range['asn'] : 0 ) );
            $network = array(
                'asn'  => $number,
                'name' => null !== $hosting ? (string) $hosting['name'] : '',
            );
            $source  = $number > 0 ? 'lists' : '';
        }

        $ban     = Gr_Temp_Bans::is_locked( $ip ) ? array(
            'reason'    => Gr_Temp_Bans::lock_reason( $ip ),
            'remaining' => Gr_Temp_Bans::lock_remaining( $ip ),
        ) : null;
        $history = ( new Gr_Security_Log_Repository() )->search( array(), $ip, '', 20 );
        $profile = '' !== $ua ? Gr_Request_Profile::neutral( $ua ) : null;

        Gr_Ip_Policy_Manager::reset();
        $decision = Gr_Ip_Policy_Manager::evaluate( $ip, '' !== $path ? $path : '/', '' !== $ua ? $ua : 'Mozilla/5.0', null, 'GET' );

        $report = array(
            'valid'      => true,
            'ip'         => $ip,
            'version'    => false !== strpos( $ip, ':' ) ? 6 : 4,
            'public'     => $public,
            'country'    => strtoupper( Gr_Geoip::country( $ip ) ),
            'asn'        => (int) $network['asn'],
            'asn_name'   => (string) $network['name'],
            'asn_source' => $source,
            'asn_db'     => Gr_Asn_Db::available(),
            'hosting'    => $hosting,
            'crawler'    => $crawler,
            'reputation' => Gr_Abuseipdb::verdict( $ip ),
            'trusted'    => Gr_Access_Rules::is_trusted_ip( $ip ),
            'banned'     => Gr_Access_Rules::is_static_banned( $ip ),
            'temp_ban'   => $ban,
            'history'    => $history,
            'profile'    => $profile,
            'decision'   => $decision,
        );

        $verdict          = self::verdict( $report );
        $report['risk']   = $verdict['risk'];
        $report['points'] = $verdict['points'];

        return $report;
    }

    /**
     * Risk level and the observations behind it.
     *
     * @param array<string, mixed> $report Report without the verdict.
     * @return array{risk: string, points: array<int, array{level: string, text: string}>}
     */
    public static function verdict( array $report ): array {
        $points = array();
        $add    = static function ( string $level, string $text ) use ( &$points ): void {
            $points[] = array(
                'level' => $level,
                'text'  => $text,
            );
        };

        if ( ! $report['public'] ) {
            $add( self::RISK_LOW, __( 'Private or reserved address: traffic from your own network or a proxy in front of the site.', 'greenpng' ) );
        }
        if ( $report['trusted'] ) {
            $add( self::RISK_LOW, __( 'On your allow list: never blocked, and its requests are not analyzed.', 'greenpng' ) );
        }
        if ( $report['banned'] ) {
            $add( self::RISK_HIGH, __( 'On your block list.', 'greenpng' ) );
        }
        if ( is_array( $report['temp_ban'] ) ) {
            $add( self::RISK_HIGH, __( 'Temporarily banned right now.', 'greenpng' ) );
        }

        $crawler = $report['crawler'];
        if ( null !== $crawler['bot'] ) {
            $name = (string) $crawler['bot']['name'];
            if ( Gr_Ip_Lists::STATUS_VERIFIED === $crawler['status'] ) {
                /* translators: %s: crawler name. */
                $add( self::RISK_LOW, sprintf( __( 'Verified %s crawler.', 'greenpng' ), $name ) );
            } elseif ( Gr_Ip_Lists::STATUS_FAKE === $crawler['status'] ) {
                /* translators: %s: crawler name. */
                $add( self::RISK_HIGH, sprintf( __( 'Claims to be %s but is not: a spoofed crawler.', 'greenpng' ), $name ) );
            } else {
                /* translators: %s: crawler name. */
                $add( self::RISK_MEDIUM, sprintf( __( 'Claims to be %s; not verified yet.', 'greenpng' ), $name ) );
            }
        } elseif ( is_array( $crawler['range'] ) ) {
            /* translators: %s: crawler or operator name. */
            $add( self::RISK_LOW, sprintf( __( 'Inside the published address ranges of %s.', 'greenpng' ), (string) $crawler['range']['name'] ) );
        }

        $hosting = $report['hosting'];
        if ( is_array( $hosting ) ) {
            if ( Gr_Ip_Catalog::HOSTING_CDN === $hosting['category'] ) {
                /* translators: %s: provider name. */
                $add( self::RISK_LOW, sprintf( __( 'CDN or edge network (%s): usually a proxy in front of a real visitor or of your own site.', 'greenpng' ), (string) $hosting['name'] ) );
            } elseif ( null === $crawler['bot'] || Gr_Ip_Lists::STATUS_VERIFIED !== $crawler['status'] ) {
                /* translators: %s: provider name. */
                $add( self::RISK_MEDIUM, sprintf( __( 'Data center network (%s): people rarely browse from servers, so this is usually a bot, a scraper, a VPN, or a proxy.', 'greenpng' ), (string) $hosting['name'] ) );
            }
        } elseif ( $report['public'] && null === $crawler['bot'] ) {
            $add( self::RISK_LOW, __( 'Not a known data center network: most likely a home, office, or mobile connection.', 'greenpng' ) );
        }

        $reputation = $report['reputation'];
        if ( $reputation['score'] >= 75 ) {
            /* translators: %d: AbuseIPDB confidence score. */
            $add( self::RISK_HIGH, sprintf( __( 'AbuseIPDB abuse confidence %d%%.', 'greenpng' ), $reputation['score'] ) );
        } elseif ( $reputation['score'] >= 25 ) {
            /* translators: %d: AbuseIPDB confidence score. */
            $add( self::RISK_MEDIUM, sprintf( __( 'AbuseIPDB abuse confidence %d%%.', 'greenpng' ), $reputation['score'] ) );
        }

        $refused = 0;
        foreach ( $report['history'] as $row ) {
            if ( in_array( $row['action_taken'] ?? '', array( 'blocked', 'challenged', 'temp_banned' ), true ) ) {
                $refused += (int) $row['hit_count'];
            }
        }
        if ( $refused > 0 ) {
            /* translators: %d: number of refused requests. */
            $add( $refused >= 20 ? self::RISK_HIGH : self::RISK_MEDIUM, sprintf( _n( 'The firewall refused %d request from this address recently.', 'The firewall refused %d requests from this address recently.', $refused, 'greenpng' ), $refused ) );
        }

        $profile = $report['profile'];
        if ( is_array( $profile ) && Gr_Request_Profile::DEVICE_TOOL === $profile['device'] ) {
            $add( self::RISK_MEDIUM, __( 'The user agent belongs to an HTTP tool or automation framework, not a browser.', 'greenpng' ) );
        }

        $risk = self::RISK_LOW;
        foreach ( $points as $point ) {
            if ( self::RISK_HIGH === $point['level'] ) {
                $risk = self::RISK_HIGH;
                break;
            }
            if ( self::RISK_MEDIUM === $point['level'] ) {
                $risk = self::RISK_MEDIUM;
            }
        }
        if ( $report['trusted'] ) {
            $risk = self::RISK_LOW;
        }

        return array(
            'risk'   => $risk,
            'points' => $points,
        );
    }
}
