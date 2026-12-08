<?php

if (! defined('ABSPATH')) {
	exit;
}
?>
<div class="wrap cbasp-generator-wrap">
	<h1><?php esc_html_e('Before & After Slider — Generator', 'conobe-before-and-after-image-slider'); ?></h1>
	<p class="description">
		<?php esc_html_e('Configure your slider on the left and watch the live preview update on the right. When you\'re happy with it, click "Generate Shortcode" and paste the result into any post, page, or widget.', 'conobe-before-and-after-image-slider'); ?>
	</p>

	<div id="cbasp-generator-page" class="cbasp-generator">
		<?php include CBASP_PATH . 'includes/views/form-fields.php'; ?>
	</div>

</div>