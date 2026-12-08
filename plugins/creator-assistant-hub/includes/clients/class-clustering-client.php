<?php
/**
 * Fire-and-forget trigger for the clustering Lambda, plus the lookup of the
 * Fargate task it starts. The Lambda replies asynchronously: trigger() only
 * starts a task, the result arrives later on Hub's POST /clusters route.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Clients;

use CreatorAssistantHub\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts clustering runs and reports on the task behind them.
 */
final class Clustering_Client {

	/**
	 * The trigger Lambda's URL: CREATOR_ASSISTANT_HUB_CLUSTERING_LAMBDA_URL.
	 * Design decision (agreed with the user): Hub exposes it for every add-on
	 * that clusters a collection, instead of one constant per plugin.
	 *
	 * @return string The URL, or '' when not configured.
	 */
	public static function url(): string {
		return defined( 'CREATOR_ASSISTANT_HUB_CLUSTERING_LAMBDA_URL' ) ? (string) CREATOR_ASSISTANT_HUB_CLUSTERING_LAMBDA_URL : '';
	}

	/**
	 * Starts a clustering run. The job reads $points_url, clusters the points
	 * with $params and posts the result to Hub's POST /clusters, which fires
	 * creator_assistant_hub_clusters_received and
	 * creator_assistant_hub_cluster_batch_received.
	 *
	 * @param string      $points_url Full URL of Hub's GET points route for the collection (match[...] included).
	 * @param string      $collection The collection name, echoed back in the result.
	 * @param array       $params     clustering_params for the job.
	 * @param string|null $task_arn   Set to the started task's ARN, or null when the Lambda gave none.
	 * @param string|null $lambda_url Override for tests; defaults to url().
	 *
	 * @return bool Whether the Lambda accepted the run.
	 */
	public static function trigger( string $points_url, string $collection, array $params, ?string &$task_arn = null, ?string $lambda_url = null ): bool {
		$task_arn   = null;
		$lambda_url = $lambda_url ?? self::url();

		if ( '' === $lambda_url ) {
			Plugin::log( '[creator-assistant-hub] Clustering_Client::trigger: no clustering Lambda URL configured, skipping' );
			return false;
		}

		$response = wp_remote_post(
			$lambda_url,
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				// Full, ready-to-call URLs: the job must not know Hub's REST
				// namespace, only where to read points and where to post the result.
				'body'    => wp_json_encode(
					array(
						'points_url'        => $points_url,
						'clusters_url'      => rest_url( 'creator-assistant-hub/v1/clusters' ),
						'collection'        => $collection,
						// Cast to object so empty params encode as {} and not [] (the job calls .get() on it).
						'clustering_params' => (object) $params,
					)
				),
				// This call only has to start the Fargate task, not wait for the
				// clustering to finish: 15s is generous for the "accepted" round trip.
				'timeout' => 15, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
			)
		);

		if ( is_wp_error( $response ) ) {
			Plugin::log( '[creator-assistant-hub] Clustering_Client::trigger: ' . $response->get_error_message() );
			return false;
		}

		// Cast to int before comparing: the status code may come back as a string.
		$status_code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			Plugin::log( '[creator-assistant-hub] Clustering_Client::trigger: HTTP ' . $status_code . ' — ' . wp_remote_retrieve_body( $response ) );
			return false;
		}

		// A body that is not JSON, or has no taskArn, is not a failed trigger (the
		// Lambda did accept it): the run just cannot be followed with task_status().
		$body     = json_decode( wp_remote_retrieve_body( $response ), true );
		$task_arn = ( is_array( $body ) && is_string( $body['taskArn'] ?? null ) && '' !== $body['taskArn'] ) ? $body['taskArn'] : null;

		return true;
	}

	/**
	 * Asks the Lambda whether the Fargate task it started is still alive.
	 *
	 * Design decision: this is how a caller waiting for the clustering result tells
	 * "the job is still working" from "the job died (out of memory, bad image,
	 * quota) and will never call back"; a timeout guessed here could not. Null
	 * means "do not know" (network error, non-200, unexpected body): the caller
	 * must keep waiting, nothing can be concluded from a failed lookup.
	 *
	 * @param string      $task_arn   The taskArn trigger() handed back.
	 * @param string|null $lambda_url Override for tests; defaults to url().
	 *
	 * @return array{state: string, exit_code: int|null, reason: string|null}|null
	 *         state is 'active', 'stopped' (exit_code and reason say how) or
	 *         'missing' (ECS forgets stopped tasks after about an hour).
	 */
	public static function task_status( string $task_arn, ?string $lambda_url = null ): ?array {
		$lambda_url = $lambda_url ?? self::url();

		if ( '' === $lambda_url ) {
			return null;
		}

		$response = wp_remote_get( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get
			add_query_arg( 'task_arn', rawurlencode( $task_arn ), $lambda_url ),
			array(
				// Short, unlike trigger(): this runs inside a progress poll that must
				// stay snappy, and a missed answer is simply asked again.
				'timeout' => 5, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
			)
		);

		if ( is_wp_error( $response ) ) {
			Plugin::log( '[creator-assistant-hub] Clustering_Client::task_status: ' . $response->get_error_message() );
			return null;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			Plugin::log( '[creator-assistant-hub] Clustering_Client::task_status: HTTP ' . $status_code );
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || ! in_array( $body['state'] ?? null, array( 'active', 'stopped', 'missing' ), true ) ) {
			Plugin::log( '[creator-assistant-hub] Clustering_Client::task_status: unexpected answer' );
			return null;
		}

		return array(
			'state'     => $body['state'],
			'exit_code' => isset( $body['exit_code'] ) ? (int) $body['exit_code'] : null,
			'reason'    => is_string( $body['reason'] ?? null ) ? $body['reason'] : null,
		);
	}
}
