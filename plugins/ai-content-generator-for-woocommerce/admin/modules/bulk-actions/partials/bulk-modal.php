<?php
/**
 * Confirm dialog for the AI bulk actions on the Products list.
 *
 * Each options block is shown only for its bulk action (data-task).
 *
 * @var array<string, string> $tones  Set by WTOFE_Bulk_Actions_Admin::render_modal().
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div id="wtofe-bulk-modal" class="wtofe-bulk-modal" hidden>
    <div class="wtofe-bulk-modal__backdrop"></div>
    <div class="wtofe-bulk-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wtofe-bulk-modal-title" tabindex="-1">
        <h2 id="wtofe-bulk-modal-title" class="wtofe-bulk-modal__title"></h2>

        <p class="wtofe-bulk-modal__summary"></p>

        <div class="wtofe-bulk-modal__options" data-task="featured_image">
            <label>
                <input type="checkbox" name="overwrite" value="1">
                <?php esc_html_e( 'Replace existing featured images', 'ai-content-generator-for-woocommerce' ); ?>
            </label>
            <p class="description"><?php esc_html_e( 'Replaced images stay in the Media Library.', 'ai-content-generator-for-woocommerce' ); ?></p>
        </div>

        <div class="wtofe-bulk-modal__options" data-task="description">
            <fieldset>
                <legend><?php esc_html_e( 'Write', 'ai-content-generator-for-woocommerce' ); ?></legend>
                <label>
                    <input type="checkbox" name="fields" value="description" checked>
                    <?php esc_html_e( 'Description', 'ai-content-generator-for-woocommerce' ); ?>
                </label>
                <label>
                    <input type="checkbox" name="fields" value="short_description" checked>
                    <?php esc_html_e( 'Short description', 'ai-content-generator-for-woocommerce' ); ?>
                </label>
            </fieldset>
            <p>
                <label for="wtofe-bulk-tone"><?php esc_html_e( 'Tone', 'ai-content-generator-for-woocommerce' ); ?></label>
                <select id="wtofe-bulk-tone" name="tone">
                    <?php foreach ( $tones as $wtofe_tone => $wtofe_tone_label ) : ?>
                        <option value="<?php echo esc_attr( $wtofe_tone ); ?>"><?php echo esc_html( $wtofe_tone_label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <label>
                <input type="checkbox" name="overwrite" value="1">
                <?php esc_html_e( 'Replace existing content', 'ai-content-generator-for-woocommerce' ); ?>
            </label>
            <p class="description"><?php esc_html_e( 'Without this, only empty fields are filled.', 'ai-content-generator-for-woocommerce' ); ?></p>
        </div>

        <div class="wtofe-bulk-modal__options" data-task="seo_meta">
            <label>
                <input type="checkbox" name="overwrite" value="1">
                <?php esc_html_e( 'Replace existing SEO titles and meta descriptions', 'ai-content-generator-for-woocommerce' ); ?>
            </label>
            <p class="description"><?php esc_html_e( 'Without this, only empty fields are filled.', 'ai-content-generator-for-woocommerce' ); ?></p>
        </div>

        <div class="wtofe-bulk-modal__options" data-task="review_summary">
            <label>
                <input type="checkbox" name="force" value="1">
                <?php esc_html_e( 'Also regenerate summaries that are up to date', 'ai-content-generator-for-woocommerce' ); ?>
            </label>
            <p class="description"><?php esc_html_e( 'Products below the minimum review count are always skipped.', 'ai-content-generator-for-woocommerce' ); ?></p>
        </div>

        <div class="wtofe-bulk-modal__options" data-task="restore">
            <p><?php esc_html_e( 'Puts back the description, short description, featured image and SEO meta that bulk AI runs replaced. Edits made since then will be lost.', 'ai-content-generator-for-woocommerce' ); ?></p>
        </div>

        <p class="wtofe-bulk-modal__backup description" data-task="featured_image description">
            <?php esc_html_e( 'Nothing is saved to the products yet: you approve, reject or regenerate each result first.', 'ai-content-generator-for-woocommerce' ); ?>
        </p>

        <p class="wtofe-bulk-modal__backup description" data-task="featured_image description seo_meta">
            <?php esc_html_e( 'Anything replaced is saved, so you can put it back with “Restore content from before AI”.', 'ai-content-generator-for-woocommerce' ); ?>
        </p>

        <div class="wtofe-bulk-modal__estimate" aria-live="polite">
            <ul class="wtofe-bulk-modal__skips"></ul>
            <p class="wtofe-bulk-modal__limit"></p>
            <p class="wtofe-bulk-modal__cost"></p>
        </div>

        <div class="wtofe-bulk-modal__footer">
            <button type="button" class="button wtofe-bulk-modal__close"><?php esc_html_e( 'Cancel', 'ai-content-generator-for-woocommerce' ); ?></button>
            <button type="button" class="button button-primary wtofe-bulk-modal__start" disabled></button>
        </div>
    </div>
</div>
