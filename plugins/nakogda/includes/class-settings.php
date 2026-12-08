<?php
namespace Nakogda;

defined('ABSPATH') || exit;

final class Settings {
	public static function defaults() {
		return array('organization_uid' => '', 'widget_uid' => '', 'chat_enabled' => false);
	}

	public static function get() {
		$value = get_option('nakogda_settings', array());
		$result = self::defaults();
		if (!is_array($value)) { return $result; }
		foreach (array('organization_uid', 'widget_uid') as $key) {
			$uid = Embed_Parser::uid($value[$key] ?? '');
			$result[$key] = is_wp_error($uid) ? '' : $uid;
		}
		$chat = self::boolean($value['chat_enabled'] ?? false);
		$result['chat_enabled'] = is_wp_error($chat) ? false : $chat;
		return $result;
	}

	public static function sanitize($input) {
		$previous = self::get();
		if (!current_user_can('manage_options') || !is_array($input) || array_diff(array_keys($input), array_keys(self::defaults()))) {
			return self::reject($previous);
		}
		if (in_array(null, $input, true)) { return self::reject($previous); }
		$organization = Embed_Parser::uid($input['organization_uid'] ?? $previous['organization_uid']);
		$widget = Embed_Parser::uid($input['widget_uid'] ?? ($organization === $previous['organization_uid'] ? $previous['widget_uid'] : ''));
		$chat = self::boolean($input['chat_enabled'] ?? false);
		if (is_wp_error($organization) || is_wp_error($widget) || is_wp_error($chat)) {
			return self::reject($previous);
		}
		if ($organization !== $previous['organization_uid'] && $widget === $previous['widget_uid']) { $widget = ''; }
		return array('organization_uid' => $organization, 'widget_uid' => $widget, 'chat_enabled' => $chat);
	}

	public static function import() {
		if (!current_user_can('manage_options')
			|| !isset($_POST['_nakogda_nonce'])
			|| !is_string($_POST['_nakogda_nonce'])
			|| !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_nakogda_nonce'])), 'nakogda_import')
		) {
			return new \WP_Error('nakogda_forbidden', __('Импорт отклонён. Проверьте права доступа и обновите страницу.', 'nakogda'));
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Парсер проверяет исходный код подключения целиком и возвращает только проверенные UID.
		$result = Embed_Parser::parse(wp_unslash($_POST['nakogda_embed'] ?? null));
		if (is_wp_error($result)) { return $result; }
		return array_merge(self::defaults(), $result);
	}

	public static function register() {
		register_setting('nakogda', 'nakogda_settings', array('type' => 'array', 'sanitize_callback' => array(self::class, 'sanitize'), 'default' => self::defaults(), 'show_in_rest' => false));
	}

	public static function menu() {
		add_options_page(__('НаКогда — онлайн-запись и чат', 'nakogda'), __('НаКогда', 'nakogda'), 'manage_options', 'nakogda', array(self::class, 'page'));
	}

	public static function page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html(__('Недостаточно прав для изменения настроек НаКогда.', 'nakogda')));
		}
		$settings = self::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Признак отправки формы только выбирает обработчик, который проверяет nonce и права.
		if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nakogda_import'])) {
			// Импорт показывает только нормализованные поля; сохранение требует отдельной формы.
			$result = self::import();
			if (is_wp_error($result)) {
				add_settings_error('nakogda_settings', 'nakogda_import_error', $result->get_error_message());
			} else {
				$settings = $result;
				add_settings_error('nakogda_settings', 'nakogda_import_preview', __('Код или ссылка распознаны. Проверьте UID и сохраните настройки, чтобы подключить НаКогда. Пока ничего не сохранено.', 'nakogda'), 'success');
			}
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html(__('НаКогда — онлайн-запись и чат', 'nakogda')); ?></h1>
			<?php settings_errors('nakogda_settings'); ?>
			<p><?php echo esc_html(__('Плагин бесплатный. Для работы нужен аккаунт НаКогда; условия использования сервиса определяются действующими тарифами.', 'nakogda')); ?></p>
			<p><a href="https://cabinet.nakogda.ru/" target="_blank" rel="noopener noreferrer"><?php echo esc_html(__('Открыть кабинет НаКогда', 'nakogda')); ?></a></p>
			<p><?php echo esc_html(__('Сначала настройте услуги и расписание в кабинете и скопируйте код виджета или чата. Удалите ранее установленный вручную код, чтобы избежать повторного подключения.', 'nakogda')); ?></p>
			<h2><?php echo esc_html(__('Импорт кода или ссылки подключения', 'nakogda')); ?></h2>
			<form method="post" action="<?php echo esc_url(admin_url('options-general.php?page=nakogda')); ?>">
				<?php wp_nonce_field('nakogda_import', '_nakogda_nonce'); ?>
				<input type="hidden" name="nakogda_import" value="1">
				<ol id="nakogda-import-steps">
					<li><a href="<?php echo esc_url('https://cabinet.nakogda.ru/widget/'); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(__('Откройте раздел «Виджет» в кабинете НаКогда.', 'nakogda')); ?></a></li>
					<li><?php echo esc_html(__('Скопируйте код из блока «Поставьте контейнер в нужное место».', 'nakogda')); ?></li>
					<li><?php echo esc_html(__('Вставьте скопированный код в поле ниже и нажмите «Распознать код или ссылку».', 'nakogda')); ?></li>
				</ol>
				<p id="nakogda-import-alternatives" class="description"><?php echo esc_html(__('Вместо кода можно вставить ссылку записи на time.nakogda.ru: UID организации берётся из адреса, а необязательный параметр widget задаёт UID виджета. Также поддерживаются код подключения чата и персональный адрес чата.', 'nakogda')); ?></p>
				<p><label for="nakogda-embed"><?php echo esc_html(__('Код из кабинета, ссылка записи или персональный адрес чата', 'nakogda')); ?></label></p>
				<textarea id="nakogda-embed" name="nakogda_embed" rows="5" class="large-text code" maxlength="20000" aria-describedby="nakogda-import-steps nakogda-import-alternatives nakogda-import-description"></textarea>
				<p id="nakogda-import-description" class="description"><?php echo esc_html(__('Импорт только заполняет поля ниже. Код или ссылка не выполняются и не сохраняются; запросы по ссылке не отправляются. Поддерживается одна организация. Проверка формата не подтверждает существование организации, виджета или доступность тарифа.', 'nakogda')); ?></p>
				<?php submit_button(__('Распознать код или ссылку', 'nakogda'), 'secondary'); ?>
			</form>
			<h2><?php echo esc_html(__('Настройки подключения', 'nakogda')); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields('nakogda'); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<?php self::uid_field('organization_uid', __('UID организации', 'nakogda'), __('Публичный UID из кода подключения. Проверка формата не подтверждает существование организации или доступность тарифа.', 'nakogda'), $settings); ?>
						<?php self::uid_field('widget_uid', __('UID виджета записи', 'nakogda'), __('Необязательно. Пустое значение использует основной виджет организации. При смене организации укажите её виджет или очистите поле.', 'nakogda'), $settings); ?>
						<tr><th scope="row"><?php echo esc_html(__('Онлайн-чат', 'nakogda')); ?></th><td>
							<input type="hidden" name="nakogda_settings[chat_enabled]" value="0">
							<label for="nakogda-chat-enabled"><input type="checkbox" id="nakogda-chat-enabled" name="nakogda_settings[chat_enabled]" value="1" <?php checked($settings['chat_enabled']); ?>> <?php echo esc_html(__('Показывать плавающий чат на публичных страницах', 'nakogda')); ?></label>
						</td></tr>
					</tbody>
				</table>
				<p><?php echo esc_html(__('Нажимая «Сохранить настройки», вы подключаете НаКогда для указанной организации. Чтобы отключить запись и чат, очистите UID организации и сохраните настройки.', 'nakogda')); ?></p>
				<p id="nakogda-service-description" class="description"><?php echo esc_html(__('На страницах с записью загружается внешний виджет; при включённом чате — также скрипт чата. При записи и переписке данные посетителя передаются НаКогда. Виджеты используют общую клиентскую сессию.', 'nakogda')); ?></p>
				<p><a href="https://nakogda.ru/offer/" target="_blank" rel="noopener noreferrer"><?php echo esc_html(__('Условия использования', 'nakogda')); ?></a> · <a href="https://nakogda.ru/privacy/" target="_blank" rel="noopener noreferrer"><?php echo esc_html(__('Политика конфиденциальности', 'nakogda')); ?></a></p>
				<?php submit_button(__('Сохранить настройки', 'nakogda')); ?>
			</form>
			<h2><?php echo esc_html(__('Как добавить запись', 'nakogda')); ?></h2>
			<p><?php echo esc_html(__('Добавьте на страницу блок «Запись НаКогда» или короткий код. Конкретный виджет можно выбрать в настройках блока или параметром widget.', 'nakogda')); ?></p>
			<p><code>[nakogda_booking]</code> <code>[nakogda_booking widget="UID"]</code></p>
			<p><?php echo esc_html(__('В Multisite подключайте плагин отдельно для каждого сайта. Сетевая активация не поддерживается.', 'nakogda')); ?></p>
		</div>
		<?php
	}

	private static function uid_field($key, $label, $description, $settings) {
		$id = 'nakogda-' . $key;
		?>
		<tr><th scope="row"><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label></th><td>
			<input type="text" id="<?php echo esc_attr($id); ?>" name="nakogda_settings[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($settings[$key]); ?>" class="regular-text code" maxlength="64" autocomplete="off" aria-describedby="<?php echo esc_attr($id . '-description'); ?>">
			<p id="<?php echo esc_attr($id . '-description'); ?>" class="description"><?php echo esc_html($description); ?></p>
		</td></tr>
		<?php
	}

	private static function boolean($value) {
		if (in_array($value, array(true, 1, '1'), true)) { return true; }
		if (in_array($value, array(false, 0, '0'), true)) { return false; }
		return new \WP_Error('nakogda_invalid_boolean', __('Некорректное значение переключателя.', 'nakogda'));
	}

	private static function reject($previous) {
		add_settings_error('nakogda_settings', 'nakogda_invalid_settings', __('Настройки не сохранены. Проверьте UID и настройку чата. Прежние настройки сохранены.', 'nakogda'));
		return $previous;
	}
}
