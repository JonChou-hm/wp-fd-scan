<?php
/**
 * Product Quantity for WooCommerce - Migration Tools.
 *
 * @version 5.4.9
 * @since   5.4.9
 * @package WPFMMSQ
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFMMSQ_Migration_Tools' ) ) :

	class WPFMMSQ_Migration_Tools {

		/**
		 * Constructor.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_tools_page' ) );
			add_action( 'admin_post_wpfmmsq_run_migration_tools', array( $this, 'run_migration' ) );
			add_action( 'admin_post_wpfmmsq_check_migration_necessity', array( $this, 'check_necessity' ) );
		}

		/**
		 * Add the migration page to the WordPress Tools menu.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 */
		public function add_tools_page() {
			add_management_page(
				__( 'Product Quantity Migration', 'product-quantity-for-woocommerce' ),
				__( 'Product Quantity Migration', 'product-quantity-for-woocommerce' ),
				'manage_woocommerce',
				'wpfmmsq-migration',
				array( $this, 'render_page' )
			);
		}

		/**
		 * Render the migration page.
		 *
		 * @version 5.5.1
		 * @since   5.4.9
		 */
		public function render_page() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( -1 );
			}

			require_once __DIR__ . '/class-wpfmmsq-migration.php';

			$bg        = WPFMMSQ_Migration::get_background_process();
			$running   = ( $bg->is_running() || $bg->has_items() );
			$necessity = get_transient( 'wpfmmsq_migration_necessity' );
			if ( false !== $necessity ) {
				delete_transient( 'wpfmmsq_migration_necessity' );
			}

			$progress  = get_option( 'wpfmmsq_migration_progress', array() );
			$total     = isset( $progress['total'] ) ? (int) $progress['total'] : 0;
			$processed = isset( $progress['processed'] ) ? (int) $progress['processed'] : 0;
			$percent   = ( $total > 0 ) ? min( 100, (int) round( ( $processed / $total ) * 100 ) ) : 0;

			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Product Quantity Migration', 'product-quantity-for-woocommerce' ); ?></h1>

				<?php
				$notice_email = get_transient( 'wpfmmsq_migration_notice_email' );
				if ( $notice_email ) {
					delete_transient( 'wpfmmsq_migration_notice_email' );
					?>
					<div class="notice notice-info is-dismissible"><p>
						<?php
						echo esc_html( sprintf(
							/* translators: %s: email address. */
							__( 'Migration started. An email will be sent to %s when the task is done.', 'product-quantity-for-woocommerce' ),
							$notice_email
						) );
						?>
					</p></div>
					<?php
				}
				?>

				<?php if ( $running ) : ?>
					<p><?php esc_html_e( 'Migration is currently running in the background. You can leave this page; it will continue automatically and you will receive an email when it finishes.', 'product-quantity-for-woocommerce' ); ?></p>
				<?php elseif ( 'necessary' === $necessity ) : ?>
					<p><?php esc_html_e( 'Migration is necessary.', 'product-quantity-for-woocommerce' ); ?></p>
				<?php elseif ( 'not_necessary' === $necessity ) : ?>
					<div class="notice notice-success inline"><p>
						<?php esc_html_e( 'Migration is not necessary.', 'product-quantity-for-woocommerce' ); ?>
					</p></div>
				<?php endif; ?>

				<p><?php esc_html_e( 'This tool migrates your product quantity settings from the legacy format used by older versions of the plugin to the current format. It runs in the background in small batches, so it can process large catalogues without timing out. You can run it again at any time; it only fills in missing values and never overwrites existing settings.', 'product-quantity-for-woocommerce' ); ?></p>

				<?php
				$completed = get_transient( 'wpfmmsq_migration_completed' );
				if ( $running ) {
					$bar_percent = $percent;
				} elseif ( $completed ) {
					delete_transient( 'wpfmmsq_migration_completed' );
					$bar_percent = 100;
				} else {
					$bar_percent = 0;
				}
				?>
				<div class="wpfmmsq-progress" style="margin: 10px 0;">
					<div style="background:#e0e0e0;border-radius:3px;overflow:hidden;height:20px;">
						<div style="background:#2271b1;height:20px;width:<?php echo esc_attr( $bar_percent ); ?>%;"></div>
					</div>
					<p style="margin:6px 0 0;">
						<?php echo esc_html( sprintf( __( 'Migration progress - %1$d%% complete', 'product-quantity-for-woocommerce' ), $bar_percent ) ); ?>
					</p>
				</div>

				<?php if ( ! $running ) : ?>
					<div class="wpfmmsq-migration-actions" style="display:flex; gap:10px; align-items:center;">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
							<input type="hidden" name="action" value="wpfmmsq_check_migration_necessity">
							<?php wp_nonce_field( 'wpfmmsq_check_migration_necessity' ); ?>
							<?php submit_button( __( 'Check necessity', 'product-quantity-for-woocommerce' ), 'secondary' ); ?>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
							<input type="hidden" name="action" value="wpfmmsq_run_migration_tools">
							<input type="hidden" name="force" value="1">
							<?php wp_nonce_field( 'wpfmmsq_run_migration_tools' ); ?>
							<?php submit_button( __( 'Run migration', 'product-quantity-for-woocommerce' ) ); ?>
						</form>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Start the migration from the Tools page.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 */
		public function run_migration() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( -1 );
			}
			check_admin_referer( 'wpfmmsq_run_migration_tools' );

			require_once __DIR__ . '/class-wpfmmsq-migration.php';

			$force = ( isset( $_POST['force'] ) && '1' === $_POST['force'] );

			if ( ! $force && ! WPFMMSQ_Migration::needs_migration() ) {
				delete_option( 'wpfmmsq_migration_notify' );
			} else {
				delete_transient( 'wpfmmsq_migration_necessity' );

				// Request an email notification when the background migration finishes.
				update_option( 'wpfmmsq_migration_notify', 'yes' );
				WPFMMSQ_Migration::start( $force );

				$bg           = WPFMMSQ_Migration::get_background_process();
				$email_params = $bg->get_email_params();
				$to           = isset( $email_params['send_to'] ) ? $email_params['send_to'] : get_option( 'admin_email' );
				set_transient( 'wpfmmsq_migration_notice_email', $to, 60 );
			}

			wp_safe_redirect( admin_url( 'tools.php?page=wpfmmsq-migration' ) );
			exit;
		}

		/**
		 * Check whether a migration is necessary and store the result.
		 *
		 * @version 5.5.1
		 * @since   5.5.1
		 */
		public function check_necessity() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( -1 );
			}
			check_admin_referer( 'wpfmmsq_check_migration_necessity' );

			require_once __DIR__ . '/class-wpfmmsq-migration.php';

			set_transient(
				'wpfmmsq_migration_necessity',
				WPFMMSQ_Migration::has_pending_migration() ? 'necessary' : 'not_necessary',
				60
			);

			wp_safe_redirect( admin_url( 'tools.php?page=wpfmmsq-migration' ) );
			exit;
		}

	}

endif;

new WPFMMSQ_Migration_Tools();
