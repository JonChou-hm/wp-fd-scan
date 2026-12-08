<?php
/**
 * KusuWorks SNS follow buttons for the Social Post Customizer admin pages.
 *
 * @package JetpackSocialPostCustomizer
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

defined('ABSPATH') || exit;

final class SnsFollowBanner
{
    private const OPTION_KEY = 'kwsfsb_settings';
    private const WORDPRESS_REVIEW_URL = 'https://wordpress.org/plugins/social-post-customizer-for-jetpack-social/#reviews';

    /**
     * Social Post Customizer admin page slugs where the banner is shown.
     *
     * @var array<int,string>
     */
    private const PAGE_SLUGS = [
        'social-post-customizer-for-jetpack',
        'jspc-settings',
        'jspc-preview',
        'jspc-logs',
        'jspc-tools',
        'jspc-help',
    ];

    public function __construct()
    {
        add_action('admin_notices', [$this, 'render']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function enqueueAssets(string $hook): void
    {
        unset($hook);

        if (!$this->isTargetPage()) {
            return;
        }

        if (empty($this->getButtons())) {
            return;
        }

        wp_enqueue_style(
            'jspc-sns-follow-banner',
            JSPC_PLUGIN_URL . 'assets/sns-follow-banner.css',
            [],
            JSPC_VERSION
        );
    }

    public function render(): void
    {
        if (!$this->isTargetPage() || !current_user_can('manage_options')) {
            return;
        }

        $buttons = $this->getButtons();
        if (empty($buttons)) {
            return;
        }
        ?>
        <div class="jspc-sns-follow-banner" role="region" aria-label="KUSUWORKS SNS">
            <div class="jspc-sns-follow-banner__label">
                <strong>KUSUWORKS SNS</strong>
                <span><?php echo esc_html($this->label()); ?></span>
            </div>
            <div class="jspc-sns-follow-banner__buttons">
                <?php foreach ($buttons as $button) : ?>
                    <?php
                    $name   = $button['name'];
                    $url    = $button['url'];
                    $icon   = $button['icon'];
                    $color  = $button['color'];
                    $target = $button['target'];
                    $rel    = '_blank' === $target ? 'noopener noreferrer' : '';
                    ?>
                    <a
                        class="jspc-sns-follow-button jspc-sns-follow-button--<?php echo esc_attr($icon); ?>"
                        href="<?php echo esc_url($url); ?>"
                        target="<?php echo esc_attr($target); ?>"
                        <?php if ($rel) : ?>rel="<?php echo esc_attr($rel); ?>"<?php endif; ?>
                        aria-label="<?php echo esc_attr($name); ?>"
                        title="<?php echo esc_attr($name); ?>"
                        style="--jspc-sns-color:<?php echo esc_attr($color); ?>;"
                    >
                        <?php echo $this->icon($icon); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span><?php echo esc_html($name); ?></span>
                    </a>
                <?php endforeach; ?>
                <a
                    class="jspc-sns-follow-button jspc-sns-follow-button--wordpress"
                    href="<?php echo esc_url(self::WORDPRESS_REVIEW_URL); ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    aria-label="<?php echo esc_attr($this->reviewLabel()); ?>"
                    title="<?php echo esc_attr($this->reviewLabel()); ?>"
                >
                    <?php echo $this->icon('wordpress'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span><?php echo esc_html($this->reviewLabel()); ?></span>
                </a>
            </div>
        </div>
        <?php
    }

    private function isTargetPage(): bool
    {
        if (!is_admin()) {
            return false;
        }

        $page = filter_input(INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        return in_array(sanitize_key((string) $page), self::PAGE_SLUGS, true);
    }

    /**
     * Read the existing KusuWorks Fixed Social Buttons configuration.
     * This keeps the admin banner synchronized with the SNS buttons already
     * configured for the KusuWorks site without introducing a second settings UI.
     *
     * @return array<int,array<string,string>>
     */
    private function getButtons(): array
    {
        $settings = get_option(self::OPTION_KEY, []);
        if (!is_array($settings) || empty($settings['buttons']) || !is_array($settings['buttons'])) {
            return [];
        }

        $buttons = [];
        foreach ($settings['buttons'] as $button) {
            if (!is_array($button) || empty($button['enabled']) || empty($button['url'])) {
                continue;
            }

            $name = isset($button['name']) ? sanitize_text_field((string) $button['name']) : 'SNS';
            $url = esc_url_raw((string) $button['url']);
            $icon = isset($button['icon']) ? sanitize_key((string) $button['icon']) : 'generic';
            $color = isset($button['color']) ? sanitize_hex_color((string) $button['color']) : '#333333';
            $target = isset($button['target']) && '_self' === $button['target'] ? '_self' : '_blank';

            if ('' === $url) {
                continue;
            }

            $buttons[] = [
                'name' => '' !== $name ? $name : 'SNS',
                'url' => $url,
                'icon' => $icon,
                'color' => $color ?: '#333333',
                'target' => $target,
            ];
        }

        return $buttons;
    }

    private function currentLocale(): string
    {
        $locale = function_exists('get_user_locale') ? get_user_locale() : determine_locale();

        return $locale;
    }

    private function label(): string
    {
        $locale = $this->currentLocale();
        $labels = [
            'ja' => 'KusuWorksをフォロー',
            'ko' => 'KusuWorks 팔로우',
            'zh_CN' => '关注 KusuWorks',
            'zh_TW' => '關注 KusuWorks',
            'de' => 'KusuWorks folgen',
            'fr' => 'Suivre KusuWorks',
            'es' => 'Seguir KusuWorks',
        ];

        foreach ($labels as $prefix => $value) {
            if (str_starts_with($locale, $prefix)) {
                return $value;
            }
        }

        return 'Follow KusuWorks';
    }

    private function reviewLabel(): string
    {
        $locale = $this->currentLocale();
        $labels = [
            'ja' => 'WordPress.org 評価 ↗',
            'ko' => 'WordPress.org 평가 ↗',
            'zh_CN' => 'WordPress.org 评价 ↗',
            'zh_TW' => 'WordPress.org 評價 ↗',
            'de' => 'WordPress.org Bewertung ↗',
            'fr' => 'Évaluation WordPress.org ↗',
            'es' => 'Valoración en WordPress.org ↗',
        ];

        foreach ($labels as $prefix => $value) {
            if (str_starts_with($locale, $prefix)) {
                return $value;
            }
        }

        return 'WordPress.org Review ↗';
    }

    private function icon(string $icon): string
    {
        $svg = [
            'facebook' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M14 8h3V4h-3c-3.31 0-5 1.69-5 5v3H6v4h3v4h4v-4h3.2l.8-4H13V9c0-.66.34-1 1-1Z"/></svg>',
            'x' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M5.2 4h4.25l3.15 4.5L16.35 4H19l-5.15 6.05L19.5 20h-4.25l-3.75-5.37L6.75 20H4l5.25-6.15L5.2 4Zm2.05 1.7 8.9 12.6h1.4L8.65 5.7h-1.4Z"/></svg>',
            'linkedin' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M6.5 8.5H3V21h3.5V8.5ZM4.75 3A2.1 2.1 0 1 0 4.75 7.2 2.1 2.1 0 0 0 4.75 3ZM21 13.85c0-3.77-2.01-5.52-4.7-5.52-2.16 0-3.13 1.19-3.67 2.02V8.5H9.13V21h3.5v-6.2c0-1.64.31-3.23 2.34-3.23 2 0 2.02 1.87 2.02 3.34V21H21v-7.15Z"/></svg>',
            'instagram' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M7.2 2h9.6A5.2 5.2 0 0 1 22 7.2v9.6a5.2 5.2 0 0 1-5.2 5.2H7.2A5.2 5.2 0 0 1 2 16.8V7.2A5.2 5.2 0 0 1 7.2 2Zm-.1 2A3.1 3.1 0 0 0 4 7.1v9.8A3.1 3.1 0 0 0 7.1 20h9.8a3.1 3.1 0 0 0 3.1-3.1V7.1A3.1 3.1 0 0 0 16.9 4H7.1Zm9.95 1.5a1.15 1.15 0 1 1 0 2.3 1.15 1.15 0 0 1 0-2.3ZM12 7a5 5 0 1 1 0 10 5 5 0 0 1 0-10Zm0 2a3 3 0 1 0 0 6 3 3 0 0 0-6 0Z"/></svg>',
            'threads' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12.04 2.1c5.65 0 9.7 3.86 9.7 9.94 0 5.96-3.57 9.86-9.14 9.86-5.28 0-8.42-2.87-8.42-7.05 0-3.55 2.58-5.93 6.47-5.93 2.32 0 4.31.74 5.54 2.13-.23-2.31-1.53-3.63-3.88-3.63-1.69 0-3.04.63-4.18 1.75L6.2 6.92c1.43-1.42 3.36-2.2 5.91-2.2 3.76 0 6.1 2.25 6.1 6.3v.37c1.03 1.02 1.6 2.4 1.6 4.02 0 2.42-1.67 4.1-4.17 4.1-2.01 0-3.31-1.08-3.31-2.74 0-1.62 1.2-2.65 3.02-2.65.47 0 .94.05 1.4.16-.28-1.33-1.43-2.18-3.33-2.18-2.57 0-4.37 1.34-4.37 3.31 0 2.62 2.1 4.31 5.33 4.31 4.16 0 6.98-3.08 6.98-7.45 0-5.72-3.2-9.1-8.32-9.1-5.01 0-8.15 3.08-8.15 7.92 0 5.04 3.16 7.85 8.55 7.85 2.28 0 4.12-.42 5.54-1.2l.57 1.34c-1.61.91-3.68 1.39-6.16 1.39-5.97 0-9.93-3.42-9.93-9.38 0-5.84 4.03-9.7 10.04-9.7Zm3.31 12.87c-1.02-.27-2.03-.27-2.03.65 0 .75.61 1.24 1.55 1.24.94 0 1.53-.59 1.53-1.48 0-.14-.01-.28-.04-.41l-1.01-.2Z"/></svg>',
            'tumblr' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M14.6 21.2c-4.14 0-6.2-2.12-6.2-6.3V9.2H6V6.1c3.1-.83 4.16-3.05 4.5-5.3h3.3v4.5h4.1v3.9h-4.1v5.05c0 1.52.38 2.44 1.9 2.44.55 0 1.32-.18 1.8-.43l.54 3.67c-.83.39-2.14 1.27-3.44 1.27Z"/></svg>',
            'mastodon' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20.8 7.1c0-3.85-2.52-4.98-2.52-4.98C16.99 1.6 14.37 1.3 12.03 1.28h-.06c-2.34.02-4.96.32-6.25.84 0 0-2.52 1.13-2.52 4.98 0 .88-.02 1.94.01 3.02.1 3.77.78 7.48 4.7 8.4 1.8.43 3.35.52 4.59.46l.11-.01c.76-.04 1.2-.24 1.2-.24l-.03-.72s-.55.17-1.18.21c-.62.03-1.28-.06-1.38-.08-2.92-.4-3.4-2.38-3.47-4.34l-.01-.04h.01c.64.16 1.42.2 2.13.2 3.45 0 4.2-2.12 4.2-2.12v-1.42c0-1.42-.38-2.47-1.13-3.15-.84-.76-2.15-1.15-3.84-1.15-1.69 0-3 .39-3.84 1.15-.75.68-1.13 1.73-1.13 3.15v1.42c0 1.42.37 2.47 1.12 3.15.84.76 2.16 1.15 3.85 1.15 1.69 0 3-.39 3.84-1.15.14-.13.27-.27.38-.42v1.11c0 2.16-1.17 2.58-2.78 2.8-.77.1-1.53.11-2.29.04-.07 0-.13-.01-.2-.02l-.09-.01v1.48c.03.01.07.01.1.02.75.1 1.47.14 2.2.12 1.2-.03 2.33-.17 3.22-.49 1.72-.61 2.55-1.89 2.55-4.42V7.1ZM10.2 9.62c0-.7.42-1.05 1.07-1.05.65 0 1.02.35 1.02 1.05v3.02h-1.4V9.62h-.69Zm4.61 0c0-.7.37-1.05 1.02-1.05 0.65 0 1.07.35 1.07 1.05v3.02h-1.4V9.62h-.69Z"/></svg>',
            'bluesky' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 10.8C10.9 8.6 7.9 5.1 5.1 3.2 2.4 1.4 1.4 1.7 1.4 3.2c0 .3.2 2.6.3 3.2.3 2.2 1.3 3.7 3.1 4.5-1.6-.2-3.5-.1-3.8 1.5-.4 1.8 2 2.8 4 3.4-1.8.1-3.7.5-3.3 2.1.4 1.6 3.2 2.3 5.6 1.5 1.5-.5 2.9-1.4 4.7-3.3 1.8 1.9 3.2 2.8 4.7 3.3 2.4.8 5.2.1 5.6-1.5.4-1.6-1.5-2-3.3-2.1 2-.6 4.4-1.6 4-3.4-.3-1.6-2.2-1.7-3.8-1.5 1.8-.8 2.8-2.3 3.1-4.5.1-.6.3-2.9.3-3.2 0-1.5-1-1.8-3.7 0-2.8 1.9-5.8 5.4-6.9 7.6Z"/></svg>',
            'wordpress' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2.5a9.5 9.5 0 1 0 0 19 9.5 9.5 0 0 0 0-19Zm0 1.7a7.8 7.8 0 0 1 6.55 3.57h-2.2c-.48 0-.83.17-1.05.51l-1.35 2.08-1.42-3.4c-.14-.34-.39-.51-.74-.51H9.62l2.28 5.55-1.5 3.57L7.1 7.77H5.83A7.8 7.8 0 0 1 12 4.2ZM4.2 12c0-1.1.23-2.15.64-3.1l4.05 9.9A7.82 7.82 0 0 1 4.2 12Zm5.97 7.1 2.13-5.06 2.2 5.38a7.82 7.82 0 0 1-4.33-.32Zm5.72-.87-2.37-5.8 1.38-2.08c.24-.36.58-.54 1.03-.54h1.25l-2.04 4.55 2.05 5.01c-.4-.33-.83-.71-1.3-1.14Z"/></svg>',
            'generic' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 4h16v16H4V4Zm3 3v10h10V7H7Zm2 2h6v2H9V9Zm0 4h6v2H9v-2Z"/></svg>',
        ];

        return $svg[$icon] ?? $svg['generic'];
    }
}
