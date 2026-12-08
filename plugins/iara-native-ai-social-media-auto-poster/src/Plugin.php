<?php
/**
 * Main plugin bootstrap.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster;

use IaraNativeAISocialMediaAutoPoster\Admin\Actions;
use IaraNativeAISocialMediaAutoPoster\Admin\MetaBox;
use IaraNativeAISocialMediaAutoPoster\Admin\SettingsPage;
use IaraNativeAISocialMediaAutoPoster\Auth\OAuthController;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Install\Installer;
use IaraNativeAISocialMediaAutoPoster\Queue\Repository;
use IaraNativeAISocialMediaAutoPoster\Queue\Worker;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {
	/** @var Plugin|null */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register plugin hooks.
	 *
	 * @return void
	 */
	public function boot() {
		Installer::maybe_upgrade();

		$repository = new Repository();
		$worker     = new Worker( $repository );

		( new SettingsPage() )->register();
		( new OAuthController() )->register();
		( new MetaBox() )->register();
		( new Actions( $repository, $worker ) )->register();
		$worker->register();

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'iara queue run', static function ( $args, $assoc_args ) use ( $worker ) {
				$limit = isset( $assoc_args['limit'] ) ? max( 1, min( 20, absint( $assoc_args['limit'] ) ) ) : 5;
				$count = $worker->run( $limit );
				\WP_CLI::success( sprintf( 'Iara queue processed %d job(s).', $count ) );
			} );
		}


		add_action( 'wp_after_insert_post', array( $this, 'maybe_enqueue_post' ), 20, 4 );
		add_action( 'future_to_publish', array( $this, 'maybe_enqueue_scheduled_post' ), 20, 1 );
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
		add_action( 'init', array( $this, 'ensure_cron' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( INAISMAP_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Add worker recurrence.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function cron_schedules( $schedules ) {
		$schedules['inaismap_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (Iara Native AI Social Media Auto Poster)', 'iara-native-ai-social-media-auto-poster' ),
		);
		return $schedules;
	}

	/**
	 * Keep a recovery worker scheduled.
	 *
	 * @return void
	 */
	public function ensure_cron() {
		// Inspect the (potentially large) WordPress cron option at most hourly,
		// instead of unserializing it on every frontend and admin request.
		if ( get_transient( 'inaismap_cron_checked' ) ) {
			return;
		}
		// Retire the old multi-job immediate event created by earlier 1.1.0 builds.
		$old_args = array( 5 );
		$old_time = wp_next_scheduled( Worker::CRON_HOOK, $old_args );
		if ( $old_time ) {
			wp_unschedule_event( $old_time, Worker::CRON_HOOK, $old_args );
			Worker::schedule_soon();
		}
		if ( ! wp_next_scheduled( Worker::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'inaismap_five_minutes', Worker::CRON_HOOK );
		}
		set_transient( 'inaismap_cron_checked', 1, HOUR_IN_SECONDS );
	}

	/**
	 * Enqueue social jobs only after WordPress has persisted the post, terms and meta.
	 *
	 * @param int          $post_id     Post ID.
	 * @param WP_Post      $post        Post object after save.
	 * @param bool         $update      Whether this was an update.
	 * @param WP_Post|null $post_before State before save.
	 * @return void
	 */
	public function maybe_enqueue_post( $post_id, $post, $update, $post_before ) {
		unset( $update );

		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			return;
		}

		$was_published = $post_before instanceof WP_Post && 'publish' === $post_before->post_status;
		if ( $was_published && empty( Settings::all()['publish_updates'] ) ) {
			return;
		}

		$this->enqueue_post( $post );
	}

	/**
	 * Enqueue a scheduled post when WordPress changes it from future to publish.
	 *
	 * @param WP_Post $post Published post object.
	 * @return void
	 */
	public function maybe_enqueue_scheduled_post( $post ) {
		if ( $post instanceof WP_Post ) {
			$this->enqueue_post( $post );
		}
	}

	/**
	 * Apply eligibility and per-post rules, then create idempotent network jobs.
	 *
	 * @param WP_Post $post Published post object.
	 * @return void
	 */
	private function enqueue_post( WP_Post $post ) {
		$post_id = (int) $post->ID;

		if ( 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! PostContext::is_eligible_post_type( $post->post_type ) ) {
			return;
		}

		$settings      = Settings::all();
		$allowed_types = (array) $settings['post_types'];
		if ( ! in_array( $post->post_type, $allowed_types, true ) ) {
			return;
		}

		

		$networks = Settings::enabled_networks();

		if ( empty( $networks ) ) {
			return;
		}

		$version_seed = $post->post_modified_gmt;
		if ( empty( $version_seed ) || '0000-00-00 00:00:00' === $version_seed ) {
			$version_seed = current_time( 'mysql', true );
		}

		$repository = new Repository();
		$enqueued   = false;
		foreach ( $networks as $network ) {
			if ( ! Settings::network_ready( $network ) ) {
				continue;
			}
			if ( $repository->enqueue( $post_id, $network, $version_seed ) ) {
				$enqueued = true;
			}
		}

		if ( $enqueued ) {
			Worker::schedule_soon();
		}
	}

	/**
	 * Add a settings shortcut on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=iara-native-ai-social-media-auto-poster' ) ) . '">' . esc_html__( 'Settings', 'iara-native-ai-social-media-auto-poster' ) . '</a>'
		);
		return $links;
	}
}
