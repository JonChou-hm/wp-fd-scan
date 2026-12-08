<?php
/**
 * Template for generating Heart [tableon_favourites_single_btn]
 * 
 * @see https://posts-table.com/shortcode/tableon_favourites_single_btn/
 * @version 1.0.0
 */
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
?>

<div class="tableon-my-facourites-single-container">
    <div class="tableon-favourites-heart-wrapper tableon-favourites-heart-wrapper-<?php echo intval($post_id) ?> <?php if ($selected): ?>tableon-favourites-active<?php endif; ?>" onclick="return tableon_favourites.toggle(this, <?php echo intval($post_id) ?>)">
        <div class="tableon-favourites-heart">
            <div class="tableon-favourites-tl"></div>
            <div class="tableon-favourites-tr"></div>
            <div class="tableon-favourites-bl"></div>
            <div class="tableon-favourites-br"></div>
        </div>
        <div class="tableon-favourites-ring"></div>
        <div class="tableon-favourites-circles"></div>
    </div>
    <br />
    <a href="javascript: tableon_favourites.click_action(<?php echo esc_attr(implode(', ', array_map(['TABLEON_HELPER', 'js_value'], [strval($popup_title), strval($help_title), esc_url_raw(strval($help_link)), strval($skin)]))) ?>); void(0);" class="tableon-my-facourites-single-btn"><?php echo esc_html(TABLEON_Vocabulary::get(esc_html__('My Favourites', 'posts-table-filterable'))) ?></a>

</div>
