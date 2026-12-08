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
class DME_CTA extends Widget_Base {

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
        return 'dme-cta';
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
        return __( 'Call To Action', 'dme-elementor' );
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
            'cta_content',
            [
                'label' => __( 'Call To Action', 'dme-elementor' ),
            ]
        );

        $this->add_control(
            'image',
            [
                'label' => __( 'Choose Image', 'plugin-domain' ),
                'type' => Controls_Manager::MEDIA,
                'default' => [
                    'url' => \Elementor\Utils::get_placeholder_image_src(),
                ],
            ]
        );

        $this->add_control(
            'video_url',
            [
                'label' => __( 'Video Url', 'dme-elementor' ),
                'type' => Controls_Manager::TEXT,
            ]
        );

        $this->add_control(
            'title',
            [
                'label' => __( 'Title', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => 'Best Consulting Every Business',
            ]
        );

        $this->add_control(
            'description',
            [
                'label' => __( 'Description', 'dme-elementor' ),
                'type' => Controls_Manager::TEXTAREA,
                'default' => 'Interactively evisculate performance based ROI whereas premier mindshare. Dramatically matrix real-time convergence rather than empowered manufactured products.',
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
                'default' => 'Start Now',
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
        <section class="call-to-action-video">
            <div class="row m-0">
                <div class="col-lg-6 col-md-12 p-0">
                    <div class="free-trial-image text-center">
                        <img src="<?php echo $settings['image']['url']; ?>" alt="image" class="img-fluid">

                        <?php if ( !empty($settings['video_url']) ) : ?>
                            <a href="<?php echo $settings['video_url']; ?>"
                                class="popup-youtube video-play-icon white-bip shadow"><span class="ti-control-play"></span> </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-lg-6 col-md-12 p-0">
                    <div class="free-trial-content text-white">
                        <h2 class="text-white mb-3"><?php echo $settings['title']; ?></h2>
                        <p><?php echo $settings['description']; ?></p>
                        <?php if ( $settings['show_button'] == 'yes' && $settings['button_text'] != '' ) : ?>
                        <a href="<?php echo $settings['button_url']['url'] ?>" class="btn primary-solid-btn mt-3"><?php echo $settings['button_text'] ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <?php
    }

}
