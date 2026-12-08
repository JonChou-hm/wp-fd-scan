<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
// Nonce + capability check before any $_POST access.
if ( isset( $_POST['save_prompts'], $_POST['_oaib_nonce'] )
    && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_oaib_nonce'] ) ), 'oaib_save_prompts' )
    && current_user_can( 'manage_options' ) ) {

    update_option(
        'oaib_openai_system_prompt',
        sanitize_textarea_field( wp_unslash( $_POST['oaib_openai_system_prompt'] ?? '' ) )
    );
    update_option(
        'oaib_openai_title_prompt',
        sanitize_textarea_field( wp_unslash( $_POST['oaib_openai_title_prompt'] ?? '' ) )
    );
    update_option(
        'oaib_openai_article_generation_prompt',
        sanitize_textarea_field( wp_unslash( $_POST['oaib_openai_article_generation_prompt'] ?? '' ) )
    );
    update_option(
        'oaib_openai_image_prompt',
        sanitize_textarea_field( wp_unslash( $_POST['oaib_openai_image_prompt'] ?? '' ) )
    );

    echo '<div class="oaib-notice-success">✅ Prompts saved.</div>';
}

// Restore-to-default handler — re-runs seed_defaults but only for prompt keys.
if ( isset( $_POST['reset_prompts'], $_POST['_oaib_nonce_reset'] )
    && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_oaib_nonce_reset'] ) ), 'oaib_reset_prompts' )
    && current_user_can( 'manage_options' ) ) {

    foreach ( [ 'oaib_openai_system_prompt', 'oaib_openai_title_prompt', 'oaib_openai_article_generation_prompt', 'oaib_openai_image_prompt' ] as $oaib_k ) {
        delete_option( $oaib_k );
    }
    OAIB_Activator::seed_defaults();
    echo '<div class="oaib-notice-success">✅ Prompts restored to defaults.</div>';
}

$oaib_system  = (string) get_option( 'oaib_openai_system_prompt', '' );
$oaib_title   = (string) get_option( 'oaib_openai_title_prompt', '' );
$oaib_article = (string) get_option( 'oaib_openai_article_generation_prompt', '' );
$oaib_image   = (string) get_option( 'oaib_openai_image_prompt', '' );
?>
<div class="wrap oaib-wrap">
    <div class="oaib-page-title"><h1>💬 Prompt Studio</h1></div>
    <p class="oaib-subtitle">Edit the prompts the plugin sends to OpenAI. Sensible defaults ship out of the box — change them only if you want to tune the output for your niche.</p>

    <form method="post">
        <?php wp_nonce_field( 'oaib_save_prompts', '_oaib_nonce' ); ?>

        <div class="oaib-card" style="margin-bottom:18px">
            <h2>System prompt</h2>
            <p style="font-size:13px;color:#666;margin:0 0 8px">Sets the assistant's persona. Sent as the <code>system</code> message on every chat completion.</p>
            <textarea name="oaib_openai_system_prompt" rows="4" style="width:100%;font-family:monospace;font-size:13px"><?php echo esc_textarea( $oaib_system ); ?></textarea>
        </div>

        <div class="oaib-card" style="margin-bottom:18px">
            <h2>Title generation prompt</h2>
            <p style="font-size:13px;color:#666;margin:0 0 8px">Used by Manual Posting → Step 1. The literal placeholder <code>[CATEGORY]</code> is replaced with the WordPress category name at request time.</p>
            <textarea name="oaib_openai_title_prompt" rows="8" style="width:100%;font-family:monospace;font-size:13px"><?php echo esc_textarea( $oaib_title ); ?></textarea>
        </div>

        <div class="oaib-card" style="margin-bottom:18px">
            <h2>Article generation prompt</h2>
            <p style="font-size:13px;color:#666;margin:0 0 8px">The brief sent for each article. <code>[TITLE]</code> is replaced with the chosen title; any Content Brief from Manual Posting is appended below this prompt.</p>
            <textarea name="oaib_openai_article_generation_prompt" rows="10" style="width:100%;font-family:monospace;font-size:13px"><?php echo esc_textarea( $oaib_article ); ?></textarea>
        </div>

        <div class="oaib-card" style="margin-bottom:18px">
            <h2>Image generation prompt</h2>
            <p style="font-size:13px;color:#666;margin:0 0 8px">Used when image generation is enabled in API &amp; Integrations. <code>[TITLE]</code> is replaced with the article title.</p>
            <textarea name="oaib_openai_image_prompt" rows="4" style="width:100%;font-family:monospace;font-size:13px"><?php echo esc_textarea( $oaib_image ); ?></textarea>
        </div>

        <p style="display:flex;gap:10px;align-items:center">
            <button type="submit" name="save_prompts" class="oaib-btn oaib-btn-primary">💾 Save prompts</button>
            <span style="font-size:12px;color:#888">Use the placeholders <code>[CATEGORY]</code> and <code>[TITLE]</code> exactly as shown — they're substituted before the request is sent.</span>
        </p>
    </form>

    <form method="post" style="margin-top:14px">
        <?php wp_nonce_field( 'oaib_reset_prompts', '_oaib_nonce_reset' ); ?>
        <button type="submit" name="reset_prompts" class="oaib-btn oaib-btn-ghost" onclick="return confirm('Reset all four prompts to the shipped defaults?')">↺ Restore defaults</button>
    </form>

    <?php OAIB_Admin::upgrade_banner( 'Want per-style prompt profiles?', 'Pro adds Writing Styles — save multiple prompt sets (formal, conversational, technical, journalistic) and pick one per generation, plus a live token counter and variable autocomplete.' ); ?>
</div>
