<?php
/**
 * Per-page header and footer choice.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Each post or page can force a location template: "default" (use conditions),
 * "none" (hide the region), or a template id. Stored in one small post meta
 * value, which WordPress already loads with the post: no extra query.
 */
final class PageOverrides {

	public const META = '_hosturia_builder_overrides';

	private const NONCE = 'hosturia_builder_overrides';

	/**
	 * Constructor.
	 *
	 * @param TemplateTypeRegistry $types Template types.
	 */
	public function __construct( private readonly TemplateTypeRegistry $types ) {}

	/**
	 * Register the meta box hooks (admin only).
	 */
	public function register_admin(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save' ) );
	}

	/**
	 * Override for a location: 'default', 'none' or a template id as string.
	 *
	 * @param int    $post_id  Post id.
	 * @param string $location Location (header, footer).
	 */
	public function get( int $post_id, string $location ): string {
		$overrides = get_post_meta( $post_id, self::META, true );
		$value     = is_array( $overrides ) ? (string) ( $overrides[ $location ] ?? 'default' ) : 'default';

		return 'none' === $value || 1 === preg_match( '/^\d+$/', $value ) ? $value : 'default';
	}

	/**
	 * Add the side box to supported post types.
	 *
	 * @param string $post_type Post type.
	 */
	public function add_meta_box( string $post_type ): void {
		if ( TemplatePostType::name() === $post_type || ! in_array( $post_type, (array) Config::get( 'post_types' ), true ) || ! current_user_can( Capabilities::EDIT_DOCUMENTS ) ) {
			return;
		}

		add_meta_box( 'hosturia-builder-overrides', __( 'Header and footer', 'hosturia-builder' ), array( $this, 'render' ), $post_type, 'side' );
	}

	/**
	 * Meta box content.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );

		foreach ( $this->types->overridable_locations() as $location => $type ) {
			$current   = $this->get( $post->ID, $location );
			$templates = get_posts(
				array(
					'post_type'      => TemplatePostType::name(),
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'no_found_rows'  => true,
					'meta_key'       => \Hosturia\Builder\Data\TemplateRepository::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin screen, small list.
					'meta_value'     => '"type":"' . $type->id . '"', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin screen, small list.
					'meta_compare'   => 'LIKE',
				)
			);
			$field     = 'hosturia_builder_override_' . $location;
			?>
			<p>
				<label for="<?php echo esc_attr( $field ); ?>"><strong><?php echo esc_html( $type->label ); ?></strong></label><br>
				<select id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" class="widefat">
					<option value="default" <?php selected( $current, 'default' ); ?>><?php esc_html_e( 'Default (use display conditions)', 'hosturia-builder' ); ?></option>
					<option value="none" <?php selected( $current, 'none' ); ?>><?php esc_html_e( 'None (hide on this page)', 'hosturia-builder' ); ?></option>
					<?php foreach ( $templates as $template ) : ?>
						<option value="<?php echo esc_attr( (string) $template->ID ); ?>" <?php selected( $current, (string) $template->ID ); ?>><?php echo esc_html( get_the_title( $template ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php
		}//end foreach
	}

	/**
	 * Whether a template can stand in for a location: a published template
	 * of one of the location's types (a popup or loop item cannot become a
	 * header). Inactive templates may be chosen on purpose for one page.
	 *
	 * @param int            $template_id Template id.
	 * @param TemplateType[] $types       Template types of the location.
	 */
	public static function fits( int $template_id, array $types ): bool {
		if ( get_post_type( $template_id ) !== TemplatePostType::name() || 'publish' !== get_post_status( $template_id ) ) {
			return false;
		}

		$settings = json_decode( (string) get_post_meta( $template_id, \Hosturia\Builder\Data\TemplateRepository::META, true ), true );
		$type     = is_array( $settings ) ? (string) ( $settings['type'] ?? '' ) : '';

		return in_array( $type, array_map( static fn( TemplateType $t ): string => $t->id, $types ), true );
	}

	/**
	 * Save the choice (nonce, autosave and capability checked).
	 *
	 * @param int $post_id Post id.
	 */
	public function save( int $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( Capabilities::EDIT_DOCUMENTS ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$overrides = array();
		foreach ( $this->types->overridable_locations() as $location => $type ) {
			$value = isset( $_POST[ 'hosturia_builder_override_' . $location ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'hosturia_builder_override_' . $location ] ) ) : 'default';
			if ( 'none' === $value || ( 1 === preg_match( '/^\d+$/', $value ) && self::fits( (int) $value, array( $type ) ) ) ) {
				$overrides[ $location ] = $value;
			}
		}

		if ( array() === $overrides ) {
			delete_post_meta( $post_id, self::META );
			return;
		}

		update_post_meta( $post_id, self::META, $overrides );
		do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
	}
}
