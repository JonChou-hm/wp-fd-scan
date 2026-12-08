<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
// Nonce + capability check before reading any $_POST values.
if ( isset( $_POST['save_api'], $_POST['_oaib_nonce'] )
    && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_oaib_nonce'] ) ), 'oaib_save_api' )
    && current_user_can( 'manage_options' ) ) {

    if ( ! empty( $_POST['oaib_openai_api_key'] ) ) {
        update_option( 'oaib_openai_api_key', sanitize_text_field( wp_unslash( $_POST['oaib_openai_api_key'] ) ), false );
    }
    update_option(
        'oaib_openai_gpt_model',
        sanitize_text_field( isset( $_POST['oaib_openai_gpt_model'] ) ? wp_unslash( $_POST['oaib_openai_gpt_model'] ) : 'gpt-5.4-mini' )
    );
    update_option(
        'oaib_image_generation_api',
        sanitize_text_field( isset( $_POST['oaib_image_generation_api'] ) ? wp_unslash( $_POST['oaib_image_generation_api'] ) : 'none' )
    );
    update_option(
        'oaib_openai_selected_author',
        absint( $_POST['oaib_openai_selected_author'] ?? 1 )
    );

    echo '<div class="oaib-notice-success">✅ API settings saved.</div>';
}

$oaib_has_key = (bool) get_option( 'oaib_openai_api_key' );
$oaib_model   = get_option( 'oaib_openai_gpt_model', 'gpt-5.4-mini' );
$oaib_img_api = get_option( 'oaib_image_generation_api', 'none' );
$oaib_author  = (int) get_option( 'oaib_openai_selected_author', 1 );
$oaib_authors = get_users( [ 'who' => 'authors', 'fields' => [ 'ID', 'display_name' ] ] );
?>
<div class="wrap oaib-wrap">
    <div class="oaib-page-title"><h1>🔑 API & Integrations</h1></div>
    <p class="oaib-subtitle">Connect your own OpenAI API key. The plugin makes API calls directly from your server — no data is sent to any other service.</p>

    <form method="post">
        <?php wp_nonce_field( 'oaib_save_api', '_oaib_nonce' ); ?>

        <div class="oaib-cards cols-2">
            <div class="oaib-card">
                <h2>OpenAI API Key</h2>
                <p style="font-size:13px;color:#666">Get yours at <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener">platform.openai.com/api-keys</a>. The key is stored securely in <code>wp_options</code> and never displayed back.</p>
                <div class="oaib-form-row">
                    <label>API Key</label>
                    <input type="password" name="oaib_openai_api_key" value="" placeholder="<?php echo esc_attr( $oaib_has_key ? __( 'Saved — submit a new key to replace', 'mrniche-autoblogger-ai' ) : 'sk-...' ); ?>" autocomplete="off" style="width:100%;font-family:monospace">
                </div>
                <div class="oaib-form-row">
                    <label>Model</label>
                    <select name="oaib_openai_gpt_model">
                        <option value="gpt-5.4-mini" <?php selected( $oaib_model, 'gpt-5.4-mini' ); ?>>GPT-5.4 Mini — recommended</option>
                        <option value="gpt-5.4-nano" <?php selected( $oaib_model, 'gpt-5.4-nano' ); ?>>GPT-5.4 Nano — cheapest</option>
                        <option value="gpt-5.4"      <?php selected( $oaib_model, 'gpt-5.4' ); ?>>GPT-5.4 — premium</option>
                        <option value="gpt-5.5"      <?php selected( $oaib_model, 'gpt-5.5' ); ?>>GPT-5.5 — flagship</option>
                    </select>
                </div>
            </div>

            <div class="oaib-card">
                <h2>Featured Image (optional)</h2>
                <div class="oaib-form-row">
                    <label>Image source</label>
                    <select name="oaib_image_generation_api">
                        <option value="none"  <?php selected( $oaib_img_api, 'none'  ); ?>>None — text-only articles</option>
                        <option value="dalle" <?php selected( $oaib_img_api, 'dalle' ); ?>>OpenAI Images (gpt-image-1) — uses your OpenAI key</option>
                    </select>
                    <span class="oaib-help">Lite uses OpenAI's gpt-image-1 model (your OpenAI key). Pro adds a model picker plus Unsplash, Imagine.art, MonsterAPI, and multi-image articles.</span>
                </div>

                <div class="oaib-form-row">
                    <label>Default post author</label>
                    <select name="oaib_openai_selected_author">
                        <?php foreach ( $oaib_authors as $oaib_user ) : ?>
                            <option value="<?php echo esc_attr( $oaib_user->ID ); ?>" <?php selected( $oaib_author, $oaib_user->ID ); ?>><?php echo esc_html( $oaib_user->display_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <p style="margin-top:20px"><button type="submit" name="save_api" class="oaib-btn oaib-btn-primary">💾 Save settings</button></p>
    </form>

    <?php OAIB_Admin::upgrade_banner( 'Need more image options?', 'Pro adds Unsplash (free), Imagine.art and MonsterAPI providers, multi-image articles, and per-style image prompts.' ); ?>
</div>
