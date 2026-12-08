<?php
/**
 * "Ready for NF-e?" tab: the store checklist.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dotes_fiscal_items  = Dotes_Fiscal_Diagnostic::items();
$dotes_fiscal_labels = array(
	'green'  => __( 'OK', 'dotes-fiscal' ),
	'yellow' => __( 'Review', 'dotes-fiscal' ),
	'red'    => __( 'Fix', 'dotes-fiscal' ),
);
?>
<p class="dotes-fiscal-intro"><?php esc_html_e( 'What any NF-e issuer (Bling, Tiny, eNotas, Dotes NF-e or other) needs from your store. Each line shows what was found and the action that fixes it. Nothing here is sent anywhere: the checks read your own site.', 'dotes-fiscal' ); ?></p>

<ul class="dotes-fiscal-checklist">
	<?php foreach ( $dotes_fiscal_items as $dotes_fiscal_item ) : ?>
		<li class="dotes-fiscal-check is-<?php echo esc_attr( $dotes_fiscal_item['status'] ); ?>">
			<span class="dotes-fiscal-check__dot" aria-hidden="true"></span>
			<div class="dotes-fiscal-check__body">
				<strong><?php echo esc_html( $dotes_fiscal_item['title'] ); ?></strong>
				<span class="screen-reader-text"><?php echo esc_html( $dotes_fiscal_labels[ $dotes_fiscal_item['status'] ] ?? '' ); ?></span>
				<p><?php echo esc_html( $dotes_fiscal_item['text'] ); ?></p>
			</div>
			<?php if ( ! empty( $dotes_fiscal_item['action'] ) && ! empty( $dotes_fiscal_item['url'] ) ) : ?>
				<?php $dotes_fiscal_is_tab = 0 === strpos( (string) $dotes_fiscal_item['url'], dotes_fiscal_page_url() . '#' ); ?>
				<a class="button<?php echo 'red' === $dotes_fiscal_item['status'] ? ' button-primary' : ''; ?><?php echo $dotes_fiscal_is_tab ? ' dotes-tab-link' : ''; ?>"
					href="<?php echo esc_url( $dotes_fiscal_is_tab ? '#' . explode( '#', (string) $dotes_fiscal_item['url'] )[1] : $dotes_fiscal_item['url'] ); ?>"
					<?php echo ! empty( $dotes_fiscal_item['external'] ) ? 'target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $dotes_fiscal_item['action'] ); ?></a>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
