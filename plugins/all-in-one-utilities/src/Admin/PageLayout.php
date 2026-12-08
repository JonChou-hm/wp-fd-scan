<?php
/**
 * The Settings screen's page layout, for stand-alone admin pages.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

use WordTenance\AllInOneUtilities\Admin\Settings\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws a page the way the Settings screen looks -- title, rounded
 * sections tinted by the plugin that owns them, and a sticky
 * Documentation panel on the right -- so pages Free, Pro and the add-ons
 * add elsewhere (e.g. under Users) match it:
 *
 *     PageLayout::start( array( 'title' => ..., 'owner' => 'pro', 'description' => ..., 'tips' => array( ... ) ) );
 *     PageLayout::section_start( __( 'Give access' ) );
 *     ... the section's own markup ...
 *     PageLayout::section_end();
 *     PageLayout::end();
 *
 * WordPress's own markup inside (form tables, list tables, `.button`s) is
 * restyled by the `.aiou-page` rules in admin.css.
 */
final class PageLayout {

	/**
	 * The pages being drawn (a stack, in case one renders inside another).
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private static $pages = array();

	/**
	 * Open the page: wrap, title, layout and main column.
	 *
	 * @param array<string,mixed> $args {
	 *     Page settings.
	 *
	 *     @type string   $title       Page title (plain text).
	 *     @type string   $owner       'free', 'pro', 'woo' or 'tools' -- tints the sections and badges the sidebar.
	 *     @type string   $description Sidebar text.
	 *     @type string[] $tips        Sidebar tips.
	 *     @type string   $class       Extra classes for the wrap.
	 *     @type string   $actions     HTML shown beside the title (e.g. an "Add new" link). Output as-is:
	 *                                 the caller must build it from escaped parts.
	 *     @type string   $back_url    Optional "back" link above the title.
	 *     @type string   $back_label  Its text.
	 * }
	 * @return void
	 */
	public static function start( array $args ): void {

		$args = wp_parse_args(
			$args,
			array(
				'title'       => '',
				'owner'       => 'free',
				'description' => '',
				'tips'        => array(),
				'class'       => '',
				'actions'     => '',
				'back_url'    => '',
				'back_label'  => '',
			)
		);

		self::$pages[] = $args;

		?>
		<div class="wrap aiou-wrap aiou-page <?php echo esc_attr( (string) $args['class'] ); ?>">
			<?php if ( '' !== $args['back_url'] ) : ?>
				<p class="aiou-page__back"><a href="<?php echo esc_url( (string) $args['back_url'] ); ?>">&larr; <?php echo esc_html( (string) $args['back_label'] ); ?></a></p>
			<?php endif; ?>
			<div class="aiou-page__head">
				<h1><?php echo esc_html( (string) $args['title'] ); ?></h1>
				<?php echo (string) $args['actions']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the caller's own markup, built from escaped parts (it may carry an onclick confirm). ?>
			</div>
			<hr class="wp-header-end" />

			<div class="aiou-settings-layout">
				<div class="aiou-settings-main aiou-owner-page--<?php echo esc_attr( (string) $args['owner'] ); ?>">
		<?php
	}

	/**
	 * Open a section.
	 *
	 * @param string $title       Section title ('' for none).
	 * @param string $description Optional line under the title.
	 * @param string $id          Optional id.
	 * @param string $owner       Owner, if not the page's.
	 * @return void
	 */
	public static function section_start( string $title = '', string $description = '', string $id = '', string $owner = '' ): void {

		$page  = end( self::$pages );
		$owner = '' !== $owner ? $owner : (string) ( $page ? $page['owner'] : 'free' );
		$label = '' !== $id ? $id . '-title' : '';

		?>
		<section class="aiou-settings-section aiou-owner--<?php echo esc_attr( $owner ); ?>"<?php echo '' !== $id ? ' id="' . esc_attr( $id ) . '"' : ''; ?><?php echo '' !== $label && '' !== $title ? ' aria-labelledby="' . esc_attr( $label ) . '"' : ''; ?>>
			<?php if ( '' !== $title ) : ?>
				<h2<?php echo '' !== $label ? ' id="' . esc_attr( $label ) . '"' : ''; ?>><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>
			<?php if ( '' !== $description ) : ?>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
		<?php
	}

	/**
	 * Close a section.
	 *
	 * @return void
	 */
	public static function section_end(): void {
		echo '</section>';
	}

	/**
	 * Close the page: main column, then the Documentation sidebar.
	 *
	 * @return void
	 */
	public static function end(): void {

		$page = array_pop( self::$pages );

		if ( ! $page ) {
			return;
		}

		?>
				</div>

				<div class="aiou-settings-sidebar">
					<aside class="aiou-settings-docs" aria-label="<?php esc_attr_e( 'Documentation', 'all-in-one-utilities' ); ?>">
						<h2 class="aiou-doc-panel__title">
							<?php esc_html_e( 'Documentation', 'all-in-one-utilities' ); ?>
							<?php SettingsPage::render_owner_badge( (string) $page['owner'] ); ?>
						</h2>
						<div class="aiou-doc-panel__body">
							<?php if ( '' !== $page['description'] ) : ?>
								<p><?php echo esc_html( (string) $page['description'] ); ?></p>
							<?php endif; ?>
							<?php if ( $page['tips'] ) : ?>
								<ul class="aiou-tools__tips">
									<?php foreach ( (array) $page['tips'] as $tip ) : ?>
										<li><?php echo esc_html( (string) $tip ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					</aside>
				</div>
			</div>
		</div>
		<?php
	}
}
