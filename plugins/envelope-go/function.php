<?php defined( 'WPINC' ) || exit;

/**
 * Get email templates.
 *
 * @since 0.1.0
 * 
 * @return array {string 'value', string 'text'}
 **/
function engo_get_email_templates() {

	$args = [
		'post_type' => 'engo_email_template',
		'posts_per_page' => -1,
		'post_status' => 'publish'
	];
	$query = new WP_Query( $args );
	$email_templates_arr = [];
	if ( $query->have_posts() ) {
		while ( $query->have_posts() ) {
			$query->the_post();
			$email_templates_arr[] = [
				'value' => get_the_ID(),
				'text' => get_the_title()
			];
		}
	}
	wp_reset_postdata();
	return $email_templates_arr;

}

/**
 * Get `option` tags for HTML form.
 * 
 * @since 0.1.0
 * 
 * @param string|array $opt_value option name
 * @param array $params_arr example: `['key_value_arr'=>array, 'woo_attr'=>bool]`
 * @param bool $multiple
 * 
 * @return string
 */
function engo_get_html_options( $opt_value, $params_arr = [], $multiple = false ) {

	$result = '';

	// ключ-значение из настроек плагина
	if ( ! empty( $params_arr['key_value_arr'] ) ) {
		for ( $i = 0; $i < count( $params_arr['key_value_arr'] ); $i++ ) {
			if ( true === $multiple && is_array( $opt_value ) ) {
				// массивы хранятся в отдельных опциях и выводятся тоже иначе
				$selected = '';
				for ( $y = 0; $y < count( $opt_value ); $y++ ) {
					if ( $opt_value[ $y ] == $params_arr['key_value_arr'][ $i ]['value'] ) {
						$selected = 'selected';
						break;
					}
				}
			} else {
				$selected = selected( $opt_value, $params_arr['key_value_arr'][ $i ]['value'], false );
			}
			$result .= sprintf( '<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $params_arr['key_value_arr'][ $i ]['value'] ),
				esc_attr( $selected ),
				esc_attr( $params_arr['key_value_arr'][ $i ]['text'] ),
				PHP_EOL
			);
		}
	}

	// атрибуты woocommerce
	if ( true === $params_arr['woo_attr'] ) {
		$woo_attributes_arr = get_woo_attributes();
		if ( ! empty( $woo_attributes_arr ) ) {
			for ( $i = 0; $i < count( $woo_attributes_arr ); $i++ ) {
				if ( true === $multiple && is_array( $opt_value ) ) {
					// массивы хранятся в отдельных опциях и выводятся тоже иначе
					$selected = '';
					for ( $y = 0; $y < count( $opt_value ); $y++ ) {
						if ( $opt_value[ $y ] == $woo_attributes_arr[ $i ]['id'] ) {
							$selected = 'selected';
							break;
						}
					}
				} else {
					$selected = selected( $opt_value, $woo_attributes_arr[ $i ]['id'], false );
				}
				$result .= sprintf( '<option value="%1$s" %2$s>%3$s</option>%4$s',
					esc_attr( $woo_attributes_arr[ $i ]['id'] ),
					esc_attr( $selected ),
					esc_attr( $woo_attributes_arr[ $i ]['name'] ),
					PHP_EOL
				);
			}
			unset( $woo_attributes_arr );
		}
	}

	// категории и теги
	if ( isset( $params_arr['categories_arr'] ) && true === $params_arr['categories_arr'] ) {
		// категории
		$terms = get_terms( [ 'taxonomy' => [ 'product_cat' ], 'hide_empty' => 0, 'parent' => 0 ] );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$result .= sprintf( '<optgroup label="%s">', __( 'Categories', 'envelope-go' ) );
			foreach ( $terms as $term ) {
				$result .= the_cat_tree( $term->taxonomy, $term->term_id, $opt_value );
			}
			$result .= '</optgroup>';
		}
	}

	if ( isset( $params_arr['tags_arr'] ) && true === $params_arr['tags_arr'] ) {
		// теги
		$terms = get_terms( [ 'taxonomy' => [ 'product_tag' ], 'hide_empty' => 0, 'parent' => 0 ] );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$result .= sprintf( '<optgroup label="%s">', __( 'Tags', 'envelope-go' ) );
			foreach ( $terms as $term ) {
				$result .= the_cat_tree( $term->taxonomy, $term->term_id, $opt_value );
			}
			$result .= '</optgroup>';
		}
	}

	// все страницы
	if ( isset( $params_arr['pages_arr'] ) && true === $params_arr['pages_arr'] ) {
		$pages = get_pages( [ 'sort_column' => 'menu_order', 'sort_order' => 'asc' ] );
		if ( $pages && ! is_wp_error( $pages ) ) {
			foreach ( $pages as $page ) {
				$selected = selected( $opt_value, (string) $page->ID, false );
				$result .= sprintf( '<option value="%1$s" %2$s>%3$s</option>%4$s',
					esc_attr( $page->ID ),
					esc_attr( $selected ),
					esc_html( $page->post_title ),
					PHP_EOL
				);
			}
		}
	}

	return $result;

}


// select2 - place 5 from 5 (with woocommerce serch)
/**
 * @since 0.1.0
 * @see https://rudrastyh.com/wordpress/select2-for-metaboxes-with-ajax.html
 *
 * @param array $opt_value_arr Selected Posts IDs
 * @dependence lib select2, select2.js, https://github.com/woocommerce/selectWoo 
 *
 * @return string of multiselect options tags with ajax
 */
function engo_get_html_options_for_select2( $opt_value_arr ) {

	$result = '';
	// always array because we have added [] to our <select> name attribute
	if ( $opt_value_arr ) {
		foreach ( $opt_value_arr as $post_id ) {
			$title = get_the_title( $post_id );
			// if the post title is too long, truncate it and add "..." at the end
			$title = ( mb_strlen( $title ) > 50 ) ? mb_substr( $title, 0, 49 ) . '...' : $title;
			$result .= '<option value="' . $post_id . '" selected="selected">' . $title . '</option>';
		}
	}
	return $result;

}

/**
 * Возвращает список ID пользователей для заданного правила рассылки.
 *
 * Функция формирует массив ID получателей в зависимости от типа фильтра:
 * - 'all_customers' — все пользователи с ролями customer и subscriber;
 * - 'last_30_days' — пользователи, сделавшие завершённый заказ за последние 30 дней;
 * - любой другой фильтр — пустой массив.
 *
 * @since 1.0.0
 * 
 * @param string $filter Тип правила для формирования списка получателей.
 *                       Поддерживаемые значения: 'all_customers', 'last_30_days'.
 *
 * @return int[] Массив ID пользователей (целые числа). Если подходящих пользователей нет
 *               или передан неподдерживаемый фильтр — возвращается пустой массив [].
 */
function engo_get_recipients_for_rule( $filter ) {

	switch ( $filter ) {
		case 'all_customers':
			// Только покупатели WooCommerce
			$args = [
				'role__in' => [ 'customer', 'subscriber' ],
				'number' => -1,
				'fields' => 'ID'
			];
			break;

		case 'last_30_days':
			// Кто делал заказ за последние 30 дней
			$recent_orders = wc_get_orders( [
				'date_after' => strtotime( '-30 days' ),
				'status' => 'wc-completed',
				'return' => 'ids',
				'limit' => -1
			] );

			$user_ids = array_unique( array_map( function ( $order_id ) {
				return wc_get_order( $order_id )->get_customer_id();
			}, $recent_orders ) );

			return $user_ids;

		default:
			return [];
	}

	$users = get_users( $args );
	return wp_list_pluck( $users, 'ID' );

}

/**
 * Получает список ID всех пользователей с ролью «customer» (клиенты WooCommerce).
 *
 * Функция использует WP_User_Query для выборки пользователей, у которых назначена
 * роль «customer». Возвращает только ID пользователей — это оптимально для дальнейшей
 * обработки (например, для получения данных через wc_get_customer() или запросов к мета-данным).
 *
 * @since 0.1.0
 * 
 * @return int[] Массив ID пользователей (целые числа). Если клиентов нет — возвращается пустой массив.
 */
function engo_get_all_woocommerce_customers() {

	$customer_query = new WP_User_Query( [
		'fields' => 'ID',
		'role' => 'customer'
	] );
	return $customer_query->get_results();

}

/**
 * Discover available HTML email templates from plugin and active theme.
 *
 * Priority order (WooCommerce-style theme override):
 * 1. Active theme's `engo-email-template` directory
 * 2. Plugin's includes/mailing/templates/ directory
 * 
 * @since 0.6.0
 *
 * @return array Array of template info: [ 'file' => path, 'name' => display_name, 'source' => 'theme'|'plugin' ]
 **/
function engo_get_available_html_templates() {

	$html_templates = [];

	// --- 1. Theme templates (highest priority) ---
	$theme_template_dir = get_stylesheet_directory() . '/engo-email-template/';

	if ( is_dir( $theme_template_dir ) ) {
		$files = glob( $theme_template_dir . '*.html' );
		if ( $files ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					$html_templates[] = [
						'file' => $file,
						'name' => basename( $file, '.html' ),
						'source' => 'theme'
					];
				}
			}
		}
	}

	// --- 2. Plugin default templates (fallback) ---
	$plugin_template_dir = ENGO_PLUGIN_DIR_PATH . 'includes/mailing/templates/';

	if ( is_dir( $plugin_template_dir ) ) {
		$files = glob( $plugin_template_dir . '*.html' );
		if ( $files ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					$html_templates[] = [
						'file' => $file,
						'name' => basename( $file, '.html' ),
						'source' => 'plugin'
					];
				}
			}
		}
	}

	return $html_templates;

}

/**
 * Resolve Email HTML Template file path by post ID.
 *
 * Checks post_meta 'engo_html_template'.
 * Priority: theme → plugin → default.
 * 
 * @since 0.6.0
 *
 * @param int $post_id
 * @return string
 **/
function engo_resolve_template_file( int $post_id ): string {

	$html_template_name = get_post_meta( $post_id, 'engo_html_template', true );

	// Если мета не установлена — дефолтный шаблон
	if ( empty( $html_template_name ) ) {
		return ENGO_PLUGIN_DIR_PATH . 'includes/mailing/templates/email-default-template.html';
	}

	// Сначала ищем в теме
	$theme_file = get_stylesheet_directory() . '/engo-email-template/' . $html_template_name . '.html';
	if ( file_exists( $theme_file ) ) {
		return $theme_file;
	}

	// Затем в плагине
	$plugin_file = ENGO_PLUGIN_DIR_PATH . 'includes/mailing/templates/' . $html_template_name . '.html';
	if ( file_exists( $plugin_file ) ) {
		return $plugin_file;
	}

	// Не найден — фоллбэк на дефолтный
	return ENGO_PLUGIN_DIR_PATH . 'includes/mailing/templates/email-default-template.html';

}
