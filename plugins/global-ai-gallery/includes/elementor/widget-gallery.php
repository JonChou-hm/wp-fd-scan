<?php
namespace GrowthAIWPGallery\Elementor;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use GrowthAIWPGallery\Frontend\Renderer_Gallery;
use GrowthAIWPGallery\CPT\Gallery;
use GrowthAIWPGallery\Extensions;

defined('ABSPATH') || exit;

class Widget_Gallery extends Widget_Base {

    public function get_name() { return 'global-ai-gallery'; }
    public function get_title() { return __('Global AI Gallery', 'global-ai-gallery'); }
    public function get_icon() { return 'eicon-gallery-grid'; }
    public function get_categories() { return ['global-ai']; }
    public function get_keywords() { return ['gallery', 'galeria', 'images', 'video', 'youtube', 'photoswipe']; }

    protected function register_controls(): void {
        // ── Content tab: Source ──
        $this->start_controls_section('section_source', [
            'label' => __('Conteúdo', 'global-ai-gallery'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('gallery_id', [
            'label'   => __('Galeria', 'global-ai-gallery'),
            'type'    => Controls_Manager::SELECT,
            'options' => $this->gallery_options(),
            'default' => '',
            'description' => __('Cria galerias no menu Galerias do WordPress.', 'global-ai-gallery'),
        ]);

        $this->add_control('layout', [
            'label'   => __('Layout', 'global-ai-gallery'),
            'type'    => Controls_Manager::SELECT,
            'options' => $this->layout_options(),
            'default' => 'grid',
        ]);

        $this->add_responsive_control('columns', [
            'label'           => __('Colunas', 'global-ai-gallery'),
            'type'            => Controls_Manager::NUMBER,
            'min'             => 1,
            'max'             => 6,
            'default'         => 4,
            'tablet_default'  => 2,
            'mobile_default'  => 1,
        ]);

        $this->add_control('gap', [
            'label'   => __('Espaçamento (px)', 'global-ai-gallery'),
            'type'    => Controls_Manager::NUMBER,
            'min'     => 0,
            'max'     => 40,
            'default' => 12,
        ]);

        $this->add_control('aspect', [
            'label'   => __('Formato das imagens', 'global-ai-gallery'),
            'type'    => Controls_Manager::SELECT,
            'options' => [
                '1:1'      => __('Quadrado (1:1)', 'global-ai-gallery'),
                '4:3'      => __('Clássico (4:3)', 'global-ai-gallery'),
                '16:9'     => __('Ecrã largo (16:9)', 'global-ai-gallery'),
                '3:2'      => __('Fotografia (3:2)', 'global-ai-gallery'),
                'original' => __('Tamanho original', 'global-ai-gallery'),
            ],
            'default' => '1:1',
            'description' => __('Define a proporção uniforme para todas as imagens da galeria.', 'global-ai-gallery'),
        ]);

        $this->end_controls_section();

        // ── Content tab: Hover & Lightbox ──
        $this->start_controls_section('section_behavior', [
            'label' => __('Hover & Lightbox', 'global-ai-gallery'),
            'tab'   => Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('hover', [
            'label'   => __('Efeito hover', 'global-ai-gallery'),
            'type'    => Controls_Manager::SELECT,
            'options' => $this->hover_options(),
            'default' => 'overlay-dark',
        ]);

        $this->add_control('lightbox', [
            'label'        => __('Lightbox', 'global-ai-gallery'),
            'type'         => Controls_Manager::SWITCHER,
            'default'      => 'yes',
            'return_value' => 'yes',
        ]);

        if (!Extensions::pro_is_loaded()) {
            $this->add_control('pro_upsell', [
                'type' => Controls_Manager::RAW_HTML,
                'raw'  => '<div style="background:linear-gradient(135deg,rgba(75,16,204,.08),rgba(0,196,240,.08));border:1px dashed #4B10CC;border-radius:6px;padding:10px;font-size:12px;line-height:1.5;">'
                        . '<strong style="color:#4B10CC;">' . esc_html__('Global AI Gallery Pro', 'global-ai-gallery') . '</strong><br>'
                        . esc_html__('Adiciona layouts Masonry, Justified e Carousel, lightbox com zoom/share/download, vídeos Vimeo e self-hosted, filtros animados, álbuns interativos e templates premium.', 'global-ai-gallery')
                        . ' <a href="https://globalai.software/plugin-global-ai-gallery" target="_blank" rel="noopener noreferrer" style="color:#4B10CC;font-weight:600;">'
                        . esc_html__('Learn more', 'global-ai-gallery') . ' &rarr;</a></div>',
            ]);
        }

        $this->end_controls_section();

        // ── Style tab: items ──
        $this->start_controls_section('section_style_cards', [
            'label' => __('Estilo dos itens', 'global-ai-gallery'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_responsive_control('border_radius', [
            'label'      => __('Border radius (cantos)', 'global-ai-gallery'),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em'],
            'default'    => [
                'top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8,
                'unit' => 'px', 'isLinked' => true,
            ],
            'selectors'  => [
                '{{WRAPPER}} .gawpg-item' =>
                    'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();
    }

    private function gallery_options(): array {
        $posts = get_posts([
            'post_type'      => Gallery::POST_TYPE,
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'post_status'    => 'publish',
        ]);
        $opts = ['' => '— ' . __('Selecionar galeria', 'global-ai-gallery') . ' —'];
        foreach ($posts as $p) {
            $opts[$p->ID] = $p->post_title;
        }
        return $opts;
    }

    private function layout_options(): array {
        $labels = [
            'grid'      => __('Grid', 'global-ai-gallery'),
            'masonry'   => __('Masonry', 'global-ai-gallery'),
            'justified' => __('Justified', 'global-ai-gallery'),
            'carousel'  => __('Carousel', 'global-ai-gallery'),
        ];

        // Only show layouts that are actually available in the current edition.
        // Pro registers the extra ones via the gawpg_available_layouts filter.
        $available = Extensions::available_layouts();
        $out = [];
        foreach ($available as $key) {
            if (isset($labels[$key])) {
                $out[$key] = $labels[$key];
            } else {
                $out[$key] = ucfirst($key);
            }
        }
        return $out;
    }

    private function hover_options(): array {
        $labels = [
            'overlay-dark' => __('Overlay escuro + título', 'global-ai-gallery'),
            'zoom'         => __('Zoom suave', 'global-ai-gallery'),
            'slide-up'     => __('Slide-up info bar', 'global-ai-gallery'),
            'blur-reveal'  => __('Blur + reveal + ícone', 'global-ai-gallery'),
        ];

        // Only show effects that are actually available. Pro adds more via filter.
        $available = Extensions::available_hover_effects();
        $out = [];
        foreach ($available as $key) {
            if (isset($labels[$key])) {
                $out[$key] = $labels[$key];
            } else {
                $out[$key] = ucfirst(str_replace('-', ' ', $key));
            }
        }
        return $out;
    }

    /**
     * Whitelist sanitize for aspect ratio tokens. sanitize_key() strips
     * the colon character, which would break every ratio except 'original'.
     */
    private function sanitize_aspect(string $value, string $default = '1:1'): string {
        $allowed = apply_filters('gawpg_allowed_aspect_ratios', ['1:1', '4:3', '16:9', '3:2', 'original']);
        return in_array($value, (array) $allowed, true) ? $value : $default;
    }

    protected function render(): void {
        $settings = $this->get_settings_for_display();
        $gallery_id = absint($settings['gallery_id'] ?? 0);

        if (!$gallery_id) {
            if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
                echo '<div style="padding:32px;border:2px dashed #ccc;text-align:center;color:#666;border-radius:8px;">'
                   . esc_html__('Seleciona uma galeria no painel de controlos.', 'global-ai-gallery')
                   . '</div>';
            }
            return;
        }

        $available_layouts = Extensions::available_layouts();
        $layout = $settings['layout'] ?? '';
        if (!in_array($layout, $available_layouts, true)) {
            // Defensive default if config got out of sync (theme/migration). Picks first available.
            $layout = $available_layouts[0] ?? 'grid';
        }

        $available_hovers = Extensions::available_hover_effects();
        $hover = $settings['hover'] ?? '';
        if (!in_array($hover, $available_hovers, true)) {
            $hover = $available_hovers[0] ?? 'overlay-dark';
        }

        // A cleared NUMBER control reaches PHP as '' → absint gives 0 →
        // repeat(0, 1fr) is invalid CSS; fall back to the advertised default.
        $config = [
            'layout'         => $layout,
            'columns'        => absint($settings['columns'] ?? 4) ?: 4,
            // Responsive control values (tablet/mobile). Elementor stores
            // them as columns_tablet / columns_mobile; empty means the
            // stylesheet keeps its default breakpoint behavior.
            'columns_tablet' => absint($settings['columns_tablet'] ?? 0),
            'columns_mobile' => absint($settings['columns_mobile'] ?? 0),
            'gap'            => absint($settings['gap'] ?? 12),
            'aspect'         => $this->sanitize_aspect($settings['aspect'] ?? '1:1'),
            'hover'          => $hover,
            'lightbox'       => ($settings['lightbox'] ?? 'yes') === 'yes',
        ];

        // Extension point: lets the Pro add-on forward its injected control
        // values (e.g. justified row height) into the renderer config.
        $config = (array) apply_filters('gawpg_gallery_widget_config', $config, $settings);

        $html = Renderer_Gallery::render($gallery_id, $config);

        // Renderer_Gallery::render() returns pre-escaped HTML; pass it
        // through wp_kses() with the gallery allowlist so the static
        // analyser sees a recognised escape boundary.
        echo wp_kses($html, \GrowthAIWPGallery\Utils\kses_gallery_allowed_html());
    }
}
