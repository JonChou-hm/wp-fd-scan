<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Billingo_Plus_Conditions', false ) ) :

	class WC_Billingo_Plus_Conditions {

		//Get possible conditional values
		public static function get_conditions($group = 'notes') {

			//Get country list
			$countries_obj = new WC_Countries();
			$countries = $countries_obj->__get('countries');

			//Setup conditions
			$conditions = array(
				'payment_method' => array(
					"label" => __('Payment method', 'wc-billingo-plus'),
					'options' => WC_Billingo_Plus_Helpers::get_payment_methods()
				),
				'shipping_method' => array(
					"label" => __('Shipping method', 'wc-billingo-plus'),
					'options' => WC_Billingo_Plus_Helpers::get_shipping_methods()
				),
				'type' => array(
					"label" => __('Order type', 'wc-billingo-plus'),
					'options' => array(
						'individual' => __('Individual', 'wc-billingo-plus'),
						'company' => __('Company', 'wc-billingo-plus'),
					)
				),
				'product_category' => array(
					'label' => __('Product category', 'wc-billingo-plus'),
					'options' => array()
				),
				'language' => array(
					'label' => __('Invoice language', 'wc-billingo-plus'),
					'options' => WC_Billingo_Plus_Helpers::get_supported_languages()
				),
				'document' => array(
					'label' => __('Document type', 'wc-billingo-plus'),
					'options' => array(
						'proform' => esc_html__('Proforma invoice','wc-billingo-plus'),
						'invoice' => esc_html__('Invoice','wc-billingo-plus'),
						'void' => esc_html__('Reverse invoice','wc-billingo-plus'),
						'draft' => esc_html__('Draft','wc-billingo-plus'),
						'deposit' => esc_html__('Deposit invoice','wc-billingo-plus'),
						'receipt' => esc_html__('Receipt','wc-billingo-plus'),
						'waybill' => esc_html__('Waybill','wc-billingo-plus'),
						'offer' => esc_html__('Offer','wc-billingo-plus')
					)
				),
				'account' => array(
					'label' => __('Billingo account', 'wc-billingo-plus'),
					'options' => array()
				),
				'billing_address' => array(
					"label" => __('Billing address', 'wc-billingo-plus'),
					'options' => array(
						'eu' => __('Inside the EU', 'wc-billingo-plus'),
						'world' => __('Outside of the EU', 'wc-billingo-plus'),
					)
				),
				'billing_country' => array(
					"label" => __('Billing country', 'wc-billingo-plus'),
					'options' => $countries
				),
				'currency' => array(
					"label" => __('Order currency', 'wc-billingo-plus'),
					'options' => array()
				),
				'shipping_class' => array(
					'label' => __('Shipping class', 'wc-szamlazz'),
					'options' => WC_Billingo_Plus_Helpers::get_shipping_classes()
				),
				'user_role' => array(
					'label' => __('User role', 'wc-szamlazz'),
					'options' => WC_Billingo_Plus_Helpers::get_user_roles()
				),
				'final_invoice' => array(
					'label' => __('Final invoice', 'wc-billingo-plus'),
					'options' => array(
						'yes' => __('Yes', 'wc-billingo-plus'),
						'no' => __('No', 'wc-billingo-plus'),
					)
				),
			);

			//Add category options
			foreach (get_terms(array('taxonomy' => 'product_cat')) as $category) {
				$conditions['product_category']['options'][$category->term_id] = $category->name;
			}

			//Add account options
			foreach (WC_Billingo_Plus()->get_billingo_accounts() as $account_key => $account_name) {
				$conditions['account']['options'][$account_key] = $account_name.' - '.substr(esc_html($account_key), 0, 10).'...';
			}

			//Add VAT rates as a condition
			if($group == 'advanced_options') {
				$vat_ids = WC_Billingo_Plus_Helpers::get_billingo_vat_ids();
				$conditions['vat_id'] = array(
					"label" => __('VAT ID', 'wc-billingo-plus'),
					'options' => $vat_ids
				);
			}

			//Add currency options
			$currency_code_options = get_woocommerce_currencies();
			foreach ( $currency_code_options as $code => $name ) {
				$conditions['currency']['options'][ $code ] = $name . ' (' . get_woocommerce_currency_symbol( $code ) . ')';
			}

			//Apply filters
			$conditions = apply_filters('wc_billingo_plus_'.$group.'_conditions', $conditions);

			return $conditions;
		}

		public static function get_sample_row($group = 'notes', $echo = false) {
			$conditions = self::get_conditions($group);
			if ( ! $echo ) {
				ob_start();
			}
			?>
			<script type="text/html" id="wc_billingo_plus_<?php echo esc_attr( $group ); ?>_condition_sample_row">
				<li>
					<select class="condition" data-name="wc_billingo_plus_<?php echo esc_attr( $group ); ?>[X][conditions][Y][category]">
						<?php foreach ($conditions as $condition_id => $condition): ?>
							<option value="<?php echo esc_attr($condition_id); ?>"><?php echo esc_html($condition['label']); ?></option>
						<?php endforeach; ?>
					</select>
					<select class="comparison" data-name="wc_billingo_plus_<?php echo esc_attr( $group ); ?>[X][conditions][Y][comparison]">
						<option value="equal"><?php esc_html_e('Equal', 'wc-billingo-plus'); ?></option>
						<option value="not_equal"><?php esc_html_e('Not equal', 'wc-billingo-plus'); ?></option>
					</select>
					<?php foreach ($conditions as $condition_id => $condition): ?>
						<select class="value <?php if($condition_id == 'payment_method'): ?>selected<?php endif; ?>" data-condition="<?php echo esc_attr($condition_id); ?>" data-name="wc_billingo_plus_<?php echo esc_attr( $group ); ?>[X][conditions][Y][<?php echo esc_attr($condition_id); ?>]" <?php if($condition_id != 'payment_method'): ?>disabled="disabled"<?php endif; ?>>
							<?php foreach ($condition['options'] as $option_id => $option_name): ?>
								<option value="<?php echo esc_attr($option_id); ?>"><?php echo esc_html($option_name); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endforeach; ?>
					<a href="#" class="add-row"><span class="dashicons dashicons-plus-alt"></span></a>
					<a href="#" class="delete-row"><span class="dashicons dashicons-dismiss"></span></a>
				</li>
			</script>
			<?php
			if ( ! $echo ) {
				return ob_get_clean();
			}
		}

		public static function get_order_details($order, $group) {

			//Get order type
			$order_type = ($order->get_billing_company()) ? 'company' : 'individual';

			//Get billing address location
			$eu_countries = WC()->countries->get_european_union_countries('eu_vat');
			$billing_address = 'world';
			if(in_array($order->get_billing_country(), $eu_countries)) {
				$billing_address = 'eu';
			}

			//Get payment method id
			$payment_method = $order->get_payment_method();

			//Get shipping method id
			$shipping_method = '';
			$shipping_classes = array();
			$shipping_methods = $order->get_shipping_methods();
			if($shipping_methods) {
				foreach( $shipping_methods as $shipping_method_obj ){
					$shipping_method = $shipping_method_obj->get_method_id().':'.$shipping_method_obj->get_instance_id();
				}
			}

			//Get product category ids
			$product_categories = array();
			$order_items = $order->get_items();
			foreach ($order_items as $order_item) {
				if($order_item->get_product() && $order_item->get_product()->get_category_ids()) {
					$product_categories = $product_categories+$order_item->get_product()->get_category_ids();
				}
		
				if($order_item->get_product() && $order_item->get_product()->get_shipping_class()) {
					$shipping_classes[] = $order_item->get_product()->get_shipping_class();
				}

				//Fix for variations
				$product_id = $order_item->get_product_id();
				$variation_id = $order_item->get_variation_id();
				if($product_id && $variation_id) {
					$product = wc_get_product($product_id);
					$categories = $product->get_category_ids();
					$shipping_class = $product->get_shipping_class();
					if($categories) {
						$product_categories = $product_categories+$categories;
					}
					if($shipping_class) {
						$shipping_classes[] = $shipping_class;
					}
				} 

			}

			//Account
			$api_key = WC_Billingo_Plus()->get_billingo_api($order, true);
			$account = $api_key;

			//Setup parameters for conditional check
			$order_details = array(
				'payment_method' => $payment_method,
				'shipping_method' => $shipping_method,
				'type' => $order_type,
				'billing_address' => $billing_address,
				'billing_country' => $order->get_billing_country(),
				'product_categories' => $product_categories,
				'account' => $account,
				'shipping_classes' => $shipping_classes,
				'user_role' => '',
				'currency' => $order->get_currency(),
			);

			//Get order customer user role
			$user_id = $order->get_user_id();
			if($user_id) {
				$user = get_userdata($user_id);
				if($user && $user->roles) {
					$order_details['user_role'] = $user->roles[0];
				}
			}

			//Custom conditions
			return apply_filters('wc_billingo_plus_'.$group.'_conditions_values', $order_details, $order);

		}

		public static function match_conditions($items, $item_id, $order_details) {
			$item = $items[$item_id];

			//Check if the conditions match
			foreach ($item['conditions'] as $condition_id => $condition) {
				$comparison = ($condition['comparison'] == 'equal');

				switch ($condition['category']) {
					case 'product_category':
						if(in_array($condition['value'], $order_details['product_categories'])) {
							$items[$item_id]['conditions'][$condition_id]['match'] = $comparison;
						} else {
							$items[$item_id]['conditions'][$condition_id]['match'] = !$comparison;
						}
						break;
					case 'shipping_class':
						if(in_array($condition['value'], $order_details['shipping_classes'])) {
							$items[$item_id]['conditions'][$condition_id]['match'] = $comparison;
						} else {
							$items[$item_id]['conditions'][$condition_id]['match'] = !$comparison;
						}
						break;
					default:
						$category_value = isset($order_details[$condition['category']]) ? $order_details[$condition['category']] : '';
						if($condition['value'] == $category_value) {
							$items[$item_id]['conditions'][$condition_id]['match'] = $comparison;
						} else {
							$items[$item_id]['conditions'][$condition_id]['match'] = !$comparison;
						}
						break;
				}
			}

			//Count how many matches we have
			$matched = 0;
			foreach ($items[$item_id]['conditions'] as $condition) {
				if($condition['match']) $matched++;
			}

			//Check if we need to match all or just one
			$condition_is_a_match = false;
			if(!isset($item['logic'])) $item['logic'] = 'and';
			if($item['logic'] == 'and' && $matched == count($item['conditions'])) $condition_is_a_match = true;
			if($item['logic'] == 'or' && $matched > 0) $condition_is_a_match = true;

			return $condition_is_a_match;
		}

		public static function check_advanced_options($invoiceData, $order) {
			$order_details = self::get_order_details($order, 'advanced_options');

			//Check for options
			$advanced_options = get_option('wc_billingo_plus_advanced_options', array());

			//Skip if theres none
			if(empty($advanced_options)) {
				return $invoiceData;
			}

			//Check one by one
			foreach ($advanced_options as $option_id => $option) {

				//Check for entitlements
				if($option['property'] == 'entitlement') {
					$invoiceData = self::check_item_entitlements($invoiceData, $option, $order_details);
				} else {
					//Compare conditions with order details and see if we have a match
					$is_a_match = self::match_conditions($advanced_options, $option_id, $order_details);
					$value = str_replace($option['property'].'_', '', $option['value']);
					
					//If its not a match, continue to next one
					if(!$is_a_match) continue;

					//It is a match, so try to change parameters
					if($option['property'] == 'bank_account') {
						$invoiceData['bank_account_id'] = (int)$value;
					}

					if($option['property'] == 'invoice_block') {
						$invoiceData['block_id'] = (int)$value;
					}

					if($option['property'] == 'language') {
						$invoiceData['language'] = $value;
					}
				}

			}

			return $invoiceData;
		}

		public static function check_item_entitlements($invoiceData, $option, $order_details) {
			$value = str_replace($option['property'].'_', '', $option['value']);

			foreach ($invoiceData['items'] as $item_id => $invoice_item) {
				$vat_id = str_replace('%', '', $invoice_item['vat']);
				$order_details['vat_id'] = $vat_id;
				$is_a_match = self::match_conditions(array($option), 0, $order_details);

				if($is_a_match) {
					$invoiceData['items'][$item_id]['entitlement'] = $value;
				}
			}

			return $invoiceData;
		}

	}

endif;
