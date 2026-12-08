<?php
namespace BasisRedirects\Admin\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use function add_action;
use function current_user_can;
use function sanitize_key;
use function wp_unslash;
use function check_admin_referer;
use function wp_verify_nonce;
use function admin_url;
use function add_query_arg;
use function wp_safe_redirect;
use function wp_create_nonce;
use function esc_html__;
use function esc_html;
use function esc_attr;
use function selected;
use function submit_button;
use function plugin_dir_path;


use BasisRedirects\Admin\Admin;
use BasisRedirects\Admin\RedirectsTable;
use BasisRedirects\Model\RedirectRepository;

class RedirectsController {

	private RedirectRepository $repo;

	public function __construct() {
		$this->repo = new RedirectRepository();
	}

	public function register(): void {
		\add_action( 'admin_init', array( $this, 'handle_actions' ) );
		\add_action( 'admin_notices', array( $this, 'notices' ) );
		\add_action( 'wp_ajax_basis_redirects_toggle', array( $this, 'ajax_toggle' ) );
		\add_action( 'wp_ajax_basis_redirects_delete', array( $this, 'ajax_delete' ) );
		\add_action( 'wp_ajax_basis_redirects_update_field', array( $this, 'ajax_update_field' ) );
		\add_action( 'wp_ajax_basis_redirects_test', array( $this, 'ajax_test' ) );
	}

	public function handle_actions(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			return;
		}
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== Admin::MENU_SLUG ) {
			return;
		}

		$action = isset( $_GET['action'] ) ? \sanitize_key( \wp_unslash( $_GET['action'] ) ) : '';
		if ( $action === 'save' && ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' ) ) {
			\check_admin_referer( 'basis_redirects_save' );
			$this->save();
		}

		if ( $action === 'bulk' && ! empty( $_POST['action'] ) ) {
			\check_admin_referer( 'basis_redirects_list' );
			$this->bulk();
		}

		if ( $action === 'set_enabled' && isset( $_GET['id'], $_GET['enabled'] ) ) {
			$id      = (int) $_GET['id'];
			$enabled = (int) $_GET['enabled'] ? 1 : 0;
			if ( \wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ) : '', 'basis_toggle_' . $id ) ) {
				$this->repo->bulk_set_enabled( array( $id ), $enabled );
				\wp_safe_redirect(
					\add_query_arg(
						array(
							'page'     => Admin::MENU_SLUG,
							'toggled'  => 1,
							'_wpnonce' => \wp_create_nonce( 'basis_redirects_notice' ),
						),
						\admin_url( 'admin.php' )
					)
				);
				exit;
			}
		}

		if ( $action === 'delete' && isset( $_GET['id'] ) ) {
			$id = (int) $_GET['id'];
			if ( \wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ) : '', 'basis_delete_' . $id ) ) {
				$this->repo->delete( $id );
				\wp_safe_redirect(
					\add_query_arg(
						array(
							'page'     => Admin::MENU_SLUG,
							'deleted'  => 1,
							'_wpnonce' => \wp_create_nonce( 'basis_redirects_notice' ),
						),
						\admin_url( 'admin.php' )
					)
				);
				exit;
			}
		}
	}

	public function ajax_toggle(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		\check_ajax_referer( 'basis_redirects_ajax', 'nonce' );
		$id      = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$enabled = isset( $_POST['enabled'] ) ? (int) $_POST['enabled'] : 0;
		if ( $id <= 0 ) {
			\wp_send_json_error( array( 'message' => 'invalid id' ), 400 );
		}
		$ok = $this->repo->bulk_set_enabled( array( $id ), $enabled );
		if ( $ok >= 0 ) {
			\wp_send_json_success(
				array(
					'id'      => $id,
					'enabled' => $enabled,
				)
			);
		}
		\wp_send_json_error( array( 'message' => 'update failed' ), 500 );
	}

	public function ajax_delete(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		\check_ajax_referer( 'basis_redirects_ajax', 'nonce' );
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		if ( $id <= 0 ) {
			\wp_send_json_error( array( 'message' => 'invalid id' ), 400 );
		}
		$ok = $this->repo->delete( $id );
		if ( $ok ) {
			\wp_send_json_success( array( 'id' => $id ) );
		}
		\wp_send_json_error( array( 'message' => 'delete failed' ), 500 );
	}

	public function ajax_update_field(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		\check_ajax_referer( 'basis_redirects_ajax', 'nonce' );
		$id    = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$field = isset( $_POST['field'] ) ? \sanitize_key( $_POST['field'] ) : '';
		$value = isset( $_POST['value'] ) ? \sanitize_text_field( \wp_unslash( $_POST['value'] ) ) : null;
		if ( $id <= 0 || ! $field ) {
			\wp_send_json_error( array( 'message' => 'invalid input' ), 400 );
		}

		$allowed = array( 'status_code', 'priority', 'target', 'match_type' );
		if ( ! in_array( $field, $allowed, true ) ) {
			\wp_send_json_error( array( 'message' => 'forbidden field' ), 400 );
		}

		$data = array();
		// Basic validation
		if ( $field === 'status_code' ) {
			$v = (int) $value;
			if ( $v < 200 || $v > 399 ) {
				\wp_send_json_error( array( 'message' => \__( 'Status code must be between 200 and 399.', 'basis-redirects' ) ), 400 );
			}
			$data = array( 'status_code' => $v );
		} elseif ( $field === 'priority' ) {
			$v    = max( 0, (int) $value );
			$data = array( 'priority' => $v );
		} elseif ( $field === 'target' ) {
			$val = trim( (string) $value );
			if ( $val === '' ) {
				\wp_send_json_error( array( 'message' => \__( 'Target is required.', 'basis-redirects' ) ), 400 );
			}
			if ( strpos( $val, 'http://' ) === 0 || strpos( $val, 'https://' ) === 0 ) {
				$data = array( 'target' => \esc_url_raw( $val ) );
			} else {
				$data = array( 'target' => '/' . ltrim( \sanitize_text_field( $val ), '/' ) );
			}
		} elseif ( $field === 'match_type' ) {
			$allowed_types = array( 'exact', 'wildcard', 'regex', 'meta' );
			$mt            = in_array( $value, $allowed_types, true ) ? (string) $value : '';
			if ( $mt === '' ) {
				\wp_send_json_error( array( 'message' => \__( 'Invalid match type.', 'basis-redirects' ) ), 400 );
			}
			$data = array( 'match_type' => $mt );
		}

		$ok = $this->repo->update_fields( $id, $data );
		if ( $ok ) {
			\wp_send_json_success(
				array(
					'id'    => $id,
					'field' => $field,
					'value' => array_values( $data )[0],
				)
			);
		}
		\wp_send_json_error( array( 'message' => \__( 'Update failed. Please try again.', 'basis-redirects' ) ), 500 );
	}

	public function ajax_test(): void {
		if ( ! \current_user_can( Admin::CAPABILITY ) ) {
			\wp_send_json_error( array( 'message' => \__( 'Forbidden', 'basis-redirects' ) ), 403 );
		}
		\check_ajax_referer( 'basis_redirects_ajax', 'nonce' );

		// Gather inputs like the form would submit
		$source        = isset( $_POST['source'] ) ? '/' . ltrim( \sanitize_text_field( \wp_unslash( $_POST['source'] ) ), '/' ) : '';
		$target_in     = isset( $_POST['target'] ) ? \sanitize_text_field( \wp_unslash( $_POST['target'] ) ) : '';
		$target        = ( $target_in !== '' && ( strpos( $target_in, 'http://' ) === 0 || strpos( $target_in, 'https://' ) === 0 ) ) ? \esc_url_raw( $target_in ) : $target_in;
		$match_type    = isset( $_POST['match_type'] ) ? \sanitize_text_field( \wp_unslash( $_POST['match_type'] ) ) : 'exact';
		$regex_pattern = isset( $_POST['regex_pattern'] ) ? \sanitize_text_field( \wp_unslash( $_POST['regex_pattern'] ) ) : '';
		$status_code   = isset( $_POST['status_code'] ) ? (int) $_POST['status_code'] : 301;

		if ( $source === '' || $source[0] !== '/' ) {
			\wp_send_json_error( array( 'message' => \__( 'Source must start with /.', 'basis-redirects' ) ), 400 );
		}
		if ( $target === '' ) {
			\wp_send_json_error( array( 'message' => \__( 'Target is required.', 'basis-redirects' ) ), 400 );
		}
		if ( $match_type === 'regex' ) {
			$ok = ( false !== \filter_var( '', \FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $regex_pattern ) ) ) );
			if ( ! $ok ) {
				\wp_send_json_error( array( 'message' => \__( 'Invalid regex pattern.', 'basis-redirects' ) ), 400 );
			}
		}
		if ( $status_code < 200 || $status_code > 399 ) {
			\wp_send_json_error( array( 'message' => \__( 'Status code must be between 200 and 399.', 'basis-redirects' ) ), 400 );
		}

		// Optional sample incoming path for match simulation
		$sample   = isset( $_POST['sample_path'] ) ? '/' . ltrim( \sanitize_text_field( \wp_unslash( $_POST['sample_path'] ) ), '/' ) : $source;
		$matched  = false;
		$captures = array();
		if ( $match_type === 'exact' ) {
			$matched = ( $sample === $source );
		} elseif ( $match_type === 'wildcard' ) {
			$quoted = preg_quote( $source, '/' );
			// Convert * into capture group
			$pattern = str_replace( array( '\\*', '/' ), array( '(.*)', '\\/' ), $quoted );
			$regex   = '/^' . $pattern . '$/i';
			$matched = (bool) preg_match( $regex, $sample, $m );
			if ( $matched && ! empty( $m ) ) {
				array_shift( $m ); // remove full match
				$captures = $m;
			}
		} elseif ( $match_type === 'regex' ) {
			$m       = array();
			$res     = preg_match( $regex_pattern, $sample, $m );
			$matched = ( $res === 1 );
			if ( $matched && ! empty( $m ) ) {
				array_shift( $m );
				$captures = $m;
			}
		} else {
			// meta: treat as exact for matching
			$matched = ( $sample === $source );
		}

		// Apply capture substitution into target if present ($1, $2, ...)
		$target_sub = $target;
		if ( $matched && ! empty( $captures ) ) {
			foreach ( $captures as $i => $cap ) {
				$target_sub = str_replace( '$' . ( $i + 1 ), $cap, $target_sub );
			}
		}

		$sim = array(
			'would_match'               => $matched,
			'sample_path'               => $sample,
			'source'                    => $source,
			'status_code'               => $status_code,
			'target_input'              => $target,
			'target_after_substitution' => $target_sub,
			'target_resolved'           => $this->resolve_target_preview( $target_sub ),
			'match_type'                => $match_type,
			'captures'                  => $captures,
		);
		\wp_send_json_success( $sim );
	}

	private function resolve_target_preview( string $target ): string {
		if ( strpos( $target, 'http://' ) !== 0 && strpos( $target, 'https://' ) !== 0 ) {
			$scheme = \is_ssl() ? 'https' : 'http';
			$host   = isset( $_SERVER['HTTP_HOST'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
			if ( ! empty( $target ) && $target[0] !== '/' ) {
				$target = '/' . $target; }
			return $scheme . '://' . $host . $target;
		}
		return \esc_url_raw( $target );
	}

	public function notices(): void {
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== Admin::MENU_SLUG ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_notice' ) ) {
			return;
		}
		if ( ! empty( $_GET['created'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . \esc_html__( 'Redirect created.', 'basis-redirects' ) . '</p></div>';
		}
		if ( ! empty( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . \esc_html__( 'Redirect updated.', 'basis-redirects' ) . '</p></div>';
		}
	}

	private function validate( array $in ): array {
		$errors = array();
		$data   = array();

		$data['id']     = isset( $in['id'] ) ? (int) $in['id'] : 0;
		$data['source'] = isset( $in['source'] ) ? '/' . ltrim( \sanitize_text_field( \wp_unslash( $in['source'] ) ), '/' ) : '';
		if ( $data['source'] === '' || $data['source'][0] !== '/' ) {
			$errors[] = \__( 'Source path must start with "/".', 'basis-redirects' );
		}

		$target = isset( $in['target'] ) ? trim( \wp_unslash( $in['target'] ) ) : '';
		if ( $target === '' ) {
			$errors[] = \__( 'Target is required.', 'basis-redirects' );
		} elseif ( strpos( $target, 'http://' ) === 0 || strpos( $target, 'https://' ) === 0 ) {
				$data['target'] = \esc_url_raw( $target );
		} else {
			$data['target'] = '/' . ltrim( \sanitize_text_field( $target ), '/' );
		}

		$allowed_types      = array( 'exact', 'wildcard', 'regex', 'meta' );
		$data['match_type'] = in_array( $in['match_type'] ?? 'exact', $allowed_types, true ) ? $in['match_type'] : 'exact';

		$data['regex_pattern'] = null;
		if ( $data['match_type'] === 'regex' ) {
			$pattern = \wp_unslash( $in['regex_pattern'] ?? '' );
			if ( $pattern === '' ) {
				$errors[] = \__( 'Regex pattern is required for regex match type.', 'basis-redirects' );
			} else {
				// basic validation without emitting warnings
				$ok = ( false !== \filter_var( '', \FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $pattern ) ) ) );
				if ( ! $ok ) {
					$errors[] = \__( 'Invalid regex pattern.', 'basis-redirects' );
				} else {
					$data['regex_pattern'] = $pattern;
				}
			}
		}

		$status = isset( $in['status_code'] ) ? (int) $in['status_code'] : 301;
		if ( $status < 200 || $status > 399 ) {
			$errors[] = \__( 'Status code must be between 200 and 399.', 'basis-redirects' );
		}
		$data['status_code'] = $status;

		// Scheduling fields
		$start_at         = isset( $in['start_at'] ) ? trim( (string) \wp_unslash( $in['start_at'] ) ) : '';
		$end_at           = isset( $in['end_at'] ) ? trim( (string) \wp_unslash( $in['end_at'] ) ) : '';
		$data['start_at'] = $start_at ? gmdate( 'Y-m-d H:i:s', strtotime( $start_at ) ) : null;
		$data['end_at']   = $end_at ? gmdate( 'Y-m-d H:i:s', strtotime( $end_at ) ) : null;
		// If both set and end < start, add error
		if ( ! empty( $data['start_at'] ) && ! empty( $data['end_at'] ) && strtotime( $data['end_at'] ) < strtotime( $data['start_at'] ) ) {
			$errors[] = \__( 'End time must be after start time.', 'basis-redirects' );
		}
		$rec_days                = isset( $in['recurrence_days'] ) ? (array) $in['recurrence_days'] : array();
		$rec_days                = array_values( array_unique( array_map( 'strtolower', array_map( 'sanitize_text_field', $rec_days ) ) ) );
		$allowed_days            = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
		$rec_days                = array_values( array_intersect( $rec_days, $allowed_days ) );
		$data['recurrence_days'] = ! empty( $rec_days ) ? implode( ',', $rec_days ) : null;
		$rec_start               = isset( $in['recurrence_start'] ) ? trim( (string) \wp_unslash( $in['recurrence_start'] ) ) : '';
		$rec_end                 = isset( $in['recurrence_end'] ) ? trim( (string) \wp_unslash( $in['recurrence_end'] ) ) : '';
		// Basic HH:MM validation
		$data['recurrence_start'] = $rec_start && preg_match( '/^\d{2}:\d{2}(?::\d{2})?$/', $rec_start ) ? $rec_start : null;
		$data['recurrence_end']   = $rec_end && preg_match( '/^\d{2}:\d{2}(?::\d{2})?$/', $rec_end ) ? $rec_end : null;
		if ( ! empty( $data['recurrence_start'] ) && ! empty( $data['recurrence_end'] ) ) {
			if ( strtotime( '1970-01-01 ' . $data['recurrence_end'] ) < strtotime( '1970-01-01 ' . $data['recurrence_start'] ) ) {
				$errors[] = \__( 'Daily end time must be after start time.', 'basis-redirects' );
			}
		}

		// Conditions
		$cd                  = isset( $in['cond_device'] ) ? \sanitize_text_field( \wp_unslash( $in['cond_device'] ) ) : '';
		$cd                  = in_array( $cd, array( 'mobile', 'desktop' ), true ) ? $cd : '';
		$data['cond_device'] = $cd ?: null;

		$ua = isset( $in['cond_ua_regex'] ) ? (string) \wp_unslash( $in['cond_ua_regex'] ) : '';
		if ( $ua !== '' ) {
			$ok = ( false !== \filter_var( '', \FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $ua ) ) ) );
			if ( $ok ) {
				$data['cond_ua_regex'] = $ua;
			} else {
				$errors[] = \__( 'Invalid User Agent regex.', 'basis-redirects' );
			}
		} else {
			$data['cond_ua_regex'] = null;
		}

		$cc = isset( $in['cond_countries'] ) ? (string) \wp_unslash( $in['cond_countries'] ) : '';
		if ( $cc !== '' ) {
			$parts                  = array_filter( array_map( 'trim', explode( ',', strtoupper( $cc ) ) ) );
			$parts                  = array_values(
				array_filter(
					$parts,
					function ( $c ) {
						return preg_match( '/^[A-Z]{2}$/', $c ) === 1;
					}
				)
			);
			$data['cond_countries'] = ! empty( $parts ) ? implode( ',', $parts ) : null;
		} else {
			$data['cond_countries'] = null;
		}

		$data['priority'] = isset( $in['priority'] ) ? max( 0, (int) $in['priority'] ) : 10;
		$data['notes']    = isset( $in['notes'] ) ? \wp_kses_post( \wp_unslash( $in['notes'] ) ) : '';

		// Default to enabled by default when creating new and not explicitly set
		$data['enabled'] = array_key_exists( 'enabled', $in ) ? ( ! empty( $in['enabled'] ) ? 1 : 0 ) : 1;

		return array( $data, $errors );
	}

	private function save(): void {
		\check_admin_referer( 'basis_redirects_save' );
		$in              = array(
			'id'               => isset( $_POST['id'] ) ? (int) $_POST['id'] : 0,
			'source'           => isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '',
			'target'           => isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '',
			'match_type'       => isset( $_POST['match_type'] ) ? sanitize_text_field( wp_unslash( $_POST['match_type'] ) ) : 'exact',
			'regex_pattern'    => isset( $_POST['regex_pattern'] ) ? sanitize_text_field( wp_unslash( $_POST['regex_pattern'] ) ) : '',
			'status_code'      => isset( $_POST['status_code'] ) ? (int) $_POST['status_code'] : 301,
			'start_at'         => isset( $_POST['start_at'] ) ? sanitize_text_field( wp_unslash( $_POST['start_at'] ) ) : '',
			'end_at'           => isset( $_POST['end_at'] ) ? sanitize_text_field( wp_unslash( $_POST['end_at'] ) ) : '',
			'recurrence_days'  => isset( $_POST['recurrence_days'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['recurrence_days'] ) ) : array(),
			'recurrence_start' => isset( $_POST['recurrence_start'] ) ? sanitize_text_field( wp_unslash( $_POST['recurrence_start'] ) ) : '',
			'recurrence_end'   => isset( $_POST['recurrence_end'] ) ? sanitize_text_field( wp_unslash( $_POST['recurrence_end'] ) ) : '',
			'cond_device'      => isset( $_POST['cond_device'] ) ? sanitize_text_field( wp_unslash( $_POST['cond_device'] ) ) : '',
			'cond_ua_regex'    => isset( $_POST['cond_ua_regex'] ) ? sanitize_text_field( wp_unslash( $_POST['cond_ua_regex'] ) ) : '',
			'cond_countries'   => isset( $_POST['cond_countries'] ) ? sanitize_text_field( wp_unslash( $_POST['cond_countries'] ) ) : '',
			'priority'         => isset( $_POST['priority'] ) ? (int) $_POST['priority'] : 10,
			'notes'            => isset( $_POST['notes'] ) ? wp_kses_post( wp_unslash( $_POST['notes'] ) ) : '',
			'enabled'          => array_key_exists( 'enabled', $_POST ) ? sanitize_text_field( wp_unslash( $_POST['enabled'] ) ) : null,
		);
		[$data, $errors] = $this->validate( $in );
		if ( ! empty( $errors ) ) {
			$args = array(
				'page'   => Admin::MENU_SLUG,
				'action' => 'edit',
			);
			if ( ! empty( $data['id'] ) ) {
				$args['id'] = $data['id'];
			}
			$args['errors']   = rawurlencode( \wp_json_encode( $errors ) );
			$args['_wpnonce'] = \wp_create_nonce( 'basis_redirects_errors' );
			\wp_safe_redirect( \add_query_arg( $args, \admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( ! empty( $data['id'] ) ) {
			$this->repo->update( $data['id'], $data );
			$msg = 'updated=1';
		} else {
			$this->repo->insert( $data );
			$msg = 'created=1';
		}

		\wp_safe_redirect(
			\add_query_arg(
				array(
					'page' => Admin::MENU_SLUG,
					$msg   => 1,
				),
				\admin_url( 'admin.php' )
			)
		);
		exit;
	}

	private function bulk(): void {
		\check_admin_referer( 'basis_redirects_list' );
		$ids    = isset( $_POST['ids'] ) ? array_map( 'intval', (array) \wp_unslash( $_POST['ids'] ) ) : array();
		$action = isset( $_POST['action'] ) ? \sanitize_key( \wp_unslash( $_POST['action'] ) ) : '';
		if ( $action === 'bulk-enable' ) {
			$this->repo->bulk_set_enabled( $ids, 1 );
		} elseif ( $action === 'bulk-disable' ) {
			$this->repo->bulk_set_enabled( $ids, 0 );
		} elseif ( $action === 'bulk-delete' ) {
			$this->repo->bulk_delete( $ids );
		}
		\wp_safe_redirect( \add_query_arg( array( 'page' => Admin::MENU_SLUG ), \admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render(): void {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- View routing only, no side effects
		if ( $action === 'edit' ) {
			$this->render_form();
			return;
		}
		$this->render_list();
	}

	private function render_list(): void {
		$table = new RedirectsTable();
		$table->prepare_items();
		echo '<div class="wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Redirects', 'basis-redirects' ) . '</h1> ';
		$add_url = add_query_arg(
			array(
				'page'   => Admin::MENU_SLUG,
				'action' => 'edit',
			),
			admin_url( 'admin.php' )
		);
		echo '<a href="' . esc_url( $add_url ) . '" class="page-title-action">' . esc_html__( 'Add New', 'basis-redirects' ) . '</a>';
		echo '<hr class="wp-header-end" />';

		// Top toolbar with primary actions
		$import_url = add_query_arg( array( 'page' => 'basis-redirects-import-export' ), admin_url( 'admin.php' ) );
		$scan_url   = add_query_arg( array( 'page' => 'basis-redirects-link-scanner' ), admin_url( 'admin.php' ) );
		echo '<div class="basisr-toolbar"><span></span><div>';
		echo '<a class="button button-primary" href="' . esc_url( $add_url ) . '">' . esc_html__( 'Add New Redirect', 'basis-redirects' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $import_url ) . '">' . esc_html__( 'Import / Export', 'basis-redirects' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $scan_url ) . '">' . esc_html__( 'Link Scanner', 'basis-redirects' ) . '</a>';
		echo '</div></div>';

		echo '<div class="basisr-card">';
		echo '<form method="get" class="basisr-form basis-filters">';
		wp_nonce_field( 'basis_redirects_filters' );
		echo '<input type="hidden" name="page" value="' . esc_attr( Admin::MENU_SLUG ) . '" />';
		// Filters
		$filters_nonce_ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_filters' );
		$enabled          = ( $filters_nonce_ok && isset( $_GET['enabled'] ) ) ? sanitize_text_field( wp_unslash( $_GET['enabled'] ) ) : '';
		$match_type       = ( $filters_nonce_ok && isset( $_GET['match_type'] ) ) ? sanitize_text_field( wp_unslash( $_GET['match_type'] ) ) : '';
		$status_code      = ( $filters_nonce_ok && isset( $_GET['status_code'] ) ) ? sanitize_text_field( wp_unslash( $_GET['status_code'] ) ) : '';
		echo '<label class="basisr-label">' . esc_html__( 'Enabled', 'basis-redirects' ) . ' ';
		echo '<select name="enabled">';
		echo '<option value="">' . esc_html__( 'All', 'basis-redirects' ) . '</option>';
		echo '<option value="1"' . selected( $enabled, '1', false ) . '>' . esc_html__( 'Yes', 'basis-redirects' ) . '</option>';
		echo '<option value="0"' . selected( $enabled, '0', false ) . '>' . esc_html__( 'No', 'basis-redirects' ) . '</option>';
		echo '</select></label> ';
		echo '<label class="basisr-label">' . esc_html__( 'Type', 'basis-redirects' ) . ' ';
		echo '<select name="match_type">';
		foreach ( array(
			''         => __( 'All', 'basis-redirects' ),
			'exact'    => __( 'Exact', 'basis-redirects' ),
			'wildcard' => __( 'Wildcard', 'basis-redirects' ),
			'regex'    => __( 'Regex', 'basis-redirects' ),
			'meta'     => __( 'Meta', 'basis-redirects' ),
		) as $val => $label ) {
			echo '<option value="' . esc_attr( $val ) . '"' . selected( $match_type, $val, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label class="basisr-label">' . esc_html__( 'Status Code', 'basis-redirects' ) . ' ';
		echo '<select name="status_code">';
		echo '<option value="">' . esc_html__( 'All', 'basis-redirects' ) . '</option>';
		foreach ( array( 301, 302, 307, 308 ) as $sc ) {
			echo '<option value="' . esc_attr( (string) $sc ) . '"' . selected( $status_code, (string) $sc, false ) . '>' . esc_html( (string) $sc ) . '</option>';
		}
		echo '</select></label> ';
		// Scheduling filters
		$start = ( $filters_nonce_ok && isset( $_GET['active_from'] ) ) ? sanitize_text_field( wp_unslash( $_GET['active_from'] ) ) : '';
		$end   = ( $filters_nonce_ok && isset( $_GET['active_to'] ) ) ? sanitize_text_field( wp_unslash( $_GET['active_to'] ) ) : '';
		echo '<label class="basisr-label">' . esc_html__( 'Active From', 'basis-redirects' ) . ' <input type="date" name="active_from" value="' . esc_attr( $start ) . '" /></label> ';
		echo '<label class="basisr-label">' . esc_html__( 'Active To', 'basis-redirects' ) . ' <input type="date" name="active_to" value="' . esc_attr( $end ) . '" /></label> ';

		submit_button( esc_html__( 'Filter', 'basis-redirects' ), 'secondary', '', false );
		$table->search_box( __( 'Search redirects', 'basis-redirects' ), 'basis-redirects' );
		echo '</form>';

		// Active filter chips
		$s = ( $filters_nonce_ok && isset( $_GET['s'] ) ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$base_args = array( 'page' => Admin::MENU_SLUG, '_wpnonce' => wp_create_nonce( 'basis_redirects_filters' ) );
		$chips    = array();
		if ( $enabled !== '' ) {
			$args = $base_args;
			if ( $match_type !== '' ) { $args['match_type'] = $match_type; }
			if ( $status_code !== '' ) { $args['status_code'] = $status_code; }
			if ( $start !== '' ) { $args['active_from'] = $start; }
			if ( $end !== '' ) { $args['active_to'] = $end; }
			if ( $s !== '' ) { $args['s'] = $s; }
			$label = ( $enabled === '1' ) ? __( 'Enabled: Yes', 'basis-redirects' ) : __( 'Enabled: No', 'basis-redirects' );
			$chips[] = array( 'label' => $label, 'url' => add_query_arg( $args, admin_url( 'admin.php' ) ) );
		}
		if ( $match_type !== '' ) {
			$args = $base_args;
			if ( $enabled !== '' ) { $args['enabled'] = $enabled; }
			if ( $status_code !== '' ) { $args['status_code'] = $status_code; }
			if ( $start !== '' ) { $args['active_from'] = $start; }
			if ( $end !== '' ) { $args['active_to'] = $end; }
			if ( $s !== '' ) { $args['s'] = $s; }
			$label = __( 'Type', 'basis-redirects' ) . ': ' . ucfirst( $match_type );
			$chips[] = array( 'label' => $label, 'url' => add_query_arg( $args, admin_url( 'admin.php' ) ) );
		}
		if ( $status_code !== '' ) {
			$args = $base_args;
			if ( $enabled !== '' ) { $args['enabled'] = $enabled; }
			if ( $match_type !== '' ) { $args['match_type'] = $match_type; }
			if ( $start !== '' ) { $args['active_from'] = $start; }
			if ( $end !== '' ) { $args['active_to'] = $end; }
			if ( $s !== '' ) { $args['s'] = $s; }
			$label = __( 'Status', 'basis-redirects' ) . ': ' . $status_code;
			$chips[] = array( 'label' => $label, 'url' => add_query_arg( $args, admin_url( 'admin.php' ) ) );
		}
		if ( $start !== '' ) {
			$args = $base_args;
			if ( $enabled !== '' ) { $args['enabled'] = $enabled; }
			if ( $match_type !== '' ) { $args['match_type'] = $match_type; }
			if ( $status_code !== '' ) { $args['status_code'] = $status_code; }
			if ( $end !== '' ) { $args['active_to'] = $end; }
			if ( $s !== '' ) { $args['s'] = $s; }
			$label = __( 'From', 'basis-redirects' ) . ': ' . $start;
			$chips[] = array( 'label' => $label, 'url' => add_query_arg( $args, admin_url( 'admin.php' ) ) );
		}
		if ( $end !== '' ) {
			$args = $base_args;
			if ( $enabled !== '' ) { $args['enabled'] = $enabled; }
			if ( $match_type !== '' ) { $args['match_type'] = $match_type; }
			if ( $status_code !== '' ) { $args['status_code'] = $status_code; }
			if ( $start !== '' ) { $args['active_from'] = $start; }
			if ( $s !== '' ) { $args['s'] = $s; }
			$label = __( 'To', 'basis-redirects' ) . ': ' . $end;
			$chips[] = array( 'label' => $label, 'url' => add_query_arg( $args, admin_url( 'admin.php' ) ) );
		}
		if ( $s !== '' ) {
			$args = $base_args;
			if ( $enabled !== '' ) { $args['enabled'] = $enabled; }
			if ( $match_type !== '' ) { $args['match_type'] = $match_type; }
			if ( $status_code !== '' ) { $args['status_code'] = $status_code; }
			if ( $start !== '' ) { $args['active_from'] = $start; }
			if ( $end !== '' ) { $args['active_to'] = $end; }
			$label = __( 'Search', 'basis-redirects' ) . ': ' . $s;
			$chips[] = array( 'label' => $label, 'url' => add_query_arg( $args, admin_url( 'admin.php' ) ) );
		}
		if ( ! empty( $chips ) ) {
			echo '<div class="basisr-chips">';
			foreach ( $chips as $chip ) {
				echo '<a class="basisr-chip" href="' . esc_url( $chip['url'] ) . '"><span>' . esc_html( (string) $chip['label'] ) . '</span><span class="basisr-chip__x" aria-hidden="true">&times;</span></a> ';
			}
			echo '</div>';
		}
		echo '</div>';

		$total = (int) $table->get_pagination_arg( 'total_items' );
		$has_filters = ( $enabled !== '' || $match_type !== '' || $status_code !== '' || $start !== '' || $end !== '' || $s !== '' );
		if ( $total === 0 ) {
			echo '<div class="basisr-card">';
			if ( $has_filters ) {
				echo '<h2 class="basisr-card__title">' . esc_html__( 'No results', 'basis-redirects' ) . '</h2>';
				echo '<p class="basisr-card__subtitle">' . esc_html__( 'No redirects match your filters.', 'basis-redirects' ) . '</p>';
				$clear_url = add_query_arg( array( 'page' => Admin::MENU_SLUG, '_wpnonce' => wp_create_nonce( 'basis_redirects_filters' ) ), admin_url( 'admin.php' ) );
				echo '<div class="basisr-toolbar"><span></span><div>';
				echo '<a class="button" href="' . esc_url( $clear_url ) . '">' . esc_html__( 'Clear filters', 'basis-redirects' ) . '</a> ';
				echo '<a class="button button-primary" href="' . esc_url( $add_url ) . '">' . esc_html__( 'Add New Redirect', 'basis-redirects' ) . '</a>';
				echo '</div></div>';
			} else {
				echo '<h2 class="basisr-card__title">' . esc_html__( 'Create your first redirect', 'basis-redirects' ) . '</h2>';
				echo '<p class="basisr-card__subtitle">' . esc_html__( 'Start by adding a redirect or import from CSV. You can also scan your site for broken links.', 'basis-redirects' ) . '</p>';
				echo '<div class="basisr-toolbar"><span></span><div>';
				echo '<a class="button button-primary" href="' . esc_url( $add_url ) . '">' . esc_html__( 'Add New Redirect', 'basis-redirects' ) . '</a> ';
				echo '<a class="button" href="' . esc_url( $import_url ) . '">' . esc_html__( 'Import CSV', 'basis-redirects' ) . '</a> ';
				echo '<a class="button" href="' . esc_url( $scan_url ) . '">' . esc_html__( 'Start Link Scan', 'basis-redirects' ) . '</a>';
				echo '</div></div>';
			}
			echo '</div>';
		} else {
			echo '<div class="basisr-card basisr-table-wrap">';
			echo '<form method="post">';
			wp_nonce_field( 'basis_redirects_list' );
			$table->display();
			echo '</form>';
			echo '</div>';
		}
		echo '</div>';
	}

	private function render_form(): void {
		$id   = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$item = $id ? $this->repo->get_by_id( $id ) : null;

		// Prefill from GET for creating from Link Scanner
		if ( ! $item ) {
			$prefill                = array();
			$prefill['source']      = isset( $_GET['prefill_source'] ) ? '/' . ltrim( sanitize_text_field( wp_unslash( $_GET['prefill_source'] ) ), '/' ) : '';
			$prefill['status_code'] = isset( $_GET['prefill_status'] ) ? (int) $_GET['prefill_status'] : 301;
			$prefill['match_type']  = isset( $_GET['prefill_match'] ) ? sanitize_text_field( wp_unslash( $_GET['prefill_match'] ) ) : 'exact';
			$prefill['target']      = isset( $_GET['prefill_target'] ) ? sanitize_text_field( wp_unslash( $_GET['prefill_target'] ) ) : '';
			// Only set non-empty defaults
			$item = array_filter( $prefill, static fn( $v ) => $v !== '' && $v !== null );
		}

		$errors = array();
		if ( ! empty( $_GET['errors'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_errors' ) ) {
			$enc     = (string) wp_unslash( $_GET['errors'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- URL-encoded JSON from our own redirect; verified by nonce; elements sanitized after decoding
			$enc     = substr( $enc, 0, 4000 ); // defensive limit
			$raw     = rawurldecode( $enc );
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				$decoded = array_slice( $decoded, 0, 20 );
				$errors  = array_map(
					function ( $e ) {
						return \sanitize_text_field( \wp_strip_all_tags( (string) $e ) );
					},
					$decoded
				);
			}
		}

		include plugin_dir_path( BASIS_REDIRECTS_FILE ) . 'views/admin/redirects-form.php';
	}
}
