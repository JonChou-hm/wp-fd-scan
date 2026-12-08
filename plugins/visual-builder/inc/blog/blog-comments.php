<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																 Comments
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_comments' ) ) {
function vb_comments( $data =array()) {
  
   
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
	
	if ( post_password_required() )
	return; 
	$get_post = get_post( get_the_ID() );
	$comment_status= !empty($get_post->comment_status)? $get_post->comment_status :'';
	
	ob_start(); 
	 comments_number($no_comments,$one_comment, $comments);
	$data['tbox_text']=vb_number_replace(ob_get_clean());;

 	$tbox_tag=vb_isset($data,'tbox_tag','h3');
 	$tbox_icon_type=vb_isset($data,'tbox_icon_type',vb_element_default('comments_icon_type'));
	$tbox_icon=$tbox_icon_type==='icon'?vb_isset($data,'tbox_icon',vb_element_default('comments_icon')):'';
	
	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
	$tbox_wrap_align=vb_empty($data,'tbox_wrap_align',vb_element_default('tbox_wrap_align'));
	
	$tbox_wrap_align_class=in_array($tbox_wrap_align,['start','center'])?'vb-tbox-wrap-'.$tbox_wrap_align:'';

	 ?>
  
	<div  class="vb-comments">

 	
	<?php if ( have_comments() ) { ?>
    
 	<div id="comments" class="vb-comments-area vb-comments-box <?php echo esc_attr(vb_box_class($data,'comments').' vb-comments-time-'.esc_attr($time_position));?>">

		<?php vb_tbox($data);?>
 
		<ol class="vb-comment-list">
               
              <?php $comments = get_comments([
						'post_id' => get_the_ID(),
						'status'  => 'approve',
						'type'    => 'all',
						'orderby' => 'comment_date_gmt',
						'order'   => 'ASC',
						'hierarchical' => true,
						'format' => 'object' // 👈 خیلی مهم!
					]);
					
					wp_list_comments([
						'callback' => function( $comment, $args, $depth ) use ( $data ) {
							vb_comment_item( $comment, $args, $depth, $data );
						}
					], $comments);
				?>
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

		<?php if ( ! comments_open() && get_comments_number() ){ ?>
		<p class="vb-no-comments vb-tl-comments-title"><?php echo esc_html( $comments_off); ?></p>
		<?php }?>
 	</div>

	<?php  } ?>
    <div class="vb-comments-form vb-comments-box <?php echo esc_attr(vb_box_class($data,'comments'));?>">
 	<?php comment_form(
			array(
				'class_form'			=> 	'vb-form',
				 'title_reply_before'	=> 	'<div class="vb-tbox-wrap '.esc_attr($tbox_wrap_align_class).'"><div class="vb-tbox-main"><'.$tbox_tag.' class="vb-tl-tbox '.$tbox_icon.' ">',
				 'title_reply_after'		=> 	'</'.$tbox_tag.'></div></div>', 
				)
			); ?>
	</div>
  <?php   
	if( is_singular() && comments_open() && ( get_option( 'thread_comments' ) == 1) ) {
			wp_enqueue_script( 'comment-reply', 'wp-includes/js/comment-reply', array(), 1, true );
	}?>
    	</div>
<?php
}
	 
}
 
if( ! function_exists( 'vb_paginate_comments_links' ) ) {
function vb_paginate_comments_links() {
    	
	ob_start(); 
	paginate_comments_links(array(
				'prev_text'=> '<',
				'next_text'=>'>',
	));
	
	$paginate = ob_get_clean();
	if(!empty($paginate)){
 		return str_replace('page-numbers', 'vb-btn-pagenavi', $paginate);
	}else{
		return '';
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																		Custom Comments
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_commehnt_item' ) ) {
 function vb_comment_item( $comment, $args, $depth,$data=array() ) {
	global  $post;
	$time_format = vb_empty($data,'time_format',vb_element_default('comments_time_format'));
 	$time_position = vb_empty($data,'time_position',vb_element_default('comments_time_position'));
  	$GLOBALS['comment'] = $comment ;
	 switch ( $comment->comment_type ) :
		case 'pingback' :
		case 'trackback' :
 	?>
	<li class="vb-pingback"><?php echo esc_html( vb_translate_default('pingback')) ; ?> <?php comment_author_link(); ?><?php edit_comment_link( '('.vb_translate_default('edit').')', '<span class="edit-link">', '</span>' ); ?>
	</li>
	<?php
	 	break;
		 default :
 
	?>
	<li id="comment-<?php comment_ID(); ?>" class="vb-comment-item vb-aw">
		<div  <?php comment_class('vb-comment'); ?> >
 			<div class="vb-comment-details ">
            	<?php if(!empty(get_avatar( $comment))){?>
				<div class="vb-avatar"><?php echo get_avatar( $comment, 70 ); ?></div>
                <?php } ?>
                <div class="vb-comment-heading">
					<div class="vb-tl-comment-author">
						<?php echo get_comment_author_link(); ?> 
					</div>
                        
                        <?php if($time_position!=='none'){?>
                        <div class="vb-txt-comment-date">
                            <a href="<?php echo esc_url( get_comment_link( $comment->comment_ID ) ); ?>">
                                <?php 
                                if(  $time_format == 'time_format'  ){	 
                                    printf( '%1$s '.esc_html(vb_translate_default('at')).' %2$s',    esc_html(vb_number_replace(get_comment_date())),  esc_html(vb_number_replace(get_comment_time())) ); 
								}elseif(  $time_format == 'time_ago'  ){	 
                                   echo wp_kses(vb_number_replace(vb_elapsed_string( strtotime("{$comment->comment_date_gmt} GMT"))),vb_kses()) ;
                               }
                                ?>
                            </a><?php edit_comment_link(  '('.vb_translate_default('edit').')', ' ' ); ?>
                        </div>
                   		<?php }?>
                    
                    
                    </div>
				</div>
                <div class="vb-txt-comment-content ">
                    <?php if ( $comment->comment_approved == '0' ) : ?>
                        <em class="vb-comment-awaiting-moderation"><?php echo esc_html( vb_translate_default('yourcomment')); ?></em>
                        <br />
                    <?php endif; ?>
                        
                    <?php comment_text(); ?>
                </div>
                
				<div class="vb-btn-reply"><?php comment_reply_link( array_merge( $args, array( 'depth' => $depth, 'max_depth' => $args['max_depth'] ) ) ); ?></div>

   
            
		</div>
	 

	<?php
	 break;
	 endswitch;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																		Custom Pings
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_custom_pings' ) ) {
function vb_custom_pings($comment, $args, $depth) {
    $GLOBALS['comment'] = $comment; ?>
	<li class="comment pingback">
		<p><?php echo esc_html( vb_translate_default('yourcomment')); ?><?php comment_author_link(); ?><?php edit_comment_link(   '('.vb_translate_default('edit').')', ' ' ); ?></p>
<?php	
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																		 Pings Back Header
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_pingback_header' ) ) {
function vb_pingback_header() {
	if ( is_singular() && pings_open() ) {
		printf( '<link rel="pingback" href="%s">' . "\n", wp_kses(get_bloginfo( 'pingback_url' ),vb_kses()) );
	}
}
add_action( 'wp_head', 'vb_pingback_header' );
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																		 Elapesd Stings
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_elapsed_string' ) ) {
 function vb_elapsed_string($ptime)
{
    $etime = time() - $ptime;

    if ($etime < 1)
    {
        return __('0 Second','visual-builder');
    }

    $a = array( 365 * 24 * 60 * 60  => 'year' ,
                 30 * 24 * 60 * 60  => 'month' ,
                      24 * 60 * 60  => 'day' ,
                           60 * 60  => 'hour' ,
                                60  => 'minute' ,
                                 1  => 'second' ,
                );
    $a_dates = array( 'year'   => esc_html(vb_translate_default('years')),
                       'month'  => esc_html(vb_translate_default('months')),
                       'day'    => esc_html(vb_translate_default('days')),
                       'hour'   => esc_html(vb_translate_default('hours')),
                       'minute' => esc_html(vb_translate_default('minutes' )),
                       'second' => esc_html(vb_translate_default('seconds')),
                );
    $a_date = array( 'year'   => esc_html(vb_translate_default('year')),
                       'month'  => esc_html(vb_translate_default('month')),
                       'day'    => esc_html(vb_translate_default('day')),
                       'hour'   => esc_html(vb_translate_default('hour')),
                       'minute' => esc_html(vb_translate_default('minute' )),
                       'second' => esc_html(vb_translate_default('second')),
                );


    foreach ($a as $secs => $str)
    {
        $d = $etime / $secs;
        if ($d >= 1)
        {
            $r = round($d);
            return $r . ' ' . ($r > 1 ? $a_dates[$str] : $a_date[$str]) . " ". esc_html(vb_translate_default('ago'));
        }
    }
}  
}