<?php

/**
 * This file is used to fetch the trip review form.
 */

namespace WTWE\Widgets\Single_Page_Trip_Guide_Lists;

use Elementor\Widget_Base;
use WTWE\Helper\WTWE_Helper;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Text_Stroke;
use Elementor\Group_Control_Text_Shadow;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Box_Shadow;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WTWE_Trip_Guide_Lists' ) ) {
	class WTWE_Trip_Guide_Lists extends Widget_Base {

		public function __construct( $data = array(), $args = array() ) {
			parent::__construct( $data, $args );
			$prefixed = defined( WP_DEBUG ) ? '.min' : '';
			wp_register_style( 'trip-guide-lists', plugins_url( 'assets/css/trip-guide-lists.css', WTWE_PLUGIN_FILE ), array() );
		}

		public function get_name() {
			return 'wp-travel-trip-guide-lists';
		}

		public function get_title() {
			return esc_html__( 'Trip Guide Lists', 'wt-widgets-elementor' );
		}

		public function get_icon() {
			return 'eicon-gallery-grid';
		}

		public function get_categories() {
			return array( 'wp-travel-single' );
		}

		/**
		 * Enqueue styles.
		 */
		public function get_style_depends() {
			return array( 'trip-guide-lists' );
		}

        protected function _register_controls() {
			$this->start_controls_section(
				'content_section',
				array(
					'label' => __( 'Content', 'wt-widgets-elementor' ),
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);

			$this->add_control(
				'column',
				array(
					'label'   => __( 'Columns', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'col-3',
					'options' => array(
						'col-1' => __( '1 Column', 'wt-widgets-elementor' ),
						'col-2' => __( '2 Columns', 'wt-widgets-elementor' ),
						'col-3' => __( '3 Columns', 'wt-widgets-elementor' ),
						'col-4' => __( '4 Columns', 'wt-widgets-elementor' ),
					)
				)
			);

			

			$this->add_control(
				'layout_type',
				array(
					'label'   => __( 'Layout Type', 'wt-widgets-elementor' ),
					'type'    => Controls_Manager::SELECT,
					'default' => 'default-layout',
					'options' => array(
						'default-layout' => __( 'Default Layout', 'wt-widgets-elementor' ),
                        'second-layout' => __( 'Second Layout', 'wt-widgets-elementor' ),
                        'third-layout' => __( 'Third Layout', 'wt-widgets-elementor' ),
                        'four-layout' => __( 'Four Layout', 'wt-widgets-elementor' ),
                        'five-layout' => __( 'Five Layout', 'wt-widgets-elementor' ),
						'custom-layout' => __( 'Custom Layout', 'wt-widgets-elementor' ),
						// Add more layout options as needed
					),
				)
			);

			$this->add_control(
				'template_id',
				array(
					'label'       => __( 'Elementor Template ID', 'wt-widgets-elementor' ),
					'type'        => Controls_Manager::TEXTAREA,
					'placeholder' => __( 'Enter Elementor template ID', 'wt-widgets-elementor' ),
					'condition'   => array(
						'layout_type' => 'custom-layout',
					),
					'description' => __( 'Enter the Elementor template ID.', 'wt-widgets-elementor' ),
				)
			);


			$this->end_controls_section();
		}

		protected function render() {

            $settings    = $this->get_settings_for_display();
            $layout_type = isset( $settings['layout_type'] ) ? $settings['layout_type'] : 'default-layout';

            

            /*
            * ---------------------------------------------------------
            * ELEMENTOR EDITOR PREVIEW
            * ---------------------------------------------------------
            */
            $is_editor = false;

            if ( class_exists( '\Elementor\Plugin' ) ) {
                $is_editor = \Elementor\Plugin::$instance->editor->is_edit_mode();
            }

            /*
            * ---------------------------------------------------------
            * DUMMY DATA FOR ELEMENTOR EDITOR
            * ---------------------------------------------------------
            */
            if ( $is_editor ) {

                $elementor_placeholder_image = plugins_url( 'assets/images/elementor-placeholder-image.png', WTWE_PLUGIN_FILE );

                $guides = array(

                    array(
                        'name'        => 'John Doe',
                        'url'         => '#',
                        'image'       => $elementor_placeholder_image,
                        'experience'  => '8 years',
                        'location'    => 'Kathmandu',
                        'language'    => 'English, Nepali',
                        'description' => 'Experienced trekking and travel guide.',
                        'rating'      => 5,
                        'facebook'    => '#',
                        'twitter'     => '#',
                        'instagram'   => '#',
                        'linkedin'    => '#',
                       
                    ),

                    array(
                        'name'        => 'Jane Smith',
                        'url'         => '#',
                        'image'       => $elementor_placeholder_image,
                        'experience'  => '5 years',
                        'location'    => 'Pokhara',
                        'language'    => 'English, Hindi',
                        'description' => 'Passionate guide specializing in mountain adventures.',
                        'rating'      => 4,
                        'facebook'    => '#',
                        'twitter'     => '#',
                        'instagram'   => '#',
                        'linkedin'    => '#',
                       
                    ),

                    array(
                        'name'        => 'Michael Brown',
                        'url'         => '#',
                        'image'       => $elementor_placeholder_image,
                        'experience'  => '10 years',
                        'location'    => 'Lalitpur',
                        'language'    => 'English, Nepali, French',
                        'description' => 'Professional trekking guide with extensive local knowledge.',
                        'rating'      => 5,
                        'facebook'    => '#',
                        'twitter'     => '#',
                        'instagram'   => '#',
                        'linkedin'    => '#',
                       
                    ),

                );

            } else {

                /*
                * -----------------------------------------------------
                * REAL WP TRAVEL PRO DATA
                * -----------------------------------------------------
                */

                $guides = array();

                if ( is_plugin_active( 'wp-travel-pro/wp-travel-pro.php' ) ) {

                    global $post;

                    $post_id = isset( $post->ID ) ? $post->ID : 0;

                    $guides_ids = get_post_meta(
                        $post_id,
                        'selected_guides',
                        true
                    );

                    /*
                    * Make sure selected_guides is an array.
                    */
                    if ( ! is_array( $guides_ids ) ) {
                        $guides_ids = array();
                    }

                    /*
                    * Get travel guide post IDs.
                    */
                    $trip_guides = array();

                    foreach ( $guides_ids as $user_id ) {

                        $user = get_user_by( 'id', $user_id );

                        if ( ! $user ) {
                            continue;
                        }

                        $nickname = get_user_meta(
                            $user->ID,
                            'nickname',
                            true
                        );

                        if ( empty( $nickname ) ) {
                            continue;
                        }

                        $guide_post = get_page_by_path(
                            $nickname,
                            OBJECT,
                            'travel-guide'
                        );

                        if ( $guide_post ) {
                            $trip_guides[] = $guide_post->ID;
                        }
                    }

                    /*
                    * Query travel guides.
                    */
                    if ( ! empty( $trip_guides ) ) {

                        $args = array(
                            'post_type'      => 'travel-guide',
                            'post__in'       => $trip_guides,
                            'orderby'        => 'post__in',
                            'posts_per_page' => -1,
                        );

                        $query = new \WP_Query( $args );

                        if ( $query->have_posts() ) {

                            while ( $query->have_posts() ) {

                                $query->the_post();

                                /*
                                * Get guide user.
                                */
                                $guide_user = get_user_by(
                                    'login',
                                    get_the_title()
                                );

                                if ( ! $guide_user ) {
                                    continue;
                                }

                                $guide_id = $guide_user->ID;

                                /*
                                * Basic information.
                                */
                                $guide_name     = $guide_user->user_nicename;
                                $guide_fullname = $guide_user->display_name;
                                $guide_url      = get_the_permalink();

                                /*
                                * Profile image.
                                */
                                $profile_picture = get_user_meta(
                                    $guide_id,
                                    'profile_picture',
                                    true
                                );

                                if (
                                    is_array( $profile_picture ) &&
                                    ! empty( $profile_picture['url'] )
                                ) {

                                    $guide_image = $profile_picture['url'];

                                } else {

                                    $guide_image = defined( 'WP_Travel_Travel_Guide_Core_URL' )
                                        ? WP_Travel_Travel_Guide_Core_URL . 'assets/wp-travel-placeholder.png'
                                        : '';
                                }

                                /*
                                * Experience.
                                */
                                $join_year = get_user_meta(
                                    $guide_id,
                                    'join_year',
                                    true
                                );

                                if ( ! empty( $join_year ) ) {

                                    $guide_experience = date( 'Y' ) - intval( $join_year );

                                    if ( $guide_experience > 0 ) {

                                        $guide_experience .= ' ' . __(
                                            'years',
                                            'wp-travel-pro'
                                        );

                                    } else {

                                        $guide_experience = __(
                                            'Less than a year',
                                            'wp-travel-pro'
                                        );
                                    }

                                } else {

                                    $guide_experience = __(
                                        'Less than a year',
                                        'wp-travel-pro'
                                    );
                                }

                                /*
                                * Location.
                                */
                                $guide_location = get_user_meta(
                                    $guide_id,
                                    'city',
                                    true
                                );

                                /*
                                * Language.
                                */
                                $guide_language = get_user_meta(
                                    $guide_id,
                                    'language',
                                    true
                                );

                                /*
                                * Description.
                                */
                                $guide_description = get_user_meta(
                                    $guide_id,
                                    'description',
                                    true
                                );

                                /*
                                * Rating.
                                */
                                $rating = array(
                                    'avg_rating'   => 0,
                                    'review_count' => 0,
                                );

                                $guide_posts = get_posts(
                                    array(
                                        'name'           => $guide_name,
                                        'post_type'      => 'travel-guide',
                                        'posts_per_page' => 1,
                                    )
                                );

                                if ( ! empty( $guide_posts ) ) {

                                    $rating_data = wp_travel_travel_guide_rating(
                                        $guide_posts[0]->ID
                                    );

                                    if ( is_array( $rating_data ) ) {
                                        $rating = wp_parse_args(
                                            $rating_data,
                                            $rating
                                        );
                                    }
                                }

                                /*
                                * Social links.
                                */
                                $facebook = get_user_meta(
                                    $guide_id,
                                    'facebook_link',
                                    true
                                );

                                $twitter = get_user_meta(
                                    $guide_id,
                                    'twitter_link',
                                    true
                                );

                                $instagram = get_user_meta(
                                    $guide_id,
                                    'instagram_link',
                                    true
                                );

                                $linkedin = get_user_meta(
                                    $guide_id,
                                    'linkedin_link',
                                    true
                                );

                                $tiktok = get_user_meta(
                                    $guide_id,
                                    'tiktok_link',
                                    true
                                );

                                $youtube = get_user_meta(
                                    $guide_id,
                                    'youtube_link',
                                    true
                                );

                                /*
                                * Add guide to common array.
                                */
                                $guides[] = array(

                                    'name'        => $guide_fullname,
                                    'url'         => $guide_url,
                                    'image'       => $guide_image,
                                    'experience'  => $guide_experience,
                                    'location'    => $guide_location,
                                    'language'    => $guide_language,
                                    'description' => $guide_description,

                                    'rating'      => floatval(
                                        $rating['avg_rating']
                                    ),

                                    'review_count' => intval(
                                        $rating['review_count']
                                    ),

                                    'facebook'    => $facebook,
                                    'twitter'     => $twitter,
                                    'instagram'   => $instagram,
                                    'linkedin'    => $linkedin,
                                    'tiktok'      => $tiktok,
                                    'youtube'     => $youtube,
                                );
                            }

                            wp_reset_postdata();
                        }
                    }
                }
            }

            /*
            * ---------------------------------------------------------
            * OUTPUT
            * ---------------------------------------------------------
            */

            ?>

            <div
                class="wptravel-tg-list-view-row grid-layout block <?php echo esc_attr( $settings['column'] ); ?>"
                id="list-grid"
            >

           
                <?php if ( 'custom-layout' === $layout_type ) : 
                    if ( $is_editor ) {

                        foreach ( $guides as $guide ) :
                            ?>
                                <div class="wptravel-tg-column design-custom">
                                    <?php 
                                        $template_id = absint( $settings['template_id'] );

                                        if ( $template_id ) {

                                            // Load Elementor template CSS.
                                            if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
                                                $css_file = new \Elementor\Core\Files\CSS\Post( $template_id );
                                                $css_file->enqueue();
                                            }

                                            // Render Elementor template with CSS.
                                            echo \Elementor\Plugin::instance()
                                                ->frontend
                                                ->get_builder_content_for_display( $template_id, true );
                                        }
                                    ?>
                                </div>
                            <?php       
                        endforeach;

                   }else{
                        $args = array(
                                'post_type'      => 'travel-guide',
                                'post__in'       => $trip_guides,
                                'orderby'        => 'post__in',
                                'posts_per_page' => -1,
                            );

                            $query = new \WP_Query( $args );

                            if ( $query->have_posts() ) {

                            while ( $query->have_posts() ) {

                            $query->the_post();
                            ?>
                                <div class="wptravel-tg-column design-custom">
                                    <?php 
                                        $template_id = absint( $settings['template_id'] );

                                        if ( $template_id ) {

                                            // Load Elementor template CSS.
                                            if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
                                                $css_file = new \Elementor\Core\Files\CSS\Post( $template_id );
                                                $css_file->enqueue();
                                            }

                                            // Render Elementor template with CSS.
                                            echo \Elementor\Plugin::instance()
                                                ->frontend
                                                ->get_builder_content_for_display( $template_id, true );
                                        }
                                    ?>
                                </div>
                            <?php                               
                            }

                            wp_reset_postdata();
                            
                        }
                   
                   }
                       
                    ?>
                    
                <?php endif; ?>
                
                <?php if ( ! empty( $guides ) ) : ?>

                    <?php foreach ( $guides as $guide ) : 


                            if ($layout_type == 'default-layout') :
   
                                include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/trip-guides/trip-guide-layout-one.php');
                            endif;

                            if ($layout_type == 'second-layout') :
   
                                include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/trip-guides/trip-guide-layout-two.php');
                            endif;

                            if ($layout_type == 'third-layout') :
   
                                include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/trip-guides/trip-guide-layout-three.php');
                            endif;

                            if ($layout_type == 'four-layout') :
   
                                include(WTWE_PLUGIN_PATH . '/inc/widgets/layouts/trip-guides/trip-guide-layout-four.php');
                            endif;

                    endforeach; ?>

                <?php else : ?>

                    <div class="wptravel-tg-no-guide">

                        <?php
                        echo esc_html__(
                            'No Guide Found..',
                            'wp-travel-pro'
                        );
                        ?>

                    </div>

                <?php endif; ?>

            </div>

            <?php
        }

	}
}
