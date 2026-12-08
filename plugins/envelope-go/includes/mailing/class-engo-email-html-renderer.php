<?php defined( 'WPINC' ) || exit;

/**
 * Класс для подготовки HTML из Gutenberg для email.
 *
 * @link       https://icopydoc.ru
 * @since      0.4.0
 * @version    0.7.0 (25-10-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Класс для подготовки HTML из Gutenberg для email.
 *
 * Обрабатывает сырой HTML (с комментариями <!-- wp:... -->),
 * удаляет ненужные классы, конвертирует <button> в <a>,
 * применяет inline-стили и адаптирует для email-клиентов.
 *
 * @since      0.4.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Email_Html_Renderer {

	/**
	 * Маппинг названий цветов Gutenberg → HEX.
	 * 
	 * @var array
	 */
	protected $color_map = [
		'vivid-red' => '#bd2222',
		'vivid-cyan-blue' => '#0073aa',
		'pale-cyan-blue' => '#72a8bf',
		'vivid-purple' => '#9b59b6',
		'white' => '#ffffff',
		'black' => '#000000',
		'light-gray' => '#f0f0f0',
		'dark-gray' => '#333333'
	];

	/**
	 * Базовая палитра Gutenberg — фолбэк, если цвета нет в $color_map.
	 * 
	 * @var array
	 */
	protected $default_wp_palette = [
		'black' => '#000000',
		'cyan-bluish-gray' => '#abb8c3',
		'white' => '#ffffff',
		'pale-pink' => '#f78da7',
		'vivid-red' => '#cf2e2e',
		'luminous-vivid-orange' => '#ff6900',
		'luminous-vivid-amber' => '#fcb900',
		'light-green-cyan' => '#7bdcb5',
		'vivid-green-cyan' => '#00d084',
		'pale-cyan-blue' => '#8ed1fc',
		'vivid-cyan-blue' => '#0693e3',
		'vivid-purple' => '#9b51e0'
	];

	/**
	 * Поддерживаемые блоки (опционально — расширяемый список).
	 *
	 * @var array
	 */
	protected $supported_blocks = [
		'heading' => 'render_heading',
		'paragraph' => 'render_paragraph',
		'quote' => 'render_quote',
		'separator' => 'render_separator',
		'image' => 'render_image',
		'buttons' => 'render_buttons',
		'button' => 'render_button',
		'list' => 'render_list',
		'lisitem' => 'render_list_item'
	];

	/**
	 * Резолвит имя цвета Gutenberg или HEX → HEX.
	 * 
	 * @return string
	 */
	private function resolve_color( string $value ) {

		if ( '' === $value ) {
			return '';
		}
		if ( isset( $this->color_map[ $value ] ) ) {
			return $this->color_map[ $value ];
		}
		if ( isset( $this->default_wp_palette[ $value ] ) ) {
			return $this->default_wp_palette[ $value ];
		}
		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ) {
			return $value;
		}
		return '';

	}

	/**
	 * Основной метод: принимает сырой HTML и возвращает email-HTML.
	 * 
	 * @param string $html Сырой HTML из post_content.
	 * 
	 * @return string Готовый к использованию в email HTML.
	 */
	public function render( string $html ) {

		if ( empty( $html ) ) {
			return '';
		}

		$html = preg_replace( '/<!-- wp:list-item(\s|-->)/', '<!-- wp:lisitem$1', $html );
		$html = preg_replace( '/<!-- \/wp:list-item -->/', '<!-- /wp:lisitem -->', $html );


		$all_blocks_arr = $this->find_all_gutenberg_blocks( $html );

		if ( empty( $all_blocks_arr ) ) {
			return $html;
		}

		$email_html = '';
		for ( $i = 0; $i < count( $all_blocks_arr ); $i++ ) {

			$curient_block = $all_blocks_arr[ $i ];
			if ( empty( $curient_block ) ) {
				continue;
			}
			// $render_method_name = 'render_' . $curient_block['name'];
			$render_method_name = '';
			if ( isset( $this->supported_blocks[ $curient_block['name'] ] ) ) {
				$render_method_name = $this->supported_blocks[ $curient_block['name'] ];
			}

			if ( ! method_exists( $this, $render_method_name ) ) {
				// Если метод не найден — возвращаем блок как есть (без изменений)
				// Это важно: не ломаем письмо, если блок не поддерживается
				continue;
			}
			$email_html .= $this->$render_method_name( $curient_block['html_content'], $curient_block['json_attributes'] );

		}
		// Добавляем удаление Gutenberg-комментариев
		$email_html = $this->remove_gutenberg_comments( $email_html );
		return trim( $email_html );

	}

	/**
	 * Находит все блоки Gutenberg в HTML и возвращает их в виде массива.
	 * 
	 * @param string $html
	 * @param array $result_arr
	 * 
	 * @return array {array{name: string, full_block: string, json_attributes: string, html_content: string}, array{...}}
	 */
	public function find_all_gutenberg_blocks( string $html, array $result_arr = [] ) {

		$html_left = $html;
		$pos_open = stripos( $html_left, '<!-- wp:' );

		while ( $pos_open !== false ) {
			// Извлекаем имя блока
			if ( preg_match( '/<!--\s*wp:([a-zA-Z0-9-]+)/i', substr( $html_left, $pos_open ), $m ) ) {
				$block_name = $m[1];
				$closing_tag = '<!-- /wp:' . $block_name . ' -->';

				// Ищем соответствующий закрывающий тег с учётом вложенности
				$full_block = $this->find_matching_block( $html_left, $pos_open, $block_name );

				if ( $full_block !== false ) {
					// Извлекаем атрибуты
					$json_attributes = $this->extract_attributes( $full_block, $block_name );

					// Извлекаем контент (между открывающим и закрывающим тегами)
					$html_content = $this->extract_content( $full_block, $block_name );

					$result_arr[] = [
						'name' => $block_name,
						'full_block' => trim( $full_block ),
						'json_attributes' => $json_attributes,
						'html_content' => $html_content
					];

					// Сдвигаем указатель после полного блока
					$html_left = substr( $html_left, $pos_open + strlen( $full_block ) );
					$pos_open = stripos( $html_left, '<!-- wp:' );
				} else {
					break; // Не нашли соответствующий закрывающий тег
				}
			} else {
				break;
			}
		}

		return $result_arr;

	}

	/**
	 * Находит полный блок Gutenberg (от открывающего комментария до соответствующего закрывающего),
	 * учитывая вложенные блоки с тем же именем.
	 *
	 * Метод использует алгоритм счётчика глубины (stack-based) для корректного сопоставления
	 * открывающих и закрывающих тегов при наличии вложенных блоков одного типа.
	 *
	 * Например, для HTML:
	 * <!-- wp:list -->
	 *   <!-- wp:list-item -->...<!-- /wp:list-item -->
	 *   <!-- wp:list-item -->...<!-- /wp:list-item -->
	 * <!-- /wp:list -->
	 *
	 * при поиске блока `list` будет найден весь блок от первого `<!-- wp:list` до последнего `<!-- /wp:list`,
	 * при этом вложенные `list-item` не повлияют на глубину поиска для `list`.
	 *
	 * ВАЖНО: Метод чувствителен к порядку блоков и не различает `wp:list` и `wp:list-item`,
	 * если искать по подстроке `<!-- wp:list` — из-за использования `stripos()`.
	 * Поэтому перед использованием рекомендуется предварительно заменить `list-item` на `lisitem`
	 * (без дефиса), чтобы избежать коллизий имён.
	 *
	 * @param string $html       Исходный HTML-контент, содержащий блоки Gutenberg.
	 * @param int    $start_pos  Позиция в строке, с которой начинается поиск (обычно — позиция `<!-- wp:...`).
	 * @param string $block_name Имя блока (например: `list`, `paragraph`, `lisitem` и т.д.).
	 *
	 * @return string|false Полный найденный блок (включая открывающий и закрывающий комментарии)
	 *                      или `false`, если соответствующий закрывающий тег не найден.
	 */
	public function find_matching_block( string $html, int $start_pos, string $block_name ) {

		$opening_tag = '<!-- wp:' . $block_name;
		$closing_tag = '<!-- /wp:' . $block_name . ' -->';

		$depth = 0;
		$current_pos = $start_pos;

		while ( true ) {
			$next_open = stripos( $html, $opening_tag, $current_pos );
			$next_close = stripos( $html, $closing_tag, $current_pos );

			// Если нет больше тегов — ошибка
			if ( $next_open === false && $next_close === false ) {
				return false;
			}

			// Если закрывающий тег идёт раньше открывающего или открывающего нет
			if ( $next_close !== false && ( $next_open === false || $next_close < $next_open ) ) {
				$depth--;
				if ( $depth === 0 ) {
					// Нашли соответствующий закрывающий тег
					return substr( $html, $start_pos, $next_close + strlen( $closing_tag ) - $start_pos );
				}
				$current_pos = $next_close + 1;
			} else {
				// Нашли открывающий тег — увеличиваем глубину
				$depth++;
				$current_pos = $next_open + 1;
			}
		}

	}

	/**
	 * Извлекает JSON-атрибуты из комментария Gutenberg-блока.
	 *
	 * Метод ищет JSON-объект между `<!-- wp:block_name` и `-->` и возвращает его как строку.
	 * Используется для получения настроек блока, таких как цвета, выравнивание, размеры и т.д.
	 *
	 * Например, для:
	 * <!-- wp:paragraph {"align":"center","textColor":"vivid-red"} -->
	 *
	 * вернёт: `{"align":"center","textColor":"vivid-red"}`
	 *
	 * Если атрибутов нет (пустой объект `{}` или отсутствует JSON) — возвращает пустую строку.
	 *
	 * @param string $block_content Полный HTML-блок Gutenberg (включая комментарии `<!-- wp:... -->`).
	 * @param string $block_name    Имя блока (например: `paragraph`, `image`, `lisitem`).
	 *
	 * @return string JSON-строка атрибутов (без пробелов и лишних символов) или пустая строка,
	 *                если атрибуты не найдены или JSON-объект некорректен.
	 */
	public function extract_attributes( string $block_content, string $block_name ) {

		// Ищем начало тега блока
		$opening_tag_start = strpos( $block_content, '<!-- wp:' . $block_name );
		if ( $opening_tag_start === false ) {
			return '';
		}

		// Позиция сразу после имени блока — начало потенциальных атрибутов
		$attrs_start = $opening_tag_start + strlen( '<!-- wp:' . $block_name );

		// Находим конец открывающего тега (позицию '-->')
		$opening_tag_end = strpos( $block_content, '-->', $attrs_start );
		if ( $opening_tag_end === false ) {
			return '';
		}

		// Извлекаем подстроку между именем блока и '-->' — это может быть JSON или пустая строка
		$potential_attrs = substr( $block_content, $attrs_start, $opening_tag_end - $attrs_start );
		$potential_attrs = trim( $potential_attrs );

		// Если строка не начинается с '{', значит, атрибутов нет
		if ( empty( $potential_attrs ) || $potential_attrs[0] !== '{' ) {
			return '';
		}

		// Ищем конец JSON-объекта внутри этой подстроки
		$json_end = $this->find_json_end( $potential_attrs, 0 );
		if ( $json_end === -1 ) {
			return ''; // Некорректный JSON — нет закрывающей скобки
		}

		// Возвращаем только JSON-часть
		return substr( $potential_attrs, 0, $json_end + 1 );

	}

	/**
	 * Находит позицию закрывающей скобки `}` JSON-объекта, начиная с указанной позиции.
	 *
	 * Используется для безопасного определения границ JSON-объекта внутри строки,
	 * учитывая вложенные объекты и строки (где символы `{`, `}`, `"` не должны считаться границами).
	 *
	 * Алгоритм:
	 * - Считает глубину вложенности: `depth++` при `{`, `depth--` при `}`
	 * - При `depth === 0` возвращает индекс закрывающей скобки
	 * - Корректно игнорирует символы внутри строк (включая экранированные кавычки `\"`)
	 *
	 * Например:
	 * - для `'{"a":{}}'` → вернёт `8` (индекс последнего `}`)
	 * - для `'{"url":"http://x.com"}'` → тоже найдёт `}` несмотря на `:` и `.` в URL
	 *
	 * Используется **только внутри класса** (не публичный метод).
	 *
	 * @param string $str        Строка, содержащая JSON-объект.
	 * @param int    $start_pos  Позиция в строке, с которой начинать поиск (обычно `0`).
	 *
	 * @return int Индекс закрывающей скобки `}` или `-1`, если JSON некорректен.
	 */
	private function find_json_end( string $str, int $start_pos ) {

		$depth = 0;
		$length = strlen( $str );

		for ( $i = $start_pos; $i < $length; $i++ ) {
			$char = $str[ $i ];

			if ( $char === '{' ) {
				$depth++;
			} elseif ( $char === '}' ) {
				$depth--;
				if ( $depth === 0 ) {
					return $i; // Нашли конец JSON-объекта
				}
			}
			// Игнорируем символы внутри строк (чтобы не путать с скобками в значениях)
			elseif ( $char === '"' ) {
				// Пропускаем всю строку до следующего "
				$i++;
				while ( $i < $length && $str[ $i ] !== '"' ) {
					// Учитываем экранированные кавычки
					if ( $str[ $i ] === '\\' && $i + 1 < $length ) {
						$i++;
					}
					$i++;
				}
			}
		}

		return -1; // Не нашли закрывающей скобки — некорректный JSON

	}

	/**
	 * Извлекает HTML-содержимое Gutenberg-блока (без комментариев `<!-- wp:... -->`).
	 *
	 * Метод находит позицию закрывающего комментария `<!-- /wp:block_name -->`
	 * и возвращает всё, что между `-->` и `<!-- /wp:` — то есть, только HTML-контент блока.
	 *
	 * Например, для:
	 * <!-- wp:paragraph {"align":"center"} -->
	 * <p>Текст</p>
	 * <!-- /wp:paragraph -->
	 *
	 * вернёт: `<p>Текст</p>`
	 *
	 * Устаревший метод. Рекомендуется использовать `find_all_gutenberg_blocks()`,
	 * который корректно обрабатывает вложенные блоки и автоматически удаляет комментарии.
	 * Этот метод не удаляет вложенные комментарии `<!-- wp:... -->` из контента.
	 *
	 * @param string $block_content Полный HTML-блок Gutenberg (включая комментарии `<!-- wp:... -->`).
	 * @param string $block_name    Имя блока (например: `paragraph`, `image`, `lisitem`).
	 *
	 * @return string HTML-содержимое блока (без комментариев) или пустая строка, если не удалось извлечь.
	 */
	public function extract_content( string $block_content, string $block_name ) {

		$opening_tag_end = strpos( $block_content, '-->' );
		$closing_tag_start = strrpos( $block_content, '<!-- /wp:' . $block_name . ' -->' );

		if ( $opening_tag_end !== false && $closing_tag_start !== false ) {
			return substr( $block_content, $opening_tag_end + 3, $closing_tag_start - $opening_tag_end - 3 );
		}
		return '';

	}

	/**
	 * Рендерит заголовоки `h1-h6` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_heading( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		$color_map = $this->color_map;

		// Получаем цвета
		$text_color_name = $attrs['textColor'] ?? '';
		$bg_color_name = $attrs['backgroundColor'] ?? '';

		// Заменяем имена цветов на HEX
		$text_hex = isset( $color_map[ $text_color_name ] ) ? $color_map[ $text_color_name ] : '';

		// Если это имя цвета — заменяем на HEX
		$bg_hex = '';
		if ( isset( $color_map[ $bg_color_name ] ) ) {
			$bg_hex = $color_map[ $bg_color_name ];
		} elseif ( $bg_color_name && strlen( $bg_color_name ) === 7 && $bg_color_name[0] === '#' ) {
			// Уже HEX (на всякий случай)
			$bg_hex = $bg_color_name;
		}

		// Формируем итоговые стили
		$styles = [];
		if ( $text_hex )
			$styles[] = "color:{$text_hex}";
		if ( $bg_hex )
			$styles[] = "background-color:{$bg_hex}";

		// Обрабатываем textAlign
		if ( isset( $attrs['style']['typography']['textAlign'] ) ) {
			$styles[] = "text-align:{$attrs['style']['typography']['textAlign']}";
		}

		$font_size = $attrs['fontSize'] ?? '';
		if ( ! empty( $font_size ) ) {
			$css = $this->get_font_size_css( $font_size );
			if ( $css ) {
				$styles[] = $css;
			}
		}

		// Применяем стили только к первому <h> (остальные — как есть)
		$style_str = implode( ';', array_filter( $styles ) );
		if ( $style_str ) {
			$inner_html = preg_replace(
				'/<h([^>]*)>/i',
				'<h$1 style="' . $style_str . '">',
				$inner_html,
				1
			);
		}

		$inner_html = preg_replace( '/(<[^>]+) class="[^"]*"/i', '$1', $inner_html );
		$inner_html = str_replace( '" style="', ';', $inner_html );

		return $inner_html;

	}

	/**
	 * Рендерит абзац `p` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_paragraph( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		$color_map = $this->color_map;

		// Получаем цвета
		$text_color_name = $attrs['textColor'] ?? '';
		$bg_color_name = $attrs['color']['background'] ?? '';

		// Заменяем имена цветов на HEX
		$text_hex = isset( $color_map[ $text_color_name ] ) ? $color_map[ $text_color_name ] : '';
		$bg_hex = $bg_color_name;

		// Если это имя цвета — заменяем на HEX
		if ( isset( $color_map[ $bg_color_name ] ) ) {
			$bg_hex = $color_map[ $bg_color_name ];
		}

		// Формируем итоговые стили
		$styles = [];
		if ( $text_hex )
			$styles[] = "color:{$text_hex}";
		if ( $bg_hex )
			$styles[] = "background-color:{$bg_hex}";

		// Обрабатываем textAlign
		if ( isset( $attrs['style']['typography']['textAlign'] ) ) {
			$styles[] = "text-align:{$attrs['style']['typography']['textAlign']}";
		}

		// Обрабатываем custom CSS
		$custom_css = $attrs['style']['css'] ?? '';
		$custom_styles = [];
		if ( $custom_css ) {
			$rules = array_filter( array_map( 'trim', explode( ';', $custom_css ) ) );
			foreach ( $rules as $rule ) {
				if ( strpos( $rule, ':' ) !== false ) {
					list( $prop, $val ) = array_map( 'trim', explode( ':', $rule, 2 ) );
					$custom_styles[ strtolower( $prop ) ] = $val;
				}
			}
		}
		// Добавляем custom CSS-свойства (приоритет ниже, чем встроенные — можно поменять порядок)
		foreach ( $custom_styles as $prop => $val ) {
			$styles[] = "{$prop}:{$val}";
		}

		// Если в CSS задана max-width или width, и текст выровнен по центру,
		// делаем блок inline-block и центрируем его сам по себе, иначе он займет 100% ширины.
		$has_width = isset( $custom_styles['max-width'] ) || isset( $custom_styles['width'] );
		$has_center_align = false;

		// ? Добавляем отступ снизу по умолчанию, если не задан явно в custom CSS
		// ? Это решит проблему "наложения" следующего блока на этот
		// ? if ( ! isset( $custom_styles['margin-bottom'] ) ) {
		// ? $styles[] = 'margin-bottom: 10px;';
		// ? }

		// Проверяем textAlign еще раз из собранных стилей или атрибутов
		if ( isset( $attrs['style']['typography']['textAlign'] ) ) {
			$text_align_value = $attrs['style']['typography']['textAlign'];
			if ( $text_align_value === 'center' ) {
				$styles[] = 'margin:5px auto;';
			}
		} else {
			$text_align_value = 'auto';
		}
		if ( $has_width ) {
			$styles[] = 'display:inline-block;';
		}

		$font_size = $attrs['fontSize'] ?? '';
		if ( ! empty( $font_size ) ) {
			$css = $this->get_font_size_css( $font_size );
			if ( $css ) {
				$styles[] = $css;
			}
		}

		// Применяем стили только к первому <p> (остальные — как есть)
		$style_str = implode( ';', array_filter( $styles ) );
		if ( $style_str ) {
			$inner_html = preg_replace(
				'/<p([^>]*)>/i',
				'<p$1 style="' . $style_str . '">',
				$inner_html,
				1
			);
		}

		$inner_html = preg_replace( '/(<[^>]+) class="[^"]*"/i', '$1', $inner_html );
		$inner_html = str_replace( '" style="', ';', $inner_html );

		// Если блок должен быть центрирован как inline-block, оборачиваем его в div с text-align: center
		// Это гарантирует работу в почтовых клиентах, где родитель может не иметь text-align: center
		if ( $has_width ) {
			$inner_html = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:20px 0;">' . PHP_EOL
				. '<tbody>' . PHP_EOL
				. '<tr>' . PHP_EOL
				. '<td class="mobile-padding" style="padding:20px; text-align:' . $text_align_value . ';">' . PHP_EOL
				. $inner_html . PHP_EOL
				. '</td>' . PHP_EOL
				. ' </tr>' . PHP_EOL
				. '</tbody>' . PHP_EOL
				. '</table>' . PHP_EOL;
			//	$inner_html = '<div style="text-align:' . $text_align_value . ';">' . $inner_html . '</div>';
		}
		return $inner_html;

	}

	/**
	 * Рендерит блок цитаты `blockquote` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <blockquote>...</blockquote>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_quote( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		// Ищем вложенные блоки (например, wp:paragraph внутри wp:quote)
		$inner_blocks = $this->find_all_gutenberg_blocks( $inner_html );

		$child_text_color = '';
		$child_bg_color = '';
		$child_font_size = '';

		foreach ( $inner_blocks as $block ) {
			if ( 'paragraph' === $block['name'] ) {
				$child_attrs = json_decode( $block['json_attributes'], true );
				if ( json_last_error() === JSON_ERROR_NONE ) {
					$child_text_color = $child_attrs['textColor'] ?? $child_text_color;
					$child_bg_color = $child_attrs['backgroundColor'] ?? $child_bg_color;
					$child_font_size = $child_attrs['fontSize'] ?? $child_font_size;
				}
			}
		}

		// Цвета
		$text_hex = '';
		if ( isset( $this->color_map[ $child_text_color ] ) ) {
			$text_hex = $this->color_map[ $child_text_color ];
		}

		$bg_hex = '';
		if ( isset( $this->color_map[ $child_bg_color ] ) ) {
			$bg_hex = $this->color_map[ $child_bg_color ];
		} elseif ( $child_bg_color && strlen( $child_bg_color ) === 7 && $child_bg_color[0] === '#' ) {
			$bg_hex = $child_bg_color;
		}

		// Стили для blockquote
		$styles = [];
		$styles[] = 'border-left:3px solid ' . ( $text_hex ? $text_hex : '#cccccc' ) . ';';
		$styles[] = 'padding: 8px 12px;';
		if ( $bg_hex ) {
			$styles[] = 'background-color:' . $bg_hex . ';';
		}
		if ( $text_hex ) {
			$styles[] = 'color:' . $text_hex . ';';
		}

		// fontSize
		if ( ! empty( $child_font_size ) ) {
			$css = $this->get_font_size_css( $child_font_size );
			if ( $css ) {
				$styles[] = $css;
			}
		}

		$style_str = ! empty( $styles ) ? ' style="' . implode( '; ', $styles ) . '"' : '';

		// Удаляем классы WordPress из blockquote
		$inner_html = preg_replace( '/<blockquote[^>]*>/i', '<blockquote' . $style_str . '>', $inner_html );
		$inner_html = preg_replace( '/ class="[^"]*"/i', '', $inner_html );

		return $inner_html;

	}

	/**
	 * Рендерит разделитель `hr` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_separator( string $inner_html, string $attrs_json_str ) {

		// Парсим JSON-атрибуты
		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		// 1. Inline-стили у <hr> (есть только если цвет задан произвольным HEX)
		preg_match( '/<hr[^>]*style="([^"]*)"[^>]*>/i', $inner_html, $hr_style_match );
		$style_str = $hr_style_match[1] ?? '';

		// Парсим style="background-color:...;color:...;"
		$inline_styles = [];
		preg_match_all( '/([a-z-]+)\s*:\s*([^;]+)/i', $style_str, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$inline_styles[ strtolower( trim( $match[1] ) ) ] = trim( $match[2] );
		}

		// Ширина
		$width_value = 'width:100%;max-width:660px;';
		if ( 'is-style-wide' === ( $attrs['className'] ?? '' ) ) {
			$width_value = 'width:100%;';
		}

		// 2. Цвет линии: inline style → backgroundColor → style.color.background → класс has-*-background-color
		$text_color = $inline_styles['color'] ?? '';
		if ( ! $text_color ) {
			$text_color = $this->resolve_color( $attrs['textColor'] ?? '' );
		}
		if ( ! $text_color ) {
			$text_color = $this->resolve_color( $attrs['style']['color']['text'] ?? '' );
		}
		if ( ! $text_color && preg_match( '/has-([a-z0-9-]+)-color(?![a-z-])/i', $inner_html, $m ) ) {
			$text_color = $this->resolve_color( $m[1] );
		}

		$bg_color = $inline_styles['background-color'] ?? '';
		if ( ! $bg_color ) {
			$bg_color = $this->resolve_color( $attrs['backgroundColor'] ?? '' );
		}
		if ( ! $bg_color ) {
			$bg_color = $this->resolve_color( $attrs['style']['color']['background'] ?? '' );
		}
		if ( ! $bg_color && preg_match( '/has-([a-z0-9-]+)-background-color/i', $inner_html, $m ) ) {
			$bg_color = $this->resolve_color( $m[1] );
		}

		// Ветка «точек»
		$class_name = (string) ( $attrs['className'] ?? '' );
		$is_dots = ( strpos( $class_name, 'is-style-dots' ) !== false )
			|| ( strpos( $inner_html, 'is-style-dots' ) !== false );

		if ( $is_dots ) {

			// Точки наследуют цвет текста блока; по умолчанию в Gutenberg это currentColor,
			// в письме задаём нейтрально-серый, если цвет не определён
			$dots_color = $text_color ? $text_color : '#999999';

			$result = '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:20px auto;' . $width_value . '">' . PHP_EOL
				. '<tr>' . PHP_EOL
				. '<td align="center" style="color:' . $dots_color . ';font-family:Arial,Helvetica,sans-serif;font-size:24px;line-height:24px;font-weight:bold;">'
				. '&middot;&nbsp;&nbsp;&middot;&nbsp;&nbsp;&middot;'
				. '</td>' . PHP_EOL
				. '</tr>' . PHP_EOL
				. '</table>' . PHP_EOL;

			return $result;
		}

		// 3. Собираем линию: цветная полоса либо нейтральная линия через border
		if ( $bg_color ) {
			$td_style = 'background-color:' . $bg_color . ';';
			$height = 4;
		} else {
			$td_style = 'border-top:1px solid #cccccc;';
			$height = 1;
		}

		$result = '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:20px auto;' . $width_value . '">' . PHP_EOL
			. '<tr>' . PHP_EOL
			. '<td height="' . $height . '" style="' . $td_style . 'font-size:0;line-height:0;">&nbsp;</td>' . PHP_EOL
			. '</tr>' . PHP_EOL
			. '</table>' . PHP_EOL;

		return $result;

	}

	/**
	 * Рендерит картинку `img` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_image( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		// Извлекаем <img> из inner_html
		$img_tag = '';
		$a_tag = '';

		// Ищем <img ...>
		if ( preg_match( '/<img\s[^>]*>/i', $inner_html, $img_match ) ) {
			$img_tag = $img_match[0];
		}

		// Ищем <a ...> (если есть обёртка)
		if ( preg_match( '/<a\s[^>]*>(.*?)<img[^>]*>(.*?)<\/a>/is', $inner_html, $a_match ) ) {
			$a_tag = $a_match[0];
		}

		// Если есть <a> — парсим href
		$href = '';
		if ( $a_tag && preg_match( '/href="([^"]*)"/i', $a_tag, $href_match ) ) {
			$href = $href_match[1];
		}

		// Парсим class (для align, size и т.д.) — но лучше ориентироваться на атрибуты
		$align = $attrs['align'] ?? 'none';

		// Удаляем class и style из img
		$img_tag = preg_replace( '/\s+class="[^"]*"/i', '', $img_tag );
		$img_tag = preg_replace( '/\s+style="[^"]*"/i', '', $img_tag );
		$img_tag = preg_replace( '/\s+width="\d+"/i', '', $img_tag ); // width="..." → убрать, зададим inline
		$img_tag = preg_replace( '/\s+height="\d+"/i', '', $img_tag );

		// Извлекаем src и alt из img
		$src = '';
		$alt = '';
		if ( preg_match( '/src="([^"]*)"/i', $img_tag, $src_match ) ) {
			$src = esc_url( $src_match[1] );
		}
		if ( preg_match( '/alt="([^"]*)"/i', $img_tag, $alt_match ) ) {
			$alt = esc_attr( $alt_match[1] );
		}

		// Формируем inline-стили
		$styles = [];
		if ( $align === 'center' ) {
			$styles[] = 'display:block; margin:0 auto;';
		} elseif ( $align === 'left' ) {
			$styles[] = 'float:left; margin-right:10px;';
		} elseif ( $align === 'right' ) {
			$styles[] = 'float:right; margin-left:10px;';
		}

		// Получаем размеры изображения
		$dimensions = $this->get_image_dimensions( $src );
		$width_px = $dimensions['width'] ?? 0;
		$height_px = $dimensions['height'] ?? 0;
		// Логика размеров
		if ( $width_px > 0 && $height_px > 0 ) {
			// Максимальная ширина контейнера письма (660px)
			$max_container_width = 660;
			// Если картинка шире контейнера — делаем её responsive (100% ширины родителя)
			if ( $width_px > $max_container_width ) {
				$styles[] = 'max-width: 100%;';
				$styles[] = 'height: auto;';
				// Важно для email: часто нужно явно задать width: 100% или max-width
				$styles[] = 'width: 100%;';
			} else {
				// Если картинка меньше или равна контейнеру — задаем точный размер в пикселях
				// Это предотвращает растягивание маленьких картинок на всю ширину письма
				$styles[] = 'width: ' . $width_px . 'px;';
				$styles[] = 'height: ' . $height_px . 'px;';
				// Добавляем max-width на всякий случай, если верстка сломается
				$styles[] = 'max-width: ' . $width_px . 'px;';
				$styles[] = 'height: auto;'; // height auto сохранит пропорции, если width px будет перекрыт
			}
		} else {
			// Если размеры не удалось определить — используем безопасные стили
			$styles[] = 'max-width: 100%;';
			$styles[] = 'height: auto;';
		}

		// Добавим ширину и высоту (если известны из атрибутов, но они не всегда есть)
		// Можно добавить width="100%" для responsive в email-клиентах, если не задано иное.
		// Для now — оставим размеры как есть, но добавим max-width

		$styles[] = 'max-width:100%; height:auto;';
		$style_str = ! empty( $styles ) ? ' style="' . implode( '; ', $styles ) . '"' : '';

		// Формируем final <img>
		$img_final = '<img class="img-responsive" src="' . $src . '" alt="' . $alt . '"' . $style_str . '>';

		// Если есть ссылка — оборачиваем
		if ( $href && $align !== 'center' ) {
			// Если не центрировано — просто обёртка
			return '<a href="' . $this->unescape_amp( esc_url( $href ) ) . '">' . $img_final . '</a>';
		} elseif ( $href && $align === 'center' ) {
			// Для центрирования ссылки лучше использовать table или <div align="center">
			return '<div style="text-align:center;">' . '<a href="' . $this->unescape_amp( esc_url( $href ) ) . '">' . $img_final . '</a>' . '</div>';
		} else {
			// Без ссылки — просто <img>
			return $img_final;
		}

		/*
		if ( $href ) {
			$img_final = '<a href="' . $this->unescape_amp( esc_url( $href ) ) . '">' . $img_final . '</a>';
		}
		if ( $align === 'center' ) {
			$result = '<!-- Логотип -->' . PHP_EOL
				. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0">' . PHP_EOL
				. '  <tr>' . PHP_EOL
				. '    <td align="' . $align . '">' . PHP_EOL
				. $img_final . PHP_EOL
				. '    </td>' . PHP_EOL
				. '  </tr>' . PHP_EOL
				. '</table>' . PHP_EOL;
		} else {
			return $img_final;
		} 

		return $result;
		*/

	}

	/**
	 * Получает ширину и высоту изображения по URL.
	 * 
	 * @param string $image_url URL изображения.
	 * 
	 * @return array {width: int, height: int} или пустой массив.
	 */
	private function get_image_dimensions( string $image_url ) {

		// Пробуем получить размеры через getimagesize
		$size = @getimagesize( $image_url );

		if ( $size !== false ) {
			return [
				'width' => $size[0],
				'height' => $size[1]
			];
		}

		// Если не удалось (например, внешняя ссылка), пробуем через медиабиблиотеку WordPress
		// Это работает только для загруженных в WP медиафайлов
		$attachment_id = attachment_url_to_postid( $image_url );
		if ( $attachment_id ) {
			$metadata = wp_get_attachment_metadata( $attachment_id );
			if ( $metadata && isset( $metadata['width'], $metadata['height'] ) ) {
				return [
					'width' => $metadata['width'],
					'height' => $metadata['height']
				];
			}
		}

		return [];

	}

	/**
	 * Рендерит блок кнопок с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_buttons( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		$justify_content = $attrs['layout']['justifyContent'] ?? 'center';
		$bg_color_name = $attrs['backgroundColor'] ?? '';
		$bg_hex = '';

		if ( isset( $this->color_map[ $bg_color_name ] ) ) {
			$bg_hex = $this->color_map[ $bg_color_name ];
		} elseif ( $bg_color_name && strlen( $bg_color_name ) === 7 && $bg_color_name[0] === '#' ) {
			$bg_hex = $bg_color_name;
		}

		$container_style = "text-align:{$justify_content};";
		if ( $bg_hex ) {
			$container_style .= "background-color:{$bg_hex};";
		}

		$buttons_html = '';
		$all_button_arr = $this->find_all_gutenberg_blocks( $inner_html );
		for ( $i = 0; $i < count( $all_button_arr ); $i++ ) {

			$curient_block = $all_button_arr[ $i ];
			if ( empty( $curient_block ) ) {
				continue;
			}
			// $render_method_name = 'render_' . $curient_block['name'];
			$render_method_name = '';
			if ( isset( $this->supported_blocks[ $curient_block['name'] ] ) ) {
				$render_method_name = $this->supported_blocks[ $curient_block['name'] ];
			}

			if ( ! method_exists( $this, $render_method_name ) ) {
				// Если метод не найден — возвращаем блок как есть (без изменений)
				// Это важно: не ломаем письмо, если блок не поддерживается
				continue;
			}
			$buttons_html .= $this->$render_method_name( $curient_block['html_content'], $curient_block['json_attributes'] );

		}

		$result = '<!-- Кнопка внизу -->' . PHP_EOL
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="' . $container_style . '">' . PHP_EOL
			. '<tr>' . PHP_EOL
			. '<td class="engo_btn" align="center">' . PHP_EOL . $buttons_html . '</td>' . PHP_EOL
			. '</tr>' . PHP_EOL
			. '</table>' . PHP_EOL;
		return $result; // '<div style="' . $container_style . '">' . $buttons_html . '</div>';

	}

	/**
	 * Рендерит кнопку `button` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_button( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		// 1. Извлекаем тип кнопки: <a> или <button>
		$tag_match = [];
		if ( ! preg_match( '/<(a|button)\s/i', $inner_html, $tag_match ) ) {
			return $inner_html; // fallback
		}
		$tag = strtolower( $tag_match[1] ); // 'a' или 'button'

		// 2. Извлекаем содержимое и href (только для <a>)
		$text = '';
		$href = '';

		if ( $tag === 'a' ) {
			// Ищем <a ...> ... </a>
			if ( ! preg_match( '/<a\s[^>]*>(.*?)<\/a>/is', $inner_html, $a_match ) ) {
				return $inner_html;
			}
			$text = $a_match[1];

			// Извлекаем href
			if ( preg_match( '/href="([^"]*)"/i', $inner_html, $href_match ) ) {
				$href = $href_match[1];
			}
		} else {
			// Ищем <button ...> ... </button>
			if ( ! preg_match( '/<button[^>]*>(.*?)<\/button>/is', $inner_html, $button_match ) ) {
				return $inner_html;
			}
			$text = $button_match[1];
		}

		// 3. Получаем цвета
		$text_color_name = $attrs['textColor'] ?? '';
		$bg_color_name = $attrs['backgroundColor'] ?? '';

		$text_hex = '';
		if ( isset( $this->color_map[ $text_color_name ] ) ) {
			$text_hex = $this->color_map[ $text_color_name ];
		}

		$bg_hex = '';
		if ( isset( $this->color_map[ $bg_color_name ] ) ) {
			$bg_hex = $this->color_map[ $bg_color_name ];
		} elseif ( $bg_color_name && strlen( $bg_color_name ) === 7 && $bg_color_name[0] === '#' ) {
			$bg_hex = $bg_color_name;
		}

		// 4. borderRadius
		$radius = $attrs['style']['border']['radius'] ?? [];
		$radius_str = '';
		if ( ! empty( $radius ) ) {
			$topLeft = $radius['topLeft'] ?? '0';
			$topRight = $radius['topRight'] ?? '0';
			$bottomRight = $radius['bottomRight'] ?? '0';
			$bottomLeft = $radius['bottomLeft'] ?? '0';

			// Убираем px, если нет — добавляем
			$px = function ( $val ) {
				return is_numeric( $val ) ? $val . 'px' : $val;
			};

			$radius_str = sprintf(
				'border-radius:%s %s %s %s;',
				$px( $topLeft ),
				$px( $topRight ),
				$px( $bottomRight ),
				$px( $bottomLeft )
			);
		}

		// 5. textAlign
		$text_align = $attrs['style']['typography']['textAlign'] ?? 'center';

		// 6. Собираем inline-стили
		$styles = [];
		if ( $text_hex ) {
			$styles[] = "color:{$text_hex}";
		}
		if ( $bg_hex ) {
			$styles[] = "background-color:{$bg_hex}";
		}
		if ( $radius_str ) {
			$styles[] = $radius_str;
		}
		// Отступ у кнопки — всегда, а не только при наличии радиуса
		$styles[] = 'padding:10px 20px'; // ! фиксированный отступ у кнопок
		$styles[] = 'display:inline-block';
		$styles[] = 'text-decoration:none';

		// textAlign используется не у кнопки, а у родителя (div), но для кнопки тоже полезно:
		if ( $text_align && $text_align !== 'center' ) {
			$styles[] = "text-align:{$text_align}";
		}

		// 7. Формируем итоговый тег
		$style_str = ' style="' . implode( '; ', array_filter( $styles ) ) . '"';

		// Удаляем все классы (для email)
		$inner_html = preg_replace( '/ class="[^"]*"/i', '', $inner_html );

		if ( $tag === 'a' ) {
			$btn_html = '<a href="' . $this->unescape_amp( esc_url( $href ) ) . '"' . $style_str . '>' . $text . '</a>';
		} else {
			$btn_html = '<button' . $style_str . '>' . $text . '</button>';
		}

		// Удаляем лишние style= (оставляем только наш)
		$btn_html = preg_replace( '/ style="[^"]*"/i', '', $btn_html );
		$btn_html = preg_replace( '/(<[^>]+)>/i', '$1' . $style_str . '>', $btn_html, 1 );

		return $btn_html;

	}

	/**
	 * Рендерит список `ul-ol` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_list( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		// Извлекаем цвета для всего списка
		$text_color_name = $attrs['textColor'] ?? '';
		$bg_color_name = $attrs['backgroundColor'] ?? '';

		$text_hex = '';
		if ( isset( $this->color_map[ $text_color_name ] ) ) {
			$text_hex = $this->color_map[ $text_color_name ];
		}

		$bg_hex = '';
		if ( isset( $this->color_map[ $bg_color_name ] ) ) {
			$bg_hex = $this->color_map[ $bg_color_name ];
		} elseif ( $bg_color_name && strlen( $bg_color_name ) === 7 && $bg_color_name[0] === '#' ) {
			$bg_hex = $bg_color_name;
		}

		// Собираем стили
		$styles = [];
		if ( $bg_hex ) {
			$styles[] = "background-color:{$bg_hex}";
		}

		$style_str = ! empty( $styles ) ? ' style="' . implode( '; ', $styles ) . '"' : '';

		// Удаляем все классы и атрибуты
		$inner_html = preg_replace( '/<ul[^>]*>/i', '<ul' . $style_str . '>', $inner_html );
		$inner_html = preg_replace( '/<ol[^>]*>/i', '<ol' . $style_str . '>', $inner_html );
		$inner_html = preg_replace( '/ class="[^"]*"/i', '', $inner_html );

		// Обрабатываем вложенные пункты списка
		// Парсим внутренние <!-- wp:list-item --> блоки (если есть)
		$list_items = $this->find_all_gutenberg_blocks( $inner_html );

		if ( $list_items ) {
			$processed_items_html = '';
			foreach ( $list_items as $item ) {
				if ( 'list-item' === $item['name'] && method_exists( $this, 'render_list_item' ) ) {
					$processed_items_html .= $this->render_list_item(
						$item['html_content'],
						$item['json_attributes']
					);
				} else {
					$processed_items_html .= $item['full_block'];
				}
			}
			// Заменяем оригинальный контент обработанными пунктами
			$inner_html = preg_replace(
				'/<li[^>]*>(.*?)<\/li>/is',
				'<li>$1</li>', // упрощённо — заменяем только контент
				$inner_html,
				1
			);
		}

		return $inner_html;

	}

	/**
	 * Рендерит элемент списока `li` с учетом атрибутов (стилей, цветов и т.д.).
	 *
	 * @param string $inner_html      HTML-содержимое <p>...</p>
	 * @param string $attrs_json_str  JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function render_list_item( string $inner_html, string $attrs_json_str ) {

		$attrs = json_decode( $attrs_json_str, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$attrs = [];
		}

		// Извлекаем цвета
		$text_color_name = $attrs['textColor'] ?? '';
		$bg_color_name = $attrs['backgroundColor'] ?? '';

		$text_hex = '';
		if ( isset( $this->color_map[ $text_color_name ] ) ) {
			$text_hex = $this->color_map[ $text_color_name ];
		}

		$bg_hex = '';
		if ( isset( $this->color_map[ $bg_color_name ] ) ) {
			$bg_hex = $this->color_map[ $bg_color_name ];
		} elseif ( $bg_color_name && strlen( $bg_color_name ) === 7 && $bg_color_name[0] === '#' ) {
			$bg_hex = $bg_color_name;
		}

		// Стили для <li>
		$styles = [];
		if ( $text_hex ) {
			$styles[] = "color:{$text_hex}";
		}
		if ( $bg_hex ) {
			$styles[] = "background-color:{$bg_hex}";
		}

		$style_str = ! empty( $styles ) ? ' style="' . implode( '; ', $styles ) . '"' : '';

		// Удаляем классы у <li>
		$inner_html = preg_replace( '/ class="[^"]*"/i', '', $inner_html );
		$inner_html = preg_replace( '/ data-[^=]+="[^"]*"/i', '', $inner_html );

		// Рендерим вложенные ссылки с цветами
		$inner_html = $this->process_links_in_list_item( $inner_html, $attrs );

		return '<li' . $style_str . '>' . $inner_html . '</li>';

	}

	/**
	 * Обрабатывает ссылки внутри <li> — добавляет цвет, если указан textColor (для ссылок).
	 * 
	 * @param string $html      HTML-содержимое <p>...</p>
	 * @param string $attrs JSON-строка из комментария <!-- wp:... -->
	 *
	 * @return string HTML для email (с Inline-стилями и заменой цветов).
	 */
	protected function process_links_in_list_item( string $html, string $attrs ) {

		$link_text_color = '';

		// Проверяем style.elements.link.textColor
		$elements = $attrs['style']['elements']['link'] ?? [];
		$link_text_color_name = $elements['color']['text'] ?? '';

		if ( $link_text_color_name && isset( $this->color_map[ $link_text_color_name ] ) ) {
			$link_text_color = $this->color_map[ $link_text_color_name ];
		}

		// Если задан цвет для ссылок — применяем ко всем <a> внутри
		if ( $link_text_color ) {
			$html = preg_replace_callback(
				'/<a([^>]*?)>(.*?)<\/a>/is',
				function ( $matches ) use ( $link_text_color ) {
					$attrs_str = $matches[1];
					$content = $matches[2];

					// Если уже есть style — оставляем, но добавляем цвет
					if ( preg_match( '/style="([^"]*)"/i', $attrs_str, $style_match ) ) {
						$old_style = $style_match[1];
						$new_style = "color:{$link_text_color};{$old_style}";
						$attrs_str = str_replace( $style_match[0], ' style="' . $new_style . '"', $attrs_str );
					} else {
						$attrs_str = ' style="color:' . $link_text_color . '"' . $attrs_str;
					}

					return '<a' . $attrs_str . '>' . $content . '</a>';
				},
				$html
			);
		}

		return $html;

	}

	/**
	 * Удаляет комментарии Gutenberg: <!-- wp:... --> и <!-- /wp:... -->
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	protected function remove_gutenberg_comments( $html ) {

		$html = preg_replace( '/<!-- wp:[^\r\n]*-->/i', '', $html );
		$html = preg_replace( '/<!-- \/wp:[^\r\n]*-->/i', '', $html );
		return $html;

	}

	/**
	 * Возвращает CSS-правило font-size по имени размера Gutenberg.
	 *
	 * @param string $font_size Значение fontSize (small|medium|large|x-large или число).
	 *
	 * @return string CSS вида "font-size:18px" или пустая строка.
	 */
	private function get_font_size_css( string $font_size ) {

		switch ( $font_size ) {
			case 'small':
				return 'font-size:13px';
			case 'medium':
				return 'font-size:18px';
			case 'large':
				return 'font-size:24px';
			case 'x-large':
				return 'font-size:38px';
			default:
				if ( is_numeric( $font_size ) ) {
					return 'font-size:' . $font_size . 'px';
				}
				return 'font-size:' . $font_size; // на случай значения вида "16px"
		}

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
