<?php
/**
 * GreenOrbStatistics_Social_Platforms
 *
 * Central authority for social media platform identification.
 * Maps referrer host names to canonical platform names and brand colours.
 *
 * Used by:
 *   - page-views module (classify_referrer / resolve_referrer) to store platform name
 *   - database class (get_social_platform_breakdown) for reporting queries
 *   - referrers template for display labels and colours
 *
 * Design notes:
 *   - Exact host matches first (highest precision)
 *   - Substring patterns for platforms with many country/subdomain variants
 *   - Returns '' when host is not a recognised social platform
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Social_Platforms {

    /**
     * Exact host → platform name.
     */
    private static array $exact = array(
        // Facebook
        'facebook.com'            => 'Facebook',
        'www.facebook.com'        => 'Facebook',
        'm.facebook.com'          => 'Facebook',
        'l.facebook.com'          => 'Facebook',   // link shim
        'lm.facebook.com'         => 'Facebook',
        // X / Twitter
        'x.com'                   => 'X',
        'www.x.com'               => 'X',
        'twitter.com'             => 'X',
        'www.twitter.com'         => 'X',
        't.co'                    => 'X',           // Twitter link shortener
        'mobile.twitter.com'      => 'X',
        // Instagram
        'instagram.com'           => 'Instagram',
        'www.instagram.com'       => 'Instagram',
        'l.instagram.com'         => 'Instagram',  // link shim
        // LinkedIn
        'linkedin.com'            => 'LinkedIn',
        'www.linkedin.com'        => 'LinkedIn',
        'lnkd.in'                 => 'LinkedIn',   // link shortener
        // Pinterest
        'pinterest.com'           => 'Pinterest',
        'www.pinterest.com'       => 'Pinterest',
        'pinterest.co.uk'         => 'Pinterest',
        'pinterest.ca'            => 'Pinterest',
        'pinterest.com.au'        => 'Pinterest',
        'pinterest.de'            => 'Pinterest',
        'pinterest.fr'            => 'Pinterest',
        'pinterest.es'            => 'Pinterest',
        'pinterest.it'            => 'Pinterest',
        'pinterest.jp'            => 'Pinterest',
        'pin.it'                  => 'Pinterest',  // link shortener
        // YouTube
        'youtube.com'             => 'YouTube',
        'www.youtube.com'         => 'YouTube',
        'm.youtube.com'           => 'YouTube',
        'youtu.be'                => 'YouTube',    // link shortener
        'youtube-nocookie.com'    => 'YouTube',
        // TikTok
        'tiktok.com'              => 'TikTok',
        'www.tiktok.com'          => 'TikTok',
        'vm.tiktok.com'           => 'TikTok',
        // Reddit
        'reddit.com'              => 'Reddit',
        'www.reddit.com'          => 'Reddit',
        'old.reddit.com'          => 'Reddit',
        'new.reddit.com'          => 'Reddit',
        'redd.it'                 => 'Reddit',     // link shortener
        'i.redd.it'               => 'Reddit',
        'v.redd.it'               => 'Reddit',
        // Threads (Meta)
        'threads.net'             => 'Threads',
        'www.threads.net'         => 'Threads',
        // Bluesky
        'bsky.app'                => 'Bluesky',
        'staging.bsky.app'        => 'Bluesky',
        // Mastodon (most common instances)
        'mastodon.social'         => 'Mastodon',
        'mastodon.online'         => 'Mastodon',
        'mastodon.world'          => 'Mastodon',
        'fosstodon.org'           => 'Mastodon',
        'infosec.exchange'        => 'Mastodon',
        'hachyderm.io'            => 'Mastodon',
        'aus.social'              => 'Mastodon',
        'indieweb.social'         => 'Mastodon',
        // Snapchat
        'snapchat.com'            => 'Snapchat',
        'www.snapchat.com'        => 'Snapchat',
        // WhatsApp
        'whatsapp.com'            => 'WhatsApp',
        'www.whatsapp.com'        => 'WhatsApp',
        'wa.me'                   => 'WhatsApp',
        'api.whatsapp.com'        => 'WhatsApp',
        // Telegram
        't.me'                    => 'Telegram',
        'telegram.me'             => 'Telegram',
        'telegram.org'            => 'Telegram',
        'web.telegram.org'        => 'Telegram',
        // Discord
        'discord.com'             => 'Discord',
        'www.discord.com'         => 'Discord',
        'discord.gg'              => 'Discord',
        'discordapp.com'          => 'Discord',
        // Tumblr
        'tumblr.com'              => 'Tumblr',
        'www.tumblr.com'          => 'Tumblr',
        // Quora
        'quora.com'               => 'Quora',
        'www.quora.com'           => 'Quora',
        // Hacker News
        'news.ycombinator.com'    => 'Hacker News',
        // Flipboard
        'flipboard.com'           => 'Flipboard',
        'www.flipboard.com'       => 'Flipboard',
        // VK (Russia)
        'vk.com'                  => 'VK',
        'www.vk.com'              => 'VK',
        'vkontakte.ru'            => 'VK',
        // Weibo (China)
        'weibo.com'               => 'Weibo',
        'www.weibo.com'           => 'Weibo',
        'weibo.cn'                => 'Weibo',
        // Line (Asia)
        'line.me'                 => 'Line',
        // KakaoTalk (South Korea)
        'kakao.com'               => 'KakaoTalk',
        'kakaostory.com'          => 'KakaoTalk',
        // Nextdoor
        'nextdoor.com'            => 'Nextdoor',
        'www.nextdoor.com'        => 'Nextdoor',
        // Pocket (save for later — social discovery)
        'getpocket.com'           => 'Pocket',
        'app.getpocket.com'       => 'Pocket',
        // Mix (formerly StumbleUpon)
        'mix.com'                 => 'Mix',
        // Digg
        'digg.com'                => 'Digg',
    );

    /**
     * Substring patterns for platforms that appear on many subdomains/ccTLDs.
     * Order: most specific first.
     *
     * Each entry: [ needle, platform_name ]
     */
    private static array $patterns = array(
        array( 'pinterest.',   'Pinterest' ),   // pinterest.co.uk etc.
        array( 'facebook.',    'Facebook' ),
        array( 'instagram.',   'Instagram' ),
        array( 'linkedin.',    'LinkedIn' ),
        array( 'youtube.',     'YouTube' ),
        array( 'tiktok.',      'TikTok' ),
        array( 'reddit.',      'Reddit' ),
        array( 'twitter.',     'X' ),
        array( 'tumblr.',      'Tumblr' ),
        array( 'snapchat.',    'Snapchat' ),
        array( 'threads.',     'Threads' ),
        array( 'vk.',          'VK' ),
        array( 'weibo.',       'Weibo' ),
        array( 'mastodon.',    'Mastodon' ),
    );

    /**
     * Brand hex colours for charts.
     */
    private static array $colors = array(
        'Facebook'     => '#1877F2',
        'X'            => '#000000',
        'Instagram'    => '#E1306C',
        'LinkedIn'     => '#0A66C2',
        'Pinterest'    => '#E60023',
        'YouTube'      => '#FF0000',
        'TikTok'       => '#010101',
        'Reddit'       => '#FF4500',
        'Threads'      => '#101010',
        'Bluesky'      => '#0085FF',
        'Mastodon'     => '#6364FF',
        'Snapchat'     => '#FFFC00',
        'WhatsApp'     => '#25D366',
        'Telegram'     => '#2AABEE',
        'Discord'      => '#5865F2',
        'Tumblr'       => '#35465C',
        'Quora'        => '#B92B27',
        'Hacker News'  => '#FF6600',
        'Flipboard'    => '#E12828',
        'VK'           => '#0077FF',
        'Weibo'        => '#E6162D',
        'Line'         => '#00C300',
        'KakaoTalk'    => '#FEE500',
        'Nextdoor'     => '#8ED500',
        'Pocket'       => '#EF4056',
        'Mix'          => '#FF8226',
        'Digg'         => '#005BE2',
    );


    // ── Public API ────────────────────────────────────────────────────────

    /**
     * Return the canonical platform name for a referrer host, or '' if not
     * a recognised social media platform.
     *
     * @param  string $host  Referrer hostname (case-insensitive)
     * @return string        Platform name ('Facebook', 'Pinterest', …) or ''
     */
    public static function get_name( string $host ): string {
        $host = strtolower( trim( $host ) );
        if ( $host === '' ) return '';

        if ( isset( self::$exact[ $host ] ) ) {
            return self::$exact[ $host ];
        }

        foreach ( self::$patterns as [ $needle, $name ] ) {
            if ( strpos( $host, $needle ) !== false ) {
                return $name;
            }
        }

        return '';
    }

    /**
     * Whether a host belongs to any known social platform.
     */
    public static function is_social_platform( string $host ): bool {
        return self::get_name( $host ) !== '';
    }

    /**
     * Hex brand colour for a platform name.
     */
    public static function get_color( string $platform_name ): string {
        return self::$colors[ $platform_name ] ?? '#888888';
    }

    /**
     * All platform names that have an assigned brand colour.
     */
    public static function get_known_platform_names(): array {
        return array_keys( self::$colors );
    }
}
