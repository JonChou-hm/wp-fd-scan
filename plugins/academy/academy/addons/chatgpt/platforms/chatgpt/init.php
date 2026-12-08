<?php
namespace AcademyChatgpt\Platforms\Chatgpt;

use Exception;
use Academy\Classes\AbstractAjaxHandler;
use AcademyChatgpt\Classes\ModelRegistry;
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

class Init extends AbstractAjaxHandler {
	protected $namespace = ACADEMY_PLUGIN_SLUG;
	protected string $api;
	protected string $model;
	protected string $img_model;
	protected array $prompts = [
		'text_generation'  => Prompts\TextGenerationPrompt::class,
		'rich_content'     => Prompts\RichContentPrompt::class,
		'change_tone'      => Prompts\ChangeTonePrompt::class,
		'translation'      => Prompts\TranslationPrompt::class,
		'rephrase'         => Prompts\RephrasePrompt::class,
		'simplify'         => Prompts\SimplifyPrompt::class,
		'shorten'          => Prompts\ShortenPrompt::class,
		'lengthen'         => Prompts\LengthenPrompt::class,
		'course_generation' => Prompts\CourseGenerationPrompt::class,
		'assignment_generation' => Prompts\CourseAssignmentGenerationPrompt::class,
		'quiz_generation'   => Prompts\CourseQuizGenerationPrompt::class,
		'img:create_img'    => Prompts\CreateImgPrompt::class,
	];

	public function __construct() {
		$this->api     = $this->get_setting( 'chatgpt_api_key', '' );
		$this->model     = ModelRegistry::text_model( $this->get_setting( 'chatgpt_model', '' ) );
		$this->img_model = ModelRegistry::image_model( $this->get_setting( 'chatgpt_img_model', '' ) );
		$this->actions = [
			'ai_integration/chatgpt' => [
				'callback'   => [ $this, 'handle' ],
				'payload'  => array(
					'prompt_handler' => 'string',
					'prompt' => 'string',
					'tone' => 'string',
					'language' => 'string',
					'character_limit' => 'string',
					'type' => 'string',
					'html' => 'boolean',
					'dash' => 'string',
				),
				'capability' => 'read',
			],
			'ai_integration/chatgpt/img_handler' => [
				'callback'   => [ $this, 'img_handler' ],
				'payload'  => array(
					'action_type' => 'string',
					'prompt_handler' => 'string',
					'prompt' => 'string',
					'tone' => 'string',
					'language' => 'string',
					'character_limit' => 'string',
					'type' => 'string',
					'html' => 'boolean',
					'dash' => 'string',
				),
				'capability' => 'read',
			],
			'ai_integration/chatgpt/key_test' => [
				'callback'   => [ $this, 'key_test' ],
				'payload'  => array(
					'key' => 'string',
				),
				'capability' => 'manage_options',
			]
		];
	}

	protected function authorize(): void {
		if ( current_user_can( 'manage_options' ) ) {
			return;
		} elseif ( in_array( 'academy_instructor', array_values( wp_get_current_user()->roles ), true ) &&
			$this->get_setting( 'allow_instructor_to_use_chatgpt', true )
		) {
			return;
		}
		wp_send_json_error( __( 'Unauthorized.', 'academy' ), 401 );
	}

	public function key_test( array $payload_data ): void {
		$key = sanitize_text_field( (string) ( $payload_data['key'] ?? '' ) );
		if ( empty( $key ) ) {
			wp_send_json_error( __( 'Key field is required.', 'academy' ), 500 );
		}
		$this->api = $key;
		$this->handle( [
			'type' => 'test',
			'language' => 'english',
			'tone' => 'formal',
			'prompt_handler' => 'text_generation',
			'prompt'         => 'Hello GPT, are you working?',
		] );
	}
	public function handle( array $payload_data ): void {
		$this->authorize();
		$prompt_handler = sanitize_text_field( $payload_data['prompt_handler'] ?? '' );
		$handler_class = $this->prompts[ $prompt_handler ] ?? '';
		if ( empty( $handler_class ) ) {
			wp_send_json_error( __( 'Prompt handler is Not Assigned.', 'academy' ), 500 );
		}

		if ( empty( $this->api ) ) {
			wp_send_json_error( __( 'API key is required.', 'academy' ), 422 );
		}
		$model = new Models\ChatCompletion(
			$this->api,
			new $handler_class( $payload_data ),
			$this->model
		);
		$this->extend_time_limit( Models\ChatCompletion::TIMEOUT + 30 );
		$model->on_progress( $this->keep_alive() );
		try {
			$response = ( $model )->request();
			wp_send_json_success( $model->content );
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage(), 500 );
		}
	}

	public function img_handler( array $payload_data ): void {
		$this->authorize();
		$type = sanitize_text_field( $payload_data['action_type'] ?? 'create' );
		$prompt_handler = 'img:' . sanitize_text_field( $payload_data['prompt_handler'] ?? 'create_img' );
		if ( ! in_array( $type, [ 'create', 'edit' ], true ) ) {
			wp_send_json_error( __( 'action type field is required..', 'academy' ), 500 );
		}
		$handler_class = $this->prompts[ $prompt_handler ] ?? '';
		if ( empty( $handler_class ) ) {
			wp_send_json_error( __( 'Prompt handler is Not Assigned.', 'academy' ), 500 );
		}

		if ( empty( $this->api ) ) {
			wp_send_json_error( __( 'API key is required.', 'academy' ), 422 );
		}
		$model_class = 'edit' === $type ? Models\GptImageEdit::class : Models\GptImage::class;
		$model       = new $model_class(
			$this->api,
			new $handler_class( $payload_data ),
			$this->img_model
		);
		$this->extend_time_limit( Models\GptImage::TIMEOUT + 30 );
		$model->on_progress( $this->keep_alive() );
		try {
			$response = ( $model )->request();
			wp_send_json_success( $model->content );
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage(), 500 );
		}
	}

	/**
	 * Gives PHP enough time to wait for OpenAI. A full course outline is about
	 * 7,000 output tokens, roughly a minute of generation, and PHP's default
	 * limit is 30 seconds. On Windows that limit counts time spent waiting on
	 * the network, so the request was killed before OpenAI answered.
	 * A host can block set_time_limit(); the request then keeps the host's limit.
	 */
	protected function extend_time_limit( int $seconds ): void {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( $seconds ); // phpcs:ignore WordPressVIPMinimum.Performance.NoSetTimeLimit -- waiting on a long OpenAI generation.
		}
	}

	/**
	 * nginx, Cloudflare and most hosts drop a request that sends nothing for
	 * about 60 seconds. A course outline takes about that long to write, and a
	 * detailed image can take longer. While waiting on OpenAI (see
	 * Http::set_on_progress()), this sends the browser a space every
	 * 10 seconds so the connection stays open. JSON parsers skip leading
	 * whitespace, so the final response reads the same.
	 *
	 * Nothing is sent in the first 20 seconds, so quick requests (the API key
	 * check, rephrasing) keep their normal HTTP status codes. Once bytes are
	 * sent the status is fixed at 200; errors still arrive as `success: false`.
	 */
	protected function keep_alive(): callable {
		$started   = time();
		$last_sent = 0;

		return function () use ( $started, &$last_sent ) {
			$now = time();
			if ( $now - $started < 20 || $now - $last_sent < 10 ) {
				return;
			}
			$last_sent = $now;

			if ( ! headers_sent() ) {
				header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
				// Ask nginx to pass the bytes on now instead of buffering them.
				header( 'X-Accel-Buffering: no' );
				// Output buffers would hold the bytes back; close the ones that can be closed.
				while ( ob_get_level() > 0 ) {
					$buffer = ob_get_status();
					if ( empty( $buffer['flags'] ) || ! ( $buffer['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) ) {
						break;
					}
					ob_end_flush();
				}
			}
			echo ' ';
			flush();
		};
	}

	protected function get_setting( string $name, $default = '' ) {
		return $GLOBALS['academy_settings']->{$name} ?? $default;
	}
}
