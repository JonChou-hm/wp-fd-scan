<?php
declare(strict_types=1);

namespace CheemaForge\DesignSystem;

final class GlobalTokens {
    public const OPTION_KEY = 'cheemaforge_global_tokens';

    public static function defaults(): array {
        return [
            'primary'   => '#16a34a',
            'text'      => '#0f172a',
            'bg'        => '#ffffff',
            'font'      => 'system-ui, -apple-system, sans-serif',
            'max_width' => '1140px',
        ];
    }

    public static function get(): array {
        $saved = get_option(self::OPTION_KEY, []);
        return array_merge(self::defaults(), is_array($saved) ? $saved : []);
    }

    public static function to_css(): string {
        $t = self::get();
        return sprintf(
            ':root{--cf-primary:%s;--cf-text:%s;--cf-bg:%s;--cf-font:%s;--cf-max-width:%s;}',
            self::clean($t['primary']),
            self::clean($t['text']),
            self::clean($t['bg']),
            self::clean($t['font']),
            self::clean($t['max_width'])
        );
    }

    public static function clean(string $val): string {
        return trim((string) preg_replace('/[^a-zA-Z0-9#\-\s.,()%\/\'"]/', '', $val));
    }
}