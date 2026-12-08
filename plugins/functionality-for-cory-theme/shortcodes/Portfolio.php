<?php

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	die( 'Direct script access denied.' );
}

class cory_portfolio extends cory_main {

	function __construct() {
        self::add_new_shortcode( 'fastwp_cory_portfolio', array( __CLASS__, 'shortcode' ) );
	}

    public static function get_categories( $before = '', $after = '', $separator = ' / ' ) {
        $terms = get_the_terms( get_the_ID(), 'portfolio-category' );

        if( !isset( $terms->errors ) && !empty( $terms ) ) {
            $markup = $before;
            $items = array();

            foreach( $terms as $term ) {
                $items[] = $term->name;
            }
            $markup .= implode( $separator, $items );
            $markup .= $after;

            return $markup;
        }
        return array();  
    }

	public static function shortcode( $atts = array(), $content = '' ) {
        extract( shortcode_atts( array(
            'type'          => 3,
            'posts'         => array(),
            'extra_class'   => ''
        ), $atts ) );

        $class = array();

        $query_options = array(
                                'post_type'         => 'fwp_portfolio',
                                'posts_per_page'    => -1
                            );

        if( !empty( $posts ) ) {
            $query_options['post__in'] = $posts;
        }

        $loop = new \WP_Query( $query_options );

        if( $loop->have_posts() ) {

            if( !empty( $extra_class ) ) {
                $class[] = esc_attr( $extra_class );
            }

            $type = in_array( (int) $type, array( 2, 3 ) ) ? $type : 4;

            $markup = '<div class="gallery' . ( !empty( $class ) ? ' ' . implode( ' ', $class ) : '' ) . '" data-cols="' . $type . '" data-margin="30"' . ( $type == 4 ? ' data-height="1"' : '' ) . '>';

            while ( $loop->have_posts() ) {
                $loop->the_post();

                $large_image_url = wp_get_attachment_image_src( get_post_thumbnail_id(), 'large' );

                if( $type == 4 ) {

                    $item_class = array();

                    if( (boolean) get_post_meta( get_the_ID(), 'portfolio_item_tall', true ) ) {
                        $item_class[] = 'h2';
                    }

                    if( (boolean) get_post_meta( get_the_ID(), 'portfolio_item_wide', true ) ) {
                        $item_class[] = 'w2';
                    }

                    $markup .= '<div class="entry' . ( !empty( $item_class ) ? ' ' . implode( ' ', $item_class ) : '' ) . ' work-entry">
    					<a href="' . get_the_permalink() . '">
    						<div class="entry--content imageBG" data-img="' . $large_image_url[0] . '"></div>
    					</a>
				    </div>';

                } else {

                    $markup .= '<div class="entry work-entry">
        					<div class="reveal reveal-in">
        						<div class="thumb">
        							<a href="' . get_the_permalink() . '">
        								<img src="' . $large_image_url[0] . '" alt="" />
        							</a>
        						</div>
        						<div class="desc">
        							<div class="title"><a href="' . get_the_permalink() . '">' . get_the_title() . '</a></div>
        							' . self::get_categories( '<div class="cat">', '</div>' ) . '
        						</div>
        					</div>
        				</div>';

                }

            }

            $markup .= '</div>';

            return $markup;

        }
    }

}

?>