<?php
if (! defined('ABSPATH')) {
	exit;
}
?>
<div id="cbasp-modal-overlay" class="cbasp-modal-overlay" style="display:none;">
	<div class="cbasp-modal-box" role="dialog" aria-modal="true" aria-labelledby="cbasp-modal-title">
		<div class="cbasp-modal-header">
			<h2 id="cbasp-modal-title"><?php esc_html_e('Before & After Slider Generator', 'conobe-before-and-after-image-slider'); ?></h2>
			<button type="button" class="cbasp-modal-close" id="cbasp-modal-close" aria-label="<?php esc_attr_e('Close', 'conobe-before-and-after-image-slider'); ?>">&times;</button>
		</div>
		<div class="cbasp-modal-body" id="cbasp-modal-fields">
			<?php include CBASP_PATH . 'includes/views/form-fields.php'; ?>
		</div>
		<div class="cbasp-modal-footer">
			<button type="button" class="button" id="cbasp-modal-cancel"><?php esc_html_e('Cancel', 'conobe-before-and-after-image-slider'); ?></button>
			<button type="button" class="button button-primary" id="cbasp-modal-insert"><?php esc_html_e('Insert Shortcode', 'conobe-before-and-after-image-slider'); ?></button>
		</div>
	</div>
</div>