<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<div class="tumaz-direct-container">


<div class='wrap'>
    <div class="">
    	<div class="tablenav top"> 
				<div class="alignleft bulkactions">
			<label for="bulk-action-selector-top" class="screen-reader-text">Select bulk action</label>

            <select name="bulk_action">
<option value="">Bulk Actions</option>
<option value="mark_confirmed">Change status to confirmed</option>
<option value="mark_pending">Change status to pending</option>
<option value="mark_cancelled">Change status to cancelled</option>
<option value="mark_test">Change status to test</option>
<option value="trash">Move to Trash</option>
</select>
<input type="submit" class="button action" name="digages_desktop_form_submitted" value="Apply"> 


		</div>

        
			<div class="alignleft"> 
    <select name="year" id="filter-year" class="digages_dp_date_filter" >
                <option value=" ">All dates</option>
             </select> 
 <input type="text" id="search-box" class="wc-customer-search setd" placeholder="Filter by customer">
      
        <button id="filter-button" class="button">Filter</button>
       </div>
       
       

       <div class='tablenav-pages'>

<span class="displaying-num">items <?php echo wp_kses_post(digages_get_status_link('any', $current_status, $all_entries_count, ''));?></span>

<span class='pagination-links'>
    <?php if ($current_page > 1) : ?>

        <a href="<?php echo esc_url(add_query_arg('paged', $current_page - 1)); ?>">
            <span class="tablenav-pages-navspan button" aria-hidden="true">&lsaquo;</span>
        </a>
        <a href="<?php echo esc_url(add_query_arg('paged', 1)); ?>">
            <span class="tablenav-pages-navspan button" aria-hidden="true">&laquo;</span>
        </a>
    <?php else : ?> 
            <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span> 
            
            <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span>
            
    <?php endif; ?>

    <?php echo esc_html($current_page); ?> of <?php echo esc_html($total_pages); ?>

    <?php if ($current_page < $total_pages) : ?>

        <a href="<?php echo esc_url(add_query_arg('paged', $current_page + 1)); ?>">
            <span class="next-page button" aria-hidden="true">&rsaquo;</span>
        </a>
        <a href="<?php echo esc_url(add_query_arg('paged', $total_pages)); ?>">
            <span class="last-page button" aria-hidden="true">&raquo;</span>
        </a>
    <?php else : ?> 
            <span class="next-page button disabled" aria-hidden="true">&rsaquo;</span> 

            <span class="last-page button disabled" aria-hidden="true">&raquo;</span> 
    <?php endif; ?>
</span>

</div>



		<br class="clear" />
		<br class="clear" />
	</div>
<br/>
    </div>
    </div>