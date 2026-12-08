<?php
/**
 * Appearance, display, e-mail and general settings screens.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Admin_Settings_Pages
 */
class Modir20_SC_Admin_Settings_Pages {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Forms post to Modir20_SC_Admin::handle_save_settings(); nothing else to hook.
	}

	/**
	 * Guard for every settings screen.
	 *
	 * @return void
	 */
	private static function guard() {
		if ( ! current_user_can( Modir20_SC_Admin::capability() ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'modir20-smart-chat' ), 403 );
		}
	}

	/**
	 * Chat appearance screen.
	 *
	 * @return void
	 */
	public static function render_appearance() {
		self::guard();

		$settings = Modir20_SC_Settings::get( 'appearance' );

		Modir20_SC_Admin::page_header(
			__( 'ظاهر گفتگو', 'modir20-smart-chat' ),
			__( 'عنوان، متن خوش‌آمد، رنگ‌ها و جایگاه ویجت را تنظیم کنید.', 'modir20-smart-chat' )
		);

		Modir20_SC_Admin::form_open( 'appearance' );

		Modir20_SC_Admin::card_open( __( 'متن‌ها', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'text',
			'settings[title]',
			$settings['title'],
			array(
				'label'       => __( 'عنوان گفتگو', 'modir20-smart-chat' ),
				'description' => __( 'در هدر ویجت نمایش داده می‌شود.', 'modir20-smart-chat' ),
				'placeholder' => 'پشتیبانی مدیر ۲۰',
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[subtitle]',
			$settings['subtitle'],
			array(
				'label' => __( 'زیرعنوان / وضعیت', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'textarea',
			'settings[welcome_message]',
			$settings['welcome_message'],
			array(
				'label'       => __( 'پیام خوش‌آمد', 'modir20-smart-chat' ),
				'description' => __( 'اولین پیامی که بازدیدکننده پیش از نوشتن می‌بیند.', 'modir20-smart-chat' ),
				'rows'        => 4,
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[placeholder]',
			$settings['placeholder'],
			array(
				'label' => __( 'متن راهنمای کادر پیام', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[launcher_label]',
			$settings['launcher_label'],
			array(
				'label' => __( 'متن دکمه شناور', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'textarea',
			'settings[offline_note]',
			$settings['offline_note'],
			array(
				'label'       => __( 'پیام خارج از ساعت کاری', 'modir20-smart-chat' ),
				'description' => __( 'برای اطلاع‌رسانی ساعت کاری یا تعطیلات به بازدیدکننده استفاده می‌شود.', 'modir20-smart-chat' ),
				'rows'        => 3,
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'ظاهر و جایگاه', 'modir20-smart-chat' ) );

		$themes = array(
			'classic'  => array( __( 'کلاسیک', 'modir20-smart-chat' ), __( 'هدر تیرهٔ گرادیانی، حباب‌های گرد و دکمهٔ قرصی', 'modir20-smart-chat' ) ),
			'glass'    => array( __( 'شیشه‌ای', 'modir20-smart-chat' ), __( 'پس‌زمینهٔ مات و شفاف با عمق نرم', 'modir20-smart-chat' ) ),
			'midnight' => array( __( 'نیمه‌شب', 'modir20-smart-chat' ), __( 'حالت تاریک کامل با درخشش رنگ تأکید', 'modir20-smart-chat' ) ),
			'paper'    => array( __( 'کاغذی', 'modir20-smart-chat' ), __( 'ظاهر چاپی با خطوط مشکی و گوشه‌های تیز', 'modir20-smart-chat' ) ),
		);
		$current_theme = isset( $settings['theme'] ) ? (string) $settings['theme'] : 'classic';

		echo '<p class="m20sc-field-label">' . esc_html__( 'قالب ویجت', 'modir20-smart-chat' ) . '</p>';
		echo '<div class="m20sc-theme-picker">';
		foreach ( $themes as $slug => $meta ) {
			printf(
				'<label class="m20sc-theme-card"><input type="radio" name="settings[theme]" value="%1$s" %2$s><span class="m20sc-theme-card__preview m20sc-theme-card__preview--%1$s" aria-hidden="true"></span><span class="m20sc-theme-card__flag" aria-hidden="true">✓</span><span class="m20sc-theme-card__name">%3$s</span><span class="m20sc-theme-card__desc">%4$s</span></label>',
				esc_attr( $slug ),
				checked( $current_theme, $slug, false ),
				esc_html( $meta[0] ),
				esc_html( $meta[1] )
			);
		}
		echo '</div>';

		Modir20_SC_Admin::field(
			'select',
			'settings[position]',
			$settings['position'],
			array(
				'label'   => __( 'جایگاه ویجت', 'modir20-smart-chat' ),
				'options' => array(
					'right' => __( 'پایین راست', 'modir20-smart-chat' ),
					'left'  => __( 'پایین چپ', 'modir20-smart-chat' ),
				),
			)
		);

		Modir20_SC_Admin::field(
			'color',
			'settings[primary_color]',
			$settings['primary_color'],
			array(
				'label'       => __( 'رنگ اصلی', 'modir20-smart-chat' ),
				'description' => __( 'دکمه شناور، هدر و پیام‌های بازدیدکننده.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'color',
			'settings[accent_color]',
			$settings['accent_color'],
			array(
				'label'       => __( 'رنگ تأکید', 'modir20-smart-chat' ),
				'description' => __( 'نشانگر تایپ و حالت فوکوس.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'number',
			'settings[radius]',
			$settings['radius'],
			array(
				'label' => __( 'گردی گوشه‌ها (پیکسل)', 'modir20-smart-chat' ),
				'min'   => 8,
				'max'   => 32,
			)
		);

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[show_branding]',
			$settings['show_branding'],
			array(
				'label' => __( 'نمایش عبارت «پشتیبانی هوشمند مدیر ۲۰» در پایین ویجت', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'پیام خودکار و پاسخ‌های آماده', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[automsg_enabled]',
			$settings['automsg_enabled'],
			array(
				'label' => __( 'نمایش پیام خودکار روی ابزارک', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'number',
			'settings[automsg_delay]',
			$settings['automsg_delay'],
			array(
				'label'       => __( 'پس از چند ثانیه نمایش داده شود؟', 'modir20-smart-chat' ),
				'min'         => 2,
				'max'         => 120,
				'description' => __( 'پیام به شکل یک حباب کوچک باالای دکمه گفتگو ظاهر می‌شود و با کلیک، ویجت باز می‌شود.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[automsg_sound]',
			$settings['automsg_sound'],
			array(
				'label'       => __( 'پخش صدای اعلان همراه پیام', 'modir20-smart-chat' ),
				'description' => __( 'یک صدای کوتاه و ملایم پخش می‌شود؛ بعضی مرورگرها تا اولین تعامل کاربر صدا را مسدود می‌کنند.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'textarea',
			'settings[automsg_text]',
			$settings['automsg_text'],
			array(
				'label' => __( 'متن پیام خودکار', 'modir20-smart-chat' ),
				'rows'  => 3,
			)
		);

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[faq_enabled]',
			$settings['faq_enabled'],
			array(
				'label' => __( 'نمایش پاسخ‌های آماده پیش از شروع گفتگو', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'textarea',
			'settings[faq_items]',
			$settings['faq_items'],
			array(
				'label'       => __( 'پرسش‌ها و پاسخ‌ها', 'modir20-smart-chat' ),
				'rows'        => 8,
				'placeholder' => 'سؤال | پاسخ',
				'description' => __( 'هر مورد در یک خط و به شکل <code>سؤال | پاسخ</code>. حداکثر ۸ مورد نمایش داده می‌شود. لینک‌های داخل پاسخ (مانند <code>https://example.com</code>) در ویجت قابل کلیک می‌شوند.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::form_submit();
	}

	/**
	 * Display rules screen.
	 *
	 * @return void
	 */
	public static function render_display() {
		self::guard();

		$settings   = Modir20_SC_Settings::get( 'display' );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$options    = array();

		foreach ( $post_types as $post_type ) {
			$options[ $post_type->name ] = $post_type->labels->singular_name . ' (' . $post_type->name . ')';
		}

		Modir20_SC_Admin::page_header(
			__( 'قواعد نمایش', 'modir20-smart-chat' ),
			__( 'مشخص کنید ویجت گفتگو در کدام صفحات، نوشته‌ها و محصولات بارگذاری شود.', 'modir20-smart-chat' )
		);

		echo '<p class="m20sc-note">';
		esc_html_e( 'ویجت فقط در صفحاتی بارگذاری می‌شود که قواعد زیر اجازه دهد؛ در سایر صفحات هیچ فایل CSS یا JS اضافه‌ای درج نمی‌شود.', 'modir20-smart-chat' );
		echo '</p>';

		Modir20_SC_Admin::form_open( 'display' );

		Modir20_SC_Admin::card_open( __( 'حالت نمایش', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'select',
			'settings[mode]',
			$settings['mode'],
			array(
				'label'       => __( 'شیوه انتخاب صفحات', 'modir20-smart-chat' ),
				'options'     => array(
					'all'     => __( 'همه صفحات (به‌جز موارد مستثنی)', 'modir20-smart-chat' ),
					'include' => __( 'فقط صفحات انتخاب‌شده', 'modir20-smart-chat' ),
				),
				'description' => __( 'در حالت «فقط صفحات انتخاب‌شده»، شناسه‌ها و الگوهای مسیر زیر تعیین‌کننده هستند.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'checkbox_list',
			'settings[post_types]',
			$settings['post_types'],
			array(
				'label'       => __( 'انواع محتوا', 'modir20-smart-chat' ),
				'options'     => $options,
				'description' => __( 'در حالت «همه صفحات»، ویجت فقط در همین انواع محتوا (و صفحات عمومی) نمایش داده می‌شود.', 'modir20-smart-chat' ),
			)
		);

		echo '<input type="hidden" name="settings[post_types][]" value="">';

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'شامل / مستثنی', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'text',
			'settings[include_ids]',
			$settings['include_ids'],
			array(
				'label'       => __( 'شناسه صفحات مجاز', 'modir20-smart-chat' ),
				'placeholder' => '12, 48, 157',
				'description' => __( 'شناسه نوشته/برگه/محصول را با کاما جدا کنید.', 'modir20-smart-chat' ),
				'dir'         => 'ltr',
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[exclude_ids]',
			$settings['exclude_ids'],
			array(
				'label'       => __( 'شناسه صفحات مستثنی', 'modir20-smart-chat' ),
				'placeholder' => '8, 21',
				'description' => __( 'این صفحات هرگز ویجت را نمایش نمی‌دهند.', 'modir20-smart-chat' ),
				'dir'         => 'ltr',
			)
		);

		Modir20_SC_Admin::field(
			'textarea',
			'settings[include_paths]',
			$settings['include_paths'],
			array(
				'label'       => __( 'مسیرهای مجاز', 'modir20-smart-chat' ),
				'rows'        => 4,
				'dir'         => 'ltr',
				'description' => __( 'هر مسیر در یک خط. کاراکتر * مجاز است، مثلاً <code>product/*</code>', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'textarea',
			'settings[exclude_paths]',
			$settings['exclude_paths'],
			array(
				'label'       => __( 'مسیرهای مستثنی', 'modir20-smart-chat' ),
				'rows'        => 5,
				'dir'         => 'ltr',
				'description' => __( 'مثلاً <code>checkout*</code> یا <code>my-account*</code>. مسیرهای ووکامرس به‌طور پیش‌فرض مستثنی شده‌اند.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::form_submit();
	}

	/**
	 * E-mail notification screen.
	 *
	 * @return void
	 */
	public static function render_email() {
		self::guard();

		$settings   = Modir20_SC_Settings::get( 'email' );
		$recipients = (string) $settings['recipients'];
		$effective  = Modir20_SC_Notifications::recipients();

		Modir20_SC_Admin::page_header(
			__( 'اعلان‌های ایمیلی', 'modir20-smart-chat' ),
			__( 'اطلاع‌رسانی خودکار شروع گفتگو و یادآوری گفتگوهای بی‌پاسخ', 'modir20-smart-chat' )
		);

		Modir20_SC_Admin::form_open( 'email' );

		Modir20_SC_Admin::card_open( __( 'اعلان شروع گفتگو', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[enabled]',
			$settings['enabled'],
			array(
				'label' => __( 'ارسال ایمیل هنگام شروع گفتگوی جدید', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[recipients]',
			$recipients,
			array(
				'label'       => __( 'ایمیل‌های دریافت‌کننده', 'modir20-smart-chat' ),
				'placeholder' => 'support@modir20.ir, admin@modir20.ir',
				'description' => __( 'چند آدرس را با کاما جدا کنید. اگر خالی بماند، ایمیل مدیر سایت استفاده می‌شود.', 'modir20-smart-chat' ),
				'dir'         => 'ltr',
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[subject]',
			$settings['subject'],
			array(
				'label'       => __( 'موضوع ایمیل', 'modir20-smart-chat' ),
				'description' => __( 'متغیرها: <code>{site_name}</code>، <code>{conversation_id}</code>، <code>{visitor_name}</code>', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[from_name]',
			$settings['from_name'],
			array(
				'label' => __( 'نام فرستنده (اختیاری)', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'email',
			'settings[from_email]',
			$settings['from_email'],
			array(
				'label'       => __( 'ایمیل فرستنده (اختیاری)', 'modir20-smart-chat' ),
				'description' => __( 'باید با دامنه سایت هم‌خوان باشد تا ایمیل‌ها اسپم نشوند.', 'modir20-smart-chat' ),
				'dir'         => 'ltr',
			)
		);

		echo '<p class="m20sc-note">' . esc_html__( 'ایمیل‌ها با wp_mail() ارسال می‌شوند؛ برای تحویل مطمئن، افزونه SMTP یا سرویس تراکنشی سرور خود را فعال کنید.', 'modir20-smart-chat' ) . '</p>';

		if ( ! empty( $effective ) ) {
			echo '<p class="m20sc-help">' . esc_html__( 'دریافت‌کنندگان فعلی:', 'modir20-smart-chat' ) . ' <span dir="ltr">' . esc_html( implode( ', ', $effective ) ) . '</span></p>';
		}

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'یادآوری گفتگوهای بی‌پاسخ', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[unanswered_enabled]',
			$settings['unanswered_enabled'],
			array(
				'label' => __( 'ارسال یادآوری برای گفتگوهای بی‌پاسخ', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'number',
			'settings[unanswered_after_hours]',
			$settings['unanswered_after_hours'],
			array(
				'label'       => __( 'پس از چند ساعت بدون پاسخ؟', 'modir20-smart-chat' ),
				'min'         => 1,
				'max'         => 168,
				'description' => __( 'بررسی به‌صورت ساعتی توسط WP-Cron انجام می‌شود و برای هر گفتگو فقط یک یادآوری ارسال می‌گردد.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::form_submit();
	}

	/**
	 * General settings screen.
	 *
	 * @return void
	 */
	public static function render_general() {
		self::guard();

		$settings = Modir20_SC_Settings::get( 'general' );

		Modir20_SC_Admin::page_header(
			__( 'تنظیمات عمومی', 'modir20-smart-chat' ),
			__( 'فعال‌سازی، زبان، امنیت، محدودیت نرخ و نگهداری داده', 'modir20-smart-chat' )
		);

		Modir20_SC_Admin::form_open( 'general' );

		Modir20_SC_Admin::card_open( __( 'وضعیت و زبان', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[enabled]',
			$settings['enabled'],
			array(
				'label' => __( 'ویجت گفتگو در سایت فعال باشد', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'select',
			'settings[language]',
			$settings['language'],
			array(
				'label'       => __( 'زبان ویجت', 'modir20-smart-chat' ),
				'options'     => array(
					'auto' => __( 'خودکار (بر اساس زبان سایت و مرورگر)', 'modir20-smart-chat' ),
					'fa'   => __( 'فارسی (RTL)', 'modir20-smart-chat' ),
					'en'   => __( 'English (LTR)', 'modir20-smart-chat' ),
				),
				'description' => __( 'زبان پیش‌فرض متن‌های ویجت و جهت صفحه را تعیین می‌کند.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::field(
			'text',
			'settings[capability]',
			$settings['capability'],
			array(
				'label'       => __( 'دسترسی مدیریت', 'modir20-smart-chat' ),
				'description' => __( 'قابلیت وردپرس مورد نیاز برای مشاهده و مدیریت گفتگوها. پیش‌فرض: <code>manage_options</code>', 'modir20-smart-chat' ),
				'dir'         => 'ltr',
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'امنیت و محدودیت نرخ', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'number',
			'settings[max_message_length]',
			$settings['max_message_length'],
			array(
				'label' => __( 'حداکثر طول هر پیام (نویسه)', 'modir20-smart-chat' ),
				'min'   => 100,
				'max'   => 5000,
			)
		);

		Modir20_SC_Admin::field(
			'number',
			'settings[rate_messages_per_minute]',
			$settings['rate_messages_per_minute'],
			array(
				'label' => __( 'حداکثر پیام در دقیقه (هر بازدیدکننده)', 'modir20-smart-chat' ),
				'min'   => 1,
				'max'   => 60,
			)
		);

		Modir20_SC_Admin::field(
			'number',
			'settings[rate_conversations_per_hour]',
			$settings['rate_conversations_per_hour'],
			array(
				'label' => __( 'حداکثر گفتگوی جدید در ساعت (هر IP)', 'modir20-smart-chat' ),
				'min'   => 1,
				'max'   => 60,
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::card_open( __( 'نگهداری و حذف داده', 'modir20-smart-chat' ) );

		Modir20_SC_Admin::field(
			'number',
			'settings[retention_days]',
			$settings['retention_days'],
			array(
				'label'       => __( 'مدت نگهداری گفتگوها (روز)', 'modir20-smart-chat' ),
				'min'         => 0,
				'max'         => 3650,
				'description' => __( 'صفر یعنی نگهداری دائمی. گفتگوهای قدیمی‌تر از این بازه به‌صورت ساعتی با WP-Cron حذف می‌شوند و با ذخیرهٔ همین صفحه یک‌بار همین حالا پاک می‌شوند.', 'modir20-smart-chat' ),
			)
		);

		$last_run = Modir20_SC_Cron::last_run();

		if ( Modir20_SC_Cron::cron_disabled() ) {
			echo '<p class="m20sc-note m20sc-note--warn">' . esc_html__( 'WP-Cron در wp-config.php غیرفعال است؛ حذف خودکار هرگز اجرا نمی‌شود. با ذخیرهٔ همین تنظیمات یا دکمهٔ «پاک‌سازی محدود» در فهرست گفتگوها، حذف را دستی اجرا کنید.', 'modir20-smart-chat' ) . '</p>';
		} elseif ( $last_run > 0 ) {
			echo '<p class="m20sc-help">' . esc_html( sprintf( /* translators: %s: human readable time difference. */ __( 'آخرین اجرای خودکار: %s پیش. این زمان‌بندی به WP-Cron و بازدید سایت وابسته است.', 'modir20-smart-chat' ), human_time_diff( $last_run ) ) ) . '</p>';
		} else {
			echo '<p class="m20sc-help">' . esc_html__( 'هنوز اجرای خودکاری ثبت نشده است؛ تا اولین اجرای WP-Cron حذف خودکار انجام نمی‌شود.', 'modir20-smart-chat' ) . '</p>';
		}

		Modir20_SC_Admin::field(
			'checkbox',
			'settings[delete_data_on_uninstall]',
			$settings['delete_data_on_uninstall'],
			array(
				'label'       => __( 'هنگام حذف افزونه، همه گفتگوها و تنظیمات پاک شوند', 'modir20-smart-chat' ),
				'description' => __( 'اگر غیرفعال باشد، داده‌ها برای نصب مجدد حفظ می‌شوند.', 'modir20-smart-chat' ),
			)
		);

		Modir20_SC_Admin::card_close();

		Modir20_SC_Admin::form_submit();
	}
}
