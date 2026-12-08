<?php
/**
 * Asset registration and enqueueing.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Assets
 */
class NXTAF_Assets {

	/**
	 * Whether admin assets have already been registered in this request.
	 *
	 * @var bool
	 */
	protected $admin_assets_registered = false;

	/**
	 * Whether frontend assets have already been registered in this request.
	 *
	 * @var bool
	 */
	protected $frontend_assets_registered = false;

	/**
	 * Cached frontend asset versions for this request.
	 *
	 * @var array<string, string>
	 */
	protected $frontend_asset_versions = array();


	/**
	 * Register shared asset hooks.
	 *
	 * @param  NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_enqueue_scripts', $this, 'register_admin_assets', 5 );
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_admin_global_assets', 6 );
		$loader->add_action( 'wp_enqueue_scripts', $this, 'register_frontend_assets', 5 );
	}

	/**
	 * Register admin assets.
	 *
	 * @return void
	 */
	public function register_admin_assets() {
		if ( $this->admin_assets_registered ) {
			return;
		}

		wp_register_style(
			'nxtaf-admin-menu',
			NXTAF_URL . 'assets/admin/css/nxtaf-admin-menu.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_style(
			'nxtaf-applications',
			NXTAF_URL . 'assets/admin/css/nxtaf-applications.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-applications',
			NXTAF_URL . 'assets/admin/js/nxtaf-applications.js',
			array( 'jquery' ),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-affiliates',
			NXTAF_URL . 'assets/admin/css/nxtaf-affiliates.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-affiliates',
			NXTAF_URL . 'assets/admin/js/nxtaf-affiliates.js',
			array( 'jquery' ),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-coupons',
			NXTAF_URL . 'assets/admin/css/nxtaf-coupons.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-coupons',
			NXTAF_URL . 'assets/admin/js/nxtaf-coupons.js',
			array( 'jquery' ),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-tracking',
			NXTAF_URL . 'assets/admin/css/nxtaf-tracking.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-tracking',
			NXTAF_URL . 'assets/admin/js/nxtaf-tracking.js',
			array( 'jquery' ),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-commissions',
			NXTAF_URL . 'assets/admin/css/nxtaf-commissions.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-commissions',
			NXTAF_URL . 'assets/admin/js/nxtaf-commissions.js',
			array( 'jquery' ),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-payments',
			NXTAF_URL . 'assets/admin/css/nxtaf-payments.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-payments',
			NXTAF_URL . 'assets/admin/js/nxtaf-payments.js',
			array( 'jquery' ),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-reports',
			NXTAF_URL . 'assets/admin/css/nxtaf-reports.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-reports',
			NXTAF_URL . 'assets/admin/js/nxtaf-reports.js',
			array(),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-notifications',
			NXTAF_URL . 'assets/admin/css/nxtaf-notifications.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-notifications',
			NXTAF_URL . 'assets/admin/js/nxtaf-notifications.js',
			array( 'jquery', 'wp-color-picker' ),
			NXTAF_VERSION,
			true
		);

		wp_register_script(
			'nxtaf-settings',
			NXTAF_URL . 'assets/admin/js/nxtaf-settings.js',
			array(),
			NXTAF_VERSION,
			true
		);

		wp_register_style(
			'nxtaf-upgrade',
			NXTAF_URL . 'assets/admin/css/nxtaf-upgrade.css',
			array(),
			NXTAF_VERSION
		);

		wp_register_script(
			'nxtaf-upgrade',
			NXTAF_URL . 'assets/admin/js/nxtaf-upgrade.js',
			array( 'jquery' ),
			NXTAF_VERSION,
			true
		);

		$this->admin_assets_registered = true;
	}

	/**
	 * Enqueue lightweight admin-wide assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_global_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-admin-menu' );
	}

	/**
	 * Register frontend assets.
	 *
	 * @return void
	 */
	public function register_frontend_assets() {
		if ( $this->frontend_assets_registered ) {
			return;
		}

		$registration_css_version = $this->get_asset_version( 'assets/frontend/css/nxtaf-registration.css' );
		$registration_js_version  = $this->get_asset_version( 'assets/frontend/js/nxtaf-registration.js' );
		$dashboard_css_version    = $this->get_asset_version( 'assets/frontend/css/nxtaf-dashboard.css' );
		$dashboard_js_version     = $this->get_asset_version( 'assets/frontend/js/nxtaf-dashboard.js' );

		wp_register_style(
			'nxtaf-registration',
			NXTAF_URL . 'assets/frontend/css/nxtaf-registration.css',
			array(),
			$registration_css_version
		);

		wp_register_script(
			'nxtaf-registration',
			NXTAF_URL . 'assets/frontend/js/nxtaf-registration.js',
			array( 'jquery' ),
			$registration_js_version,
			true
		);

		wp_register_style(
			'nxtaf-dashboard',
			NXTAF_URL . 'assets/frontend/css/nxtaf-dashboard.css',
			array(),
			$dashboard_css_version
		);

		wp_register_script(
			'nxtaf-dashboard',
			NXTAF_URL . 'assets/frontend/js/nxtaf-dashboard.js',
			array( 'jquery' ),
			$dashboard_js_version,
			true
		);

		$this->frontend_assets_registered = true;
	}

	/**
	 * Enqueue applications admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_applications_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-applications' );
		wp_enqueue_script( 'nxtaf-applications' );

		wp_localize_script(
			'nxtaf-applications',
			'nxtafApplications',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'nxtaf_admin_nonce' ),
				'pageSlug'       => NXTAF_Config::get_applications_page_slug(),
				'defaultColumns' => NXTAF_Config::get_default_visible_columns(),
				'confirmations'  => array(
					'approve'      => __( 'Approve the selected application(s)?', 'nxt-affiliate' ),
					'reject'       => __( 'Reject the selected application(s)?', 'nxt-affiliate' ),
					'request_info' => __( 'Move the selected application(s) to Pending Info?', 'nxt-affiliate' ),
					'block'        => __( 'Block the selected application(s)?', 'nxt-affiliate' ),
					'delete'       => __( 'Delete the selected application(s)? This cannot be undone.', 'nxt-affiliate' ),
				),
				'strings'        => array(
					'selectAction'           => __( 'Select an action first.', 'nxt-affiliate' ),
					'selectStatus'           => __( 'Select a status action first.', 'nxt-affiliate' ),
					'selectRows'             => __( 'Select at least one application.', 'nxt-affiliate' ),
					'loading'                => __( 'Loading...', 'nxt-affiliate' ),
					'saving'                 => __( 'Saving...', 'nxt-affiliate' ),
					'reviewFailed'           => __( 'We could not load the application details.', 'nxt-affiliate' ),
					'actionFailed'           => __( 'The requested action could not be completed.', 'nxt-affiliate' ),
					'columnsSaved'           => __( 'Column preferences saved.', 'nxt-affiliate' ),
					'noteSaved'              => __( 'Admin note saved.', 'nxt-affiliate' ),
					'cancel'                 => __( 'Cancel', 'nxt-affiliate' ),
					'confirm'                => __( 'Apply Status Change', 'nxt-affiliate' ),
					'reasonLabel'            => __( 'Reason', 'nxt-affiliate' ),
					'reasonPlaceholder'      => __( 'Enter the reason for this status change.', 'nxt-affiliate' ),
					'reasonRequired'         => __( 'A reason is required before continuing.', 'nxt-affiliate' ),
					'reasonTitleReject'      => __( 'Reject Application', 'nxt-affiliate' ),
					'reasonTitlePendingInfo' => __( 'Request More Information', 'nxt-affiliate' ),
					'reasonTitleBlock'       => __( 'Block Application', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue affiliates admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_affiliates_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-affiliates' );
		wp_enqueue_script( 'nxtaf-affiliates' );

		wp_localize_script(
			'nxtaf-affiliates',
			'nxtafAffiliates',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'nxtaf_admin_nonce' ),
				'pageSlug'       => NXTAF_Config::get_affiliates_page_slug(),
				'defaultColumns' => NXTAF_Config::get_default_affiliate_columns(),
				'confirmations'  => array(
					'activate'           => __( 'Activate the selected affiliate(s)?', 'nxt-affiliate' ),
					'inactivate'         => __( 'Mark the selected affiliate(s) as inactive?', 'nxt-affiliate' ),
					'suspend'            => __( 'Suspend the selected affiliate(s)?', 'nxt-affiliate' ),
					'block'              => __( 'Block the selected affiliate(s)?', 'nxt-affiliate' ),
					'enable_portal'      => __( 'Enable portal access for the selected affiliate(s)?', 'nxt-affiliate' ),
					'disable_portal'     => __( 'Disable portal access for the selected affiliate(s)?', 'nxt-affiliate' ),
					'move_to_trash'      => __( 'Move the selected affiliate(s) to Trash?', 'nxt-affiliate' ),
					'restore'            => __( 'Restore the selected affiliate(s) from Trash?', 'nxt-affiliate' ),
					'delete_permanently' => __( 'Delete the selected affiliate(s) permanently? This cannot be undone.', 'nxt-affiliate' ),
				),
				'strings'        => array(
					'selectAction'   => __( 'Select an action first.', 'nxt-affiliate' ),
					'selectRows'     => __( 'Select at least one affiliate.', 'nxt-affiliate' ),
					'loading'        => __( 'Loading...', 'nxt-affiliate' ),
					'saving'         => __( 'Saving...', 'nxt-affiliate' ),
					'actionFailed'   => __( 'The requested action could not be completed.', 'nxt-affiliate' ),
					'columnsSaved'   => __( 'Column preferences saved.', 'nxt-affiliate' ),
					'quickEditSaved' => __( 'Quick edit saved.', 'nxt-affiliate' ),
					'working'        => __( 'Working...', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue coupons admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_coupons_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-coupons' );
		wp_enqueue_script( 'nxtaf-coupons' );

		wp_localize_script(
			'nxtaf-coupons',
			'nxtafCoupons',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'nxtaf_admin_nonce' ),
				'pageSlug'       => NXTAF_Config::get_coupons_page_slug(),
				'defaultColumns' => NXTAF_Config::get_default_coupon_columns(),
				'confirmations'  => array(
					'activate_mapping'   => __( 'Activate the selected coupon mapping(s)?', 'nxt-affiliate' ),
					'inactivate_mapping' => __( 'Inactivate the selected coupon mapping(s)?', 'nxt-affiliate' ),
					'unassign_affiliate' => __( 'Unassign the selected coupon mapping(s)? The WooCommerce coupons will remain available, but affiliate attribution will stop for future orders.', 'nxt-affiliate' ),
					'sync'               => __( 'Sync all coupon mappings with WooCommerce now?', 'nxt-affiliate' ),
				),
				'strings'        => array(
					'selectAction' => __( 'Select an action first.', 'nxt-affiliate' ),
					'selectRows'   => __( 'Select at least one coupon mapping.', 'nxt-affiliate' ),
					'loading'      => __( 'Loading...', 'nxt-affiliate' ),
					'saving'       => __( 'Saving...', 'nxt-affiliate' ),
					'actionFailed' => __( 'The requested coupon action could not be completed.', 'nxt-affiliate' ),
					'columnsSaved' => __( 'Column preferences saved.', 'nxt-affiliate' ),
					'syncFailed'   => __( 'WooCommerce coupon sync could not be completed.', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue tracking admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_tracking_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-tracking' );
		wp_enqueue_script( 'nxtaf-tracking' );

		wp_localize_script(
			'nxtaf-tracking',
			'nxtafTracking',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'nxtaf_admin_nonce' ),
				'pageSlug'       => NXTAF_Config::get_tracking_page_slug(),
				'defaultColumns' => NXTAF_Config::get_default_tracking_columns(),
				'strings'        => array(
					'loading'      => __( 'Loading...', 'nxt-affiliate' ),
					'saving'       => __( 'Saving...', 'nxt-affiliate' ),
					'actionFailed' => __( 'The requested tracking action could not be completed.', 'nxt-affiliate' ),
					'columnsSaved' => __( 'Column preferences saved.', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue commissions admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_commissions_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-commissions' );
		wp_enqueue_script( 'nxtaf-commissions' );

		wp_localize_script(
			'nxtaf-commissions',
			'nxtafCommissions',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'nxtaf_admin_nonce' ),
				'pageSlug'       => NXTAF_Config::get_commissions_page_slug(),
				'defaultColumns' => NXTAF_Config::get_default_commission_columns(),
				'paymentMethods' => NXTAF_Config::get_payment_methods(),
				'confirmations'  => array(
					'approve' => __( 'Approve this commission?', 'nxt-affiliate' ),
				),
				'strings'        => array(
					'loading'                  => __( 'Loading...', 'nxt-affiliate' ),
					'saving'                   => __( 'Saving...', 'nxt-affiliate' ),
					'actionFailed'             => __( 'The requested commission action could not be completed.', 'nxt-affiliate' ),
					'columnsSaved'             => __( 'Column preferences saved.', 'nxt-affiliate' ),
					'markPaidTitle'            => __( 'Mark Commission as Paid', 'nxt-affiliate' ),
					'markPaidButton'           => __( 'Mark as Paid', 'nxt-affiliate' ),
					'paymentMethodLabel'       => __( 'Payment Method', 'nxt-affiliate' ),
					'paymentMethodPlaceholder' => __( 'Select a payment method', 'nxt-affiliate' ),
					'paymentMethodRequired'    => __( 'Please select a payment method before marking this commission as paid.', 'nxt-affiliate' ),
					'referenceLabel'           => __( 'Reference Number', 'nxt-affiliate' ),
					'referencePlaceholder'     => __( 'Enter the payout reference number.', 'nxt-affiliate' ),
					'referenceRequired'        => __( 'A reference number is required before marking this commission as paid.', 'nxt-affiliate' ),
					'noteLabel'                => __( 'Payment Note', 'nxt-affiliate' ),
					'notePlaceholder'          => __( 'Add an optional internal note for this settlement.', 'nxt-affiliate' ),
					'actionReasonLabel'        => __( 'Action Reason', 'nxt-affiliate' ),
					'actionReasonRequired'     => __( 'An action reason is required for this commission action.', 'nxt-affiliate' ),
					'actionReasonPlaceholder'  => __( 'Enter the internal reason for this action.', 'nxt-affiliate' ),
					'cancel'                   => __( 'Cancel', 'nxt-affiliate' ),
					'rejectTitle'              => __( 'Reject Commission', 'nxt-affiliate' ),
					'invalidateTitle'          => __( 'Invalidate Commission', 'nxt-affiliate' ),
					'rejectButton'             => __( 'Reject Commission', 'nxt-affiliate' ),
					'invalidateButton'         => __( 'Invalidate Commission', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue payments admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_payments_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-payments' );
		wp_enqueue_script( 'nxtaf-payments' );

		wp_localize_script(
			'nxtaf-payments',
			'nxtafPayments',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'nxtaf_admin_nonce' ),
				'pageSlug'       => NXTAF_Config::get_payments_page_slug(),
				'defaultColumns' => NXTAF_Config::get_default_payment_columns(),
				'paymentMethods' => NXTAF_Config::get_payment_methods(),
				'strings'        => array(
					'loading'                     => __( 'Loading...', 'nxt-affiliate' ),
					'saving'                      => __( 'Saving...', 'nxt-affiliate' ),
					'actionFailed'                => __( 'The requested payment action could not be completed.', 'nxt-affiliate' ),
					'columnsSaved'                => __( 'Column preferences saved.', 'nxt-affiliate' ),
					'markPaidTitle'               => __( 'Mark Payment as Paid', 'nxt-affiliate' ),
					'markPaidButton'              => __( 'Mark as Paid', 'nxt-affiliate' ),
					'paymentMethodLabel'          => __( 'Payment Method', 'nxt-affiliate' ),
					'paymentMethodPlaceholder'    => __( 'Select a payment method', 'nxt-affiliate' ),
					'paymentMethodRequired'       => __( 'Please select a payment method before marking this payment as paid.', 'nxt-affiliate' ),
					'holdTitle'                   => __( 'Move Payment to Hold', 'nxt-affiliate' ),
					'holdButton'                  => __( 'Move to Hold', 'nxt-affiliate' ),
					'holdLabel'                   => __( 'Hold Reason', 'nxt-affiliate' ),
					'holdPlaceholder'             => __( 'Enter the internal reason for putting this payout on hold.', 'nxt-affiliate' ),
					'holdRequired'                => __( 'A hold reason is required before moving this payment to Hold.', 'nxt-affiliate' ),
					'holdMessage'                 => __( 'This payout will remain reserved and unavailable for new payout batches until you resume it.', 'nxt-affiliate' ),
					'cancelTitle'                 => __( 'Cancel Payment', 'nxt-affiliate' ),
					'cancelButton'                => __( 'Cancel Payment', 'nxt-affiliate' ),
					'cancel'                      => __( 'Close', 'nxt-affiliate' ),
					'referenceLabel'              => __( 'Reference Number', 'nxt-affiliate' ),
					'referencePlaceholder'        => __( 'Enter the payout reference number.', 'nxt-affiliate' ),
					'referenceRequired'           => __( 'A reference number is required before marking this payment as paid.', 'nxt-affiliate' ),
					'noteLabel'                   => __( 'Payment Note', 'nxt-affiliate' ),
					'notePlaceholder'             => __( 'Add an optional internal note for this settlement.', 'nxt-affiliate' ),
					'cancelWarning'               => __( 'This will cancel the payment and release all included commissions for future payout batches.', 'nxt-affiliate' ),
					'selectRows'                  => __( 'Select at least one commission or use Select all matching filters.', 'nxt-affiliate' ),
					'adjustmentReasonLabel'       => __( 'Adjustment Reason', 'nxt-affiliate' ),
					'adjustmentReasonTitle'       => __( 'Update Draft Adjustment', 'nxt-affiliate' ),
					'adjustmentReasonButton'      => __( 'Save Draft Changes', 'nxt-affiliate' ),
					'adjustmentReasonMessage'     => __( 'The adjustment amount changed. Enter the internal reason for this draft adjustment update before saving.', 'nxt-affiliate' ),
					'adjustmentReasonRequired'    => __( 'An adjustment reason is required when the adjustment amount changes.', 'nxt-affiliate' ),
					'adjustmentReasonPlaceholder' => __( 'Enter the internal reason for changing this adjustment amount.', 'nxt-affiliate' ),
					'draftNoteLabel'              => __( 'Draft Note', 'nxt-affiliate' ),
					'draftNotePlaceholder'        => __( 'Add or update an internal note for this draft payout.', 'nxt-affiliate' ),
					'draftUpdateButton'           => __( 'Save Draft Changes', 'nxt-affiliate' ),
					'summaryFailed'               => __( 'The payout summary could not be refreshed.', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue reports admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_reports_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-reports' );
		wp_enqueue_script( 'nxtaf-reports' );

		wp_localize_script(
			'nxtaf-reports',
			'nxtafReports',
			array(
				'strings' => array(
					'noChartData' => __( 'No chart data is available for the selected filters.', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue settings admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_settings_assets() {
		$this->register_admin_assets();

		wp_enqueue_media();
		wp_enqueue_editor();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'nxtaf-notifications' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_script( 'nxtaf-notifications' );
		wp_enqueue_script( 'nxtaf-settings' );
		wp_localize_script(
			'nxtaf-notifications',
			'nxtafNotifications',
			array(
				'strings' => array(
					'selectLogo' => __( 'Select Logo', 'nxt-affiliate' ),
					'useLogo'    => __( 'Use Logo', 'nxt-affiliate' ),
					'removeLogo' => __( 'Remove Logo', 'nxt-affiliate' ),
					'desktop'    => __( 'Desktop', 'nxt-affiliate' ),
					'mobile'     => __( 'Mobile', 'nxt-affiliate' ),
				),
			)
		);
		wp_localize_script(
			'nxtaf-settings',
			'nxtafSettings',
			array(
				'strings' => array(
					'percentageRange' => __( 'Percentage commission value must be between 0 and 100.', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue upgrade admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_upgrade_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-upgrade' );
		wp_enqueue_script( 'nxtaf-upgrade' );
	}

	/**
	 * Enqueue notifications admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_notifications_assets() {
		$this->register_admin_assets();

		wp_enqueue_style( 'nxtaf-payments' );
		wp_enqueue_style( 'nxtaf-notifications' );
		wp_enqueue_script( 'nxtaf-notifications' );
		wp_localize_script(
			'nxtaf-notifications',
			'nxtafNotifications',
			array(
				'strings' => array(
					'selectLogo' => __( 'Select Logo', 'nxt-affiliate' ),
					'useLogo'    => __( 'Use Logo', 'nxt-affiliate' ),
					'removeLogo' => __( 'Remove Logo', 'nxt-affiliate' ),
					'desktop'    => __( 'Desktop', 'nxt-affiliate' ),
					'mobile'     => __( 'Mobile', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue registration frontend assets.
	 *
	 * @return void
	 */
	public function enqueue_registration_assets() {
		$this->register_frontend_assets();

		wp_enqueue_style( 'nxtaf-registration' );
		wp_enqueue_script( 'nxtaf-registration' );

		wp_localize_script(
			'nxtaf-registration',
			'nxtafRegistration',
			array(
				'strings' => array(
					'required'        => __( 'This field is required.', 'nxt-affiliate' ),
					'email'           => __( 'Enter a valid email address.', 'nxt-affiliate' ),
					'url'             => __( 'Enter a valid website or profile URL.', 'nxt-affiliate' ),
					'promotionMethod' => __( 'Select at least one promotion method.', 'nxt-affiliate' ),
					'otherDetails'    => __( 'Please describe your other promotion methods.', 'nxt-affiliate' ),
					'terms'           => __( 'You must accept the terms and conditions.', 'nxt-affiliate' ),
					'submitting'      => __( 'Submitting...', 'nxt-affiliate' ),
				),
			)
		);
	}

	/**
	 * Enqueue affiliate portal frontend assets.
	 *
	 * @return void
	 */
	public function enqueue_dashboard_assets() {
		$this->register_frontend_assets();

		wp_enqueue_style( 'nxtaf-dashboard' );
		wp_enqueue_script( 'nxtaf-dashboard' );
		wp_localize_script(
			'nxtaf-dashboard',
			'nxtafDashboard',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'nxtaf_portal_filter_tab' ),
				'filterAction' => 'nxtaf_portal_filter_tab',
				'loadingLabel' => __( 'Loading...', 'nxt-affiliate' ),
				'applyLabel'   => __( 'Apply', 'nxt-affiliate' ),
				'unknownError' => __( 'The request could not be completed right now.', 'nxt-affiliate' ),
			)
		);
	}

	/**
	 * Get a stable asset version for one plugin asset path.
	 *
	 * @param  string $relative_path Path relative to plugin root.
	 * @return string
	 */
	protected function get_asset_version( $relative_path ) {
		$relative_path = ltrim( (string) $relative_path, '/\\' );

		if ( isset( $this->frontend_asset_versions[ $relative_path ] ) ) {
			return $this->frontend_asset_versions[ $relative_path ];
		}

		$absolute_path = NXTAF_PATH . $relative_path;
		$version       = file_exists( $absolute_path ) ? (string) filemtime( $absolute_path ) : NXTAF_VERSION;

		$this->frontend_asset_versions[ $relative_path ] = $version;

		return $version;
	}
}
