<?php
/**
 * "Dotes NF-e" tab: information about the separate NF-e issuer by Dotes.
 * Information only: no code of that plugin ships here.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotes_fiscal_nfe_active = defined( 'DOTES_NFE_VERSION' ) || class_exists( '\Dotes\Nfe\Plugin' );
$dotes_fiscal_features   = array(
	array( 'dashicons-media-document', __( 'NF-e from the order', 'dotes-fiscal' ), __( 'Issues the NF-e (model 55) from a WooCommerce order, automatically at the order status you choose or with one click.', 'dotes-fiscal' ) ),
	array( 'dashicons-pdf', __( 'DANFE and XML', 'dotes-fiscal' ), __( 'DANFE in PDF and the authorized XML, sent to the customer by e-mail and kept in an archive on your server.', 'dotes-fiscal' ) ),
	array( 'dashicons-update', __( 'Background queue', 'dotes-fiscal' ), __( 'Invoices are sent in the background, with the numbering controlled by the plugin.', 'dotes-fiscal' ) ),
	array( 'dashicons-dismiss', __( 'Cancellation', 'dotes-fiscal' ), __( 'Cancels an authorized invoice within the legal deadline, from the order screen.', 'dotes-fiscal' ) ),
	array( 'dashicons-database-view', __( 'Same data as here', 'dotes-fiscal' ), __( 'Reads the fiscal fields, the company data and the certificate you set in Dotes Fiscal: nothing to type twice.', 'dotes-fiscal' ) ),
	array( 'dashicons-sos', __( 'Plain-language errors', 'dotes-fiscal' ), __( 'SEFAZ rejections explained with what to do.', 'dotes-fiscal' ) ),
);
?>
<div class="dotes-fiscal-nfe">
	<div class="dotes-fiscal-nfe__hero">
		<span class="dotes-fiscal-nfe__pill"><?php esc_html_e( 'Another plugin by Dotes', 'dotes-fiscal' ); ?></span>
		<h2><?php esc_html_e( 'Dotes NF-e: issue invoices from your WooCommerce orders', 'dotes-fiscal' ); ?></h2>
		<p><?php esc_html_e( 'Dotes Fiscal prepares the store for any NF-e issuer you choose, such as Bling, Tiny or eNotas. Dotes NF-e is our own issuer: a separate plugin that sends the invoices to SEFAZ straight from your site, using what you set here.', 'dotes-fiscal' ); ?></p>
		<?php if ( $dotes_fiscal_nfe_active ) : ?>
			<p class="dotes-fiscal-ok"><?php esc_html_e( 'Dotes NF-e is active on this site.', 'dotes-fiscal' ); ?></p>
		<?php else : ?>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( dotes_fiscal_nfe_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about Dotes NF-e', 'dotes-fiscal' ); ?> →</a></p>
		<?php endif; ?>
	</div>

	<div class="dotes-fiscal-nfe__grid">
		<?php foreach ( $dotes_fiscal_features as $dotes_fiscal_feature ) : ?>
			<div class="dotes-fiscal-nfe__card">
				<span class="dashicons <?php echo esc_attr( $dotes_fiscal_feature[0] ); ?>" aria-hidden="true"></span>
				<strong><?php echo esc_html( $dotes_fiscal_feature[1] ); ?></strong>
				<span><?php echo esc_html( $dotes_fiscal_feature[2] ); ?></span>
			</div>
		<?php endforeach; ?>
	</div>

	<p class="description"><?php esc_html_e( 'Dotes Fiscal works the same with or without Dotes NF-e, and your data stays where it is if you change issuers.', 'dotes-fiscal' ); ?></p>
</div>
