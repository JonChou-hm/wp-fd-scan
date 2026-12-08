<?php
/**
 * Admin dashboard: hero band, KPI grid, setup progress, health and recent chats.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Admin_Dashboard
 */
class Modir20_SC_Admin_Dashboard {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Stateless page: nothing to hook besides the renderer.
	}

	/**
	 * Admin URL for one of the plugin screens.
	 *
	 * @param string $page   Page slug.
	 * @param array  $args   Extra query args.
	 * @return string
	 */
	private static function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Render the dashboard.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Modir20_SC_Admin::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}

		$stats   = Modir20_SC_DB::dashboard_stats();
		$recent  = Modir20_SC_DB::recent_conversations( 6 );
		$enabled = Modir20_SC_Settings::is_enabled();
		$bale    = Modir20_SC_Bale::is_enabled() && Modir20_SC_Bale::is_configured();

		$checks = array(
			array(
				'ok'    => $enabled,
				'label' => __( 'ویجت گفتگو فعال است', 'modir20-smart-chat' ),
				'link'  => self::url( 'm20sc-settings' ),
				'cta'   => __( 'تنظیمات', 'modir20-smart-chat' ),
			),
			array(
				'ok'    => (bool) Modir20_SC_Settings::get( 'email', 'enabled', 1 ),
				'label' => __( 'اعلان ایمیلی فعال است', 'modir20-smart-chat' ),
				'link'  => self::url( 'm20sc-email' ),
				'cta'   => __( 'اعلان‌ها', 'modir20-smart-chat' ),
			),
			array(
				'ok'    => 'all' === (string) Modir20_SC_Settings::get( 'display', 'mode', 'all' ),
				'label' => __( 'نمایش در همهٔ صفحات', 'modir20-smart-chat' ),
				'link'  => self::url( 'm20sc-display' ),
				'cta'   => __( 'قواعد نمایش', 'modir20-smart-chat' ),
			),
			array(
				'ok'    => $stats['total'] > 0,
				'label' => __( 'حداقل یک گفتگو ثبت شده', 'modir20-smart-chat' ),
				'link'  => self::url( 'm20sc-conversations' ),
				'cta'   => __( 'گفتگوها', 'modir20-smart-chat' ),
			),
		);

		$done  = 0;
		foreach ( $checks as $check ) {
			if ( $check['ok'] ) {
				$done++;
			}
		}
		$progress = (int) round( ( $done / max( 1, count( $checks ) ) ) * 100 );

		$kpis = array(
			array(
				'icon'  => 'inbox',
				'label' => __( 'کل گفتگوها', 'modir20-smart-chat' ),
				'value' => $stats['total'],
				'hint'  => sprintf(
					/* translators: %s: number of conversations. */
					__( '%s گفتگو در ۷ روز اخیر', 'modir20-smart-chat' ),
					number_format_i18n( $stats['new_recent'] )
				),
				'tone'  => 'plain',
			),
			array(
				'icon'  => 'bolt',
				'label' => __( 'گفتگوهای امروز', 'modir20-smart-chat' ),
				'value' => $stats['today'],
				'hint'  => __( 'از نیمه‌شب به وقت سایت', 'modir20-smart-chat' ),
				'tone'  => 'accent',
			),
			array(
				'icon'  => 'clock',
				'label' => __( 'در انتظار پاسخ', 'modir20-smart-chat' ),
				'value' => $stats['unanswered'],
				'hint'  => __( 'نیازمند بررسی کارشناس', 'modir20-smart-chat' ),
				'tone'  => $stats['unanswered'] > 0 ? 'warning' : 'plain',
			),
			array(
				'icon'  => 'chat',
				'label' => __( 'پیام خوانده‌نشده', 'modir20-smart-chat' ),
				'value' => $stats['unread_messages'],
				'hint'  => __( 'در همهٔ گفتگوها', 'modir20-smart-chat' ),
				'tone'  => $stats['unread_messages'] > 0 ? 'warning' : 'plain',
			),
			array(
				'icon'    => 'check',
				'label'   => __( 'میانگین رضایت', 'modir20-smart-chat' ),
				'value'   => $stats['rating_avg'],
				'display' => $stats['rating_count'] > 0 ? number_format_i18n( $stats['rating_avg'], 1 ) : '—',
				'hint'    => sprintf(
					/* translators: %s: number of ratings. */
					__( '%s امتیاز ثبت‌شده', 'modir20-smart-chat' ),
					number_format_i18n( $stats['rating_count'] )
				),
				'tone'    => $stats['rating_count'] > 0 ? 'accent' : 'plain',
			),
		);

		?>
		<div class="m20sc-dash">

			<section class="m20sc-hero">
				<div class="m20sc-hero__text">
					<span class="m20sc-hero__eyebrow"><?php esc_html_e( 'مرکز کنترل پشتیبانی', 'modir20-smart-chat' ); ?></span>
					<h2 class="m20sc-hero__title"><?php esc_html_e( 'گفتگوهای شما در یک نگاه', 'modir20-smart-chat' ); ?></h2>
					<p class="m20sc-hero__sub">
						<?php
						printf(
							/* translators: 1: open conversations, 2: unread messages. */
							esc_html__( 'هم‌اکنون %1$s گفتگو در انتظار پاسخ است و %2$s پیام خوانده‌نشده دارید.', 'modir20-smart-chat' ),
							'<strong>' . esc_html( number_format_i18n( $stats['unanswered'] ) ) . '</strong>',
							'<strong>' . esc_html( number_format_i18n( $stats['unread_messages'] ) ) . '</strong>'
						);
						?>
					</p>
					<div class="m20sc-hero__actions">
						<a class="m20sc-btn m20sc-btn--light" href="<?php echo esc_url( self::url( 'm20sc-conversations' ) ); ?>">
							<?php echo Modir20_SC_Frontend::icon( 'chat', '', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'پاسخ به گفتگوها', 'modir20-smart-chat' ); ?>
						</a>
						<a class="m20sc-btn m20sc-btn--ghost" href="<?php echo esc_url( self::url( 'm20sc-appearance' ) ); ?>">
							<?php echo Modir20_SC_Frontend::icon( 'palette', '', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'شخصی‌سازی ظاهر', 'modir20-smart-chat' ); ?>
						</a>
					</div>
				</div>

				<div class="m20sc-hero__gauge" role="img"
					aria-label="<?php echo esc_attr( sprintf( /* translators: %d: progress percent. */ __( '%d درصد راه‌اندازی کامل شده است', 'modir20-smart-chat' ), $progress ) ); ?>">
					<svg viewBox="0 0 120 120" width="120" height="120" aria-hidden="true">
						<circle cx="60" cy="60" r="52" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="10"/>
						<circle cx="60" cy="60" r="52" fill="none" stroke="#7dd3c0" stroke-width="10" stroke-linecap="round"
							stroke-dasharray="<?php echo esc_attr( 2 * M_PI * 52 ); ?>"
							stroke-dashoffset="<?php echo esc_attr( 2 * M_PI * 52 * ( 1 - $progress / 100 ) ); ?>"
							transform="rotate(-90 60 60)"/>
					</svg>
					<span class="m20sc-hero__gauge-value"><?php echo esc_html( number_format_i18n( $progress ) ); ?>%</span>
					<span class="m20sc-hero__gauge-label"><?php esc_html_e( 'راه‌اندازی', 'modir20-smart-chat' ); ?></span>
				</div>
			</section>

			<div class="m20sc-kpis">
				<?php foreach ( $kpis as $kpi ) : ?>
					<article class="m20sc-kpi m20sc-kpi--<?php echo esc_attr( $kpi['tone'] ); ?>">
						<span class="m20sc-kpi__icon">
							<?php echo Modir20_SC_Frontend::icon( $kpi['icon'], '', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</span>
						<div class="m20sc-kpi__body">
							<span class="m20sc-kpi__label"><?php echo esc_html( $kpi['label'] ); ?></span>
							<strong class="m20sc-kpi__value"><?php echo esc_html( isset( $kpi['display'] ) ? $kpi['display'] : number_format_i18n( $kpi['value'] ) ); ?></strong>
							<span class="m20sc-kpi__hint"><?php echo esc_html( $kpi['hint'] ); ?></span>
						</div>
					</article>
				<?php endforeach; ?>
			</div>

			<div class="m20sc-dash__grid">

				<section class="m20sc-panel-card m20sc-panel-card--wide">
					<header class="m20sc-panel-card__head">
						<h3><?php esc_html_e( 'گفتگوهای اخیر', 'modir20-smart-chat' ); ?></h3>
						<a class="m20sc-link" href="<?php echo esc_url( self::url( 'm20sc-conversations' ) ); ?>">
							<?php esc_html_e( 'همهٔ گفتگوها', 'modir20-smart-chat' ); ?>
							<?php echo Modir20_SC_Frontend::icon( 'arrow', '', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</a>
					</header>

					<?php if ( empty( $recent ) ) : ?>
						<div class="m20sc-empty-state">
							<?php echo Modir20_SC_Frontend::icon( 'inbox', '', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<p><?php esc_html_e( 'هنوز گفتگویی ثبت نشده است. اولین پیام بازدیدکننده همین‌جا نمایش داده می‌شود.', 'modir20-smart-chat' ); ?></p>
						</div>
					<?php else : ?>
						<ul class="m20sc-chat-list">
							<?php foreach ( $recent as $conversation ) : ?>
								<?php
								$label = self::visitor_label( $conversation );
								$initial = Modir20_SC_Text::substr( $label, 0, 1 );
								$unread = ! empty( $conversation->unread_admin ) ? (int) $conversation->unread_admin : 0;
								?>
								<li class="m20sc-chat-item<?php echo $unread ? ' is-unread' : ''; ?>">
									<span class="m20sc-chat-item__avatar" aria-hidden="true"><?php echo esc_html( $initial ); ?></span>
									<div class="m20sc-chat-item__body">
										<div class="m20sc-chat-item__top">
											<strong><?php echo esc_html( $label ); ?></strong>
											<span class="m20sc-chat-item__id">#<?php echo esc_html( strtoupper( substr( $conversation->public_id, 0, 8 ) ) ); ?></span>
										</div>
										<div class="m20sc-chat-item__meta">
											<?php echo Modir20_SC_Admin::status_badge( $conversation->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<span class="m20sc-chat-item__time">
												<?php echo esc_html( Modir20_SC_Text::time_ago( $conversation->last_message_at ? $conversation->last_message_at : $conversation->created_at ) ); ?>
											</span>
											<?php if ( $unread ) : ?>
												<span class="m20sc-badge-count"><?php echo esc_html( number_format_i18n( $unread ) ); ?></span>
											<?php endif; ?>
										</div>
									</div>
									<a class="m20sc-btn m20sc-btn--small" href="<?php echo esc_url( self::url( 'm20sc-conversations', array( 'view' => (int) $conversation->id ) ) ); ?>">
										<?php esc_html_e( 'پاسخ', 'modir20-smart-chat' ); ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>

				<div class="m20sc-dash__side">

					<section class="m20sc-panel-card">
						<header class="m20sc-panel-card__head">
							<h3><?php esc_html_e( 'وضعیت راه‌اندازی', 'modir20-smart-chat' ); ?></h3>
							<span class="m20sc-chip"><?php echo esc_html( sprintf( '%d/%d', $done, count( $checks ) ) ); ?></span>
						</header>

						<div class="m20sc-progress" aria-hidden="true">
							<span style="width:<?php echo esc_attr( $progress ); ?>%"></span>
						</div>

						<ul class="m20sc-check">
							<?php foreach ( $checks as $check ) : ?>
								<li class="<?php echo $check['ok'] ? 'is-ok' : 'is-off'; ?>">
									<?php echo Modir20_SC_Frontend::icon( $check['ok'] ? 'check' : 'alert', 'm20sc-check__ico', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( $check['label'] ); ?></span>
									<?php if ( ! $check['ok'] ) : ?>
										<a href="<?php echo esc_url( $check['link'] ); ?>"><?php echo esc_html( $check['cta'] ); ?></a>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>

					<section class="m20sc-panel-card">
						<header class="m20sc-panel-card__head">
							<h3><?php esc_html_e( 'سلامت سیستم', 'modir20-smart-chat' ); ?></h3>
						</header>

						<ul class="m20sc-health">
							<li>
								<span class="m20sc-health__dot <?php echo $enabled ? 'is-ok' : 'is-off'; ?>"></span>
								<span><?php esc_html_e( 'ویجت گفتگو', 'modir20-smart-chat' ); ?></span>
								<em><?php echo $enabled ? esc_html__( 'فعال', 'modir20-smart-chat' ) : esc_html__( 'غیرفعال', 'modir20-smart-chat' ); ?></em>
							</li>
							<li>
								<span class="m20sc-health__dot <?php echo Modir20_SC_Settings::get( 'email', 'enabled', 1 ) ? 'is-ok' : 'is-off'; ?>"></span>
								<span><?php esc_html_e( 'ایمیل اعلان', 'modir20-smart-chat' ); ?></span>
								<em><?php echo Modir20_SC_Settings::get( 'email', 'enabled', 1 ) ? esc_html__( 'آماده', 'modir20-smart-chat' ) : esc_html__( 'خاموش', 'modir20-smart-chat' ); ?></em>
							</li>
							<li>
								<span class="m20sc-health__dot <?php echo $bale ? 'is-ok' : 'is-off'; ?>"></span>
								<span><?php esc_html_e( 'پیام‌رسان بله', 'modir20-smart-chat' ); ?></span>
								<em>
									<?php
									echo $bale
										? esc_html__( 'متصل', 'modir20-smart-chat' )
										: esc_html__( 'تنظیم نشده', 'modir20-smart-chat' );
									?>
								</em>
							</li>
							<li>
								<span class="m20sc-health__dot is-ok"></span>
								<span><?php esc_html_e( 'پاسخ‌دهی کارشناس', 'modir20-smart-chat' ); ?></span>
								<em><?php echo esc_html( number_format_i18n( $stats['admin_messages'] ) ); ?></em>
							</li>
						</ul>
					</section>

					<section class="m20sc-panel-card">
						<header class="m20sc-panel-card__head">
							<h3><?php esc_html_e( 'دسترسی سریع', 'modir20-smart-chat' ); ?></h3>
						</header>

						<div class="m20sc-tiles">
							<a class="m20sc-tile" href="<?php echo esc_url( self::url( 'm20sc-appearance' ) ); ?>">
								<?php echo Modir20_SC_Frontend::icon( 'palette', '', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span><?php esc_html_e( 'ظاهر و قالب', 'modir20-smart-chat' ); ?></span>
							</a>
							<a class="m20sc-tile" href="<?php echo esc_url( self::url( 'm20sc-bale' ) ); ?>">
								<?php echo Modir20_SC_Frontend::icon( 'bolt', '', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span><?php esc_html_e( 'اتصال بله', 'modir20-smart-chat' ); ?></span>
							</a>
							<a class="m20sc-tile" href="<?php echo esc_url( self::url( 'm20sc-email' ) ); ?>">
								<?php echo Modir20_SC_Frontend::icon( 'inbox', '', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span><?php esc_html_e( 'اعلان‌ها', 'modir20-smart-chat' ); ?></span>
							</a>
							<a class="m20sc-tile" href="<?php echo esc_url( self::url( 'm20sc-settings' ) ); ?>">
								<?php echo Modir20_SC_Frontend::icon( 'shield', '', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span><?php esc_html_e( 'امنیت و داده', 'modir20-smart-chat' ); ?></span>
							</a>
						</div>
					</section>

				</div>
			</div>

			<div class="m20sc-dash__strip">
				<span><?php echo Modir20_SC_Frontend::icon( 'chat', '', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( sprintf( /* translators: %s: count. */ __( 'پیام بازدیدکنندگان: %s', 'modir20-smart-chat' ), number_format_i18n( $stats['visitor_messages'] ) ) ); ?></span>
				<span><?php echo Modir20_SC_Frontend::icon( 'check', '', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( sprintf( /* translators: %s: count. */ __( 'پاسخ کارشناسان: %s', 'modir20-smart-chat' ), number_format_i18n( $stats['admin_messages'] ) ) ); ?></span>
				<span><?php echo Modir20_SC_Frontend::icon( 'spark', '', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo esc_html( sprintf( /* translators: %s: count. */ __( 'گفتگوهای حل‌شده: %s', 'modir20-smart-chat' ), number_format_i18n( $stats['resolved'] ) ) ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Human friendly visitor label.
	 *
	 * @param object $conversation Conversation row.
	 * @return string
	 */
	public static function visitor_label( $conversation ) {
		// The list is addressed by family name; first name/email stay as context.
		if ( isset( $conversation->visitor_family ) && '' !== (string) $conversation->visitor_family ) {
			return (string) $conversation->visitor_family;
		}
		if ( ! empty( $conversation->visitor_name ) ) {
			return $conversation->visitor_name;
		}
		if ( ! empty( $conversation->visitor_email ) ) {
			return $conversation->visitor_email;
		}
		if ( ! empty( $conversation->visitor_phone ) ) {
			return $conversation->visitor_phone;
		}
		return __( 'مهمان ناشناس', 'modir20-smart-chat' );
	}
}
