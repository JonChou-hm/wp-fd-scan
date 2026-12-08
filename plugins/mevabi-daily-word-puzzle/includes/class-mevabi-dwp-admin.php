<?php
/**
 * Admin panel: shortcode generator (no data stored).
 *
 * @package MevabiDWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mevabi_DWP_Admin {

	private $hooks = array();

	public function __construct() {
		add_action( 'admin_menu',            array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/* -----------------------------------------------------------------
	 * Menu
	 * -------------------------------------------------------------- */
	public function register_menus() {
		add_menu_page(
			__( 'Mevabi Daily Word Puzzle', 'mevabi-daily-word-puzzle' ),
			__( 'Daily Word Puzzle', 'mevabi-daily-word-puzzle' ),
			'manage_options',
			'mevabi-dwp',
			array( $this, 'render_generator_page' ),
			'dashicons-editor-table',
			30
		);

		add_submenu_page(
			'mevabi-dwp',
			__( 'Shortcode Generator', 'mevabi-daily-word-puzzle' ),
			__( 'Shortcode Generator', 'mevabi-daily-word-puzzle' ),
			'manage_options',
			'mevabi-dwp',
			array( $this, 'render_generator_page' )
		);

		$this->hooks[] = add_submenu_page(
			'mevabi-dwp',
			__( 'Daily Word Puzzle PRO', 'mevabi-daily-word-puzzle' ),
			__( 'Daily Word Puzzle PRO', 'mevabi-daily-word-puzzle' ),
			'manage_options',
			'mevabi-dwp-pro',
			array( $this, 'render_pro_page' )
		);

		$this->hooks[] = add_submenu_page(
			'mevabi-dwp',
			__( 'Mevabi Family Plugins', 'mevabi-daily-word-puzzle' ),
			__( 'Mevabi Family Plugins', 'mevabi-daily-word-puzzle' ),
			'manage_options',
			'mevabi-dwp-family',
			array( $this, 'render_family_page' )
		);
	}

	/* -----------------------------------------------------------------
	 * DWP Pro page
	 * -------------------------------------------------------------- */
	public function render_pro_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$buy_url = 'https://mevabilabs.com/mevabi-daily-word-puzzle/';
		$yes     = '<span class="mevabi-dwp-yes" aria-label="' . esc_attr__( 'Included', 'mevabi-daily-word-puzzle' ) . '">&#10003;</span>';
		$no      = '<span class="mevabi-dwp-no" aria-label="' . esc_attr__( 'Not included', 'mevabi-daily-word-puzzle' ) . '">&mdash;</span>';

		$rows = array(
			array( __( 'Words up to 15 letters', 'mevabi-daily-word-puzzle' ), __( 'Up to 5 letters', 'mevabi-daily-word-puzzle' ), $yes ),
			array( __( 'Multiple words and levels', 'mevabi-daily-word-puzzle' ), $no, $yes ),
			array( __( 'Countdown timer', 'mevabi-daily-word-puzzle' ), $no, $yes ),
			array( __( 'Custom lives system', 'mevabi-daily-word-puzzle' ), $no, $yes ),
			array( __( 'Start and end screens', 'mevabi-daily-word-puzzle' ), $no, $yes ),
			array( __( 'Extended shortcode generator', 'mevabi-daily-word-puzzle' ), $no, $yes ),
			array( __( 'Extended Gutenberg block', 'mevabi-daily-word-puzzle' ), $no, $yes ),
			array( __( 'Lifetime updates', 'mevabi-daily-word-puzzle' ), $no, $yes ),
			array( __( 'Unlimited websites', 'mevabi-daily-word-puzzle' ), $no, $yes ),
		);
		?>
		<div class="wrap mevabi-dwp-pro">
			<h1><?php esc_html_e( 'Daily Word Puzzle PRO', 'mevabi-daily-word-puzzle' ); ?></h1>
			<div class="mevabi-dwp-pro-invite">
				<h2><?php esc_html_e( 'Take your Daily Word Puzzle to the next level', 'mevabi-daily-word-puzzle' ); ?></h2>
				<p><?php esc_html_e( 'Upgrade to Mevabi Daily Word Puzzle Pro and unlock longer words, multiple levels, a countdown timer, custom lives, start and end screens, and much more.', 'mevabi-daily-word-puzzle' ); ?></p>
				<a class="button button-primary button-hero" href="<?php echo esc_url( $buy_url ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get Daily Word Puzzle Pro', 'mevabi-daily-word-puzzle' ); ?>
				</a>
			</div>

			<table class="widefat striped mevabi-dwp-compare">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Feature', 'mevabi-daily-word-puzzle' ); ?></th>
						<th><?php esc_html_e( 'Free', 'mevabi-daily-word-puzzle' ); ?></th>
						<th><?php esc_html_e( 'Pro', 'mevabi-daily-word-puzzle' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row[0] ); ?></td>
						<td><?php echo wp_kses_post( $row[1] ); ?></td>
						<td><?php echo wp_kses_post( $row[2] ); ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p>
				<a class="button button-primary button-hero" href="<?php echo esc_url( $buy_url ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Upgrade to Daily Word Puzzle Pro', 'mevabi-daily-word-puzzle' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/* -----------------------------------------------------------------
	 * Mevabi Family Plugins page
	 * -------------------------------------------------------------- */
	public function render_family_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$plugins = array(
			array(
				'name' => 'Mevabi Word Search Puzzle Builder',
				'url'  => 'https://wordpress.org/plugins/mevabi-word-search-puzzle-builder/',
				'desc' => __( 'Create fully interactive word search puzzles anywhere on your site using a simple shortcode.', 'mevabi-daily-word-puzzle' ),
				'img'  => 'icon-256x256-1.png',
			),
			array(
				'name' => 'Mevabi Related Posts Inline',
				'url'  => 'https://wordpress.org/plugins/mevabi-related-posts-inline/',
				'desc' => __( 'Automatically display related posts inline inside your content with three modern card designs, full color control, and zero dependencies.', 'mevabi-daily-word-puzzle' ),
				'img'  => 'icon-256x256-2.gif',
			),
			array(
				'name' => 'Mevabi Auto Image Finder & Inserter',
				'url'  => 'https://wordpress.org/plugins/mevabi-auto-image-finder-importer/',
				'desc' => __( 'Search, find and insert free stock photos, royalty-free images and GIFs directly from the WordPress editor. Works with Gutenberg and Classic Editor.', 'mevabi-daily-word-puzzle' ),
				'img'  => 'icon-256x256-3.gif',
			),
			array(
				'name' => 'Mevabi Shortest – Fast Test & Quiz Generator',
				'url'  => 'https://wordpress.org/plugins/mevabi-shortest/',
				'desc' => __( 'Create interactive scored tests, quizzes, questionnaires and assessments in WordPress using a simple shortcode and an easy visual builder.', 'mevabi-daily-word-puzzle' ),
				'img'  => 'icon-256x256-4.png',
			),
			array(
				'name' => 'Mevabi Daily Image Block – One Day, One Image',
				'url'  => 'https://wordpress.org/plugins/mevabi-daily-image-block/',
				'desc' => __( 'A daily image plugin with shortcode + Gutenberg block and anti-cache REST hydration for fresh day-based output.', 'mevabi-daily-word-puzzle' ),
				'img'  => 'icon-256x256-5.gif',
			),
		);
		?>
		<div class="wrap mevabi-dwp-family">
			<h1><?php esc_html_e( 'Mevabi Family Plugins', 'mevabi-daily-word-puzzle' ); ?></h1>
			<p class="description"><?php esc_html_e( 'More plugins developed by Mevabi.', 'mevabi-daily-word-puzzle' ); ?></p>
			<div class="mevabi-dwp-family-list">
				<?php foreach ( $plugins as $plugin ) : ?>
				<div class="mevabi-dwp-family-item">
					<img src="<?php echo esc_url( MEVABI_DWP_URL . 'assets/images/' . $plugin['img'] ); ?>" alt="<?php echo esc_attr( $plugin['name'] ); ?>" width="96" height="96">
					<div class="mevabi-dwp-family-info">
						<h3><a href="<?php echo esc_url( $plugin['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $plugin['name'] ); ?></a></h3>
						<p><?php echo esc_html( $plugin['desc'] ); ?></p>
						<a class="button" href="<?php echo esc_url( $plugin['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View plugin', 'mevabi-daily-word-puzzle' ); ?></a>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/* -----------------------------------------------------------------
	 * Assets
	 * -------------------------------------------------------------- */
	public function enqueue_assets( $hook ) {
		$is_generator = ( 'toplevel_page_mevabi-dwp' === $hook );

		if ( ! $is_generator && ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'mevabi-dwp-admin',
			MEVABI_DWP_URL . 'assets/css/admin.css',
			array(),
			MEVABI_DWP_VERSION
		);

		if ( ! $is_generator ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script(
			'mevabi-dwp-admin',
			MEVABI_DWP_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-color-picker' ),
			MEVABI_DWP_VERSION,
			true
		);
	}

	/* -----------------------------------------------------------------
	 * Generator page
	 * -------------------------------------------------------------- */
	public function render_generator_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$submitted = isset( $_GET['mevabi_dwp_generate'] ) && isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'mevabi_dwp_generate' );

		$word      = '';
		$correct   = '#6aaa64';
		$present   = '#c9b458';
		$absent    = '#787c7e';
		$shortcode = '';

		if ( $submitted ) {
			$word    = strtoupper( preg_replace( '/[^A-Za-zÀ-ÖØ-öø-ÿ]/', '', sanitize_text_field( wp_unslash( $_GET['word'] ?? '' ) ) ) );
			$correct = sanitize_hex_color( wp_unslash( $_GET['color_correct'] ?? '' ) ) ?: '#6aaa64';
			$present = sanitize_hex_color( wp_unslash( $_GET['color_present'] ?? '' ) ) ?: '#c9b458';
			$absent  = sanitize_hex_color( wp_unslash( $_GET['color_absent']  ?? '' ) ) ?: '#787c7e';

			if ( ! empty( $word ) && mb_strlen( $word ) <= MEVABI_DWP_MAX_LETTERS ) {
				$shortcode = sprintf(
					'[mevabiwd 1="%s" correct="%s" present="%s" absent="%s"]',
					esc_attr( $word ),
					esc_attr( $correct ),
					esc_attr( $present ),
					esc_attr( $absent )
				);
			}
		}

		/* Build the nonce URL for the form action */
		$form_action = wp_nonce_url(
			admin_url( 'admin.php?page=mevabi-dwp&mevabi_dwp_generate=1' ),
			'mevabi_dwp_generate'
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Daily Word Puzzle — Shortcode Generator', 'mevabi-daily-word-puzzle' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Fill in the word and choose your colours, then click "Generate Shortcode". Copy the result and paste it into any post, page or widget.', 'mevabi-daily-word-puzzle' ); ?>
			</p>
			<hr>

			<?php if ( isset( $_GET['mevabi_dwp_generate'] ) && empty( $shortcode ) ) : ?>
			<div class="notice notice-error inline">
				<p><?php esc_html_e( 'Please enter a valid word (1–5 letters, no numbers or symbols).', 'mevabi-daily-word-puzzle' ); ?></p>
			</div>
			<?php endif; ?>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page"                value="mevabi-dwp">
				<input type="hidden" name="mevabi_dwp_generate" value="1">
				<?php wp_nonce_field( 'mevabi_dwp_generate' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="word"><?php esc_html_e( 'Word (1–5 letters)', 'mevabi-daily-word-puzzle' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="word"
								name="word"
								value="<?php echo esc_attr( $word ); ?>"
								class="regular-text mevabi-dwp-word-input"
								maxlength="5"
								required
								autocomplete="off"
								pattern="[A-Za-zÀ-ÖØ-öø-ÿ]{1,5}"
							>
							<p class="description">
								<?php esc_html_e( 'Maximum 5 letters. This will be the answer the player must guess.', 'mevabi-daily-word-puzzle' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Correct letter colour', 'mevabi-daily-word-puzzle' ); ?></th>
						<td>
							<input type="text" name="color_correct" value="<?php echo esc_attr( $correct ); ?>" class="mevabi-dwp-color-picker" data-default-color="#6aaa64">
							<p class="description"><?php esc_html_e( 'Letter is in the word and in the right position.', 'mevabi-daily-word-puzzle' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Present letter colour', 'mevabi-daily-word-puzzle' ); ?></th>
						<td>
							<input type="text" name="color_present" value="<?php echo esc_attr( $present ); ?>" class="mevabi-dwp-color-picker" data-default-color="#c9b458">
							<p class="description"><?php esc_html_e( 'Letter is in the word but in the wrong position.', 'mevabi-daily-word-puzzle' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Absent letter colour', 'mevabi-daily-word-puzzle' ); ?></th>
						<td>
							<input type="text" name="color_absent" value="<?php echo esc_attr( $absent ); ?>" class="mevabi-dwp-color-picker" data-default-color="#787c7e">
							<p class="description"><?php esc_html_e( 'Letter is not in the word at all.', 'mevabi-daily-word-puzzle' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Generate Shortcode', 'mevabi-daily-word-puzzle' ), 'primary', 'submit', false ); ?>
			</form>

			<?php if ( ! empty( $shortcode ) ) : ?>
			<div class="mevabi-dwp-shortcode-result">
				<h2><?php esc_html_e( 'Your Shortcode', 'mevabi-daily-word-puzzle' ); ?></h2>
				<div class="mevabi-dwp-shortcode-box">
					<code id="mevabi-dwp-sc-output"><?php echo esc_html( $shortcode ); ?></code>
					<button type="button" class="button mevabi-dwp-copy-btn" data-clipboard-target="#mevabi-dwp-sc-output">
						<?php esc_html_e( 'Copy', 'mevabi-daily-word-puzzle' ); ?>
					</button>
				</div>
				<p class="description">
					<?php esc_html_e( 'Paste this shortcode into any post, page or text widget.', 'mevabi-daily-word-puzzle' ); ?>
				</p>
				<div class="mevabi-dwp-colour-preview">
					<span class="mevabi-dwp-color-dot" style="background:<?php echo esc_attr( $correct ); ?>;" title="<?php esc_attr_e( 'Correct', 'mevabi-daily-word-puzzle' ); ?>"></span>
					<span class="mevabi-dwp-color-dot" style="background:<?php echo esc_attr( $present ); ?>;" title="<?php esc_attr_e( 'Present', 'mevabi-daily-word-puzzle' ); ?>"></span>
					<span class="mevabi-dwp-color-dot" style="background:<?php echo esc_attr( $absent ); ?>;"  title="<?php esc_attr_e( 'Absent',  'mevabi-daily-word-puzzle' ); ?>"></span>
				</div>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}
}