<?php

namespace WooEcryptCore;

if (! defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\StoreApi\Payments\PaymentResult;
use Automattic\WooCommerce\StoreApi\Payments\PaymentContext;

class Ecrypt_Payment_Gateway_Blocks_Support extends AbstractPaymentMethodType
{

  protected $name = 'ecrypt_payment_gateway';           // must match JS

  protected $settings;

  private $gateway;

  /* ───── Lifecycle ───── */
  public function initialize()
  {
    add_action( 'woocommerce_rest_checkout_process_payment_with_context', [ $this, 'add_payment_meta' ], 10, 2 );
    $this->settings = get_option('woocommerce_'.$this->name.'_settings', []);

    $this->gateway = $this->get_gateway_from_wc();
  }

  protected function get_gateway_from_wc() {
    $gateways = WC()->payment_gateways()->payment_gateways();

    if(!isset($gateways[$this->name])) {
      return '';
    }

    return $gateways[$this->name];
  }

  public function is_active(): bool
  {
    return 'yes' === $this->get_setting('enabled', 'no');
  }

  /* ───── Asset loading ───── */
  public function get_payment_method_script_handles(): array
  {

    $asset_path = dirname(dirname(__DIR__)) . '/blocks/build/main.asset.php';
    if (! file_exists($asset_path)) {
      return [];
    }
    $asset_info = include $asset_path;

    wp_enqueue_style(
      'ecrypt-gateway-blocks-style',
      plugins_url('../../blocks/build/main.css', __FILE__),
      [],
      $asset_info['version']
    );

    wp_register_script(
      'ecrypt-gateway-blocks',
      plugins_url('../../blocks/build/main.js', __FILE__),
      $asset_info['dependencies'],
      $asset_info['version'],
      true
    );
    /* ───── Create ecryptLocalized object for use on client ───── */
    wp_localize_script('ecrypt-gateway-blocks', 'ecryptLocalized', array(
      'is_user_logged_in' => is_user_logged_in(),
    ));

    return ['ecrypt-gateway-blocks'];
  }

  /* load same handle inside the editor */
  public function get_payment_method_script_handles_for_admin(): array
  {
    foreach ($this->get_payment_method_script_handles() as $h) {
      wp_enqueue_script($h);
    }
    return ['ecrypt-gateway-blocks'];
  }

  public function get_payment_method_data(): array
  {
    $testMode = false;
    if($this->get_setting('sandbox_mode') && $this->get_setting('sandbox_mode') == 'yes') {
      $testMode = true;
    }
    return [
      'nonce'                 => wp_create_nonce('ecrypt_payment_nonce_action'),
      'name'                  => $this->get_gateway_property('id'),
      'supports'              => $this->get_gateway_property('supports'),
      'testModeEnabled'       => $testMode,
      'gatewayDescription'    => $this->get_setting('payment_description'),
      'gatewayTitle'          => $this->get_setting('payment_title'),
      'isAddPaymentMethodPage'=> $this->is_add_payment_method_page(),
      'cardLogosUrl'          => esc_url(WOO_ECRYPT_CORE_URL . 'assets/images/card-logos/card-logos-combined.svg')
    ];
  }

  /**
   * Adds data to payment context. Used to add data to the compatibility layer for process_payment function.
   *
   * @param PaymentContext $context Holds context for the payment.
   */
  public function add_payment_meta(PaymentContext $context) {
    if ($context->payment_data['payment_method'] !== $this->name) {
      return;
    }

    $data = $context->payment_data;
    foreach($data as $key => $value) {
      if($key === 'wc-' . $this->name . '-new-payment-method' && $key !== '1' || $key !== '0') {
        unset($key);
      }
    }
    $ecrypt_payment_data = [];
    $ecrypt_action_nonce = wp_create_nonce('ecrypt_payment_nonce_action');

    $ecrypt_payment_data['ecrypt_payment_nonce'] = $ecrypt_action_nonce;
    
    if(isset($data['ecrypt_payment_gateway_save-card']) && $data['ecrypt_payment_gateway_save-card'] === '1') {
      $ecrypt_payment_data['wc-ecrypt_payment_gateway-new-payment-method'] = '1';
    }
    
    if(isset($data['wc-ecrypt_payment_gateway-payment-token'])) {
      $ecrypt_payment_data['wc-ecrypt_payment_gateway-ide-color'] = $data['wc-ecrypt_payment_gateway-payment-token'];
    }

    $context->set_payment_data(array_merge($data, $ecrypt_payment_data));
  }

  public function is_add_payment_method_page()
  {
    return function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('add-payment-method');
  }

  protected function get_gateway_property( $name, $default = '' ) {
    return isset( $this->gateway->$name ) ? $this->gateway->$name : $default;
  }
}
