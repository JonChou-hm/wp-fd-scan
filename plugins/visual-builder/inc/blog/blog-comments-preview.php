<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Preview Comments
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_preview_comments' ) ) {
function vb_preview_comments($data=array()) { 

   $comments_format=vb_empty($data,'comments_format');

	if(!empty($comments_format)){
		$no_comments=vb_empty($data,'no_comments',vb_translate_default('no_comments'));
		$one_comment=vb_empty($data,'one_comment',vb_translate_default('one_comment'));
		$comments=vb_empty($data,'comments',vb_translate_default('comments'));
		$comments_off=vb_empty($data,'comments_off',vb_translate_default('comments_off'));
	}else{
		$no_comments=vb_translate_default('no_comments');
		$one_comment=vb_translate_default('one_comment');
		$comments=vb_translate_default('comments');	
		$comments_off=vb_translate_default('comments_off');	
	} 
	$data['tbox_text']=$one_comment;
  	$data['tbox_icon_type']=vb_isset($data,'tbox_icon_type',vb_element_default('comments_icon_type')); 
	$data['tbox_icon']=vb_isset($data,'tbox_icon',vb_element_default('comments_icon'));
	 
	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
	 
	?>
	<div id="comments" class="vb-comments-area vb-comments-box <?php echo esc_attr(vb_box_class($data,'comments')).' vb-comments-time-'.esc_attr($time_position);?>">
    	<?php vb_tbox($data);?>
             
		<ol class="vb-comment-list">
            <li id="comment-1" class="vb-comment-item vb-aw">
                <?php vb_preview_comment_item($data);?>
            </li>
            <li id="comment-2" class="vb-comment-item vb-aw">
				<?php vb_preview_comment_item($data);?>
				<ul class="children">
                    <li id="comment-2" class="vb-comment-item vb-aw">
                    <?php vb_preview_comment_item($data);?>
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
		<?php vb_preview_comments_form($data);?>
	</div>
     
 <?php

}  
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Preview Comments Form
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_preview_comments_form' ) ) {
function vb_preview_comments_form($data=array()) {
	
	?>
 <div id="respond" class="comment-respond  ">
 
     	<?php 
		$data['tbox_text']=__('Leave a Reply', 'visual-builder');
 
 		vb_tbox($data);?>

         
        
        <form  method="post" id="commentform" class="commentform vb-form">
            <p class="comment-notes"><span id="email-notes"><?php esc_html_e('Your email address will not be published.', 'visual-builder'); ?></span> <span class="required-field-message"><?php esc_html_e('Required fields are marked', 'visual-builder'); ?></span></p>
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
                <label for="comment"><?php esc_html_e('Comment', 'visual-builder'); ?><span class="required"><?php echo' *';?></span></label>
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
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Preview Comment Item
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_preview_comment_item' ) ) {
function vb_preview_comment_item( $data=array() ) {

	global $user_ID;
	
	 
 	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
 	$time_format = vb_empty($data,'time_format',vb_element_default('comments_time_format'));
 	?>

	<div  <?php comment_class('vb-comment'); ?> >
 			<div class="vb-comment-details ">
            	<?php if(!empty(get_avatar( $user_ID))){?>
				<div class="vb-avatar"><?php echo wp_kses(get_avatar( $user_ID, 70 ),vb_kses()); ?></div>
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
				</div>
                <div class="vb-txt-comment-content">
                   <?php esc_html_e('Lorem Ipsum is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry’s standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book. It has survived','visual-builder');?>
 
                </div>
                
				<div class="vb-btn-reply"><a><?php esc_html_e('Reply','visual-builder');?></a></div>

   
            
		</div>


<?php 

}
}