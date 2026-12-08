<?php
namespace JMPG\Elementor\Widgets;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Plugin;
use Elementor\Group_Control_Typography;
use Elementor\Core\Schemes\Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;


if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Elementor Widget para o Face Match Photo Gallery.
 *
 * @since 1.0.0
 */
class JMPG_Gallery_Widget extends Widget_Base {

    /**
     * Recupera o nome do widget.
     * @return string O nome.
     */
    public function get_name() {
        return 'jmpg_gallery_widget';
    }

    /**
     * Recupera o título do widget.
     * @return string O título.
     */
    public function get_title() {
        return __( 'Face Match Gallery', 'jmpg-face-match-for-photographers' );
    }

    /**
     * Recupera o ícone do widget.
     * @return string O ícone.
     */
    public function get_icon() {
        return 'eicon-search-results';
    }

    /**
     * Recupera as categorias do widget.
     * @return array As categorias.
     */
    public function get_categories() {
        return [ 'jmpg-widgets' ];
    }

    /**
     * Recupera as palavras-chave do widget para pesquisa no editor.
     * @return array As palavras-chave.
     */
    public function get_keywords() {
        return [ 'face', 'finder', 'photo', 'gallery', 'facial', 'search', 'rosto', 'galeria' ];
    }

    /**
     * Recupera a lista de galerias JMPG.
     * @return array Um array de galerias no formato [id => 'título'].
     */
    private function get_jmpg_galleries() {
        // O CPT 'jmpg_gallery' é registado na classe JMPG_Admin.
        $galleries = get_posts( [
            'post_type'      => 'jmpg_gallery',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );

        $options = [
            '123' => __( '(Default Gallery)', 'jmpg-face-match-for-photographers' ),
            '0' => __( 'Selecione uma Galeria', 'jmpg-face-match-for-photographers' )
        ];

        foreach ( $galleries as $gallery ) {
            // Evita adicionar a galeria com ID 123 novamente, pois já a definimos.
            if ( $gallery->ID != 123 ) {
                $options[ $gallery->ID ] = $gallery->post_title . ' (ID: ' . $gallery->ID . ')';
            }
        }

        return $options;
    }

    /**
     * Registra os controles do widget.
     */
    protected function register_controls() {

        $this->start_controls_section(
            'content_section',
            [
                'label' => __( 'Configuração da Galeria', 'jmpg-face-match-for-photographers' ),
                'tab'   => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'gallery_id',
            [
                'label'   => __( 'Escolher Galeria', 'jmpg-face-match-for-photographers' ),
                'type'    => Controls_Manager::SELECT,
                'default' => '123',
                'options' => $this->get_jmpg_galleries(),
                'description' => __( 'Selecione a galeria de fotos para a qual deseja realizar a pesquisa facial.', 'jmpg-face-match-for-photographers' ),
            ]
        );

        $this->end_controls_section();

        // Chama a função que regista os controlos de estilo
        $this->register_style_controls();
    }

    /**
     * Registra os controles de estilo do widget.
     * Esta função é chamada a partir de register_controls().
     */
    protected function register_style_controls() {
        // --- Secção de Estilo do Container Geral ---
        $this->start_controls_section(
            'style_section_container',
            [
                'label' => __( 'Container Geral da Galeria', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'container_background_color',
            [
                'label' => __( 'Cor de Fundo do Container', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-gallery-container' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'container_padding',
            [
                'label' => __( 'Padding do Container', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', '%', 'em' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-gallery-container' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'container_box_shadow',
                'selector' => '{{WRAPPER}} .jmpg-gallery-container',
            ]
        );

        $this->end_controls_section();

        // --- Secção de Estilo para o Portal de Registo ---
        $this->start_controls_section(
            'style_section_registration_gate',
            [
                'label' => __( 'Portal de Registo (Formulário)', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'registration_panel_background_color',
            [
                'label' => __( 'Cor de Fundo do Painel', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-gate' => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'registration_label_heading',
            [
                'label' => __( 'Etiquetas dos Campos (Nome, E-mail)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
            ]
        );

        $this->add_control(
            'registration_label_color',
            [
                'label' => __( 'Cor do Texto da Etiqueta', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form label' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'registration_label_typography',
                'label' => __( 'Tipografia da Etiqueta', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-registration-form label',
            ]
        );

        $this->add_control(
            'registration_fields_heading',
            [
                'label' => __( 'Campos de Formulário (Inputs)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'registration_field_typography',
                'label' => __( 'Tipografia', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-registration-form input[type="text"], {{WRAPPER}} .jmpg-registration-form input[type="email"]',
            ]
        );

        $this->add_control(
            'registration_field_text_color',
            [
                'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"], {{WRAPPER}} .jmpg-registration-form input[type="email"]' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'registration_field_background_color',
            [
                'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"], {{WRAPPER}} .jmpg-registration-form input[type="email"]' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'registration_field_hover_background_color',
            [
                'label' => __( 'Cor de Fundo (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"]:hover, {{WRAPPER}} .jmpg-registration-form input[type="email"]:hover' => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'registration_field_active_background_color',
            [
                'label' => __( 'Cor de Fundo (Active)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"]:active, {{WRAPPER}} .jmpg-registration-form input[type="email"]:active, {{WRAPPER}} .jmpg-registration-form input[type="text"]:focus, {{WRAPPER}} .jmpg-registration-form input[type="email"]:focus' => 'background-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'registration_field_hover_border_color',
            [
                'label' => __( 'Cor da Borda (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"]:hover, {{WRAPPER}} .jmpg-registration-form input[type="email"]:hover' => 'border-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_control(
            'registration_field_active_border_color',
            [
                'label' => __( 'Cor da Borda (Active)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"]:active, {{WRAPPER}} .jmpg-registration-form input[type="email"]:active, {{WRAPPER}} .jmpg-registration-form input[type="text"]:focus, {{WRAPPER}} .jmpg-registration-form input[type="email"]:focus' => 'border-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'registration_field_border',
                'label' => __( 'Borda', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-registration-form input[type="text"], {{WRAPPER}} .jmpg-registration-form input[type="email"]',
            ]
        );

        $this->add_responsive_control(
            'registration_field_padding',
            [
                'label' => __( 'Padding Interno', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"], {{WRAPPER}} .jmpg-registration-form input[type="email"]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'registration_field_border_radius',
            [
                'label' => __( 'Raio da Borda', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', '%' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form input[type="text"], {{WRAPPER}} .jmpg-registration-form input[type="email"]' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'registration_field_spacing',
            [
                'label' => __( 'Espaçamento entre Campos', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::SLIDER,
                'range' => [ 'px' => [ 'min' => 0, 'max' => 50 ] ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-registration-form .jmpg-form-field' => 'margin-bottom: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'registration_button_heading',
            [
                'label' => __( 'Botão de Submissão', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'registration_button_typography',
                'selector' => '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary',
            ]
        );

        $this->start_controls_tabs( 'registration_button_style_tabs' );

        // Normal
        $this->start_controls_tab( 'registration_button_normal', [ 'label' => __( 'Normal', 'jmpg-face-match-for-photographers' ) ] );
        $this->add_control( 'registration_button_text_color', [ 'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary' => 'color: {{VALUE}};' ] ] );
        $this->add_control( 'registration_button_background_color', [ 'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary' => 'background-color: {{VALUE}};' ] ] );
        $this->add_group_control( Group_Control_Border::get_type(), [ 'name' => 'registration_button_border', 'selector' => '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary' ] );
        $this->end_controls_tab();

        // Hover
        $this->start_controls_tab( 'registration_button_hover', [ 'label' => __( 'Hover', 'jmpg-face-match-for-photographers' ) ] );
        $this->add_control( 'registration_button_text_color_hover', [ 'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary:hover' => 'color: {{VALUE}};' ] ] );
        $this->add_control( 'registration_button_background_color_hover', [ 'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary:hover' => 'background-color: {{VALUE}};' ] ] );
        $this->add_control( 'registration_button_border_color_hover', [ 'label' => __( 'Cor da Borda', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary:hover' => 'border-color: {{VALUE}};' ] ] );
        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->add_control(
            'registration_button_border_radius',
            [
                'label' => __( 'Raio da Borda', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', '%' ],
                'selectors' => [ '{{WRAPPER}} .jmpg-registration-form .jmpg-button-primary' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
                'separator' => 'before',
            ]
        );

        $this->end_controls_section();

        // --- Secção de Estilo para a Área de Pesquisa ---
        $this->start_controls_section(
            'style_section_search_area',
            [
                'label' => __( 'Área de Pesquisa', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'search_area_background_color',
            [
                'label' => __( 'Cor de Fundo do Painel', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-search-area' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'header_border_color',
            [
                'label' => __( 'Cor da Linha de Borda do Cabeçalho', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-gallery-header' => 'border-bottom-color: {{VALUE}};',
                ],
                'separator' => 'before',
            ]
        );

        $this->add_responsive_control(
            'cover_image_size',
            [
                'label' => __( 'Tamanho da Imagem de Capa', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::SLIDER,
                'size_units' => [ 'px' ],
                'range' => [
                    'px' => [
                        'min' => 40,
                        'max' => 200,
                    ],
                ],
                'default' => [
                    'unit' => 'px',
                    'size' => 80,
                ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-cover-image-wrap' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'cover_image_border',
                'label' => __( 'Borda da Imagem de Capa', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-cover-image-wrap',
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'cover_image_box_shadow',
                'label' => __( 'Sombra da Imagem de Capa', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-cover-image-wrap',
            ]
        );

        $this->add_control(
            'search_heading_color',
            [
                'label' => __( 'Cor do Título da Área de Pesquisa', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-search-area h2' => 'color: {{VALUE}} !important;',
                ],
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'search_heading_typography',
                'label' => __( 'Fonte do Título da Área de Pesquisa', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-search-area h2',
            ]
        );

        $this->add_control(
            'step_title_color',
            [
                'label' => __( 'Cor dos Títulos dos Passos', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-step-title' => 'color: {{VALUE}} !important;',
                ],
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'step_title_typography',
                'label' => __( 'Fonte dos Títulos dos Passos', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-step-title',
            ]
        );

        $this->add_control(
            'gallery_title_heading',
            [
                'label' => __( 'Título da Galeria', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_control(
            'gallery_title_color',
            [
                'label' => __( 'Cor do Título', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-gallery-title' => 'color: {{VALUE}};' ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'gallery_title_typography',
                'label' => __( 'Tipografia do Título', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-gallery-title',
            ]
        );

        $this->add_responsive_control(
            'gallery_title_align',
            [
                'label' => __( 'Alinhamento do Título', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::CHOOSE,
                'options' => [
                    'left' => [ 'title' => __( 'Esquerda', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-left' ],
                    'center' => [ 'title' => __( 'Centro', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-center' ],
                    'right' => [ 'title' => __( 'Direita', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-right' ],
                ],
                'default' => 'left',
                'selectors' => [
                    '{{WRAPPER}} .jmpg-gallery-header-info' => 'text-align: {{VALUE}};',
                    '{{WRAPPER}} .jmpg-gallery-title' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'validity_heading',
            [
                'label' => __( 'Texto de Validade', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_control(
            'validity_text_color',
            [
                'label' => __( 'Cor do Texto de Validade', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-gallery-expiration, {{WRAPPER}} .jmpg-gallery-expiration strong' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'validity_typography',
                'label' => __( 'Tipografia da Validade', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-gallery-expiration',
            ]
        );

        $this->add_responsive_control(
            'validity_text_align',
            [
                'label' => __( 'Alinhamento do Texto', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::CHOOSE,
                'options' => [
                    'left' => [ 'title' => __( 'Esquerda', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-left' ],
                    'center' => [ 'title' => __( 'Centro', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-center' ],
                    'right' => [ 'title' => __( 'Direita', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-right' ],
                ],
                'default' => 'left',
                'selectors' => [
                    '{{WRAPPER}} .jmpg-gallery-expiration' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'upload_buttons_heading',
            [
                'label' => __( 'Botões (Upload/Captura/Pesquisa)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->start_controls_tabs( 'button_style_tabs' );

        // --- Aba Normal ---
        $this->start_controls_tab(
            'button_style_normal_tab',
            [ 'label' => __( 'Normal', 'jmpg-face-match-for-photographers' ) ]
        );

        $this->add_control(
            'button_text_color',
            [
                'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-button, {{WRAPPER}} .jmpg-button-primary' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'button_background_color',
            [
                'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-button, {{WRAPPER}} .jmpg-button-primary' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'button_border',
                'label' => __( 'Borda', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-button, {{WRAPPER}} .jmpg-button-primary',
            ]
        );

        $this->end_controls_tab();

        // --- Aba Hover ---
        $this->start_controls_tab(
            'button_style_hover_tab',
            [ 'label' => __( 'Hover', 'jmpg-face-match-for-photographers' ) ]
        );

        $this->add_control(
            'button_text_color_hover',
            [
                'label' => __( 'Cor do Texto (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-button:hover, {{WRAPPER}} .jmpg-button-primary:hover' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'button_background_color_hover',
            [
                'label' => __( 'Cor de Fundo (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-button:hover, {{WRAPPER}} .jmpg-button-primary:hover' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'button_border_color_hover',
            [
                'label' => __( 'Cor da Borda (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-button:hover, {{WRAPPER}} .jmpg-button-primary:hover' => 'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_tab();
        $this->end_controls_tabs();

        $this->end_controls_section();

        // --- Secção de Estilo para os Itens da Galeria ---
        $this->start_controls_section(
            'style_section_gallery_items',
            [
                'label' => __( 'Galeria de Imagens', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'item_background_color',
            [
                'label' => __( 'Cor de Fundo do Item', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-photo-item' => 'background-color: {{VALUE}};' ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'item_border',
                'label' => __( 'Borda do Item', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-photo-item',
            ]
        );

        $this->add_responsive_control(
            'item_padding',
            [
                'label' => __( 'Padding Interno', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em', '%' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-photo-item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'description' => __( 'Define o espaçamento interno do item no seu estado normal.', 'jmpg-face-match-for-photographers' ),
                'separator' => 'after',
            ]
        );

        $this->add_control(
            'item_title_color',
            [
                'label' => __( 'Cor do Título da Foto', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-photo-title' => 'color: {{VALUE}};' ],
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'item_title_typography',
                'label' => __( 'Tipografia do Título', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-photo-title',
            ]
        );

        $this->add_responsive_control(
            'item_title_align',
            [
                'label' => __( 'Alinhamento do Título', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::CHOOSE,
                'options' => [
                    'left' => [ 'title' => __( 'Esquerda', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-left' ],
                    'center' => [ 'title' => __( 'Centro', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-center' ],
                    'right' => [ 'title' => __( 'Direita', 'jmpg-face-match-for-photographers' ), 'icon' => 'eicon-text-align-right' ],
                ],
                'default' => 'center',
                'selectors' => [
                    '{{WRAPPER}} .jmpg-photo-title' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'item_title_spacing_bottom',
            [
                'label' => __( 'Espaçamento do Título (em baixo)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::SLIDER,
                'size_units' => [ 'px' ],
                'range' => [
                    'px' => [
                        'min' => 0,
                        'max' => 50,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-photo-title' => 'margin-bottom: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'download_button_heading',
            [
                'label' => __( 'Botão de Download', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'download_button_typography',
                'label' => __( 'Tipografia', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-download-button',
            ]
        );

        $this->start_controls_tabs( 'download_button_style_tabs' );

        // --- Aba Normal ---
        $this->start_controls_tab( 'download_button_normal_tab', [ 'label' => __( 'Normal', 'jmpg-face-match-for-photographers' ) ] );
        $this->add_control( 'download_button_text_color', [ 'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-download-button' => 'color: {{VALUE}};' ] ] );
        $this->add_control( 'download_button_bg_color', [ 'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-download-button' => 'background-color: {{VALUE}};' ] ] );
        $this->add_group_control( Group_Control_Border::get_type(), [ 'name' => 'download_button_border', 'selector' => '{{WRAPPER}} .jmpg-download-button' ] );
        $this->end_controls_tab();

        // --- Aba Hover ---
        $this->start_controls_tab( 'download_button_hover_tab', [ 'label' => __( 'Hover', 'jmpg-face-match-for-photographers' ) ] );
        $this->add_control( 'download_button_text_color_hover', [ 'label' => __( 'Cor do Texto (Hover)', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-download-button:hover' => 'color: {{VALUE}};' ] ] );
        $this->add_control( 'download_button_bg_color_hover', [ 'label' => __( 'Cor de Fundo (Hover)', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-download-button:hover' => 'background-color: {{VALUE}};' ] ] );
        $this->add_control( 'download_button_border_color_hover', [ 'label' => __( 'Cor da Borda (Hover)', 'jmpg-face-match-for-photographers' ), 'type' => Controls_Manager::COLOR, 'selectors' => [ '{{WRAPPER}} .jmpg-download-button:hover' => 'border-color: {{VALUE}};' ] ] );
        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->add_responsive_control(
            'download_button_padding',
            [
                'label' => __( 'Padding Interno', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em' ],
                'selectors' => [ '{{WRAPPER}} .jmpg-download-button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
                'separator' => 'before',
            ]
        );

        $this->add_responsive_control(
            'download_button_margin',
            [
                'label' => __( 'Margem', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em' ],
                'selectors' => [ '{{WRAPPER}} .jmpg-photo-actions' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
            ]
        );

        $this->add_control(
            'product_select_heading',
            [
                'label' => __( 'Seletor de Produtos', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'product_select_typography',
                'label' => __( 'Tipografia', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-product-select-item',
            ]
        );

        $this->start_controls_tabs( 'product_select_style_tabs' );

        // --- Aba Normal ---
        $this->start_controls_tab( 'product_select_normal_tab', [ 'label' => __( 'Normal', 'jmpg-face-match-for-photographers' ) ] );

        $this->add_control(
            'product_select_text_color',
            [
                'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-product-select-item' => 'color: {{VALUE}};' ],
            ]
        );

        $this->add_control(
            'product_select_background_color',
            [
                'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-product-select-item' => 'background-color: {{VALUE}};' ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'product_select_border',
                'label' => __( 'Borda', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-product-select-item',
            ]
        );

        $this->end_controls_tab();

        // --- Aba Foco ---
        $this->start_controls_tab( 'product_select_focus_tab', [ 'label' => __( 'Foco', 'jmpg-face-match-for-photographers' ) ] );

        $this->add_control(
            'product_select_border_color_focus',
            [
                'label' => __( 'Cor da Borda (Foco)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-product-select-item:focus' => 'border-color: {{VALUE}};' ],
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'product_select_box_shadow_focus',
                'label' => __( 'Sombra (Foco)', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-product-select-item:focus',
            ]
        );

        $this->end_controls_tab();
        $this->end_controls_tabs();

        $this->add_control(
            'product_select_border_radius',
            [
                'label' => __( 'Raio da Borda', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', '%' ],
                'selectors' => [ '{{WRAPPER}} .jmpg-product-select-item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
                'separator' => 'before',
            ]
        );

        $this->add_responsive_control(
            'product_select_padding',
            [
                'label' => __( 'Padding Interno', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em' ],
                'selectors' => [ '{{WRAPPER}} .jmpg-product-select-item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
            ]
        );

        // NOVO: Controlos para o Botão "Adicionar ao Carrinho"
        $this->add_control(
            'add_to_cart_button_heading',
            [
                'label' => __( 'Botão Adicionar ao Carrinho (Ícone)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->start_controls_tabs( 'add_to_cart_button_style_tabs' );

        // --- Aba Normal ---
        $this->start_controls_tab( 'add_to_cart_button_normal_tab', [ 'label' => __( 'Normal', 'jmpg-face-match-for-photographers' ) ] );

        $this->add_control(
            'add_to_cart_button_icon_color',
            [
                'label' => __( 'Cor do Ícone', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-cart-icon-btn' => 'color: {{VALUE}};' ],
            ]
        );

        $this->add_control(
            'add_to_cart_button_bg_color',
            [
                'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-cart-icon-btn' => 'background-color: {{VALUE}};' ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'add_to_cart_button_border',
                'selector' => '{{WRAPPER}} .jmpg-cart-icon-btn',
            ]
        );

        $this->end_controls_tab();

        // --- Aba Hover ---
        $this->start_controls_tab( 'add_to_cart_button_hover_tab', [ 'label' => __( 'Hover', 'jmpg-face-match-for-photographers' ) ] );

        $this->add_control(
            'add_to_cart_button_icon_color_hover',
            [
                'label' => __( 'Cor do Ícone (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-cart-icon-btn:hover:not(:disabled)' => 'color: {{VALUE}};' ],
            ]
        );

        $this->add_control(
            'add_to_cart_button_bg_color_hover',
            [
                'label' => __( 'Cor de Fundo (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-cart-icon-btn:hover:not(:disabled)' => 'background-color: {{VALUE}};' ],
            ]
        );

        $this->add_control(
            'add_to_cart_button_border_color_hover',
            [
                'label' => __( 'Cor da Borda (Hover)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg-cart-icon-btn:hover:not(:disabled)' => 'border-color: {{VALUE}};' ],
            ]
        );

        $this->end_controls_tab();

        $this->end_controls_tabs();


        $this->add_control(
            'item_selected_heading',
            [
                'label' => __( 'Item Selecionado', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'item_border_selected',
                'label' => __( 'Borda do Item (Selecionado)', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-photo-item.selected',
            ]
        );

        $this->add_responsive_control(
            'item_selected_padding',
            [
                'label' => __( 'Padding Interno (Selecionado)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em', '%' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-photo-item.selected' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
                'description' => __( 'Define o espaçamento interno do item quando a foto é selecionada.', 'jmpg-face-match-for-photographers' ),
            ]
        );

        $this->add_control(
            'grid_layout_heading',
            [
                'label' => __( 'Layout da Grelha', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_control(
            'grid_layout',
            [
                'label' => __( 'Estilo da Grelha', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::CHOOSE,
                'options' => [
                    'uniform' => [
                        'title' => __( 'Uniforme', 'jmpg-face-match-for-photographers' ),
                        'icon' => 'eicon-gallery-grid',
                    ],
                    'masonry' => [
                        'title' => __( 'Masonry', 'jmpg-face-match-for-photographers' ),
                        'icon' => 'eicon-gallery-masonry',
                    ],
                ],
                'default' => 'uniform',
                'toggle' => false,
                'prefix_class' => 'jmpg-grid-layout-', // Adiciona a classe jmpg-grid-layout-uniform ou jmpg-grid-layout-masonry
                'style_transfer' => true,
            ]
        );

        $this->add_responsive_control(
            'masonry_columns',
            [
                'label' => __( 'Colunas (Masonry)', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 1,
                        'max' => 10,
                    ],
                ],
                'devices' => [ 'desktop', 'tablet', 'mobile' ],
                'desktop_default' => [ 'size' => 3 ],
                'tablet_default' => [ 'size' => 2 ],
                'mobile_default' => [ 'size' => 1 ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-results-grid' => 'column-count: {{SIZE}};',
                ],
                'condition' => [
                    'grid_layout' => 'masonry',
                ],
            ]
        );

        $this->add_responsive_control(
            'grid_gap',
            [
                'label' => __( 'Espaçamento entre Itens', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::SLIDER,
                'size_units' => [ 'px', 'em' ],
                'range' => [ 'px' => [ 'min' => 0, 'max' => 100 ] ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-results-grid' => 'gap: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();


         // --- Secção de Estilo para RGPD ---
         $this->start_controls_section(
            'style_section_rgpd',
            [
                'label' => __( 'Secção RGPD / Consentimento', 'jmpg-face-match-for-photographers' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'rgpd_background_color',
            [
                'label' => __( 'Cor de Fundo', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-rgpd-section' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'rgpd_border',
                'label' => __( 'Borda', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-rgpd-section',
            ]
        );

        $this->add_responsive_control(
            'rgpd_border_radius',
            [
                'label' => __( 'Raio da Borda', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', '%' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-rgpd-section' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'rgpd_padding',
            [
                'label' => __( 'Padding Interno', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px', 'em', '%' ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-rgpd-section' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'rgpd_text_heading',
            [
                'label' => __( 'Texto do Consentimento', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_control(
            'rgpd_text_color',
            [
                'label' => __( 'Cor do Texto', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-rgpd-checkbox label, {{WRAPPER}} .jmpg_rgpd_consent_text' => 'color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'rgpd_text_typography',
                'label' => __( 'Fonte do Texto de Consentimento', 'jmpg-face-match-for-photographers' ),
                'selector' => '{{WRAPPER}} .jmpg-rgpd-checkbox label, {{WRAPPER}} .jmpg_rgpd_consent_text',
            ]
        );

        $this->add_control(
            'rgpd_checkbox_color',
            [
                'label' => __( 'Cor do Checkbox', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .jmpg-rgpd-checkbox input[type="checkbox"]' => 'accent-color: {{VALUE}} !important;',
                ],
            ]
        );

        $this->add_responsive_control(
            'rgpd_checkbox_size',
            [
                'label' => __( 'Tamanho do Checkbox', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::SLIDER,
                'size_units' => [ 'px' ],
                'range' => [
                    'px' => [ 'min' => 12, 'max' => 40 ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .jmpg-rgpd-checkbox input[type="checkbox"]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}}; min-height: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'rgpd_link_color',
            [
                'label' => __( 'Cor do Link', 'jmpg-face-match-for-photographers' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [ '{{WRAPPER}} .jmpg_rgpd_consent_text a' => 'color: {{VALUE}};' ],
            ]
        );



        $this->end_controls_section();
    }

    /**
     * Renderiza o widget no frontend.
     */
    protected function render() {
        $settings = $this->get_settings_for_display();
        $gallery_id = intval( $settings['gallery_id'] );
 
        if ( $gallery_id > 0 ) {
            // A renderização do shortcode garante que todos os scripts e estilos necessários são enfileirados.
            echo do_shortcode( '[face_match_gallery id="' . esc_attr( $gallery_id ) . '"]' );
        }
        // No frontend, se nenhuma galeria for selecionada, não renderizamos nada.
        // A mensagem de aviso é tratada pelo content_template no editor.
    }

    /**
     * Renderiza o template do widget no editor Elementor.
     *
     * Escrito em Underscore.js, é executado no lado do cliente e permite pré-visualizações em tempo real.
     */
    protected function content_template() {
        ?>
        <#
        var gallery_id = settings.gallery_id;

        // Sempre exibe a representação do shortcode no editor.
        // Se nenhuma galeria for selecionada (gallery_id é '0'), ele mostrará id="0".
        #>
        <div class="elementor-shortcode">[face_match_gallery id="{{ gallery_id }}"]</div>
        <?php
    }
}
