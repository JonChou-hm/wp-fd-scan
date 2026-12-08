<?php
/**
 * The facts firewall rules test, gathered lazily: a fact is looked up
 * the first time a rule asks for it, so a site whose rules only name
 * countries never searches the hosting or ASN tables.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Asn_Db;
use GreenPNG\Core\Gr_Geoip;
use GreenPNG\Core\Gr_Ip_Lists;

/**
 * One request's facts.
 */
final class Gr_Request_Facts {

    /**
     * Client address.
     *
     * @var string
     */
    public string $ip;

    /**
     * Request path.
     *
     * @var string
     */
    public string $path;

    /**
     * User agent.
     *
     * @var string
     */
    public string $ua;

    /**
     * Upper-case request method, '' when unknown.
     *
     * @var string
     */
    public string $method;

    /**
     * Header profile, or null to derive one from the user agent alone.
     *
     * @var array<string, mixed>|null
     */
    private ?array $profile;

    /**
     * Looked-up facts by name.
     *
     * @var array<string, mixed>
     */
    private array $memo = array();

    /**
     * Constructor.
     *
     * @param string                    $ip      Client address.
     * @param string                    $path    Request path.
     * @param string                    $ua      User agent.
     * @param string                    $method  Request method.
     * @param array<string, mixed>|null $profile Header profile of the real request; null when only the user agent is known.
     */
    public function __construct( string $ip, string $path, string $ua, string $method = '', ?array $profile = null ) {
        $this->ip      = $ip;
        $this->path    = $path;
        $this->ua      = $ua;
        $this->method  = strtoupper( $method );
        $this->profile = $profile;
    }

    /**
     * Two-letter country code, '' when unknown.
     *
     * @return string
     */
    public function country(): string {
        if ( ! array_key_exists( 'country', $this->memo ) ) {
            $this->memo['country'] = strtoupper( Gr_Geoip::country( $this->ip ) );
        }

        return $this->memo['country'];
    }

    /**
     * The hosting network the address belongs to.
     *
     * @return array<string, mixed>|null
     */
    public function hosting(): ?array {
        if ( ! array_key_exists( 'hosting', $this->memo ) ) {
            $this->memo['hosting'] = Gr_Idc_Registry::match( $this->ip );
        }

        return $this->memo['hosting'];
    }

    /**
     * The crawler classification.
     *
     * @return array<string, mixed>
     */
    public function crawler(): array {
        if ( ! array_key_exists( 'crawler', $this->memo ) ) {
            $this->memo['crawler'] = Gr_Ip_Lists::classify( $this->ip, $this->ua );
        }

        return $this->memo['crawler'];
    }

    /**
     * The announcing network: number and registered name. The full
     * ASN database answers when the owner built it; otherwise the
     * hosting and crawler lists answer for the networks they cover.
     *
     * @return array{asn: int, name: string}
     */
    public function asn(): array {
        if ( ! array_key_exists( 'asn', $this->memo ) ) {
            $found = Gr_Asn_Db::lookup( $this->ip );
            if ( null === $found ) {
                $hosting = $this->hosting();
                $range   = $this->crawler()['range'] ?? null;
                $number  = (int) ( $hosting['asn'] ?? ( is_array( $range ) ? ( $range['asn'] ?? 0 ) : 0 ) );
                $found   = array(
                    'asn'  => $number,
                    'name' => null !== $hosting ? (string) $hosting['name'] : '',
                );
            }
            $this->memo['asn'] = $found;
        }

        return $this->memo['asn'];
    }

    /**
     * The header profile.
     *
     * @return array{ua: string, browser: string, version: int, os: string, device: string, signals: array<int, string>, score: int, verdict: string}
     */
    public function profile(): array {
        if ( null === $this->profile ) {
            $this->profile = Gr_Request_Profile::analyze(
                array(
                    'HTTP_USER_AGENT'      => $this->ua,
                    'HTTP_ACCEPT'          => '*/*',
                    'HTTP_ACCEPT_LANGUAGE' => 'en',
                    'HTTP_ACCEPT_ENCODING' => 'gzip',
                ),
                false
            );
        }

        return $this->profile;
    }

    /**
     * Header signals, including the scanner user-agent engine's verdict.
     *
     * @return array<int, string>
     */
    public function signals(): array {
        if ( ! array_key_exists( 'signals', $this->memo ) ) {
            $signals = $this->profile()['signals'];
            if ( '' !== $this->ua && null === $this->crawler()['bot'] && Gr_Scanner_Ua::is_scanner( $this->ua ) ) {
                $signals[] = 'scanner_ua';
            }
            $this->memo['signals'] = $signals;
        }

        return $this->memo['signals'];
    }
}
