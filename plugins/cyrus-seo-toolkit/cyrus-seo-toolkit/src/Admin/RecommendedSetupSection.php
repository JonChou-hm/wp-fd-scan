<?php
/**
 * The recommended setup box on the General settings tab.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Admin;

use Seooptimierung\Toolkit\Import\PluginRegistry;
use Seooptimierung\Toolkit\Support\CoexistenceMode;
use Seooptimierung\Toolkit\Support\RecommendedSetup;

/**
 * One box at the top of Settings > General, and nowhere else: a button that
 * switches on every recommended setting ticked in advance, a list to choose
 * them one by one instead, and an undo for the last run. Nothing is changed
 * on its own or on activation — only by a click. The previous values are
 * kept, so one click puts them back.
 */
final class RecommendedSetupSection {

	/**
	 * Option key holding the plugin's settings array.
	 */
	private const OPTION_KEY = 'seo_wp_settings';

	/**
	 * Capability required to see and use the box.
	 */
	private const CAPABILITY = 'seo_wp_manage_settings';

	/**
	 * Nonce action for applying.
	 */
	private const NONCE_APPLY = 'seo_wp_setup_apply';

	/**
	 * Nonce action for undoing.
	 */
	private const NONCE_UNDO = 'seo_wp_setup_undo';

	/**
	 * Registers the two form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_seo_wp_setup_apply', array( $this, 'handle_apply' ) );
		add_action( 'admin_post_seo_wp_setup_undo', array( $this, 'handle_undo' ) );
	}

	/**
	 * Facts about this site that decide what is ticked in advance.
	 *
	 * @return array<string,bool>
	 */
	private function site(): array {
		$authors = get_users(
			array(
				'has_published_posts' => array( 'post' ),
				'fields'              => 'ID',
				'number'              => 2,
			)
		);

		return array(
			'jetpack'       => defined( 'JETPACK__VERSION' ),
			'single_author' => count( $authors ) <= 1,
		);
	}

	/**
	 * The current settings array.
	 *
	 * @return array<string,mixed>
	 */
	private function settings(): array {
		$settings = get_option( self::OPTION_KEY, array() );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Keys of the not-yet-active items that are ticked in advance.
	 *
	 * @param array<int,array<string,mixed>> $changes Items that would change.
	 * @return string[]
	 */
	private static function preselected( array $changes ): array {
		$keys = array();
		foreach ( $changes as $item ) {
			if ( $item['preselect'] ) {
				$keys[] = (string) $item['key'];
			}
		}

		return $keys;
	}

	/**
	 * Where the forms return to: Settings > General.
	 *
	 * @param array<string,int> $args Extra query arguments.
	 */
	private static function return_url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => Settings::PAGE_SLUG,
					'tab'  => 'general',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Renders the box. Called by Settings on the General tab only, outside
	 * the settings form (the box has forms of its own).
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$section = new self();
		$plan    = RecommendedSetup::plan( $section->settings(), $section->site() );
		$count   = count( self::preselected( $plan['changes'] ) );
		$backup  = get_option( RecommendedSetup::BACKUP_OPTION, array() );
		$backup  = is_array( $backup ) ? $backup : array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only banners after a redirect.
		$applied = isset( $_GET['setup_applied'] ) ? (int) $_GET['setup_applied'] : -1;
		$undone  = isset( $_GET['setup_undone'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( array() === $plan['changes'] && array() === $backup && $applied < 0 && ! $undone ) {
			return;
		}

		echo '<div class="seo-wp-setup-card">';
		echo '<h2>' . esc_html__( 'Recommended setup', 'cyrus-seo-toolkit' ) . '</h2>';

		if ( $applied >= 0 ) {
			/* translators: %d: number of settings changed. */
			echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( _n( '%d setting changed.', '%d settings changed.', $applied, 'cyrus-seo-toolkit' ), $applied ) ) . '</p></div>';
		}
		if ( $undone ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The previous values are back.', 'cyrus-seo-toolkit' ) . '</p></div>';
		}

		self::render_other_seo_plugins_warning();

		if ( array() === $plan['changes'] ) {
			echo '<p>' . esc_html__( 'Everything on the list is already set as recommended.', 'cyrus-seo-toolkit' ) . '</p>';
		} else {
			if ( $count > 0 ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %d: number of settings. */
						_n( '%d recommended setting is not switched on yet. It is safe on practically every site; you can undo it with one click.', '%d recommended settings are not switched on yet. They are safe on practically every site; you can undo them with one click.', $count, 'cyrus-seo-toolkit' ),
						$count
					)
				) . '</p>';

				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="seo-wp-setup-oneclick">';
				echo '<input type="hidden" name="action" value="seo_wp_setup_apply" />';
				echo '<input type="hidden" name="use_preselected" value="1" />';
				wp_nonce_field( self::NONCE_APPLY );
				printf(
					'<button type="submit" class="button button-primary button-hero">%s</button>',
					esc_html(
						sprintf(
							/* translators: %d: number of settings. */
							_n( 'Apply %d recommended setting', 'Apply all %d recommended settings', $count, 'cyrus-seo-toolkit' ),
							$count
						)
					)
				);
				echo '</form>';
			}

			echo '<details class="seo-wp-setup-details"><summary>' . esc_html__( 'Choose one by one', 'cyrus-seo-toolkit' ) . '</summary>';
			echo '<p class="description">' . esc_html__( 'Not on this list on purpose, because they can break a layout, a function or the reachability of a site: combining, minifying or deferring files, critical CSS, HSTS, Content-Security-Policy, rules written to .htaccess, indexing pings, blocking crawlers, restricting the REST API and switching comments off. Set those yourself once you have checked them on your site.', 'cyrus-seo-toolkit' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="seo_wp_setup_apply" />';
			wp_nonce_field( self::NONCE_APPLY );
			self::render_table( $plan['changes'], true );
			submit_button( __( 'Apply ticked settings', 'cyrus-seo-toolkit' ), 'secondary' );
			echo '</form>';

			if ( array() !== $plan['done'] ) {
				echo '<h3>' . esc_html__( 'Already set as recommended', 'cyrus-seo-toolkit' ) . '</h3>';
				self::render_table( $plan['done'], false );
			}
			echo '</details>';
		}

		if ( array() !== $backup ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="seo-wp-setup-undo">';
			echo '<input type="hidden" name="action" value="seo_wp_setup_undo" />';
			wp_nonce_field( self::NONCE_UNDO );
			printf(
				'<p>%1$s <button type="submit" class="button-link">%2$s</button></p>',
				esc_html(
					sprintf(
						/* translators: %d: number of settings. */
						_n( 'The last run changed %d setting.', 'The last run changed %d settings.', count( $backup ), 'cyrus-seo-toolkit' ),
						count( $backup )
					)
				),
				esc_html__( 'Undo the last run', 'cyrus-seo-toolkit' )
			);
			echo '</form>';
		}

		echo '</div>';
	}

	/**
	 * Warns when another SEO plugin is active (and Coexistence Mode is off),
	 * since its output would duplicate this plugin's.
	 */
	private static function render_other_seo_plugins_warning(): void {
		$active = array();
		foreach ( array( 'yoast', 'rank_math', 'aioseo' ) as $source ) {
			if ( '' !== PluginRegistry::active_plugin_file( $source ) ) {
				$active[] = PluginRegistry::label( $source );
			}
		}

		if ( array() === $active || CoexistenceMode::active() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning inline"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: names of active SEO plugins. */
					__( 'Also active: %s. Both plugins would print titles, meta tags and schema. Import its data with the Import Wizard and deactivate it, or switch on Coexistence Mode (Settings > General) before relying on this plugin\'s output.', 'cyrus-seo-toolkit' ),
					implode( ', ', $active )
				)
			)
		);
	}

	/**
	 * Renders the list of items, grouped, with or without checkboxes.
	 *
	 * @param array<int,array<string,mixed>> $items    Catalogue items.
	 * @param bool                           $editable Show checkboxes.
	 */
	private static function render_table( array $items, bool $editable ): void {
		echo '<table class="widefat striped seo-wp-setup-table"><tbody>';

		$group = '';
		foreach ( $items as $item ) {
			if ( $item['group'] !== $group ) {
				$group = (string) $item['group'];
				printf( '<tr><th colspan="2"><strong>%s</strong></th></tr>', esc_html( $group ) );
			}

			$id = 'seo_wp_setup_' . $item['key'];
			echo '<tr><td style="width:2.5em;">';
			if ( $editable ) {
				printf(
					'<input type="checkbox" id="%1$s" name="selected[]" value="%2$s" %3$s />',
					esc_attr( $id ),
					esc_attr( (string) $item['key'] ),
					checked( (bool) $item['preselect'], true, false )
				);
			} else {
				echo '<span aria-hidden="true">&#10003;</span>';
			}
			printf(
				'</td><td><label for="%1$s">%2$s</label><br /><span class="description">%3$s</span></td></tr>',
				esc_attr( $id ),
				esc_html( (string) $item['label'] ),
				esc_html( (string) $item['reason'] )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Applies the ticked settings (or all ticked in advance) and keeps their
	 * previous values.
	 */
	public function handle_apply(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cyrus-seo-toolkit' ) );
		}

		check_admin_referer( self::NONCE_APPLY );

		$settings = $this->settings();
		$site     = $this->site();

		if ( ! empty( $_POST['use_preselected'] ) ) {
			$selected = self::preselected( RecommendedSetup::plan( $settings, $site )['changes'] );
		} else {
			$selected = isset( $_POST['selected'] ) && is_array( $_POST['selected'] )
				? array_map( 'sanitize_key', wp_unslash( $_POST['selected'] ) )
				: array();
		}

		$result = RecommendedSetup::apply( $settings, $site, $selected );

		if ( array() !== $result['backup'] ) {
			update_option( self::OPTION_KEY, $result['settings'], 'yes' );
			update_option( RecommendedSetup::BACKUP_OPTION, $result['backup'], false );
			// llms.txt and the sitemaps are rewrite routes: rebuild the rules
			// on the next request.
			delete_option( 'seo_wp_rewrite_version' );
		}

		wp_safe_redirect( self::return_url( array( 'setup_applied' => count( $result['backup'] ) ) ) );
		exit;
	}

	/**
	 * Puts back the values the last run replaced.
	 */
	public function handle_undo(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cyrus-seo-toolkit' ) );
		}

		check_admin_referer( self::NONCE_UNDO );

		$backup = get_option( RecommendedSetup::BACKUP_OPTION, array() );
		if ( is_array( $backup ) && array() !== $backup ) {
			update_option( self::OPTION_KEY, RecommendedSetup::undo( $this->settings(), $backup ), 'yes' );
			delete_option( 'seo_wp_rewrite_version' );
		}
		delete_option( RecommendedSetup::BACKUP_OPTION );

		wp_safe_redirect( self::return_url( array( 'setup_undone' => 1 ) ) );
		exit;
	}
}
