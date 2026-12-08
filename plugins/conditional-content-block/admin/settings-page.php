<?php
/**
 * Settings page for Conditional Content Block.
 *
 * @package ConditionalContentBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register plugin settings.
 */
function mkaion_ccb_register_settings() {
	register_setting(
		'mkaion_ccb_settings_group',
		'mkaion_ccb_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mkaion_ccb_sanitize_settings',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'mkaion_ccb_register_settings' );

/**
 * Sanitize settings values.
 *
 * @param array<string, mixed> $input Raw submitted values.
 * @return array<string, mixed>
 */
function mkaion_ccb_sanitize_settings( $input ) {
	$input = is_array( $input ) ? $input : array();
	$provider = isset( $input['ai_provider'] ) ? sanitize_key( $input['ai_provider'] ) : '';
	$model    = isset( $input['model_name'] ) ? sanitize_text_field( $input['model_name'] ) : '';
	$options  = mkaion_ccb_get_provider_model_options();

	if ( empty( $model ) ) {
		$model = mkaion_ccb_get_default_model_for_provider( $provider );
	}

	if ( isset( $input['model_preset'] ) ) {
		$model_preset = sanitize_text_field( $input['model_preset'] );
		if ( 'custom' !== $model_preset && ! empty( $model_preset ) ) {
			$model = $model_preset;
		}
	}

	if ( ! empty( $provider ) && isset( $options[ $provider ] ) && ! isset( $options[ $provider ][ $model ] ) && empty( $input['allow_custom_model'] ) ) {
		$model = mkaion_ccb_get_default_model_for_provider( $provider );
	}

	return array(
		'ai_source'   => isset( $input['ai_source'] ) ? sanitize_key( $input['ai_source'] ) : 'auto',
		'ai_provider' => $provider,
		'api_key'     => isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '',
		'model_name'  => $model,
		'temperature' => isset( $input['temperature'] ) ? min( 1, max( 0, (float) $input['temperature'] ) ) : 0.2,
		'max_tokens'  => isset( $input['max_tokens'] ) ? max( 1, absint( $input['max_tokens'] ) ) : 800,
	);
}

/**
 * Add settings page.
 */
function mkaion_ccb_add_settings_page() {
	add_options_page(
		__( 'Conditional Content Block', 'conditional-content-block' ),
		__( 'Conditional Content Block', 'conditional-content-block' ),
		'manage_options',
		'conditional-content-block',
		'mkaion_ccb_render_settings_page'
	);
}
add_action( 'admin_menu', 'mkaion_ccb_add_settings_page' );

/**
 * Render settings page HTML.
 */
function mkaion_ccb_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = mkaion_ccb_get_settings();
	$core_ai  = mkaion_ccb_is_core_ai_connector_available();
	$models   = mkaion_ccb_get_provider_model_options();
	$provider = $settings['ai_provider'];
	$model    = $settings['model_name'];
	$presets  = isset( $models[ $provider ] ) ? $models[ $provider ] : array();
	$is_custom_model = ! empty( $model ) && ( empty( $presets ) || ! isset( $presets[ $model ] ) );
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Conditional Content Block', 'conditional-content-block' ); ?></h1>
		<p><?php echo esc_html__( 'Configure the AI provider used by the AI Citation Optimizer, AI Quick Answer block, and AI FAQ block.', 'conditional-content-block' ); ?></p>
		<?php if ( $core_ai ) : ?>
			<div class="notice notice-info inline">
				<p>
					<?php echo esc_html__( 'WordPress core AI connectors were detected on this site. You can let the plugin use the core connector configuration, keep using this plugin’s own provider settings, or use auto mode to prefer core connectors when available.', 'conditional-content-block' ); ?>
				</p>
			</div>
		<?php else : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php echo esc_html__( 'WordPress core AI connectors are not available on this site yet. The plugin provider settings below remain fully supported.', 'conditional-content-block' ); ?>
				</p>
			</div>
		<?php endif; ?>
		<form action="options.php" method="post">
			<?php settings_fields( 'mkaion_ccb_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="mkaion_ccb_ai_source"><?php echo esc_html__( 'AI source', 'conditional-content-block' ); ?></label>
					</th>
					<td>
						<select id="mkaion_ccb_ai_source" name="mkaion_ccb_settings[ai_source]">
							<option value="auto" <?php selected( $settings['ai_source'], 'auto' ); ?>><?php echo esc_html__( 'Auto: prefer WordPress core connectors, then plugin settings', 'conditional-content-block' ); ?></option>
							<option value="core" <?php selected( $settings['ai_source'], 'core' ); ?>><?php echo esc_html__( 'WordPress core connectors only', 'conditional-content-block' ); ?></option>
							<option value="plugin" <?php selected( $settings['ai_source'], 'plugin' ); ?>><?php echo esc_html__( 'Plugin provider settings only', 'conditional-content-block' ); ?></option>
						</select>
						<p class="description">
							<?php echo esc_html__( 'Auto mode is the safest migration path because it keeps current users working now and automatically uses core connector credentials when WordPress 7.0 connectors are available.', 'conditional-content-block' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="mkaion_ccb_ai_provider"><?php echo esc_html__( 'AI provider', 'conditional-content-block' ); ?></label>
					</th>
					<td>
						<select id="mkaion_ccb_ai_provider" name="mkaion_ccb_settings[ai_provider]">
							<option value=""><?php echo esc_html__( 'None', 'conditional-content-block' ); ?></option>
							<option value="openai" <?php selected( $settings['ai_provider'], 'openai' ); ?>><?php echo esc_html__( 'OpenAI', 'conditional-content-block' ); ?></option>
							<option value="anthropic" <?php selected( $settings['ai_provider'], 'anthropic' ); ?>><?php echo esc_html__( 'Anthropic', 'conditional-content-block' ); ?></option>
							<option value="gemini" <?php selected( $settings['ai_provider'], 'gemini' ); ?>><?php echo esc_html__( 'Gemini', 'conditional-content-block' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="mkaion_ccb_api_key"><?php echo esc_html__( 'API key', 'conditional-content-block' ); ?></label>
					</th>
					<td>
						<input id="mkaion_ccb_api_key" name="mkaion_ccb_settings[api_key]" type="password" class="regular-text" value="<?php echo esc_attr( $settings['api_key'] ); ?>" autocomplete="off" />
						<p class="description">
							<a id="mkaion_ccb_api_help_link" href="https://ai.google.dev/" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Get your API', 'conditional-content-block' ); ?></a>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="mkaion_ccb_model_preset"><?php echo esc_html__( 'Model', 'conditional-content-block' ); ?></label>
					</th>
					<td>
						<select id="mkaion_ccb_model_preset" name="mkaion_ccb_settings[model_preset]">
							<option value=""><?php echo esc_html__( 'Select a provider first', 'conditional-content-block' ); ?></option>
							<?php foreach ( $presets as $model_key => $model_label ) : ?>
								<option value="<?php echo esc_attr( $model_key ); ?>" <?php selected( $model, $model_key ); ?>><?php echo esc_html( $model_label ); ?></option>
							<?php endforeach; ?>
							<option value="custom" <?php selected( $is_custom_model, true ); ?>><?php echo esc_html__( 'Custom model', 'conditional-content-block' ); ?></option>
						</select>
						<p class="description" id="mkaion_ccb_provider_note">
							<?php echo esc_html__( 'Pick a model that matches your selected provider. Gemini is usually the easiest option for free-tier testing. OpenAI API access depends on available account quota. Anthropic typically requires funded API access.', 'conditional-content-block' ); ?>
						</p>
						<p>
							<label for="mkaion_ccb_allow_custom_model">
								<input id="mkaion_ccb_allow_custom_model" name="mkaion_ccb_settings[allow_custom_model]" type="checkbox" value="1" <?php checked( $is_custom_model ); ?> />
								<?php echo esc_html__( 'Use a custom model name', 'conditional-content-block' ); ?>
							</label>
						</p>
						<input id="mkaion_ccb_model_name" name="mkaion_ccb_settings[model_name]" type="text" class="regular-text" value="<?php echo esc_attr( $settings['model_name'] ); ?>" <?php echo $is_custom_model ? '' : 'style="display:none"'; ?> />
						<p class="description"><?php echo esc_html__( 'Leave blank to use the recommended default for the selected provider.', 'conditional-content-block' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="mkaion_ccb_temperature"><?php echo esc_html__( 'Temperature', 'conditional-content-block' ); ?></label>
					</th>
					<td>
						<input id="mkaion_ccb_temperature" name="mkaion_ccb_settings[temperature]" type="number" step="0.1" min="0" max="1" value="<?php echo esc_attr( (string) $settings['temperature'] ); ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="mkaion_ccb_max_tokens"><?php echo esc_html__( 'Max tokens', 'conditional-content-block' ); ?></label>
					</th>
					<td>
						<input id="mkaion_ccb_max_tokens" name="mkaion_ccb_settings[max_tokens]" type="number" step="1" min="1" value="<?php echo esc_attr( (string) $settings['max_tokens'] ); ?>" />
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<hr />
		<h2><?php echo esc_html__( 'Quick Start', 'conditional-content-block' ); ?></h2>
		<ol>
			<li><?php echo esc_html__( 'Choose an AI source mode and provider, then save your API settings.', 'conditional-content-block' ); ?></li>
			<li><?php echo esc_html__( 'For easy testing, Gemini with the default model is usually the simplest starting point.', 'conditional-content-block' ); ?></li>
			<li><?php echo esc_html__( 'Open a post in the block editor and use the AI Citation Optimizer sidebar.', 'conditional-content-block' ); ?></li>
			<li><?php echo esc_html__( 'Click Analyze Content to get a score, issues, suggestions, and one-click actions.', 'conditional-content-block' ); ?></li>
			<li><?php echo esc_html__( 'Place the AI Quick Answer near the top of the article because early placement improves citation readiness.', 'conditional-content-block' ); ?></li>
			<li><?php echo esc_html__( 'Use the AI FAQ block lower in the article to cover follow-up questions, then re-run analysis.', 'conditional-content-block' ); ?></li>
			<li><?php echo esc_html__( 'If Gemini or another provider returns incomplete JSON, increase Max tokens to around 1500 to 2000.', 'conditional-content-block' ); ?></li>
		</ol>
		<p><strong><?php echo esc_html__( 'Scoring tip:', 'conditional-content-block' ); ?></strong> <?php echo esc_html__( 'The plugin scores structure, placement, FAQ coverage, heading hierarchy, intro length, paragraph extractability, and table usage. Some improvements can be inserted automatically from the sidebar, while others still require manual editing.', 'conditional-content-block' ); ?></p>
	</div>
	<script>
		(function() {
			var providerModels = <?php echo wp_json_encode( $models ); ?>;
			var providerDefaults = <?php echo wp_json_encode(
				array(
					'openai' => mkaion_ccb_get_default_model_for_provider( 'openai' ),
					'gemini' => mkaion_ccb_get_default_model_for_provider( 'gemini' ),
					'anthropic' => mkaion_ccb_get_default_model_for_provider( 'anthropic' ),
				)
			); ?>;
			var providerNotes = {
				openai: <?php echo wp_json_encode( __( 'OpenAI API usage requires available API quota. A free ChatGPT plan does not automatically mean API quota is available.', 'conditional-content-block' ) ); ?>,
				gemini: <?php echo wp_json_encode( __( 'Gemini Developer API offers a free tier with limited quotas. The recommended starting model is gemini-2.5-flash.', 'conditional-content-block' ) ); ?>,
				anthropic: <?php echo wp_json_encode( __( 'Anthropic API access typically requires funded API usage. Choose a Claude model your account can access.', 'conditional-content-block' ) ); ?>,
				defaultText: <?php echo wp_json_encode( __( 'Pick a model that matches your selected provider. Gemini is usually the easiest option for free-tier testing. OpenAI API access depends on available account quota. Anthropic typically requires funded API access.', 'conditional-content-block' ) ); ?>
			};

			var providerField = document.getElementById('mkaion_ccb_ai_provider');
			var presetField = document.getElementById('mkaion_ccb_model_preset');
			var customField = document.getElementById('mkaion_ccb_model_name');
			var customToggle = document.getElementById('mkaion_ccb_allow_custom_model');
			var noteField = document.getElementById('mkaion_ccb_provider_note');
			var apiHelpLink = document.getElementById('mkaion_ccb_api_help_link');
			var providerLinks = {
				openai: 'https://platform.openai.com/api-keys',
				gemini: 'https://aistudio.google.com/app/apikey',
				anthropic: 'https://console.anthropic.com/settings/keys'
			};

			if (!providerField || !presetField || !customField || !customToggle || !noteField || !apiHelpLink) {
				return;
			}

			function syncPresetOptions() {
				var provider = providerField.value;
				var currentValue = customField.value;
				var models = providerModels[provider] || {};
				var selectedPreset = '';

				presetField.innerHTML = '';

				if (!provider) {
					presetField.appendChild(new Option('Select a provider first', ''));
					noteField.textContent = providerNotes.defaultText;
					apiHelpLink.href = 'https://ai.google.dev/';
					return;
				}

				Object.keys(models).forEach(function(modelKey) {
					var option = new Option(models[modelKey], modelKey);
					if (currentValue === modelKey) {
						option.selected = true;
						selectedPreset = modelKey;
					}
					presetField.appendChild(option);
				});

				var customOption = new Option('Custom model', 'custom');
				if (customToggle.checked) {
					customOption.selected = true;
				}
				presetField.appendChild(customOption);

				if (!currentValue || (!selectedPreset && !customToggle.checked)) {
					customField.value = providerDefaults[provider] || '';
					if (presetField.options.length) {
						presetField.value = providerDefaults[provider] || '';
					}
				}

				noteField.textContent = providerNotes[provider] || providerNotes.defaultText;
				apiHelpLink.href = providerLinks[provider] || 'https://ai.google.dev/';
			}

			function syncCustomVisibility() {
				var isCustom = customToggle.checked || presetField.value === 'custom';
				customField.style.display = isCustom ? '' : 'none';

				if (!isCustom && presetField.value) {
					customField.value = presetField.value;
				}

				if (isCustom && !customField.value) {
					customField.value = providerDefaults[providerField.value] || '';
				}
			}

			providerField.addEventListener('change', function() {
				customToggle.checked = false;
				syncPresetOptions();
				syncCustomVisibility();
			});

			presetField.addEventListener('change', function() {
				customToggle.checked = presetField.value === 'custom';
				syncCustomVisibility();
			});

			customToggle.addEventListener('change', syncCustomVisibility);

			syncPresetOptions();
			syncCustomVisibility();
		}());
	</script>
	<?php
}
