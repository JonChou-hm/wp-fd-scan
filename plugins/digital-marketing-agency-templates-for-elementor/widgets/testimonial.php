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
class DME_Testimonial extends Widget_Base {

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
        return 'dme-tst';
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
        return __( 'Testimonial', 'ai-elementor' );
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
            'tst_content',
            [
                'label' => __( 'Testimonial', 'ai-elementor' ),
            ]
        );

        $repeater = new \Elementor\Repeater();

        $repeater->add_control(
            'image',
            [
                'label' => __( 'Image', 'dme-elementor' ),
                'type' => Controls_Manager::MEDIA,
                'default' => [
                    'url' => DME_ASSETS_URL . 'images/default/client-1.jpg',
                ],
            ]
        );

        $repeater->add_control(
            'name',
            [
                'label' => __( 'Name', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => __( 'John Doe' , 'ai-elementor' ),
                'label_block' => true,
            ]
        );

        $repeater->add_control(
            'text',
            [
                'label' => __( 'Text', 'dme-elementor' ),
                'type' => Controls_Manager::TEXTAREA,
                'default' => 'Rapidiously develop user friendly growth strategies after extensive initiatives. Conveniently grow innovative benefits through fully tested deliverables. Rapidiously utilize focused platforms through end-to-end schemas.',
            ]
        );

        $this->add_control(
            'tst_items',
            [
                'label' => __( 'Items', 'ai-elementor' ),
                'type' => Controls_Manager::REPEATER,
                'fields' => $repeater->get_controls(),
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

        <div class="testimonial-content-wrap">
            <img src="<?php echo DME_ASSETS_URL . 'images/default/testimonial-arrow-top.png'; ?>" class="img-fluid testimonial-tb-shape shape-top"
                 alt="testimonial shape">
            <div class="owl-carousel owl-theme client-testimonial-1 custom-dot testimonial-shape">

            <?php foreach ( $settings['tst_items'] as $item ) : ?>

            <div class="item">
                <div class="testimonial-quote-wrap">
                    <div class="media author-info mb-3">
                        <div class="author-img mr-3">
                            <img src="<?php echo $item['image']['url'] ?>" alt="client" class="img-fluid">
                        </div>
                        <div class="media-body text-white">
                            <h5 class="mb-0 text-white"><?php echo $item['name']?></h5>
                        </div>
                        <span class="fas fa-quote-right icon-md text-white"></span>
                    </div>
                    <div class="client-say text-white">
                        <p><?php echo $item['text'] ?></p>
                    </div>
                </div>
            </div>

            <?php endforeach; ?>

            </div>
            <img src="<?php echo DME_ASSETS_URL . 'images/default/testimonial-arrow-bottom.png'; ?>" class="img-fluid testimonial-tb-shape shape-bottom"
                 alt="testimonial shape">
        </div>

        <?php
    }

}
