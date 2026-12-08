<?php defined( 'WPINC' ) || exit;

/**
 * The this class manages the list of mailings.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.1 (03-12-2026)
 * @see        https://wp-kama.ru/function/wp_list_table
 *
 * @package    ENGO
 * @subpackage ENGO/admin/partials/mailing-page
 */

/**
 * The this class manages the list of mailings.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/admin/partials/mailing-page
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailings_List_Table extends WP_List_Table {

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

		echo '<form method="get"><input type="hidden" name="engo_form_id" value="engo_mailing_list_table" />';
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
			'col_mailing_name' => __( 'Mailing Name', 'envelope-go' ),
			'col_mailing_type' => __( 'Mailing Type', 'envelope-go' ),
			'col_mailing_status' => __( 'Mailing Status', 'envelope-go' ),
			'col_mailing_summary' => __( 'Summary', 'envelope-go' )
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
	private function table_data( $table_data_arr = [] ) {

		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'engo_settings_arr', [] );
		} else {
			$settings_arr = get_option( 'engo_settings_arr', [] );
		}
		if ( ! empty( $settings_arr ) ) {
			$mailing_ids_arr = array_keys( $settings_arr );
			if ( ! empty( $mailing_ids_arr ) ) {
				for ( $i = 0; $i < count( $mailing_ids_arr ); $i++ ) {
					$mailing_id_str = (string) $mailing_ids_arr[ $i ];

					// --- Данные для колонки 1 ---

					// Назначение рассылки из настроек плагина
					$assignment = $settings_arr[ $mailing_id_str ]['engo_assignment'] ?? null;
					// дополнительная проверка на пустоту
					$mailing_name = ! empty( $assignment ) ? $assignment : null;

					// --- Данные для колонки 2 ---
					$mailing_rules = $settings_arr[ $mailing_id_str ]['engo_mailing_rules'] ?? null;
					$mailing_type = ! empty( $mailing_rules ) ? $mailing_rules : null;


					// --- Данные для колонки 3 ---
					$mailing_status = $settings_arr[ $mailing_id_str ]['engo_mailing_status'] ?? 'disabled';

					// --- Данные для колонки 4 ---
					$text_column_mailing_summary = $this->build_summary_column(
						$mailing_type,
						$mailing_id_str,
						$settings_arr[ $mailing_id_str ]
					);

					$table_data_arr[ $i ] = [
						'col_mailing_summary' => $text_column_mailing_summary,
						'mailing_name' => $mailing_name,
						'mailing_type' => $mailing_type,
						'mailing_status' => $mailing_status,
						'mailing_id' => $mailing_id_str
					];
				}
			}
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
		$per_page = 10;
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
	 * function column_col_mailing_name. Такой метод должен быть указан для каждого столбца. Но чтобы не создавать 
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
			case 'col_mailing_name':
			case 'col_mailing_type':
			case 'col_mailing_status':
			case 'col_mailing_summary':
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
			// 'col_mailing_name' => [ 'col_mailing_name', false ]
		];
		return $sortable_columns;

	}

	/**
	 * Действия.
	 * 
	 * Эти действия появятся, если пользователь проведет курсор мыши над таблицей
	 * column_{key_name} - в данном случае для колонки `col_mailing_name` - function column_col_mailing_name.
	 * 
	 * @param array $item
	 * 
	 * @return string
	 */
	public function column_col_mailing_name( $item ) {

		$mailing_name = $item['mailing_name'] ?? __( 'No name', 'envelope-go' );

		$mailing_edit_link = sprintf(
			'?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&current_display=%s',
			esc_attr( sanitize_text_field( $_REQUEST['page'] ) ),
			'edit',
			$item['mailing_id'],
			'settings_mailing'
		);

		$title = sprintf( '<a class="row-title" href="%s">%s #%s - %s</a>',
			$mailing_edit_link,
			__( 'Mailing', 'envelope-go' ),
			$item['mailing_id'],
			$mailing_name
		);

		$actions = [
			'id' => 'ID: ' . $item['mailing_id'],
			'edit' => sprintf(
				'<a href="%s">%s</a>',
				esc_attr( $mailing_edit_link ),
				esc_html__( 'Edit', 'envelope-go' )
			),
			'duplicate' => sprintf(
				'<a href="?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&_wpnonce=%s">%s</a>',
				esc_attr( sanitize_text_field( $_REQUEST['page'] ) ),
				'duplicate',
				$item['mailing_id'],
				wp_create_nonce( 'nonce_duplicate' . $item['mailing_id'] ),
				esc_html__( 'Duplicate', 'envelope-go' )
			)
		];

		// рассылка готова к старту
		if ( in_array( $item['mailing_status'], [ 'disabled', 'enabled', 'failed' ] ) ) {
			$actions['start_mailing'] = sprintf(
				'<a href="?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&_wpnonce=%s">%s</a>',
				esc_attr( sanitize_text_field( $_REQUEST['page'] ) ),
				'start_mailing',
				$item['mailing_id'],
				wp_create_nonce( 'nonce_start_mailing' . $item['mailing_id'] ),
				esc_html__( 'Start mailing', 'envelope-go' )
			);
		}

		// рассылка на паузе
		if ( $item['mailing_status'] === 'paused' ) {
			$actions['start_mailing'] = sprintf(
				'<a href="?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&_wpnonce=%s">%s</a>',
				esc_attr( sanitize_text_field( $_REQUEST['page'] ) ),
				'start_mailing',
				$item['mailing_id'],
				wp_create_nonce( 'nonce_start_mailing' . $item['mailing_id'] ),
				esc_html__( 'Resume mailing', 'envelope-go' )
			);
		}

		// рассылка в процессе
		if ( $item['mailing_status'] === 'in_progress' ) {
			$actions['pause_mailing'] = sprintf(
				'<a href="?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&_wpnonce=%s">%s</a>',
				esc_attr( sanitize_text_field( $_REQUEST['page'] ) ),
				'pause_mailing',
				$item['mailing_id'],
				wp_create_nonce( 'nonce_pause_mailing' . $item['mailing_id'] ),
				esc_html__( 'Pause', 'envelope-go' )
			);
			$actions['stop_mailing'] = sprintf(
				'<a href="?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&_wpnonce=%s">%s</a>',
				esc_attr( sanitize_text_field( $_REQUEST['page'] ) ),
				'stop_mailing',
				$item['mailing_id'],
				wp_create_nonce( 'nonce_stop_mailing' . $item['mailing_id'] ),
				esc_html__( 'Stop', 'envelope-go' )
			);
		}

		return sprintf( '%1$s %2$s', $title, $this->row_actions( $actions ) );

	}

	/**
	 * Column: Mailing Type.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_mailing_type( $item ) {

		$badge_map = [
			'one_time_email' => 'engo-badge--one-time',
			'email_series' => 'engo-badge--series',
			'post_purchase_automated_email' => 'engo-badge--post-buy'
		];

		$type = $item['mailing_type'] ?? '';

		if ( isset( $badge_map[ $type ] ) ) {
			$label_map = [
				'one_time_email' => __( 'One-time email', 'envelope-go' ),
				'email_series' => __( 'Email series', 'envelope-go' ),
				'post_purchase_automated_email' => __( 'Post-purchase automated email', 'envelope-go' )
			];
			return sprintf(
				'<span class="engo-badge %s">%s</span>',
				esc_attr( $badge_map[ $type ] ),
				esc_html( $label_map[ $type ] )
			);
		}

		// Неизвестный тип — показываем красным без бейджа
		return sprintf(
			'<span style="color: red;">%s</span>',
			esc_html( $type )
		);

	}

	/**
	 * Column: Mailing Type.
	 *
	 * @param array $item Item array.
	 *
	 * @return string
	 */
	public function column_col_mailing_status( $item ) {

		return $this->build_status_column( $item['mailing_status'], $item['mailing_id'] );

	}

	/**
	 * Формирует HTML для колонки «Статус рассылки».
	 *
	 * @param string $mailing_status  Внутренний статус: disabled|enabled|in_progress|paused|completed|failed
	 * @param string $mailing_id_str  ID рассылки (для CRON-проверки)
	 *
	 * @return string
	 */
	private function build_status_column( string $mailing_status, string $mailing_id_str ): string {

		$status_map = [
			'disabled' => [ 'label' => __( 'Disabled', 'envelope-go' ), 'badge' => 'engo-badge--disabled' ],
			'enabled' => [ 'label' => __( 'Ready to start', 'envelope-go' ), 'badge' => 'engo-badge--ready' ],
			'in_progress' => [ 'label' => __( 'Mailing in progress', 'envelope-go' ), 'badge' => 'engo-badge--in-progress' ],
			'paused' => [ 'label' => __( 'Paused', 'envelope-go' ), 'badge' => 'engo-badge--paused' ],
			'completed' => [ 'label' => __( 'Completed', 'envelope-go' ), 'badge' => 'engo-badge--completed' ],
			'failed' => [ 'label' => __( 'Failed', 'envelope-go' ), 'badge' => 'engo-badge--failed' ],
		];

		$status_key = $mailing_status;
		if ( ! isset( $status_map[ $status_key ] ) ) {
			$status_key = 'disabled';
			$status_map[ $status_key ]['label'] = __( "Don't start", 'envelope-go' );
		}

		$badge_html = sprintf(
			'<span class="engo-badge %s">%s</span>',
			esc_attr( $status_map[ $status_key ]['badge'] ),
			esc_html( $status_map[ $status_key ]['label'] )
		);

		// --- CRON-инфо ---
		$cron_info = wp_get_scheduled_event( 'engo_cron_process_sending_emails', [ $mailing_id_str ] );
		if ( false === $cron_info ) {
			$cron_info = wp_get_scheduled_event( 'engo_cron_start_sending_emails', [ $mailing_id_str ] );
		}

		if ( false === $cron_info ) {
			// Нет запланированных задач
			$cron_html = sprintf(
				'<small>%s</small>',
				esc_html__( 'There are no CRON scheduled for mailing', 'envelope-go' )
			);
		} elseif ( $mailing_status === 'in_progress' ) {
			// Идёт отправка — показываем обратный отсчёт
			$after_time = max( 0, $cron_info->timestamp - current_time( 'timestamp', 1 ) );
			$cron_html = sprintf(
				'<small>%s...<br/>%s:<br/>%s (%s %d %s)</small>',
				esc_html__( 'Emails are being sent out now', 'envelope-go' ),
				esc_html__( 'The next step is scheduled for', 'envelope-go' ),
				esc_html( wp_date( 'Y-m-d H:i:s', $cron_info->timestamp ) ),
				esc_html__( 'after', 'envelope-go' ),
				$after_time,
				esc_html__( 'sec', 'envelope-go' )
			);
		} else {
			// Запланирован запуск
			$cron_html = sprintf(
				'<small>%s:<br/>%s</small>',
				esc_html__( 'The next mailing is scheduled for', 'envelope-go' ),
				esc_html( wp_date( 'Y-m-d H:i:s', $cron_info->timestamp ) )
			);
		}

		return $badge_html . '<br/>' . $cron_html;

	}

	/**
	 * Формирует HTML для колонки «Summary».
	 *
	 * @param string|null $mailing_type   Тип рассылки.
	 * @param string      $mailing_id_str ID рассылки.
	 * @param array       $settings_arr   Настройки конкретной рассылки.
	 *
	 * @return string
	 */
	private function build_summary_column( ?string $mailing_type, string $mailing_id_str, array $settings_arr ): string {

		$html = '';
		$is_post_purchase = ( 'post_purchase_automated_email' === $mailing_type );

		if ( $is_post_purchase ) {
			$campaign_stats = ENGO_Email_Tracker::get_campaign_stats();
			$obj = null;
			if ( ! empty( $campaign_stats ) ) {
				foreach ( $campaign_stats as $stat ) {
					if ( preg_match( '/^mailing_' . preg_quote( $mailing_id_str, '/' ) . '_template_\d+$/', $stat->campaign_id ) ) {
						$obj = $stat;
						break;
					}
				}
			}

			if ( ! empty( $obj ) ) {
				$html .= sprintf( '<strong>%s:</strong> %s<br/>',
					esc_html__( 'Emails sent', 'envelope-go' ),
					empty( $obj->sent ) ? 0 : $obj->sent
				);
			}
		} else {
			$campaign_stats = ENGO_Email_Tracker::get_campaign_stats();
			$obj = null;
			if ( ! empty( $campaign_stats ) ) {
				foreach ( $campaign_stats as $stat ) {
					if ( preg_match( '/^mailing_' . preg_quote( $mailing_id_str, '/' ) . '_template_\d+$/', $stat->campaign_id ) ) {
						$obj = $stat;
						break;
					}
				}
			}
			if ( ! empty( $obj ) ) {
				$html .= sprintf( '<strong>%s:</strong> %s<br/>',
					esc_html__( 'Emails sent', 'envelope-go' ),
					empty( $obj->sent ) ? 0 : $obj->sent
				);
			}
			$total_recipients = (int) ENGO_Options::get( 'engo_total_recipients_' . $mailing_id_str, 0 );
			$html .= sprintf( '<strong>%s:</strong> %d / %d<br/>',
				esc_html__( 'Recipients processed', 'envelope-go' ),
				(int) ENGO_Options::get( 'engo_last_email_index_' . $mailing_id_str, 0 ),
				$total_recipients
			);
		}

		$date_start = $settings_arr['engo_date_mailing_start'] ?? current_time( 'Y-m-d H:i' );

		if ( isset( $settings_arr['engo_date_mailing_start'] ) ) {
			$label = $is_post_purchase
				? esc_html__( 'First email sent', 'envelope-go' )
				: esc_html__( 'Start of last mailing', 'envelope-go' );
			$html .= sprintf( '<strong>%s:</strong> %s<br/>', $label, esc_html( $date_start ) );
		}

		if ( isset( $settings_arr['engo_date_mailing_end'] ) ) {
			$label = $is_post_purchase
				? esc_html__( 'Last email sent', 'envelope-go' )
				: esc_html__( 'End of last mailing', 'envelope-go' );
			$date_end = $settings_arr['engo_date_mailing_end'];

			if ( $is_post_purchase || $date_start <= $date_end ) {
				$html .= sprintf( '<strong>%s:</strong> %s<br/>', $label, $date_end );
			} elseif ( '-' === $date_end ) {
				$html .= sprintf( '<strong>%s:</strong> -<br/>', $label );
			} else {
				$html .= sprintf( '<strong>%s:</strong> %s<br/>(%s: %s)<br/>', $label,
					__( 'The last mailing is not completed', 'envelope-go' ),
					__( 'The last successful mailing', 'envelope-go' ),
					$date_end );
			}
		}

		return $html;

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
			'<input type="checkbox" name="checkbox_mailing[]" value="%s" />', $item['mailing_id']
		);

	}

	/**
	 * Message to be displayed when there are no items.
	 * 
	 * @return void
	 */
	public function no_items() {

		$utm = sprintf(
			'?utm_source=%1$s&utm_medium=documentation&utm_campaign=basic_version&utm_content=settings-page&utm_term=%2$s',
			'envelope-go',
			'main-instruction-in-mailings-list'
		);
		printf( '%1$s "%2$s" %3$s. %4$s <a href="%5$s%6$s">%7$s</a>.',
			esc_html__( 'To create your first mailing, click on the', 'envelope-go' ),
			esc_html__( 'Add New Mailing', 'envelope-go' ),
			esc_html__( 'button above', 'envelope-go' ),
			esc_html__( 'For more information about creating a mailing, see', 'envelope-go' ),
			'https://icopydoc.ru/envelope-go-instruktsiya/',
			esc_url( $utm ),
			esc_html__( 'this guide', 'envelope-go' )
		);

	}

}
