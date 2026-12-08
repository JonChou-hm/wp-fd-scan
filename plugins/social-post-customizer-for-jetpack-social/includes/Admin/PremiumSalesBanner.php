<?php
/**
 * Premium sales banner for Free admin pages.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.1
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

defined('ABSPATH') || exit;

final class PremiumSalesBanner
{
    private const CAPABILITY = 'manage_options';
    private const PREMIUM_PLUGIN_FILE = 'social-post-customizer-for-jetpack-premium/social-post-customizer-for-jetpack-premium.php';
    private const PREMIUM_URL = 'https://kusuworks.com/product/social-post-customizer-for-jetpack-premium/';

    /**
     * Plugin admin page slugs where the sales banner should appear.
     *
     * @var string[]
     */
    private const PAGE_SLUGS = [
        Menu::MENU_SLUG,
        'jspc-settings',
        'jspc-preview',
        'jspc-logs',
        'jspc-tools',
        'jspc-help',
        'jspc-language-builder',
        'jspc-tools-language-builder',
    ];

    public function __construct()
    {
        add_action('admin_head', [$this, 'renderStyles']);
        add_action('admin_notices', [$this, 'render'], 1);
    }

    public function render(): void
    {
        if (!$this->shouldDisplay()) {
            return;
        }
        ?>
        <div class="notice jspc-premium-sales-banner">
            <div class="jspc-premium-sales-banner__content">
                <div>
                    <strong><?php echo esc_html($this->text('Upgrade to Premium', 'Premium版へアップグレード')); ?></strong>
                    <span><?php echo esc_html($this->text('Unlock AI optimization, Smart Rules, templates, and SNS analytics.', 'AI最適化・Smart Rules・テンプレート・SNS分析など、より高度な機能を利用できます。')); ?></span>
                </div>
                <div class="jspc-premium-sales-banner__actions">
                    <a class="button button-primary jspc-premium-sales-banner__button" href="<?php echo esc_url(self::PREMIUM_URL); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html($this->text('Premium details & purchase ↗', 'Premiumの詳細・購入 ↗')); ?>
                    </a>
                    <a class="button jspc-premium-sales-banner__review" href="<?php echo esc_url('https://wordpress.org/plugins/social-post-customizer-for-jetpack-social/#reviews'); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html($this->text('Rate this plugin on WordPress.org ↗', 'WordPress.orgで評価する ↗')); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }

    public function renderStyles(): void
    {
        if (!$this->shouldDisplay()) {
            return;
        }
        ?>
        <style id="jspc-premium-sales-banner-styles">
            .jspc-premium-sales-banner {
                background: #fffaf0;
                border: 1px solid #dba617;
                border-left: 4px solid #dba617;
                border-radius: 6px;
                padding: 12px 16px;
            }
            .jspc-premium-sales-banner__content {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 18px;
            }
            .jspc-premium-sales-banner__content > div {
                display: flex;
                align-items: baseline;
                flex-wrap: wrap;
                gap: 8px 14px;
            }
            .jspc-premium-sales-banner__content strong {
                font-size: 14px;
            }
            .jspc-premium-sales-banner__content span {
                color: #50575e;
            }
            .jspc-premium-sales-banner__actions {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 8px;
                flex: 0 0 auto;
            }
            .jspc-premium-sales-banner__button,
            .jspc-premium-sales-banner__review {
                white-space: nowrap;
            }
            .jspc-premium-sales-banner__review {
                border-color: #2271b1;
                color: #135e96;
            }
            @media screen and (max-width: 782px) {
                .jspc-premium-sales-banner__content {
                    display: block;
                }
                .jspc-premium-sales-banner__actions {
                    margin-top: 10px;
                }
                .jspc-premium-sales-banner__content > div {
                    display: block;
                    margin-bottom: 10px;
                }
                .jspc-premium-sales-banner__content strong,
                .jspc-premium-sales-banner__content span {
                    display: block;
                }
                .jspc-premium-sales-banner__content span {
                    margin-top: 5px;
                }
            }
        </style>
        <?php
    }

    private function shouldDisplay(): bool
    {
        if (!is_admin() || !current_user_can(self::CAPABILITY) || $this->isPremiumActive()) {
            return false;
        }

        $page = filter_input(INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        return in_array(sanitize_key((string) $page), self::PAGE_SLUGS, true);
    }

    private function isPremiumActive(): bool
    {
        if (defined('JSPC_PREMIUM_VERSION')) {
            return true;
        }

        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active(self::PREMIUM_PLUGIN_FILE);
    }

    private function text(string $english, string $japanese): string
    {
        // Follow the plugin's Language Builder selection, not the WordPress
        // site locale or the current user's general WordPress language.
        $locale = \JetpackSocialPostCustomizer\Core\Plugin::selectedLocale();

        $translations = [
            'ja_JP' => [
                'Upgrade to Premium' => 'Premium版へアップグレード',
                'Unlock AI optimization, Smart Rules, templates, and SNS analytics.' => 'AI最適化・Smart Rules・テンプレート・SNS分析など、より高度な機能を利用できます。',
                'Premium details & purchase ↗' => 'Premiumの詳細・購入 ↗',
                'Rate this plugin on WordPress.org ↗' => 'WordPress.orgで評価する ↗',
            ],
            'zh_CN' => [
                'Upgrade to Premium' => '升级到 Premium',
                'Unlock AI optimization, Smart Rules, templates, and SNS analytics.' => '解锁 AI 优化、Smart Rules、模板和社交媒体分析等高级功能。',
                'Premium details & purchase ↗' => 'Premium 详情与购买 ↗',
                'Rate this plugin on WordPress.org ↗' => '在 WordPress.org 上评价此插件 ↗',
            ],
            'ko_KR' => [
                'Upgrade to Premium' => 'Premium으로 업그레이드',
                'Unlock AI optimization, Smart Rules, templates, and SNS analytics.' => 'AI 최적화, Smart Rules, 템플릿 및 SNS 분석 등 고급 기능을 이용하세요.',
                'Premium details & purchase ↗' => 'Premium 자세히 보기 및 구매 ↗',
                'Rate this plugin on WordPress.org ↗' => 'WordPress.org에서 이 플러그인 평가하기 ↗',
            ],
            'es_ES' => [
                'Upgrade to Premium' => 'Actualizar a Premium',
                'Unlock AI optimization, Smart Rules, templates, and SNS analytics.' => 'Desbloquea optimización con IA, Smart Rules, plantillas y análisis de redes sociales.',
                'Premium details & purchase ↗' => 'Detalles y compra de Premium ↗',
                'Rate this plugin on WordPress.org ↗' => 'Valorar este plugin en WordPress.org ↗',
            ],
            'de_DE' => [
                'Upgrade to Premium' => 'Auf Premium upgraden',
                'Unlock AI optimization, Smart Rules, templates, and SNS analytics.' => 'Nutzen Sie KI-Optimierung, Smart Rules, Vorlagen und Social-Media-Analysen.',
                'Premium details & purchase ↗' => 'Premium-Details und Kauf ↗',
                'Rate this plugin on WordPress.org ↗' => 'Dieses Plugin auf WordPress.org bewerten ↗',
            ],
            'fr_FR' => [
                'Upgrade to Premium' => 'Passer à Premium',
                'Unlock AI optimization, Smart Rules, templates, and SNS analytics.' => 'Débloquez l’optimisation IA, Smart Rules, les modèles et les statistiques des réseaux sociaux.',
                'Premium details & purchase ↗' => 'Détails et achat de Premium ↗',
                'Rate this plugin on WordPress.org ↗' => 'Évaluer cette extension sur WordPress.org ↗',
            ],
        ];

        if (isset($translations[$locale][$english])) {
            return $translations[$locale][$english];
        }

        return $english;
    }
}
