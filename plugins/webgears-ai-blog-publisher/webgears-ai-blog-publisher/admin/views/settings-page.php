<?php
/**
 * Settings page (gear icon): AI & Writing, Images, Help. Everything that is set once.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wgbp_options = get_option( 'wgbp_settings', array() );
$wgbp_options = is_array( $wgbp_options ) ? $wgbp_options : array();
$wgbp_is_pro  = WGBP_Addons::is_pro_active();
$wgbp_model   = $wgbp_options['model'] ?? 'gpt-4o-mini';

$wgbp_tabs = array(
	'ai'     => __( 'AI & Writing', 'webgears-ai-blog-publisher' ),
	'images' => __( 'Images', 'webgears-ai-blog-publisher' ),
);
if ( $wgbp_is_pro && has_action( 'wgbp_pro_rss_ui' ) ) {
	$wgbp_tabs['rss'] = __( 'RSS Import', 'webgears-ai-blog-publisher' );
}
$wgbp_tabs['help'] = __( 'Help', 'webgears-ai-blog-publisher' );

$wgbp_models = array(
	__( 'Recommended', 'webgears-ai-blog-publisher' )                              => array(
		'gpt-4.1-mini' => __( 'gpt-4.1-mini — good quality, fast, low cost', 'webgears-ai-blog-publisher' ),
		'gpt-4.1'      => __( 'gpt-4.1 — higher quality', 'webgears-ai-blog-publisher' ),
	),
	__( 'Other models', 'webgears-ai-blog-publisher' )                             => array(
		'gpt-4.1-nano' => __( 'gpt-4.1-nano — cheapest, simpler texts', 'webgears-ai-blog-publisher' ),
		'gpt-4o-mini'  => __( 'gpt-4o-mini — fast and cheap', 'webgears-ai-blog-publisher' ),
		'gpt-4o'       => 'gpt-4o',
	),
	__( 'Thinking models (slower, more expensive)', 'webgears-ai-blog-publisher' ) => array(
		'gpt-5-mini' => 'gpt-5-mini',
		'gpt-5'      => __( 'gpt-5 — best quality, slowest', 'webgears-ai-blog-publisher' ),
		'o4-mini'    => 'o4-mini',
	),
);

// AI service: OpenAI or Google Gemini.
$wgbp_provider   = WGBP_AI::provider( $wgbp_options );
$wgbp_has_openai = ! empty( $wgbp_options['openai_api_key'] );
$wgbp_has_gemini = ! empty( $wgbp_options['gemini_api_key'] );

// Which Gemini models can the saved key use? Asked once, then remembered for 6 hours.
$wgbp_gemini_model     = WGBP_Gemini_Client::normalize_model( $wgbp_options['gemini_model'] ?? '' );
$wgbp_gemini_catalog   = WGBP_Gemini_Client::get_allowed_models();
$wgbp_gemini_available = null; // null = not checked.
$wgbp_gemini_state     = '';   // '' | changed | unverified | none.
$wgbp_gemini_error     = '';
if ( 'gemini' === $wgbp_provider && $wgbp_has_gemini ) {
	$wgbp_gemini   = new WGBP_Gemini_Client( $wgbp_options );
	$wgbp_reported = $wgbp_gemini->get_available_models();
	if ( is_wp_error( $wgbp_reported ) ) {
		$wgbp_gemini_state = 'unverified';
		$wgbp_gemini_error = $wgbp_reported->get_error_message();
	} else {
		$wgbp_gemini_available = $wgbp_reported;
		$wgbp_resolved         = $wgbp_gemini->resolve_model( $wgbp_gemini_model );
		if ( is_wp_error( $wgbp_resolved ) ) {
			$wgbp_gemini_state = 'none';
		} elseif ( $wgbp_resolved !== $wgbp_gemini_model ) {
			$wgbp_gemini_state = 'changed';
			$wgbp_gemini_model = $wgbp_resolved;
		}
	}
}
$wgbp_gemini_usable = is_array( $wgbp_gemini_available ) ? count( array_intersect( $wgbp_gemini_catalog, $wgbp_gemini_available ) ) : 0;
$wgbp_gemini_info   = WGBP_Gemini_Client::model_info( $wgbp_gemini_model );
$wgbp_check_url     = wp_nonce_url( admin_url( 'admin-post.php?action=wgbp_check_gemini_models' ), 'wgbp_check_gemini_models' );

$wgbp_next_run = WGBP_Scheduler::get_next_run();
?>

<div class="wrap wgbp-wrap">
	<?php WGBP_Admin::render_header( 'settings' ); ?>

	<?php WGBP_Admin::restore_notices(); ?>
	<?php settings_errors( 'wgbp_settings' ); ?>
	<?php settings_errors( 'general' ); ?>

	<div class="wgbp-subtabs wgbp-settings-tabs" role="tablist">
		<?php foreach ( $wgbp_tabs as $wgbp_key => $wgbp_label ) : ?>
			<button type="button" data-tab="<?php echo esc_attr( $wgbp_key ); ?>"<?php echo 'ai' === $wgbp_key ? ' class="is-active"' : ''; ?>><?php echo esc_html( $wgbp_label ); ?></button>
		<?php endforeach; ?>
	</div>

	<form method="post" action="options.php" id="wgbp-settings-form">
		<?php settings_fields( 'wgbp_settings_group' ); ?>

		<!-- ============================================================ AI & WRITING -->
		<div class="wgbp-panel is-active" id="wgbp-tab-ai">

			<div class="wgbp-card">
				<div class="wgbp-card-h">
					<div class="wgbp-grow">
						<h2><?php echo esc_html__( 'AI service', 'webgears-ai-blog-publisher' ); ?></h2>
						<p><?php echo esc_html__( 'Who writes your posts. Choose one and paste its key. You can switch at any time.', 'webgears-ai-blog-publisher' ); ?></p>
					</div>
					<?php
					foreach ( array(
						'openai' => $wgbp_has_openai,
						'gemini' => $wgbp_has_gemini,
					) as $wgbp_for => $wgbp_saved ) :
						?>
						<span class="wgbp-status wgbp-provider-status" data-provider="<?php echo esc_attr( $wgbp_for ); ?>"<?php echo $wgbp_for !== $wgbp_provider ? ' hidden' : ''; ?>>
							<span class="wgbp-dot<?php echo $wgbp_saved ? '' : ' is-off'; ?>"></span><?php echo $wgbp_saved ? esc_html__( 'Key saved', 'webgears-ai-blog-publisher' ) : esc_html__( 'Not connected', 'webgears-ai-blog-publisher' ); ?>
						</span>
					<?php endforeach; ?>
				</div>
				<div class="wgbp-card-b">
					<div class="wgbp-field">
						<div class="wgbp-choices" id="wgbp-ai-provider">
							<label class="wgbp-choice<?php echo 'openai' === $wgbp_provider ? ' is-checked' : ''; ?>">
								<input type="radio" name="wgbp_settings[ai_provider]" value="openai" <?php checked( $wgbp_provider, 'openai' ); ?>>
								<b>OpenAI (ChatGPT)</b>
								<span><?php echo esc_html__( 'Very steady quality. You pay OpenAI per use, usually cents per post.', 'webgears-ai-blog-publisher' ); ?></span>
							</label>
							<label class="wgbp-choice<?php echo 'gemini' === $wgbp_provider ? ' is-checked' : ''; ?>">
								<input type="radio" name="wgbp_settings[ai_provider]" value="gemini" <?php checked( $wgbp_provider, 'gemini' ); ?>>
								<b>Google Gemini <span class="wgbp-badge wgbp-badge-freetier"><?php echo esc_html__( 'Free tier', 'webgears-ai-blog-publisher' ); ?></span></b>
								<span><?php echo esc_html__( 'Free for most Google accounts, with daily limits. Paid use is possible too.', 'webgears-ai-blog-publisher' ); ?></span>
							</label>
						</div>
					</div>

					<!-- OpenAI -->
					<div class="wgbp-provider-section" data-provider="openai"<?php echo 'openai' !== $wgbp_provider ? ' hidden' : ''; ?>>
					<div class="wgbp-field">
						<label for="wgbp-openai-key"><?php echo esc_html__( 'OpenAI API key', 'webgears-ai-blog-publisher' ); ?></label>
						<span class="wgbp-key-wrap">
							<input type="password" id="wgbp-openai-key" name="wgbp_settings[openai_api_key]" value="<?php echo esc_attr( $wgbp_options['openai_api_key'] ?? '' ); ?>" autocomplete="off" spellcheck="false">
							<button type="button" class="button-link wgbp-show-key" data-target="wgbp-openai-key"><?php echo esc_html__( 'Show', 'webgears-ai-blog-publisher' ); ?></button>
						</span>
						<p class="description"><?php echo esc_html__( 'Get a key at', 'webgears-ai-blog-publisher' ); ?> <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener">platform.openai.com/api-keys</a>. <?php echo esc_html__( 'The key is stored on your site only.', 'webgears-ai-blog-publisher' ); ?></p>
					</div>

					<div class="wgbp-field">
						<label for="wgbp_model_select"><?php echo esc_html__( 'Model', 'webgears-ai-blog-publisher' ); ?></label>
						<select name="wgbp_settings[model]" id="wgbp_model_select">
							<?php
							$wgbp_known = false;
							foreach ( $wgbp_models as $wgbp_group => $wgbp_list ) :
								?>
								<optgroup label="<?php echo esc_attr( $wgbp_group ); ?>">
									<?php
									foreach ( $wgbp_list as $wgbp_value => $wgbp_text ) :
										$wgbp_known = $wgbp_known || $wgbp_value === $wgbp_model;
										?>
										<option value="<?php echo esc_attr( $wgbp_value ); ?>" <?php selected( $wgbp_model, $wgbp_value ); ?>><?php echo esc_html( $wgbp_text ); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
							<?php if ( ! $wgbp_known ) : ?>
								<option value="<?php echo esc_attr( $wgbp_model ); ?>" selected><?php echo esc_html( $wgbp_model ); ?></option>
							<?php endif; ?>
						</select>
						<div class="wgbp-model-info" id="wgbp-model-info-normal"><?php echo esc_html__( 'A good choice for blog posts: quick answers and low cost per post.', 'webgears-ai-blog-publisher' ); ?></div>
						<div class="wgbp-model-info is-warning" id="wgbp_model_warning">
							<strong><?php echo esc_html__( 'This model thinks before it writes.', 'webgears-ai-blog-publisher' ); ?></strong>
							<?php echo esc_html__( 'Often better structure, but slower and more expensive. At least 8000 tokens are used automatically.', 'webgears-ai-blog-publisher' ); ?>
						</div>
					</div>
					</div>

					<!-- Google Gemini -->
					<div class="wgbp-provider-section" data-provider="gemini"<?php echo 'gemini' !== $wgbp_provider ? ' hidden' : ''; ?>>
					<div class="wgbp-field">
						<label for="wgbp-gemini-key"><?php echo esc_html__( 'Gemini API key', 'webgears-ai-blog-publisher' ); ?></label>
						<span class="wgbp-key-wrap">
							<input type="password" id="wgbp-gemini-key" name="wgbp_settings[gemini_api_key]" value="<?php echo esc_attr( $wgbp_options['gemini_api_key'] ?? '' ); ?>" autocomplete="off" spellcheck="false">
							<button type="button" class="button-link wgbp-show-key" data-target="wgbp-gemini-key"><?php echo esc_html__( 'Show', 'webgears-ai-blog-publisher' ); ?></button>
						</span>
						<p class="description"><?php echo esc_html__( 'Get a free key at', 'webgears-ai-blog-publisher' ); ?> <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">aistudio.google.com</a> <?php echo esc_html__( '(sign in with a Google account, then “Create API key”).', 'webgears-ai-blog-publisher' ); ?> <?php echo esc_html__( 'The key is stored on your site only.', 'webgears-ai-blog-publisher' ); ?></p>
					</div>

					<div class="wgbp-field">
						<label for="wgbp-gemini-model"><?php echo esc_html__( 'Model', 'webgears-ai-blog-publisher' ); ?></label>
						<select name="wgbp_settings[gemini_model]" id="wgbp-gemini-model">
							<?php foreach ( WGBP_Gemini_Client::get_model_catalog() as $wgbp_group ) : ?>
								<optgroup label="<?php echo esc_attr( $wgbp_group['label'] ); ?>">
									<?php
									foreach ( $wgbp_group['models'] as $wgbp_id => $wgbp_info ) :
										$wgbp_off = is_array( $wgbp_gemini_available ) && ! in_array( $wgbp_id, $wgbp_gemini_available, true );
										$wgbp_txt = $wgbp_id . ' — ' . $wgbp_info['label'] . ( $wgbp_off ? ' — ' . __( 'not available to this key', 'webgears-ai-blog-publisher' ) : '' );
										?>
										<option value="<?php echo esc_attr( $wgbp_id ); ?>" data-desc="<?php echo esc_attr( $wgbp_info['desc'] ); ?>" <?php selected( $wgbp_gemini_model, $wgbp_id ); ?> <?php disabled( $wgbp_off ); ?>><?php echo esc_html( $wgbp_txt ); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
							<?php if ( null === $wgbp_gemini_info ) : ?>
								<optgroup label="<?php echo esc_attr__( 'Other', 'webgears-ai-blog-publisher' ); ?>">
									<option value="<?php echo esc_attr( $wgbp_gemini_model ); ?>" data-desc="<?php echo esc_attr__( 'Not in the list above, but your key can use it.', 'webgears-ai-blog-publisher' ); ?>" selected><?php echo esc_html( $wgbp_gemini_model ); ?></option>
								</optgroup>
							<?php endif; ?>
						</select>
						<div class="wgbp-model-info" id="wgbp-gemini-model-info"><?php echo esc_html( $wgbp_gemini_info ? $wgbp_gemini_info['desc'] : '' ); ?></div>

						<?php if ( 'changed' === $wgbp_gemini_state ) : ?>
							<div class="wgbp-model-info is-warning">
								<?php
								/* translators: %s: model ID */
								echo esc_html( sprintf( __( 'The model you chose is not available to this key, so %s is used instead. Save to keep this choice.', 'webgears-ai-blog-publisher' ), $wgbp_gemini_model ) );
								?>
							</div>
						<?php elseif ( 'unverified' === $wgbp_gemini_state ) : ?>
							<div class="wgbp-model-info is-warning">
								<strong><?php echo esc_html__( 'Could not check which models your key can use.', 'webgears-ai-blog-publisher' ); ?></strong>
								<?php echo esc_html( $wgbp_gemini_error ); ?>
							</div>
						<?php elseif ( 'none' === $wgbp_gemini_state ) : ?>
							<div class="wgbp-model-info is-warning">
								<strong><?php echo esc_html__( 'Your key cannot use any of these models.', 'webgears-ai-blog-publisher' ); ?></strong>
								<?php echo esc_html__( 'Posts cannot be written until Google gives the key access. Check the key in Google AI Studio or create a new one.', 'webgears-ai-blog-publisher' ); ?>
							</div>
						<?php endif; ?>

						<p class="description">
							<?php if ( is_array( $wgbp_gemini_available ) ) : ?>
								<span class="dashicons dashicons-yes-alt wgbp-ok-icon" aria-hidden="true"></span>
								<?php
								/* translators: 1: number of usable models, 2: number of models in the list */
								echo esc_html( sprintf( __( 'Checked with Google: your key can use %1$d of the %2$d models. The others are greyed out.', 'webgears-ai-blog-publisher' ), $wgbp_gemini_usable, count( $wgbp_gemini_catalog ) ) );
								?>
							<?php elseif ( 'gemini' === $wgbp_provider && $wgbp_has_gemini ) : ?>
								<?php echo esc_html__( 'All models are shown without a check.', 'webgears-ai-blog-publisher' ); ?>
							<?php else : ?>
								<?php echo esc_html__( 'After you save the key, the plugin asks Google which models it can use and greys out the others.', 'webgears-ai-blog-publisher' ); ?>
							<?php endif; ?>
							<?php if ( 'gemini' === $wgbp_provider && $wgbp_has_gemini ) : ?>
								<a href="<?php echo esc_url( $wgbp_check_url ); ?>"><?php echo esc_html__( 'Check again', 'webgears-ai-blog-publisher' ); ?></a>
							<?php endif; ?>
						</p>
					</div>

					<div class="wgbp-note">
						<strong><?php echo esc_html__( 'The Gemini free tier: what to know', 'webgears-ai-blog-publisher' ); ?></strong>
						<ul>
							<li><?php echo esc_html__( 'No credit card is needed: create a key in Google AI Studio and paste it here.', 'webgears-ai-blog-publisher' ); ?></li>
							<li><?php echo esc_html__( 'There are limits per minute and per day, for each Google project and model. One post is one request (two when the image search words come from AI). One post a day fits easily.', 'webgears-ai-blog-publisher' ); ?></li>
							<li><?php echo esc_html__( 'Daily limits reset at midnight Pacific time (US). When a limit is reached, the topic is marked Failed and you can try it again later.', 'webgears-ai-blog-publisher' ); ?></li>
							<li><?php echo esc_html__( 'Preview models have lower limits. Google can change the free limits and models at any time.', 'webgears-ai-blog-publisher' ); ?></li>
							<li><?php echo esc_html__( 'On the free tier Google may use what you send to improve its products, so do not put private data in topics or instructions. With billing turned on (paid tier) this does not apply.', 'webgears-ai-blog-publisher' ); ?></li>
						</ul>
						<p class="wgbp-note-links">
							<a href="https://ai.google.dev/gemini-api/docs/rate-limits" target="_blank" rel="noopener"><?php echo esc_html__( 'Current limits', 'webgears-ai-blog-publisher' ); ?></a>
							<span aria-hidden="true">·</span>
							<a href="https://ai.google.dev/gemini-api/docs/pricing" target="_blank" rel="noopener"><?php echo esc_html__( 'Prices and free tier', 'webgears-ai-blog-publisher' ); ?></a>
							<span aria-hidden="true">·</span>
							<a href="https://ai.google.dev/gemini-api/terms" target="_blank" rel="noopener"><?php echo esc_html__( 'Gemini API terms', 'webgears-ai-blog-publisher' ); ?></a>
						</p>
					</div>
					</div>
				</div>
			</div>

			<div class="wgbp-card wgbp-hero">
				<div class="wgbp-card-h">
					<div class="wgbp-grow">
						<h2><?php echo esc_html__( 'How posts are written', 'webgears-ai-blog-publisher' ); ?></h2>
						<p><?php echo esc_html__( 'The most important setting: this is the brief you give your writer.', 'webgears-ai-blog-publisher' ); ?></p>
					</div>
				</div>
				<div class="wgbp-card-b">
					<div class="wgbp-field">
						<label for="wgbp-system-prompt"><?php echo esc_html__( 'Instructions for the AI', 'webgears-ai-blog-publisher' ); ?></label>
						<textarea id="wgbp-system-prompt" name="wgbp_settings[system_prompt]" rows="6" class="large-text"><?php echo esc_textarea( $wgbp_options['system_prompt'] ?? '' ); ?></textarea>
						<p class="description"><?php echo esc_html__( 'Describe your audience, tone, language and format. Example: “Write in Bulgarian for beginner gardeners. Friendly tone, short paragraphs, practical tips.”', 'webgears-ai-blog-publisher' ); ?></p>
					</div>
				</div>
				<details class="wgbp-adv">
					<summary><?php echo esc_html__( 'Advanced: length and creativity', 'webgears-ai-blog-publisher' ); ?></summary>
					<div class="wgbp-cols">
						<div class="wgbp-field">
							<label for="wgbp_max_tokens"><?php echo esc_html__( 'Maximum tokens', 'webgears-ai-blog-publisher' ); ?></label>
							<input type="number" name="wgbp_settings[max_tokens]" id="wgbp_max_tokens" value="<?php echo esc_attr( $wgbp_options['max_tokens'] ?? 4000 ); ?>" min="100" max="32000" class="small-text" style="width:90px;">
							<p class="description"><?php echo esc_html__( 'The longest answer allowed. For about 1000 words use at least 4000. Models that think first (GPT-5, o-series, Gemini) always get at least 8000. If posts are cut off, raise it.', 'webgears-ai-blog-publisher' ); ?></p>
						</div>
						<div class="wgbp-field">
							<label for="wgbp-temperature"><?php echo esc_html__( 'Creativity', 'webgears-ai-blog-publisher' ); ?></label>
							<input type="number" id="wgbp-temperature" name="wgbp_settings[temperature]" value="<?php echo esc_attr( $wgbp_options['temperature'] ?? 0.7 ); ?>" min="0" max="2" step="0.1" class="small-text">
							<p class="description"><?php echo esc_html__( '0.0–2.0. Lower = predictable, higher = more varied. GPT-5, o-series and Gemini 3 models use their own setting.', 'webgears-ai-blog-publisher' ); ?></p>
						</div>
					</div>
				</details>
			</div>
		</div>

		<!-- ============================================================ IMAGES -->
		<div class="wgbp-panel" id="wgbp-tab-images">

			<div class="wgbp-card">
				<div class="wgbp-card-h">
					<div class="wgbp-grow">
						<h2><?php echo esc_html__( 'Where images come from', 'webgears-ai-blog-publisher' ); ?></h2>
						<p><?php echo esc_html__( 'Free stock photos, downloaded to your Media Library. Optional: without a key, posts are text-only.', 'webgears-ai-blog-publisher' ); ?></p>
					</div>
				</div>
				<div class="wgbp-card-b">
					<div class="wgbp-field">
						<label for="wgbp-image-source"><?php echo esc_html__( 'Image source', 'webgears-ai-blog-publisher' ); ?></label>
						<select name="wgbp_settings[image_source]" id="wgbp-image-source">
							<option value="unsplash" <?php selected( $wgbp_options['image_source'] ?? 'unsplash', 'unsplash' ); ?>>Unsplash</option>
							<?php if ( $wgbp_is_pro ) : ?>
								<?php do_action( 'wgbp_pro_image_source_options', $wgbp_options ); ?>
							<?php endif; ?>
						</select>
					</div>

					<?php if ( $wgbp_is_pro ) : ?>
						<?php do_action( 'wgbp_pro_pexels_api_ui', $wgbp_options ); ?>
					<?php else : ?>
					<div class="wgbp-field" id="wgbp-unsplash-api-row">
						<label for="wgbp-unsplash-key"><?php echo esc_html__( 'Unsplash access key', 'webgears-ai-blog-publisher' ); ?></label>
						<span class="wgbp-key-wrap">
							<input type="password" id="wgbp-unsplash-key" name="wgbp_settings[unsplash_api_key]" value="<?php echo esc_attr( $wgbp_options['unsplash_api_key'] ?? '' ); ?>" autocomplete="off" spellcheck="false">
							<button type="button" class="button-link wgbp-show-key" data-target="wgbp-unsplash-key"><?php echo esc_html__( 'Show', 'webgears-ai-blog-publisher' ); ?></button>
						</span>
						<p class="description"><?php echo esc_html__( 'Free key at', 'webgears-ai-blog-publisher' ); ?> <a href="https://unsplash.com/developers" target="_blank" rel="noopener">unsplash.com/developers</a></p>
					</div>
					<?php endif; ?>
				</div>
			</div>

			<div class="wgbp-card">
				<div class="wgbp-card-h"><h2><?php echo esc_html__( 'Choosing the right photo', 'webgears-ai-blog-publisher' ); ?></h2></div>
				<div class="wgbp-card-b">
					<div class="wgbp-cols">
						<div class="wgbp-field">
							<label for="wgbp-keyword-mode"><?php echo esc_html__( 'Search words', 'webgears-ai-blog-publisher' ); ?></label>
							<select name="wgbp_settings[image_keyword_mode]" id="wgbp-keyword-mode">
								<option value="title" <?php selected( $wgbp_options['image_keyword_mode'] ?? 'title', 'title' ); ?>><?php echo esc_html__( 'From the post title', 'webgears-ai-blog-publisher' ); ?></option>
								<option value="ai" <?php selected( $wgbp_options['image_keyword_mode'] ?? 'title', 'ai' ); ?>><?php echo esc_html__( 'AI picks the best words', 'webgears-ai-blog-publisher' ); ?></option>
								<option value="custom" <?php selected( $wgbp_options['image_keyword_mode'] ?? 'title', 'custom' ); ?>><?php echo esc_html__( 'My own words', 'webgears-ai-blog-publisher' ); ?></option>
							</select>
							<p class="description"><?php echo esc_html__( '“AI picks” works best when titles are not in English: the words are translated for the photo search.', 'webgears-ai-blog-publisher' ); ?></p>
						</div>
						<div class="wgbp-field">
							<label for="wgbp-selection-mode"><?php echo esc_html__( 'Repeats', 'webgears-ai-blog-publisher' ); ?></label>
							<select name="wgbp_settings[image_selection_mode]" id="wgbp-selection-mode">
								<option value="random" <?php selected( $wgbp_options['image_selection_mode'] ?? 'random', 'random' ); ?>><?php echo esc_html__( 'Random photo from the results', 'webgears-ai-blog-publisher' ); ?></option>
								<option value="sequential" <?php selected( $wgbp_options['image_selection_mode'] ?? 'random', 'sequential' ); ?>><?php echo esc_html__( 'Avoid repeating the same photo', 'webgears-ai-blog-publisher' ); ?></option>
							</select>
						</div>
					</div>
					<div class="wgbp-field" id="wgbp-custom-keywords-row">
						<label for="wgbp-custom-keywords"><?php echo esc_html__( 'My own words', 'webgears-ai-blog-publisher' ); ?></label>
						<textarea id="wgbp-custom-keywords" name="wgbp_settings[custom_image_keywords]" rows="2" class="large-text" placeholder="nature, garden, plants"><?php echo esc_textarea( $wgbp_options['custom_image_keywords'] ?? '' ); ?></textarea>
						<p class="description"><?php echo esc_html__( 'Comma-separated English words. One is picked at random for each image.', 'webgears-ai-blog-publisher' ); ?></p>
						<div id="wgbp-custom-keywords-warning" class="wgbp-custom-keywords-warning" style="display:none;">
							<?php echo esc_html__( 'No words entered — the post title will be used instead.', 'webgears-ai-blog-publisher' ); ?>
						</div>
					</div>
				</div>
			</div>

			<?php if ( $wgbp_is_pro ) : ?>
			<div class="wgbp-card">
				<div class="wgbp-card-b">
					<?php do_action( 'wgbp_pro_images_per_post_ui', $wgbp_options ); ?>
					<h3><?php echo esc_html__( 'Image SEO', 'webgears-ai-blog-publisher' ); ?></h3>
					<?php do_action( 'wgbp_pro_seo_templates_ui', $wgbp_options ); ?>
				</div>
			</div>
			<?php else : ?>
			<div class="wgbp-card wgbp-locked">
				<div class="wgbp-card-h">
					<div class="wgbp-grow">
						<h2><?php echo esc_html__( 'More images and image SEO', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2>
						<p><?php echo esc_html__( 'Pexels as a second source, images inside the text, ALT text and captions from templates.', 'webgears-ai-blog-publisher' ); ?></p>
					</div>
				</div>
				<div class="wgbp-card-b" aria-hidden="true">
					<div class="wgbp-cols">
						<div class="wgbp-field"><span class="wgbp-label"><?php echo esc_html__( 'Images per post', 'webgears-ai-blog-publisher' ); ?></span><input type="number" value="3" class="small-text" disabled></div>
						<div class="wgbp-field"><span class="wgbp-label"><?php echo esc_html__( 'ALT text', 'webgears-ai-blog-publisher' ); ?></span><input type="text" value="{topic} – {site_name}" class="regular-text" disabled></div>
					</div>
				</div>
				<?php WGBP_Admin::render_lock_cta( __( 'Better ranking in Google Images, without filling ALT text by hand.', 'webgears-ai-blog-publisher' ) ); ?>
			</div>
			<?php endif; ?>
		</div>

		<?php if ( isset( $wgbp_tabs['rss'] ) ) : ?>
		<!-- ============================================================ RSS (Pro) -->
		<div class="wgbp-panel" id="wgbp-tab-rss">
			<div class="wgbp-card">
				<div class="wgbp-card-b"><?php do_action( 'wgbp_pro_rss_ui', $wgbp_options ); ?></div>
			</div>
		</div>
		<?php endif; ?>

		<div class="wgbp-savebar" id="wgbp-savebar">
			<?php submit_button( __( 'Save changes', 'webgears-ai-blog-publisher' ), 'primary large', 'submit', false ); ?>
			<span class="wgbp-savebar-msg" id="wgbp-save-msg"></span>
		</div>
	</form>

	<!-- ============================================================ HELP (not part of the form) -->
	<div class="wgbp-panel" id="wgbp-tab-help">
		<?php require WGBP_PLUGIN_DIR . 'admin/views/help-tab.php'; ?>
	</div>
</div>
