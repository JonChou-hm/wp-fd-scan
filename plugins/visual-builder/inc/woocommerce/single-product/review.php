<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Woocommerce Comments Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_woocommerce_comments_preview' ) ) {
function vb_woocommerce_comments_preview( $data=array() ) {
if ( function_exists( "is_woocommerce" ) ) {
	
	global $user_ID;
	 
 	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
 	$time_format = vb_empty($data,'time_format',vb_element_default('comments_time_format'));
 	?>

	<div  <?php comment_class('vb-comment'); ?> >
 			<div class="vb-comment-details ">
            	<?php if(!empty(get_avatar( $user_ID))){?>
				<div class="vb-avatar"><?php echo get_avatar( $user_ID, 70 ); ?></div>
                <?php }?>
                    <div class="vb-comment-heading">
                          <div class="vb-tl-comment-author">
                            <?php echo wp_kses(get_the_author_meta( 'display_name' , $user_ID ),vb_kses());  ?> 
                         </div>
                        
                        <?php if($time_position!=='none'){?>
                        <div class="vb-txt-comment-date">
                            <a><?php 
                                if(  $time_format == 'time_format'  ){	 
									printf( 
										'%1$s '.esc_html(vb_translate_default('at')).' %2$s', 
										wp_kses(wp_date( get_option( 'date_format' ) ),vb_kses()), 
										wp_kses(wp_date( get_option( 'time_format' ) ),vb_kses()) 
									);
								}elseif(  $time_format == 'time_ago'  ){	 
                                  echo wp_kses(vb_number_replace(vb_elapsed_string( strtotime('-10 hours'))),vb_kses()) ;
                               }
                                ?></a>
                         </div>
                         <?php }?>
                    
                     	
                    </div>
           		   <div class="vb-txt-comment-meta">
                       <div class="vb-rating">
							<?php echo  wp_kses(wc_get_rating_html(3,5),vb_kses());?>
                        </div>
					</div>
                    
				</div>
                <div class="vb-txt-comment-content">
                   <?php esc_html_e('Lorem Ipsum is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry’s standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book. It has survived','visual-builder');?>
 
                </div>
                
				<div class="vb-btn-reply"><a><?php esc_html_e('Reply','visual-builder');?></a></div>
 
		</div>


<?php 
}
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Woocommerce Comments
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_comments' ) ) {
function vb_woocommerce_comments( $comment, $args, $depth,$data ) {
if ( function_exists( "is_woocommerce" ) ) {

	$GLOBALS['comment'] = $comment;
	$time_format = vb_empty($data,'time_format',vb_element_default('comments_time_format'));
 	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
	$GLOBALS['comment'] = $comment;
	?>
	<li id="comment-<?php comment_ID(); ?>" class="vb-comment-item vb-aw">
		<div  <?php comment_class('vb-comment'); ?> >

			<div class="vb-comment-details ">
            
            	<?php if(!empty(get_avatar( $comment))){?>
				<div class="vb-avatar"><?php echo get_avatar( $comment, 70 ); ?></div>
                <?php } ?>
                
                <?php 
				remove_action('woocommerce_review_before','woocommerce_review_display_gravatar');
				do_action( 'woocommerce_review_before', $comment );
				?>
                 
                 
                <div class="vb-comment-heading">
                
					 
					<div class="vb-tl-comment-author">
						<?php echo get_comment_author_link(); ?> 
					</div>
					<?php if($time_position!=='none'){?>
					<div class="vb-txt-comment-date">
                             
						<a href="<?php echo esc_url( get_comment_link( $comment->comment_ID ) ); ?>">
							<?php 
							if(  $time_format == 'time_format'  ){	 
                                 printf( '%1$s '.esc_html(vb_translate_default('at')).' %2$s', wp_kses(get_comment_date(),vb_kses()),  wp_kses(get_comment_time(),vb_kses()) ); 
							}elseif(  $time_format == 'time_ago'  ){	 
                                  echo wp_kses(vb_number_replace(vb_elapsed_string( strtotime("{$comment->comment_date_gmt} GMT"))),vb_kses()) ;
                            }
                            ?>
                         </a><?php edit_comment_link(  '('.vb_translate_default('edit').')', ' ' ); ?>
					</div>
                         <?php }?>
                      
				</div>
                     <div class="vb-txt-comment-meta">
						<?php
							// 
						vb_product_review_rating();
						remove_action('woocommerce_review_before_comment_meta','woocommerce_review_display_rating');
						do_action( 'woocommerce_review_before_comment_meta', $comment );
						remove_action('woocommerce_review_meta','woocommerce_review_display_meta');
 						do_action( 'woocommerce_review_meta', $comment ); 
                    	 do_action( 'woocommerce_review_after_comment_meta', $comment ); ?>
                          
					</div>
                         
				</div>
                <div class="vb-txt-comment-content ">
                    <?php if ( $comment->comment_approved == '0' ) : ?>
                        <em class="vb-comment-awaiting-moderation"><?php echo esc_html( vb_translate_default('yourcomment')); ?></em>
                        <br />
                    <?php endif; ?>
                        
                    <?php comment_text(); 
					remove_action('woocommerce_review_comment_text','woocommerce_review_display_comment_text');
 					do_action( 'woocommerce_review_comment_text', $comment );
 					do_action( 'woocommerce_review_after_comment_text', $comment );
					?>
 
                 </div>
                
				<div class="vb-btn-reply"><?php comment_reply_link( array_merge( $args, array( 'depth' => $depth, 'max_depth' => $args['max_depth'] ) ) ); ?></div>

		</div>
<?php		 
} 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Product Review Rating 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists( "vb_product_review_rating" ) ) {
function vb_product_review_rating() {
if ( function_exists( "is_woocommerce" ) ) {

	if ( post_type_supports( 'product', 'comments' ) ) {
		global $comment;
		
		$rating = intval( get_comment_meta( $comment->comment_ID, 'rating', true ) );
		if ( $rating && wc_review_ratings_enabled() ) {
			echo '<div class="vb-rating">';
			echo wp_kses_post(wc_get_rating_html( $rating ));
			echo '</div>';
		}

	}
}
}
}