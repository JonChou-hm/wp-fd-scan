<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<div class="tumaz-direct-container">


<div class='wrap'>
    <div class="">
    	<div class="tablenav top">  
        
 
       
<div class='tablenav-pages'>
   
<span class="displaying-num"><?php echo esc_html($total_records); ?> items</span>

<span class='pagination-links'>
    <?php if ($current_page > 1) : ?>

        <a href="<?php echo esc_url(add_query_arg('paged', $current_page - 1)); ?>">
            <span class="tablenav-pages-navspan button digagespagea" aria-hidden="true">&lsaquo;</span>
        </a>
        <a href="<?php echo esc_url(add_query_arg('paged', 1)); ?>">
            <span class="tablenav-pages-navspan button digagespagea" aria-hidden="true">&laquo;</span>
        </a>
    <?php else : ?>
        <a href="<?php echo esc_url(add_query_arg('paged', $current_page - 1)); ?>">
            <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span>
        </a>
        <a href="<?php echo esc_url(add_query_arg('paged', 1)); ?>">
            <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span>
        </a>
    <?php endif; ?>
 
    <?php echo esc_html($current_page); ?> of <?php $total_pages = ceil($total_records / $items_per_page);?><?php echo esc_html($total_pages); ?>


    <?php if ($current_page < $total_pages) : ?>

        <a href="<?php echo esc_url(add_query_arg('paged', $current_page + 1)); ?>">
            <span class="next-page button digagespagea" aria-hidden="true">&rsaquo;</span>
        </a>
        <a href="<?php echo esc_url(add_query_arg('paged', $total_pages)); ?>">
            <span class="last-page button digagespagea" aria-hidden="true">&raquo;</span>
        </a>
    <?php else : ?>

        <a href="<?php echo esc_url(add_query_arg('paged', $current_page + 1)); ?>">
            <span class="next-page button disabled" aria-hidden="true">&rsaquo;</span>
        </a>

        <a href="<?php echo esc_url(add_query_arg('paged', $total_pages)); ?>">
            <span class="last-page button disabled" aria-hidden="true">&raquo;</span>
        </a>
    <?php endif; ?>
</span>

    </div>
    

		<br class="clear" />
		<br class="clear" />
	</div>
<br/>
    </div>
    </div>