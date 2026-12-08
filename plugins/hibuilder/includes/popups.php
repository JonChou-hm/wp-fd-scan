<?php
if(!defined('ABSPATH')) exit;

/** Whether the current request is for the popup admin screen. */
function hibuilder_is_popup_admin_screen(){
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen routing; no data is changed.
 return sanitize_key(wp_unslash($_GET['hibuilder_type'] ?? '')) === 'popup';
}

/** Whether WordPress is rendering the frontend inside the Site Editor canvas. */
function hibuilder_is_site_editor_preview(){
 if(!is_user_logged_in() || !current_user_can('edit_theme_options')) return false;
 if(is_customize_preview()) return true;
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request context used only to suppress frontend popups in an editor preview.
 if(sanitize_key(wp_unslash($_GET['canvas'] ?? '')) === 'edit') return true;
 $referer = wp_get_referer();
 if(!$referer && isset($_SERVER['HTTP_REFERER'])) $referer = esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']));
 $path = $referer ? (string) wp_parse_url($referer, PHP_URL_PATH) : '';
 return $path !== '' && basename($path) === 'site-editor.php';
}

/** Return enabled popup templates whose display rules match this request. */
function hibuilder_get_active_popup_ids(){
 static $ids = null;
 if($ids !== null) return $ids;
 if((is_admin() && !wp_doing_ajax()) || hibuilder_is_site_editor_preview()) return $ids = [];
 $candidates = get_posts([
   'post_type' => 'hibuilder_template',
   'post_status' => 'publish',
   'posts_per_page' => -1,
   'fields' => 'ids',
   'orderby' => 'modified',
   'order' => 'DESC',
   'no_found_rows' => true,
   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Popup type is stored as post meta and must constrain this frontend query.
   'meta_query' => [[
     'key' => HIBUILDER_TEMPLATE_TYPE_META_KEY,
     'value' => 'popup',
   ]],
 ]);
 $ids = [];
 foreach($candidates as $popup_id){
   if(get_post_meta($popup_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) === '0') continue;
   if(!hibuilder_template_matches_request($popup_id)) continue;
   if(trim((string) get_post_meta($popup_id, HIBUILDER_LAYOUT_META_KEY, true)) === '') continue;
   $ids[] = (int) $popup_id;
 }
 return $ids;
}

/** Separate Popup and Header & Footer into their own admin menu screens. */
add_action('pre_get_posts', function($query){
 if(!is_admin() || !$query->is_main_query() || $query->get('post_type') !== 'hibuilder_template') return;
 $popup_screen = hibuilder_is_popup_admin_screen();
 $query->set('meta_query', $popup_screen ? [[
   'key' => HIBUILDER_TEMPLATE_TYPE_META_KEY,
   'value' => 'popup',
 ]] : [[
   'relation' => 'OR',
   ['key' => HIBUILDER_TEMPLATE_TYPE_META_KEY, 'compare' => 'NOT EXISTS'],
   ['key' => HIBUILDER_TEMPLATE_TYPE_META_KEY, 'value' => ['header', 'footer'], 'compare' => 'IN'],
 ]]);
});

/** Count only the template records shown in the current Header/Footer or Popup section. */
function hibuilder_admin_template_view_count($status, $mine = false){
 $popup_screen = hibuilder_is_popup_admin_screen();
 $meta_query = $popup_screen ? [[
   'key' => HIBUILDER_TEMPLATE_TYPE_META_KEY,
   'value' => 'popup',
 ]] : [[
   'relation' => 'OR',
   ['key' => HIBUILDER_TEMPLATE_TYPE_META_KEY, 'compare' => 'NOT EXISTS'],
   ['key' => HIBUILDER_TEMPLATE_TYPE_META_KEY, 'value' => ['header', 'footer'], 'compare' => 'IN'],
 ]];
 $query = new WP_Query([
   'post_type' => 'hibuilder_template',
   'post_status' => $status,
   'posts_per_page' => 1,
   'fields' => 'ids',
   'no_found_rows' => false,
   'author' => $mine ? get_current_user_id() : 0,
   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Template types share a post type and are separated by this indexed admin query.
   'meta_query' => $meta_query,
 ]);
 return (int) $query->found_posts;
}

add_filter('views_edit-hibuilder_template', function($views){
 foreach($views as $key => $view){
   $status = in_array($key, ['all', 'mine'], true) ? 'any' : sanitize_key($key);
   $count = hibuilder_admin_template_view_count($status, $key === 'mine');
   if($count === 0 && $key !== 'all'){
     unset($views[$key]);
     continue;
   }
   $views[$key] = preg_replace('/(<span class="count">\()[^<]*(\)<\/span>)/', '${1}'.number_format_i18n($count).'${2}', $view, 1);
   if(hibuilder_is_popup_admin_screen()){
     $views[$key] = preg_replace_callback('/href="([^"]+)"/', function($matches){
       return 'href="'.esc_url(add_query_arg('hibuilder_type', 'popup', html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'))).'"';
     }, $views[$key], 1);
   }
 }
 return $views;
});

/* Keep the native Add New link in popup context. Doing this server-side avoids
 * a race where the unmodified Header/Footer URL can be opened before JS runs. */
add_filter('admin_url', function($url, $path){
 if(!hibuilder_is_popup_admin_screen()) return $url;
 $normalized_path = ltrim((string) $path, '/');
 if($normalized_path !== 'post-new.php?post_type=hibuilder_template') return $url;
 return add_query_arg('hibuilder_type', 'popup', $url);
}, 10, 2);

add_action('current_screen', function($screen){
 if(!$screen || $screen->post_type !== 'hibuilder_template' || !hibuilder_is_popup_admin_screen()) return;
 $object = get_post_type_object('hibuilder_template');
 if(!$object || !$object->labels) return;
 $object->label = __('Popups', 'hibuilder');
 $object->labels->name = __('Popups', 'hibuilder');
 $object->labels->singular_name = __('Popup', 'hibuilder');
 $object->labels->add_new = __('Add Popup', 'hibuilder');
 $object->labels->add_new_item = __('Add New Popup', 'hibuilder');
 $object->labels->edit_item = __('Edit Popup', 'hibuilder');
 $object->labels->new_item = __('New Popup', 'hibuilder');
 $object->labels->view_item = __('View Popup', 'hibuilder');
 $object->labels->search_items = __('Search Popups', 'hibuilder');
 $object->labels->not_found = __('No popups found.', 'hibuilder');
 $object->labels->not_found_in_trash = __('No popups found in Trash.', 'hibuilder');
 $object->labels->all_items = __('Popups', 'hibuilder');
});

add_action('wp_insert_post', function($post_id, $post, $update){
 if($update || $post->post_type !== 'hibuilder_template') return;
 if(!hibuilder_is_popup_admin_screen()) return;
 update_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, 'popup');
 update_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, '0');
}, 10, 3);

add_filter('admin_title', function($title){
 if(get_current_screen() && get_current_screen()->id === 'edit-hibuilder_template' && hibuilder_is_popup_admin_screen()){
   return __('Popups', 'hibuilder').' &lsaquo; '.$title;
 }
 return $title;
});

add_filter('parent_file', function($parent_file){
 if(get_current_screen() && get_current_screen()->post_type === 'hibuilder_template' && hibuilder_is_popup_admin_screen()) return 'hibuilder';
 return $parent_file;
});

add_filter('submenu_file', function($submenu_file){
 if(get_current_screen() && get_current_screen()->post_type === 'hibuilder_template' && hibuilder_is_popup_admin_screen()) return 'hibuilder-popups';
 return $submenu_file;
});

/** Add popup controls to the list table so common settings do not require opening the builder. */
add_filter('manage_hibuilder_template_posts_columns', function($columns){
 if(!hibuilder_is_popup_admin_screen()) return $columns;
 return [
   'cb' => $columns['cb'],
   'title' => $columns['title'],
   'hibuilder_status' => __('Enable / Disable', 'hibuilder'),
   'hibuilder_click_trigger' => __('Trigger', 'hibuilder'),
   'hibuilder_condition' => $columns['hibuilder_condition'],
   'date' => $columns['date'],
 ];
}, 20);

add_action('manage_hibuilder_template_posts_custom_column', function($column, $post_id){
 if(!hibuilder_is_popup_admin_screen()) return;
 if(get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) !== 'popup') return;

 if($column === 'hibuilder_status'){
   $enabled = get_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) !== '0';
   /* translators: %s: Popup title. */
   $accessible_label = sprintf(__('Enable %s', 'hibuilder'), get_the_title($post_id));
   echo '<label class="hibuilder-popup-toggle"><span class="screen-reader-text">'.esc_html($accessible_label).'</span><input type="checkbox" class="hibuilder-popup-toggle-input" data-post-id="'.esc_attr($post_id).'" '.checked($enabled, true, false).' role="switch" aria-checked="'.($enabled ? 'true' : 'false').'"><span class="hibuilder-popup-toggle-track" aria-hidden="true"></span><span class="hibuilder-popup-toggle-status">'.($enabled ? esc_html__('Enabled', 'hibuilder') : esc_html__('Disabled', 'hibuilder')).'</span></label>';
 }

 if($column === 'hibuilder_click_trigger'){
   $settings = hibuilder_get_page_settings($post_id);
   $trigger_type = $settings['popup_trigger'] ?? 'click';
   $trigger_labels = [
     'click' => __('Button or Link Click', 'hibuilder'),
     'load' => __('On Page Load', 'hibuilder'),
     'delay' => __('After a Delay', 'hibuilder'),
   ];
   echo '<span class="hibuilder-popup-trigger-type">'.esc_html($trigger_labels[$trigger_type] ?? $trigger_labels['click']).'</span>';
   if($trigger_type !== 'click') return;
   $trigger = '#hb-popup-'.absint($post_id);
   echo '<span class="hibuilder-popup-trigger"><code>'.esc_html($trigger).'</code><button type="button" class="button button-small hibuilder-copy-popup-trigger" data-trigger="'.esc_attr($trigger).'">'.esc_html__('Copy', 'hibuilder').'</button></span>';
 }
}, 20, 2);

add_action('wp_ajax_hibuilder_toggle_popup', function(){
 check_ajax_referer('hibuilder_toggle_popup', 'nonce');
 $post_id = absint($_POST['post_id'] ?? 0);
 if(!$post_id || !current_user_can('edit_post', $post_id)) wp_send_json_error(['message' => __('You are not allowed to edit this popup.', 'hibuilder')], 403);
 if(get_post_type($post_id) !== 'hibuilder_template' || get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) !== 'popup') wp_send_json_error(['message' => __('Invalid popup.', 'hibuilder')], 400);
 $enabled = !empty($_POST['enabled']);
 update_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, $enabled ? '1' : '0');
 wp_send_json_success(['enabled' => $enabled, 'label' => $enabled ? __('Enabled', 'hibuilder') : __('Disabled', 'hibuilder')]);
});

add_action('admin_head-edit.php', function(){
 $screen = get_current_screen();
 if(!$screen || $screen->id !== 'edit-hibuilder_template' || !hibuilder_is_popup_admin_screen()) return;
 ?>
 <style>
  .column-hibuilder_status{width:170px}.column-hibuilder_click_trigger{width:240px}
  .hibuilder-popup-toggle{display:inline-flex;align-items:center;gap:8px;cursor:pointer}.hibuilder-popup-toggle input{position:absolute;width:1px;height:1px;opacity:0}.hibuilder-popup-toggle-track{position:relative;width:36px;height:20px;border-radius:999px;background:#8c8f94;transition:.18s}.hibuilder-popup-toggle-track:after{content:"";position:absolute;top:3px;left:3px;width:14px;height:14px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.25);transition:.18s}.hibuilder-popup-toggle input:checked+.hibuilder-popup-toggle-track{background:#2271b1}.hibuilder-popup-toggle input:checked+.hibuilder-popup-toggle-track:after{transform:translateX(16px)}.hibuilder-popup-toggle input:focus-visible+.hibuilder-popup-toggle-track{outline:2px solid #2271b1;outline-offset:2px}.hibuilder-popup-toggle.is-saving{opacity:.6;pointer-events:none}.hibuilder-popup-trigger-type{display:block;margin-bottom:6px;font-weight:600}.hibuilder-popup-trigger{display:flex;align-items:center;gap:6px}.hibuilder-popup-trigger code{white-space:nowrap}.hibuilder-copy-popup-trigger{min-width:52px}
 </style>
 <?php
});

add_action('admin_footer-edit.php', function(){
 $screen = get_current_screen();
 if(!$screen || $screen->id !== 'edit-hibuilder_template' || !hibuilder_is_popup_admin_screen()) return;
 $nonce = wp_create_nonce('hibuilder_toggle_popup');
 ?>
 <script>
 document.addEventListener('DOMContentLoaded',function(){
   document.addEventListener('change',function(event){
     var input=event.target.closest('.hibuilder-popup-toggle-input');if(!input)return;
     var label=input.closest('.hibuilder-popup-toggle'),status=label.querySelector('.hibuilder-popup-toggle-status'),enabled=input.checked;
     label.classList.add('is-saving');input.setAttribute('aria-checked',enabled?'true':'false');
     var body=new URLSearchParams({action:'hibuilder_toggle_popup',nonce:<?php echo wp_json_encode($nonce); ?>,post_id:input.dataset.postId,enabled:enabled?'1':''});
     fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()}).then(function(response){return response.json()}).then(function(result){
       if(!result.success)throw new Error(result.data&&result.data.message||'Unable to update popup.');status.textContent=result.data.label;
     }).catch(function(error){input.checked=!enabled;input.setAttribute('aria-checked',input.checked?'true':'false');window.alert(error.message);}).finally(function(){label.classList.remove('is-saving')});
   });
   document.addEventListener('click',function(event){
     var button=event.target.closest('.hibuilder-copy-popup-trigger');if(!button)return;
     var value=button.dataset.trigger,original=button.textContent;
     var copied=navigator.clipboard&&window.isSecureContext?navigator.clipboard.writeText(value):new Promise(function(resolve,reject){var area=document.createElement('textarea');area.value=value;area.style.position='fixed';area.style.opacity='0';document.body.appendChild(area);area.select();try{document.execCommand('copy')?resolve():reject(new Error('Copy failed'));}catch(error){reject(error)}area.remove()});
     copied.then(function(){button.textContent=<?php echo wp_json_encode(__('Copied!', 'hibuilder')); ?>;window.setTimeout(function(){button.textContent=original},1500)}).catch(function(){window.prompt(<?php echo wp_json_encode(__('Copy this popup trigger:', 'hibuilder')); ?>,value)});
   });
 });
 </script>
 <?php
});

/** Output all matching popups once, hidden until their trigger opens them. */
function hibuilder_output_popups(){
 if(hibuilder_is_builder_mode()) return;
 foreach(hibuilder_get_active_popup_ids() as $popup_id){
   $layout = (string) get_post_meta($popup_id, HIBUILDER_LAYOUT_META_KEY, true);
   $layout = hibuilder_normalize_responsive_css_colors($layout);
   $layout = hibuilder_apply_saved_column_styles(wp_kses($layout, hibuilder_allowed_html()));
   $layout = hibuilder_render_post_widgets($layout);
   $layout = hibuilder_render_shortcode_widgets($layout);
   $layout = hibuilder_render_header_widgets($layout);
   $layout = hibuilder_render_woocommerce_widgets(hibuilder_prepare_public_layout($layout));
   $settings = hibuilder_get_page_settings($popup_id);
   $style = '--hb-popup-width:'.$settings['popup_width'].';--hb-popup-overlay:'.$settings['popup_overlay_color'].';--hb-popup-overlay-opacity:'.$settings['popup_overlay_opacity'].';--hb-popup-z:'.$settings['template_z_index'].';--hb-popup-animation-duration:'.$settings['popup_animation_duration'].'s;--hb-popup-animation-delay:'.$settings['popup_animation_delay'].'s;--hb-popup-card-background:'.$settings['popup_card_background'].';--hb-popup-card-border-color:'.$settings['popup_card_border_color'].';--hb-popup-card-border-width:'.$settings['popup_card_border_width'].'px;--hb-popup-card-radius:'.$settings['popup_card_radius'].'px;--hb-popup-card-padding:'.$settings['popup_card_padding'].'px;--hb-popup-close-size:'.$settings['popup_close_size'].'px;--hb-popup-close-color:'.$settings['popup_close_color'].';--hb-popup-close-background:'.$settings['popup_close_background'].';--hb-popup-close-hover-color:'.$settings['popup_close_hover_color'].';--hb-popup-close-hover-background:'.$settings['popup_close_hover_background'].';--hb-popup-close-radius:'.$settings['popup_close_radius'].'%;';
   echo '<div id="hb-popup-'.esc_attr($popup_id).'" class="hb-popup hb-popup-position-'.esc_attr($settings['popup_position']).' hb-popup-animation-'.esc_attr($settings['popup_animation']).' hb-popup-shadow-'.esc_attr($settings['popup_card_shadow']).' hb-popup-close-'.esc_attr($settings['popup_close_position']).'" role="dialog" aria-modal="true" aria-label="'.esc_attr(get_the_title($popup_id)).'" aria-hidden="true" hidden data-hb-popup-id="'.esc_attr($popup_id).'" data-hb-popup-trigger="'.esc_attr($settings['popup_trigger']).'" data-hb-popup-delay="'.esc_attr($settings['popup_delay']).'" data-hb-popup-frequency="'.esc_attr($settings['popup_frequency']).'" data-hb-popup-close-overlay="'.esc_attr($settings['popup_close_overlay']).'" data-hb-popup-close-escape="'.esc_attr($settings['popup_close_escape']).'" style="'.esc_attr($style).'">';
   echo '<div class="hb-popup-backdrop" data-hb-popup-close></div><div class="hb-popup-dialog"><button class="hb-popup-close" type="button" data-hb-popup-close aria-label="'.esc_attr__('Close popup', 'hibuilder').'">&times;</button><div class="hibuilder-layout hibuilder-popup-layout hibuilder-page-'.esc_attr($popup_id).'">'.$layout.'</div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
 }
}
add_action('wp_footer', 'hibuilder_output_popups', 8);

add_action('wp_enqueue_scripts', function(){
 if(empty(hibuilder_get_active_popup_ids())) return;
 $plugin_file = dirname(__DIR__).'/hibuilder.php';
 $base = plugin_dir_path($plugin_file);
 $url = plugin_dir_url($plugin_file);
 wp_enqueue_style('hibuilder-popups', $url.'assets/css/popups.css', ['hibuilder-css'], (string) filemtime($base.'assets/css/popups.css'));
 wp_enqueue_script('hibuilder-popups', $url.'assets/js/popups.js', [], (string) filemtime($base.'assets/js/popups.js'), true);
 foreach(hibuilder_get_active_popup_ids() as $popup_id){
   $custom_css = hibuilder_get_page_settings($popup_id)['custom_css'];
   if($custom_css !== '') wp_add_inline_style('hibuilder-popups', $custom_css);
 }
});

