<?php

namespace DigitalMarketingTemplates\Widgets;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Elementor Hello World
 *
 * Elementor widget for hello world.
 *
 * @since 1.0.0
 */
class DME_ProgressBar extends Widget_Base
{

    /**
     * Retrieve the widget name.
     *
     * @return string Widget name.
     * @since 1.0.0
     *
     * @access public
     *
     */
    public function get_name()
    {
        return 'dme-progressbar';
    }

    /**
     * Retrieve the widget title.
     *
     * @return string Widget title.
     * @since 1.0.0
     *
     * @access public
     *
     */
    public function get_title()
    {
        return __('Progress Bar', 'ai-elementor');
    }

    /**
     * Retrieve the widget icon.
     *
     * @return string Widget icon.
     * @since 1.0.0
     *
     * @access public
     *
     */
    public function get_icon()
    {
        return 'eicon-document-file';
    }

    /**
     * Retrieve the list of categories the widget belongs to.
     *
     * Used to determine where to display the widget in the editor.
     *
     * Note that currently Elementor supports only one category.
     * When multiple categories passed, Elementor uses the first one.
     *
     * @return array Widget categories.
     * @since 1.0.0
     *
     * @access public
     *
     */
    public function get_categories()
    {
        return ['dme-elements'];
    }

    /**
     * Retrieve the list of scripts the widget depended on.
     *
     * Used to set scripts dependencies required to run the widget.
     *
     * @return array Widget scripts dependencies.
     * @since 1.0.0
     *
     * @access public
     *
     */
    public function get_script_depends()
    {
        return ['dme-elementor'];
    }

    /**
     * Register the widget controls.
     *
     * Adds different input fields to allow the user to change and customize the widget settings.
     *
     * @since 1.0.0
     *
     * @access protected
     */
    protected function _register_controls()
    {
        $this->start_controls_section(
            'progressbar_content',
            [
                'label' => __('Progress Bar', 'ai-elementor'),
            ]
        );

        $this->add_control(
            'percent',
            [
                'label' => __('Percent', 'ai-elementor'),
                'type' => Controls_Manager::TEXT,
                'default' => '80',
            ]
        );

        $this->add_control(
            'title_hlt',
            [
                'label' => __('Highlight Text', 'ai-elementor'),
                'type' => Controls_Manager::TEXT,
                'default' => 'Our Services',
            ]
        );

        $this->add_control(
            'title',
            [
                'label' => __('Title', 'ai-elementor'),
                'type' => Controls_Manager::TEXT,
                'default' => 'Keywords Results',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'heading_style',
            [
                'label' => __('Style', 'dme-elementor'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'hlt_color',
            [
                'label' => __('Highlight Text Color', 'dme-elementor'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dme-hlt' => 'color: {{VALUE}}',
                ],
            ]
        );

        $this->add_control(
            'title_color',
            [
                'label' => __('Title Color', 'ai-elementor'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dme-title' => 'color: {{VALUE}}',
                ],
            ]
        );

        $this->add_control(
            'desc_color',
            [
                'label' => __('Description Color', 'ai-elementor'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dme-desc' => 'color: {{VALUE}}',
                ],
            ]
        );

        $this->end_controls_section();
    }

    /**
     * Render the widget output on the frontend.
     *
     * Written in PHP and used to generate the final HTML.
     *
     * @since 1.0.0
     *
     * @access protected
     */
    protected function render()
    {
        $settings = $this->get_settings_for_display();

        ?>

        <div class="circle-box">
            <div class="chart" data-percent="<?php echo $settings['percent'] ?>">
                <span><?php echo $settings['percent'] ?>%</span></div>
        </div>
        <div class="progress-info text-center mt-3">
            <?php if (!empty($settings['title_hlt'])) : ?>
                <strong class="color-secondary"><?php echo $settings['title_hlt'] ?></strong>
            <?php endif; ?>
            <h5 class="text-white"><?php echo $settings['title'] ?></h5>
        </div>

        <?php
    }

}
