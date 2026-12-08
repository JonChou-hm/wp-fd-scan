<?php
if(!defined('ABSPATH')) exit;

/** Build context-aware breadcrumb items for the current public request. */
function hibuilder_breadcrumb_items(){
 $items = [['label'=>__('Home', 'hibuilder'), 'url'=>home_url('/')]];
 if(is_front_page()) return $items;

 if(is_singular()){
   $post = get_queried_object();
   if(!$post instanceof WP_Post) return $items;
   if($post->post_type === 'page'){
     foreach(array_reverse(get_post_ancestors($post)) as $ancestor_id){
       $items[] = ['label'=>get_the_title($ancestor_id), 'url'=>get_permalink($ancestor_id)];
     }
   } elseif($post->post_type === 'post'){
     $posts_page = (int) get_option('page_for_posts');
     if($posts_page) $items[] = ['label'=>get_the_title($posts_page), 'url'=>get_permalink($posts_page)];
     $categories = get_the_category($post->ID);
     if($categories){
       $category = $categories[0];
       foreach(array_reverse(get_ancestors($category->term_id, 'category')) as $ancestor_id){
         $term = get_term($ancestor_id, 'category');
         if($term && !is_wp_error($term)) $items[] = ['label'=>$term->name, 'url'=>get_term_link($term)];
       }
       $items[] = ['label'=>$category->name, 'url'=>get_term_link($category)];
     }
   } else {
     $object = get_post_type_object($post->post_type);
     if($object && !empty($object->has_archive)) $items[] = ['label'=>$object->labels->name, 'url'=>get_post_type_archive_link($post->post_type)];
   }
   $items[] = ['label'=>get_the_title($post), 'url'=>''];
 } elseif(is_category() || is_tag() || is_tax()){
   $term = get_queried_object();
   if($term instanceof WP_Term){
     if(is_taxonomy_hierarchical($term->taxonomy)){
       foreach(array_reverse(get_ancestors($term->term_id, $term->taxonomy)) as $ancestor_id){
         $ancestor = get_term($ancestor_id, $term->taxonomy);
         if($ancestor && !is_wp_error($ancestor)) $items[] = ['label'=>$ancestor->name, 'url'=>get_term_link($ancestor)];
       }
     }
     $items[] = ['label'=>$term->name, 'url'=>''];
   }
 } elseif(is_post_type_archive()){
   $object = get_queried_object();
   $items[] = ['label'=>$object && isset($object->labels->name) ? $object->labels->name : post_type_archive_title('', false), 'url'=>''];
 } elseif(is_search()){
   /* translators: %s: Search query entered by the visitor. */
   $items[] = ['label'=>sprintf(__('Search: %s', 'hibuilder'), get_search_query()), 'url'=>''];
 } elseif(is_404()){
   $items[] = ['label'=>__('Page not found', 'hibuilder'), 'url'=>''];
 } elseif(is_date()){
   if(is_day()){
     $items[] = ['label'=>get_the_date('Y'), 'url'=>get_year_link((int) get_the_date('Y'))];
     $items[] = ['label'=>get_the_date('F'), 'url'=>get_month_link((int) get_the_date('Y'), (int) get_the_date('m'))];
     $items[] = ['label'=>get_the_date('j'), 'url'=>''];
   } elseif(is_month()){
     $items[] = ['label'=>get_the_date('Y'), 'url'=>get_year_link((int) get_the_date('Y'))];
     $items[] = ['label'=>get_the_date('F'), 'url'=>''];
   } else $items[] = ['label'=>get_the_date('Y'), 'url'=>''];
 } elseif(is_author()){
   $author = get_queried_object();
   $items[] = ['label'=>$author && isset($author->display_name) ? $author->display_name : __('Author', 'hibuilder'), 'url'=>''];
 } elseif(is_home()){
   $posts_page = (int) get_option('page_for_posts');
   $items[] = ['label'=>$posts_page ? get_the_title($posts_page) : __('Blog', 'hibuilder'), 'url'=>''];
 }
 return array_values(array_filter($items, static function($item){ return trim((string) ($item['label'] ?? '')) !== ''; }));
}

function hibuilder_breadcrumb_markup($separator = '/', $show_home = true, $home_label = ''){
 $items = hibuilder_breadcrumb_items();
 if(!$show_home) array_shift($items);
 if($home_label !== '' && $show_home && isset($items[0])) $items[0]['label'] = $home_label;
 if(!$items) return '';
 $parts = [];
 $last = count($items) - 1;
 foreach($items as $index=>$item){
   $label = esc_html($item['label']);
   if($index !== $last && !empty($item['url'])) $parts[] = '<a class="hb-breadcrumb-link" href="'.esc_url($item['url']).'">'.$label.'</a>';
   else $parts[] = '<span class="hb-breadcrumb-current"'.($index === $last ? ' aria-current="page"' : '').'>'.$label.'</span>';
 }
 return implode('<span class="hb-breadcrumb-separator" aria-hidden="true">'.esc_html($separator).'</span>', $parts);
}

/** Replace saved editor previews with request-aware breadcrumb navigation. */
function hibuilder_render_breadcrumbs($layout){
 return preg_replace_callback('/<nav\b([^>]*)class=(["\'])([^"\']*\bhb-breadcrumb\b[^"\']*)\2([^>]*)>.*?<\/nav>/is', function($matches){
   $attributes = $matches[1].' '.$matches[4];
   $read = static function($name, $default = '') use ($attributes){
     return preg_match('/\b'.preg_quote($name, '/').'=(["\'])(.*?)\1/i', $attributes, $match) ? html_entity_decode($match[2], ENT_QUOTES, 'UTF-8') : $default;
   };
   $separator = mb_substr(wp_strip_all_tags($read('data-hb-breadcrumb-separator', '/')), 0, 8);
   $show_home = $read('data-hb-breadcrumb-show-home', '1') !== '0';
   $home_label = mb_substr(sanitize_text_field($read('data-hb-breadcrumb-home-label', 'Home')), 0, 80);
   $style = preg_replace('/[{}<>]/', '', $read('style'));
   return '<nav class="'.esc_attr($matches[3]).'" aria-label="'.esc_attr__('Breadcrumb', 'hibuilder').'" data-hb-breadcrumb-separator="'.esc_attr($separator).'" data-hb-breadcrumb-show-home="'.($show_home ? '1' : '0').'" data-hb-breadcrumb-home-label="'.esc_attr($home_label).'" style="'.esc_attr($style).'">'.hibuilder_breadcrumb_markup($separator, $show_home, $home_label).'</nav>';
 }, $layout);
}
