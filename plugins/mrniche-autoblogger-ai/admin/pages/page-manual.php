<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
$oaib_generated_titles = [];
$oaib_title_category   = 0;
$oaib_results          = [];

// ─── Step 1 — generate title ideas ─────────────────────────────────────────
// Inline nonce check first; only THEN read $_POST for the form payload.
if ( isset( $_POST['_oaib_nonce'] )
    && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_oaib_nonce'] ) ), 'oaib_generate_titles' )
    && current_user_can( 'manage_options' )
    && isset( $_POST['generate_titles'], $_POST['selected_category'] ) ) {

    $oaib_title_category = absint( $_POST['selected_category'] );
    $oaib_cat            = get_term( $oaib_title_category, 'category' );
    if ( $oaib_cat && ! is_wp_error( $oaib_cat ) ) {
        $oaib_template = (string) get_option( 'oaib_openai_title_prompt', '' );
        $oaib_prompt   = str_replace( '[CATEGORY]', $oaib_cat->name, $oaib_template );
        $oaib_raw      = OAIB_API::chat( $oaib_prompt );
        if ( $oaib_raw ) {
            // Parse "1. Title here" / "- Title" / plain lines
            $oaib_lines = preg_split( '/\r?\n/', trim( $oaib_raw ) );
            foreach ( $oaib_lines as $oaib_ln ) {
                $oaib_ln = trim( preg_replace( '/^\s*(?:\d+\.|[-*•])\s*/', '', $oaib_ln ) );
                $oaib_ln = trim( $oaib_ln, " \t\n\r\0\x0B\"'" );
                if ( $oaib_ln && strlen( $oaib_ln ) <= 200 ) {
                    $oaib_generated_titles[] = $oaib_ln;
                }
            }
            $oaib_generated_titles = array_slice( array_values( array_unique( $oaib_generated_titles ) ), 0, 10 );
        }
        if ( empty( $oaib_generated_titles ) ) {
            echo '<div class="oaib-notice-warn">⚠️ No titles returned. Check your OpenAI API key and the Logs page.</div>';
        }
    }
}

// ─── Step 2 — generate articles ────────────────────────────────────────────
if ( isset( $_POST['_oaib_nonce'] )
    && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_oaib_nonce'] ) ), 'oaib_generate_articles' )
    && current_user_can( 'manage_options' )
    && isset( $_POST['generate_articles'], $_POST['selected_titles'], $_POST['selected_category'] ) ) {

    // wp_unslash() recurses into arrays, so a single call covers every element.
    // WPCS does pattern matching, not semantic analysis — keep the unslash on
    // the same expression as the $_POST read so the linter sees them paired.
    $oaib_titles = isset( $_POST['selected_titles'] ) && is_array( $_POST['selected_titles'] )
        ? array_map( 'sanitize_text_field', wp_unslash( $_POST['selected_titles'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        : [];
    $oaib_cat_id       = absint( $_POST['selected_category'] );
    $oaib_brief        = sanitize_textarea_field( wp_unslash( $_POST['content_brief'] ?? '' ) );
    $oaib_publish_mode = sanitize_text_field( wp_unslash( $_POST['publish_mode'] ?? 'draft' ) );

    foreach ( $oaib_titles as $oaib_t ) {
        $oaib_r          = OAIB_Generator::generate_single( $oaib_t, $oaib_cat_id, $oaib_brief, $oaib_publish_mode );
        $oaib_r['title'] = $oaib_t;
        if ( $oaib_r['success'] ) {
            OAIB_Counter::increment();
        }
        $oaib_results[] = $oaib_r;
    }
}

// ─── Step 2-alt — bring your own titles ────────────────────────────────────
if ( isset( $_POST['_oaib_nonce'] )
    && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_oaib_nonce'] ) ), 'oaib_custom_titles' )
    && current_user_can( 'manage_options' )
    && isset( $_POST['generate_custom'], $_POST['custom_titles'], $_POST['selected_category'] ) ) {

    $oaib_cat_id       = absint( $_POST['selected_category'] );
    $oaib_brief        = sanitize_textarea_field( wp_unslash( $_POST['content_brief'] ?? '' ) );
    $oaib_publish_mode = sanitize_text_field( wp_unslash( $_POST['publish_mode'] ?? 'draft' ) );

    $oaib_lines  = preg_split( '/\r?\n/', sanitize_textarea_field( wp_unslash( $_POST['custom_titles'] ) ) );
    $oaib_titles = [];
    foreach ( $oaib_lines as $oaib_ln ) {
        $oaib_ln = trim( preg_replace( '/^\s*(?:\d+\.|[-*•])\s*/', '', $oaib_ln ) );
        if ( $oaib_ln !== '' && strlen( $oaib_ln ) <= 200 ) {
            $oaib_titles[] = $oaib_ln;
        }
    }
    $oaib_titles = array_values( array_unique( $oaib_titles ) );

    foreach ( $oaib_titles as $oaib_t ) {
        $oaib_r          = OAIB_Generator::generate_single( $oaib_t, $oaib_cat_id, $oaib_brief, $oaib_publish_mode );
        $oaib_r['title'] = $oaib_t;
        if ( $oaib_r['success'] ) {
            OAIB_Counter::increment();
        }
        $oaib_results[] = $oaib_r;
    }
}

$oaib_categories   = get_categories( [ 'hide_empty' => 0 ] );
$oaib_publish_mode = get_option( 'oaib_publish_mode', 'draft' );
$oaib_used         = OAIB_Counter::used();
?>
<div class="wrap oaib-wrap">
    <div class="oaib-page-title"><h1>✍️ Manual Posting</h1></div>
    <p class="oaib-subtitle">Generate AI title suggestions for a category — or paste your own titles — and let the plugin write the articles.</p>

    <?php if ( ! empty( $oaib_results ) ) : ?>
    <div class="oaib-card" style="margin-bottom:20px">
        <h2>Generation results</h2>
        <ul style="margin:0;padding:0;list-style:none">
            <?php foreach ( $oaib_results as $oaib_res ) : ?>
            <li style="padding:8px 10px;border-bottom:1px solid #f3f3f3;display:flex;align-items:center;gap:10px;font-size:13px">
                <span style="font-size:18px"><?php echo esc_html( $oaib_res['success'] ? '✅' : '⚠️' ); ?></span>
                <span style="flex:1"><strong><?php echo esc_html( $oaib_res['title'] ); ?></strong>
                    <?php if ( $oaib_res['success'] && ! empty( $oaib_res['post_id'] ) ) : ?>
                        — <a href="<?php echo esc_url( get_edit_post_link( $oaib_res['post_id'] ) ); ?>">Edit post</a>
                    <?php else : ?>
                        — <span style="color:#888"><?php echo esc_html( $oaib_res['message'] ); ?></span>
                    <?php endif; ?>
                </span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <div class="oaib-cards cols-2">
        <div class="oaib-card">
            <h2>Step 1 — Generate Title Ideas</h2>
            <p class="oaib-card-muted">The AI suggests 10 SEO-optimized titles based on your category.</p>
            <form method="post">
                <?php wp_nonce_field( 'oaib_generate_titles', '_oaib_nonce' ); ?>
                <div class="oaib-form-row">
                    <label>Category</label>
                    <select name="selected_category" style="width:100%">
                        <?php foreach ( $oaib_categories as $oaib_cat_opt ) : ?>
                            <option value="<?php echo esc_attr( $oaib_cat_opt->term_id ); ?>" <?php selected( $oaib_title_category, $oaib_cat_opt->term_id ); ?>><?php echo esc_html( $oaib_cat_opt->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" name="generate_titles" class="oaib-btn oaib-btn-primary">✨ Generate Titles</button>
            </form>
        </div>
        <div class="oaib-card">
            <h2>📋 Content Brief <span style="font-size:11px;color:#aaa;font-weight:400">(optional)</span></h2>
            <p class="oaib-card-muted">Notes, keywords, or context the AI should weave into every article.</p>
            <textarea id="oaib-brief" rows="6" style="width:100%;font-size:13px" placeholder="e.g. Beginner audience. Include 2024 statistics. Mention our product X naturally."></textarea>
        </div>
    </div>

    <div class="oaib-card" style="margin-top:20px">
        <h2>✏️ Bring Your Own Titles</h2>
        <p class="oaib-card-muted">Already know what you want written? Paste your titles, one per line — numbering and bullets are stripped automatically. Duplicate and near-duplicate topics are skipped so you never pay for the same article twice.</p>
        <form method="post">
            <?php wp_nonce_field( 'oaib_custom_titles', '_oaib_nonce' ); ?>
            <input type="hidden" name="content_brief" id="oaib-brief-hidden-custom">
            <div style="display:grid;grid-template-columns:2fr 1fr;gap:24px">
                <div>
                    <textarea name="custom_titles" rows="7" style="width:100%;font-size:13px" placeholder="How to Repot a Monstera Without Killing It&#10;Why Your Sourdough Starter Smells Like Acetone&#10;Budget Travel in Portugal: A Two-Week Itinerary"></textarea>
                </div>
                <div>
                    <div class="oaib-form-row">
                        <label>Category</label>
                        <select name="selected_category" style="width:100%">
                            <?php foreach ( $oaib_categories as $oaib_cat_opt ) : ?>
                                <option value="<?php echo esc_attr( $oaib_cat_opt->term_id ); ?>"><?php echo esc_html( $oaib_cat_opt->name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="oaib-form-row">
                        <label>Publish mode</label>
                        <label style="display:flex;align-items:center;gap:8px;margin:4px 0"><input type="radio" name="publish_mode" value="draft" <?php checked( $oaib_publish_mode, 'draft' ); ?>> Save as Draft</label>
                        <label style="display:flex;align-items:center;gap:8px;margin:4px 0"><input type="radio" name="publish_mode" value="publish" <?php checked( $oaib_publish_mode, 'publish' ); ?>> Publish immediately</label>
                    </div>
                </div>
            </div>
            <div style="margin-top:14px;padding-top:12px;border-top:2px solid #f0f0f0">
                <button type="submit" name="generate_custom" class="oaib-btn oaib-btn-success"
                    onclick="document.getElementById('oaib-brief-hidden-custom').value=document.getElementById('oaib-brief')?.value||'';">
                    🚀 Generate from my titles
                </button>
                <span style="font-size:12px;color:#888;margin-left:12px">Articles are written one at a time while this page loads (~10–30s each) — batches of 5–10 work best on shared hosting. Pro's background queue handles 50+ without timeouts.</span>
            </div>
        </form>
    </div>

    <?php if ( ! empty( $oaib_generated_titles ) ) : ?>
    <div class="oaib-card" style="margin-top:20px">
        <h2>Step 2 — Select titles & generate</h2>
        <form method="post">
            <?php wp_nonce_field( 'oaib_generate_articles', '_oaib_nonce' ); ?>
            <input type="hidden" name="selected_category" value="<?php echo esc_attr( $oaib_title_category ); ?>">
            <input type="hidden" name="content_brief" id="oaib-brief-hidden">
            <div style="display:grid;grid-template-columns:2fr 1fr;gap:24px">
                <div>
                    <p style="font-weight:700;margin:0 0 8px">Titles</p>
                    <?php foreach ( $oaib_generated_titles as $oaib_title ) : ?>
                    <label style="display:flex;align-items:flex-start;gap:8px;padding:6px 0;border-bottom:1px solid #f5f5f5;cursor:pointer">
                        <input type="checkbox" name="selected_titles[]" value="<?php echo esc_attr( $oaib_title ); ?>" style="margin-top:2px">
                        <span style="font-size:13px;line-height:1.5"><?php echo esc_html( $oaib_title ); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div>
                    <div class="oaib-form-row">
                        <label>Publish mode</label>
                        <label style="display:flex;align-items:center;gap:8px;margin:4px 0"><input type="radio" name="publish_mode" value="draft" <?php checked( $oaib_publish_mode, 'draft' ); ?>> Save as Draft</label>
                        <label style="display:flex;align-items:center;gap:8px;margin:4px 0"><input type="radio" name="publish_mode" value="publish" <?php checked( $oaib_publish_mode, 'publish' ); ?>> Publish immediately</label>
                    </div>
                    <p style="font-size:11px;color:#888;margin-top:14px"><?php echo esc_html( $oaib_used ); ?> articles generated this month.</p>
                </div>
            </div>
            <div style="margin-top:20px;padding-top:16px;border-top:2px solid #f0f0f0">
                <button type="submit" name="generate_articles" class="oaib-btn oaib-btn-success" style="font-size:15px;padding:13px 30px"
                    onclick="document.getElementById('oaib-brief-hidden').value=document.getElementById('oaib-brief')?.value||'';">
                    🚀 Generate selected articles
                </button>
                <span style="font-size:12px;color:#888;margin-left:12px">Each article takes ~10–30 seconds.</span>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php OAIB_Admin::upgrade_banner( 'Want multi-pass writing & AutoPilot?', 'Pro adds outline → expand multi-pass writing, the humanizer with anti-AI-detection layers, AutoPilot scheduling, internal linking, FAQ schema, webhooks, and writing-style profiles.' ); ?>
</div>
