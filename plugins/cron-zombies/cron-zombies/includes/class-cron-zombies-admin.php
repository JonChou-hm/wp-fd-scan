<?php
/**
 * Register and render the Cron Zombies administration screen.
 *
 * @package CronZombies
 */

namespace CronZombies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Register the admin screen and authorize event operations. */
class Cron_Zombies_Admin {

	public const CAPABILITY = 'manage_cron_zombies';
	public const MENU_SLUG  = 'cron-zombies';

	/**
	 * Results of authorized event operations in the current request.
	 *
	 * @var array
	 */
	private static $notices = array();

	/** Register administration hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_capabilities' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
	}

	/**
	 * Add Cron Zombies to the Tools menu
	 */
	public static function add_admin_menu() {
		add_management_page(
			__( 'Cron Zombies', 'cron-zombies' ),
			__( 'Cron Zombies', 'cron-zombies' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Grant the manage_cron_zombies capability to admins
	 */
	public static function add_capabilities() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAPABILITY ) ) {
			$role->add_cap( self::CAPABILITY );
		}
	}

	/**
	 * Handle actions from the buttons
	 */
	public static function handle_actions() {
		if ( ! isset( $_GET['page'] ) || self::MENU_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cron-zombies' ) );
		}
		if ( empty( $_POST ) && ! isset( $_GET['_cron_nonce'] ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'        => self::MENU_SLUG,
						'_cron_nonce' => wp_create_nonce( 'bulk-cron-action' ),
					),
					admin_url( 'tools.php' )
				)
			);
			exit;
		}
		check_admin_referer( 'bulk-cron-action', '_cron_nonce' );
		if ( empty( $_POST ) ) {
			return;
		}
		$action = isset( $_POST['delete_cron'] ) ? 'delete' : ( isset( $_POST['run_cron'] ) ? 'run' : '' );
		if ( ! $action ) {
			$bulk = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
			if ( '-1' === $bulk || '' === $bulk ) {
				$bulk = isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '';
			}
			if ( 'delete' !== $bulk ) {
				return;
			}
			$action = 'bulk';
		}
		if ( 'bulk' === $action ) {
			$ids = isset( $_POST['cron'] ) ? map_deep( wp_unslash( $_POST['cron'] ), 'sanitize_text_field' ) : array();
		} elseif ( 'run' === $action ) {
			$ids = isset( $_POST['run_cron'] ) ? array( sanitize_text_field( wp_unslash( $_POST['run_cron'] ) ) ) : array();
		} else {
			$ids = isset( $_POST['delete_cron'] ) ? array( sanitize_text_field( wp_unslash( $_POST['delete_cron'] ) ) ) : array();
		}
		if ( ! is_array( $ids ) ) {
			self::$notices[] = array( false, __( 'Invalid cron selection.', 'cron-zombies' ) );
			return;
		}
		foreach ( $ids as $id ) {
			$result          = 'run' === $action ? Cron_Manager::run_cron( $id ) : Cron_Manager::delete_cron( $id );
			$message         = true === $result ? ( 'run' === $action ? __( 'WordPress invoked the cron job’s callbacks. Run Now leaves the next scheduled run in place.', 'cron-zombies' ) : __( 'Cron job deleted.', 'cron-zombies' ) ) : $result;
			self::$notices[] = array( true === $result, $message );
		}
	}

	/**
	 * Render the admin page
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_attr__( 'You do not have permission to access this page.', 'cron-zombies' ) );
		}

		$cron_table = new Cron_List_Table();
		$cron_table->prepare_items();

		?>
		<div class="wrap cron-zombies">
			<?php foreach ( self::$notices as $notice ) { ?>
				<div class="notice <?php echo $notice[0] ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php } ?>
			<h1><?php esc_html_e( 'Cron Zombies', 'cron-zombies' ); ?></h1>
			<p><?php esc_html_e( 'Manage, delete, and run WordPress cron jobs.', 'cron-zombies' ); ?></p>
			<form method="post">
				<?php
				$cron_table->display();
				wp_nonce_field( 'bulk-cron-action', '_cron_nonce' );
				?>
			</form>
		</div>
		<?php
	}
}
