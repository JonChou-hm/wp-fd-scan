<?php defined( 'WPINC' ) || exit;

/**
 * Регистрация кастомных типов записей (CPT).
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.0 (01-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/wordpress
 */

/**
 * Регистрация кастомных типов записей (CPT).
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/wordpress
 */
class ENGO_CPT {

	/**
	 * Регистрация типов записей.
	 *
	 * @return void
	 */
	public function register_post_types() {

		$this->register_email_template();

	}

	/**
	 * Регистрация типа записи "Шаблон письма".
	 *
	 * @return void
	 */
	private function register_email_template() {

		$labels = [
			'name' => _x( 'Email Templates', 'Post type general name', 'envelope-go' ),
			'singular_name' => _x( 'Email Template', 'Post type singular name', 'envelope-go' ),
			'menu_name' => 'Envelope Go',
			'add_new' => __( 'Add New Email Template', 'envelope-go' ),
			'add_new_item' => __( 'Add New Email Template', 'envelope-go' ),
			'edit_item' => __( 'Edit Email Template', 'envelope-go' ),
			'new_item' => __( 'New Email Template', 'envelope-go' ),
			'view_item' => __( 'View Email Template', 'envelope-go' ),
			'search_items' => __( 'Search Templates', 'envelope-go' ),
			'not_found' => __( 'No templates found', 'envelope-go' ),
			'not_found_in_trash' => __( 'No templates found in trash', 'envelope-go' ),
			'all_items' => __( 'All Email Templates', 'envelope-go' )
		];

		$args = [
			'labels' => $labels,
			'public' => false,
			'publicly_queryable' => false,
			'show_ui' => true,
			'show_in_menu' => true,
			'show_in_nav_menus' => false,
			'can_export' => true,
			'has_archive' => false,
			'exclude_from_search' => true,
			'rewrite' => false,
			'capability_type' => 'post',
			'supports' => [ 'title', 'editor', 'revisions', 'thumbnail' ],
			'show_in_rest' => true, // Важно для Gutenberg
			'menu_position' => 25,
			'menu_icon' => 'dashicons-email-alt'
		];

		register_post_type( 'engo_email_template', $args );

		// Метабоксы
		add_action( 'add_meta_boxes', [ $this, 'add_all_metaboxes' ] );
		add_action( 'save_post_engo_email_template', [ $this, 'save_html_template_meta' ] );

		// Хук для подключения ресурсов в редакторе блоков
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_gutenberg_editor_assets' ] );

	}

	/**
	 * Добавляет все метабоксы для типа записи engo_email_template.
	 *
	 * @return void
	 */
	public function add_all_metaboxes() {

		// Метабокс с живым превью письма
		add_meta_box(
			'engo_admin_email_preview',
			__( 'Email preview', 'envelope-go' ),
			function () {
				echo '<iframe id="engo-email-preview-iframe"'
					. ' style="width:100%;height:800px;border:1px solid #ddd;background:#f4f4f4;">'
					. '</iframe>';
			},
			[ 'engo_email_template' ],
			'normal',
			'high'
		);

		// Метабокс с выбором HTML-шаблона
		add_meta_box(
			'engo_html_template_select',
			__( 'Email HTML Template', 'envelope-go' ),
			[ $this, 'render_email_html_template_metabox' ],
			'engo_email_template',
			'side',
			'default'
		);

		// Метабокс с настройками отправки письма
		add_meta_box(
			'engo_email_settings',
			__( 'Email Settings', 'envelope-go' ),
			[ $this, 'render_email_settings_metabox' ],
			'engo_email_template',
			'side',
			'default'
		);

	}

	/**
	 * Рендерит метабокс с настройками отправки письма.
	 *
	 * @param \WP_Post $post
	 * @return void
	 */
	public function render_email_settings_metabox( $post ) {

		wp_nonce_field( 'engo_save_email_settings', 'engo_email_settings_nonce' );

		$sender_email = get_post_meta( $post->ID, 'engo_sender_email', true );
		$reply_to_email = get_post_meta( $post->ID, 'engo_reply_to_email', true );
		$sender_name = get_post_meta( $post->ID, 'engo_sender_name', true );
		$email_subject = get_post_meta( $post->ID, 'engo_email_subject', true );

		// Имя отправителя
		echo '<p>';
		echo '<label for="engo_sender_name">' . esc_html__( 'Sender Name', 'envelope-go' ) . '</label><br>';
		echo '<input type="text" id="engo_sender_name" name="engo_sender_name" value="'
			. esc_attr( $sender_name ) . '" class="widefat" />';
		echo '<span class="description">' . esc_html__( 'Sender name (leave empty to use default)', 'envelope-go' ) . '</span>';
		echo '</p>';

		// Email отправителя
		echo '<p>';
		echo '<label for="engo_sender_email">' . esc_html__( 'Sender Email', 'envelope-go' ) . '</label><br>';
		echo '<input type="email" id="engo_sender_email" name="engo_sender_email" value="'
			. esc_attr( $sender_email ) . '" class="widefat" />';
		echo '<span class="description">' . esc_html__( 'Sender email (leave empty to use default)', 'envelope-go' ) . '</span>';
		echo '</p>';

		// Адрес для ответов
		echo '<p>';
		echo '<label for="engo_reply_to_email">' . esc_html__( 'Reply-To address', 'envelope-go' ) . '</label><br>';
		echo '<input type="email" id="engo_reply_to_email" name="engo_reply_to_email" value="'
			. esc_attr( $reply_to_email ) . '" class="widefat" />';
		echo '<span class="description">' . esc_html__( 'Reply-To address (leave empty to use default)', 'envelope-go' ) . '</span>';
		echo '</p>';

		// Тема письма
		echo '<p>';
		echo '<label for="engo_email_subject">' . esc_html__( 'Email Subject', 'envelope-go' ) . '</label><br>';
		echo '<input type="text" id="engo_email_subject" name="engo_email_subject" value="'
			. esc_attr( $email_subject ) . '" class="widefat" />';
		echo '<span class="description">' . esc_html__( 'Email subject (leave empty to use template title)', 'envelope-go' ) . '</span>';
		echo '</p>';

	}

	/**
	 * Рендерит поле выбора HTML-шаблона.
	 *
	 * @param \WP_Post $post
	 * @return void
	 */
	public function render_email_html_template_metabox( $post ) {

		wp_nonce_field( 'engo_save_html_template', 'engo_html_template_nonce' );

		// Получаем сохранённое значение
		$saved_template = get_post_meta( $post->ID, 'engo_html_template', true );

		// Получаем список доступных HTML-шаблонов
		$html_templates = engo_get_available_html_templates();

		if ( empty( $html_templates ) ) {
			echo '<p>' . esc_html__( 'No Email HTML templates found', 'envelope-go' ) . '.</p>';
			return;
		}

		echo '<select name="engo_html_template" id="engo_html_template">';
		echo '<option value="">(' . esc_html__( 'default template', 'envelope-go' ) . ')</option>';

		foreach ( $html_templates as $template ) {
			$selected = selected( $saved_template, $template['name'], false );
			$source_label = 'theme' === $template['source'] ? __( 'theme', 'envelope-go' ) : __( 'plugin', 'envelope-go' );
			echo '<option value="' . esc_attr( $template['name'] ) . '" ' . $selected . '>'
				. esc_html( $template['name'] ) . ' (' . esc_html( $source_label ) . ')'
				. '</option>';
		}

		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Select the email HTML template', 'envelope-go' ) . '.</p>';

		// Ссылка на инструкцию
		echo '<p class="description"><a href="' . esc_url( 'https://icopydoc.ru/envelope-go-kak-sozdat-svoj-html-shablon-pisma/' )
			. '?utm_source=envelope-go&utm_medium=documentation&utm_campaign=basic-version&utm_content=edit-engo-email-template-post&utm_term=kak-sozdat-svoj-html-shablon-pisma'
			. '" target="_blank" rel="noopener noreferrer">'
			. esc_html__( 'Learn how to create your own HTML email template', 'envelope-go' )
			. '</a></p>';

	}

	/**
	 * Сохраняет выбранный HTML-шаблон как post_meta.
	 *
	 * @param int $post_id
	 * @return void
	 */
	public function save_html_template_meta( $post_id ) {

		// Проверка nonce
		if ( ( ! isset( $_POST['engo_html_template_nonce'] )
			|| ! wp_verify_nonce( $_POST['engo_html_template_nonce'], 'engo_save_html_template' ) )
			&& ( ! isset( $_POST['engo_email_settings_nonce'] )
				|| ! wp_verify_nonce( $_POST['engo_email_settings_nonce'], 'engo_save_email_settings' ) )
		) {
			return;
		}

		// Проверка autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Проверка прав
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Сохраняем
		if ( isset( $_POST['engo_html_template'] ) ) {
			$template_name = sanitize_text_field( $_POST['engo_html_template'] );
			update_post_meta( $post_id, 'engo_html_template', $template_name );
		} else {
			// Если ничего не выбрано — удаляем meta
			delete_post_meta( $post_id, 'engo_html_template' );
		}

		// Сохраняем sender_name
		if ( isset( $_POST['engo_sender_name'] ) ) {
			$value = sanitize_text_field( $_POST['engo_sender_name'] );
			if ( $value ) {
				update_post_meta( $post_id, 'engo_sender_name', $value );
			} else {
				delete_post_meta( $post_id, 'engo_sender_name' );
			}
		}

		// Сохраняем sender_email
		if ( isset( $_POST['engo_sender_email'] ) ) {
			$value = sanitize_email( $_POST['engo_sender_email'] );
			if ( $value && is_email( $value ) ) {
				update_post_meta( $post_id, 'engo_sender_email', $value );
			} else {
				delete_post_meta( $post_id, 'engo_sender_email' );
			}
		}

		// Сохраняем reply_to_email
		if ( isset( $_POST['engo_reply_to_email'] ) ) {
			$value = sanitize_email( $_POST['engo_reply_to_email'] );
			if ( $value && is_email( $value ) ) {
				update_post_meta( $post_id, 'engo_reply_to_email', $value );
			} else {
				delete_post_meta( $post_id, 'engo_reply_to_email' );
			}
		}

		// Сохраняем email_subject
		if ( isset( $_POST['engo_email_subject'] ) ) {
			$value = sanitize_text_field( $_POST['engo_email_subject'] );
			if ( $value ) {
				update_post_meta( $post_id, 'engo_email_subject', $value );
			} else {
				delete_post_meta( $post_id, 'engo_email_subject' );
			}
		}

	}

	/**
	 * Подключаем стили для редактора Gutenberg (только для engo_email_template).
	 *
	 * @return void
	 */
	public function enqueue_gutenberg_editor_assets() {

		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'engo_email_template' ) {
			return;
		}

		$plugin_url = plugin_dir_url( dirname( dirname( __FILE__ ) ) );

		// Стили для редактора
		wp_enqueue_style(
			'engo-email-template-editor-style',
			$plugin_url . 'admin/css/email-template-editor.css',
			[ 'wp-edit-blocks' ],
			ENGO_PLUGIN_VERSION
		);

		// JS живого превью email (только для этого CPT)
		wp_enqueue_script(
			'engo-email-preview',
			$plugin_url . 'admin/js/engo-email-preview.js',
			[ 'wp-data' ],
			ENGO_PLUGIN_VERSION,
			true
		);

		wp_localize_script( 'engo-email-preview', 'ENGO_PREVIEW', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'engo_preview_nonce' ),
		] );

	}

}
