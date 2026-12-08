<?php
/**
 * Puts content templates (single, archive, ...) in place of the theme's content.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

use Hosturia\Builder\Rendering\AllowedHtml;

defined( 'ABSPATH' ) || exit;

/**
 * When the resolver chose a content template, the theme keeps its header and
 * footer (or the builder's ones) and only the main content is replaced:
 *
 * - classic themes: the plugin's templates/content.php (get_header, our
 *   content, get_footer), so header.php and footer.php run once;
 * - block themes: WordPress's own block template canvas with the theme's
 *   header and footer parts around the hosturia-builder/location block.
 *
 * The WordPress query is never changed, so pagination, SEO plugins and
 * structured data keep working.
 */
final class ContentTemplateLoader {

	public const BLOCK_NAME = 'hosturia-builder/location';

	/**
	 * Constructor.
	 *
	 * @param TemplateResolver $resolver  Resolver (knows the chosen template).
	 * @param LocationRenderer $locations Location renderer.
	 */
	public function __construct(
		private readonly TemplateResolver $resolver,
		private readonly LocationRenderer $locations
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'template_include', array( $this, 'template' ), 999 );
	}

	/**
	 * A server-only block that prints a location. Block themes use it in the
	 * canvas built below; it has no editor interface.
	 */
	public function register_block(): void {
		register_block_type(
			self::BLOCK_NAME,
			array(
				'api_version'     => 3,
				'attributes'      => array(
					'location' => array(
						'type'    => 'string',
						'default' => TemplateType::LOCATION_CONTENT,
					),
				),
				'render_callback' => array( $this, 'render_block' ),
				'supports'        => array( 'inserter' => false ),
			)
		);
	}

	/**
	 * Render callback of the location block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_block( array $attributes ): string {
		$location = sanitize_key( (string) ( $attributes['location'] ?? TemplateType::LOCATION_CONTENT ) );

		return wp_kses( TemplateType::LOCATION_CONTENT === $location ? $this->main_html() : (string) $this->locations->html( $location ), AllowedHtml::tags() );
	}

	/**
	 * Swap the theme template when a content template was chosen.
	 *
	 * @param string|null $template Template file chosen by WordPress.
	 */
	public function template( $template ): string {
		$template = (string) $template;
		$selected = $this->resolver->selected( TemplateType::LOCATION_CONTENT );
		if ( null === $selected || TemplateResolver::NONE === $selected ) {
			return $template;
		}

		if ( wp_is_block_theme() ) {
			global $_wp_current_template_content;
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core global: this is how block templates are rendered by WordPress itself.
			$_wp_current_template_content = '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
				. '<!-- wp:' . self::BLOCK_NAME . ' /-->'
				. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';

			return ABSPATH . WPINC . '/template-canvas.php';
		}

		return HOSTURIA_BUILDER_PATH . 'templates/content.php';
	}

	/**
	 * The <main> element with the content template inside.
	 */
	public function main_html(): string {
		/**
		 * Id of the <main> element around content templates (skip links point to it).
		 *
		 * @param string $id Default "main".
		 */
		$id = sanitize_html_class( (string) apply_filters( 'hosturia_builder/content_main_id', 'main' ) );

		$selected = $this->resolver->selected( TemplateType::LOCATION_CONTENT );
		$template = is_int( $selected ) ? $selected : 0;

		ob_start();
		/**
		 * Before a content template prints (WooCommerce product pages use it
		 * for notices and product setup).
		 *
		 * @param int $template_id Template id (0 in the editor canvas).
		 */
		do_action( 'hosturia_builder/content_template/before', $template );
		$before = (string) ob_get_clean();

		// A password-protected post or product shows only the password form until
		// it is unlocked, as WordPress and WooCommerce do: the template would
		// otherwise print its fields (price, stock, custom fields...).
		$html = $template > 0 && is_singular() && post_password_required( get_queried_object_id() )
			? '<div class="hb-password">' . get_the_password_form( get_queried_object_id() ) . '</div>'
			: (string) $this->locations->html( TemplateType::LOCATION_CONTENT );

		ob_start();
		/**
		 * After a content template printed.
		 *
		 * @param int $template_id Template id (0 in the editor canvas).
		 */
		do_action( 'hosturia_builder/content_template/after', $template );
		$after = (string) ob_get_clean();

		return '<main id="' . esc_attr( $id ) . '" class="hb-main">' . $before . $html . $after . '</main>';
	}
}
