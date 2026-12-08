<?php
namespace DigitalMarketingTemplates\Widgets;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Elementor Hello World
 *
 * Elementor widget for hello world.
 *
 * @since 1.0.0
 */
class DME_AboutUs extends Widget_Base {

    /**
     * Retrieve the widget name.
     *
     * @since 1.0.0
     *
     * @access public
     *
     * @return string Widget name.
     */
    public function get_name() {
        return 'dme-aboutus';
    }

    /**
     * Retrieve the widget title.
     *
     * @since 1.0.0
     *
     * @access public
     *
     * @return string Widget title.
     */
    public function get_title() {
        return __( 'About Us', 'ai-elementor' );
    }

    /**
     * Retrieve the widget icon.
     *
     * @since 1.0.0
     *
     * @access public
     *
     * @return string Widget icon.
     */
    public function get_icon() {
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
     * @since 1.0.0
     *
     * @access public
     *
     * @return array Widget categories.
     */
    public function get_categories() {
        return [ 'dme-elements' ];
    }

    /**
     * Retrieve the list of scripts the widget depended on.
     *
     * Used to set scripts dependencies required to run the widget.
     *
     * @since 1.0.0
     *
     * @access public
     *
     * @return array Widget scripts dependencies.
     */
    public function get_script_depends() {
        return [ 'dme-elementor' ];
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
    protected function _register_controls() {
        $this->start_controls_section(
            'aboutus_content',
            [
                'label' => __( 'About Us', 'ai-elementor' ),
            ]
        );

        $repeater = new \Elementor\Repeater();

        $repeater->add_control(
            'feature_text',
            [
                'label' => __( 'Feature Text', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => __( 'Insert feature text here' , 'ai-elementor' ),
                'label_block' => true,
            ]
        );

        $this->add_control(
            'feature_items',
            [
                'label' => __( 'Feature Items', 'ai-elementor' ),
                'type' => Controls_Manager::REPEATER,
                'fields' => $repeater->get_controls(),
                'title_field' => '{{{ feature_text }}}',
            ]
        );

        $this->add_control(
            'hr',
            [
                'type' => \Elementor\Controls_Manager::DIVIDER,
            ]
        );

        $this->add_control(
            'total_project',
            [
                'label' => __( 'Total Project', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => '4566',
            ]
        );

        $this->add_control(
            'total_customer',
            [
                'label' => __( 'Total Customer', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => '25002',
            ]
        );

        $this->add_control(
            'btn1_text',
            [
                'label' => __( 'Button 1 Text', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Start Now',
            ]
        );

        $this->add_control(
            'btn1_url',
            [
                'label' => __( 'Button 1 Url', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
            ]
        );

        $this->add_control(
            'btn2_text',
            [
                'label' => __( 'Button 2 Text', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Learn More',
            ]
        );

        $this->add_control(
            'btn2_url',
            [
                'label' => __( 'Button 2 Url', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'aboutus_style',
            [
                'label' => __( 'Style', 'ai-elementor' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'color',
            [
                'label' => __( 'Color', 'dme-elementor' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dme-color' => 'color: {{VALUE}}',
                    '{{WRAPPER}} .secondary-solid-btn' => 'background: {{VALUE}}; border: 1px solid {{VALUE}}',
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
    protected function render() {
        $settings = $this->get_settings_for_display();

        ?>

        <div class="about-us-content-wrap">
            <ul class="list-unstyled tech-feature-list">
                <?php foreach ( $settings['feature_items'] as $item ) : ?>
                    <li class="py-1"><span class="ti-control-forward mr-2 dme-color color-secondary"></span><?php echo $item['feature_text'] ?></li>
                <?php endforeach; ?>

            </ul>
            <div class="row mt-4">
                <div class="col-4">
                    <div class="counter-single">
                        <h2 class="mb-0 dme-color color-secondary"><?php echo $settings['total_project'] ?></h2>
                        <strong>Total Project</strong>
                    </div>
                </div>
                <div class="col-4">
                    <div class="counter-single">
                        <h2 class="mb-0 dme-color color-secondary"><?php echo $settings['total_customer'] ?></h2>
                        <strong>Total Customer</strong>
                    </div>
                </div>
            </div>
            <div class="action-btns mt-4">
                <?php if ( !empty($settings['btn1_text']) ) : ?>
                    <a href="<?php echo $settings['btn1_url'] ?>" class="btn secondary-solid-btn mr-3"><?php echo $settings['btn1_text'] ?></a>
                <?php endif; ?>

                <?php if ( !empty($settings['btn2_text']) ) : ?>
                    <a href="<?php echo $settings['btn1_url'] ?>" class="btn secondary-outline-btn"><?php echo $settings['btn2_text'] ?></a>

                <?php endif; ?>

            </div>
        </div>

        <?php
    }

}
