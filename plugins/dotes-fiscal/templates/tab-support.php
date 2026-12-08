<?php
/**
 * Support tab: system information, frequent questions and direct support.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wp_version;

$dotes_fiscal_yes     = __( 'Yes', 'dotes-fiscal' );
$dotes_fiscal_no      = __( 'No', 'dotes-fiscal' );
$dotes_fiscal_cert    = Dotes_Fiscal_Certificate::status();
$dotes_fiscal_summary = Dotes_Fiscal_Catalog::summary();
$dotes_fiscal_hpos    = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

$dotes_fiscal_system = array(
	__( 'Plugin', 'dotes-fiscal' )                    => 'Dotes Fiscal v' . DOTES_FISCAL_VERSION,
	__( 'WordPress', 'dotes-fiscal' )                 => $wp_version,
	__( 'WooCommerce', 'dotes-fiscal' )               => defined( 'WC_VERSION' ) ? WC_VERSION : '—',
	__( 'Order tables (HPOS)', 'dotes-fiscal' )       => $dotes_fiscal_hpos ? $dotes_fiscal_yes : $dotes_fiscal_no,
	__( 'PHP', 'dotes-fiscal' )                       => PHP_VERSION,
	__( 'OpenSSL', 'dotes-fiscal' )                   => defined( 'OPENSSL_VERSION_TEXT' ) ? OPENSSL_VERSION_TEXT : $dotes_fiscal_no,
	__( 'Site URL', 'dotes-fiscal' )                  => get_site_url(),
	__( 'NCM table', 'dotes-fiscal' )                 => Dotes_Fiscal_Ncm::available() ? Dotes_Fiscal_Ncm::version() : $dotes_fiscal_no,
	__( 'Physical products', 'dotes-fiscal' )         => number_format_i18n( $dotes_fiscal_summary['total'] ),
	__( 'Missing fiscal data', 'dotes-fiscal' )       => number_format_i18n( $dotes_fiscal_summary['incomplete'] ),
	__( 'Certificate', 'dotes-fiscal' )               => $dotes_fiscal_cert['state'],
	__( 'Password from constant', 'dotes-fiscal' )    => Dotes_Fiscal_Certificate::password_from_constant() ? $dotes_fiscal_yes : $dotes_fiscal_no,
	__( 'Private folder', 'dotes-fiscal' )            => Dotes_Fiscal_Vault::is_custom() ? 'DOTES_FISCAL_DIR' : Dotes_Fiscal_Vault::DEFAULT_FOLDER,
	__( 'Brazilian Market on WooCommerce', 'dotes-fiscal' ) => Dotes_Fiscal_Diagnostic::brazilian_market_active() ? $dotes_fiscal_yes : $dotes_fiscal_no,
);

$dotes_fiscal_help = array(
	__( 'Products', 'dotes-fiscal' )    => array(
		array(
			__( 'Where do I find the NCM of a product?', 'dotes-fiscal' ),
			__( 'On the invoices of your suppliers, with your accountant, or in the "Find an NCM" search of the Products tab, which uses the official Siscomex table embedded in the plugin.', 'dotes-fiscal' ),
		),
		array(
			__( 'Do variations need their own fiscal data?', 'dotes-fiscal' ),
			__( 'No. An empty field of a variation uses the value of the product. Fill it only when the variation is different (for example, an LED model with another NCM). The GTIN is the exception: each variation has its own barcode.', 'dotes-fiscal' ),
		),
		array(
			__( 'I already used Dotes NF-e. Do I lose the fiscal data?', 'dotes-fiscal' ),
			__( 'No. Dotes Fiscal uses the same product fields (_dotes_nfe_*), so everything you filled keeps working.', 'dotes-fiscal' ),
		),
	),
	__( 'Certificate', 'dotes-fiscal' ) => array(
		array(
			__( 'The password is right, but the certificate does not open.', 'dotes-fiscal' ),
			__( 'Many certificates are exported with an old cipher (RC2-40) that OpenSSL 3 refuses. The upload explains how to export it again with AES. Then upload the new file.', 'dotes-fiscal' ),
		),
		array(
			__( 'Where is the password kept?', 'dotes-fiscal' ),
			__( 'Encrypted in the database with the security keys of your wp-config.php. If you define the DOTES_NFE_CERT_SENHA constant, the plugin uses it and stores nothing. If the security keys change, type the password again in the Certificate tab.', 'dotes-fiscal' ),
		),
		array(
			__( 'My server is Nginx. Is the certificate safe?', 'dotes-fiscal' ),
			__( 'Nginx ignores .htaccess. The plugin checks it and shows the rule to add, or the DOTES_FISCAL_DIR constant to keep the certificate outside the public folder (the best option).', 'dotes-fiscal' ),
		),
	),
	__( 'Invoices', 'dotes-fiscal' )    => array(
		array(
			__( 'Does Dotes Fiscal issue invoices?', 'dotes-fiscal' ),
			__( 'No. It prepares the catalog, the company data and the certificate for the issuer you use. Dotes NF-e, a separate plugin by Dotes, issues invoices with this data.', 'dotes-fiscal' ),
		),
		array(
			__( 'Does the plugin contact SEFAZ or other services?', 'dotes-fiscal' ),
			__( 'No. It makes no external requests. The only request is to your own site, to check that the private folder is closed.', 'dotes-fiscal' ),
		),
	),
);
?>
<div class="suporte-container">
	<div class="dotes-subtabs">
		<ul class="dotes-subtabs-nav">
			<li><a href="#subtab-system"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span> <?php esc_html_e( 'System', 'dotes-fiscal' ); ?></a></li>
			<li><a href="#subtab-faq"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span> <?php esc_html_e( 'FAQ', 'dotes-fiscal' ); ?></a></li>
			<li><a href="#subtab-suporte-pro"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> <?php esc_html_e( 'Pro support', 'dotes-fiscal' ); ?></a></li>
		</ul>

		<div id="subtab-system" class="subtab-content">
			<div class="suporte-section">
				<h3><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span> <?php esc_html_e( 'System information', 'dotes-fiscal' ); ?></h3>
				<table class="form-table" role="presentation">
					<?php foreach ( $dotes_fiscal_system as $dotes_fiscal_label => $dotes_fiscal_value ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $dotes_fiscal_label ); ?></th>
							<td><code><?php echo esc_html( $dotes_fiscal_value ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</table>
				<p>
					<button type="button" class="button" id="dotes-fiscal-copy-info"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span> <?php esc_html_e( 'Copy system information', 'dotes-fiscal' ); ?></button>
					<button type="button" class="button" id="dotes-fiscal-download-info"><span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e( 'Download as .txt', 'dotes-fiscal' ); ?></button>
				</p>
			</div>
		</div>

		<div id="subtab-faq" class="subtab-content">
			<div class="suporte-section">
				<h3><span class="dashicons dashicons-editor-help" aria-hidden="true"></span> <?php esc_html_e( 'Frequent questions', 'dotes-fiscal' ); ?></h3>
				<div class="faq-container">
					<?php foreach ( $dotes_fiscal_help as $dotes_fiscal_group => $dotes_fiscal_items ) : ?>
						<h4 class="faq-group"><?php echo esc_html( $dotes_fiscal_group ); ?></h4>
						<?php foreach ( $dotes_fiscal_items as $dotes_fiscal_item ) : ?>
							<div class="faq-item">
								<h4 class="faq-question" role="button" tabindex="0" aria-expanded="false"><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span> <?php echo esc_html( $dotes_fiscal_item[0] ); ?></h4>
								<div class="faq-answer"><p><?php echo esc_html( $dotes_fiscal_item[1] ); ?></p></div>
							</div>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</div>
			</div>
		</div>

		<div id="subtab-suporte-pro" class="subtab-content">
			<?php
			dotes_support_pro_panel(
				array(
					'slug'        => 'dotes-fiscal',
					'pro_slug'    => 'dotes-nfe',
					'pro_name'    => 'Dotes NF-e',
					'pro_url'     => dotes_fiscal_nfe_url(),
					'text_domain' => 'dotes-fiscal',
					'strings'     => array(
						'badge'          => __( 'For Dotes NF-e customers', 'dotes-fiscal' ),
						'title'          => __( 'Talk directly to the team that builds the plugin', 'dotes-fiscal' ),
						/* translators: %s: plugin name. */
						'intro'          => __( 'Customers of %s send their question or issue from right here, with the site information attached, and get the answer from the Dotes team by email.', 'dotes-fiscal' ),
						'type_label'     => __( 'Type', 'dotes-fiscal' ),
						'type_value'     => __( 'Question', 'dotes-fiscal' ),
						'subject_label'  => __( 'Subject', 'dotes-fiscal' ),
						'subject_value'  => __( 'Which NCM for an LED lamp?', 'dotes-fiscal' ),
						'message_label'  => __( 'Message', 'dotes-fiscal' ),
						'message_value'  => __( 'Some of my products have LED built in and others use a bulb…', 'dotes-fiscal' ),
						'attach'         => __( 'Attach the system information', 'dotes-fiscal' ),
						'send'           => __( 'Send to the team', 'dotes-fiscal' ),
						'lock'           => __( 'For Dotes NF-e customers', 'dotes-fiscal' ),
						'perk_answer'    => __( 'Answer from the team within 2 business days', 'dotes-fiscal' ),
						'perk_answer_d'  => __( 'The people who build the plugin answer, not a bot.', 'dotes-fiscal' ),
						'perk_queue'     => __( 'Priority in the queue', 'dotes-fiscal' ),
						'perk_queue_d'   => __( 'Customer tickets are answered first.', 'dotes-fiscal' ),
						'perk_info'      => __( 'Site information in one click', 'dotes-fiscal' ),
						'perk_info_d'    => __( 'Versions, theme and plugins go along, if you want: no back-and-forth emails.', 'dotes-fiscal' ),
						'perk_setup'     => __( 'Help with setup', 'dotes-fiscal' ),
						'perk_setup_d'   => __( 'From the first setup to the specific cases of your store.', 'dotes-fiscal' ),
						'perk_updates'   => __( 'Automatic updates', 'dotes-fiscal' ),
						'perk_updates_d' => __( 'Fixes and new features arrive through the WordPress dashboard.', 'dotes-fiscal' ),
						/* translators: %s: plugin name. */
						'cta'            => __( 'Learn about %s', 'dotes-fiscal' ),
						'quick_title'    => __( 'Quick answer', 'dotes-fiscal' ),
						'quick_text'     => __( 'The most common questions are already answered in the FAQ.', 'dotes-fiscal' ),
						'quick_button'   => __( 'See the FAQ', 'dotes-fiscal' ),
						'forum_title'    => __( 'Community forum', 'dotes-fiscal' ),
						'forum_text'     => __( 'Free and public, on WordPress.org. Include the information from the System tab in your message.', 'dotes-fiscal' ),
						'forum_button'   => __( 'Open the forum', 'dotes-fiscal' ),
					),
				)
			);
			?>
		</div>
	</div>
</div>
