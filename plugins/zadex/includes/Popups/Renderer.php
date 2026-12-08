<?php
namespace Zadex\Popups;

defined('ABSPATH') || exit;

use Zadex\Documents\Document;
use Zadex\Theme\TemplateRenderer;

/**
 * Popup markup (T130). The template document is rendered by the theme builder's TemplateRenderer (its CSS once,
 * dynamic tags against the given post) inside the dialog shell read by src/frontend/popup/runtime.ts:
 *
 *   <div class="zx-popup" id="zx-popup-12" data-zx-popup="12" data-settings='{…}' [data-zx-popup-auto="0"] hidden>
 *     <div class="zx-popup__overlay" data-zx-popup-overlay></div>
 *     <div class="zx-popup__box" role="dialog" aria-modal="true" aria-label="Title" tabindex="-1">
 *       <button type="button" class="zx-popup__close" data-zx-popup-close aria-label="Close">…</button>
 *       <div class="zx-popup__content"><div class="zadex zadex-12 zadex-template zadex-template--popup" …>…</div></div>
 *     </div>
 *   </div>
 *
 * Layout classes and CSS custom properties are applied by the runtime from `data-settings` (PHP prints no CSS).
 */
final class Renderer
{
    public const CLOSE_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>';

    private TemplateRenderer $templates;

    public function __construct(TemplateRenderer $templates)
    {
        $this->templates = $templates;
    }

    /** @return array<string, mixed> the popup settings of a template (from its saved page settings) */
    public static function settings_for(int $id, array $breakpoints = []): array
    {
        return Settings::from_page(Document::get_page_settings($id), $breakpoints);
    }

    /**
     * @param array<string, mixed> $settings Settings::from_page() output
     * @param bool $auto    false: triggers are ignored (the popup is only here because the page links to it)
     * @param bool $preview open at once, triggers and rules ignored (editors viewing the template)
     */
    public function render(int $id, array $settings, ?int $context_post = null, bool $auto = true, bool $preview = false): string
    {
        $inner = $this->templates->render($id, $context_post);
        if ($inner === '') {
            return '';
        }
        $label = function_exists('get_the_title') ? (string) get_the_title($id) : '';
        $json = (string) wp_json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $close = !empty($settings['close']['show'])
            ? '<button type="button" class="zx-popup__close" data-zx-popup-close aria-label="' . esc_attr__('Close', 'zadex') . '">' . self::CLOSE_ICON . '</button>'
            : '';
        return '<div class="zx-popup" id="zx-popup-' . $id . '" data-zx-popup="' . $id . '" data-settings="' . esc_attr($json) . '"'
            . ($auto ? '' : ' data-zx-popup-auto="0"')
            . ($preview ? ' data-zx-popup-preview' : '')
            . ' hidden>'
            . '<div class="zx-popup__overlay" data-zx-popup-overlay></div>'
            . '<div class="zx-popup__box" role="dialog" aria-modal="true"' . ($label !== '' ? ' aria-label="' . esc_attr($label) . '"' : '') . ' tabindex="-1">'
            . $close
            . '<div class="zx-popup__content">' . $inner . '</div>'
            . '</div></div>';
    }

    /**
     * Editor canvas (`?zadex=preview`): a dimmed placeholder page and the popup shell in normal flow around the
     * canvas mount point. src/editor/canvas/PopupStage.vue applies the live settings (and builds the same
     * structure itself when the page has none, e.g. the dev harness).
     */
    public static function editor_stage(int $id, string $mount): string
    {
        return '<div class="zx-popup-page" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span></div>'
            . '<div class="zx-popup zx-popup--editor zx-popup--center" data-zx-popup-stage="' . $id . '">'
            . '<div class="zx-popup__overlay" data-zx-ignore></div>'
            . '<div class="zx-popup__box" role="dialog" aria-label="' . esc_attr__('Popup', 'zadex') . '">'
            . '<button type="button" class="zx-popup__close" data-zx-ignore data-zx-popup-close tabindex="-1" aria-label="' . esc_attr__('Close', 'zadex') . '">' . self::CLOSE_ICON . '</button>'
            . '<div class="zx-popup__content">' . $mount . '</div>'
            . '</div></div>';
    }
}
