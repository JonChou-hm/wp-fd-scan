<?php
if (!defined('ABSPATH')) exit;

final class Chirps_AI_Onboarding {
    const OPTION = 'chirps_ai_private_connection';
    const API = 'https://chirps.cc/api/';
    const SYNC_HOOK = 'chirps_ai_sync_installation';

    public static function init() {
        add_action('wp_ajax_chirps_ai_onboarding', array(__CLASS__, 'ajax'));
        add_action(self::SYNC_HOOK, array(__CLASS__, 'sync_installation'));
    }

    public static function connection() {
        $value = get_option(self::OPTION, array());
        return is_array($value) ? $value : array();
    }

    private static function encrypt($key) {
        if (!function_exists('openssl_encrypt')) return false;
        $iv = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt($key, 'aes-256-gcm', hash('sha256', wp_salt('auth'), true), OPENSSL_RAW_DATA, $iv, $tag, home_url('/'));
        return $encrypted === false ? false : base64_encode($iv . $tag . $encrypted);
    }

    private static function key() {
        $saved = self::connection();
        if (empty($saved['secret']) || !function_exists('openssl_decrypt')) return false;
        $data = base64_decode($saved['secret'], true);
        if ($data === false || strlen($data) < 29) return false;
        return openssl_decrypt(substr($data, 28), 'aes-256-gcm', hash('sha256', wp_salt('auth'), true), OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16), home_url('/'));
    }

    public static function exchange($code, $verifier, $site, $callback) {
        $response = wp_remote_post(self::API . 'wordpress/token', array(
            'timeout' => 20, 'redirection' => 0, 'limit_response_size' => 16384,
            'headers' => array('Content-Type' => 'application/json'),
            'body' => wp_json_encode(array('code' => $code, 'verifier' => $verifier, 'site' => $site, 'callback' => $callback)),
        ));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return false;
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['key']) || !preg_match('/^chirp_wp_[A-Za-z0-9_-]{43}$/', $body['key'])
            || empty($body['assistantId']) || !preg_match('/^[a-f0-9-]{36}$/i', $body['assistantId'])) return false;
        $secret = self::encrypt($body['key']);
        if (!$secret) return false;
        // Revoke the previous installation when replacing an existing connection.
        if (self::key()) self::request('DELETE', 'wordpress/installation');
        wp_clear_scheduled_hook(self::SYNC_HOOK);
        update_option(self::OPTION, array('secret' => $secret, 'assistant_id' => $body['assistantId'], 'installed_id' => '', 'needs_setup' => !empty($body['needsSetup']), 'display_paused' => false, 'sync_until' => time() + 1800), false);
        // A selected ready assistant goes live before returning to the admin screen.
        $status = self::request('GET', 'wordpress/installation');
        if (!is_wp_error($status)) self::install_ready($status['assistant'] ?? null);
        self::schedule_sync();
        return $body;
    }

    private static function install_ready($assistant) {
        $connection = self::connection();
        if (!is_array($assistant) || ($assistant['id'] ?? '') !== ($connection['assistant_id'] ?? '') || ($assistant['setup_status'] ?? '') !== 'ready' || empty($assistant['is_active'])) return false;
        $options = get_option(Chirps_AI_Plugin::OPTION, array());
        if (($connection['installed_id'] ?? '') !== $assistant['id'] || ($options['assistant_id'] ?? '') !== $assistant['id']) {
            if (!Chirps_AI_Plugin::set_connected_display($assistant['id'], empty($connection['display_paused']))) return false;
            $connection['installed_id'] = $assistant['id'];
            $connection['needs_setup'] = false;
            update_option(self::OPTION, $connection, false);
        }
        wp_clear_scheduled_hook(self::SYNC_HOOK);
        return true;
    }

    private static function schedule_sync() {
        $connection = self::connection();
        if (empty($connection['secret']) || ($connection['installed_id'] ?? '') === ($connection['assistant_id'] ?? '') || ($connection['sync_until'] ?? 0) < time()) return;
        if (!wp_next_scheduled(self::SYNC_HOOK)) wp_schedule_single_event(time() + 30, self::SYNC_HOOK);
    }

    public static function sync_installation() {
        $connection = self::connection();
        if (empty($connection['secret']) || ($connection['sync_until'] ?? 0) < time()) return;
        $result = self::request('GET', 'wordpress/installation');
        if (!is_wp_error($result) && self::install_ready($result['assistant'] ?? null)) return;
        if (!is_wp_error($result) && ($result['assistant']['setup_status'] ?? '') === 'failed') return;
        self::schedule_sync();
    }

    private static function request($method, $path, $body = null) {
        $key = self::key();
        if (!$key) return new WP_Error('reconnect', __('Please reconnect your Chirps account.', 'chirps-ai-chatbot-live-chat-lead-generation'));
        $args = array('method' => $method, 'timeout' => 25, 'redirection' => 0, 'limit_response_size' => 262144,
            'headers' => array('Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'));
        if ($body !== null) $args['body'] = wp_json_encode($body);
        $response = wp_remote_request(self::API . $path, $args);
        if (is_wp_error($response)) return new WP_Error('network', __('Chirps could not be reached. Your progress is saved; try again.', 'chirps-ai-chatbot-live-chat-lead-generation'));
        $status = wp_remote_retrieve_response_code($response);
        $json = json_decode(wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300) {
            $message = is_array($json) && isset($json['error']) && is_string($json['error']) ? sanitize_text_field($json['error']) : __('Chirps could not complete this request. Try again.', 'chirps-ai-chatbot-live-chat-lead-generation');
            return new WP_Error('api_' . $status, $message, array('status' => $status, 'limitReached' => $status === 402 || (!empty($json['limitReached']))));
        }
        return is_array($json) ? $json : array();
    }

    public static function ajax() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('message' => __('Administrator access is required.', 'chirps-ai-chatbot-live-chat-lead-generation')), 403);
        check_ajax_referer('chirps_ai_onboarding', 'nonce');
        $command = isset($_POST['command']) && is_string($_POST['command']) ? sanitize_key(wp_unslash($_POST['command'])) : '';
        $connection = self::connection();
        if ($command === 'status') {
            $cache_key = 'chirps_ai_plan_' . substr(hash('sha256', $connection['secret'] ?? ''), 0, 20);
            $cached_plan = get_transient($cache_key);
            $activity_key = 'chirps_ai_activity_' . substr(hash('sha256', $connection['secret'] ?? ''), 0, 20);
            $cached_activity = get_transient($activity_key);
            $refresh = !empty($_POST['refreshUsage']);
            $query = array();
            if (!$cached_plan || $refresh) $query[] = 'includeUsage=1';
            if (!$cached_activity || $refresh) $query[] = 'includeActivity=1';
            $result = self::request('GET', 'wordpress/installation' . ($query ? '?' . implode('&', $query) : ''));
            if (!is_wp_error($result)) {
                if (!empty($result['plan']) && is_array($result['plan'])) {
                    set_transient($cache_key, $result['plan'], 30);
                } elseif ($cached_plan && !$refresh) {
                    $result['plan'] = $cached_plan;
                }
                $activity = $result['activity'] ?? null;
                if (is_array($activity) && ($activity['assistantId'] ?? '') === ($connection['assistant_id'] ?? '') && ($activity['assistantId'] ?? '') === ($result['assistant']['id'] ?? '')) {
                    $safe_activity = array('assistantId' => $connection['assistant_id']);
                    foreach (array('unreadMessages', 'newLeads', 'upcomingBookings') as $field) {
                        if (!isset($activity[$field]) || !is_int($activity[$field]) || $activity[$field] < 0) break;
                        $safe_activity[$field] = $activity[$field];
                    }
                    if (count($safe_activity) === 4 && !empty($activity['checkedAt']) && is_string($activity['checkedAt'])) {
                        $safe_activity['checkedAt'] = sanitize_text_field($activity['checkedAt']);
                        set_transient($activity_key, $safe_activity, 10);
                        $result['activity'] = $safe_activity;
                    } else {
                        $result['activity'] = null;
                    }
                } else {
                    $result['activity'] = $cached_activity && !$refresh && ($cached_activity['assistantId'] ?? '') === ($result['assistant']['id'] ?? '') ? $cached_activity : null;
                }
                $assistant = $result['assistant'] ?? null;
                $installed = self::install_ready($assistant);
                if (is_array($assistant) && ($assistant['setup_status'] ?? '') === 'ready' && !empty($assistant['is_active']) && !$installed) {
                    $result = new WP_Error('display_save', __('Your assistant is ready, but its website installation could not be saved. Try again.', 'chirps-ai-chatbot-live-chat-lead-generation'));
                } else {
                    $result['enabled'] = get_option(Chirps_AI_Plugin::OPTION, array())['enabled'] ?? '0';
                }
            }
        } elseif ($command === 'create') {
            $input = array();
            foreach (array('businessName', 'businessUrl', 'language', 'tonePersonality', 'supportEmail', 'additionalInstructions') as $field) {
                $input[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? sanitize_textarea_field(wp_unslash($_POST[$field])) : '';
            }
            $input['knowledgeBaseType'] = 'url';
            $input['knowledgeBaseUrl'] = $input['businessUrl'];
            $input['isMultiLanguage'] = true;
            $input['maxPages'] = 20;
            $input['maxDepth'] = 2;
            $result = self::request('POST', 'assistants', $input);
            // The developer API returns more fields than the admin screen needs.
            if (!is_wp_error($result)) $result = array('created' => true);
        } elseif ($command === 'train') {
            $result = self::request('POST', 'wordpress/setup');
            if (!is_wp_error($result)) {
                $connection['sync_until'] = time() + 1800;
                update_option(self::OPTION, $connection, false);
                self::schedule_sync();
            }
        } elseif ($command === 'display') {
            $enabled = isset($_POST['enabled']) && $_POST['enabled'] === '1';
            // Resume can repair a previous incomplete installation after rechecking
            // the bound assistant's readiness. Never enable from browser data alone.
            $result = $enabled ? self::request('GET', 'wordpress/installation') : array();
            if (!is_wp_error($result) && $enabled) {
                $assistant = $result['assistant'] ?? null;
                if (!is_array($assistant) || ($assistant['id'] ?? '') !== ($connection['assistant_id'] ?? '') || ($assistant['setup_status'] ?? '') !== 'ready' || empty($assistant['is_active'])) {
                    $result = new WP_Error('not_ready', __('Activate your assistant in Chirps before showing it on your website.', 'chirps-ai-chatbot-live-chat-lead-generation'));
                } elseif (!self::install_ready($assistant)) {
                    $result = new WP_Error('display_save', __('Your assistant is ready, but its website installation could not be saved. Try again.', 'chirps-ai-chatbot-live-chat-lead-generation'));
                }
            }
            $connection = self::connection();
            $options = get_option(Chirps_AI_Plugin::OPTION, array());
            if (!is_wp_error($result) && (empty($connection['secret']) || empty($options['assistant_id']) || ($connection['installed_id'] ?? '') !== $options['assistant_id'] || ($connection['assistant_id'] ?? '') !== $options['assistant_id'])) {
                $result = new WP_Error('not_ready', __('Your connected assistant is not ready to display yet.', 'chirps-ai-chatbot-live-chat-lead-generation'));
            }
            if (!is_wp_error($result)) {
                if (!Chirps_AI_Plugin::set_connected_display($options['assistant_id'], $enabled)) {
                    $result = new WP_Error('display_save', __('Your website display setting could not be saved. Try again.', 'chirps-ai-chatbot-live-chat-lead-generation'));
                } else {
                    $connection['display_paused'] = !$enabled;
                    update_option(self::OPTION, $connection, false);
                    $result = array('enabled' => $enabled ? '1' : '0');
                }
            }
        } elseif ($command === 'disconnect') {
            $result = self::request('DELETE', 'wordpress/installation');
            $already_revoked = is_wp_error($result) && in_array($result->get_error_code(), array('api_401', 'api_403', 'reconnect'), true);
            if (!is_wp_error($result) || $already_revoked) {
                delete_option(self::OPTION);
                wp_clear_scheduled_hook(self::SYNC_HOOK);
                $options = get_option(Chirps_AI_Plugin::OPTION, array());
                $options['enabled'] = '0';
                update_option(Chirps_AI_Plugin::OPTION, $options);
                $result = array('disconnected' => true);
            }
        } else {
            wp_send_json_error(array('message' => __('Unknown setup action.', 'chirps-ai-chatbot-live-chat-lead-generation')), 400);
        }
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            wp_send_json_error(array('message' => $result->get_error_message(), 'status' => is_array($data) ? ($data['status'] ?? 503) : 503, 'limitReached' => is_array($data) && !empty($data['limitReached'])), 400);
        }
        wp_send_json_success($result);
    }

    public static function icon($name) {
        // Bundled WordPress icons: no third-party fonts or scripts.
        return '<span class="dashicons dashicons-' . esc_attr($name) . '" aria-hidden="true"></span>';
    }

    public static function render() {
        $connected = !empty(self::connection()['secret']);
        ?>
        <section class="chirps-admin__card chirps-setup" id="chirps-setup" data-connected="<?php echo $connected ? '1' : '0'; ?>">
            <div class="chirps-setup__intro"><span class="chirps-admin__eyebrow"><?php esc_html_e('YOUR WEBSITE ASSISTANT', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span><h2><?php esc_html_e('From your website to helpful answers.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h2><p><?php esc_html_e('Tell Chirps about your business. We’ll read your website, build your assistant, and add it here automatically.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p></div>
            <ol class="chirps-steps" aria-label="<?php esc_attr_e('Setup steps', 'chirps-ai-chatbot-live-chat-lead-generation'); ?>"><li class="is-current" data-step="connect"><?php echo wp_kses_post(self::icon('admin-links')); ?><span><?php esc_html_e('Connect', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span></li><li data-step="business"><?php echo wp_kses_post(self::icon('store')); ?><span><?php esc_html_e('Your business', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span></li><li data-step="ready"><?php echo wp_kses_post(self::icon('format-chat')); ?><span><?php esc_html_e('Go live', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span></li></ol>
            <div class="chirps-setup__notice" role="alert" hidden></div>
            <?php if (!$connected) : ?>
            <div class="chirps-setup__connect"><div class="chirps-setup__connection-mark"><?php echo wp_kses_post(self::icon('admin-links')); ?></div><h3><?php esc_html_e('Connect once. Set up right here.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h3><p><?php esc_html_e('Sign in or create a Chirps account, then return to WordPress to create your assistant. Already have one? Choose it when connecting.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="chirps_ai_connect" /><?php wp_nonce_field('chirps_ai_connect'); ?><button class="button button-primary" type="submit"><?php echo wp_kses_post(self::icon('admin-links')); ?><?php esc_html_e('Connect Chirps account', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button></form><p class="description"><?php esc_html_e('A private key stays on your WordPress server. Your visitors never receive it.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p></div>
            <?php else : ?>
            <p id="chirps-setup-checking" role="status"><?php esc_html_e('Checking your saved setup…', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
            <form id="chirps-business-form" hidden>
                <fieldset data-panel="1"><legend><?php esc_html_e('What business should your assistant know?', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></legend>
                    <label class="chirps-admin__label" for="chirps-business-name"><?php esc_html_e('Business name', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label><input id="chirps-business-name" name="businessName" type="text" required minlength="2" maxlength="100" value="<?php echo esc_attr(get_bloginfo('name')); ?>" autocomplete="organization" />
                    <label class="chirps-admin__label" for="chirps-business-url"><?php esc_html_e('Public business website', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label><input id="chirps-business-url" name="businessUrl" type="url" required maxlength="500" value="<?php echo esc_attr(home_url('/')); ?>" autocomplete="url" /><p class="description"><?php esc_html_e('We use your public pages for answers. For a localhost preview, enter your public business website; Chirps cannot read localhost or private pages.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                    <label class="chirps-admin__label" for="chirps-support-email"><?php esc_html_e('Contact email', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label><input id="chirps-support-email" name="supportEmail" type="email" required maxlength="320" value="<?php echo esc_attr(get_option('admin_email')); ?>" autocomplete="email" />
                    <button class="button button-primary" type="button" data-next><?php esc_html_e('Continue', 'chirps-ai-chatbot-live-chat-lead-generation'); ?><?php echo wp_kses_post(self::icon('arrow-right-alt2')); ?></button>
                </fieldset>
                <fieldset data-panel="2" hidden><legend><?php esc_html_e('How should it help your visitors?', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></legend><div class="chirps-setup__fields">
                    <div><label class="chirps-admin__label" for="chirps-language"><?php esc_html_e('Main language', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label><select id="chirps-language" name="language"><?php foreach (array('en' => 'English', 'fr' => 'Français', 'de' => 'Deutsch', 'es' => 'Español', 'it' => 'Italiano', 'pt' => 'Português', 'ar' => 'العربية', 'nl' => 'Nederlands') as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected(substr(get_locale(), 0, 2), $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></div>
                    <div><label class="chirps-admin__label" for="chirps-tone"><?php esc_html_e('Conversation style', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label><select id="chirps-tone" name="tonePersonality"><option value="professional"><?php esc_html_e('Professional', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></option><option value="friendly"><?php esc_html_e('Friendly', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></option><option value="casual"><?php esc_html_e('Casual', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></option></select></div></div>
                    <label class="chirps-admin__label" for="chirps-instructions"><?php esc_html_e('Anything it should know? (optional)', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label><textarea id="chirps-instructions" name="additionalInstructions" rows="3" maxlength="10000" placeholder="<?php esc_attr_e('For example: explain our services, help customers choose a product, and offer to contact our team.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?>"></textarea>
                    <div class="chirps-setup__review"><?php echo wp_kses_post(self::icon('shield')); ?><p><?php esc_html_e('Chirps will read your public website and install your assistant when it is ready. Your plan’s assistant and knowledge limits apply. You can pause visitor display at any time.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p></div>
                    <div class="chirps-admin__actions"><button class="button button-secondary" type="button" data-back><?php esc_html_e('Back', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button><button class="button button-primary" type="submit"><?php echo wp_kses_post(self::icon('plus-alt2')); ?><?php esc_html_e('Create & install my assistant', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button></div>
                </fieldset>
            </form>
            <div id="chirps-training" hidden><div class="chirps-training__mark"><?php echo wp_kses_post(self::icon('update')); ?></div><h3 id="chirps-training-title"><?php esc_html_e('Preparing your assistant…', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h3><p id="chirps-training-detail" role="status" aria-live="polite"><?php esc_html_e('Your progress is saved. You can return to this page.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p><ol class="chirps-training__list"><li data-phase="created"><?php echo wp_kses_post(self::icon('yes')); ?><?php esc_html_e('Create your assistant', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></li><li data-phase="scraping"><?php echo wp_kses_post(self::icon('admin-site-alt3')); ?><?php esc_html_e('Read your website', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></li><li data-phase="generating_prompt"><?php echo wp_kses_post(self::icon('welcome-learn-more')); ?><?php esc_html_e('Prepare its answers', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></li><li data-phase="ready"><?php echo wp_kses_post(self::icon('format-chat')); ?><?php esc_html_e('Add it to your WordPress site', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></li></ol><button class="button button-secondary" type="button" data-retry hidden><?php esc_html_e('Retry setup', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button></div>
            <div id="chirps-ready" hidden>
                <div class="chirps-ready__heading"><span class="chirps-ready__mark"><?php echo wp_kses_post(self::icon('yes-alt')); ?></span><div><span class="chirps-ready__badge" id="chirps-live-badge"></span><h3 id="chirps-assistant-name"></h3><p id="chirps-ready-detail"></p></div></div>
                <div class="chirps-admin__actions chirps-ready__actions">
                    <a class="button button-primary" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(self::icon('external')); ?><?php esc_html_e('View on my website', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></a>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="chirps_ai_connect" /><?php wp_nonce_field('chirps_ai_connect'); ?><button type="submit" class="button button-secondary"><?php echo wp_kses_post(self::icon('randomize')); ?><?php esc_html_e('Change assistant', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button></form>
                    <button type="button" class="button button-secondary" data-display-toggle><span class="dashicons dashicons-controls-pause" aria-hidden="true"></span><span data-display-label><?php esc_html_e('Pause on my website', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span></button>
                </div>
                <p class="description"><?php esc_html_e('Already installed—no extra save needed. Change assistant lets you choose another assistant from your Chirps workspace. Only one appears on this site at a time.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
            </div>
            <div class="chirps-setup__account"><span><?php echo wp_kses_post(self::icon('lock')); ?><?php esc_html_e('Chirps account connected', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="chirps_ai_connect" /><?php wp_nonce_field('chirps_ai_connect'); ?><button type="submit" class="button-link"><?php esc_html_e('Reconnect account', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button></form><button type="button" class="button-link" data-disconnect><?php esc_html_e('Disconnect', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button></div>
            <?php endif; ?>
        </section>
        <?php
    }
}
Chirps_AI_Onboarding::init();
