<?php
/**
 * Standalone try-on landing page.
 * Creates a public URL (site.com/{slug}) that renders a full-width, full-screen
 * version of the try-on experience — perfect for sharing in ads, socials, email,
 * or linking as a dedicated "Try before you buy" page.
 *
 * Implemented as a rewrite endpoint (no WP page/post needed) so the slug is
 * fully admin-configurable and the template is always in the plugin's control.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Page {

	/** @var TryVue */
	private $plugin;

	/** Query var used to detect the landing page. */
	const QUERY_VAR = 'tryvue_page';

	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;

		add_action( 'init', array( $this, 'add_rewrite' ) );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ) );
	}

	/** Current landing-page slug (admin configurable). */
	public function slug(): string {
		$slug = (string) $this->plugin->get_setting( 'page_slug', 'try-on' );
		$slug = sanitize_title( $slug );
		return $slug ?: 'try-on';
	}

	/**
	 * Is the standalone page feature enabled?
	 *
	 * BACKEND-DRIVEN: the page is live only when BOTH the shop admin has enabled
	 * it AND the current package grants the standalone-page entitlement. This
	 * single gate automatically protects the rewrite rule, the template render
	 * and every "open the page" link — a package that doesn't include the page
	 * can never expose it, regardless of local settings.
	 */
	public function enabled(): bool {
		return (bool) $this->plugin->get_setting( 'page_enabled', 1 )
			&& $this->plugin->license->standalone_page_allowed();
	}


	/** Full public URL of the landing page. */
	public function url(): string {
		return home_url( '/' . $this->slug() . '/' );
	}

	public function add_rewrite(): void {
		if ( ! $this->enabled() ) {
			return;
		}
		add_rewrite_rule( '^' . preg_quote( $this->slug(), '#' ) . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	public function register_query_var( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/** Flush rewrite rules (called on settings save & activation). */
	public static function flush(): void {
		flush_rewrite_rules( false );
	}

	/** Render the full-screen landing template when the endpoint matches. */
	public function maybe_render(): void {
		if ( ! $this->enabled() || ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}

		// If the license is not active, don't expose a broken page.
		if ( ! $this->plugin->license->can_generate() ) {
			status_header( 404 );
			nocache_headers();
			return;
		}

		// GRACEFUL PAUSE: credits (almost) exhausted → render a friendly,
		// full-page "we'll be right back" card instead of a studio that could
		// only fail. The URL stays live (no 404) so shared links keep working.
		if ( $this->plugin->license->service_paused() ) {
			$this->render_paused_template();
			exit;
		}

		$this->render_template();
		exit;
	}

	/** Friendly maintenance page shown while the service is gracefully paused. */
	private function render_paused_template(): void {
		$title = $this->plugin->get_setting( 'page_title', __( 'Virtual Try-On Studio', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		// Before wp_head() below, or the stylesheet has nowhere left to print.
		TryVue_Service_Notice::enqueue_paused_assets( $this->plugin );
		status_header( 200 );
		nocache_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex,follow" />
	<title><?php echo esc_html( wp_strip_all_tags( $title ) ); ?> — <?php bloginfo( 'name' ); ?></title>
	<?php wp_head(); ?>
</head>
<body class="tryvue-paused-page">
	<div class="tryvue-paused-page__stage">
		<div class="tryvue-paused-page__inner">
			<?php TryVue_Service_Notice::render_frontend_panel( $this->plugin, 'panel' ); ?>
			<p class="tryvue-paused-page__back">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>">&larr; <?php esc_html_e( 'Back to the shop', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></a>
			</p>
		</div>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
		<?php
	}

	private function render_template(): void {
		$modules      = $this->plugin->modules->enabled();
		$default      = (string) $this->plugin->get_setting( 'default_module', '' );
		$start_module = $default && isset( $modules[ $default ] ) ? $default : ( $modules ? array_key_first( $modules ) : 'fashion' );
		$accent       = $this->plugin->get_setting( 'accent_color', '#7c3aed' );
		$accent2      = $this->plugin->get_setting( 'accent_color_2', '#a855f7' );
		$title        = $this->plugin->get_setting( 'page_title', __( 'Virtual Try-On Studio', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		$subtitle     = $this->plugin->get_setting( 'page_subtitle', __( 'Upload your photo, pick a few products and see how they look — instantly, powered by AI.', 'mirrolo-virtual-try-on-for-woocommerce' ) );
		// One interface theme setting (admin + studio). light | dark.
		$theme        = $this->plugin->get_setting( 'admin_theme', 'light' );
		$theme        = in_array( $theme, array( 'light', 'dark' ), true ) ? $theme : 'light';


		// Enqueue the exact same assets the popup uses.
		$this->plugin->frontend->enqueue_assets( true );

		status_header( 200 );
		nocache_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="tryvue-landing-html">
<head>

	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
	<meta name="robots" content="index,follow" />
	<title><?php echo esc_html( wp_strip_all_tags( $title ) ); ?> — <?php bloginfo( 'name' ); ?></title>
	<?php wp_head(); ?>
</head>
<body class="tryvue-landing" data-theme="<?php echo esc_attr( $theme ); ?>" style="--tv-accent:<?php echo esc_attr( $accent ); ?>;--tv-accent-2:<?php echo esc_attr( $accent2 ); ?>">

	<div class="tvp-shell">
		<header class="tvp-hero">
			<div class="tvp-hero-inner">
				<a class="tvp-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php
					$logo = get_theme_mod( 'custom_logo' );
					if ( $logo ) {
						echo wp_kses_post( wp_get_attachment_image( $logo, 'medium', false, array( 'class' => 'tvp-logo' ) ) );
					} else {
						echo esc_html( get_bloginfo( 'name' ) );
					}
					?>
				</a>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p><?php echo esc_html( $subtitle ); ?></p>
			</div>
		</header>

		<main class="tvp-stage">
			<div id="tryvue-embed"
				data-module="<?php echo esc_attr( $start_module ); ?>"
				data-mode="<?php echo esc_attr( $modules[ $start_module ]['mode'] ?? 'fashion' ); ?>"></div>
		</main>

		<footer class="tvp-foot">
			<span><?php
				printf(
					/* translators: 1: current year, 2: site name. */
					esc_html__( '© %1$s %2$s', 'mirrolo-virtual-try-on-for-woocommerce' ),
					esc_html( gmdate( 'Y' ) ),
					esc_html( get_bloginfo( 'name' ) )
				);
			?></span>
			<?php
			// "Powered by TryVue AI" credit — OPT-IN. Hidden for every store
			// until the owner ticks the box in Display & limits; see
			// TryVue::show_branding() for why the default can only be off.
			if ( $this->plugin->show_branding() ) :
				?>
			<span class="tvp-powered"><?php esc_html_e( 'Powered by TryVue AI', 'mirrolo-virtual-try-on-for-woocommerce' ); ?></span>
			<?php endif; ?>
		</footer>

	</div>
	<div id="tryvue-root"></div>
	<?php wp_footer(); ?>
</body>
</html>
		<?php
	}
}
