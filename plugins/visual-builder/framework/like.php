<?php


add_action('wp_ajax_vb_post_like', 'vb_post_like_callback');
add_action('wp_ajax_nopriv_vb_post_like', 'vb_post_like_callback');
function vb_post_like_callback() {
	$post_id = !empty($_POST['post_id'])?sanitize_text_field(wp_unslash($_POST['post_id'])):'';
    
	if ( !isset($_POST['_wpnonce']) ) {
	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'vb_nonce') ) {
			return;  
	}
	}
    
	$current_likes = get_post_meta($post_id, 'post_likes', true);
    $current_likes = $current_likes ? $current_likes : 0;
    
     $cookie_name = 'vb_post_liked_' . $post_id;
    
    if (!empty($_COOKIE[$cookie_name])) {
         $new_likes = $current_likes - 1;
        update_post_meta($post_id, 'post_likes', $new_likes);
        setcookie($cookie_name, '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN);
        $liked_status = 'unliked';
    } else {
         $new_likes = $current_likes + 1;
        update_post_meta($post_id, 'post_likes', $new_likes);
        setcookie($cookie_name, '1', time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);
        $liked_status = 'liked';
    }
    
    wp_send_json_success(array(
        'new_count' => $new_likes,
        'status' => $liked_status
    ));
}
/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	Post Show Likes
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
if( ! function_exists( 'vb_post_likes_column' ) ) {
function vb_post_likes_column($columns) {
    $columns['post_likes'] = __('Likes','visual-builder');
    return $columns;
}
add_filter('manage_vb_story_posts_columns', 'vb_post_likes_column');
}
/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	Post Show Likes Column
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
if( ! function_exists( 'vb_post_show_likes_column' ) ) {
function vb_post_show_likes_column($column, $post_id) {
    if ($column == 'post_likes') {
        $likes = get_post_meta($post_id, 'post_likes', true);
        echo $likes ? $likes : 0;
    }
}
add_action('manage_vb_story_posts_custom_column', 'vb_post_show_likes_column', 10, 2);
}