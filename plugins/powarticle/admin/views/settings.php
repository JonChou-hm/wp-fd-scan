<?php
/**
 * Settings Page
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get saved settings (only basic settings now)
$default_author = get_option('powarticle_default_author', get_current_user_id());
$default_category = get_option('powarticle_default_category', 1);
$auto_publish = get_option('powarticle_auto_publish', 'draft');
$article_length = get_option('powarticle_article_length', '1500');
$tone = get_option('powarticle_tone', 'professional');
$selected_provider = PowArticle_Providers::selected();
$providers = PowArticle_Providers::all();
$has_claude_key = !empty(PowArticle_Providers::saved_key($selected_provider));
$connector_claude_key = !$has_claude_key && !empty(PowArticle_Providers::connector_key($selected_provider));
$google_client_id = get_option('powarticle_google_client_id', '');
$google_client_secret = (string) PowArticle_Admin::get_encrypted_option('powarticle_google_client_secret');
$google_redirect_uri = admin_url('admin-ajax.php?action=powarticle_google_callback');
?>

<div class="wrap powarticle-settings">
    <h1 class="wp-heading-inline">
        <span style="background:#FA600A;color:#fff;padding:4px 14px;border-radius:8px;font-size:14px;font-weight:700;margin-right:10px;">PowArticle</span>
        <?php esc_html_e('Settings', 'powarticle'); ?>
    </h1>

    <form method="post" id="powarticle-settings-form">
        <?php wp_nonce_field('powarticle_settings', 'powarticle_settings_nonce'); ?>
        <input type="hidden" name="powarticle_save_settings" value="1">

        <!-- API Connections Section -->
        <div class="settings-section" style="background: white; padding: 20px; margin: 20px 0; border: 1px solid #ddd; border-radius: 8px;">
            <div class="settings-section-header">
                <h3 style="margin-top: 0;">🔑 <?php esc_html_e('API Connections', 'powarticle'); ?></h3>
            </div>
            <div class="settings-section-body">
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="provider"><?php esc_html_e('AI provider', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <select name="provider" id="provider">
                                <?php foreach ($providers as $provider_id => $provider): ?>
                                    <option value="<?php echo esc_attr($provider_id); ?>" <?php selected($selected_provider, $provider_id); ?>>
                                        <?php echo esc_html($provider['label']); ?><?php echo $provider['free'] ? ' — ' . esc_html__('free tier available', 'powarticle') : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" id="test-claude-api-btn" class="button"><?php esc_html_e('Test connection', 'powarticle'); ?></button>
                            <span id="test-claude-api-status" style="margin-left: 8px;"></span>
                            <p class="description">
                                <?php if (PowArticle_Backend::is_available()): ?>
                                    <?php esc_html_e('Included in your Pro plan: articles are generated with the PowArticle key. The provider below is only used as a fallback.', 'powarticle'); ?>
                                <?php else: ?>
                                    <?php esc_html_e('Free plan: generation uses your own key with the provider selected here. Google Gemini and Mistral offer a free tier with no credit card.', 'powarticle'); ?>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>
                    <?php
                    $key_fields = array(
                        'anthropic' => array('name' => 'claude_api_key', 'label' => __('Claude API Key', 'powarticle'), 'placeholder' => 'sk-ant-...'),
                        'gemini'    => array('name' => 'gemini_api_key', 'label' => __('Google Gemini API Key', 'powarticle'), 'placeholder' => 'AIza...'),
                        'mistral'   => array('name' => 'mistral_api_key', 'label' => __('Mistral API Key', 'powarticle'), 'placeholder' => ''),
                        'openai'    => array('name' => 'openai_api_key', 'label' => __('OpenAI API Key', 'powarticle'), 'placeholder' => 'sk-...'),
                    );
                    foreach ($key_fields as $provider_id => $field):
                        $saved_key = PowArticle_Providers::saved_key($provider_id);
                        $saved = $saved_key !== '';
                        $from_connector = !$saved && !empty(PowArticle_Providers::connector_key($provider_id));
                    ?>
                    <tr class="powarticle-provider-row" data-provider="<?php echo esc_attr($provider_id); ?>">
                        <th scope="row">
                            <label for="<?php echo esc_attr($field['name']); ?>"><?php echo esc_html($field['label']); ?></label>
                        </th>
                        <td>
                            <input type="password" name="<?php echo esc_attr($field['name']); ?>" id="<?php echo esc_attr($field['name']); ?>" class="regular-text" autocomplete="new-password"
                                   value="<?php echo esc_attr($saved_key); ?>" placeholder="<?php echo esc_attr($field['placeholder']); ?>">
                            <button type="button" class="button powarticle-toggle-key" data-target="<?php echo esc_attr($field['name']); ?>" aria-label="<?php esc_attr_e('Show key', 'powarticle'); ?>">👁</button>
                            <a href="<?php echo esc_url($providers[$provider_id]['key_url']); ?>" target="_blank" rel="noopener" class="button-link" style="margin-left: 8px;">
                                <?php echo $providers[$provider_id]['free'] ? esc_html__('Get a free key', 'powarticle') : esc_html__('Get a key', 'powarticle'); ?>
                            </a>
                            <p class="description">
                                <?php if ($saved): ?>
                                    <?php esc_html_e('Key saved and encrypted in your database.', 'powarticle'); ?>
                                <?php elseif ($from_connector): ?>
                                    <?php esc_html_e('Using the key configured in Settings > Connectors. Enter a key here to override it.', 'powarticle'); ?>
                                <?php else: ?>
                                    <?php esc_html_e('Stored encrypted in your database.', 'powarticle'); ?>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr>
                        <th scope="row">
                            <label for="google_client_id"><?php esc_html_e('Google Client ID', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <input type="text" name="google_client_id" id="google_client_id" class="regular-text" value="<?php echo esc_attr($google_client_id); ?>" placeholder="<?php echo esc_attr__('OAuth 2.0 client ID', 'powarticle'); ?>">
                            <p class="description"><?php esc_html_e('OAuth 2.0 client (Web application) from Google Cloud Console with the Search Console API enabled.', 'powarticle'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="google_client_secret"><?php esc_html_e('Google Client Secret', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <input type="password" name="google_client_secret" id="google_client_secret" class="regular-text" autocomplete="new-password"
                                   value="<?php echo esc_attr($google_client_secret); ?>">
                            <button type="button" class="button powarticle-toggle-key" data-target="google_client_secret" aria-label="<?php esc_attr_e('Show key', 'powarticle'); ?>">👁</button>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Authorized redirect URI', 'powarticle'); ?></th>
                        <td>
                            <code><?php echo esc_html($google_redirect_uri); ?></code>
                            <p class="description"><?php esc_html_e('Add this URI to the authorized redirect URIs of your Google OAuth client.', 'powarticle'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Article Settings Section -->
        <div class="settings-section" style="background: white; padding: 20px; margin: 20px 0; border: 1px solid #ddd; border-radius: 8px;">
            <div class="settings-section-header">
                <h3 style="margin-top: 0;">📝 <?php esc_html_e('Article Generation Settings', 'powarticle'); ?></h3>
            </div>
            <div class="settings-section-body">
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="default_author"><?php esc_html_e('Default Author', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <?php
                            wp_dropdown_users(array(
                                'name' => 'default_author',
                                'id' => 'default_author',
                                'selected' => absint($default_author),
                                'show_option_none' => __('Current User', 'powarticle'),
                                'option_none_value' => '0'
                            ));
                            ?>
                            <p class="description"><?php esc_html_e('Who should be set as the author for generated articles', 'powarticle'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="default_category"><?php esc_html_e('Default Category', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <?php
                            wp_dropdown_categories(array(
                                'name' => 'default_category',
                                'id' => 'default_category',
                                'selected' => absint($default_category),
                                'show_option_none' => __('Uncategorized', 'powarticle'),
                                'option_none_value' => '1',
                                'hide_empty' => false
                            ));
                            ?>
                            <p class="description"><?php esc_html_e('Default category for generated articles', 'powarticle'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="auto_publish"><?php esc_html_e('Publication Status', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <select id="auto_publish" name="auto_publish">
                                <option value="draft" <?php selected($auto_publish, 'draft'); ?>><?php esc_html_e('Save as Draft', 'powarticle'); ?></option>
                                <option value="pending" <?php selected($auto_publish, 'pending'); ?>><?php esc_html_e('Pending Review', 'powarticle'); ?></option>
                                <option value="publish" <?php selected($auto_publish, 'publish'); ?>><?php esc_html_e('Publish Immediately', 'powarticle'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('What to do with generated articles', 'powarticle'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="article_length"><?php esc_html_e('Default Article Length', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <select id="article_length" name="article_length">
                                <option value="800" <?php selected($article_length, '800'); ?>><?php esc_html_e('Short (~800 words)', 'powarticle'); ?></option>
                                <option value="1500" <?php selected($article_length, '1500'); ?>><?php esc_html_e('Medium (~1500 words)', 'powarticle'); ?></option>
                                <option value="2500" <?php selected($article_length, '2500'); ?>><?php esc_html_e('Long (~2500 words)', 'powarticle'); ?></option>
                                <option value="3500" <?php selected($article_length, '3500'); ?>><?php esc_html_e('Very Long (~3500 words)', 'powarticle'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Target word count for generated articles', 'powarticle'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="tone"><?php esc_html_e('Default Tone', 'powarticle'); ?></label>
                        </th>
                        <td>
                            <select id="tone" name="tone">
                                <option value="professional" <?php selected($tone, 'professional'); ?>><?php esc_html_e('Professional', 'powarticle'); ?></option>
                                <option value="casual" <?php selected($tone, 'casual'); ?>><?php esc_html_e('Casual', 'powarticle'); ?></option>
                                <option value="expert" <?php selected($tone, 'expert'); ?>><?php esc_html_e('Expert', 'powarticle'); ?></option>
                                <option value="friendly" <?php selected($tone, 'friendly'); ?>><?php esc_html_e('Friendly', 'powarticle'); ?></option>
                                <option value="authoritative" <?php selected($tone, 'authoritative'); ?>><?php esc_html_e('Authoritative', 'powarticle'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Writing tone for generated articles', 'powarticle'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- WordPress Integration Section -->
        <div class="settings-section" style="background: white; padding: 20px; margin: 20px 0; border: 1px solid #ddd; border-radius: 8px;">
            <div class="settings-section-header">
                <h3 style="margin-top: 0;">🔗 <?php esc_html_e('WordPress Integration', 'powarticle'); ?></h3>
            </div>
            <div class="settings-section-body">
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Auto-Generate Featured Images', 'powarticle'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="auto_featured_image" value="1" <?php checked(get_option('powarticle_auto_featured_image', true)); ?>>
                                <?php esc_html_e('Automatically generate and set featured images for articles', 'powarticle'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Add Meta Description', 'powarticle'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="auto_meta_description" value="1" <?php checked(get_option('powarticle_auto_meta_description', true)); ?>>
                                <?php esc_html_e('Automatically add SEO meta descriptions to generated articles', 'powarticle'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Generate Tags', 'powarticle'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="auto_tags" value="1" <?php checked(get_option('powarticle_auto_tags', true)); ?>>
                                <?php esc_html_e('Automatically generate and assign relevant tags', 'powarticle'); ?>
                            </label>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Save Button -->
        <p class="submit">
            <input type="submit" class="button-primary" value="<?php esc_attr_e('Save Settings', 'powarticle'); ?>">
        </p>
    </form>
</div>
