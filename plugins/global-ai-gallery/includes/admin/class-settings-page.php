<?php
namespace GrowthAIWPGallery\Admin;

use GrowthAIWPGallery\CPT\Gallery;

defined('ABSPATH') || exit;

final class Settings_Page {

    public const OPTION = 'gawpg_settings';

    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
    }

    public function add_menu(): void {
        add_submenu_page(
            'edit.php?post_type=' . Gallery::POST_TYPE,
            __('Configurações', 'global-ai-gallery'),
            __('Configurações', 'global-ai-gallery'),
            'manage_options',
            'gawpg-settings',
            [$this, 'render']
        );
    }

    public function register_settings(): void {
        register_setting('gawpg_settings_group', self::OPTION, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
            'default'           => [],
        ]);
    }

    public function sanitize($input): array {
        $clean = [];
        $clean['lightbox_enabled']   = !empty($input['lightbox_enabled']);
        $clean['cookieless_video']   = !empty($input['cookieless_video']);
        $clean['schema_org_enabled'] = !empty($input['schema_org_enabled']);
        return $clean;
    }

    public function render(): void {
        if (!current_user_can('manage_options')) return;
        $opts = (array) get_option(self::OPTION, []);
        ?>
        <div class="wrap gawpg-settings">
            <form method="post" action="options.php">
                <?php settings_fields('gawpg_settings_group'); ?>

                <div class="gawpg-card">
                    <div class="gawpg-card__head">
                        <div class="gawpg-card__icon">&#9638;</div>
                        <div>
                            <h2 class="gawpg-card__title"><?php esc_html_e('Lightbox', 'global-ai-gallery'); ?></h2>
                            <p class="gawpg-card__subtitle">
                                <?php esc_html_e('Controla a galeria modal premium que abre ao clicar nas imagens.', 'global-ai-gallery'); ?>
                            </p>
                        </div>
                    </div>
                    <div class="gawpg-field">
                        <label class="gawpg-field__label" for="gawpg_lightbox_enabled">
                            <strong><?php esc_html_e('Ativar lightbox global', 'global-ai-gallery'); ?></strong>
                            <span><?php esc_html_e('Sem isto, as imagens abrem em página separada.', 'global-ai-gallery'); ?></span>
                        </label>
                        <label class="gawpg-switch">
                            <input type="checkbox" id="gawpg_lightbox_enabled" name="gawpg_settings[lightbox_enabled]" value="1"
                                   <?php checked(!empty($opts['lightbox_enabled'])); ?>>
                            <span class="gawpg-switch__slider"></span>
                        </label>
                    </div>
                </div>

                <div class="gawpg-card">
                    <div class="gawpg-card__head">
                        <div class="gawpg-card__icon">&#128737;</div>
                        <div>
                            <h2 class="gawpg-card__title"><?php esc_html_e('Privacidade &amp; GDPR', 'global-ai-gallery'); ?></h2>
                            <p class="gawpg-card__subtitle">
                                <?php esc_html_e('Modo cookieless para vídeos YouTube — evita cookies de tracking até o utilizador interagir.', 'global-ai-gallery'); ?>
                            </p>
                        </div>
                    </div>
                    <div class="gawpg-field">
                        <label class="gawpg-field__label" for="gawpg_cookieless_video">
                            <strong><?php esc_html_e('Usar youtube-nocookie.com', 'global-ai-gallery'); ?></strong>
                            <span><?php esc_html_e('Recomendado para sites com público europeu.', 'global-ai-gallery'); ?></span>
                        </label>
                        <label class="gawpg-switch">
                            <input type="checkbox" id="gawpg_cookieless_video" name="gawpg_settings[cookieless_video]" value="1"
                                   <?php checked(!empty($opts['cookieless_video'])); ?>>
                            <span class="gawpg-switch__slider"></span>
                        </label>
                    </div>
                </div>

                <div class="gawpg-card">
                    <div class="gawpg-card__head">
                        <div class="gawpg-card__icon">&#9889;</div>
                        <div>
                            <h2 class="gawpg-card__title"><?php esc_html_e('SEO &amp; Performance', 'global-ai-gallery'); ?></h2>
                            <p class="gawpg-card__subtitle">
                                <?php esc_html_e('Markup estruturado Schema.org ImageGallery — ajuda o Google a indexar as galerias.', 'global-ai-gallery'); ?>
                            </p>
                        </div>
                    </div>
                    <div class="gawpg-field">
                        <label class="gawpg-field__label" for="gawpg_schema_org_enabled">
                            <strong><?php esc_html_e('Emitir Schema.org ImageGallery', 'global-ai-gallery'); ?></strong>
                            <span><?php esc_html_e('Microdata invisível para o utilizador, mas indexável pelos motores de busca.', 'global-ai-gallery'); ?></span>
                        </label>
                        <label class="gawpg-switch">
                            <input type="checkbox" id="gawpg_schema_org_enabled" name="gawpg_settings[schema_org_enabled]" value="1"
                                   <?php checked(!empty($opts['schema_org_enabled'])); ?>>
                            <span class="gawpg-switch__slider"></span>
                        </label>
                    </div>
                </div>

                <p style="margin-top: 20px;">
                    <button type="submit" class="gawpg-btn-primary">
                        <?php esc_html_e('Guardar alterações', 'global-ai-gallery'); ?>
                    </button>
                </p>
            </form>
        </div>
        <?php
    }
}
