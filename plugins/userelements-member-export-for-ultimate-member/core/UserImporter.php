<?php
/**
 * Free CSV user importer — create / upsert only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UMEF_UserImporter {

	const MAX_ROWS = 500;

	/** @var UMEF_FieldMapper */
	private $mapper;

	/** @var array<string, string> */
	private $column_map;

	/** @var string */
	private $mode;

	/** @var string */
	private $match_key;

	/** @var bool */
	private $skip_blank_updates;

	/** @var bool */
	private $dry_run;

	/** @var array<string, int> */
	private $seen_keys = [];

	/** @var array<string, int> */
	private $stats = [
		'created' => 0,
		'updated' => 0,
		'skipped' => 0,
	];

	/** @var array<int, array{row: int, message: string}> */
	private $errors = [];

	/** @var array<int, array{row: int, action: string, message: string}> */
	private $log = [];

	/**
	 * @param array $config {
	 *     @type string               $mode
	 *     @type string               $match_key
	 *     @type array<string,string> $column_map
	 *     @type bool                 $skip_blank_updates
	 * }
	 * @param bool $dry_run
	 */
	public function __construct( array $config, $dry_run = false ) {
		$this->mapper             = new UMEF_FieldMapper();
		$this->column_map         = is_array( $config['column_map'] ?? null ) ? $config['column_map'] : [];
		$this->mode               = $this->sanitize_mode( $config['mode'] ?? 'upsert' );
		$this->match_key          = $this->sanitize_match_key( $config['match_key'] ?? 'user_email' );
		$this->skip_blank_updates = ! isset( $config['skip_blank_updates'] ) || ! empty( $config['skip_blank_updates'] );
		$this->dry_run            = (bool) $dry_run;
	}

	/**
	 * @param string               $file_path
	 * @param array{max_rows?:int} $options
	 * @return array<string, mixed>
	 */
	public function import_file( $file_path, $options = [] ) {
		if ( ! is_array( $options ) ) {
			$options = [];
		}

		$max_rows = (int) ( $options['max_rows'] ?? 0 );
		if ( $max_rows <= 0 ) {
			$max_rows = self::MAX_ROWS;
		}
		$max_rows = min( $max_rows, self::MAX_ROWS );

		$empty = [
			'ok'         => false,
			'created'    => 0,
			'updated'    => 0,
			'skipped'    => 0,
			'errors'     => [],
			'log'        => [],
			'total_rows' => 0,
			'stats'      => $this->stats,
		];

		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			$empty['errors'][] = [ 'row' => 0, 'message' => __( 'Import file is not readable.', 'userelements-member-export-for-ultimate-member' ) ];
			return $empty;
		}

		$handle = fopen( $file_path, 'r' );
		if ( ! $handle ) {
			$empty['errors'][] = [ 'row' => 0, 'message' => __( 'Could not open import file.', 'userelements-member-export-for-ultimate-member' ) ];
			return $empty;
		}

		$reader  = new UMEF_CsvReader( $handle, ',', "\xEF\xBB\xBF" );
		$headers = $reader->get_row();
		if ( ! is_array( $headers ) || empty( $headers ) ) {
			fclose( $handle );
			$empty['errors'][] = [ 'row' => 0, 'message' => __( 'CSV file has no header row.', 'userelements-member-export-for-ultimate-member' ) ];
			return $empty;
		}

		$headers    = array_map( [ $this, 'normalize_header' ], $headers );
		$row_number = 1;
		$total_rows = 0;

		while ( ( $row = $reader->get_row() ) !== null ) {
			$row_number++;
			if ( self::is_empty_row( $row ) ) {
				continue;
			}

			$total_rows++;
			$this->process_row( $headers, $row, $row_number );

			if ( $total_rows >= $max_rows ) {
				break;
			}
		}

		fclose( $handle );

		return [
			'ok'         => true,
			'created'    => $this->stats['created'],
			'updated'    => $this->stats['updated'],
			'skipped'    => $this->stats['skipped'],
			'errors'     => $this->errors,
			'log'        => $this->log,
			'total_rows' => $total_rows,
			'stats'      => $this->stats,
		];
	}

	/**
	 * @param array<int, string> $headers
	 * @param array<int, string> $row
	 * @param int                $row_number
	 */
	private function process_row( array $headers, array $row, $row_number ) {
		$mapped = $this->map_row( $headers, $row );

		if ( empty( $mapped['userdata'] ) && empty( $mapped['usermeta'] ) ) {
			$this->stats['skipped']++;
			$this->log[] = [
				'row'     => $row_number,
				'action'  => 'skipped',
				'message' => __( 'No mapped user data in row.', 'userelements-member-export-for-ultimate-member' ),
			];
			return;
		}

		$unique_key = $this->get_unique_key( $mapped );
		if ( $unique_key !== '' && isset( $this->seen_keys[ $unique_key ] ) ) {
			$this->stats['skipped']++;
			$this->log[] = [
				'row'     => $row_number,
				'action'  => 'skipped',
				'message' => sprintf(
					/* translators: %d: earlier row number */
					__( 'Duplicate match key in file (first seen on row %d).', 'userelements-member-export-for-ultimate-member' ),
					(int) $this->seen_keys[ $unique_key ]
				),
			];
			return;
		}
		if ( $unique_key !== '' ) {
			$this->seen_keys[ $unique_key ] = $row_number;
		}

		$existing_user = $this->find_existing_user( $mapped );
		$is_update     = ( $existing_user instanceof WP_User );

		if ( $is_update && $this->mode === 'create' ) {
			$this->stats['skipped']++;
			$this->log[] = [
				'row'     => $row_number,
				'action'  => 'skipped',
				'message' => __( 'User already exists (create-only mode).', 'userelements-member-export-for-ultimate-member' ),
			];
			return;
		}

		if ( ! $is_update ) {
			if ( ! current_user_can( 'create_users' ) ) {
				$this->record_error( $row_number, __( 'You do not have permission to create users.', 'userelements-member-export-for-ultimate-member' ) );
				return;
			}
			$this->create_user( $mapped, $row_number );
			return;
		}

		if ( ! current_user_can( 'edit_users' ) ) {
			$this->record_error( $row_number, __( 'You do not have permission to edit users.', 'userelements-member-export-for-ultimate-member' ) );
			return;
		}
		$this->update_user( $existing_user, $mapped, $row_number );
	}

	/**
	 * @param array<int, string> $headers
	 * @param array<int, string> $row
	 * @return array{userdata: array<string, mixed>, usermeta: array<string, mixed>, roles: string[]}
	 */
	private function map_row( array $headers, array $row ) {
		$userdata_fields = array_flip( UMEF_FieldMapper::get_userdata_field_keys() );
		$userdata        = [];
		$usermeta        = [];
		$roles           = [];

		foreach ( $headers as $index => $header ) {
			if ( $header === '' || ! isset( $this->column_map[ $header ] ) ) {
				continue;
			}
			$field_key = $this->column_map[ $header ];
			if ( $field_key === '' || $field_key === '_ignore' ) {
				continue;
			}

			$raw_value = isset( $row[ $index ] ) ? trim( (string) $row[ $index ] ) : '';

			if ( $field_key === 'email' ) {
				$field_key = 'user_email';
			}
			if ( $field_key === 'id' ) {
				$field_key = 'ID';
			}
			if ( $field_key === '_um_account_status' || $field_key === 'um_account_status' ) {
				$field_key = 'account_status';
			}
			if ( $field_key === 'role' ) {
				$roles = $this->parse_roles( $raw_value );
				continue;
			}
			if ( isset( $userdata_fields[ $field_key ] ) ) {
				$userdata[ $field_key ] = $this->sanitize_userdata_value( $field_key, $raw_value );
				continue;
			}

			$usermeta[ $field_key ] = $this->mapper->denormalize( $field_key, $raw_value );
		}

		return [
			'userdata' => $userdata,
			'usermeta' => $usermeta,
			'roles'    => $roles,
		];
	}

	/**
	 * @param array{userdata: array<string, mixed>, usermeta: array<string, mixed>, roles: string[]} $mapped
	 * @return WP_User|null
	 */
	private function find_existing_user( array $mapped ) {
		$userdata = $mapped['userdata'];

		if ( $this->match_key === 'user_login' && ! empty( $userdata['user_login'] ) ) {
			$user = get_user_by( 'login', (string) $userdata['user_login'] );
			return $user ? $user : null;
		}

		if ( ! empty( $userdata['user_email'] ) ) {
			$user = get_user_by( 'email', (string) $userdata['user_email'] );
			return $user ? $user : null;
		}

		if ( ! empty( $userdata['user_login'] ) ) {
			$user = get_user_by( 'login', (string) $userdata['user_login'] );
			return $user ? $user : null;
		}

		return null;
	}

	/**
	 * @param array{userdata: array<string, mixed>, usermeta: array<string, mixed>, roles: string[]} $mapped
	 * @param int                                                                                  $row_number
	 */
	private function create_user( array $mapped, $row_number ) {
		$userdata = $mapped['userdata'];

		if ( empty( $userdata['user_login'] ) && ! empty( $userdata['user_email'] ) ) {
			$userdata['user_login'] = sanitize_user( current( explode( '@', $userdata['user_email'] ) ), true );
		}

		if ( empty( $userdata['user_login'] ) ) {
			$this->record_error( $row_number, __( 'Username is required to create a user.', 'userelements-member-export-for-ultimate-member' ) );
			return;
		}

		if ( empty( $userdata['user_email'] ) || ! is_email( $userdata['user_email'] ) ) {
			$this->record_error( $row_number, __( 'A valid email address is required.', 'userelements-member-export-for-ultimate-member' ) );
			return;
		}

		if ( email_exists( $userdata['user_email'] ) ) {
			$this->record_error( $row_number, __( 'Email address already exists.', 'userelements-member-export-for-ultimate-member' ) );
			return;
		}

		if ( username_exists( $userdata['user_login'] ) ) {
			$this->record_error( $row_number, __( 'Username already exists.', 'userelements-member-export-for-ultimate-member' ) );
			return;
		}

		if ( empty( $userdata['user_pass'] ) ) {
			$userdata['user_pass'] = wp_generate_password( 12, true, false );
		}

		$roles = $mapped['roles'];
		if ( ! empty( $roles ) ) {
			$userdata['role'] = $roles[0];
		} elseif ( empty( $userdata['role'] ) ) {
			$userdata['role'] = get_option( 'default_role', 'subscriber' );
		}

		if ( ! empty( $roles ) && ! $this->validate_roles( $roles, $row_number ) ) {
			return;
		}

		if ( $this->dry_run ) {
			$this->stats['created']++;
			$this->log[] = [
				'row'     => $row_number,
				'action'  => 'create',
				'message' => sprintf(
					/* translators: %s: user login */
					__( 'Would create user %s.', 'userelements-member-export-for-ultimate-member' ),
					$userdata['user_login']
				),
			];
			return;
		}

		$user_id = wp_insert_user( $userdata );
		if ( is_wp_error( $user_id ) ) {
			$this->record_error( $row_number, $user_id->get_error_message() );
			return;
		}

		$this->save_user_meta( (int) $user_id, $mapped['usermeta'], false );
		$this->apply_roles( (int) $user_id, $roles, true );
		$this->finalize_um_user( (int) $user_id, true, $mapped );

		$this->stats['created']++;
		$this->log[] = [
			'row'     => $row_number,
			'action'  => 'created',
			'message' => sprintf(
				/* translators: 1: user login, 2: user ID */
				__( 'Created user %1$s (ID %2$d).', 'userelements-member-export-for-ultimate-member' ),
				$userdata['user_login'],
				$user_id
			),
		];
	}

	/**
	 * @param WP_User                                                                              $user
	 * @param array{userdata: array<string, mixed>, usermeta: array<string, mixed>, roles: string[]} $mapped
	 * @param int                                                                                  $row_number
	 */
	private function update_user( WP_User $user, array $mapped, $row_number ) {
		$userdata         = $this->filter_update_fields( $mapped['userdata'] );
		$mapped['usermeta'] = $this->filter_update_fields( $mapped['usermeta'] );
		$userdata['ID']   = $user->ID;

		unset( $userdata['user_pass'] );
		if (
			isset( $mapped['userdata']['user_pass'] )
			&& $mapped['userdata']['user_pass'] !== ''
			&& $this->should_update_field( $mapped['userdata']['user_pass'] )
		) {
			$userdata['user_pass'] = $mapped['userdata']['user_pass'];
		}

		if ( isset( $userdata['user_email'] ) && $userdata['user_email'] !== '' ) {
			$existing_email = email_exists( $userdata['user_email'] );
			if ( $existing_email && (int) $existing_email !== (int) $user->ID ) {
				$this->record_error( $row_number, __( 'Email address belongs to another user.', 'userelements-member-export-for-ultimate-member' ) );
				return;
			}
		}

		$roles = $mapped['roles'];
		if ( ! empty( $roles ) && ! $this->validate_roles( $roles, $row_number ) ) {
			return;
		}

		unset( $userdata['user_login'] );

		if ( $this->dry_run ) {
			$this->stats['updated']++;
			$this->log[] = [
				'row'     => $row_number,
				'action'  => 'update',
				'message' => sprintf(
					/* translators: %s: user login */
					__( 'Would update user %s.', 'userelements-member-export-for-ultimate-member' ),
					$user->user_login
				),
			];
			return;
		}

		$result = wp_update_user( $userdata );
		if ( is_wp_error( $result ) ) {
			$this->record_error( $row_number, $result->get_error_message() );
			return;
		}

		$this->save_user_meta( (int) $user->ID, $mapped['usermeta'], true );

		if ( ! empty( $roles ) ) {
			$this->apply_roles( (int) $user->ID, $roles, true );
		}

		$this->finalize_um_user( (int) $user->ID, false, $mapped );

		$this->stats['updated']++;
		$this->log[] = [
			'row'     => $row_number,
			'action'  => 'updated',
			'message' => sprintf(
				/* translators: 1: user login, 2: user ID */
				__( 'Updated user %1$s (ID %2$d).', 'userelements-member-export-for-ultimate-member' ),
				$user->user_login,
				$user->ID
			),
		];
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed>
	 */
	private function filter_update_fields( array $fields ) {
		$filtered = [];
		foreach ( $fields as $field_key => $value ) {
			if ( $field_key === 'ID' ) {
				$filtered[ $field_key ] = $value;
				continue;
			}
			if ( $this->should_update_field( $value ) ) {
				$filtered[ $field_key ] = $value;
			}
		}
		return $filtered;
	}

	/**
	 * @param mixed $value
	 * @return bool
	 */
	private function should_update_field( $value ) {
		if ( ! $this->skip_blank_updates ) {
			return true;
		}
		return ! ( $value === '' || $value === null || ( is_array( $value ) && empty( $value ) ) );
	}

	/**
	 * @param int                  $user_id
	 * @param array<string, mixed> $usermeta
	 * @param bool                 $is_update
	 */
	private function save_user_meta( $user_id, array $usermeta, $is_update ) {
		$account_status = null;
		$profile_meta   = [];

		foreach ( $usermeta as $meta_key => $meta_value ) {
			if ( $is_update && ! $this->should_update_field( $meta_value ) ) {
				continue;
			}

			$meta_key = (string) $meta_key;
			if ( $meta_key === '_um_account_status' || $meta_key === 'um_account_status' ) {
				$meta_key = 'account_status';
			}

			if ( $meta_key === 'account_status' ) {
				$account_status = $this->sanitize_account_status( $meta_value );
				continue;
			}

			$profile_meta[ $meta_key ] = $meta_value;
			update_user_meta( $user_id, $meta_key, $meta_value );
		}

		if ( $account_status !== null ) {
			$this->set_um_account_status( $user_id, $account_status );
		}

		if ( ! empty( $profile_meta ) ) {
			$submitted = get_user_meta( $user_id, 'submitted', true );
			if ( ! is_array( $submitted ) ) {
				$submitted = [];
			}
			$submitted = array_replace( $submitted, $profile_meta );
			unset( $submitted['user_pass'], $submitted['user_password'], $submitted['password'] );
			update_user_meta( $user_id, 'submitted', $submitted );
		}
	}

	/**
	 * @param int    $user_id
	 * @param string $status
	 */
	private function set_um_account_status( $user_id, $status ) {
		$status = $this->sanitize_account_status( $status );
		if ( function_exists( 'UM' ) && UM() && method_exists( UM()->common(), 'users' ) ) {
			UM()->common()->users()->set_status( (int) $user_id, $status );
			return;
		}
		update_user_meta( $user_id, 'account_status', $status );
	}

	/**
	 * @param int                                                                                  $user_id
	 * @param bool                                                                                 $is_create
	 * @param array{userdata: array<string, mixed>, usermeta: array<string, mixed>, roles: string[]} $mapped
	 */
	private function finalize_um_user( $user_id, $is_create, array $mapped ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}

		if ( $is_create ) {
			$has_status = false;
			foreach ( array_keys( $mapped['usermeta'] ) as $meta_key ) {
				if ( in_array( (string) $meta_key, [ 'account_status', '_um_account_status', 'um_account_status' ], true ) ) {
					$has_status = true;
					break;
				}
			}
			if ( ! $has_status ) {
				$this->set_um_account_status( $user_id, 'approved' );
			}
		}

		if ( function_exists( 'um_fetch_user' ) ) {
			um_fetch_user( $user_id );
		}

		if ( function_exists( 'UM' ) && UM() && method_exists( UM(), 'user' ) && is_object( UM()->user() ) ) {
			if ( method_exists( UM()->user(), 'generate_profile_slug' ) ) {
				UM()->user()->generate_profile_slug( $user_id );
			}
			if ( method_exists( UM()->user(), 'remove_cache' ) ) {
				UM()->user()->remove_cache( $user_id );
			}
		}

		if ( function_exists( 'UM' ) && UM() && method_exists( UM()->common(), 'users' ) && method_exists( UM()->common()->users(), 'remove_cache' ) ) {
			UM()->common()->users()->remove_cache( $user_id );
		}

		if ( function_exists( 'UM' ) && UM() && method_exists( UM(), 'uploader' ) && is_object( UM()->uploader() ) && method_exists( UM()->uploader(), 'get_upload_user_base_dir' ) ) {
			UM()->uploader()->get_upload_user_base_dir( $user_id, true );
		}
	}

	/**
	 * @param int      $user_id
	 * @param string[] $roles
	 * @param bool     $replace
	 */
	private function apply_roles( $user_id, array $roles, $replace = false ) {
		if ( empty( $roles ) ) {
			return;
		}

		$roles = array_map( [ $this, 'normalize_role_slug' ], $roles );
		$roles = array_values( array_filter( $roles ) );
		if ( empty( $roles ) ) {
			return;
		}

		$primary = $roles[0];
		$extra   = array_slice( $roles, 1 );

		if ( $replace && function_exists( 'UM' ) && UM() && method_exists( UM(), 'roles' ) && is_object( UM()->roles() ) && method_exists( UM()->roles(), 'set_role' ) ) {
			UM()->roles()->set_role( (int) $user_id, $primary );
		} else {
			$user = get_userdata( $user_id );
			if ( ! $user ) {
				return;
			}
			if ( $replace ) {
				$user->set_role( $primary );
			} else {
				$user->add_role( $primary );
			}
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		foreach ( $extra as $role ) {
			$user->add_role( $role );
		}
	}

	/**
	 * @param string $role
	 * @return string
	 */
	private function normalize_role_slug( $role ) {
		$role = sanitize_key( (string) $role );
		if ( $role === '' ) {
			return '';
		}

		$editable = get_editable_roles();
		if ( isset( $editable[ $role ] ) ) {
			return $role;
		}

		if ( strpos( $role, 'um_' ) !== 0 ) {
			$um_role = 'um_' . $role;
			if ( isset( $editable[ $um_role ] ) ) {
				return $um_role;
			}
		}

		return $role;
	}

	/**
	 * @param string[] $roles
	 * @param int      $row_number
	 * @return bool
	 */
	private function validate_roles( array $roles, $row_number ) {
		if ( ! current_user_can( 'promote_users' ) ) {
			$this->record_error( $row_number, __( 'You do not have permission to assign roles.', 'userelements-member-export-for-ultimate-member' ) );
			return false;
		}
		$allowed = get_editable_roles();
		foreach ( $roles as $role ) {
			$normalized = $this->normalize_role_slug( $role );
			if ( ! isset( $allowed[ $normalized ] ) ) {
				$this->record_error(
					$row_number,
					sprintf(
						/* translators: %s: role slug */
						__( 'Role "%s" cannot be assigned.', 'userelements-member-export-for-ultimate-member' ),
						$role
					)
				);
				return false;
			}
		}
		return true;
	}

	private function sanitize_userdata_value( $field_key, $value ) {
		switch ( $field_key ) {
			case 'user_email':
				return sanitize_email( $value );
			case 'user_url':
				return esc_url_raw( $value );
			case 'user_login':
			case 'user_nicename':
			case 'nickname':
				return sanitize_user( $value, true );
			case 'ID':
				return (int) $value;
			case 'user_registered':
				return sanitize_text_field( $value );
			case 'user_pass':
				return (string) $value;
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * @param mixed $value
	 * @return string
	 */
	private function sanitize_account_status( $value ) {
		$value = sanitize_key( (string) $value );

		$aliases = [
			'pending'   => 'awaiting_admin_review',
			'checkmail' => 'awaiting_email_confirmation',
		];
		if ( isset( $aliases[ $value ] ) ) {
			$value = $aliases[ $value ];
		}

		$allowed = [
			'approved',
			'awaiting_email_confirmation',
			'awaiting_admin_review',
			'rejected',
			'inactive',
		];

		if ( function_exists( 'UM' ) && UM() && method_exists( UM()->common(), 'users' ) && method_exists( UM()->common()->users(), 'statuses_list' ) ) {
			$list = UM()->common()->users()->statuses_list();
			if ( is_array( $list ) && ! empty( $list ) ) {
				$allowed = array_map( 'strval', array_keys( $list ) );
			}
		}

		if ( in_array( $value, $allowed, true ) ) {
			return $value;
		}
		return 'approved';
	}

	/**
	 * @return string[]
	 */
	private function parse_roles( $value ) {
		$parts = array_map( 'trim', explode( ',', strtolower( (string) $value ) ) );
		return array_values( array_filter( array_unique( $parts ) ) );
	}

	/**
	 * @param array<int, string> $row
	 * @return bool
	 */
	public static function is_empty_row( array $row ) {
		foreach ( $row as $cell ) {
			if ( trim( (string) $cell ) !== '' ) {
				return false;
			}
		}
		return true;
	}

	public function normalize_header( $header ) {
		return self::normalize_header_static( $header );
	}

	public static function normalize_header_static( $header ) {
		$header = trim( (string) $header );
		$header = preg_replace( '/[\s\-]+/', '_', $header );
		return strtolower( $header );
	}

	private function sanitize_mode( $mode ) {
		return in_array( $mode, [ 'create', 'upsert' ], true ) ? $mode : 'upsert';
	}

	private function sanitize_match_key( $match_key ) {
		if ( $match_key === 'email' ) {
			return 'user_email';
		}
		return in_array( $match_key, [ 'user_email', 'user_login' ], true ) ? $match_key : 'user_email';
	}

	/**
	 * @param array{userdata: array<string, mixed>, usermeta: array<string, mixed>, roles: string[]} $mapped
	 * @return string
	 */
	private function get_unique_key( array $mapped ) {
		$userdata = $mapped['userdata'];
		if ( $this->match_key === 'user_login' && ! empty( $userdata['user_login'] ) ) {
			return 'login:' . strtolower( (string) $userdata['user_login'] );
		}
		if ( ! empty( $userdata['user_email'] ) ) {
			return 'email:' . strtolower( trim( (string) $userdata['user_email'] ) );
		}
		if ( ! empty( $userdata['user_login'] ) ) {
			return 'login:' . strtolower( (string) $userdata['user_login'] );
		}
		return '';
	}

	private function record_error( $row_number, $message ) {
		$this->stats['skipped']++;
		$this->errors[] = [
			'row'     => (int) $row_number,
			'message' => (string) $message,
		];
	}

	/**
	 * @param string[] $headers
	 * @return array<string, string>
	 */
	public static function auto_map_columns( array $headers ) {
		$mapper     = new UMEF_FieldMapper();
		$importable = array_flip( $mapper->get_importable_columns() );
		$labels     = [];
		foreach ( $mapper->get_importable_columns() as $key ) {
			$label_key = self::normalize_header_static( $mapper->get_label( $key ) );
			if ( $label_key !== '' && ! isset( $labels[ $label_key ] ) ) {
				$labels[ $label_key ] = $key;
			}
		}

		$aliases = [
			'id'               => 'id',
			'user_id'          => 'id',
			'username'         => 'user_login',
			'login'            => 'user_login',
			'email'            => 'user_email',
			'password'         => 'user_pass',
			'pass'             => 'user_pass',
			'registered'       => 'user_registered',
			'account_status'   => 'account_status',
			'um_account_status'=> 'account_status',
			'_um_account_status' => 'account_status',
		];

		$map = [];
		foreach ( $headers as $header ) {
			if ( $header === '' ) {
				continue;
			}
			if ( isset( $importable[ $header ] ) ) {
				$map[ $header ] = $header;
				continue;
			}
			if ( isset( $aliases[ $header ] ) ) {
				$map[ $header ] = $aliases[ $header ];
				continue;
			}
			if ( isset( $labels[ $header ] ) ) {
				$map[ $header ] = $labels[ $header ];
				continue;
			}
			$map[ $header ] = '';
		}

		return apply_filters( 'umef_import_auto_column_map', $map, $headers );
	}

	/**
	 * @param string $file_path
	 * @param int    $limit
	 * @return array{headers: string[], raw_headers: string[], rows: array<int, array<int, string>>, sample_values: array<string, string>, total_rows: int}|WP_Error
	 */
	public static function read_csv_preview( $file_path, $limit = 25 ) {
		if ( ! file_exists( $file_path ) ) {
			return new WP_Error( 'missing_file', __( 'Import file not found.', 'userelements-member-export-for-ultimate-member' ) );
		}

		$handle = fopen( $file_path, 'r' );
		if ( ! $handle ) {
			return new WP_Error( 'open_failed', __( 'Could not open import file.', 'userelements-member-export-for-ultimate-member' ) );
		}

		$reader      = new UMEF_CsvReader( $handle, ',', "\xEF\xBB\xBF" );
		$raw_headers = $reader->get_row();
		if ( ! is_array( $raw_headers ) ) {
			fclose( $handle );
			return new WP_Error( 'no_header', __( 'CSV file has no header row.', 'userelements-member-export-for-ultimate-member' ) );
		}

		$headers       = array_map( [ __CLASS__, 'normalize_header_static' ], $raw_headers );
		$rows          = [];
		$sample_values = [];
		$total_rows    = 0;

		while ( ( $row = $reader->get_row() ) !== null ) {
			if ( self::is_empty_row( $row ) ) {
				continue;
			}
			$total_rows++;
			if ( count( $rows ) < $limit ) {
				$rows[] = $row;
			}
			foreach ( $headers as $index => $header ) {
				if ( $header === '' || isset( $sample_values[ $header ] ) ) {
					continue;
				}
				$cell = isset( $row[ $index ] ) ? trim( (string) $row[ $index ] ) : '';
				if ( $cell !== '' ) {
					$sample_values[ $header ] = $cell;
				}
			}
		}

		fclose( $handle );

		return [
			'headers'       => $headers,
			'raw_headers'   => $raw_headers,
			'rows'          => $rows,
			'sample_values' => $sample_values,
			'total_rows'    => $total_rows,
		];
	}
}
