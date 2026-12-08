<?php
/**
 * External AI Ranking Factors educational admin page.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the external AI ranking education section.
 */
final class Content_Visibility_Admin_External_AI_Ranking {

	public const PAGE_SLUG = 'content-publicity-external-ai-ranking';

	private const VIDEO_EMBED_URL = 'https://www.youtube-nocookie.com/embed/GXn6jGOEYDU?start=4';

	private static ?self $instance = null;

	private string|false $page_hook = false;

	/**
	 * Returns the education page singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Registers hooks for the education section.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Registers the education submenu page.
	 */
	public function register_menu(): void {
		$this->page_hook = add_submenu_page(
			'content-publicity',
			__( 'External AI Ranking Factors', 'content-publicity' ),
			__( 'External AI Ranking Factors', 'content-publicity' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueues assets for the education page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'content-visibility-admin',
			CONTENT_VISIBILITY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			CONTENT_VISIBILITY_VERSION
		);

		wp_enqueue_script(
			'content-visibility-admin',
			CONTENT_VISIBILITY_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			CONTENT_VISIBILITY_VERSION,
			true
		);
	}

	/**
	 * Admin URL for the full education page.
	 */
	public static function get_page_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Dashboard education block with video preview and link to the full page.
	 */
	public static function render_dashboard_section(): void {
		?>
		<section class="content-visibility-dashboard-education" aria-labelledby="content-visibility-dashboard-education-heading">
			<header class="content-visibility-dashboard-education__header">
				<span class="content-visibility-dashboard-education__icon dashicons dashicons-welcome-learn-more" aria-hidden="true"></span>
				<div class="content-visibility-dashboard-education__intro">
					<h2 id="content-visibility-dashboard-education-heading" class="content-visibility-dashboard-education__title">
						<?php esc_html_e( 'External AI Ranking Factors', 'content-publicity' ); ?>
					</h2>
					<p class="content-visibility-dashboard-education__lede">
						<?php
						esc_html_e(
							'Content Visibility improves on-site clarity, but modern AI systems also learn from independent editorial media, forums, reviews and other third-party recognition signals across the web.',
							'content-publicity'
						);
						?>
					</p>
				</div>
			</header>

			<?php self::render_video_section( 'content-visibility-video-section--dashboard' ); ?>

			<p class="content-visibility-dashboard-education__more">
				<a class="button button-secondary" href="<?php echo esc_url( self::get_page_url() ); ?>">
					<?php esc_html_e( 'Read the full guide', 'content-publicity' ); ?>
				</a>
			</p>
		</section>
		<?php
	}

	/**
	 * Renders the dedicated education page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'content-publicity' ) );
		}

		?>
		<div class="wrap content-visibility-education">
			<div class="content-visibility-education-hero">
				<div class="content-visibility-education-hero__inner">
					<span class="content-visibility-education-hero__icon dashicons dashicons-welcome-learn-more" aria-hidden="true"></span>
					<div class="content-visibility-education-hero__content">
						<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
						<p class="content-visibility-education-hero__lede">
							<?php
							esc_html_e(
								'Educational guidance on how on-site content and external recognition work together in modern AI search experiences.',
								'content-publicity'
							);
							?>
						</p>
					</div>
				</div>
			</div>

			<div class="content-visibility-education-panel postbox">
				<div class="postbox-header">
					<h2 class="hndle"><?php esc_html_e( 'How AI systems build understanding', 'content-publicity' ); ?></h2>
				</div>
				<div class="inside content-visibility-education-panel__intro">
					<?php self::render_intro_paragraphs(); ?>
				</div>
			</div>

			<?php self::render_video_section(); ?>
		</div>
		<?php
	}

	/**
	 * Introductory copy for the education section.
	 */
	private static function render_intro_paragraphs(): void {
		$paragraphs = array(
			__( 'Content Visibility helps improve how clearly your own website explains your business, products, services and expertise.', 'content-publicity' ),
			__( 'However, modern AI search engines do not rely only on your own website.', 'content-publicity' ),
			__( 'They also learn from independent third-party sources across the web. Editorial media, specialist publications, Reddit discussions, X posts, forums, expert commentary, reviews and other independent mentions can all contribute to how AI systems understand trust, authority and recognition.', 'content-publicity' ),
			__( 'While high-quality content on your own website is important, strong external recognition can significantly improve how your brand is understood across modern AI search experiences.', 'content-publicity' ),
			__( 'Traditional syndicated press releases are generally weaker recognition signals because they originate from the company itself and are widely duplicated. Independent editorial coverage, expert commentary and genuine third-party discussion are typically stronger external trust signals.', 'content-publicity' ),
			__( 'This educational section explains why both your own website and external recognition matter.', 'content-publicity' ),
		);

		foreach ( $paragraphs as $paragraph ) {
			echo '<p>' . esc_html( $paragraph ) . '</p>';
		}
	}

	/**
	 * Privacy-friendly video preview and consent-based embed.
	 *
	 * @param string $extra_class Optional modifier class for the section wrapper.
	 */
	private static function render_video_section( string $extra_class = '' ): void {
		$video_title = __( 'Why AI Trusts Editorial Media More Than Press Releases', 'content-publicity' );
		$video_desc  = __(
			'Learn why independent editorial coverage is often a stronger AI recognition signal than traditional syndicated press releases, and how external brand mentions help AI systems better understand trust and authority.',
			'content-publicity'
		);
		?>
		<section
			class="content-visibility-video-section postbox<?php echo '' !== $extra_class ? ' ' . esc_attr( $extra_class ) : ''; ?>"
			aria-labelledby="content-visibility-video-heading"
		>
			<div class="postbox-header">
				<h2 id="content-visibility-video-heading" class="hndle"><?php echo esc_html( $video_title ); ?></h2>
			</div>
			<div class="inside">
				<div class="content-visibility-video-preview">
					<div class="content-visibility-video-preview__frame" aria-hidden="true">
						<span class="content-visibility-video-preview__play dashicons dashicons-video-alt3"></span>
					</div>
					<div class="content-visibility-video-preview__content">
						<p class="content-visibility-video-preview__description">
							<?php echo esc_html( $video_desc ); ?>
						</p>
						<button
							type="button"
							class="button button-primary button-hero content-visibility-video-consent"
							data-embed-url="<?php echo esc_url( self::VIDEO_EMBED_URL ); ?>"
							data-iframe-title="<?php echo esc_attr( $video_title ); ?>"
						>
							<?php esc_html_e( 'Watch the Video', 'content-publicity' ); ?>
						</button>
					</div>
				</div>

				<div class="content-visibility-video-player" hidden></div>

				<p class="content-visibility-video-disclaimer" hidden>
					<?php esc_html_e( 'This video is streamed directly from YouTube after you choose to watch it.', 'content-publicity' ); ?>
				</p>
			</div>
		</section>
		<?php
	}
}
