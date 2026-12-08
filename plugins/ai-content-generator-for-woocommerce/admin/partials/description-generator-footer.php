<?php
/**
 * Loading indicator markup injected into the product edit page footer.
 * Referenced by add_description_generator_button().
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div id="description-generating" class="description-generating" style="display: none;">
    <span class="spinner is-active"></span>
    <span><?php esc_html_e( 'Generating description...', 'ai-content-generator-for-woocommerce' ); ?></span>
</div>
<div id="short-description-generating" class="description-generating" style="display: none;">
    <span class="spinner is-active"></span>
    <span><?php esc_html_e( 'Generating short description...', 'ai-content-generator-for-woocommerce' ); ?></span>
</div>
