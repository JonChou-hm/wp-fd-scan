<?php
/**
 * Authenticated application API.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/**
 * Register a capability-protected REST route.
 *
 * @param string   $path Route relative to the plugin namespace.
 * @param string   $methods Allowed HTTP method.
 * @param callable $callback Request handler.
 * @param string   $cap Required WordPress capability.
 * @return void
 */
function endpoint( $path, $methods, $callback, $cap = 'manage_options' ) {
	register_rest_route(
		'guided-tasks/v1',
		$path,
		array(
			'methods'             => $methods,
			'callback'            => static function ( $request ) use ( $callback ) {
				if ( strlen( $request->get_body() ?? '' ) > 2000000 ) {
					return problem( 'The request exceeds the guide document size limit.', 413 );
				}
				return $callback( $request );
			},
			'permission_callback' => static function () use ( $cap ) {
				return current_user_can( $cap );
			},
		)
	);
}

/**
 * Expose the Free authoring and playback API.
 *
 * @return void
 */
function register_api() {
	endpoint(
		'/guides',
		'GET',
		static function ( $r ) {
			if ( isset( $r['screen'] ) ) {
				$screen = $r['screen'];
				if ( ! is_string( $screen ) || ! isset( screens()[ $screen ] ) || ! current_user_can( screens()[ $screen ][2] ) ) {
					return array();
				}
				return library( false, $screen );
			}
			return library( '1' === $r['manage'] && current_user_can( 'manage_options' ) );
		},
		'read'
	);
	endpoint(
		'/guides',
		'POST',
		static function ( $r ) {
			return write_guide( $r->get_json_params() );
		}
	);
	endpoint(
		'/guides/(?P<id>\d+)',
		'POST',
		static function ( $r ) {
			return write_guide( $r->get_json_params(), $r['id'] );
		}
	);
	endpoint(
		'/guides/(?P<id>\d+)',
		'GET',
		static function ( $r ) {
			$g = record( $r['id'] );
			return $g && ( current_user_can( 'manage_options' ) || available( $g ) ) ? $g : problem( 'Guide unavailable.', 404 );
		},
		'read'
	);
	endpoint(
		'/guides/(?P<id>\d+)/pin',
		'POST',
		static function ( $r ) {
			$guide = record( $r['id'] );
			$pin   = $r->get_json_params()['pinned'] ?? null;
			if ( ! $guide || ! is_bool( $pin ) || ( $pin && ! $guide['published'] ) ) {
				return problem( 'Choose a published guide to pin.' );
			}
			if ( $pin ) {
				update_post_meta( $guide['id'], '_guided_tasks_dashboard_pin', 1 );
			} else {
				delete_post_meta( $guide['id'], '_guided_tasks_dashboard_pin' );
			}
			if ( (bool) get_post_meta( $guide['id'], '_guided_tasks_dashboard_pin', true ) !== $pin ) {
				return problem( 'WordPress could not save the dashboard pin. Try again.', 503 );
			}
			return array( 'pinned' => $pin );
		}
	);
	endpoint(
		'/settings',
		'POST',
		static function ( $r ) {
			$erase = true === $r['erase'];
			$days  = min( 365, max( 1, absint( $r['days'] ) ) );
			update_option( 'guided_tasks_delete', $erase );
			update_option( 'guided_tasks_retention', $days );
			if ( (bool) get_option( 'guided_tasks_delete' ) !== $erase || (int) get_option( 'guided_tasks_retention' ) !== $days ) {
				return problem( 'WordPress could not save all settings. Try again.', 503 );
			}
			return array( 'saved' => true );
		}
	);
	endpoint(
		'/run',
		'GET',
		static function () {
			$run = run_state();
			if ( ! $run || ! available( record( $run['guide'] ), true ) ) {
				return array();
			}
			if ( $run['object'] && current_user_can( 'edit_post', $run['object'] ) ) {
				$run['resumeUrl'] = get_edit_post_link( $run['object'], 'raw' );
			}
			return $run;
		},
		'read'
	);
	endpoint( '/run/start', 'POST', __NAMESPACE__ . '\start_run', 'read' );
	endpoint( '/run/update', 'POST', __NAMESPACE__ . '\update_run', 'read' );
	endpoint(
		'/run/proof',
		'POST',
		static function ( $r ) {
			$run = run_state();
			return $run && $run['token'] === $r['token'] && available( record( $run['guide'] ), true )
			? array( 'proof' => read_upgrade_transient( 'proof_' . $run['token'] ) ) : problem( 'Session unavailable.', 403 );
		},
		'read'
	);
}
