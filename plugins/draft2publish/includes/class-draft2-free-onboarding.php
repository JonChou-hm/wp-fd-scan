<?php
/** Local fixed-choice onboarding and Gemini quota diagnostics for Free. */
class Draft2_Free_Onboarding {
    const ANSWER_OPTION = 'draft2_free_how_found';
    const INITIALIZED_OPTION = 'draft2_free_gate_initialized';
    const REQUIRED_OPTION = 'draft2_free_answer_required';
    const NONCE_ACTION = 'draft2_free_save_onboarding';
    const NONCE_FIELD = 'draft2_free_onboarding_nonce';
    const ANSWER_FIELD = 'draft2_free_how_found';
    const FORM_ACTION = 'draft2_free_onboarding';
    const WARNING_OPTION = 'draft2_gemini_zero_limit_warning';
    const DISMISSED_OPTION = 'draft2_install_source_dismissed';
    const TOKEN_OPTION = 'draft2_install_source_token';

    private const KEY_OPTIONS = array('draft2_gemini_api_key');
    private const LEGACY_OPTIONS = array('draft2_model_migration_version', 'draft2_active_ai_model', 'draft2_weekly_schedule', 'draft2_content_niche', 'draft2_last_generation', 'draft2_generation_history', 'draft2_token_usage', 'draft2_publish_status');

    public static function answer_choices() {
        return array('wordpress_directory' => 'WordPress.org', 'search_engine' => 'Search engine', 'ai_assistant' => 'AI assistant', 'social_media' => 'Social media', 'recommendation' => 'Friend or colleague recommendation', 'blog_or_publication' => 'Blog or publication', 'other' => 'Other');
    }

    public static function capture_install_gate() {
        if (get_option(self::INITIALIZED_OPTION, false)) { return; }
        $existing = self::has_configured_provider_key();
        foreach (self::LEGACY_OPTIONS as $option) { if (get_option($option, null) !== null) { $existing = true; break; } }
        update_option(self::INITIALIZED_OPTION, '1', false);
        update_option(self::REQUIRED_OPTION, $existing ? '0' : '1', false);
    }

    public static function has_configured_provider_key() {
        foreach (self::KEY_OPTIONS as $option) { $value = get_option($option, ''); if (is_string($value) && trim($value) !== '') { return true; } }
        return false;
    }

    public static function get_answer() {
        $answer = (string) get_option(self::ANSWER_OPTION, '');
        return array_key_exists($answer, self::answer_choices()) ? $answer : '';
    }

    public static function requires_answer() { return !empty(get_option(self::REQUIRED_OPTION, false)) && self::get_answer() === '' && !get_option(self::DISMISSED_OPTION, false); }
    public static function can_generate() { return true; }

    public static function save_answer($answer, $nonce) {
        if (!function_exists('current_user_can') || !current_user_can('manage_options') || !wp_verify_nonce($nonce, self::NONCE_ACTION)) { return false; }
        $answer = sanitize_key((string) $answer);
        if (!array_key_exists($answer, self::answer_choices())) { return false; }
        update_option(self::ANSWER_OPTION, $answer, false);
        $token = get_option(self::TOKEN_OPTION, '');
        if (!is_string($token) || !preg_match('/^[a-f0-9-]{16,64}$/', $token)) {
            $token = wp_generate_uuid4();
            update_option(self::TOKEN_OPTION, $token, false);
        }
        wp_remote_post('https://draft2publish.ai/wp-json/d2p/v1/install-source', array(
            'timeout'=>2, 'blocking'=>false, 'user-agent'=>'Draft2Publish/' . DRAFT2_VERSION,
            'body'=>array('answer'=>$answer, 'version'=>DRAFT2_VERSION, 'build'=>'free', 'install_token'=>$token),
        ));
        return true;
    }

    public static function handle_submission() {
        $answer = isset($_POST[self::ANSWER_FIELD]) ? wp_unslash($_POST[self::ANSWER_FIELD]) : '';
        $nonce = isset($_POST[self::NONCE_FIELD]) ? wp_unslash($_POST[self::NONCE_FIELD]) : '';
        $dismiss = isset($_POST['decision']) && sanitize_key(wp_unslash($_POST['decision'])) === 'dismiss';
        $saved = false;
        if ($dismiss && current_user_can('manage_options') && wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            update_option(self::DISMISSED_OPTION, true, false);
            $saved = true;
        } elseif (!$dismiss) {
            $saved = self::save_answer($answer, $nonce);
        }
        if (!current_user_can('manage_options')) { wp_die(esc_html__('You are not allowed to update this setting.', 'draft2publish'), '', array('response' => 403)); }
        if (!$saved && !wp_verify_nonce($nonce, self::NONCE_ACTION)) { wp_die(esc_html__('The onboarding form expired. Reload the page and try again.', 'draft2publish'), '', array('response' => 403)); }
        $url = wp_get_referer();
        if (!$url) { $url = admin_url('admin.php?page=draft2publish'); }
        wp_safe_redirect(add_query_arg('draft2_onboarding_saved', $saved ? '1' : '0', $url));
        exit;
    }

    public static function render_prompt() {
        if (!self::requires_answer()) { return ''; }
        $html = '<section class="draft2-release-onboarding"><h2>One quick question</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        $html .= '<input type="hidden" name="action" value="' . esc_attr(self::FORM_ACTION) . '">';
        $html .= wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD, false, false);
        $html .= '<p>Saving sends your answer, plugin version, build and a random installation token to draft2publish.ai. Dismiss sends nothing.</p>';
        $html .= '<label for="draft2-free-how-found">How did you find Draft2Publish?</label> <select id="draft2-free-how-found" name="' . esc_attr(self::ANSWER_FIELD) . '" required><option value="">Choose one</option>';
        foreach (self::answer_choices() as $value => $label) { $html .= '<option value="' . esc_attr($value) . '">' . esc_html($label) . '</option>'; }
        return $html . '</select> <button type="submit" class="button button-primary">Save answer</button> <button type="submit" class="button" name="decision" value="dismiss" formnovalidate>Dismiss</button></form></section>'; 
    }

    public static function is_gemini_limit_zero($error) {
        if (is_object($error) && method_exists($error, 'get_error_message')) { $text = $error->get_error_message(); }
        elseif (is_array($error)) { $text = wp_json_encode($error); }
        else { $text = (string) $error; }
        return preg_match('/(?:\blimit\b|[\'\"]?quota_limit_value[\'\"]?)\s*(?::|=|\bis\s*)\s*[\'\"]?0(?:\b|[\'\"])/i', (string) $text) === 1 || preg_match('/\blimit\s+[\'\"]0[\'\"]/i', (string) $text) === 1;
    }

    public static function gemini_limit_zero_warning($error) {
        if (!self::is_gemini_limit_zero($error)) { return ''; }
        return __('Google reports a Gemini request quota limit of zero for this project or model. Check the Google project billing and model quota before retrying.', 'draft2publish');
    }
}
