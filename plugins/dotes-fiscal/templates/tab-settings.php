<?php
/**
 * Settings tab: company basics and uninstall choice.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotes_fiscal_settings = Dotes_Fiscal_Settings::get_all();
$dotes_fiscal_name     = Dotes_Fiscal_Settings::OPTION;

Dotes_Fiscal_Admin_Page::open_section( __( 'Company (issuer)', 'dotes-fiscal' ), 'dashicons-building', __( 'The basics of the company that issues the invoices. They are only stored on your site, for the checklist, the certificate check and the issuer you use.', 'dotes-fiscal' ) );
?>
<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><label for="dotes-fiscal-cnpj"><?php esc_html_e( 'CNPJ', 'dotes-fiscal' ); ?></label></th>
		<td>
			<input type="text" class="regular-text" id="dotes-fiscal-cnpj" name="<?php echo esc_attr( $dotes_fiscal_name ); ?>[cnpj]" value="<?php echo esc_attr( dotes_fiscal_format_cnpj( $dotes_fiscal_settings['cnpj'] ) ); ?>" placeholder="00.000.000/0000-00" inputmode="numeric">
			<p class="description"><?php esc_html_e( 'Filled in from the certificate when you upload it, if empty.', 'dotes-fiscal' ); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="dotes-fiscal-ie"><?php esc_html_e( 'State registration (IE)', 'dotes-fiscal' ); ?></label></th>
		<td>
			<input type="text" class="regular-text" id="dotes-fiscal-ie" name="<?php echo esc_attr( $dotes_fiscal_name ); ?>[ie]" value="<?php echo esc_attr( $dotes_fiscal_settings['ie'] ); ?>">
			<p class="description"><?php esc_html_e( 'Digits only, or ISENTO.', 'dotes-fiscal' ); ?></p>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="dotes-fiscal-legal-name"><?php esc_html_e( 'Legal name', 'dotes-fiscal' ); ?></label></th>
		<td><input type="text" class="large-text" id="dotes-fiscal-legal-name" name="<?php echo esc_attr( $dotes_fiscal_name ); ?>[legal_name]" value="<?php echo esc_attr( $dotes_fiscal_settings['legal_name'] ); ?>"></td>
	</tr>
</table>
<?php
Dotes_Fiscal_Admin_Page::close_section();

Dotes_Fiscal_Admin_Page::open_section( __( 'Data', 'dotes-fiscal' ), 'dashicons-database' );
?>
<div class="dotes-fiscal-section__body">
	<div class="dotes-fiscal-field-toggle">
		<input type="hidden" name="<?php echo esc_attr( $dotes_fiscal_name ); ?>[delete_data]" value="0">
		<label class="dotes-fiscal-toggle" for="dotes-fiscal-delete-data">
			<input type="checkbox" id="dotes-fiscal-delete-data" name="<?php echo esc_attr( $dotes_fiscal_name ); ?>[delete_data]" value="1" <?php checked( ! empty( $dotes_fiscal_settings['delete_data'] ) ); ?>>
			<span class="dotes-fiscal-toggle__track" aria-hidden="true"></span>
			<span class="dotes-fiscal-toggle__text"><?php esc_html_e( 'Delete the settings and the certificate when the plugin is deleted', 'dotes-fiscal' ); ?></span>
		</label>
		<p class="description"><?php esc_html_e( 'Removes the settings, the certificate file and its password. The fiscal fields of the products are always kept: they belong to your catalog and your issuer may use them.', 'dotes-fiscal' ); ?></p>
	</div>
</div>
<?php
Dotes_Fiscal_Admin_Page::close_section();
