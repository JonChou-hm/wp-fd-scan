<?php
/**
 * Family screens: the Overview screen.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core\Admin;

use Lazybee\Core\Core;
use Lazybee\Core\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Renders the Overview: the installed plugins and the rest of the family.
 *
 * Each installed plugin is a card showing its version and how many of its
 * settings differ from the defaults. The card links to the plugin's
 * settings page where the viewer may open it.
 *
 * @since 2.17.0
 */
final class OverviewPage {

	/**
	 * Static description of further family plugins, set through offer().
	 *
	 * @since 2.45.0
	 * @var array
	 */
	private static $offer = array();

	/**
	 * Sets a static description of further family plugins.
	 *
	 * Shown in place of the catalogue cards in an edition that ships without
	 * the catalogue. Call on `init` or later, because the texts are translated.
	 *
	 * @since 2.45.0
	 *
	 * @param array $offer {
	 *     The offer.
	 *
	 *     @type string $heading Heading of the section.
	 *     @type string $intro   Introductory sentence.
	 *     @type array  $entries Cards, each with `name`, `badge`, `description` and `url`.
	 *     @type array  $link    Closing link with `label` and `url`.
	 * }
	 */
	public static function offer( array $offer ) {
		self::$offer = $offer;
	}

	/**
	 * Renders the content of the Overview screen.
	 *
	 * @since 2.17.0
	 */
	public static function render_cards() {
		self::render_plugins();
		self::render_family();
	}

	/**
	 * Renders one card per installed plugin.
	 *
	 * The card is a link where the viewer may open the plugin's settings page.
	 * Otherwise it is a plain card that says so.
	 *
	 * @since 2.26.0
	 */
	private static function render_plugins() {

		$strings = Strings::all();

		// Only the plugins whose capability the viewer holds are listed.
		$plugins = Registry::permitted();

		if ( ! $plugins ) {
			return;
		}

		?>
		<h2 class="lbee-h4 lazybee-overview-heading"><?php echo esc_html( $strings['installed'] ); ?></h2>

		<?php
		// Two groups: the base plugin as the single coloured card, then the
		// plugins that require it as plain cards under their own heading.
		$groups = array(
			'base'   => array_intersect_key( $plugins, array( 'lazybee-admin' => true ) ),
			'addons' => array_diff_key( $plugins, array( 'lazybee-admin' => true ) ),
		);
		?>
		<?php foreach ( $groups as $group => $members ) : ?>
		<?php if ( ! $members ) { continue; } ?>
		<?php
		/**
		 * Fires before a group of plugin cards on the Overview.
		 *
		 * @since 0.3.5
		 *
		 * @param string $group 'base' for the base plugin, 'addons' for the plugins that require it.
		 */
		do_action( 'lazybee_overview_group', $group );
		?>
		<div class="lbee-card-group">
			<?php foreach ( $members as $slug => $plugin ) : ?>
				<?php
				$strong  = 'base' === $group;
				$changed = Registry::changed_count( $slug );
				$total   = Registry::total_count( $slug );
				$open    = $plugin['page'] && current_user_can( $plugin['capability'] );
				$url     = $open ? admin_url( 'admin.php?page=' . $plugin['page'] ) : '';
				?>
				<article class="lbee-card<?php echo $strong ? ' lbee-card--color' : ''; ?><?php echo $open ? ' lbee-card--interactive' : ''; ?> <?php echo $strong ? 'lbee-col-12' : 'lbee-col-4'; ?>"<?php echo $strong ? ' data-lbee-card-color="brand"' : ''; ?>>

					<div class="lbee-card__header">
						<h3 class="lbee-card__title">
							<?php if ( $open ) : ?>
								<a class="lbee-card__link" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $plugin['name'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $plugin['name'] ); ?>
							<?php endif; ?>
						</h3>
						<?php
						// The version number without a prefix, because the name stands beside
						// it, followed by the badges that report the plugin's state.
						?>
						<span class="lbee-badge-group">
							<span class="lbee-badge lbee-badge--strong"><?php echo esc_html( $plugin['version'] ); ?></span>
							<?php
							/**
							 * Fires among the badges of a plugin card on the Overview.
							 *
							 * @since 0.3.5
							 *
							 * @param string $slug     Slug the plugin registered with.
							 * @param string $group    'base' or 'addons'.
							 * @param string $position 'start' after the version, 'end' after the last badge.
							 */
							do_action( 'lazybee_overview_badges', $slug, $group, 'start' );
							?>
							<?php if ( Registry::core_too_old( $plugin ) ) : ?>
							<span class="lbee-badge lbee-badge--warning" title="<?php echo esc_attr( sprintf( $strings['core_required'], $plugin['requires_core'], Core::version() ) ); ?>"><?php echo esc_html( $strings['core_outdated'] ); ?></span>
							<?php endif; ?>
							<?php
							/** This action is documented in lib/lazybee-core/src/Admin/OverviewPage.php */
							do_action( 'lazybee_overview_badges', $slug, $group, 'end' );
							?>
						</span>
					</div>

					<div class="lbee-card__body">
						<div class="lbee-stack">

							<?php if ( null !== $changed ) : ?>
								<p class="lbee-body-sm">
									<?php
									// Changed settings out of the total, where the total is known.
									echo esc_html(
										null === $total
											? sprintf( $strings['changed_count'], number_format_i18n( $changed ) )
											: sprintf( $strings['changed_of'], number_format_i18n( $changed ), number_format_i18n( $total ) )
									);
									?>
								</p>
							<?php endif; ?>

							<?php if ( ! $open ) : ?>
								<p class="lbee-body-sm lbee-text-secondary"><?php echo esc_html( $strings['no_settings_here'] ); ?></p>
							<?php endif; ?>

						</div>
					</div>

				</article>
			<?php endforeach; ?>
		</div>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Renders the family plugins that are not installed.
	 *
	 * Shows the static offer, if one was set, unless the edition has a list of
	 * its own.
	 *
	 * @since 2.26.0
	 */
	private static function render_family() {

		/**
		 * Fires where the Overview lists the family plugins that are not installed.
		 *
		 * An edition with a list of its own renders it here; the static offer is
		 * then left out.
		 *
		 * @since 0.3.5
		 */
		if ( has_action( 'lazybee_overview_family' ) ) {
			do_action( 'lazybee_overview_family' );
			return;
		}

		self::render_offer();
	}

	/**
	 * Renders the cards of the static offer, arranged like the catalogue cards.
	 *
	 * @since 2.45.0
	 */
	private static function render_offer() {

		$offer   = self::$offer;
		$entries = isset( $offer['entries'] ) ? (array) $offer['entries'] : array();
		$link    = isset( $offer['link'] ) ? (array) $offer['link'] : array();

		if ( ! $entries ) {
			return;
		}
		?>
		<h2 class="lbee-h4 lazybee-overview-heading"><?php echo esc_html( (string) ( $offer['heading'] ?? '' ) ); ?></h2>

		<?php if ( ! empty( $offer['intro'] ) ) : ?>
			<p class="lbee-text-secondary"><?php echo esc_html( (string) $offer['intro'] ); ?></p>
		<?php endif; ?>

		<div class="lbee-card-group">
			<?php foreach ( $entries as $entry ) : ?>
				<?php $home = (string) ( $entry['url'] ?? '' ); ?>
				<article class="lbee-card<?php echo '' !== $home ? ' lbee-card--interactive' : ''; ?> lbee-col-4">

					<div class="lbee-card__header">
						<h3 class="lbee-card__title">
							<?php if ( '' !== $home ) : ?>
								<a class="lbee-card__link" href="<?php echo esc_url( $home ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) ( $entry['name'] ?? '' ) ); ?></a>
							<?php else : ?>
								<?php echo esc_html( (string) ( $entry['name'] ?? '' ) ); ?>
							<?php endif; ?>
						</h3>
						<?php if ( ! empty( $entry['badge'] ) ) : ?>
							<span class="lbee-badge"><?php echo esc_html( (string) $entry['badge'] ); ?></span>
						<?php endif; ?>
					</div>

					<?php if ( ! empty( $entry['description'] ) ) : ?>
						<div class="lbee-card__body">
							<p class="lbee-body-sm"><?php echo esc_html( (string) $entry['description'] ); ?></p>
						</div>
					<?php endif; ?>

				</article>
			<?php endforeach; ?>
		</div>

		<?php if ( ! empty( $link['url'] ) && ! empty( $link['label'] ) ) : ?>
			<p>
				<a class="lbee-button lbee-button--secondary" href="<?php echo esc_url( (string) $link['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $link['label'] ); ?></a>
			</p>
		<?php endif; ?>
		<?php
	}

}
