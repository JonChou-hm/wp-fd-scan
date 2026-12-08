<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

	/**
	 * Generic recursive sanitizer.
	 * Kept for backward compatibility only, the plugin settings are sanitized by epn_sanitize_settings().
	 */
	if(!function_exists('sanitize_epn_data')){
		function sanitize_epn_data( $input ) {

			if(is_array($input)){

				$new_input = array();

				foreach ( $input as $key => $val ) {
					$new_input[ $key ] = (is_array($val)?sanitize_epn_data($val):sanitize_text_field( $val ));
				}

			}else{
				$new_input = sanitize_text_field($input);

				if(stripos($new_input, '@') && is_email($new_input)){
					$new_input = sanitize_email($new_input);
				}

				if(stripos($new_input, 'http') || wp_http_validate_url($new_input)){
					$new_input = esc_url($new_input);
				}
			}

			return $new_input;

		}
	}

	/**
	 * Default values of the plugin settings (option: epn_settings).
	 */
	if(!function_exists('epn_default_settings')){
		function epn_default_settings(){

			return array(
				'prev_text'          => '',
				'next_text'          => '',
				'enable_post_titles' => '0',
				'epn_sort_order'     => 'title',
			);

		}
	}

	/**
	 * Whitelist based sanitizer for the plugin settings.
	 * Unknown keys are dropped, every known key is validated.
	 *
	 * @param mixed $input Raw (already unslashed) settings.
	 * @param array $base  Settings to start from, so a partial update keeps the other values.
	 * @return array
	 */
	if(!function_exists('epn_sanitize_settings')){
		function epn_sanitize_settings($input, $base = array()){

			$out = (is_array($base) ? $base : array());

			if(is_array($input)){

				foreach(array('prev_text', 'next_text') as $key){

					if(array_key_exists($key, $input)){

						$value = (is_scalar($input[$key]) ? sanitize_text_field((string) $input[$key]) : '');
						$out[$key] = (function_exists('mb_substr') ? mb_substr($value, 0, 100) : substr($value, 0, 100));

					}

				}

				if(array_key_exists('enable_post_titles', $input)){

					$value = $input['enable_post_titles'];
					$out['enable_post_titles'] = (in_array($value, array(1, '1', true, 'on', 'true'), true) ? '1' : '0');

				}

				if(array_key_exists('epn_sort_order', $input)){

					$out['epn_sort_order'] = (in_array($input['epn_sort_order'], array('title', 'menu_order'), true) ? $input['epn_sort_order'] : 'title');

				}

			}

			$known = array_keys(epn_default_settings());

			foreach(array_keys($out) as $key){
				if(!in_array($key, $known, true)){
					unset($out[$key]);
				}
			}

			return wp_parse_args($out, epn_default_settings());

		}
	}

	if(!function_exists('epn_get')){

		function epn_get($key){

			$options = get_option('epn_settings');

			$ret = ((is_array($options) && isset($options[$key])) ? $options[$key] : '');

			return $ret;

		}

	}

	/**
	 * Legacy helper: IDs of the categories of the current post.
	 */
	if(!function_exists('epn_within_cat')){

		function epn_within_cat(){

			$categories = get_the_category();

			$cats = array();

			if(!empty($categories)){

				foreach($categories as $cat){

					$cats[] = $cat->cat_ID;

				}

			}

			return $cats;

		}

	}

	/**
	 * Legacy helper: returns the post following $current_id in an array of post objects.
	 */
	if(!function_exists('epn_next_post')){

		function epn_next_post($posts_array, $current_id){

			$return = array();

			$ready = false;

			if(!empty($posts_array)){

				foreach($posts_array as $posts){

					if($ready){
						$return = $posts;
						break;
					}

					if($posts->ID==$current_id){
						$ready = true;
					}

				}
			}

			return $return;

		}

	}

	/**
	 * Legacy helper: returns the post preceding $current_id in an array of post objects.
	 */
	if(!function_exists('epn_prev_post')){
		function epn_prev_post($posts_array, $current_id){

			$return = array();

			if(!empty($posts_array)){

				foreach($posts_array as $posts){
					if($posts->ID!=$current_id){
						$return = $posts;
					}else{
						break;
					}
				}
			}

			return $return;
		}
	}

	/**
	 * The taxonomies the "same category" condition is applied to.
	 *
	 * Posts: categories. Any other post type: its public hierarchical taxonomies (if it has any).
	 * Use the "epn_navigation_taxonomies" filter to change it, return an empty array to navigate within the whole post type.
	 *
	 * @param string $post_type Post type of the current post.
	 * @return array Taxonomy names.
	 */
	function epn_get_taxonomies($post_type){

		$taxonomies = array();

		if('post' === $post_type){

			$taxonomies[] = 'category';

		}else{

			$objects = get_object_taxonomies($post_type, 'objects');

			foreach((array) $objects as $name => $object){

				if(!empty($object->hierarchical) && !empty($object->public)){
					$taxonomies[] = $name;
				}

			}

		}

		$taxonomies = apply_filters('epn_navigation_taxonomies', $taxonomies, $post_type);

		return (is_array($taxonomies) ? array_values($taxonomies) : array());

	}

	/**
	 * Builds the tax_query that limits the navigation to the terms the current post belongs to.
	 *
	 * @param int    $post_id   Current post ID.
	 * @param string $post_type Current post type.
	 * @return array Empty array when no restriction applies.
	 */
	function epn_get_tax_query($post_id, $post_type){

		$tax_query = array();

		foreach(epn_get_taxonomies($post_type) as $taxonomy){

			if(!taxonomy_exists($taxonomy)){
				continue;
			}

			$terms = get_the_terms($post_id, $taxonomy);

			if(empty($terms) || is_wp_error($terms)){
				continue;
			}

			$tax_query[] = array(
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => array_map('intval', wp_list_pluck($terms, 'term_id')),
				'include_children' => false,
				'operator'         => 'IN',
			);

		}

		if(count($tax_query) > 1){
			$tax_query['relation'] = 'OR';
		}

		return $tax_query;

	}

	/**
	 * Ordered list of the IDs the navigation loops through.
	 *
	 * Only the IDs are queried (no post objects, no meta/term caches) and the result is kept for the rest of the request,
	 * so rendering both the previous and the next link costs a single query.
	 *
	 * @param int    $post_id    Current post ID.
	 * @param string $post_type  Current post type.
	 * @param bool   $within_cat Limit the loop to the taxonomy terms of the current post.
	 * @return int[]
	 */
	function epn_get_post_ids($post_id, $post_type, $within_cat = true){

		static $cache = array();

		$sort_order = epn_get('epn_sort_order');
		$sort_order = (in_array($sort_order, array('title', 'menu_order'), true) ? $sort_order : 'title');

		$orderby = ('menu_order' === $sort_order ? array('menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC') : array('title' => 'ASC', 'ID' => 'ASC'));

		$args = array(
			'posts_per_page'         => -1,
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'orderby'                => $orderby,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if($within_cat){

			$tax_query = epn_get_tax_query($post_id, $post_type);

			if(!empty($tax_query)){
				$args['tax_query'] = $tax_query;
			}

		}

		$args = apply_filters('epn_navigation_query_args', $args, $post_id, $post_type, $within_cat);

		$key = md5(serialize($args));

		if(!isset($cache[$key])){

			$cache[$key] = array_map('intval', (array) get_posts($args));

		}

		return $cache[$key];

	}

	/**
	 * Picks the previous/next ID out of the ordered list, looping from the last item to the first and the other way round.
	 *
	 * @param string $direction  'prev' or 'next'.
	 * @param int    $current_id Current post ID.
	 * @param int[]  $ids        Ordered post IDs.
	 * @return int 0 when there is nothing else to navigate to.
	 */
	function epn_get_adjacent_id($direction, $current_id, $ids){

		$ids   = array_values((array) $ids);
		$total = count($ids);

		if(!$total){
			return 0;
		}

		$index = array_search((int) $current_id, $ids, true);

		if(false === $index){ // the current post is not part of the list (e.g. a preview of a draft)

			return ('next' === $direction ? $ids[0] : $ids[$total - 1]);

		}

		if($total < 2){ // the current post is the only one

			return 0;

		}

		$target = ('next' === $direction ? ($index + 1) % $total : ($index - 1 + $total) % $total);

		return $ids[$target];

	}

	/**
	 * Registers and enqueues the front-end styles, only when a navigation is actually rendered.
	 */
	function epn_enqueue_front_assets(){

		if(!wp_style_is('epn-styles', 'registered')){
			wp_register_style('epn-styles', EPN_URL . 'css/front-style.css', array(), EPN_VERSION);
		}

		if(!wp_style_is('epn-mobile-styles', 'registered')){
			wp_register_style('epn-mobile-styles', EPN_URL . 'css/mobile-style.css', array('epn-styles'), EPN_VERSION);
		}

		wp_enqueue_style('epn-styles');
		wp_enqueue_style('epn-mobile-styles');

	}

	/**
	 * Builds the previous/next link of the current post.
	 *
	 * @param string $direction  'prev' or 'next'.
	 * @param bool   $render     Echo the link (true) or return it (false).
	 * @param string $link_text  Link text, the text saved in the plugin settings has priority over it.
	 * @param bool   $within_cat Limit the loop to the same category/taxonomy terms.
	 * @return string|void
	 */
	function epn_get_navigation_link($direction, $render = false, $link_text = '', $within_cat = true){

		$direction = ('prev' === $direction ? 'prev' : 'next');
		$html      = '';
		$post_id   = (int) get_the_ID();
		$post_type = get_post_type();

		if($post_id && $post_type){

			$ids       = epn_get_post_ids($post_id, $post_type, $within_cat);
			$target_id = epn_get_adjacent_id($direction, $post_id, $ids);

			if($target_id){

				$default_text = ('prev' === $direction ? __('Previous', 'endless-posts-navigation') : __('Next', 'endless-posts-navigation'));
				$link_text    = ($link_text ? $link_text : $default_text);
				$saved_text   = epn_get($direction . '_text');
				$link_text    = ($saved_text != '' ? $saved_text : $link_text);
				$link_text    = wp_kses_post($link_text);

				if(epn_get('enable_post_titles') == 1){

					$title = get_the_title($target_id);

					if($title !== ''){
						$link_text = esc_html($title);
					}

				}

				$href = esc_url(get_permalink($target_id));

				if('prev' === $direction){
					$html = '<a rel="prev" href="' . $href . '">&lt;&lt; ' . $link_text . '</a>';
				}else{
					$html = '<a rel="next" href="' . $href . '">' . $link_text . ' &gt;&gt;</a>';
				}

				$html = apply_filters('epn_link_html', $html, $direction, $target_id);

				epn_enqueue_front_assets();

			}

		}

		if($render){
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}else{
			return $html;
		}

	}

	if(!function_exists('epn_prev_post_link')){
		function epn_prev_post_link($render=false, $link_text='', $within_cat=true ){

			return epn_get_navigation_link('prev', $render, $link_text, $within_cat);

		}
	}

	if(!function_exists('epn_next_post_link')){
		function epn_next_post_link($render=false, $link_text='', $within_cat=true){

			return epn_get_navigation_link('next', $render, $link_text, $within_cat);

		}
	}

	/**
	 * Shortcodes: [epn_prev], [epn_next] and [epn_nav] (both links in the plugin markup).
	 * Attributes: text="Custom text" within_cat="no".
	 */
	function epn_shortcode_atts($atts, $tag){

		$atts = shortcode_atts(
			array(
				'text'       => '',
				'within_cat' => 'yes',
			),
			$atts,
			$tag
		);

		$atts['within_cat'] = !in_array(strtolower(trim((string) $atts['within_cat'], " \t\n\r\0\x0B")), array('no', 'false', '0', 'off'), true);

		return $atts;

	}

	function epn_shortcode_prev($atts = array()){

		$atts = epn_shortcode_atts($atts, 'epn_prev');

		return epn_get_navigation_link('prev', false, sanitize_text_field($atts['text']), $atts['within_cat']);

	}

	function epn_shortcode_next($atts = array()){

		$atts = epn_shortcode_atts($atts, 'epn_next');

		return epn_get_navigation_link('next', false, sanitize_text_field($atts['text']), $atts['within_cat']);

	}

	function epn_shortcode_nav($atts = array()){

		$atts = epn_shortcode_atts($atts, 'epn_nav');

		$prev = epn_get_navigation_link('prev', false, '', $atts['within_cat']);
		$next = epn_get_navigation_link('next', false, '', $atts['within_cat']);

		if('' === $prev && '' === $next){
			return '';
		}

		return '<div class="epn_nav"><div class="epn_left">' . $prev . '</div><div class="epn_right">' . $next . '</div></div>';

	}

	add_shortcode('epn_prev', 'epn_shortcode_prev');
	add_shortcode('epn_next', 'epn_shortcode_next');
	add_shortcode('epn_nav', 'epn_shortcode_nav');

	if(!function_exists('epn_plugin_links')){

		function epn_plugin_links($links) {

			$settings_link = '<a href="' . esc_url(admin_url('options-general.php?page=endless_posts_navigation')) . '">' . esc_html__('Settings', 'endless-posts-navigation') . '</a>';

			array_unshift($links, $settings_link);

			return $links;

		}

	}
