<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'KPSP_Video_Manager' ) ) {
	class KPSP_Video_Manager {
		const POST_TYPE = 'kpsp_video';
		const REWRITE_VERSION_OPTION = 'kpsp_video_rewrite_version';

		/**
		 * @var KPSP_Video_Manager|null
		 */
		private static $instance = null;

		public static function boot() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		public static function activate() {
			$instance = self::boot();
			$instance->register_post_type();
			$instance->register_rewrite_rules();
			flush_rewrite_rules();
			update_option( self::REWRITE_VERSION_OPTION, defined( 'KPSP_VERSION' ) ? (string) KPSP_VERSION : '1', false );
		}

		public static function deactivate() {
			flush_rewrite_rules();
			delete_option( self::REWRITE_VERSION_OPTION );
		}

		private function __construct() {
			add_action( 'init', array( $this, 'register_post_type' ) );
			add_action( 'init', array( $this, 'register_rewrite_rules' ) );
			add_action( 'init', array( $this, 'maybe_refresh_rewrite_rules' ), 20 );
			add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
			add_filter( 'wp_insert_post_empty_content', array( $this, 'allow_custom_video_publish' ), 10, 2 );
			add_filter( 'wp_insert_post_data', array( $this, 'filter_insert_post_data' ), 10, 2 );
			add_filter( 'use_block_editor_for_post_type', array( $this, 'disable_block_editor' ), 10, 2 );
			add_action( 'parse_request', array( $this, 'maybe_render_video_sitemap' ), 0 );
			add_filter( 'single_template', array( $this, 'load_single_template' ) );
			add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
			add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_metabox' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
			add_action( 'admin_head', array( $this, 'print_admin_hiding_css' ) );
			add_action( 'wp_ajax_kpsp_detect_video_metadata', array( $this, 'ajax_detect_metadata' ) );
			add_action( 'wp_head', array( $this, 'output_video_schema' ), 40 );
			add_filter( 'rank_math/json_ld', array( $this, 'inject_rank_math_schema' ), 20, 2 );
			add_filter( 'wpseo_sitemap_index', array( $this, 'add_yoast_sitemap_link' ) );
		}

		public function register_post_type() {
			register_post_type(
				self::POST_TYPE,
				array(
					'labels'              => array(
						'name'               => __( 'Videos', 'firetap-knowledge-panel-schema' ),
						'singular_name'      => __( 'Video', 'firetap-knowledge-panel-schema' ),
						'add_new'            => __( 'Add Video', 'firetap-knowledge-panel-schema' ),
						'add_new_item'       => __( 'Add New Video', 'firetap-knowledge-panel-schema' ),
						'edit_item'          => __( 'Edit Video', 'firetap-knowledge-panel-schema' ),
						'new_item'           => __( 'New Video', 'firetap-knowledge-panel-schema' ),
						'view_item'          => __( 'View Video', 'firetap-knowledge-panel-schema' ),
						'search_items'       => __( 'Search Videos', 'firetap-knowledge-panel-schema' ),
						'not_found'          => __( 'No videos found.', 'firetap-knowledge-panel-schema' ),
						'not_found_in_trash' => __( 'No videos found in Trash.', 'firetap-knowledge-panel-schema' ),
						'menu_name'          => __( 'Videos', 'firetap-knowledge-panel-schema' ),
					),
					'public'              => true,
					'publicly_queryable'  => true,
					'show_ui'             => true,
					'show_in_menu'        => true,
					'show_in_rest'        => true,
					'has_archive'         => true,
					'rewrite'             => array(
						'slug'       => 'videos',
						'with_front' => false,
					),
					'menu_icon'           => 'dashicons-video-alt3',
					'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
					'exclude_from_search' => false,
					'capability_type'     => 'post',
				)
			);
		}

		public function disable_block_editor( $use_block_editor, $post_type ) {
			if ( self::POST_TYPE === $post_type ) {
				return false;
			}

			return $use_block_editor;
		}

		public function register_rewrite_rules() {
			add_rewrite_rule( '^video-sitemap\.xml$', 'index.php?kpsp_video_sitemap=1', 'top' );
		}

		public function register_query_vars( $vars ) {
			$vars[] = 'kpsp_video_sitemap';
			return $vars;
		}

		public function maybe_refresh_rewrite_rules() {
			$stored_version = (string) get_option( self::REWRITE_VERSION_OPTION, '' );
			$current_version = defined( 'KPSP_VERSION' ) ? (string) KPSP_VERSION : '1';
			$rules = get_option( 'rewrite_rules', array() );
			$has_video_sitemap_rule = is_array( $rules ) && array_key_exists( '^video-sitemap\\.xml$', $rules );

			if ( $has_video_sitemap_rule && $stored_version === $current_version ) {
				return;
			}

			$this->register_post_type();
			$this->register_rewrite_rules();
			flush_rewrite_rules( false );
			update_option( self::REWRITE_VERSION_OPTION, $current_version, false );
		}

		public function add_metaboxes() {
			add_meta_box(
				'kpsp_video_details',
				__( 'Video Details', 'firetap-knowledge-panel-schema' ),
				array( $this, 'render_details_metabox' ),
				self::POST_TYPE,
				'normal',
				'high'
			);

			add_meta_box(
				'kpsp_video_layout',
				__( 'Video Layout Templates', 'firetap-knowledge-panel-schema' ),
				array( $this, 'render_layout_metabox' ),
				self::POST_TYPE,
				'normal',
				'default'
			);

			add_meta_box(
				'kpsp_video_style',
				__( 'Video Branding And Style', 'firetap-knowledge-panel-schema' ),
				array( $this, 'render_style_metabox' ),
				self::POST_TYPE,
				'normal',
				'default'
			);

			add_meta_box(
				'kpsp_video_faqs',
				__( 'Video FAQs', 'firetap-knowledge-panel-schema' ),
				array( $this, 'render_faq_metabox' ),
				self::POST_TYPE,
				'normal',
				'default'
			);
		}

		public function enqueue_admin_assets( $hook ) {
			if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
				return;
			}

			$screen = get_current_screen();
			if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
				return;
			}

			wp_enqueue_media();
			wp_enqueue_script( 'jquery' );
			wp_enqueue_editor();
		}

		public function print_admin_hiding_css() {
			$screen = get_current_screen();
			if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
				return;
			}
			?>
			<style>
				#titlediv,
				#postdivrich,
				#postexcerpt,
				.editor-post-excerpt,
				.editor-post-featured-image,
				.components-panel__body[data-panel-name="featured-image"],
				.components-panel__body[data-panel-name="post-excerpt"] {
					display: none !important;
				}
			</style>
			<?php
		}

		public function render_details_metabox( $post ) {
			wp_nonce_field( 'kpsp_save_video_details', 'kpsp_video_details_nonce' );

			$video_url    = get_post_meta( $post->ID, '_kpsp_video_url', true );
			$upload_date  = get_post_meta( $post->ID, '_kpsp_video_upload_date', true );
			$duration     = get_post_meta( $post->ID, '_kpsp_video_duration', true );
			$thumbnail    = get_post_meta( $post->ID, '_kpsp_video_thumbnail_url', true );
			$description  = get_post_meta( $post->ID, '_kpsp_video_description', true );
			$transcript   = get_post_meta( $post->ID, '_kpsp_video_transcript', true );
			$content_url  = get_post_meta( $post->ID, '_kpsp_video_content_url', true );
			$embed_url    = get_post_meta( $post->ID, '_kpsp_video_embed_url', true );
			$disable_auto = get_post_meta( $post->ID, '_kpsp_video_disable_auto_schema', true );
			$video_title  = get_the_title( $post );
			if ( 'auto-draft' === $post->post_status || 'Auto Draft' === $video_title ) {
				$video_title = '';
			}
			if ( ! $embed_url && $video_url ) {
				$embed_url = $this->convert_to_embed_url( $video_url );
			}
			if ( ! $content_url && $this->is_direct_video_url( $video_url ) ) {
				$content_url = $video_url;
			}
			?>
			<style>
				.kpsp-video-meta{border:1px solid #dbe3f0;border-radius:20px;overflow:hidden;background:#fff}.kpsp-video-meta__hero{padding:20px 24px;background:linear-gradient(180deg,#f8fbff,#eef5ff);border-bottom:1px solid #dde7f3}.kpsp-video-meta__hero h2{margin:0 0 4px;font-size:22px}.kpsp-video-meta__hero p{margin:0;color:#5f6b7a}.kpsp-video-meta__body{display:grid;grid-template-columns:1.25fr .9fr;gap:24px;padding:24px}.kpsp-video-card{border:1px solid #e5e7eb;border-radius:18px;padding:18px;background:#fff}.kpsp-video-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.kpsp-video-card label{display:block;font-weight:600;margin-bottom:6px}.kpsp-video-card input[type="text"],.kpsp-video-card input[type="url"],.kpsp-video-card input[type="date"],.kpsp-video-card textarea{width:100%}.kpsp-video-helper{margin-top:6px;color:#6b7280}.kpsp-video-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px}.kpsp-video-preview{aspect-ratio:16 / 9;background:#0d2344;border-radius:18px;overflow:hidden;display:flex;align-items:center;justify-content:center}.kpsp-video-preview iframe{width:100%;height:100%;border:0}.kpsp-video-preview__empty{color:#cbd5e1;padding:16px;text-align:center}.kpsp-video-thumb-preview{margin-top:12px;max-width:100%;border-radius:14px;border:1px solid #e5e7eb}.kpsp-video-transcript{min-height:220px}.kpsp-video-status{margin-top:10px;padding:10px 12px;border-radius:12px;background:#eff6ff;color:#1967d2;display:none}@media (max-width:1100px){.kpsp-video-meta__body{grid-template-columns:1fr}.kpsp-video-grid{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-video-meta"><div class="kpsp-video-meta__hero"><h2><?php esc_html_e( 'Video Indexing', 'firetap-knowledge-panel-schema' ); ?></h2><p><?php esc_html_e( 'Create video pages with schema, transcript support, and a Google-friendly video sitemap.', 'firetap-knowledge-panel-schema' ); ?></p></div><div class="kpsp-video-meta__body"><div class="kpsp-video-card"><input type="hidden" id="kpsp_hidden_post_title" name="post_title" value="<?php echo esc_attr( $video_title ); ?>" /><input type="hidden" id="kpsp_hidden_post_excerpt" name="excerpt" value="<?php echo esc_attr( wp_trim_words( wp_strip_all_tags( $description ), 45 ) ); ?>" /><div class="kpsp-video-grid"><div style="grid-column:1 / -1;"><label for="kpsp_video_page_title"><?php esc_html_e( 'Video Page Title', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" id="kpsp_video_page_title" name="kpsp_video_page_title" value="<?php echo esc_attr( $video_title ); ?>" placeholder="<?php esc_attr_e( 'Enter the video page title', 'firetap-knowledge-panel-schema' ); ?>" /></div><div style="grid-column:1 / -1;"><label for="kpsp_video_url"><?php esc_html_e( 'Video URL', 'firetap-knowledge-panel-schema' ); ?></label><input type="url" id="kpsp_video_url" name="kpsp_video_url" value="<?php echo esc_attr( $video_url ); ?>" placeholder="https://www.youtube.com/watch?v=..." /><p class="kpsp-video-helper"><?php esc_html_e( 'Supports YouTube, Vimeo, Loom, Wistia, Dailymotion, TikTok, Facebook video links, direct MP4 files, and generic oEmbed-compatible video URLs. The detect button will try to pull thumbnail, description, date, duration, and captions where available.', 'firetap-knowledge-panel-schema' ); ?></p></div><div><label for="kpsp_video_upload_date"><?php esc_html_e( 'Upload Date', 'firetap-knowledge-panel-schema' ); ?></label><input type="date" id="kpsp_video_upload_date" name="kpsp_video_upload_date" value="<?php echo esc_attr( $upload_date ); ?>" /></div><div><label for="kpsp_video_duration"><?php esc_html_e( 'Duration (ISO 8601)', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" id="kpsp_video_duration" name="kpsp_video_duration" value="<?php echo esc_attr( $duration ); ?>" placeholder="PT2M30S" /></div><div style="grid-column:1 / -1;"><label for="kpsp_video_thumbnail_url"><?php esc_html_e( 'Thumbnail URL', 'firetap-knowledge-panel-schema' ); ?></label><input type="url" id="kpsp_video_thumbnail_url" name="kpsp_video_thumbnail_url" value="<?php echo esc_attr( $thumbnail ); ?>" /><div class="kpsp-video-actions"><button type="button" class="button" id="kpsp-video-upload-thumb"><?php esc_html_e( 'Choose Image', 'firetap-knowledge-panel-schema' ); ?></button><button type="button" class="button button-primary" id="kpsp-video-detect"><?php esc_html_e( 'Detect Metadata', 'firetap-knowledge-panel-schema' ); ?></button></div><div class="kpsp-video-status" id="kpsp-video-status"></div><?php if ( $thumbnail ) : ?><img class="kpsp-video-thumb-preview" id="kpsp-video-thumb-preview" src="<?php echo esc_url( $thumbnail ); ?>" alt="" /><?php else : ?><img class="kpsp-video-thumb-preview" id="kpsp-video-thumb-preview" src="" alt="" style="display:none;" /><?php endif; ?></div><div style="grid-column:1 / -1;"><label for="kpsp_video_description"><?php esc_html_e( 'Description', 'firetap-knowledge-panel-schema' ); ?></label><?php wp_editor( $description, 'kpsp_video_description', array( 'textarea_name' => 'kpsp_video_description', 'textarea_rows' => 6, 'media_buttons' => false, 'teeny' => true, 'quicktags' => true ) ); ?><p class="kpsp-video-helper"><?php esc_html_e( 'Use the Visual or Text tab to add links, formatting, and simple HTML to the video description.', 'firetap-knowledge-panel-schema' ); ?></p></div><div style="grid-column:1 / -1;"><label for="kpsp_video_transcript"><?php esc_html_e( 'Transcript', 'firetap-knowledge-panel-schema' ); ?></label><?php wp_editor( $transcript, 'kpsp_video_transcript', array( 'textarea_name' => 'kpsp_video_transcript', 'textarea_rows' => 12, 'media_buttons' => false, 'teeny' => false, 'quicktags' => true ) ); ?><p class="kpsp-video-helper"><?php esc_html_e( 'Use the Visual or Code tab to add links, formatting, and HTML to the transcript.', 'firetap-knowledge-panel-schema' ); ?></p></div><div><label for="kpsp_video_content_url"><?php esc_html_e( 'Content URL', 'firetap-knowledge-panel-schema' ); ?></label><input type="url" id="kpsp_video_content_url" name="kpsp_video_content_url" value="<?php echo esc_attr( $content_url ); ?>" /></div><div><label for="kpsp_video_embed_url"><?php esc_html_e( 'Embed URL', 'firetap-knowledge-panel-schema' ); ?></label><input type="url" id="kpsp_video_embed_url" name="kpsp_video_embed_url" value="<?php echo esc_attr( $embed_url ); ?>" /></div><div style="grid-column:1 / -1;"><label><input type="checkbox" name="kpsp_video_disable_auto_schema" value="1" <?php checked( $disable_auto, '1' ); ?> /> <?php esc_html_e( 'Disable automatic VideoObject output for this video', 'firetap-knowledge-panel-schema' ); ?></label></div></div></div><div class="kpsp-video-card"><h3 style="margin-top:0;"><?php esc_html_e( 'Page Preview', 'firetap-knowledge-panel-schema' ); ?></h3><div class="kpsp-video-preview" id="kpsp-video-preview"><?php if ( $embed_url ) : ?><iframe src="<?php echo esc_url( $embed_url ); ?>" allowfullscreen loading="lazy"></iframe><?php elseif ( $content_url && $this->is_direct_video_url( $content_url ) ) : ?><video controls preload="metadata" style="width:100%;height:100%;display:block;" src="<?php echo esc_url( $content_url ); ?>"></video><?php else : ?><div class="kpsp-video-preview__empty"><?php esc_html_e( 'Paste a supported video URL or direct embed URL to generate the preview.', 'firetap-knowledge-panel-schema' ); ?></div><?php endif; ?></div><p class="kpsp-video-helper"><?php esc_html_e( 'Single video pages are available under /videos/ and are included in /video-sitemap.xml.', 'firetap-knowledge-panel-schema' ); ?></p></div></div></div>
			<script>
			jQuery(function($){var mediaFrame,statusBox=$('#kpsp-video-status'),thumbField=$('#kpsp_video_thumbnail_url'),embedField=$('#kpsp_video_embed_url'),contentField=$('#kpsp_video_content_url'),previewBox=$('#kpsp-video-preview'),titleField=$('#kpsp_video_page_title'),descriptionField=$('#kpsp_video_description'),transcriptField=$('#kpsp_video_transcript'),hiddenTitle=$('#kpsp_hidden_post_title'),hiddenExcerpt=$('#kpsp_hidden_post_excerpt');function getEditorValue(){if(typeof tinyMCE!=='undefined'&&tinyMCE.get('kpsp_video_description')){tinyMCE.triggerSave();}return $.trim(descriptionField.val());}function getTranscriptValue(){if(typeof tinyMCE!=='undefined'&&tinyMCE.get('kpsp_video_transcript')){tinyMCE.triggerSave();}return $.trim(transcriptField.val());}function setEditorValue(value){descriptionField.val(value);if(typeof tinyMCE!=='undefined'&&tinyMCE.get('kpsp_video_description')){tinyMCE.get('kpsp_video_description').setContent(value);}if(typeof QTags!=='undefined'&&QTags.instances&&QTags.instances.kpsp_video_description){QTags.instances.kpsp_video_description.canvas.value=value;}}function setTranscriptValue(value){transcriptField.val(value);if(typeof tinyMCE!=='undefined'&&tinyMCE.get('kpsp_video_transcript')){tinyMCE.get('kpsp_video_transcript').setContent(value);}if(typeof QTags!=='undefined'&&QTags.instances&&QTags.instances.kpsp_video_transcript){QTags.instances.kpsp_video_transcript.canvas.value=value;}}function syncCoreFields(){hiddenTitle.val($.trim(titleField.val()));hiddenExcerpt.val($.trim($('<div>').html(getEditorValue()).text()));}function showStatus(message,error){statusBox.text(message).css({display:'block',background:error?'#fff1f2':'#eff6ff',color:error?'#b91c1c':'#1967d2'});}function setThumb(url){var preview=$('#kpsp-video-thumb-preview');thumbField.val(url);if(url){preview.attr('src',url).show();}}function isDirectVideo(url){return /\.(mp4|m4v|webm|ogg|ogv)(\?.*)?$/i.test(url||'');}function renderPreview(url){if(!url){previewBox.html('<div class="kpsp-video-preview__empty"><?php echo esc_js( __( 'Paste a supported video URL or direct embed URL to generate the preview.', 'firetap-knowledge-panel-schema' ) ); ?></div>');return;}if(isDirectVideo(url)){previewBox.html('<video controls preload=\"metadata\" style=\"width:100%;height:100%;display:block;\" src=\"'+url+'\"></video>');return;}previewBox.html('<iframe src="'+url+'" allowfullscreen loading="lazy"></iframe>');}function showFallbackNotice(){if(embedField.val()){renderPreview(embedField.val());showStatus('<?php echo esc_js( __( 'Preview loaded. Add description, thumbnail, date, and transcript manually if they are not available automatically.', 'firetap-knowledge-panel-schema' ) ); ?>',false);return true;}if(contentField.val()&&isDirectVideo(contentField.val())){renderPreview(contentField.val());showStatus('<?php echo esc_js( __( 'Hosted video preview loaded. Add the remaining fields manually if they are not available automatically.', 'firetap-knowledge-panel-schema' ) ); ?>',false);return true;}return false;}titleField.on('input change',syncCoreFields);descriptionField.on('input change',syncCoreFields);$(document).on('tinymce-editor-init',function(event,editor){if(editor&&editor.id==='kpsp_video_description'){editor.on('keyup change NodeChange SetContent',syncCoreFields);}});$('#publish,#save-post').on('click',function(){syncCoreFields();if(typeof tinyMCE!=='undefined'){tinyMCE.triggerSave();}});$('#post').on('submit',function(){syncCoreFields();if(typeof tinyMCE!=='undefined'){tinyMCE.triggerSave();}});syncCoreFields();$('#kpsp-video-upload-thumb').on('click',function(e){e.preventDefault();if(mediaFrame){mediaFrame.open();return;}mediaFrame=wp.media({title:'<?php echo esc_js( __( 'Choose Thumbnail', 'firetap-knowledge-panel-schema' ) ); ?>',button:{text:'<?php echo esc_js( __( 'Use Thumbnail', 'firetap-knowledge-panel-schema' ) ); ?>'},multiple:false});mediaFrame.on('select',function(){var attachment=mediaFrame.state().get('selection').first().toJSON();setThumb(attachment.url||'');});mediaFrame.open();});$('#kpsp_video_url').on('change',function(){if(!embedField.val()&&!contentField.val()){$.post(ajaxurl,{action:'kpsp_detect_video_metadata',nonce:'<?php echo esc_js( wp_create_nonce( 'kpsp_detect_video_metadata' ) ); ?>',video_url:$(this).val(),preview_only:1},function(response){if(response&&response.success){if(response.data.embed_url){embedField.val(response.data.embed_url);renderPreview(response.data.embed_url);}else if(response.data.content_url){contentField.val(response.data.content_url);renderPreview(response.data.content_url);}}});}});embedField.on('change',function(){renderPreview($(this).val());});contentField.on('change',function(){if(!embedField.val()&&$(this).val()){renderPreview($(this).val());}});$('#kpsp-video-detect').on('click',function(e){e.preventDefault();var videoUrl=$('#kpsp_video_url').val();if(!videoUrl){showStatus('<?php echo esc_js( __( 'Add a video URL first.', 'firetap-knowledge-panel-schema' ) ); ?>',true);return;}showStatus('<?php echo esc_js( __( 'Checking the video source and pulling metadata...', 'firetap-knowledge-panel-schema' ) ); ?>',false);$.post(ajaxurl,{action:'kpsp_detect_video_metadata',nonce:'<?php echo esc_js( wp_create_nonce( 'kpsp_detect_video_metadata' ) ); ?>',video_url:videoUrl}).done(function(response){if(!response||!response.success){if(showFallbackNotice()){return;}showStatus((response&&response.data&&response.data.message)?response.data.message:'<?php echo esc_js( __( 'Could not detect metadata for this video.', 'firetap-knowledge-panel-schema' ) ); ?>',true);return;}var data=response.data||{};if(data.thumbnail_url){setThumb(data.thumbnail_url);}if(data.description&&!getEditorValue()){setEditorValue(data.description);syncCoreFields();}if(data.upload_date){$('#kpsp_video_upload_date').val(data.upload_date);}if(data.duration){$('#kpsp_video_duration').val(data.duration);}if(data.embed_url){embedField.val(data.embed_url);renderPreview(data.embed_url);}else if(data.content_url){contentField.val(data.content_url);renderPreview(data.content_url);}if(data.transcript&&!getTranscriptValue()){setTranscriptValue(data.transcript);}showStatus('<?php echo esc_js( __( 'Metadata loaded. Review the fields and save the video page.', 'firetap-knowledge-panel-schema' ) ); ?>',false);}).fail(function(){if(showFallbackNotice()){return;}showStatus('<?php echo esc_js( __( 'Metadata request failed. The server could not reach the video source.', 'firetap-knowledge-panel-schema' ) ); ?>',true);});});});
			</script>
			<?php
		}

		public function render_layout_metabox( $post ) {
			$presets              = $this->get_video_layout_presets();
			$options              = $this->get_video_layout_position_options();
			$selected_template    = $this->sanitize_video_layout_template( get_post_meta( $post->ID, '_kpsp_video_layout_template', true ) );
			$title_position       = $this->sanitize_video_layout_position( get_post_meta( $post->ID, '_kpsp_video_layout_title_position', true ), 'title_position' );
			$description_position = $this->sanitize_video_layout_position( get_post_meta( $post->ID, '_kpsp_video_layout_description_position', true ), 'description_position' );
			$transcript_position  = $this->sanitize_video_layout_position( get_post_meta( $post->ID, '_kpsp_video_layout_transcript_position', true ), 'transcript_position' );
			$faq_position         = $this->sanitize_video_layout_position( get_post_meta( $post->ID, '_kpsp_video_layout_faq_position', true ), 'faq_position' );
			?>
			<style>
				.kpsp-layout-studio{border:1px solid #dbe3f0;border-radius:24px;background:linear-gradient(180deg,#fff,#f8fbff);padding:22px;box-shadow:0 18px 48px rgba(15,23,42,.05)}
				.kpsp-layout-studio__hero{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap}
				.kpsp-layout-studio__hero h3{margin:0 0 6px;font-size:20px}
				.kpsp-layout-studio__hero p{margin:0;color:#64748b;max-width:760px}
				.kpsp-layout-chip{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;background:#eaf2ff;border:1px solid #d8e5ff;color:#1d4ed8;font-weight:700;font-size:12px}
				.kpsp-layout-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:18px}
				.kpsp-layout-option{position:relative;display:block;border:1px solid #d7dfeb;border-radius:18px;background:#fff;padding:14px;cursor:pointer;transition:all .18s ease}
				.kpsp-layout-option:hover{transform:translateY(-1px);border-color:#8fb3ff;box-shadow:0 14px 30px rgba(37,99,235,.12)}
				.kpsp-layout-option input{position:absolute;opacity:0;pointer-events:none}
				.kpsp-layout-option.is-selected{border-color:#2563eb;background:linear-gradient(180deg,#eff6ff,#fff);box-shadow:0 16px 32px rgba(37,99,235,.14)}
				.kpsp-layout-option__title{font-size:15px;font-weight:700;color:#0f172a}
				.kpsp-layout-option__desc{margin-top:6px;color:#64748b;font-size:12px;line-height:1.45}
				.kpsp-layout-option__preview{display:grid;grid-template-columns:1.35fr .8fr;gap:8px;margin-top:14px;padding:12px;border-radius:14px;background:#edf4ff}
				.kpsp-layout-stage{display:grid;gap:6px}
				.kpsp-layout-stage span{display:block;border-radius:10px;min-height:18px;background:#bfdbfe}
				.kpsp-layout-stage .player{min-height:76px;background:linear-gradient(135deg,#0f172a,#2563eb)}
				.kpsp-layout-stage .title{background:#93c5fd}
				.kpsp-layout-stage .desc{background:#cfe3ff;min-height:30px}
				.kpsp-layout-stage .transcript{background:#dbeafe;min-height:42px}
				.kpsp-layout-stage .thumb{background:#cbd5e1;min-height:76px}
				.kpsp-layout-stage .wide{grid-column:1/-1}
				.kpsp-layout-builder{margin-top:18px;padding:18px;border-radius:18px;background:#fff;border:1px solid #dce6f7}
				.kpsp-layout-builder[hidden]{display:none!important}
				.kpsp-layout-builder__grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
				.kpsp-layout-builder label{display:block;font-weight:600;margin-bottom:6px}
				.kpsp-layout-builder select{width:100%;max-width:100%}
				@media (max-width:1100px){.kpsp-layout-grid,.kpsp-layout-builder__grid{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-layout-studio">
				<div class="kpsp-layout-studio__hero">
					<div>
						<h3><?php esc_html_e( 'Choose a Modern Video Template', 'firetap-knowledge-panel-schema' ); ?></h3>
						<p><?php esc_html_e( 'Pick one of the ready-made templates below, or use Custom Builder to control where the title, description, and transcript appear on the page.', 'firetap-knowledge-panel-schema' ); ?></p>
					</div>
					<span class="kpsp-layout-chip"><?php esc_html_e( '8 templates + custom builder', 'firetap-knowledge-panel-schema' ); ?></span>
				</div>
				<div class="kpsp-layout-grid" id="kpsp-layout-grid">
					<?php foreach ( $presets as $key => $preset ) : ?>
						<label class="kpsp-layout-option<?php echo $selected_template === $key ? ' is-selected' : ''; ?>" data-kpsp-layout-option="<?php echo esc_attr( $key ); ?>">
							<input type="radio" name="kpsp_video_layout_template" value="<?php echo esc_attr( $key ); ?>" <?php checked( $selected_template, $key ); ?> />
							<div class="kpsp-layout-option__title"><?php echo esc_html( $preset['label'] ); ?></div>
							<div class="kpsp-layout-option__desc"><?php echo esc_html( $preset['description'] ); ?></div>
							<div class="kpsp-layout-option__preview">
								<div class="kpsp-layout-stage">
									<?php if ( 'hero_above' === $preset['title_position'] ) : ?>
										<span class="title wide"></span>
									<?php endif; ?>
									<span class="player wide"></span>
									<?php if ( in_array( $preset['title_position'], array( 'below_player', 'body_top' ), true ) ) : ?>
										<span class="title wide"></span>
									<?php endif; ?>
									<?php if ( in_array( $preset['description_position'], array( 'below_player', 'summary_block', 'body_top', 'body_bottom' ), true ) ) : ?>
										<span class="desc wide"></span>
									<?php endif; ?>
									<?php if ( in_array( $preset['transcript_position'], array( 'below_description', 'below_content', 'accordion' ), true ) ) : ?>
										<span class="transcript wide"></span>
									<?php endif; ?>
								</div>
								<div class="kpsp-layout-stage">
									<?php if ( ! empty( $preset['show_thumbnail'] ) ) : ?>
										<span class="thumb"></span>
									<?php endif; ?>
									<?php if ( 'hero_overlay' === $preset['title_position'] || 'hero_side' === $preset['title_position'] ) : ?>
										<span class="title"></span>
									<?php endif; ?>
									<?php if ( 'hero_side' === $preset['description_position'] ) : ?>
										<span class="desc"></span>
									<?php endif; ?>
									<?php if ( 'sidebar' === $preset['transcript_position'] ) : ?>
										<span class="transcript"></span>
									<?php endif; ?>
								</div>
							</div>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="kpsp-layout-builder" id="kpsp-layout-builder" <?php echo 'custom' === $selected_template ? '' : 'hidden'; ?>>
					<div class="kpsp-layout-builder__grid">
						<div>
							<label for="kpsp_video_layout_title_position"><?php esc_html_e( 'Title Position', 'firetap-knowledge-panel-schema' ); ?></label>
							<select id="kpsp_video_layout_title_position" name="kpsp_video_layout_title_position">
								<?php foreach ( $options['title_position'] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $title_position, $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div>
							<label for="kpsp_video_layout_description_position"><?php esc_html_e( 'Description Position', 'firetap-knowledge-panel-schema' ); ?></label>
							<select id="kpsp_video_layout_description_position" name="kpsp_video_layout_description_position">
								<?php foreach ( $options['description_position'] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $description_position, $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div>
							<label for="kpsp_video_layout_transcript_position"><?php esc_html_e( 'Transcript Position', 'firetap-knowledge-panel-schema' ); ?></label>
							<select id="kpsp_video_layout_transcript_position" name="kpsp_video_layout_transcript_position">
								<?php foreach ( $options['transcript_position'] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $transcript_position, $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div>
							<label for="kpsp_video_layout_faq_position"><?php esc_html_e( 'FAQ Position', 'firetap-knowledge-panel-schema' ); ?></label>
							<select id="kpsp_video_layout_faq_position" name="kpsp_video_layout_faq_position">
								<?php foreach ( $options['faq_position'] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $faq_position, $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
				</div>
			</div>
			<script>
			jQuery(function($){function syncLayoutChoice(){var selected=$('input[name="kpsp_video_layout_template"]:checked').val();$('[data-kpsp-layout-option]').removeClass('is-selected');$('input[name="kpsp_video_layout_template"]:checked').closest('[data-kpsp-layout-option]').addClass('is-selected');$('#kpsp-layout-builder').prop('hidden',selected!=='custom');}syncLayoutChoice();$('input[name="kpsp_video_layout_template"]').on('change',syncLayoutChoice);});
			</script>
			<?php
		}

		public function render_faq_metabox( $post ) {
			$faqs = get_post_meta( $post->ID, '_kpsp_video_faq_items', true );
			$faqs = is_array( $faqs ) ? $faqs : array();
			$faq_shortcode = get_post_meta( $post->ID, '_kpsp_video_faq_shortcode', true );
			?>
			<style>
				.kpsp-video-faqs{border:1px solid #dbe3f0;border-radius:24px;background:linear-gradient(180deg,#fff,#f8fbff);padding:22px;box-shadow:0 18px 48px rgba(15,23,42,.05)}
				.kpsp-video-faqs__hero h3{margin:0 0 6px;font-size:20px}
				.kpsp-video-faqs__hero p{margin:0;color:#64748b}
				.kpsp-video-faq-list{display:grid;gap:14px;margin-top:18px}
				.kpsp-video-faq-item{border:1px solid #dbe3f0;border-radius:18px;padding:18px;background:#f8fbff}
				.kpsp-video-faq-grid{display:grid;grid-template-columns:220px minmax(0,1fr);gap:18px}
				.kpsp-video-faq-side,.kpsp-video-faq-main{padding:14px;border:1px solid #dbe3f0;border-radius:16px;background:#fff}
				.kpsp-video-faq-main input[type="text"]{width:100%;min-height:46px;font-size:15px;font-weight:600}
				.kpsp-video-faq-main .wp-editor-wrap{margin-top:8px}
				.kpsp-video-faq-main .wp-editor-container{border:1px solid #cbd5e1;border-radius:14px;overflow:hidden}
				.kpsp-video-faq-main .mce-toolbar-grp,.kpsp-video-faq-main .quicktags-toolbar{border-bottom:1px solid #e2e8f0;background:#f8fafc}
				.kpsp-video-faq-toolbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:14px}
				.kpsp-video-badge{display:inline-flex;padding:7px 12px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:800;border:1px solid #dbeafe}
				@media (max-width:1100px){.kpsp-video-faq-grid{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-video-faqs">
				<div class="kpsp-video-faqs__hero">
					<h3><?php esc_html_e( 'Add FAQs To This Video Page', 'firetap-knowledge-panel-schema' ); ?></h3>
					<p><?php esc_html_e( 'Create a dedicated FAQ section for the video page. Answers support HTML so you can add links and richer formatting.', 'firetap-knowledge-panel-schema' ); ?></p>
					<p class="kpsp-video-helper"><strong><?php esc_html_e( 'FAQ shortcode placement:', 'firetap-knowledge-panel-schema' ); ?></strong> <?php esc_html_e( 'Paste a standard FAQ Group shortcode below and then choose the FAQ position in the Video Layout Templates box.', 'firetap-knowledge-panel-schema' ); ?></p>
					<p><label for="kpsp_video_faq_shortcode"><?php esc_html_e( 'FAQ Shortcode', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" class="widefat" id="kpsp_video_faq_shortcode" name="kpsp_video_faq_shortcode" value="<?php echo esc_attr( $faq_shortcode ); ?>" placeholder='[faq_group id="123"]' /></p>
				</div>
				<div class="kpsp-video-faq-list" id="kpsp-video-faq-list">
					<?php foreach ( $faqs as $index => $faq ) : ?>
						<?php $this->render_video_faq_row( $index, $faq ); ?>
					<?php endforeach; ?>
				</div>
				<div class="kpsp-video-faq-toolbar">
					<button type="button" class="button" id="kpsp-add-video-faq"><?php esc_html_e( 'Add Video FAQ', 'firetap-knowledge-panel-schema' ); ?></button>
					<span class="kpsp-video-badge"><?php esc_html_e( 'Answers support links and HTML', 'firetap-knowledge-panel-schema' ); ?></span>
				</div>
			</div>
			<script>
				jQuery(function($){
					var wrapper = $('#kpsp-video-faq-list');
					function initEditor(editorId){
						if(!editorId){return;}
						if(typeof tinyMCE !== 'undefined' && tinyMCE.get(editorId)){return;}
						if(typeof wp !== 'undefined' && wp.editor && wp.editor.initialize){
							wp.editor.initialize(editorId,{tinymce:true,quicktags:true,mediaButtons:false});
						}else if(typeof tinymce !== 'undefined'){
							tinymce.execCommand('mceAddEditor',true,editorId);
						}
						if(typeof quicktags !== 'undefined'){
							quicktags({id:editorId});
						}
					}
					function rowHtml(index){
						var editorId = 'kpsp_video_faq_answer_' + index + '_' + Date.now();
						return '<div class="kpsp-video-faq-item"><div class="kpsp-video-faq-grid"><div class="kpsp-video-faq-side"><strong><?php echo esc_js( __( 'New FAQ', 'firetap-knowledge-panel-schema' ) ); ?></strong><p class="kpsp-video-helper"><?php echo esc_js( __( 'Use HTML-friendly answers so you can add links and richer supporting copy.', 'firetap-knowledge-panel-schema' ) ); ?></p><button type="button" class="button kpsp-remove-video-faq"><?php echo esc_js( __( 'Remove FAQ', 'firetap-knowledge-panel-schema' ) ); ?></button></div><div class="kpsp-video-faq-main"><p><label><?php echo esc_js( __( 'Question', 'firetap-knowledge-panel-schema' ) ); ?></label><input type="text" class="widefat" name="kpsp_video_faq_items[' + index + '][question]"></p><p><label><?php echo esc_js( __( 'Answer', 'firetap-knowledge-panel-schema' ) ); ?></label><textarea id="' + editorId + '" name="kpsp_video_faq_items[' + index + '][answer]"></textarea></p></div></div></div>';
					}
					wrapper.find('textarea[id^="kpsp_video_faq_answer_"]').each(function(){initEditor($(this).attr('id'));});
					$('#kpsp-add-video-faq').on('click', function(e){
						e.preventDefault();
						var index = wrapper.children('.kpsp-video-faq-item').length;
						wrapper.append(rowHtml(index));
						initEditor(wrapper.children('.kpsp-video-faq-item').last().find('textarea').attr('id'));
					});
					$(document).on('click', '.kpsp-remove-video-faq', function(e){
						e.preventDefault();
						$(this).closest('.kpsp-video-faq-item').remove();
					});
				});
			</script>
			<?php
		}

		private function render_video_faq_row( $index, $faq ) {
			$question = isset( $faq['question'] ) ? (string) $faq['question'] : '';
			$answer   = isset( $faq['answer'] ) ? (string) $faq['answer'] : '';
			$editor   = 'kpsp_video_faq_answer_' . (int) $index;
			?>
			<div class="kpsp-video-faq-item">
				<div class="kpsp-video-faq-grid">
					<div class="kpsp-video-faq-side">
						<strong><?php echo esc_html( sprintf( __( 'FAQ #%d', 'firetap-knowledge-panel-schema' ), ( $index + 1 ) ) ); ?></strong>
						<p class="kpsp-video-helper"><?php esc_html_e( 'Use HTML-friendly answers so you can add links and richer supporting copy.', 'firetap-knowledge-panel-schema' ); ?></p>
						<button type="button" class="button kpsp-remove-video-faq"><?php esc_html_e( 'Remove FAQ', 'firetap-knowledge-panel-schema' ); ?></button>
					</div>
					<div class="kpsp-video-faq-main">
						<p><label><?php esc_html_e( 'Question', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" class="widefat" name="kpsp_video_faq_items[<?php echo (int) $index; ?>][question]" value="<?php echo esc_attr( $question ); ?>"></p>
						<p><label><?php esc_html_e( 'Answer', 'firetap-knowledge-panel-schema' ); ?></label>
						<?php
						wp_editor(
							$answer,
							$editor,
							array(
								'textarea_name' => 'kpsp_video_faq_items[' . (int) $index . '][answer]',
								'textarea_rows' => 6,
								'media_buttons' => false,
								'teeny'         => true,
								'quicktags'     => true,
							)
						);
						?>
						</p>
					</div>
				</div>
			</div>
			<?php
		}

		public function render_style_metabox( $post ) {
			$global          = $this->get_global_video_style();
			$style_mode      = $this->sanitize_video_style_mode( get_post_meta( $post->ID, '_kpsp_video_style_mode', true ) );
			$title_color     = get_post_meta( $post->ID, '_kpsp_video_style_title_color', true ) ?: $global['title_color'];
			$title_size      = get_post_meta( $post->ID, '_kpsp_video_style_title_size', true ) ?: $global['title_size'];
			$title_font      = get_post_meta( $post->ID, '_kpsp_video_style_title_font_family', true ) ?: $global['title_font_family'];
			$title_weight    = get_post_meta( $post->ID, '_kpsp_video_style_title_weight', true ) ?: $global['title_weight'];
			$body_color      = get_post_meta( $post->ID, '_kpsp_video_style_body_color', true ) ?: $global['body_color'];
			$body_size       = get_post_meta( $post->ID, '_kpsp_video_style_body_size', true ) ?: $global['body_size'];
			$body_font       = get_post_meta( $post->ID, '_kpsp_video_style_body_font_family', true ) ?: $global['body_font_family'];
			$body_line_height = get_post_meta( $post->ID, '_kpsp_video_style_body_line_height', true ) ?: $global['body_line_height'];
			$accent_color    = get_post_meta( $post->ID, '_kpsp_video_style_accent_color', true ) ?: $global['accent_color'];
			$page_background = get_post_meta( $post->ID, '_kpsp_video_style_page_background', true ) ?: $global['page_background'];
			$panel_bg        = get_post_meta( $post->ID, '_kpsp_video_style_panel_background', true ) ?: $global['panel_background'];
			$meta_bg         = get_post_meta( $post->ID, '_kpsp_video_style_meta_background', true ) ?: $global['meta_background'];
			$border_color    = get_post_meta( $post->ID, '_kpsp_video_style_border_color', true ) ?: $global['border_color'];
			$border_radius   = get_post_meta( $post->ID, '_kpsp_video_style_border_radius', true ) ?: $global['border_radius'];
			$player_radius   = get_post_meta( $post->ID, '_kpsp_video_style_player_radius', true ) ?: $global['player_radius'];
			$panel_shadow    = get_post_meta( $post->ID, '_kpsp_video_style_panel_shadow', true ) ?: $global['panel_shadow'];
			$shell_width     = get_post_meta( $post->ID, '_kpsp_video_style_shell_width', true ) ?: $global['shell_width'];
			$title_gap       = get_post_meta( $post->ID, '_kpsp_video_style_title_gap', true ) ?: $global['title_gap'];
			$section_gap     = get_post_meta( $post->ID, '_kpsp_video_style_section_gap', true ) ?: $global['section_gap'];
			$hero_gap        = get_post_meta( $post->ID, '_kpsp_video_style_hero_gap', true ) ?: $global['hero_gap'];
			$content_gap     = get_post_meta( $post->ID, '_kpsp_video_style_content_gap', true ) ?: $global['content_gap'];
			?>
			<style>
				.kpsp-video-style{border:1px solid #dbe3f0;border-radius:24px;background:linear-gradient(180deg,#fff,#f8fbff);padding:22px;box-shadow:0 18px 48px rgba(15,23,42,.05)}
				.kpsp-video-style__hero h3{margin:0 0 6px;font-size:20px}
				.kpsp-video-style__hero p{margin:0;color:#64748b}
				.kpsp-video-style__grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:18px}
				.kpsp-video-style__grid p{margin:0}
				.kpsp-video-style__grid label{display:block;font-weight:600;margin-bottom:6px}
				.kpsp-video-style__grid input,.kpsp-video-style__grid select{width:100%;max-width:100%}
				.kpsp-video-style__panel{margin-top:16px;padding:18px;border-radius:18px;background:#fff;border:1px solid #dce6f7}
				.kpsp-video-style__panel[hidden]{display:none!important}
				@media (max-width:1100px){.kpsp-video-style__grid{grid-template-columns:1fr}}
			</style>
			<div class="kpsp-video-style">
				<div class="kpsp-video-style__hero">
					<h3><?php esc_html_e( 'Brand This Video Page', 'firetap-knowledge-panel-schema' ); ?></h3>
					<p><?php esc_html_e( 'Inherit the global video branding from plugin settings, or customise this video page with its own branded typography, colours, and panel styling.', 'firetap-knowledge-panel-schema' ); ?></p>
				</div>
				<div class="kpsp-video-style__grid">
					<p><label for="kpsp_video_style_mode"><?php esc_html_e( 'Style Mode', 'firetap-knowledge-panel-schema' ); ?></label>
						<select id="kpsp_video_style_mode" name="kpsp_video_style_mode">
							<option value="global" <?php selected( $style_mode, 'global' ); ?>><?php esc_html_e( 'Use Global Video Branding', 'firetap-knowledge-panel-schema' ); ?></option>
							<option value="custom" <?php selected( $style_mode, 'custom' ); ?>><?php esc_html_e( 'Customise This Video', 'firetap-knowledge-panel-schema' ); ?></option>
						</select>
					</p>
				</div>
				<div class="kpsp-video-style__panel" id="kpsp-video-style-panel" <?php echo 'custom' === $style_mode ? '' : 'hidden'; ?>>
					<div class="kpsp-video-style__grid">
						<p><label><?php esc_html_e( 'Title Color', 'firetap-knowledge-panel-schema' ); ?></label><input type="color" name="kpsp_video_style_title_color" value="<?php echo esc_attr( $title_color ); ?>" /></p>
						<p><label><?php esc_html_e( 'Title Size', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_title_size" value="<?php echo esc_attr( $title_size ); ?>" placeholder="clamp(34px,5vw,68px)" /></p>
						<p><label><?php esc_html_e( 'Title Font Family', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_title_font_family" value="<?php echo esc_attr( $title_font ); ?>" placeholder="Avenir Next, Segoe UI, sans-serif" /></p>
						<p><label><?php esc_html_e( 'Title Weight', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_title_weight" value="<?php echo esc_attr( $title_weight ); ?>" placeholder="800" /></p>
						<p><label><?php esc_html_e( 'Body Text Color', 'firetap-knowledge-panel-schema' ); ?></label><input type="color" name="kpsp_video_style_body_color" value="<?php echo esc_attr( $body_color ); ?>" /></p>
						<p><label><?php esc_html_e( 'Body Text Size', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_body_size" value="<?php echo esc_attr( $body_size ); ?>" placeholder="17px" /></p>
						<p><label><?php esc_html_e( 'Body Font Family', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_body_font_family" value="<?php echo esc_attr( $body_font ); ?>" placeholder="Avenir Next, Segoe UI, sans-serif" /></p>
						<p><label><?php esc_html_e( 'Body Line Height', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_body_line_height" value="<?php echo esc_attr( $body_line_height ); ?>" placeholder="1.8" /></p>
						<p><label><?php esc_html_e( 'Accent Color', 'firetap-knowledge-panel-schema' ); ?></label><input type="color" name="kpsp_video_style_accent_color" value="<?php echo esc_attr( $accent_color ); ?>" /></p>
						<p><label><?php esc_html_e( 'Page Background', 'firetap-knowledge-panel-schema' ); ?></label><input type="color" name="kpsp_video_style_page_background" value="<?php echo esc_attr( $page_background ); ?>" /></p>
						<p><label><?php esc_html_e( 'Panel Background', 'firetap-knowledge-panel-schema' ); ?></label><input type="color" name="kpsp_video_style_panel_background" value="<?php echo esc_attr( $panel_bg ); ?>" /></p>
						<p><label><?php esc_html_e( 'Meta Chip Background', 'firetap-knowledge-panel-schema' ); ?></label><input type="color" name="kpsp_video_style_meta_background" value="<?php echo esc_attr( $meta_bg ); ?>" /></p>
						<p><label><?php esc_html_e( 'Panel Border Color', 'firetap-knowledge-panel-schema' ); ?></label><input type="color" name="kpsp_video_style_border_color" value="<?php echo esc_attr( $border_color ); ?>" /></p>
						<p><label><?php esc_html_e( 'Border Radius', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_border_radius" value="<?php echo esc_attr( $border_radius ); ?>" placeholder="28px" /></p>
						<p><label><?php esc_html_e( 'Player Radius', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_player_radius" value="<?php echo esc_attr( $player_radius ); ?>" placeholder="32px" /></p>
						<p><label><?php esc_html_e( 'Panel Shadow', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_panel_shadow" value="<?php echo esc_attr( $panel_shadow ); ?>" placeholder="0 18px 48px rgba(15,23,42,.08)" /></p>
						<p><label><?php esc_html_e( 'Content Max Width', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_shell_width" value="<?php echo esc_attr( $shell_width ); ?>" placeholder="1240px" /></p>
						<p><label><?php esc_html_e( 'Gap: Title To Video', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_title_gap" value="<?php echo esc_attr( $title_gap ); ?>" placeholder="18px" /></p>
						<p><label><?php esc_html_e( 'Gap: Section Stack', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_section_gap" value="<?php echo esc_attr( $section_gap ); ?>" placeholder="18px" /></p>
						<p><label><?php esc_html_e( 'Gap: Hero Columns', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_hero_gap" value="<?php echo esc_attr( $hero_gap ); ?>" placeholder="28px" /></p>
						<p><label><?php esc_html_e( 'Gap: Main Content Columns', 'firetap-knowledge-panel-schema' ); ?></label><input type="text" name="kpsp_video_style_content_gap" value="<?php echo esc_attr( $content_gap ); ?>" placeholder="28px" /></p>
					</div>
				</div>
			</div>
			<script>
				jQuery(function($){function syncVideoStyleMode(){ $('#kpsp-video-style-panel').prop('hidden',$('#kpsp_video_style_mode').val()!=='custom'); } syncVideoStyleMode(); $('#kpsp_video_style_mode').on('change',syncVideoStyleMode);});
			</script>
			<?php
		}

		public function allow_custom_video_publish( $maybe_empty, $postarr ) {
			$post_type = '';

			if ( ! empty( $postarr['post_type'] ) ) {
				$post_type = $postarr['post_type'];
			} elseif ( ! empty( $_POST['post_type'] ) ) {
				$post_type = sanitize_key( wp_unslash( $_POST['post_type'] ) );
			}

			if ( self::POST_TYPE !== $post_type ) {
				return $maybe_empty;
			}

			$video_title = isset( $_POST['kpsp_video_page_title'] ) ? sanitize_text_field( wp_unslash( $_POST['kpsp_video_page_title'] ) ) : '';
			$video_url   = isset( $_POST['kpsp_video_url'] ) ? esc_url_raw( wp_unslash( $_POST['kpsp_video_url'] ) ) : '';
			$description = isset( $_POST['kpsp_video_description'] ) ? wp_kses_post( wp_unslash( $_POST['kpsp_video_description'] ) ) : '';

			if ( '' !== trim( $video_title ) || '' !== trim( $video_url ) || '' !== trim( $description ) ) {
				return false;
			}

			return $maybe_empty;
		}

		public function save_metabox( $post_id ) {
			if ( ! isset( $_POST['kpsp_video_details_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kpsp_video_details_nonce'] ) ), 'kpsp_save_video_details' ) ) {
				return;
			}
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			$video_title          = isset( $_POST['kpsp_video_page_title'] ) ? sanitize_text_field( wp_unslash( $_POST['kpsp_video_page_title'] ) ) : '';
			$video_url            = isset( $_POST['kpsp_video_url'] ) ? esc_url_raw( wp_unslash( $_POST['kpsp_video_url'] ) ) : '';
			$upload_date          = isset( $_POST['kpsp_video_upload_date'] ) ? sanitize_text_field( wp_unslash( $_POST['kpsp_video_upload_date'] ) ) : '';
			$duration             = isset( $_POST['kpsp_video_duration'] ) ? $this->sanitize_iso_8601_duration( wp_unslash( $_POST['kpsp_video_duration'] ) ) : '';
			$thumbnail            = isset( $_POST['kpsp_video_thumbnail_url'] ) ? esc_url_raw( wp_unslash( $_POST['kpsp_video_thumbnail_url'] ) ) : '';
			$description          = isset( $_POST['kpsp_video_description'] ) ? wp_kses_post( wp_unslash( $_POST['kpsp_video_description'] ) ) : '';
			$transcript           = isset( $_POST['kpsp_video_transcript'] ) ? wp_kses_post( wp_unslash( $_POST['kpsp_video_transcript'] ) ) : '';
			$content_url          = isset( $_POST['kpsp_video_content_url'] ) ? esc_url_raw( wp_unslash( $_POST['kpsp_video_content_url'] ) ) : '';
			$embed_url            = isset( $_POST['kpsp_video_embed_url'] ) ? esc_url_raw( wp_unslash( $_POST['kpsp_video_embed_url'] ) ) : '';
			$layout_template      = isset( $_POST['kpsp_video_layout_template'] ) ? $this->sanitize_video_layout_template( wp_unslash( $_POST['kpsp_video_layout_template'] ) ) : 'spotlight';
			$title_position       = isset( $_POST['kpsp_video_layout_title_position'] ) ? $this->sanitize_video_layout_position( wp_unslash( $_POST['kpsp_video_layout_title_position'] ), 'title_position' ) : 'hero_above';
			$description_position = isset( $_POST['kpsp_video_layout_description_position'] ) ? $this->sanitize_video_layout_position( wp_unslash( $_POST['kpsp_video_layout_description_position'] ), 'description_position' ) : 'below_player';
			$transcript_position  = isset( $_POST['kpsp_video_layout_transcript_position'] ) ? $this->sanitize_video_layout_position( wp_unslash( $_POST['kpsp_video_layout_transcript_position'] ), 'transcript_position' ) : 'sidebar';
			$faq_position         = isset( $_POST['kpsp_video_layout_faq_position'] ) ? $this->sanitize_video_layout_position( wp_unslash( $_POST['kpsp_video_layout_faq_position'] ), 'faq_position' ) : 'below_content';
			$style_mode           = isset( $_POST['kpsp_video_style_mode'] ) ? $this->sanitize_video_style_mode( wp_unslash( $_POST['kpsp_video_style_mode'] ) ) : 'global';
			$video_faqs           = array();
			$faq_shortcode        = isset( $_POST['kpsp_video_faq_shortcode'] ) ? wp_kses_post( wp_unslash( $_POST['kpsp_video_faq_shortcode'] ) ) : '';

			$video_title = $this->normalize_video_title( $video_title, $video_url, $description, $post_id );

			if ( ! $embed_url ) {
				$embed_url = $this->convert_to_embed_url( $video_url );
			}
			if ( ! $content_url && $this->is_direct_video_url( $video_url ) ) {
				$content_url = $video_url;
			}

			update_post_meta( $post_id, '_kpsp_video_url', $video_url );
			update_post_meta( $post_id, '_kpsp_video_upload_date', $upload_date );
			update_post_meta( $post_id, '_kpsp_video_duration', $duration );
			update_post_meta( $post_id, '_kpsp_video_thumbnail_url', $thumbnail );
			update_post_meta( $post_id, '_kpsp_video_description', $description );
			update_post_meta( $post_id, '_kpsp_video_transcript', $transcript );
			update_post_meta( $post_id, '_kpsp_video_content_url', $content_url );
			update_post_meta( $post_id, '_kpsp_video_embed_url', $embed_url );
			update_post_meta( $post_id, '_kpsp_video_disable_auto_schema', ! empty( $_POST['kpsp_video_disable_auto_schema'] ) ? '1' : '0' );
			update_post_meta( $post_id, '_kpsp_video_layout_template', $layout_template );
			update_post_meta( $post_id, '_kpsp_video_layout_title_position', $title_position );
			update_post_meta( $post_id, '_kpsp_video_layout_description_position', $description_position );
			update_post_meta( $post_id, '_kpsp_video_layout_transcript_position', $transcript_position );
			update_post_meta( $post_id, '_kpsp_video_layout_faq_position', $faq_position );
			update_post_meta( $post_id, '_kpsp_video_style_mode', $style_mode );
			update_post_meta( $post_id, '_kpsp_video_faq_shortcode', $faq_shortcode );
			update_post_meta( $post_id, '_kpsp_video_style_title_color', sanitize_hex_color( isset( $_POST['kpsp_video_style_title_color'] ) ? wp_unslash( $_POST['kpsp_video_style_title_color'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_title_size', sanitize_text_field( isset( $_POST['kpsp_video_style_title_size'] ) ? wp_unslash( $_POST['kpsp_video_style_title_size'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_title_font_family', sanitize_text_field( isset( $_POST['kpsp_video_style_title_font_family'] ) ? wp_unslash( $_POST['kpsp_video_style_title_font_family'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_title_weight', sanitize_text_field( isset( $_POST['kpsp_video_style_title_weight'] ) ? wp_unslash( $_POST['kpsp_video_style_title_weight'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_body_color', sanitize_hex_color( isset( $_POST['kpsp_video_style_body_color'] ) ? wp_unslash( $_POST['kpsp_video_style_body_color'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_body_size', sanitize_text_field( isset( $_POST['kpsp_video_style_body_size'] ) ? wp_unslash( $_POST['kpsp_video_style_body_size'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_body_font_family', sanitize_text_field( isset( $_POST['kpsp_video_style_body_font_family'] ) ? wp_unslash( $_POST['kpsp_video_style_body_font_family'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_body_line_height', sanitize_text_field( isset( $_POST['kpsp_video_style_body_line_height'] ) ? wp_unslash( $_POST['kpsp_video_style_body_line_height'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_accent_color', sanitize_hex_color( isset( $_POST['kpsp_video_style_accent_color'] ) ? wp_unslash( $_POST['kpsp_video_style_accent_color'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_page_background', sanitize_hex_color( isset( $_POST['kpsp_video_style_page_background'] ) ? wp_unslash( $_POST['kpsp_video_style_page_background'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_panel_background', sanitize_hex_color( isset( $_POST['kpsp_video_style_panel_background'] ) ? wp_unslash( $_POST['kpsp_video_style_panel_background'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_meta_background', sanitize_hex_color( isset( $_POST['kpsp_video_style_meta_background'] ) ? wp_unslash( $_POST['kpsp_video_style_meta_background'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_border_color', sanitize_hex_color( isset( $_POST['kpsp_video_style_border_color'] ) ? wp_unslash( $_POST['kpsp_video_style_border_color'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_border_radius', sanitize_text_field( isset( $_POST['kpsp_video_style_border_radius'] ) ? wp_unslash( $_POST['kpsp_video_style_border_radius'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_player_radius', sanitize_text_field( isset( $_POST['kpsp_video_style_player_radius'] ) ? wp_unslash( $_POST['kpsp_video_style_player_radius'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_panel_shadow', sanitize_text_field( isset( $_POST['kpsp_video_style_panel_shadow'] ) ? wp_unslash( $_POST['kpsp_video_style_panel_shadow'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_shell_width', sanitize_text_field( isset( $_POST['kpsp_video_style_shell_width'] ) ? wp_unslash( $_POST['kpsp_video_style_shell_width'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_title_gap', sanitize_text_field( isset( $_POST['kpsp_video_style_title_gap'] ) ? wp_unslash( $_POST['kpsp_video_style_title_gap'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_section_gap', sanitize_text_field( isset( $_POST['kpsp_video_style_section_gap'] ) ? wp_unslash( $_POST['kpsp_video_style_section_gap'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_hero_gap', sanitize_text_field( isset( $_POST['kpsp_video_style_hero_gap'] ) ? wp_unslash( $_POST['kpsp_video_style_hero_gap'] ) : '' ) );
			update_post_meta( $post_id, '_kpsp_video_style_content_gap', sanitize_text_field( isset( $_POST['kpsp_video_style_content_gap'] ) ? wp_unslash( $_POST['kpsp_video_style_content_gap'] ) : '' ) );
			if ( isset( $_POST['kpsp_video_faq_items'] ) && is_array( $_POST['kpsp_video_faq_items'] ) ) {
				foreach ( wp_unslash( $_POST['kpsp_video_faq_items'] ) as $faq_item ) {
					$question = isset( $faq_item['question'] ) ? sanitize_text_field( $faq_item['question'] ) : '';
					$answer   = isset( $faq_item['answer'] ) ? wp_kses_post( $faq_item['answer'] ) : '';
					if ( '' !== $question && '' !== trim( wp_strip_all_tags( $answer ) ) ) {
						$video_faqs[] = array(
							'question' => $question,
							'answer'   => $answer,
						);
					}
				}
			}
			update_post_meta( $post_id, '_kpsp_video_faq_items', $video_faqs );
			$this->sync_video_featured_image( $post_id, $thumbnail );

			$post_object  = get_post( $post_id );
			$post_update  = array( 'ID' => $post_id );
			$needs_update = false;

			if ( $video_title && $post_object && $video_title !== $post_object->post_title ) {
				$post_update['post_title'] = $video_title;
				$post_update['post_name']  = sanitize_title( $video_title );
				$needs_update              = true;
			}

			if ( $description && $post_object && '' === trim( (string) $post_object->post_excerpt ) ) {
				$post_update['post_excerpt'] = wp_trim_words( wp_strip_all_tags( $description ), 45 );
				$needs_update                = true;
			}

			if ( $needs_update ) {
				remove_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_metabox' ) );
				wp_update_post( $post_update );
				add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_metabox' ) );
			}
		}

		private function sync_video_featured_image( $post_id, $thumbnail_url ) {
			if ( ! $post_id ) {
				return;
			}

			$thumbnail_url = esc_url_raw( (string) $thumbnail_url );
			if ( '' === $thumbnail_url ) {
				delete_post_thumbnail( $post_id );
				return;
			}

			$attachment_id = attachment_url_to_postid( $thumbnail_url );
			if ( ! $attachment_id ) {
				$upload_dir = wp_get_upload_dir();
				if ( ! empty( $upload_dir['baseurl'] ) && 0 === strpos( $thumbnail_url, $upload_dir['baseurl'] ) ) {
					$relative_path = ltrim( str_replace( $upload_dir['baseurl'], '', $thumbnail_url ), '/' );
					$attachment_id = attachment_url_to_postid( trailingslashit( $upload_dir['baseurl'] ) . $relative_path );
				}
			}

			if ( $attachment_id ) {
				set_post_thumbnail( $post_id, $attachment_id );
			}
		}

		public function filter_insert_post_data( $data, $postarr ) {
			if ( empty( $data['post_type'] ) || self::POST_TYPE !== $data['post_type'] ) {
				return $data;
			}

			if ( is_admin() && isset( $_POST['kpsp_video_details_nonce'] ) ) {
				$nonce = sanitize_text_field( wp_unslash( $_POST['kpsp_video_details_nonce'] ) );
				if ( ! wp_verify_nonce( $nonce, 'kpsp_save_video_details' ) ) {
					return $data;
				}

				$video_title = isset( $_POST['kpsp_video_page_title'] ) ? sanitize_text_field( wp_unslash( $_POST['kpsp_video_page_title'] ) ) : '';
				$video_url   = isset( $_POST['kpsp_video_url'] ) ? esc_url_raw( wp_unslash( $_POST['kpsp_video_url'] ) ) : '';
				$description = isset( $_POST['kpsp_video_description'] ) ? wp_kses_post( wp_unslash( $_POST['kpsp_video_description'] ) ) : '';
				$post_id     = ! empty( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
				$video_title = $this->normalize_video_title( $video_title, $video_url, $description, $post_id );

				if ( $video_title ) {
					$data['post_title'] = $video_title;
					$data['post_name']  = sanitize_title( $video_title );
				}

				if ( ! empty( $description ) && empty( $data['post_excerpt'] ) ) {
					$data['post_excerpt'] = wp_trim_words( wp_strip_all_tags( $description ), 45 );
				}
			}

			return $data;
		}

		public function ajax_detect_metadata() {
			check_ajax_referer( 'kpsp_detect_video_metadata', 'nonce' );
			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( array( 'message' => __( 'Permission denied.', 'firetap-knowledge-panel-schema' ) ), 403 );
			}

			$video_url    = isset( $_POST['video_url'] ) ? esc_url_raw( wp_unslash( $_POST['video_url'] ) ) : '';
			$preview_only = ! empty( $_POST['preview_only'] );
			if ( ! $video_url ) {
				wp_send_json_error( array( 'message' => __( 'Missing video URL.', 'firetap-knowledge-panel-schema' ) ), 400 );
			}

			$metadata = $this->detect_remote_metadata( $video_url, $preview_only );
			if ( empty( $metadata ) || ( empty( $metadata['embed_url'] ) && empty( $metadata['thumbnail_url'] ) && empty( $metadata['description'] ) && empty( $metadata['upload_date'] ) && empty( $metadata['duration'] ) && empty( $metadata['transcript'] ) ) ) {
				wp_send_json_error( array( 'message' => __( 'No metadata could be detected.', 'firetap-knowledge-panel-schema' ) ), 404 );
			}

			wp_send_json_success( $metadata );
		}

		public function load_single_template( $template ) {
			if ( is_singular( self::POST_TYPE ) ) {
				$plugin_template = KPSP_PLUGIN_DIR . 'templates/single-video.php';
				if ( file_exists( $plugin_template ) ) {
					return $plugin_template;
				}
			}
			return $template;
		}

		public function maybe_render_video_sitemap( $wp ) {
			// Claim our exact endpoint before the main query, canonical redirects,
			// or another SEO plugin's generic sitemap handler can turn it into a 404.
			// The path check also works when rewrite rules have not been refreshed yet.
			if ( empty( $wp->query_vars['kpsp_video_sitemap'] ) && ( ! isset( $wp->request ) || 'video-sitemap.xml' !== trim( $wp->request, '/' ) ) ) {
				return;
			}

			$entries = $this->get_video_sitemap_entries();
			status_header( 200 );
			header( 'Content-Type: application/xml; charset=' . get_bloginfo( 'charset' ) );
			echo '<?xml version="1.0" encoding="' . esc_attr( get_bloginfo( 'charset' ) ) . '"?>';
			?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">
<?php foreach ( $entries as $entry ) : ?>
	<?php $post = $entry['post']; $schema = $entry['schema']; ?>
	<url>
		<loc><?php echo esc_url( get_permalink( $post ) ); ?></loc>
		<video:video>
			<video:thumbnail_loc><?php echo esc_url( $schema['thumbnailUrl'] ); ?></video:thumbnail_loc>
			<video:title><?php echo esc_html( $schema['name'] ); ?></video:title>
			<video:description><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $schema['description'] ), 30, '' ) ); ?></video:description>
			<?php if ( ! empty( $schema['contentUrl'] ) ) : ?><video:content_loc><?php echo esc_url( $schema['contentUrl'] ); ?></video:content_loc><?php endif; ?>
			<?php if ( ! empty( $schema['embedUrl'] ) ) : ?><video:player_loc allow_embed="yes"><?php echo esc_url( $schema['embedUrl'] ); ?></video:player_loc><?php endif; ?>
			<video:publication_date><?php echo esc_html( gmdate( 'c', strtotime( $schema['uploadDate'] ) ) ); ?></video:publication_date>
			<?php if ( ! empty( $schema['duration'] ) ) : $seconds = $this->iso_8601_to_seconds( $schema['duration'] ); if ( $seconds ) : ?><video:duration><?php echo (int) $seconds; ?></video:duration><?php endif; endif; ?>
		</video:video>
	</url>
<?php endforeach; ?>
</urlset>
			<?php
			exit;
		}

		public function add_yoast_sitemap_link( $index ) {
			if ( empty( $this->get_video_sitemap_entries() ) ) {
				return $index;
			}

			$loc = get_option( 'permalink_structure' ) ? home_url( '/video-sitemap.xml' ) : add_query_arg( 'kpsp_video_sitemap', '1', home_url( '/' ) );
			return $index . "\n" . '<sitemap><loc>' . esc_url( $loc ) . '</loc><lastmod>' . esc_html( gmdate( 'c' ) ) . '</lastmod></sitemap>';
		}

		private function get_video_sitemap_entries() {
			$posts = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ) );
			$entries = array();
			foreach ( $posts as $post ) {
				$schema = $this->build_video_schema_data( $post->ID );
				if ( $this->is_complete_video_schema( $schema ) ) {
					$entries[] = array( 'post' => $post, 'schema' => $schema );
				}
			}
			return $entries;
		}

		public function inject_rank_math_schema( $data, $jsonld ) {
			if ( ! is_singular( self::POST_TYPE ) ) {
				return $data;
			}
			$schema = $this->build_video_schema_data( get_queried_object_id() );
			if ( empty( $schema ) || ! $this->is_complete_video_schema( $schema ) ) {
				return $data;
			}
			$data['kpsp_video'] = $schema;
			return $data;
		}

		public function output_video_schema() {
			if ( ! is_singular( self::POST_TYPE ) ) {
				return;
			}
			if ( '1' === get_post_meta( get_queried_object_id(), '_kpsp_video_disable_auto_schema', true ) || defined( 'RANK_MATH_VERSION' ) ) {
				return;
			}
			$schema = $this->build_video_schema_data( get_queried_object_id() );
			if ( empty( $schema ) || ! $this->is_complete_video_schema( $schema ) ) {
				return;
			}
			echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
		}

		public function get_video_layout_presets() {
			return array(
				'spotlight'      => array(
					'label'                => __( 'Spotlight Hero', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Large player first, title above, description under the video, transcript in a sidebar.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'hero_above',
					'description_position' => 'below_player',
					'transcript_position'  => 'sidebar',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => true,
				),
				'editorial'      => array(
					'label'                => __( 'Editorial Split', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Text sits beside the player for a magazine-style landing section.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'hero_side',
					'description_position' => 'hero_side',
					'transcript_position'  => 'accordion',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => true,
				),
				'cinematic'      => array(
					'label'                => __( 'Cinematic Overlay', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'The title overlays the player and the transcript continues below the content.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'hero_overlay',
					'description_position' => 'below_player',
					'transcript_position'  => 'below_content',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => false,
				),
				'storyboard'     => array(
					'label'                => __( 'Storyboard Stack', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Hero title, summary card, then transcript directly after the description block.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'hero_above',
					'description_position' => 'summary_block',
					'transcript_position'  => 'below_description',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => true,
				),
				'minimal'        => array(
					'label'                => __( 'Minimal Reader', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Simple title and body flow with the description in the content column and an accordion transcript.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'hero_above',
					'description_position' => 'body_top',
					'transcript_position'  => 'accordion',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => false,
				),
				'knowledge_hub'  => array(
					'label'                => __( 'Knowledge Hub', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Clean information-first structure with title and description inside the article flow.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'body_top',
					'description_position' => 'summary_block',
					'transcript_position'  => 'below_content',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => true,
				),
				'sidekick'       => array(
					'label'                => __( 'Sidekick Panel', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Keep the hero focused on the player while supporting details sit neatly on the side.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'hero_side',
					'description_position' => 'summary_block',
					'transcript_position'  => 'sidebar',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => true,
				),
				'feature_stack'  => array(
					'label'                => __( 'Feature Stack', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Title below the player, long description card, then transcript further down the page.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'below_player',
					'description_position' => 'summary_block',
					'transcript_position'  => 'below_content',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => false,
				),
				'custom'         => array(
					'label'                => __( 'Custom Builder', 'firetap-knowledge-panel-schema' ),
					'description'          => __( 'Choose your own placement for the title, description, and transcript.', 'firetap-knowledge-panel-schema' ),
					'title_position'       => 'hero_above',
					'description_position' => 'below_player',
					'transcript_position'  => 'sidebar',
					'faq_position'         => 'below_content',
					'show_thumbnail'       => true,
				),
			);
		}

		private function get_video_layout_position_options() {
			return array(
				'title_position' => array(
					'hero_above'   => __( 'Above the player', 'firetap-knowledge-panel-schema' ),
					'hero_overlay' => __( 'Overlay on the player', 'firetap-knowledge-panel-schema' ),
					'hero_side'    => __( 'Beside the player', 'firetap-knowledge-panel-schema' ),
					'below_player' => __( 'Below the player', 'firetap-knowledge-panel-schema' ),
					'body_top'     => __( 'Top of the content area', 'firetap-knowledge-panel-schema' ),
				),
				'description_position' => array(
					'hero_side'     => __( 'Beside the player', 'firetap-knowledge-panel-schema' ),
					'below_player'  => __( 'Below the player', 'firetap-knowledge-panel-schema' ),
					'summary_block' => __( 'Dedicated summary card', 'firetap-knowledge-panel-schema' ),
					'body_top'      => __( 'Top of the content area', 'firetap-knowledge-panel-schema' ),
					'body_bottom'   => __( 'Bottom of the content area', 'firetap-knowledge-panel-schema' ),
				),
				'transcript_position' => array(
					'sidebar'           => __( 'Sidebar card', 'firetap-knowledge-panel-schema' ),
					'below_description' => __( 'Directly after description', 'firetap-knowledge-panel-schema' ),
					'below_content'     => __( 'Below the content area', 'firetap-knowledge-panel-schema' ),
					'accordion'         => __( 'Accordion section', 'firetap-knowledge-panel-schema' ),
					'hidden'            => __( 'Hide transcript block', 'firetap-knowledge-panel-schema' ),
				),
				'faq_position' => array(
					'below_player'  => __( 'Below the player', 'firetap-knowledge-panel-schema' ),
					'hero_side'     => __( 'Beside the player', 'firetap-knowledge-panel-schema' ),
					'below_content' => __( 'Below the content area', 'firetap-knowledge-panel-schema' ),
					'sidebar'       => __( 'Sidebar card', 'firetap-knowledge-panel-schema' ),
					'hidden'        => __( 'Hide FAQ block', 'firetap-knowledge-panel-schema' ),
				),
			);
		}

		private function sanitize_video_layout_template( $template ) {
			$template = sanitize_key( (string) $template );
			$presets  = $this->get_video_layout_presets();
			return isset( $presets[ $template ] ) ? $template : 'spotlight';
		}

		private function sanitize_video_layout_position( $value, $group ) {
			$value   = sanitize_key( (string) $value );
			$options = $this->get_video_layout_position_options();
			return isset( $options[ $group ][ $value ] ) ? $value : key( $options[ $group ] );
		}

		private function sanitize_video_style_mode( $value ) {
			$value = sanitize_key( (string) $value );
			return in_array( $value, array( 'global', 'custom' ), true ) ? $value : 'global';
		}

		private function get_global_video_style() {
			$settings = get_option( 'kpsp_pro_settings', array() );
			$settings = is_array( $settings ) ? $settings : array();

			return array(
				'title_color'     => ! empty( $settings['video_title_color'] ) ? sanitize_hex_color( $settings['video_title_color'] ) : '#020617',
				'title_size'      => ! empty( $settings['video_title_size'] ) ? sanitize_text_field( $settings['video_title_size'] ) : 'clamp(34px,5vw,68px)',
				'title_font_family' => ! empty( $settings['video_title_font_family'] ) ? sanitize_text_field( $settings['video_title_font_family'] ) : 'Avenir Next, Segoe UI, sans-serif',
				'title_weight'    => ! empty( $settings['video_title_weight'] ) ? sanitize_text_field( $settings['video_title_weight'] ) : '800',
				'body_color'      => ! empty( $settings['video_body_color'] ) ? sanitize_hex_color( $settings['video_body_color'] ) : '#475569',
				'body_size'       => ! empty( $settings['video_body_size'] ) ? sanitize_text_field( $settings['video_body_size'] ) : '17px',
				'body_font_family' => ! empty( $settings['video_body_font_family'] ) ? sanitize_text_field( $settings['video_body_font_family'] ) : 'Avenir Next, Segoe UI, sans-serif',
				'body_line_height' => ! empty( $settings['video_body_line_height'] ) ? sanitize_text_field( $settings['video_body_line_height'] ) : '1.8',
				'accent_color'    => ! empty( $settings['video_accent_color'] ) ? sanitize_hex_color( $settings['video_accent_color'] ) : '#1d4ed8',
				'page_background' => ! empty( $settings['video_page_background'] ) ? sanitize_hex_color( $settings['video_page_background'] ) : '#f8fafc',
				'panel_background' => ! empty( $settings['video_panel_background'] ) ? sanitize_hex_color( $settings['video_panel_background'] ) : '#ffffff',
				'meta_background' => ! empty( $settings['video_meta_background'] ) ? sanitize_hex_color( $settings['video_meta_background'] ) : '#eff6ff',
				'border_color'    => ! empty( $settings['video_border_color'] ) ? sanitize_hex_color( $settings['video_border_color'] ) : '#cbd5e1',
				'border_radius'   => ! empty( $settings['video_border_radius'] ) ? sanitize_text_field( $settings['video_border_radius'] ) : '28px',
				'player_radius'   => ! empty( $settings['video_player_radius'] ) ? sanitize_text_field( $settings['video_player_radius'] ) : '32px',
				'panel_shadow'    => ! empty( $settings['video_panel_shadow'] ) ? sanitize_text_field( $settings['video_panel_shadow'] ) : '0 18px 48px rgba(15,23,42,.08)',
				'shell_width'     => ! empty( $settings['video_shell_width'] ) ? sanitize_text_field( $settings['video_shell_width'] ) : '1240px',
				'title_gap'       => ! empty( $settings['video_title_gap'] ) ? sanitize_text_field( $settings['video_title_gap'] ) : '18px',
				'section_gap'     => ! empty( $settings['video_section_gap'] ) ? sanitize_text_field( $settings['video_section_gap'] ) : '18px',
				'hero_gap'        => ! empty( $settings['video_hero_gap'] ) ? sanitize_text_field( $settings['video_hero_gap'] ) : '28px',
				'content_gap'     => ! empty( $settings['video_content_gap'] ) ? sanitize_text_field( $settings['video_content_gap'] ) : '28px',
				'back_button_text' => ! empty( $settings['video_back_button_text'] ) ? sanitize_text_field( $settings['video_back_button_text'] ) : 'Back to Videos',
				'back_button_link' => ! empty( $settings['video_back_button_link'] ) ? esc_url_raw( $settings['video_back_button_link'] ) : '',
			);
		}

		private function get_resolved_video_style( $post_id ) {
			$style = $this->get_global_video_style();
			if ( 'custom' !== $this->sanitize_video_style_mode( get_post_meta( $post_id, '_kpsp_video_style_mode', true ) ) ) {
				return $style;
			}

			$map = array(
				'title_color'      => '_kpsp_video_style_title_color',
				'title_size'       => '_kpsp_video_style_title_size',
				'title_font_family'=> '_kpsp_video_style_title_font_family',
				'title_weight'     => '_kpsp_video_style_title_weight',
				'body_color'       => '_kpsp_video_style_body_color',
				'body_size'        => '_kpsp_video_style_body_size',
				'body_font_family' => '_kpsp_video_style_body_font_family',
				'body_line_height' => '_kpsp_video_style_body_line_height',
				'accent_color'     => '_kpsp_video_style_accent_color',
				'page_background'  => '_kpsp_video_style_page_background',
				'panel_background' => '_kpsp_video_style_panel_background',
				'meta_background'  => '_kpsp_video_style_meta_background',
				'border_color'     => '_kpsp_video_style_border_color',
				'border_radius'    => '_kpsp_video_style_border_radius',
				'player_radius'    => '_kpsp_video_style_player_radius',
				'panel_shadow'     => '_kpsp_video_style_panel_shadow',
				'shell_width'      => '_kpsp_video_style_shell_width',
				'title_gap'        => '_kpsp_video_style_title_gap',
				'section_gap'      => '_kpsp_video_style_section_gap',
				'hero_gap'         => '_kpsp_video_style_hero_gap',
				'content_gap'      => '_kpsp_video_style_content_gap',
			);

			foreach ( $map as $key => $meta_key ) {
				$value = get_post_meta( $post_id, $meta_key, true );
				if ( '' === (string) $value ) {
					continue;
				}
				$style[ $key ] = in_array( $key, array( 'title_color', 'body_color', 'accent_color', 'page_background', 'panel_background', 'meta_background', 'border_color' ), true ) ? sanitize_hex_color( $value ) : sanitize_text_field( $value );
			}

			return $style;
		}

		private function get_resolved_video_layout( $post_id ) {
			$presets  = $this->get_video_layout_presets();
			$template = $this->sanitize_video_layout_template( get_post_meta( $post_id, '_kpsp_video_layout_template', true ) );
			$resolved = isset( $presets[ $template ] ) ? $presets[ $template ] : $presets['spotlight'];

			if ( 'custom' === $template ) {
				$resolved['title_position']       = $this->sanitize_video_layout_position( get_post_meta( $post_id, '_kpsp_video_layout_title_position', true ), 'title_position' );
				$resolved['description_position'] = $this->sanitize_video_layout_position( get_post_meta( $post_id, '_kpsp_video_layout_description_position', true ), 'description_position' );
				$resolved['transcript_position']  = $this->sanitize_video_layout_position( get_post_meta( $post_id, '_kpsp_video_layout_transcript_position', true ), 'transcript_position' );
				$resolved['faq_position']         = $this->sanitize_video_layout_position( get_post_meta( $post_id, '_kpsp_video_layout_faq_position', true ), 'faq_position' );
			}

			$resolved['template'] = $template;
			return $resolved;
		}

		public function build_video_schema_data( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || self::POST_TYPE !== $post->post_type ) {
				return array();
			}

			$video_url   = get_post_meta( $post_id, '_kpsp_video_url', true );
			$embed_url   = get_post_meta( $post_id, '_kpsp_video_embed_url', true );
			$content_url = get_post_meta( $post_id, '_kpsp_video_content_url', true );
			$thumbnail   = get_post_meta( $post_id, '_kpsp_video_thumbnail_url', true );
			$upload_date = get_post_meta( $post_id, '_kpsp_video_upload_date', true );
			$duration    = get_post_meta( $post_id, '_kpsp_video_duration', true );
			$description = get_post_meta( $post_id, '_kpsp_video_description', true );

			if ( ! $embed_url ) {
				$embed_url = $this->convert_to_embed_url( $video_url );
			}
			if ( ! $thumbnail && has_post_thumbnail( $post_id ) ) {
				$thumbnail = get_the_post_thumbnail_url( $post_id, 'full' );
			}
			if ( ! $description ) {
				$description = $post->post_excerpt ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( $post->post_content ), 40 );
			}
			if ( ! $upload_date ) {
				$upload_date = get_post_time( 'Y-m-d', false, $post );
			}

			$schema = array(
				'@context'         => 'https://schema.org',
				'@type'            => 'VideoObject',
				'@id'              => get_permalink( $post ) . '#video',
				'name'             => get_the_title( $post ),
				'description'      => $description,
				'thumbnailUrl'     => $thumbnail,
				'uploadDate'       => $upload_date,
				'mainEntityOfPage' => get_permalink( $post ),
			);
			if ( $embed_url ) {
				$schema['embedUrl'] = $embed_url;
			}
			if ( $content_url ) {
				$schema['contentUrl'] = $content_url;
			}
			if ( $duration ) {
				$schema['duration'] = $duration;
			}

			return array_filter( $schema, static function( $value ) { return null !== $value && '' !== $value && array() !== $value; } );
		}

		public function get_video_template_data( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				return array();
			}

			$schema = $this->build_video_schema_data( $post_id );
			$layout = $this->get_resolved_video_layout( $post_id );
			$style  = $this->get_resolved_video_style( $post_id );
			return array(
				'title'       => get_the_title( $post ),
				'description' => isset( $schema['description'] ) ? $schema['description'] : '',
				'upload_date' => isset( $schema['uploadDate'] ) ? $schema['uploadDate'] : '',
				'duration'    => isset( $schema['duration'] ) ? $schema['duration'] : '',
				'embed_url'   => isset( $schema['embedUrl'] ) ? $schema['embedUrl'] : '',
				'content_url' => isset( $schema['contentUrl'] ) ? $schema['contentUrl'] : '',
				'thumbnail'   => isset( $schema['thumbnailUrl'] ) ? $schema['thumbnailUrl'] : '',
				'transcript'  => get_post_meta( $post_id, '_kpsp_video_transcript', true ),
				'faqs'        => get_post_meta( $post_id, '_kpsp_video_faq_items', true ),
				'faq_shortcode' => get_post_meta( $post_id, '_kpsp_video_faq_shortcode', true ),
				'content'     => apply_filters( 'the_content', $post->post_content ),
				'layout'      => $layout,
				'style'       => $style,
			);
		}

		private function detect_remote_metadata( $video_url, $preview_only = false ) {
			$provider  = $this->detect_provider( $video_url );
			$embed_url = $this->convert_to_embed_url( $video_url );
			$data      = array( 'embed_url' => $embed_url );
			if ( $this->is_direct_video_url( $video_url ) ) {
				$data['content_url'] = $video_url;
			}
			$fallback  = $this->get_provider_fallback_metadata( $video_url, $provider );
			if ( ! empty( $fallback ) ) {
				$data = array_merge( $data, $fallback );
			}
			if ( $preview_only ) {
				return $data;
			}

			$response = wp_remote_get( $video_url, array( 'timeout' => 15, 'user-agent' => 'Mozilla/5.0 (compatible; FiretapVideoBot/2.8.1; +' . home_url( '/' ) . ')' ) );
			if ( is_wp_error( $response ) ) {
				return $data;
			}

			$html = wp_remote_retrieve_body( $response );
			if ( ! is_string( $html ) || '' === $html ) {
				return $data;
			}

			$meta = array_merge( $this->parse_json_ld_from_html( $html ), $this->parse_meta_tags_from_html( $html ) );
			if ( ! empty( $meta['thumbnailUrl'] ) ) {
				$data['thumbnail_url'] = esc_url_raw( $meta['thumbnailUrl'] );
			}
			if ( ! empty( $meta['description'] ) ) {
				$data['description'] = sanitize_textarea_field( $meta['description'] );
			}
			if ( ! empty( $meta['uploadDate'] ) ) {
				$data['upload_date'] = gmdate( 'Y-m-d', strtotime( $meta['uploadDate'] ) );
			}
			if ( ! empty( $meta['duration'] ) ) {
				$data['duration'] = $this->sanitize_iso_8601_duration( $meta['duration'] );
			}
			if ( 'youtube' === $provider ) {
				$transcript = $this->extract_youtube_transcript( $html );
				if ( $transcript ) {
					$data['transcript'] = $transcript;
				}
			}

			return array_filter( $data, static function( $value ) { return '' !== $value && null !== $value; } );
		}

		private function normalize_video_title( $title, $video_url, $description, $post_id = 0 ) {
			$title = trim( (string) $title );

			if ( '' !== $title && 'Auto Draft' !== $title ) {
				return $title;
			}

			if ( $post_id ) {
				$current_title = get_the_title( $post_id );
				if ( $current_title && 'Auto Draft' !== $current_title ) {
					return $current_title;
				}
			}

			if ( ! empty( $description ) ) {
				$derived = wp_trim_words( wp_strip_all_tags( $description ), 8, '' );
				if ( $derived ) {
					return $derived;
				}
			}

			$derived = $this->derive_title_from_video_url( $video_url );
			if ( $derived ) {
				return $derived;
			}

			return __( 'Video Page', 'firetap-knowledge-panel-schema' );
		}

		private function derive_title_from_video_url( $video_url ) {
			$video_url = trim( (string) $video_url );
			if ( '' === $video_url ) {
				return '';
			}

			$parts = wp_parse_url( $video_url );
			if ( empty( $parts['host'] ) ) {
				return '';
			}

			if ( false !== strpos( $parts['host'], 'youtube.com' ) || false !== strpos( $parts['host'], 'youtu.be' ) ) {
				return __( 'YouTube Video', 'firetap-knowledge-panel-schema' );
			}

			if ( false !== strpos( $parts['host'], 'vimeo.com' ) ) {
				return __( 'Vimeo Video', 'firetap-knowledge-panel-schema' );
			}
			if ( false !== strpos( $parts['host'], 'loom.com' ) ) {
				return __( 'Loom Video', 'firetap-knowledge-panel-schema' );
			}
			if ( false !== strpos( $parts['host'], 'wistia' ) ) {
				return __( 'Wistia Video', 'firetap-knowledge-panel-schema' );
			}
			if ( false !== strpos( $parts['host'], 'dailymotion.com' ) || false !== strpos( $parts['host'], 'dai.ly' ) ) {
				return __( 'Dailymotion Video', 'firetap-knowledge-panel-schema' );
			}
			if ( false !== strpos( $parts['host'], 'tiktok.com' ) ) {
				return __( 'TikTok Video', 'firetap-knowledge-panel-schema' );
			}
			if ( false !== strpos( $parts['host'], 'facebook.com' ) || false !== strpos( $parts['host'], 'fb.watch' ) ) {
				return __( 'Facebook Video', 'firetap-knowledge-panel-schema' );
			}

			$path = ! empty( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
			if ( $path ) {
				$segments = explode( '/', $path );
				$last     = end( $segments );
				$last     = trim( preg_replace( '/[-_]+/', ' ', (string) $last ) );
				if ( $last ) {
					return ucwords( $last );
				}
			}

			return __( 'Video Page', 'firetap-knowledge-panel-schema' );
		}

		private function get_provider_fallback_metadata( $video_url, $provider ) {
			$data = array();

			if ( 'youtube' === $provider ) {
				$video_id = $this->extract_youtube_id( $video_url );
				if ( $video_id ) {
					$data['thumbnail_url'] = 'https://i.ytimg.com/vi/' . rawurlencode( $video_id ) . '/hqdefault.jpg';
				}
			}
			if ( $this->is_direct_video_url( $video_url ) ) {
				$data['content_url'] = $video_url;
			}

			$oembed = $this->fetch_oembed_metadata( $video_url, $provider );
			if ( ! empty( $oembed ) ) {
				$data = array_merge( $data, $oembed );
			}

			return array_filter(
				$data,
				static function( $value ) {
					return '' !== $value && null !== $value;
				}
			);
		}

		private function fetch_oembed_metadata( $video_url, $provider ) {
			$endpoint = '';
			if ( 'youtube' === $provider ) {
				$endpoint = 'https://www.youtube.com/oembed';
			} elseif ( 'vimeo' === $provider ) {
				$endpoint = 'https://vimeo.com/api/oembed.json';
			} elseif ( 'dailymotion' === $provider ) {
				$endpoint = 'https://www.dailymotion.com/services/oembed';
			} elseif ( 'tiktok' === $provider ) {
				$endpoint = 'https://www.tiktok.com/oembed';
			}

			$payload = array();
			if ( $endpoint ) {
				$response = wp_remote_get(
					add_query_arg(
						array(
							'url'    => $video_url,
							'format' => 'json',
						),
						$endpoint
					),
					array(
						'timeout' => 15,
					)
				);

				if ( ! is_wp_error( $response ) ) {
					$payload = json_decode( wp_remote_retrieve_body( $response ), true );
				}
			}
			if ( ! is_array( $payload ) || empty( $payload ) ) {
				$payload = $this->fetch_generic_oembed_payload( $video_url );
			}
			if ( ! is_array( $payload ) || empty( $payload ) ) {
				return array();
			}

			$data = array();
			if ( ! empty( $payload['thumbnail_url'] ) ) {
				$data['thumbnail_url'] = esc_url_raw( $payload['thumbnail_url'] );
			}
			if ( ! empty( $payload['title'] ) ) {
				$data['description'] = sanitize_textarea_field( $payload['title'] );
			}
			if ( ! empty( $payload['html'] ) && preg_match( '/src="([^"]+)"/', $payload['html'], $match ) ) {
				$data['embed_url'] = esc_url_raw( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ) );
			}

			return $data;
		}

		private function fetch_generic_oembed_payload( $video_url ) {
			if ( ! function_exists( '_wp_oembed_get_object' ) ) {
				return array();
			}
			$oembed = _wp_oembed_get_object();
			if ( ! $oembed || ! method_exists( $oembed, 'get_data' ) ) {
				return array();
			}
			$data = $oembed->get_data( $video_url );
			if ( is_object( $data ) ) {
				return (array) $data;
			}
			return is_array( $data ) ? $data : array();
		}

		private function parse_json_ld_from_html( $html ) {
			$found = array();
			if ( preg_match_all( '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches ) ) {
				foreach ( $matches[1] as $json_chunk ) {
					$decoded = json_decode( trim( $json_chunk ), true );
					if ( ! $decoded ) {
						continue;
					}
					$items = isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ? $decoded['@graph'] : array( $decoded );
					foreach ( $items as $item ) {
						if ( ! is_array( $item ) ) {
							continue;
						}
						$type = isset( $item['@type'] ) ? $item['@type'] : '';
						$types = is_array( $type ) ? $type : array( $type );
						if ( in_array( 'VideoObject', $types, true ) ) {
							$found = $item;
							break 2;
						}
					}
				}
			}
			return $found;
		}

		private function parse_meta_tags_from_html( $html ) {
			$map = array(
				'thumbnailUrl' => array( 'property="og:image"', 'name="twitter:image"' ),
				'description'  => array( 'property="og:description"', 'name="description"', 'name="twitter:description"' ),
				'uploadDate'   => array( 'itemprop="uploadDate"', 'property="video:release_date"' ),
				'duration'     => array( 'itemprop="duration"' ),
			);
			$values = array();
			foreach ( $map as $key => $patterns ) {
				foreach ( $patterns as $pattern ) {
					if ( preg_match( '/<meta[^>]*' . preg_quote( $pattern, '/' ) . '[^>]*content=["\']([^"\']+)["\']/i', $html, $match ) ) {
						$values[ $key ] = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
						break;
					}
				}
			}
			return $values;
		}

		private function extract_youtube_transcript( $html ) {
			if ( ! preg_match( '/"captionTracks":(\[.*?\])/', $html, $match ) ) {
				return '';
			}
			$tracks = json_decode( $match[1], true );
			if ( empty( $tracks ) || ! is_array( $tracks ) || empty( $tracks[0]['baseUrl'] ) ) {
				return '';
			}
			$caption_url = esc_url_raw( html_entity_decode( $tracks[0]['baseUrl'], ENT_QUOTES, 'UTF-8' ) );
			if ( ! $caption_url ) {
				return '';
			}
			$response = wp_remote_get( $caption_url, array( 'timeout' => 15 ) );
			if ( is_wp_error( $response ) ) {
				return '';
			}
			$body = wp_remote_retrieve_body( $response );
			if ( ! is_string( $body ) || '' === $body ) {
				return '';
			}
			$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $body, ENT_QUOTES, 'UTF-8' ) ) ) );
			return $text ? $text : '';
		}

		private function detect_provider( $video_url ) {
			$host = wp_parse_url( $video_url, PHP_URL_HOST );
			$host = is_string( $host ) ? strtolower( $host ) : '';
			if ( false !== strpos( $host, 'youtu' ) ) {
				return 'youtube';
			}
			if ( false !== strpos( $host, 'vimeo' ) ) {
				return 'vimeo';
			}
			if ( false !== strpos( $host, 'loom.com' ) ) {
				return 'loom';
			}
			if ( false !== strpos( $host, 'wistia' ) ) {
				return 'wistia';
			}
			if ( false !== strpos( $host, 'dailymotion.com' ) || false !== strpos( $host, 'dai.ly' ) ) {
				return 'dailymotion';
			}
			if ( false !== strpos( $host, 'tiktok.com' ) ) {
				return 'tiktok';
			}
			if ( false !== strpos( $host, 'facebook.com' ) || false !== strpos( $host, 'fb.watch' ) ) {
				return 'facebook';
			}
			if ( $this->is_direct_video_url( $video_url ) ) {
				return 'direct';
			}
			return 'generic';
		}

		private function convert_to_embed_url( $video_url ) {
			$provider = $this->detect_provider( $video_url );
			if ( 'youtube' === $provider ) {
				$id = $this->extract_youtube_id( $video_url );
				return $id ? 'https://www.youtube.com/embed/' . rawurlencode( $id ) : '';
			}
			if ( 'vimeo' === $provider ) {
				$id = $this->extract_vimeo_id( $video_url );
				return $id ? 'https://player.vimeo.com/video/' . rawurlencode( $id ) : '';
			}
			if ( 'loom' === $provider ) {
				$id = $this->extract_loom_id( $video_url );
				return $id ? 'https://www.loom.com/embed/' . rawurlencode( $id ) : '';
			}
			if ( 'wistia' === $provider ) {
				$id = $this->extract_wistia_id( $video_url );
				return $id ? 'https://fast.wistia.net/embed/iframe/' . rawurlencode( $id ) : '';
			}
			if ( 'dailymotion' === $provider ) {
				$id = $this->extract_dailymotion_id( $video_url );
				return $id ? 'https://www.dailymotion.com/embed/video/' . rawurlencode( $id ) : '';
			}
			if ( 'tiktok' === $provider ) {
				$id = $this->extract_tiktok_id( $video_url );
				return $id ? 'https://www.tiktok.com/embed/v2/' . rawurlencode( $id ) : '';
			}
			return '';
		}

		private function extract_youtube_id( $video_url ) {
			$parts = wp_parse_url( $video_url );
			if ( empty( $parts['host'] ) ) {
				return '';
			}
			$host = strtolower( $parts['host'] );
			if ( false !== strpos( $host, 'youtu.be' ) && ! empty( $parts['path'] ) ) {
				return trim( $parts['path'], '/' );
			}
			if ( ! empty( $parts['query'] ) ) {
				parse_str( $parts['query'], $query );
				if ( ! empty( $query['v'] ) ) {
					return sanitize_text_field( $query['v'] );
				}
			}
			if ( ! empty( $parts['path'] ) && preg_match( '#/(embed|shorts)/([^/?]+)#', $parts['path'], $match ) ) {
				return sanitize_text_field( $match[2] );
			}
			return '';
		}

		private function extract_vimeo_id( $video_url ) {
			if ( preg_match( '#vimeo\.com/(?:video/)?([0-9]+)#', $video_url, $match ) ) {
				return sanitize_text_field( $match[1] );
			}
			return '';
		}

		private function extract_loom_id( $video_url ) {
			if ( preg_match( '#loom\.com/(?:share|embed)/([a-zA-Z0-9]+)#', $video_url, $match ) ) {
				return sanitize_text_field( $match[1] );
			}
			return '';
		}

		private function extract_wistia_id( $video_url ) {
			if ( preg_match( '#wistia\.(?:com|net)/(?:medias|embed/iframe)/([a-zA-Z0-9]+)#', $video_url, $match ) ) {
				return sanitize_text_field( $match[1] );
			}
			if ( preg_match( '#fast\.wistia\.(?:com|net)/embed/iframe/([a-zA-Z0-9]+)#', $video_url, $match ) ) {
				return sanitize_text_field( $match[1] );
			}
			return '';
		}

		private function extract_dailymotion_id( $video_url ) {
			if ( preg_match( '#dailymotion\.com/video/([a-zA-Z0-9]+)#', $video_url, $match ) ) {
				return sanitize_text_field( $match[1] );
			}
			if ( preg_match( '#dai\.ly/([a-zA-Z0-9]+)#', $video_url, $match ) ) {
				return sanitize_text_field( $match[1] );
			}
			return '';
		}

		private function extract_tiktok_id( $video_url ) {
			if ( preg_match( '#/video/([0-9]+)#', $video_url, $match ) ) {
				return sanitize_text_field( $match[1] );
			}
			return '';
		}

		private function is_direct_video_url( $video_url ) {
			return (bool) preg_match( '#\.(mp4|m4v|webm|ogg|ogv)(\?.*)?$#i', (string) $video_url );
		}

		private function sanitize_iso_8601_duration( $duration ) {
			$duration = strtoupper( trim( (string) $duration ) );
			if ( '' === $duration ) {
				return '';
			}
			return preg_match( '/^P(T(?=\d)(\d+H)?(\d+M)?(\d+S)?)$/', $duration ) ? $duration : '';
		}

		private function iso_8601_to_seconds( $duration ) {
			if ( ! preg_match( '/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', (string) $duration, $match ) ) {
				return 0;
			}
			$hours = isset( $match[1] ) ? (int) $match[1] : 0;
			$minutes = isset( $match[2] ) ? (int) $match[2] : 0;
			$seconds = isset( $match[3] ) ? (int) $match[3] : 0;
			return ( $hours * HOUR_IN_SECONDS ) + ( $minutes * MINUTE_IN_SECONDS ) + $seconds;
		}

		private function is_complete_video_schema( $schema ) {
			return ! empty( $schema['name'] )
				&& ! empty( $schema['description'] )
				&& ! empty( $schema['thumbnailUrl'] )
				&& ! empty( $schema['uploadDate'] )
				&& ( ! empty( $schema['embedUrl'] ) || ! empty( $schema['contentUrl'] ) );
		}
	}

	KPSP_Video_Manager::boot();
}

