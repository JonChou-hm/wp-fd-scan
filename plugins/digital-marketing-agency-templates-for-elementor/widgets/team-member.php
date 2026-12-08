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
class DME_Team extends Widget_Base {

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
        return 'dme-team';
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
        return __( 'Team Member', 'ai-elementor' );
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
            'team_content',
            [
                'label' => __( 'Team Member', 'ai-elementor' ),
            ]
        );

        $this->add_control(
            'image',
            [
                'label' => __( 'Image', 'plugin-domain' ),
                'type' => Controls_Manager::MEDIA,
                'default' => [
                    'url' => \Elementor\Utils::get_placeholder_image_src(),
                ],
            ]
        );

        $this->add_control(
            'name',
            [
                'label' => __( 'Name', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => __( 'Andy Crishen' , 'ai-elementor' ),
            ]
        );

        $this->add_control(
            'designation',
            [
                'label' => __( 'Designation', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
                'default' => __( 'Company CEO' , 'ai-elementor' ),
            ]
        );

        $this->add_control(
            'description',
            [
                'label' => __( 'Description', 'ai-elementor' ),
                'type' => Controls_Manager::TEXTAREA,
            ]
        );

        $this->add_control(
            'fb_url',
            [
                'label' => __( 'Facebook Url', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
            ]
        );

        $this->add_control(
            'twitter_url',
            [
                'label' => __( 'Twitter Url', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
            ]
        );

        $this->add_control(
            'linkedin_url',
            [
                'label' => __( 'Linkedin Url', 'ai-elementor' ),
                'type' => Controls_Manager::TEXT,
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
            'bg_color',
            [
                'label' => __( 'Background Color', 'dme-elementor' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .staff-member .overlay' => 'background: {{VALUE}}',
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

        <div class="staff-member my-md-3 my-lg-3 my-sm-0">
            <div class="card text-center">
                <img src="<?php echo $settings['image']['url'] ?>" alt="team image" width="120" class="img-fluid m-auto pt-4">
                <div class="card-body">
                    <h5 class="teacher mb-0"><?php echo $settings['name'] ?></h5>
                    <span><?php echo $settings['designation'] ?></span>

                    <?php if (!empty($settings['description'])) : ?>
                        <p class="teacher-quote pt-3"><?php echo $settings['description'] ?></p>
                    <?php endif; ?>

                    <ul class="list-inline pt-2 social">
                        <?php if(!empty($settings['fb_url'])) : ?>
                            <li class="list-inline-item"><a href="<?php echo $settings['fb_url'] ?>" target="_blank"><span
                                            class="ti-facebook"></span></a></li>
                        <?php endif; ?>

                        <?php if(!empty($settings['twitter_url'])) : ?>
                            <li class="list-inline-item"><a href="<?php echo $settings['twitter_url'] ?>" target="_blank"><span
                                            class="ti-twitter"></span></a></li>
                        <?php endif; ?>

                        <?php if(!empty($settings['linkedin_url'])) : ?>
                            <li class="list-inline-item"><a href="<?php echo $settings['linkedin_url'] ?>" target="_blank"><span
                                            class="ti-linkedin"></span></a></li>
                        <?php endif; ?>

                    </ul>
                </div>
            </div>
            <div class="overlay d-flex align-items-center justify-content-center">
                <div class="overlay-inner">
                    <?php if (!empty($settings['description'])) : ?>
                        <p class="teacher-quote"><?php echo $settings['description'] ?></p>
                    <?php endif; ?>
                        <a href="#" class="teacher-name">
                        <h5 class="mb-0 teacher text-white"><?php echo $settings['name'] ?></h5></a>
                    <span class="teacher-field text-white"><?php echo $settings['designation'] ?></span>
                    <ul class="list-inline py-4 social">

                        <?php if(!empty($settings['fb_url'])) : ?>
                            <li class="list-inline-item"><a href="<?php echo $settings['fb_url'] ?>" target="_blank"><span
                                            class="ti-facebook"></span></a></li>
                        <?php endif; ?>

                        <?php if(!empty($settings['twitter_url'])) : ?>
                            <li class="list-inline-item"><a href="<?php echo $settings['twitter_url'] ?>" target="_blank"><span
                                            class="ti-twitter"></span></a></li>
                        <?php endif; ?>

                        <?php if(!empty($settings['linkedin_url'])) : ?>
                            <li class="list-inline-item"><a href="<?php echo $settings['linkedin_url'] ?>" target="_blank"><span
                                            class="ti-linkedin"></span></a></li>
                        <?php endif; ?>

                    </ul>
                </div>
            </div>
        </div>

        <?php
    }

}
