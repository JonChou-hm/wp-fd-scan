<?php
/**
 * Template for generating Heart
 * 
 * @version 1.0.0
 */
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
?>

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

<a href="javascript: void(0);" data-key="favourites" class="tableon-favourites-btn"><?php echo esc_html(TABLEON_Vocabulary::get(esc_html__('My Favourites', 'posts-table-filterable'))) ?></a><br />