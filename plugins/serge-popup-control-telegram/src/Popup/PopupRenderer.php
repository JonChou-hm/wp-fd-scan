<?php

namespace PopupControl\Popup;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renders active popups on the public-facing frontend. Hooked into
 * `wp_footer` (see Plugin::init) so it runs on every regular page load,
 * skipping wp-admin entirely. Popups whose `display_rules.pages` list is
 * non-empty are only shown on matching paths; an empty list means "show
 * on every page".
 */
class PopupRenderer
{
    public function render(): void
    {
        if (is_admin()) {
            return;
        }

        $popups = (new PopupService())->active_for_display();
        $current_path = $this->current_path();

        $matching = array_values(array_filter($popups, function (array $popup) use ($current_path) {
            $pages = $popup['display_rules']['pages'] ?? [];

            return empty($pages) || in_array($current_path, $pages, true);
        }));

        if (empty($matching)) {
            return;
        }

        $this->enqueue_assets($matching);

        foreach ($matching as $popup) {
            $this->render_markup($popup);
        }
    }

    private function current_path(): string
    {
        $request_uri = isset($_SERVER['REQUEST_URI'])
            ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))
            : '';

        $path = $request_uri !== '' ? wp_parse_url($request_uri, PHP_URL_PATH) : '/';

        return $path === null || $path === '' ? '/' : $path;
    }

    private function enqueue_assets(array $popups): void
    {
        wp_enqueue_style(
            'popup-control-public',
            POPUP_CONTROL_URL . 'public/css/popup.css',
            [],
            POPUP_CONTROL_VERSION
        );

        wp_enqueue_script(
            'popup-control-public',
            POPUP_CONTROL_URL . 'public/js/popup.js',
            [],
            POPUP_CONTROL_VERSION,
            true
        );

        $settings = array_map(function (array $popup) {
            return [
                'id' => $popup['id'],
                'delaySeconds' => (int) ($popup['display_rules']['delay_seconds'] ?? 0),
                'exitIntent' => !empty($popup['display_rules']['exit_intent']),
            ];
        }, $popups);

        wp_localize_script('popup-control-public', 'PopupControlPopups', array_values($settings));
    }

    private function render_markup(array $popup): void
    {
        $content = $popup['content'] ?? [];
        $body = is_array($content) ? ($content['body'] ?? '') : '';
        $button_text = is_array($content) ? ($content['button_text'] ?? '') : '';
        $button_url = is_array($content) ? ($content['button_url'] ?? '') : '';
        ?>
        <div class="popup-control-overlay" id="popup-control-popup-<?php echo (int) $popup['id']; ?>" data-popup-id="<?php echo (int) $popup['id']; ?>" hidden>
            <div class="popup-control-modal" role="dialog" aria-modal="true">
                <button type="button" class="popup-control-close" aria-label="<?php esc_attr_e('Close', 'serge-popup-control-telegram'); ?>">&times;</button>
                <h2 class="popup-control-title"><?php echo esc_html($popup['title']); ?></h2>
                <hr class="popup-control-divider">
                <?php if ($body !== '') : ?>
                    <div class="popup-control-body"><?php echo wp_kses_post($body); ?></div>
                <?php endif; ?>
                <?php if ($button_text !== '' && $button_url !== '') : ?>
                    <a class="popup-control-button" href="<?php echo esc_url($button_url); ?>"><?php echo esc_html($button_text); ?></a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}

