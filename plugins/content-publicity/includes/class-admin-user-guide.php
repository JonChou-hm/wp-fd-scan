<?php
/**
 * Content Visibility User Guide admin page.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the in-plugin user guide.
 */
final class Content_Visibility_Admin_User_Guide {

	public const PAGE_SLUG = 'content-publicity-user-guide';

	private static ?self $instance = null;

	private string|false $page_hook = false;

	/**
	 * Returns the user guide singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Registers hooks for the user guide page.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Registers the user guide submenu page.
	 */
	public function register_menu(): void {
		$this->page_hook = add_submenu_page(
			'content-publicity',
			__( 'Content Visibility User Guide', 'content-publicity' ),
			__( 'User Guide', 'content-publicity' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueues assets for the user guide page.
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
	}

	/**
	 * Admin URL for the user guide page.
	 */
	public static function get_page_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Compact dashboard link shown below the hero.
	 */
	public static function render_dashboard_link(): void {
		?>
		<section class="content-visibility-guide-link postbox" aria-labelledby="content-visibility-guide-link-heading">
			<div class="content-visibility-guide-link__inner">
				<span class="content-visibility-guide-link__icon dashicons dashicons-book-alt" aria-hidden="true"></span>
				<div class="content-visibility-guide-link__body">
					<h2 id="content-visibility-guide-link-heading" class="content-visibility-guide-link__title">
						<?php esc_html_e( 'New to Content Visibility?', 'content-publicity' ); ?>
					</h2>
					<p class="content-visibility-guide-link__text">
						<?php
						esc_html_e(
							'Read the User Guide to learn how scans work, how to interpret findings, and how to use the plugin as an ongoing improvement tool.',
							'content-publicity'
						);
						?>
					</p>
				</div>
				<p class="content-visibility-guide-link__action">
					<a class="button button-secondary" href="<?php echo esc_url( self::get_page_url() ); ?>">
						<?php esc_html_e( 'Open User Guide', 'content-publicity' ); ?>
					</a>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * Renders the full user guide page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'content-publicity' ) );
		}

		?>
		<div class="wrap content-visibility-user-guide">
			<header class="content-visibility-guide-hero">
				<div class="content-visibility-guide-hero__inner">
					<span class="content-visibility-guide-hero__icon dashicons dashicons-book-alt" aria-hidden="true"></span>
					<div class="content-visibility-guide-hero__content">
						<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
						<p class="content-visibility-guide-hero__lede">
							<?php
							esc_html_e(
								'A practical guide to running scans, understanding findings, and improving your website over time.',
								'content-publicity'
							);
							?>
						</p>
					</div>
				</div>
			</header>

			<div class="content-visibility-guide-sections">
				<?php
				self::render_welcome_section();
				self::render_what_it_checks_section();
				self::render_how_to_use_section();
				self::render_understanding_findings_section();
				self::render_why_it_helps_section();
				self::render_what_it_does_not_do_section();
				self::render_best_practices_section();
				self::render_large_site_section();
				self::render_openai_section();
				self::render_ai_readable_section();
				self::render_recommended_workflow_section();
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Section 1: Welcome.
	 */
	private static function render_welcome_section(): void {
		self::render_card(
			'dashicons-welcome-view-site',
			__( 'Welcome to Content Visibility', 'content-publicity' ),
			array(
				__( 'Content Visibility helps you understand how clearly your WordPress website explains itself to visitors, crawlers and AI search systems.', 'content-publicity' ),
				__( 'It scans your published content locally, highlights visibility issues, and gives you practical findings you can use to improve clarity, structure, support information, store content and technical accessibility.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 2: What the plugin checks.
	 */
	private static function render_what_it_checks_section(): void {
		self::render_card(
			'dashicons-search',
			__( 'What Content Visibility checks', 'content-publicity' ),
			array(
				__( 'Each full-site scan reviews your published content and related signals so you can spot gaps before visitors or search systems do.', 'content-publicity' ),
			),
			array(
				__( 'Published posts and pages', 'content-publicity' ),
				__( 'Selected custom post types configured in Settings', 'content-publicity' ),
				__( 'WooCommerce products when WooCommerce is active', 'content-publicity' ),
				__( 'Media signals when media scanning is enabled', 'content-publicity' ),
				__( 'Support and FAQ coverage', 'content-publicity' ),
				__( 'Content clarity signals', 'content-publicity' ),
				__( 'Performance-related content signals', 'content-publicity' ),
				__( 'Store content gaps', 'content-publicity' ),
				__( 'Crawler and AI-readability patterns', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 3: How to use it.
	 */
	private static function render_how_to_use_section(): void {
		self::render_card(
			'dashicons-admin-tools',
			__( 'How to use Content Visibility', 'content-publicity' ),
			array(),
			array(),
			array(
				__( 'Open Content Visibility from the WordPress admin menu.', 'content-publicity' ),
				__( 'Review the dashboard status.', 'content-publicity' ),
				__( 'Run a full-site scan.', 'content-publicity' ),
				__( 'Let the scan finish, or continue later if interrupted.', 'content-publicity' ),
				__( 'Review the findings.', 'content-publicity' ),
				__( 'Fix the highest-impact issues first.', 'content-publicity' ),
				__( 'Export the report if needed.', 'content-publicity' ),
				__( 'Run another scan after making improvements.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 4: Understanding findings.
	 */
	private static function render_understanding_findings_section(): void {
		$external_ai_url = Content_Visibility_Admin_External_AI_Ranking::get_page_url();
		?>
		<section class="content-visibility-guide-card postbox">
			<div class="content-visibility-guide-card__header">
				<span class="content-visibility-guide-card__icon dashicons dashicons-visibility" aria-hidden="true"></span>
				<h2 class="content-visibility-guide-card__title"><?php esc_html_e( 'Understanding your findings', 'content-publicity' ); ?></h2>
			</div>
			<div class="inside content-visibility-guide-card__body">
				<ul class="content-visibility-guide-list">
					<li>
						<?php
						esc_html_e(
							'Content findings show where pages may need clearer explanations, FAQs or support information.',
							'content-publicity'
						);
						?>
					</li>
					<li>
						<?php
						esc_html_e(
							'Performance findings show where page weight or media may make content harder to access efficiently.',
							'content-publicity'
						);
						?>
					</li>
					<li>
						<?php
						esc_html_e(
							'WooCommerce findings show where product and store pages may need clearer buyer information.',
							'content-publicity'
						);
						?>
					</li>
					<li>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: link to the External AI Ranking Factors admin page. */
								__( 'The %s section explains why third-party recognition also matters.', 'content-publicity' ),
								'<a href="' . esc_url( $external_ai_url ) . '">' . esc_html__( 'External AI Ranking Factors', 'content-publicity' ) . '</a>'
							),
							array(
								'a' => array(
									'href' => array(),
								),
							)
						);
						?>
					</li>
				</ul>
			</div>
		</section>
		<?php
	}

	/**
	 * Section 5: Why it helps.
	 */
	private static function render_why_it_helps_section(): void {
		self::render_card(
			'dashicons-chart-line',
			__( 'Why this improves visibility', 'content-publicity' ),
			array(
				__( 'Better-structured content is easier for visitors to understand.', 'content-publicity' ),
				__( 'Clearer pages can also help crawlers and AI systems interpret what your business offers, which topics you cover, and which questions your website answers.', 'content-publicity' ),
				__( 'The goal is not to trick AI systems. The goal is to make your website clearer, more complete and easier to understand.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 6: What it does not do.
	 */
	private static function render_what_it_does_not_do_section(): void {
		self::render_card(
			'dashicons-info',
			__( 'What Content Visibility does not claim', 'content-publicity' ),
			array(),
			array(
				__( 'Content Visibility does not guarantee rankings, AI citations, AI recommendations, ChatGPT visibility, Google rankings, or traffic.', 'content-publicity' ),
				__( 'It does not send your site content to Sitetrail.', 'content-publicity' ),
				__( 'It does not modify your content automatically.', 'content-publicity' ),
				__( 'It does not run scans automatically.', 'content-publicity' ),
				__( 'It gives you a practical local audit so you can improve your own website.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 7: Best practices.
	 */
	private static function render_best_practices_section(): void {
		self::render_card(
			'dashicons-yes-alt',
			__( 'Best practices', 'content-publicity' ),
			array(),
			array(
				__( 'Run a scan after major content updates.', 'content-publicity' ),
				__( 'Fix high-priority findings first.', 'content-publicity' ),
				__( 'Add FAQs where visitors would naturally have questions.', 'content-publicity' ),
				__( 'Keep service, product and support pages specific.', 'content-publicity' ),
				__( 'Avoid vague claims without evidence.', 'content-publicity' ),
				__( 'Keep pricing, policies and support information clear.', 'content-publicity' ),
				__( 'Re-scan after improvements.', 'content-publicity' ),
				__( 'Review External AI Ranking Factors to understand off-site recognition.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 8: Large site guidance.
	 */
	private static function render_large_site_section(): void {
		self::render_card(
			'dashicons-performance',
			__( 'For larger websites', 'content-publicity' ),
			array(
				__( 'Large sites are scanned in batches to reduce server load.', 'content-publicity' ),
				__( 'If a scan is interrupted, return to the dashboard and continue it.', 'content-publicity' ),
				__( 'Use scan settings to control batch size, media scanning and comment scanning where available.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 9: OpenAI / BYOK guidance.
	 */
	private static function render_openai_section(): void {
		self::render_card(
			'dashicons-admin-network',
			__( 'OpenAI API key — recommended for full optimization', 'content-publicity' ),
			array(
				__( 'Content Visibility works without OpenAI. The local scanner can find visibility issues, generate findings, create /llms.txt, and produce basic AI-readable summaries from public WordPress content.', 'content-publicity' ),
				__( 'For the full optimization workflow, connect your own OpenAI API key. This enables the AI Improvement Plan, which turns scan findings into prioritized recommendations, and can optionally improve the quality of public AI-readable summaries.', 'content-publicity' ),
				__( 'Without a key, the plugin still works — but the output is more limited. You get rule-based findings and basic generated summaries, not AI-assisted prioritization or enhanced summary writing.', 'content-publicity' ),
				__( 'OpenAI is never called automatically. It only runs when an admin deliberately clicks a Generate button. The plugin does not guarantee rankings, citations, recommendations, traffic, or inclusion in any AI search platform.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 9b: AI-readable public files.
	 */
	private static function render_ai_readable_section(): void {
		self::render_card(
			'dashicons-media-text',
			__( 'AI-Readable Files', 'content-publicity' ),
			array(
				__( 'Content Visibility can scan published WordPress content locally, generate findings, and optionally create AI-readable public summaries from published content.', 'content-publicity' ),
				__( 'The plugin can expose an llms.txt endpoint and per-page Markdown summaries for public published content only.', 'content-publicity' ),
				__( 'Summaries are concise briefings — not full-page dumps — and exclude private, draft, password-protected, or unpublished content.', 'content-publicity' ),
				__( 'OpenAI is optional. If enabled in Settings, it may enhance summaries only when you deliberately click Generate on the dashboard.', 'content-publicity' ),
				__( 'You can also optionally use OpenAI to generate an AI Improvement Plan from completed scan findings.', 'content-publicity' ),
				__( 'No rankings, citations, traffic, recommendations, or AI inclusion are guaranteed.', 'content-publicity' ),
			)
		);
	}

	/**
	 * Section 10: Recommended workflow.
	 */
	private static function render_recommended_workflow_section(): void {
		?>
		<section class="content-visibility-guide-card content-visibility-guide-card--workflow postbox">
			<div class="content-visibility-guide-card__header">
				<span class="content-visibility-guide-card__icon dashicons dashicons-update" aria-hidden="true"></span>
				<h2 class="content-visibility-guide-card__title"><?php esc_html_e( 'Recommended workflow', 'content-publicity' ); ?></h2>
			</div>
			<div class="inside content-visibility-guide-card__body">
				<ol class="content-visibility-guide-workflow">
					<li><?php esc_html_e( 'Scan', 'content-publicity' ); ?></li>
					<li><?php esc_html_e( 'Review findings', 'content-publicity' ); ?></li>
					<li><?php esc_html_e( 'Improve content', 'content-publicity' ); ?></li>
					<li><?php esc_html_e( 'Re-scan', 'content-publicity' ); ?></li>
					<li><?php esc_html_e( 'Track progress', 'content-publicity' ); ?></li>
				</ol>
				<p class="content-visibility-guide-workflow__closing">
					<?php
					esc_html_e(
						'Content Visibility is most useful when used as a regular improvement tool, not a one-time scan.',
						'content-publicity'
					);
					?>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * Renders a reusable guide card section.
	 *
	 * @param string               $icon       Dashicon class suffix.
	 * @param string               $title      Section heading.
	 * @param list<string>         $paragraphs Body paragraphs.
	 * @param list<string>         $bullets    Optional bullet list items.
	 * @param list<string>         $steps      Optional numbered steps.
	 */
	private static function render_card(
		string $icon,
		string $title,
		array $paragraphs = array(),
		array $bullets = array(),
		array $steps = array()
	): void {
		?>
		<section class="content-visibility-guide-card postbox">
			<div class="content-visibility-guide-card__header">
				<span class="content-visibility-guide-card__icon dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
				<h2 class="content-visibility-guide-card__title"><?php echo esc_html( $title ); ?></h2>
			</div>
			<div class="inside content-visibility-guide-card__body">
				<?php foreach ( $paragraphs as $paragraph ) : ?>
					<p><?php echo esc_html( $paragraph ); ?></p>
				<?php endforeach; ?>

				<?php if ( ! empty( $bullets ) ) : ?>
					<ul class="content-visibility-guide-list">
						<?php foreach ( $bullets as $bullet ) : ?>
							<li><?php echo esc_html( $bullet ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( ! empty( $steps ) ) : ?>
					<ol class="content-visibility-guide-steps">
						<?php foreach ( $steps as $step ) : ?>
							<li><?php echo esc_html( $step ); ?></li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}
}
