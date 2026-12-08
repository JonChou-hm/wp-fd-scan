<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'KPSP_Review_Enhancements' ) ) {
	class KPSP_Review_Enhancements {
		public static function boot() { static $i = null; if ( null === $i ) { $i = new self(); } return $i; }
		private function __construct() {
			add_action( 'add_meta_boxes', array( $this, 'replace_metabox' ), 50 );
			add_action( 'save_post', array( $this, 'save_metabox' ), 20 );
			add_action( 'wp_ajax_kpsp_import_google_reviews', array( $this, 'ajax_import_google_reviews' ) );
			add_action( 'init', array( $this, 'register_shortcode' ), 20 );
		}
		public function replace_metabox() {
			remove_meta_box( 'kpsp_review_group_box', 'review_group', 'normal' );
			add_meta_box( 'kpsp_review_group_box', 'Reviews & Sources', array( $this, 'render_metabox' ), 'review_group', 'normal', 'high' );
		}
		public function register_shortcode() { add_shortcode( 'review_group', array( $this, 'render_shortcode' ) ); }
		private function cfg( $post_id ) {
			return array(
				'items' => is_array( get_post_meta( $post_id, 'kpsp_review_group_items', true ) ) ? get_post_meta( $post_id, 'kpsp_review_group_items', true ) : array(),
				'source' => get_post_meta( $post_id, 'kpsp_review_source', true ) ?: 'google',
				'item_name' => get_post_meta( $post_id, 'kpsp_review_item_name', true ) ?: get_bloginfo( 'name' ),
				'item_type' => get_post_meta( $post_id, 'kpsp_review_item_type', true ) ?: 'LocalBusiness',
				'style' => get_post_meta( $post_id, 'kpsp_review_layout_style', true ) ?: 'cards',
				'title_color' => get_post_meta( $post_id, 'kpsp_review_title_color', true ) ?: '#0d2344',
				'text_color' => get_post_meta( $post_id, 'kpsp_review_text_color', true ) ?: '#4b5563',
				'background' => get_post_meta( $post_id, 'kpsp_review_background', true ) ?: '#ffffff',
				'accent' => get_post_meta( $post_id, 'kpsp_review_accent', true ) ?: '#1967d2',
				'import_blob' => get_post_meta( $post_id, 'kpsp_review_import_blob', true ) ?: '',
				'output_schema' => '' === get_post_meta( $post_id, 'kpsp_review_output_schema', true ) ? '1' : get_post_meta( $post_id, 'kpsp_review_output_schema', true ),
				'google_mode' => get_post_meta( $post_id, 'kpsp_review_google_mode', true ) ?: 'manual',
				'google_sort' => get_post_meta( $post_id, 'kpsp_review_google_sort', true ) ?: 'newest',
				'google_api_key' => get_post_meta( $post_id, 'kpsp_review_google_api_key', true ) ?: '',
				'google_place_id' => get_post_meta( $post_id, 'kpsp_review_google_place_id', true ) ?: '',
				'button_text' => get_post_meta( $post_id, 'kpsp_review_button_text', true ) ?: 'Leave a Review',
				'button_url' => get_post_meta( $post_id, 'kpsp_review_button_url', true ) ?: '',
				'limit' => (int) ( get_post_meta( $post_id, 'kpsp_review_limit', true ) ?: 6 ),
				'min_rating' => (float) ( get_post_meta( $post_id, 'kpsp_review_min_rating', true ) ?: 4 ),
				'show_summary' => '' === get_post_meta( $post_id, 'kpsp_review_show_summary', true ) ? '1' : get_post_meta( $post_id, 'kpsp_review_show_summary', true ),
				'show_button' => '' === get_post_meta( $post_id, 'kpsp_review_show_write_review', true ) ? '1' : get_post_meta( $post_id, 'kpsp_review_show_write_review', true ),
				'show_avatars' => '' === get_post_meta( $post_id, 'kpsp_review_show_avatars', true ) ? '1' : get_post_meta( $post_id, 'kpsp_review_show_avatars', true ),
				'show_replies' => '' === get_post_meta( $post_id, 'kpsp_review_show_replies', true ) ? '1' : get_post_meta( $post_id, 'kpsp_review_show_replies', true ),
				'anonymize' => get_post_meta( $post_id, 'kpsp_review_anonymize_names', true ) ?: '0',
			);
		}
		public function render_metabox( $post ) {
			wp_nonce_field( 'kpsp_save_review_group', 'kpsp_review_group_nonce' );
			$c = $this->cfg( $post->ID );
			?>
			<style>.kpsp-rev-box{display:grid;gap:16px}.kpsp-rev-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.kpsp-rev-row{border:1px solid #e5e7eb;border-radius:12px;padding:12px}.kpsp-rev-row3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.kpsp-rev-note{padding:12px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:12px}.kpsp-rev-toolbar{display:flex;flex-wrap:wrap;gap:10px}.kpsp-rev-list .kpsp-rev-row{margin-bottom:12px}@media(max-width:900px){.kpsp-rev-grid,.kpsp-rev-row3{grid-template-columns:1fr}}</style>
			<div class="kpsp-rev-box">
				<div class="kpsp-rev-grid">
					<p><label>Review Source<br><select name="kpsp_review_source"><?php foreach ( $this->sources() as $k => $v ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['source'], $k ); ?>><?php echo esc_html( $v ); ?></option><?php endforeach; ?></select></label></p>
					<p><label>Reviewed Item Type<br><select name="kpsp_review_item_type"><?php foreach ( array( 'LocalBusiness', 'Organization', 'Service', 'Product', 'LegalService', 'ProfessionalService' ) as $type ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $c['item_type'], $type ); ?>><?php echo esc_html( $type ); ?></option><?php endforeach; ?></select></label></p>
					<p><label>Reviewed Item Name<br><input type="text" class="widefat" name="kpsp_review_item_name" value="<?php echo esc_attr( $c['item_name'] ); ?>"></label></p>
					<p><label>Display Style<br><select name="kpsp_review_layout_style"><?php foreach ( array( 'cards', 'grid', 'list', 'slider' ) as $style ) : ?><option value="<?php echo esc_attr( $style ); ?>" <?php selected( $c['style'], $style ); ?>><?php echo esc_html( ucfirst( $style ) ); ?></option><?php endforeach; ?></select></label></p>
					<p><label>Minimum Rating<br><input type="number" class="widefat" name="kpsp_review_min_rating" min="1" max="5" step="0.1" value="<?php echo esc_attr( (string) $c['min_rating'] ); ?>"></label></p>
					<p><label>Maximum Reviews<br><input type="number" class="widefat" name="kpsp_review_limit" min="1" max="50" step="1" value="<?php echo esc_attr( (string) $c['limit'] ); ?>"></label></p>
					<p><label>Title Color<br><input type="color" name="kpsp_review_title_color" value="<?php echo esc_attr( $c['title_color'] ); ?>"></label></p>
					<p><label>Text Color<br><input type="color" name="kpsp_review_text_color" value="<?php echo esc_attr( $c['text_color'] ); ?>"></label></p>
					<p><label>Background<br><input type="color" name="kpsp_review_background" value="<?php echo esc_attr( $c['background'] ); ?>"></label></p>
					<p><label>Accent/Star Color<br><input type="color" name="kpsp_review_accent" value="<?php echo esc_attr( $c['accent'] ); ?>"></label></p>
					<p><label>Button Text<br><input type="text" class="widefat" name="kpsp_review_button_text" value="<?php echo esc_attr( $c['button_text'] ); ?>"></label></p>
					<p><label>Button URL<br><input type="url" class="widefat" name="kpsp_review_button_url" value="<?php echo esc_attr( $c['button_url'] ); ?>"></label></p>
				</div>
				<div class="kpsp-rev-toolbar">
					<label><input type="checkbox" name="kpsp_review_output_schema" value="1" <?php checked( $c['output_schema'], '1' ); ?>> Output review schema</label>
					<label><input type="checkbox" name="kpsp_review_show_summary" value="1" <?php checked( $c['show_summary'], '1' ); ?>> Show summary</label>
					<label><input type="checkbox" name="kpsp_review_show_write_review" value="1" <?php checked( $c['show_button'], '1' ); ?>> Show button</label>
					<label><input type="checkbox" name="kpsp_review_show_avatars" value="1" <?php checked( $c['show_avatars'], '1' ); ?>> Show avatars</label>
					<label><input type="checkbox" name="kpsp_review_show_replies" value="1" <?php checked( $c['show_replies'], '1' ); ?>> Show replies</label>
					<label><input type="checkbox" name="kpsp_review_anonymize_names" value="1" <?php checked( $c['anonymize'], '1' ); ?>> Anonymise names</label>
				</div>
				<div class="kpsp-rev-note">
					<strong>Google sync</strong><br>
					<p><label>Mode<br><select name="kpsp_review_google_mode"><option value="manual" <?php selected( $c['google_mode'], 'manual' ); ?>>Manual only</option><option value="global" <?php selected( $c['google_mode'], 'global' ); ?>>Import using Main Settings API + Place ID</option><option value="custom" <?php selected( $c['google_mode'], 'custom' ); ?>>Import using custom API + Place ID</option><option value="live" <?php selected( $c['google_mode'], 'live' ); ?>>Live Google sync on frontend</option></select></label></p>
					<div class="kpsp-rev-grid">
						<p><label>Google Sort<br><select name="kpsp_review_google_sort"><option value="newest" <?php selected( $c['google_sort'], 'newest' ); ?>>Newest First</option><option value="highest" <?php selected( $c['google_sort'], 'highest' ); ?>>Highest Rating First</option></select></label></p>
						<p><label>Custom Place ID<br><input type="text" class="widefat" name="kpsp_review_google_place_id" value="<?php echo esc_attr( $c['google_place_id'] ); ?>"></label></p>
						<p><label>Custom API Key<br><input type="text" class="widefat" name="kpsp_review_google_api_key" value="<?php echo esc_attr( $c['google_api_key'] ); ?>"></label></p>
					</div>
					<p><button type="button" class="button button-primary" id="kpsp-import-google-reviews">Import From Google</button> <span id="kpsp-google-import-status">Imports names, stars, dates, text, avatars, and place URL.</span></p>
				</div>
				<div class="kpsp-rev-note">
					<strong>Bulk import</strong><br>
					<textarea class="large-text code" rows="6" name="kpsp_review_import_blob" placeholder="Author | Rating | 2026-03-27 | Review text | https://source-url.example | https://avatar-url.example | Reply"><?php echo esc_textarea( $c['import_blob'] ); ?></textarea>
				</div>
				<div class="kpsp-rev-note">
					<strong>Shortcode</strong><br>
					<code>[review_group id="<?php echo esc_attr( (string) $post->ID ); ?>"]</code><br>
					<code>[review_group id="<?php echo esc_attr( (string) $post->ID ); ?>" style="grid" limit="6" min_rating="4"]</code>
				</div>
				<div class="kpsp-rev-list" id="kpsp-review-wrapper">
					<?php foreach ( $reviews as $i => $review ) : $this->row( $i, $review ); endforeach; ?>
				</div>
				<p><button type="button" class="button button-secondary" id="kpsp-add-review-item">Add Review</button></p>
			</div>
			<script>
			jQuery(function($){var w=$('#kpsp-review-wrapper'),i=w.children('.kpsp-rev-row').length,n='<?php echo esc_js( wp_create_nonce( 'kpsp_import_google_reviews' ) ); ?>';function e(v){return String(v||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}function row(x,d){d=d||{};return '<div class="kpsp-rev-row"><div class="kpsp-rev-row3"><p><label>Author<br><input type="text" class="widefat" name="kpsp_review_group_items['+x+'][author]" value="'+e(d.author)+'"></label></p><p><label>Rating<br><input type="number" class="widefat" name="kpsp_review_group_items['+x+'][rating]" min="1" max="5" step="0.1" value="'+e(d.rating)+'"></label></p><p><label>Date<br><input type="date" class="widefat" name="kpsp_review_group_items['+x+'][date]" value="'+e(d.date)+'"></label></p><p><label>Source<br><input type="text" class="widefat" name="kpsp_review_group_items['+x+'][source]" value="'+e(d.source)+'"></label></p><p><label>Source URL<br><input type="url" class="widefat" name="kpsp_review_group_items['+x+'][url]" value="'+e(d.url)+'"></label></p><p><label>Avatar URL<br><input type="url" class="widefat" name="kpsp_review_group_items['+x+'][avatar]" value="'+e(d.avatar)+'"></label></p></div><p><label>Review Text<br><textarea class="widefat" rows="3" name="kpsp_review_group_items['+x+'][text]">'+e(d.text)+'</textarea></label></p><p><label>Reply<br><textarea class="widefat" rows="2" name="kpsp_review_group_items['+x+'][reply]">'+e(d.reply)+'</textarea></label></p><p><label><input type="checkbox" name="kpsp_review_group_items['+x+'][highlight]" value="1"'+(d.highlight?' checked':'')+'> Highlight</label> <label><input type="checkbox" name="kpsp_review_group_items['+x+'][hidden]" value="1"'+(d.hidden?' checked':'')+'> Hide</label> <button type="button" class="button kpsp-remove-review-item">Remove</button></p></div>';}
			$('#kpsp-add-review-item').on('click',function(a){a.preventDefault();w.append(row(i,{source:$('select[name="kpsp_review_source"]').val()||'Manual Reviews'}));i++;});
			$(document).on('click','.kpsp-remove-review-item',function(a){a.preventDefault();$(this).closest('.kpsp-rev-row').remove();});
			$('#kpsp-import-google-reviews').on('click',function(a){a.preventDefault();$('#kpsp-google-import-status').text('Importing Google reviews...');$.post(ajaxurl,{action:'kpsp_import_google_reviews',nonce:n,google_mode:$('select[name="kpsp_review_google_mode"]').val(),api_key:$('input[name="kpsp_review_google_api_key"]').val(),place_id:$('input[name="kpsp_review_google_place_id"]').val(),sort:$('select[name="kpsp_review_google_sort"]').val()}).done(function(r){if(!r||!r.success){$('#kpsp-google-import-status').text(r&&r.data&&r.data.message?r.data.message:'Google import failed.');return;}w.html(r.data.rows_html||'');i=w.children('.kpsp-rev-row').length;if(r.data.item_name){$('input[name="kpsp_review_item_name"]').val(r.data.item_name);}if(r.data.button_url){$('input[name="kpsp_review_button_url"]').val(r.data.button_url);}$('#kpsp-google-import-status').text(r.data.message);}).fail(function(){$('#kpsp-google-import-status').text('Google import failed. Please check your API key and Place ID.');});});});
			</script>
			<?php
		}
		private function row( $i, $r ) {
			$r = wp_parse_args( (array) $r, array( 'author' => '', 'rating' => '', 'date' => '', 'source' => '', 'url' => '', 'avatar' => '', 'text' => '', 'reply' => '', 'highlight' => '', 'hidden' => '' ) );
			?><div class="kpsp-rev-row"><div class="kpsp-rev-row3"><p><label>Author<br><input type="text" class="widefat" name="kpsp_review_group_items[<?php echo (int) $i; ?>][author]" value="<?php echo esc_attr( $r['author'] ); ?>"></label></p><p><label>Rating<br><input type="number" class="widefat" name="kpsp_review_group_items[<?php echo (int) $i; ?>][rating]" min="1" max="5" step="0.1" value="<?php echo esc_attr( (string) $r['rating'] ); ?>"></label></p><p><label>Date<br><input type="date" class="widefat" name="kpsp_review_group_items[<?php echo (int) $i; ?>][date]" value="<?php echo esc_attr( $r['date'] ); ?>"></label></p><p><label>Source<br><input type="text" class="widefat" name="kpsp_review_group_items[<?php echo (int) $i; ?>][source]" value="<?php echo esc_attr( $r['source'] ); ?>"></label></p><p><label>Source URL<br><input type="url" class="widefat" name="kpsp_review_group_items[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $r['url'] ); ?>"></label></p><p><label>Avatar URL<br><input type="url" class="widefat" name="kpsp_review_group_items[<?php echo (int) $i; ?>][avatar]" value="<?php echo esc_attr( $r['avatar'] ); ?>"></label></p></div><p><label>Review Text<br><textarea class="widefat" rows="3" name="kpsp_review_group_items[<?php echo (int) $i; ?>][text]"><?php echo esc_textarea( $r['text'] ); ?></textarea></label></p><p><label>Reply<br><textarea class="widefat" rows="2" name="kpsp_review_group_items[<?php echo (int) $i; ?>][reply]"><?php echo esc_textarea( $r['reply'] ); ?></textarea></label></p><p><label><input type="checkbox" name="kpsp_review_group_items[<?php echo (int) $i; ?>][highlight]" value="1" <?php checked( ! empty( $r['highlight'] ) ); ?>> Highlight</label> <label><input type="checkbox" name="kpsp_review_group_items[<?php echo (int) $i; ?>][hidden]" value="1" <?php checked( ! empty( $r['hidden'] ) ); ?>> Hide</label> <button type="button" class="button kpsp-remove-review-item">Remove</button></p></div><?php
		}
		private function clean_reviews( $items ) {
			$out = array(); if ( ! is_array( $items ) ) { return $out; }
			foreach ( $items as $item ) {
				$a = isset( $item['author'] ) ? sanitize_text_field( $item['author'] ) : ''; $t = isset( $item['text'] ) ? sanitize_textarea_field( $item['text'] ) : ''; $rating = isset( $item['rating'] ) ? max( 1, min( 5, (float) $item['rating'] ) ) : 0;
				if ( '' === $a || '' === $t || 0 === $rating ) { continue; }
				$out[] = array( 'author' => $a, 'rating' => $rating, 'date' => isset( $item['date'] ) ? sanitize_text_field( $item['date'] ) : '', 'source' => isset( $item['source'] ) ? sanitize_text_field( $item['source'] ) : '', 'url' => isset( $item['url'] ) ? esc_url_raw( $item['url'] ) : '', 'avatar' => isset( $item['avatar'] ) ? esc_url_raw( $item['avatar'] ) : '', 'text' => $t, 'reply' => isset( $item['reply'] ) ? sanitize_textarea_field( $item['reply'] ) : '', 'highlight' => ! empty( $item['highlight'] ) ? '1' : '0', 'hidden' => ! empty( $item['hidden'] ) ? '1' : '0' );
			}
			return $out;
		}
		private function parse_blob( $blob, $source ) {
			$out = array(); foreach ( preg_split( '/\r\n|\r|\n/', (string) $blob ) as $line ) { $p = array_map( 'trim', explode( '|', $line ) ); if ( count( $p ) < 4 ) { continue; } $out[] = array( 'author' => sanitize_text_field( $p[0] ), 'rating' => max( 1, min( 5, (float) $p[1] ) ), 'date' => isset( $p[2] ) ? sanitize_text_field( $p[2] ) : '', 'text' => isset( $p[3] ) ? sanitize_textarea_field( $p[3] ) : '', 'url' => isset( $p[4] ) ? esc_url_raw( $p[4] ) : '', 'avatar' => isset( $p[5] ) ? esc_url_raw( $p[5] ) : '', 'reply' => isset( $p[6] ) ? sanitize_textarea_field( $p[6] ) : '', 'source' => ucwords( str_replace( '_', ' ', $source ) ), 'highlight' => '0', 'hidden' => '0' ); } return $out;
		}
		private function dedupe( $reviews ) { $u = array(); $o = array(); foreach ( $reviews as $r ) { $k = md5( strtolower( trim( $r['author'] . '|' . $r['date'] . '|' . $r['text'] ) ) ); if ( isset( $u[ $k ] ) ) { continue; } $u[ $k ] = true; $o[] = $r; } return $o; }
		private function view_reviews( $reviews, $cfg ) { $o = array(); foreach ( (array) $reviews as $r ) { if ( ! empty( $r['hidden'] ) ) { continue; } if ( (float) $r['rating'] < (float) $cfg['min_rating'] ) { continue; } $o[] = $r; } usort( $o, 'highest' === $cfg['google_sort'] ? function( $a, $b ) { return (float) $b['rating'] <=> (float) $a['rating']; } : function( $a, $b ) { return strcmp( (string) $b['date'], (string) $a['date'] ); } ); return array_slice( $o, 0, max( 1, (int) $cfg['limit'] ) ); }
		private function avg( $reviews ) { $c = count( $reviews ); return $c ? round( array_sum( wp_list_pluck( $reviews, 'rating' ) ) / $c, 1 ) : 0; }
		private function stars( $rating ) { $out = ''; $full = (int) round( (float) $rating ); for ( $i = 1; $i <= 5; $i++ ) { $out .= $i <= $full ? '*' : '-'; } return $out; }
		private function anon( $name ) { $parts = preg_split( '/\s+/', trim( (string) $name ) ); $out = array(); foreach ( $parts as $part ) { $first = function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1 ) : substr( $part, 0, 1 ); $out[] = $first . str_repeat( '*', max( 0, strlen( $part ) - 1 ) ); } return implode( ' ', $out ); }
		private function sources() { return array( 'google' => 'Google Reviews', 'trustpilot' => 'Trustpilot', 'review_solicitors' => 'Review Solicitors', 'facebook' => 'Facebook Reviews', 'yelp' => 'Yelp Reviews', 'other' => 'Other Review Site', 'manual' => 'Manual Reviews' ); }
		private function google_payload( $mode, $api_key, $place_id, $sort ) {
			if ( in_array( $mode, array( 'global', 'live' ), true ) && '' === $api_key ) { $api_key = (string) get_option( 'kpsp_google_api_key', '' ); }
			if ( in_array( $mode, array( 'global', 'live' ), true ) && '' === $place_id ) { $place_id = (string) get_option( 'kpsp_google_place_id', '' ); }
			if ( '' === $api_key || '' === $place_id ) { return array( 'item_name' => '', 'button_url' => '', 'reviews' => array() ); }
			$cache_key = 'kpsp_google_reviews_' . md5( $place_id . '|' . $sort ); $cached = get_transient( $cache_key ); if ( is_array( $cached ) ) { return $cached; }
			$url = add_query_arg( array( 'place_id' => $place_id, 'fields' => 'name,rating,user_ratings_total,reviews,url', 'key' => $api_key ), 'https://maps.googleapis.com/maps/api/place/details/json' );
			$response = wp_remote_get( $url, array( 'timeout' => 15 ) ); if ( is_wp_error( $response ) ) { return array( 'item_name' => '', 'button_url' => '', 'reviews' => array() ); }
			$data = json_decode( wp_remote_retrieve_body( $response ), true ); $result = isset( $data['result'] ) && is_array( $data['result'] ) ? $data['result'] : array(); $reviews = array();
			if ( ! empty( $result['reviews'] ) && is_array( $result['reviews'] ) ) { foreach ( $result['reviews'] as $r ) { $time = isset( $r['time'] ) ? (int) $r['time'] : 0; $reviews[] = array( 'author' => isset( $r['author_name'] ) ? sanitize_text_field( $r['author_name'] ) : '', 'rating' => isset( $r['rating'] ) ? max( 1, min( 5, (float) $r['rating'] ) ) : 0, 'date' => $time ? gmdate( 'Y-m-d', $time ) : '', 'source' => 'Google Reviews', 'url' => isset( $r['author_url'] ) ? esc_url_raw( $r['author_url'] ) : '', 'avatar' => isset( $r['profile_photo_url'] ) ? esc_url_raw( $r['profile_photo_url'] ) : '', 'text' => isset( $r['text'] ) ? sanitize_textarea_field( $r['text'] ) : '', 'reply' => '', 'highlight' => '0', 'hidden' => '0' ); } }
			usort( $reviews, 'highest' === $sort ? function( $a, $b ) { return (float) $b['rating'] <=> (float) $a['rating']; } : function( $a, $b ) { return strcmp( (string) $b['date'], (string) $a['date'] ); } );
			$payload = array( 'item_name' => isset( $result['name'] ) ? sanitize_text_field( $result['name'] ) : '', 'button_url' => isset( $result['url'] ) ? esc_url_raw( $result['url'] ) : '', 'reviews' => $reviews ); set_transient( $cache_key, $payload, 12 * HOUR_IN_SECONDS ); return $payload;
		}
		private function get_google_source_payload( $args = array() ) { return $this->google_payload( isset( $args['google_mode'] ) ? sanitize_key( $args['google_mode'] ) : 'global', isset( $args['api_key'] ) ? trim( (string) $args['api_key'] ) : '', isset( $args['place_id'] ) ? trim( (string) $args['place_id'] ) : '', isset( $args['sort'] ) ? sanitize_key( $args['sort'] ) : 'newest' ); }
		public static function get_google_reviews_payload( $args = array() ) { return self::boot()->get_google_source_payload( $args ); }
	}
	KPSP_Review_Enhancements::boot();
}
