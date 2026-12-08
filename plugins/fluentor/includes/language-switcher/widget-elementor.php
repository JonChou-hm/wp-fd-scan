<?php

/**
 * Language switcher Elementor widget class.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

class FLUENTOR_Elementor_Language_Switcher_Widget extends \Elementor\Widget_Base
{
    public function get_name()
    {
        return 'fluentor-language-switcher';
    }

    public function get_style_depends()
    {
        return ['fluentor-language-switcher-style'];
    }

    public function get_script_depends()
    {
        return ['fluentor-language-switcher-script'];
    }

    public function get_title()
    {
        return __('Language Switcher', 'fluentor');
    }

    public function get_icon()
    {
        return 'eicon-site-identity';
    }

    public function get_categories()
    {
        return ['general'];
    }

    protected function register_controls()
    {
        $this->start_controls_section(
            'content_section',
            [
                'label' => __('Content', 'fluentor'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'show_flags',
            [
                'label' => __('Show Flags', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => '1',
                'default' => '1',
                'render_type' => 'template',
            ]
        );

        $this->add_control(
            'flag_source',
            [
                'label' => __('Flag Source', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'custom',
                'options' => [
                    'custom' => __('Uploaded Override + Default Fallback', 'fluentor'),
                    'default' => __('Default Flags Only', 'fluentor'),
                ],
                'condition' => [
                    'show_flags' => '1',
                ],
                'render_type' => 'template',
            ]
        );

        $this->add_control(
            'flag_source_note',
            [
                'type' => \Elementor\Controls_Manager::RAW_HTML,
                'raw' => esc_html__('Upload language-specific custom flags in Fluentor > Multilingual before selecting the uploaded override mode here.', 'fluentor'),
                'content_classes' => 'elementor-descriptor',
                'condition' => [
                    'show_flags' => '1',
                ],
            ]
        );

        $this->add_control(
            'show_names',
            [
                'label' => __('Show Names', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => '1',
                'default' => '1',
                'render_type' => 'template',
            ]
        );

        $this->add_control(
            'hide_current',
            [
                'label' => __('Hide Current Language', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => '1',
                'default' => '',
                'render_type' => 'template',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_section',
            [
                'label' => __('Style', 'fluentor'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_responsive_control(
            'alignment',
            [
                'label' => __('Alignment', 'fluentor'),
                'type' => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'flex-start' => [
                        'title' => __('Left', 'fluentor'),
                        'icon' => 'eicon-text-align-left',
                    ],
                    'center' => [
                        'title' => __('Center', 'fluentor'),
                        'icon' => 'eicon-text-align-center',
                    ],
                    'flex-end' => [
                        'title' => __('Right', 'fluentor'),
                        'icon' => 'eicon-text-align-right',
                    ],
                ],
                'default' => 'flex-start',
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-list' => 'justify-content: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-wrap' => 'justify-content: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-list' => 'align-items: {{VALUE}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'layout_direction',
            [
                'label' => __('Layout', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'inline',
                'options' => [
                    'inline' => __('Inline', 'fluentor'),
                    'stacked' => __('Stacked', 'fluentor'),
                    'dropdown' => __('Dropdown', 'fluentor'),
                ],
                'render_type' => 'template',
            ]
        );

        $this->add_responsive_control(
            'switcher_gap',
            [
                'label' => __('Item Gap', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', 'em', 'rem'],
                'range' => [
                    'px' => ['max' => 48],
                    'em' => ['max' => 4],
                    'rem' => ['max' => 4],
                ],
                'default' => ['size' => 12, 'unit' => 'px'],
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-list' => 'gap: {{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-list' => 'gap: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'switcher_typography',
                'label' => __('Typography', 'fluentor'),
                'selector' => '{{WRAPPER}} .fluentor-language-switcher a, {{WRAPPER}} .fluentor-language-switcher-dropdown-toggle',
            ]
        );

        $this->add_responsive_control(
            'item_padding',
            [
                'label' => __('Item Padding', 'fluentor'),
                'type' => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', 'rem'],
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher a' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-toggle' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'item_background',
            [
                'label' => __('Item Background', 'fluentor'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher a' => 'background-color: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-toggle' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'item_border_color',
            [
                'label' => __('Item Border Color', 'fluentor'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher a' => 'border-color: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-toggle' => 'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'item_border_radius',
            [
                'label' => __('Item Border Radius', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', 'em', '%'],
                'range' => [
                    'px' => ['max' => 60],
                    'em' => ['max' => 4],
                    '%' => ['max' => 50],
                ],
                'default' => ['size' => 14, 'unit' => 'px'],
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher a' => 'border-radius: {{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-toggle' => 'border-radius: {{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-list' => 'border-radius: calc({{SIZE}}{{UNIT}} + 0.2rem);',
                ],
            ]
        );

        $this->add_control(
            'text_color',
            [
                'label' => __('Text Color', 'fluentor'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher a' => 'color: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-toggle' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'hover_color',
            [
                'label' => __('Hover Color', 'fluentor'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher a:hover, {{WRAPPER}} .fluentor-language-switcher a:focus-visible' => 'color: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-toggle:hover, {{WRAPPER}} .fluentor-language-switcher-dropdown-toggle:focus-visible' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'current_text_color',
            [
                'label' => __('Current Text Color', 'fluentor'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-item.is-current a' => 'color: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher.is-layout-dropdown .fluentor-language-switcher-dropdown-toggle' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'current_background_color',
            [
                'label' => __('Current Background', 'fluentor'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-item.is-current a' => 'background-color: {{VALUE}};',
                    '{{WRAPPER}} .fluentor-language-switcher.is-layout-dropdown .fluentor-language-switcher-dropdown-toggle' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'current_border_radius',
            [
                'label' => __('Current Item Radius', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', 'em', '%'],
                'range' => [
                    'px' => ['max' => 60],
                    'em' => ['max' => 4],
                    '%' => ['max' => 100],
                ],
                'default' => ['size' => 999, 'unit' => 'px'],
                'description' => __('Rounds only the active language chip. This does not affect the default flags.', 'fluentor'),
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-item.is-current a' => 'border-radius: {{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .fluentor-language-switcher.is-layout-dropdown .fluentor-language-switcher-dropdown-toggle' => 'border-radius: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'dropdown_width',
            [
                'label' => __('Dropdown Width', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', '%', 'vw'],
                'range' => [
                    'px' => ['min' => 60, 'max' => 480],
                    '%' => ['min' => 10, 'max' => 100],
                    'vw' => ['min' => 10, 'max' => 100],
                ],
                'condition' => [
                    'layout_direction' => 'dropdown',
                ],
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-menu' => 'width: {{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-toggle' => 'width: 100%;',
                    '{{WRAPPER}} .fluentor-language-switcher-dropdown-list' => 'width: 100%; min-width: 100%;',
                ],
            ]
        );

        $this->add_control(
            'flag_size',
            [
                'label' => __('Flag Size', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', 'em', 'rem'],
                'range' => [
                    'px' => ['max' => 48],
                    'em' => ['max' => 4],
                    'rem' => ['max' => 4],
                ],
                'default' => ['size' => 18, 'unit' => 'px'],
                'condition' => [
                    'show_flags' => '1',
                ],
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-flag' => 'font-size: {{SIZE}}{{UNIT}}; line-height: 1;',
                    '{{WRAPPER}} .fluentor-language-switcher-flag img' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; object-fit: cover;',
                ],
            ]
        );

        $this->add_control(
            'flag_radius',
            [
                'label' => __('Custom Flag Radius', 'fluentor'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', '%'],
                'range' => [
                    'px' => ['max' => 32],
                    '%' => ['max' => 50],
                ],
                'default' => ['size' => 4, 'unit' => 'px'],
                'condition' => [
                    'show_flags' => '1',
                ],
                'description' => __('Only affects uploaded flag images. Built-in emoji flags are not rounded.', 'fluentor'),
                'selectors' => [
                    '{{WRAPPER}} .fluentor-language-switcher-flag img' => 'border-radius: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        if (!empty($settings['layout_direction'])) {
            $settings['layout_mode'] = $settings['layout_direction'];
        }

        echo wp_kses_post(fluentor_render_language_switcher($settings));
    }

    protected function content_template()
    {
        $items = array_values(array_map(static function ($item) {
            return [
                'code' => isset($item['code']) ? (string) $item['code'] : '',
                'name' => isset($item['name']) ? (string) $item['name'] : '',
                'locale' => isset($item['locale']) ? (string) $item['locale'] : '',
                'url' => isset($item['url']) ? (string) $item['url'] : '#',
                'flag_image' => isset($item['flag_image']) ? (string) $item['flag_image'] : '',
                'flag_emoji' => isset($item['flag_emoji']) ? (string) $item['flag_emoji'] : '',
                'is_current' => !empty($item['is_current']),
            ];
        }, fluentor_get_language_switcher_items()));
?>
        <#
            var items=<?php echo wp_json_encode($items); ?>;
            if ( ! items.length ) {
            return;
            }

            var showFlags=!! settings.show_flags;
            var showNames=!! settings.show_names;
            var hideCurrent=!! settings.hide_current;
            var flagSource=settings.flag_source==='default' ? 'default' : 'custom' ;
            var layoutMode=settings.layout_direction || settings.layout_mode || 'inline' ;

            var currentItem=_.find( items, function( item ) {
            return !! item.is_current;
            } ) || items[0];

            var getFlagMarkup=function( item ) {
            if ( ! showFlags ) {
            return '' ;
            }

            if ( flagSource==='custom' && item.flag_image ) {
            return '<span class="fluentor-language-switcher-flag" aria-hidden="true"><img src="' + _.escape( item.flag_image ) + '" alt="" loading="lazy"></span>' ;
            }

            if ( item.flag_emoji ) {
            return '<span class="fluentor-language-switcher-flag" aria-hidden="true">' + _.escape( item.flag_emoji ) + '</span>' ;
            }

            return '' ;
            };

            var getTextMarkup=function( item ) {
            if ( showNames ) {
            return '<span class="fluentor-language-switcher-name">' + _.escape( item.name ) + '</span>' ;
            }

            return '<span class="screen-reader-text">' + _.escape( item.name ) + '</span><span class="fluentor-language-switcher-code">' + _.escape( item.code.toUpperCase() ) + '</span>' ;
            };

            var getInnerMarkup=function( item ) {
            return getFlagMarkup( item ) + getTextMarkup( item );
            };
            #>
            <nav class="fluentor-language-switcher is-layout-{{ layoutMode }}" aria-label="<?php echo esc_attr__('Language switcher', 'fluentor'); ?>">
                <# if ( layoutMode==='dropdown' ) { #>
                    <div class="fluentor-language-switcher-dropdown-wrap">
                        <details class="fluentor-language-switcher-menu">
                            <summary class="fluentor-language-switcher-dropdown-toggle">
                                <span class="fluentor-language-switcher-dropdown-current">{{{ getInnerMarkup( currentItem ) }}}</span>
                                <span class="fluentor-language-switcher-dropdown-caret" aria-hidden="true"></span>
                            </summary>
                            <ul class="fluentor-language-switcher-dropdown-list">
                                <# _.each( items, function( item ) { #>
                                    <# if ( hideCurrent && item.is_current ) { return; } #>
                                        <li class="fluentor-language-switcher-dropdown-item{{ item.is_current ? ' is-current' : '' }}">
                                            <a href="{{ item.url }}" hreflang="{{ item.code }}" lang="{{ item.locale }}" <# if ( item.is_current ) { #> aria-current="true"<# } #>>
                                                    {{{ getInnerMarkup( item ) }}}
                                            </a>
                                        </li>
                                        <# } ); #>
                            </ul>
                        </details>
                    </div>
                    <# } else { #>
                        <ul class="fluentor-language-switcher-list">
                            <# _.each( items, function( item ) { #>
                                <# if ( hideCurrent && item.is_current ) { return; } #>
                                    <li class="fluentor-language-switcher-item{{ item.is_current ? ' is-current' : '' }}">
                                        <a href="{{ item.url }}" hreflang="{{ item.code }}" lang="{{ item.locale }}" <# if ( item.is_current ) { #> aria-current="true"<# } #>>
                                                {{{ getInnerMarkup( item ) }}}
                                        </a>
                                    </li>
                                    <# } ); #>
                        </ul>
                        <# } #>
            </nav>
    <?php
    }
}
