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
class DME_Pricing extends Widget_Base {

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
        return 'dme-pricing';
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
        return __( 'Pricing', 'dme-elementor' );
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
            'pricing_content',
            [
                'label' => __( 'Pricing Content', 'dme-elementor' ),
            ]
        );

        $this->add_control(
            'icon',
            [
                'label' => __( 'Icon Image', 'dme-elementor' ),
                'type' => Controls_Manager::MEDIA,
                'default' => [
                    'url' => DME_ASSETS_URL . 'images/default/priching-img-1.png',
                ],
            ]
        );

        $this->add_control(
            'price',
            [
                'label' => __( 'Price', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => '$19<span>.99 /M</span>',
            ]
        );

        $this->add_control(
            'name',
            [
                'label' => __( 'Price Name', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Standard',
            ]
        );

        $this->add_control(
            'features',
            [
                'label' => __( 'Description', 'dme-elementor' ),
                'type' => Controls_Manager::WYSIWYG,
                'default' => '<ul class="list-unstyled mb-4 pricing-feature-list">
                    <li><span>Track 15</span> Keywords with our tool</li>
                    <li><span>50</span> Page Analysis</li>
                    <li><span>50</span> Crawl Pages with our crawl</li>
                    <li><span>1</span> Project to optimize site</li>
                    <li>24/7 Phone Support</li>
                </ul>',
            ]
        );

        $this->add_control(
            'button_text',
            [
                'label' => __( 'Button Text', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Purchase Now',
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
            ]
        );

        $this->add_control(
            'btn_active',
            [
                'label' => __( 'Highlight Button', 'dme-elementor' ),
                'type' => Controls_Manager::SWITCHER,
                'default' => 'no',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'pricing_style',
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
                    '{{WRAPPER}} .pricing-header .price' => 'color: {{VALUE}}',
                    '{{WRAPPER}} .outline-btn' => 'color: {{VALUE}}; border: 1px solid {{VALUE}}',
                    '{{WRAPPER}} .dme-purchase-btn' => 'background-color: {{VALUE}}; border: 1px solid {{VALUE}}',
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
        <div class="card text-center single-pricing-pack">
            <div class="price-img pt-5">
                <img src="<?php echo $settings['icon']['url']; ?>" alt="price" width="120" class="img-fluid">
            </div>
            <div class="card-header py-4 border-0 pricing-header">
                <div class="price text-center mb-0 monthly-price"><?php echo $settings['price']; ?></div>
            </div>
            <div class="price-name">
                <h5 class="mb-0"><?php echo $settings['name']; ?></h5>
            </div>
            <div class="card-body">
                <?php echo $settings['features']; ?>
            <?php if ( $settings['btn_active'] == 'yes') : ?>
                <a href="<?php echo $settings['button_url']['url'] ?>" class="btn dme-purchase-btn primary-solid-btn mb-3" target="_blank"><?php echo $settings['button_text']; ?></a>
            <?php else: ?>
                <a href="<?php echo $settings['button_url']['url'] ?>" class="btn outline-btn mb-3" target="_blank"><?php echo $settings['button_text']; ?></a>
            <?php endif; ?>

            </div>
        </div>

        <?php
    }

}
