<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'KPSP_Review_Manager' ) ) {
	class KPSP_Review_Manager {
		/**
		 * @var KPSP_Review_Manager|null
		 */
		private static $instance = null;

		public static function boot() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		private function __construct() {
			add_action( 'init', array( $this, 'register_post_type' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor_assets' ) );
			add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
			add_action( 'save_post', array( $this, 'save_metabox' ) );
			add_action( 'wp_ajax_kpsp_import_google_reviews', array( $this, 'ajax_import_google_reviews' ) );
			add_action( 'wp_ajax_kpsp_import_review_source_reviews', array( $this, 'ajax_import_review_source_reviews' ) );
			add_shortcode( 'review_group', array( $this, 'render_shortcode' ) );
			add_filter( 'manage_review_group_posts_columns', array( $this, 'add_shortcode_column' ) );
			add_action( 'manage_review_group_posts_custom_column', array( $this, 'render_shortcode_column' ), 10, 2 );
			add_filter( 'post_row_actions', array( $this, 'add_duplicate_link' ), 10, 2 );
			add_action( 'admin_post_kpsp_duplicate_review_group', array( $this, 'handle_duplicate_group' ) );
		}

		public function register_post_type() {
			register_post_type(
				'review_group',
				array(
					'labels'       => array(
						'name'               => 'Review Groups',
						'singular_name'      => 'Review Group',
						'add_new_item'       => 'Add New Review Group',
						'edit_item'          => 'Edit Review Group',
						'new_item'           => 'New Review Group',
						'view_item'          => 'View Review Group',
						'search_items'       => 'Search Review Groups',
						'not_found'          => 'No Review Groups found',
						'not_found_in_trash' => 'No Review Groups found in Trash',
					),
					'public'       => false,
					'show_ui'      => true,
					'show_in_menu' => 'kpsp-schema-settings',
					'has_archive'  => false,
					'supports'     => array( 'title' ),
					'menu_icon'    => 'dashicons-star-filled',
				)
			);
		}

		public function enqueue_editor_assets( $hook ) {
			if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
				return;
			}

			$screen = get_current_screen();
			if ( ! $screen || 'review_group' !== $screen->post_type ) {
				return;
			}

			wp_enqueue_editor();
			wp_enqueue_media();
		}

		public function add_metabox() {
			add_meta_box( 'kpsp_review_group_box', 'Reviews & Sources', array( $this, 'render_metabox' ), 'review_group', 'normal', 'high' );
		}

		public function render_metabox( $post ) {
			wp_nonce_field( 'kpsp_save_review_group', 'kpsp_review_group_nonce' );

			$reviews          = get_post_meta( $post->ID, 'kpsp_review_group_items', true );
			$reviews          = is_array( $reviews ) ? $reviews : array();
			$source           = get_post_meta( $post->ID, 'kpsp_review_source', true ) ?: 'google';
			$item_name        = get_post_meta( $post->ID, 'kpsp_review_item_name', true ) ?: get_bloginfo( 'name' );
			$item_type        = get_post_meta( $post->ID, 'kpsp_review_item_type', true ) ?: 'LocalBusiness';
			$style            = get_post_meta( $post->ID, 'kpsp_review_layout_style', true ) ?: 'cards';
			$title_color      = get_post_meta( $post->ID, 'kpsp_review_title_color', true ) ?: '#0d2344';
			$text_color       = get_post_meta( $post->ID, 'kpsp_review_text_color', true ) ?: '#4b5563';
			$background       = get_post_meta( $post->ID, 'kpsp_review_background', true ) ?: '#ffffff';
			$accent           = get_post_meta( $post->ID, 'kpsp_review_accent', true ) ?: '#1967d2';
			$import_blob      = get_post_meta( $post->ID, 'kpsp_review_import_blob', true ) ?: '';
			$output_schema    = get_post_meta( $post->ID, 'kpsp_review_output_schema', true );
			$output_schema    = '' === $output_schema ? '1' : $output_schema;
			$button_text      = get_post_meta( $post->ID, 'kpsp_review_button_text', true ) ?: 'Leave a Review';
			$button_url       = get_post_meta( $post->ID, 'kpsp_review_button_url', true ) ?: '';
			$show_avatars     = get_post_meta( $post->ID, 'kpsp_review_show_avatars', true );
			$show_avatars     = '' === $show_avatars ? '1' : $show_avatars;
			$show_replies     = get_post_meta( $post->ID, 'kpsp_review_show_replies', true );
			$show_replies     = '' === $show_replies ? '1' : $show_replies;
			$show_button      = get_post_meta( $post->ID, 'kpsp_review_show_write_review', true );
			$show_button      = '' === $show_button ? '1' : $show_button;
			$min_rating       = get_post_meta( $post->ID, 'kpsp_review_min_rating', true );
			$min_rating       = '' === $min_rating ? 1 : (float) $min_rating;
			$review_limit     = get_post_meta( $post->ID, 'kpsp_review_limit', true );
			$review_limit     = '' === $review_limit ? 6 : (int) $review_limit;
			$anonymize_names  = get_post_meta( $post->ID, 'kpsp_review_anonymize_names', true );
			$anonymize_names  = '' === $anonymize_names ? '0' : $anonymize_names;
			$show_sources     = get_post_meta( $post->ID, 'kpsp_review_show_sources', true );
			$show_sources     = '' === $show_sources ? '1' : $show_sources;
			$excerpt_length   = get_post_meta( $post->ID, 'kpsp_review_excerpt_length', true );
			$excerpt_length   = '' === $excerpt_length ? 0 : (int) $excerpt_length;
			$google_mode      = get_post_meta( $post->ID, 'kpsp_review_google_mode', true ) ?: 'global';
			$google_api_key   = get_post_meta( $post->ID, 'kpsp_review_google_api_key', true ) ?: '';
			$google_place_id  = get_post_meta( $post->ID, 'kpsp_review_google_place_id', true ) ?: '';
			$google_embed_enabled = get_post_meta( $post->ID, 'kpsp_review_google_embed_enabled', true );
			$google_embed_code = get_post_meta( $post->ID, 'kpsp_review_google_embed_code', true ) ?: '';
			$trustpilot_api_key = get_post_meta( $post->ID, 'kpsp_review_trustpilot_api_key', true ) ?: '';
			$trustpilot_business_unit_id = get_post_meta( $post->ID, 'kpsp_review_trustpilot_business_unit_id', true ) ?: '';
			$trustpilot_domain = get_post_meta( $post->ID, 'kpsp_review_trustpilot_domain', true ) ?: '';
			$trustpilot_mode = get_post_meta( $post->ID, 'kpsp_review_trustpilot_mode', true ) ?: 'latest';
			$trustpilot_widget_enabled = get_post_meta( $post->ID, 'kpsp_review_trustpilot_widget_enabled', true );
			$trustpilot_widget_embed = get_post_meta( $post->ID, 'kpsp_review_trustpilot_widget_embed', true ) ?: '';
			$reviewsolicitors_api_url = get_post_meta( $post->ID, 'kpsp_review_reviewsolicitors_api_url', true ) ?: '';
			$reviewsolicitors_api_key = get_post_meta( $post->ID, 'kpsp_review_reviewsolicitors_api_key', true ) ?: '';
			$reviewsolicitors_profile_url = get_post_meta( $post->ID, 'kpsp_review_reviewsolicitors_profile_url', true ) ?: '';
			?>
			<style>
				.kpsp-review-builder{border:1px solid #dbe1ea;border-radius:18px;overflow:hidden;background:#fff}
				.kpsp-review-builder__head{padding:18px 22px;background:linear-gradient(180deg,#f8fafc,#eef4ff);border-bottom:1px solid #e5e7eb}
				.kpsp-review-builder__head h3{margin:0 0 4px;font-size:20px}
				.kpsp-review-builder__head p{margin:0;color:#6b7280}
				.kpsp-review-admin{display:grid;grid-template-columns:240px minmax(0,1fr)}
				.kpsp-review-side{background:#0d2344;padding:14px}
				.kpsp-review-side button{display:flex;width:100%;align-items:center;gap:8px;padding:11px 12px;margin-bottom:8px;border:0;border-radius:12px;background:rgba(255,255,255,.03);color:#dceafe;cursor:pointer;text-align:left}
				.kpsp-review-side button.is-active,.kpsp-review-side button:hover{background:#1967d2;color:#fff}
				.kpsp-review-panels{padding:20px}
				.kpsp-review-panel{display:none}
				.kpsp-review-panel.is-active{display:block}
				.kpsp-review-row{border:1px solid #e5e7eb;border-radius:12px;padding:12px;margin-bottom:12px;background:#fff}
				.kpsp-review-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
				.kpsp-review-shortcodebox{padding:12px 14px;border-radius:12px;background:#f8fafc;border:1px solid #e5e7eb}
				@media (max-width:900px){.kpsp-review-admin{grid-template-columns:1fr}.kpsp-review-side{display:flex;flex-wrap:wrap;gap:8px}.kpsp-review-side button{width:auto;margin:0}.kpsp-review-grid{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-review-builder">
				<div class="kpsp-review-builder__head">
					<h3>Review Group Builder</h3>
					<p>Create modern review widgets with manual reviews, Google import, compact badges, popups, floating panels, and schema output from one place.</p>
				</div>
				<div class="kpsp-review-admin">
					<div class="kpsp-review-side">
						<button type="button" class="kpsp-review-tab is-active" data-panel="general"><span class="dashicons dashicons-admin-generic"></span><span>General</span></button>
						<button type="button" class="kpsp-review-tab" data-panel="reviews"><span class="dashicons dashicons-star-filled"></span><span>Reviews</span></button>
						<button type="button" class="kpsp-review-tab" data-panel="import"><span class="dashicons dashicons-upload"></span><span>Import</span></button>
						<button type="button" class="kpsp-review-tab" data-panel="shortcode"><span class="dashicons dashicons-shortcode"></span><span>Shortcode</span></button>
					</div>
					<div class="kpsp-review-panels">
						<div class="kpsp-review-panel is-active" data-panel="general">
							<div class="kpsp-review-grid">
								<p><label>Review Source<br>
									<select name="kpsp_review_source">
										<?php foreach ( $this->get_sources() as $key => $label ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $source, $key ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</label></p>
								<p><label>Reviewed Item Type<br>
									<select name="kpsp_review_item_type">
										<?php foreach ( array( 'LocalBusiness', 'Organization', 'Service', 'Product', 'LegalService' ) as $type ) : ?>
											<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $item_type, $type ); ?>><?php echo esc_html( $type ); ?></option>
										<?php endforeach; ?>
									</select>
								</label></p>
								<p><label>Reviewed Item Name<br><input type="text" class="widefat" name="kpsp_review_item_name" value="<?php echo esc_attr( $item_name ); ?>"></label></p>
								<p><label>Display Style<br>
									<select name="kpsp_review_layout_style">
										<option value="cards" <?php selected( $style, 'cards' ); ?>>Cards</option>
										<option value="grid" <?php selected( $style, 'grid' ); ?>>Grid</option>
										<option value="list" <?php selected( $style, 'list' ); ?>>List</option>
										<option value="slider" <?php selected( $style, 'slider' ); ?>>Slider</option>
										<option value="button" <?php selected( $style, 'button' ); ?>>Button</option>
										<option value="badge" <?php selected( $style, 'badge' ); ?>>Badge</option>
										<option value="sidebar" <?php selected( $style, 'sidebar' ); ?>>Sidebar</option>
										<option value="popup" <?php selected( $style, 'popup' ); ?>>Popup</option>
										<option value="floating" <?php selected( $style, 'floating' ); ?>>Floating</option>
										<option value="minimal" <?php selected( $style, 'minimal' ); ?>>Minimal</option>
										<option value="quotes" <?php selected( $style, 'quotes' ); ?>>Quotes</option>
									</select>
								</label></p>
								<p><label>Button Text<br><input type="text" class="widefat" name="kpsp_review_button_text" value="<?php echo esc_attr( $button_text ); ?>"></label></p>
								<p><label>Button URL<br><input type="url" class="widefat" name="kpsp_review_button_url" value="<?php echo esc_attr( $button_url ); ?>"></label></p>
								<p><label>Minimum Rating<br><input type="number" class="widefat" name="kpsp_review_min_rating" min="1" max="5" step="0.1" value="<?php echo esc_attr( (string) $min_rating ); ?>"></label></p>
								<p><label>Maximum Reviews<br><input type="number" class="widefat" name="kpsp_review_limit" min="1" max="50" step="1" value="<?php echo esc_attr( (string) $review_limit ); ?>"></label></p>
								<p><label>Excerpt Length<br><input type="number" class="widefat" name="kpsp_review_excerpt_length" min="0" max="600" step="1" value="<?php echo esc_attr( (string) $excerpt_length ); ?>"></label></p>
								<p><label>Title Color<br><input type="color" name="kpsp_review_title_color" value="<?php echo esc_attr( $title_color ); ?>"></label></p>
								<p><label>Text Color<br><input type="color" name="kpsp_review_text_color" value="<?php echo esc_attr( $text_color ); ?>"></label></p>
								<p><label>Background<br><input type="color" name="kpsp_review_background" value="<?php echo esc_attr( $background ); ?>"></label></p>
								<p><label>Accent/Star Color<br><input type="color" name="kpsp_review_accent" value="<?php echo esc_attr( $accent ); ?>"></label></p>
							</div>
							<p><label><input type="checkbox" name="kpsp_review_output_schema" value="1" <?php checked( $output_schema, '1' ); ?>> Output review schema JSON-LD with this review group</label></p>
							<p><label><input type="checkbox" name="kpsp_review_show_avatars" value="1" <?php checked( $show_avatars, '1' ); ?>> Show reviewer avatars</label></p>
							<p><label><input type="checkbox" name="kpsp_review_show_replies" value="1" <?php checked( $show_replies, '1' ); ?>> Show business replies</label></p>
							<p><label><input type="checkbox" name="kpsp_review_show_write_review" value="1" <?php checked( $show_button, '1' ); ?>> Show review button</label></p>
							<p><label><input type="checkbox" name="kpsp_review_show_sources" value="1" <?php checked( $show_sources, '1' ); ?>> Show source labels</label></p>
							<p><label><input type="checkbox" name="kpsp_review_anonymize_names" value="1" <?php checked( $anonymize_names, '1' ); ?>> Anonymise reviewer names</label></p>
						</div>
						<div class="kpsp-review-panel" data-panel="reviews">
							<div id="kpsp-review-wrapper">
								<?php foreach ( $reviews as $index => $review ) : ?>
									<?php $this->render_review_row( $index, $review ); ?>
								<?php endforeach; ?>
							</div>
							<p><button type="button" class="button button-primary" id="kpsp-add-review-item">Add Review</button></p>
						</div>
						<div class="kpsp-review-panel" data-panel="import">
							<div class="kpsp-review-shortcodebox" style="margin-bottom:12px;">
								<p><strong>Connected review imports</strong></p>
								<p>Import reviews into this group as editable rows. Imported rows are saved only when you update the Review Group.</p>
								<p><label><input type="checkbox" id="kpsp-review-import-replace" value="1"> Replace current rows instead of appending</label></p>
								<p><span id="kpsp-review-import-status"></span></p>
							</div>

							<div class="kpsp-review-shortcodebox" style="margin-bottom:12px;">
								<p><strong>Google Reviews</strong></p>
								<p class="description">Uses Google Places API (New) with a legacy Place Details fallback. The official Places API returns Google's review sample, up to 5 reviews; full verified-location review history requires Google Business Profile OAuth.</p>
								<div class="kpsp-review-grid">
									<p><label>Connection<br>
										<select name="kpsp_review_google_mode">
											<option value="global" <?php selected( $google_mode, 'global' ); ?>>Use Main Settings</option>
											<option value="custom" <?php selected( $google_mode, 'custom' ); ?>>Use custom values below</option>
										</select>
									</label></p>
									<p><label>Custom Place ID<br><input type="text" class="widefat" name="kpsp_review_google_place_id" value="<?php echo esc_attr( $google_place_id ); ?>"></label></p>
									<p><label>Custom API Key<br><input type="text" class="widefat" name="kpsp_review_google_api_key" value="<?php echo esc_attr( $google_api_key ); ?>"></label></p>
								</div>
								<p><button type="button" class="button button-primary kpsp-import-review-source" data-source="google">Import From Google</button></p>
							</div>

							<div class="kpsp-review-shortcodebox" style="margin-bottom:12px;">
								<p><strong>Google Maps embed</strong></p>
								<p class="description">No-API display option. Paste the official iframe from Google Maps > Share > Embed a map. Google controls what appears inside the embed; it may show the place card/rating and a reviews link, but it does not import review rows.</p>
								<p><label><input type="checkbox" name="kpsp_review_google_embed_enabled" value="1" <?php checked( $google_embed_enabled, '1' ); ?>> Use Google Maps embed instead of local review rows for this shortcode</label></p>
								<p><label>Google Maps Embed Code<br><textarea class="large-text code" rows="5" name="kpsp_review_google_embed_code" placeholder="Paste the official Google Maps iframe code here"><?php echo esc_textarea( $google_embed_code ); ?></textarea></label></p>
								<p class="description">Only official Google Maps embed iframe URLs are kept. Review schema is not output for Google Maps embed-only display.</p>
							</div>

							<div class="kpsp-review-shortcodebox" style="margin-bottom:12px;">
								<p><strong>Trustpilot</strong></p>
								<p class="description">Requires Trustpilot API access for the Business Unit/Data Solutions endpoints.</p>
								<div class="kpsp-review-grid">
									<p><label>Mode<br>
										<select name="kpsp_review_trustpilot_mode">
											<option value="latest" <?php selected( $trustpilot_mode, 'latest' ); ?>>Latest reviews endpoint</option>
											<option value="all" <?php selected( $trustpilot_mode, 'all' ); ?>>All service reviews endpoint</option>
										</select>
									</label></p>
									<p><label>Business Unit ID<br><input type="text" class="widefat" name="kpsp_review_trustpilot_business_unit_id" value="<?php echo esc_attr( $trustpilot_business_unit_id ); ?>" placeholder="Uses Main Settings when blank"></label></p>
									<p><label>Base Domain<br><input type="text" class="widefat" name="kpsp_review_trustpilot_domain" value="<?php echo esc_attr( $trustpilot_domain ); ?>" placeholder="example.co.uk"></label></p>
									<p><label>API Key<br><input type="text" class="widefat" name="kpsp_review_trustpilot_api_key" value="<?php echo esc_attr( $trustpilot_api_key ); ?>" placeholder="Uses Main Settings when blank"></label></p>
								</div>
								<p><button type="button" class="button button-primary kpsp-import-review-source" data-source="trustpilot">Import From Trustpilot</button></p>
							</div>

							<div class="kpsp-review-shortcodebox" style="margin-bottom:12px;">
								<p><strong>Trustpilot TrustBox widget</strong></p>
								<p class="description">Free/official display option. Paste the TrustBox code from Trustpilot Business to show Trustpilot's widget through this Review Group shortcode. Reviews are displayed by Trustpilot and are not imported into editable rows.</p>
								<p><label><input type="checkbox" name="kpsp_review_trustpilot_widget_enabled" value="1" <?php checked( $trustpilot_widget_enabled, '1' ); ?>> Use Trustpilot TrustBox embed instead of local review rows for this shortcode</label></p>
								<p><label>TrustBox Embed Code<br><textarea class="large-text code" rows="6" name="kpsp_review_trustpilot_widget_embed" placeholder="Paste the official Trustpilot TrustBox code here"><?php echo esc_textarea( $trustpilot_widget_embed ); ?></textarea></label></p>
								<p class="description">Only official Trustpilot widget markup is kept. The plugin strips pasted script tags and outputs Trustpilot's current widget bootstrap script itself. Review schema is not output for TrustBox-only display.</p>
							</div>

							<div class="kpsp-review-shortcodebox" style="margin-bottom:12px;">
								<p><strong>ReviewSolicitors</strong></p>
								<p class="description">Uses the custom review API feed URL supplied by ReviewSolicitors. Public scraping is deliberately not used.</p>
								<div class="kpsp-review-grid">
									<p><label>API Feed URL<br><input type="url" class="widefat" name="kpsp_review_reviewsolicitors_api_url" value="<?php echo esc_attr( $reviewsolicitors_api_url ); ?>" placeholder="Uses Main Settings when blank"></label></p>
									<p><label>API Key / Token<br><input type="text" class="widefat" name="kpsp_review_reviewsolicitors_api_key" value="<?php echo esc_attr( $reviewsolicitors_api_key ); ?>" placeholder="Uses Main Settings when blank"></label></p>
									<p><label>Profile URL<br><input type="url" class="widefat" name="kpsp_review_reviewsolicitors_profile_url" value="<?php echo esc_attr( $reviewsolicitors_profile_url ); ?>" placeholder="Uses Main Settings when blank"></label></p>
								</div>
								<p><button type="button" class="button button-primary kpsp-import-review-source" data-source="review_solicitors">Import From ReviewSolicitors</button></p>
							</div>
							<p><label>Import Reviews<br><textarea class="large-text code" rows="8" name="kpsp_review_import_blob" placeholder="Author | Rating | 2026-03-27 | Review text | https://source-url.example | https://avatar.example/img.jpg | Reply text"><?php echo esc_textarea( $import_blob ); ?></textarea></label></p>
							<p class="description">Paste one review per line using: <code>Author | Rating | Date | Review text | Source URL | Avatar URL | Reply</code>. Works for Google, Trustpilot, Tripadvisor, Booking.com, Airbnb, Yelp, Expedia, eBay, Etsy, AliExpress, Hotels.com, Houzz, OpenTable, Review Solicitors, Facebook, or any other site you export from manually.</p>
						</div>
						<div class="kpsp-review-panel" data-panel="shortcode">
							<div class="kpsp-review-shortcodebox">
								<p><strong>Default</strong></p>
								<p><code>[review_group id="<?php echo esc_attr( (string) $post->ID ); ?>"]</code></p>
								<p><strong>With style override</strong></p>
								<p><code>[review_group id="<?php echo esc_attr( (string) $post->ID ); ?>" style="popup"]</code></p>
								<p><strong>Compact filter example</strong></p>
								<p><code>[review_group id="<?php echo esc_attr( (string) $post->ID ); ?>" min_rating="4.5" limit="5" show_avatars="no"]</code></p>
							</div>
						</div>
					</div>
				</div>
			</div>
			<script>
				jQuery(function($){
					var wrapper = $('#kpsp-review-wrapper');
					var index = wrapper.children('.kpsp-review-row').length;
					$('.kpsp-review-tab').on('click', function(e){
						e.preventDefault();
						var key = $(this).data('panel');
						$('.kpsp-review-tab').removeClass('is-active');
						$('.kpsp-review-panel').removeClass('is-active');
						$(this).addClass('is-active');
						$('.kpsp-review-panel[data-panel="' + key + '"]').addClass('is-active');
					});
					$('#kpsp-add-review-item').on('click', function(e){
						e.preventDefault();
						var html = '' +
							'<div class="kpsp-review-row">' +
								'<div class="kpsp-review-grid">' +
									'<p><label>Author<br><input type="text" class="widefat" name="kpsp_review_group_items[' + index + '][author]"></label></p>' +
									'<p><label>Rating<br><input type="number" class="widefat" name="kpsp_review_group_items[' + index + '][rating]" min="1" max="5" step="0.1"></label></p>' +
									'<p><label>Date<br><input type="date" class="widefat" name="kpsp_review_group_items[' + index + '][date]"></label></p>' +
									'<p><label>Source<br><input type="text" class="widefat" name="kpsp_review_group_items[' + index + '][source]"></label></p>' +
									'<p><label>Source URL<br><input type="url" class="widefat" name="kpsp_review_group_items[' + index + '][url]"></label></p>' +
									'<p><label>Avatar URL<br><input type="url" class="widefat" name="kpsp_review_group_items[' + index + '][avatar]"></label></p>' +
								'</div>' +
								'<p><label>Review Text<br><textarea class="widefat" rows="4" name="kpsp_review_group_items[' + index + '][text]"></textarea></label></p>' +
								'<p><label>Reply<br><textarea class="widefat" rows="2" name="kpsp_review_group_items[' + index + '][reply]"></textarea></label></p>' +
								'<p><label><input type="checkbox" name="kpsp_review_group_items[' + index + '][highlight]" value="1"> Highlight</label> <label><input type="checkbox" name="kpsp_review_group_items[' + index + '][hidden]" value="1"> Hide</label></p>' +
								'<p><button type="button" class="button kpsp-remove-review-item">Remove</button></p>' +
							'</div>';
						wrapper.append(html);
						index++;
					});
					$('.kpsp-import-review-source').on('click', function(e){
						e.preventDefault();
						var provider = $(this).data('source');
						var replaceRows = $('#kpsp-review-import-replace').is(':checked');
						$('#kpsp-review-import-status').text('Importing reviews...');
						$.post(ajaxurl, {
							action: 'kpsp_import_review_source_reviews',
							nonce: '<?php echo esc_js( wp_create_nonce( 'kpsp_import_google_reviews' ) ); ?>',
							provider: provider,
							start_index: replaceRows ? 0 : index,
							limit: $('input[name="kpsp_review_limit"]').val() || 10,
							google_mode: $('select[name="kpsp_review_google_mode"]').val(),
							google_api_key: $('input[name="kpsp_review_google_api_key"]').val(),
							google_place_id: $('input[name="kpsp_review_google_place_id"]').val(),
							trustpilot_mode: $('select[name="kpsp_review_trustpilot_mode"]').val(),
							trustpilot_api_key: $('input[name="kpsp_review_trustpilot_api_key"]').val(),
							trustpilot_business_unit_id: $('input[name="kpsp_review_trustpilot_business_unit_id"]').val(),
							trustpilot_domain: $('input[name="kpsp_review_trustpilot_domain"]').val(),
							reviewsolicitors_api_url: $('input[name="kpsp_review_reviewsolicitors_api_url"]').val(),
							reviewsolicitors_api_key: $('input[name="kpsp_review_reviewsolicitors_api_key"]').val(),
							reviewsolicitors_profile_url: $('input[name="kpsp_review_reviewsolicitors_profile_url"]').val()
						}).done(function(response){
							if (!response || !response.success) {
								$('#kpsp-review-import-status').text(response && response.data && response.data.message ? response.data.message : 'Review import failed.');
								return;
							}
							if (replaceRows) {
								wrapper.html(response.data.rows_html || '');
							} else {
								wrapper.append(response.data.rows_html || '');
							}
							index = wrapper.children('.kpsp-review-row').length;
							if (response.data.item_name) {
								$('input[name="kpsp_review_item_name"]').val(response.data.item_name);
							}
							if (response.data.button_url) {
								$('input[name="kpsp_review_button_url"]').val(response.data.button_url);
							}
							if (response.data.source_key) {
								$('select[name="kpsp_review_source"]').val(response.data.source_key);
							}
							$('#kpsp-review-import-status').text(response.data.message || 'Reviews imported.');
						}).fail(function(){
							$('#kpsp-review-import-status').text('Review import failed. Please check the provider settings.');
						});
					});
					$(document).on('click', '.kpsp-remove-review-item', function(e){
						e.preventDefault();
						$(this).closest('.kpsp-review-row').remove();
					});
				});
			</script>
			<?php
		}

		private function render_review_row( $index, $review ) {
			?>
			<div class="kpsp-review-row">
				<div class="kpsp-review-grid">
					<p><label>Author<br><input type="text" class="widefat" name="kpsp_review_group_items[<?php echo (int) $index; ?>][author]" value="<?php echo esc_attr( $review['author'] ?? '' ); ?>"></label></p>
					<p><label>Rating<br><input type="number" class="widefat" name="kpsp_review_group_items[<?php echo (int) $index; ?>][rating]" min="1" max="5" step="0.1" value="<?php echo esc_attr( (string) ( $review['rating'] ?? '' ) ); ?>"></label></p>
					<p><label>Date<br><input type="date" class="widefat" name="kpsp_review_group_items[<?php echo (int) $index; ?>][date]" value="<?php echo esc_attr( $review['date'] ?? '' ); ?>"></label></p>
					<p><label>Source<br><input type="text" class="widefat" name="kpsp_review_group_items[<?php echo (int) $index; ?>][source]" value="<?php echo esc_attr( $review['source'] ?? '' ); ?>"></label></p>
					<p><label>Source URL<br><input type="url" class="widefat" name="kpsp_review_group_items[<?php echo (int) $index; ?>][url]" value="<?php echo esc_attr( $review['url'] ?? '' ); ?>"></label></p>
					<p><label>Avatar URL<br><input type="url" class="widefat" name="kpsp_review_group_items[<?php echo (int) $index; ?>][avatar]" value="<?php echo esc_attr( $review['avatar'] ?? '' ); ?>"></label></p>
				</div>
				<p><label>Review Text<br><textarea class="widefat" rows="4" name="kpsp_review_group_items[<?php echo (int) $index; ?>][text]"><?php echo esc_textarea( $review['text'] ?? '' ); ?></textarea></label></p>
				<p><label>Reply<br><textarea class="widefat" rows="2" name="kpsp_review_group_items[<?php echo (int) $index; ?>][reply]"><?php echo esc_textarea( $review['reply'] ?? '' ); ?></textarea></label></p>
				<p><label><input type="checkbox" name="kpsp_review_group_items[<?php echo (int) $index; ?>][highlight]" value="1" <?php checked( ! empty( $review['highlight'] ) ); ?>> Highlight</label> <label><input type="checkbox" name="kpsp_review_group_items[<?php echo (int) $index; ?>][hidden]" value="1" <?php checked( ! empty( $review['hidden'] ) ); ?>> Hide</label></p>
				<p><button type="button" class="button kpsp-remove-review-item">Remove</button></p>
			</div>
			<?php
		}

		public function save_metabox( $post_id ) {
			if ( ! isset( $_POST['kpsp_review_group_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kpsp_review_group_nonce'] ) ), 'kpsp_save_review_group' ) ) {
				return;
			}

			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) || 'review_group' !== get_post_type( $post_id ) ) {
				return;
			}

			$reviews = array();
			if ( isset( $_POST['kpsp_review_group_items'] ) && is_array( $_POST['kpsp_review_group_items'] ) ) {
				foreach ( wp_unslash( $_POST['kpsp_review_group_items'] ) as $item ) {
					$author = isset( $item['author'] ) ? sanitize_text_field( $item['author'] ) : '';
					$rating = isset( $item['rating'] ) ? max( 1, min( 5, (float) $item['rating'] ) ) : 0;
					$date   = isset( $item['date'] ) ? sanitize_text_field( $item['date'] ) : '';
					$text   = isset( $item['text'] ) ? sanitize_textarea_field( $item['text'] ) : '';
					$url    = isset( $item['url'] ) ? esc_url_raw( $item['url'] ) : '';
					if ( '' === $author || '' === $text || 0 === $rating ) {
						continue;
					}
					$reviews[] = array(
						'author' => $author,
						'rating' => $rating,
						'date'   => $date,
						'text'   => $text,
						'url'    => $url,
						'source' => isset( $item['source'] ) ? sanitize_text_field( $item['source'] ) : '',
						'avatar' => isset( $item['avatar'] ) ? esc_url_raw( $item['avatar'] ) : '',
						'reply'  => isset( $item['reply'] ) ? sanitize_textarea_field( $item['reply'] ) : '',
						'highlight' => ! empty( $item['highlight'] ) ? '1' : '0',
						'hidden' => ! empty( $item['hidden'] ) ? '1' : '0',
					);
				}
			}

			$import_blob = isset( $_POST['kpsp_review_import_blob'] ) ? sanitize_textarea_field( wp_unslash( $_POST['kpsp_review_import_blob'] ) ) : '';
			if ( '' !== $import_blob ) {
				foreach ( preg_split( '/\r\n|\r|\n/', $import_blob ) as $line ) {
					$parts = array_map( 'trim', explode( '|', $line ) );
					if ( count( $parts ) < 4 ) {
						continue;
					}
					$reviews[] = array(
						'author' => sanitize_text_field( $parts[0] ),
						'rating' => max( 1, min( 5, (float) $parts[1] ) ),
						'date'   => isset( $parts[2] ) ? sanitize_text_field( $parts[2] ) : '',
						'text'   => isset( $parts[3] ) ? sanitize_textarea_field( $parts[3] ) : '',
						'url'    => isset( $parts[4] ) ? esc_url_raw( $parts[4] ) : '',
						'source' => ucwords( str_replace( '_', ' ', sanitize_key( isset( $_POST['kpsp_review_source'] ) ? wp_unslash( $_POST['kpsp_review_source'] ) : 'manual' ) ) ),
						'avatar' => isset( $parts[5] ) ? esc_url_raw( $parts[5] ) : '',
						'reply'  => isset( $parts[6] ) ? sanitize_textarea_field( $parts[6] ) : '',
						'highlight' => '0',
						'hidden' => '0',
					);
				}
			}

			$reviews = class_exists( 'KPSP_Review_Integrations' ) ? KPSP_Review_Integrations::dedupe_reviews( $reviews ) : $reviews;

			update_post_meta( $post_id, 'kpsp_review_group_items', $reviews );
			update_post_meta( $post_id, 'kpsp_review_source', sanitize_key( isset( $_POST['kpsp_review_source'] ) ? wp_unslash( $_POST['kpsp_review_source'] ) : 'google' ) );
			update_post_meta( $post_id, 'kpsp_review_item_name', sanitize_text_field( isset( $_POST['kpsp_review_item_name'] ) ? wp_unslash( $_POST['kpsp_review_item_name'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_item_type', sanitize_text_field( isset( $_POST['kpsp_review_item_type'] ) ? wp_unslash( $_POST['kpsp_review_item_type'] ) : 'LocalBusiness' ) );
			update_post_meta( $post_id, 'kpsp_review_layout_style', sanitize_key( isset( $_POST['kpsp_review_layout_style'] ) ? wp_unslash( $_POST['kpsp_review_layout_style'] ) : 'cards' ) );
			update_post_meta( $post_id, 'kpsp_review_title_color', sanitize_hex_color( isset( $_POST['kpsp_review_title_color'] ) ? wp_unslash( $_POST['kpsp_review_title_color'] ) : '#0d2344' ) );
			update_post_meta( $post_id, 'kpsp_review_text_color', sanitize_hex_color( isset( $_POST['kpsp_review_text_color'] ) ? wp_unslash( $_POST['kpsp_review_text_color'] ) : '#4b5563' ) );
			update_post_meta( $post_id, 'kpsp_review_background', sanitize_hex_color( isset( $_POST['kpsp_review_background'] ) ? wp_unslash( $_POST['kpsp_review_background'] ) : '#ffffff' ) );
			update_post_meta( $post_id, 'kpsp_review_accent', sanitize_hex_color( isset( $_POST['kpsp_review_accent'] ) ? wp_unslash( $_POST['kpsp_review_accent'] ) : '#1967d2' ) );
			update_post_meta( $post_id, 'kpsp_review_import_blob', $import_blob );
			update_post_meta( $post_id, 'kpsp_review_output_schema', ! empty( $_POST['kpsp_review_output_schema'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_button_text', sanitize_text_field( isset( $_POST['kpsp_review_button_text'] ) ? wp_unslash( $_POST['kpsp_review_button_text'] ) : 'Leave a Review' ) );
			update_post_meta( $post_id, 'kpsp_review_button_url', esc_url_raw( isset( $_POST['kpsp_review_button_url'] ) ? wp_unslash( $_POST['kpsp_review_button_url'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_show_avatars', ! empty( $_POST['kpsp_review_show_avatars'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_show_replies', ! empty( $_POST['kpsp_review_show_replies'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_show_write_review', ! empty( $_POST['kpsp_review_show_write_review'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_show_sources', ! empty( $_POST['kpsp_review_show_sources'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_anonymize_names', ! empty( $_POST['kpsp_review_anonymize_names'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_min_rating', isset( $_POST['kpsp_review_min_rating'] ) ? max( 1, min( 5, (float) wp_unslash( $_POST['kpsp_review_min_rating'] ) ) ) : 1 );
			update_post_meta( $post_id, 'kpsp_review_limit', isset( $_POST['kpsp_review_limit'] ) ? max( 1, min( 50, (int) wp_unslash( $_POST['kpsp_review_limit'] ) ) ) : 6 );
			update_post_meta( $post_id, 'kpsp_review_excerpt_length', isset( $_POST['kpsp_review_excerpt_length'] ) ? max( 0, min( 600, (int) wp_unslash( $_POST['kpsp_review_excerpt_length'] ) ) ) : 0 );
			update_post_meta( $post_id, 'kpsp_review_google_mode', isset( $_POST['kpsp_review_google_mode'] ) && 'custom' === sanitize_key( wp_unslash( $_POST['kpsp_review_google_mode'] ) ) ? 'custom' : 'global' );
			update_post_meta( $post_id, 'kpsp_review_google_api_key', sanitize_text_field( isset( $_POST['kpsp_review_google_api_key'] ) ? wp_unslash( $_POST['kpsp_review_google_api_key'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_google_place_id', sanitize_text_field( isset( $_POST['kpsp_review_google_place_id'] ) ? wp_unslash( $_POST['kpsp_review_google_place_id'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_google_embed_enabled', ! empty( $_POST['kpsp_review_google_embed_enabled'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_google_embed_code', $this->sanitize_google_maps_embed( isset( $_POST['kpsp_review_google_embed_code'] ) ? wp_unslash( $_POST['kpsp_review_google_embed_code'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_trustpilot_api_key', sanitize_text_field( isset( $_POST['kpsp_review_trustpilot_api_key'] ) ? wp_unslash( $_POST['kpsp_review_trustpilot_api_key'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_trustpilot_business_unit_id', sanitize_text_field( isset( $_POST['kpsp_review_trustpilot_business_unit_id'] ) ? wp_unslash( $_POST['kpsp_review_trustpilot_business_unit_id'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_trustpilot_domain', sanitize_text_field( isset( $_POST['kpsp_review_trustpilot_domain'] ) ? wp_unslash( $_POST['kpsp_review_trustpilot_domain'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_trustpilot_mode', isset( $_POST['kpsp_review_trustpilot_mode'] ) && 'all' === sanitize_key( wp_unslash( $_POST['kpsp_review_trustpilot_mode'] ) ) ? 'all' : 'latest' );
			update_post_meta( $post_id, 'kpsp_review_trustpilot_widget_enabled', ! empty( $_POST['kpsp_review_trustpilot_widget_enabled'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_review_trustpilot_widget_embed', $this->sanitize_trustpilot_widget_embed( isset( $_POST['kpsp_review_trustpilot_widget_embed'] ) ? wp_unslash( $_POST['kpsp_review_trustpilot_widget_embed'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_reviewsolicitors_api_url', esc_url_raw( isset( $_POST['kpsp_review_reviewsolicitors_api_url'] ) ? wp_unslash( $_POST['kpsp_review_reviewsolicitors_api_url'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_reviewsolicitors_api_key', sanitize_text_field( isset( $_POST['kpsp_review_reviewsolicitors_api_key'] ) ? wp_unslash( $_POST['kpsp_review_reviewsolicitors_api_key'] ) : '' ) );
			update_post_meta( $post_id, 'kpsp_review_reviewsolicitors_profile_url', esc_url_raw( isset( $_POST['kpsp_review_reviewsolicitors_profile_url'] ) ? wp_unslash( $_POST['kpsp_review_reviewsolicitors_profile_url'] ) : '' ) );
		}

		public function render_shortcode( $atts ) {
			$atts = shortcode_atts(
				array(
					'id'              => 0,
					'style'           => '',
					'limit'           => '',
					'min_rating'      => '',
					'show_avatars'    => '',
					'show_replies'    => '',
					'show_button'     => '',
					'show_sources'    => '',
					'anonymize_names' => '',
				),
				$atts,
				'review_group'
			);

			$post_id = absint( $atts['id'] );
			if ( ! $post_id ) {
				return '<p>No review group selected.</p>';
			}

			$trustpilot_widget = $this->render_trustpilot_widget_embed( $post_id );
			if ( '' !== $trustpilot_widget ) {
				return $trustpilot_widget;
			}

			$google_embed = $this->render_google_maps_embed( $post_id );
			if ( '' !== $google_embed ) {
				return $google_embed;
			}

			$reviews = get_post_meta( $post_id, 'kpsp_review_group_items', true );
			if ( empty( $reviews ) || ! is_array( $reviews ) ) {
				return '<p>No reviews found in this group.</p>';
			}

			$style         = $atts['style'] ? sanitize_key( $atts['style'] ) : get_post_meta( $post_id, 'kpsp_review_layout_style', true );
			$style         = $style ? $style : 'cards';
			$item_name     = get_post_meta( $post_id, 'kpsp_review_item_name', true ) ?: get_bloginfo( 'name' );
			$item_type     = get_post_meta( $post_id, 'kpsp_review_item_type', true ) ?: 'LocalBusiness';
			$title_color   = get_post_meta( $post_id, 'kpsp_review_title_color', true ) ?: '#0d2344';
			$text_color    = get_post_meta( $post_id, 'kpsp_review_text_color', true ) ?: '#4b5563';
			$background    = get_post_meta( $post_id, 'kpsp_review_background', true ) ?: '#ffffff';
			$accent        = get_post_meta( $post_id, 'kpsp_review_accent', true ) ?: '#1967d2';
			$button_text   = get_post_meta( $post_id, 'kpsp_review_button_text', true ) ?: 'Leave a Review';
			$button_url    = get_post_meta( $post_id, 'kpsp_review_button_url', true ) ?: '';
			$show_avatars  = '' === get_post_meta( $post_id, 'kpsp_review_show_avatars', true ) ? true : '1' === get_post_meta( $post_id, 'kpsp_review_show_avatars', true );
			$show_replies  = '' === get_post_meta( $post_id, 'kpsp_review_show_replies', true ) ? true : '1' === get_post_meta( $post_id, 'kpsp_review_show_replies', true );
			$show_button   = '' === get_post_meta( $post_id, 'kpsp_review_show_write_review', true ) ? true : '1' === get_post_meta( $post_id, 'kpsp_review_show_write_review', true );
			$show_sources  = '' === get_post_meta( $post_id, 'kpsp_review_show_sources', true ) ? true : '1' === get_post_meta( $post_id, 'kpsp_review_show_sources', true );
			$anonymize     = '1' === get_post_meta( $post_id, 'kpsp_review_anonymize_names', true );
			$min_rating    = '' === get_post_meta( $post_id, 'kpsp_review_min_rating', true ) ? 1 : (float) get_post_meta( $post_id, 'kpsp_review_min_rating', true );
			$review_limit  = '' === get_post_meta( $post_id, 'kpsp_review_limit', true ) ? 6 : (int) get_post_meta( $post_id, 'kpsp_review_limit', true );
			$excerpt_len   = '' === get_post_meta( $post_id, 'kpsp_review_excerpt_length', true ) ? 0 : (int) get_post_meta( $post_id, 'kpsp_review_excerpt_length', true );
			$output_schema = get_post_meta( $post_id, 'kpsp_review_output_schema', true );
			$output_schema = '' === $output_schema ? true : '1' === $output_schema;

			if ( '' !== $atts['min_rating'] ) {
				$min_rating = max( 1, min( 5, (float) $atts['min_rating'] ) );
			}
			if ( '' !== $atts['limit'] ) {
				$review_limit = max( 1, (int) $atts['limit'] );
			}
			if ( '' !== $atts['show_avatars'] ) {
				$show_avatars = $this->attr_truthy( $atts['show_avatars'] );
			}
			if ( '' !== $atts['show_replies'] ) {
				$show_replies = $this->attr_truthy( $atts['show_replies'] );
			}
			if ( '' !== $atts['show_button'] ) {
				$show_button = $this->attr_truthy( $atts['show_button'] );
			}
			if ( '' !== $atts['show_sources'] ) {
				$show_sources = $this->attr_truthy( $atts['show_sources'] );
			}
			if ( '' !== $atts['anonymize_names'] ) {
				$anonymize = $this->attr_truthy( $atts['anonymize_names'] );
			}

			$reviews = array_values(
				array_filter(
					$reviews,
					static function( $review ) use ( $min_rating ) {
						return empty( $review['hidden'] ) && (float) ( $review['rating'] ?? 0 ) >= $min_rating;
					}
				)
			);
			$reviews = array_slice( $reviews, 0, $review_limit );
			if ( empty( $reviews ) ) {
				return '<p>No reviews found in this group.</p>';
			}

			$instance_id = 'kpsp-review-' . $post_id . '-' . wp_rand( 1000, 999999 );
			$avg_rating  = array_sum( wp_list_pluck( $reviews, 'rating' ) ) / count( $reviews );
			$summary     = sprintf( 'Rated %.1f/5 from %d reviews', round( $avg_rating, 1 ), count( $reviews ) );
			$popup_like  = in_array( $style, array( 'button', 'badge', 'popup', 'floating' ), true );

			ob_start();
			?>
			<style>
				#<?php echo esc_attr( $instance_id ); ?>{--kpsp-review-title:<?php echo esc_attr( $title_color ); ?>;--kpsp-review-text:<?php echo esc_attr( $text_color ); ?>;--kpsp-review-bg:<?php echo esc_attr( $background ); ?>;--kpsp-review-accent:<?php echo esc_attr( $accent ); ?>;position:relative;font-family:inherit}
				#<?php echo esc_attr( $instance_id ); ?> *{box-sizing:border-box}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-summary{display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:16px 18px;margin-bottom:14px;background:var(--kpsp-review-bg);border:1px solid rgba(37,99,235,.14);border-radius:18px;color:var(--kpsp-review-title)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-summary strong{font-size:20px;line-height:1}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-summary small{display:block;color:var(--kpsp-review-text);font-size:13px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-stars{color:var(--kpsp-review-accent);letter-spacing:2px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-toggle,
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-cta a{display:inline-flex;align-items:center;justify-content:center;padding:11px 16px;background:var(--kpsp-review-accent);border-radius:999px;color:#fff;text-decoration:none;font-weight:700;border:0;cursor:pointer}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-list{display:grid;gap:14px}
				#<?php echo esc_attr( $instance_id ); ?>.style-cards .kpsp-review-list,
				#<?php echo esc_attr( $instance_id ); ?>.style-grid .kpsp-review-list{grid-template-columns:repeat(auto-fit,minmax(250px,1fr))}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-slider-track{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(260px,1fr);gap:14px;overflow:auto;scroll-snap-type:x mandatory;padding-bottom:4px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-slider-track .kpsp-review-item{scroll-snap-align:start}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-item{background:var(--kpsp-review-bg);border:1px solid rgba(37,99,235,.12);border-radius:18px;padding:18px;color:var(--kpsp-review-text)}
				#<?php echo esc_attr( $instance_id ); ?>.style-minimal .kpsp-review-item{padding:14px 0;border:0;border-bottom:1px solid rgba(37,99,235,.12);border-radius:0;background:transparent}
				#<?php echo esc_attr( $instance_id ); ?>.style-quotes .kpsp-review-item{border-left:4px solid var(--kpsp-review-accent);position:relative}
				#<?php echo esc_attr( $instance_id ); ?>.style-quotes .kpsp-review-item:before{content:'"';position:absolute;top:6px;right:16px;font-size:44px;color:rgba(37,99,235,.18);line-height:1}
				#<?php echo esc_attr( $instance_id ); ?>.style-sidebar{max-width:360px}
				#<?php echo esc_attr( $instance_id ); ?>.style-badge .kpsp-review-summary,
				#<?php echo esc_attr( $instance_id ); ?>.style-button .kpsp-review-summary{display:inline-flex}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-head{display:flex;gap:12px;align-items:flex-start;margin-bottom:10px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-avatar{width:44px;height:44px;border-radius:999px;background:#e6eef8;overflow:hidden;display:flex;align-items:center;justify-content:center;font-weight:700;color:var(--kpsp-review-title);flex-shrink:0}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-avatar img{width:100%;height:100%;object-fit:cover}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-author{font-weight:700;color:var(--kpsp-review-title);margin-bottom:4px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-source{display:inline-flex;padding:4px 10px;border-radius:999px;background:rgba(37,99,235,.08);color:var(--kpsp-review-title);font-size:12px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-text{color:var(--kpsp-review-text);line-height:1.7}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-meta{font-size:12px;color:var(--kpsp-review-text);opacity:.8;margin-top:10px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-reply{margin-top:12px;padding:12px;border-left:4px solid var(--kpsp-review-accent);background:rgba(37,99,235,.06);border-radius:10px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-item.is-highlight{box-shadow:0 12px 30px rgba(37,99,235,.12)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-panel{display:block}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-panel.is-collapsed{display:none}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-overlay{display:none;position:fixed;inset:0;background:rgba(13,35,68,.55);z-index:99998}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-overlay.is-active{display:block}
				#<?php echo esc_attr( $instance_id ); ?>.style-popup .kpsp-review-panel,
				#<?php echo esc_attr( $instance_id ); ?>.style-floating .kpsp-review-panel{display:none;position:fixed;right:20px;bottom:20px;z-index:99999;max-width:min(380px,calc(100vw - 24px));max-height:80vh;overflow:auto;padding:16px;border-radius:20px;background:#fff;box-shadow:0 24px 60px rgba(13,35,68,.22)}
				#<?php echo esc_attr( $instance_id ); ?>.style-popup .kpsp-review-panel.is-open,
				#<?php echo esc_attr( $instance_id ); ?>.style-floating .kpsp-review-panel.is-open{display:block}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-slider-controls{display:flex;gap:10px;margin:0 0 14px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-slider-controls button{border:1px solid rgba(37,99,235,.16);background:#fff;border-radius:999px;padding:8px 12px;cursor:pointer;color:var(--kpsp-review-title)}
				@media (max-width:640px){#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-summary{padding:14px}#<?php echo esc_attr( $instance_id ); ?> .kpsp-review-item{padding:16px}}
			</style>
			<div class="kpsp-review-shortcode style-<?php echo esc_attr( $style ); ?>" id="<?php echo esc_attr( $instance_id ); ?>">
				<?php if ( in_array( $style, array( 'button', 'badge', 'popup', 'floating' ), true ) ) : ?>
					<div class="kpsp-review-summary">
						<strong><?php echo esc_html( number_format_i18n( $avg_rating, 1 ) ); ?></strong>
						<div>
							<div class="kpsp-review-stars"><?php echo wp_kses_post( $this->render_stars( $avg_rating ) ); ?></div>
							<small><?php echo esc_html( $summary ); ?></small>
						</div>
						<button type="button" class="kpsp-review-toggle"><?php echo esc_html( 'button' === $style ? $button_text : 'Read Reviews' ); ?></button>
					</div>
				<?php else : ?>
					<div class="kpsp-review-summary">
						<strong><?php echo esc_html( number_format_i18n( $avg_rating, 1 ) ); ?></strong>
						<div>
							<div class="kpsp-review-stars"><?php echo wp_kses_post( $this->render_stars( $avg_rating ) ); ?></div>
							<small><?php echo esc_html( $summary ); ?></small>
						</div>
					</div>
				<?php endif; ?>
				<?php if ( in_array( $style, array( 'popup', 'floating' ), true ) ) : ?>
					<div class="kpsp-review-overlay"></div>
				<?php endif; ?>
				<div class="kpsp-review-panel <?php echo $popup_like ? 'is-collapsed' : ''; ?>">
					<?php if ( 'slider' === $style ) : ?>
						<div class="kpsp-review-slider-controls">
							<button type="button" class="kpsp-review-prev" aria-label="Previous reviews">Prev</button>
							<button type="button" class="kpsp-review-next" aria-label="Next reviews">Next</button>
						</div>
					<?php endif; ?>
					<div class="<?php echo 'slider' === $style ? 'kpsp-review-slider-track' : 'kpsp-review-list'; ?>">
						<?php foreach ( $reviews as $review ) : ?>
							<?php
							$author_name  = ! empty( $review['author'] ) ? $review['author'] : 'Reviewer';
							$author_name  = $anonymize ? $this->anonymize_author( $author_name ) : $author_name;
							$display_text = ! empty( $excerpt_len ) ? $this->trim_review_text( $review['text'], $excerpt_len ) : $review['text'];
							?>
							<div class="kpsp-review-item <?php echo ! empty( $review['highlight'] ) ? 'is-highlight' : ''; ?>">
								<div class="kpsp-review-head">
									<?php if ( $show_avatars ) : ?>
										<div class="kpsp-review-avatar">
											<?php if ( ! empty( $review['avatar'] ) ) : ?>
												<img src="<?php echo esc_url( $review['avatar'] ); ?>" alt="<?php echo esc_attr( $author_name ); ?>">
											<?php else : ?>
												<?php echo esc_html( strtoupper( substr( (string) $author_name, 0, 1 ) ) ); ?>
											<?php endif; ?>
										</div>
									<?php endif; ?>
									<div>
										<div class="kpsp-review-author"><?php echo esc_html( $author_name ); ?></div>
										<?php if ( $show_sources && ! empty( $review['source'] ) ) : ?>
											<div class="kpsp-review-source"><?php echo esc_html( $review['source'] ); ?></div>
										<?php endif; ?>
									</div>
								</div>
								<div class="kpsp-review-stars"><?php echo wp_kses_post( $this->render_stars( (float) $review['rating'] ) ); ?></div>
								<div class="kpsp-review-text"><?php echo esc_html( $display_text ); ?></div>
								<?php if ( $show_replies && ! empty( $review['reply'] ) ) : ?>
									<div class="kpsp-review-reply"><strong>Reply:</strong> <?php echo esc_html( $review['reply'] ); ?></div>
								<?php endif; ?>
								<div class="kpsp-review-meta"><?php echo esc_html( $review['date'] ); ?><?php echo ! empty( $review['url'] ) ? ' | ' . esc_html( wp_parse_url( $review['url'], PHP_URL_HOST ) ) : ''; ?></div>
							</div>
						<?php endforeach; ?>
					</div>
					<?php if ( $show_button && ! empty( $button_url ) && ! in_array( $style, array( 'button', 'badge' ), true ) ) : ?>
						<div class="kpsp-review-actions">
							<div class="kpsp-review-cta"><a href="<?php echo esc_url( $button_url ); ?>" target="_blank" rel="nofollow noopener"><?php echo esc_html( $button_text ); ?></a></div>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<script>
				(function(){
					var root = document.getElementById('<?php echo esc_js( $instance_id ); ?>');
					if (!root) { return; }
					var toggle = root.querySelector('.kpsp-review-toggle');
					var panel = root.querySelector('.kpsp-review-panel');
					var overlay = root.querySelector('.kpsp-review-overlay');
					if (toggle && panel) {
						toggle.addEventListener('click', function(){
							panel.classList.toggle('is-open');
							panel.classList.toggle('is-collapsed');
							if (overlay) { overlay.classList.toggle('is-active'); }
						});
					}
					if (overlay && panel) {
						overlay.addEventListener('click', function(){
							panel.classList.remove('is-open');
							panel.classList.add('is-collapsed');
							overlay.classList.remove('is-active');
						});
					}
					var track = root.querySelector('.kpsp-review-slider-track');
					var prev = root.querySelector('.kpsp-review-prev');
					var next = root.querySelector('.kpsp-review-next');
					if (track && prev && next) {
						prev.addEventListener('click', function(){ track.scrollBy({left: -320, behavior: 'smooth'}); });
						next.addEventListener('click', function(){ track.scrollBy({left: 320, behavior: 'smooth'}); });
					}
				})();
			</script>
			<?php if ( $output_schema ) : ?>
				<script type="application/ld+json">
				<?php
				echo wp_json_encode(
					array(
						'@context'        => 'https://schema.org',
						'@type'           => $item_type,
						'name'            => $item_name,
						'aggregateRating' => array(
							'@type'       => 'AggregateRating',
							'ratingValue' => round( $avg_rating, 1 ),
							'reviewCount' => count( $reviews ),
						),
						'review'          => array_map(
							static function( $review ) {
								return array(
									'@type'         => 'Review',
									'author'        => $review['author'],
									'datePublished' => $review['date'],
									'reviewBody'    => $review['text'],
									'publisher'     => ! empty( $review['source'] ) ? $review['source'] : '',
									'reviewRating'  => array(
										'@type'       => 'Rating',
										'ratingValue' => (float) $review['rating'],
										'bestRating'  => 5,
									),
								);
							},
							$reviews
						),
					),
					JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
				);
				?>
				</script>
			<?php endif; ?>
			<?php

			return ob_get_clean();
		}

		public function ajax_import_google_reviews() {
			$_POST['provider'] = 'google';
			$this->ajax_import_review_source_reviews();
		}

		public function ajax_import_review_source_reviews() {
			check_ajax_referer( 'kpsp_import_google_reviews', 'nonce' );

			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
			}

			if ( ! class_exists( 'KPSP_Review_Integrations' ) ) {
				wp_send_json_error( array( 'message' => 'Review integrations are not available.' ) );
			}

			$provider    = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'google';
			$google_mode = isset( $_POST['google_mode'] ) ? sanitize_key( wp_unslash( $_POST['google_mode'] ) ) : 'global';
			$start_index = isset( $_POST['start_index'] ) ? max( 0, (int) wp_unslash( $_POST['start_index'] ) ) : 0;
			$limit       = isset( $_POST['limit'] ) ? max( 1, min( 50, (int) wp_unslash( $_POST['limit'] ) ) ) : 10;

			$args = array(
				'limit'                             => $limit,
				'api_key'                           => 'custom' === $google_mode && isset( $_POST['google_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['google_api_key'] ) ) : '',
				'place_id'                          => 'custom' === $google_mode && isset( $_POST['google_place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['google_place_id'] ) ) : '',
				'trustpilot_mode'                   => isset( $_POST['trustpilot_mode'] ) ? sanitize_key( wp_unslash( $_POST['trustpilot_mode'] ) ) : 'latest',
				'trustpilot_api_key'                => isset( $_POST['trustpilot_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['trustpilot_api_key'] ) ) : '',
				'trustpilot_business_unit_id'       => isset( $_POST['trustpilot_business_unit_id'] ) ? sanitize_text_field( wp_unslash( $_POST['trustpilot_business_unit_id'] ) ) : '',
				'trustpilot_domain'                 => isset( $_POST['trustpilot_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['trustpilot_domain'] ) ) : '',
				'reviewsolicitors_api_url'          => isset( $_POST['reviewsolicitors_api_url'] ) ? esc_url_raw( wp_unslash( $_POST['reviewsolicitors_api_url'] ) ) : '',
				'reviewsolicitors_api_key'          => isset( $_POST['reviewsolicitors_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['reviewsolicitors_api_key'] ) ) : '',
				'reviewsolicitors_profile_url'      => isset( $_POST['reviewsolicitors_profile_url'] ) ? esc_url_raw( wp_unslash( $_POST['reviewsolicitors_profile_url'] ) ) : '',
			);

			$payload = KPSP_Review_Integrations::fetch_source_reviews( $provider, $args );
			if ( is_wp_error( $payload ) ) {
				wp_send_json_error( array( 'message' => $payload->get_error_message() ) );
			}

			$reviews = isset( $payload['reviews'] ) && is_array( $payload['reviews'] ) ? $payload['reviews'] : array();
			if ( empty( $reviews ) ) {
				wp_send_json_error( array( 'message' => 'No reviews were returned by this provider.' ) );
			}

			ob_start();
			foreach ( $reviews as $offset => $review ) {
				$this->render_review_row( $start_index + $offset, $review );
			}
			$rows_html = ob_get_clean();

			$labels = array(
				'google'            => 'Google',
				'trustpilot'        => 'Trustpilot',
				'review_solicitors' => 'ReviewSolicitors',
			);
			$label = isset( $labels[ $provider ] ) ? $labels[ $provider ] : 'provider';

			wp_send_json_success(
				array(
					'message'    => sprintf( 'Imported %d %s reviews.', count( $reviews ), $label ),
					'rows_html'  => $rows_html,
					'item_name'  => isset( $payload['item_name'] ) ? sanitize_text_field( $payload['item_name'] ) : '',
					'button_url' => isset( $payload['button_url'] ) ? esc_url_raw( $payload['button_url'] ) : '',
					'source_key' => $provider,
				)
			);
		}

		public function add_shortcode_column( $columns ) {
			$columns['shortcode'] = 'Shortcode';
			return $columns;
		}

		public function render_shortcode_column( $column, $post_id ) {
			if ( 'shortcode' !== $column ) {
				return;
			}

			echo '<input type="text" readonly value="[review_group id=' . esc_attr( (string) $post_id ) . ']" style="width:220px" onclick="this.select();">';
		}

		public function add_duplicate_link( $actions, $post ) {
			if ( ! $post instanceof WP_Post || 'review_group' !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
				return $actions;
			}

			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => 'kpsp_duplicate_review_group',
						'post_id' => $post->ID,
					),
					admin_url( 'admin-post.php' )
				),
				'kpsp_duplicate_review_group_' . $post->ID
			);

			$actions['kpsp_duplicate_review'] = '<a href="' . esc_url( $url ) . '">Duplicate</a>';
			return $actions;
		}

		public function handle_duplicate_group() {
			$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
			if ( ! $post_id || ! current_user_can( 'edit_posts' ) ) {
				wp_die( 'You do not have permission to do that.' );
			}

			check_admin_referer( 'kpsp_duplicate_review_group_' . $post_id );

			$post = get_post( $post_id );
			if ( ! $post || 'review_group' !== $post->post_type ) {
				wp_die( 'Review group not found.' );
			}

			$new_post_id = wp_insert_post(
				array(
					'post_type'   => 'review_group',
					'post_status' => 'draft',
					'post_title'  => $post->post_title . ' Copy',
				)
			);

			if ( $new_post_id && ! is_wp_error( $new_post_id ) ) {
				$meta_keys = array(
					'kpsp_review_group_items',
					'kpsp_review_source',
					'kpsp_review_item_name',
					'kpsp_review_item_type',
					'kpsp_review_layout_style',
					'kpsp_review_title_color',
					'kpsp_review_text_color',
					'kpsp_review_background',
					'kpsp_review_accent',
					'kpsp_review_import_blob',
					'kpsp_review_output_schema',
					'kpsp_review_button_text',
					'kpsp_review_button_url',
					'kpsp_review_show_avatars',
					'kpsp_review_show_replies',
					'kpsp_review_show_write_review',
					'kpsp_review_show_sources',
					'kpsp_review_anonymize_names',
					'kpsp_review_min_rating',
					'kpsp_review_limit',
					'kpsp_review_excerpt_length',
					'kpsp_review_google_mode',
					'kpsp_review_google_api_key',
					'kpsp_review_google_place_id',
					'kpsp_review_google_embed_enabled',
					'kpsp_review_google_embed_code',
					'kpsp_review_trustpilot_api_key',
					'kpsp_review_trustpilot_business_unit_id',
					'kpsp_review_trustpilot_domain',
					'kpsp_review_trustpilot_mode',
					'kpsp_review_trustpilot_widget_enabled',
					'kpsp_review_trustpilot_widget_embed',
					'kpsp_review_reviewsolicitors_api_url',
					'kpsp_review_reviewsolicitors_api_key',
					'kpsp_review_reviewsolicitors_profile_url',
				);
				foreach ( $meta_keys as $meta_key ) {
					update_post_meta( $new_post_id, $meta_key, get_post_meta( $post_id, $meta_key, true ) );
				}
			}

			wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new_post_id ) );
			exit;
		}

		private function attr_truthy( $value ) {
			return in_array( strtolower( (string) $value ), array( '1', 'yes', 'true', 'on' ), true );
		}

		private function render_google_maps_embed( $post_id ) {
			if ( '1' !== get_post_meta( $post_id, 'kpsp_review_google_embed_enabled', true ) ) {
				return '';
			}

			$embed = $this->sanitize_google_maps_embed( get_post_meta( $post_id, 'kpsp_review_google_embed_code', true ) );
			if ( '' === $embed ) {
				return '';
			}

			return '<div class="kpsp-google-maps-embed">' . "\n" . $embed . "\n" . '</div>';
		}

		private function sanitize_google_maps_embed( $embed ) {
			$embed = trim( (string) $embed );
			if ( '' === $embed ) {
				return '';
			}

			$src = '';
			if ( preg_match( '#<iframe[^>]+src=["\']([^"\']+)["\'][^>]*>#i', $embed, $matches ) ) {
				$src = html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' );
			} elseif ( preg_match( '#^https://#i', $embed ) ) {
				$src = $embed;
			}

			$src = esc_url_raw( trim( $src ) );
			if ( '' === $src || ! $this->is_google_maps_embed_src( $src ) ) {
				return '';
			}

			$height = 450;
			if ( preg_match( '#\sheight=["\']?([0-9]{2,4})#i', $embed, $height_match ) ) {
				$height = max( 180, min( 900, (int) $height_match[1] ) );
			}

			return sprintf(
				'<iframe title="%1$s" src="%2$s" width="100%%" height="%3$d" style="border:0;" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>',
				esc_attr__( 'Google Maps', 'firetap-knowledge-panel-schema' ),
				esc_url( $src ),
				(int) $height
			);
		}

		private function is_google_maps_embed_src( $src ) {
			$parts = wp_parse_url( $src );
			if ( empty( $parts['host'] ) || empty( $parts['path'] ) ) {
				return false;
			}

			$host = strtolower( $parts['host'] );
			$path = strtolower( $parts['path'] );
			if ( in_array( $host, array( 'www.google.com', 'google.com' ), true ) && 0 === strpos( $path, '/maps/embed' ) ) {
				return true;
			}

			if ( 'maps.google.com' === $host && false !== strpos( $src, 'output=embed' ) ) {
				return true;
			}

			return false;
		}

		private function render_trustpilot_widget_embed( $post_id ) {
			if ( '1' !== get_post_meta( $post_id, 'kpsp_review_trustpilot_widget_enabled', true ) ) {
				return '';
			}

			$embed = $this->sanitize_trustpilot_widget_embed( get_post_meta( $post_id, 'kpsp_review_trustpilot_widget_embed', true ) );
			if ( '' === $embed ) {
				return '';
			}

			static $script_output = false;
			$script = '';
			if ( ! $script_output ) {
				$script = '<script type="text/javascript" src="' . esc_url( 'https://widget.trustpilot.com/bootstrap/v5/tp.widget.bootstrap.min.js' ) . '" async></script>' . "\n";
				$script_output = true;
			}

			return '<div class="kpsp-trustpilot-widget-embed">' . "\n" . $script . $embed . "\n" . '</div>';
		}

		private function sanitize_trustpilot_widget_embed( $embed ) {
			$embed = trim( (string) $embed );
			if ( '' === $embed ) {
				return '';
			}

			$embed = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $embed );
			$div_attrs = array(
				'class' => true,
				'id'    => true,
				'style' => true,
				'title' => true,
			);

			if ( preg_match_all( '/\s(data-[a-z0-9-]+)\s*=/i', $embed, $matches ) ) {
				foreach ( $matches[1] as $attribute ) {
					$div_attrs[ strtolower( $attribute ) ] = true;
				}
			}

			$allowed_html = array(
				'div'  => $div_attrs,
				'span' => $div_attrs,
				'a'    => array(
					'href'        => true,
					'rel'         => true,
					'target'      => true,
					'title'       => true,
					'aria-label'  => true,
				),
			);

			$clean = trim( wp_kses( $embed, $allowed_html ) );
			if ( '' === $clean ) {
				return '';
			}

			if ( false === stripos( $clean, 'trustpilot-widget' ) && false === stripos( $clean, 'data-businessunit-id' ) ) {
				return '';
			}

			return $clean;
		}

		private function anonymize_author( $author ) {
			$author = trim( (string) $author );
			if ( '' === $author ) {
				return 'Reviewer';
			}

			$parts = preg_split( '/\s+/', $author );
			$parts = array_filter( $parts );
			$masked = array_map(
				static function( $part ) {
					$first = function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1 ) : substr( $part, 0, 1 );
					return $first . str_repeat( '*', 3 );
				},
				$parts
			);

			return implode( ' ', $masked );
		}

		private function trim_review_text( $text, $limit ) {
			$text  = trim( wp_strip_all_tags( (string) $text ) );
			$limit = (int) $limit;

			if ( $limit <= 0 ) {
				return $text;
			}

			if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
				if ( mb_strlen( $text ) <= $limit ) {
					return $text;
				}

				return rtrim( mb_substr( $text, 0, $limit ) ) . '...';
			}

			if ( strlen( $text ) <= $limit ) {
				return $text;
			}

			return rtrim( substr( $text, 0, $limit ) ) . '...';
		}

		private function render_stars( $rating ) {
			$full = max( 1, min( 5, (int) round( (float) $rating ) ) );
			return str_repeat( '&#9733;', $full ) . str_repeat( '&#9734;', max( 0, 5 - $full ) );
		}

		private function get_sources() {
			return array(
				'google'            => 'Google Reviews',
				'facebook'          => 'Facebook Reviews',
				'tripadvisor'       => 'Tripadvisor Reviews',
				'booking'           => 'Booking.com Reviews',
				'airbnb'            => 'Airbnb Reviews',
				'yelp'              => 'Yelp Reviews',
				'expedia'           => 'Expedia Reviews',
				'ebay'              => 'eBay Reviews',
				'etsy'              => 'Etsy Reviews',
				'aliexpress'        => 'AliExpress Reviews',
				'hotels'            => 'Hotels.com Reviews',
				'houzz'             => 'Houzz Reviews',
				'opentable'         => 'OpenTable Reviews',
				'trustpilot'        => 'Trustpilot Reviews',
				'review_solicitors' => 'Review Solicitors',
				'other'             => 'Other Review Site',
				'manual'            => 'Manual Reviews',
			);
		}
	}

	KPSP_Review_Manager::boot();
}


