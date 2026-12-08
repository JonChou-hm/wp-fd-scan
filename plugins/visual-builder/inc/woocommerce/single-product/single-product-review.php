<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Woocommerce Product Reviews Tab Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if( ! function_exists( 'vb_woocommerce_product_reviews_tab_preview' ) ) {
 function vb_woocommerce_product_reviews_tab_preview( $data=array() ) {
if ( function_exists( "is_woocommerce" ) ) {
	$count = 3;
	$reviews_format=vb_empty($data,'reviews_format');
	if(!empty($reviews_format)){
		$no_reviews=vb_empty($data,'no_reviews',vb_translate_default('no_reviews'));
		$one_review=vb_empty($data,'one_review',vb_translate_default('one_review'));
		$reviews=vb_empty($data,'reviews',vb_translate_default('reviews'));
		$reviews_off=vb_empty($data,'reviews_off',vb_translate_default('reviews_off'));
	}else{
		$no_reviews=vb_translate_default('no_reviews');
		$one_review=vb_translate_default('one_review');
		$reviews=vb_translate_default('reviews');	
		$reviews_off=vb_translate_default('reviews_off');	
	} 
	$data['tbox_text']=$one_review;
	$data['tbox_icon_type']=vb_isset($data,'tbox_icon_type',vb_element_default('comments_icon_type')); 
	$data['tbox_icon']=vb_isset($data,'tbox_icon',vb_element_default('comments_icon')); 
 	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
	$reviews_title_html_tag=vb_empty($data,'reviews_title_html_tag','h4');
	
	?>
	<div id="reviews" class="woocommerce-Reviews vb-comments ">
		<div id="comments" class="vb-comments-box vb-comments-area <?php echo esc_attr(vb_box_class($data,'comments').' vb-comments-time-'.esc_attr($time_position));?>">
		
			<?php 
			if(vb_empty($data,'reviews_title')){
				echo '<div class="vb-comments-title-wrap"><'.wp_kses($reviews_title_html_tag,vb_kses()).' class="vb-tl-comments-title">'.wp_kses($one_review,vb_kses()).'</'.wp_kses($reviews_title_html_tag,vb_kses()).'></div>'; 
  			}else{
				vb_tbox($data);
			}?>
	 
				<ol class="vb-comment-list">
					 <li id="comment-1" class="vb-comment-item vb-aw">
						<?php vb_woocommerce_comments_preview($data);?>
					</li>
					<li id="comment-2" class="vb-comment-item vb-aw">
						<?php vb_woocommerce_comments_preview($data);?>
						<ul class="children">
							<li id="comment-2" class="vb-comment-item vb-aw">
							<?php vb_woocommerce_comments_preview($data);?>
							</li>
						</ul>
					</li>
				 
				</ol>
				<nav class="vb-comment-navi vb-pagination vb-aw">
					<div class="vb-pagenavi">
					<div class="vb-pagenavi-wrap">
						<a class="prev vb-btn-pagenavi"><?php esc_html_e('&lt;','visual-builder');?></a>
						<a  class="vb-btn-pagenavi page-numbers"><?php esc_html_e('1','visual-builder');?></a>
						<span class="vb-btn-pagenavi page-numbers current"><?php esc_html_e('2','visual-builder');?></span>
						<a class="vb-btn-pagenavi page-numbers" ><?php esc_html_e('3','visual-builder');?></a>
						<a class="vb-btn-pagenavi next page-numbers" ><?php  esc_html_e('&gt;','visual-builder');?></a> 
					</div>
					</div>
				</nav> 
				 
	 
		</div>
	
		<div class="vb-comments-form vb-comments-box <?php echo esc_attr(vb_box_class($data,'comments'));?>">
		<?php vb_woocommerce_product_reviews_form_preview($data);?>
		</div>
			  
	</div>
	<?php
 }
 }
 }
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Woocommerce Product Reviews Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_woocommerce_product_reviews_form_preview' ) ) {
function vb_woocommerce_product_reviews_form_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
?>
 <div id="respond" class="comment-respond  ">
 
     	<?php 
		$comment_title=__('Leave a Reply', 'visual-builder');
		$data['tbox_text']=$comment_title;
 		$reviews_title_html_tag=vb_empty($data,'reviews_title_html_tag','h4');
 
		if(vb_empty($data,'reviews_title')){
			echo '<div class="vb-comments-title-wrap"><'.wp_kses($reviews_title_html_tag,vb_kses()).' class="vb-tl-comments-title">'.wp_kses($comment_title,vb_kses()).'</'.wp_kses($reviews_title_html_tag,vb_kses()).'></div>'; 
		}else{
			vb_tbox($data);
		}?>
		
 
         
        
        <form  method="post" id="commentform" class="commentform vb-form">
            <p class="comment-notes"><span id="email-notes"><?php esc_html_e('Your email address will not be published.', 'visual-builder'); ?></span> <span class="required-field-message"><?php esc_html_e('Required fields are marked', 'visual-builder'); ?></span></p>
            
            <div class="comment-form-rating vb-add-rating">
            <label for="rating" id="comment-form-rating-label"><?php esc_html_e('Your Rating', 'visual-builder');?><span class="required">*</span></label>
            <p class="stars selected">
                <span role="group" aria-labeledby="comment-form-rating-label">
                <a role="radio" tabindex="0" aria-checked="false" class="star-1" href="#"></a>
                <a role="radio" tabindex="-1" aria-checked="false" class="star-2" href="#"></a>
                <a role="radio" tabindex="-1" aria-checked="true" class="star-3 active" href="#"></a>
                <a role="radio" tabindex="-1" aria-checked="false" class="star-4" href="#"></a>
                <a role="radio" tabindex="-1" aria-checked="false" class="star-5" href="#"></a>
                </span>
            </p>
            </div>
            <p class="comment-form-author">
                <label for="author"><?php esc_html_e('Name', 'visual-builder'); ?></label>
                <input id="author" name="author" type="text" value="" size="30" />
            </p>

            <p class="comment-form-email">
                <label for="email"><?php esc_html_e('Email', 'visual-builder'); ?></label>
                <input id="email" name="email" type="email" value="" size="30" />
            </p>

            <p class="comment-form-url">
                <label for="url"><?php esc_html_e('Website', 'visual-builder'); ?></label>
                <input id="url" name="url" type="url" value="" size="30" />
            </p>

            <p class="comment-form-comment">
                <label for="comment"><?php esc_html_e('Your Review', 'visual-builder'); ?><span class="required"><?php echo' *';?></span></label>
                <textarea id="comment" name="comment" cols="45" rows="8" required></textarea>
            </p>
			<p class="comment-form-cookies-consent">
            <input id="wp-comment-cookies-consent" name="wp-comment-cookies-consent" type="checkbox" value="yes">
            <label for="wp-comment-cookies-consent"><?php esc_html_e('Save my name, email, and website in this browser for the next time I comment', 'visual-builder'); ?></label></p>
            <p class="form-submit">
                <input name="submit" type="submit" id="submit" class="submit" value="<?php esc_html_e('Submit', 'visual-builder'); ?>" />
              </p>
            
        </form>
    </div>
   
 <?php
}
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Woocommerce Product Reviews Tab
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_woocommerce_product_reviews_tab' ) ) {
function vb_woocommerce_product_reviews_tab( $data=array() ) {
if ( function_exists( "is_woocommerce" ) ) {
	 vb_comments_template('product',$data);
}
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Woocommerce Product Reviews
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if( ! function_exists( 'vb_woocommerce_product_reviews' ) ) {
 function vb_woocommerce_product_reviews($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	
	wp_reset_postdata();
	global $product;
	
	if ( ! comments_open() ) {
		return;
	} 
	
  
	$reviews_format=vb_empty($data,'reviews_format');
 	if(!empty($reviews_format)){
		$no_reviews=vb_empty($data,'no_reviews',vb_translate_default('no_reviews'));
		$one_review=vb_empty($data,'one_review',vb_translate_default('one_review'));
		$reviews=vb_empty($data,'reviews',vb_translate_default('reviews'));
		$reviews_off=vb_empty($data,'reviews_off',vb_translate_default('reviews_off'));
 	}else{
		$no_reviews=vb_translate_default('no_reviews');
		$one_review=vb_translate_default('one_review');
		$reviews=vb_translate_default('reviews');	
		$reviews_off=vb_translate_default('reviews_off');	
 	} 
	
	ob_start(); 
	comments_number($no_reviews,$one_review, $reviews);
	
	$comment_title=ob_get_clean();
	$data['tbox_text']=$comment_title;
	
	$data['tbox_icon_type']=vb_isset($data,'tbox_icon_type',vb_element_default('comments_icon_type')); 
	$data['tbox_icon']=vb_isset($data,'tbox_icon',vb_element_default('comments_icon')); 
  	$tbox_tag=vb_isset($data,'tbox_tag','h4');
 	$tbox_icon_type=vb_isset($data,'tbox_icon_type',vb_element_default('comments_icon_type'));
	$tbox_icon=$tbox_icon_type==='icon'?vb_isset($data,'tbox_icon',vb_element_default('comments_icon')):'';
 	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
	$reviews_title_html_tag=vb_empty($data,'reviews_title_html_tag','h4');
 	?>
	<div id="reviews" class="woocommerce-Reviews vb-comments">
		<div id="comments" class="vb-comments-box vb-comments-area <?php echo esc_attr(vb_box_class($data,'comments').' vb-comments-time-'.esc_attr($time_position));?>">
		
			<?php
			if(vb_empty($data,'reviews_title')){
				echo '<div class="vb-comments-title-wrap"><'.wp_kses($reviews_title_html_tag,vb_kses()).' class="vb-tl-comments-title">'.wp_kses($comment_title,vb_kses()).'</'.wp_kses($reviews_title_html_tag,vb_kses()).'></div>'; 
  			}else{
				vb_tbox($data);
			}?>
	 
			<?php if ( have_comments() ) : ?>
				<ol class="vb-comment-list">
					<?php wp_list_comments( apply_filters( 'woocommerce_product_review_list_args', 
					array( 'callback' => function( $comment, $args, $depth ) use ( $data ) {
						vb_woocommerce_comments( $comment, $args, $depth, $data );
					}) ) ); ?>
				</ol>
	
				<?php if ( get_comment_pages_count() > 1 && get_option( 'page_comments' ) ) {?>
 
                    <nav class="vb-comment-navi vb-pagination vb-aw">
                        <div class="vb-pagenavi">
                        <div class="vb-pagenavi-wrap">
                        <?php  echo wp_kses(vb_paginate_comments_links(),vb_kses());?> 
                        </div>
                        </div>
                    </nav> 
				<?php } ?>
                
			<?php else : ?>
				<p class="woocommerce-noreviews"><?php esc_html_e( 'There are no reviews yet.', 'woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
	
		<?php if ( get_option( 'woocommerce_review_rating_verification_required' ) === 'no' || wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) : ?>
   			  <div class="vb-comments-form vb-comments-box <?php echo esc_attr(vb_box_class($data,'comments'));?>">
					<?php
					$commenter    = wp_get_current_commenter();
					$comment_form = array(
						/* translators: %s is product title */
						'title_reply'         => have_comments() ? esc_html__( 'Add a review', 'woocommerce' ) : sprintf( esc_html__( 'Be the first to review &ldquo;%s&rdquo;', 'woocommerce' ), get_the_title() ),
						/* translators: %s is product title */
						'title_reply_to'      => esc_html__( 'Leave a Reply to %s', 'woocommerce' ),
  						'class_form'			=> 	'vb-form',
						 'title_reply_before'	=> 	'<div class="vb-tbox-wrap"><div class="vb-tbox-main"><'.$tbox_tag.' class="vb-tl-tbox '.$tbox_icon.' ">',
						 'title_reply_after'		=> 	'</'.$tbox_tag.'></div></div>', 
 						'comment_notes_after' => '',
						'label_submit'        => esc_html__( 'Submit', 'woocommerce' ),
						'logged_in_as'        => '',
						'comment_field'       => '',
					);
					if(vb_empty($data,'reviews_title')){
						$comment_form['title_reply_before']='<div class="vb-comments-title-wrap"><'.wp_kses($reviews_title_html_tag,vb_kses()).' class="vb-tl-comments-title">';
						$comment_form['title_reply_after']='</'.wp_kses($reviews_title_html_tag,vb_kses()).'></div>';
   					}
			
					
					$name_email_required = (bool) get_option( 'require_name_email', 1 );
					$fields              = array(
						'author' => array(
							'label'        => __( 'Name', 'woocommerce' ),
							'type'         => 'text',
							'value'        => $commenter['comment_author'],
							'required'     => $name_email_required,
							'autocomplete' => 'name',
						),
						'email'  => array(
							'label'        => __( 'Email', 'woocommerce' ),
							'type'         => 'email',
							'value'        => $commenter['comment_author_email'],
							'required'     => $name_email_required,
							'autocomplete' => 'email',
						),
					);
	
					$comment_form['fields'] = array();
	
					foreach ( $fields as $key => $field ) {
						$field_html  = '<p class="comment-form-' . esc_attr( $key ) . '">';
						$field_html .= '<label for="' . esc_attr( $key ) . '">' . esc_html( $field['label'] );
	
						if ( $field['required'] ) {
							$field_html .= '&nbsp;<span class="required">*</span>';
						}
	
						$field_html .= '</label><input id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="' . esc_attr( $field['type'] ) . '" autocomplete="' . esc_attr( $field['autocomplete'] ) . '" value="' . esc_attr( $field['value'] ) . '" size="30" ' . ( $field['required'] ? 'required' : '' ) . ' /></p>';
	
						$comment_form['fields'][ $key ] = $field_html;
					}
	
					$account_page_url = wc_get_page_permalink( 'myaccount' );
					if ( $account_page_url ) {
						/* translators: %s opening and closing link tags respectively */
						$comment_form['must_log_in'] = '<p class="must-log-in">' . sprintf( esc_html__( 'You must be %1$slogged in%2$s to post a review.', 'woocommerce' ), '<a href="' . esc_url( $account_page_url ) . '">', '</a>' ) . '</p>';
					}
	
					if ( wc_review_ratings_enabled() ) {
						$comment_form['comment_field'] = '<div class="comment-form-rating vb-add-rating"><label for="rating" id="comment-form-rating-label">' . esc_html__( 'Your rating', 'woocommerce' ) . ( wc_review_ratings_required() ? '&nbsp;<span class="required">*</span>' : '' ) . '</label><select name="rating" id="rating" required>
							<option value="">' . esc_html__( 'Rate&hellip;', 'woocommerce' ) . '</option>
							<option value="5">' . esc_html__( 'Perfect', 'woocommerce' ) . '</option>
							<option value="4">' . esc_html__( 'Good', 'woocommerce' ) . '</option>
							<option value="3">' . esc_html__( 'Average', 'woocommerce' ) . '</option>
							<option value="2">' . esc_html__( 'Not that bad', 'woocommerce' ) . '</option>
							<option value="1">' . esc_html__( 'Very poor', 'woocommerce' ) . '</option>
						</select></div>';
					}
	
					$comment_form['comment_field'] .= '<p class="comment-form-comment"><label for="comment">' . esc_html__( 'Your review', 'woocommerce' ) . '&nbsp;<span class="required">*</span></label><textarea id="comment" name="comment" cols="45" rows="8" required></textarea></p>';
	
					comment_form( apply_filters( 'woocommerce_product_review_comment_form_args', $comment_form ) );
					?>
				</div>
 		<?php else : ?>
			<p class="woocommerce-verification-required"><?php esc_html_e( 'Only logged in customers who have purchased this product may leave a review.', 'woocommerce' ); ?></p>
		<?php endif; ?>
		<?php
        if( is_singular() && comments_open() && ( get_option( 'thread_comments' ) == 1) ) {
            wp_enqueue_script( 'comment-reply', 'wp-includes/js/comment-reply', array(), 1, true );
        }?>
	</div>

<?php
}
}
} 