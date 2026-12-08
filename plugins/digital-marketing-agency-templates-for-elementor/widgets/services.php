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
class DME_Services extends Widget_Base {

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
        return 'dme-service';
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
        return __( 'Service', 'ai-elementor' );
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
            'service_content',
            [
                'label' => __( 'Service', 'ai-elementor' ),
            ]
        );

        $this->add_control(
            'icon',
            [
                'label' => __( 'Icon', 'dme-elementor' ),
                'type' => Controls_Manager::ICONS,
                'default' => [
                    'value' => 'fa fa-bullhorn',
                    'library' => 'solid',
                ],
            ]
        );

        $this->add_control(
            'title',
            [
                'label' => __( 'Title', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Digital Marketing',
            ]
        );

        $this->add_control(
            'description',
            [
                'label' => __( 'Description', 'dme-elementor' ),
                'type' => Controls_Manager::TEXTAREA,
                'default' => 'Progressively empower business "outside the box" thinking with resource-leveling partnerships.',
            ]
        );

        $this->add_control(
            'show_button',
            [
                'label' => __( 'Show Button', 'dme-elementor' ),
                'type' => Controls_Manager::SWITCHER,
                'default' => 'yes',
            ]
        );

        $this->add_control(
            'button_text',
            [
                'label' => __( 'Button Text', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Read more',
                'condition' => [
                    'show_button' => 'yes'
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
                    'show_button' => 'yes'
                ]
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
            'text_color',
            [
                'label' => __( 'Text Color', 'dme-elementor' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .services-single h5' => 'color: {{VALUE}}',
                    '{{WRAPPER}} .services-single p' => 'color: {{VALUE}}',
                    '{{WRAPPER}} .detail-link' => 'color: {{VALUE}}',
                ],
            ]
        );

        $this->add_control(
            'icon_color',
            [
                'label' => __( 'Icon Color', 'dme-elementor' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .icon-lg' => 'color: {{VALUE}}',
                    '{{WRAPPER}} a.detail-link span' => 'color: {{VALUE}}',
                ],
            ]
        );

        $this->add_control(
            'bg_color',
            [
                'label' => __( 'Background Color', 'dme-elementor' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dme-bg' => 'background: {{VALUE}}',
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

        <div class="services-single text-center p-5 my-md-3 my-lg-3 my-sm-0 dme-bg rounded">
            <span class="icon-lg color-secondary d-block mb-4"><?php \Elementor\Icons_Manager::render_icon( $settings['icon'], [ 'aria-hidden' => 'true' ] ); ?></span>
            <h5 class="mb-2"><?php echo $settings['title'] ?></h5>
            <p class="mb-0"><?php echo $settings['description'] ?></p>
            <?php if ( $settings['show_button'] == 'yes' && $settings['button_text'] != '' ) : ?>
            <a href="<?php echo $settings['button_url']['url'] ?>" target="_blank" class="detail-link mt-4"><?php echo $settings['button_text'] ?><span
                    class="ti-arrow-right"></span></a>
            <?php endif; ?>
        </div>

        <?php
    }

}
