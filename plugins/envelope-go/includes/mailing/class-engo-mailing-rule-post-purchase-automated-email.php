<?php defined( 'WPINC' ) || exit;

/**
 * Отправляет письма в цикле.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.0 (01-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Отправляет письма в цикле.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailing_Rule_Post_Purchase_Automated_Email {

	use ENGO_T_Skip_Reasons;

	/**
	 * Mailing ID.
	 * 
	 * @access private
	 * @var string
	 */
	private $mailing_id; // или public, если нужно

	/**
	 * Constructor.
	 *
	 * @param string $mailing_id Mailing ID.
	 */
	public function __construct( string $mailing_id ) {

		$this->mailing_id = $mailing_id;

	}

	/**
	 * Запускает отправку писем в цикле.
	 * 
	 * @return bool
	 */
	public function run() {

		// Разбираем trigger_value один раз, чтобы запрос и проверка работали с одинаковым массивом
		$trigger_value = ENGO_Options::settings_get(
			'engo_trigger_value',
			'',
			$this->get_mailing_id(),
			'engo'
		);
		$product_ids = array_filter( array_map( 'absint', explode( ',', $trigger_value ) ) );
		if ( empty( $product_ids ) ) {
			return false;
		}

		// Настройки suppression
		$skip_if_purchased = ENGO_Options::settings_get(
			'engo_skip_if_purchased',
			'yes',
			$this->get_mailing_id(),
			'engo'
		);
		$skip_period_days = absint( ENGO_Options::settings_get(
			'engo_skip_period_days',
			'365',
			$this->get_mailing_id(),
			'engo'
		) );


		$email_delay = ENGO_Options::settings_get(
			'engo_email_delay',
			'350',
			$this->get_mailing_id(),
			'engo'
		);
		$email_delay_value = sprintf( '-%s days', $email_delay );
		// Дата: $email_delay_value дней назад
		$target_date = gmdate( 'Y-m-d', strtotime( $email_delay_value ) );

		// Ищем заказы
		$orders = $this->get_qualifying_orders_from_date( $target_date, $product_ids );

		$email_template_id = ENGO_Options::settings_get(
			'engo_email_template',
			-1,
			$this->get_mailing_id(),
			'engo'
		);

		$emails_sent = 0;
		foreach ( $orders as $order ) {
			// Сначала проверяем suppression: не купил ли клиент триггерный товар после этого заказа
			if ( 'yes' === $skip_if_purchased && $skip_period_days > 0
				&& $this->has_recent_purchase( $order, $product_ids, $skip_period_days ) ) {
				$this->set_skip_reasons_arr( sprintf(
					'Mailing ID #%1$s; SKIP: %2$s; user ID %3$s; %4$s: #%5$s',
					$this->get_mailing_id(),
					__( 'Skipped, the product was purchased recently', 'envelope-go' ),
					$order->get_user_id(),
					__( 'Order', 'envelope-go' ),
					$order->get_id()
				) );
				continue;
			}

			$user_id = $order->get_user_id();
			$sent_result = ENGO_Mailer::send_to_user( [
				'user_id' => $user_id,
				'mailing_id' => $this->get_mailing_id(),
				'email_template_id' => $email_template_id
			] );
			if ( true === $sent_result ) {
				$emails_sent++;
			} else {
				$this->set_skip_reasons_arr(
					sprintf(
						'Mailing ID #%1$s; ERROR: %2$s ID %3$s, %4$s: %5$s',
						$this->get_mailing_id(),
						__( 'Failed to send to user', 'envelope-go' ),
						$user_id,
						__( 'Reason', 'envelope-go' ),
						$sent_result
					)
				);
				ENGO_Error_Log::record( sprintf(
					'Mailing ID #%1$s; ERROR: %2$s ID %3$s; %4$s: %5$s; %6$s: %7$s; %8$s: %9$s',
					$this->get_mailing_id(),
					__( 'Failed to send to user', 'envelope-go' ),
					$user_id,
					__( 'Reason', 'envelope-go' ),
					$sent_result,
					__( 'File', 'envelope-go' ),
					'class-engo-mailing-rule-post-purchase-automated-email.php',
					__( 'Line', 'envelope-go' ),
					__LINE__
				) );
			}
		}

		$date_mailing_start = ENGO_Options::settings_get(
			'engo_date_mailing_start',
			'-',
			$this->get_mailing_id(),
			'engo'
		);
		if ( $date_mailing_start == '-' ) {
			$date_mailing_start = current_time( 'Y-m-d H:i' );
			ENGO_Options::settings_update(
				'engo_date_mailing_start',
				$date_mailing_start,
				'no',
				$this->get_mailing_id(),
				'engo'
			);
		}

		if ( $emails_sent > 0 ) {
			$date_mailing_end = current_time( 'Y-m-d H:i' );
			ENGO_Options::settings_update(
				'engo_date_mailing_end',
				$date_mailing_end,
				'no',
				$this->get_mailing_id(),
				'engo'
			);
		}

		return false;

	}

	/**
	 * Ищет заказы за дату с нужными товарами.
	 *
	 * @param string $date        `Y-m-d`.
	 * @param array  $product_ids Массив ID товаров (int), разобранный в run().
	 * 
	 * @return array<WC_Order> Массив заказов.
	 */
	private function get_qualifying_orders_from_date( $date, array $product_ids ) {

		if ( empty( $product_ids ) ) {
			return [];
		}

		$start = $date . ' 00:00:00';
		$end = $date . ' 23:59:59';

		$order_ids = wc_get_orders( [
			'date_created' => "$start...$end",
			'status' => [ 'wc-completed', 'wc-processing' ],
			'limit' => -1,
			'return' => 'ids'
		] );

		$qualifying_arr = [];

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			foreach ( $order->get_items() as $item ) {
				/** @var WC_Order_Item_Product $item */
				// проверяем и родительский товар, и вариацию
				$ids = array_filter( [
					$item->get_product_id(),
					$item->get_variation_id()
				] );
				if ( array_intersect( $ids, $product_ids ) ) {
					$qualifying_arr[] = $order;
					break;
				}
			}
		}

		return $qualifying_arr;

	}

	/**
	 * Проверяет, покупал ли клиент триггерные товары в период подавления.
	 *
	 * @param WC_Order $order       Триггерный заказ.
	 * @param array    $product_ids ID товаров.
	 * @param int      $period_days Период подавления в днях (от момента отправки).
	 * 
	 * @return bool
	 */
	private function has_recent_purchase( WC_Order $order, array $product_ids, int $period_days ) {

		// Ищем по user_id, а для гостевых заказов — по billing_email
		$user_id = $order->get_user_id();
		$billing_email = $order->get_billing_email();
		if ( $user_id > 0 ) {
			$customer_args = [ 'customer' => $user_id ];
		} elseif ( ! empty( $billing_email ) ) {
			$customer_args = [ 'billing_email' => $billing_email ];
		} else {
			return false; // ни пользователя, ни email — проверить нечем
		}

		$created = $order->get_date_created();
		if ( null === $created ) {
			return false;
		}

		// Покупка считается «свежей», если она:
		// — позже триггерного заказа (иначе это сам триггер);
		// — не старше $period_days от момента отправки.
		$cutoff = max(
			$created->getTimestamp(),
			time() - $period_days * DAY_IN_SECONDS
		);

		$order_ids = wc_get_orders( array_merge( $customer_args, [
			'status' => [ 'wc-completed', 'wc-processing' ],
			'date_created' => '>' . $cutoff,
			'limit' => -1,
			'return' => 'ids',
			'orderby' => 'date',
			'order' => 'DESC'
		] ) );

		foreach ( $order_ids as $order_id ) {
			$check_order = wc_get_order( $order_id );
			foreach ( $check_order->get_items() as $item ) {
				/** @var WC_Order_Item_Product $item */
				// проверяем и родительский товар, и вариацию
				$ids = array_filter( [
					$item->get_product_id(),
					$item->get_variation_id()
				] );
				if ( array_intersect( $ids, $product_ids ) ) {
					return true;
				}
			}
		}

		return false;

	}

	/**
	 * Get mailing ID.
	 * 
	 * @return string
	 */
	public function get_mailing_id() {
		return $this->mailing_id;
	}

}
