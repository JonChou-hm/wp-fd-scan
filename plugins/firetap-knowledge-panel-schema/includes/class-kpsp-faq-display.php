<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'KPSP_FAQ_Display' ) ) {
	class KPSP_FAQ_Display {
		/**
		 * @var KPSP_FAQ_Display|null
		 */
		private static $instance = null;
		private $rendered_page_ai_faq_posts = array();

		public static function boot() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		private function __construct() {
			add_action( 'init', array( $this, 'register_post_type' ) );
			add_action( 'admin_init', array( $this, 'maybe_migrate_legacy_faq_groups' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor_assets' ) );
			add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
			add_action( 'save_post', array( $this, 'save_metabox' ) );
			add_action( 'wp_ajax_kpsp_generate_ai_faqs', array( $this, 'ajax_generate_ai_faqs' ) );
			add_shortcode( 'faq_group', array( $this, 'render_shortcode' ) );
			add_shortcode( 'kpsp_page_ai_faq', array( $this, 'render_page_ai_faq_shortcode' ) );
			add_filter( 'the_content', array( $this, 'append_page_ai_faqs' ) );
			add_action( 'wp_footer', array( $this, 'render_page_ai_faqs_fallback' ), 20 );
			add_filter( 'manage_faq_group_posts_columns', array( $this, 'add_shortcode_column' ) );
			add_action( 'manage_faq_group_posts_custom_column', array( $this, 'render_shortcode_column' ), 10, 2 );
			add_filter( 'post_row_actions', array( $this, 'add_duplicate_link' ), 10, 2 );
			add_action( 'admin_post_kpsp_duplicate_faq_group', array( $this, 'handle_duplicate_group' ) );
		}

		public function enqueue_editor_assets( $hook ) {
			if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
				return;
			}

			$screen = get_current_screen();
			if ( ! $screen || empty( $screen->post_type ) ) {
				return;
			}
			if ( 'faq_group' !== $screen->post_type && ! post_type_supports( $screen->post_type, 'editor' ) ) {
				return;
			}

			wp_enqueue_editor();
			wp_enqueue_media();
		}

		public function register_post_type() {
			register_post_type(
				'faq_group',
				array(
					'labels'       => array(
						'name'               => 'FAQ Groups',
						'singular_name'      => 'FAQ Group',
						'add_new_item'       => 'Add New FAQ Group',
						'edit_item'          => 'Edit FAQ Group',
						'new_item'           => 'New FAQ Group',
						'view_item'          => 'View FAQ Group',
						'search_items'       => 'Search FAQ Groups',
						'not_found'          => 'No FAQ Groups found',
						'not_found_in_trash' => 'No FAQ Groups found in Trash',
					),
					'public'       => false,
					'show_ui'      => true,
					'show_in_menu' => 'kpsp-schema-settings',
					'has_archive'  => false,
					'supports'     => array( 'title' ),
					'menu_icon'    => 'dashicons-editor-help',
				)
			);
		}

		public function add_metabox() {
			add_meta_box( 'kpsp_faq_group_box', 'FAQ Questions & Display', array( $this, 'render_metabox' ), 'faq_group', 'normal', 'high' );

			$post_types = get_post_types( array( 'public' => true ), 'names' );
			foreach ( $post_types as $post_type ) {
				if ( 'faq_group' === $post_type ) {
					continue;
				}
				if ( class_exists( 'KPSP_Pro' ) ) {
					continue;
				}
				add_meta_box( 'kpsp_ai_faq_box', 'AI FAQ Generator', array( $this, 'render_page_faq_metabox' ), $post_type, 'normal', 'default' );
			}
		}

		public function render_metabox( $post ) {
			wp_nonce_field( 'kpsp_save_faq_group', 'kpsp_faq_group_nonce' );

			$this->maybe_migrate_single_legacy_faq_group( $post->ID );

			$faqs            = get_post_meta( $post->ID, 'kpsp_faq_group_items', true );
			$faqs            = is_array( $faqs ) ? $faqs : array();
			$layout_style    = get_post_meta( $post->ID, 'kpsp_faq_layout_style', true ) ?: 'accordion';
			$color_mode      = get_post_meta( $post->ID, 'kpsp_faq_color_mode', true ) ?: 'brand';
			$title_color     = get_post_meta( $post->ID, 'kpsp_faq_title_color', true ) ?: '#0d2344';
			$answer_color    = get_post_meta( $post->ID, 'kpsp_faq_answer_color', true ) ?: '#4b5563';
			$background      = get_post_meta( $post->ID, 'kpsp_faq_background', true ) ?: '#ffffff';
			$accent          = get_post_meta( $post->ID, 'kpsp_faq_accent', true ) ?: '#1967d2';
			$title_size      = get_post_meta( $post->ID, 'kpsp_faq_title_size', true ) ?: '18px';
			$answer_size     = get_post_meta( $post->ID, 'kpsp_faq_answer_size', true ) ?: '15px';
			$display_variant = get_post_meta( $post->ID, 'kpsp_faq_display_variant', true ) ?: 'soft';
			$icon_style      = get_post_meta( $post->ID, 'kpsp_faq_icon_style', true ) ?: 'plus';
			$columns         = max( 1, (int) get_post_meta( $post->ID, 'kpsp_faq_columns', true ) );
			$columns         = $columns > 3 ? 3 : ( $columns < 1 ? 1 : $columns );
			$border_radius   = get_post_meta( $post->ID, 'kpsp_faq_border_radius', true ) ?: '18px';
			$card_padding    = get_post_meta( $post->ID, 'kpsp_faq_card_padding', true ) ?: '20px';
			$open_first      = get_post_meta( $post->ID, 'kpsp_faq_open_first', true );
			$open_first      = '' === $open_first ? '1' : $open_first;
			$enable_search   = get_post_meta( $post->ID, 'kpsp_faq_enable_search', true );
			$enable_search   = '' === $enable_search ? '0' : $enable_search;
			$read_more_after = (int) get_post_meta( $post->ID, 'kpsp_faq_read_more_after', true );
			$output_schema   = get_post_meta( $post->ID, 'kpsp_faq_output_schema', true );
			$output_schema   = '' === $output_schema ? '1' : $output_schema;
			$brand_colors    = $this->get_site_brand_colors();
			if ( 'brand' === $color_mode ) {
				$title_color = $brand_colors['title'];
				$accent      = $brand_colors['accent'];
			} elseif ( 'global' === $color_mode ) {
				$global_style   = $this->get_global_faq_style();
				$title_color    = $global_style['title_color'];
				$answer_color   = $global_style['answer_color'];
				$background     = $global_style['background'];
				$accent         = $global_style['accent_color'];
				$title_size     = $global_style['title_size'];
				$answer_size    = $global_style['answer_size'];
				$read_more_after = (int) $global_style['read_more_after'];
			}
			if ( $read_more_after <= 0 ) {
				$read_more_after = 4;
			}
			?>
			<style>
				.kpsp-faq-builder{border:1px solid #dbe1ea;border-radius:18px;overflow:hidden;background:#fff}
				.kpsp-faq-builder__head{padding:18px 22px;background:linear-gradient(180deg,#f8fafc,#eef4ff);border-bottom:1px solid #e5e7eb}
				.kpsp-faq-builder__head h3{margin:0 0 4px;font-size:20px}
				.kpsp-faq-builder__head p{margin:0;color:#6b7280}
				.kpsp-faq-admin{display:grid;grid-template-columns:240px minmax(0,1fr)}
				.kpsp-faq-side{background:#0d2344;padding:14px}
				.kpsp-faq-side button{display:flex;width:100%;align-items:center;gap:8px;padding:11px 12px;margin-bottom:8px;border:0;border-radius:12px;background:rgba(255,255,255,.03);color:#dceafe;cursor:pointer;text-align:left}
				.kpsp-faq-side button.is-active,.kpsp-faq-side button:hover{background:#1967d2;color:#fff}
				.kpsp-faq-panels{padding:24px;background:linear-gradient(180deg,#f8fbff 0%,#fdfefe 100%)}
				.kpsp-faq-panel{display:none}
				.kpsp-faq-panel.is-active{display:block}
				.kpsp-faq-style-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
				.kpsp-faq-style-option{border:1px solid #dceafe;border-radius:16px;padding:14px 16px;background:#f8fbff;display:flex;flex-direction:column;gap:6px;transition:all .18s ease}
				.kpsp-faq-style-option:hover{border-color:#93c5fd;box-shadow:0 10px 28px rgba(25,103,210,.08);transform:translateY(-1px)}
				.kpsp-faq-style-option strong{font-size:14px;color:#0d2344}
				.kpsp-faq-row{border:1px solid #e5e7eb;border-radius:16px;padding:14px;margin-bottom:14px;background:#fff;box-shadow:0 10px 28px rgba(15,23,42,.04)}
				.kpsp-faq-row label{display:block;font-weight:600;margin-bottom:4px}
				.kpsp-faq-mini{font-size:12px;color:#6b7280;line-height:1.5}
				.kpsp-faq-shortcodebox{padding:16px 18px;border-radius:16px;background:#fff;border:1px solid #e5e7eb;box-shadow:0 10px 28px rgba(15,23,42,.04)}
				.kpsp-faq-color-field{margin-bottom:14px}
				.kpsp-faq-color-control{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:6px}
				.kpsp-faq-color-control input[type="color"]{width:56px;height:40px;padding:0;border-radius:10px;border:1px solid #cbd5e1;background:#fff}
				.kpsp-faq-color-control input[type="text"]{width:120px;font-family:monospace;text-transform:uppercase}
				.kpsp-faq-settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:18px}
				.kpsp-faq-settings-card{background:#fff;border:1px solid #e5e7eb;border-radius:18px;padding:18px;box-shadow:0 12px 30px rgba(15,23,42,.05)}
				.kpsp-faq-settings-card h4{margin:0 0 14px;font-size:15px;color:#0d2344}
				.kpsp-faq-settings-card p{margin:0 0 14px}
				.kpsp-faq-settings-card p:last-child{margin-bottom:0}
				.kpsp-faq-settings-card select,.kpsp-faq-settings-card input[type="text"],.kpsp-faq-settings-card input[type="number"]{width:100%;max-width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:12px;background:#fff}
				.kpsp-faq-inline-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
				.kpsp-faq-toggles{display:grid;gap:10px}
				.kpsp-faq-helper{margin:10px 0 0;color:#64748b;font-size:12px;line-height:1.6}
				@media (max-width:900px){.kpsp-faq-admin{grid-template-columns:1fr}.kpsp-faq-side{display:flex;flex-wrap:wrap;gap:8px}.kpsp-faq-side button{width:auto;margin:0}.kpsp-faq-settings-grid,.kpsp-faq-inline-grid{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-faq-builder">
				<div class="kpsp-faq-builder__head">
					<h3>FAQ Group Builder</h3>
					<p>Manage questions, answers, style settings, and shortcode options in one place.</p>
				</div>
				<div class="kpsp-faq-admin">
					<div class="kpsp-faq-side">
						<button type="button" class="kpsp-faq-tab is-active" data-panel="questions"><span class="dashicons dashicons-editor-help"></span><span>Questions</span></button>
						<button type="button" class="kpsp-faq-tab" data-panel="display"><span class="dashicons dashicons-admin-appearance"></span><span>Display</span></button>
						<button type="button" class="kpsp-faq-tab" data-panel="shortcode"><span class="dashicons dashicons-shortcode"></span><span>Shortcode</span></button>
					</div>
					<div class="kpsp-faq-panels">
						<div class="kpsp-faq-panel is-active" data-panel="questions">
							<h3>FAQ Questions</h3>
							<div id="kpsp-faq-group-wrapper">
								<?php foreach ( $faqs as $index => $faq ) : ?>
									<?php $this->render_faq_row( $index, $faq ); ?>
								<?php endforeach; ?>
							</div>
							<p><button type="button" class="button button-primary" id="kpsp-add-faq-group-item">Add Question</button></p>
						</div>
						<div class="kpsp-faq-panel" data-panel="display">
							<h3>Display Settings</h3>
							<div class="kpsp-faq-style-grid">
								<?php foreach ( $this->get_style_options() as $value => $label ) : ?>
									<label class="kpsp-faq-style-option">
										<input type="radio" name="kpsp_faq_layout_style" value="<?php echo esc_attr( $value ); ?>" <?php checked( $layout_style, $value ); ?>>
										<strong><?php echo esc_html( $label ); ?></strong>
										<span class="kpsp-faq-mini"><?php echo esc_html( $this->get_style_description( $value ) ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
							<div class="kpsp-faq-settings-grid">
								<div class="kpsp-faq-settings-card">
									<h4>Layout Controls</h4>
									<div class="kpsp-faq-inline-grid">
										<p><label>Style Variant<br>
											<select name="kpsp_faq_display_variant">
												<option value="soft" <?php selected( $display_variant, 'soft' ); ?>>Soft Cards</option>
												<option value="glass" <?php selected( $display_variant, 'glass' ); ?>>Glass</option>
												<option value="bold" <?php selected( $display_variant, 'bold' ); ?>>Bold Accent</option>
												<option value="outline" <?php selected( $display_variant, 'outline' ); ?>>Minimal Outline</option>
											</select>
										</label></p>
										<p><label>Icon Style<br>
											<select name="kpsp_faq_icon_style">
												<option value="plus" <?php selected( $icon_style, 'plus' ); ?>>Plus / Minus</option>
												<option value="chevron" <?php selected( $icon_style, 'chevron' ); ?>>Chevron</option>
												<option value="none" <?php selected( $icon_style, 'none' ); ?>>No Icon</option>
											</select>
										</label></p>
										<p><label>Columns<br><input type="number" name="kpsp_faq_columns" value="<?php echo esc_attr( (string) $columns ); ?>" min="1" max="3"></label></p>
										<p><label>Border Radius<br><input type="text" name="kpsp_faq_border_radius" value="<?php echo esc_attr( $border_radius ); ?>" placeholder="18px"></label></p>
										<p><label>Card Padding<br><input type="text" name="kpsp_faq_card_padding" value="<?php echo esc_attr( $card_padding ); ?>" placeholder="20px"></label></p>
										<p><label>Read More After<br><input type="number" name="kpsp_faq_read_more_after" value="<?php echo esc_attr( (string) $read_more_after ); ?>" min="1"></label></p>
									</div>
								</div>
								<div class="kpsp-faq-settings-card">
									<h4>Colour System</h4>
									<p><label>Color Mode<br>
										<select name="kpsp_faq_color_mode">
											<option value="brand" <?php selected( $color_mode, 'brand' ); ?>>Use Website Primary Color</option>
											<option value="global" <?php selected( $color_mode, 'global' ); ?>>Use Global FAQ Style</option>
											<option value="manual" <?php selected( $color_mode, 'manual' ); ?>>Set Manually</option>
										</select>
									</label></p>
									<p class="kpsp-faq-helper">Website primary color will use the active theme color when available, then fall back to the plugin color settings. Global FAQ Style uses the reusable values saved in the plugin Settings page.</p>
									<div class="kpsp-faq-color-field">
										<label>Title Color</label>
										<div class="kpsp-faq-color-control">
											<input type="color" name="kpsp_faq_title_color" value="<?php echo esc_attr( $title_color ); ?>" data-kpsp-hex-target="kpsp_faq_title_color_hex">
											<input type="text" id="kpsp_faq_title_color_hex" value="<?php echo esc_attr( strtoupper( $title_color ) ); ?>" placeholder="#0D2344" data-kpsp-color-target="kpsp_faq_title_color">
										</div>
									</div>
									<div class="kpsp-faq-color-field">
										<label>Answer Color</label>
										<div class="kpsp-faq-color-control">
											<input type="color" name="kpsp_faq_answer_color" value="<?php echo esc_attr( $answer_color ); ?>" data-kpsp-hex-target="kpsp_faq_answer_color_hex">
											<input type="text" id="kpsp_faq_answer_color_hex" value="<?php echo esc_attr( strtoupper( $answer_color ) ); ?>" placeholder="#4B5563" data-kpsp-color-target="kpsp_faq_answer_color">
										</div>
									</div>
									<div class="kpsp-faq-color-field">
										<label>Background</label>
										<div class="kpsp-faq-color-control">
											<input type="color" name="kpsp_faq_background" value="<?php echo esc_attr( $background ); ?>" data-kpsp-hex-target="kpsp_faq_background_hex">
											<input type="text" id="kpsp_faq_background_hex" value="<?php echo esc_attr( strtoupper( $background ) ); ?>" placeholder="#FFFFFF" data-kpsp-color-target="kpsp_faq_background">
										</div>
									</div>
									<div class="kpsp-faq-color-field">
										<label>Accent/Button Color</label>
										<div class="kpsp-faq-color-control">
											<input type="color" name="kpsp_faq_accent" value="<?php echo esc_attr( $accent ); ?>" data-kpsp-hex-target="kpsp_faq_accent_hex">
											<input type="text" id="kpsp_faq_accent_hex" value="<?php echo esc_attr( strtoupper( $accent ) ); ?>" placeholder="#1967D2" data-kpsp-color-target="kpsp_faq_accent">
										</div>
									</div>
								</div>
								<div class="kpsp-faq-settings-card">
									<h4>Typography</h4>
									<div class="kpsp-faq-inline-grid">
										<p><label>Title Size<br><input type="text" name="kpsp_faq_title_size" value="<?php echo esc_attr( $title_size ); ?>" placeholder="18px"></label></p>
										<p><label>Answer Size<br><input type="text" name="kpsp_faq_answer_size" value="<?php echo esc_attr( $answer_size ); ?>" placeholder="15px"></label></p>
									</div>
								</div>
								<div class="kpsp-faq-settings-card">
									<h4>Behaviour</h4>
									<div class="kpsp-faq-toggles">
										<label><input type="checkbox" name="kpsp_faq_open_first" value="1" <?php checked( $open_first, '1' ); ?>> Keep first FAQ open by default</label>
										<label><input type="checkbox" name="kpsp_faq_enable_search" value="1" <?php checked( $enable_search, '1' ); ?>> Show FAQ search box above the list</label>
										<label><input type="checkbox" name="kpsp_faq_output_schema" value="1" <?php checked( $output_schema, '1' ); ?>> Output FAQPage schema JSON-LD with this FAQ group</label>
									</div>
								</div>
							</div>
						</div>
						<div class="kpsp-faq-panel" data-panel="shortcode">
							<h3>Shortcode</h3>
							<div class="kpsp-faq-shortcodebox">
								<p><strong>Default</strong></p>
								<p><code>[faq_group id="<?php echo esc_attr( (string) $post->ID ); ?>"]</code></p>
								<p><strong>With style override</strong></p>
								<p><code>[faq_group id="<?php echo esc_attr( (string) $post->ID ); ?>" style="boxed"]</code></p>
							</div>
						</div>
					</div>
				</div>
			</div>
			<script>
				jQuery(function($){
					var wrapper = $('#kpsp-faq-group-wrapper');
					var index = wrapper.children('.kpsp-faq-row').length;
					$('.kpsp-faq-tab').on('click', function(e){
						e.preventDefault();
						var key = $(this).data('panel');
						$('.kpsp-faq-tab').removeClass('is-active');
						$('.kpsp-faq-panel').removeClass('is-active');
						$(this).addClass('is-active');
						$('.kpsp-faq-panel[data-panel="' + key + '"]').addClass('is-active');
					});
					$('#kpsp-add-faq-group-item').on('click', function(e){
						e.preventDefault();
						var editorId = 'kpsp_faq_group_answer_' + index + '_' + Date.now();
						var html = '' +
							'<div class="kpsp-faq-row">' +
								'<p><label>Question</label><input type="text" class="widefat" name="kpsp_faq_group_items[' + index + '][question]"></p>' +
								'<p><label>Answer</label><textarea id="' + editorId + '" class="widefat" rows="6" name="kpsp_faq_group_items[' + index + '][answer]"></textarea></p>' +
								'<p><button type="button" class="button kpsp-remove-faq-group-item">Remove</button></p>' +
							'</div>';
						wrapper.append(html);
						if (typeof wp !== 'undefined' && wp.editor && wp.editor.initialize) {
							wp.editor.initialize(editorId, { tinymce: true, quicktags: true, mediaButtons: false });
						} else if (typeof tinymce !== 'undefined') {
							tinymce.execCommand('mceAddEditor', true, editorId);
						}
						if (typeof quicktags !== 'undefined') {
							quicktags({ id: editorId });
						}
						index++;
					});
					$(document).on('click', '.kpsp-remove-faq-group-item', function(e){
						e.preventDefault();
						$(this).closest('.kpsp-faq-row').remove();
					});
					$('input[type="color"][data-kpsp-hex-target]').on('input change', function(){
						var target = $('#' + $(this).data('kpsp-hex-target'));
						if (target.length) {
							target.val(String($(this).val() || '').toUpperCase());
						}
					});
					$('input[type="text"][data-kpsp-color-target]').on('input change blur', function(){
						var value = $.trim($(this).val());
						if (value.charAt(0) !== '#') {
							value = '#' + value.replace(/^#+/, '');
						}
						if (/^#[0-9a-fA-F]{6}$/.test(value)) {
							$(this).val(value.toUpperCase());
							$('input[name="' + $(this).data('kpsp-color-target') + '"]').val(value);
						}
					});
				});
			</script>
			<?php
		}

		public function render_page_faq_metabox( $post ) {
			wp_nonce_field( 'kpsp_save_page_ai_faqs', 'kpsp_page_ai_faq_nonce' );

			$settings         = $this->get_ai_faq_settings();
			$enabled          = get_post_meta( $post->ID, 'kpsp_ai_faq_enabled', true );
			$enabled          = '' === $enabled ? '0' : $enabled;
			$show_on_page     = get_post_meta( $post->ID, 'kpsp_ai_faq_show_on_page', true );
			$show_on_page     = '' === $show_on_page ? '1' : $show_on_page;
			$output_schema    = get_post_meta( $post->ID, 'kpsp_ai_faq_output_schema', true );
			$output_schema    = '' === $output_schema ? '1' : $output_schema;
			$language         = $this->sanitize_ai_faq_language( get_post_meta( $post->ID, 'kpsp_ai_faq_language', true ) ?: 'british_english' );
			$items            = get_post_meta( $post->ID, 'kpsp_ai_faq_items', true );
			$items            = is_array( $items ) ? $items : array();
			$layout_style     = get_post_meta( $post->ID, 'kpsp_ai_faq_layout_style', true ) ?: 'accordion';
			$display_variant  = get_post_meta( $post->ID, 'kpsp_ai_faq_display_variant', true ) ?: 'soft';
			$read_more_after  = (int) get_post_meta( $post->ID, 'kpsp_ai_faq_read_more_after', true );
			$read_more_after  = $read_more_after > 0 ? $read_more_after : 4;
			$provider_labels  = array(
				'ollama'        => 'Ollama',
				'openai'        => 'OpenAI / ChatGPT',
				'anthropic'     => 'Anthropic Claude',
				'gemini'        => 'Google Gemini',
				'openrouter'    => 'OpenRouter',
				'groq'          => 'Groq',
				'perplexity'    => 'Perplexity',
				'custom_openai' => 'Custom OpenAI-Compatible',
			);
			$provider_label   = isset( $provider_labels[ $settings['provider'] ] ) ? $provider_labels[ $settings['provider'] ] : ucfirst( str_replace( '_', ' ', $settings['provider'] ) );
			$connection_note  = 'Model: ' . ( $settings['model'] ? $settings['model'] : 'Not saved yet' );
			?>
			<style>
				.kpsp-aifaq{border:1px solid #dbe4f0;border-radius:24px;overflow:hidden;background:linear-gradient(180deg,#ffffff,#f8fbff);box-shadow:0 24px 60px rgba(15,23,42,.08)}
				.kpsp-aifaq__head{padding:22px 24px;background:radial-gradient(circle at top right,rgba(96,165,250,.18),transparent 28%),linear-gradient(180deg,#f8fafc,#eef4ff);border-bottom:1px solid #e5e7eb}
				.kpsp-aifaq__eyebrow{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px}
				.kpsp-aifaq__pill{display:inline-flex;padding:7px 12px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:800;border:1px solid #dbeafe}
				.kpsp-aifaq__head h3{margin:0 0 6px;font-size:24px;letter-spacing:-.03em;color:#0f172a}
				.kpsp-aifaq__head p{margin:0;color:#64748b;line-height:1.7;max-width:860px}
				.kpsp-aifaq__body{padding:24px;background:linear-gradient(180deg,#f8fbff 0%,#fdfefe 100%)}
				.kpsp-aifaq__grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:18px}
				.kpsp-aifaq__card{background:rgba(255,255,255,.92);border:1px solid #dbe4f0;border-radius:22px;padding:20px;box-shadow:0 16px 34px rgba(15,23,42,.05)}
				.kpsp-aifaq__card h4{margin:0 0 12px;color:#0f172a;font-size:18px;letter-spacing:-.02em}
				.kpsp-aifaq__card p{margin:0 0 14px}
				.kpsp-aifaq__card p:last-child{margin-bottom:0}
				.kpsp-aifaq__card label{display:block;color:#0f172a;font-weight:700;line-height:1.6}
				.kpsp-aifaq__card input[type="text"],.kpsp-aifaq__card input[type="number"],.kpsp-aifaq__card select,.kpsp-aifaq__card textarea{width:100%;max-width:100%;padding:12px 14px;border:1px solid #cbd5e1;border-radius:14px;background:#fff;color:#0f172a;box-shadow:inset 0 1px 2px rgba(15,23,42,.03);margin-top:8px}
				.kpsp-aifaq__card input:focus,.kpsp-aifaq__card select:focus,.kpsp-aifaq__card textarea:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.22);outline:none}
				.kpsp-aifaq__checklist{display:grid;gap:12px}
				.kpsp-aifaq__checklist label{display:flex;align-items:flex-start;gap:10px;font-weight:600;color:#334155}
				.kpsp-aifaq__checklist input{margin-top:2px}
				.kpsp-aifaq__meta{display:grid;gap:12px}
				.kpsp-aifaq__meta-note{padding:14px 15px;border-radius:16px;background:#f8fafc;border:1px solid #e2e8f0;color:#475569;line-height:1.7}
				.kpsp-aifaq__shortcode{padding:14px 15px;border-radius:16px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;line-height:1.7}
				.kpsp-aifaq__shortcode code{display:block;margin-top:8px;padding:10px 12px;border-radius:12px;background:#fff;border:1px solid #dbeafe;color:#0f172a;font-size:13px;word-break:break-all}
				.kpsp-aifaq__toolbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:16px}
				.kpsp-aifaq__toolbar .button{border-radius:999px !important;padding:8px 16px !important}
				.kpsp-aifaq__toolbar .button-primary{box-shadow:0 14px 24px rgba(37,99,235,.20)}
				.kpsp-aifaq__status{padding:14px 16px;border-radius:16px;background:#eff6ff;color:#1967d2;display:none;border:1px solid #dbeafe}
				.kpsp-aifaq__list{display:grid;gap:14px}
				.kpsp-aifaq__item{background:linear-gradient(180deg,#fff,#fbfdff);border:1px solid #dceafe;border-radius:22px;padding:18px;box-shadow:0 12px 26px rgba(37,99,235,.05)}
				.kpsp-aifaq__item h4{margin:0 0 10px;font-size:16px;color:#0f172a}
				.kpsp-aifaq__item textarea{min-height:140px}
				.kpsp-aifaq__inline{display:grid;grid-template-columns:220px minmax(0,1fr);gap:18px}
				.kpsp-aifaq__side{padding:16px;border:1px solid #e2e8f0;border-radius:18px;background:#f8fbff}
				.kpsp-aifaq__main{padding:16px;border:1px solid #e2e8f0;border-radius:18px;background:#fff}
				.kpsp-aifaq__field{margin-bottom:14px}
				.kpsp-aifaq__field:last-child{margin-bottom:0}
				.kpsp-aifaq__field label{display:block;font-weight:700;color:#0f172a}
				.kpsp-aifaq__field--question input[type="text"]{width:100%;min-height:48px;font-size:16px;font-weight:600}
				.kpsp-aifaq__remove.button{border-color:#fecaca !important;color:#b91c1c !important;background:#fff5f5 !important}
				.kpsp-aifaq .wp-editor-wrap{margin-top:8px}
				.kpsp-aifaq .wp-editor-container{border:1px solid #cbd5e1;border-radius:14px;overflow:hidden}
				.kpsp-aifaq .mce-toolbar-grp,.kpsp-aifaq .quicktags-toolbar{border-bottom:1px solid #e2e8f0;background:#f8fafc}
				.kpsp-aifaq .wp-editor-area{border:0}
				.kpsp-aifaq__badge{display:inline-flex;padding:7px 12px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:800;border:1px solid #dbeafe}
				.kpsp-aifaq__warning{margin-bottom:16px;padding:14px 16px;border-radius:16px;background:#fff7ed;color:#9a3412;border:1px solid #fed7aa}
				@media (max-width:900px){.kpsp-aifaq__grid,.kpsp-aifaq__inline{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-aifaq">
				<div class="kpsp-aifaq__head">
					<div class="kpsp-aifaq__eyebrow">
						<span class="kpsp-aifaq__pill"><?php echo esc_html( $provider_label ); ?></span>
						<span class="kpsp-aifaq__pill">Admin approval workflow</span>
					</div>
					<h3>AI FAQ Generator</h3>
					<p>Generate FAQs from this page, review each one, and only publish approved questions on the live page and in schema.</p>
				</div>
				<div class="kpsp-aifaq__body">
					<?php if ( empty( $settings['model'] ) ) : ?>
						<div class="kpsp-aifaq__warning">AI settings are not fully saved yet. Add a model in the plugin Settings page before generating FAQs.</div>
					<?php endif; ?>
					<div class="kpsp-aifaq__grid">
						<div class="kpsp-aifaq__card">
							<h4>Controls</h4>
							<div class="kpsp-aifaq__checklist">
								<label><input type="checkbox" name="kpsp_ai_faq_enabled" value="1" <?php checked( $enabled, '1' ); ?>> <span>Enable AI FAQs on this page</span></label>
								<label><input type="checkbox" name="kpsp_ai_faq_show_on_page" value="1" <?php checked( $show_on_page, '1' ); ?>> <span>Show approved FAQs on the page</span></label>
								<label><input type="checkbox" name="kpsp_ai_faq_output_schema" value="1" <?php checked( $output_schema, '1' ); ?>> <span>Output FAQ schema for approved FAQs</span></label>
							</div>
							<p><label>Language Style<br>
								<select name="kpsp_ai_faq_language" id="kpsp-ai-faq-language">
									<?php foreach ( $this->get_ai_faq_language_options() as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $language, $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label></p>
							<p><label>Read More After<br><input type="number" name="kpsp_ai_faq_read_more_after" value="<?php echo esc_attr( (string) $read_more_after ); ?>" min="1"></label></p>
						</div>
						<div class="kpsp-aifaq__card">
							<h4>Display</h4>
							<p><label>Layout Style<br>
								<select name="kpsp_ai_faq_layout_style">
									<?php foreach ( $this->get_style_options() as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $layout_style, $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label></p>
							<p><label>Variant<br>
								<select name="kpsp_ai_faq_display_variant">
									<option value="soft" <?php selected( $display_variant, 'soft' ); ?>>Soft Cards</option>
									<option value="glass" <?php selected( $display_variant, 'glass' ); ?>>Glass</option>
									<option value="bold" <?php selected( $display_variant, 'bold' ); ?>>Bold Accent</option>
									<option value="outline" <?php selected( $display_variant, 'outline' ); ?>>Minimal Outline</option>
								</select>
							</label></p>
							<div class="kpsp-aifaq__meta">
								<div class="kpsp-aifaq__meta-note">
									<strong>Connected provider:</strong> <?php echo esc_html( $provider_label ); ?><br>
									<strong><?php echo esc_html( $connection_note ); ?></strong>
								</div>
								<div class="kpsp-aifaq__shortcode">
									<strong>Shortcode for builders</strong><br>
									Paste this where you want the approved AI FAQs to appear on this page.
									<code>[kpsp_page_ai_faq]</code>
								</div>
							</div>
						</div>
					</div>
					<div class="kpsp-aifaq__toolbar">
						<button type="button" class="button button-primary" id="kpsp-generate-ai-faqs">Generate FAQs From This Page</button>
						<button type="button" class="button" id="kpsp-add-ai-faq-row">Add FAQ Manually</button>
						<span class="kpsp-aifaq__badge">Admin approval required</span>
					</div>
					<div class="kpsp-aifaq__status" id="kpsp-ai-faq-status"></div>
					<div class="kpsp-aifaq__list" id="kpsp-ai-faq-items">
						<?php foreach ( $items as $index => $item ) : ?>
							<?php $this->render_page_ai_faq_row( $index, $item ); ?>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<script>
				jQuery(function($){
					var wrapper = $('#kpsp-ai-faq-items');
					var index = wrapper.children('.kpsp-aifaq__item').length;
					function initEditor(editorId){
						if(!editorId){return;}
						if(typeof tinymce !== 'undefined' && tinymce.get(editorId)){
							return;
						}
						if (typeof wp !== 'undefined' && wp.editor && wp.editor.initialize) {
							wp.editor.initialize(editorId, { tinymce: true, quicktags: true, mediaButtons: false });
						} else if (typeof tinymce !== 'undefined') {
							tinymce.execCommand('mceAddEditor', true, editorId);
						}
						if (typeof quicktags !== 'undefined') {
							quicktags({ id: editorId });
						}
					}
					function initEditors(scope){
						(scope || wrapper).find('textarea[id^="kpsp_ai_faq_answer_"]').each(function(){
							initEditor($(this).attr('id'));
						});
					}
					function status(message,error){
						$('#kpsp-ai-faq-status').text(message).css({display:'block',background:error?'#fff1f2':'#eff6ff',color:error?'#b91c1c':'#1967d2'});
					}
					function rowHtml(item){
						item = item || {};
						var q = item.question || '';
						var a = item.answer || '';
						var s = item.status || 'pending';
						var editorId = 'kpsp_ai_faq_answer_' + index + '_' + Date.now();
						return '' +
							'<div class="kpsp-aifaq__item">' +
								'<div class="kpsp-aifaq__inline">' +
									'<div class="kpsp-aifaq__side"><h4>FAQ #' + (index + 1) + '</h4><div class="kpsp-aifaq__field"><label>Status<select name="kpsp_ai_faq_items['+index+'][status]"><option value="approved"' + (s==='approved'?' selected':'') + '>Approved</option><option value="pending"' + (s==='pending'?' selected':'') + '>Pending</option><option value="rejected"' + (s==='rejected'?' selected':'') + '>Rejected</option></select></label></div><button type="button" class="button kpsp-aifaq__remove kpsp-remove-ai-faq">Remove</button></div>' +
									'<div class="kpsp-aifaq__main"><div class="kpsp-aifaq__field kpsp-aifaq__field--question"><label>Question<input type="text" class="widefat" name="kpsp_ai_faq_items['+index+'][question]" value="' + $('<div>').text(q).html() + '"></label></div><div class="kpsp-aifaq__field"><label>Answer</label><textarea id="' + editorId + '" name="kpsp_ai_faq_items['+index+'][answer]">' + $('<div>').text(a).html() + '</textarea></div></div>' +
								'</div>' +
							'</div>';
					}
					$('#kpsp-add-ai-faq-row').on('click', function(e){
						e.preventDefault();
						var html = rowHtml({status:'approved'});
						wrapper.append(html);
						var newItem = wrapper.children('.kpsp-aifaq__item').last();
						initEditors(newItem);
						index++;
					});
					$(document).on('click','.kpsp-remove-ai-faq',function(e){
						e.preventDefault();
						$(this).closest('.kpsp-aifaq__item').remove();
					});
					function normaliseAjaxPayload(response){
						if(typeof response === 'string'){
							var rawResponse = response.trim();
							if(rawResponse.slice(-1) === '0' && rawResponse.charAt(0) === '{'){
								rawResponse = rawResponse.slice(0, -1);
							}
							response = JSON.parse(rawResponse);
						}
						if(response && response.data && typeof response.data === 'string'){
							response.data = JSON.parse(response.data);
						}
						if(response && response.data && typeof response.data.items === 'string'){
							response.data.items = JSON.parse(response.data.items);
						}
						return response;
					}
					$('#kpsp-generate-ai-faqs').on('click', function(e){
						e.preventDefault();
						status('Generating FAQ suggestions from this page content...', false);
						$.post(ajaxurl,{
							action:'kpsp_generate_ai_faqs',
							nonce:'<?php echo esc_js( wp_create_nonce( 'kpsp_generate_ai_faqs' ) ); ?>',
							post_id:'<?php echo esc_js( (string) $post->ID ); ?>',
							language:$('#kpsp-ai-faq-language').val()
						}).done(function(response){
							try {
								response = normaliseAjaxPayload(response);
							} catch (e) {
								var rawResponse = typeof response === 'string' ? response : '';
								var raw = rawResponse.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
								status(raw || 'Could not generate FAQs.', true);
								return;
							}
							if(!response || !response.success || !response.data || !response.data.items){
								var fallback = 'Could not generate FAQs.';
								if(response && response.data && response.data.message){
									fallback = response.data.message;
								} else if (response && typeof response === 'object') {
									try {
										fallback = JSON.stringify(response);
									} catch (e) {}
								}
								status(fallback, true);
								return;
							}
							wrapper.empty();
							index = 0;
							$.each(response.data.items,function(_,item){
								wrapper.append(rowHtml(item));
								index++;
							});
							initEditors(wrapper);
							status(response.data.message || 'FAQ suggestions generated. Review and approve the ones you want to publish.', false);
						}).fail(function(xhr){
							var message = 'AI FAQ generation failed. Check your AI provider settings, model, and API key.';
							if(xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message){
								message = xhr.responseJSON.data.message;
							} else if (xhr && xhr.responseText) {
								var text = xhr.responseText.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
								if(text){
									message = text;
								}
							} else if (xhr && xhr.status) {
								message = 'AI FAQ generation failed with HTTP ' + xhr.status + '.';
							}
							status(message, true);
						});
					});
					initEditors(wrapper);
				});
			</script>
			<?php
		}

		private function render_page_ai_faq_row( $index, $item ) {
			$question = isset( $item['question'] ) ? (string) $item['question'] : '';
			$answer   = isset( $item['answer'] ) ? (string) $item['answer'] : '';
			$status   = isset( $item['status'] ) ? (string) $item['status'] : 'pending';
			?>
			<div class="kpsp-aifaq__item">
				<div class="kpsp-aifaq__inline">
					<div class="kpsp-aifaq__side">
						<h4>FAQ #<?php echo esc_html( (string) ( $index + 1 ) ); ?></h4>
						<div class="kpsp-aifaq__field"><label>Status
							<select name="kpsp_ai_faq_items[<?php echo (int) $index; ?>][status]">
								<option value="approved" <?php selected( $status, 'approved' ); ?>>Approved</option>
								<option value="pending" <?php selected( $status, 'pending' ); ?>>Pending</option>
								<option value="rejected" <?php selected( $status, 'rejected' ); ?>>Rejected</option>
							</select>
						</label></div>
						<button type="button" class="button kpsp-aifaq__remove kpsp-remove-ai-faq">Remove</button>
					</div>
					<div class="kpsp-aifaq__main">
						<div class="kpsp-aifaq__field kpsp-aifaq__field--question"><label>Question<br><input type="text" class="widefat" name="kpsp_ai_faq_items[<?php echo (int) $index; ?>][question]" value="<?php echo esc_attr( $question ); ?>"></label></div>
						<div class="kpsp-aifaq__field">
							<label>Answer</label>
							<?php
							wp_editor(
								$answer,
								'kpsp_ai_faq_answer_' . (int) $index,
								array(
									'textarea_name' => 'kpsp_ai_faq_items[' . (int) $index . '][answer]',
									'media_buttons' => false,
									'textarea_rows' => 7,
									'teeny'         => false,
									'tinymce'       => true,
									'quicktags'     => true,
								)
							);
							?>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		private function render_faq_row( $index, $faq ) {
			$question = isset( $faq['question'] ) ? $faq['question'] : '';
			$answer   = isset( $faq['answer'] ) ? $faq['answer'] : '';
			$editor   = 'kpsp_faq_group_answer_' . (int) $index;
			?>
			<div class="kpsp-faq-row">
				<p><label>Question</label><input type="text" class="widefat" name="kpsp_faq_group_items[<?php echo (int) $index; ?>][question]" value="<?php echo esc_attr( $question ); ?>"></p>
				<p><label>Answer</label>
					<?php
					wp_editor(
						$answer,
						$editor,
						array(
							'textarea_name' => 'kpsp_faq_group_items[' . (int) $index . '][answer]',
							'media_buttons' => false,
							'textarea_rows' => 5,
							'teeny'         => false,
							'tinymce'       => true,
							'quicktags'     => true,
						)
					);
					?>
				</p>
				<p><button type="button" class="button kpsp-remove-faq-group-item">Remove</button></p>
			</div>
			<?php
		}

		public function save_metabox( $post_id ) {
			if ( isset( $_POST['kpsp_page_ai_faq_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kpsp_page_ai_faq_nonce'] ) ), 'kpsp_save_page_ai_faqs' ) ) {
				if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
					return;
				}

				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					return;
				}

				$items = array();
				if ( isset( $_POST['kpsp_ai_faq_items'] ) && is_array( $_POST['kpsp_ai_faq_items'] ) ) {
					foreach ( wp_unslash( $_POST['kpsp_ai_faq_items'] ) as $item ) {
						$question = isset( $item['question'] ) ? sanitize_text_field( $item['question'] ) : '';
						$answer   = isset( $item['answer'] ) ? wp_kses_post( $item['answer'] ) : '';
						$status   = isset( $item['status'] ) ? sanitize_key( $item['status'] ) : 'pending';
						if ( '' !== $question && '' !== trim( wp_strip_all_tags( $answer ) ) ) {
							$items[] = array(
								'question' => $question,
								'answer'   => $answer,
								'status'   => in_array( $status, array( 'approved', 'pending', 'rejected' ), true ) ? $status : 'pending',
							);
						}
					}
				}

				update_post_meta( $post_id, 'kpsp_ai_faq_items', $items );
				update_post_meta( $post_id, 'kpsp_ai_faq_enabled', ! empty( $_POST['kpsp_ai_faq_enabled'] ) ? '1' : '0' );
				update_post_meta( $post_id, 'kpsp_ai_faq_show_on_page', ! empty( $_POST['kpsp_ai_faq_show_on_page'] ) ? '1' : '0' );
				update_post_meta( $post_id, 'kpsp_ai_faq_output_schema', ! empty( $_POST['kpsp_ai_faq_output_schema'] ) ? '1' : '0' );
				update_post_meta( $post_id, 'kpsp_ai_faq_language', $this->sanitize_ai_faq_language( isset( $_POST['kpsp_ai_faq_language'] ) ? wp_unslash( $_POST['kpsp_ai_faq_language'] ) : 'british_english' ) );
				update_post_meta( $post_id, 'kpsp_ai_faq_layout_style', sanitize_key( isset( $_POST['kpsp_ai_faq_layout_style'] ) ? wp_unslash( $_POST['kpsp_ai_faq_layout_style'] ) : 'accordion' ) );
				update_post_meta( $post_id, 'kpsp_ai_faq_display_variant', sanitize_key( isset( $_POST['kpsp_ai_faq_display_variant'] ) ? wp_unslash( $_POST['kpsp_ai_faq_display_variant'] ) : 'soft' ) );
				update_post_meta( $post_id, 'kpsp_ai_faq_read_more_after', max( 1, absint( isset( $_POST['kpsp_ai_faq_read_more_after'] ) ? wp_unslash( $_POST['kpsp_ai_faq_read_more_after'] ) : 4 ) ) );
			}

			if ( ! isset( $_POST['kpsp_faq_group_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kpsp_faq_group_nonce'] ) ), 'kpsp_save_faq_group' ) ) {
				return;
			}

			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) || 'faq_group' !== get_post_type( $post_id ) ) {
				return;
			}

			$items = array();
			if ( isset( $_POST['kpsp_faq_group_items'] ) && is_array( $_POST['kpsp_faq_group_items'] ) ) {
				foreach ( wp_unslash( $_POST['kpsp_faq_group_items'] ) as $item ) {
					$question = isset( $item['question'] ) ? sanitize_text_field( $item['question'] ) : '';
					$answer   = isset( $item['answer'] ) ? wp_kses_post( $item['answer'] ) : '';

					if ( '' !== $question && '' !== trim( wp_strip_all_tags( $answer ) ) ) {
						$items[] = array(
							'question' => $question,
							'answer'   => $answer,
						);
					}
				}
			}

			update_post_meta( $post_id, 'kpsp_faq_group_items', $items );
			update_post_meta( $post_id, 'kpsp_faq_layout_style', sanitize_key( isset( $_POST['kpsp_faq_layout_style'] ) ? wp_unslash( $_POST['kpsp_faq_layout_style'] ) : 'accordion' ) );
			update_post_meta( $post_id, 'kpsp_faq_color_mode', sanitize_key( isset( $_POST['kpsp_faq_color_mode'] ) ? wp_unslash( $_POST['kpsp_faq_color_mode'] ) : 'brand' ) );
			update_post_meta( $post_id, 'kpsp_faq_title_color', sanitize_hex_color( isset( $_POST['kpsp_faq_title_color'] ) ? wp_unslash( $_POST['kpsp_faq_title_color'] ) : '#0d2344' ) );
			update_post_meta( $post_id, 'kpsp_faq_answer_color', sanitize_hex_color( isset( $_POST['kpsp_faq_answer_color'] ) ? wp_unslash( $_POST['kpsp_faq_answer_color'] ) : '#4b5563' ) );
			update_post_meta( $post_id, 'kpsp_faq_background', sanitize_hex_color( isset( $_POST['kpsp_faq_background'] ) ? wp_unslash( $_POST['kpsp_faq_background'] ) : '#ffffff' ) );
			update_post_meta( $post_id, 'kpsp_faq_accent', sanitize_hex_color( isset( $_POST['kpsp_faq_accent'] ) ? wp_unslash( $_POST['kpsp_faq_accent'] ) : '#1967d2' ) );
			update_post_meta( $post_id, 'kpsp_faq_title_size', sanitize_text_field( isset( $_POST['kpsp_faq_title_size'] ) ? wp_unslash( $_POST['kpsp_faq_title_size'] ) : '18px' ) );
			update_post_meta( $post_id, 'kpsp_faq_answer_size', sanitize_text_field( isset( $_POST['kpsp_faq_answer_size'] ) ? wp_unslash( $_POST['kpsp_faq_answer_size'] ) : '15px' ) );
			update_post_meta( $post_id, 'kpsp_faq_display_variant', sanitize_key( isset( $_POST['kpsp_faq_display_variant'] ) ? wp_unslash( $_POST['kpsp_faq_display_variant'] ) : 'soft' ) );
			update_post_meta( $post_id, 'kpsp_faq_icon_style', sanitize_key( isset( $_POST['kpsp_faq_icon_style'] ) ? wp_unslash( $_POST['kpsp_faq_icon_style'] ) : 'plus' ) );
			update_post_meta( $post_id, 'kpsp_faq_columns', max( 1, min( 3, absint( isset( $_POST['kpsp_faq_columns'] ) ? wp_unslash( $_POST['kpsp_faq_columns'] ) : 1 ) ) ) );
			update_post_meta( $post_id, 'kpsp_faq_border_radius', sanitize_text_field( isset( $_POST['kpsp_faq_border_radius'] ) ? wp_unslash( $_POST['kpsp_faq_border_radius'] ) : '18px' ) );
			update_post_meta( $post_id, 'kpsp_faq_card_padding', sanitize_text_field( isset( $_POST['kpsp_faq_card_padding'] ) ? wp_unslash( $_POST['kpsp_faq_card_padding'] ) : '20px' ) );
			update_post_meta( $post_id, 'kpsp_faq_read_more_after', max( 1, absint( isset( $_POST['kpsp_faq_read_more_after'] ) ? wp_unslash( $_POST['kpsp_faq_read_more_after'] ) : 4 ) ) );
			update_post_meta( $post_id, 'kpsp_faq_open_first', ! empty( $_POST['kpsp_faq_open_first'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_faq_enable_search', ! empty( $_POST['kpsp_faq_enable_search'] ) ? '1' : '0' );
			update_post_meta( $post_id, 'kpsp_faq_output_schema', ! empty( $_POST['kpsp_faq_output_schema'] ) ? '1' : '0' );
		}

		public function render_shortcode( $atts ) {
			static $merged_page_ids = array();

			$atts = shortcode_atts(
				array(
					'id'              => 0,
					'style'           => '',
					'read_more_after' => 0,
				),
				$atts,
				'faq_group'
			);

			$post_id = absint( $atts['id'] );
			if ( ! $post_id ) {
				return '<p>No FAQ Group selected.</p>';
			}

			$this->maybe_migrate_single_legacy_faq_group( $post_id );

			$faqs = get_post_meta( $post_id, 'kpsp_faq_group_items', true );
			if ( empty( $faqs ) || ! is_array( $faqs ) ) {
				$faqs = array();
			}

			$current_page_id = get_the_ID();
			if ( $current_page_id && $current_page_id !== $post_id && empty( $merged_page_ids[ $current_page_id ] ) && '1' === get_post_meta( $current_page_id, 'kpsp_ai_faq_enabled', true ) ) {
				$faqs                        = $this->merge_unique_faq_items( $faqs, $this->get_approved_page_ai_faqs( $current_page_id ) );
				$merged_page_ids[ $current_page_id ] = true;
			}

			if ( empty( $faqs ) ) {
				return '<p>No FAQs found in this group.</p>';
			}

			$style           = $atts['style'] ? sanitize_key( $atts['style'] ) : get_post_meta( $post_id, 'kpsp_faq_layout_style', true );
			$style           = $style ? $style : 'accordion';
			$color_mode      = get_post_meta( $post_id, 'kpsp_faq_color_mode', true ) ?: 'brand';
			$title_color     = get_post_meta( $post_id, 'kpsp_faq_title_color', true ) ?: '#0d2344';
			$answer_color    = get_post_meta( $post_id, 'kpsp_faq_answer_color', true ) ?: '#4b5563';
			$background      = get_post_meta( $post_id, 'kpsp_faq_background', true ) ?: '#ffffff';
			$accent          = get_post_meta( $post_id, 'kpsp_faq_accent', true ) ?: '#1967d2';
			$title_size      = get_post_meta( $post_id, 'kpsp_faq_title_size', true ) ?: '18px';
			$answer_size     = get_post_meta( $post_id, 'kpsp_faq_answer_size', true ) ?: '15px';
			$display_variant = get_post_meta( $post_id, 'kpsp_faq_display_variant', true ) ?: 'soft';
			$icon_style      = get_post_meta( $post_id, 'kpsp_faq_icon_style', true ) ?: 'plus';
			$columns         = max( 1, (int) get_post_meta( $post_id, 'kpsp_faq_columns', true ) );
			$columns         = $columns > 3 ? 3 : ( $columns < 1 ? 1 : $columns );
			$border_radius   = get_post_meta( $post_id, 'kpsp_faq_border_radius', true ) ?: '18px';
			$card_padding    = get_post_meta( $post_id, 'kpsp_faq_card_padding', true ) ?: '20px';
			$open_first      = get_post_meta( $post_id, 'kpsp_faq_open_first', true );
			$open_first      = '' === $open_first ? true : '1' === $open_first;
			$enable_search   = get_post_meta( $post_id, 'kpsp_faq_enable_search', true );
			$enable_search   = '1' === $enable_search;
			$read_more_after = absint( $atts['read_more_after'] );
			if ( $read_more_after <= 0 ) {
				$read_more_after = max( 1, (int) get_post_meta( $post_id, 'kpsp_faq_read_more_after', true ) );
			}
			$output_schema_meta = get_post_meta( $post_id, 'kpsp_faq_output_schema', true );
			$output_schema      = '' === $output_schema_meta ? true : '1' === $output_schema_meta;
			if ( 'brand' === $color_mode ) {
				$brand_colors = $this->get_site_brand_colors();
				$title_color  = $brand_colors['title'];
				$accent       = $brand_colors['accent'];
			} elseif ( 'global' === $color_mode ) {
				$global_style    = $this->get_global_faq_style();
				$title_color     = $global_style['title_color'];
				$answer_color    = $global_style['answer_color'];
				$background      = $global_style['background'];
				$accent          = $global_style['accent_color'];
				$title_size      = $global_style['title_size'];
				$answer_size     = $global_style['answer_size'];
				$read_more_after = max( 1, (int) $global_style['read_more_after'] );
			}

			$instance_id = 'kpsp-faq-' . $post_id . '-' . wp_rand( 1000, 999999 );

			ob_start();
			?>
			<style>
				#<?php echo esc_attr( $instance_id ); ?>{--kpsp-title:<?php echo esc_attr( $title_color ); ?>;--kpsp-answer:<?php echo esc_attr( $answer_color ); ?>;--kpsp-bg:<?php echo esc_attr( $background ); ?>;--kpsp-accent:<?php echo esc_attr( $accent ); ?>;--kpsp-title-size:<?php echo esc_attr( $title_size ); ?>;--kpsp-answer-size:<?php echo esc_attr( $answer_size ); ?>;--kpsp-radius:<?php echo esc_attr( $border_radius ); ?>;--kpsp-padding:<?php echo esc_attr( $card_padding ); ?>;--kpsp-columns:<?php echo (int) $columns; ?>}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-search{margin:0 0 16px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-search input{width:100%;padding:14px 16px;border:1px solid rgba(37,99,235,.14);border-radius:999px;background:#fff;color:var(--kpsp-title)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-list{display:grid;gap:14px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-item{background:var(--kpsp-bg);border:1px solid rgba(37,99,235,.12);border-radius:var(--kpsp-radius);overflow:hidden;transition:transform .2s ease, box-shadow .2s ease, border-color .2s ease}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-item:hover{transform:translateY(-2px)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-question{display:flex;justify-content:space-between;align-items:center;gap:16px;width:100%;border:0;background:transparent;padding:var(--kpsp-padding);color:var(--kpsp-title);font-size:var(--kpsp-title-size);font-weight:700;text-align:left;cursor:pointer}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-answer{display:none;padding:0 var(--kpsp-padding) var(--kpsp-padding);color:var(--kpsp-answer);font-size:var(--kpsp-answer-size)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-hidden{display:none}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-toggle{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:999px;background:rgba(37,99,235,.1);color:var(--kpsp-accent);font-size:20px;font-weight:700;flex-shrink:0}
				#<?php echo esc_attr( $instance_id ); ?>.variant-soft .kpsp-faq-item{box-shadow:0 12px 30px rgba(15,23,42,.06)}
				#<?php echo esc_attr( $instance_id ); ?>.variant-glass .kpsp-faq-item{backdrop-filter:blur(8px);background:rgba(255,255,255,.74);box-shadow:0 18px 50px rgba(15,23,42,.08)}
				#<?php echo esc_attr( $instance_id ); ?>.variant-bold .kpsp-faq-item{border-color:rgba(37,99,235,.24);box-shadow:0 18px 40px rgba(37,99,235,.12)}
				#<?php echo esc_attr( $instance_id ); ?>.variant-bold .kpsp-faq-question{background:linear-gradient(180deg,rgba(37,99,235,.06),transparent)}
				#<?php echo esc_attr( $instance_id ); ?>.variant-outline .kpsp-faq-item{box-shadow:none;background:transparent}
				#<?php echo esc_attr( $instance_id ); ?>.style-boxed .kpsp-faq-item{box-shadow:0 16px 40px rgba(15,23,42,.08)}
				#<?php echo esc_attr( $instance_id ); ?>.style-minimal .kpsp-faq-item{border:0;border-bottom:1px solid rgba(15,23,42,.12);border-radius:0;background:transparent;box-shadow:none}
				#<?php echo esc_attr( $instance_id ); ?>.style-minimal .kpsp-faq-question{padding:16px 0}
				#<?php echo esc_attr( $instance_id ); ?>.style-minimal .kpsp-faq-answer{padding:0 0 18px}
				#<?php echo esc_attr( $instance_id ); ?>.style-cards .kpsp-faq-list{grid-template-columns:repeat(var(--kpsp-columns),minmax(0,1fr))}
				#<?php echo esc_attr( $instance_id ); ?>.style-qna .kpsp-faq-item{padding:var(--kpsp-padding)}
				#<?php echo esc_attr( $instance_id ); ?>.style-qna .kpsp-faq-question{padding:0;border-bottom:1px solid rgba(15,23,42,.08);margin-bottom:12px}
				#<?php echo esc_attr( $instance_id ); ?>.style-qna .kpsp-faq-answer{display:block;padding:0}
				#<?php echo esc_attr( $instance_id ); ?>.style-split .kpsp-faq-item{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr)}
				#<?php echo esc_attr( $instance_id ); ?>.style-split .kpsp-faq-question{height:100%;border-right:1px solid rgba(15,23,42,.08)}
				#<?php echo esc_attr( $instance_id ); ?>.style-split .kpsp-faq-answer{display:block;padding:var(--kpsp-padding)}
				#<?php echo esc_attr( $instance_id ); ?>.style-spotlight .kpsp-faq-item{position:relative;overflow:visible}
				#<?php echo esc_attr( $instance_id ); ?>.style-spotlight .kpsp-faq-item:before{content:'';position:absolute;inset:-1px;border-radius:var(--kpsp-radius);padding:1px;background:linear-gradient(135deg,var(--kpsp-accent),transparent 65%);-webkit-mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0);-webkit-mask-composite:xor;mask-composite:exclude;pointer-events:none}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-more{text-align:center;margin-top:16px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-more button{border:0;background:var(--kpsp-accent);color:#fff;padding:10px 18px;border-radius:999px;cursor:pointer}
				@media (max-width:900px){#<?php echo esc_attr( $instance_id ); ?>.style-cards .kpsp-faq-list{grid-template-columns:1fr 1fr}#<?php echo esc_attr( $instance_id ); ?>.style-split .kpsp-faq-item{grid-template-columns:1fr}}
				@media (max-width:640px){#<?php echo esc_attr( $instance_id ); ?>.style-cards .kpsp-faq-list{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-faq-shortcode style-<?php echo esc_attr( $style ); ?> variant-<?php echo esc_attr( $display_variant ); ?> icon-<?php echo esc_attr( $icon_style ); ?>" id="<?php echo esc_attr( $instance_id ); ?>">
				<?php if ( $enable_search ) : ?>
					<div class="kpsp-faq-search"><input type="search" placeholder="Search FAQs..." aria-label="Search FAQs"></div>
				<?php endif; ?>
				<div class="kpsp-faq-list">
					<?php foreach ( $faqs as $index => $faq ) : ?>
						<?php $hidden = ( $index + 1 ) > $read_more_after ? 'kpsp-faq-hidden' : ''; ?>
						<div class="kpsp-faq-item <?php echo esc_attr( $hidden ); ?>">
							<button type="button" class="kpsp-faq-question">
								<span><?php echo esc_html( $faq['question'] ); ?></span>
								<span class="kpsp-faq-toggle"><?php echo 'none' === $icon_style ? '' : ( 'chevron' === $icon_style ? '>' : ( 'qna' === $style ? 'Q' : '+' ) ); ?></span>
							</button>
							<div class="kpsp-faq-answer">
								<?php echo wpautop( wp_kses_post( $faq['answer'] ) ); ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ( count( $faqs ) > $read_more_after ) : ?>
					<div class="kpsp-faq-more"><button type="button">Read More</button></div>
				<?php endif; ?>
			</div>
			<script>
				jQuery(function($){
					var root = $('#<?php echo esc_js( $instance_id ); ?>');
					if(root.hasClass('icon-none')){root.find('.kpsp-faq-toggle').hide();}
					if(root.hasClass('icon-chevron')){root.find('.kpsp-faq-toggle').css('font-size','28px');}
					root.off('click.kpspFaqQuestion').on('click.kpspFaqQuestion','.kpsp-faq-question',function(){
						if(root.hasClass('style-qna')){return;}
						var item = $(this).closest('.kpsp-faq-item');
						var answer = item.find('.kpsp-faq-answer');
						var icon = $(this).find('.kpsp-faq-toggle');
						if(answer.is(':visible')){
							answer.slideUp(180);
							if(root.hasClass('icon-chevron')){icon.text('>');}else if(!root.hasClass('icon-none')){icon.text('+');}
						}else{
							root.find('.kpsp-faq-answer').slideUp(180);
							if(root.hasClass('icon-chevron')){root.find('.kpsp-faq-toggle').text('>');}else if(!root.hasClass('icon-none')){root.find('.kpsp-faq-toggle').text('+');}
							answer.slideDown(180);
							if(root.hasClass('icon-chevron')){icon.text('v');}else if(!root.hasClass('icon-none')){icon.text('-');}
						}
					});
					if(<?php echo $open_first ? 'true' : 'false'; ?> && !root.hasClass('style-qna')){
						var first = root.find('.kpsp-faq-item').not('.kpsp-faq-hidden').first();
						first.find('.kpsp-faq-answer').show();
						var firstIcon = first.find('.kpsp-faq-toggle');
						if(root.hasClass('icon-chevron')){firstIcon.text('v');}else if(!root.hasClass('icon-none')){firstIcon.text('-');}
					}
					root.find('.kpsp-faq-search input').on('input',function(){
						var term = String($(this).val() || '').toLowerCase();
						root.find('.kpsp-faq-item').each(function(){
							var item = $(this);
							var text = item.text().toLowerCase();
							var matches = !term || text.indexOf(term) !== -1;
							item.toggle(matches);
						});
					});
					root.find('.kpsp-faq-more button').on('click',function(){
						root.find('.kpsp-faq-hidden').removeClass('kpsp-faq-hidden').slideDown(180);
						$(this).closest('.kpsp-faq-more').hide();
					});
				});
			</script>
			<?php if ( $output_schema ) : ?>
				<script type="application/ld+json">
				<?php
				echo wp_json_encode(
					array(
						'@context'   => 'https://schema.org',
						'@type'      => 'FAQPage',
						'mainEntity' => array_map(
							static function( $faq ) {
								return array(
									'@type'          => 'Question',
									'name'           => $faq['question'],
									'acceptedAnswer' => array(
										'@type' => 'Answer',
										'text'  => wp_strip_all_tags( $faq['answer'] ),
									),
								);
							},
							$faqs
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

		public function ajax_generate_ai_faqs() {
			while ( ob_get_level() > 0 ) {
				ob_end_clean();
			}
			ob_start();
			check_ajax_referer( 'kpsp_generate_ai_faqs', 'nonce' );

			$post_id  = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
			$language = isset( $_POST['language'] ) ? $this->sanitize_ai_faq_language( wp_unslash( $_POST['language'] ) ) : 'british_english';
			$post     = $post_id ? get_post( $post_id ) : null;

			if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( array( 'message' => 'You do not have permission to generate FAQs for this page.' ), 403 );
			}

			$buffer_level = ob_get_level();
			ob_start();
			$previous_handler = set_error_handler(
				static function( $severity, $message, $file, $line ) {
					throw new ErrorException( $message, 0, $severity, $file, $line );
				}
			);

			try {
				$result = $this->generate_ai_faq_items( $post, $language );
				$unexpected_output = trim( (string) ob_get_clean() );
			} catch ( Throwable $e ) {
				$unexpected_output = trim( (string) ob_get_clean() );
				restore_error_handler();
				$message = $e->getMessage();
				if ( '' !== $unexpected_output ) {
					$message .= ' | Output: ' . wp_strip_all_tags( $unexpected_output );
				}
				wp_send_json_error( array( 'message' => $message ), 500 );
			}

			restore_error_handler();

			if ( ob_get_level() > $buffer_level ) {
				while ( ob_get_level() > $buffer_level ) {
					ob_end_clean();
				}
			}

			if ( '' !== $unexpected_output ) {
				wp_send_json_error( array( 'message' => wp_strip_all_tags( $unexpected_output ) ), 500 );
			}

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			}

			wp_send_json_success(
				array(
					'items'   => $result,
					'message' => 'AI FAQ suggestions generated. Review each item and approve the ones you want to publish.',
				)
			);
		}

		public function append_page_ai_faqs( $content ) {
			if ( is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
				return $content;
			}

			$post = get_post();
			if ( ! $this->should_render_page_ai_faqs( $post ) ) {
				return $content;
			}
			if ( has_shortcode( $content, 'faq_group' ) || has_shortcode( $content, 'kpsp_page_ai_faq' ) ) {
				return $content;
			}

			$items = $this->get_approved_page_ai_faqs( $post->ID );
			if ( empty( $items ) ) {
				return $content;
			}

			$this->rendered_page_ai_faq_posts[ $post->ID ] = true;
			return $content . $this->render_page_ai_faq_output( $post->ID, $items );
		}

		public function render_page_ai_faq_shortcode( $atts ) {
			$atts = shortcode_atts(
				array(
					'post_id' => 0,
				),
				(array) $atts,
				'kpsp_page_ai_faq'
			);

			$post_id = absint( $atts['post_id'] );
			if ( $post_id <= 0 ) {
				$current_post = get_post();
				$post_id      = $current_post instanceof WP_Post ? (int) $current_post->ID : 0;
			}

			if ( $post_id <= 0 ) {
				return '';
			}

			$post = get_post( $post_id );
			if ( ! $this->should_render_page_ai_faqs( $post ) ) {
				return '';
			}

			$items = $this->get_approved_page_ai_faqs( $post_id );
			if ( empty( $items ) ) {
				return '';
			}

			$this->rendered_page_ai_faq_posts[ $post_id ] = true;
			return $this->render_page_ai_faq_output( $post_id, $items );
		}

		public function render_page_ai_faqs_fallback() {
			if ( is_admin() || ! is_singular() ) {
				return;
			}

			$post = get_post();
			if ( ! $this->should_render_page_ai_faqs( $post ) ) {
				return;
			}
			if ( ! empty( $this->rendered_page_ai_faq_posts[ $post->ID ] ) ) {
				return;
			}

			$items = $this->get_approved_page_ai_faqs( $post->ID );
			if ( empty( $items ) ) {
				return;
			}

			$this->rendered_page_ai_faq_posts[ $post->ID ] = true;
			$markup = $this->render_page_ai_faq_output( $post->ID, $items );
			?>
			<div id="kpsp-ai-faq-builder-fallback-<?php echo esc_attr( (string) $post->ID ); ?>" style="display:none;">
				<?php echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
			<script>
				(function(){
					var sourceId = 'kpsp-ai-faq-builder-fallback-<?php echo esc_js( (string) $post->ID ); ?>';
					function isVisible(node){
						if(!node){return false;}
						var style = window.getComputedStyle(node);
						return style.display !== 'none' && style.visibility !== 'hidden' && node.offsetParent !== null;
					}
					function pickNode(selectors){
						for(var i = 0; i < selectors.length; i++){
							var nodes = document.querySelectorAll(selectors[i]);
							for(var j = nodes.length - 1; j >= 0; j--){
								if(isVisible(nodes[j])){
									return nodes[j];
								}
							}
						}
						return null;
					}
					function injectFaq(forceFallback){
						var source = document.getElementById(sourceId);
						if(!source){return;}
						var faqBlock = source.firstElementChild;
						if(!faqBlock || faqBlock.dataset.kpspInjected === '1'){return;}

						var contentNode = pickNode([
							'.et-l--post .entry-content',
							'.et-l--post .et_builder_inner_content',
							'.et_pb_post .entry-content',
							'.et_pb_post .et_pb_module:last-child',
							'.et_pb_post .et_pb_section:last-child',
							'.et_builder_inner_content .et_pb_section:last-child',
							'.fl-builder-content .fl-row:last-child',
							'.elementor-location-single .elementor-widget-theme-post-content',
							'.elementor-location-single .elementor-widget-container',
							'.elementor .elementor-widget-theme-post-content',
							'.elementor .elementor-widget-text-editor:last-child',
							'.site-content article .wp-block-post-content',
							'.wp-site-blocks main .wp-block-post-content',
							'.et_pb_post',
							'.single-post .entry-content',
							'.single-page .entry-content',
							'.wp-block-post-content',
							'.entry-content',
							'.post-content',
							'.article-content',
							'article .content',
							'article',
							'main article'
						]);
						var containerNode = pickNode([
							'.et-l--post',
							'.et_builder_inner_content',
							'.et_pb_post',
							'main .container',
							'main',
							'#page'
						]);
						var footerNode = document.querySelector('footer, #main-footer, .site-footer');

						if(contentNode && contentNode.parentNode){
							contentNode.insertAdjacentElement('afterend', faqBlock);
						}else if(containerNode && containerNode.parentNode){
							if(footerNode && footerNode.parentNode === containerNode.parentNode){
								containerNode.insertAdjacentElement('afterend', faqBlock);
							}else{
								containerNode.appendChild(faqBlock);
							}
						}else if(forceFallback && footerNode && footerNode.parentNode){
							footerNode.parentNode.insertBefore(faqBlock, footerNode);
						}else if(forceFallback){
							(document.querySelector('main') || document.body).appendChild(faqBlock);
						}else{
							return;
						}

						faqBlock.dataset.kpspInjected = '1';
						source.remove();
					}

					var attempts = 0;
					var maxAttempts = 24;
					var observer = null;
					function attemptInject(){
						attempts++;
						injectFaq(attempts >= maxAttempts);
						var source = document.getElementById(sourceId);
						if(!source || !source.firstElementChild || source.firstElementChild.dataset.kpspInjected === '1'){
							if(observer){observer.disconnect();}
							return true;
						}
						return false;
					}
					function startWatching(){
						attemptInject();
						var interval = window.setInterval(function(){
							if(attemptInject()){
								window.clearInterval(interval);
							}else if(attempts >= maxAttempts){
								window.clearInterval(interval);
							}
						}, 500);
						if(window.MutationObserver){
							observer = new MutationObserver(function(){
								if(attemptInject() && observer){
									observer.disconnect();
								}
							});
							observer.observe(document.body, { childList: true, subtree: true });
						}
					}
					if(document.readyState === 'loading'){
						document.addEventListener('DOMContentLoaded', startWatching);
					}else{
						startWatching();
					}
				})();
			</script>
			<?php
		}

		private function should_render_page_ai_faqs( $post ) {
			if ( ! $post instanceof WP_Post ) {
				return false;
			}

			$enabled      = get_post_meta( $post->ID, 'kpsp_ai_faq_enabled', true );
			$show_on_page = get_post_meta( $post->ID, 'kpsp_ai_faq_show_on_page', true );
			if ( '1' !== $enabled || ( '' !== $show_on_page && '1' !== $show_on_page ) ) {
				return false;
			}

			return true;
		}

		private function get_approved_page_ai_faqs( $post_id ) {
			$items    = get_post_meta( $post_id, 'kpsp_ai_faq_items', true );
			$items    = is_array( $items ) ? $items : array();
			$approved = array();

			foreach ( $items as $item ) {
				$status = isset( $item['status'] ) ? $item['status'] : 'pending';
				if ( 'approved' !== $status ) {
					continue;
				}
				if ( empty( $item['question'] ) || empty( $item['answer'] ) ) {
					continue;
				}
				$approved[] = $item;
			}

			return $approved;
		}

		private function merge_unique_faq_items( $existing, $incoming ) {
			$merged = array();
			$seen   = array();

			foreach ( array_merge( is_array( $existing ) ? $existing : array(), is_array( $incoming ) ? $incoming : array() ) as $item ) {
				$question = isset( $item['question'] ) ? (string) $item['question'] : '';
				$answer   = isset( $item['answer'] ) ? (string) $item['answer'] : '';
				if ( '' === trim( $question ) || '' === trim( wp_strip_all_tags( $answer ) ) ) {
					continue;
				}

				$key = $this->normalize_faq_text( $question ) . '|' . $this->normalize_faq_text( wp_strip_all_tags( $answer ) );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}

				$seen[ $key ] = true;
				$merged[]     = $item;
			}

			return $merged;
		}

		private function normalize_faq_text( $text ) {
			$text = strtolower( wp_strip_all_tags( (string) $text ) );
			$text = preg_replace( '/\s+/', ' ', $text );
			return trim( (string) $text );
		}

		private function get_page_existing_shortcode_faqs( $post ) {
			if ( ! $post instanceof WP_Post ) {
				return array();
			}

			$items = array();
			if ( preg_match_all( '/\[faq_group[^\]]*id=["\']?(\d+)/i', (string) $post->post_content, $matches ) ) {
				foreach ( $matches[1] as $faq_group_id ) {
					$group_items = get_post_meta( absint( $faq_group_id ), 'kpsp_faq_group_items', true );
					if ( is_array( $group_items ) ) {
						$items = $this->merge_unique_faq_items( $items, $group_items );
					}
				}
			}

			return $items;
		}

		private function render_page_ai_faq_output( $post_id, $faqs ) {
			$style           = get_post_meta( $post_id, 'kpsp_ai_faq_layout_style', true ) ?: 'accordion';
			$display_variant = get_post_meta( $post_id, 'kpsp_ai_faq_display_variant', true ) ?: 'soft';
			$read_more_after = max( 1, (int) get_post_meta( $post_id, 'kpsp_ai_faq_read_more_after', true ) );
			$global_style    = $this->get_global_faq_style();
			$instance_id     = 'kpsp-ai-faq-' . $post_id . '-' . wp_rand( 1000, 999999 );
			$output_schema_meta = get_post_meta( $post_id, 'kpsp_ai_faq_output_schema', true );
			$output_schema      = '' === $output_schema_meta ? true : '1' === $output_schema_meta;

			ob_start();
			?>
			<style>
				#<?php echo esc_attr( $instance_id ); ?>{--kpsp-title:<?php echo esc_attr( $global_style['title_color'] ); ?>;--kpsp-answer:<?php echo esc_attr( $global_style['answer_color'] ); ?>;--kpsp-bg:<?php echo esc_attr( $global_style['background'] ); ?>;--kpsp-accent:<?php echo esc_attr( $global_style['accent_color'] ); ?>;--kpsp-title-size:<?php echo esc_attr( $global_style['title_size'] ); ?>;--kpsp-answer-size:<?php echo esc_attr( $global_style['answer_size'] ); ?>}
				#<?php echo esc_attr( $instance_id ); ?>{margin:48px 0;padding:28px;border:1px solid rgba(37,99,235,.12);border-radius:24px;background:linear-gradient(180deg,#f8fbff,#ffffff);box-shadow:0 20px 48px rgba(15,23,42,.06)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-ai-faq-heading{margin:0 0 18px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-ai-faq-heading h2{margin:0 0 8px;color:var(--kpsp-title)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-ai-faq-heading p{margin:0;color:#64748b}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-list{display:grid;gap:14px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-item{background:var(--kpsp-bg);border:1px solid rgba(37,99,235,.12);border-radius:18px;overflow:hidden;box-shadow:0 12px 30px rgba(15,23,42,.05)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-question{display:flex;justify-content:space-between;align-items:center;gap:16px;width:100%;border:0;background:transparent;padding:20px;color:var(--kpsp-title);font-size:var(--kpsp-title-size);font-weight:700;text-align:left;cursor:pointer}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-answer{display:none;padding:0 20px 20px;color:var(--kpsp-answer);font-size:var(--kpsp-answer-size)}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-toggle{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:999px;background:rgba(37,99,235,.1);color:var(--kpsp-accent);font-size:20px;font-weight:700;flex-shrink:0}
				#<?php echo esc_attr( $instance_id ); ?>.variant-glass .kpsp-faq-item{background:rgba(255,255,255,.74);backdrop-filter:blur(8px)}
				#<?php echo esc_attr( $instance_id ); ?>.variant-bold .kpsp-faq-question{background:linear-gradient(180deg,rgba(37,99,235,.06),transparent)}
				#<?php echo esc_attr( $instance_id ); ?>.variant-outline .kpsp-faq-item{box-shadow:none;background:transparent}
				#<?php echo esc_attr( $instance_id ); ?>.style-cards .kpsp-faq-list{grid-template-columns:repeat(2,minmax(0,1fr))}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-hidden{display:none}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-more{text-align:center;margin-top:16px}
				#<?php echo esc_attr( $instance_id ); ?> .kpsp-faq-more button{border:0;background:var(--kpsp-accent);color:#fff;padding:10px 18px;border-radius:999px;cursor:pointer}
				@media (max-width:640px){#<?php echo esc_attr( $instance_id ); ?>.style-cards .kpsp-faq-list{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-faq-shortcode style-<?php echo esc_attr( $style ); ?> variant-<?php echo esc_attr( $display_variant ); ?>" id="<?php echo esc_attr( $instance_id ); ?>">
				<div class="kpsp-ai-faq-heading">
					<h2>Frequently Asked Questions</h2>
				</div>
				<div class="kpsp-faq-list">
					<?php foreach ( $faqs as $index => $faq ) : ?>
						<?php $hidden = ( $index + 1 ) > $read_more_after ? 'kpsp-faq-hidden' : ''; ?>
						<div class="kpsp-faq-item <?php echo esc_attr( $hidden ); ?>">
							<button type="button" class="kpsp-faq-question">
								<span><?php echo esc_html( $faq['question'] ); ?></span>
								<span class="kpsp-faq-toggle">+</span>
							</button>
							<div class="kpsp-faq-answer"><?php echo wpautop( wp_kses_post( $faq['answer'] ) ); ?></div>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ( count( $faqs ) > $read_more_after ) : ?>
					<div class="kpsp-faq-more"><button type="button">Read More</button></div>
				<?php endif; ?>
			</div>
			<script>
				jQuery(function($){
					var root = $('#<?php echo esc_js( $instance_id ); ?>');
					root.on('click','.kpsp-faq-question',function(){
						var item=$(this).closest('.kpsp-faq-item');
						var answer=item.find('.kpsp-faq-answer');
						var icon=$(this).find('.kpsp-faq-toggle');
						if(answer.is(':visible')){answer.slideUp(180);icon.text('+');}
						else{root.find('.kpsp-faq-answer').slideUp(180);root.find('.kpsp-faq-toggle').text('+');answer.slideDown(180);icon.text('-');}
					});
					root.find('.kpsp-faq-more button').on('click',function(){root.find('.kpsp-faq-hidden').removeClass('kpsp-faq-hidden').slideDown(180);$(this).closest('.kpsp-faq-more').hide();});
				});
			</script>
			<?php if ( $output_schema ) : ?>
				<script type="application/ld+json">
				<?php
				echo wp_json_encode(
					array(
						'@context'   => 'https://schema.org',
						'@type'      => 'FAQPage',
						'mainEntity' => array_map(
							static function( $faq ) {
								return array(
									'@type'          => 'Question',
									'name'           => $faq['question'],
									'acceptedAnswer' => array(
										'@type' => 'Answer',
										'text'  => wp_strip_all_tags( $faq['answer'] ),
									),
								);
							},
							$faqs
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

		private function generate_ai_faq_items( $post, $language ) {
			$settings = $this->get_ai_faq_settings();
			if ( empty( $settings['model'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_settings', 'AI FAQ settings are incomplete. Please save the AI model first.' );
			}

			$prompt_lengths = array( $this->get_ai_faq_prompt_limit( $settings ), 2200, 1200 );
			$text           = '';

			foreach ( $prompt_lengths as $prompt_limit ) {
				$prompt = $this->build_ai_faq_prompt( $post, $language, $prompt_limit );

				switch ( $settings['provider'] ) {
					case 'openai':
						$text = $this->request_openai_chat_content( $settings, $prompt );
						break;
					case 'anthropic':
						$text = $this->request_anthropic_chat_content( $settings, $prompt );
						break;
					case 'gemini':
						$text = $this->request_gemini_chat_content( $settings, $prompt );
						break;
					case 'openrouter':
						$text = $this->request_openai_compatible_chat_content( 'https://openrouter.ai/api/v1/chat/completions', $settings['keys']['openrouter'], $settings['model'], $prompt, (int) $settings['timeout'], array( 'HTTP-Referer' => home_url( '/' ), 'X-Title' => get_bloginfo( 'name' ) ) );
						break;
					case 'groq':
						$text = $this->request_openai_compatible_chat_content( 'https://api.groq.com/openai/v1/chat/completions', $settings['keys']['groq'], $settings['model'], $prompt, (int) $settings['timeout'] );
						break;
					case 'perplexity':
						$text = $this->request_openai_compatible_chat_content( 'https://api.perplexity.ai/chat/completions', $settings['keys']['perplexity'], $settings['model'], $prompt, (int) $settings['timeout'] );
						break;
					case 'custom_openai':
						$text = $this->request_openai_compatible_chat_content( $settings['endpoint'], $settings['keys']['custom'], $settings['model'], $prompt, (int) $settings['timeout'] );
						break;
					case 'ollama':
					default:
						$text = $this->request_ollama_chat_content( $settings, $prompt );
						break;
				}

				if ( ! is_wp_error( $text ) ) {
					break;
				}

				$message = $text->get_error_message();
				if ( false === stripos( $message, 'entity too large' ) && false === stripos( $message, 'request too large' ) && false === stripos( $message, '413' ) ) {
					break;
				}
			}

			if ( is_wp_error( $text ) ) {
				return $text;
			}

			if ( '' === $text ) {
				return new WP_Error( 'kpsp_ai_empty', 'The AI endpoint returned an empty response.' );
			}

			$items = json_decode( $text, true );
			if ( ! is_array( $items ) ) {
				if ( preg_match( '/\[[\s\S]+\]/', $text, $match ) ) {
					$items = json_decode( $match[0], true );
				}
			}
			if ( ! is_array( $items ) ) {
				return new WP_Error( 'kpsp_ai_invalid_json', 'The AI response could not be parsed into FAQ items.' );
			}

			$clean = array();
			foreach ( $items as $item ) {
				$question = isset( $item['question'] ) ? sanitize_text_field( $item['question'] ) : '';
				$answer   = isset( $item['answer'] ) ? wp_kses_post( $item['answer'] ) : '';
				if ( '' === $question || '' === trim( wp_strip_all_tags( $answer ) ) ) {
					continue;
				}
				$clean[] = array(
					'question' => $question,
					'answer'   => $answer,
					'status'   => 'pending',
				);
			}

			if ( empty( $clean ) ) {
				return new WP_Error( 'kpsp_ai_no_items', 'The AI response did not contain usable FAQ items.' );
			}

			return array_slice( $clean, 0, 12 );
		}

		private function build_ai_faq_prompt( $post, $language, $content_limit = 3500 ) {
			$options     = $this->get_ai_faq_language_options();
			$style_label = isset( $options[ $language ] ) ? $options[ $language ] : 'British English';
			$content     = wp_strip_all_tags( apply_filters( 'the_content', $post->post_content ) );
			$content     = preg_replace( '/\s+/', ' ', $content );
			$content     = trim( (string) $content );
			$content     = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, $content_limit ) : substr( $content, 0, $content_limit );
			$existing_faqs = $this->get_page_existing_shortcode_faqs( $post );
			$existing_text = '';
			if ( ! empty( $existing_faqs ) ) {
				$questions = array();
				foreach ( $existing_faqs as $faq ) {
					if ( ! empty( $faq['question'] ) ) {
						$questions[] = $faq['question'];
					}
				}
				if ( ! empty( $questions ) ) {
					$existing_text = "\nExisting FAQs already on this page. Do not duplicate or closely rephrase these questions:\n- " . implode( "\n- ", $questions );
				}
			}

			return "You are an SEO-focused FAQ writer.\n" .
				"Write 10 to 12 helpful FAQs based only on the supplied page content.\n" .
				"Use {$style_label}.\n" .
				"Do not invent facts not supported by the content.\n" .
				"Avoid duplicates or near-duplicates of any existing FAQs already on the page.\n" .
				"Questions should target real user intent, clarity, and search visibility without sounding spammy.\n" .
				"Answers should be concise, useful, and written as HTML paragraphs only when needed.\n" .
				"Return ONLY valid JSON as an array of objects with keys question and answer.\n\n" .
				"Page title: " . get_the_title( $post ) . "\n" .
				"Page excerpt: " . wp_strip_all_tags( has_excerpt( $post ) ? $post->post_excerpt : '' ) . "\n" .
				"Page content: " . $content .
				$existing_text;
		}

		private function get_ai_faq_prompt_limit( $settings ) {
			switch ( $settings['provider'] ) {
				case 'groq':
				case 'perplexity':
					return 1800;
				case 'anthropic':
				case 'gemini':
				case 'openai':
				case 'openrouter':
					return 3000;
				case 'ollama':
				default:
					return 5000;
			}
		}

		private function get_ai_faq_language_options() {
			return array(
				'british_english' => 'British English',
				'american_english' => 'American English',
				'canadian_english' => 'Canadian English',
				'australian_english' => 'Australian English',
				'hindi'            => 'Hindi',
				'urdu'             => 'Urdu',
				'punjabi'          => 'Punjabi',
				'french'           => 'French',
				'german'           => 'German',
				'spanish'          => 'Spanish',
				'italian'          => 'Italian',
				'portuguese'       => 'Portuguese',
				'dutch'            => 'Dutch',
				'arabic'           => 'Arabic',
				'turkish'          => 'Turkish',
				'polish'           => 'Polish',
				'japanese'         => 'Japanese',
				'korean'           => 'Korean',
				'chinese_simplified' => 'Chinese (Simplified)',
			);
		}

		private function sanitize_ai_faq_language( $value ) {
			$value   = sanitize_key( (string) $value );
			$options = $this->get_ai_faq_language_options();
			return isset( $options[ $value ] ) ? $value : 'british_english';
		}

		private function get_ai_faq_settings() {
			$settings = get_option( 'kpsp_pro_settings', array() );
			$settings = is_array( $settings ) ? $settings : array();
			$provider = isset( $settings['ai_faq_provider'] ) ? sanitize_key( $settings['ai_faq_provider'] ) : 'ollama';
			$model    = isset( $settings['ai_faq_model'] ) ? sanitize_text_field( $settings['ai_faq_model'] ) : 'llama3.1:8b';
			$model    = $this->normalize_ai_provider_model( $provider, $model );

			return array(
				'provider' => $provider,
				'endpoint' => isset( $settings['ai_faq_endpoint'] ) ? esc_url_raw( $settings['ai_faq_endpoint'] ) : 'http://localhost:11434/api/generate',
				'model'    => $model,
				'timeout'  => isset( $settings['ai_faq_timeout'] ) ? max( 5, absint( $settings['ai_faq_timeout'] ) ) : 45,
				'keys'     => array(
					'openai'     => isset( $settings['ai_faq_openai_api_key'] ) ? sanitize_text_field( $settings['ai_faq_openai_api_key'] ) : '',
					'anthropic'  => isset( $settings['ai_faq_anthropic_api_key'] ) ? sanitize_text_field( $settings['ai_faq_anthropic_api_key'] ) : '',
					'gemini'     => isset( $settings['ai_faq_gemini_api_key'] ) ? sanitize_text_field( $settings['ai_faq_gemini_api_key'] ) : '',
					'openrouter' => isset( $settings['ai_faq_openrouter_api_key'] ) ? sanitize_text_field( $settings['ai_faq_openrouter_api_key'] ) : '',
					'groq'       => isset( $settings['ai_faq_groq_api_key'] ) ? sanitize_text_field( $settings['ai_faq_groq_api_key'] ) : '',
					'perplexity' => isset( $settings['ai_faq_perplexity_api_key'] ) ? sanitize_text_field( $settings['ai_faq_perplexity_api_key'] ) : '',
					'custom'     => isset( $settings['ai_faq_custom_api_key'] ) ? sanitize_text_field( $settings['ai_faq_custom_api_key'] ) : '',
				),
			);
		}

		private function normalize_ai_provider_model( $provider, $model ) {
			$provider = sanitize_key( (string) $provider );
			$model    = trim( sanitize_text_field( (string) $model ) );

			if ( 'groq' === $provider ) {
				$map = array(
					'groq/compound'             => 'llama-3.3-70b-versatile',
					'groq-compound'             => 'llama-3.3-70b-versatile',
					'compound'                  => 'llama-3.3-70b-versatile',
					'openai/gpt-oss-20b'        => 'llama-3.3-70b-versatile',
					'openai/gpt-oss-120b'       => 'llama-3.3-70b-versatile',
				);

				if ( isset( $map[ $model ] ) ) {
					return $map[ $model ];
				}

				if ( '' === $model || false !== strpos( $model, '/' ) ) {
					return 'llama-3.3-70b-versatile';
				}
			}

			if ( 'gemini' === $provider && '' === $model ) {
				return 'gemini-2.5-flash';
			}

			return $model;
		}

		private function request_ollama_chat_content( $settings, $prompt ) {
			if ( empty( $settings['endpoint'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_endpoint', 'Please save your Ollama endpoint URL first.' );
			}

			$response = wp_remote_post(
				$settings['endpoint'],
				array(
					'timeout' => (int) $settings['timeout'],
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'model'  => $settings['model'],
							'prompt' => $prompt,
							'stream' => false,
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			return isset( $body['response'] ) ? trim( (string) $body['response'] ) : '';
		}

		private function request_openai_chat_content( $settings, $prompt ) {
			if ( empty( $settings['keys']['openai'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Please save your OpenAI API key first.' );
			}

			return $this->request_openai_compatible_chat_content( 'https://api.openai.com/v1/chat/completions', $settings['keys']['openai'], $settings['model'], $prompt, (int) $settings['timeout'] );
		}

		private function request_openai_compatible_chat_content( $endpoint, $api_key, $model, $prompt, $timeout, $extra_headers = array() ) {
			if ( empty( $endpoint ) ) {
				return new WP_Error( 'kpsp_ai_missing_endpoint', 'Please save the provider endpoint URL first.' );
			}
			if ( empty( $api_key ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Please save the provider API key first.' );
			}

			$headers = array_merge(
				array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				$extra_headers
			);
			$payload = array(
				'model'       => $model,
				'messages'    => array(
					array(
						'role'    => 'system',
						'content' => 'You are an SEO-focused FAQ writer. Return only valid JSON as an array of objects with question and answer keys.',
					),
					array(
						'role'    => 'user',
						'content' => $prompt,
					),
				),
				'temperature' => 0.2,
			);

			if ( false !== strpos( $endpoint, 'api.openai.com' ) ) {
				$payload['response_format'] = array(
					'type' => 'json_object',
				);
			}

			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => $timeout,
					'headers' => $headers,
					'body'    => wp_json_encode( $payload ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			$status_code = (int) wp_remote_retrieve_response_code( $response );
			if ( $status_code >= 400 ) {
				$error_message = '';
				if ( ! empty( $body['error']['message'] ) ) {
					$error_message = (string) $body['error']['message'];
				} elseif ( ! empty( $body['message'] ) ) {
					$error_message = (string) $body['message'];
				}
				if ( '' === $error_message ) {
					$error_message = 'The AI provider returned an error while generating FAQs.';
				}
				return new WP_Error( 'kpsp_ai_provider_error', $error_message );
			}

			if ( isset( $body['choices'][0]['message']['content'] ) ) {
				$content = $body['choices'][0]['message']['content'];
				if ( is_string( $content ) ) {
					return trim( $content );
				}
				if ( is_array( $content ) ) {
					$parts = array();
					foreach ( $content as $part ) {
						if ( is_array( $part ) && isset( $part['text'] ) ) {
							$parts[] = (string) $part['text'];
						}
					}
					return trim( implode( '', $parts ) );
				}
			}

			if ( ! empty( $body['error']['message'] ) ) {
				return new WP_Error( 'kpsp_ai_provider_error', (string) $body['error']['message'] );
			}

			return new WP_Error( 'kpsp_ai_empty', 'The AI provider did not return any usable text. Try a different model for this provider.' );
		}

		private function request_anthropic_chat_content( $settings, $prompt ) {
			if ( empty( $settings['keys']['anthropic'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Please save your Anthropic API key first.' );
			}

			$response = wp_remote_post(
				'https://api.anthropic.com/v1/messages',
				array(
					'timeout' => (int) $settings['timeout'],
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $settings['keys']['anthropic'],
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => $settings['model'],
							'max_tokens' => 1400,
							'system'     => 'You are an SEO-focused FAQ writer. Return only valid JSON.',
							'messages'   => array(
								array(
									'role'    => 'user',
									'content' => $prompt,
								),
							),
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			return isset( $body['content'][0]['text'] ) ? trim( (string) $body['content'][0]['text'] ) : '';
		}

		private function request_gemini_chat_content( $settings, $prompt ) {
			if ( empty( $settings['keys']['gemini'] ) ) {
				return new WP_Error( 'kpsp_ai_missing_key', 'Please save your Gemini API key first.' );
			}

			$model    = $settings['model'] ? $settings['model'] : 'gemini-2.5-flash';
			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => (int) $settings['timeout'],
					'headers' => array(
						'Content-Type'   => 'application/json',
						'x-goog-api-key' => $settings['keys']['gemini'],
					),
					'body'    => wp_json_encode(
						array(
							'contents'          => array(
								array(
									'parts' => array(
										array(
											'text' => $prompt,
										),
									),
								),
							),
							'systemInstruction' => array(
								'parts' => array(
									array(
										'text' => 'You are an SEO-focused FAQ writer. Return only valid JSON.',
									),
								),
							),
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			return isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ? trim( (string) $body['candidates'][0]['content']['parts'][0]['text'] ) : '';
		}

		public function add_shortcode_column( $columns ) {
			$columns['shortcode'] = 'Shortcode';
			return $columns;
		}

		public function render_shortcode_column( $column, $post_id ) {
			if ( 'shortcode' !== $column ) {
				return;
			}

			echo '<input type="text" readonly value="[faq_group id=' . esc_attr( (string) $post_id ) . ']" style="width:220px" onclick="this.select();">';
		}

		public function add_duplicate_link( $actions, $post ) {
			if ( ! $post instanceof WP_Post || 'faq_group' !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
				return $actions;
			}

			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => 'kpsp_duplicate_faq_group',
						'post_id' => $post->ID,
					),
					admin_url( 'admin-post.php' )
				),
				'kpsp_duplicate_faq_group_' . $post->ID
			);

			$actions['kpsp_duplicate'] = '<a href="' . esc_url( $url ) . '">Duplicate</a>';
			return $actions;
		}

		public function handle_duplicate_group() {
			$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
			if ( ! $post_id || ! current_user_can( 'edit_posts' ) ) {
				wp_die( 'You do not have permission to do that.' );
			}

			check_admin_referer( 'kpsp_duplicate_faq_group_' . $post_id );

			$post = get_post( $post_id );
			if ( ! $post || 'faq_group' !== $post->post_type ) {
				wp_die( 'FAQ group not found.' );
			}

			$new_post_id = wp_insert_post(
				array(
					'post_type'   => 'faq_group',
					'post_status' => 'draft',
					'post_title'  => $post->post_title . ' Copy',
				)
			);

			if ( $new_post_id && ! is_wp_error( $new_post_id ) ) {
				$meta_keys = array(
					'kpsp_faq_group_items',
					'kpsp_faq_layout_style',
					'kpsp_faq_color_mode',
					'kpsp_faq_title_color',
					'kpsp_faq_answer_color',
					'kpsp_faq_background',
					'kpsp_faq_accent',
					'kpsp_faq_title_size',
					'kpsp_faq_answer_size',
					'kpsp_faq_display_variant',
					'kpsp_faq_icon_style',
					'kpsp_faq_columns',
					'kpsp_faq_border_radius',
					'kpsp_faq_card_padding',
					'kpsp_faq_read_more_after',
					'kpsp_faq_open_first',
					'kpsp_faq_enable_search',
					'kpsp_faq_output_schema',
				);

				foreach ( $meta_keys as $meta_key ) {
					$value = get_post_meta( $post_id, $meta_key, true );
					update_post_meta( $new_post_id, $meta_key, $value );
				}
			}

			wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new_post_id ) );
			exit;
		}

		private function get_style_options() {
			return array(
				'accordion' => 'Accordion',
				'boxed'     => 'Boxed Cards',
				'minimal'   => 'Minimal List',
				'cards'     => 'Grid Cards',
				'qna'       => 'Question & Answer',
				'split'     => 'Split Layout',
				'spotlight' => 'Spotlight Cards',
			);
		}

		private function get_style_description( $style ) {
			$descriptions = array(
				'accordion' => 'Classic expandable FAQ with one answer open at a time.',
				'boxed'     => 'Card-based FAQ layout with stronger visual separation.',
				'minimal'   => 'Clean and light list for professional pages.',
				'cards'     => 'Multi-column card layout for feature-rich FAQ sections.',
				'qna'       => 'Straight question and answer layout for readability.',
				'split'     => 'Question panel on the left and answer panel on the right.',
				'spotlight' => 'Premium highlighted cards with stronger focus on key FAQs.',
			);

			return isset( $descriptions[ $style ] ) ? $descriptions[ $style ] : '';
		}

		public function maybe_migrate_legacy_faq_groups() {
			if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$legacy_posts = get_posts(
				array(
					'post_type'      => 'faq_group',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page' => 50,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'     => 'fgp_faqs',
							'compare' => 'EXISTS',
						),
					),
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);

			if ( empty( $legacy_posts ) ) {
				return;
			}

			foreach ( $legacy_posts as $post_id ) {
				$this->maybe_migrate_single_legacy_faq_group( $post_id );
			}
		}

		private function get_site_brand_colors() {
			$defaults = array(
				'title'  => '#0d2344',
				'accent' => '#1967d2',
			);

			$settings = get_option( 'kpsp_pro_settings', array() );
			if ( ! empty( $settings['brand_title_color'] ) && sanitize_hex_color( $settings['brand_title_color'] ) ) {
				$defaults['title'] = sanitize_hex_color( $settings['brand_title_color'] );
			}
			if ( ! empty( $settings['brand_accent_color'] ) && sanitize_hex_color( $settings['brand_accent_color'] ) ) {
				$defaults['accent'] = sanitize_hex_color( $settings['brand_accent_color'] );
			}

			$theme_keys = array(
				'primary_color',
				'accent_color',
				'link_color',
				'color_primary',
				'primary',
				'accent',
				'ast-global-color-0',
				'global_palette_1',
			);

			foreach ( $theme_keys as $key ) {
				$value = get_theme_mod( $key );
				if ( is_string( $value ) && sanitize_hex_color( $value ) ) {
					$defaults['accent'] = sanitize_hex_color( $value );
					break;
				}
			}

			foreach ( array( 'heading_color', 'text_color', 'color_heading', 'global_palette_3' ) as $key ) {
				$value = get_theme_mod( $key );
				if ( is_string( $value ) && sanitize_hex_color( $value ) ) {
					$defaults['title'] = sanitize_hex_color( $value );
					break;
				}
			}

			return $defaults;
		}

		private function maybe_migrate_single_legacy_faq_group( $post_id ) {
			$post_id = absint( $post_id );
			if ( ! $post_id || 'faq_group' !== get_post_type( $post_id ) ) {
				return;
			}

			$legacy_faqs = get_post_meta( $post_id, 'fgp_faqs', true );
			$new_faqs    = get_post_meta( $post_id, 'kpsp_faq_group_items', true );

			if ( empty( $legacy_faqs ) || ! is_array( $legacy_faqs ) ) {
				return;
			}

			if ( empty( $new_faqs ) || ! is_array( $new_faqs ) ) {
				$migrated_items = array();

				foreach ( $legacy_faqs as $faq ) {
					$question = isset( $faq['question'] ) ? sanitize_text_field( $faq['question'] ) : '';
					$answer   = isset( $faq['answer'] ) ? wp_kses_post( $faq['answer'] ) : '';

					if ( '' !== $question && '' !== trim( wp_strip_all_tags( $answer ) ) ) {
						$migrated_items[] = array(
							'question' => $question,
							'answer'   => $answer,
						);
					}
				}

				if ( ! empty( $migrated_items ) ) {
					update_post_meta( $post_id, 'kpsp_faq_group_items', $migrated_items );
				}
			}

			$this->migrate_legacy_meta_value( $post_id, 'fgp_title_color', 'kpsp_faq_title_color', '#000000' );
			$this->migrate_legacy_meta_value( $post_id, 'fgp_answer_color', 'kpsp_faq_answer_color', '#333333' );
			$this->migrate_legacy_meta_value( $post_id, 'fgp_background_color', 'kpsp_faq_background', '#ffffff' );
			$this->migrate_legacy_meta_value( $post_id, 'fgp_button_color', 'kpsp_faq_accent', '#0073aa' );
			$this->migrate_legacy_meta_value( $post_id, 'fgp_title_size', 'kpsp_faq_title_size', '18px' );
			$this->migrate_legacy_meta_value( $post_id, 'fgp_answer_size', 'kpsp_faq_answer_size', '14px' );

			if ( '' === (string) get_post_meta( $post_id, 'kpsp_faq_layout_style', true ) ) {
				update_post_meta( $post_id, 'kpsp_faq_layout_style', 'boxed' );
			}

			if ( '' === (string) get_post_meta( $post_id, 'kpsp_faq_color_mode', true ) ) {
				update_post_meta( $post_id, 'kpsp_faq_color_mode', 'manual' );
			}

			if ( '' === (string) get_post_meta( $post_id, 'kpsp_faq_read_more_after', true ) ) {
				update_post_meta( $post_id, 'kpsp_faq_read_more_after', 4 );
			}

			if ( '' === (string) get_post_meta( $post_id, 'kpsp_faq_output_schema', true ) ) {
				update_post_meta( $post_id, 'kpsp_faq_output_schema', '1' );
			}
		}

		private function migrate_legacy_meta_value( $post_id, $old_key, $new_key, $default = '' ) {
			$current_value = get_post_meta( $post_id, $new_key, true );
			if ( '' !== (string) $current_value && null !== $current_value ) {
				return;
			}

			$legacy_value = get_post_meta( $post_id, $old_key, true );
			if ( '' === (string) $legacy_value || null === $legacy_value ) {
				$legacy_value = $default;
			}

			update_post_meta( $post_id, $new_key, $legacy_value );
		}

		private function get_global_faq_style() {
			$settings = get_option( 'kpsp_pro_settings', array() );
			$settings = is_array( $settings ) ? $settings : array();

			return array(
				'title_color'     => ! empty( $settings['faq_title_color'] ) && sanitize_hex_color( $settings['faq_title_color'] ) ? sanitize_hex_color( $settings['faq_title_color'] ) : '#0d2344',
				'answer_color'    => ! empty( $settings['faq_answer_color'] ) && sanitize_hex_color( $settings['faq_answer_color'] ) ? sanitize_hex_color( $settings['faq_answer_color'] ) : '#4b5563',
				'background'      => ! empty( $settings['faq_background'] ) && sanitize_hex_color( $settings['faq_background'] ) ? sanitize_hex_color( $settings['faq_background'] ) : '#ffffff',
				'accent_color'    => ! empty( $settings['faq_accent_color'] ) && sanitize_hex_color( $settings['faq_accent_color'] ) ? sanitize_hex_color( $settings['faq_accent_color'] ) : '#1967d2',
				'title_size'      => ! empty( $settings['faq_title_size'] ) ? sanitize_text_field( $settings['faq_title_size'] ) : '18px',
				'answer_size'     => ! empty( $settings['faq_answer_size'] ) ? sanitize_text_field( $settings['faq_answer_size'] ) : '15px',
				'read_more_after' => ! empty( $settings['faq_read_more_after'] ) ? max( 1, absint( $settings['faq_read_more_after'] ) ) : 4,
			);
		}
	}

	KPSP_FAQ_Display::boot();
}

