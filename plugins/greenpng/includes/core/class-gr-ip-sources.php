<?php
/**
 * The public IP list sources the owner can refresh from, and the
 * parsers for their formats. Every source is a published, free list:
 * no account, no key, and no visitor data in the request. Nothing here
 * downloads anything; Gr_Ip_Lists_Refresh does, and only after the
 * owner asks.
 *
 * Parsers are strict: a value that is not a CIDR, address, or ASN is
 * dropped, so a publisher that changes its format yields an honest
 * empty result instead of half-parsed ranges.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Source definitions and format parsers.
 */
final class Gr_Ip_Sources {

    /** Table of data-center ranges. */
    public const TABLE_HOSTING = 'hosting';

    /** Table of crawler ranges. */
    public const TABLE_CRAWLERS = 'crawlers';

    /** Source id of the ASN-derived hosting ranges. */
    public const ASN_SOURCE = 'hosting_asn';

    /** Source id of the crawler ranges derived from operator-owned ASNs. */
    public const CRAWLER_ASN_SOURCE = 'crawler_asn';

    /** The iptoasn.com IP-to-ASN database, shared by both ASN sources. */
    public const IPTOASN_URL = 'https://iptoasn.com/data/ip2asn-combined.tsv.gz';

    /** Source id of the AI user-agent directory. */
    public const AGENTS_SOURCE = 'ai_agents';

    /** Overlap priority of official per-provider and per-crawler lists. */
    public const PRIORITY_OFFICIAL = 10;

    /** Overlap priority of ASN-derived ranges. */
    public const PRIORITY_ASN = 50;

    /**
     * Every source. 'entity' is the provider slug (hosting) or bot id
     * (crawlers) its ranges belong to; 'urls' are fetched in order and
     * merged; 'docs' is the publisher's page about the list.
     *
     * @return array<string, array{table: string, entity: string, name: string, urls: array<int, string>, format: string, docs: string, license: string}>
     */
    public static function all(): array {
        // phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- data lists downloaded server-side on an admin click or the opt-in schedule, disclosed under readme External services; nothing here is served to visitors.
        $google  = 'https://developers.google.com/static/search/apis/ipranges/';
        $rezmoss = 'https://raw.githubusercontent.com/rezmoss/cloud-provider-ip-addresses/main/';

        return array(
            'aws'                    => self::hosting( 'aws', 'Amazon Web Services', array( 'https://ip-ranges.amazonaws.com/ip-ranges.json' ), 'aws_json', 'https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-ranges.html' ),
            'gcp'                    => self::hosting( 'gcp', 'Google Cloud', array( 'https://www.gstatic.com/ipranges/cloud.json' ), 'prefixes_json', 'https://cloud.google.com/compute/docs/faq#find_ip_range' ),
            'azure'                  => self::hosting( 'azure', 'Microsoft Azure', array( 'https://www.microsoft.com/en-us/download/details.aspx?id=56519' ), 'azure_page', 'https://www.microsoft.com/en-us/download/details.aspx?id=56519' ),
            'oracle'                 => self::hosting( 'oracle', 'Oracle Cloud', array( 'https://docs.oracle.com/en-us/iaas/tools/public_ip_ranges.json' ), 'oracle_json', 'https://docs.oracle.com/en-us/iaas/Content/General/Concepts/addressranges.htm' ),
            'digitalocean'           => self::hosting( 'digitalocean', 'DigitalOcean', array( 'https://digitalocean.com/geo/google.csv' ), 'geofeed_csv', 'https://docs.digitalocean.com/platform/' ),
            'linode'                 => self::hosting( 'linode', 'Linode / Akamai Cloud', array( 'https://geoip.linode.com/' ), 'geofeed_csv', 'https://www.linode.com/docs/' ),
            'cloudflare'             => self::hosting( 'cloudflare', 'Cloudflare', array( 'https://www.cloudflare.com/ips-v4', 'https://www.cloudflare.com/ips-v6' ), 'cidr_text', 'https://www.cloudflare.com/ips/' ),
            'fastly'                 => self::hosting( 'fastly', 'Fastly', array( 'https://api.fastly.com/public-ip-list' ), 'fastly_json', 'https://www.fastly.com/documentation/reference/api/utils/public-ip-list/' ),
            self::ASN_SOURCE         => array(
                'table'   => self::TABLE_HOSTING,
                'entity'  => '',
                'name'    => __( 'All hosting networks (by ASN and network name)', 'greenpng' ),
                'urls'    => array(
                    'https://raw.githubusercontent.com/X4BNet/lists_vpn/main/input/datacenter/ASN.txt',
                    'https://raw.githubusercontent.com/brianhama/bad-asn-list/master/bad-asn-list.csv',
                    self::IPTOASN_URL,
                ),
                'format'  => 'asn',
                'docs'    => 'https://iptoasn.com/',
                'license' => 'MIT (X4BNet lists_vpn, bad-asn-list); PDDL 1.0 (iptoasn.com)',
            ),
            'googlebot'              => self::crawler( 'googlebot', 'Googlebot', array( $google . 'googlebot.json' ), 'https://developers.google.com/crawling/docs/crawlers-fetchers/verify-google-requests' ),
            'google_special'         => self::crawler( 'google_special', 'Google special-case crawlers', array( $google . 'special-crawlers.json' ), 'https://developers.google.com/crawling/docs/crawlers-fetchers/verify-google-requests' ),
            'google_fetcher'         => self::crawler( 'google_fetcher', 'Google user-triggered fetchers', array( $google . 'user-triggered-fetchers.json', $google . 'user-triggered-fetchers-google.json' ), 'https://developers.google.com/crawling/docs/crawlers-fetchers/verify-google-requests' ),
            'bingbot'                => self::crawler( 'bingbot', 'Bingbot', array( 'https://www.bing.com/toolbox/bingbot.json' ), 'https://www.bing.com/webmasters/help/how-to-verify-bingbot-3905dc26' ),
            'applebot'               => self::crawler( 'applebot', 'Applebot', array( 'https://search.developer.apple.com/applebot.json' ), 'https://support.apple.com/en-us/119829' ),
            'duckduckbot'            => self::crawler( 'duckduckbot', 'DuckDuckBot', array( 'https://duckduckgo.com/duckduckbot.json' ), 'https://duckduckgo.com/duckduckgo-help-pages/results/duckduckbot' ),
            'duckassistbot'          => self::crawler( 'duckassistbot', 'DuckAssistBot', array( 'https://duckduckgo.com/duckassistbot.json' ), 'https://duckduckgo.com/duckduckgo-help-pages/results/duckassistbot' ),
            'gptbot'                 => self::crawler( 'gptbot', 'GPTBot', array( 'https://openai.com/gptbot.json' ), 'https://platform.openai.com/docs/bots' ),
            'oai_searchbot'          => self::crawler( 'oai_searchbot', 'OAI-SearchBot', array( 'https://openai.com/searchbot.json' ), 'https://platform.openai.com/docs/bots' ),
            'chatgpt_user'           => self::crawler( 'chatgpt_user', 'ChatGPT-User', array( 'https://openai.com/chatgpt-user.json' ), 'https://platform.openai.com/docs/bots' ),
            'perplexitybot'          => self::crawler( 'perplexitybot', 'PerplexityBot', array( 'https://www.perplexity.ai/perplexitybot.json' ), 'https://docs.perplexity.ai/guides/bots' ),
            'perplexity_user'        => self::crawler( 'perplexity_user', 'Perplexity-User', array( 'https://www.perplexity.ai/perplexity-user.json' ), 'https://docs.perplexity.ai/guides/bots' ),
            'claudebot'              => self::crawler( 'claudebot', 'ClaudeBot', array( 'https://claude.com/crawling/bots.json' ), 'https://support.claude.com/en/articles/8896518' ),
            'amazonbot'              => self::crawler( 'amazonbot', 'Amazonbot', array( $rezmoss . 'amazonbot/amazonbot_ips_merged_v4.txt', $rezmoss . 'amazonbot/amazonbot_ips_merged_v6.txt' ), 'https://developer.amazon.com/amazonbot', 'cidr_text' ),
            'ccbot'                  => self::crawler( 'ccbot', 'CCBot', array( 'https://index.commoncrawl.org/ccbot.json' ), 'https://commoncrawl.org/ccbot' ),
            'ahrefsbot'              => self::crawler( 'ahrefsbot', 'AhrefsBot', array( 'https://api.ahrefs.com/v3/public/crawler-ip-ranges' ), 'https://help.ahrefs.com/en/articles/78658-what-is-the-list-of-your-ip-ranges' ),
            'uptimerobot'            => self::crawler( 'uptimerobot', 'UptimeRobot', array( 'https://uptimerobot.com/inc/files/ips/IPv4.txt', 'https://uptimerobot.com/inc/files/ips/IPv6.txt' ), 'https://uptimerobot.com/help/locations/', 'cidr_text' ),
            'pingdom'                => self::crawler( 'pingdom', 'Pingdom', array( 'https://my.pingdom.com/probes/ipv4', 'https://my.pingdom.com/probes/ipv6' ), 'https://documentation.solarwinds.com/en/success_center/pingdom/content/topics/pingdom-probe-servers-ip-addresses.htm', 'cidr_text' ),
            'statuscake'             => self::crawler( 'statuscake', 'StatusCake', array( 'https://app.statuscake.com/Workfloor/Locations.php?format=txt' ), 'https://www.statuscake.com/kb/knowledge-base/what-are-your-ips/', 'cidr_text' ),
            self::CRAWLER_ASN_SOURCE => array(
                'table'   => self::TABLE_CRAWLERS,
                'entity'  => '',
                'name'    => __( 'Crawler operators\' own networks (by ASN)', 'greenpng' ),
                'urls'    => array( self::IPTOASN_URL ),
                'format'  => 'asn',
                'docs'    => 'https://iptoasn.com/',
                'license' => 'PDDL 1.0 (iptoasn.com)',
            ),
            self::AGENTS_SOURCE      => array(
                'table'   => 'agents',
                'entity'  => '',
                'name'    => __( 'AI crawler user agents (ai.robots.txt)', 'greenpng' ),
                'urls'    => array( 'https://raw.githubusercontent.com/ai-robots-txt/ai.robots.txt/main/robots.json' ),
                'format'  => 'ai_robots_json',
                'docs'    => 'https://github.com/ai-robots-txt/ai.robots.txt',
                'license' => 'MIT',
            ),
        );
        // phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
    }

    /**
     * One source definition, or null for an unknown id.
     *
     * @param string $id Source id.
     * @return array{table: string, entity: string, name: string, urls: array<int, string>, format: string, docs: string, license: string}|null
     */
    public static function get( string $id ): ?array {
        return self::all()[ $id ] ?? null;
    }

    /**
     * CIDRs from one fetched body.
     *
     * @param string $format Source format word.
     * @param string $body   Response body.
     * @return array<int, string>
     */
    public static function parse( string $format, string $body ): array {
        switch ( $format ) {
            case 'prefixes_json':
                return self::from_json_rows( $body, array( 'prefixes' ), array( 'ipv4Prefix', 'ipv6Prefix' ) );
            case 'aws_json':
                return array_merge(
                    self::from_json_rows( $body, array( 'prefixes' ), array( 'ip_prefix' ) ),
                    self::from_json_rows( $body, array( 'ipv6_prefixes' ), array( 'ipv6_prefix' ) )
                );
            case 'azure_json':
                return self::azure( $body );
            case 'oracle_json':
                return self::parse_oracle( $body );
            case 'fastly_json':
                return self::fastly( $body );
            case 'geofeed_csv':
            case 'cidr_text':
                return self::text( $body );
        }

        return array();
    }

    /**
     * The dated ServiceTags download link published on Microsoft's
     * stable download page, or '' when the page has none.
     *
     * @param string $page Download page HTML.
     * @return string
     */
    public static function azure_link( string $page ): string {
        return 1 === preg_match( '#https://download\.microsoft\.com/[^"\' ]*ServiceTags_Public_[0-9]+\.json#', $page, $match ) ? $match[0] : '';
    }

    /**
     * ASNs from one hosting-ASN list (X4BNet "AS123 # name" lines or
     * a CSV whose first column is the number).
     *
     * @param string $body List body.
     * @return array<int, int>
     */
    public static function asns( string $body ): array {
        $out   = array();
        $lines = preg_split( '/\R/', $body );
        foreach ( false === $lines ? array() : $lines as $line ) {
            if ( 1 === preg_match( '/^\s*(?:AS)?(\d{1,10})\s*(?:[,#]|$)/i', $line, $match ) ) {
                $asn = (int) $match[1];
                if ( $asn > 0 ) {
                    $out[ $asn ] = $asn;
                }
            }
        }

        return array_values( $out );
    }

    /**
     * Streams an iptoasn.com TSV (gzip or plain) and hands every row
     * whose ASN is in the set to the callback as (first, last, asn, name).
     *
     * @param string           $path     Local file path.
     * @param array<int, bool> $asn_set  ASNs to keep, as keys.
     * @param callable         $callback Receives string $first, string $last, int $asn, string $name.
     * @param callable|null    $keep     Also keeps a row outside the set when it returns true for (int $asn, string $name).
     * @return int Rows handed over, or -1 when the file cannot be read.
     */
    public static function each_iptoasn_row( string $path, array $asn_set, callable $callback, ?callable $keep = null ): int {
        $handle = function_exists( 'gzopen' ) && is_readable( $path ) ? gzopen( $path, 'rb' ) : false;
        if ( false === $handle ) {
            return -1;
        }

        $rows = 0;
        while ( ! gzeof( $handle ) ) {
            $line = gzgets( $handle, 4096 );
            if ( false === $line ) {
                break;
            }

            $cols = explode( "\t", rtrim( $line, "\r\n" ) );
            if ( count( $cols ) < 5 || ! ctype_digit( $cols[2] ) ) {
                continue;
            }

            $asn = (int) $cols[2];
            if ( 0 === $asn || ( ! isset( $asn_set[ $asn ] ) && ( null === $keep || ! $keep( $asn, $cols[4] ) ) ) ) {
                continue;
            }

            $callback( $cols[0], $cols[1], $asn, $cols[4] );
            ++$rows;
        }
        gzclose( $handle );

        return $rows;
    }

    /**
     * Whether a registered network name reads as a hosting network:
     * an IDC, data center, server, VPS, colocation, cloud, or CDN
     * operator. Access, mobile, campus, and government names are
     * excluded unless they also name an IDC, cloud, or data center
     * (a carrier's IDC network is hosting; its broadband is not).
     *
     * @param string $name Registered network name.
     * @return bool
     */
    public static function is_hosting_name( string $name ): bool {
        $word = '(?:^|[^A-Z])%s(?:[^A-Z]|$)';
        $pos  = '/' . sprintf( $word, '(?:IDC|VPS|CDN|COLO|COLOCATION|DEDICATED|DEDI)' ) . '|HOSTING|WEBHOST|SERVERS?(?:[^A-Z]|$)|DATA ?-?CENT(?:ER|RE)|CLOUD|RACKSPACE/i';
        if ( 1 !== preg_match( $pos, $name ) ) {
            return false;
        }

        $access = '/BROADBAND|FIBER|FIBRE|CABLE|MOBILE|WIRELESS|CELLULAR|UNIVERSIT|UNIVERSIDAD|COLLEGE|SCHOOL|ACADEM|EDUCATION|BANK|GOVERN|STATE-OF|MINISTRY|HOSPITAL|COLOMBIA|COLORADO/i';
        if ( 1 !== preg_match( $access, $name ) ) {
            return true;
        }

        return 1 === preg_match( '/' . sprintf( $word, 'IDC' ) . '|CLOUD|DATA ?-?CENT/i', $name );
    }

    /**
     * AI crawler user agents from ai.robots.txt's robots.json:
     * agent name to category word.
     *
     * @param string $body robots.json body.
     * @return array<string, string>
     */
    public static function agents( string $body ): array {
        $data = json_decode( $body, true );
        if ( ! is_array( $data ) ) {
            return array();
        }

        $out = array();
        foreach ( $data as $name => $info ) {
            if ( ! is_string( $name ) || 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9 ._\-\/]{1,63}$/', $name ) ) {
                continue;
            }

            $function     = is_array( $info ) && is_string( $info['function'] ?? null ) ? strtolower( $info['function'] ) : '';
            $out[ $name ] = self::agent_category( $function );
        }

        return $out;
    }

    /**
     * Category word for one ai.robots.txt "function" description.
     *
     * @param string $role Lowercased description.
     * @return string
     */
    private static function agent_category( string $role ): string {
        if ( false !== strpos( $role, 'search' ) ) {
            return 'ai_search';
        }
        if ( false !== strpos( $role, 'assistant' ) || false !== strpos( $role, 'agent' ) ) {
            return 'ai_assistant';
        }

        return 'ai_crawler';
    }

    /**
     * Hosting source definition.
     *
     * @param string             $entity Provider slug.
     * @param string             $name   Display name.
     * @param array<int, string> $urls   Source URLs.
     * @param string             $format Format word.
     * @param string             $docs   Publisher page.
     * @return array{table: string, entity: string, name: string, urls: array<int, string>, format: string, docs: string, license: string}
     */
    private static function hosting( string $entity, string $name, array $urls, string $format, string $docs ): array {
        return array(
            'table'   => self::TABLE_HOSTING,
            'entity'  => $entity,
            'name'    => $name,
            'urls'    => $urls,
            'format'  => $format,
            'docs'    => $docs,
            'license' => __( 'Official list published by the provider', 'greenpng' ),
        );
    }

    /**
     * Crawler source definition.
     *
     * @param string             $entity Bot id.
     * @param string             $name   Display name.
     * @param array<int, string> $urls   Source URLs.
     * @param string             $docs   Publisher page.
     * @param string             $format Format word.
     * @return array{table: string, entity: string, name: string, urls: array<int, string>, format: string, docs: string, license: string}
     */
    private static function crawler( string $entity, string $name, array $urls, string $docs, string $format = 'prefixes_json' ): array {
        return array(
            'table'   => self::TABLE_CRAWLERS,
            'entity'  => $entity,
            'name'    => $name,
            'urls'    => $urls,
            'format'  => $format,
            'docs'    => $docs,
            'license' => __( 'Official list published by the operator', 'greenpng' ),
        );
    }

    /**
     * Values of given keys from the rows under a JSON path.
     *
     * @param string             $body JSON body.
     * @param array<int, string> $path Keys leading to the row list.
     * @param array<int, string> $keys Row keys holding CIDRs.
     * @return array<int, string>
     */
    private static function from_json_rows( string $body, array $path, array $keys ): array {
        $node = json_decode( $body, true );
        foreach ( $path as $step ) {
            $node = is_array( $node ) ? ( $node[ $step ] ?? null ) : null;
        }

        $out = array();
        foreach ( is_array( $node ) ? $node : array() as $row ) {
            foreach ( $keys as $key ) {
                if ( is_array( $row ) && is_string( $row[ $key ] ?? null ) && self::is_cidr( $row[ $key ] ) ) {
                    $out[] = trim( $row[ $key ] );
                }
            }
        }

        return $out;
    }

    /**
     * Azure ServiceTags prefixes.
     *
     * @param string $body JSON body.
     * @return array<int, string>
     */
    private static function azure( string $body ): array {
        $data = json_decode( $body, true );
        $out  = array();
        foreach ( is_array( $data ) ? (array) ( $data['values'] ?? array() ) : array() as $value ) {
            foreach ( (array) ( $value['properties']['addressPrefixes'] ?? array() ) as $prefix ) {
                if ( is_string( $prefix ) && self::is_cidr( $prefix ) ) {
                    $out[ $prefix ] = $prefix;
                }
            }
        }

        return array_values( $out );
    }

    /**
     * Oracle Cloud prefixes.
     *
     * @param string $body JSON body.
     * @return array<int, string>
     */
    private static function parse_oracle( string $body ): array {
        $data = json_decode( $body, true );
        $out  = array();
        foreach ( is_array( $data ) ? (array) ( $data['regions'] ?? array() ) : array() as $region ) {
            foreach ( (array) ( $region['cidrs'] ?? array() ) as $row ) {
                if ( is_array( $row ) && is_string( $row['cidr'] ?? null ) && self::is_cidr( $row['cidr'] ) ) {
                    $out[] = $row['cidr'];
                }
            }
        }

        return $out;
    }

    /**
     * Fastly prefixes.
     *
     * @param string $body JSON body.
     * @return array<int, string>
     */
    private static function fastly( string $body ): array {
        $data = json_decode( $body, true );
        $out  = array();
        foreach ( array( 'addresses', 'ipv6_addresses' ) as $key ) {
            foreach ( is_array( $data ) ? (array) ( $data[ $key ] ?? array() ) : array() as $cidr ) {
                if ( is_string( $cidr ) && self::is_cidr( $cidr ) ) {
                    $out[] = $cidr;
                }
            }
        }

        return $out;
    }

    /**
     * First field of every line of a text list or geofeed CSV; '#'
     * lines are comments.
     *
     * @param string $body Text body.
     * @return array<int, string>
     */
    private static function text( string $body ): array {
        $out   = array();
        $lines = preg_split( '/\R/', $body );
        foreach ( false === $lines ? array() : $lines as $line ) {
            $line = trim( $line );
            if ( '' === $line || '#' === $line[0] ) {
                continue;
            }

            $field = trim( (string) strtok( $line, ", \t" ) );
            if ( self::is_cidr( $field ) ) {
                $out[] = $field;
            }
        }

        return $out;
    }

    /**
     * Whether a value is a CIDR or a bare address.
     *
     * @param string $value Candidate.
     * @return bool
     */
    public static function is_cidr( string $value ): bool {
        return null !== Gr_Range_Builder::cidr_bounds( $value );
    }
}
