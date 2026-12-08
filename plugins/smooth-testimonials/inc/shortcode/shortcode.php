<?php
  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }
  

function stsm_generate_group_shortcode( $post_id ) {
  // Check if it's the 'stsm-group' post type
  if ( get_post_type( $post_id ) !== 'stsm-group' ) {
      return;
  }

  // Prevent infinite loop during post save
  if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
      return;
  }

  // Check user capabilities
  if ( ! current_user_can( 'edit_post', $post_id ) ) {
      return;
  }

  // Generate the shortcode
  $shortcode = '[stsm_testimonial id="' . $post_id . '"]';

  // Save the shortcode as post meta
  update_post_meta( $post_id, '_stsm_group_shortcode', $shortcode );
}
add_action( 'save_post', 'stsm_generate_group_shortcode' );



// Custom column for Group
function stsm_add_shortcode_column( $columns ) {
    $new_col = array();
    foreach( $columns as $key => $value ) {
        $new_col[$key] = $value;
        if( 'title' === $key ) {
            $new_col['shortcode'] = __( 'Shortcode', 'smooth-testimonials' );
        }
    }
    return $new_col;
}
add_action( 'manage_stsm-group_posts_columns', 'stsm_add_shortcode_column' );

function stsm_display_shortcode_column($column, $post_id) {
    if( 'shortcode' === $column ) {
        $shortcode = get_post_meta( $post_id, '_stsm_group_shortcode', true );

        if( $shortcode ) {
            echo '<input type="text" value="' . esc_attr( $shortcode ) . '" readonly style="width: 100%; border: none; background: transparent; cursor: pointer;" onclick="this.select(); document.execCommand(\'copy\');" title="' . esc_attr__( 'Click to copy', 'smooth-testimonials' ) . '">';
        }
    }
}
add_action( 'manage_stsm-group_posts_custom_column', 'stsm_display_shortcode_column', 10, 2 );


?>