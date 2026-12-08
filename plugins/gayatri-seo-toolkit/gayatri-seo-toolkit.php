
<?php
/**
 * Plugin Name: Gayatri SEO Toolkit
 * Description: A lightweight SEO automation plugin for simple on-page SEO improvements in WordPress.
 * Version: 1.0.1
 * Author: Gayatri Pol
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: gayatri-seo-toolkit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register plugin settings.
 */
function gayatri_seo_register_settings() {

	register_setting(
		'gayatri_seo_settings',
		'gayatri_seo_max_links',
		array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 2,
		)
	);

	register_setting(
		'gayatri_seo_settings',
		'gayatri_seo_enable_alt',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		)
	);
}
add_action( 'admin_init', 'gayatri_seo_register_settings' );

/**
 * Register admin menu.
 */
function gayatri_seo_menu() {

	add_menu_page(
		esc_html__( 'Gayatri SEO Toolkit', 'gayatri-seo-toolkit' ),
		esc_html__( 'Gayatri SEO Toolkit', 'gayatri-seo-toolkit' ),
		'manage_options',
		'gayatri-seo-toolkit',
		'gayatri_seo_dashboard',
		'dashicons-chart-line',
		26
	);
}
add_action( 'admin_menu', 'gayatri_seo_menu' );

/**
 * Render admin dashboard.
 */
function gayatri_seo_dashboard() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>

	<div class="wrap">

		<h1>
			<?php echo esc_html__( 'Gayatri SEO Toolkit', 'gayatri-seo-toolkit' ); ?>
		</h1>

		<p>
			<?php echo esc_html__( 'A lightweight SEO automation plugin for simple on-page SEO improvements in WordPress.', 'gayatri-seo-toolkit' ); ?>
		</p>

		<hr>

		<h2>
			<?php echo esc_html__( 'Features Enabled', 'gayatri-seo-toolkit' ); ?>
		</h2>

		<ul style="list-style:disc;padding-left:20px;">
			<li><?php echo esc_html__( 'Automatic Meta Descriptions', 'gayatri-seo-toolkit' ); ?></li>
			<li><?php echo esc_html__( 'Internal Linking Automation', 'gayatri-seo-toolkit' ); ?></li>
			<li><?php echo esc_html__( 'Auto Image ALT Text', 'gayatri-seo-toolkit' ); ?></li>
			<li><?php echo esc_html__( 'SEO Plugin Conflict Protection', 'gayatri-seo-toolkit' ); ?></li>
		</ul>

		<hr>

		<h2>
			<?php echo esc_html__( 'Plugin Settings', 'gayatri-seo-toolkit' ); ?>
		</h2>

		<form method="post" action="options.php">

			<?php settings_fields( 'gayatri_seo_settings' ); ?>

			<table class="form-table">

				<tr>
					<th scope="row">
						<label for="gayatri_seo_max_links">
							<?php echo esc_html__( 'Max Internal Links', 'gayatri-seo-toolkit' ); ?>
						</label>
					</th>

					<td>
						<input
							type="number"
							id="gayatri_seo_max_links"
							name="gayatri_seo_max_links"
							value="<?php echo esc_attr( get_option( 'gayatri_seo_max_links', 2 ) ); ?>"
							min="1"
						/>

						<p class="description">
							<?php echo esc_html__( 'Maximum number of automatic internal links added per post.', 'gayatri-seo-toolkit' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="gayatri_seo_enable_alt">
							<?php echo esc_html__( 'Enable Auto Image ALT Text', 'gayatri-seo-toolkit' ); ?>
						</label>
					</th>

					<td>
						<input
							type="checkbox"
							id="gayatri_seo_enable_alt"
							name="gayatri_seo_enable_alt"
							value="1"
							<?php checked( get_option( 'gayatri_seo_enable_alt', true ), true ); ?>
						/>

						<p class="description">
							<?php echo esc_html__( 'Automatically generate ALT text for images when ALT is missing.', 'gayatri-seo-toolkit' ); ?>
						</p>
					</td>
				</tr>

			</table>

			<?php submit_button(); ?>

		</form>

		<hr>

		<h2>
			<?php echo esc_html__( 'How It Works', 'gayatri-seo-toolkit' ); ?>
		</h2>

		<ol style="padding-left:20px;">
			<li><?php echo esc_html__( 'Publish or update your content.', 'gayatri-seo-toolkit' ); ?></li>
			<li><?php echo esc_html__( 'Meta descriptions are generated automatically.', 'gayatri-seo-toolkit' ); ?></li>
			<li><?php echo esc_html__( 'Internal links are added automatically for better content structure.', 'gayatri-seo-toolkit' ); ?></li>
			<li><?php echo esc_html__( 'Missing image ALT text is auto-filled for better SEO.', 'gayatri-seo-toolkit' ); ?></li>
		</ol>

	</div>

	<?php
}

/**
 * Output meta description for singular content.
 */
function gayatri_seo_meta_description() {

	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
		return;
	}

	if ( ! is_singular() ) {
		return;
	}

	global $post;

	if ( ! $post ) {
		return;
	}

	$desc = ! empty( $post->post_excerpt )
		? wp_strip_all_tags( $post->post_excerpt )
		: wp_strip_all_tags( wp_trim_words( $post->post_content, 20 ) );

	if ( ! empty( $desc ) ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	}
}
add_action( 'wp_head', 'gayatri_seo_meta_description', 1 );

/**
 * Add safe internal links to content.
 *
 * @param string $content Post content.
 * @return string
 */
function gayatri_seo_internal_links( $content ) {

	if ( ! is_singular() ) {
		return $content;
	}

	$keywords = get_post_meta( get_the_ID(), '_ai_seo_keywords', true );

	if ( empty( $keywords ) ) {
		$keywords = 'SEO, WordPress, on-page SEO';
	}

	$max_links = absint( get_option( 'gayatri_seo_max_links', 2 ) );

	if ( $max_links <= 0 ) {
		return $content;
	}

	$keywords_arr = array_map( 'trim', explode( ',', $keywords ) );

	$links_added = 0;

	foreach ( $keywords_arr as $word ) {

		if ( $links_added >= $max_links || empty( $word ) ) {
			continue;
		}

		$url = esc_url( site_url( '/?s=' . urlencode( $word ) ) );

		$pattern = '/(?![^<]*>|[^<>]*<\/a>)\b(' . preg_quote( $word, '/' ) . ')\b/i';

		$content_new = preg_replace(
			$pattern,
			'<a href="' . $url . '" class="ai-seo-link">$1</a>',
			$content,
			1
		);

		if ( $content_new !== $content ) {
			$content = $content_new;
			$links_added++;
		}
	}

	return $content;
}
add_filter( 'the_content', 'gayatri_seo_internal_links', 10 );

/**
 * Auto-save missing image ALT text in Media Library.
 *
 * @param array $metadata Attachment metadata.
 * @param int   $attachment_id Attachment ID.
 * @return array
 */
function gayatri_seo_save_image_alt( $metadata, $attachment_id ) {

	if ( ! get_option( 'gayatri_seo_enable_alt', true ) ) {
		return $metadata;
	}

	$existing_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

	if ( ! empty( $existing_alt ) ) {
		return $metadata;
	}

	$alt = get_the_title( $attachment_id );

	if ( empty( $alt ) ) {

		$attachment = get_post( $attachment_id );

		if ( $attachment && ! empty( $attachment->post_parent ) ) {
			$alt = get_the_title( $attachment->post_parent );
		}
	}

	if ( ! empty( $alt ) ) {

		update_post_meta(
			$attachment_id,
			'_wp_attachment_image_alt',
			sanitize_text_field( $alt )
		);
	}

	return $metadata;
}
add_filter( 'wp_generate_attachment_metadata', 'gayatri_seo_save_image_alt', 10, 2 );

/**
 * Set default options on activation.
 */
function gayatri_seo_activate() {

	if ( false === get_option( 'gayatri_seo_max_links' ) ) {
		add_option( 'gayatri_seo_max_links', 2 );
	}

	if ( false === get_option( 'gayatri_seo_enable_alt' ) ) {
		add_option( 'gayatri_seo_enable_alt', true );
	}
}
register_activation_hook( __FILE__, 'gayatri_seo_activate' );

/**
 * Enqueue frontend inline styles.
 */
function gayatri_seo_enqueue_styles() {

	wp_register_style(
		'gayatri-seo-toolkit',
		false,
		array(),
		'1.0.1'
	);

	wp_enqueue_style( 'gayatri-seo-toolkit' );

	$custom_css = '
		.ai-seo-link {
			color: #0073aa;
			text-decoration: underline;
		}
	';

	wp_add_inline_style( 'gayatri-seo-toolkit', $custom_css );
}
add_action( 'wp_enqueue_scripts', 'gayatri_seo_enqueue_styles' );
