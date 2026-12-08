<?php
/**
 * Shareable form page (unique URL) + iFrame embed for use outside WordPress.
 *
 * URL: /fillnova-form/{id}/  (or ?fillnova_form={id})
 * Add &embed=1 for a transparent, auto-resizing iFrame version.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Share
 */
class Fillnova_Share {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	/**
	 * Rewrite rule.
	 */
	public static function rewrite() {
		add_rewrite_rule( '^fillnova-form/([0-9]+)/?$', 'index.php?fillnova_form=$matches[1]', 'top' );
	}

	/**
	 * Query var.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'fillnova_form';
		return $vars;
	}

	/**
	 * Public URL of a form.
	 *
	 * @param int  $form_id Form ID.
	 * @param bool $embed   Embed version.
	 * @return string
	 */
	public static function url( $form_id, $embed = false ) {
		$url = get_option( 'permalink_structure' )
			? home_url( '/fillnova-form/' . absint( $form_id ) . '/' )
			: add_query_arg( 'fillnova_form', absint( $form_id ), home_url( '/' ) );
		return $embed ? add_query_arg( 'embed', '1', $url ) : $url;
	}

	/**
	 * iFrame embed snippet.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function iframe_code( $form_id ) {
		$src = self::url( $form_id, true );
		$id  = 'fillnova-frame-' . absint( $form_id );
		return '<iframe id="' . $id . '" src="' . esc_url( $src ) . '" style="width:100%;border:0;min-height:480px" loading="lazy" title="Form"></iframe>' . "\n"
			. '<script>window.addEventListener("message",function(e){if(e.data&&e.data.fillnovaHeight&&e.data.fillnovaId==' . absint( $form_id ) . '){document.getElementById("' . $id . '").style.height=e.data.fillnovaHeight+"px";}});</script>';
	}

	/**
	 * Render the standalone page.
	 */
	public static function maybe_render() {
		$form_id = absint( get_query_var( 'fillnova_form' ) );
		if ( ! $form_id ) {
			return;
		}
		$form = Fillnova_Forms::get( $form_id );
		if ( ! $form ) {
			return;
		}
		$preview = current_user_can( 'manage_options' ) && ! empty( $_GET['preview'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'publish' !== $form['status'] && ! $preview ) {
			return;
		}
		$embed = ! empty( $_GET['embed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$html = Fillnova_Renderer::render(
			$form_id,
			array(
				'title'   => ! $embed,
				'preview' => $preview,
			)
		);
		do_action( 'fillnova_share_page', $form );

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		if ( ! $embed ) {
			header( 'X-Frame-Options: SAMEORIGIN' );
		}
		$color = $form['settings']['primary_color'];
		$wide  = 'conversational' === $form['settings']['mode'] ? '760px' : '680px';
		$css   = 'body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;' . ( $embed ? 'background:transparent;' : 'background:radial-gradient(900px 420px at 50% -120px,' . $color . '1f,transparent 70%),#F4F6FA;min-height:100vh;' ) . '}'
			. '.fillnova-share{max-width:' . $wide . ';margin:0 auto;padding:' . ( $embed ? '8px' : '56px 20px' ) . '}'
			. '.fillnova-share-card{' . ( $embed ? '' : 'background:#fff;border-radius:24px;border:1px solid #E5E7EB;box-shadow:0 1px 2px rgba(15,23,42,.04),0 24px 60px -28px rgba(15,23,42,.22);padding:44px;' ) . '}'
			. '@media(max-width:600px){.fillnova-share{padding:' . ( $embed ? '4px' : '20px 12px' ) . '}.fillnova-share-card{padding:' . ( $embed ? '0' : '24px 18px' ) . '}}';
		wp_register_style( 'fillnova-share', false, array(), FILLNOVA_VERSION );
		wp_enqueue_style( 'fillnova-share' );
		wp_add_inline_style( 'fillnova-share', $css );
		if ( $embed ) {
			wp_register_script( 'fillnova-share-embed', false, array(), FILLNOVA_VERSION, true );
			wp_enqueue_script( 'fillnova-share-embed' );
			wp_add_inline_script( 'fillnova-share-embed', '(function(){function s(){parent.postMessage({fillnovaId:' . (int) $form_id . ',fillnovaHeight:document.documentElement.scrollHeight},"*");}window.addEventListener("load",s);new ResizeObserver(s).observe(document.body);})();' );
		}
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex" />
<title><?php echo esc_html( $form['title'] . ' – ' . get_bloginfo( 'name' ) ); ?></title>
		<?php
		// WordPress 6.4+ prints emoji styles via wp_enqueue_emoji_styles(); the legacy hook would trigger a deprecation notice here.
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		wp_print_styles();
		?>
</head>
<body class="fillnova-share-body">
<main class="fillnova-share"><div class="fillnova-share-card">
		<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div></main>
		<?php wp_print_scripts(); ?>
</body>
</html>
		<?php
		exit;
	}
}
