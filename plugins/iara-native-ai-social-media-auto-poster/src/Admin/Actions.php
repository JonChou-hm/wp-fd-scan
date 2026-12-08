<?php
/**
 * Capability and nonce-protected admin actions.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Admin;

use IaraNativeAISocialMediaAutoPoster\Queue\Repository;
use IaraNativeAISocialMediaAutoPoster\Queue\Worker;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Actions {
	/** @var Repository */
	private $repository;

	/** @var Worker */
	private $worker;

	/**
	 * Constructor.
	 *
	 * @param Repository $repository Queue repository.
	 * @param Worker     $worker     Queue worker.
	 */
	public function __construct( Repository $repository, Worker $worker ) {
		$this->repository = $repository;
		$this->worker     = $worker;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_inaismap_run_queue', array( $this, 'run_queue' ) );
		add_action( 'admin_post_inaismap_retry_job', array( $this, 'retry_job' ) );
		add_action( 'admin_post_inaismap_queue_post', array( $this, 'queue_post' ) );
		add_action( 'admin_notices', array( $this, 'post_notice' ) );
	}

	/**
	 * Schedule the worker without running provider requests in the admin process.
	 *
	 * @return void
	 */
	public function run_queue() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this plugin.', 'iara-native-ai-social-media-auto-poster' ) );
		}

		check_admin_referer( 'inaismap_run_queue' );
		Worker::schedule_soon();
		$this->redirect_settings( 'queue-run' );
	}

	/**
	 * Retry one failed job.
	 *
	 * @return void
	 */
	public function retry_job() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this plugin.', 'iara-native-ai-social-media-auto-poster' ) );
		}

		$job_id = isset( $_REQUEST['job_id'] ) ? absint( wp_unslash( $_REQUEST['job_id'] ) ) : 0;
		check_admin_referer( 'inaismap_retry_job_' . $job_id );

		$reviewed = isset( $_POST['inaismap_reviewed'] ) && '1' === (string) wp_unslash( $_POST['inaismap_reviewed'] );
		if ( $job_id ) {
			$this->repository->retry_now( $job_id, $reviewed );
			Worker::schedule_soon();
		}

		$this->redirect_settings( 'retried' );
	}

	/**
	 * Force a fresh queue item for each selected network.
	 *
	 * @return void
	 */
	public function queue_post() {
		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to publish this post.', 'iara-native-ai-social-media-auto-poster' ) );
		}

		check_admin_referer( 'inaismap_queue_post_' . $post_id );
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			wp_die( esc_html__( 'Only published posts can be queued.', 'iara-native-ai-social-media-auto-poster' ) );
		}

		$networks = Settings::enabled_networks();
		if ( '1' === (string) get_post_meta( $post_id, '_inaismap_networks_override', true ) ) {
			$networks = array_values(
				array_intersect(
					$networks,
					(array) get_post_meta( $post_id, '_inaismap_networks', true )
				)
			);
		}

		$networks = array_values( array_filter( $networks, array( Settings::class, 'network_ready' ) ) );

		if ( empty( $networks ) ) {
			$this->redirect_post( $post_id, 'queue-empty' );
		}

		foreach ( $networks as $network ) {
			$this->repository->enqueue( $post_id, $network, current_time( 'mysql', true ), true );
		}

		Worker::schedule_soon();
		$this->redirect_post( $post_id, 'queued' );
	}

	/**
	 * Show feedback after the per-post queue action.
	 *
	 * @return void
	 */
	public function post_notice() {
		if ( empty( $_GET['inaismap_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only fixed notice selector.
			return;
		}

		$notice = sanitize_key( wp_unslash( $_GET['inaismap_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only fixed notice selector.
		if ( 'queued' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Social publishing jobs were added to the queue.', 'iara-native-ai-social-media-auto-poster' ) . '</p></div>';
		} elseif ( 'queue-empty' === $notice ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'No social network is enabled for this post. Enable a network in Iara Native AI Social Media Auto Poster settings or adjust the post override.', 'iara-native-ai-social-media-auto-poster' ) . '</p></div>';
		}
	}

	/**
	 * Redirect to one post edit screen.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $notice  Notice key.
	 * @return void
	 */
	private function redirect_post( $post_id, $notice ) {
		$edit_url = get_edit_post_link( $post_id, 'url' );
		if ( ! $edit_url ) {
			$edit_url = admin_url( 'post.php?post=' . absint( $post_id ) . '&action=edit' );
		}

		wp_safe_redirect( add_query_arg( 'inaismap_notice', sanitize_key( $notice ), $edit_url ) );
		exit;
	}

	/**
	 * Redirect back to settings.
	 *
	 * @param string $notice Notice key.
	 * @return void
	 */
	private function redirect_settings( $notice ) {
		wp_safe_redirect(
			add_query_arg(
				'inaismap_notice',
				sanitize_key( $notice ),
				admin_url( 'options-general.php?page=iara-native-ai-social-media-auto-poster' )
			)
		);
		exit;
	}
}
