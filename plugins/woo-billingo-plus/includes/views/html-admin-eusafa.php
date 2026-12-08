<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

//Get saved values
$saved_values = get_option('wc_billingo_plus_eusafa');

//Apply filters
$conditions = WC_Billingo_Plus_Conditions::get_conditions('eusafas');

?>

<tr valign="top">
	<th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
	<td class="forminp <?php echo esc_attr( $data['class'] ); ?>">
		<div class="wc-billingo-plus-settings-eusafas">
			<?php if($saved_values): ?>
				<?php foreach ( $saved_values as $automation_id => $automation ): ?>
					<div class="wc-billingo-plus-settings-eusafa wc-billingo-plus-settings-repeat-item">
						<div class="wc-billingo-plus-settings-eusafa-title">
							<span class="text"><?php esc_html_e('Disable data disclosure towards NTCAs', 'wc-billingo-plus'); ?></span>
							<a href="#" class="delete-eusafa"><?php esc_html_e('delete', 'wc-billingo-plus'); ?></a>
						</div>
						<div class="wc-billingo-plus-settings-eusafa-if">
							<label>
								<input type="checkbox" data-name="wc_billingo_plus_eusafas[X][condition_enabled]" <?php checked( $automation['conditional'] ); ?> class="condition" value="yes">
								<span><?php esc_html_e('Based on the following conditions:', 'wc-billingo-plus'); ?></span>
							</label>
							<ul class="wc-billingo-plus-settings-eusafa-if-options conditions" <?php if(!$automation['conditional']): ?>style="display:none"<?php endif; ?> <?php if(isset($automation['conditions'])): ?>data-options="<?php echo esc_attr(json_encode($automation['conditions'])); ?>"<?php endif; ?>></ul>
						</div>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<div class="wc-billingo-plus-settings-eusafa-add">
			<a href="#"><span class="dashicons dashicons-plus-alt"></span> <span><?php esc_html_e('Add new logic', 'wc-billingo-plus'); ?></span></a>
		</div>
		<p class="description"><?php echo esc_html($data['desc']); ?></p>
	</td>
</tr>

<script type="text/html" id="wc_billingo_plus_eusafa_sample_row">
	<div class="wc-billingo-plus-settings-eusafa wc-billingo-plus-settings-repeat-item">
		<div class="wc-billingo-plus-settings-eusafa-title">
			<span class="text"><?php esc_html_e('Disable data disclosure towards NTCAs', 'wc-billingo-plus'); ?></span>
			<a href="#" class="delete-eusafa"><?php esc_html_e('delete', 'wc-billingo-plus'); ?></a>
		</div>
		<div class="wc-billingo-plus-settings-eusafa-if">
			<label>
				<input type="checkbox" data-name="wc_billingo_plus_eusafas[X][condition_enabled]" class="condition" value="yes">
				<span><?php esc_html_e('Based on the following conditions:', 'wc-billingo-plus'); ?></span>
			</label>
			<ul class="wc-billingo-plus-settings-eusafa-if-options conditions" style="display:none"></ul>
		</div>
	</div>
</script>

<?php WC_Billingo_Plus_Conditions::get_sample_row('eusafas', true); ?>
