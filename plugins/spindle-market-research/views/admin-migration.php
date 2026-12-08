<?php
/**
 * Fixed Income data migration screen (presentation only).
 *
 * @var array    $state    Migration progress (processed, created, linked, done, error).
 * @var int      $hidden   Instruments still hidden as duplicates and awaiting review.
 * @var int|null $restored Number restored by the last review, or null.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cbah_stats = array(
	__( 'Reports processed', 'spindle-market-research' )   => (int) $state['processed'],
	__( 'Instruments created', 'spindle-market-research' ) => (int) $state['created'],
	__( 'Instruments linked', 'spindle-market-research' )  => (int) $state['linked'],
);
?>
<div class="wrap cbah-utility-screen cbah-migration-screen">
	<h1><?php esc_html_e( 'Fixed Income Data Migration', 'spindle-market-research' ); ?></h1>
	<p class="cbah-screen-lead"><?php esc_html_e( 'Processes up to 25 market reports per click. Original repeater data is preserved; previously linked instruments are reused. Back up your database before running any bulk operation.', 'spindle-market-research' ); ?></p>

	<?php if ( null !== $restored ) : ?>
		<div class="notice notice-success"><p>
			<?php
			/* translators: %d: number of instruments. */
			echo esc_html( sprintf( __( '%d hidden instrument(s) restored.', 'spindle-market-research' ), $restored ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php if ( ! empty( $state['error'] ) ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $state['error'] ); ?></p></div>
	<?php endif; ?>

	<div class="cbah-support-grid cbah-support-grid-main">
		<div class="cbah-utility-main">
			<div class="cbah-utility-panel">
				<h2><?php esc_html_e( 'Migration progress', 'spindle-market-research' ); ?></h2>
				<div class="cbah-migration-stats">
					<?php foreach ( $cbah_stats as $cbah_label => $cbah_value ) : ?>
						<div class="cbah-stat"><span><?php echo esc_html( $cbah_label ); ?></span><strong><?php echo esc_html( (string) $cbah_value ); ?></strong></div>
					<?php endforeach; ?>
				</div>
				<p><strong><?php esc_html_e( 'Status:', 'spindle-market-research' ); ?></strong> <?php echo ! empty( $state['done'] ) ? esc_html__( 'Completed', 'spindle-market-research' ) : esc_html__( 'Ready / In progress', 'spindle-market-research' ); ?></p>
			</div>

			<?php if ( empty( $state['done'] ) ) : ?>
				<section class="cbah-utility-panel">
					<h2><?php esc_html_e( 'Process historical reports', 'spindle-market-research' ); ?></h2>
					<p><?php esc_html_e( 'Each click processes a maximum of 25 reports. Original rows are retained. Create a database backup before proceeding.', 'spindle-market-research' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="cbah_fi_migrate_batch">
						<?php wp_nonce_field( 'cbah_fi_migrate_batch' ); ?>
						<?php submit_button( __( 'Process next 25 reports', 'spindle-market-research' ) ); ?>
					</form>
				</section>
			<?php endif; ?>

			<?php if ( $hidden > 0 ) : ?>
				<section class="cbah-utility-panel">
					<h2><?php esc_html_e( 'Instruments hidden as duplicates', 'spindle-market-research' ); ?></h2>
					<p>
						<?php
						/* translators: %d: number of instruments. */
						echo esc_html( sprintf( __( 'Earlier versions hid %d instrument(s) because another one had the same type and name. The same bond can be listed again on a later date with a new file, so each click reviews up to 100 entries and restores those whose file link or post date differs. Exact duplicates stay hidden. Nothing is deleted.', 'spindle-market-research' ), $hidden ) );
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="cbah_fi_restore_hidden">
						<?php wp_nonce_field( 'cbah_fi_restore_hidden' ); ?>
						<?php submit_button( __( 'Restore hidden instruments', 'spindle-market-research' ), 'secondary' ); ?>
					</form>
				</section>
			<?php endif; ?>
		</div>

		<aside class="cbah-utility-panel cbah-utility-checklist">
			<h2><?php esc_html_e( 'Before you migrate', 'spindle-market-research' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Back up the database and media library.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Run the migration on staging first.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Check the Fixed Income list for both Bonds and Bills.', 'spindle-market-research' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'Migration is additive: the source report rows remain in storage.', 'spindle-market-research' ); ?></p>
		</aside>
	</div>
</div>
