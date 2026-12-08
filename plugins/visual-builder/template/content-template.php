<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
get_header();?>
<?php do_action( 'vb_wrapper_before' );?>
<div id="vb-wrapper-main">

	<?php do_action( 'vb_section_before');?>
    <section class="vb-element-section vb-el-wrapper">
        <div class="vb-container">
        
		<?php do_action( 'vb_content_before');?>
          <div class="vb-content vb-main">
                 
                      
             <div class="vb-element-column vb-el-column-main">
            <div class="vb-container">
            
				<?php do_action( 'vb_main_before');?>
              	<?php vb_theme_page();?>        

				<?php do_action( 'vb_main_after');?>
                
            </div>
            </div>
                                  
        </div>
		<?php do_action( 'vb_content_after');?>
        

        </div>
    </section>
	<?php do_action( 'vb_section_after');?>
    

</div>
<?php do_action( 'vb_wrapper_after' );?>
<?php get_footer();?>
