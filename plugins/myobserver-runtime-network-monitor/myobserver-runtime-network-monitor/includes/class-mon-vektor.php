<?php
/**
 * Vektor adapter with embedded and HTTP fallback support.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Vektor {
	/**
	 * Lock transient for embedded write/search operations.
	 */
	private const LOCK_TRANSIENT_KEY = 'vektor_storage_lock';

	/**
	 * Build default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$upload = wp_upload_dir();
		$data   = trailingslashit( $upload['basedir'] ) . 'vektor-data';

		return array(
			'provider'           => 'embedded',
			'data_dir'           => $data,
			'dimension'          => 1536,
			'http_base'          => '',
			'embeddings_url'     => 'https://api.openai.com/v1/embeddings',
			'embeddings_model'   => 'text-embedding-3-small',
			'index_batch_size'   => 50,
			'search_default_top' => 10,
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored = MyObserver_Network_Identifiers::get_option( 'vektor_settings', array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * Check whether indexing runtime is available.
	 *
	 * @return array{ok:bool,mode:string,reason:string}
	 */
	public static function index_runtime_state() {
		$settings = self::settings();
		$provider = sanitize_key( (string) ( $settings['provider'] ?? 'embedded' ) );
		if ( 'embedded' === $provider ) {
			$autoload = MYOBSERVER_NETWORK_PLUGIN_PATH . 'vendor/autoload.php';
			if ( ! file_exists( $autoload ) ) {
				return array(
					'ok'     => false,
					'mode'   => 'embedded',
					'reason' => 'Local Vektor runtime is not installed (vendor/autoload.php missing).',
				);
			}

			// Load once so class checks below reflect actual runtime availability.
			self::load_autoload();

			$has_legacy = class_exists( '\Centamiv\Vektor\Database' );
			$has_modern = class_exists( '\Centamiv\Vektor\Core\Config' ) && class_exists( '\Centamiv\Vektor\Services\Indexer' );
			if ( ! $has_legacy && ! $has_modern ) {
				return array(
					'ok'     => false,
					'mode'   => 'embedded',
					'reason' => 'Vektor PHP classes were not found after loading Composer dependencies.',
				);
			}

			return array(
				'ok'     => true,
				'mode'   => 'embedded',
				'reason' => '',
			);
		}

		$http_base = trim( (string) ( $settings['http_base'] ?? '' ) );
		if ( '' === $http_base ) {
			return array(
				'ok'     => false,
				'mode'   => 'http',
				'reason' => 'HTTP Vektor mode is selected but myobserver_network_vektor_settings.http_base is empty.',
			);
		}

		return array(
			'ok'     => true,
			'mode'   => 'http',
			'reason' => '',
		);
	}

	/**
	 * Index one network log payload.
	 *
	 * @param array $log Network log payload.
	 * @return bool
	 */
	public static function index_log( $log ) {
		$document = self::build_document( $log );
		$vector   = self::build_embedding( $document, $log );

		$trace_id   = sanitize_text_field( (string) ( $log['trace_id'] ?? '' ) );
		$request_id = sanitize_text_field( (string) ( $log['request_id'] ?? '' ) );
		$endpoint   = sanitize_text_field( (string) ( $log['endpoint_path'] ?? '' ) );
		$duration   = floatval( $log['duration_ms'] ?? 0 );
		$error      = sanitize_text_field( (string) ( $log['error_message'] ?? '' ) );

		$payload = array(
			'id'      => sanitize_text_field( (string) ( $log['id'] ?? wp_generate_uuid4() ) ),
			'vector'  => $vector,
			'payload' => array(
				'direction'   => sanitize_text_field( (string) ( $log['direction'] ?? '' ) ),
				'url'         => esc_url_raw( (string) ( $log['url'] ?? '' ) ),
				'endpoint_path' => $endpoint,
				'method'      => sanitize_text_field( (string) ( $log['method'] ?? '' ) ),
				'status_code' => sanitize_text_field( (string) ( $log['status_code'] ?? '' ) ),
				'ip_address'  => sanitize_text_field( (string) ( $log['ip_address'] ?? '' ) ),
				'trace_id'    => $trace_id,
				'request_id'  => $request_id,
				'duration_ms' => $duration,
				'error_message' => $error,
				'time'        => sanitize_text_field( (string) ( $log['time'] ?? gmdate( 'c' ) ) ),
			),
			'text'    => $document,
		);

		$custom = apply_filters( 'myobserver_network_vektor_index_handler', null, $payload, $log );
		if ( is_bool( $custom ) ) {
			return $custom;
		}

		if ( self::index_embedded( $payload ) ) {
			return true;
		}

		return self::index_http( $payload );
	}

	/**
	 * Search Vektor.
	 *
	 * @param string $query Query text.
	 * @param int    $top_k Number of results.
	 * @return array
	 */
	public static function search( $query, $top_k = 10 ) {
		$query = sanitize_text_field( $query );
		$top_k = max( 1, intval( $top_k ) );

		$custom = apply_filters( 'myobserver_network_vektor_search_handler', null, $query, $top_k );
		if ( is_array( $custom ) ) {
			return $custom;
		}

		$embedded = self::search_embedded( $query, $top_k );
		if ( is_array( $embedded ) ) {
			return $embedded;
		}

		return self::search_http( $query, $top_k );
	}

	/**
	 * Return recent indexed logs from Vektor (embedded-first, HTTP optional).
	 *
	 * Note: This reflects indexed documents, not live capture, so it can lag until cron runs.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent_logs( $limit = 200 ) {
		$limit = max( 1, min( 2000, intval( $limit ) ) );
		$settings = self::settings();
		$provider = sanitize_key( (string) ( $settings['provider'] ?? 'embedded' ) );

		if ( 'embedded' === $provider ) {
			return self::recent_embedded_logs( $limit );
		}

		return self::recent_http_logs( $limit );
	}

	/**
	 * Read recent docs from embedded Vektor storage by scanning newest meta entries.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function recent_embedded_logs( $limit ) {
		try {
			self::load_autoload();
			$settings = self::settings();
			self::initialize_storage( $settings );

			return self::with_lock(
				function () use ( $settings, $limit ) {
					$config_class = '\Centamiv\Vektor\Core\Config';
					$payload_class = '\Centamiv\Vektor\Storage\Binary\PayloadFile';
					if ( ! class_exists( $config_class ) || ! class_exists( $payload_class ) ) {
						return array();
					}

					$config_class::setDataDir( (string) $settings['data_dir'] );
					$config_class::setDimensions( intval( $settings['dimension'] ) );

					$meta_file = (string) $config_class::getMetaFile();
					$payload_file = new $payload_class();

					if ( ! file_exists( $meta_file ) ) {
						return array();
					}

					$size = filesize( $meta_file );
					$row_size = intval( $config_class::META_ROW_SIZE );
					if ( false === $size || $size < $row_size ) {
						return array();
					}

					$total = intval( floor( $size / $row_size ) );
					if ( $total < 1 ) {
						return array();
					}

					$out = array();
					$idx = $total - 1;
					while ( $idx >= 0 && count( $out ) < $limit ) {
						$bin = @file_get_contents( $meta_file, false, null, $idx * $row_size, $row_size );
						if ( ! is_string( $bin ) || strlen( $bin ) !== $row_size ) {
							$idx--;
							continue;
						}

						$node = unpack( 'a36key/lval/qoffset/llength/lleft/lright', $bin );
						$external_id = isset( $node['key'] ) ? rtrim( (string) $node['key'], "\0" ) : '';
						$internal_id = intval( $node['val'] ?? -1 );
						$payload_offset = intval( $node['offset'] ?? -1 );
						$payload_length = intval( $node['length'] ?? 0 );

						if ( '' === $external_id || -1 === $internal_id || $payload_offset < 0 || $payload_length < 1 ) {
							$idx--;
							continue;
						}

						$meta = $payload_file->read( $payload_offset, $payload_length );
						if ( is_array( $meta ) ) {
							$out[] = array_merge(
								array(
									'id' => $external_id,
								),
								$meta
							);
						}

						$idx--;
					}
					return $out;
				}
			);
		} catch ( Throwable $e ) {
			do_action( 'myobserver_network_vektor_error', $e->getMessage(), 'recent_embedded_logs' );
		}

		return array();
	}

	/**
	 * Attempt to fetch recent docs from HTTP Vektor service.
	 *
	 * This is best-effort: if the service does not provide a recent endpoint, returns empty.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function recent_http_logs( $limit ) {
		$settings = self::settings();
		if ( empty( $settings['http_base'] ) ) {
			return array();
		}

		$response = wp_remote_post(
			trailingslashit( esc_url_raw( $settings['http_base'] ) ) . 'recent',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'limit' => intval( $limit ),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$status = intval( wp_remote_retrieve_response_code( $response ) );
		if ( $status < 200 || $status > 299 ) {
			return array();
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		return array();
	}

	/**
	 * Convert log to narrative chunk text.
	 *
	 * @param array $log Log data.
	 * @return string
	 */
	private static function build_document( $log ) {
		$direction = sanitize_text_field( (string) ( $log['direction'] ?? 'inbound' ) );
		$method    = sanitize_text_field( (string) ( $log['method'] ?? 'GET' ) );
		$url       = esc_url_raw( (string) ( $log['url'] ?? '' ) );
		$path      = sanitize_text_field( (string) ( $log['endpoint_path'] ?? '' ) );
		$status    = sanitize_text_field( (string) ( $log['status_code'] ?? '' ) );
		$ip        = sanitize_text_field( (string) ( $log['ip_address'] ?? '' ) );
		$agent     = sanitize_text_field( (string) ( $log['user_agent'] ?? '' ) );
		$duration  = floatval( $log['duration_ms'] ?? 0 );
		$error     = sanitize_text_field( (string) ( $log['error_message'] ?? '' ) );
		$time      = sanitize_text_field( (string) ( $log['time'] ?? gmdate( 'c' ) ) );
		$trace_id  = sanitize_text_field( (string) ( $log['trace_id'] ?? '' ) );
		$request   = self::compact_text( (string) ( $log['request_body'] ?? '' ) );
		$response  = self::compact_text( (string) ( $log['response_body'] ?? '' ) );

		$document = sprintf(
			'%s request %s %s (path %s) returned %s from IP %s in %.3f ms at %s.',
			ucfirst( $direction ),
			$method,
			$url,
			$path ? $path : '/',
			$status ? $status : 'unknown status',
			$ip ? $ip : 'unknown',
			$duration,
			$time
		);

		if ( '' !== $agent ) {
			$document .= ' User-Agent: ' . $agent . '.';
		}
		if ( '' !== $error ) {
			$document .= ' Error: ' . $error . '.';
		}
		if ( '' !== $trace_id ) {
			$document .= ' Trace: ' . $trace_id . '.';

			if ( class_exists( 'MyObserver_Network_Runtime_Bridge' ) ) {
				$runtime_errors = MyObserver_Network_Runtime_Bridge::errors_for_trace( $trace_id, 2 );
				if ( ! empty( $runtime_errors ) ) {
					$parts = array();
					foreach ( $runtime_errors as $rerr ) {
						$line = intval( $rerr['line'] ?? 0 );
						$at   = '';
						if ( ! empty( $rerr['file'] ) ) {
							$at = (string) $rerr['file'];
							if ( $line > 0 ) {
								$at .= ':' . $line;
							}
						}
						$label = trim(
							implode(
								' ',
								array_filter(
									array(
										(string) ( $rerr['level'] ?? '' ),
										(string) ( $rerr['message'] ?? '' ),
										$at ? 'at ' . $at : '',
										! empty( $rerr['request_uri'] ) ? 'uri ' . (string) $rerr['request_uri'] : '',
									)
								)
							)
						);
						if ( '' !== $label ) {
							$parts[] = $label;
						}
					}

					if ( ! empty( $parts ) ) {
						$document .= ' Related runtime errors: ' . implode( ' | ', array_slice( $parts, 0, 2 ) ) . '.';
					}
				}
			}
		}
		if ( '' !== $request ) {
			$document .= ' Request snippet: ' . $request . '.';
		}
		if ( '' !== $response ) {
			$document .= ' Response snippet: ' . $response . '.';
		}

		return $document;
	}

	/**
	 * Normalize body text for short narrative snippets.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function compact_text( $text ) {
		$text = preg_replace( '/\s+/', ' ', trim( (string) $text ) );
		if ( ! is_string( $text ) || '' === $text ) {
			return '';
		}

		if ( strlen( $text ) > 200 ) {
			return substr( $text, 0, 200 ) . '...[truncated]';
		}

		return $text;
	}

	/**
	 * Build embedding for text.
	 *
	 * @param string $document Text.
	 * @param array  $context  Context for custom providers.
	 * @return array
	 */
	private static function build_embedding( $document, $context ) {
		$filtered = apply_filters( 'myobserver_network_embedding_vector', null, $document, $context );
		if ( is_array( $filtered ) ) {
			return $filtered;
		}

		$settings = self::settings();
		$provider = class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::embeddings_provider() : 'openai';
		if ( ! in_array( $provider, array( 'openai', 'claude' ), true ) ) {
			$provider = 'openai';
		}

		$embeddings_url = '';
		$key            = '';
		$model          = sanitize_text_field( (string) ( $settings['embeddings_model'] ?? '' ) );
		if ( 'claude' === $provider ) {
			$embeddings_url = class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::claude_embeddings_url() : 'https://api.anthropic.com/v1/embeddings';
			$key            = class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::provider_api_key( 'claude' ) : '';
			$claude_model   = class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::embedding_model( 'claude' ) : '';
			if ( '' !== $claude_model ) {
				$model = $claude_model;
			}
			if ( '' === $model ) {
				$model = 'claude-3-5-haiku-latest';
			}
		} else {
			$embeddings_url = trim( (string) ( $settings['embeddings_url'] ?? '' ) );
			$key            = class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::provider_api_key( 'openai' ) : '';
			$openai_model   = class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::embedding_model( 'openai' ) : '';
			if ( '' !== $openai_model ) {
				$model = $openai_model;
			}
			if ( '' === $model ) {
				$model = 'text-embedding-3-small';
			}
		}

		if ( '' === $embeddings_url || '' === $key ) {
			return array();
		}

		$headers = array( 'Content-Type' => 'application/json' );
		if ( 'claude' === $provider ) {
			$headers['x-api-key'] = $key;
			$headers['anthropic-version'] = '2023-06-01';
		} else {
			$headers['Authorization'] = 'Bearer ' . $key;
		}

		$response = wp_remote_post(
			esc_url_raw( $embeddings_url ),
			array(
				'timeout' => 20,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'model' => $model,
						'input' => $document,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			do_action( 'myobserver_network_vektor_error', $response->get_error_message(), 'build_embedding' );
			return array();
		}

		$status = intval( wp_remote_retrieve_response_code( $response ) );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status > 299 ) {
			$message = '';
			if ( is_array( $body ) && ! empty( $body['error']['message'] ) ) {
				$message = sanitize_text_field( (string) $body['error']['message'] );
			}
			if ( '' === $message ) {
				$message = 'Embedding API returned HTTP ' . $status . '.';
			}
			do_action( 'myobserver_network_vektor_error', $message, 'build_embedding' );
			return array();
		}

		if ( isset( $body['embedding'] ) && is_array( $body['embedding'] ) ) {
			return $body['embedding'];
		}
		if ( isset( $body['data'][0]['embedding'] ) && is_array( $body['data'][0]['embedding'] ) ) {
			return $body['data'][0]['embedding'];
		}

		return array();
	}

	/**
	 * Embedded Vektor indexing.
	 *
	 * @param array $payload Index payload.
	 * @return bool
	 */
	private static function index_embedded( $payload ) {
		$settings = self::settings();
		if ( 'embedded' !== $settings['provider'] ) {
			return false;
		}

		try {
			$vector = (array) ( $payload['vector'] ?? array() );
			if ( empty( $vector ) ) {
				return false;
			}

			self::load_autoload();
			self::initialize_storage( $settings );

			return (bool) self::with_lock(
				function () use ( $settings, $payload, $vector ) {
					$id   = (string) ( $payload['id'] ?? wp_generate_uuid4() );
					$meta = (array) ( $payload['payload'] ?? array() );

					if ( class_exists( '\Centamiv\Vektor\Database' ) ) {
						$legacy_class = '\Centamiv\Vektor\Database';
						$legacy_db    = new $legacy_class(
							array(
								'data_dir'  => (string) $settings['data_dir'],
								'dimension' => intval( $settings['dimension'] ),
							)
						);
						$legacy_db->insert( $id, $vector, $meta );
						return true;
					}

					$config_class  = '\Centamiv\Vektor\Core\Config';
					$indexer_class = '\Centamiv\Vektor\Services\Indexer';

					if ( ! class_exists( $config_class ) || ! class_exists( $indexer_class ) ) {
						return false;
					}

					$config_class::setDataDir( (string) $settings['data_dir'] );
					$config_class::setDimensions( intval( $settings['dimension'] ) );

					$indexer = new $indexer_class();
					try {
						$indexer->insert( $id, $vector, $meta );
					} catch ( RuntimeException $exception ) {
						if ( false === stripos( $exception->getMessage(), 'duplicate id' ) || ! method_exists( $indexer, 'delete' ) ) {
							throw $exception;
						}

						$indexer->delete( $id );
						$indexer->insert( $id, $vector, $meta );
					}

					return true;
				}
			);
		} catch ( Throwable $e ) {
			do_action( 'myobserver_network_vektor_error', $e->getMessage(), 'index_embedded' );
		}

		return false;
	}

	/**
	 * HTTP Vektor indexing.
	 *
	 * @param array $payload Index payload.
	 * @return bool
	 */
	private static function index_http( $payload ) {
		$settings = self::settings();
		if ( empty( $settings['http_base'] ) ) {
			return false;
		}

		$response = wp_remote_post(
			trailingslashit( esc_url_raw( $settings['http_base'] ) ) . 'insert',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
			)
		);

		return ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) < 400;
	}

	/**
	 * Embedded Vektor search.
	 *
	 * @param string $query Query.
	 * @param int    $top_k Limit.
	 * @return array|null
	 */
	private static function search_embedded( $query, $top_k ) {
		$settings = self::settings();
		if ( 'embedded' !== $settings['provider'] ) {
			return null;
		}

		try {
			self::load_autoload();
			self::initialize_storage( $settings );

			$vector = self::build_embedding( $query, array( 'direction' => 'query' ) );
			if ( empty( $vector ) || ! is_array( $vector ) ) {
				return null;
			}

			return self::with_lock(
				function () use ( $settings, $vector, $top_k ) {
					if ( class_exists( '\Centamiv\Vektor\Database' ) ) {
						$legacy_class = '\Centamiv\Vektor\Database';
						$legacy_db    = new $legacy_class(
							array(
								'data_dir'  => (string) $settings['data_dir'],
								'dimension' => intval( $settings['dimension'] ),
							)
						);
						$results = $legacy_db->search( $vector, $top_k );
						return is_array( $results ) ? $results : array();
					}

					$config_class   = '\Centamiv\Vektor\Core\Config';
					$searcher_class = '\Centamiv\Vektor\Services\Searcher';
					if ( ! class_exists( $config_class ) || ! class_exists( $searcher_class ) ) {
						return null;
					}

					$config_class::setDataDir( (string) $settings['data_dir'] );
					$config_class::setDimensions( intval( $settings['dimension'] ) );

					$searcher = new $searcher_class();
					$results  = $searcher->search( $vector, $top_k, false, false );
					return is_array( $results ) ? $results : array();
				}
			);
		} catch ( Throwable $e ) {
			do_action( 'myobserver_network_vektor_error', $e->getMessage(), 'search_embedded' );
		}

		return null;
	}

	/**
	 * HTTP Vektor search.
	 *
	 * @param string $query Query.
	 * @param int    $top_k Limit.
	 * @return array
	 */
	private static function search_http( $query, $top_k ) {
		$settings = self::settings();
		if ( empty( $settings['http_base'] ) ) {
			return array();
		}

		$vector   = self::build_embedding( $query, array( 'direction' => 'query' ) );
		$response = wp_remote_post(
			trailingslashit( esc_url_raw( $settings['http_base'] ) ) . 'search',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'vector' => $vector,
						'top_k'  => $top_k,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $body ) ) {
			return $body;
		}

		return array();
	}

	/**
	 * Initialize storage files expected by Vektor.
	 *
	 * @param array $settings Vektor settings.
	 * @return void
	 */
	private static function initialize_storage( $settings ) {
		$dir = (string) ( $settings['data_dir'] ?? '' );
		if ( '' === $dir ) {
			throw new RuntimeException( 'Vektor data directory is missing.' );
		}

		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		if ( ! is_dir( $dir ) || ! is_readable( $dir ) || ! wp_is_writable( $dir ) ) {
			throw new RuntimeException( 'Vektor storage directory is not readable/writable.' );
		}

		self::touch_storage_file( $dir . '/vector.bin' );
		self::touch_storage_file( $dir . '/meta.bin' );
		self::touch_storage_file( $dir . '/payload.bin' );
		self::touch_storage_file( $dir . '/graph.bin' );
		self::touch_storage_file( $dir . '/vektor.lock' );
	}

	/**
	 * Ensure one Vektor storage file exists and is accessible.
	 *
	 * @param string $path File path.
	 * @return void
	 */
	private static function touch_storage_file( $path ) {
		if ( ! file_exists( $path ) ) {
			$created = file_put_contents( $path, '' );
			if ( false === $created ) {
				throw new RuntimeException( 'Unable to create Vektor storage file.' );
			}
		}

		if ( ! is_readable( $path ) || ! wp_is_writable( $path ) ) {
			throw new RuntimeException( 'Vektor storage file is not readable/writable.' );
		}
	}

	/**
	 * Load local composer autoload when present.
	 *
	 * @return void
	 */
	private static function load_autoload() {
		static $loaded = false;
		if ( $loaded ) {
			return;
		}

		$autoload = MYOBSERVER_NETWORK_PLUGIN_PATH . 'vendor/autoload.php';
		if ( file_exists( $autoload ) ) {
			require_once $autoload;
		}

		$loaded = true;
	}

	/**
	 * Execute callable under transient lock.
	 *
	 * @param callable $callback Critical section callback.
	 * @return mixed
	 */
	private static function with_lock( $callback ) {
		$deadline = microtime( true ) + 10;
		$lock_key        = MyObserver_Network_Identifiers::transient_name( self::LOCK_TRANSIENT_KEY );
		$legacy_lock_key = MyObserver_Network_Identifiers::legacy_transient_name( self::LOCK_TRANSIENT_KEY );
		while ( get_transient( $lock_key ) || ( '' !== $legacy_lock_key && get_transient( $legacy_lock_key ) ) ) {
			if ( microtime( true ) >= $deadline ) {
				throw new RuntimeException( 'Unable to acquire Vektor storage lock.' );
			}
			usleep( 100000 );
		}

		set_transient( $lock_key, '1', 30 );
		try {
			return $callback();
		} finally {
			delete_transient( $lock_key );
			if ( '' !== $legacy_lock_key ) {
				delete_transient( $legacy_lock_key );
			}
		}
	}
}
