<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a page's sections to front-end HTML. Each section type has its
 * own render method; unknown types are skipped rather than fatal so a
 * disabled/removed section type never breaks an existing page.
 */
class MeadowPages_Render {

	/**
	 * Prints the complete standalone document for a page. Each value is
	 * escaped where it is output, so callers must not echo the result.
	 */
	public static function render_page( $post_id ) {
		$sections = MeadowPages_Post_Type::get_sections( $post_id );
		$accent   = MeadowPages_Post_Type::get_accent_color( $post_id );

		self::enqueue_assets( $accent );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html( get_the_title( $post_id ) ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body class="meadow-page">
			<?php foreach ( $sections as $section ) : ?>
				<?php self::render_section( $section, $post_id ); ?>
			<?php endforeach; ?>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
	}

	/**
	 * Registers this page's styles and script through the standard queue so
	 * wp_head() and wp_footer() print them.
	 */
	protected static function enqueue_assets( $accent ) {
		$css_path = MEADOWPAGES_PLUGIN_DIR . 'assets/css/frontend.css';
		$js_path  = MEADOWPAGES_PLUGIN_DIR . 'assets/js/frontend.js';

		wp_enqueue_style( 'meadowpages-frontend', MEADOWPAGES_PLUGIN_URL . 'assets/css/frontend.css', array(), (string) filemtime( $css_path ) );

		$accent_hex = sanitize_hex_color( $accent );
		wp_add_inline_style( 'meadowpages-frontend', ':root { --meadow-accent: ' . ( $accent_hex ? $accent_hex : '#3F6B4A' ) . '; }' );

		wp_enqueue_script( 'meadowpages-frontend', MEADOWPAGES_PLUGIN_URL . 'assets/js/frontend.js', array(), (string) filemtime( $js_path ), true );
		wp_localize_script( 'meadowpages-frontend', 'MeadowPagesFrontend', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) );
	}

	protected static function render_section( $section, $post_id ) {
		$type     = isset( $section['type'] ) ? $section['type'] : '';
		$settings = isset( $section['settings'] ) ? $section['settings'] : array();
		$method   = 'section_' . $type;

		if ( method_exists( __CLASS__, $method ) ) {
			self::$method( $settings, $post_id );
		}
	}

	protected static function section_hero( $s, $post_id ) {
		?>
		<section class="meadow-section meadow-hero">
			<div class="meadow-container meadow-hero__inner">
				<?php if ( ! empty( $s['eyebrow'] ) ) : ?>
					<span class="meadow-eyebrow"><?php echo esc_html( $s['eyebrow'] ); ?></span>
				<?php endif; ?>
				<h1><?php echo esc_html( $s['headline'] ?? '' ); ?></h1>
				<?php if ( ! empty( $s['subheadline'] ) ) : ?>
					<p class="meadow-lead"><?php echo esc_html( $s['subheadline'] ); ?></p>
				<?php endif; ?>
				<?php if ( ! empty( $s['show_form'] ) ) : ?>
					<form class="meadow-optin-form" method="post" data-meadow-optin data-page-id="<?php echo (int) $post_id; ?>">
						<label for="meadow-email"><?php esc_html_e( 'Email address', 'meadow-pages' ); ?></label>
						<input id="meadow-email" type="email" name="email" placeholder="you@example.com" required>
						<div class="meadow-hp-wrap" aria-hidden="true">
							<label for="meadow-website">Website</label>
							<input id="meadow-website" type="text" name="meadow_website" tabindex="-1" autocomplete="off">
						</div>
						<input type="hidden" name="meadow_nonce" value="<?php echo esc_attr( wp_create_nonce( 'meadowpages_capture_email' ) ); ?>">
						<button type="submit"><?php echo esc_html( $s['button_label'] ?? __( 'Submit', 'meadow-pages' ) ); ?></button>
					</form>
					<div class="meadow-optin-message" data-meadow-optin-message aria-live="polite"></div>
				<?php endif; ?>
				<?php if ( ! empty( $s['trust_line'] ) ) : ?>
					<span class="meadow-muted"><?php echo esc_html( $s['trust_line'] ); ?></span>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	protected static function section_stats( $s ) {
		$items = $s['items'] ?? array();
		?>
		<section class="meadow-section meadow-stats">
			<div class="meadow-container meadow-stats__grid">
				<?php foreach ( $items as $item ) : ?>
					<div class="meadow-stat">
						<span class="meadow-stat__value"><?php echo esc_html( $item['value'] ?? '' ); ?></span>
						<span class="meadow-stat__label"><?php echo esc_html( $item['label'] ?? '' ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	protected static function section_features( $s ) {
		$items = $s['items'] ?? array();
		?>
		<section class="meadow-section meadow-features">
			<div class="meadow-container">
				<div class="meadow-section-head">
					<h2><?php echo esc_html( $s['title'] ?? '' ); ?></h2>
					<?php if ( ! empty( $s['subtitle'] ) ) : ?>
						<p><?php echo esc_html( $s['subtitle'] ); ?></p>
					<?php endif; ?>
				</div>
				<div class="meadow-features__grid">
					<?php foreach ( $items as $item ) : ?>
						<div class="meadow-feature-card">
							<h3><?php echo esc_html( $item['title'] ?? '' ); ?></h3>
							<p><?php echo esc_html( $item['description'] ?? '' ); ?></p>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
		<?php
	}

	protected static function section_testimonial( $s ) {
		?>
		<section class="meadow-section meadow-testimonial">
			<div class="meadow-container meadow-testimonial__inner">
				<p class="meadow-quote">&ldquo;<?php echo esc_html( $s['quote'] ?? '' ); ?>&rdquo;</p>
				<div class="meadow-testimonial__byline">
					<div class="meadow-avatar"><?php echo esc_html( self::initials( $s['name'] ?? '' ) ); ?></div>
					<div>
						<div class="meadow-testimonial__name"><?php echo esc_html( $s['name'] ?? '' ); ?></div>
						<div class="meadow-testimonial__role"><?php echo esc_html( $s['role'] ?? '' ); ?></div>
					</div>
				</div>
			</div>
		</section>
		<?php
	}

	protected static function section_countdown( $s ) {
		$target = ! empty( $s['target'] ) ? $s['target'] : '';
		?>
		<section class="meadow-section meadow-countdown">
			<div class="meadow-container meadow-countdown__inner">
				<?php if ( ! empty( $s['eyebrow'] ) ) : ?>
					<span class="meadow-eyebrow"><?php echo esc_html( $s['eyebrow'] ); ?></span>
				<?php endif; ?>
				<h2><?php echo esc_html( $s['headline'] ?? '' ); ?></h2>
				<div class="meadow-countdown__boxes" data-meadow-countdown data-target="<?php echo esc_attr( $target ); ?>">
					<div class="meadow-countdown__box"><span class="meadow-countdown__num" data-unit="days">00</span><span class="meadow-countdown__label"><?php esc_html_e( 'Days', 'meadow-pages' ); ?></span></div>
					<div class="meadow-countdown__box"><span class="meadow-countdown__num" data-unit="hours">00</span><span class="meadow-countdown__label"><?php esc_html_e( 'Hours', 'meadow-pages' ); ?></span></div>
					<div class="meadow-countdown__box"><span class="meadow-countdown__num" data-unit="minutes">00</span><span class="meadow-countdown__label"><?php esc_html_e( 'Minutes', 'meadow-pages' ); ?></span></div>
					<div class="meadow-countdown__box"><span class="meadow-countdown__num" data-unit="seconds">00</span><span class="meadow-countdown__label"><?php esc_html_e( 'Seconds', 'meadow-pages' ); ?></span></div>
				</div>
				<?php if ( ! empty( $s['button_label'] ) ) : ?>
					<a class="meadow-button" href="<?php echo esc_url( $s['button_url'] ?? '#' ); ?>"><?php echo esc_html( $s['button_label'] ); ?></a>
				<?php endif; ?>
				<?php if ( ! empty( $s['note'] ) ) : ?>
					<span class="meadow-muted"><?php echo esc_html( $s['note'] ); ?></span>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	protected static function section_faq( $s ) {
		$items = $s['items'] ?? array();
		?>
		<section class="meadow-section meadow-faq">
			<div class="meadow-container meadow-faq__inner">
				<h2><?php echo esc_html( $s['title'] ?? '' ); ?></h2>
				<div class="meadow-faq__list">
					<?php foreach ( $items as $i => $item ) : ?>
						<details class="meadow-faq__item" <?php echo esc_attr( 0 === $i ? 'open' : '' ); ?>>
							<summary><?php echo esc_html( $item['question'] ?? '' ); ?></summary>
							<p><?php echo esc_html( $item['answer'] ?? '' ); ?></p>
						</details>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
		<?php
	}

	protected static function section_html( $s ) {
		?>
		<section class="meadow-section meadow-html">
			<div class="meadow-container">
				<?php echo wp_kses_post( $s['content'] ?? '' ); ?>
			</div>
		</section>
		<?php
	}

	protected static function section_footer( $s ) {
		?>
		<footer class="meadow-section meadow-footer">
			<div class="meadow-container meadow-footer__inner">
				<span><?php echo esc_html( $s['copyright'] ?? '' ); ?></span>
				<?php if ( ! empty( $s['show_credit'] ) ) : ?>
					<a href="https://wordpress.org/plugins/meadow-pages/" rel="nofollow"><?php esc_html_e( 'Made with Meadow Pages', 'meadow-pages' ); ?></a>
				<?php endif; ?>
			</div>
		</footer>
		<?php
	}

	protected static function initials( $name ) {
		$parts = preg_split( '/\s+/', trim( $name ) );
		$parts = array_filter( $parts );
		if ( empty( $parts ) ) {
			return '';
		}
		$first = mb_substr( reset( $parts ), 0, 1 );
		$last  = count( $parts ) > 1 ? mb_substr( end( $parts ), 0, 1 ) : '';
		return mb_strtoupper( $first . $last );
	}
}
