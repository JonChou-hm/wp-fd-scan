<?php
/**
 * Product Quantity for WooCommerce - Migration background process.
 *
 * @version 5.4.9
 * @since   5.4.9
 * @package WPFMMSQ
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_Async_Request', false ) && defined( 'WC_PLUGIN_FILE' ) ) {
	include_once dirname( WC_PLUGIN_FILE ) . '/includes/libraries/wp-async-request.php';
}
if ( ! class_exists( 'WP_Background_Process', false ) && defined( 'WC_PLUGIN_FILE' ) ) {
	include_once dirname( WC_PLUGIN_FILE ) . '/includes/libraries/wp-background-process.php';
}

if ( ! class_exists( 'WPFMMSQ_Migration_Bkg_Process' ) ) :

	class WPFMMSQ_Migration_Bkg_Process extends WP_Background_Process {

		/**
		 * Action.
		 *
		 * @var string
		 */
		protected $action = 'wpfmmsq_migration';

		/**
		 * Rows processed per task.
		 *
		 * @var int
		 */
		protected $batch_size = 500;

		/**
		 * Email sending params.
		 *
		 * @var array
		 */
		protected $email_sending_params = array();

		/**
		 * Get batch size.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return int
		 */
		public function get_batch_size() {
			return (int) apply_filters( 'wpfmmsq_migration_batch_size', $this->batch_size );
		}

		/**
		 * Is the process currently running.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return bool
		 */
		public function is_running() {
			return $this->is_process_running();
		}

		/**
		 * Does the queue still contain items.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return bool
		 */
		public function has_items() {
			return ! $this->is_queue_empty();
		}

		/**
		 * Get the async request post args.
		 *
		 * Passes HTTP Basic Auth credentials through to the background request
		 * so the migration can still run on sites protected by .htaccess auth.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return array
		 */
		public function get_post_args() {
			$args = parent::get_post_args();
			$auth = $this->get_basic_auth_credentials();

			if ( $auth ) {
				$args['headers'] = array(
					'Authorization' => 'Basic ' . base64_encode( $auth['user'] . ':' . $auth['pass'] ),
				);
			}

			return $args;
		}

		/**
		 * Get HTTP Basic Auth credentials from the current request.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return array|false
		 */
		protected function get_basic_auth_credentials() {
			if ( isset( $_SERVER['PHP_AUTH_USER'] ) ) {
				return array(
					'user' => $_SERVER['PHP_AUTH_USER'],
					'pass' => isset( $_SERVER['PHP_AUTH_PW'] ) ? $_SERVER['PHP_AUTH_PW'] : '',
				);
			}

			foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
				if ( ! empty( $_SERVER[ $key ] ) && preg_match( '/^Basic\s+(.+)$/i', $_SERVER[ $key ], $matches ) ) {
					$decoded = base64_decode( $matches[1] );
					if ( false !== strpos( $decoded, ':' ) ) {
						$parts = explode( ':', $decoded, 2 );

						return array( 'user' => $parts[0], 'pass' => $parts[1] );
					}
				}
			}

			return false;
		}

		/**
		 * Update the migration progress option.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @param string $stage          Current stage key.
		 * @param int    $processed_delta Rows processed in this step.
		 */
		protected function update_progress( $stage, $processed_delta ) {
			$progress = get_option( 'wpfmmsq_migration_progress', array() );
			if ( ! is_array( $progress ) ) {
				$progress = array();
			}

			$progress['stage']     = $stage;
			$progress['processed'] = ( isset( $progress['processed'] ) ? (int) $progress['processed'] : 0 ) + (int) $processed_delta;
			$progress['updated']   = time();

			update_option( 'wpfmmsq_migration_progress', $progress, false );
		}

		/**
		 * Run the queue synchronously (used by WP-CLI).
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 */
		public function run_sync() {
			$this->lock_process();

			while ( ! $this->is_queue_empty() ) {
				$batch = $this->get_batch();

				foreach ( $batch->data as $key => $value ) {
					$task = $this->task( $value );

					if ( false !== $task ) {
						$batch->data[ $key ] = $task;
					} else {
						unset( $batch->data[ $key ] );
					}
				}

				if ( ! empty( $batch->data ) ) {
					$this->update( $batch->key, $batch->data );
				} else {
					$this->delete( $batch->key );
				}
			}

			$this->unlock_process();
			$this->complete();
		}

		/**
		 * Task.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @param mixed $item Queue item.
		 *
		 * @return false|mixed
		 */
		protected function task( $item ) {
			if ( ! is_array( $item ) || empty( $item['type'] ) ) {
				return false;
			}

			switch ( $item['type'] ) {
				case 'options':
					return $this->task_options();
				case 'user_meta':
					return $this->task_user_metas();
				case 'post_meta':
					return $this->task_post_metas( $item );
				case 'term_options':
					return $this->task_term_options( $item );
				case 'term_meta_keys':
					return $this->task_term_meta_keys( $item );
			}

			return false;
		}

		/**
		 * Migrate options.
		 *
		 * @version 5.4.9
		 * @since   5.3.4
		 *
		 * @return false
		 */
		protected function task_options() {
			global $wpdb;
			$old_keys_to_delete = array();

			foreach ( WPFMMSQ_Migration::get_option_mapping() as $old_key => $new_key ) {
				$old_row    = $wpdb->get_row( $wpdb->prepare(
					"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
					$old_key
				) );
				$old_exists = ( $old_row !== null );
				$old_val    = $old_exists ? maybe_unserialize( $old_row->option_value ) : null;
				$new_exists = $wpdb->get_var( $wpdb->prepare(
					"SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
					$new_key
				) );
				if ( $old_exists && ! $new_exists ) {
					update_option( $new_key, $old_val );
					$old_keys_to_delete[] = $old_key;
				}
			}

			$generic_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
					'alg_wc_pq_%'
				)
			);

			foreach ( $generic_rows as $row ) {
				$old_key = $row->option_name;
				$new_key = 'wpfmmsq_' . substr( $old_key, strlen( 'alg_wc_pq_' ) );
				if ( empty( $new_key ) || $new_key === $old_key ) {
					continue;
				}
				$new_exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
						$new_key
					)
				);
				if ( ! $new_exists ) {
					update_option( $new_key, maybe_unserialize( $row->option_value ) );
					$old_keys_to_delete[] = $old_key;
				}
			}

			foreach ( $old_keys_to_delete as $old_key ) {
				delete_option( $old_key );
			}

			$this->update_progress( 'options', count( WPFMMSQ_Migration::get_option_mapping() ) + count( $generic_rows ) );

			return false;
		}

		/**
		 * Migrate user meta.
		 *
		 * @version 5.4.9
		 * @since   5.3.4
		 *
		 * @return false
		 */
		protected function task_user_metas() {
			global $wpdb;
			$to_delete = array();
			$processed = 0;

			foreach ( WPFMMSQ_Migration::get_user_meta_mapping() as $old_key => $new_key ) {
				$results = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s",
						$old_key
					)
				);
				$processed += count( $results );
				foreach ( $results as $row ) {
					$exists = $wpdb->get_var( $wpdb->prepare(
						"SELECT umeta_id FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1",
						$row->user_id, $new_key
					) );
					if ( ! $exists ) {
						update_user_meta( $row->user_id, $new_key, maybe_unserialize( $row->meta_value ) );
						$to_delete[] = array( 'user_id' => $row->user_id, 'meta_key' => $old_key );
					}
				}
			}

			foreach ( $to_delete as $item ) {
				delete_user_meta( $item['user_id'], $item['meta_key'] );
			}

			$this->update_progress( 'user_meta', $processed );

			return false;
		}

		/**
		 * Migrate a chunk of one post meta key.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @param array $item Queue item.
		 *
		 * @return false|array
		 */
		protected function task_post_metas( $item ) {
			global $wpdb;

			$map      = WPFMMSQ_Migration::get_post_meta_mapping();
			$meta_key = isset( $item['meta_key'] ) ? $item['meta_key'] : '';

			if ( empty( $meta_key ) || ! isset( $map[ $meta_key ] ) ) {
				return false;
			}

			$new_key = $map[ $meta_key ];
			$after   = isset( $item['after'] ) ? absint( $item['after'] ) : 0;
			$limit   = $this->get_batch_size();

			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta}
				 WHERE meta_key = %s AND meta_id > %d
				 ORDER BY meta_id ASC
				 LIMIT %d",
				$meta_key, $after, $limit
			) );

			if ( empty( $rows ) ) {
				return false;
			}

			foreach ( $rows as $row ) {
				$exists = $wpdb->get_var( $wpdb->prepare(
					"SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1",
					$row->post_id, $new_key
				) );
				if ( ! $exists ) {
					update_post_meta( $row->post_id, $new_key, maybe_unserialize( $row->meta_value ) );
					delete_post_meta( $row->post_id, $meta_key );
				}
			}

			$this->update_progress( 'post_meta', count( $rows ) );

			if ( count( $rows ) < $limit ) {
				return false;
			}

			$item['after'] = (int) $rows[ count( $rows ) - 1 ]->meta_id;

			return $item;
		}

		/**
		 * Migrate a chunk of term option buckets.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @param array $item Queue item.
		 *
		 * @return false|array
		 */
		protected function task_term_options( $item ) {
			global $wpdb;

			$map        = WPFMMSQ_Migration::get_term_option_prefix_map();
			$old_prefix = isset( $item['old_prefix'] ) ? $item['old_prefix'] : '';

			if ( empty( $old_prefix ) || ! isset( $map[ $old_prefix ] ) ) {
				return false;
			}

			$new_prefix = $map[ $old_prefix ];
			$after      = isset( $item['after'] ) ? absint( $item['after'] ) : 0;
			$limit      = $this->get_batch_size();

			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT option_id, option_name, option_value FROM {$wpdb->options}
				 WHERE option_name LIKE %s AND option_id > %d
				 ORDER BY option_id ASC
				 LIMIT %d",
				$old_prefix . '%', $after, $limit
			) );

			if ( empty( $rows ) ) {
				return false;
			}

			foreach ( $rows as $row ) {
				$suffix = substr( $row->option_name, strlen( $old_prefix ) );
				if ( '' === $suffix ) {
					continue;
				}

				$new_key = $new_prefix . $suffix;
				if ( false === get_option( $new_key, false ) ) {
					update_option( $new_key, maybe_unserialize( $row->option_value ) );
					delete_option( $row->option_name );
				}
			}

			$this->update_progress( 'term_options', count( $rows ) );

			if ( count( $rows ) < $limit ) {
				return false;
			}

			$item['after'] = (int) $rows[ count( $rows ) - 1 ]->option_id;

			return $item;
		}

		/**
		 * Migrate legacy keys inside term meta option buckets.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @param array $item Queue item.
		 *
		 * @return false|array
		 */
		protected function task_term_meta_keys( $item ) {
			global $wpdb;

			$map    = WPFMMSQ_Migration::get_term_meta_key_mapping();
			$prefix = isset( $item['prefix'] ) ? $item['prefix'] : '';

			$valid = false;
			foreach ( WPFMMSQ_Migration::get_term_option_prefix_map() as $new_prefix ) {
				if ( $prefix === $new_prefix ) {
					$valid = true;
					break;
				}
			}

			if ( ! $valid ) {
				return false;
			}

			$after = isset( $item['after'] ) ? absint( $item['after'] ) : 0;
			$limit = $this->get_batch_size();

			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT option_id, option_name, option_value FROM {$wpdb->options}
				 WHERE option_name LIKE %s AND option_id > %d
				 ORDER BY option_id ASC
				 LIMIT %d",
				$prefix . '%', $after, $limit
			) );

			if ( empty( $rows ) ) {
				return false;
			}

			foreach ( $rows as $row ) {
				$term_meta = maybe_unserialize( $row->option_value );
				if ( ! is_array( $term_meta ) ) {
					continue;
				}

				$updated = false;
				foreach ( $map as $old_meta_key => $new_meta_key ) {
					if ( isset( $term_meta[ $old_meta_key ] ) && ! isset( $term_meta[ $new_meta_key ] ) ) {
						$term_meta[ $new_meta_key ] = $term_meta[ $old_meta_key ];
						unset( $term_meta[ $old_meta_key ] );
						$updated = true;
					}
				}

				if ( $updated ) {
					update_option( $row->option_name, $term_meta );
				}
			}

			$this->update_progress( 'term_meta_keys', count( $rows ) );

			if ( count( $rows ) < $limit ) {
				return false;
			}

			$item['after'] = (int) $rows[ count( $rows ) - 1 ]->option_id;

			return $item;
		}

		/**
		 * Complete.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 */
		protected function complete() {
			update_option( 'wpfmmsq_migration_version', WPFMMSQ_Migration::get_version() );
			delete_option( 'wpfmmsq_migration_progress' );
			set_transient( 'wpfmmsq_migration_completed', 1, 60 );

			if ( 'yes' === get_option( 'wpfmmsq_migration_notify', 'no' ) ) {
				delete_option( 'wpfmmsq_migration_notify' );
				$this->send_email();
			}

			parent::complete();
		}

		/**
		 * Send the completion email.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 */
		protected function send_email() {
			if ( empty( $email_params = $this->get_email_params() ) || ! $email_params['send_email_on_task_complete'] ) {
				return;
			}

			$subject = $this->get_email_subject();
			$message = $this->get_email_template();

			// Fall back to plain text when WooCommerce's mailer isn't available.
			if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->mailer() ) {
				wp_mail( $email_params['send_to'], $subject, $message );

				return;
			}

			$mailer          = WC()->mailer();
			$wrapped_message = $mailer->wrap_message( $this->get_email_heading(), $message );
			$wc_email        = new WC_Email();
			$html_message    = $wc_email->style_inline( $wrapped_message );

			wp_mail( $email_params['send_to'], $subject, $html_message, array( 'Content-Type: text/html; charset=UTF-8' ) );
		}

		/**
		 * Get the completion email params.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return array
		 */
		public function get_email_params() {
			return wp_parse_args( apply_filters( 'wpfmmsq_migration_email_params', $this->email_sending_params ), array(
				'send_email_on_task_complete' => true,
				'send_to'                     => get_option( 'admin_email' ),
				'email_subject'               => __( 'Product Quantity migration complete', 'product-quantity-for-woocommerce' ),
				'email_heading'               => __( 'Product Quantity migration complete', 'product-quantity-for-woocommerce' ),
				'email_template'              => __( 'The Product Quantity for WooCommerce data migration has finished.', 'product-quantity-for-woocommerce' ),
				'default_template_vars'       => array(),
				'template_vars'               => array(),
			) );
		}

		/**
		 * Set the completion email params.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @param array|null $args Email params.
		 */
		public function set_email_params( $args = null ) {
			$this->email_sending_params = $args;
		}

		/**
		 * Get the completion email subject.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return string
		 */
		protected function get_email_subject() {
			$email_params  = $this->get_email_params();
			$array_from_to = array_merge( $email_params['default_template_vars'], $email_params['template_vars'] );

			return $this->replace_variables( $array_from_to, $email_params['email_subject'] );
		}

		/**
		 * Get the completion email heading.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return string
		 */
		protected function get_email_heading() {
			$email_params  = $this->get_email_params();
			$array_from_to = array_merge( $email_params['default_template_vars'], $email_params['template_vars'] );

			return $this->replace_variables( $array_from_to, $email_params['email_heading'] );
		}

		/**
		 * Get the completion email template.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @return string
		 */
		protected function get_email_template() {
			$email_params  = $this->get_email_params();
			$array_from_to = array_merge( $email_params['default_template_vars'], $email_params['template_vars'] );

			return $this->replace_variables( $array_from_to, $email_params['email_template'] );
		}

		/**
		 * Replace variables in a string.
		 *
		 * @version 5.4.9
		 * @since   5.4.9
		 *
		 * @param array  $from_to From-to replacements.
		 * @param string $string  Template.
		 *
		 * @return string
		 */
		protected function replace_variables( $from_to, $string ) {
			return str_replace( array_keys( $from_to ), $from_to, $string );
		}

	}

endif;
