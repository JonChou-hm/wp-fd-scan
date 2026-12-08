<?php defined( 'WPINC' ) || exit;

/**
 * The this class manages the list of feeds.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.8.0 (19-11-2026)
 * @see        https://2web-master.ru/wp_list_table-%E2%80%93-poshagovoe-rukovodstvo.html 
 *             https://wp-kama.ru/function/wp_list_table
 *
 * @package    ENGO
 * @subpackage ENGO/admin
 */

/**
 * The this class manages the list of feeds.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/admin/partials/statistics
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Statistics_List_Table extends WP_List_Table {

	/**	
	 * Constructor.
	 */
	public function __construct() {

		global $status, $page;
		parent::__construct( [
			// По умолчанию: '' ($this->screen->base);
			// Название для множественного числа, используется во всяких заголовках, например в css классах,
			// в заметках, например 'posts', тогда 'posts' будет добавлен в класс table
			'plural' => '',

			// По умолчанию: ''; Название для единственного числа, например 'post'. 
			'singular' => '',

			// По умолчанию: false; Должна ли поддерживать таблица AJAX. Если true, класс будет вызывать метод 
			// _js_vars() в подвале, чтобы передать нужные переменные любому скрипту обрабатывающему AJAX события.
			'ajax' => false,

			// По умолчанию: null; Строка содержащая название хука, нужного для определения текущей страницы. 
			// Если null, то будет установлен текущий экран.
			'screen' => null
		] );

	}

	/**	
	 * Печатает HTML-форму.
	 * 
	 * @return void
	 */
	public function display_html_form() {

		echo '<form method="get"><input type="hidden" name="engo_form_id" value="engo_statistics_list_table" />';
		wp_nonce_field( 'engo_nonce_action_f', 'engo_nonce_field_f' );
		printf( '<input type="hidden" name="page" value="%s" />', esc_attr( sanitize_text_field( $_REQUEST['page'] ) ) );
		$this->prepare_items();
		$this->display();
		echo '</form>';

	}

	/**
	 * Метод get_columns() необходим для маркировки столбцов внизу и вверху таблицы.
	 * 
	 * Ключи в массиве должны быть теми же, что и в массиве данных, иначе соответствующие столбцы
	 * не будут отображены.
	 * 
	 * @return array
	 */
	public function get_columns() {

		$columns = [
			'cb' => '<input type="checkbox" />',
			'col_campaign_id' => __( 'Campaign ID', 'envelope-go' ),
			'col_total_count' => __( 'Total count', 'envelope-go' ),
			'col_sent_count' => __( 'Sent count', 'envelope-go' ),
			'col_opened_count' => __( 'Opened count', 'envelope-go' ),
			'col_ctor' => __( 'CTOR', 'envelope-go' ),
			'col_click_count' => __( 'Clicks on links', 'envelope-go' ),
			'col_unsubscribed_count' => __( 'Unsubscribed count', 'envelope-go' ),
			'col_orders_value' => __( 'Total orders value', 'envelope-go' ),
			'col_failed_count' => __( 'Failed emails', 'envelope-go' )
		];
		return $columns;

	}

	/**	
	 * Метод вытаскивает из БД данные, которые будут лежать в таблице $this->table_data();
	 * 
	 * @param array $table_data_arr
	 * 
	 * @return array
	 */
	private function table_data( array $table_data_arr = [] ) {

		$result_arr = ENGO_Email_Tracker::get_campaign_stats();
		if ( empty( $result_arr ) ) {
			return $table_data_arr;
		}
		for ( $i = 0; $i < count( $result_arr ); $i++ ) {
			$obj = $result_arr[ $i ];
			if ( preg_match( '/^mailing_(\d+)_template_(\d+)$/', $obj->campaign_id, $matches ) ) {
				$mailing_id = (int) $matches[1]; // 123
				$email_template_id = (int) $matches[2]; // 456
			} else {
				$mailing_id = null;
				$email_template_id = null;
			}

			// Назначение рассылки из настроек плагина
			$assignment = ENGO_Options::settings_get(
				'engo_assignment',
				'',
				$mailing_id,
				'engo'
			);
			// дополнительная проверка на пустоту
			$mailing_name = ! empty( $assignment ) ? $assignment : null;
			$table_data_arr[ $i ] = [
				// 'col_campaign_id' => $col_campaign_id,
				'col_total_count' => $obj->total,
				'col_sent_count' => $obj->sent,
				'col_delivered_count' => $obj->delivered,
				'col_opened_count' => $obj->opened,
				'col_ctor' => ( $obj->opened > 0 ) ? round( ( $obj->clicked / $obj->opened ) * 100, 1 ) : null,
				'col_click_count' => $obj->clicked,
				'col_unsubscribed_count' => ! empty( $obj->unsubscribed ) ? $obj->unsubscribed : 0,
				'col_orders_value' => ! empty( $obj->revenue ) ? $obj->revenue : '0',
				'col_failed_count' => $obj->failed,
				'campaign_id' => $obj->campaign_id,
				'mailing_id' => $mailing_id,
				'mailing_name' => $mailing_name,
				'email_template_id' => $email_template_id,
				'item_index' => $i + 1 // порядковый номер строки в таблице, начиная с 1
			];
		}

		return $table_data_arr;

	}

	/**
	 * Prepares the list of items for displaying.
	 * 
	 * Метод prepare_items определяет два массива, управляющие работой таблицы:
	 * `$hidden` - определяет скрытые столбцы
	 * `$sortable` - определяет, может ли таблица быть отсортирована по этому столбцу.
	 * 
	 * @see https://2web-master.ru/wp_list_table-%E2%80%93-poshagovoe-rukovodstvo.html#screen-options
	 *
	 * @return void
	 */
	public function prepare_items() {

		$columns = $this->get_columns();
		$hidden = [];
		$sortable = $this->get_sortable_columns(); // вызов сортировки
		$this->_column_headers = [ $columns, $hidden, $sortable ];

		$table_data = $this->table_data(); // данные для формирования таблицы

		// пагинация 
		$per_page = 20;
		$current_page = $this->get_pagenum();
		$total_items = count( $table_data );
		$found_data = array_slice( $table_data, ( ( $current_page - 1 ) * $per_page ), $per_page );
		$this->set_pagination_args( [
			'total_items' => $total_items, // Мы должны вычислить общее количество элементов
			'per_page' => $per_page // Мы должны определить, сколько элементов отображается на странице
		] );
		// end пагинация 
		$this->items = $found_data; // $this->items = $this->table_data() // Получаем данные для формирования таблицы

	}

	/**
	 * Данные таблицы.
	 * 
	 * Наконец, метод назначает данные из примера на переменную представления данных класса — items.
	 * Прежде чем отобразить каждый столбец, WordPress ищет методы типа column_{key_name}, например, 
	 * function column_col_campaign_id. Такой метод должен быть указан для каждого столбца. Но чтобы не создавать 
	 * эти методы для всех столбцов в отдельности, можно использовать column_default. Эта функция обработает все 
	 * столбцы, для которых не определён специальный метод
	 * 
	 * @param object|array $item
	 * @param string $column_name
	 * 
	 * @return string
	 */
	public function column_default( $item, $column_name ) {

		switch ( $column_name ) {
			case 'col_campaign_id':
			case 'col_total_count':
			case 'col_sent_count':
			case 'col_delivered_count':
			case 'col_opened_count':
			case 'col_column_col_ctor':
			case 'col_click_count':
			case 'col_unsubscribed_count':
			case 'col_orders_value':
			case 'col_failed_count':

				return $item[ $column_name ];
			default:
				return print_r( $item, true ); // Мы отображаем целый массив во избежание проблем
		}

	}

	/**
	 * Gets a list of sortable columns.
	 *
	 * The format is:
	 * - `'internal-name' => 'orderby'`
	 * - `'internal-name' => array( 'orderby', bool, 'abbr', 'orderby-text', 'initially-sorted-column-order' )` -
	 * - `'internal-name' => array( 'orderby', 'asc' )` - The second element sets the initial sorting order.
	 * - `'internal-name' => array( 'orderby', true )`  - The second element makes the initial order descending.
	 *
	 * In the second format, passing true as second parameter will make the initial
	 * sorting order be descending. Following parameters add a short column name to
	 * be used as 'abbr' attribute, a translatable string for the current sorting,
	 * and the initial order for the initial sorted column, 'asc' or 'desc' (default: false).
	 *
	 * Функция сортировки.
	 * Второй параметр в массиве значений $sortable_columns отвечает за порядок сортировки столбца. 
	 * Если значение true, столбец будет сортироваться в порядке возрастания, если значение false, столбец 
	 * сортируется в порядке убывания, или не упорядочивается. Это необходимо для маленького треугольника около 
	 * названия столбца, который указывает порядок сортировки, чтобы строки отображались в правильном направлении
	 * 
	 * @return array
	 */
	public function get_sortable_columns() {

		$sortable_columns = [
			// 'col_campaign_id' => [ 'col_campaign_id', false ]
		];
		return $sortable_columns;

	}

	/**
	 * Действия.
	 * 
	 * Эти действия появятся, если пользователь проведет курсор мыши над таблицей
	 * column_{key_name} - в данном случае для колонки `col_campaign_id` - function column_col_campaign_id.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_col_campaign_id( $item ) {

		$is_test_mailing = ( '999999' === (string) $item['mailing_id'] );
		$mailing_name = $item['mailing_name'] ?? __( 'No name', 'envelope-go' );

		$statistics_details_link = sprintf(
			'edit.php?post_type=engo_email_template&page=envelope-go-statistics&current_display=statistics_details&campaign_id=%s',
			$item['campaign_id']
		);

		// Заголовок: для тестовой рассылки подсвечиваем оранжевым и добавляем бейдж
		if ( $is_test_mailing ) {
			$template_title = get_the_title( $item['email_template_id'] );
			if ( '' === $template_title ) {
				$template_title = sprintf( '%s #%s',
					__( 'Email template not found', 'envelope-go' ),
					$item['email_template_id'] );
			}

			$title = sprintf(
				'<a class="row-title" href="%s" style="color:#B45309;"><span class="engo-badge engo-badge--paused" style="font-size:11px;">%s</span> - "%s"</a>',
				$statistics_details_link,
				esc_html__( 'Test', 'envelope-go' ),
				esc_html( $template_title )
			);
		} else {
			$title = sprintf( '<a class="row-title" href="%s">%s #%s - %s</a>',
				$statistics_details_link,
				__( 'Mailing', 'envelope-go' ),
				$item['mailing_id'],
				$mailing_name
			);
		}

		$actions = [
			'id' => 'ID: ' . $item['mailing_id'],
			'statistics_details' => sprintf(
				'<a href="%s">%s</a>',
				esc_attr( $statistics_details_link ),
				esc_html__( 'Details', 'envelope-go' )
			)
		];

		// Для тестовой отладочной рассылки ссылку «Edit» не показываем
		if ( ! $is_test_mailing ) {
			$mailing_edit_link = sprintf(
				'?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&current_display=%s',
				'envelope-go-mailing',
				'edit',
				$item['mailing_id'],
				'settings_mailing'
			);
			$actions['edit'] = sprintf(
				'<a href="%s">%s</a>',
				esc_attr( $mailing_edit_link ),
				esc_html__( 'Edit', 'envelope-go' )
			);
		}

		return sprintf( '%1$s %2$s', $title, $this->row_actions( $actions ) );

	}


	/**
	 * Column: Total orders value.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_orders_value1( $item ) {

		if ( $item['col_orders_value'] > 0 ) {
			return sprintf(
				'<span style="color:green;">%s</span>',
				esc_html( $item['col_orders_value'] )
			);
		}
		return sprintf(
			'<span style="color:red;">%s</span>',
			esc_html( $item['col_orders_value'] )
		);

	}

	/**
	 * Column: Opened count.
	 *
	 * Показываем: число + % от отправленных.
	 * Статус "доставлено" через пиксель не подтверждается, поэтому
	 * честный знаменатель здесь — отправленные.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_opened_count( $item ) {

		$opened = (int) $item['col_opened_count'];
		$sent = (int) $item['col_sent_count'];

		if ( $sent === 0 ) {
			return esc_html( $opened );
		}

		$percent = round( ( $opened / $sent ) * 100, 1 );
		return sprintf(
			'<span style="font-weight:700;">%d</span> <span style="color:#666; font-size:12px; margin-left:6px;">(%s%% %s)</span>',
			$opened,
			esc_attr( $percent ),
			__( 'of sent', 'envelope-go' )
		);

	}

	/**
	 * Column: CTOR — клики к открытиям.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_ctor( $item ) {

		$ctor = $item['col_ctor'];

		if ( $ctor === null ) {
			return '<span style="color:#9CA3AF;">—</span>';
		}

		// Ориентиры: <7% — слабо, 7–15% — норма, >15% — отлично
		$color = $ctor >= 15 ? '#15803D' : ( $ctor >= 7 ? '#666' : '#B91C1C' );

		return sprintf(
			'<span style="color:%s; font-weight:700;">%s%%</span>',
			esc_attr( $color ),
			esc_html( number_format( $ctor, 1 ) )
		);

	}

	/**
	 * Column: Clicks on links.
	 * 
	 * Показываем: число (цвет по статусу) + % от открытых.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_click_count( $item ) {

		$clicks = (int) $item['col_click_count'];
		$opened = (int) $item['col_opened_count'];
		$sent = (int) $item['col_sent_count'];

		// Если открытий нет, но клики есть (редкий кейс) — считаем от отправленных
		if ( $opened === 0 ) {
			if ( $sent > 0 ) {
				$percent = round( ( $clicks / $sent ) * 100, 1 );
				$color = $clicks > 0 ? '#15803D' : '#B91C1C';
				return sprintf(
					'<span style="color:%s; font-weight:700;">%d</span> <span style="color:#666; font-size:12px; margin-left:6px;">(%s%% %s)</span>',
					esc_attr( $color ),
					$clicks,
					esc_attr( $percent ),
					__( 'of opened', 'envelope-go' )
				);
			}
			// Если и отправленных нет — просто число
			$color = $clicks > 0 ? '#15803D' : '#B91C1C';
			return sprintf( '<span style="color:%s; font-weight:700;">%d</span>', esc_attr( $color ), $clicks );
		}

		$percent = round( ( $clicks / $opened ) * 100, 1 );
		$color = $clicks > 0 ? '#15803D' : '#B91C1C';

		return sprintf(
			'<span style="color:%s; font-weight:700;">%d</span> <span style="color:#666; font-size:12px; margin-left:6px;">(%s%% %s)</span>',
			esc_attr( $color ),
			$clicks,
			esc_attr( $percent ),
			__( 'of opened', 'envelope-go' )
		);

	}

	/**
	 * Column: Unsubscribed count.
	 * 
	 * Показываем: число, если > 0 — оранжевым. Проценты тут не добавляем:
	 * отписки обычно смотрят абсолютным числом (5 vs 50 — это разные истории).
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_unsubscribed_count( $item ) {

		$count = (int) $item['col_unsubscribed_count'];
		if ( $count === 0 ) {
			return esc_html( $count );
		}
		return sprintf(
			'<span style="color:#B45309; font-weight:700;">%d</span>',
			$count
		);

	}

	/**
	 * Column: Total orders value.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_orders_value( $item ) {

		$value = (float) $item['col_orders_value'];
		$color = $value > 0 ? '#15803D' : '#B91C1C';
		return sprintf(
			'<span style="color:%s; font-weight:700;">%s</span>',
			esc_attr( $color ),
			esc_html( number_format( $value, 2 ) )
		);

	}

	/**
	 * Column: Failed emails.
	 * 
	 * Только здесь — бейдж с пульсацией, иконка и жирный текст.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_failed_count( $item ) {

		$count = (int) $item['col_failed_count'];
		if ( $count === 0 ) {
			return esc_html( $count );
		}

		return sprintf(
			'<span class="engo-badge engo-badge--failed" style="display:inline-flex; align-items:center; gap:4px;">' .
			'<span class="dashicons dashicons-exclamation-triangle"></span>' .
			'<strong style="font-weight:700;">%d</strong>' .
			'</span>',
			$count
		);

	}

	/**
	 * Retrieves the list of bulk actions available for this table.
	 *
	 * The format is an associative array where each element represents either a top level option value and label, or
	 * an array representing an optgroup and its options.
	 *
	 * For a standard option, the array element key is the field value and the array element value is the field label.
	 *
	 * For an optgroup, the array element key is the label and the array element value is an associative array of
	 * options as above.
	 *
	 * Example:
	 *
	 *     [
	 *         'edit'         => 'Edit',
	 *         'delete'       => 'Delete',
	 *         'Change State' => [
	 *             'feature' => 'Featured',
	 *             'sale'    => 'On Sale',
	 *         ]
	 *     ]
	 *
	 * Массовые действия.
	 * Bulk action осуществляются посредством переписывания метода get_bulk_actions() и возврата связанного массива
	 * Этот код просто помещает выпадающее меню и кнопку «применить» вверху и внизу таблицы
	 * 
	 * ВАЖНО! Чтобы работало нужно оборачивать вызов класса в form:
	 * 
	 * <form id="events-filter" method="get"> 
	 * <input type="hidden" name="page" value="<?php echo $_REQUEST['page'] ?>" /> 
	 * <?php $wp_list_table->display(); ?> 
	 * </form> 
	 * 
	 * @return array
	 */
	public function get_bulk_actions() {

		$actions = [
			'delete' => __( 'Delete', 'envelope-go' )
		];
		return $actions;

	}

	/**
	 * Флажки для строк должны быть определены отдельно. Как упоминалось выше, есть метод column_{column} для 
	 * отображения столбца. cb-столбец – особый случай:
	 * 
	 * @param object|array $item
	 * 
	 * @return string
	 */
	public function column_cb( $item ) {

		return sprintf(
			'<input type="checkbox" name="checkbox_statistics[]" value="%s" />', $item['campaign_id']
		);

	}

	/**
	 * Message to be displayed when there are no items.
	 * 
	 * @return void
	 */
	public function no_items() {

		esc_html_e( 'No items', 'envelope-go' );

	}

}
