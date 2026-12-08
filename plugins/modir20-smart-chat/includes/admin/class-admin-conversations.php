<?php
/**
 * Conversation management: list, filters, thread, reply and status.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Admin_Conversations
 */
class Modir20_SC_Admin_Conversations {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_m20sc_conversation_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_m20sc_cleanup_conversations', array( __CLASS__, 'handle_cleanup' ) );
	}

	/**
	 * Render list or single conversation.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Modir20_SC_Admin::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}

		$view = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $view > 0 ) {
			self::render_single( $view );
			return;
		}

		self::render_list();
	}

	/**
	 * Conversation list with filters and pagination.
	 *
	 * @return void
	 */
	private static function render_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
		$date_to   = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$result = Modir20_SC_DB::list_conversations(
			array(
				'status'    => $status,
				'search'    => $search,
				'date_from' => $date_from,
				'date_to'   => $date_to,
				'page'      => $paged,
				'per_page'  => 20,
			)
		);

		Modir20_SC_Admin::page_header(
			__( 'گفتگوها', 'modir20-smart-chat' ),
			sprintf(
				/* translators: %s: number of conversations. */
				__( '%s گفتگو ثبت شده است.', 'modir20-smart-chat' ),
				number_format_i18n( $result['total'] )
			)
		);

		$base_args = array(
			'page'      => 'm20sc-conversations',
			'status'    => $status,
			's'         => $search,
			'date_from' => $date_from,
			'date_to'   => $date_to,
		);
		?>
		<form method="get" class="m20sc-filters">
			<input type="hidden" name="page" value="m20sc-conversations">
			<label>
				<span><?php esc_html_e( 'جستجو', 'modir20-smart-chat' ); ?></span>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'نام، ایمیل، تلفن یا متن پیام…', 'modir20-smart-chat' ); ?>">
			</label>
			<label>
				<span><?php esc_html_e( 'وضعیت', 'modir20-smart-chat' ); ?></span>
				<select name="status">
					<option value=""><?php esc_html_e( 'همه', 'modir20-smart-chat' ); ?></option>
					<option value="open" <?php selected( $status, 'open' ); ?>><?php esc_html_e( 'باز', 'modir20-smart-chat' ); ?></option>
					<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'در انتظار پاسخ', 'modir20-smart-chat' ); ?></option>
					<option value="resolved" <?php selected( $status, 'resolved' ); ?>><?php esc_html_e( 'حل‌شده', 'modir20-smart-chat' ); ?></option>
					<option value="closed" <?php selected( $status, 'closed' ); ?>><?php esc_html_e( 'بسته', 'modir20-smart-chat' ); ?></option>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'از تاریخ', 'modir20-smart-chat' ); ?></span>
				<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>">
			</label>
			<label>
				<span><?php esc_html_e( 'تا تاریخ', 'modir20-smart-chat' ); ?></span>
				<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>">
			</label>
			<div class="m20sc-filters__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'اعمال فیلتر', 'modir20-smart-chat' ); ?></button>
				<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'm20sc-conversations' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'حذف فیلترها', 'modir20-smart-chat' ); ?></a>
			</div>
		</form>
		<?php

		Modir20_SC_Admin::cleanup_form();

		if ( empty( $result['items'] ) ) {
			echo '<div class="m20sc-card"><p class="m20sc-empty">' . esc_html__( 'گفتگویی با این فیلترها پیدا نشد.', 'modir20-smart-chat' ) . '</p></div>';
			return;
		}

		echo '<div class="m20sc-card m20sc-card--table">';
		echo '<table class="m20sc-table">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'شناسه', 'modir20-smart-chat' ) . '</th>';
		echo '<th>' . esc_html__( 'بازدیدکننده', 'modir20-smart-chat' ) . '</th>';
		echo '<th>' . esc_html__( 'وضعیت', 'modir20-smart-chat' ) . '</th>';
		echo '<th>' . esc_html__( 'پیام‌ها', 'modir20-smart-chat' ) . '</th>';
		echo '<th>' . esc_html__( 'آخرین فعالیت', 'modir20-smart-chat' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $result['items'] as $conversation ) {
			$view_url = add_query_arg(
				array(
					'page' => 'm20sc-conversations',
					'view' => (int) $conversation->id,
				),
				admin_url( 'admin.php' )
			);

			$unread = (int) $conversation->unread_admin;

			echo '<tr' . ( $unread > 0 ? ' class="is-unread"' : '' ) . '>';
			echo '<td class="m20sc-mono">#' . esc_html( strtoupper( substr( $conversation->public_id, 0, 8 ) ) ) . '</td>';

			echo '<td><a href="' . esc_url( $view_url ) . '" class="m20sc-visitor">' . esc_html( Modir20_SC_Admin_Dashboard::visitor_label( $conversation ) ) . '</a>';
			if ( ! empty( $conversation->visitor_name ) && ( ! isset( $conversation->visitor_family ) || $conversation->visitor_family !== $conversation->visitor_name ) ) {
				echo '<span class="m20sc-sub">' . esc_html( $conversation->visitor_name ) . '</span>';
			}
			if ( '' !== $conversation->visitor_email ) {
				echo '<span class="m20sc-sub" dir="ltr">' . esc_html( $conversation->visitor_email ) . '</span>';
			}
			if ( '' !== $conversation->visitor_phone ) {
				echo '<span class="m20sc-sub" dir="ltr">' . esc_html( $conversation->visitor_phone ) . '</span>';
			}
			echo '</td>';

			echo '<td>' . Modir20_SC_Admin::status_badge( $conversation->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$rating = isset( $conversation->rating ) ? (int) $conversation->rating : 0;
			if ( $rating > 0 ) {
				echo ' <span class="m20sc-rating" dir="ltr" title="' . esc_attr__( 'امتیاز بازدیدکننده', 'modir20-smart-chat' ) . '">★ ' . esc_html( number_format_i18n( $rating ) ) . '</span>';
			}
			if ( $unread > 0 ) {
				echo ' <span class="m20sc-unread">' . esc_html( (string) $unread ) . '</span>';
			}
			echo '</td>';

			echo '<td>' . esc_html( number_format_i18n( (int) $conversation->message_count ) ) . '</td>';
			echo '<td>' . esc_html( Modir20_SC_Text::time_ago( $conversation->last_message_at ? $conversation->last_message_at : $conversation->created_at ) ) . '</td>';
			echo '<td><a class="button button-small" href="' . esc_url( $view_url ) . '">' . esc_html__( 'باز کردن', 'modir20-smart-chat' ) . '</a></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</div>';

		if ( $result['pages'] > 1 ) {
			$links = paginate_links(
				array(
					'base'      => add_query_arg( $base_args, admin_url( 'admin.php' ) ) . '%_%',
					'format'    => '&paged=%#%',
					'current'   => $paged,
					'total'     => $result['pages'],
					'type'      => 'array',
					'prev_text' => '‹',
					'next_text' => '›',
				)
			);

			if ( is_array( $links ) ) {
				echo '<nav class="m20sc-pagination" aria-label="' . esc_attr__( 'صفحه‌بندی گفتگوها', 'modir20-smart-chat' ) . '">';
				foreach ( $links as $link ) {
					echo wp_kses_post( $link );
				}
				echo '</nav>';
			}
		}
	}

	/**
	 * Single conversation thread + actions.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return void
	 */
	private static function render_single( $conversation_id ) {
		$conversation = Modir20_SC_DB::get_conversation( $conversation_id );

		if ( ! $conversation ) {
			echo '<div class="m20sc-card"><p class="m20sc-empty">' . esc_html__( 'گفتگو یافت نشد.', 'modir20-smart-chat' ) . '</p></div>';
			return;
		}

		Modir20_SC_DB::mark_read( (int) $conversation->id, true );

		$messages = Modir20_SC_DB::get_messages(
			(int) $conversation->id,
			array(
				'limit' => 200,
				'order' => 'ASC',
			)
		);

		$back_url = add_query_arg( array( 'page' => 'm20sc-conversations' ), admin_url( 'admin.php' ) );
		$last_id  = 0;
		foreach ( $messages as $message ) {
			$last_id = max( $last_id, (int) $message->id );
		}

		echo '<p class="m20sc-breadcrumb"><a href="' . esc_url( $back_url ) . '">← ' . esc_html__( 'بازگشت به فهرست گفتگوها', 'modir20-smart-chat' ) . '</a></p>';

		Modir20_SC_Admin::page_header(
			sprintf(
				/* translators: %s: conversation reference. */
				__( 'گفتگو %s', 'modir20-smart-chat' ),
				'#' . strtoupper( substr( $conversation->public_id, 0, 8 ) )
			),
			sprintf(
				/* translators: %s: created datetime. */
				__( 'شروع: %s', 'modir20-smart-chat' ),
				Modir20_SC_Text::format_datetime( $conversation->created_at )
			)
		);

		echo '<div class="m20sc-conversation">';

		echo '<div class="m20sc-conversation__main">';
		echo '<div class="m20sc-thread" id="m20sc-thread" data-conversation="' . esc_attr( (int) $conversation->id ) . '" data-after="' . esc_attr( (string) $last_id ) . '">';

		if ( empty( $messages ) ) {
			echo '<p class="m20sc-empty">' . esc_html__( 'پیامی در این گفتگو نیست.', 'modir20-smart-chat' ) . '</p>';
		}

		foreach ( $messages as $message ) {
			$class = 'm20sc-msg m20sc-msg--' . sanitize_html_class( $message->sender );

			echo '<div class="' . esc_attr( $class ) . '" data-mid="' . esc_attr( (int) $message->id ) . '">';
			echo '<div class="m20sc-msg__meta">';
			echo '<span class="m20sc-msg__who">' . esc_html( self::sender_label( $message->sender ) ) . '</span>';
			echo '<span class="m20sc-msg__time">' . esc_html( Modir20_SC_Text::format_datetime( $message->created_at ) ) . '</span>';
			echo '</div>';
			echo '<div class="m20sc-msg__body">' . nl2br( esc_html( $message->content ) ) . '</div>';
			echo '</div>';
		}

		echo '</div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="m20sc-reply" id="m20sc-admin-reply" data-conversation="' . esc_attr( (int) $conversation->id ) . '">';
		echo '<input type="hidden" name="action" value="m20sc_conversation_action">';
		echo '<input type="hidden" name="conversation_id" value="' . esc_attr( (int) $conversation->id ) . '">';
		echo '<input type="hidden" name="do" value="reply">';
		wp_nonce_field( 'm20sc_conversation_' . (int) $conversation->id );
		echo '<label class="m20sc-label" for="m20sc-reply-text">' . esc_html__( 'پاسخ کارشناس', 'modir20-smart-chat' ) . '</label>';
		echo '<textarea id="m20sc-reply-text" name="message" rows="4" required placeholder="' . esc_attr__( 'پاسخ خود را بنویسید…', 'modir20-smart-chat' ) . '"></textarea>';
		echo '<div class="m20sc-reply__footer">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'ارسال پاسخ', 'modir20-smart-chat' ) . '</button>';
		echo '</div>';
		echo '<p class="m20sc-help">' . esc_html__( 'پاسخ شما بلافاصله در ویجت بازدیدکننده نمایش داده می‌شود.', 'modir20-smart-chat' ) . '</p>';
		echo '</form>';

		echo '</div>';

		echo '<aside class="m20sc-conversation__side">';

		Modir20_SC_Admin::card_open( __( 'بازدیدکننده', 'modir20-smart-chat' ) );
		echo '<dl class="m20sc-defs">';
		echo '<dt>' . esc_html__( 'نام', 'modir20-smart-chat' ) . '</dt><dd>' . esc_html( '' !== $conversation->visitor_name ? $conversation->visitor_name : '—' ) . '</dd>';
		echo '<dt>' . esc_html__( 'نام خانوادگی', 'modir20-smart-chat' ) . '</dt><dd>' . esc_html( isset( $conversation->visitor_family ) && '' !== (string) $conversation->visitor_family ? $conversation->visitor_family : '—' ) . '</dd>';
		echo '<dt>' . esc_html__( 'ایمیل', 'modir20-smart-chat' ) . '</dt><dd dir="ltr">' . esc_html( '' !== $conversation->visitor_email ? $conversation->visitor_email : '—' ) . '</dd>';
		echo '<dt>' . esc_html__( 'تلفن', 'modir20-smart-chat' ) . '</dt><dd dir="ltr">' . esc_html( '' !== $conversation->visitor_phone ? $conversation->visitor_phone : '—' ) . '</dd>';
		echo '<dt>' . esc_html__( 'صفحه مبدأ', 'modir20-smart-chat' ) . '</dt><dd>';
		if ( '' !== $conversation->source_url && filter_var( $conversation->source_url, FILTER_VALIDATE_URL ) ) {
			echo '<a href="' . esc_url( $conversation->source_url ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( Modir20_SC_Text::truncate( $conversation->source_url, 60 ) ) . '</a>';
		} else {
			echo '—';
		}
		echo '</dd>';
		echo '<dt>' . esc_html__( 'زبان', 'modir20-smart-chat' ) . '</dt><dd>' . esc_html( 'en' === $conversation->locale ? 'English' : 'فارسی' ) . '</dd>';
		echo '<dt>' . esc_html__( 'مرورگر', 'modir20-smart-chat' ) . '</dt><dd class="m20sc-sub">' . esc_html( '' !== $conversation->user_agent ? Modir20_SC_Text::truncate( $conversation->user_agent, 70 ) : '—' ) . '</dd>';
		echo '</dl>';
		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'مدیریت گفتگو', 'modir20-smart-chat' ) );

		echo '<p class="m20sc-inline-badges">' . Modir20_SC_Admin::status_badge( $conversation->status ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$rating = isset( $conversation->rating ) ? (int) $conversation->rating : 0;
		if ( $rating > 0 ) {
			echo '<p class="m20sc-rating-row">' . esc_html( sprintf(
				/* translators: %s: rating value. */
				__( 'امتیاز بازدیدکننده: %s از ۵', 'modir20-smart-chat' ),
				number_format_i18n( $rating )
			) ) . '</p>';

			if ( isset( $conversation->rating_note ) && '' !== (string) $conversation->rating_note ) {
				echo '<p class="m20sc-sub">' . esc_html( $conversation->rating_note ) . '</p>';
			}
		}

		echo '<div class="m20sc-actions">';

		foreach ( array(
			'open'     => __( 'باز', 'modir20-smart-chat' ),
			'pending'  => __( 'در انتظار پاسخ', 'modir20-smart-chat' ),
			'resolved' => __( 'حل شد', 'modir20-smart-chat' ),
			'closed'   => __( 'بستن', 'modir20-smart-chat' ),
		) as $status_key => $status_label ) {
			echo self::action_form( $conversation, 'status_' . $status_key, $status_label, $status_key, $status_key === $conversation->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo '</div>';

		echo '<div class="m20sc-actions m20sc-actions--stack">';
		echo self::action_form( $conversation, 'delete', __( 'حذف کامل گفتگو', 'modir20-smart-chat' ), '', false, 'button-link-delete', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';

		Modir20_SC_Admin::card_close();

		echo '</aside>';
		echo '</div>';
	}

	/**
	 * One small action form (nonce protected).
	 *
	 * @param object $conversation Conversation row.
	 * @param string $do           Action key.
	 * @param string $label        Button label.
	 * @param string $status       Optional status value.
	 * @param bool   $disabled     Disabled state.
	 * @param string $class        Extra button class.
	 * @param bool   $confirm      Ask for confirmation.
	 * @return string
	 */
	private static function action_form( $conversation, $do, $label, $status = '', $disabled = false, $class = 'button', $confirm = false ) {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="m20sc-action-form">';
		$html .= '<input type="hidden" name="action" value="m20sc_conversation_action">';
		$html .= '<input type="hidden" name="conversation_id" value="' . esc_attr( (int) $conversation->id ) . '">';
		$html .= '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';

		if ( '' !== $status ) {
			$html .= '<input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		}

		$html .= wp_nonce_field( 'm20sc_conversation_' . (int) $conversation->id, '_wpnonce', true, false );
		$html .= sprintf(
			'<button type="submit" class="%1$s"%2$s%3$s>%4$s</button>',
			esc_attr( $class ),
			$disabled ? ' disabled' : '',
			$confirm ? ' data-m20sc-confirm="1"' : '',
			esc_html( $label )
		);
		$html .= '</form>';

		return $html;
	}

	/**
	 * Human label for a message sender.
	 *
	 * @param string $sender visitor|admin|system.
	 * @return string
	 */
	private static function sender_label( $sender ) {
		switch ( $sender ) {
			case 'visitor':
				return __( 'بازدیدکننده', 'modir20-smart-chat' );
			case 'admin':
				return __( 'کارشناس پشتیبانی', 'modir20-smart-chat' );
			default:
				return __( 'سیستم', 'modir20-smart-chat' );
		}
	}

	/**
	 * Scoped cleanup: delete old conversations after the admin confirms.
	 *
	 * @return void
	 */
	public static function handle_cleanup() {
		if ( ! current_user_can( Modir20_SC_Admin::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}

		check_admin_referer( 'm20sc_cleanup_conversations' );

		$days          = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$only_resolved = ! empty( $_POST['only_resolved'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$wipe_all      = ! empty( $_POST['wipe_all'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$confirmed     = ! empty( $_POST['confirm_delete'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$word          = isset( $_POST['confirm_word'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['confirm_word'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $confirmed ) {
			Modir20_SC_Admin::flash( __( 'پاک‌سازی انجام نشد؛ کادر تأیید «می‌دانم این حذف قابل بازگشت نیست» را تیک بزنید.', 'modir20-smart-chat' ), 'error' );
			Modir20_SC_Admin::redirect( 'm20sc-conversations' );
		}

		if ( $wipe_all ) {
			// A full wipe ignores the date range, so it needs the typed word.
			if ( 'حذف' !== $word ) {
				Modir20_SC_Admin::flash( __( 'برای پاک‌سازی همهٔ گفتگوها باید کلمهٔ «حذف» را در کادر تأیید بنویسید.', 'modir20-smart-chat' ), 'error' );
				Modir20_SC_Admin::redirect( 'm20sc-conversations' );
			}

			$deleted = Modir20_SC_DB::delete_all_conversations( 50 );
		} else {
			if ( $days < 1 ) {
				Modir20_SC_Admin::flash( __( 'بازهٔ روزها باید حداقل ۱ باشد؛ برای حذف همهٔ گفتگوها گزینهٔ آن را تیک بزنید.', 'modir20-smart-chat' ), 'error' );
				Modir20_SC_Admin::redirect( 'm20sc-conversations' );
			}

			$deleted = Modir20_SC_DB::cleanup_conversations( $days, $only_resolved, 20 );
		}

		Modir20_SC_Admin_Bar::flush();

		if ( $deleted < 1 ) {
			$db_error = Modir20_SC_DB::last_db_error();

			if ( '' !== $db_error ) {
				Modir20_SC_Admin::flash(
					sprintf(
						/* translators: %s: database error message. */
						__( 'حذف انجام نشد. خطای پایگاه داده: %s', 'modir20-smart-chat' ),
						$db_error
					),
					'error'
				);
			} elseif ( $wipe_all ) {
				Modir20_SC_Admin::flash( __( 'هیچ گفتگویی برای حذف پیدا نشد؛ فهرست گفتگوها از قبل خالی بوده است.', 'modir20-smart-chat' ), 'error' );
			} else {
				Modir20_SC_Admin::flash( __( 'هیچ گفتگویی با این شرایط پیدا نشد؛ بازهٔ روزها، وضعیت یا گزینهٔ «همهٔ گفتگوها» را تغییر دهید.', 'modir20-smart-chat' ), 'error' );
			}

			Modir20_SC_Admin::redirect( 'm20sc-conversations' );
		}

		Modir20_SC_Admin::flash(
			$wipe_all
				? sprintf(
					/* translators: %s: number of deleted conversations. */
					__( 'همهٔ %s گفتگو و پیام‌هایشان از پایگاه داده حذف شد.', 'modir20-smart-chat' ),
					number_format_i18n( $deleted )
				)
				: sprintf(
					/* translators: 1: number of conversations, 2: number of days. */
					__( 'پاک‌سازی انجام شد؛ %1$s گفتگوی قدیمی‌تر از %2$s روز حذف گردید.', 'modir20-smart-chat' ),
					number_format_i18n( $deleted ),
					number_format_i18n( $days )
				)
		);

		Modir20_SC_Admin::redirect( 'm20sc-conversations' );
	}

	/**
	 * Handle reply / status / delete.
	 *
	 * @return void
	 */
	public static function handle_action() {
		if ( ! current_user_can( Modir20_SC_Admin::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}

		$conversation_id = isset( $_POST['conversation_id'] ) ? absint( $_POST['conversation_id'] ) : 0;

		check_admin_referer( 'm20sc_conversation_' . $conversation_id );

		$conversation = Modir20_SC_DB::get_conversation( $conversation_id );
		if ( ! $conversation ) {
			Modir20_SC_Admin::flash( __( 'گفتگو یافت نشد.', 'modir20-smart-chat' ), 'error' );
			Modir20_SC_Admin::redirect( 'm20sc-conversations' );
		}

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

		switch ( $do ) {
			case 'reply':
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- unslashed here; sanitised in Modir20_SC_Conversations::sanitize_message() via admin_reply().
				$message = isset( $_POST['message'] ) ? wp_unslash( $_POST['message'] ) : '';

				$result = Modir20_SC_Conversations::admin_reply( $conversation_id, $message );

				if ( is_wp_error( $result ) ) {
					Modir20_SC_Admin::flash( $result->get_error_message(), 'error' );
				} else {
					Modir20_SC_Admin::flash( __( 'پاسخ ارسال شد.', 'modir20-smart-chat' ) );
				}

				Modir20_SC_Admin::redirect( 'm20sc-conversations', array( 'view' => $conversation_id ) );
				break;

			case 'status_open':
			case 'status_pending':
			case 'status_resolved':
			case 'status_closed':
				$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
				Modir20_SC_Conversations::set_status( $conversation_id, $status );
				Modir20_SC_Admin::flash( __( 'وضعیت گفتگو تغییر کرد.', 'modir20-smart-chat' ) );
				Modir20_SC_Admin::redirect( 'm20sc-conversations', array( 'view' => $conversation_id ) );
				break;

			case 'delete':
				Modir20_SC_DB::delete_conversation( $conversation_id );

				Modir20_SC_Admin_Bar::flush();

				// The post-condition decides the message: never report a delete the
				// database did not actually perform.
				if ( ! Modir20_SC_DB::get_conversation( $conversation_id ) ) {
					Modir20_SC_Admin::flash( __( 'گفتگو و همهٔ پیام‌هایش از پایگاه داده حذف شد.', 'modir20-smart-chat' ) );
				} else {
					$db_error = Modir20_SC_DB::last_db_error();

					Modir20_SC_Admin::flash(
						'' !== $db_error
							? sprintf(
								/* translators: %s: database error message. */
								__( 'حذف گفتگو ناموفق بود. خطای پایگاه داده: %s', 'modir20-smart-chat' ),
								$db_error
							)
							: __( 'حذف گفتگو ناموفق بود؛ گفتگو هنوز در پایگاه داده هست. دسترسی پایگاه داده را بررسی کنید.', 'modir20-smart-chat' ),
						'error'
					);
				}

				Modir20_SC_Admin::redirect( 'm20sc-conversations' );
				break;

			default:
				Modir20_SC_Admin::flash( __( 'درخواست نامعتبر است.', 'modir20-smart-chat' ), 'error' );
				Modir20_SC_Admin::redirect( 'm20sc-conversations', array( 'view' => $conversation_id ) );
		}
	}
}
