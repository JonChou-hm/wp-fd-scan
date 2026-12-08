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
class DME_Hero_Section_Three extends Widget_Base {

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
        return 'herothree-section';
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
        return __( 'Hero Section Three', 'dme-elementor' );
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
            'herothree_content',
            [
                'label' => __( 'Hero Three Content', 'dme-elementor' ),
            ]
        );

        $this->add_control(
            'image',
            [
                'label' => __( 'Choose Right Side Image', 'plugin-domain' ),
                'type' => Controls_Manager::MEDIA,
                'default' => [
                    'url' => \Elementor\Utils::get_placeholder_image_src(),
                ],
            ]
        );

        $this->add_control(
            'title_hlt',
            [
                'label' => __( 'Highlight Text', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Digital Marketing and Agency Template',
            ]
        );

        $this->add_control(
            'title',
            [
                'label' => __( 'Title', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Grow Your Business With Digital Marketing',
            ]
        );

        $this->add_control(
            'description',
            [
                'label' => __( 'Description', 'dme-elementor' ),
                'type' => Controls_Manager::TEXTAREA,
                'default' => 'Holisticly procrastinate mission-critical convergence with reliable customer service. Assertively underwhelm for impactful solutions.',
            ]
        );

        $this->add_control(
            'show_title',
            [
                'label' => __( 'Show Button', 'dme-elementor' ),
                'type' => Controls_Manager::SWITCHER,
                'default' => 'yes',
            ]
        );

        $this->add_control(
            'button_title',
            [
                'label' => __( 'Button Title', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Start Now',
                'condition' => [
                    'show_title' => 'yes'
                ]
            ]
        );

        $this->add_control(
            'button_url',
            [
                'label' => __( 'Button Url', 'dme-elementor' ),
                'type' => Controls_Manager::URL,
                'show_external' => true,
                'default' => [
                    'url' => '',
                ],
                'condition' => [
                    'show_title' => 'yes'
                ]
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'herothree_style',
            [
                'label' => __( 'Style', 'dme-elementor' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'button_color',
            [
                'label' => __( 'Button Color', 'dme-elementor' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .secondary-solid-btn' => 'background: {{VALUE}}; border: 1px solid {{VALUE}}',
                    '{{WRAPPER}} .secondary-solid-btn:hover' => 'background: transparent; color: {{VALUE}}',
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
        <section class="hero-equal-height ptb-70">
            <div class="hero-shape hero-three hero-shape-none-sm" style="background: url(<?php echo DME_ASSETS_URL . 'images/default/t5-hero-shape.png' ?>)"></div>
            <img src="<?php echo DME_ASSETS_URL . 'images/default/cta-2-path-shape.png' ?>" alt="group shape" class="img-fluid group-shape-1">
            <img src="<?php echo DME_ASSETS_URL . 'images/default/cta-2-circle-shape.png' ?>" alt="group shape" class="img-fluid group-shape-2">
            <img src="<?php echo DME_ASSETS_URL . 'images/default/cta-2-tringle-shape.png' ?>" alt="group shape" class="img-fluid group-shape-3">
            <img src="<?php echo DME_ASSETS_URL . 'images/default/cta-2-tringle-shape.png' ?>" alt="group shape" class="img-fluid group-shape-4">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-12 col-lg-6">
                        <div class="hero-slider-content text-black pt-5">
                            <?php if ( !empty($settings['title_hlt']) ) : ?>
                                <strong><?php echo $settings['title_hlt']; ?></strong>
                            <?php endif ?>
                            <h1 class="text-black mb-3"><?php echo $settings['title']; ?></h1>
                            <p class="lead"><?php echo $settings['description']; ?> </p>

                            <?php if ( $settings['show_title'] == 'yes' && $settings['button_title'] != '' ) : ?>
                                <div class="action-btns mt-3">
                                    <a href="<?php echo $settings['button_url']['url']; ?>" class="btn secondary-solid-btn"><?php echo $settings['button_title']; ?></a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-12 col-lg-6">
                        <div class="img-wrap">
                            <img src="<?php echo $settings['image']['url']; ?>" alt="hero" class="img-fluid custom-width">
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <?php
    }

}
