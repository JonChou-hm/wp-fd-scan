<?php
declare(strict_types=1);

namespace CheemaForge\Theme;

final class CanvasTemplate {
    public const SLUG            = 'cheemaforge-canvas';
    public const FULL_WIDTH_SLUG = 'cheemaforge-full-width';

    public function register(): void {
        add_filter('theme_page_templates', [$this, 'add_template']);
        add_filter('template_include', [$this, 'load_template'], 99);
    }

    public function add_template(array $templates): array {
        $templates[self::FULL_WIDTH_SLUG] = __('CheemaForge Full Width', 'cheemaforge');
        $templates[self::SLUG]            = __('CheemaForge Canvas', 'cheemaforge');
        return $templates;
    }

    public function load_template(string $template): string {
        if (!is_singular()) {
            return $template;
        }
        $slug = get_page_template_slug(get_queried_object_id());
        if ($slug === self::SLUG && is_readable(CHEEMAFORGE_DIR . 'templates/canvas.php')) {
            return CHEEMAFORGE_DIR . 'templates/canvas.php';
        }
        if ($slug === self::FULL_WIDTH_SLUG && is_readable(CHEEMAFORGE_DIR . 'templates/full-width.php')) {
            return CHEEMAFORGE_DIR . 'templates/full-width.php';
        }
        return $template;
    }
}