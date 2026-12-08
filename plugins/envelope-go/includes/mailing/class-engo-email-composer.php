<?php defined( 'WPINC' ) || exit;

/**
 * Составитель email-писем: собирает тело письма из HTML-шаблона и контента.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.7.0 (25-10-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Составитель email-писем: собирает тело письма из HTML-шаблона и контента.
 *
 * Поддерживает плейсхолдеры:
 *   {ENGO_EMAIL_CONTENT} → заменяется на post_content
 *   {ENGO_EMAIL_PIXEL}   → заменяется на <img> с токеном
 *   {ENGO_EMAIL_UNSUBSCRIBE_LINK} → заменяется на ссылку отписки
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Email_Composer {

	/**
	 * Путь к файлу HTML-шаблона.
	 *
	 * @var string
	 */
	private $template_file;

	/**
	 * Содержимое письма (post_content + шорткоды).
	 *
	 * @var string
	 */
	private $content;

	/**
	 * Ссылка на отписку.
	 *
	 * @var string
	 */
	private $unsubscribe_url;

	/**
	 * Токен отслеживания (если не указан — сгенерируем).
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Инициализация.
	 *
	 * @param string $template_file   Путь к .html-файлу (например: `email-default-template.html`).
	 * @param string $content         Содержимое письма (post_content).
	 * @param string $unsubscribe_url Ссылка на отписку.
	 * @param string $token           Токен отслеживания (опционально).
	 */
	public function __construct( string $template_file, string $content, string $unsubscribe_url, string $token ) {

		$this->template_file = $template_file;
		$this->content = $content;
		$this->unsubscribe_url = $unsubscribe_url;
		$this->token = $token;

	}

	/**
	 * Составляет финальное тело письма.
	 *
	 * @return string HTML для wp_mail()
	 */
	public function compose(): string {

		$html = $this->load_template();

		// Подменяем {ENGO_EMAIL_CONTENT}
		$html = str_replace( '{ENGO_EMAIL_CONTENT}', $this->content, $html );

		// Подставляем пиксель трекинга
		$pixel_html = $this->get_tracking_pixel_html();
		$html = str_replace( '{ENGO_EMAIL_PIXEL}', $pixel_html, $html );

		// Подставляем отписку
		$html = $this->insert_unsubscribe_link( $html, $this->unsubscribe_url );

		return $html;

	}

	/**
	 * Загружает HTML-шаблон из файла.
	 *
	 * @return string
	 */
	private function load_template(): string {

		if ( ! file_exists( $this->template_file ) ) {
			error_log( 'ENGO_Email_Composer: template not found — ' . $this->template_file );
			// Если файл не найден — возвращаем заглушку
			return '<html><body>{ENGO_EMAIL_CONTENT}</body></html>';
		}

		return file_get_contents( $this->template_file );

	}

	/**
	 * Возвращает HTML для пикселя трекинга.
	 *
	 * @return string
	 */
	private function get_tracking_pixel_html(): string {

		$pixel_url = ENGO_Email_Tracker::get_tracking_pixel_url( $this->get_token() );
		return '<!-- Tracking pixel -->' . PHP_EOL . '<img src="' . $this->unescape_amp( esc_url( $pixel_url ) ) . '" width="1" height="1" alt="" style="display:none;" />';

	}

	/**
	 * Вставляет ссылку отписки.
	 *
	 * Если в шаблоне есть {ENGO_EMAIL_UNSUBSCRIBE_LINK}, заменяем её.
	 * Иначе — добавляем перед </body>.
	 *
	 * @param string $html
	 * @param string $unsubscribe_url
	 * 
	 * @return string
	 */
	private function insert_unsubscribe_link( string $html, string $unsubscribe_url ): string {

		$unsubscribe_html = sprintf(
			'<!-- Unsubscribe блок -->' . PHP_EOL
			. '<div style="text-align:center; margin-top:30px; font-size:12px; color:#999; line-height:1.4; padding-bottom:20px;">' . PHP_EOL
			. '<a href="%s" style="color: #999; text-decoration: underline;">%s</a>' . PHP_EOL
			. '<br/>' . PHP_EOL . '<small style="color: #bbb;">%s</small>' . PHP_EOL
			. '</div>' . PHP_EOL,
			$this->unescape_amp( esc_url( $unsubscribe_url ) ),
			esc_html__( 'Unsubscribe from the mailing list', 'envelope-go' ),
			esc_html__( 'If the emails arrive too often or are no longer needed, you can unsubscribe', 'envelope-go' )
		);

		// Если есть плейсхолдер {ENGO_EMAIL_UNSUBSCRIBE_LINK} — заменяем его
		if ( stripos( $html, '{ENGO_EMAIL_UNSUBSCRIBE_LINK}' ) !== false ) {
			return str_ireplace( '{ENGO_EMAIL_UNSUBSCRIBE_LINK}', $unsubscribe_html, $html );
		}

		// Иначе — вставляем перед </body>
		if ( stripos( $html, '</body>' ) !== false ) {
			return str_ireplace( '</body>', $unsubscribe_html . '</body>', $html );
		}

		return $html . $unsubscribe_html; // fallback

	}

	/**
	 * Получает токен трекинга.
	 *
	 * @return string
	 */
	public function get_token(): string {
		return $this->token;
	}

	/**
	 * Возвращает URL с обычными амперсандами (вместо &#038; и &amp;).
	 *
	 * @param string $url URL после esc_url().
	 *
	 * @return string
	 */
	private function unescape_amp( string $url ) {

		return str_replace( [ '&#038;', '&amp;' ], '&', $url );

	}

}
