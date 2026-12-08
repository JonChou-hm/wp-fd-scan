<?php defined( 'WPINC' ) || exit;

/**
 * The this class manages the list of feeds.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.8.0 (19-11-2026)
 * @see        https://wp-kama.ru/function/wp_list_table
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
class ENGO_Statistics_Details_List_Table extends WP_List_Table {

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
	 * Скрытые поля сохраняют параметры URL при отправке формы,
	 * чтобы фильтры не сбрасывали campaign_id, post_type и т.д.
	 * 
	 * @return void
	 */
	public function display_html_form() {

		echo '<form method="get"><input type="hidden" name="engo_form_id" value="engo_statistics_details_list_table" />';
		wp_nonce_field( 'engo_nonce_action_f', 'engo_nonce_field_f' );
		printf( '<input type="hidden" name="page" value="%s" />', esc_attr( sanitize_text_field( $_REQUEST['page'] ) ) );

		// Сохраняем все параметры URL, которые нужны для навигации
		$keep_params = [ 'page', 'post_type', 'current_display', 'campaign_id' ];
		foreach ( $keep_params as $param ) {
			if ( ! empty( $_REQUEST[ $param ] ) ) {
				printf(
					'<input type="hidden" name="%s" value="%s" />',
					esc_attr( $param ),
					esc_attr( sanitize_text_field( $_REQUEST[ $param ] ) )
				);
			}
		}

		$this->prepare_items();
		$this->display();
		echo '</form>';

	}

	/**
	 * Фильтры над и под таблицей.
	 * 
	 * Это стандартный метод WP_List_Table — WordPress сам вызывает его
	 * при отрисовке, если он переопределён в классе.
	 * 
	 * @param string $which 'top' или 'bottom'
	 * 
	 * @return void
	 */
	public function extra_tablenav( $which ) {

		if ( $which !== 'top' ) {
			return;
		}

		$email_status = isset( $_GET['email_status'] ) ? sanitize_text_field( $_GET['email_status'] ) : '';
		$search_email = isset( $_GET['search_email'] ) ? sanitize_text_field( $_GET['search_email'] ) : '';
		$has_order = isset( $_GET['has_order'] ) ? sanitize_text_field( $_GET['has_order'] ) : '';

		echo '<div class="alignleft actions">';

		// Фильтр по статусу
		printf(
			'<select name="email_status">%s</select>',
			$this->status_options_html( $email_status )
		);

		// Поиск по email
		printf(
			'<input type="text" name="search_email" class="wp-filter-search" placeholder="%s" value="%s" />',
			esc_attr( __( 'Search email', 'envelope-go' ) ),
			esc_attr( $search_email )
		);

		// Селект: все письма / только с заказами
		$order_options = [
			'' => __( 'All emails', 'envelope-go' ),
			'1' => __( 'Only with orders', 'envelope-go' ),
		];
		$order_html = '';
		foreach ( $order_options as $value => $label ) {
			$order_html .= sprintf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $value ),
				selected( $has_order, $value, false ),
				esc_html( $label )
			);
		}
		printf( '<select name="has_order">%s</select>', $order_html );

		// Кнопка «Фильтр»
		printf(
			'<input type="submit" name="filter_action" class="button" value="%s" />',
			esc_attr( __( 'Filter', 'envelope-go' ) )
		);

		echo '</div>';

	}

	/**
	 * Генерирует <option> для селектора статусов.
	 * 
	 * Ключи в массиве должны быть теми же, что и в массиве данных, иначе соответствующие столбцы
	 * не будут отображены.
	 * 
	 * @param string $current Выбранный статус.
	 * 
	 * @return string
	 */
	private function status_options_html( $current ) {

		$options = [
			'' => __( 'All statuses', 'envelope-go' ),
			'sent' => __( 'Sent', 'envelope-go' ),
			// 'delivered' => __( 'Delivered', 'envelope-go' ), // ! 1 из 3. Временно отключил. когда появится реальный источник доставки - вернуть
			'opened' => __( 'Opened', 'envelope-go' ),
			'clicked' => __( 'Clicked', 'envelope-go' ),
			'converted' => __( 'Converted', 'envelope-go' ),
			'unsubscribed' => __( 'Unsubscribed', 'envelope-go' ),
			'failed' => __( 'Failed', 'envelope-go' )
		];

		$html = '';
		foreach ( $options as $value => $label ) {
			$html .= sprintf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $value ),
				selected( $current, $value, false ),
				esc_html( $label )
			);
		}

		return $html;

	}

	/**
	 * Метод get_columns() необходим для маркировки столбцов внизу и вверху таблицы.
	 * 
	 * @return array
	 */
	public function get_columns() {

		$columns = [
			'cb' => '<input type="checkbox" />',
			'html_email' => __( 'Email', 'envelope-go' ),
			'html_email_status' => __( 'Email status', 'envelope-go' ),
			'html_sent_at' => __( 'Sent at', 'envelope-go' ),
			'html_opened_at' => __( 'Оpened at', 'envelope-go' ),
			'html_click_count' => __( 'Clicks on links', 'envelope-go' ),
			'html_unsubscribed' => __( 'Unsubscribed', 'envelope-go' ),
			'html_order_value' => __( 'Order value', 'envelope-go' )
		];
		return $columns;

	}

	/**
	 * Метод вытаскивает из БД данные, которые будут лежать в таблице $this->table_data();
	 * с учётом фильтров.
	 * 
	 * @param array $table_data_arr
	 * 
	 * @return array
	 */
	private function table_data( array $table_data_arr = [] ) {

		// Получаем campaign_id из GET
		$campaign_id = isset( $_GET['campaign_id'] ) ? sanitize_text_field( $_GET['campaign_id'] ) : '';
		if ( empty( $campaign_id ) ) {
			return $table_data_arr; // Если нет campaign_id — возвращаем пусто
		}

		// Пагинация: получаем текущую страницу и количество на странице
		// !$per_page = 20;
		// !$current_page = $this->get_pagenum();
		// !$offset = ( $current_page - 1 ) * $per_page;

		// Фильтр по кампании
		$filters = [
			'campaign_id' => $campaign_id,
			'limit' => 99999 // ! 'limit' => $per_page,
			// ! 'offset' => $offset
		];

		// Фильтр по статусу — передаём в SQL (уже поддерживается трекером)
		if ( ! empty( $_GET['email_status'] ) ) {
			$filters['email_status'] = sanitize_text_field( $_GET['email_status'] );
		}

		// Поиск по email — используем 'search' (LIKE по email, уже поддерживается трекером)
		if ( ! empty( $_GET['search_email'] ) ) {
			$filters['search'] = sanitize_text_field( $_GET['search_email'] );
		}

		// Получаем данные через трекер
		$result = ENGO_Email_Tracker::get_statistics( $filters );
		$items = $result['data'];

		if ( empty( $items ) ) {
			return $table_data_arr;
		}

		// Формируем массив для таблицы
		// Фильтр «только с заказами» — в SQL нет, фильтруем в PHP
		if ( ! empty( $_GET['has_order'] ) ) {
			$items = array_filter( $items, function ( $obj ) {
				return ! empty( $obj->order_value ) && (float) $obj->order_value > 0;
			} );
		}

		foreach ( $items as $i => $obj ) {
			$table_data_arr[ $i ] = [
				'html_email' => $obj->email,
				'html_email_status' => $obj->email_status,
				'html_sent_at' => $obj->sent_at,
				'html_opened_at' => ! empty( $obj->opened_at ) ? $obj->opened_at : '-',
				'html_click_count' => ! empty( $obj->clicked_at_content ) ? 1 : 0,
				'html_unsubscribed' => ! empty( $obj->unsubscribed_at ) ? esc_html__( 'Yes', 'envelope-go' ) : '-',
				'html_order_value' => ! empty( $obj->order_value ) ? (float) $obj->order_value : 0,
				'db_index' => $obj->id // индекс в БД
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
	 * function column_html_campaign_id. Такой метод должен быть указан для каждого столбца. Но чтобы не создавать 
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
			case 'html_sent_at':
			case 'html_opened_at':
				return $item[ $column_name ];
			default:
				return print_r( $item, true ); // Мы отображаем целый массив во избежание проблем
		}

	}

	/**
	 * Колонка: Email — с иконкой конверта.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_html_email( $item ) {

		$actions = [
			'id' => 'ID: ' . $item['db_index']
		];

		$email_html = sprintf(
			'<span class="dashicons dashicons-email" style="color:#666; vertical-align:middle; margin-right:6px;"></span>%s',
			esc_html( $item['html_email'] )
		);

		return sprintf( '%1$s %2$s', $email_html, $this->row_actions( $actions ) );

	}

	/**
	 * Колонка: Email статус — цветной бейдж.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_html_email_status( $item ) {

		$status = $item['html_email_status'];

		$badge_map = [
			'sent' => 'engo-badge--ready',
			'delivered' => 'engo-badge--ready', // ! 2 из 3. 'engo-badge--in-progress', в БД остались записи со старой логикой пикселя
			'opened' => 'engo-badge--completed',
			'clicked' => 'engo-badge--completed',
			'converted' => 'engo-badge--completed',
			'unsubscribed' => 'engo-badge--paused',
			'failed' => 'engo-badge--failed'
		];

		$badge_class = $badge_map[ $status ] ?? 'engo-badge--disabled';

		$label_map = [
			'sent' => __( 'Sent', 'envelope-go' ),
			'delivered' => __( 'Sent', 'envelope-go' ), // ! 3 из 3. _( 'Delivered', 'envelope-go' ), не подтверждённая доставка — не показываем
			'opened' => __( 'Opened', 'envelope-go' ),
			'clicked' => __( 'Clicked', 'envelope-go' ),
			'converted' => __( 'Converted', 'envelope-go' ),
			'unsubscribed' => __( 'Unsubscribed', 'envelope-go' ),
			'failed' => __( 'Failed', 'envelope-go' )
		];

		$label = $label_map[ $status ] ?? esc_html( $status );

		return sprintf(
			'<span class="engo-badge %s">%s</span>',
			esc_attr( $badge_class ),
			esc_html( $label )
		);

	}

	/**
	 * Колонка: Кликов — цветной жирный текст.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_html_click_count( $item ) {

		$count = (int) $item['html_click_count'];
		$color = $count > 0 ? '#15803D' : '#B91C1C';

		return sprintf(
			'<span style="color:%s; font-weight:700;">%d</span>',
			esc_attr( $color ),
			$count
		);

	}

	/**
	 * Колонка: Отписался — оранжевый если да, обычный если нет.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_html_unsubscribed( $item ) {

		$value = $item['html_unsubscribed'];

		if ( $value === '-' ) {
			return esc_html( $value );
		}

		return sprintf(
			'<span style="color:#B45309; font-weight:700;">%s</span>',
			esc_html( $value )
		);

	}

	/**
	 * Колонка: Сумма заказа — зелёный если есть, серый если нет.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_html_order_value( $item ) {

		$value = (float) $item['html_order_value'];

		if ( $value <= 0 ) {
			return '<span style="color:#9CA3AF;">-</span>';
		}

		return sprintf(
			'<span style="color:#15803D; font-weight:700;">%s</span>',
			wc_price( $value )
		);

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
			// 'html_campaign_id' => [ 'html_campaign_id', false ]
		];
		return $sortable_columns;

	}

	/**
	 * Действия.
	 * 
	 * Эти действия появятся, если пользователь проведет курсор мыши над таблицей
	 * column_{key_name} - в данном случае для колонки `html_campaign_id` - function column_html_campaign_id.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_html_campaign_id( $item ) {

		$actions = [
			'id' => 'ID: ' . $item['db_index']
		];

		return sprintf( '%1$s %2$s', $item['html_campaign_id'], $this->row_actions( $actions ) );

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
			'<input type="checkbox" name="checkbox_statistics_details[]" value="%s" />', $item['db_index']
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
