<?php
/**
 * Страница «Поискович» в консоли.
 *
 * Живёт в «Настройках»: поиск — часть поведения сайта, а не отдельный
 * раздел контента.
 *
 * @package Poiskovich
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Poiskovich_Admin {

	const SLUG = 'poiskovich';

	private static $instance = null;

	/** Хук страницы — тот, что вернул WordPress, а не собранный строкой. */
	private $hook = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_poiskovich_reindex', array( $this, 'ajax_reindex' ) );
		add_action( 'admin_notices', array( $this, 'index_notice' ) );
	}

	public function menu() {
		$this->hook = add_options_page(
			__( 'Poiskovich', 'poiskovich' ),
			__( 'Poiskovich', 'poiskovich' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}

		// Версия по времени файла: правка стилей видна сразу, без бампа
		// версии плагина и без чистки кеша браузера.
		wp_enqueue_style(
			'poiskovich-admin',
			POISKOVICH_URL . 'assets/admin.css',
			array(),
			(string) filemtime( POISKOVICH_DIR . 'assets/admin.css' )
		);

		wp_enqueue_script(
			'poiskovich-admin',
			POISKOVICH_URL . 'assets/admin.js',
			array(),
			(string) filemtime( POISKOVICH_DIR . 'assets/admin.js' ),
			true
		);

		wp_localize_script(
			'poiskovich-admin',
			'PoiskovichAdmin',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'poiskovich_reindex' ),
				'working' => __( 'Indexing…', 'poiskovich' ),
				'done'    => __( 'Done', 'poiskovich' ),
				'failed'  => __( 'Failed. Reload the page and try again.', 'poiskovich' ),
			)
		);
	}

	/**
	 * Напоминание, что индекс пуст.
	 *
	 * Без индекса плагин молча ничего не находит, и это выглядит как
	 * поломка. Лучше сказать прямо и дать ссылку.
	 */
	public function index_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! Poiskovich_Index::table_exists() ) {
			return;
		}

		$screen = get_current_screen();

		if ( $screen && self::SLUG === $screen->id ) {
			return;
		}

		$stats = Poiskovich_Index::stats();

		if ( $stats['rows'] > 0 ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Poiskovich is installed but the index has not been built yet, so search still works the old way.', 'poiskovich' ),
			esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ),
			esc_html__( 'Build index', 'poiskovich' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Действия                                                            */
	/* ------------------------------------------------------------------ */

	public function handle_actions() {
		if ( ! isset( $_POST['poiskovich_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		check_admin_referer( 'poiskovich_actions' );

		$action = sanitize_key( wp_unslash( $_POST['poiskovich_action'] ) );
		$notice = '';

		if ( 'save' === $action ) {
			/*
			 * Санитайзер здесь один и общий — Poiskovich_Settings::sanitize():
			 * он разбирает форму по известным ключам, приводит числа к целым,
			 * строки прогоняет через sanitize_text_field(), а всё незнакомое
			 * выбрасывает. Обрабатывать массив ещё и тут значило бы завести
			 * вторую проверку, которая рано или поздно разойдётся с первой.
			 *
			 * Страница разбита на вкладки, форма у каждой своя, поэтому
			 * $_POST['poiskovich'] содержит только поля текущей вкладки.
			 * Скрытое поле poiskovich_section говорит sanitize(), какие ключи
			 * можно перезаписывать, — иначе сохранение одной вкладки обнулило
			 * бы настройки остальных.
			 */
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$input   = isset( $_POST['poiskovich'] ) ? (array) wp_unslash( $_POST['poiskovich'] ) : array();
			$section = isset( $_POST['poiskovich_section'] ) ? sanitize_key( wp_unslash( $_POST['poiskovich_section'] ) ) : null;
			$was     = Poiskovich_Settings::all();
			$clean   = Poiskovich_Settings::sanitize( $input, $section, $was );

			update_option( Poiskovich_Settings::OPTION, $clean );

			$notice = 'saved';

			/*
			 * Состав индекса зависит от типов записей и списка полей.
			 * Если они изменились, старый индекс врёт — предупреждаем, что
			 * нужна переиндексация, а не делаем её молча: на большом сайте
			 * это минуты работы.
			 */
			if ( $was['post_types'] !== $clean['post_types'] || $was['meta_keys'] !== $clean['meta_keys'] ) {
				$notice = 'saved_reindex';
			}
		}

		if ( 'clear_log' === $action ) {
			Poiskovich_Log::clear();
			$notice = 'log_cleared';
		}

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => self::SLUG, 'poiskovich_notice' => $notice ),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/** Переиндексация порциями: одна порция на запрос. */
	public function ajax_reindex() {
		check_ajax_referer( 'poiskovich_reindex', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'poiskovich' ) ), 403 );
		}

		$offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;

		$result = Poiskovich_Index::instance()->rebuild( $offset, 50 );
		$stats  = Poiskovich_Index::stats();

		wp_send_json_success(
			array(
				'processed' => $result['processed'],
				'total'     => $result['total'],
				'finished'  => $result['finished'],
				'rows'      => $stats['rows'],
				'size'      => size_format( $stats['size'] ),
			)
		);
	}

	private function notice() {
		if ( ! isset( $_GET['poiskovich_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		/*
		 * saved_reindex получает свою кнопку прямо в уведомлении.
		 *
		 * С тех пор как страница разбита на вкладки, кнопка «Построить
		 * индекс заново» живёт только на «Обзоре» — без прямой ссылки здесь
		 * человек на вкладке «Где искать» увидел бы предупреждение и не
		 * понял бы, куда идти, чтобы его выполнить.
		 */
		$map = array(
			'saved'         => array( 'success', __( 'Settings saved.', 'poiskovich' ), '' ),
			'saved_reindex' => array(
				'warning',
				__( 'Settings saved. What gets indexed has changed — rebuild the index, otherwise search keeps using the old data.', 'poiskovich' ),
				' <a href="' . esc_url( $this->tab_url( 'overview' ) ) . '">' . esc_html__( 'Rebuild index →', 'poiskovich' ) . '</a>',
			),
			'log_cleared'   => array( 'success', __( 'Query log cleared.', 'poiskovich' ), '' ),
		);

		$key = sanitize_key( wp_unslash( $_GET['poiskovich_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( isset( $map[ $key ] ) ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s%s</p></div>',
				esc_attr( $map[ $key ][0] ),
				esc_html( $map[ $key ][1] ),
				$map[ $key ][2] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- собран из esc_url()/esc_html__() выше.
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Вывод                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Вкладки страницы.
	 *
	 * Раньше всё стояло одним длинным списком карточек друг под другом —
	 * при десятке настроек и журнале запросов на одной странице выглядело
	 * свалкой. Разбито так же, как у «Наладки» и ProstoSEO: «Обзор» —
	 * сводка и переход, дальше — по смыслу настроек.
	 */
	private function tabs() {
		return array(
			'overview'  => __( 'Overview', 'poiskovich' ),
			'where'     => __( 'Where to search', 'poiskovich' ),
			'relevance' => __( 'Relevance', 'poiskovich' ),
			'redirects' => __( 'Redirects', 'poiskovich' ),
			'log'       => __( 'Query log', 'poiskovich' ),
		);
	}

	private function current_tab() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = $this->tabs();

		return isset( $tabs[ $tab ] ) ? $tab : 'overview';
	}

	private function tab_url( $tab ) {
		return add_query_arg( array( 'page' => self::SLUG, 'tab' => $tab ), admin_url( 'options-general.php' ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$current = $this->current_tab();
		?>
		<div class="poiskovich-page">
		<div class="poiskovich-wrap">
			<?php
			/*
			 * Шапка как у остальных наших плагинов: знак продукта, имя и
			 * подпись одной строкой. Раньше здесь был голый <h1> и страница
			 * выглядела чужой рядом с «Наладкой» и ProstoSEO.
			 */
			?>
			<div class="poiskovich-header">
				<div class="poiskovich-logo-mark">
					<img src="<?php echo esc_url( POISKOVICH_URL . 'assets/logo-mark.png' ); ?>" alt="" />
				</div>
				<div class="poiskovich-header-text">
					<h1><?php esc_html_e( 'Poiskovich', 'poiskovich' ); ?></h1>
					<p><?php esc_html_e( 'Search that understands word forms: "светильники" finds "светильник"', 'poiskovich' ); ?></p>
				</div>
			</div>

			<div class="poiskovich-tabs">
				<?php foreach ( $this->tabs() as $slug => $label ) : ?>
					<a class="poiskovich-tab <?php echo $current === $slug ? 'active' : ''; ?>" href="<?php echo esc_url( $this->tab_url( $slug ) ); ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</div>

			<?php $this->notice(); ?>

			<?php
			switch ( $current ) {
				case 'where':
					$this->render_where_tab();
					break;
				case 'relevance':
					$this->render_relevance_tab();
					break;
				case 'redirects':
					$this->render_redirects_tab();
					break;
				case 'log':
					$this->render_log();
					break;
				default:
					$this->render_overview_tab();
			}
			?>

			<?php $this->render_family(); ?>
		</div>
		<?php
	}

	private function render_overview_tab() {
		$stats = Poiskovich_Index::stats();
		?>
		<p class="poiskovich-lead">
			<?php esc_html_e( 'Works in place of the standard WordPress search — no theme templates to change.', 'poiskovich' ); ?>
		</p>

		<?php $this->render_index_card( $stats ); ?>

		<div class="poiskovich-section-title"><?php esc_html_e( 'Quick links', 'poiskovich' ); ?></div>
		<?php
		$links = array(
			'where'     => array( __( 'Where to search', 'poiskovich' ), __( 'Post types, custom fields, posts to exclude', 'poiskovich' ) ),
			'relevance' => array( __( 'Relevance', 'poiskovich' ), __( 'Weights per field and per post type', 'poiskovich' ) ),
			'redirects' => array( __( 'Redirects', 'poiskovich' ), __( 'Send a query straight to a page instead of showing results', 'poiskovich' ) ),
			'log'       => array( __( 'Query log', 'poiskovich' ), __( 'What visitors searched for, and what they could not find', 'poiskovich' ) ),
		);
		foreach ( $links as $slug => $info ) :
			?>
			<div class="poiskovich-setting-card">
				<div class="poiskovich-setting-info">
					<h4><?php echo esc_html( $info[0] ); ?></h4>
					<p><?php echo esc_html( $info[1] ); ?></p>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( $this->tab_url( $slug ) ); ?>"><?php esc_html_e( 'Open', 'poiskovich' ); ?></a>
			</div>
			<?php
		endforeach;
	}

	private function render_where_tab() {
		$options = Poiskovich_Settings::all();
		$types   = get_post_types( array( 'public' => true ), 'objects' );
		?>
		<div class="poiskovich-section-title"><?php esc_html_e( 'Where to search', 'poiskovich' ); ?></div>

		<form method="post">
			<?php wp_nonce_field( 'poiskovich_actions' ); ?>
			<input type="hidden" name="poiskovich_action" value="save">
			<input type="hidden" name="poiskovich_section" value="where">

			<div class="poiskovich-card">
				<div class="poiskovich-field">
					<label class="poiskovich-label"><?php esc_html_e( 'Post types', 'poiskovich' ); ?></label>

					<?php foreach ( $types as $slug => $type ) : ?>
						<?php if ( 'attachment' === $slug ) { continue; } ?>
						<label class="poiskovich-check">
							<input type="checkbox" name="poiskovich[post_types][]" value="<?php echo esc_attr( $slug ); ?>"
								<?php checked( in_array( $slug, $options['post_types'], true ) ); ?> />
							<?php echo esc_html( $type->labels->name ); ?>
						</label>
					<?php endforeach; ?>
				</div>

				<div class="poiskovich-field">
					<label class="poiskovich-label" for="pk-meta"><?php esc_html_e( 'Custom fields', 'poiskovich' ); ?></label>
					<textarea id="pk-meta" name="poiskovich[meta_keys]" rows="3" class="large-text code"
						placeholder="_sku&#10;_custom_field"><?php echo esc_textarea( implode( "\n", (array) $options['meta_keys'] ) ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'One key per line. For example _sku, so products can be found by their SKU. Indexing every field is a bad idea: they hold plugin internals that would clutter the results.', 'poiskovich' ); ?>
					</p>
				</div>

				<div class="poiskovich-field">
					<label class="poiskovich-label" for="pk-exclude"><?php esc_html_e( 'Never show posts with these IDs', 'poiskovich' ); ?></label>
					<input type="text" id="pk-exclude" name="poiskovich[exclude_ids]" class="regular-text"
						value="<?php echo esc_attr( implode( ', ', (array) $options['exclude_ids'] ) ); ?>" placeholder="12, 34">
					<p class="description"><?php esc_html_e( 'Comma separated. Usually service pages such as "Thank you for your order" and other technical posts.', 'poiskovich' ); ?></p>
				</div>
			</div>

			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'poiskovich' ); ?></button></p>
		</form>
		<?php
	}

	private function render_relevance_tab() {
		$options = Poiskovich_Settings::all();
		?>
		<div class="poiskovich-section-title"><?php esc_html_e( 'What matters most in results', 'poiskovich' ); ?></div>

		<form method="post">
			<?php wp_nonce_field( 'poiskovich_actions' ); ?>
			<input type="hidden" name="poiskovich_action" value="save">
			<input type="hidden" name="poiskovich_section" value="relevance">

			<div class="poiskovich-card">
				<p class="description" style="margin-top:0">
					<?php esc_html_e( 'How much a match here lifts the post. Set 0 to ignore this source completely.', 'poiskovich' ); ?>
				</p>

				<div class="poiskovich-weights">
					<?php
					$weights = array(
						'weight_title'    => __( 'Title', 'poiskovich' ),
						'weight_excerpt'  => __( 'Excerpt', 'poiskovich' ),
						'weight_taxonomy' => __( 'Categories and tags', 'poiskovich' ),
						'weight_content'  => __( 'Body', 'poiskovich' ),
						'weight_meta'     => __( 'Custom fields', 'poiskovich' ),
					);
					?>
					<?php foreach ( $weights as $key => $label ) : ?>
						<label>
							<span><?php echo esc_html( $label ); ?></span>
							<input type="number" name="poiskovich[<?php echo esc_attr( $key ); ?>]"
								value="<?php echo (int) $options[ $key ]; ?>" min="0" max="20" class="small-text">
						</label>
					<?php endforeach; ?>
				</div>

				<?php if ( count( $options['post_types'] ) > 1 ) : ?>
					<div class="poiskovich-field">
						<label class="poiskovich-label"><?php esc_html_e( 'Weight per post type', 'poiskovich' ); ?></label>
						<div class="poiskovich-weights">
							<?php foreach ( $options['post_types'] as $slug ) : ?>
								<?php $obj = get_post_type_object( $slug ); ?>
								<?php if ( ! $obj ) { continue; } ?>
								<label>
									<span><?php echo esc_html( $obj->labels->name ); ?></span>
									<input type="number" step="0.5" min="0" max="10" class="small-text"
										name="poiskovich[type_weights][<?php echo esc_attr( $slug ); ?>]"
										value="<?php echo esc_attr( isset( $options['type_weights'][ $slug ] ) ? $options['type_weights'][ $slug ] : 1 ); ?>">
								</label>
							<?php endforeach; ?>
						</div>
						<p class="description">
							<?php esc_html_e( 'A multiplier for every post of this type. Set products to 2 if they should rank above blog posts. In Relevanssi this is a paid feature.', 'poiskovich' ); ?>
						</p>
					</div>
				<?php endif; ?>

				<label class="poiskovich-check">
					<input type="hidden" name="poiskovich[match_all]" value="0">
					<input type="checkbox" name="poiskovich[match_all]" value="1" <?php checked( $options['match_all'], 1 ); ?> />
					<span>
						<?php esc_html_e( 'Require every word of the query', 'poiskovich' ); ?>
						<span class="description" style="display:block">
							<?php esc_html_e( 'Otherwise "red sofa" returns everything red and every sofa, and what was wanted drowns.', 'poiskovich' ); ?>
						</span>
					</span>
				</label>

				<label class="poiskovich-check">
					<input type="hidden" name="poiskovich[highlight]" value="0">
					<input type="checkbox" name="poiskovich[highlight]" value="1" <?php checked( $options['highlight'], 1 ); ?> />
					<?php esc_html_e( 'Highlight matched words in the results', 'poiskovich' ); ?>
				</label>

				<label class="poiskovich-check">
					<input type="hidden" name="poiskovich[log_enabled]" value="0">
					<input type="checkbox" name="poiskovich[log_enabled]" value="1" <?php checked( $options['log_enabled'], 1 ); ?> />
					<?php esc_html_e( 'Keep a query log', 'poiskovich' ); ?>
				</label>
			</div>

			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'poiskovich' ); ?></button></p>
		</form>
		<?php
	}

	private function render_redirects_tab() {
		$options = Poiskovich_Settings::all();
		?>
		<form method="post">
			<?php wp_nonce_field( 'poiskovich_actions' ); ?>
			<input type="hidden" name="poiskovich_action" value="save">
			<input type="hidden" name="poiskovich_section" value="redirects">

			<?php $this->render_redirects( $options ); ?>

			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'poiskovich' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Остальные наши плагины.
	 *
	 * «Поискович» бесплатный целиком, продавать внутри него нечего — но
	 * человек, который его поставил, чаще всего не знает, что у нас есть
	 * ещё. Поэтому не баннер и не всплывающее окно, а короткий список в
	 * самом низу страницы настроек: увидит тот, кто досмотрел до конца.
	 *
	 * Список статический: бесплатный плагин не должен ходить в сеть ради
	 * такого блока.
	 */
	private function render_family() {
		$plugins = array(
			array(
				'name' => __( 'Site Tune-Up', 'poiskovich' ),
				'desc' => __( 'Code cleanup, search engine readiness, redirects and basic protection. Free version plus PRO.', 'poiskovich' ),
				'url'  => 'https://wpmarkets.ru/product/naladka/',
				'free' => true,
			),
			array(
				'name' => __( 'ProstoSEO', 'poiskovich' ),
				'desc' => __( 'SEO without twenty tabs of settings: titles, social previews, sitemap, breadcrumbs. Free version plus PRO.', 'poiskovich' ),
				'url'  => 'https://wpmarkets.ru/product/prosto-seo-pro/',
				'free' => true,
			),
			array(
				'name' => __( 'Primerka', 'poiskovich' ),
				'desc' => __( 'Preview a new theme on your own site without switching it on for visitors, and compare two side by side. Free.', 'poiskovich' ),
				'url'  => 'https://wpmarkets.ru/product/primerka/',
				'free' => true,
			),
			array(
				'name' => __( 'TapBar', 'poiskovich' ),
				'desc' => __( 'A bar of icons at the bottom of the phone screen, where the thumb actually reaches.', 'poiskovich' ),
				'url'  => 'https://wpmarkets.ru/product/tapbar/',
				'free' => false,
			),
		);
		?>
		<h2><?php esc_html_e( 'More from WPMarkets.Ru', 'poiskovich' ); ?></h2>

		<div class="poiskovich-card poiskovich-family">
			<ul>
				<?php foreach ( $plugins as $plugin ) : ?>
					<li>
						<a href="<?php echo esc_url( $plugin['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $plugin['name'] ); ?></a>
						<?php if ( $plugin['free'] ) : ?>
							<span class="poiskovich-free"><?php esc_html_e( 'free version available', 'poiskovich' ); ?></span>
						<?php endif; ?>
						<span class="poiskovich-family-desc"><?php echo esc_html( $plugin['desc'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p style="margin:12px 0 0">
				<a href="https://wpmarkets.ru/catalog/" target="_blank" rel="noopener"><?php esc_html_e( 'All plugins →', 'poiskovich' ); ?></a>
			</p>
		</div>
		<?php
	}

	private function render_index_card( array $stats ) {
		$types = Poiskovich_Index::post_types();
		$total = 0;

		foreach ( $types as $type ) {
			$counts = wp_count_posts( $type );
			$total += isset( $counts->publish ) ? (int) $counts->publish : 0;
		}
		?>
		<div class="poiskovich-card poiskovich-index">
			<div class="poiskovich-index-stats">
				<div>
					<strong><?php echo esc_html( number_format_i18n( $stats['posts'] ) ); ?></strong>
					<span><?php esc_html_e( 'posts indexed', 'poiskovich' ); ?></span>
				</div>
				<div>
					<strong><?php echo esc_html( number_format_i18n( $stats['rows'] ) ); ?></strong>
					<span><?php esc_html_e( 'words', 'poiskovich' ); ?></span>
				</div>
				<div>
					<strong><?php echo esc_html( size_format( $stats['size'] ) ); ?></strong>
					<span><?php esc_html_e( 'table size', 'poiskovich' ); ?></span>
				</div>
				<div>
					<strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong>
					<span><?php esc_html_e( 'published in total', 'poiskovich' ); ?></span>
				</div>
			</div>

			<div class="poiskovich-index-action">
				<button type="button" class="button button-primary" id="poiskovich-reindex"
					data-total="<?php echo (int) $total; ?>">
					<?php esc_html_e( 'Rebuild index', 'poiskovich' ); ?>
				</button>
				<progress id="poiskovich-progress" max="100" value="0" hidden></progress>
				<span id="poiskovich-status"></span>
				<p class="description">
					<?php esc_html_e( 'Runs in batches, so keep this page open. New and edited posts are indexed automatically — a rebuild is only needed after changing the settings or a bulk content edit.', 'poiskovich' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Перенаправления частых запросов.
	 *
	 * У Relevanssi это платная возможность. Правило работает по основам,
	 * поэтому одна строка покрывает все формы слова.
	 */
	private function render_redirects( array $options ) {
		$rules = (array) $options['redirects'];

		// Пустая строка в конце, чтобы было куда вписать новое правило.
		$rules[] = array( 'query' => '', 'url' => '' );
		?>
		<h2><?php esc_html_e( 'Query redirects', 'poiskovich' ); ?></h2>

		<div class="poiskovich-card">
			<p class="description" style="margin-top:0">
				<?php esc_html_e( 'Someone searches for "shipping" and lands straight on your shipping page instead of a results list. The rule matches every form of the word.', 'poiskovich' ); ?>
			</p>

			<table class="poiskovich-redirects">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Query', 'poiskovich' ); ?></th>
						<th><?php esc_html_e( 'Where to send', 'poiskovich' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rules as $i => $rule ) : ?>
						<tr>
							<td>
								<input type="text" name="poiskovich[redirects][<?php echo (int) $i; ?>][query]"
									value="<?php echo esc_attr( isset( $rule['query'] ) ? $rule['query'] : '' ); ?>"
									class="regular-text" placeholder="<?php esc_attr_e( 'shipping', 'poiskovich' ); ?>">
							</td>
							<td>
								<input type="url" name="poiskovich[redirects][<?php echo (int) $i; ?>][url]"
									value="<?php echo esc_attr( isset( $rule['url'] ) ? $rule['url'] : '' ); ?>"
									class="regular-text" placeholder="<?php echo esc_attr( home_url( '/delivery/' ) ); ?>">
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'To delete a rule, clear its fields and save.', 'poiskovich' ); ?></p>
		</div>
		<?php
	}

	private function render_log() {
		if ( ! Poiskovich_Log::table_exists() ) {
			return;
		}

		$empty = Poiskovich_Log::top( 20, true );
		$all   = Poiskovich_Log::top( 20 );
		?>
		<h2><?php esc_html_e( 'What visitors searched for', 'poiskovich' ); ?></h2>

		<?php if ( ! $all ) : ?>
			<div class="poiskovich-card">
				<p style="margin:0"><?php esc_html_e( 'Nobody has searched yet. Entries appear on their own — your own searches as an administrator are not logged.', 'poiskovich' ); ?></p>
			</div>
			<?php return; ?>
		<?php endif; ?>

		<div class="poiskovich-logs">
			<div class="poiskovich-card">
				<h3><?php esc_html_e( 'Searched but not found', 'poiskovich' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'The useful part: this is a list of what your site does not have, or what is named in words your visitors do not use.', 'poiskovich' ); ?>
				</p>

				<?php if ( ! $empty ) : ?>
					<p><?php esc_html_e( 'No such queries — everything is being found.', 'poiskovich' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Query', 'poiskovich' ); ?></th><th><?php esc_html_e( 'Times', 'poiskovich' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $empty as $row ) : ?>
								<tr>
									<td><?php echo esc_html( $row->query ); ?></td>
									<td><?php echo (int) $row->hits; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="poiskovich-card">
				<h3><?php esc_html_e( 'Most frequent', 'poiskovich' ); ?></h3>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Query', 'poiskovich' ); ?></th><th><?php esc_html_e( 'Times', 'poiskovich' ); ?></th><th><?php esc_html_e( 'Results', 'poiskovich' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $all as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row->query ); ?></td>
								<td><?php echo (int) $row->hits; ?></td>
								<td>
									<?php
									if ( (int) $row->found < 0 ) {
										esc_html_e( 'redirected', 'poiskovich' );
									} else {
										echo (int) $row->found;
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>

		<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Clear the query log?', 'poiskovich' ) ); ?>');">
			<?php wp_nonce_field( 'poiskovich_actions' ); ?>
			<input type="hidden" name="poiskovich_action" value="clear_log">
			<button type="submit" class="button"><?php esc_html_e( 'Clear log', 'poiskovich' ); ?></button>
		</form>
		<?php
	}
}
