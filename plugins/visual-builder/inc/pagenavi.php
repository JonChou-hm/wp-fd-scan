<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*
Plugin >> Name: WP-PageNavi
Description: Adds a more advanced paging navigation to your WordPress blog.
Version: 2.50
Author: Lester 'GaMerZ' Chan
 */
### Function: Page Navigation: Boxed Style Paging

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Get Pagenavi
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_get_pagenavi' ) ) {
function vb_get_pagenavi( $args = array() ) {
	if ( !is_array( $args ) ) {
		$argv = func_get_args();

		$args = array();
		foreach ( array( 'before', 'after', 'options' ) as $i => $key ) {
			$args[ $key ] = isset( $argv[ $i ]) ? $argv[ $i ] : '';
		}
	}

	$args = wp_parse_args( $args, array(
		'before' => '',
		'after' => '',
		'wrapper_tag' => 'div',
		'wrapper_class' => 'vb-pagenavi-wrap',
		'options' => array(),
		'query' => $GLOBALS['wp_query'],
		'type' => 'posts',
		'echo' => true
	) );

	extract( $args, EXTR_SKIP );


    $t_page = vb_translate_default('page');
    $t_of = vb_translate_default('of');
    $t_first = vb_translate_default('first') ;
    $t_last = vb_translate_default('last') ;
	

	$options =    array(
		'pages_text'    => esc_html($t_page.' %CURRENT_PAGE% ' .$t_of .' %TOTAL_PAGES%'),
		'current_text'  => '%PAGE_NUMBER%',
		'page_text'     => '%PAGE_NUMBER%',
		'first_text'    => esc_html('&laquo; '.$t_first),
		'last_text'     =>  esc_html($t_last.' &raquo;'),
		'prev_text'     =>  '&laquo;' ,
		'next_text'     =>  '&raquo;' ,
		'dotleft_text'  =>  '...'   ,
		'dotright_text' =>   '...'  ,
		'num_pages' => 5,
		'num_larger_page_numbers' => 3,
		'larger_page_numbers_multiple' => 10,
		'always_show' => false,
		'use_pagenavi_css' => true,
		'style' => 1,
	) ;
	
	
 	$instance = new vb_PageNavi_Call( $args );

	list( $posts_per_page, $paged, $total_pages ) = $instance->get_pagination_args();

	if ( 1 == $total_pages && !$options['always_show'] )
		return;

	$pages_to_show = absint( $options['num_pages'] );
	$larger_page_to_show =!empty($page_options['num_larger_page_numbers'] )? absint( $page_options['num_larger_page_numbers'] ):'';
	$larger_page_multiple = absint( $options['larger_page_numbers_multiple'] );
	$pages_to_show_minus_1 = $pages_to_show - 1;
	$half_page_start = floor( $pages_to_show_minus_1/2 );
	$half_page_end = ceil( $pages_to_show_minus_1/2 );
	$start_page = $paged - $half_page_start;

	if ( $start_page <= 0 )
		$start_page = 1;

	$end_page = $paged + $half_page_end;

	if ( ( $end_page - $start_page ) != $pages_to_show_minus_1 )
		$end_page = $start_page + $pages_to_show_minus_1;

	if ( $end_page > $total_pages ) {
		$start_page = $total_pages - $pages_to_show_minus_1;
		$end_page = $total_pages;
	}

	if ( $start_page < 1 )
		$start_page = 1;

	// Support for filters to change class names
	$class_names = array(
		'pages' =>  'vb-btn-pagenavi pages',
		'first' => 'vb-btn-pagenavi first' ,
		'previouspostslink' => 'vb-btn-pagenavi previouspostslink' ,
		'extend' =>'vb-btn-pagenavi  extend' ,
		'smaller' =>  'vb-btn-pagenavi smaller' ,
		'page' =>  'vb-btn-pagenavi page' ,
		'current' =>  'vb-btn-pagenavi current',
		'larger' => 'vb-btn-pagenavi larger' ,
		'nextpostslink' => 'vb-btn-pagenavi  nextpostslink',
		'last' =>  'vb-btn-pagenavi last',
	);

	$out = '';
	switch ( intval( $options['style'] ) ) {
		// Normal
		case 1:
			// Text
			if ( $start_page >= 2 && $pages_to_show < $total_pages ) {
				// First
			$first_text = str_replace(
				'%TOTAL_PAGES%',
				number_format_i18n( $total_pages ),
				isset( $options['first_text'] ) ? wp_kses( $options['first_text'],vb_kses() ) : ''
			);
 				$out .= $instance->get_single( 1, $first_text, array(
					'class' => $class_names['first'],
					'data-page' =>  1
					
				), '%TOTAL_PAGES%' );
			}

			// Previous
			if ( $paged > 1 && !empty( $options['prev_text'] ) ) {
				$out .= $instance->get_single( $paged - 1, $options['prev_text'], array(
					'class' => $class_names['previouspostslink'],
					'data-page' =>   $paged - 1,
					'rel'   => 'prev'
				) );
			}

			if ( $start_page >= 2 && $pages_to_show < $total_pages ) {
				if ( !empty( $options['dotleft_text'] ) )
					$out .= "<span class='{$class_names['extend']}'>{$options['dotleft_text']}</span>";
			}

			// Smaller pages
			$larger_pages_array = array();
			if ( $larger_page_multiple )
				for ( $i = $larger_page_multiple; $i <= $total_pages; $i+= $larger_page_multiple )
					$larger_pages_array[] = $i;

			$larger_page_start = 0;
			foreach ( $larger_pages_array as $larger_page ) {
				if ( $larger_page < ($start_page - $half_page_start) && $larger_page_start < $larger_page_to_show ) {
					$out .= $instance->get_single( $larger_page, $options['page_text'], array(
						'class' => "{$class_names['smaller']} {$class_names['page']}",
					'data-page' =>   $larger_page,
					// translators: %s: Page number.
						'title' => sprintf( esc_html__( 'Page %s', 'visual-builder' ), number_format_i18n( $larger_page ) ),
					) );
					$larger_page_start++;
				}
			}

			if ( $larger_page_start )
				$out .= "<span class='{$class_names['extend']}'>{$options['dotleft_text']}</span>";

			// Page numbers
			$timeline = 'smaller';
			foreach ( range( $start_page, $end_page ) as $i ) {
				if ( $i == $paged && !empty( $options['current_text'] ) ) {
					$current_page_text = str_replace( '%PAGE_NUMBER%', number_format_i18n( $i ), $options['current_text'] );
					$out .= "<span aria-current='page' class='{$class_names['current']}'>".vb_number_replace($current_page_text)."</span>";
					$timeline = 'larger';
				} else {
					$out .= $instance->get_single( $i, $options['page_text'], array(
						'class' => "{$class_names['page']} {$class_names[$timeline]}",
					'data-page' =>   $i,
					// translators: %s: Page number.
						'title' => sprintf( esc_html__( 'Page %s', 'visual-builder' ), number_format_i18n( $i ) ),
					) );
				}
			}

			// Large pages
			$larger_page_end = 0;
			$larger_page_out = '';
			foreach ( $larger_pages_array as $larger_page ) {
				if ( $larger_page > ($end_page + $half_page_end) && $larger_page_end < $larger_page_to_show ) {
					$larger_page_out .= $instance->get_single( $larger_page, $options['page_text'], array(
						'class' => "{$class_names['larger']} {$class_names['page']}",
						// Translators: %s is the user's display name.
						'title' => sprintf( esc_html__( 'Page %s', 'visual-builder' ), number_format_i18n( $larger_page ) ),
					'data-page' =>  $larger_page,
					) );
					$larger_page_end++;
				}
			}

			if ( $larger_page_out ) {
				$out .= "<span class='{$class_names['extend']}'>{$options['dotright_text']}</span>";
			}
			$out .= $larger_page_out;

			if ( $end_page < $total_pages ) {
				if ( !empty( $options['dotright_text'] ) )
					$out .= "<span class='{$class_names['extend']}'>{$options['dotright_text']}</span>";
			}

			// Next
			if ( $paged < $total_pages && !empty( $options['next_text'] ) ) {
				$out .= $instance->get_single( $paged + 1, $options['next_text'], array(
					'class' => $class_names['nextpostslink'] .'',
					'data-page' =>  $paged + 1,
					'rel'   => 'next'
				) );
			}

			if ( $end_page < $total_pages ) {
				// Last
				$out .= $instance->get_single( $total_pages, esc_html( $options['last_text'] ), array(
					'class' => $class_names['last'],
					'data-page' =>  $total_pages,
				), '%TOTAL_PAGES%' );
			}
			break;

		// Dropdown
		case 2:
			$out .= '<form action="" method="get">'."\n";
			$out .= '<select size="1" onchange="document.location.href = this.options[this.selectedIndex].value;">'."\n";

			foreach ( range( 1, $total_pages ) as $i ) {
				$page_num = $i;
				if ( $page_num == 1 )
					$page_num = 0;

				if ( $i == $paged ) {
					$current_page_text = str_replace( '%PAGE_NUMBER%', number_format_i18n( $i ), $options['current_text'] );
					$out .= '<option value="'.esc_url( $instance->get_url( $page_num ) ).'" selected="selected" class="'.$class_names['current'].'">'.$current_page_text."</option>\n";
				} else {
					$page_text = str_replace( '%PAGE_NUMBER%', number_format_i18n( $i ), $options['page_text'] );
					$out .= '<option value="'.esc_url( $instance->get_url( $page_num ) ).'">'.$page_text."</option>\n";
				}
			}

			$out .= "</select>\n";
			$out .= "</form>\n";
			break;
	}
	$out = $before . "<" . $wrapper_tag . " class='" . esc_attr($wrapper_class) . "' role='navigation'>\n$out\n</" . $wrapper_tag . ">" . $after;

	$out = apply_filters( 'wp_pagenavi', $out );

	if ( !$echo )
		return $out;

	echo wp_kses($out,vb_kses());
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																  Pagenavi Call
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! class_exists( 'vb_PageNavi_Call' ) ) {
class vb_PageNavi_Call {

	protected $args;

	function __construct( $args ) {
		$this->args = $args;
	}

	function __get( $key ) {
		return $this->args[ $key ];
	}

	function get_pagination_args() {
		global $numpages;

		$query = $this->query;

		switch( $this->type ) {
			case 'multipart':
				// Multipart page
				$posts_per_page = 1;
				$paged = max( 1, absint( get_query_var( 'page' ) ) );
				$total_pages = max( 1, $numpages );
				break;
			case 'users':
				// WP_User_Query
				$posts_per_page = $query->query_vars['number'];
				$paged = max( 1, floor( $query->query_vars['offset'] / $posts_per_page ) + 1 );
				$total_pages = max( 1, ceil( $query->total_users / $posts_per_page ) );
				break;
			default:
				// WP_Query
				$posts_per_page = intval( $query->get( 'posts_per_page' ) );
				$paged = max( 1, absint( $query->get( 'paged' ) ) );
				
				$total_pages = max( 1, absint( $query->max_num_pages ) );
				break;
		}

		return array( $posts_per_page, $paged, $total_pages );
	}

	function get_single( $page, $raw_text, $attr, $format = '%PAGE_NUMBER%' ) {
		if ( empty( $raw_text ) )
			return '';

		$text = str_replace( $format, number_format_i18n( $page ), $raw_text );

		$attr['href'] = $this->get_url( $page );

		 return vb_html( 'a', $attr, $text );
	}

	function get_url( $page ) {
		return ( 'multipart' == $this->type ) ? vb_get_multipage_link( $page ) : get_pagenum_link( $page );
	}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																  Html
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_html' ) ){
function vb_html( $tag ) {
	static $SELF_CLOSING_TAGS = array( 'area', 'base', 'basefont', 'br', 'hr', 'input', 'img', 'link', 'meta' );

	$args = func_get_args();

	$tag = array_shift( $args );

	if ( is_array( $args[0] ) ) {
		$closing = $tag;
		$attributes = array_shift( $args );
		foreach ( $attributes as $key => $value ) {
			if ( false === $value ) {
				continue;
			}

			if ( true === $value ) {
				$value = $key;
			}

			$tag .= ' ' . $key . '="' . esc_attr( $value ) . '"';
		}
	} else {
		list( $closing ) = explode( ' ', $tag, 2 );
	}

	if ( in_array( $closing, $SELF_CLOSING_TAGS ) ) {
		return "<{$tag} />";
	}

	$content = implode( '', $args );

	return "<{$tag}>".vb_number_replace($content)."</{$closing}>";
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																  Get Multipage Link
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if ( !function_exists( 'vb_get_multipage_link' ) ) {
function vb_get_multipage_link( $page = 1 ) {
		global $post, $wp_rewrite;

		if ( 1 == $page ) {
			$url = get_permalink();
		} else {
			if ( '' == get_option('permalink_structure') || in_array( $post->post_status, array( 'draft', 'pending') ) )
				$url = add_query_arg( 'page', $page, get_permalink() );
			elseif ( 'page' == get_option( 'show_on_front' ) && get_option('page_on_front') == $post->ID )
				$url = trailingslashit( get_permalink() ) . user_trailingslashit( $wp_rewrite->pagination_base . "/$page", 'single_paged' );
			else
				$url = trailingslashit( get_permalink() ) . user_trailingslashit( $page, 'single_paged' );
		}

		return $url;
}
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																PageNavi init
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if ( !function_exists( 'vb_pagenavi_init' ) ) {
function vb_pagenavi_init() {
	global $smof_data;
    $t_page = vb_translate_default('page');
    $t_of = vb_translate_default('of');
    $t_first = vb_translate_default('first') ;
    $t_last = vb_translate_default('last') ;
	
	
	$pagenavi_options = array();
	$pagenavi_options['pages_text'] = esc_html($t_page.' %CURRENT_PAGE% ' .$t_of .' %TOTAL_PAGES%');
	$pagenavi_options['current_text'] = '%PAGE_NUMBER%';
	$pagenavi_options['page_text'] = '%PAGE_NUMBER%';
	$pagenavi_options['first_text'] = esc_html('&laquo; '.$t_first);
	$pagenavi_options['last_text'] = esc_html($t_last.' &raquo;');
	$pagenavi_options['next_text'] = esc_html('&raquo;');
	$pagenavi_options['prev_text'] = esc_html('&laquo;');
	$pagenavi_options['dotright_text'] = esc_html('...');
	$pagenavi_options['dotleft_text'] = esc_html('...');
	
	
	$pagenavi_options['num_pages'] = 5;
	
	$pagenavi_options['always_show'] = 0;
	$pagenavi_options['num_larger_page_numbers'] = 3;
	$pagenavi_options['larger_page_numbers_multiple'] = 10;
	
	return $pagenavi_options;
}
 }
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																PageNavi 
																	 	
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if ( !function_exists( 'vb_load_more' ) ) {
function vb_load_more($data=array(),$id= false){
 	global  $post;
   	$max_page= vb_query($data)->max_num_pages;
	$class='';
	if(vb_empty($data,'tab') && vb_empty($data,'tabs') && vb_empty($data,'disable_ajax')){
	}else{
  	$class=$max_page < 2 ? 'vb-load-more-hide ':'';
	}
	$load_more_text= vb_empty($data,'load_more_text',vb_translate_default('load_more'));
	$load_more_icon_type= vb_empty($data,'load_more_icon_type',vb_element_default('load_more_icon_type'));
	$load_more_icon= vb_empty($data,'load_more_icon',vb_element_default('load_more_icon'));
	if($load_more_icon_type==='icon' && !empty($load_more_icon)){
		$class.= vb_icon_return($load_more_icon);	
	} 
  
	echo '<a class="vb-btn-load-more '.esc_attr($class).'" data-page="2" >';
		echo esc_html($load_more_text);
	echo '</a>';
	 
  
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Page Numbers 
																	 	
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if ( !function_exists( 'vb_page_numbers' ) ) {
function vb_page_numbers( $data =array() ){
  	$args= array('query' => vb_query($data,1));
 	$pagination_ajax=!empty($id)?vb_element_default($id.'_pagination_ajax'):'';
 	 $class= vb_empty($data,'pagination_ajax')=='enable'?'vb-pagination-ajax':'';
 
 	?>
 
	<div class="vb-pagenavi <?php  echo esc_attr($class);?>">
		<?php  vb_get_pagenavi( $args) ?>
     </div>

	<?php
	
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Pagination
																	 	
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if ( !function_exists( 'vb_pagination' ) ) {
function vb_pagination( $data = array(),$id='' ){
	global $product_data;
 	
	$pagination_type = vb_empty($data,'pagination_type');

	if($pagination_type==='load_more' || ($pagination_type==='page_numbers' && !vb_empty($data,'tab')) ){
	?>
    
	<div class="vb-pagination vb-aw">
		<?php
        if($pagination_type==='load_more'){
            vb_load_more($data);
        }else if($pagination_type==='page_numbers' && !vb_empty($data,'tab')){
			if(!vb_empty($data,'tabs')){
            vb_page_numbers($data,$id);
			}
        }?>
    </div>
    <?php
	}
}
}


 