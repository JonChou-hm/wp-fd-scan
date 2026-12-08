<?php
namespace JMPG\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;

/**
 * Widget Elementor para criar uma nova galeria no frontend.
 * Este widget simplesmente renderiza o shortcode [jmpg_create_gallery].
 */
class JMPG_Create_Gallery_Widget extends Widget_Base {

    public function get_name() {
        return 'jmpg-create-gallery';
    }

    public function get_title() {
        return __( 'JMPG - Criar Galeria (Frontend)', 'jmpg-face-match-for-photographers' );
    }

    public function get_icon() {
        return 'eicon-folder-upload';
    }

    public function get_categories() {
        // Adicionar a uma categoria personalizada para melhor organização
        return [ 'jmpg-widgets' ];
    }

    public function get_keywords() {
        return [ 'face', 'finder', 'photo', 'gallery', 'create', 'upload', 'frontend' ];
    }

    protected function register_controls() {
        $this->start_controls_section(
            'content_section',
            [
                'label' => __( 'Informação', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'widget_info',
            [
                'type' => Controls_Manager::RAW_HTML,
                'raw' => __( 'Este widget renderiza o formulário para criar e gerir uma nova galeria de fotos no frontend. Requer que o utilizador (fotógrafo) esteja autenticado. Use a aba "Estilo" para personalizar a aparência.', 'jmpg-face-match-for-photographers' ),
                'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
            ]
        );

        $this->end_controls_section();
        
        $this->register_style_controls();
    }

    /**
     * Regista os controlos de estilo para o widget.
     */
    protected function register_style_controls() {
        // --- Secção de Estilo Principal (Painel) ---
        $this->start_controls_section(
            'style_section_main',
            [
                'label' => __( 'Painel Principal', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'panel_background_color',
            [
                'label' => __( 'Cor de Fundo do Painel', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'panel_border',
                'label' => __( 'Borda do Painel', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-frontend-editor',
            ]
        );

        $this->add_responsive_control(
            'panel_padding',
            [
                'label' => __( 'Padding Interno', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em', '%' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'panel_border_radius',
            [
                'label' => __( 'Raio da Borda', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', '%' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();

        // --- Secção de Estilo para Títulos ---
        $this->start_controls_section(
            'style_section_titles',
            [
                'label' => __( 'Títulos e Texto', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'heading_color',
            [
                'label' => __( 'Cor do Título', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor h2, {{WRAPPER}} .jmpg-frontend-editor h3' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'heading_typography',
                'label' => __( 'Tipografia do Título', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-frontend-editor h2, {{WRAPPER}} .jmpg-frontend-editor h3, {{WRAPPER}} .jmpg-frontend-editor h4',
            ]
        );

        $this->add_control(
            'text_color',
            [
                'label' => __( 'Cor do Texto Geral', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor p, {{WRAPPER}} .jmpg-frontend-editor label' => 'color: {{VALUE}};',
                ],
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'text_typography',
                'label' => __( 'Tipografia do Texto Geral', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-frontend-editor p, {{WRAPPER}} .jmpg-frontend-editor .description',
            ]
        );

        $this->add_control(
            'link_color',
            [
                'label' => __( 'Cor dos Links', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor a' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();

        // --- Secção de Estilo para os Botões ---
        $this->start_controls_section(
            'style_section_buttons',
            [
                'label' => __( 'Botões', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'button_typography',
                'label' => __( 'Tipografia', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-frontend-editor .button, {{WRAPPER}} .jmpg-frontend-editor .jmpg-social-btn',
            ]
        );

        $this->start_controls_tabs( 'button_style_tabs' );

        // --- Aba Normal ---
        $this->start_controls_tab( 'button_style_normal_tab', [ 'label' => __( 'Normal', 'jmpg-face-match-for-photographers' ) ] );
        $this->add_control( 'button_text_color', [ 'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-frontend-editor .jmpg-button-primary, {{WRAPPER}} .jmpg-frontend-editor .button' => 'color: {{VALUE}};' ] ] );
        $this->add_control( 'button_background_color', [ 'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-frontend-editor .jmpg-button-primary, {{WRAPPER}} .jmpg-frontend-editor .button' => 'background-color: {{VALUE}};' ] ] );
        $this->add_group_control( Group_Control_Border::get_type(), [ 'name' => 'button_border', 'label' => __( 'Borda', 'jmpg-face-match-for-photographers' ), 'selector' => '{{WRAPPER}} .jmpg-frontend-editor .jmpg-button-primary, {{WRAPPER}} .jmpg-frontend-editor .button' ] );
        $this->end_controls_tab();

        // --- Aba Hover ---
        $this->start_controls_tab( 'button_style_hover_tab', [ 'label' => __( 'Hover', 'jmpg-face-match-for-photographers' ) ] );
        $this->add_control( 'button_text_color_hover', [ 'label' => __( 'Cor do Texto (Hover)', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-frontend-editor .jmpg-button-primary:hover, {{WRAPPER}} .jmpg-frontend-editor .button:hover' => 'color: {{VALUE}};' ] ] );
        $this->add_control( 'button_background_color_hover', [ 'label' => __( 'Cor de Fundo (Hover)', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-frontend-editor .button:hover' => 'background-color: {{VALUE}};' ] ] );
        $this->add_control( 'button_border_color_hover', [ 'label' => __( 'Cor da Borda (Hover)', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-frontend-editor .jmpg-button-primary:hover, {{WRAPPER}} .jmpg-frontend-editor .button:hover' => 'border-color: {{VALUE}};' ] ] );
        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->add_control(
            'button_border_radius',
            [
                'label' => __( 'Raio da Borda', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', '%' ],
                'selectors' => [ '{{WRAPPER}} .jmpg-frontend-editor .jmpg-button-primary, {{WRAPPER}} .jmpg-frontend-editor .button' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
                'separator' => 'before',
            ]
        );

        $this->add_responsive_control(
            'button_padding',
            [
                'label' => __( 'Padding Interno', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor .button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'button_width',
            [
                'label' => __( 'Largura do Botão', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::CHOOSE,
                'options' => [
                    'inline' => [ 'title' => __( 'Auto', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-left' ],
                    'full' => [ 'title' => __( 'Largura Total', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-justify' ],
                ],
                'default' => 'inline',
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor .button' => 'width: {{VALUE}} === "full" ? "100%" : "auto"; display: {{VALUE}} === "full" ? "block" : "inline-block";',
                ],
            ]
        );

        $this->end_controls_section();

        // --- Secção de Estilo para Campos de Formulário ---
        $this->start_controls_section(
            'style_section_form_fields',
            [
                'label' => __( 'Campos de Formulário', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'field_background_color',
            [
                'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor input[type="text"], {{WRAPPER}} .jmpg-frontend-editor input[type="email"], {{WRAPPER}} .jmpg-frontend-editor input[type="file"]' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'field_text_color',
            [
                'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor input[type="text"], {{WRAPPER}} .jmpg-frontend-editor input[type="email"]' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'field_border',
                'label' => __( 'Borda', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-frontend-editor input[type="text"], {{WRAPPER}} .jmpg-frontend-editor input[type="email"], {{WRAPPER}} .jmpg-frontend-editor input[type="file"]',
            ]
        );

        $this->add_responsive_control(
            'field_spacing',
            [
                'label' => __( 'Espaçamento entre Campos', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::SLIDER,
                'size_units' => [ 'px' ],
                'range' => [ 'px' => [ 'min' => 0, 'max' => 100 ] ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-frontend-editor .form-field' => 'margin-bottom: {{SIZE}}{{UNIT}};',
                ],
                'separator' => 'before',
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Renderiza o widget no frontend.
     */
    protected function render() {
        // Renderiza o shortcode que já contém toda a lógica
        echo do_shortcode( '[jmpg_create_gallery]' );
    }
}
