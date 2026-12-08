<?php defined( 'WPINC' ) || exit;

/**
 * Управление подпиской в профиле пользователя.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.4.2 (05-08-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/wordpress
 */

/**
 * Управление подпиской в профиле пользователя.
 *
 * Добавляет поле "Email-рассылка" на страницу редактирования пользователя.
 * Синхронизирует user_meta и engo_unsubscribe_list.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/wordpress
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_User_Subscription_Manager {

	/**
	 * Инициализация хуков.
	 * 
	 * @param ENGO_Loader $loader The loader object responsible for managing WordPress hooks.
	 */
	public function init_hooks( $loader ) {

		$loader->add_action( 'show_user_profile', $this, 'add_subscription_field' );
		$loader->add_action( 'edit_user_profile', $this, 'add_subscription_field' );
		$loader->add_action( 'personal_options_update', $this, 'save_subscription_field' );
		$loader->add_action( 'edit_user_profile_update', $this, 'save_subscription_field' );

	}

	/**
	 * Добавляет поле управления подпиской.
	 *
	 * @param WP_User $user
	 */
	public function add_subscription_field( $user ) {

		// Только для админов
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$status = get_user_meta( $user->ID, 'engo_unsubscribed', true );
		$is_unsubscribed = $status === 'yes';
		?>
		<h2><?php esc_html_e( 'Email Marketing', 'envelope-go' ); ?></h2>
		<table class="form-table">
			<tr>
				<th>
					<label for="engo_unsubscribe_status"><?php esc_html_e( 'Email Subscription', 'envelope-go' ); ?></label>
				</th>
				<td>
					<select name="engo_unsubscribe_status" id="engo_unsubscribe_status">
						<option value="subscribed" <?php selected( ! $is_unsubscribed ); ?>>
							<?php esc_html_e( 'Subscription confirmed', 'envelope-go' ); ?>
						</option>
						<option value="unsubscribed" <?php selected( $is_unsubscribed ); ?>>
							<?php esc_html_e( 'Subscription cancelled', 'envelope-go' ); ?>
						</option>
					</select>
					<p class="description">
						<?php esc_html_e( 'Manage user email subscription status', 'envelope-go' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php

	}

	/**
	 * Сохраняет статус подписки.
	 *
	 * @param int $user_id
	 */
	public function save_subscription_field( $user_id ) {

		// Проверка прав
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return false;
		}

		// Проверка nonce
		$sanitized_nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $sanitized_nonce, "update-user_$user_id" ) ) {
			return false;
		}

		global $wpdb;

		$email = get_userdata( $user_id )->user_email;
		$unsubscribe_table = $wpdb->prefix . 'engo_unsubscribe_list';

		$new_status = isset( $_POST['engo_unsubscribe_status'] ) ? sanitize_text_field( $_POST['engo_unsubscribe_status'] ) : 'subscribed';

		if ( $new_status === 'unsubscribed' ) {
			// Отписать
			update_user_meta( $user_id, 'engo_unsubscribed', 'yes' );
			update_user_meta( $user_id, 'engo_unsubscribed_at', current_time( 'mysql' ) );

			// Добавить в таблицу, если ещё нет
			$exists = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM %s WHERE email = %s",
				$unsubscribe_table,
				$email
			) );

			if ( ! $exists ) {
				$wpdb->insert(
					$unsubscribe_table,
					[
						'email' => $email,
						'user_id' => $user_id,
						'unsubscribed_at' => current_time( 'mysql' )
					],
					[ '%s', '%d', '%s' ]
				);
			}
		} else {
			// Подписать
			delete_user_meta( $user_id, 'engo_unsubscribed' );
			delete_user_meta( $user_id, 'engo_unsubscribed_at' );

			// Удалить из таблицы отписавшихся
			$wpdb->delete(
				$unsubscribe_table,
				[ 'email' => $email ],
				[ '%s' ]
			);
		}

		return true;

	}

}