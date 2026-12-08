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
class DME_Promo_Two extends Widget_Base {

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
        return 'dme-promotwo';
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
        return __( 'Promo 2', 'dme-elementor' );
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
            'promotwo_content',
            [
                'label' => __( 'Promo 2', 'dme-elementor' ),
            ]
        );

        $this->add_control(
            'icon',
            [
                'label' => __( 'Icon Image', 'dme-elementor' ),
                'type' => Controls_Manager::MEDIA,
                'default' => [
                    'url' => DME_ASSETS_URL . 'images/default/search-engine.png',
                ],
            ]
        );

        $this->add_control(
            'title_hlt',
            [
                'label' => __( 'Title Highlight', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Discuss with Users',
            ]
        );

        $this->add_control(
            'title',
            [
                'label' => __( 'Title', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Site Optimisation',
            ]
        );

        $this->add_control(
            'description',
            [
                'label' => __( 'Description', 'dme-elementor' ),
                'type' => Controls_Manager::TEXTAREA,
                'default' => 'What is business contents insurance? Business contents insurance is a type of business.',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'service_style',
            [
                'label' => __( 'Style', 'dme-elementor' ),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'color',
            [
                'label' => __( 'Color', 'dme-elementor' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dme-promo-color' => 'color: {{VALUE}}',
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
        <div class="promo-single-wrap p-5 text-center custom-shadow rounded">
            <div class="promo-icon mb-4">
                <img src="<?php echo $settings['icon']['url'] ?>" alt="promo" width="65">
            </div>
            <div class="promo-info">
                <?php if(!empty($settings['title_hlt'])) : ?>
                    <strong class="dme-promo-color color-secondary"><?php echo $settings['title_hlt']; ?></strong>
                <?php endif; ?>
                <h4><?php echo $settings['title']; ?></h4>
                <p><?php echo $settings['description']; ?></p>
            </div>
        </div>

        <?php
    }

}
