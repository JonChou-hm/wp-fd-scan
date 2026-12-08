<?php
/**
 * Plugin review class.
 * Prompts users to leave a review of the plugin on WordPress.org after they have used it for a certain period.
 *
 * Inspired by code from Rhys Wynne
 * https://winwar.co.uk/2014/10/ask-wordpress-plugin-reviews-week/
 *
 * @package Bp_Checkins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Bp_Checkins_Admin_Feedback' ) ) :

	/**
	 * Class to manage user feedback for the plugin.
	 * Prompts users to leave a review after a set time.
	 */
	class Bp_Checkins_Admin_Feedback {

		/**
		 * Plugin slug.
		 *
		 * @var string $slug Slug used to identify the plugin.
		 */
		private $slug;

		/**
		 * Plugin name.
		 *
		 * @var string $name Name of the plugin.
		 */
		private $name;

		/**
		 * Time limit for displaying the review prompt.
		 *
		 * @var int $time_limit Time in seconds before showing the review prompt.
		 */
		private $time_limit;

		/**
		 * Option to disable the review prompt.
		 *
		 * @var string $nobug_option Option key for disabling the review prompt.
		 */
		public $nobug_option;

		/**
		 * Option key for storing the plugin activation date.
		 *
		 * @var string $date_option Option key for the plugin activation date.
		 */
		public $date_option;

		/**
		 * Constructor method.
		 * Initializes class properties and hooks actions.
		 *
		 * @param array $args Arguments to set the plugin slug, name, and time limit.
		 */
		public function __construct( $args ) {
			$this->slug = $args['slug'];
			$this->name = $args['name'];

			// Option keys for activation date and disabling the prompt.
			$this->date_option  = $this->slug . '_activation_date';
			$this->nobug_option = $this->slug . '_no_bug';

			// Set the time limit for the prompt (default is one week).
			$this->time_limit = isset( $args['time_limit'] ) ? $args['time_limit'] : WEEK_IN_SECONDS;

			// Hooks for checking installation date and setting the 'no bug' option.
			add_action( 'admin_init', array( $this, 'check_installation_date' ) );
			add_action( 'admin_init', array( $this, 'set_no_bug' ), 5 );
		}


		/**
		 * Checks the installation date to determine if the review prompt should be displayed.
		 */
		public function check_installation_date() {

			// Check if user dismissed the notice.
			if ( get_site_option( $this->nobug_option ) ) {
				return;
			}
			$install_date = get_site_option( $this->date_option );
			$current_time = time();
			if ( ! $install_date || false === $install_date ) {
				// If not, set the activation date option.
				add_site_option( $this->date_option, $current_time );

			}
			// If the time since installation exceeds the limit, display the admin notice.
			if ( ( $current_time - $install_date ) > $this->time_limit ) {
				add_action( 'admin_notices', array( $this, 'display_admin_notice' ) );
			}
		}

		/**
		 * Displays an admin notice prompting the user to leave a review.
		 */
		public function display_admin_notice() {
			$screen = get_current_screen();

			// Ensure the notice is only shown on the plugins screen.
			if ( isset( $screen->base ) && 'plugins' === $screen->base ) {
				$no_bug_url = wp_nonce_url( admin_url( '?' . $this->nobug_option . '=true' ), 'bp-checkins-feedback-nonce' );

				?>
				<div class="notice notice-info bp-checkins-notice">
					<div class="bp-checkins-notice-inner">
						<div class="bp-checkins-notice-content">
							<h3><?php printf( /* translators: %s: plugin name. */ esc_html__( 'Are you enjoying %s?', 'bp-check-in' ), esc_html( 'BuddyPress Check-ins' ) ); ?></h3>
							<p>
								<?php /* translators: 1. Plugin name */ ?>
								<?php printf( esc_html__( 'We hope you\'re enjoying %1$s! Could you please do us a BIG favor and give it a 5-star rating on WordPress to help us spread the word and boost our motivation?', 'bp-check-in' ), esc_html( $this->name ) ); ?>
							</p>
						</div>
						<div class="bp-checkins-install-now">
							<?php printf( '<a href="%1$s" class="button button-primary bp-checkins-install-button" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url( 'https://wordpress.org/support/plugin/bp-check-in/reviews/' ), esc_html__( 'Leave a Review', 'bp-check-in' ) ); ?>
							<a href="<?php echo esc_url( $no_bug_url ); ?>" class="button button-link no-thanks"><?php echo esc_html__( 'No thanks / I already have', 'bp-check-in' ); ?></a>
						</div>
					</div>
				</div>
				<?php
			}
		}

		/**
		 * Disables the review prompt if the user chooses not to be reminded.
		 */
		public function set_no_bug() {

			// Exit if not on the correct page or nonce validation fails.
			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'bp-checkins-feedback-nonce' ) || ! is_admin() || ! isset( $_GET[ $this->nobug_option ] ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// Set the option to prevent further review prompts.
			add_site_option( $this->nobug_option, true );
		}
	}
endif;

/**
 * Instantiate the Bp_Checkins_Admin_Feedback class.
 * Initializes the review prompt functionality.
 */


add_action(
	'init',
	function () {
		new Bp_Checkins_Admin_Feedback(
			array(
				'slug'       => 'bp_checkins',
				'name'       => 'BuddyPress Check-ins', // Product name: not translated.
				'time_limit' => WEEK_IN_SECONDS,
			)
		);
	}
);
