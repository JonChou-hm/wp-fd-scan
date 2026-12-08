<?php

namespace SrwVendor;

/**
 * @template form-builder.php
 */
use SrwVendor\Core\Helpers\FormBuilder;
use SrwVendor\Core\Settings\Tabs\FormBuilderTab;
?>
<table class="form-builder-table">
	<tbody>
	<tr valign="top">
		<td style="width: 30%">
			<div class="form-builder-metabox" id="form-builder-field-selector">
				<header><h3><?php 
\esc_html_e( 'Add new field', 'smart-refunds-returns-for-woocommerce' );
?></h3></header>
				<section class="form-builder-field-selector-wrapper">
					<div class="default-fields">
						<div class="field-row">
							<input type="hidden" id="fb-field-type"/>
							<label for="fb-field-name"><?php 
\esc_html_e( 'Field type', 'smart-refunds-returns-for-woocommerce' );
?> <span class="req">*</span><span
									class="error_msg error_type"><?php 
\esc_html_e( '&darr; select field type &darr;', 'smart-refunds-returns-for-woocommerce' );
?></span></label>
							<ul class="form-builder-field-items">
								<?php 
foreach ( FormBuilder::buttons_field() as $button_key => $button ) {
    ?>
									<li>
										<a data-type="<?php 
    echo \esc_attr( $button_key );
    ?>" href="#" class="field-<?php 
    echo \esc_attr( $button_key );
    ?>">
											<span class="icon"></span>
											<span class="label"><?php 
    echo \esc_html( $button['label'] );
    ?></span>
										</a>
									</li>
								<?php 
}
?>
					<?php 
// Free build only: show the Pro field types as locked tiles so merchants can see
// what Pro adds. Guarded by the plain runtime check (survives into Free, hidden
// for paying customers, who get the real field types instead).
$srw_show_pro_tiles = \true;
if ( $srw_show_pro_tiles ) {
    $pro_fields = [
        'upload'      => \esc_html__( 'File upload', 'smart-refunds-returns-for-woocommerce' ),
        'multiselect' => \esc_html__( 'Multi-select', 'smart-refunds-returns-for-woocommerce' ),
        'html'        => \esc_html__( 'HTML', 'smart-refunds-returns-for-woocommerce' ),
    ];
    foreach ( $pro_fields as $pro_key => $pro_label ) {
        ?>
						<li>
							<a href="<?php 
        echo \esc_url( \SrwVendor\Core\Helpers\Plugin::get_upgrade_url() );
        ?>" target="_blank" rel="noopener" class="field-<?php 
        echo \esc_attr( $pro_key );
        ?> srw-pro-tile" title="<?php 
        \esc_attr_e( 'Available in Smart Refunds & Returns Pro', 'smart-refunds-returns-for-woocommerce' );
        ?>">
								<span class="icon"></span>
								<span class="label"><?php 
        echo \esc_html( $pro_label );
        ?></span>
								<span class="srw-pro-badge srw-pro-badge--tile">&#128274; PRO</span>
							</a>
						</li>
					<?php 
    }
}
?>
							</ul>
						</div>
						<div class="fb-field-wrapper">
							<div class="field-row">
								<label for="fb-field-label"><?php 
\esc_html_e( 'Label', 'smart-refunds-returns-for-woocommerce' );
?> <span class="req">*</span><span
										class="error_msg error_label"><?php 
\esc_html_e( '&darr; fill the field &darr;', 'smart-refunds-returns-for-woocommerce' );
?></span></label>
								<div class="field"><input type="text" class="regular-text" id="fb-field-label" placeholder="<?php 
\esc_attr_e( 'Customer Name', 'smart-refunds-returns-for-woocommerce' );
?>"/></div>
							</div>
							<div class="field-row">
								<label for="fb-field-name"><?php 
\esc_html_e( 'Name', 'smart-refunds-returns-for-woocommerce' );
?> <span class="req">*</span><span
										class="error_msg error_name"><?php 
\esc_html_e( '&darr; fill the field &darr;', 'smart-refunds-returns-for-woocommerce' );
?></span></label>
								<div class="field"><input type="text" class="regular-text" id="fb-field-name" placeholder="customer_name"/></div>
							</div>
							<ul class="validation-msg" style="display: none;"></ul>
							<div class="field-row">
								<button type="button" class="button-primary" name="srw-fb-add-field"><?php 
\esc_attr_e( 'Add field', 'smart-refunds-returns-for-woocommerce' );
?></button>
							</div>
						</div>

					</div>
				</section>
			</div>
		</td>
		<td style="padding-left: 2em;" valign="top">
			<div class="form-builder-metabox" id="form_builder_selected_fields">
				<header><h3><?php 
\esc_html_e( 'Edit form', 'smart-refunds-returns-for-woocommerce' );
?></h3></header>
				<section>
					<div class="form-builder-selected-fields-wrapper">
						<input type="hidden" value="" name="<?php 
echo \esc_attr( FormBuilderTab::SETTING_PREFIX . 'form_builder' );
?>"/>
						<?php 
$fields = $field['value'] ?? [];
if ( !empty( $fields ) ) {
    foreach ( $fields as $name => $field ) {
        $label = $field['label'] ?? '';
        $html = $field['html'] ?? '';
        $enable = $field['enable'] ?? 0;
        $required = $field['required'] ?? 0;
        //phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $type = $field['type'] ?? 'text';
        $options = $field['options'] ?? [];
        $placeholder = $field['placeholder'] ?? '';
        $css = $field['css'] ?? '';
        $description = $field['description'] ?? '';
        $maxlength = $field['maxlength'] ?? '';
        $minlength = $field['minlength'] ?? '';
        $files_limit = $field['files_limit'] ?? '';
        $field_name = FormBuilderTab::SETTING_PREFIX . 'form_builder[' . $name . ']';
        require __DIR__ . '/form-builder-field.php';
    }
}
?>
					</div>
					<div class="field-row" id="field-row-button"></div>
				</section>
			</div>

		</td>
	</tr>
	</tbody>
</table>

<?php 