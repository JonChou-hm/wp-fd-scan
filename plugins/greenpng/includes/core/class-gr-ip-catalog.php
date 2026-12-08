<?php
/**
 * The IP lists vocabulary: crawler categories and their actions, the
 * known crawlers (user-agent pattern, reverse-DNS domain), and the
 * known hosting providers (category, ASNs). Range data lives in the
 * range tables; this class only names what the ranges mean.
 *
 * Provider slugs keep the names the earlier IDC registry used, so
 * access policies saved against them keep matching.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Static catalog of crawler and hosting-provider identities.
 */
final class Gr_Ip_Catalog {

    /** Crawler action: verified crawlers skip the security filters. */
    public const ACTION_ALLOW = 'allow';

    /** Crawler action: label the request, apply the normal filters. */
    public const ACTION_MONITOR = 'monitor';

    /** Crawler action: refuse the request with 403. */
    public const ACTION_BLOCK = 'block';

    /** Hosting category: large public clouds. */
    public const HOSTING_CLOUD = 'cloud';

    /** Hosting category: hosting, VPS, and dedicated-server networks. */
    public const HOSTING_HOSTING = 'hosting';

    /** Hosting category: CDN and edge networks. */
    public const HOSTING_CDN = 'cdn';

    /**
     * Crawler categories with their default action.
     *
     * @return array<string, array{name: string, description: string, default: string}>
     */
    public static function crawler_categories(): array {
        return array(
            'search'       => array(
                'name'        => __( 'Search engines', 'greenpng' ),
                'description' => __( 'Crawlers that index your pages for web search.', 'greenpng' ),
                'default'     => self::ACTION_ALLOW,
            ),
            'ai_crawler'   => array(
                'name'        => __( 'AI training crawlers', 'greenpng' ),
                'description' => __( 'Crawlers that collect pages to train AI models.', 'greenpng' ),
                'default'     => self::ACTION_MONITOR,
            ),
            'ai_search'    => array(
                'name'        => __( 'AI search crawlers', 'greenpng' ),
                'description' => __( 'Crawlers that index pages for AI search answers.', 'greenpng' ),
                'default'     => self::ACTION_MONITOR,
            ),
            'ai_assistant' => array(
                'name'        => __( 'AI assistants', 'greenpng' ),
                'description' => __( 'Fetches made when a person asks an AI assistant to read a page.', 'greenpng' ),
                'default'     => self::ACTION_MONITOR,
            ),
            'seo'          => array(
                'name'        => __( 'SEO and marketing tools', 'greenpng' ),
                'description' => __( 'Backlink, ranking, and site-audit crawlers.', 'greenpng' ),
                'default'     => self::ACTION_MONITOR,
            ),
            'monitor'      => array(
                'name'        => __( 'Uptime monitors', 'greenpng' ),
                'description' => __( 'Services that check whether your site is online.', 'greenpng' ),
                'default'     => self::ACTION_MONITOR,
            ),
            'social'       => array(
                'name'        => __( 'Social link previews', 'greenpng' ),
                'description' => __( 'Fetches that build link previews in social apps and chat tools.', 'greenpng' ),
                'default'     => self::ACTION_MONITOR,
            ),
            'fetcher'      => array(
                'name'        => __( 'Other fetchers', 'greenpng' ),
                'description' => __( 'Feed readers, verification tools, and other automated fetchers.', 'greenpng' ),
                'default'     => self::ACTION_MONITOR,
            ),
        );
    }

    /**
     * Known crawlers. 'ua' is a case-insensitive user-agent pattern;
     * 'ptr' is the reverse-DNS domain pattern used for verification
     * when the operator documents one, '' otherwise. A crawler with
     * neither an official IP list nor a 'ptr' pattern can be
     * recognized by its user agent but never verified.
     *
     * @return array<string, array{name: string, operator: string, category: string, ua: string, ptr: string}>
     */
    public static function bots(): array {
        return array(
            'googlebot'           => array(
                'name'     => 'Googlebot',
                'operator' => 'Google',
                'category' => 'search',
                'ua'       => '/googlebot|google-inspectiontool|storebot-google|googleother/i',
                'ptr'      => '/\.(?:googlebot|google)\.com$/i',
            ),
            'google_special'      => array(
                'name'     => 'Google special-case crawlers',
                'operator' => 'Google',
                'category' => 'search',
                'ua'       => '/adsbot-google|mediapartners-google|apis-google|google-safety/i',
                'ptr'      => '/\.(?:googlebot|google)\.com$/i',
            ),
            'google_fetcher'      => array(
                'name'     => 'Google user-triggered fetchers',
                'operator' => 'Google',
                'category' => 'fetcher',
                'ua'       => '/google-site-verification|feedfetcher-google|google-read-aloud|googleproducer|google-pagerenderer/i',
                'ptr'      => '/\.(?:google|googleusercontent)\.com$/i',
            ),
            'bingbot'             => array(
                'name'     => 'Bingbot',
                'operator' => 'Microsoft',
                'category' => 'search',
                'ua'       => '/bingbot|bingpreview|msnbot|adidxbot/i',
                'ptr'      => '/\.search\.msn\.com$/i',
            ),
            'applebot'            => array(
                'name'     => 'Applebot',
                'operator' => 'Apple',
                'category' => 'search',
                'ua'       => '/applebot/i',
                'ptr'      => '/\.applebot\.apple\.com$/i',
            ),
            'duckduckbot'         => array(
                'name'     => 'DuckDuckBot',
                'operator' => 'DuckDuckGo',
                'category' => 'search',
                'ua'       => '/duckduckbot|duckduckgo-favicons-bot/i',
                'ptr'      => '',
            ),
            'yandexbot'           => array(
                'name'     => 'YandexBot',
                'operator' => 'Yandex',
                'category' => 'search',
                'ua'       => '/yandex(?:bot|images|accessibilitybot|mobilebot|video|metrika|direct)/i',
                'ptr'      => '/\.yandex\.(?:ru|net|com)$/i',
            ),
            'baiduspider'         => array(
                'name'     => 'Baiduspider',
                'operator' => 'Baidu',
                'category' => 'search',
                'ua'       => '/baiduspider/i',
                'ptr'      => '/\.(?:baidu\.com|baidu\.jp)$/i',
            ),
            'sogou'               => array(
                'name'     => 'Sogou spider',
                'operator' => 'Sogou',
                'category' => 'search',
                'ua'       => '/sogou\s*(?:web|inst|pic|news|video)?\s*spider/i',
                'ptr'      => '/\.sogou\.com$/i',
            ),
            'petalbot'            => array(
                'name'     => 'PetalBot',
                'operator' => 'Huawei',
                'category' => 'search',
                'ua'       => '/petalbot/i',
                'ptr'      => '/\.petalsearch\.com$/i',
            ),
            'seznambot'           => array(
                'name'     => 'SeznamBot',
                'operator' => 'Seznam',
                'category' => 'search',
                'ua'       => '/seznambot/i',
                'ptr'      => '/\.seznam\.cz$/i',
            ),
            'yeti'                => array(
                'name'     => 'Yeti (Naver)',
                'operator' => 'Naver',
                'category' => 'search',
                'ua'       => '/\byeti\//i',
                'ptr'      => '/\.naver\.com$/i',
            ),
            'gptbot'              => array(
                'name'     => 'GPTBot',
                'operator' => 'OpenAI',
                'category' => 'ai_crawler',
                'ua'       => '/gptbot/i',
                'ptr'      => '',
            ),
            'oai_searchbot'       => array(
                'name'     => 'OAI-SearchBot',
                'operator' => 'OpenAI',
                'category' => 'ai_search',
                'ua'       => '/oai-searchbot/i',
                'ptr'      => '',
            ),
            'chatgpt_user'        => array(
                'name'     => 'ChatGPT-User',
                'operator' => 'OpenAI',
                'category' => 'ai_assistant',
                'ua'       => '/chatgpt-user/i',
                'ptr'      => '',
            ),
            'perplexitybot'       => array(
                'name'     => 'PerplexityBot',
                'operator' => 'Perplexity',
                'category' => 'ai_search',
                'ua'       => '/perplexitybot/i',
                'ptr'      => '',
            ),
            'perplexity_user'     => array(
                'name'     => 'Perplexity-User',
                'operator' => 'Perplexity',
                'category' => 'ai_assistant',
                'ua'       => '/perplexity-user/i',
                'ptr'      => '',
            ),
            'duckassistbot'       => array(
                'name'     => 'DuckAssistBot',
                'operator' => 'DuckDuckGo',
                'category' => 'ai_assistant',
                'ua'       => '/duckassistbot/i',
                'ptr'      => '',
            ),
            'ccbot'               => array(
                'name'     => 'CCBot',
                'operator' => 'Common Crawl',
                'category' => 'ai_crawler',
                'ua'       => '/ccbot/i',
                'ptr'      => '/\.crawl\.commoncrawl\.org$/i',
            ),
            'claudebot'           => array(
                'name'     => 'ClaudeBot',
                'operator' => 'Anthropic',
                'category' => 'ai_crawler',
                'ua'       => '/claudebot|anthropic-ai/i',
                'ptr'      => '',
            ),
            'claude_searchbot'    => array(
                'name'     => 'Claude-SearchBot',
                'operator' => 'Anthropic',
                'category' => 'ai_search',
                'ua'       => '/claude-searchbot/i',
                'ptr'      => '',
            ),
            'claude_user'         => array(
                'name'     => 'Claude-User',
                'operator' => 'Anthropic',
                'category' => 'ai_assistant',
                'ua'       => '/claude-user/i',
                'ptr'      => '',
            ),
            'amazonbot'           => array(
                'name'     => 'Amazonbot',
                'operator' => 'Amazon',
                'category' => 'ai_crawler',
                'ua'       => '/amazonbot/i',
                'ptr'      => '/\.crawl\.amazonbot\.amazon$/i',
            ),
            'bytespider'          => array(
                'name'     => 'Bytespider',
                'operator' => 'ByteDance',
                'category' => 'ai_crawler',
                'ua'       => '/bytespider/i',
                'ptr'      => '',
            ),
            'meta_externalagent'  => array(
                'name'     => 'Meta-ExternalAgent',
                'operator' => 'Meta',
                'category' => 'ai_crawler',
                'ua'       => '/meta-external(?:agent|fetcher)/i',
                'ptr'      => '',
            ),
            'ahrefsbot'           => array(
                'name'     => 'AhrefsBot',
                'operator' => 'Ahrefs',
                'category' => 'seo',
                'ua'       => '/ahrefs(?:bot|siteaudit)/i',
                'ptr'      => '/\.ahrefs\.(?:com|net)$/i',
            ),
            'semrushbot'          => array(
                'name'     => 'SemrushBot',
                'operator' => 'Semrush',
                'category' => 'seo',
                'ua'       => '/semrushbot|siteauditbot|splitsignalbot/i',
                'ptr'      => '',
            ),
            'mj12bot'             => array(
                'name'     => 'MJ12bot',
                'operator' => 'Majestic',
                'category' => 'seo',
                'ua'       => '/mj12bot/i',
                'ptr'      => '',
            ),
            'dotbot'              => array(
                'name'     => 'DotBot',
                'operator' => 'Moz',
                'category' => 'seo',
                'ua'       => '/dotbot|rogerbot/i',
                'ptr'      => '',
            ),
            'dataforseobot'       => array(
                'name'     => 'DataForSeoBot',
                'operator' => 'DataForSEO',
                'category' => 'seo',
                'ua'       => '/dataforseobot/i',
                'ptr'      => '',
            ),
            'uptimerobot'         => array(
                'name'     => 'UptimeRobot',
                'operator' => 'UptimeRobot',
                'category' => 'monitor',
                'ua'       => '/uptimerobot/i',
                'ptr'      => '',
            ),
            'pingdom'             => array(
                'name'     => 'Pingdom',
                'operator' => 'SolarWinds',
                'category' => 'monitor',
                'ua'       => '/pingdom/i',
                'ptr'      => '',
            ),
            'statuscake'          => array(
                'name'     => 'StatusCake',
                'operator' => 'StatusCake',
                'category' => 'monitor',
                'ua'       => '/statuscake/i',
                'ptr'      => '',
            ),
            'facebookexternalhit' => array(
                'name'     => 'Facebook link preview',
                'operator' => 'Meta',
                'category' => 'social',
                'ua'       => '/facebookexternalhit|facebookcatalog/i',
                'ptr'      => '',
            ),
            'twitterbot'          => array(
                'name'     => 'Twitterbot',
                'operator' => 'X',
                'category' => 'social',
                'ua'       => '/twitterbot/i',
                'ptr'      => '',
            ),
            'linkedinbot'         => array(
                'name'     => 'LinkedInBot',
                'operator' => 'LinkedIn',
                'category' => 'social',
                'ua'       => '/linkedinbot/i',
                'ptr'      => '',
            ),
            'slackbot'            => array(
                'name'     => 'Slackbot',
                'operator' => 'Slack',
                'category' => 'social',
                'ua'       => '/slackbot/i',
                'ptr'      => '',
            ),
            'telegrambot'         => array(
                'name'     => 'TelegramBot',
                'operator' => 'Telegram',
                'category' => 'social',
                'ua'       => '/telegrambot/i',
                'ptr'      => '',
            ),
            'discordbot'          => array(
                'name'     => 'Discordbot',
                'operator' => 'Discord',
                'category' => 'social',
                'ua'       => '/discordbot/i',
                'ptr'      => '',
            ),
            'pinterestbot'        => array(
                'name'     => 'Pinterestbot',
                'operator' => 'Pinterest',
                'category' => 'social',
                'ua'       => '/pinterest(?:bot)?\//i',
                'ptr'      => '/\.pinterest\.com$/i',
            ),
            'so360spider'         => array(
                'name'     => '360Spider',
                'operator' => 'Qihoo 360',
                'category' => 'search',
                'ua'       => '/360spider|haosouspider/i',
                'ptr'      => '',
            ),
            'archive_org_bot'     => array(
                'name'     => 'Internet Archive',
                'operator' => 'Internet Archive',
                'category' => 'fetcher',
                'ua'       => '/archive\.org_bot|ia_archiver/i',
                'ptr'      => '',
            ),
        );
    }

    /**
     * Networks (ASNs) that crawler operators run for themselves, by
     * ASN. Only operator-owned networks are listed: a cloud ASN that
     * also rents servers to the public (Yandex Cloud, Naver Cloud)
     * would let anyone pass as the operator's crawler.
     *
     * @return array<int, string> Bot id by ASN.
     */
    public static function bot_asns(): array {
        $owned = array(
            'baiduspider'         => array( 38365, 55967 ),
            'yandexbot'           => array( 13238 ),
            'so360spider'         => array( 55992 ),
            'seznambot'           => array( 43037, 200600 ),
            'facebookexternalhit' => array( 32934, 63293, 54115 ),
            'bytespider'          => array( 396986, 138699 ),
            'twitterbot'          => array( 13414, 63179, 35995 ),
            'linkedinbot'         => array( 14413, 13443, 55163, 40793, 202745 ),
            'pinterestbot'        => array( 53620 ),
            'telegrambot'         => array( 62041, 62014, 59930, 44907, 211157 ),
            'claudebot'           => array( 399358 ),
            'semrushbot'          => array( 209366 ),
            'ahrefsbot'           => array( 140577 ),
            'archive_org_bot'     => array( 7941, 399784, 207315 ),
        );

        $map = array();
        foreach ( $owned as $bot => $numbers ) {
            foreach ( $numbers as $number ) {
                $map[ $number ] = $bot;
            }
        }

        return $map;
    }

    /**
     * Known hosting providers. ASN-derived ranges whose ASN appears
     * here carry the provider's slug and name; every other hosting ASN
     * is labeled by its own number and registered name.
     *
     * @return array<string, array{name: string, category: string, asns: array<int, int>}>
     */
    public static function providers(): array {
        return array(
            'aws'          => array(
                'name'     => 'Amazon Web Services',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 16509, 14618 ),
            ),
            'gcp'          => array(
                'name'     => 'Google Cloud',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 396982 ),
            ),
            'google'       => array(
                'name'     => 'Google',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 15169, 19527 ),
            ),
            'azure'        => array(
                'name'     => 'Microsoft Azure',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array(),
            ),
            'microsoft'    => array(
                'name'     => 'Microsoft',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 8075, 8068, 8069 ),
            ),
            'oracle'       => array(
                'name'     => 'Oracle Cloud',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 31898 ),
            ),
            'alibaba'      => array(
                'name'     => 'Alibaba Cloud',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 45102, 37963 ),
            ),
            'tencent'      => array(
                'name'     => 'Tencent Cloud',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 45090, 132203 ),
            ),
            'huawei'       => array(
                'name'     => 'Huawei Cloud',
                'category' => self::HOSTING_CLOUD,
                'asns'     => array( 136907, 55990 ),
            ),
            'digitalocean' => array(
                'name'     => 'DigitalOcean',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 14061 ),
            ),
            'linode'       => array(
                'name'     => 'Linode / Akamai Cloud',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 63949 ),
            ),
            'vultr'        => array(
                'name'     => 'Vultr',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 20473 ),
            ),
            'hetzner'      => array(
                'name'     => 'Hetzner',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 24940, 213230, 212317 ),
            ),
            'ovh'          => array(
                'name'     => 'OVHcloud',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 16276, 35540 ),
            ),
            'contabo'      => array(
                'name'     => 'Contabo',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 51167, 141995 ),
            ),
            'leaseweb'     => array(
                'name'     => 'Leaseweb',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 60781, 16265, 28753, 59253, 30633, 19148, 7203 ),
            ),
            'scaleway'     => array(
                'name'     => 'Scaleway',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 12876 ),
            ),
            'ionos'        => array(
                'name'     => 'IONOS',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 8560 ),
            ),
            'm247'         => array(
                'name'     => 'M247',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 9009 ),
            ),
            'datacamp'     => array(
                'name'     => 'DataCamp / CDN77',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 60068 ),
            ),
            'colocrossing' => array(
                'name'     => 'ColoCrossing',
                'category' => self::HOSTING_HOSTING,
                'asns'     => array( 36352 ),
            ),
            'cloudflare'   => array(
                'name'     => 'Cloudflare',
                'category' => self::HOSTING_CDN,
                'asns'     => array( 13335 ),
            ),
            'fastly'       => array(
                'name'     => 'Fastly',
                'category' => self::HOSTING_CDN,
                'asns'     => array( 54113 ),
            ),
            'akamai'       => array(
                'name'     => 'Akamai',
                'category' => self::HOSTING_CDN,
                'asns'     => array( 20940, 16625 ),
            ),
        );
    }

    /**
     * Hosting categories with display names.
     *
     * @return array<string, string>
     */
    public static function hosting_categories(): array {
        return array(
            self::HOSTING_CLOUD   => __( 'Public clouds', 'greenpng' ),
            self::HOSTING_HOSTING => __( 'Hosting, VPS, and dedicated servers', 'greenpng' ),
            self::HOSTING_CDN     => __( 'CDN and edge networks', 'greenpng' ),
        );
    }

    /**
     * Provider slug of one ASN, or '' when the ASN is not a known provider.
     *
     * @param int $asn Autonomous system number.
     * @return string
     */
    public static function provider_for_asn( int $asn ): string {
        static $map = null;

        if ( null === $map ) {
            $map = array();
            foreach ( self::providers() as $slug => $provider ) {
                foreach ( $provider['asns'] as $number ) {
                    $map[ $number ] = $slug;
                }
            }
        }

        return $map[ $asn ] ?? '';
    }

    /**
     * The crawler a user agent claims to be, or '' for none.
     *
     * @param string $ua User-agent string.
     * @return string Bot id.
     */
    public static function bot_for_user_agent( string $ua ): string {
        if ( '' === trim( $ua ) ) {
            return '';
        }

        foreach ( self::bots() as $id => $bot ) {
            if ( 1 === preg_match( $bot['ua'], $ua ) ) {
                return $id;
            }
        }

        return '';
    }

    /**
     * Whether a word is one of the three crawler actions.
     *
     * @param string $action Candidate.
     * @return bool
     */
    public static function is_action( string $action ): bool {
        return in_array( $action, array( self::ACTION_ALLOW, self::ACTION_MONITOR, self::ACTION_BLOCK ), true );
    }
}
