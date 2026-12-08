<?php
/** Render an editable card for each post in the current category archive. */
if(!defined('ABSPATH')) exit;

add_action('wp_enqueue_scripts', function(){
 $template_id = get_queried_object_id();
 if(get_post_type($template_id) !== 'hibuilder_global' || !hibuilder_is_builder_mode($template_id)) return;
 $samples = [];
 foreach(get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => ['date' => 'DESC', 'ID' => 'DESC'], 'has_password' => false]) as $entry){
   $samples[] = [
     'heading' => hibuilder_dynamic_heading_fields('post', $entry->ID),
     'text' => ['content' => hibuilder_dynamic_text_content('post', 'content', $entry->ID), 'excerpt' => hibuilder_dynamic_text_content('post', 'excerpt', $entry->ID)],
     'image' => hibuilder_dynamic_image_data('post', $entry->ID),
   ];
 }
 wp_enqueue_script('hibuilder-loop-preview', plugin_dir_url(__DIR__).'assets/js/category-loop-preview.js', ['hibuilder-js'], (string) filemtime(__DIR__.'/../assets/js/category-loop-preview.js'), true);
 wp_localize_script('hibuilder-loop-preview', 'hibuilderLoopPreview', ['posts' => $samples, 'total' => (int) wp_count_posts('post')->publish, 'perPage' => max(1, (int) get_option('posts_per_page'))]);
}, 110);

function hibuilder_render_category_loops($layout, $preview = false){
 if((!is_category() && !$preview) || strpos($layout, 'hb-category-loop') === false) return $layout;
 global $wp_query;
 // Archive rendering always uses WordPress's main category query. A direct
 // template preview has a template post in that query, so use sample posts.
 $loop_query = is_category() ? $wp_query : new WP_Query(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => max(1, (int) get_option('posts_per_page')), 'paged' => max(1, (int) get_query_var('paged')), 'ignore_sticky_posts' => true]);
 $document = new DOMDocument('1.0', 'UTF-8');
 $previous_errors = libxml_use_internal_errors(true);
 $document->loadHTML('<?xml encoding="UTF-8"><div id="hb-loop-root">'.$layout.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
 libxml_clear_errors();
 libxml_use_internal_errors($previous_errors);
 $xpath = new DOMXPath($document);
 // Select outer loops before modifying the DOM. Replacing a parent's children
 // invalidates PHP DOMElement references to any nested loops in that subtree.
 $loops = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " hb-category-loop ") and not(ancestor::*[contains(concat(" ", normalize-space(@class), " "), " hb-category-loop ")])]');
 foreach(iterator_to_array($loops) as $loop_index => $loop){
   $results = $loop_query;
   $page_key = 'hb_loop_page_'.($loop_index + 1);
   $per_page = max(0, min(50, (int) $loop->getAttribute('data-hb-loop-per-page')));
   $current_page = max(1, (int) get_query_var('paged'));
   if($per_page){
     // This public GET parameter only selects a read-only archive page; it does not change server state.
     $current_page = max(1, absint(wp_unslash($_GET[$page_key] ?? 1))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
     $args = ['post_type'=>'post', 'post_status'=>'publish', 'posts_per_page'=>$per_page, 'paged'=>$current_page, 'ignore_sticky_posts'=>true];
     if(is_category()) $args['cat'] = get_queried_object_id();
     $results = new WP_Query($args);
   }
   $pagination_style = '';
   foreach(['color'=>'#17345b', 'background'=>'#ffffff', 'hover-color'=>'#ffffff', 'hover-background'=>'#17345b'] as $name=>$default){
     $value = sanitize_hex_color($loop->getAttribute('data-hb-loop-link-'.$name)) ?: $default;
     $pagination_style .= '--hb-loop-link-'.$name.':'.$value.';';
   }
   foreach(['size'=>14, 'padding'=>0, 'radius'=>0] as $name=>$default){
     $raw = $loop->getAttribute('data-hb-loop-link-'.$name);
     $value = $raw === '' ? $default : max($name === 'size' ? 8 : 0, min(60, (int) $raw));
     $pagination_style .= '--hb-loop-link-'.$name.':'.$value.'px;';
   }
   $alignment = $loop->getAttribute('data-hb-loop-link-align') ?: 'left';
   foreach(hibuilder_responsive_devices() as $device){
     $override = $loop->getAttribute('data-hb-loop-link-align-'.$device);
     if(in_array($override, ['left','center','right'], true)) $alignment = $override;
     $pagination_style .= '--hb-loop-link-align-'.$device.':'.(['left'=>'flex-start','center'=>'center','right'=>'flex-end'][$alignment] ?? 'flex-start').';';
   }
   foreach(['color'=>'#17345b', 'background'=>'#ffffff', 'active-color'=>'#ffffff', 'active-background'=>'#17345b'] as $name=>$default){
     $value = sanitize_hex_color($loop->getAttribute('data-hb-loop-page-'.$name)) ?: $default;
     $pagination_style .= '--hb-loop-page-'.$name.':'.$value.';';
   }
   foreach(['size'=>14, 'padding'=>10, 'radius'=>4, 'gap'=>6] as $name=>$default){
     $raw = $loop->getAttribute('data-hb-loop-page-'.$name);
     $value = $raw === '' ? $default : max($name === 'size' ? 8 : 0, min(60, (int) $raw));
     $pagination_style .= '--hb-loop-page-'.$name.':'.$value.'px;';
   }
   $align = $loop->getAttribute('data-hb-loop-page-align');
   $pagination_style .= '--hb-loop-page-align:'.(['left'=>'flex-start','center'=>'center','right'=>'flex-end'][$align] ?? 'flex-start').';';
   foreach(['align'=>'left','color'=>'#17345b','background'=>'#ffffff','active-color'=>'#ffffff','active-background'=>'#17345b','size'=>14,'padding'=>10,'radius'=>4,'gap'=>6] as $name=>$default){
     $value = $loop->getAttribute('data-hb-loop-page-'.$name);
     if($value === '') $value = $default;
     foreach(hibuilder_responsive_devices() as $device){
       $override = $loop->getAttribute('data-hb-loop-page-'.$name.'-'.$device);
       if($override !== '') $value = $override;
       if($name === 'align') $safe = ['left'=>'flex-start','center'=>'center','right'=>'flex-end'][$value] ?? 'flex-start';
       elseif(is_int($default)) $safe = max($name === 'size' ? 8 : 0, min(60, (int) $value)).'px';
       else $safe = sanitize_hex_color($value) ?: $default;
       $pagination_style .= '--hb-loop-page-'.$name.'-'.$device.':'.$safe.';';
     }
   }
   $loop->setAttribute('style', rtrim($loop->getAttribute('style'), '; ').';'.$pagination_style);
   $columns = $xpath->query('./*[contains(concat(" ", normalize-space(@class), " "), " hb-columns ")]/*[contains(concat(" ", normalize-space(@class), " "), " hb-column ")]', $loop)->length;
   $columns = max(1, min(12, $columns));
   $desktop = max(1, min(12, (int) $loop->getAttribute('data-hb-loop-columns-desktop') ?: $columns));
   $laptop = max(1, min(12, (int) $loop->getAttribute('data-hb-loop-columns-laptop') ?: $desktop));
   $tablet = max(1, min(12, (int) $loop->getAttribute('data-hb-loop-columns-tablet') ?: min(2, $desktop)));
   $mobile = max(1, min(12, (int) $loop->getAttribute('data-hb-loop-columns-mobile') ?: 1));
   $loop->setAttribute('style', rtrim($loop->getAttribute('style'), '; ').';--hb-loop-columns:'.$desktop.';--hb-loop-laptop-columns:'.$laptop.';--hb-loop-tablet-columns:'.$tablet.';--hb-loop-mobile-columns:'.$mobile.';');
   // The editor's empty top-level columns indicate grid slots, not blank
   // columns to copy into every post. Preserve nested card layouts intact.
   $card_clone = $loop->cloneNode(true);
   // Nested loop markers must not become additional grids inside every card.
   // Work deepest-first so removing an empty parent cannot invalidate a node
   // that we still need to inspect.
   $nested_loops = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " hb-category-loop ")]', $card_clone);
   foreach(array_reverse(iterator_to_array($nested_loops)) as $nested_loop){
     $has_text = trim(str_replace("\xc2\xa0", ' ', $nested_loop->textContent)) !== '';
     $has_content = $xpath->query('.//*[self::img or self::video or self::audio or self::iframe or self::svg or self::form or self::input or self::hr or @data-hb-heading-query or @data-hb-text-query or @data-hb-image-query or (contains(concat(" ", normalize-space(@class), " "), " hb-item ") and @data-type and @data-type != "columns")]', $nested_loop)->length > 0;
     if(!$has_text && !$has_content){
       $nested_loop->parentNode->removeChild($nested_loop);
     } else {
       // Retain deliberately nested content as a regular column layout.
       $classes = preg_split('/\s+/', trim($nested_loop->getAttribute('class')));
       $nested_loop->setAttribute('class', implode(' ', array_diff($classes, ['hb-category-loop'])));
     }
   }
   $card_columns = $xpath->query('./*[contains(concat(" ", normalize-space(@class), " "), " hb-columns ")]/*[contains(concat(" ", normalize-space(@class), " "), " hb-column ")]', $card_clone);
   foreach(iterator_to_array($card_columns) as $column){
     $has_content = trim(str_replace("\xc2\xa0", ' ', $column->textContent)) !== '';
     $has_widgets = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " hb-item ") or self::img or self::video or self::iframe or self::svg or self::form or self::input or self::hr]', $column)->length > 0;
     if(!$has_content && !$has_widgets) $column->parentNode->removeChild($column);
   }
   $card = '';
   foreach($card_clone->childNodes as $child) $card .= $document->saveHTML($child);
   $rendered = '';
   $previous_context = $GLOBALS['hibuilder_loop_post_id'] ?? null;
   try {
     foreach($results->posts as $entry){
       $GLOBALS['hibuilder_loop_post_id'] = $entry->ID;
       $item = hibuilder_render_dynamic_images($card);
       $item = hibuilder_render_dynamic_text($item);
       $item = hibuilder_render_dynamic_headings($item);
       // Freeze resolved values before the surrounding template is rendered.
       $processor = new WP_HTML_Tag_Processor($item);
       while($processor->next_tag()){
         foreach(['data-hb-image-query', 'data-hb-text-query', 'data-hb-heading-query'] as $attribute) $processor->remove_attribute($attribute);
         // A copied card must not duplicate document IDs.
         if($processor->get_attribute('id')) $processor->set_attribute('id', $processor->get_attribute('id').'-post-'.$entry->ID);
       }
       $read_more = $loop->getAttribute('data-hb-loop-read-more') !== '0' ? '<a class="hb-category-loop-link" href="'.esc_url(get_permalink($entry)).'">'.esc_html__('Read more', 'hibuilder').'</a>' : '';
       $rendered .= '<article class="hb-category-loop-card">'.$processor->get_updated_html().$read_more.'</article>';
     }
   } finally {
     if($previous_context === null) unset($GLOBALS['hibuilder_loop_post_id']);
     else $GLOBALS['hibuilder_loop_post_id'] = $previous_context;
   }
   if($rendered === '') $rendered = '<p>'.esc_html__('No posts found in this category.', 'hibuilder').'</p>';
   $pagination_args = ['total'=>$results->max_num_pages, 'current'=>$current_page, 'type'=>'list'];
   if($per_page){
     $pagination_args['base'] = str_replace('987654321', '%#%', esc_url_raw(add_query_arg($page_key, 987654321, get_pagenum_link(1))));
     $pagination_args['format'] = '';
   }
   $pagination = $loop->getAttribute('data-hb-loop-pagination') === '0' ? '' : paginate_links($pagination_args);
   if($pagination) $rendered .= '<nav class="hb-category-loop-pagination" aria-label="'.esc_attr__('Posts pagination', 'hibuilder').'">'.$pagination.'</nav>';
   $fragment_document = new DOMDocument('1.0', 'UTF-8');
   $previous_errors = libxml_use_internal_errors(true);
   $fragment_document->loadHTML('<?xml encoding="UTF-8"><div id="hb-cards">'.$rendered.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
   libxml_clear_errors();
   libxml_use_internal_errors($previous_errors);
   while($loop->firstChild) $loop->removeChild($loop->firstChild);
   foreach(iterator_to_array($fragment_document->getElementById('hb-cards')->childNodes) as $child) $loop->appendChild($document->importNode($child, true));
 }
 $output = '';
 foreach($document->getElementById('hb-loop-root')->childNodes as $child) $output .= $document->saveHTML($child);
 return $output;
}
