<?php

class DPC_Module_Professional_Textopt implements DPC_Module_Interface {

	var $dpc             = null;
	var $isSubmodule     = true;
	var $moduleDirectory = 'professional/';
	var $moduleTitle     = '';
	var $optionsHook     = 'dpc-professional-textopt';
	var $settingsFile    = false;
	var $settings        = array();
	var $wdfIdf          = null;
	var $history_table_name = '';
	var $max_history_items = 10;
	var $ai_module = null;
	var $open_ai_api_key;
	var $open_ai_model;

	function __construct( &$dpc ) {

		$this->dpc          = $dpc;
		$this->moduleTitle  = esc_html__( 'Text optimization', 'delucks-seo' );
		$this->settingsFile = __DIR__ . '/settings.xml';
		$this->settings 	= $this->dpc->getModuleSettings('professional_textopt');
		// Early exit if module is disabled
		if ( ! $this->dpc->moduleIsActive( 'professional_textopt' ) ) {
			return;
		}

		// Get OpenAI settings from metadata module.
		$metadata_settings = $this->dpc->getModuleSettings('basic_metadata');
		$this->open_ai_api_key = $metadata_settings['dpc_open_ai_key'] ?? null;
		$this->open_ai_model = $metadata_settings['dpc_content_editor_ai'] ?? 'gpt-5.2';
        




		// Register AI AJAX actions.
		$this->dpc->registerAjaxAction('dpc_ai_generate_text', array($this, 'ai_generate_text_ajax'));
		$this->dpc->registerAjaxAction('dpc_ai_get_settings', array($this, 'ai_get_settings_ajax'));

		// Initialize AI integration if not already done.
		$this->init_ai_integration();

		// Initialize history table name.
		global $wpdb;
		$this->history_table_name = $wpdb->prefix . 'dpc_ai_history';
		// Register the custom table property on the global $wpdb object.
		$wpdb->dpc_ai_history = $this->history_table_name;
		// Check and create AI History table on admin init.
        add_action('admin_init', array($this, 'maybe_create_history_table'));

		// Create history table on activation.
		register_activation_hook(__FILE__, array($this, 'create_history_table'));

		// Register history AJAX actions.
		$this->dpc->registerAjaxAction('dpc_ai_get_history', array($this, 'ai_get_history_ajax'));
		$this->dpc->registerAjaxAction('dpc_ai_clear_history', array($this, 'ai_clear_history_ajax'));

		add_action('elementor/editor/before_enqueue_scripts', array($this, 'enqueue_elementor_ai_assets'));
	}

	private function init_ai_integration()
	{
		// Only load AI module if API key exists and it hasn't been loaded yet.
		if (is_null($this->ai_module) && !empty($this->open_ai_api_key)) {

			// Include the AI module class file.
			$ai_module_file = __DIR__ . '/include/class-ai-module.php';
			if (file_exists($ai_module_file)) {
				require_once $ai_module_file;
				if (class_exists('DPC_AI_Module')) {
					$this->ai_module = new DPC_AI_Module($this->dpc, $this);
				}
			}
		}

		return $this->ai_module;
	}

	function adminHead() {
		wp_enqueue_script( 'dpc-professional-textopt-settings', plugins_url( 'assets/js/settings.js', __FILE__ ) );

		$this->wdf_idf_init();
		$this->dpc->registerAjaxAction( 'dpc_professional_textopt_wdf_idf_analysis', array( $this, 'wdf_idf_analysis_ajax' ) );
		$this->dpc->registerAjaxAction( 'dpc_professional_textopt_wdf_idf_add_stopword', array( $this, 'wdf_idf_add_stopword_ajax' ) );
		$this->dpc->registerAjaxAction( 'dpc_professional_textopt_wdf_idf_clear_cache', array( $this, 'wdf_idf_clear_cache_ajax' ) );		
	}

	function ai_generate_text_ajax()
	{
		// Check if nonce exists
		if (!isset($_POST['nonce'])) {
			wp_send_json_error('Security check failed: No nonce provided');
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Insufficient permissions', 403 );
		}

		// Verify the nonce with the correct action
		$nonce = sanitize_text_field($_POST['nonce']);
		$verified = wp_verify_nonce($nonce, 'dpc_ai_generate_text');

		if (!$verified) {
			wp_send_json_error('Security check failed: Invalid nonce');
		}

		$prompt = sanitize_textarea_field($_POST['prompt'] ?? '');
		$mode = sanitize_text_field($_POST['mode'] ?? 'generate');
		$selected_text = sanitize_textarea_field($_POST['selectedText'] ?? '');

		if (empty($prompt)) {
			wp_send_json_error('Prompt is required');
		}

		// Check if AI module is initialized
		if (!$this->ai_module) {

			$this->init_ai_integration();

			if (!$this->ai_module) {

				wp_send_json_error('AI module not initialized. Please check API key configuration.');
			}
		}

		try {
			// Call the AI module
			$result = $this->ai_module->generate_text($prompt, $mode, $selected_text);
			
			// Extract text and usage
			$text = $result['text'];
			$usage = $result['usage'];

			// Get current user ID
			$user_id = get_current_user_id();
			$post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

			// Save to history
			$history_id = $this->add_to_history(
				$user_id,
				$post_id,
				$prompt,
				$text,
				$mode,
				$this->open_ai_model,
				$usage['total_tokens'],
				[
					'prompt_tokens' => $usage['prompt_tokens'] ?? 0,
					'completion_tokens' => $usage['completion_tokens'] ?? 0,
				]
			);

			$response_data = [
				'text' => $text,
				'usage' => $usage,
				'finish_reason' => $result['finish_reason'] ?? '',
				'warning' => $result['warning'] ?? '',
			];

			wp_send_json_success($response_data);
		} catch (Exception $e) {
			wp_send_json_error('AI generation error: ' . $e->getMessage());
		}
	}

	function ai_get_settings_ajax()
	{
		check_ajax_referer('dpc_ai_generate_text', 'nonce');

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Insufficient permissions', 403 );
		}

		$settings = array(
			'i18n' => array(
				'ai_generation' => __('Delucks SEO AI Text Generation', 'delucks-seo'),
				'action' => __('Action', 'delucks-seo'),
				'generate' => __('Generate', 'delucks-seo'),
				'rewrite' => __('Rewrite', 'delucks-seo'),
				'expand' => __('Expand', 'delucks-seo'),
				'shorten' => __('Shorten', 'delucks-seo'),
				'rephrase' => __('Rephrase', 'delucks-seo'),
				'prompt' => __('Prompt', 'delucks-seo'),
				'prompt_placeholder' => __('Describe what you want to generate...', 'delucks-seo'),
				'selected_text_context' => __('Selected text will be used as context', 'delucks-seo'),
				'generate_text' => __('Generate Text', 'delucks-seo'),
				'generating' => __('Generating...', 'delucks-seo'),
				'generated_text' => __('Generated Text', 'delucks-seo'),
				'copy' => __('Copy', 'delucks-seo'),
				'replace_selection' => __('Replace Selection', 'delucks-seo'),
				'insert_below' => __('Insert Below', 'delucks-seo'),
				'enter_prompt' => __('Please enter a prompt', 'delucks-seo'),
				'generation_failed' => __('Generation failed', 'delucks-seo'),
				'api_error' => __('API error. Please check your API key.', 'delucks-seo'),
				'copied' => __('Copied to clipboard!', 'delucks-seo'),
				'no_api_key' => __('Please configure OpenAI API key in settings.', 'delucks-seo'),
			),
			'api_key' => !empty($this->open_ai_api_key),
			'model' => $this->open_ai_model,
			'nonce' => wp_create_nonce('dpc_ai_generate_text'),
			'ajax_url' => admin_url('admin-ajax.php')
		);

		wp_send_json_success($settings);
	}

	function hook_admin_enqueue_scripts() {
		echo '<script type="text/javascript">' . "\n";
		echo '	var dpc_professional_textopt_translator = ' . wp_json_encode( $this->getTranslationJs() ) . ";\n";
		// Ensure AI prompts have defaults
		$defaults = [
			'dpc_content_generate_ai_prompt' => 'You’re a professional Copywriter of {{websitedomain}} with 20 years of experience in the website’s topics. Please generate an extensive, unique, and engaging copy text about the following topic: {{content}}',
			'dpc_content_rewrite_ai_prompt' => 'Rewrite the following text without removing any information and maintaining the existing style (e.g. sentence length, tone): {{content}}',
			'dpc_content_expand_ai_prompt'  => 'Describe the following text in more detail and at greater length, maintaining the existing style (e.g. sentence length, tone). Avoid unnecessary filler words: {{content}}',
			'dpc_content_shorten_ai_prompt' => 'Shorten the following text without removing any information and maintaining the existing style (e.g. sentence length, tone): {{content}}',
			'dpc_content_rephrase_ai_prompt'=> 'Rephrase the following text without removing any information and maintaining the existing style (e.g. sentence length, tone): {{content}}',
		];
		$settings_with_defaults = array_merge($defaults, $this->settings);

		echo '	var dpc_professional_textopt_settings 	= ' . wp_json_encode( $settings_with_defaults ) . ";\n";
		echo '	var dpc_textopt_av_countries 			= ' . wp_json_encode( $this->dpc->oFunctions->getLanguages() ) . ";\n";
		echo '</script>' . "\n";
	}

	function getTranslationJs() {
		return array(
			'title'              => esc_html__( 'Title', 'delucks-seo' ),
			'keyword'            => esc_html__( 'Focus-Keyword', 'delucks-seo' ),
			'pleaseEnterKeyword' => esc_html__( 'Please enter a focus keyword first', 'delucks-seo' ),
		);
	}

	/*
	 * WDF*IDF ajax methods */
	function wdf_idf_add_stopword_ajax() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Insufficient permissions', 403 );
		}
		$this->wdfIdf->wdf_idf_add_stopword();
	}
	function wdf_idf_analysis_ajax() {
		check_ajax_referer( 'dpc_wdf_idf', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Insufficient permissions', 403 );
		}
		$this->wdfIdf->wdf_idf_analysis();
	}
	function wdf_idf_clear_cache_ajax() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Insufficient permissions', 403 );
		}
		$this->wdfIdf->clearCache();
	}
	function wdf_idf_init() {
		if ( $this->wdfIdf == null ) {
			include_once __DIR__ . '/include/wdf_idf.php';
			$this->wdfIdf = new DPC_Module_Professional_Textopt_Wdf_Idf( $this->dpc );
		}
	}

	/*
	 * Triggered from index file */
	function executeFrontendActions() {
		if ( isset( $this->settings['feedUseDescriptionAsContent'] ) && $this->settings['feedUseDescriptionAsContent'] == 'on' ) {
			add_action( 'the_content', array( $this, 'feedSetDescriptionAsContent' ) );
		}

		/* Pages in RSS Feed */
		if ( isset( $this->settings['feedIncludePages'] ) && $this->settings['feedIncludePages'] == 'on' ) {
			add_filter( 'posts_where', array( $this, 'rss_page_posts_where' ) );
			add_filter( 'get_lastpostmodified', array( $this, 'rss_page_get_lastpostmodified' ), 10, 2 );
			add_action( 'rss2_ns', array( $this, 'rss_page_feed_true' ) );
			add_action( 'atom_ns', array( $this, 'rss_page_feed_true' ) );
			add_action( 'rdf_ns', array( $this, 'rss_page_feed_true' ) );
			add_action( 'rss2_comments_ns', array( $this, 'rss_page_feed_false' ) );
			add_action( 'atom_comments_ns', array( $this, 'rss_page_feed_false' ) );
		}

		add_filter( 'the_excerpt_rss', array( $this, 'featuredtoRSS' ) );
		add_filter( 'the_content_feed', array( $this, 'featuredtoRSS' ) );
	}

	/*
	 * Triggered from index file */
	function registerWidgets() {}

	/*
	 * Add featured image to rss entries */
	function featuredtoRSS( $content ) {
		if ( has_post_thumbnail( get_the_ID() ) ) {
			$image     = wp_get_attachment_image_src( get_post_thumbnail_id( get_the_ID() ), 'medium' );
			$image_url = $image[0];
			$content   = '<div><img style="width: 100px" src="' . esc_url( $image_url ) . '" alt="" /></div>' . $content;
		}
		return $content;
	}

	/*
	 * Replace post content with description text within rss feeds */
	function feedSetDescriptionAsContent( $content ) {
		if ( is_feed() ) {
			$desc = get_post_meta( get_the_ID(), '_dpc-meta-description', true );
			if (strlen($desc ?? '') > 0) {
				return strip_shortcodes( $desc );
			}
			return strip_shortcodes( wp_trim_words( $content, $num_words = 55, $more = null ) );
		}
		return $content;
	}

	/*
	 * Triggered from index file */
	function initModule() {
		add_action('admin_enqueue_scripts', array( $this, 'adminHead' ) );
	}

	/*
	 * Triggered from index file */
	function adminSettings() {
		$this->dpc->parseSettingsByXml( $this->settingsFile, 'general' );
	}

	/*
	 * Triggered from index file */
	function adminSettingsHead() {
		wp_enqueue_style( 'dpc-professional-textopt-settings', plugins_url( 'assets/css/settings.css', __FILE__ ) );
	}

	/*
	 * Triggered from index file */
	function executeBackendActions() {
		add_action( 'admin_enqueue_scripts', array( &$this, 'hook_admin_enqueue_scripts' ), 5 );
	}

	function printScripts() {
		wp_enqueue_style( 'dpc-textopt-frontend', plugins_url( 'assets/css/frontend.css', __FILE__ ), array(), DPC_VERSION );
	}

	/*
	 * Add pages to RSS Feeds */
	function rss_page_posts_where( $var ) {
		if ( ! is_feed() ) {
			return $var;
		}
		global $table_prefix;
		$find    = $table_prefix . 'posts.post_type = \'post\''; // find where the query filters by post_type
		$replace = '(' . $find . ' OR ' . $table_prefix . 'posts.post_type = \'page\')';
		return str_replace( $find, $replace, $var );
	}

	function rss_page_get_lastpostmodified( $lastpostmodified, $timezone ) {
		global $ma_feed, $wpdb;

		if ( ! ( $ma_feed ) ) {
			return $lastpostmodified;
		}

		$lastpostmodified = $wpdb->get_var( "SELECT post_modified_gmt FROM $wpdb->posts WHERE post_status = 'publish' AND (post_type = 'post' OR post_type = 'page') ORDER BY post_modified_gmt DESC LIMIT 1" );
		$lastpostdate     = $wpdb->get_var( "SELECT post_date_gmt FROM $wpdb->posts WHERE post_status = 'publish' AND (post_type = 'post' OR post_type = 'page') ORDER BY post_date_gmt DESC LIMIT 1" );
		if ( $lastpostdate > $lastpostmodified ) {
			$lastpostmodified = $lastpostdate;
		}
		return $lastpostmodified;
	}

	function rss_page_feed_true() {
		global $ma_feed;
		$ma_feed = true;
	}
	function rss_page_feed_false() {
		global $ma_feed;
		$ma_feed = false;
	}

	function getLang( $objectID = 0 ) {
		$lang = $this->dpc->oFunctions->getPostLang( $objectID, false );
		$lang = substr( $lang, 0, ( strpos( $lang, '_' ) ? strpos( $lang, '_' ) : 2 ) );
		return $lang;
	}

	function edit_page_metabox_context( $post ) {
		if ( isset( $this->settings['activateWdfIdf'] ) && $this->settings['activateWdfIdf'] == 'on' ) {
			include_once __DIR__ . '/include/wdf_idf.php';
			$wdfIdf = new DPC_Module_Professional_Textopt_Wdf_Idf( $this->dpc );
			$wdfIdf->wdf_idf_metabox_callback( $post );
		}
	}


	function modalEnqueueStyles() {
		wp_enqueue_style( 'dpc-professional-textopt-modalstyles', plugins_url( 'assets/css/modal.css', __FILE__ ) );
	}
	function modalEnqueueScripts() {
		wp_enqueue_script( 'dpc-basic-textopt-modal', plugins_url( 'assets/js/modal.js', __FILE__ ), array( 'jquery' ), DPC_VERSION, true );
		$translations          = $this->getModalTranslationJs();
		$translations['nonce'] = wp_create_nonce( 'dpc_wdf_idf' );
		wp_localize_script(
			'dpc-basic-textopt-modal',
			'dpc_professional_textopt_wdf_idf_translator',
			$translations
		);
	}


	function getModalTranslationJs() {
		return array(
			'Keyword'                   => esc_html__( 'Keyword', 'delucks-seo' ),
			'Density'                   => esc_html__( 'Density', 'delucks-seo' ),
			'Frequency'                 => esc_html__( 'Frequency', 'delucks-seo' ),
			'Copy results to clipboard' => esc_html__( 'Copy results to clipboard', 'delucks-seo' ),
			'matches'                   => esc_html__( 'matches', 'delucks-seo' ),
			'on'                        => esc_html__( 'on', 'delucks-seo' ),
			'sites'                     => esc_html__( 'sites', 'delucks-seo' ),
			'wdfIdfScore'               => esc_html__( 'wdf*idf score', 'delucks-seo' ),
			'AddToStopwords'            => esc_html__( 'Add to stopwords', 'delucks-seo' ),
			'short'                     => esc_html__( 'short', 'delucks-seo' ),
			'ideal'                     => esc_html__( 'ideal', 'delucks-seo' ),
			'keywordMissing'            => esc_html__( 'Keyword not yet used in metadata, please mention it.', 'delucks-seo' ),
			'keywordFound'              => esc_html__( 'Keyword used in metadata.', 'delucks-seo' ),
			'alertFocusKey'             => esc_html__( 'Please define a focus keyword.', 'delucks-seo' ),
		);
	}

	function modalTab() {
		echo '<span class="dpc-modal-tab dpc-modal-tab-trigger ' . esc_attr( isset( $_GET['tab'] ) && $_GET['tab'] == 'text' ? 'active' : '' ) . '" id="tab-' . esc_attr( $this->optionsHook ) . '">' . esc_html( $this->moduleTitle ) . '</span>';
	}

	function modalBody()
	{
		echo '<div class="dpc-modal-content ' . (isset($_GET['tab']) && $_GET['tab'] == 'text' ? 'active' : '') . '" id="content-' . esc_attr($this->optionsHook) . '">';
		$this->dpc->new_parseSettingsByXml($this->settingsFile, 'modal', false, true, false, $this->dpc->modal->meta);

		// Add AI section if enabled
		if ($this->ai_module) {
			echo '<div class="dpc-ai-modal-section">';
			echo '<h3>' . esc_html__('Delucks SEO AI Text Generation', 'delucks-seo') . '</h3>';
			// Todo: More AI controls to be added here here
			echo '</div>';
		}

		echo '</div>';
	}

	function modalSave() {
		if (isset($_POST['dpc-competitor-sites']) && strlen($_POST['dpc-competitor-sites'] ?? '') > 0) {
			$sites = array();
			foreach ( explode( ',', $_POST['dpc-competitor-sites'] ) as $k => $v ) {
				$sites[] = array( 'url' => esc_url_raw( $v ) );
			}
			update_post_meta( intval( $_POST['dpc_current_id'] ), '_dpc-competitor-sites', $sites );
		} else {
			update_post_meta( intval( $_POST['dpc_current_id'] ), '_dpc-competitor-sites', array() );
		}

		// update status
		$status = get_post_meta( intval( $_POST['dpc_current_id'] ), '_delucks-seo-status', true );
		$status = is_array( $status ) ? $status : array();
		if (isset($_POST['dpc-competitor-sites']) && strlen($_POST['dpc-competitor-sites'] ?? '') > 0) {
			$status['text'] = 2;
		} else {
			$status['text'] = 1; }
		update_post_meta( intval( $_POST['dpc_current_id'] ), '_delucks-seo-status', $status );
	}

	function maybe_create_history_table()
	{
		// Only check on admin pages
		if (!is_admin()) {
			return;
		}

		// Check if table exists
		if (!$this->history_table_exists()) {
			// Table doesn't exist, create it
			$this->create_history_table();

			// Add admin notice
			add_action('admin_notices', function () {
				echo '<div class="notice notice-success is-dismissible"><p>' .
					__('Delucks SEO AI History table created successfully.', 'delucks-seo') .
					'</p></div>';
			});
		}
	}

	/**
	 * Checks if the AI history table exists.
	 * 
	 * @return bool True if table exists, false otherwise.
	 */
	function history_table_exists() {
		global $wpdb;
		// Check if we've already cached the existence in this request.
		if ( ! empty( $wpdb->tables ) && in_array( 'dpc_ai_history', $wpdb->tables ) ) {
			return true;
		}

		$table_name = $this->history_table_name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) ) === $table_name ) {
			// Cache the result for subsequent checks during this request.
			if ( is_array( $wpdb->tables ) && ! in_array( 'dpc_ai_history', $wpdb->tables ) ) {
				$wpdb->tables[] = 'dpc_ai_history';
			}
			return true;
		}

		return false;
	}

	function create_history_table()
	{
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$this->history_table_name} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			user_id bigint(20) NOT NULL,
			post_id bigint(20) DEFAULT NULL,
			prompt text NOT NULL,
			generated_text longtext NOT NULL,
			mode varchar(50) DEFAULT 'generate',
			model varchar(100) DEFAULT NULL,
			total_tokens int(11) DEFAULT NULL,
			prompt_tokens int(11) DEFAULT NULL,
			completion_tokens int(11) DEFAULT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY user_id (user_id),
			KEY post_id (post_id),
			KEY created_at (created_at)
		) $charset_collate;";

		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		dbDelta($sql);
	}

	function ai_get_history_ajax()
	{
		check_ajax_referer('dpc_ai_generate_text', 'nonce');

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Insufficient permissions', 403 );
		}

		$user_id = get_current_user_id();
		$history = $this->get_user_history($user_id);

		wp_send_json_success($history);
	}

	function ai_clear_history_ajax()
	{
		check_ajax_referer('dpc_ai_generate_text', 'nonce');

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Insufficient permissions', 403 );
		}

		$user_id = get_current_user_id();
		$cleared = $this->clear_user_history($user_id);

		wp_send_json_success(array(
			'message' => __('History cleared successfully', 'delucks-seo'),
			'cleared' => $cleared
		));
	}

	function add_to_history($user_id, $post_id, $prompt, $generated_text, $mode, $model, $total_tokens = null, $token_breakdown = [])
	{
		global $wpdb;

		// Check if table exists before inserting
		if (!$this->history_table_exists()) {
			return false;
		}

		// First, check if we need to remove old items
		$count = $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$this->history_table_name} WHERE user_id = %d",
			$user_id
		));

		if ($count >= $this->max_history_items) {
			// Remove oldest entries
			$oldest_ids = $wpdb->get_col($wpdb->prepare(
				"SELECT id FROM {$this->history_table_name} 
             WHERE user_id = %d 
             ORDER BY created_at ASC 
             LIMIT %d",
				$user_id,
				$count - $this->max_history_items + 1
			));

			if (!empty($oldest_ids)) {
				$wpdb->query($wpdb->prepare(
					"DELETE FROM {$this->history_table_name} 
                 WHERE id IN (" . implode(',', array_fill(0, count($oldest_ids), '%d')) . ")",
					...$oldest_ids
				));
			}
		}

		// Insert new history item
		$wpdb->insert(
			$this->history_table_name,
			array(
				'user_id' => $user_id,
				'post_id' => $post_id,
				'prompt' => $prompt,
				'generated_text' => $generated_text,
				'mode' => $mode,
				'model' => $model,
				'total_tokens' => $total_tokens,
				'prompt_tokens' => $token_breakdown['prompt_tokens'] ?? null,
				'completion_tokens' => $token_breakdown['completion_tokens'] ?? null,
				'created_at' => current_time('mysql')
			),
			array(
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
				'%d',
				'%d',
				'%s'
			)
		);

		return $wpdb->insert_id;
	}

	function get_user_history($user_id, $limit = 10)
	{
		global $wpdb;

		// Check if table exists before querying
		if (!$this->history_table_exists()) {
			// Table doesn't exist, return empty array
			return array();
		}

		$results = $wpdb->get_results($wpdb->prepare(
			"SELECT * FROM {$this->history_table_name} 
             WHERE user_id = %d 
             ORDER BY created_at DESC 
             LIMIT %d",
			$user_id,
			$limit
		));

		// Format results
		$history = array();
		foreach ($results as $item) {
			$history[] = array(
				'id' => $item->id,
				'prompt' => $item->prompt,
				'generated_text' => $item->generated_text,
				'mode' => $item->mode,
				'model' => $item->model,
				'total_tokens' => $item->total_tokens,
				'prompt_tokens' => $item->prompt_tokens,
				'completion_tokens' => $item->completion_tokens,
				'created_at' => $item->created_at,
				'time_ago' => human_time_diff(strtotime($item->created_at), current_time('timestamp')),
				'post_title' => $item->post_id ? get_the_title($item->post_id) : null
			);
		}

		return $history;
	}

	function clear_user_history($user_id)
	{
		global $wpdb;

		return $wpdb->delete(
			$this->history_table_name,
			array('user_id' => $user_id),
			array('%d')
		);
	}

	function ensure_history_table_exists()
	{
		// Check if table exists
		if (!$this->history_table_exists()) {
			// Table doesn't exist, create it
			$this->create_history_table();
		}
	}

	function get_last_history($user_id)
	{
		global $wpdb;

		if (!$this->history_table_exists()) {
			return null;
		}

		return $wpdb->get_row($wpdb->prepare(
			"SELECT * FROM {$this->history_table_name} 
         WHERE user_id = %d 
         ORDER BY created_at DESC 
         LIMIT 1",
			$user_id
		), ARRAY_A);
	}

	public function enqueue_elementor_ai_assets()
	{

		wp_enqueue_script(
			'dpc-elementor-ai',
			plugins_url('assets/js/elementor-integration.js', __FILE__),
			array('jquery'),
			DPC_VERSION,
			true
		);

		// Ensure AI prompts have defaults
		$defaults = [
			'dpc_content_generate_ai_prompt' => 'You’re a professional Copywriter of {{websitedomain}} with 20 years of experience in the website’s topics. Please generate an extensive, unique, and engaging copy text about the following topic: {{content}}',
			'dpc_content_rewrite_ai_prompt' => 'Rewrite the following text without removing any information and maintaining the existing style (e.g. sentence length, tone): {{content}}',
			'dpc_content_expand_ai_prompt'  => 'Describe the following text in more detail and at greater length, maintaining the existing style (e.g. sentence length, tone). Avoid unnecessary filler words: {{content}}',
			'dpc_content_shorten_ai_prompt' => 'Shorten the following text without removing any information and maintaining the existing style (e.g. sentence length, tone): {{content}}',
			'dpc_content_rephrase_ai_prompt'=> 'Rephrase the following text without removing any information and maintaining the existing style (e.g. sentence length, tone): {{content}}',
		];
		$settings_with_defaults = array_merge($defaults, $this->settings);

		wp_localize_script(
			'dpc-elementor-ai',
			'dpc_professional_textopt_settings',
			$settings_with_defaults
		);
	}

	function initXMLText() {
		esc_html__( 'Text optimization', 'delucks-seo' );
		esc_html__( 'Create more relevant contents. The text analysis tells you when editing contents below the editor which keywords you should mention, which Google may expect as relevant for your keyword.', 'delucks-seo' );
		esc_html__( 'Activate the Text Optimization to see a keyword field in your editor. There, you get recommendations while filling in your focus keyword.', 'delucks-seo' );
		esc_html__( 'Activated', 'delucks-seo' );
		esc_html__( 'Deactivated', 'delucks-seo' );
		esc_html__( 'Upgrade to the Suite-license to activate the text optimization (semantic and wdf*idf analysis) here', 'delucks-seo' );
		esc_html__( 'More about the text optimization', 'delucks-seo' );
		esc_html__( 'Include pages in RSS feeds', 'delucks-seo' );
		esc_html__( 'Use description as content within RSS feeds', 'delucks-seo' );
		esc_html__( 'Restore Link-Title field in editor', 'delucks-seo' );
		esc_html__( 'Activate content optimization (semantic and wdf*idf analysis)', 'delucks-seo' );
		esc_html__( 'Search Engine', 'delucks-seo' );
		esc_html__( 'Stopwords for content optimization', 'delucks-seo' );
		esc_html__( 'Also consider stop words of URL optimization', 'delucks-seo' );
		esc_html__( 'Stopwords are expletives like „a, one, the“ which are not interesting for SEO. You can set up that the stopword lists from the URLs module can be used here (we prepared lists in English and German in the Standard Settings for you). You can also add your own stopwords above this field. In the content editor you can add unnecessary words to the stopwords list by clicking on the red „remove“-icon.', 'delucks-seo' );
		esc_html__( 'Clear search result cache', 'delucks-seo' );
		esc_html__( 'Maximum keywords in list', 'delucks-seo' );
		esc_html__( 'Caching time for results in minutes', 'delucks-seo' );
		esc_html__( 'Minimum keyword length', 'delucks-seo' );
		esc_html__( 'Minimum keyword count', 'delucks-seo' );
		esc_html__( 'Activate shortcode and filter menu for persona/ topic based content', 'delucks-seo' );
		esc_html__( 'Personas', 'delucks-seo' );
		esc_html__( 'Here you can add multiple Schema.org data for any location within your page/post', 'delucks-seo' );
		esc_html__( 'Add location data', 'delucks-seo' );
		esc_html__( 'Company name', 'delucks-seo' );
		esc_html__( 'Street, house number', 'delucks-seo' );
		esc_html__( 'Zipcode', 'delucks-seo' );
		esc_html__( 'City', 'delucks-seo' );
		esc_html__( 'Country', 'delucks-seo' );
		esc_html__( 'E-Mail address', 'delucks-seo' );
		esc_html__( 'Phone number', 'delucks-seo' );
		esc_html__( 'Fax number', 'delucks-seo' );
		esc_html__( 'Opened', 'delucks-seo' );
		esc_html__( 'Mon', 'delucks-seo' );
		esc_html__( 'Tue', 'delucks-seo' );
		esc_html__( 'Wed', 'delucks-seo' );
		esc_html__( 'Thu', 'delucks-seo' );
		esc_html__( 'Fri', 'delucks-seo' );
		esc_html__( 'Sat', 'delucks-seo' );
		esc_html__( 'Sun', 'delucks-seo' );
		esc_html__( 'from', 'delucks-seo' );
		esc_html__( 'until', 'delucks-seo' );
		esc_html__( 'Time format settings', 'delucks-seo' );
		esc_html__( 'Add site', 'delucks-seo' );
		esc_html__( 'Competitor URL', 'delucks-seo' );
		/* translators: 
		* %1$s - Text section name
		* %2$s - Target word count 
		* %3$s - Allowed word count variance
		* %4$s - Actual word count
		*/
		esc_html__( 'Text %1$s (Target: %2$s words +/- %3$s, Is: %4$s words)', 'delucks-seo' );
		esc_html__( 'Paste on the left URLs of your competitors for the same topic. Therefore click on the search results button and have a look of the competitors in Google. Check if their content or offer is similar to yours, copy their URLs then and paste them by clicking on the add site button. After you pasted all links to your competitors (at least 2 recommended), click on the compare sites button to see, which words Google expects in your content. The words which are highlighted with a red cross are not in your context yet and should be mentioned, if they fit in your text. If a word does not fit at all, add it to the stopword (ignore) list by clicking on the red icon on the right. All words which are orange, could be mentioned more often. All green words are already good.', 'delucks-seo' );
		esc_html__( 'Competitors', 'delucks-seo' );   // @todo
		esc_html__( 'Words', 'delucks-seo' );         // @todo
		esc_html__( 'Structure', 'delucks-seo' );     // @todo
		esc_html__( 'Competitor URL or comma separated URLs', 'delucks-seo' );
		esc_html__( 'Readability', 'delucks-seo' );
		esc_html__( 'Word count', 'delucks-seo' );
		esc_html__( 'Heading 3', 'delucks-seo' );
		esc_html__( 'Heading 2', 'delucks-seo' );
		esc_html__( 'Gap Analysis', 'delucks-seo' );
		esc_html__( 'Compare sites', 'delucks-seo' );
		esc_html__( 'Search results', 'delucks-seo' );
		esc_html__( 'Competitor sites', 'delucks-seo' );
		esc_html__( 'Content optimizer prompt', 'delucks-seo' );
		esc_html__( 'Find your competitors prompt', 'delucks-seo' );
		esc_html__( 'Enter your custom competitors And text optimization prompts:', 'delucks-seo' );
		esc_html__('Give me 10 competitor URLs for the keyword', 'delucks-seo' );
		esc_html__('in', 'delucks-seo' );
		esc_html__('comma-separated.', 'delucks-seo' );
		esc_html__('Perform a WDF*IDF analysis on the keyword', 'delucks-seo' );
		esc_html__('and add the missing terms to the following text. Mark your changes in bold. Here is the text:', 'delucks-seo' );
		esc_html__('Delucks SEO AI Text Generation Settings', 'delucks-seo');
		esc_html__('OpenAI API Key', 'delucks-seo');
		esc_html__('Metadata AI', 'delucks-seo');
		esc_html__('Max Tokens per Request', 'delucks-seo');
		esc_html__('Enable Gutenberg Integration', 'delucks-seo');
		esc_html__('Enable Elementor Integration', 'delucks-seo');
	}
}
