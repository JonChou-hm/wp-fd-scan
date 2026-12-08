<?php
/**
 * Print queue and printer app shell (rendered by assets/js/app.js).
 *
 * @var string                              $title
 * @var \Flowvia\AutoPrintPackingSlips\Admin\AppPage    $page
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap fvaps">
	<?php $page->brand_header( $title ); ?>

	<p class="description"><?php esc_html_e( 'Free supports one email printer. Requires a printer with its own email print address (e.g. Epson Connect). HP printers that only offer Print Anywhere are not supported.', 'flowvia-auto-print-packing-slips' ); ?></p>
	<p class="description"><?php esc_html_e( 'Emailed to printer means WordPress accepted the email for the printer. It does not confirm that the email arrived or the page printed. Invalid mailboxes, later bounces and offline printers are not detected. Failed counts only detected sending errors after retries.', 'flowvia-auto-print-packing-slips' ); ?></p>
	<div class="fvaps-toolbar">
		<nav class="nav-tab-wrapper fvaps-tabs">
			<a href="#queue" class="nav-tab nav-tab-active" data-tab="queue"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><?php esc_html_e( 'Print queue', 'flowvia-auto-print-packing-slips' ); ?></a>
			<a href="#printers" class="nav-tab" data-tab="printers"><span class="dashicons dashicons-printer" aria-hidden="true"></span><?php esc_html_e( 'Printer', 'flowvia-auto-print-packing-slips' ); ?></a>
			<a href="<?php echo esc_url( $page->settings_url() ); ?>" class="nav-tab"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Settings', 'flowvia-auto-print-packing-slips' ); ?></a>
			<a href="<?php echo esc_url( $page->logs_url() ); ?>" class="nav-tab"><span class="dashicons dashicons-media-text" aria-hidden="true"></span><?php esc_html_e( 'Logs', 'flowvia-auto-print-packing-slips' ); ?></a>
		</nav>
		<button type="button" class="button" id="fvaps-add-printer" hidden><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add printer', 'flowvia-auto-print-packing-slips' ); ?></button>
	</div>

	<div class="fvaps-tab" data-panel="queue">
		<div class="fvaps-stats" id="fvaps-stats"></div>

		<div class="fvaps-card">
			<div class="fvaps-filters">
				<select id="fvaps-filter-status" aria-label="<?php esc_attr_e( 'Status', 'flowvia-auto-print-packing-slips' ); ?>">
					<option value=""><?php esc_html_e( 'All statuses', 'flowvia-auto-print-packing-slips' ); ?></option>
					<option value="pending"><?php esc_html_e( 'Waiting', 'flowvia-auto-print-packing-slips' ); ?></option>
					<option value="printing"><?php echo esc_html_x( 'Sending email', 'job status', 'flowvia-auto-print-packing-slips' ); ?></option>
					<option value="sent"><?php echo esc_html_x( 'Emailed to printer', 'job status', 'flowvia-auto-print-packing-slips' ); ?></option>
					<option value="failed"><?php esc_html_e( 'Failed', 'flowvia-auto-print-packing-slips' ); ?></option>
					<option value="cancelled"><?php esc_html_e( 'Cancelled', 'flowvia-auto-print-packing-slips' ); ?></option>
				</select>
				<input type="search" id="fvaps-filter-order" placeholder="<?php esc_attr_e( 'Order #', 'flowvia-auto-print-packing-slips' ); ?>" aria-label="<?php esc_attr_e( 'Order number', 'flowvia-auto-print-packing-slips' ); ?>">
				<button type="button" class="button" id="fvaps-refresh"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Refresh', 'flowvia-auto-print-packing-slips' ); ?></button>
				<label class="fvaps-auto"><input type="checkbox" id="fvaps-autorefresh" checked> <?php esc_html_e( 'Auto-refresh', 'flowvia-auto-print-packing-slips' ); ?></label>
				<button type="button" class="button button-link-delete" id="fvaps-purge"><?php esc_html_e( 'Delete finished jobs', 'flowvia-auto-print-packing-slips' ); ?></button>
			</div>
			<div id="fvaps-jobs"></div>
		</div>
	</div>

	<div class="fvaps-tab" data-panel="printers" hidden>
		<div id="fvaps-printers"></div>

	</div>

	<dialog class="fvaps-dialog" id="fvaps-printer-dialog">
		<form method="dialog" id="fvaps-printer-form">
			<header class="fvaps-dialog__head">
				<h2 id="fvaps-printer-title"><?php esc_html_e( 'Printer', 'flowvia-auto-print-packing-slips' ); ?></h2>
				<button type="button" class="fvaps-close" data-close aria-label="<?php esc_attr_e( 'Close', 'flowvia-auto-print-packing-slips' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
			</header>
			<div class="fvaps-dialog__body">
				<div class="fvaps-grid">
					<p>
						<label for="fvaps-p-name"><?php esc_html_e( 'Name', 'flowvia-auto-print-packing-slips' ); ?></label>
						<input type="text" id="fvaps-p-name" name="name" required placeholder="<?php esc_attr_e( 'e.g. Office', 'flowvia-auto-print-packing-slips' ); ?>">
					</p>
					<p>
						<label for="fvaps-p-email"><?php esc_html_e( 'Printer email address', 'flowvia-auto-print-packing-slips' ); ?></label>
						<input type="email" id="fvaps-p-email" name="email" required placeholder="abc123@print.epsonconnect.com">
					</p>
				</div>

				<p class="fvaps-checks">
					<label><input type="checkbox" name="enabled" id="fvaps-p-enabled" checked> <?php esc_html_e( 'Enabled', 'flowvia-auto-print-packing-slips' ); ?></label>
					<label><input type="checkbox" name="auto_print" id="fvaps-p-auto" checked> <?php esc_html_e( 'Print new orders automatically when they are Processing', 'flowvia-auto-print-packing-slips' ); ?></label>
				</p>

				<p class="description" id="fvaps-p-email-help"></p>

			</div>
			<footer class="fvaps-dialog__foot">
				<button type="button" class="button" data-close><?php esc_html_e( 'Cancel', 'flowvia-auto-print-packing-slips' ); ?></button>
				<button type="submit" class="button button-primary" value="save"><?php esc_html_e( 'Save printer', 'flowvia-auto-print-packing-slips' ); ?></button>
			</footer>
		</form>
	</dialog>

	<dialog class="fvaps-dialog" id="fvaps-job-dialog">
		<header class="fvaps-dialog__head">
			<h2 id="fvaps-job-title"></h2>
			<button type="button" class="fvaps-close" data-close aria-label="<?php esc_attr_e( 'Close', 'flowvia-auto-print-packing-slips' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
		</header>
		<div class="fvaps-dialog__body">
			<div class="fvaps-kv" id="fvaps-job-meta"></div>
			<div class="fvaps-paper-wrap"><div class="fvaps-paper" id="fvaps-job-paper"></div></div>
		</div>
		<footer class="fvaps-dialog__foot" id="fvaps-job-actions"></footer>
	</dialog>
</div>
