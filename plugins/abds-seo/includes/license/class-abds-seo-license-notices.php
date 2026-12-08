<?php
/**
 * Admin notices that reflect the license grace state — the visible half of
 * graceful degradation.
 *
 * It renders exactly one notice matching ABDS_SEO_License_Grace's decision:
 * during grace, a warning that verification is failing but Pro stays on (with
 * how long it holds); after grace, an error that Pro is now off; and for a
 * definitive expired/revoked/invalid verdict, the matching error. When all is
 * well — or when simply no key is entered — it shows nothing, so the plugin
 * never nags a Free user and never silently pretends a lapsed license is fine.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License admin notices.
 */
class ABDS_SEO_License_Notices {

	/**
	 * Store.
	 *
	 * @var ABDS_SEO_License_Store
	 */
	protected $store;

	/**
	 * Constructor.
	 *
	 * @param ABDS_SEO_License_Store|null $store Store.
	 */
	public function __construct( ?ABDS_SEO_License_Store $store = null ) {
		$this->store = $store ?? new ABDS_SEO_License_Store();
	}

	/**
	 * Registers the admin_notices hook.
	 *
	 * @param ABDS_SEO_Loader $loader Hook loader.
	 */
	public function register_hooks( ABDS_SEO_Loader $loader ): void {
		$loader->add_action( 'admin_notices', $this, 'render' );
	}

	/**
	 * Renders the grace/degradation notice, if any.
	 */
	public function render(): void {
		if ( ! current_user_can( ABDS_SEO_Activator::CAPABILITY ) ) {
			return;
		}

		$cached = $this->store->get_status();
		$result = ABDS_SEO_License_Grace::evaluate( $cached, current_time( 'mysql', true ) );

		if ( 'none' === $result['notice'] ) {
			return;
		}

		$settings = admin_url( 'admin.php?page=abds-seo-settings' );
		$manage   = ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Manage license', 'abds-seo' ) . '</a>';

		switch ( $result['notice'] ) {
			case 'grace':
				$class   = 'notice-warning';
				$message = sprintf(
					/* translators: 1: hours since the last successful check, 2: hours of grace remaining. */
					esc_html__( 'The ABDS SEO license has not been verified for %1$d h. Pro features stay active for another %2$d h while the plugin retries the check.', 'abds-seo' ),
					(int) $result['age_hours'],
					(int) $result['grace_remaining_hours']
				);
				break;

			case 'grace_expired':
				$class   = 'notice-error';
				$message = sprintf(
					/* translators: %d: the grace window length in hours. */
					esc_html__( 'The ABDS SEO license could not be verified for over %d h — Pro features are disabled. Check the connection to the license server or re-activate the key.', 'abds-seo' ),
					(int) ABDS_SEO_License_Grace::GRACE_HOURS
				);
				break;

			case 'expired':
				$class   = 'notice-error';
				$message = esc_html__( 'The ABDS SEO license has expired — Pro features are disabled. Renew the license to restore them.', 'abds-seo' );
				break;

			case 'revoked':
				$class   = 'notice-error';
				$message = esc_html__( 'The ABDS SEO license has been revoked — Pro features are disabled.', 'abds-seo' );
				break;

			case 'invalid':
				$class   = 'notice-error';
				$message = esc_html__( 'The ABDS SEO license key is invalid for this site — Pro features are disabled.', 'abds-seo' );
				break;

			default:
				return;
		}

		printf(
			'<div class="notice %s"><p>%s%s</p></div>',
			esc_attr( $class ),
			wp_kses_post( $message ),
			wp_kses_post( $manage )
		);
	}
}
