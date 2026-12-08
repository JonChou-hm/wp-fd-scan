<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Web_Scraper {

    const MAX_CONTENT_CHARS = 500000;
    const REQUEST_TIMEOUT   = 30;
    const MAX_REDIRECTS     = 5;

    /**
     * Fetch and extract readable text from a public webpage.
     *
     * @param string $url Full URL to scrape (http/https only).
     * @return array {success: bool, text: string, error: string, title: string, char_count: int, url: string}
     */
    public static function scrape($url) {
        $result = [
            'success'    => false,
            'text'       => '',
            'error'      => '',
            'title'      => '',
            'char_count' => 0,
            'url'        => '',
        ];

        $url = trim((string) $url);
        if (!self::is_valid_url($url)) {
            $result['error'] = __('Invalid URL. Only http/https URLs are supported.', 'sentient-ai');
            return $result;
        }

        $host = wp_parse_url($url, PHP_URL_HOST);
        if (self::is_private_ip($host)) {
            $result['error'] = __('Cannot scrape private or internal URLs.', 'sentient-ai');
            return $result;
        }

        $response = wp_remote_get($url, [
            'timeout'     => self::REQUEST_TIMEOUT,
            'redirection' => self::MAX_REDIRECTS,
            'sslverify'   => true,
            'user-agent'  => 'SentientAI/' . (defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '2.41'),
        ]);

        if (is_wp_error($response)) {
            $result['error'] = sprintf(
                /* translators: %s: error message from WordPress */
                __('Failed to fetch the URL: %s', 'sentient-ai'),
                $response->get_error_message()
            );
            return $result;
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            /* translators: %d: HTTP status code */
            $result['error'] = sprintf(__('The URL returned HTTP status %d.', 'sentient-ai'), $status);
            return $result;
        }

        $content_type = wp_remote_retrieve_header($response, 'content-type');
        if (!empty($content_type) && stripos($content_type, 'text/html') === false && stripos($content_type, 'text/plain') === false) {
            $result['error'] = __('Only HTML pages can be scraped.', 'sentient-ai');
            return $result;
        }

        $html = wp_remote_retrieve_body($response);
        if (empty($html)) {
            $result['error'] = __('The page returned no content.', 'sentient-ai');
            return $result;
        }

        $title = self::extract_title($html);
        $text  = self::extract_text($html);

        if ('' === trim($text)) {
            $result['error'] = __('No readable content found on the page.', 'sentient-ai');
            return $result;
        }

        if (strlen($text) > self::MAX_CONTENT_CHARS) {
            $text = mb_substr($text, 0, self::MAX_CONTENT_CHARS);
        }

        $result['success']    = true;
        $result['text']       = $text;
        $result['title']      = $title;
        $result['char_count'] = strlen($text);
        $result['url']        = $url;

        return $result;
    }

    /**
     * Validate a URL for scraping (http/https only).
     *
     * @param string $url URL to validate.
     * @return bool
     */
    public static function is_valid_url($url) {
        if ('' === $url || strlen($url) > 2048) {
            return false;
        }
        $parts = wp_parse_url($url);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        return true;
    }

    /**
     * Prevent SSRF by blocking requests to private/internal hosts.
     *
     * @param string $host Hostname to check.
     * @return bool True if the host resolves to a private IP.
     */
    private static function is_private_ip($host) {
        if (empty($host)) {
            return true;
        }

        $ip = gethostbyname($host);
        if (false === $ip || $ip === $host) {
            $ip = $host;
        }

        $long = ip2long($ip);
        if (false === $long) {
            // Non-IPv4 (e.g. IPv6). Block '::1' explicitly and allow everything else.
            return (strtolower($ip) === '::1');
        }

        $long = (int) $long;

        // 127.0.0.0/8
        if (($long & 0xFF000000) === 0x7F000000) {
            return true;
        }
        // 10.0.0.0/8
        if (($long & 0xFF000000) === 0x0A000000) {
            return true;
        }
        // 172.16.0.0/12
        if (($long & 0xFFF00000) === 0xAC100000) {
            return true;
        }
        // 192.168.0.0/16
        if (($long & 0xFFFF0000) === 0xC0A80000) {
            return true;
        }
        // 169.254.0.0/16 (link-local)
        if (($long & 0xFFFF0000) === 0xA9FE0000) {
            return true;
        }

        return false;
    }

    /**
     * Extract the <title> tag content from HTML.
     *
     * @param string $html Raw HTML.
     * @return string Page title or empty string.
     */
    private static function extract_title($html) {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
            return mb_substr($title, 0, 200);
        }
        return '';
    }

    /**
     * Strip navigation, chrome, and markup from HTML, returning readable text.
     *
     * @param string $html Raw HTML.
     * @return string Extracted plain text.
     */
    private static function extract_text($html) {
        // Remove non-content structural blocks: scripts, styles, embedded frames,
        // graphics, and noscript fallbacks. Keep semantic containers (header,
        // nav, footer, aside, form, main, article) — they hold visible text
        // that is valuable for the knowledge base.
        $html = preg_replace('#<(script|style|svg|iframe|noscript)\b[^>]*>.*?</\1>#is', ' ', $html);

        // Remove remaining tags, preserving block boundaries.
        $text = wp_strip_all_tags($html, true);

        // Decode HTML entities to readable characters.
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');

        // Collapse whitespace: replace 2+ whitespace chars with a single space.
        $text = preg_replace('/\s+/u', ' ', $text);

        // Re-introduce paragraph breaks on common block markers to aid chunking.
        $text = preg_replace('/([.!?])\s+(?=[A-Z\x{0600}-\x{06FF}])/u', "$1\n\n", $text);

        return trim($text);
    }
}