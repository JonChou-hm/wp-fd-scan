<?php
/**
 * Migration wizard (TZ §2.2): detects active source SEO plugins, previews
 * how many pages will be migrated, runs the migration, and offers a
 * one-click deactivation of the old plugin afterwards.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wrapped in an immediately-invoked closure so every variable below is a
 * genuine function-local, not a top-level "global" one — see the matching
 * comment in dashboard-page.php for why.
 */
( function () {
	$manager         = new ABDS_SEO_Migration_Manager();
	$active_adapters = $manager->get_active_adapters();
	$migration_done  = $manager->is_migration_completed();
	?>
	<div class="wrap abds-seo-wrap">
		<h1><?php esc_html_e( 'ABDS SEO — Tools', 'abds-seo' ); ?></h1>

		<?php if ( isset( $_GET['abds-seo-migrated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flash flags from a redirect, not used to change state. ?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					printf(
						/* translators: 1: pages migrated, 2: pages total. */
						esc_html__( 'Data migrated successfully (%1$d of %2$d pages).', 'abds-seo' ),
						isset( $_GET['migrated'] ) ? (int) $_GET['migrated'] : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						isset( $_GET['total'] ) ? (int) $_GET['total'] : 0 // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( isset( $_GET['abds-seo-deactivated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'The previous SEO plugin has been deactivated.', 'abds-seo' ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( isset( $_GET['abds-seo-deactivation-error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-error is-dismissible">
				<p><?php esc_html_e( 'Could not automatically deactivate the previous SEO plugin. Please deactivate it manually from the Plugins menu.', 'abds-seo' ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( isset( $_GET['abds-seo-migration-error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-error is-dismissible">
				<p><?php esc_html_e( 'The action could not be completed: the source SEO plugin was not found or is already inactive. Refresh the page and try again.', 'abds-seo' ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( empty( $active_adapters ) ) : ?>
			<p>
				<?php
				echo $migration_done
					? esc_html__( 'Migration is already complete. No other active SEO plugins were detected.', 'abds-seo' )
					: esc_html__( 'No other active SEO plugins were detected — you can go straight to scanning the site.', 'abds-seo' );
				?>
			</p>
		<?php else : ?>
			<p><?php esc_html_e( 'Active SEO plugins detected. Until you confirm migration, ABDS SEO does not output its own meta tags/schema, to avoid duplication on the page.', 'abds-seo' ); ?></p>

			<div class="abds-seo-bento abds-seo-bento--tools">
				<?php foreach ( $active_adapters as $adapter ) : ?>
					<?php $migration_preview = $manager->preview( $adapter ); ?>
					<section class="abds-seo-bento-card abds-seo-bento-card--full">
						<h2 class="abds-seo-bento-card__title"><?php echo esc_html( $adapter->get_name() ); ?></h2>
						<p class="abds-seo-bento-card__desc">
							<?php
							printf(
								/* translators: %d: number of pages found with migratable data. */
								esc_html__( 'Found %d pages with SEO data to migrate.', 'abds-seo' ),
								(int) $migration_preview['pages_found']
							);
							?>
						</p>

						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="abds-seo-inline-form">
							<?php wp_nonce_field( 'abds_seo_run_migration' ); ?>
							<input type="hidden" name="action" value="abds_seo_run_migration" />
							<input type="hidden" name="source" value="<?php echo esc_attr( $adapter->get_slug() ); ?>" />
							<?php submit_button( __( 'Migrate data', 'abds-seo' ), 'primary', 'submit', false ); ?>
						</form>

						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="abds-seo-inline-form">
							<?php wp_nonce_field( 'abds_seo_deactivate_source' ); ?>
							<input type="hidden" name="action" value="abds_seo_deactivate_source" />
							<input type="hidden" name="source" value="<?php echo esc_attr( $adapter->get_slug() ); ?>" />
							<?php submit_button( __( 'Deactivate this plugin', 'abds-seo' ), 'secondary', 'submit', false ); ?>
						</form>
					</section>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<div id="abds-seo-migration-root"></div>
	</div>
	<?php
} )();
