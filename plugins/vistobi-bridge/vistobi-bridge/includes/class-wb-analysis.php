<?php
if (!defined('ABSPATH')) exit;

// Read-only structure check of a post's body: links, images, headings, length.
class Vistobi_Bridge_Analysis {
    const MAX_PATHS = 100;

    private static function bare_host($host) {
        return preg_replace('/^www\./', '', strtolower((string) $host));
    }

    // Lower-case path without trailing slash, the same shape the external app uses to match pages.
    public static function normalize_path($path) {
        $path = strtolower(rtrim((string) $path, '/'));
        return $path === '' ? '/' : $path;
    }

    public static function analyze($html, $home_url = null) {
        $html = (string) $html;
        $home = $home_url !== null ? $home_url : home_url('/');
        $site_host = self::bare_host(wp_parse_url($home, PHP_URL_HOST));

        $internal = 0;
        $external = 0;
        $paths = [];
        if (preg_match_all('/<a\s[^>]*href\s*=\s*(["\'])(.*?)\1/is', $html, $m)) {
            foreach ($m[2] as $href) {
                $href = trim(html_entity_decode($href, ENT_QUOTES));
                if ($href === '' || $href[0] === '#' || preg_match('/^(mailto|tel|javascript|sms|data):/i', $href)) continue;
                if (strpos($href, '//') === 0) $href = 'https:' . $href;

                $parts = wp_parse_url($href);
                if ($parts === false) continue;
                $host = isset($parts['host']) ? self::bare_host($parts['host']) : '';
                $is_relative = $host === '' && !isset($parts['scheme']);
                if ($host !== '' && $host !== $site_host) { $external++; continue; }
                if (!$is_relative && $host === '') continue;

                $internal++;
                $path = isset($parts['path']) ? $parts['path'] : '/';
                if ($is_relative && $path !== '' && $path[0] !== '/') continue; // "page/x" relative to the current URL: unknown target.
                // Plain "?p=123" links can't be matched by path.
                if (self::normalize_path($path) === '/' && isset($parts['query']) && preg_match('/(^|&)(p|page_id)=/', $parts['query'])) continue;
                $norm = self::normalize_path($path);
                if (count($paths) < self::MAX_PATHS && !in_array($norm, $paths, true)) $paths[] = $norm;
            }
        }

        $images = 0;
        $missing_alt = 0;
        if (preg_match_all('/<img\b[^>]*>/i', $html, $imgs)) {
            foreach ($imgs[0] as $tag) {
                $images++;
                if (!preg_match('/\balt\s*=\s*(["\'])\s*\S.*?\1/is', $tag)) $missing_alt++;
            }
        }

        $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(self::strip_shortcode_tags($html))));
        $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text));

        return [
            'links' => [
                'internal' => $internal,
                'external' => $external,
                'internal_paths' => $paths,
            ],
            'images' => [
                'count' => $images,
                'missing_alt' => $missing_alt,
            ],
            'h1_count' => preg_match_all('/<h1[\s>]/i', $html),
            'h2_count' => preg_match_all('/<h2[\s>]/i', $html),
            'word_count' => $words,
        ];
    }

    // Elementor keeps a page's real content in its own JSON (_elementor_data); post_content is only
    // a text copy. This turns the widgets' texts, links and images into HTML the check can read.
    public static function elementor_html($json) {
        $data = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($data)) return '';
        $out = [];
        self::walk_elementor($data, $out);
        return implode("\n", $out);
    }

    private static function walk_elementor($node, &$out) {
        if (!is_array($node)) return;
        // A link control: { url, is_external, nofollow }.
        if (isset($node['url']) && is_string($node['url']) && array_key_exists('is_external', $node)) {
            if ($node['url'] !== '') $out[] = '<a href="' . esc_url($node['url']) . '">link</a>';
            return;
        }
        // A media control: { url, id }. Elementor keeps the alt text on the attachment.
        if (isset($node['url']) && is_string($node['url']) && isset($node['id']) && preg_match('/\.(jpe?g|png|gif|webp|avif|svg)(\?|$)/i', $node['url'])) {
            $alt = $node['id'] ? (string) get_post_meta((int) $node['id'], '_wp_attachment_image_alt', true) : '';
            if ($alt === '' && !empty($node['alt'])) $alt = (string) $node['alt'];
            $out[] = '<img src="' . esc_url($node['url']) . '" alt="' . esc_attr($alt) . '">';
            return;
        }
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                self::walk_elementor($value, $out);
            } elseif (is_string($value) && in_array($key, ['editor', 'title', 'description_text', 'title_text', 'text', 'html', 'testimonial_content', 'tab_content', 'item_description', 'alert_description', 'inner_text'], true)) {
                // Heading widgets keep their tag in "header_size".
                if ($key === 'title' && isset($node['header_size']) && preg_match('/^h[1-6]$/', $node['header_size'])) {
                    $out[] = '<' . $node['header_size'] . '>' . $value . '</' . $node['header_size'] . '>';
                } else {
                    $out[] = '<div>' . $value . '</div>';
                }
            }
        }
    }

    // Removes shortcode tags without running them, so counting words never triggers other plugins.
    private static function strip_shortcode_tags($html) {
        return preg_replace('/\[\/?[a-zA-Z][a-zA-Z0-9_\-]*[^\]]*\]/', ' ', (string) $html);
    }
}
