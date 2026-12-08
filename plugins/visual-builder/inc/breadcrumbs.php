<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Breadcrumbss
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_breadcrumbs' ) ) {
function vb_breadcrumbs($data=array()) {
	global $smof_data;
    // Settings
    $separator          = vb_empty($data,'breadcrumbs_separator',vb_translate_default('breadcrumbs_separator'));
	$home_title         = vb_empty($data,'homepage',vb_translate_default('homepage'));
    $archives      	 	= vb_empty($data,'archives',vb_translate_default('archives'));
    $t_author        	= vb_empty($data,'author',vb_translate_default('author'));
    $t_page         	= vb_empty($data,'page',vb_translate_default('page'));
    $search_for       	= vb_empty($data,'search_for',vb_translate_default('search_for'));
    $t_404        		= vb_empty($data,'404',vb_translate_default('404'));
 
     $custom_taxonomy    = 'product_cat';
	$post_type = get_post_type();
     // Get the query & post information
    global $post,$wp_query;
 
     // Do not display on the homepage
    if ( !is_front_page() ) { 
  
    
        // Build the breadcrums
        echo '<ul  class="vb-breadcrumbs">';
         // Home page
        // Home page
        echo '<li><a  href="' .  esc_url(home_url( '/') ) . '" class="vb-txt-breadcrumbs" title="' . esc_attr($home_title) . '">' . esc_html($home_title) . '</a></li>';
        echo '<li> ' . esc_html($separator) . ' </li>';
           
		 if ( is_archive() && !is_tax() && !is_category() && !is_tag() ) {
                           
			$name_single= post_type_archive_title('', false);
 					
            echo '<li><strong >' . esc_html($name_single) . '</strong></li>';
              
        } else if ( is_archive() && is_tax() && !is_category() && !is_tag() ) {
              
            // If post is a custom post type
            $post_type = get_post_type();
              
 
            // If it is a custom post type display name and link
            if($post_type != 'post') {
                  
                $post_type_object = get_post_type_object($post_type);
                $post_type_archive = get_post_type_archive_link($post_type);
			 
				$name_single= !empty($post_type_object->labels->name)?$post_type_object->labels->name:'';
				 
				
               if(!empty($post_type_object)){
                echo '<li><a  href="' .  esc_url($post_type_archive) . '" title="' .  esc_attr($name_single) . '">' .  esc_html($name_single) . '</a></li>';
                echo '<li> ' .esc_html($separator) . ' </li>';
			  }
              
            }
			if(get_queried_object()){
             $custom_tax_name =  !empty(get_queried_object()->name)?get_queried_object()->name:'';
             echo '<li ><strong>' .  esc_html($custom_tax_name) . '</strong></li>';
			}
			
			 
               
        } else if ( is_single() ) {
              
            // If post is a custom post type
            $post_type = get_post_type();
 
            // If it is a custom post type display name and link
            if($post_type != 'post') {
                  
                $post_type_object = get_post_type_object($post_type);
                $post_type_archive = get_post_type_archive_link($post_type);
              
				$name_single= !empty($post_type_object->labels->name)?$post_type_object->labels->name:'';
				 
                echo '<li><a href="' . esc_url($post_type_archive) . '" title="' . esc_attr($name_single) . '">' . esc_html($name_single) . '</a></li>';
                echo '<li> ' . esc_html($separator) . ' </li>';
              
            }
              
            // Get post category info
          	if( $post_type==='product'){
				
				$category =  wp_get_post_terms(get_the_ID(),"product_cat");
			}else{
				$category = get_the_category();
			}
            if(!empty($category)) {
              
                // Get last category post is in
                $last_category = end($category);
                  
				  
				  
               	if($post_type==='product'){
					$term = get_term($last_category->term_id, 'product_cat');
					$get_cat_parents = rtrim(get_term_parents_list($term->term_id, 'product_cat', array('format' => 'name', 'separator' => ',')), ',');
				}else{
					$get_cat_parents = rtrim(get_category_parents($last_category->term_id, true, ','),',');
 				}
									$cat_parents = explode(',',$get_cat_parents);

                // Loop through parent categories and store in variable $cat_display
                $cat_display = '';
                foreach($cat_parents as $parents) {
                    $cat_display .= '<li>'.wp_kses($parents,vb_kses()).'</li>';
                    $cat_display .= '<li> ' . wp_kses($separator,vb_kses()) . ' </li>';
                }
             
            }
 
              
            // Check if the post is in a category
            if(!empty($last_category)) {
                echo wp_kses($cat_display,vb_kses());
                echo wp_kses('<li><strong title="' . get_the_title() . '">' . get_the_title() . '</strong></li>',vb_kses());
                  
            // Else if post is in a custom taxonomy
            } else if(!empty($cat_id)) {
                  
                echo '<li><a href="' . esc_url($cat_link) . '" title="' . esc_attr($cat_name) . '">' . esc_html($cat_name) . '</a></li>';
                echo '<li> ' .  esc_html($separator) . ' </li>';
                echo wp_kses('<li><strong title="' . get_the_title() . '">' . get_the_title() . '</strong></li>',vb_kses());
              
            } else {
                  
                echo wp_kses('<li><strong title="' . get_the_title() . '">' . get_the_title() . '</strong></li>',vb_kses());
                  
            }
              
        } else if ( is_category() ) {
               
            // Category page
            echo wp_kses('<li><strong>' . single_cat_title('', false) . '</strong></li>',vb_kses());
               
        } else if ( is_page() ) {
               
            // Standard page
            if( $post->post_parent ){
                   
                // If child page, get parents 
                $anc = get_post_ancestors( $post->ID );
                   
                // Get parents in the right order
                $anc = array_reverse($anc);
                   
                // Parent page loop
			if ( !isset( $parents ) ) $parents = null;
                foreach ( $anc as $ancestor ) {
                    $parents .= '<li><a href="' . get_permalink($ancestor) . '" title="' . get_the_title($ancestor) . '">' . get_the_title($ancestor) . '</a></li>';
                    $parents .= '<li> ' .  esc_html($separator) . ' </li>';
                }
                   
                // Display parent pages
                echo wp_kses($parents,vb_kses());
                   
                // Current page
                echo wp_kses('<li><strong title="' . get_the_title() . '"> ' . get_the_title() . '</strong></li>',vb_kses());
                   
            } else {
                   
                // Just display current page if not parents
                echo wp_kses('<li><strong> ' . get_the_title() . '</strong></li>',vb_kses());
                   
            }
               
        } else if ( is_tag() ) {
               
            // Tag page
               
            // Get tag information
            $term_id        = get_query_var('tag_id');
            $taxonomy       = 'post_tag';
            $args           = 'include=' . $term_id;
			$args['taxonomy'] = $taxonomy;
			$terms = get_terms( $args );
            $get_term_id    = $terms[0]->term_id;
            $get_term_slug  = $terms[0]->slug;
            $get_term_name  = $terms[0]->name;
               
            // Display the tag name
            echo '<li><strong>' . esc_html($get_term_name) . '</strong></li>';
           
        } elseif ( is_day() ) {
               
            // Day archive
               
            // Year link
            echo wp_kses('<li><a href="' . get_year_link( get_the_time('Y') ) . '" title="' . get_the_time('Y') . '">' . get_the_time('Y') . ' '.esc_html($archives).'</a></li>',vb_kses());
            echo '<li> ' .  esc_html($separator) . ' </li>';
               
            // Month link
            echo wp_kses('<li><a title="' . get_the_time('M') . '">' . get_the_time('M') . ' '.esc_html($archives).'</a></li>',vb_kses());
            echo '<li> ' .  esc_html($separator) . ' </li>';
               
            // Day display
            echo wp_kses('<li> ' . get_the_time('jS') . ' ' . get_the_time('M') . ' '.esc_html($archives).'</strong></li>',vb_kses());
               
        } else if ( is_month() ) {
               
            // Month Archive
               
            // Year link
            echo wp_kses('<li><a href="' . get_year_link( get_the_time('Y') ) . '" title="' . get_the_time('Y') . '">' . get_the_time('Y') . ' '.esc_html($archives).'</a></li>',vb_kses());
            echo wp_kses('<li> ' .  esc_html($separator) . ' </li>');
               
            // Month display
            echo wp_kses('<li><strong title="' . get_the_time('M') . '">' . get_the_time('M') . ' '.esc_html($archives).'</strong></li>',vb_kses());
               
        } else if ( is_year() ) {
               
            // Display year archive
            echo wp_kses('<li><strong  title="' . get_the_time('Y') . '">' . get_the_time('Y') . ' '.esc_html($archives).'</strong></li>',vb_kses());
               
        } else if ( is_author() ) {
               
            // Auhor archive
               
            // Get the author information
            global $author;
            $userdata = get_userdata( $author );
               
            // Display author name
            echo wp_kses('<li><strong title="' . esc_attr($userdata->display_name) . '">' . esc_html($t_author).' ' . esc_html($userdata->display_name) . '</strong></li>',vb_kses());
           
        } else if ( get_query_var('paged') ) {
               
            // Paginated archives
            echo wp_kses('<li><strong title="'.esc_html($t_page).' ' . get_query_var('paged') . '">'.esc_html($t_page) . ' ' . get_query_var('paged') . '</strong></li>',vb_kses());
               
        } else if ( is_search() ) {
           
            // Search results page
            echo wp_kses('<li><strong title="'.esc_html($search_for).' ' . get_search_query() . '">'.esc_html($search_for).' ' . get_search_query() . '</strong></li>',vb_kses());
           
        } elseif ( is_404() ) {
               
            // 404 page
            echo '<li>' . wp_kses( $t_404,vb_kses()). '</li>';
        }
       
        echo '</ul>';
     
            
	}
} 
}