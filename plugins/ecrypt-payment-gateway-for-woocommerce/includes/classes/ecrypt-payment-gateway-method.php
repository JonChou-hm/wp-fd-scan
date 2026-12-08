<?php

/**
 * Ecrypt Payment Gateway
 *
 * @package WooEcryptCore
 */

namespace WooEcryptCore;

if (! defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}


/**
 * Ecrypt Payment Gateway Class.
 *
 */
class WooCommerceEcrypt extends \WC_Payment_Gateway_CC
{

  protected $wallet_handler;

  protected $payment_token;

  protected string $payment_api_url;

  /**
   * Constructor
   */
  public function __construct()
  {
    $this->id                 = 'ecrypt_payment_gateway';

    $this->has_fields         = true;

    $this->method_title       = __('Ecrypt', 'ecrypt-payment-gateway-for-woocommerce'); // Title of the payment method
    $this->method_description = __('Ecrypt Payment Gateway to integrate Credit/Debit Card Payments.', 'ecrypt-payment-gateway-for-woocommerce') . "<br/>" . $this->icon; // Description of the payment method

    $this->payment_api_url = 'https://api.ecrypt.com/v1';

    // The settings.
    $this->init_form_fields();
    $this->init_settings();

    $this->supports = array(
      'products',
      'tokenization',
    );

    // Custom Variables
    $this->title        = $this->get_option('payment_title', __('Accept and manage online payments via ECRYPT', 'ecrypt-payment-gateway-for-woocommerce'));
    $this->description  = $this->get_option('payment_description', __('Card data is protected by ECRYPT', 'ecrypt-payment-gateway-for-woocommerce'));

    $this->payment_token = null;


    add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
    add_filter('woocommerce_get_customer_payment_tokens', array($this, 'retrieve_payment_methods'), 10, 3);
    add_filter('woocommerce_saved_payment_methods_list', array($this, 'reorder_default_to_top'), 11);
  }
  /**
   * Function for woocommerce_get_customer_payment_tokens hook. Arguments are passed by hook.
   * Returns updated array of tokens.
   * @param mixed $tokens
   * @param mixed $customer_id
   * @param mixed $gateway_id
   */
  public function retrieve_payment_methods($tokens, $customer_id, $gateway_id) {
    $tokens = $this->check_and_store_customer_id($tokens);
    $ecrypt_cid = get_user_meta(get_current_user_id(), 'ecrypt_cid', true);
    if($ecrypt_cid) {
      $url = sprintf( 'https://api.ecrypt.com/v1/customers/%s/wallet', urlencode( $ecrypt_cid ) );
      $headers = array(
        'X-Api-Key'    => sanitize_text_field( $this->get_option('api_key')), // Sanitize the API key
        'Accept'       => 'application/json',
        'Content-Type' => 'application/*+json',
      );
      $args = array(
        'body'        => '',
        'headers'     => $headers,
        'timeout'     => 60, // Timeout in seconds
        'redirection' => 5,  // Number of allowed redirects
        'httpversion' => '1.1', // HTTP version
        'blocking'    => true,  // Block until request completes
        'data_format' => 'body', // Format of the data (body or query string)
      );
      // Make the API request
      $response = wp_safe_remote_get( $url, $args );
      // Check for network errors
      if ( is_wp_error( $response ) ) {
        // Log error (if logging is implemented) and return false
        return $tokens;
      }
      // Retrieve and decode response body
      $response_body = wp_remote_retrieve_body( $response );
      $response_data = json_decode( $response_body, true );
      $not_found = isset($response_data['title']) && $response_data['title'] === 'Not Found';
      // Validate JSON response
      if ( json_last_error() !== JSON_ERROR_NONE || $not_found ) {
        // remove meta key from user meta since customer doesnt exist
        foreach ( $tokens as $key => $token_object ) {
          if($token_object->get_gateway_id() === $this->id) {
            unset($tokens[$key]);
            $token_object->delete();
          }
        }
        delete_user_meta(get_current_user_id(), 'ecrypt_cid');
        return $tokens;
      }
      if(!isset($response_data['wallet'])) {
        return $tokens;
      }
      $wallet = $response_data['wallet'];
      foreach($wallet as $key => $card) {
        $token_token = sanitize_text_field($card['id']) . '_' . $ecrypt_cid;
        $last_4 = substr(sanitize_text_field($card['account_number']), -4);
        $expiry_info = str_split(sanitize_text_field($card['expiry']), 2);
        $exp_year = '20'.$expiry_info[1];
        $token_id = $key + 1;
        $token = new \WC_Payment_Token_CC();
        $token->set_token($token_token);
        $token->set_id($token_id);
        $token->set_gateway_id($this->id);
        $token->set_card_type(sanitize_text_field($card['network']));
        $token->set_last4($last_4);
        $token->set_expiry_month($expiry_info[0]);
        $token->set_expiry_year($exp_year);
        $token->set_user_id(get_current_user_id());
  
        if($card['default'] !== false) {
          $token->set_default(true);
        }
  
        $token->add_meta_data('last4', $last_4);
        $token->add_meta_data('expiry_year', $exp_year);
        $token->add_meta_data('expiry_month', $expiry_info[0]);
        $token->add_meta_data('card_type', sanitize_text_field($card['network']));
        $token->apply_changes();
        $tokens[] = $token;
      }
    }
    return $tokens;
  }

  /**
   * Function to reorder the default payment method to the
   * top since WooCommerce doesn't respect default methods
   * and selects the top dom node as the default method
   * @param array $list
   */
  public function reorder_default_to_top($list) {
    foreach($list as $type => $items) {
      foreach($items as $i => $item) {
        if($item['method']['gateway'] === $this->id && $item['is_default']) {
          unset($items[$i]);
          array_unshift($items, $item);
          $list[$type] = $items;
          return $list;
        }
      }
    }
    return $list;
  }
  /**
   * Used for initial setting of ecrypt_cid user meta and subsequent
   * deletion of payment tokens and corresponding meta data.
   * Returns updated tokens array.
   * @param mixed $tokens
   */
  protected function check_and_store_customer_id($tokens) {
    $installed_version = get_option(WOO_ECRYPT_CORE_OPTION);
    if(!$installed_version || version_compare($installed_version, WOO_ECRYPT_CORE_VERSION, '<')) {
      $customer_id = '';
      foreach($tokens as $key => $token) {
        if($token->get_gateway_id() === $this->id) {
          $token_parts = explode('_', $token->get_token());
          $customer_id = $token_parts[1];
          unset($tokens[$key]);
          $token->delete(true);
        }
      }
      $user_id = get_current_user_id();

      update_user_meta($user_id, 'ecrypt_cid', $customer_id);
      update_option(WOO_ECRYPT_CORE_OPTION, WOO_ECRYPT_CORE_VERSION);
      return $tokens;
    } else {
      return $tokens;
    }
  }
  /**
   * Initialize Gateway Settings Form Fields
   */
  public function init_form_fields()
  {
    $this->form_fields = array(
      'enabled' => array(
        'title'   => __('Enable/Disable', 'ecrypt-payment-gateway-for-woocommerce'),
        'type'    => 'checkbox',
        'label'   => __('Activate Ecrypt Payment Gateway for WooCommerce', 'ecrypt-payment-gateway-for-woocommerce'),
        'default' => 'yes'
      ),
      'sandbox_mode' => array(
        'title'   => __('Test mode', 'ecrypt-payment-gateway-for-woocommerce'),
        'type'    => 'checkbox',
        'label'   => __('Enable Test Mode', 'ecrypt-payment-gateway-for-woocommerce'),
        'default' => 'yes'
      ),
      'payment_title' => array(
        'title'         => __('Payment Form Title', 'ecrypt-payment-gateway-for-woocommerce'),
        'type'          => 'text',
        'desc_tip'      => true,
        'description'   => __('This title will appear above your credit card form', 'ecrypt-payment-gateway-for-woocommerce'),
        'default'		=> $this->title,
      ),
      'payment_description' => array(
        'title'         => __('Description', 'ecrypt-payment-gateway-for-woocommerce'),
        'type'          => 'text',
        'desc_tip'      => true,
        'description'   => __('This description will appear below your form title', 'ecrypt-payment-gateway-for-woocommerce'),
        'default'		=> $this->description,
      ),
      'payment_action' => array(
        'title'         => __('Payment Action', 'ecrypt-payment-gateway-for-woocommerce'),
        'type'          => 'select',
        'options'       => array(
          'sale' => __('Sale (Authorize and Capture)', 'ecrypt-payment-gateway-for-woocommerce'),
          'authorize' => __('Authorize', 'ecrypt-payment-gateway-for-woocommerce'),
        ),
        'default'		=> 'sale',
        'description'   => __('Sale (Authorize and Capture) is the default action and is recommended for most use cases.', 'ecrypt-payment-gateway-for-woocommerce'),
        'desc_tip'      => true,
      ),
      'api_key' => array(
        'title'         => __('Public API Key', 'ecrypt-payment-gateway-for-woocommerce'),
        'type'          => 'password',
        'autocomplete'  => 'off',
        'desc_tip'      => true,
        'description'   => __('Locate your Public API Key in your ECRYPT settings', 'ecrypt-payment-gateway-for-woocommerce'),
      ),
      'reporting_api_key' => array(
        'title'         => __('Reporting API Key', 'ecrypt-payment-gateway-for-woocommerce'),
        'type'          => 'password',
        'autocomplete'  => 'off',
        'desc_tip'      => true,
        'description'   => __('Locate your Reporting API Key in your ECRYPT settings', 'ecrypt-payment-gateway-for-woocommerce'),
      ),
    );
  }

  /**
   * Payment form on checkout page
   */
  public function payment_fields()
  {
    wp_enqueue_script('wc-credit-card-form');

    wp_enqueue_script('ecrypt-js', WOO_ECRYPT_CORE_URL . 'assets/js/payment-page-show-hide.js', array(), WOO_ECRYPT_CORE_VERSION, array('strategy'  => 'defer', 'in_footer' => true,));

    wp_enqueue_style(
      'woo-ecrypt-style',
      WOO_ECRYPT_CORE_URL . '/assets/css/ecrypt-payment-style.css',
      [],
      WOO_ECRYPT_CORE_VERSION,
    );

    $card_logos_url = esc_url(WOO_ECRYPT_CORE_URL . 'assets/images/card-logos/card-logos-combined.svg');
    wp_add_inline_style('woo-ecrypt-style', ':root { --ecrypt-card-logos-url: url("' . $card_logos_url . '"); }');


    $fields = array();
    $token_fields = array();
    $default_fields = array();

    $description = $this->description;
    $classToken = '--show';

    if ($this->get_option('sandbox_mode') == 'yes') {
      $description = __('TEST MODE ENABLED. In test mode, you can use the card number 4111111111111111 with any CVC and a valid expiration date or check the Testing Ecrypt documentation for more card numbers.', 'ecrypt-payment-gateway-for-woocommerce');
    }

    $default_fields['card-description'] = '<p class="form-row form-row-wide">
        ' . $description . '
      </p>';

    if (is_user_logged_in()) {
      $user_id = get_current_user_id();
      $customer_exists = get_user_meta($user_id, 'ecrypt_cid', true) ?? false;
      $tokens = \WC_Payment_Tokens::get_customer_tokens($user_id, $this->id);

      /**
       * Add fields for entering the cardholder's name.
       * These fields are displayed on the "Add Payment Method" page if no saved tokens exist.
       * Includes fields for "Customer First Name" and "Customer Last Name," both marked as required.
       *
       * - `$default_fields`: Stores the HTML structure for the form fields.
       */
      if ($this->is_add_payment_method_page() && empty($tokens) && !$customer_exists) {
        // Field for the cardholder's first name
        $default_fields['card-first-name'] = sprintf(
        '<p class="form-row form-row-first">
                  <label for="%1$s-card-first-name">%2$s&nbsp;<span class="required">*</span></label>
                  <input id="%1$s-card-first-name" class="input-text wc-credit-card-form-card-first-name"
                    autocorrect="no" autocapitalize="yes" spellcheck="no"
                    placeholder="%3$s" name="%1$s-card-first-name" />
                </p>',
        esc_attr($this->id),
          esc_html__('Customer First Name', 'ecrypt-payment-gateway-for-woocommerce'),
          esc_attr__('John', 'ecrypt-payment-gateway-for-woocommerce')
        );

        // Field for the cardholder's last name
        $default_fields['card-last-name'] = sprintf(
          '<p class="form-row form-row-last">
                    <label for="%1$s-card-last-name">%2$s&nbsp;<span class="required">*</span></label>
                    <input id="%1$s-card-last-name" class="input-text wc-credit-card-form-card-last-name"
                          autocorrect="no" autocapitalize="yes" spellcheck="no"
                          placeholder="%3$s" name="%1$s-card-last-name" />
                </p>',
          esc_attr($this->id),
          esc_html__('Customer Last Name', 'ecrypt-payment-gateway-for-woocommerce'),
          esc_attr__('Doe', 'ecrypt-payment-gateway-for-woocommerce')
        );
      }

      /**
       * Generate tokenized payment method fields.
       * This section renders radio buttons for each saved payment method (token) and includes an option for a new payment method.
       *
       * - `$tokens`: Array of saved payment tokens.
       * - `$token_fields`: Stores HTML for saved token options.
       * - `$classToken`: CSS class used to toggle visibility of new card input fields.
       */
      if (! empty($tokens) && ! $this->is_add_payment_method_page()) {
        foreach ($tokens as $token) {
          // Determine if the token is the default payment method
          $checked = $token->is_default() ? 'checked="checked"' : '';

          // Generate HTML for each tokenized payment method
          $token_fields['token_' . $token->get_id()] = sprintf(
            '<div class="radio-form-row form-row-wide">
                        <input id="payment_method_token_%1$s" type="radio" class="input-radio"
                              name="wc-%2$s-ide-color" value="%1$s" %3$s onclick="handleClickShow(false);" />
                        <label for="payment_method_token_%1$s">%4$s ending in %5$s</label>
                    </div>',
            esc_attr($token->get_id()),
            esc_attr($this->id),
            esc_attr($checked),
            esc_html($token->get_card_type()),
            esc_html($token->get_last4())
          );
        }

        // Add option for using a new payment method
        $token_fields['new_card'] = sprintf(
          '<div class="radio-form-row form-row-wide">
                    <input id="payment_method_new_card" type="radio" class="input-radio"
                          name="wc-%1$s-ide-color" value="new" onclick="handleClickShow(true);" />
                    <label for="payment_method_new_card">%2$s</label>
                </div>',
          esc_attr($this->id),
          esc_html__('Use a new payment method', 'ecrypt-payment-gateway-for-woocommerce')
        );

        // Add class to hide new card fields by default
        $classToken = '--hide';
      }
    }






    /**
     * Add a field for entering the name on the card.
     * This field is displayed in the payment form and collects the cardholder's name.
     *
     * - `$default_fields`: Stores the HTML structure for the payment form fields.
     */
    $default_fields['card-name-field'] = sprintf(
      '<p class="form-row form-row-wide">
            <label for="%1$s-card-name">%2$s&nbsp;</label>
            <input id="%1$s-card-name" class="wc-ecrypt-payment-input input-text wc-credit-card-form-card-name"
                  autocorrect="no" autocapitalize="yes" spellcheck="no"
                  placeholder="%3$s" name="%1$s-card-name" />
        </p>',
      esc_attr($this->id),
      esc_html__('Name on the Card', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_attr__('John Doe', 'ecrypt-payment-gateway-for-woocommerce')
    );

    /**
     * Add a field for entering the credit card number.
     * This field is displayed in the payment form and collects the card number.
     * It includes input attributes to support numeric input and browser autocomplete for card numbers.
     *
     * - `$default_fields`: Stores the HTML structure for the payment form fields.
     */
    $default_fields['card-number-field'] = sprintf(
      '<p class="form-row form-row-wide">
            <label for="%1$s-card-number">%2$s&nbsp;<span class="required">*</span></label>
            <input id="%1$s-card-number" class="input-text wc-credit-card-form-card-number"
                  inputmode="numeric" autocomplete="cc-number" autocorrect="no" autocapitalize="no" spellcheck="no"
                  type="tel" placeholder="%3$s" name="%1$s-card-number" />
        </p>',
      esc_attr($this->id),
      esc_html__('Card number', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_attr__('•••• •••• •••• ••••', 'ecrypt-payment-gateway-for-woocommerce')
    );

    /**
     * Add a field for entering the card's expiration date.
     * This field is displayed in the payment form and collects the card expiry date in MM/YY format.
     * It includes input attributes for numeric input and browser autocomplete for expiration dates.
     *
     * - `$default_fields`: Stores the HTML structure for the payment form fields.
     */
    $default_fields['card-expiry-field'] = sprintf(
      '<p class="form-row form-row-first">
            <label for="%1$s-card-expiry">%2$s&nbsp;<span class="required">*</span></label>
            <input id="%1$s-card-expiry" class="input-text wc-credit-card-form-card-expiry"
                  inputmode="numeric" autocomplete="cc-exp" autocorrect="no" autocapitalize="no" spellcheck="no"
                  type="tel" placeholder="%3$s" name="%1$s-card-expiry" />
        </p>',
      esc_attr($this->id),
      esc_html__('Expiry (MM/YY)', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_attr__('MM / YY', 'ecrypt-payment-gateway-for-woocommerce')
    );

    /**
     * Add a field for entering the card's security code (CVC).
     * This field is displayed in the payment form and collects the CVC for the card.
     * It restricts input to a maximum of 4 characters and disables browser autocomplete.
     *
     * - `$default_fields`: Stores the HTML structure for the payment form fields.
     */
    $default_fields['card-cvc-field'] = sprintf(
      '<p class="form-row form-row-last">
            <label for="%1$s-card-cvc">%2$s&nbsp;<span class="required">*</span></label>
            <input id="%1$s-card-cvc" class="input-text wc-credit-card-form-card-cvc"
                  inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no"
                  type="tel" maxlength="4" placeholder="%3$s" name="%1$s-card-cvc" />
        </p>',
      esc_attr($this->id),
      esc_html__('Card code', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_attr__('CVC', 'ecrypt-payment-gateway-for-woocommerce')
    );

    /**
     * Add a field for entering the cardholder's zip code or postcode.
     * This field is displayed in the payment form and collects the cardholder's zip code.
     * It restricts input to numeric values and disables browser autocomplete.
     *
     * - `$default_fields`: Stores the HTML structure for the payment form fields.
     */
    $default_fields['card-zipcode'] = sprintf(
      '<p class="form-row form-row-wide">
            <label for="%1$s-card-zipcode">%2$s&nbsp;</label>
            <input id="%1$s-card-zipcode" class="wc-ecrypt-payment-input input-text wc-credit-card-form-card-zipcode"
                  inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no"
                  type="tel" maxlength="6" placeholder="%3$s" name="%1$s-card-zipcode" />
        </p>',
      esc_attr($this->id),
      esc_html__('Zip code', 'ecrypt-payment-gateway-for-woocommerce'),
      esc_attr__('Zip Code / Postcode', 'ecrypt-payment-gateway-for-woocommerce')
    );


    /**
     * Conditionally add the 'Save card' checkbox.
     * This field is displayed only if the user is logged in and not on the "Add Payment Method" page.
     * The checkbox allows the user to save their card details for future transactions.
     *
     * - `$default_fields`: Stores the HTML structure for the payment form fields.
     */
    if (is_user_logged_in() && ! $this->is_add_payment_method_page()) {
      $default_fields['save-card'] = sprintf(
        '<p class="form-row form-row-wide">
                <label>
                    <input
                        id="%1$s-new-payment-method"
                        type="checkbox"
                        name="wc-%1$s-new-payment-method"
                        value="1"
                    /> %2$s
                </label>
            </p>',
        esc_attr($this->id),
        esc_html__('Save card for future use', 'ecrypt-payment-gateway-for-woocommerce')
      );
    }


    if (!$description) {
      unset($default_fields['card-description']);
    }

    $fields = wp_parse_args($fields, apply_filters('woocommerce_credit_card_form_fields', $default_fields, $this->id));
    $allowed_tags_token = array(
      'div' => array(
        'class' => array(),
        'id' => array(),
      ),
      'input' => array(
        'id' => array(),
        'type' => array(),
        'class' => array(),
        'name' => array(),
        'value' => array(),
        'checked' => array(),
        'onclick' => array(),
      ),
      'label' => array(
        'for' => array(),
      ),
      'span' => array(
        'class' => array(),
      ),
    );

    $allowed_tags_fields = array(
      'p' => array(
        'class' => array(),
        'id' => array(),
      ),
      'label' => array(
        'for' => array(),
      ),
      'input' => array(
        'id' => array(),
        'type' => array(),
        'class' => array(),
        'name' => array(),
        'value' => array(),
        'checked' => array(),
        'onclick' => array(),
        'autocorrect' => array(),
        'autocapitalize' => array(),
        'spellcheck' => array(),
        'placeholder' => array(),
        'inputmode' => array(),
        'autocomplete' => array(),
        'maxlength' => array(),
      ),
      'div' => array(
        'class' => array(),
        'id' => array(),
      ),
    );

?>

    <fieldset id="wc-<?php echo esc_attr($this->id); ?>-cc-form" class='wc-credit-card-form wc-payment-form'>
      <?php do_action('woocommerce_credit_card_form_start', $this->id); ?>
      <div class="saved-cards">
        <?php
        if (!empty($token_fields)) {
          foreach ($token_fields as $field) {
            echo wp_kses($field, $allowed_tags_token);
          }
        }
        ?>
      </div>
      <div id="new_card_info" class="ec-new-card ec-new-card<?php echo esc_attr($classToken); ?>">
        <?php
        foreach ($fields as $field) {
          echo wp_kses($field, $allowed_tags_fields);
        }
        ?>
        <?php do_action('woocommerce_credit_card_form_end', $this->id); ?>
        <div class="clear"></div>
      </div>
      <?php wp_nonce_field('ecrypt_payment_nonce_action', 'ecrypt_payment_nonce'); ?>
    </fieldset>

<?php
  }

  private function is_add_payment_method_page()
  {
    return function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('add-payment-method');
  }

  /**
   * Process Payment.
   *
   * @param int $order_id Order ID.
   * @return array
   */
  public function process_payment($order_id)
  {

    if (
      ! isset($_POST['ecrypt_payment_nonce']) ||
      ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ecrypt_payment_nonce'])), 'ecrypt_payment_nonce_action')
    ) {
      wc_add_notice(esc_html__('Nonce verification failed. Please try again.', 'ecrypt-payment-gateway-for-woocommerce'), 'error');
      return array('result' => 'failure');
    }

    $save_card_input = 'wc-'.$this->id.'-new-payment-method';
    $order = wc_get_order($order_id);

    // Get the payment token ID from the POST data
    $payment_token_id = isset($_POST['wc-' . $this->id . '-ide-color'])
      ? sanitize_text_field(wp_unslash($_POST['wc-' . $this->id . '-ide-color']))
      : '';

    // Determine whether to save the card
    $saveCard = isset($_POST[$save_card_input])
      && sanitize_text_field(wp_unslash($_POST[$save_card_input])) === '1';

    // Track whether a wallet was used
    $usedWallet = false;

    if (! empty($payment_token_id) && $payment_token_id !== 'new') {
      // Retrieve the payment token by looping over the stored tokens
      $token = '';
      $tokens = \WC_Payment_Tokens::get_customer_tokens(get_current_user_id(), $this->id);
      foreach($tokens as $stored_token) {
        if(strval($stored_token->get_id()) === $payment_token_id) {
          $token = $stored_token;
          break;
        }
      }
      // Check if the token exists and belongs to the current user
      if ($token && $token->get_user_id() === get_current_user_id()) {
        $token_value = sanitize_text_field($token->get_token());

        // Split the token into parts
        $token_parts = explode('_', $token_value);

        if (! empty($token_parts[0])) {
          // Assign the first part of the token to payment_token
          $this->payment_token = $token_parts[0];
          $usedWallet = true;

          // Update the token response to success
          $token_response = array(
            'result' => 'success',
            'token'  => $this->payment_token,
          );
        } else {
          // Invalid token structure
          wc_add_notice(
            esc_html__('Invalid payment token structure. Please delete and try again.', 'ecrypt-payment-gateway-for-woocommerce'),
            'error'
          );
          return array('result' => 'failure');
        }
      } else {
        // Token is invalid or does not belong to the current user
        wc_add_notice(
          esc_html__('Invalid payment token selected. Please try again.', 'ecrypt-payment-gateway-for-woocommerce'),
          'error'
        );
        return array('result' => 'failure');
      }
    } else {
      // No valid token is selected, generate a new token
      $token_api = new Ecrypt_Payment_Gateway_Token_Api($this->payment_api_url, $this->get_option('api_key'));
      $token_response = $token_api->validate_card_and_generate_token();

      // Check for errors in token generation
      if ($token_response['result'] === 'error') {
        wc_add_notice(
          sprintf(
            /* translators: %s is the error message from the token response */
            esc_html__('Failed Payment Method: %s', 'ecrypt-payment-gateway-for-woocommerce'),
            esc_html($token_response['message'])
          ),
          'error'
        );
        return array('result' => 'failure');
      }

      // Save the generated payment token
      $this->payment_token = sanitize_text_field($token_response['token']);

      // Determine if the user wants to save the card
      $saveCard = isset($_POST[$save_card_input]) &&
        sanitize_text_field(wp_unslash($_POST[$save_card_input])) === '1';

      if ($saveCard && $token_response['result'] === 'success') {
        // Retrieve the default payment token for the current user
        $get_token = \WC_Payment_Tokens::get_customer_default_token(get_current_user_id());
        $customer_id = null;

        // Check if the token exists and belongs to the current user
        if ($get_token && $get_token->get_user_id() === get_current_user_id()) {
          $token_value = sanitize_text_field($get_token->get_token()); // Ensure token is sanitized
          $token_parts = explode('_', $token_value); // Split the token into parts

          if (! empty($token_parts[1])) {
            $customer_id = $token_parts[1]; // Retrieve the customer ID from the token
          }
        }

        if(get_user_meta(get_current_user_id(), 'ecrypt_cid', true) !== '') {
          $customer_id = get_user_meta(get_current_user_id(), 'ecrypt_cid', true);
        }

        // Initialize the wallet handler with appropriate parameters
        $this->wallet_handler = new Ecrypt_Payment_Gateway_Customer_Wallet(
          $this->get_option('api_key'),
          $token_response['token'],
          $customer_id,
          $token_response['meta_data'],
          false
        );

        // Create a customer wallet
        $wallet_response = $this->wallet_handler->create_customer_wallet();

        if ($wallet_response['result'] === 'success') {
          // Update the payment token with the new token ID
          $this->payment_token = sanitize_text_field($wallet_response['token']);

          // Mark that a wallet was used
          $usedWallet = true;

          // Prepare the success response
          $token_response = array(
            'result'      => 'success',
            'token'       => $this->payment_token,
            'card_type'   => sanitize_text_field($token_response['card_type']),
            'card_number' => sanitize_text_field($token_response['card_number']),
            'exp_m'       => sanitize_text_field($token_response['exp_m']),
            'exp_y'       => sanitize_text_field($token_response['exp_y']),
            'customer_id' => sanitize_text_field($wallet_response['customer_id']),
          );
        } else {
          // Handle errors and notify the user
          wc_add_notice(
            sprintf(
              /* translators: %s is the error message from the wallet response */
              esc_html__('Error obtaining payment token: %s', 'ecrypt-payment-gateway-for-woocommerce'),
              esc_html($wallet_response['messages'])
            ),
            'error'
          );
          return array('result' => 'failure');
        }
      }
    }

    if ($token_response['result'] === 'success') {
      // Add a note to indicate the token was generated
      $order->add_order_note(esc_html__('Token Generated.', 'ecrypt-payment-gateway-for-woocommerce'));

      // Get the API key from the settings
      $api_key = $this->get_option('api_key');

      // Get global payment action from settings
      $payment_action = $this->get_option('payment_action');

      // Initialize the payment API with required parameters
      $payment_api = new Ecrypt_Payment_Gateway_Transaction_Api(
        $order,
        $api_key,
        $payment_action,
        $this->payment_token,
        $this->id,
        $order_id,
        $usedWallet
      );

      // Process the payment transaction
      $payment_response = $payment_api->process_payment_transaction();

      if ($payment_response['result'] === 'success') {
        // Save transaction ID to the order meta
        $order->update_meta_data('ecrypt_transaction_id', sanitize_text_field($payment_response['transaction_id']));
        // Reduce stock levels for the order
        $order->reduce_order_stock();

        if ($payment_action === 'authorize') {
          // Mark the order as on-hold
          $order->update_status('on-hold');
          $order->update_meta_data('_ecrypt_transaction_status', 'authorized');
          // Add a note for successful authorization
          $order->add_order_note(esc_html__('Payment Authorized!', 'ecrypt-payment-gateway-for-woocommerce'));
        } else {
          $order->update_meta_data('_ecrypt_transaction_status', 'captured');
          // Mark the order as completed
          $order->payment_complete();
          // Add a note for successful payment
          $order->add_order_note(esc_html__('Payment Completed!', 'ecrypt-payment-gateway-for-woocommerce'));
        }

        $order->save_meta_data();

        // Empty the cart
        WC()->cart->empty_cart();

        // Trigger a success action hook
        do_action('woo_ecrypt_payment_success', $order);

        // Save the payment method if user opted for it and wallet is not reused
        if ($saveCard && $wallet_response['same_wallet'] === false) {
          $order->add_order_note(esc_html__('Card details saved for future use.', 'ecrypt-payment-gateway-for-woocommerce'));
        }

        // Return success response with redirect URL
        return array(
          'result'   => 'success',
          'redirect' => $this->get_return_url($order),
        );
      } else {
        // Handle payment failure
        $error_message = sanitize_text_field($payment_response['message']);

        $order->update_status(
          'failed',
          sprintf(
            /* translators: %s is the error message describing why the payment processing failed */
            esc_html__('Payment processing failed: %s', 'ecrypt-payment-gateway-for-woocommerce'),
            $error_message
          )
        );

        wc_add_notice(
          sprintf(
            /* translators: %s is the error message describing the payment processing failure */
            esc_html__('Payment processing failed: %s', 'ecrypt-payment-gateway-for-woocommerce'),
            esc_html($error_message) // Ensure the error message is sanitized
          ),
          'error'
        );

        return array('result' => 'failure');
      }
    }

    // Add an order note for the failed token generation
    $order->add_order_note(
      sprintf(
        /* translators: %s is the error message from the token generation process */
        esc_html__('Failed to generate payment token: %s', 'ecrypt-payment-gateway-for-woocommerce'),
        esc_html($token_response['message']) // Sanitize the message
      ),
      'error'
    );

    // Display a notice to the user
    wc_add_notice(
      sprintf(
        /* translators: %s is the error message from the token generation process */
        esc_html__('Failed to generate payment token: %s', 'ecrypt-payment-gateway-for-woocommerce'),
        esc_html($token_response['message']) // Sanitize the message
      ),
      'error'
    );

    // Return failure response
    return array('result' => 'failure');
  }

  /**
   * Add payment method via account screen.
   *
   * @return array Response indicating the result of the operation.
   */
  public function add_payment_method()
  {
    // Initialize the token API
    $token_api = new Ecrypt_Payment_Gateway_Token_Api($this->payment_api_url, $this->get_option('api_key'));
    $token_response = $token_api->validate_card_and_generate_token();
    $failure_message = 'Failed to add payment method: ';

    // Handle token generation errors
    if ($token_response['result'] === 'error') {
      wc_add_notice(
        sprintf(
          /* translators: %1$s is the failure message. %2$s is the error message when adding a payment method fails */
          esc_html__('Error: %1$s - %2$s', 'ecrypt-payment-gateway-for-woocommerce'),
          $failure_message,
          esc_html($token_response['message']) // Sanitize the message
        ),
        'error'
      );
      return array('result' => 'failure');
    }

    $this->payment_token = sanitize_text_field($token_response['token']);
    $customer_id = null;

    // Retrieve the default payment token for the current user
    $token = \WC_Payment_Tokens::get_customer_default_token(get_current_user_id());

    if(get_user_meta(get_current_user_id(), 'ecrypt_cid', true) !== '') {
      $customer_id = get_user_meta(get_current_user_id(), 'ecrypt_cid', true);
    }

    if ($token && $token->get_user_id() === get_current_user_id()) {
      $token_value = sanitize_text_field($token->get_token());
      $token_parts = explode('_', $token_value);

      if (! empty($token_parts[1])) {
        $customer_id = $token_parts[1];
      }
    }

    if ($token_response['result'] === 'success') {
      // Initialize the wallet handler
      $this->wallet_handler = new Ecrypt_Payment_Gateway_Customer_Wallet(
        $this->get_option('api_key'),
        $this->payment_token,
        $customer_id,
        $token_response['meta_data'],
        true
      );

      $wallet_response = $this->wallet_handler->create_customer_wallet();

      if ($wallet_response['result'] === 'success') {
        $this->payment_token = sanitize_text_field($wallet_response['token']);

        return array(
          'result'   => 'success',
          'redirect' => wc_get_account_endpoint_url('payment-methods'),
        );
      } else {
        wc_add_notice(
          sprintf(
            /* translators: %1$s is the failure message. %2$s is the error message when adding a payment method fails */
            esc_html__('Error: %1$s - %2$s', 'ecrypt-payment-gateway-for-woocommerce'),
            $failure_message,
            esc_html($wallet_response['message'])
          ),
          'error'
        );
        return array('result' => 'failure');
      }
    }

    // Generic error fallback
    wc_add_notice(
      sprintf(
        /* translators: %1$s is the failure message. %2$s is the error message returned when adding a payment method fails */
        esc_html__('Error: %1$s - %2$s', 'ecrypt-payment-gateway-for-woocommerce'),
        $failure_message,
        esc_html($token_response['message']) // Sanitize the message
      ),
      'error'
    );
    return array('result' => 'failure');
  }



  /**
   * Save the payment token to the user's account.
   *
   * @param WC_Order|null $order WooCommerce Order object (optional).
   * @param array         $token_response Array containing token data.
   * @return bool Returns true if the token was saved successfully, false otherwise.
   */
  protected function save_payment_token($order, $token_response)
  {
    // Convert token response to JSON for debugging/logging if necessary
    // $token_response_json = wp_json_encode( $token_response );

    // Ensure required fields are present in the token response
    $required_fields = ['card_type', 'card_number', 'exp_m', 'exp_y', 'token', 'customer_id'];
    foreach ($required_fields as $field) {
      if (empty($token_response[$field])) {
        if ($order) {
          $order->add_order_note(
            esc_html__('Error: Missing required payment token fields.', 'ecrypt-payment-gateway-for-woocommerce')
          );
        }
        return false;
      }
    }

    // Create and save the token
    $token = new \WC_Payment_Token_CC();
    $token->set_token(sanitize_text_field($token_response['token']) . '_' . sanitize_text_field($token_response['customer_id']));
    $token->set_gateway_id($this->id);
    $token->set_card_type(sanitize_text_field($token_response['card_type']));
    $token->set_last4(substr(sanitize_text_field($token_response['card_number']), -4));
    $token->set_expiry_month(sanitize_text_field($token_response['exp_m']));
    $token->set_expiry_year(sanitize_text_field($token_response['exp_y']));
    $token->set_user_id(get_current_user_id());

    if ($token->save()) {
      if ($order) {
        $order->add_order_note(
          esc_html__('Payment token saved successfully.', 'ecrypt-payment-gateway-for-woocommerce')
        );
      }
      return true;
    } else {
      if ($order) {
        $order->add_order_note(
          esc_html__('Failed to save payment token.', 'ecrypt-payment-gateway-for-woocommerce')
        );
      }
      return false;
    }
  }

  /**
   * Concatenates all error messages in Ecrypt Payment responses into a single string.
   *
   * @param array $errors Array of error objects.
   * @return string A concatenated string of error messages.
   */
  public function gather_errors_msg($errors = array())
  {
    // Initialize an empty message string
    $msg = '';

    // Check if errors exist and are in an array
    if (! empty($errors) && is_array($errors)) {
      $messages = array();

      foreach ($errors as $error) {
        // Ensure $error is an object and has the 'type' property
        if (is_object($error) && property_exists($error, 'type')) {
          $code = sanitize_text_field($error->type);

          // Create an exception object and retrieve the error message
          $ecryptException = new Ecrypt_Payment_Gateway_Error_Handler($code);
          $messages[] = esc_html($ecryptException->get_exception_error_message());
        }
      }

      // Concatenate error messages using a line break
      $msg = implode('<br/>', $messages);
    }

    return $msg;
  }
}
