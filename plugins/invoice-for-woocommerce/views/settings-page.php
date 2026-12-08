<?php
/**
 * Settings page markup.
 *
 * @var string $active_tab Current tab.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

$ifw_page    = IFW_Settings::PAGE;
$ifw_flag    = (string) get_option( 'countries_flag', '' );
$ifw_vat_on  = (bool) get_option( 'activate_all_VAT_fields' );
$ifw_zero_on = (bool) get_option( 'activate_grounds_for_zero' );
$ifw_logo    = (string) get_option( 'logo_invoice1', '' );
$ifw_img     = IFW_URL . 'assets/images/';

$ifw_tab_url = function ( $tab ) use ( $ifw_page ) {
	return admin_url( 'admin.php?page=' . $ifw_page . '&tab=' . $tab );
};
$ifw_form_tab = in_array( $active_tab, IFW_Settings::form_tabs(), true );
?>
<div class="wrap invoice_for_woocommerce">
	<h1><?php esc_html_e( 'Invoice for WooCommerce', 'invoice-for-woocommerce' ); ?></h1>
	<?php settings_errors(); ?>

	<form method="post" action="options.php" accept-charset="UTF-8">
		<?php settings_fields( IFW_Settings::GROUP ); ?>

		<h2 class="nav-tab-wrapper">
			<?php
			foreach ( IFW_Settings::tabs() as $ifw_tab_id => $ifw_tab_label ) :
				$ifw_tab_flag = ifw_flag_url( (string) get_option( 'invoice_2' === $ifw_tab_id ? 'countries_flag_1' : 'countries_flag', '' ) );
				?>
				<a href="<?php echo esc_url( $ifw_tab_url( $ifw_tab_id ) ); ?>" class="nav-tab <?php echo $ifw_tab_id === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html( $ifw_tab_label ); ?>
					<?php if ( in_array( $ifw_tab_id, array( 'invoice_1', 'invoice_2' ), true ) && $ifw_tab_flag ) : ?>
						<img style="width:30px;" alt="" src="<?php echo esc_url( $ifw_tab_flag ); ?>">
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</h2>

		<?php
		if ( $ifw_form_tab ) {
			submit_button();
		}
		?>

		<?php // All settings tables stay in the form (hidden when not active) so every option is submitted on save. ?>
		<table class="form-table" <?php echo 'invoice_1' !== $active_tab ? 'style="display:none;"' : ''; ?>>
			<tr>
				<th scope="row"><?php esc_html_e( 'Select Invoice Country Flag', 'invoice-for-woocommerce' ); ?></th>
				<td class="logo-inv">
					<?php IFW_Settings::help( 3 ); ?>
					<select name="countries_flag" style="width:300px; display:inline;">
						<option value=""></option>
						<?php foreach ( ifw_flag_countries() as $ifw_country ) : ?>
							<option value="<?php echo esc_attr( $ifw_country ); ?>" <?php selected( $ifw_flag, $ifw_country ); ?>><?php echo esc_html( $ifw_country ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Logo', 'invoice-for-woocommerce' ); ?></th>
				<td class="logo-inv">
					<?php IFW_Settings::help( 2 ); ?>
					<input type="text" name="logo_invoice1" size="30" value="<?php echo esc_attr( $ifw_logo ); ?>" />
					<a style="display:inline; box-shadow:none;" class="upload_image_button" data-id="1" href="#" title="<?php esc_attr_e( 'Select image', 'invoice-for-woocommerce' ); ?>">
						<img alt="" src="<?php echo esc_url( $ifw_img . 'load.png' ); ?>" style="width:20px;height:20px;">
					</a>
					<a style="box-shadow:none;<?php echo '' === $ifw_logo ? 'display:none;' : ''; ?>" class="remove_img" data-id="1" href="#" title="<?php esc_attr_e( 'Remove image', 'invoice-for-woocommerce' ); ?>">
						<img alt="" src="<?php echo esc_url( $ifw_img . 'remove.png' ); ?>" style="width:20px;height:20px;">
					</a>
					<p style="display:inline; margin-left:20px;">
						<img id="preview_img1" alt="" style="max-width:150px;<?php echo '' === $ifw_logo ? 'display:none;' : ''; ?>" src="<?php echo esc_url( $ifw_logo ); ?>">
					</p>
				</td>
			</tr>
			<?php IFW_Settings::render_invoice_rows(); ?>
		</table>

		<table class="form-table" <?php echo 'invoice_3' !== $active_tab ? 'style="display:none;"' : ''; ?>>
			<tr>
				<th scope="row"><?php esc_html_e( 'Checkout Page - Activate VAT fields for European companies.', 'invoice-for-woocommerce' ); ?></th>
				<td><input type="checkbox" name="activate_all_VAT_fields" value="1" <?php checked( $ifw_vat_on ); ?> /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Checkout Page - VAT Field Title.', 'invoice-for-woocommerce' ); ?></th>
				<td><?php IFW_Settings::input( 'VAT_fields_title' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Order statuses that can have an invoice', 'invoice-for-woocommerce' ); ?></th>
				<td>
					<?php
					$ifw_statuses = IFW_Order::allowed_statuses();
					foreach ( wc_get_order_statuses() as $ifw_key => $ifw_label ) :
						$ifw_key = 0 === strpos( $ifw_key, 'wc-' ) ? substr( $ifw_key, 3 ) : $ifw_key;
						?>
						<label style="display:inline-block; margin-right:15px;">
							<input type="checkbox" name="ifw_invoice_statuses[]" value="<?php echo esc_attr( $ifw_key ); ?>" <?php checked( in_array( $ifw_key, $ifw_statuses, true ) ); ?> />
							<?php echo esc_html( $ifw_label ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Automatic invoice numbers', 'invoice-for-woocommerce' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="ifw_auto_number" value="1" <?php checked( (bool) get_option( 'ifw_auto_number' ) ); ?> />
						<?php esc_html_e( 'Assign the next invoice number automatically when an order reaches one of the statuses above.', 'invoice-for-woocommerce' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Next invoice number', 'invoice-for-woocommerce' ); ?></th>
				<td>
					<?php IFW_Settings::input( 'ifw_next_number' ); ?>
					<p class="description"><?php esc_html_e( 'For example 0000000001 or INV-0001. Leading zeros and prefixes are kept. The number is suggested in the order screen and moves forward automatically when a number is used.', 'invoice-for-woocommerce' ); ?></p>
				</td>
			</tr>
			<?php do_action( 'ifw_settings_options_rows' ); ?>
		</table>

		<?php do_action( 'ifw_settings_tables', $active_tab ); ?>

		<?php if ( ! IFW_PREMIUM ) : ?>
		<table class="pro-ver form-table" <?php echo 'invoice_6' !== $active_tab ? 'style="display:none;"' : ''; ?>>
			<tr>
				<td colspan="3" style="border:none; font-size:20px;">
					<b><?php esc_html_e( 'Support us by purchasing a premium version with more features.', 'invoice-for-woocommerce' ); ?>
					<a target="_blank" rel="noopener noreferrer" href="https://seosthemes.com/invoice-for-woocommerce/"><?php esc_html_e( 'Buy Now: €69.99', 'invoice-for-woocommerce' ); ?></a></b>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Invoice for WooCommerce Plugin', 'invoice-for-woocommerce' ); ?></th>
				<th><?php esc_html_e( 'Free Version', 'invoice-for-woocommerce' ); ?></th>
				<th><?php esc_html_e( 'Premium Version', 'invoice-for-woocommerce' ); ?></th>
			</tr>
			<?php
			$ifw_features = array(
				array( __( 'Generate and download invoices in two languages.', 'invoice-for-woocommerce' ), false ),
				array( __( 'Exchange Rate for the second language', 'invoice-for-woocommerce' ), false ),
				array( __( 'Invoice Footer Text', 'invoice-for-woocommerce' ), false ),
				array( __( 'Activate Invoice Field - Grounds for zero rate for European companies.', 'invoice-for-woocommerce' ), false ),
				array( __( 'For EU companies and Digital Goods. If you are selling digital products, remove the tax when the user provides a real VAT number.', 'invoice-for-woocommerce' ), false ),
				array( __( 'The customer self-declare their address.', 'invoice-for-woocommerce' ), false ),
				array( __( 'Show in the orders list. How many times the invoice was downloaded by the user.', 'invoice-for-woocommerce' ), false ),
				array( __( 'Show products in the orders list.', 'invoice-for-woocommerce' ), false ),
				array( __( 'Send E-mail.', 'invoice-for-woocommerce' ), false ),
				array( __( 'Invoice QR Code.', 'invoice-for-woocommerce' ), false ),
				array( __( 'Activate user download. The user can download the invoice from his account.', 'invoice-for-woocommerce' ), false ),
				array( __( 'Checkout Page - Activate VAT', 'invoice-for-woocommerce' ), true ),
				array( __( 'VAT Field Title', 'invoice-for-woocommerce' ), true ),
				array( __( 'Automatically add billing fields', 'invoice-for-woocommerce' ), true ),
				array( __( 'Attach invoice PDF buttons to the orders', 'invoice-for-woocommerce' ), true ),
				array( __( 'Create your own templates', 'invoice-for-woocommerce' ), true ),
				array( __( 'Download the PDF invoice', 'invoice-for-woocommerce' ), true ),
				array( __( 'Invoice VAT Numbers Field', 'invoice-for-woocommerce' ), true ),
				array( __( 'VIES VAT number validation', 'invoice-for-woocommerce' ), true ),
			);
			foreach ( $ifw_features as $ifw_feature ) :
				?>
				<tr>
					<td><?php echo esc_html( $ifw_feature[0] ); ?></td>
					<td><span class="dashicons <?php echo $ifw_feature[1] ? 'dashicons-yes' : 'dashicons-no'; ?>"></span></td>
					<td><span class="dashicons dashicons-yes"></span></td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<td>
				</td>
				<td></td>
				<td><a class="pro-mores" target="_blank" rel="noopener noreferrer" href="https://seosthemes.com/invoice-for-woocommerce/"><span class="dashicons dashicons-cart"></span> <?php esc_html_e( 'Buy Now: €69.99', 'invoice-for-woocommerce' ); ?></a></td>
			</tr>
		</table>
		<?php endif; ?>

		<?php if ( $ifw_form_tab ) : ?>
			<br /><br />
			<?php submit_button(); ?>
		<?php endif; ?>
	</form>

	<?php if ( 'invoice_7' === $active_tab ) : ?>
		<div class="pro-how">
			<iframe style="width:800px; max-width:100%; margin:0 auto; display:block;" height="415" src="https://www.youtube-nocookie.com/embed/yAuusCzD6P8" title="YouTube video player" frameborder="0" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
			<div class="fac-ifw">
				<div class="row">
					<div class="col">
						<h1><?php esc_html_e( 'FAQ', 'invoice-for-woocommerce' ); ?></h1>
						<div class="tabs">
							<div class="tab">
								<input type="checkbox" id="chck1">
								<label class="tab-label" for="chck1"><?php esc_html_e( 'How to add tax rates by country', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<p><b><?php esc_html_e( '1) First go to Dashboard -> WooCommerce -> Settings and enable tax rates and calculations.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img1.jpg' ); ?>">
									<p>
										<b><?php esc_html_e( '2) Go to Dashboard -> WooCommerce -> Tax and add "Standard" tax rates. If you are from a European country, you can download the file below with the standard rates of the EU countries and then import it.', 'invoice-for-woocommerce' ); ?></b>
										<b><?php esc_html_e( 'Note: these are standard rates for EU countries only. Always check the current rates before importing.', 'invoice-for-woocommerce' ); ?></b>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ifw_download_eu_rates' ), 'ifw_download_eu_rates' ) ); ?>"><?php esc_html_e( 'Download all EU rates', 'invoice-for-woocommerce' ); ?></a>
									</p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img2.jpg' ); ?>">
									<p><b><?php esc_html_e( '3) How it looks.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img3.jpg' ); ?>">
								</div>
							</div>
							<div class="tab">
								<input type="checkbox" id="chck2">
								<label class="tab-label" for="chck2"><?php esc_html_e( 'How to generate invoice.', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<p><b><?php esc_html_e( '1) Go to the order. Enter an invoice number (or use the suggested one) and update the order. Then click "Generate Invoice". By default invoices can be created for completed orders; you can choose more statuses in the Options tab.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img4.jpg' ); ?>">
								</div>
							</div>
							<div class="tab">
								<input type="checkbox" id="chck3">
								<label class="tab-label" for="chck3"><?php esc_html_e( 'VAT number validation (VIES)', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<p><b><?php esc_html_e( 'VAT numbers are checked with the official VIES REST service of the European Commission. The PHP SOAP extension is no longer needed. If VIES is temporarily unavailable, the order is accepted and a note is added to it.', 'invoice-for-woocommerce' ); ?></b></p>
								</div>
							</div>
							<div class="tab">
								<input type="checkbox" id="chck4">
								<label class="tab-label" for="chck4"><?php esc_html_e( 'How to use QR Code.', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<p><b><?php esc_html_e( '1) This option is only allowed in the premium version of the plugin. You can add QR Code to any invoice.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img6.jpg' ); ?>">
									<p><b><?php esc_html_e( '2) This is what the QR Code invoice looks like.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img7.jpg' ); ?>">
								</div>
							</div>
							<div class="tab">
								<input type="checkbox" id="chck5">
								<label class="tab-label" for="chck5"><?php esc_html_e( 'How to use send e-mail.', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<p><b><?php esc_html_e( '1) This option is only allowed in the premium version of the plugin. You can send an email to your users for each individual order with just the push of a button. You must first set the content of the email.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img9.jpg' ); ?>">
									<p><b><?php esc_html_e( '2) The email is sent after the invoice is active in the user account. To do this, you must activate the invoice so that the user can download it. Then send the email from the email link.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img10.jpg' ); ?>">
								</div>
							</div>
							<div class="tab">
								<input type="checkbox" id="chck7">
								<label class="tab-label" for="chck7"><?php esc_html_e( 'How the user can download the invoice from his/her account.', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<p><b><?php esc_html_e( '1) This option is a premium version available. First go to the order and allow the user to download the invoice.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img12.jpg' ); ?>">
									<p><b><?php esc_html_e( '2) There are tab invoices on WooCommerce my account page. The user can download their invoice when you have allowed the user to download the invoice.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img11.jpg' ); ?>">
								</div>
							</div>
							<div class="tab">
								<input type="checkbox" id="chck8">
								<label class="tab-label" for="chck8"><?php esc_html_e( 'How to use Exchange Rate.', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<p><b><?php esc_html_e( '1) There is Exchange Rate for the second language. This option is a premium version available. This option is only used when you are working in a currency other than the first invoice. You can create bilingual invoices with two currencies and the second invoice you need is a different exchange rate.', 'invoice-for-woocommerce' ); ?></b></p>
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img13.jpg' ); ?>">
								</div>
							</div>
							<div class="tab">
								<input type="checkbox" id="chck9">
								<label class="tab-label" for="chck9"><?php esc_html_e( 'Premium Options', 'invoice-for-woocommerce' ); ?></label>
								<div class="tab-content">
									<img alt="" src="<?php echo esc_url( $ifw_img . 'img14.jpg' ); ?>">
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	<?php endif; ?>
</div>
