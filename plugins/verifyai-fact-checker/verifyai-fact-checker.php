<?php
/**
 * Plugin Name:       VerifyAI - Fact Checker
 * Description:       Scans your content for factual errors using OpenAI or Google Gemini with live Google Search grounding.
 * Version:           1.0.1
 * Author:            Hamza Iqbal
 * License:           GPLv2
 * Text Domain:       verifyai-fact-checker
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

// --- 1. SETTINGS & MENU ---
function vaifc_add_admin_menu() {
    add_options_page(
        'VerifyAI Settings',
        'VerifyAI',
        'manage_options',
        'verifyai-settings',
        'vaifc_settings_page_html'
    );
}
add_action( 'admin_menu', 'vaifc_add_admin_menu' );

function vaifc_register_settings() {
    register_setting( 'vaifc_options_group', 'vaifc_ai_provider', 'sanitize_text_field' );
    register_setting( 'vaifc_options_group', 'vaifc_openai_api_key', 'sanitize_text_field' );
    register_setting( 'vaifc_options_group', 'vaifc_gemini_api_key', 'sanitize_text_field' );
}
add_action( 'admin_init', 'vaifc_register_settings' );

// --- 2. ENQUEUE SCRIPTS ---
function vaifc_enqueue_admin_scripts( $hook ) {
    global $post;
    $is_settings_page = ( 'settings_page_verifyai-settings' === $hook );
    $is_post_edit     = ( 'post.php' === $hook || 'post-new.php' === $hook );

    if ( ! $is_settings_page && ! $is_post_edit ) {
        return;
    }

    wp_enqueue_script( 
        'vaifc-admin-js', 
        plugins_url( 'assets/js/admin.js', __FILE__ ), 
        array( 'jquery' ), 
        '1.0.1', 
        true 
    );

    // Renamed variable to match prefix rule
    wp_localize_script( 'vaifc-admin-js', 'vaifc_vars', array(
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'vaifc_scan_nonce' )
    ));
}
add_action( 'admin_enqueue_scripts', 'vaifc_enqueue_admin_scripts' );

// --- 3. THE SETTINGS PAGE ---
function vaifc_settings_page_html() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    
    $provider = get_option('vaifc_ai_provider', 'openai');
    $active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';
    ?>
    <div class="wrap">
        <h1>✅ VerifyAI Settings</h1>
        <h2 class="nav-tab-wrapper">
            <a href="?page=verifyai-settings&tab=general" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>">General Settings</a>
            <a href="?page=verifyai-settings&tab=pro" class="nav-tab <?php echo $active_tab === 'pro' ? 'nav-tab-active' : ''; ?>" style="color: #d63638;">🚀 Pro Features (Coming Soon)</a>
        </h2>

        <?php if ($active_tab === 'general'): ?>
            <div style="background: #fff; padding: 20px; border: 1px solid #ccc; margin-top: 20px;">
                <form method="post" action="options.php">
                    <?php settings_fields( 'vaifc_options_group' ); ?>
                    <h2>1. Choose AI Provider</h2>
                    <select name="vaifc_ai_provider" id="vaifc_ai_provider" style="margin-bottom: 20px;">
                        <option value="openai" <?php selected($provider, 'openai'); ?>>OpenAI (GPT-4o-mini)</option>
                        <option value="gemini" <?php selected($provider, 'gemini'); ?>>Google Gemini (2.5 Flash)</option>
                    </select>

                    <div id="section-openai" style="display: <?php echo ($provider === 'openai') ? 'block' : 'none'; ?>;">
                        <label for="vaifc_openai_api_key" style="font-weight:bold; display:block;">OpenAI API Key:</label>
                        <input type="password" id="vaifc_openai_api_key" name="vaifc_openai_api_key" value="<?php echo esc_attr( get_option('vaifc_openai_api_key') ); ?>" class="regular-text" />
                    </div>

                    <div id="section-gemini" style="display: <?php echo ($provider === 'gemini') ? 'block' : 'none'; ?>;">
                        <label for="vaifc_gemini_api_key" style="font-weight:bold; display:block;">Google Gemini API Key:</label>
                        <input type="password" id="vaifc_gemini_api_key" name="vaifc_gemini_api_key" value="<?php echo esc_attr( get_option('vaifc_gemini_api_key') ); ?>" class="regular-text" />
                    </div>

                    <?php submit_button('Save Settings'); ?>
                </form>
            </div>
        <?php else: ?>
            <div style="background: #fff; padding: 30px; border: 1px solid #ccc; margin-top: 20px;">
                <h2>Pro Features (Coming Soon)</h2>
                <p>Bulk scanning and Auto-Fix features are under development.</p>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

// --- 4. THE SIDEBAR META BOX ---
function vaifc_add_meta_box() {
    add_meta_box('vaifc_fact_check_box', '✅ VerifyAI Fact Checker', 'vaifc_render_meta_box', 'post', 'side', 'high');
}
add_action( 'add_meta_boxes', 'vaifc_add_meta_box' );

function vaifc_render_meta_box( $post ) {
    $provider = get_option('vaifc_ai_provider', 'openai');
    ?>
    <div id="vaifc-wrapper">
        <p>Using: <strong><?php echo esc_html( ucfirst($provider) ); ?></strong></p>
        <button type="button" id="vaifc-scan-btn" class="button button-primary" style="width:100%;">Scan Content</button>
        <div id="vaifc-loading" style="display:none; margin-top:10px;">Checking facts...</div>
        <div id="vaifc-report" style="margin-top:15px;"></div>
    </div>
    <?php
}

// --- 5. THE AI LOGIC ---
add_action( 'wp_ajax_vaifc_scan_content', 'vaifc_scan_content_handler' );

function vaifc_scan_content_handler() {
    // 1. Check Nonce
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'vaifc_scan_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed.' ) );
    }

    // 2. Sanitize Input
    $content = isset($_POST['content']) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
    $provider = get_option('vaifc_ai_provider', 'openai');
    $current_date = gmdate("l, F j, Y");

    $prompt = "Current Date: $current_date.\n" .
              "You are a strict Fact Checker. Your goal is to identify false claims or outdated information.\n" .
              "Rules:\n" .
              "1. Do NOT summarize the text.\n" .
              "2. Do NOT analyze correct parts. Ignore them completely.\n" .
              "3. If the text is factually correct, reply ONLY with this HTML: <div style='color:green; font-weight:bold'>✅ Content is factually accurate.</div>\n" .
              "4. If there are errors, list ONLY the specific errors using this HTML format:\n" .
              "<div style='background:#fff5f5; border-left:4px solid red; padding:10px; margin-bottom:10px; font-size:12px;'>\n" .
              "   <strong>❌ Wrong:</strong> [Quote the exact wrong text]<br>\n" .
              "   <strong>✅ Correct:</strong> [Provide the fact]<br>\n" .
              "</div>\n" .
              "Text to check: " . substr($content, 0, 4000);

    // 3. Call AI
    $reply = 'Error connecting to AI.';
    
    if ( $provider === 'openai' ) {
        $api_key = get_option('vaifc_openai_api_key');
        if ( ! $api_key ) wp_send_json_error( array('message' => 'Missing API Key') );
        
        $response = wp_remote_post( 'https://api.openai.com/v1/chat/completions', array(
            'timeout' => 45,
            'headers' => array( 'Authorization' => 'Bearer ' . $api_key, 'Content-Type' => 'application/json' ),
            'body' => json_encode( array(
                'model' => 'gpt-4o-mini',
                'messages' => array( array( 'role' => 'user', 'content' => $prompt ) ),
                'temperature' => 0.2,
            ))
        ));
        
        if ( ! is_wp_error( $response ) ) {
            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( isset( $body['choices'][0]['message']['content'] ) ) {
                $reply = $body['choices'][0]['message']['content'];
            }
        }
    } else {
        $api_key = get_option('vaifc_gemini_api_key');
        if ( ! $api_key ) wp_send_json_error( array('message' => 'Missing API Key') );

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $api_key;
        $response = wp_remote_post( $url, array(
            'timeout' => 45,
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => json_encode( array(
                'contents' => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ),
                'tools' => array( array( 'googleSearch' => (object)[] ) )
            ))
        ));

        if ( ! is_wp_error( $response ) ) {
            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
                $reply = $body['candidates'][0]['content']['parts'][0]['text'];
                if ( isset($body['candidates'][0]['groundingMetadata']) ) {
                    $reply .= "<br><small>🔍 Verified with Google.</small>";
                }
            }
        }
    }

    wp_send_json_success( array( 'html' => wp_kses_post($reply) ) );
}