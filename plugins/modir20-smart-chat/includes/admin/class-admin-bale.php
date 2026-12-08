<?php
/**
 * Bale messenger settings: bot token, target chat, delivery mode and tests.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Admin_Bale
 */
class Modir20_SC_Admin_Bale {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_m20sc_bale_action', array( __CLASS__, 'handle_action' ) );
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Modir20_SC_Admin::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}

		$settings   = Modir20_SC_Settings::get( 'bale' );
		$configured = Modir20_SC_Bale::is_configured();
		$webhook    = Modir20_SC_Bale::webhook_url();

		Modir20_SC_Admin::page_header(
			__( 'پیام‌رسان بله', 'modir20-smart-chat' ),
			__( 'گفتگوها را در بله دریافت کنید و با Reply پاسخ دهید.', 'modir20-smart-chat' )
		);

		echo '<div class="m20sc-status-row">';
		printf(
			'<span class="%s">%s</span>',
			Modir20_SC_Bale::is_enabled() ? 'm20sc-pill m20sc-pill--ok' : 'm20sc-pill m20sc-pill--off',
			Modir20_SC_Bale::is_enabled() ? esc_html__( 'اتصال بله فعال است', 'modir20-smart-chat' ) : esc_html__( 'اتصال بله غیرفعال است', 'modir20-smart-chat' )
		);
		printf(
			'<span class="%s">%s</span>',
			$configured ? 'm20sc-pill m20sc-pill--ok' : 'm20sc-pill m20sc-pill--warn',
			$configured ? esc_html__( 'توکن و شناسه چت تنظیم شده', 'modir20-smart-chat' ) : esc_html__( 'توکن یا شناسه چت ناقص است', 'modir20-smart-chat' )
		);
		if ( ! empty( $settings['last_poll_at'] ) ) {
			printf(
				'<span class="m20sc-pill">%s</span>',
				esc_html(
					sprintf(
						/* translators: %s: datetime. */
						__( 'آخرین بررسی: %s', 'modir20-smart-chat' ),
						Modir20_SC_Text::format_datetime( $settings['last_poll_at'] )
					)
				)
			);
		}
		echo '</div>';

		echo '<p class="m20sc-note m20sc-note--info">' . esc_html__( 'مراحل: ۱) در بله به @botfather پیام دهید و با /newbot یک ربات بسازید و توکن بگیرید. ۲) توکن را اینجا ذخیره کنید. ۳) به ربات /start بدهید و دکمه «دریافت شناسه چت» را بزنید. ۴) اتصال را فعال و «ارسال پیام تست» را امتحان کنید.', 'modir20-smart-chat' ) . '</p>';

		$health = Modir20_SC_Bale::health();
		$status = Modir20_SC_Bale::health_status();

		echo '<div class="m20sc-status-row">';

		$status_labels = array(
			'ok'    => array( 'm20sc-pill m20sc-pill--ok', __( 'اتصال سالم است', 'modir20-smart-chat' ) ),
			'stale' => array( 'm20sc-pill m20sc-pill--warn', __( 'اتصال اخیراً برقرار نشده', 'modir20-smart-chat' ) ),
			'down'  => array( 'm20sc-pill m20sc-pill--error', __( 'اتصال قطع است', 'modir20-smart-chat' ) ),
			'off'   => array( 'm20sc-pill m20sc-pill--off', __( 'غیرفعال', 'modir20-smart-chat' ) ),
		);

		if ( isset( $status_labels[ $status ] ) ) {
			printf(
				'<span class="%1$s">%2$s</span>',
				esc_attr( $status_labels[ $status ][0] ),
				esc_html( $status_labels[ $status ][1] )
			);
		}

		printf(
			'<span class="m20sc-pill">%s</span>',
			Modir20_SC_Bale::mode() === 'webhook'
				? esc_html__( 'حالت: Webhook (فوری)', 'modir20-smart-chat' )
				: esc_html__( 'حالت: WP-Cron هر دقیقه', 'modir20-smart-chat' )
		);

		if ( ! empty( $health['last_ok_at'] ) ) {
			printf(
				'<span class="m20sc-pill">%s</span>',
				esc_html(
					sprintf(
						/* translators: %s: relative time. */
						__( 'آخرین ارتباط موفق: %s', 'modir20-smart-chat' ),
						Modir20_SC_Text::time_ago( gmdate( 'Y-m-d H:i:s', (int) $health['last_ok_at'] ) )
					)
				)
			);
		}

		if ( (int) $health['fails'] > 0 ) {
			printf(
				'<span class="m20sc-pill m20sc-pill--warn">%s</span>',
				esc_html(
					sprintf(
						/* translators: %d: failure count. */
						__( '%d خطای پیاپی', 'modir20-smart-chat' ),
						(int) $health['fails']
					)
				)
			);
		}

		$notice = get_transient( 'm20sc_bale_notice' );
		if ( is_string( $notice ) && '' !== $notice ) {
			echo '</div>';
			echo '<p class="m20sc-note m20sc-note--warn">' . esc_html( $notice ) . '</p>';
			echo '<div class="m20sc-status-row">';
		}

		if ( ! empty( $health['last_error'] ) ) {
			printf(
				'<span class="m20sc-pill m20sc-pill--error">%s</span>',
				esc_html( Modir20_SC_Text::truncate( (string) $health['last_error'], 140 ) )
			);
		}

		echo '</div>';

		if ( ! empty( $health['last_error'] ) && ! empty( $health['last_error_at'] ) ) {
			printf(
				'<p class="m20sc-note m20sc-note--error">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: relative time, 2: error text. */
						__( 'خطای آخر (%1$s): %2$s', 'modir20-smart-chat' ),
						Modir20_SC_Text::time_ago( gmdate( 'Y-m-d H:i:s', (int) $health['last_error_at'] ) ),
						$health['last_error']
					)
				)
			);
		}

		Modir20_SC_Admin::form_open( 'bale' );

		Modir20_SC_Admin::card_open( __( 'اتصال', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[enabled]',
			$settings['enabled'],
			array(
				'label'       => __( 'ارسال گفتگوها به بله فعال باشد', 'modir20-smart-chat' ),
				'description' => __( 'با خاموش‌کردن این گزینه، هیچ پیامی به بله ارسال نمی‌شود.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'password',
			'm20sc_bale_token',
			'',
			array(
				'label'       => __( 'توکن ربات بله', 'modir20-smart-chat' ),
				'placeholder' => '' !== (string) $settings['token_last4'] ? '••••' . (string) $settings['token_last4'] : '123456789:AA…',
				'dir'         => 'ltr',
				'attr'        => 'autocomplete="new-password" spellcheck="false"',
				'description' => __( 'فقط برای تغییر مقدار پر کنید؛ در غیر این صورت خالی بگذارید. توکن پیش از ذخیره با خود بله بررسی می‌شود و رمزنگاری‌شده نگهداری می‌شود.', 'modir20-smart-chat' ),
			)
		);

		if ( '' !== (string) $settings['token_last4'] ) {
			printf(
				'<label class="m20sc-check"><input type="checkbox" name="m20sc_bale_remove_token" value="1"><span>%s</span></label>',
				esc_html__( 'حذف توکن ذخیره‌شده', 'modir20-smart-chat' )
			);
		}

		Modir20_SC_Admin::field(
			'text',
			'settings[chat_id]',
			$settings['chat_id'],
			array(
				'label'       => __( 'شناسه چت مقصد', 'modir20-smart-chat' ),
				'placeholder' => '-1001234567890',
				'dir'         => 'ltr',
				'description' => __( 'شناسه گروه یا چت خصوصی. با دکمه «دریافت شناسه چت» خودکار پر می‌شود.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[allowed_users]',
			$settings['allowed_users'],
			array(
				'label'       => __( 'کاربران مجاز به پاسخ (اختیاری)', 'modir20-smart-chat' ),
				'placeholder' => '123456789, 987654321',
				'dir'         => 'ltr',
				'description' => __( 'شناسه کاربری بله، با کاما. خالی بماند = همه اعضای آن چت می‌توانند پاسخ دهند.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'select',
			'settings[mode]',
			$settings['mode'],
			array(
				'label'       => __( 'روش دریافت پاسخ‌ها', 'modir20-smart-chat' ),
				'options'     => array(
					'cron'    => __( 'WP-Cron هر دقیقه (بدون نیاز به دسترسی ورودی)', 'modir20-smart-chat' ),
					'webhook' => __( 'Webhook (فوری، نیازمند HTTPS عمومی)', 'modir20-smart-chat' ),
				),
				'description' => __( 'حالت کرون ساده‌تر است و پاسخ‌ها با حدود یک دقیقه تأخیر ثبت می‌شوند. حالت Webhook فوری است اما سایت باید از اینترنت در دسترس باشد.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'چه چیزی ارسال شود', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[notify_new]',
			$settings['notify_new'],
			array(
				'label' => __( 'ارسال پیام برای هر گفتگوی جدید', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[notify_every]',
			$settings['notify_every'],
			array(
				'label'       => __( 'ارسال پیام برای هر پیام جدید بازدیدکننده', 'modir20-smart-chat' ),
				'description' => __( 'اگر خاموش باشد، فقط شروع گفتگوها اطلاع داده می‌شود.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'm20sc_bale_webhook',
			$webhook,
			array(
				'label'       => __( 'آدرس Webhook این سایت', 'modir20-smart-chat' ),
				'dir'         => 'ltr',
				'disabled'    => true,
				'description' => __( 'این آدرس را دستی تغییر ندهید؛ با دکمه «تنظیم Webhook» در بله ثبت می‌شود.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::form_submit();

		Modir20_SC_Admin::card_open( __( 'ابزارها', 'modir20-smart-chat' ), __( 'پس از ذخیره توکن از این دکمه‌ها استفاده کنید.', 'modir20-smart-chat' ) );

		echo '<div class="m20sc-actions">';

		foreach ( array(
			'discover'  => __( 'دریافت شناسه چت', 'modir20-smart-chat' ),
			'test'      => __( 'ارسال پیام تست', 'modir20-smart-chat' ),
			'webhook'   => __( 'تنظیم Webhook', 'modir20-smart-chat' ),
			'unwebhook' => __( 'حذف Webhook', 'modir20-smart-chat' ),
		) as $do => $label ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="m20sc-action-form">';
			echo '<input type="hidden" name="action" value="m20sc_bale_action">';
			echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
			wp_nonce_field( 'm20sc_bale_action' );
			echo '<button type="submit" class="button">' . esc_html( $label ) . '</button>';
			echo '</form>';
		}

		echo '</div>';

		echo '<p class="m20sc-help">' . esc_html__( 'برای پاسخ به بازدیدکننده، در بله روی پیام ارسال‌شده Reply بزنید یا بنویسید: /reply شناسه متن', 'modir20-smart-chat' ) . '</p>';

		Modir20_SC_Admin::card_close();
	}

	/**
	 * Handle discover / test / webhook actions.
	 *
	 * @return void
	 */
	public static function handle_action() {
		if ( ! current_user_can( Modir20_SC_Admin::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}

		check_admin_referer( 'm20sc_bale_action' );

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

		switch ( $do ) {
			case 'discover':
				$updates = Modir20_SC_Bale::get_updates_safe( 0, 0 );

				if ( is_wp_error( $updates ) ) {
					Modir20_SC_Admin::flash( $updates->get_error_message(), 'error' );
					break;
				}

				Modir20_SC_Bale::record_ok( 'discover' );

				$chat_id = '';
				$max     = 0;

				foreach ( (array) $updates as $update ) {
					if ( isset( $update['update_id'] ) ) {
						$max = max( $max, (int) $update['update_id'] + 1 );
					}
					if ( isset( $update['message']['chat']['id'] ) ) {
						$chat_id = (string) $update['message']['chat']['id'];
					}
				}

				if ( '' === $chat_id ) {
					Modir20_SC_Admin::flash( __( 'چتی پیدا نشد. به ربات در بله /start بدهید و دوباره تلاش کنید.', 'modir20-smart-chat' ), 'error' );
					break;
				}

				Modir20_SC_Settings::set( 'bale', 'chat_id', $chat_id );
				Modir20_SC_Settings::set( 'bale', 'poll_offset', $max );
				Modir20_SC_Admin::flash(
					sprintf(
						/* translators: %s: chat id. */
						__( 'شناسه چت ذخیره شد: %s', 'modir20-smart-chat' ),
						$chat_id
					)
				);
				break;

			case 'test':
				$result = Modir20_SC_Bale::send_message(
					"✅ اتصال Modir20 Smart Chat برقرار است.\n" . home_url( '/' )
				);

				if ( is_wp_error( $result ) ) {
					Modir20_SC_Admin::flash( $result->get_error_message(), 'error' );
				} else {
					Modir20_SC_Bale::record_ok( 'test' );
					Modir20_SC_Admin::flash( __( 'پیام تست ارسال شد؛ بله را بررسی کنید.', 'modir20-smart-chat' ) );
				}
				break;

			case 'webhook':
				$url = Modir20_SC_Bale::webhook_url();

				if ( '' === $url ) {
					Modir20_SC_Admin::flash( __( 'آدرس Webhook ساخته نشد؛ تنظیمات را یک‌بار ذخیره کنید.', 'modir20-smart-chat' ), 'error' );
					break;
				}

				$result = Modir20_SC_Bale::set_webhook( $url );

				if ( is_wp_error( $result ) ) {
					Modir20_SC_Admin::flash( $result->get_error_message(), 'error' );
				} else {
					Modir20_SC_Settings::set( 'bale', 'mode', 'webhook' );
					Modir20_SC_Admin::flash( __( 'Webhook در بله ثبت شد.', 'modir20-smart-chat' ) );
				}
				break;

			case 'unwebhook':
				$result = Modir20_SC_Bale::delete_webhook();

				if ( is_wp_error( $result ) ) {
					Modir20_SC_Admin::flash( $result->get_error_message(), 'error' );
				} else {
					Modir20_SC_Settings::set( 'bale', 'mode', 'cron' );
					Modir20_SC_Admin::flash( __( 'Webhook حذف شد؛ حالت کرون فعال است.', 'modir20-smart-chat' ) );
				}
				break;

			default:
				Modir20_SC_Admin::flash( __( 'درخواست نامعتبر است.', 'modir20-smart-chat' ), 'error' );
		}

		Modir20_SC_Bale::sync_mode();
		Modir20_SC_Admin::redirect( 'm20sc-bale' );
	}
}
