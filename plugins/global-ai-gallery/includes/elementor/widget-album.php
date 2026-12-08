<?php
namespace GrowthAIWPGallery\Elementor;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use GrowthAIWPGallery\Frontend\Renderer_Album;
use GrowthAIWPGallery\CPT\Album;
use GrowthAIWPGallery\Extensions;

defined('ABSPATH') || exit;

class Widget_Album extends Widget_Base {

    public function get_name() { return 'global-ai-album'; }
    public function get_title() { return __('Global AI Album', 'global-ai-gallery'); }
    public function get_icon() { return 'eicon-image-rollover'; }
    public function get_categories() { return ['global-ai']; }
    public function get_keywords() { return ['album', 'galeria', 'gallery', 'photoswipe']; }

    protected function register_controls(): void {
        $this->start_controls_section('section_album', [
            'label' => __('Álbum', 'global-ai-gallery'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('album_id', [
            'label'       => __('Álbum', 'global-ai-gallery'),
            'type'        => Controls_Manager::SELECT,
            'options'     => $this->album_options(),
            'default'     => '',
            'description' => __('Cria álbuns em Global AI Gallery > Álbuns.', 'global-ai-gallery'),
        ]);

        $this->add_responsive_control('columns', [
            'label'          => __('Colunas', 'global-ai-gallery'),
            'type'           => Controls_Manager::NUMBER,
            'min'            => 1,
            'max'            => 6,
            'default'        => 2,
            'tablet_default' => 2,
            'mobile_default' => 1,
        ]);

        $this->add_control('gap', [
            'label'   => __('Espaçamento (px)', 'global-ai-gallery'),
            'type'    => Controls_Manager::NUMBER,
            'min'     => 0,
            'max'     => 40,
            'default' => 16,
        ]);

        $this->add_control('aspect', [
            'label'   => __('Formato do card', 'global-ai-gallery'),
            'type'    => Controls_Manager::SELECT,
            'options' => [
                '4:3'      => __('Clássico (4:3)', 'global-ai-gallery'),
                '16:9'     => __('Ecrã largo (16:9)', 'global-ai-gallery'),
                '1:1'      => __('Quadrado (1:1)', 'global-ai-gallery'),
                '3:2'      => __('Fotografia (3:2)', 'global-ai-gallery'),
                'original' => __('Tamanho original', 'global-ai-gallery'),
            ],
            'default' => '4:3',
            'description' => __('Define a proporção dos cards de galerias do álbum.', 'global-ai-gallery'),
        ]);

        $this->add_control('cover_size', [
            'label'      => __('Tamanho da imagem de capa', 'global-ai-gallery'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['%'],
            'range'      => [
                '%' => ['min' => 50, 'max' => 200, 'step' => 5],
            ],
            'default'    => ['size' => 100, 'unit' => '%'],
            'description'=> __('Ajusta a área visível da imagem original. 100% mostra a imagem com a largura do card (com bandas top/bottom se o aspect ratio for diferente); acima de 100% dá zoom in cortando as bordas; abaixo encolhe a imagem mostrando o fundo do card.', 'global-ai-gallery'),
            'selectors'  => [
                '{{WRAPPER}} .gawpg-album-card'        => '--gawpg-cover-size: {{SIZE}}%;',
                '{{WRAPPER}} .gawpg-album-card__cover' => 'background-size: {{SIZE}}%;',
            ],
        ]);

        $this->add_control('show_title', [
            'label'        => __('Mostrar título', 'global-ai-gallery'),
            'type'         => Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ]);

        $this->add_control('show_count', [
            'label'        => __('Mostrar contagem', 'global-ai-gallery'),
            'type'         => Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ]);

        $this->add_control('show_description', [
            'label'        => __('Mostrar descrição', 'global-ai-gallery'),
            'type'         => Controls_Manager::SWITCHER,
            'default'      => '',
            'return_value' => 'yes',
        ]);

        if (!Extensions::pro_is_loaded()) {
            $this->add_control('pro_upsell_album', [
                'type' => Controls_Manager::RAW_HTML,
                'raw'  => '<div style="background:linear-gradient(135deg,rgba(75,16,204,.08),rgba(0,196,240,.08));border:1px dashed #4B10CC;border-radius:6px;padding:10px;font-size:12px;line-height:1.5;">'
                        . '<strong style="color:#4B10CC;">' . esc_html__('Global AI Gallery Pro', 'global-ai-gallery') . '</strong><br>'
                        . esc_html__('Adiciona 4 estilos de card, 4 modos de abertura (lightbox, inline, modal, página própria), capa manual por galeria, animações de entrada e crop em qualquer aspect ratio.', 'global-ai-gallery')
                        . ' <a href="https://globalai.software/plugin-global-ai-gallery" target="_blank" rel="noopener noreferrer" style="color:#4B10CC;font-weight:600;">'
                        . esc_html__('Learn more', 'global-ai-gallery') . ' &rarr;</a></div>',
            ]);
        }

        $this->end_controls_section();

        // ── Style tab: cards ──
        $this->start_controls_section('section_style_album_cards', [
            'label' => __('Estilo dos cards', 'global-ai-gallery'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_responsive_control('card_border_radius', [
            'label'      => __('Border radius (cantos)', 'global-ai-gallery'),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em'],
            'default'    => [
                'top' => 12, 'right' => 12, 'bottom' => 12, 'left' => 12,
                'unit' => 'px', 'isLinked' => true,
            ],
            'selectors'  => [
                '{{WRAPPER}} .gawpg-album-card' =>
                    'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();
    }

    private function album_options(): array {
        $posts = get_posts([
            'post_type'      => Album::POST_TYPE,
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'post_status'    => 'publish',
        ]);
        $opts = ['' => '— ' . __('Selecionar álbum', 'global-ai-gallery') . ' —'];
        foreach ($posts as $p) {
            $opts[$p->ID] = $p->post_title;
        }
        return $opts;
    }

    /**
     * Whitelist sanitize for aspect ratio tokens. sanitize_key() strips
     * the colon character, which would break every ratio except 'original'.
     */
    private function sanitize_aspect(string $value, string $default = '4:3'): string {
        // Pro extends the whitelist (21:9 / 9:16 / golden / 2:1 etc) — Free
        // keeps the conservative 5-value list to stay deterministic when Pro
        // is not installed.
        $allowed = apply_filters('gawpg_allowed_aspect_ratios', ['1:1', '4:3', '16:9', '3:2', 'original']);
        return in_array($value, (array) $allowed, true) ? $value : $default;
    }

    protected function render(): void {
        $settings = $this->get_settings_for_display();
        $album_id = absint($settings['album_id'] ?? 0);

        if (!$album_id) {
            if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
                echo '<div style="padding:32px;border:2px dashed #ccc;text-align:center;color:#666;border-radius:8px;">'
                   . esc_html__('Seleciona um álbum no painel de controlos.', 'global-ai-gallery')
                   . '</div>';
            }
            return;
        }

        $click_mode = isset($settings['click_mode']) ? sanitize_key((string) $settings['click_mode']) : 'lightbox';
        if (!in_array($click_mode, ['lightbox', 'inline', 'page', 'modal'], true)) {
            $click_mode = 'lightbox';
        }

        // Card style is whitelisted via the gawpg_album_card_styles filter.
        // Free only allows 'minimal'; Pro extends the list and renders the rest.
        $allowed_styles = (array) apply_filters('gawpg_album_card_styles', ['minimal']);
        $card_style = isset($settings['card_style']) ? sanitize_key((string) $settings['card_style']) : 'minimal';
        if (!in_array($card_style, $allowed_styles, true)) {
            $card_style = 'minimal';
        }

        $html = Renderer_Album::render($album_id, [
            'columns'          => absint($settings['columns'] ?? 2) ?: 2,
            // Responsive control values (tablet/mobile). Elementor stores
            // them as columns_tablet / columns_mobile; empty means the
            // stylesheet keeps its default breakpoint behavior.
            'columns_tablet'   => absint($settings['columns_tablet'] ?? 0),
            'columns_mobile'   => absint($settings['columns_mobile'] ?? 0),
            'gap'              => absint($settings['gap'] ?? 16),
            'aspect'           => $this->sanitize_aspect($settings['aspect'] ?? '4:3'),
            'show_title'       => ($settings['show_title'] ?? 'yes') === 'yes',
            'show_count'       => ($settings['show_count'] ?? 'yes') === 'yes',
            'show_description' => ($settings['show_description'] ?? '') === 'yes',
            'click_mode'       => $click_mode,
            'card_style'       => $card_style,
        ]);

        // Renderer_Album::render() returns pre-escaped HTML; pass it
        // through wp_kses() with the gallery allowlist so the static
        // analyser sees a recognised escape boundary.
        echo wp_kses($html, \GrowthAIWPGallery\Utils\kses_gallery_allowed_html());
    }
}
