<?php
declare(strict_types=1);

namespace CheemaForge\DesignSystem;

final class FontManager {
    public const OPTION_KEY = 'cheemaforge_fonts';

    public static function get(): array {
        $saved = get_option(self::OPTION_KEY, []);
        return [
            'google_enabled' => !empty($saved['google_enabled']),
            'google_family'  => (string) ($saved['google_family'] ?? ''),
            'local_name'     => (string) ($saved['local_name'] ?? ''),
            'local_url'      => (string) ($saved['local_url'] ?? ''),
        ];
    }

    public static function enqueue_google(): void {
        $cfg = self::get();
        if (empty($cfg['google_enabled'])) {
            return;
        }
        $families = [];

        if ($cfg['google_enabled'] && $cfg['google_family'] !== '') {
            $global = preg_replace('/[^a-zA-Z0-9\s:+;@,-]/', '', $cfg['google_family']);
            if ($global !== '') {
                $families[] = str_replace(' ', '+', trim($global));
            }
        }

        // Auto-detect Google Fonts used in block fontFamily attributes on the current post
        $post = get_post();
        if ($post && !empty($post->post_content)) {
            $system = ['system-ui', 'sans-serif', 'serif', 'monospace', 'cursive', 'fantasy', 'inherit', 'initial', 'unset', 'arial', 'helvetica', 'georgia', 'times new roman', 'courier new', 'verdana', 'tahoma', 'trebuchet ms', '-apple-system', 'blinkmacsystemfont', 'segoe ui'];
            if (preg_match_all('/"fontFamily"\s*:\s*"([^"]+)"/i', $post->post_content, $m)) {
                foreach (array_unique($m[1]) as $raw) {
                    $primary = trim(str_replace(['"', "'"], '', explode(',', $raw)[0]));
                    if ($primary === '' || str_starts_with($primary, 'var(') || in_array(strtolower($primary), $system, true)) {
                        continue;
                    }
                    $clean = trim((string) preg_replace('/[^a-zA-Z0-9\s-]/', '', $primary));
                    if ($clean !== '') {
                        $families[] = str_replace(' ', '+', $clean) . ':wght@300;400;500;600;700;800';
                    }
                }
            }
        }

        $families = array_values(array_unique($families));
        if (!empty($families)) {
            $query = implode('&family=', $families);
            wp_enqueue_style(
                'cheemaforge-google-fonts',
                'https://fonts.googleapis.com/css2?family=' . $query . '&display=swap',
                [],
                CHEEMAFORGE_VERSION
            );
        }
    }

    public static function to_css(): string {
        $cfg = self::get();
        if ($cfg['local_name'] === '' || $cfg['local_url'] === '') {
            return '';
        }
        $name = preg_replace('/[^a-zA-Z0-9\s\-_]/', '', $cfg['local_name']);
        $url  = esc_url_raw($cfg['local_url']);
        if ($name === '' || $url === '') {
            return '';
        }
        $ext = strtolower(pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PHP_URL_EXTENSION));
        if (!in_array($ext, ['woff2', 'woff', 'ttf', 'otf'], true)) {
            return '';
        }
        $fmt = match ($ext) {
            'woff2' => 'woff2',
            'woff'  => 'woff',
            'ttf'   => 'truetype',
            'otf'   => 'opentype',
        };
        return sprintf('@font-face{font-family:"%s";src:url("%s") format("%s");font-display:swap;}', $name, $url, $fmt);
    }
}