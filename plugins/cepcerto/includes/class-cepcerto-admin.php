<?php
/**
 * CepCerto Admin Class.
 *
 * Handles all admin area functionality including settings, orders management,
 * and integration with WooCommerce admin.
 *
 * @package CepCerto
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Admin Class.
 *
 * @since 1.0.0
 */
class CEPCERTO_Admin {
	/** @var \CepCerto\Presentation\Admin\PackageController|null */
	private $package_controller;

	/** @var \CepCerto\Presentation\Admin\SenderController|null */
	private $sender_controller;

	/** @var \CepCerto\Presentation\Admin\AccountController|null */
	private $account_controller;

	/** @var \CepCerto\Presentation\Admin\LabelController|null */
	private $label_controller;

	/** @var \CepCerto\Presentation\Admin\LogController|null */
	private $log_controller;

	/** @var \CepCerto\Presentation\Admin\OrderController|null */
	private $order_controller;

	/** @var \CepCerto\Presentation\Admin\IntegrationController|null */
	private $integration_controller;

	/** @var \CepCerto\Presentation\Admin\AdminPageController|null */
	private $page_controller;

	/** @var \CepCerto\Presentation\Admin\AdminSettingsController|null */
	private $settings_controller;

	/** @var \CepCerto\Presentation\Admin\AdminAssetController|null */
	private $asset_controller;

	/** @var \CepCerto\Presentation\Admin\SenderSetupGuard|null */
	private $setup_guard;

	/**
	 * Initialize admin features.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		$this->setup_guard = new \CepCerto\Presentation\Admin\SenderSetupGuard(
			static function () { return cepcerto_sender_setup_complete(); }
		);
		add_action( 'admin_init', array( $this->setup_guard, 'enforce' ), 20 );
		$this->asset_controller = new \CepCerto\Presentation\Admin\AdminAssetController();
		add_action( 'admin_enqueue_scripts', array( $this->asset_controller, 'enqueue' ) );
		$this->settings_controller = new \CepCerto\Presentation\Admin\AdminSettingsController(
			new \CepCerto\Application\Settings\SettingValueSanitizer()
		);
		$this->settings_controller->register_hooks();
		$this->log_controller = new \CepCerto\Presentation\Admin\LogController(
			new \CepCerto\Application\Log\LogReaderService(
				new \CepCerto\Infrastructure\Legacy\LegacyLogFileProvider()
			)
		);
		$this->log_controller->register();
		$this->order_controller = new \CepCerto\Presentation\Admin\OrderController(
			new \CepCerto\Application\Order\OrderListService(
				new \CepCerto\Infrastructure\WooCommerce\WooCommerceOrderRepository()
			),
			new \CepCerto\Application\Order\TrackingService(
				new \CepCerto\Infrastructure\Legacy\LegacyTrackingGateway()
			)
		);
		$this->order_controller->register();
		$this->integration_controller = new \CepCerto\Presentation\Admin\IntegrationController(
			new \CepCerto\Application\Integration\IntegrationSettingsService(
				new \CepCerto\Infrastructure\WordPress\WordPressIntegrationSettingsRepository()
			)
		);
		add_action( 'admin_init', array( $this->integration_controller, 'register' ) );
		$this->package_controller = new \CepCerto\Presentation\Admin\PackageController(
			new \CepCerto\Application\Package\PackagePresetService(
				new \CepCerto\Infrastructure\WordPress\WordPressPackagePresetRepository(),
				static function () { return sanitize_key( 'pkg_' . wp_generate_password( 12, false, false ) ); }
			),
			new \CepCerto\Presentation\Admin\PackageListView()
		);
		$this->package_controller->register();
		$this->sender_controller = new \CepCerto\Presentation\Admin\SenderController(
			new \CepCerto\Application\Sender\SenderService(
				new \CepCerto\Infrastructure\WordPress\WordPressSenderRepository(),
				'is_email'
			),
			new \CepCerto\Application\Sender\PostalCodeLookupService(
				new \CepCerto\Infrastructure\Legacy\LegacyPostalCodeGateway()
			)
		);
		$this->sender_controller->register();
		$label_gateway = new \CepCerto\Infrastructure\Legacy\LegacyLabelGateway();
		$label_token   = static function () {
			return cepcerto_get_option( 'cepcerto_token_cliente_postagem', '' );
		};
		$this->label_controller = new \CepCerto\Presentation\Admin\LabelController(
			new \CepCerto\Application\Label\LabelCancellationService(
				$label_gateway,
				$label_token
			),
			new \CepCerto\Application\Label\LabelCreationService(
				$label_gateway,
				new \CepCerto\Infrastructure\WooCommerce\WooCommerceLabelPayloadBuilder(),
				$label_token
			)
		);
		$this->label_controller->register();
		$this->account_controller = new \CepCerto\Presentation\Admin\AccountController(
			new \CepCerto\Application\Account\AccountService(
				new \CepCerto\Infrastructure\Legacy\LegacyAccountGateway(),
				static function () {
					return cepcerto_get_option( 'cepcerto_token_cliente_postagem', '' );
				}
			)
		);
		$this->account_controller->register();
		$this->page_controller = new \CepCerto\Presentation\Admin\AdminPageController(
			array(
				'sender' => array( 'label' => 'Dados remetente', 'render' => array( $this->sender_controller, 'render' ) ),
				'pedidos' => array( 'label' => 'Pedidos', 'render' => array( $this->order_controller, 'render' ) ),
				'saldo' => array( 'label' => 'Saldo', 'render' => array( $this->account_controller, 'render_balance' ) ),
				'extrato' => array( 'label' => 'Extrato', 'render' => array( $this->account_controller, 'render_transactions' ) ),
				'settings' => array( 'label' => 'Embalagens', 'render' => array( $this->package_controller, 'render' ) ),
				'integration' => array( 'label' => 'Integração', 'render' => array( $this->integration_controller, 'render' ) ),
				'logs' => array( 'label' => 'Logs', 'render' => array( $this->log_controller, 'render' ) ),
			),
			static function () { return cepcerto_get_option( 'cepcerto_debug', true ); },
			static function () { return cepcerto_sender_setup_complete(); }
		);
		add_action( 'admin_menu', array( $this->page_controller, 'register' ) );

	}

}
