<?php
/**
 * Frontend widget markup and deferred asset loading.
 *
 * Nothing is enqueued in the head: the widget markup ships in the footer and a
 * small loader script loads the CSS/JS only after the page is interactive or
 * idle, so the widget never delays first paint. Pages excluded by the display
 * rules stay byte-identical to a plain WordPress page (cache safe).
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Frontend
 */
class Modir20_SC_Frontend {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
	}

	/**
	 * Cache-busting asset version based on file mtime.
	 *
	 * @param string $relative Relative asset path.
	 * @return string
	 */
	private static function asset_version( $relative ) {
		$path = M20SC_PLUGIN_DIR . $relative;

		if ( file_exists( $path ) ) {
			return M20SC_VERSION . '.' . (int) filemtime( $path );
		}

		return M20SC_VERSION;
	}

	/**
	 * URL of a symbol inside the plugin's own icon sprite.
	 *
	 * @param string $name Symbol id.
	 * @return string
	 */
	public static function icon_url( $name ) {
		return M20SC_PLUGIN_URL . 'assets/img/m20sc-icons.svg#' . sanitize_key( $name );
	}

	/**
	 * Printable svg element that points at the sprite (no inline icon markup).
	 *
	 * @param string $name  Symbol id.
	 * @param string $class Extra class name.
	 * @param int    $size  Pixel size.
	 * @return string
	 */
	public static function icon( $name, $class = '', $size = 20 ) {
		return sprintf(
			'<svg class="m20sc-ico%s" width="%2$d" height="%2$d" aria-hidden="true" focusable="false"><use href="%3$s"></use></svg>',
			$class ? ' ' . esc_attr( $class ) : '',
			(int) $size,
			esc_url( self::icon_url( $name ) )
		);
	}

	/**
	 * Darken or lighten a hex colour by a percentage.
	 *
	 * @param string $hex    Hex colour.
	 * @param int    $amount Positive lightens, negative darkens.
	 * @return string
	 */
	private static function shade( $hex, $amount ) {
		$hex = ltrim( (string) $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) ) {
			return '#' . $hex;
		}

		$out = '#';

		for ( $i = 0; $i < 3; $i++ ) {
			$channel = hexdec( substr( $hex, $i * 2, 2 ) );
			$channel = (int) round( $channel + ( $amount / 100 ) * 255 );
			$channel = max( 0, min( 255, $channel ) );
			$out    .= str_pad( dechex( $channel ), 2, '0', STR_PAD_LEFT );
		}

		return $out;
	}

	/**
	 * Public configuration handed to the widget script (never secrets).
	 *
	 * @return array
	 */
	private static function script_config() {
		$locale = Modir20_SC_Text::resolve_locale();
		$dir    = ( 'fa' === $locale ) ? 'rtl' : 'ltr';

		// Zero disables the proactive bubble; otherwise it is the delay in seconds.
		$teaser_text = trim( (string) Modir20_SC_Settings::get( 'appearance', 'automsg_text', '' ) );
		$teaser      = ( ! empty( Modir20_SC_Settings::get( 'appearance', 'automsg_enabled' ) ) && '' !== $teaser_text )
			? max( 2, min( 120, (int) Modir20_SC_Settings::get( 'appearance', 'automsg_delay', 8 ) ) )
			: 0;

		return array(
			'endpoint'   => esc_url_raw( rest_url( 'modir20-chat/v1' ) ),
			'locale'     => $locale,
			'dir'        => $dir,
			'position'   => ( 'left' === Modir20_SC_Settings::get( 'appearance', 'position', 'right' ) ) ? 'left' : 'right',
			'maxLength'  => (int) Modir20_SC_Settings::get( 'general', 'max_message_length', 1500 ),
			'pollBase'   => 12000,
			'pollMax'    => 45000,
			'autoDelay'  => $teaser,
			'autoSound'  => (int) Modir20_SC_Settings::get( 'appearance', 'automsg_sound', 1 ),
			'pageUrl'    => esc_url_raw( self::current_url() ),
			'strings'    => array(
				'ratingThanks'          => __( 'ممنون! امتیاز شما ثبت شد.', 'modir20-smart-chat' ),
				/* translators: %s: e-mail address that received the transcript. */
				'transcriptSent'        => __( 'رونوشت گفتگو به %s ارسال شد.', 'modir20-smart-chat' ),
				'transcriptSentGeneric' => __( 'رونوشت گفتگو به ایمیل شما ارسال شد.', 'modir20-smart-chat' ),
				'title'        => (string) Modir20_SC_Settings::get( 'appearance', 'title', '' ),
				'subtitle'     => (string) Modir20_SC_Settings::get( 'appearance', 'subtitle', '' ),
				'welcome'      => (string) Modir20_SC_Settings::get( 'appearance', 'welcome_message', '' ),
				'placeholder'  => (string) Modir20_SC_Settings::get( 'appearance', 'placeholder', '' ),
				'offline'      => (string) Modir20_SC_Settings::get( 'appearance', 'offline_note', '' ),
				'launcher'     => (string) Modir20_SC_Settings::get( 'appearance', 'launcher_label', '' ),
				'branding'     => (string) Modir20_SC_Settings::get( 'appearance', 'show_branding', 1 ),
				'send'         => __( 'ارسال', 'modir20-smart-chat' ),
				'close'        => __( 'بستن', 'modir20-smart-chat' ),
				'open'         => __( 'باز کردن گفتگو', 'modir20-smart-chat' ),
				'typing'       => __( 'در حال نوشتن…', 'modir20-smart-chat' ),
				'human'        => __( 'کارشناس پشتیبانی', 'modir20-smart-chat' ),
				'you'          => __( 'شما', 'modir20-smart-chat' ),
				'familyLabel'  => __( 'نام خانوادگی', 'modir20-smart-chat' ),
				'error'        => __( 'ارسال پیام ممکن نشد. لطفاً دوباره تلاش کنید.', 'modir20-smart-chat' ),
				'rateLimited'  => __( 'تعداد پیام‌ها زیاد است؛ کمی صبر کنید.', 'modir20-smart-chat' ),
				'network'      => __( 'خطای شبکه. اتصال اینترنت را بررسی کنید.', 'modir20-smart-chat' ),
				'closedNotice' => __( 'گفتگو توسط کارشناس بسته شد. برای ادامه، اطلاعات را بررسی و پیام جدید بفرستید.', 'modir20-smart-chat' ),
				'errName'      => __( 'نام خود را وارد کنید.', 'modir20-smart-chat' ),
				'errFamily'    => __( 'نام خانوادگی خود را وارد کنید.', 'modir20-smart-chat' ),
				'errEmail'     => __( 'ایمیل معتبر وارد کنید.', 'modir20-smart-chat' ),
				'errPhone'     => __( 'شماره تماس معتبر وارد کنید.', 'modir20-smart-chat' ),
			),
		);
	}

	/**
	 * Ready-made answers shown before a conversation starts.
	 *
	 * Each line of the setting is "question | answer".
	 *
	 * @return array
	 */
	private static function faq_items() {
		if ( empty( Modir20_SC_Settings::get( 'appearance', 'faq_enabled' ) ) ) {
			return array();
		}

		$raw   = (string) Modir20_SC_Settings::get( 'appearance', 'faq_items', '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$items = array();

		foreach ( (array) $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$parts = explode( '|', $line, 2 );
			$q     = trim( $parts[0] );
			$a     = isset( $parts[1] ) ? trim( $parts[1] ) : '';

			if ( '' === $q || '' === $a ) {
				continue;
			}

			$items[] = array(
				'q' => $q,
				'a' => $a,
			);

			if ( count( $items ) >= 8 ) {
				break;
			}
		}

		return $items;
	}

	/**
	 * Current front-end URL (without the widget's own state).
	 *
	 * @return string
	 */
	private static function current_url() {
		$id = get_queried_object_id();

		if ( $id ) {
			$permalink = get_permalink( $id );
			if ( $permalink ) {
				return $permalink;
			}
		}

		return home_url( '/' );
	}

	/**
	 * Render the widget markup and its deferred loader in the footer.
	 *
	 * @return void
	 */
	public static function render() {
		static $rendered = false;

		if ( $rendered ) {
			return;
		}

		if ( ! Modir20_SC_Display_Rules::should_display() ) {
			return;
		}

		$rendered = true;

		$appearance  = Modir20_SC_Settings::get( 'appearance' );
		$locale      = Modir20_SC_Text::resolve_locale();
		$dir         = ( 'fa' === $locale ) ? 'rtl' : 'ltr';
		$position    = ( 'left' === $appearance['position'] ) ? 'left' : 'right';
		$themes      = array( 'classic', 'glass', 'midnight', 'paper' );
		$theme       = in_array( (string) $appearance['theme'], $themes, true ) ? (string) $appearance['theme'] : 'classic';
		$title       = (string) $appearance['title'];
		$subtitle    = (string) $appearance['subtitle'];
		$welcome     = (string) $appearance['welcome_message'];
		$placeholder = (string) $appearance['placeholder'];
		$launcher    = (string) $appearance['launcher_label'];
		$radius      = max( 8, min( 32, (int) $appearance['radius'] ) );
		$primary     = sanitize_hex_color( (string) $appearance['primary_color'] );
		$accent      = sanitize_hex_color( (string) $appearance['accent_color'] );
		$primary     = $primary ? $primary : '#111827';
		$accent      = $accent ? $accent : '#0f766e';

		$auto_text = trim( (string) $appearance['automsg_text'] );
		$auto_on   = ! empty( $appearance['automsg_enabled'] );

		if ( '' === $auto_text ) {
			$auto_text = __( 'سلام 👋 سؤالی دارید؟ همین‌جا بپرسید؛ پاسخ می‌دهیم.', 'modir20-smart-chat' );
		}

		$auto_delay = max( 2, min( 120, (int) $appearance['automsg_delay'] ) );
		$faq        = self::faq_items();

		$style = sprintf(
			'--m20sc-primary:%1$s;--m20sc-primary-2:%2$s;--m20sc-accent:%3$s;--m20sc-accent-2:%4$s;--m20sc-radius:%5$dpx;',
			$primary,
			self::shade( $primary, -18 ),
			$accent,
			self::shade( $accent, -14 ),
			$radius
		);

		$icons = esc_url( M20SC_PLUGIN_URL . 'assets/img/m20sc-icons.svg' );

		$bootstrap = array(
			'css'    => esc_url_raw( M20SC_PLUGIN_URL . 'assets/css/widget.css?v=' . self::asset_version( 'assets/css/widget.css' ) ),
			'js'     => esc_url_raw( M20SC_PLUGIN_URL . 'assets/js/widget.js?v=' . self::asset_version( 'assets/js/widget.js' ) ),
			'config' => self::script_config(),
		);

		$json = wp_json_encode( $bootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$json = str_replace( '</', '<\/', (string) $json );

		?>
		<div id="m20sc-root"
			class="m20sc m20sc--<?php echo esc_attr( $position ); ?> m20sc--theme-<?php echo esc_attr( $theme ); ?>"
			data-locale="<?php echo esc_attr( $locale ); ?>"
			dir="<?php echo esc_attr( $dir ); ?>"
			style="<?php echo esc_attr( $style ); ?>"
			hidden>

			<button type="button" class="m20sc-launcher" id="m20sc-launcher"
				aria-expanded="false" aria-controls="m20sc-panel"
				aria-label="<?php echo esc_attr( $launcher ? $launcher : __( 'گفتگو با پشتیبانی', 'modir20-smart-chat' ) ); ?>">
				<span class="m20sc-launcher__icon" aria-hidden="true">
					<svg width="26" height="26" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( $icons . '#chat' ); ?>"></use></svg>
				</span>
				<span class="m20sc-launcher__label"><?php echo esc_html( $launcher ); ?></span>
				<span class="m20sc-launcher__badge" id="m20sc-badge" hidden></span>
			</button>

			<?php if ( $auto_on ) : ?>
			<div class="m20sc-teaser" id="m20sc-teaser" data-delay="<?php echo esc_attr( $auto_delay ); ?>" hidden>
				<button type="button" class="m20sc-teaser__close" id="m20sc-teaser-close"
					aria-label="<?php esc_attr_e( 'بستن پیام', 'modir20-smart-chat' ); ?>">&times;</button>
				<button type="button" class="m20sc-teaser__body" id="m20sc-teaser-open">
					<span class="m20sc-teaser__label"><?php esc_html_e( 'پیام برای شما', 'modir20-smart-chat' ); ?></span>
					<span class="m20sc-teaser__text"><?php echo esc_html( $auto_text ); ?></span>
				</button>
			</div>
			<?php endif; ?>

			<section class="m20sc-panel" id="m20sc-panel" role="dialog" aria-modal="false"
				aria-labelledby="m20sc-title" hidden>
				<header class="m20sc-header">
					<div class="m20sc-header__avatar" aria-hidden="true">
						<svg width="20" height="20" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( $icons . '#spark' ); ?>"></use></svg>
					</div>
					<div class="m20sc-header__meta">
						<h2 class="m20sc-header__title" id="m20sc-title"><?php echo esc_html( $title ); ?></h2>
						<p class="m20sc-header__subtitle">
							<span class="m20sc-status" aria-hidden="true"></span>
							<span><?php echo esc_html( $subtitle ); ?></span>
						</p>
					</div>
					<button type="button" class="m20sc-icon-btn" id="m20sc-close"
						aria-label="<?php esc_attr_e( 'بستن گفتگو', 'modir20-smart-chat' ); ?>">
						<svg width="22" height="22" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( $icons . '#close' ); ?>"></use></svg>
					</button>
				</header>

				<div class="m20sc-messages" id="m20sc-messages" role="log" aria-live="polite" aria-relevant="additions">
					<div class="m20sc-message m20sc-message--assistant m20sc-message--welcome">
						<div class="m20sc-bubble">
							<p class="m20sc-bubble__text"><?php echo esc_html( $welcome ); ?></p>
						</div>
					</div>
					<noscript>
						<p class="m20sc-noscript"><?php esc_html_e( 'برای استفاده از گفتگو، جاوااسکریپت مرورگر را فعال کنید.', 'modir20-smart-chat' ); ?></p>
					</noscript>
				</div>

				<div class="m20sc-typing" id="m20sc-typing" hidden>
					<span class="m20sc-typing__dots" aria-hidden="true"><i></i><i></i><i></i></span>
					<span class="m20sc-typing__label"><?php esc_html_e( 'در حال نوشتن…', 'modir20-smart-chat' ); ?></span>
				</div>

								<?php if ( $faq ) : ?>
				<section class="m20sc-faq" id="m20sc-faq" aria-label="<?php esc_attr_e( 'پاسخ‌های آماده', 'modir20-smart-chat' ); ?>" hidden>
					<p class="m20sc-faq__title"><?php esc_html_e( 'پاسخ‌های آماده', 'modir20-smart-chat' ); ?></p>
					<p class="m20sc-faq__hint"><?php esc_html_e( 'روی هر پرسش بزنید تا پاسخش مثل یک گفتگو نمایش داده شود.', 'modir20-smart-chat' ); ?></p>
					<div class="m20sc-faq__list" id="m20sc-faq-list">
						<?php foreach ( $faq as $index => $item ) : ?>
							<button type="button" class="m20sc-faq__q" data-index="<?php echo esc_attr( $index ); ?>" data-a="<?php echo esc_attr( $item['a'] ); ?>">
								<span><?php echo esc_html( $item['q'] ); ?></span>
								<svg width="16" height="16" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( $icons . '#arrow' ); ?>"></use></svg>
							</button>
						<?php endforeach; ?>
					</div>
				</section>
				<?php endif; ?>

				<button type="button" class="m20sc-faq__back" id="m20sc-faq-back" hidden>
					<span aria-hidden="true">↩</span>
					<?php esc_html_e( 'بازگشت به پرسش‌ها', 'modir20-smart-chat' ); ?>
				</button>

<section class="m20sc-csat" id="m20sc-csat" aria-labelledby="m20sc-csat-title" hidden>
<button type="button" class="m20sc-csat__close" id="m20sc-csat-close" aria-label="<?php esc_attr_e( 'بستن کارت امتیاز', 'modir20-smart-chat' ); ?>" title="<?php esc_attr_e( 'بستن', 'modir20-smart-chat' ); ?>">&#215;</button>
<p class="m20sc-csat__title" id="m20sc-csat-title"><?php esc_html_e( 'گفتگو بسته شد؛ چقدر از پشتیبانی راضی بودید؟', 'modir20-smart-chat' ); ?></p>
					<div id="m20sc-csat-form">
						<div class="m20sc-csat__stars" id="m20sc-csat-stars" role="group" aria-label="<?php esc_attr_e( 'امتیاز از ۱ تا ۵', 'modir20-smart-chat' ); ?>">
							<button type="button" class="m20sc-csat__star" data-score="1" aria-pressed="false" aria-label="<?php esc_attr_e( '۱ - خیلی ضعیف', 'modir20-smart-chat' ); ?>">&#9733;</button>
							<button type="button" class="m20sc-csat__star" data-score="2" aria-pressed="false" aria-label="<?php esc_attr_e( '۲ - ضعیف', 'modir20-smart-chat' ); ?>">&#9733;</button>
							<button type="button" class="m20sc-csat__star" data-score="3" aria-pressed="false" aria-label="<?php esc_attr_e( '۳ - متوسط', 'modir20-smart-chat' ); ?>">&#9733;</button>
							<button type="button" class="m20sc-csat__star" data-score="4" aria-pressed="false" aria-label="<?php esc_attr_e( '۴ - خوب', 'modir20-smart-chat' ); ?>">&#9733;</button>
							<button type="button" class="m20sc-csat__star" data-score="5" aria-pressed="false" aria-label="<?php esc_attr_e( '۵ - عالی', 'modir20-smart-chat' ); ?>">&#9733;</button>
						</div>
						<label class="screen-reader-text" for="m20sc-csat-note"><?php esc_html_e( 'نظر شما (اختیاری)', 'modir20-smart-chat' ); ?></label>
						<textarea class="m20sc-csat__note" id="m20sc-csat-note" rows="2" maxlength="500" placeholder="<?php esc_attr_e( 'نظر شما (اختیاری)', 'modir20-smart-chat' ); ?>"></textarea>
						<button type="button" class="m20sc-csat__submit" id="m20sc-csat-submit" disabled><?php esc_html_e( 'ثبت امتیاز', 'modir20-smart-chat' ); ?></button>
						<p class="m20sc-csat__msg" id="m20sc-csat-msg" role="status" hidden></p>
					</div>
					<p class="m20sc-csat__done" id="m20sc-csat-done" role="status" hidden><?php esc_html_e( 'ممنون! امتیاز شما ثبت شد.', 'modir20-smart-chat' ); ?></p>
					<button type="button" class="m20sc-csat__transcript" id="m20sc-transcript"><?php esc_html_e( 'ارسال رونوشت این گفتگو به ایمیل من', 'modir20-smart-chat' ); ?></button>
					<p class="m20sc-csat__msg" id="m20sc-transcript-msg" role="status" hidden></p>
				</section>

<section class="m20sc-gate" id="m20sc-contact" aria-labelledby="m20sc-gate-title" hidden>
<p class="m20sc-gate__title" id="m20sc-gate-title"><?php esc_html_e( 'برای ارسال پیام، اطلاعات زیر را کامل کنید', 'modir20-smart-chat' ); ?></p>
					<div class="m20sc-gate__grid">
						<label class="m20sc-field">
							<span><?php esc_html_e( 'نام', 'modir20-smart-chat' ); ?> <i aria-hidden="true">*</i></span>
							<input type="text" id="m20sc-name" maxlength="60" autocomplete="given-name" required>
						</label>
						<label class="m20sc-field">
							<span><?php esc_html_e( 'نام خانوادگی', 'modir20-smart-chat' ); ?> <i aria-hidden="true">*</i></span>
							<input type="text" id="m20sc-family" maxlength="60" autocomplete="family-name" required>
						</label>
						<label class="m20sc-field">
							<span><?php esc_html_e( 'ایمیل', 'modir20-smart-chat' ); ?> <i aria-hidden="true">*</i></span>
							<input type="email" id="m20sc-email" maxlength="190" autocomplete="email" dir="ltr" required>
						</label>
						<label class="m20sc-field">
							<span><?php esc_html_e( 'شماره تماس', 'modir20-smart-chat' ); ?> <i aria-hidden="true">*</i></span>
							<input type="tel" id="m20sc-phone" maxlength="40" autocomplete="tel" dir="ltr" required>
						</label>
					</div>
					<p class="m20sc-gate__error" id="m20sc-gate-error" role="alert" hidden></p>
					<button type="button" class="m20sc-gate__submit" id="m20sc-gate-submit">
						<?php esc_html_e( 'ادامه و ارسال پیام', 'modir20-smart-chat' ); ?>
					</button>
					<p class="m20sc-gate__hint"><?php esc_html_e( 'این اطلاعات فقط برای پاسخ‌دهی کارشناسان نگهداری می‌شود و تا زمان بستن گفتگو توسط مدیر در همان گفتگو می‌ماند.', 'modir20-smart-chat' ); ?></p>
				</section>

				<form class="m20sc-composer" id="m20sc-form" novalidate>
					<label class="screen-reader-text" for="m20sc-input"><?php esc_html_e( 'پیام شما', 'modir20-smart-chat' ); ?></label>
					<textarea id="m20sc-input" rows="1" maxlength="<?php echo esc_attr( (int) Modir20_SC_Settings::get( 'general', 'max_message_length', 1500 ) ); ?>"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"></textarea>
					<input type="text" name="m20sc_hp" id="m20sc-hp" class="m20sc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
					<button type="submit" class="m20sc-send" id="m20sc-send"
						aria-label="<?php esc_attr_e( 'ارسال پیام', 'modir20-smart-chat' ); ?>">
						<svg width="24" height="24" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( $icons . '#send' ); ?>"></use></svg>
					</button>
				</form>

				<footer class="m20sc-footer">
					<span class="m20sc-footer__note"><?php echo esc_html( $appearance['show_branding'] ? __( 'پشتیبانی هوشمند مدیر ۲۰', 'modir20-smart-chat' ) : '' ); ?></span>
				</footer>
			</section>
		</div>
		<?php
		// The loader is a real asset registered through the script API; the
		// runtime configuration travels in an inline script printed by core.
		wp_register_script(
			'm20sc-widget-loader',
			M20SC_PLUGIN_URL . 'assets/js/loader.js',
			array(),
			self::asset_version( 'assets/js/loader.js' ),
			true
		);
		wp_enqueue_script( 'm20sc-widget-loader' );
		wp_add_inline_script( 'm20sc-widget-loader', 'window.M20SC_BOOT = ' . $json . ';', 'before' );
	}
}
