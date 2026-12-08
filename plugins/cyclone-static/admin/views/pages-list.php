<?php
defined( 'ABSPATH' ) || exit;
// This file is a template included into a method scope, not the global scope.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="wrap cyclone-wrap">
	<h1>
	  <img src="<?php echo esc_url( CYCLONE_PLUGIN_URL . 'assets/logo.svg' ); ?>" alt="Cyclone Static" class="cyclone-logo" />
	  <span class="cyclone-page-title"><?php esc_html_e( 'Posts & Pages', 'cyclone-static' ); ?></span>
	</h1>

	<p><?php
	/* translators: %s: URL to the Cyclone Static dashboard page */
	echo wp_kses( sprintf( __( 'This table shows all published posts and pages with their current cache status. Use <strong>Regenerate</strong> to queue an item for background processing, or go to the <a href="%s">Dashboard</a> to generate everything at once.', 'cyclone-static' ), esc_url( admin_url( 'admin.php?page=cyclone-static' ) ) ), [ 'strong' => [], 'a' => [ 'href' => [] ] ] ); ?></p>

	<div id="cyclone-feedback" class="cyclone-feedback" style="display:none;"></div>

	<?php
	$table = new Cyclone_Pages_List_Table();
	$table->prepare_items();
	?>

	<form method="get">
		<input type="hidden" name="page" value="cyclone-pages" />
		<?php $table->search_box( __( 'Search Pages', 'cyclone-static' ), 'cyclone' ); ?>
	</form>

	<form method="post">
		<?php wp_nonce_field( 'cyclone_bulk_action' ); ?>
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search parameter; no state change
		if ( ! empty( $_GET['s'] ) ) :
		?>
			<input type="hidden" name="s" value="<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search parameter
			echo esc_attr( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ); ?>" />
		<?php endif; ?>
		<?php $table->display(); ?>
	</form>
</div>
