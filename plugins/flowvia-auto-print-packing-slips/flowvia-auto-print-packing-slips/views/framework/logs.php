<?php
/**
 * Log viewer rendered by Framework\Admin\LogsPage.
 *
 * @var \Flowvia\AutoPrintPackingSlips\Framework\Admin\LogsPage $flowvia_auto_print_packing_slips_page
 * @var string                                    $flowvia_auto_print_packing_slips_title
 * @var string[]                                  $flowvia_auto_print_packing_slips_files
 * @var string                                    $flowvia_auto_print_packing_slips_selected
 * @var string[]                                  $flowvia_auto_print_packing_slips_lines
 * @var int                                       $flowvia_auto_print_packing_slips_max_lines
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap fv-wrap">
	<?php $flowvia_auto_print_packing_slips_page->brand_header( $flowvia_auto_print_packing_slips_page->title() ); ?>
	<p class="description">
		<?php
		/* translators: %d: number of lines */
		printf( esc_html__( 'Logs are stored privately in your site\'s database. Showing the newest %d lines first.', 'flowvia-auto-print-packing-slips' ), (int) $flowvia_auto_print_packing_slips_max_lines );
		?>
	</p>

	<?php if ( ! $flowvia_auto_print_packing_slips_files ) : ?>
		<p><?php esc_html_e( 'No logs yet.', 'flowvia-auto-print-packing-slips' ); ?></p>
	<?php else : ?>
		<form method="get" class="fv-logs-toolbar">
			<input type="hidden" name="page" value="<?php echo esc_attr( $flowvia_auto_print_packing_slips_page->slug() ); ?>">
			<select name="file" onchange="this.form.submit()">
				<?php foreach ( $flowvia_auto_print_packing_slips_files as $flowvia_auto_print_packing_slips_file ) : ?>
					<option value="<?php echo esc_attr( $flowvia_auto_print_packing_slips_file ); ?>" <?php selected( $flowvia_auto_print_packing_slips_selected, $flowvia_auto_print_packing_slips_file ); ?>><?php echo esc_html( $flowvia_auto_print_packing_slips_file ); ?></option>
				<?php endforeach; ?>
			</select>
			<a class="button" href="<?php echo esc_url( $flowvia_auto_print_packing_slips_page->download_url( $flowvia_auto_print_packing_slips_selected ) ); ?>"><?php esc_html_e( 'Download', 'flowvia-auto-print-packing-slips' ); ?></a>
		</form>

		<div class="fv-log">
			<?php
			foreach ( $flowvia_auto_print_packing_slips_lines as $flowvia_auto_print_packing_slips_line ) {
				$flowvia_auto_print_packing_slips_level = preg_match( '/^\S+ (DEBUG|INFO|NOTICE|WARNING|ERROR|CRITICAL|ALERT|EMERGENCY) /', $flowvia_auto_print_packing_slips_line, $flowvia_auto_print_packing_slips_m ) ? strtolower( $flowvia_auto_print_packing_slips_m[1] ) : 'info';
				printf( '<div class="fv-log-line fv-log-%s">%s</div>', esc_attr( $flowvia_auto_print_packing_slips_level ), esc_html( $flowvia_auto_print_packing_slips_line ) );
			}
			?>
		</div>

		<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Delete all logs?', 'flowvia-auto-print-packing-slips' ) ); ?>');">
			<?php $flowvia_auto_print_packing_slips_page->nonce_html(); ?>
			<button type="submit" name="clear_logs" value="1" class="button button-link-delete"><?php esc_html_e( 'Delete all logs', 'flowvia-auto-print-packing-slips' ); ?></button>
		</form>
	<?php endif; ?>
</div>
