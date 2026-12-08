<?php
/**
 * OpenAI-powered translation service.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Translates copied page/product drafts through OpenAI.
 */
final class OpenAI_Translator {
	/**
	 * Languages service.
	 *
	 * @var Languages
	 */
	private $languages;

	/**
	 * Translation relation repository.
	 *
	 * @var Mapping_Repository
	 */
	private $mapping;

	/**
	 * Product review translation service.
	 *
	 * @var Review_Translations
	 */
	private $review_translations;

	/**
	 * License and managed gateway service.
	 *
	 * @var License_Manager
	 */
	private $license;

	/**
	 * SEO fields that may contain translatable text.
	 *
	 * @var array<int,string>
	 */
	private $seo_meta_keys = array(
		'_yoast_wpseo_title',
		'_yoast_wpseo_metadesc',
		'_yoast_wpseo_focuskw',
		'rank_math_title',
		'rank_math_description',
		'_aioseo_title',
		'_aioseo_description',
	);

	/**
	 * Character budgets for each AI request.
	 *
	 * Elementor and Woodmart layouts can store long HTML blocks in a single
	 * setting. Splitting those fields before they reach the API keeps each
	 * background step short enough for modest hosting plans.
	 */
	private const TRANSLATION_FIELD_CHARS = 3200;
	private const TRANSLATION_CHUNK_CHARS = 4200;
	private const POLISH_FIELD_CHARS      = 1200;
	private const POLISH_CHUNK_CHARS      = 1500;

	/**
	 * Translation currently associated with API usage in this PHP request.
	 *
	 * @var int
	 */
	private $active_translation_id = 0;

	/**
	 * Merchant-safety rewrites applied during the current product translation.
	 *
	 * @var int
	 */
	private $merchant_safety_rewrite_count = 0;

	/** @var string Operation label sent to the managed gateway for the current job. */
	private $active_operation = 'translate_content';

	/**
	 * Constructor.
	 *
	 * @param Languages          $languages Languages service.
	 * @param Mapping_Repository $mapping Mapping repository.
	 * @param Review_Translations $review_translations Product review translation service.
	 * @param License_Manager     $license License and gateway service.
	 */
	public function __construct( Languages $languages, Mapping_Repository $mapping, Review_Translations $review_translations, License_Manager $license ) {
		$this->languages           = $languages;
		$this->mapping             = $mapping;
		$this->review_translations = $review_translations;
		$this->license             = $license;
	}

	/**
	 * Register runtime hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'sitelang_process_ai_translation', array( $this, 'process_translation_job' ), 10, 3 );
		add_action( 'sitelang_process_ai_translation_step', array( $this, 'process_translation_step' ), 10, 1 );
	}

	/**
	 * Get AI settings.
	 *
	 * @return array<string,mixed>
	 */
	public function get_settings() {
		$defaults = array(
			'enabled'           => 1,
			'model'             => 'gpt-4o-mini',
			'reasoning_effort'  => 'none',
			'temperature'       => 0.2,
			'max_output_tokens' => 16000,
			'timeout'           => 90,
		);

		$settings = get_option( 'sitelang_ai_settings', array() );
		$settings = array_merge( $defaults, is_array( $settings ) ? $settings : array() );

		$settings['timeout']           = max( 20, min( 120, absint( $settings['timeout'] ) ) );
		$settings['max_output_tokens'] = max( 1000, min( 16000, absint( $settings['max_output_tokens'] ) ) );
		$settings['temperature']       = max( 0, min( 2, (float) $settings['temperature'] ) );
		$allowed_efforts               = array( 'none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max' );
		$settings['reasoning_effort']  = in_array( $settings['reasoning_effort'], $allowed_efforts, true ) ? $settings['reasoning_effort'] : 'none';
		$allowed_models = (array) ( Plugin::instance()->entitlements->get_snapshot()['allowed_ai_models'] ?? array() );
		if ( ! empty( $allowed_models ) && ! in_array( $settings['model'], $allowed_models, true ) ) {
			$settings['model'] = sanitize_text_field( reset( $allowed_models ) );
		}

		return $settings;
	}

	/**
	 * Save AI settings.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return void
	 */
	public function save_settings( array $settings ) {
		$current = $this->get_settings();
		$model   = ! empty( $settings['model'] ) ? sanitize_text_field( $settings['model'] ) : $current['model'];

		if ( ! OpenAI_Model_Registry::get_model( $model ) && $model !== $current['model'] ) {
			$model = $current['model'];
		}
		$allowed_models = (array) ( Plugin::instance()->entitlements->get_snapshot()['allowed_ai_models'] ?? array() );
		if ( ! empty( $allowed_models ) && ! in_array( $model, $allowed_models, true ) ) {
			$model = sanitize_text_field( reset( $allowed_models ) );
		}

		$reasoning_effort = isset( $settings['reasoning_effort'] ) ? sanitize_key( $settings['reasoning_effort'] ) : $current['reasoning_effort'];
		if ( ! in_array( $reasoning_effort, array( 'none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max' ), true ) ) {
			$reasoning_effort = $current['reasoning_effort'];
		}

		update_option(
			'sitelang_ai_settings',
			array(
				'enabled'           => ! empty( $settings['enabled'] ) ? 1 : 0,
				'model'             => $model,
				'reasoning_effort'  => $reasoning_effort,
				'temperature'       => isset( $settings['temperature'] ) ? max( 0, min( 2, (float) $settings['temperature'] ) ) : (float) $current['temperature'],
				'max_output_tokens' => isset( $settings['max_output_tokens'] ) ? max( 1000, absint( $settings['max_output_tokens'] ) ) : absint( $current['max_output_tokens'] ),
				'timeout'           => isset( $settings['timeout'] ) ? max( 20, min( 120, absint( $settings['timeout'] ) ) ) : absint( $current['timeout'] ),
			),
			false
		);
	}

	/**
	 * Available model choices for translation.
	 *
	 * @return array<string,string>
	 */
	public function get_model_choices() {
		$choices      = array();
		$allowed_models = array_flip( array_map( 'sanitize_text_field', (array) ( Plugin::instance()->entitlements->get_snapshot()['allowed_ai_models'] ?? array() ) ) );

		foreach ( OpenAI_Model_Registry::get_models() as $model_id => $model ) {
			if ( ! isset( $allowed_models[ $model_id ] ) ) {
				continue;
			}
			$label = sprintf(
				/* translators: 1: model label, 2: tier, 3: input price, 4: output price */
				__( '%1$s - %2$s ($%3$s input / $%4$s output per 1M)', 'sitelang' ),
				$model['label'],
				$model['tier'],
				$this->format_price( $model['input_price'] ),
				$this->format_price( $model['output_price'] )
			);

			$choices[ $model_id ] = $label;
		}

		return $choices;
	}

	/**
	 * Expose the vetted registry to the admin UI and diagnostics.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_model_registry() {
		return OpenAI_Model_Registry::get_models();
	}

	/**
	 * Format registry pricing without unnecessary trailing zeros.
	 *
	 * @param float $price Price per one million tokens.
	 * @return string
	 */
	private function format_price( $price ) {
		return rtrim( rtrim( number_format( (float) $price, 3, '.', '' ), '0' ), '.' );
	}

	/**
	 * Read the last server-side model availability check.
	 *
	 * @return array{ids:array<int,string>,checked_at:string}
	 */
	public function get_model_availability() {
		$value = get_option( 'sitelang_openai_available_models', array() );
		$value = is_array( $value ) ? $value : array();
		$ids   = isset( $value['ids'] ) && is_array( $value['ids'] ) ? array_map( 'sanitize_text_field', $value['ids'] ) : array();

		return array(
			'ids'        => array_values( array_unique( $ids ) ),
			'checked_at' => isset( $value['checked_at'] ) ? sanitize_text_field( $value['checked_at'] ) : '',
		);
	}

	/**
	 * Refresh compatible models available to the configured OpenAI project.
	 *
	 * @param bool $force Ignore the twelve-hour cache.
	 * @return array{ids:array<int,string>,checked_at:string}|\WP_Error
	 */
	public function refresh_available_models( $force = false ) {
		return new \WP_Error( 'sitelang_ai_models_managed', __( 'Available models are selected and controlled by your SiteLang plan.', 'sitelang' ) );
	}

	/**
	 * Send a minimal request to verify model access and endpoint compatibility.
	 *
	 * @param string $model_id Model ID.
	 * @return string|\WP_Error
	 */
	public function test_model( $model_id ) {
		$model_id = sanitize_text_field( (string) $model_id );
		$current  = $this->get_settings();
		if ( ! OpenAI_Model_Registry::get_model( $model_id ) && $model_id !== $current['model'] ) {
			return new \WP_Error( 'sitelang_ai_unknown_model', __( 'Choose a vetted SiteLang translation model before testing.', 'sitelang' ) );
		}

		if ( '' === $this->get_api_key() && ! $this->license->is_gateway_active() ) {
			return new \WP_Error( 'sitelang_ai_missing_key', __( 'Save the translation service API key before testing a model.', 'sitelang' ) );
		}

		$current['model'] = $model_id;
		$body             = $this->build_responses_body(
			'Translate the supplied greeting into German. Return only the translated greeting.',
			'Hello',
			256,
			$current
		);
		$data = $this->perform_responses_request( $body, $current, false );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$output = trim( $this->extract_response_text( $data ) );
		if ( '' === $output ) {
			return new \WP_Error( 'sitelang_ai_model_test_empty', __( 'The model request succeeded but returned no readable text.', 'sitelang' ) );
		}

		return sprintf(
			/* translators: %s: model ID */
			__( 'Model test succeeded for %s using the Responses API.', 'sitelang' ),
			$model_id
		);
	}

	/**
	 * Store API key in a separate non-autoloaded option.
	 *
	 * @param string $api_key API key.
	 * @return void
	 */
	public function save_api_key( $api_key ) {
		// Provider keys are managed only by the separate SiteLang gateway.
		return;
	}

	/**
	 * Get API key from wp-config constant or option.
	 *
	 * @return string
	 */
	public function get_api_key() {
		return '';
	}

	/**
	 * Whether AI translation can run.
	 *
	 * @return bool
	 */
	public function is_configured() {
		$settings = $this->get_settings();
		return ! empty( $settings['enabled'] ) && $this->license->is_gateway_active();
	}

	/**
	 * Direct customer-held provider keys are a temporary migration path only.
	 * Commercial installs must use the managed SiteLang gateway.
	 *
	 * @return bool
	 */
	public function allows_legacy_direct_openai() {
		return false;
	}

	/**
	 * Translate a small map of plain UI strings using the configured model.
	 *
	 * @param array<string,string> $strings Strings keyed by stable identifier.
	 * @param string               $language_code Target language code.
	 * @return array<string,string>|\WP_Error
	 */
	public function translate_strings( array $strings, $language_code ) {
		$language_code = $this->languages->sanitize_code( $language_code );
		$language      = $this->languages->get_language( $language_code );

		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'sitelang_ai_not_configured', __( 'Automatic translation is not configured yet.', 'sitelang' ) );
		}

		if ( ! $language || $language_code === $this->languages->get_default_code() ) {
			return new \WP_Error( 'sitelang_ai_invalid_language', __( 'Choose an enabled translated language.', 'sitelang' ) );
		}

		$fields = array();
		foreach ( $strings as $key => $value ) {
			$key   = sanitize_key( $key );
			$value = is_string( $value ) ? trim( $value ) : '';
			if ( '' !== $key && '' !== $value ) {
				$fields[ $key ] = $value;
			}
		}

		if ( empty( $fields ) ) {
			return new \WP_Error( 'sitelang_ai_no_text', __( 'No translatable text was provided.', 'sitelang' ) );
		}

		$this->active_translation_id = 0;
		return $this->translate_text_map( $fields, $language_code, $language );
	}

	/**
	 * Queue background translation job.
	 *
	 * @param int    $original_id Original post ID.
	 * @param int    $translation_id Translation post ID.
	 * @param string $language_code Language code.
	 * @return true|\WP_Error
	 */
	public function enqueue_translation_job( $original_id, $translation_id, $language_code ) {
		$original_id    = absint( $original_id );
		$translation_id = absint( $translation_id );
		$language_code  = $this->languages->sanitize_code( $language_code );

		$entitlements = Plugin::instance()->entitlements;
		if ( ! $entitlements->allows( 'ai_translation' ) ) {
			return new \WP_Error( 'sitelang_ai_not_entitled', __( 'AI translation is not included in the current plan. Existing published translations remain available.', 'sitelang' ) );
		}
		$source_post = get_post( $original_id );
		if ( $source_post && get_post_meta( $original_id, '_elementor_data', true ) && ! $entitlements->allows( 'elementor_translation' ) ) {
			return new \WP_Error( 'sitelang_elementor_not_entitled', __( 'Elementor translation is not included in the current plan.', 'sitelang' ) );
		}
		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'sitelang_ai_not_configured', __( 'Automatic translation is not configured yet.', 'sitelang' ) );
		}

		if ( ! $original_id || ! $translation_id || '' === $language_code ) {
			return new \WP_Error( 'sitelang_ai_invalid_job', __( 'Invalid translation job payload.', 'sitelang' ) );
		}

		$current      = $this->get_job_progress( $translation_id );
		$existing_job = $this->get_job_payload( $translation_id );
		if ( 'failed' === $current['state'] && $this->can_resume_failed_job( $existing_job, $original_id, $translation_id, $language_code ) ) {
			$size_failure = 'sitelang_ai_request_too_large' === ( $existing_job['last_error_code'] ?? '' ) || false !== strpos( (string) $current['message'], 'too much markup to send safely' );
			if ( $size_failure ) {
				$existing_job = $this->rebuild_failed_size_job( $existing_job, $original_id, $translation_id, $language_code );
				if ( is_wp_error( $existing_job ) ) {
					return $existing_job;
				}
				$this->save_job_payload( $translation_id, $existing_job );
			}
			$this->update_job_progress(
				$translation_id,
				$size_failure ? 1 : max( 1, absint( $current['progress'] ) ),
				'queued',
				$size_failure
					? __( 'Refreshing remaining chunks and continuing from completed content.', 'sitelang' )
					: __( 'Resuming the failed translation from its last completed chunk.', 'sitelang' )
			);
			$this->schedule_step( $translation_id, 1 );
			$this->maybe_kick_worker();

			return true;
		}

		$job = $this->prepare_translation_job( $original_id, $translation_id, $language_code );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$this->reset_usage( $translation_id );
		$this->save_job_payload( $translation_id, $job );
		$this->update_job_progress( $translation_id, 1, 'queued', __( 'Queued for background translation.', 'sitelang' ) );
		$this->schedule_step( $translation_id, 1 );
		$this->maybe_kick_worker();

		return true;
	}

	/** Send an explicitly allowed operation through the managed gateway. */
	public function managed_request( array $body, $operation, $timeout = 90 ) {
		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'sitelang_ai_gateway_required', __( 'Activate a SiteLang managed-AI plan before requesting AI suggestions.', 'sitelang' ) );
		}
		$body['sitelang_operation'] = sanitize_key( $operation );
		return $this->license->proxy_request( $body, $timeout, $operation );
	}

	/**
	 * Check whether a failed single-pass job can safely continue from its checkpoint.
	 *
	 * @param array<string,mixed> $job Job payload.
	 * @param int                 $original_id Original post ID.
	 * @param int                 $translation_id Translation post ID.
	 * @param string              $language_code Language code.
	 * @return bool
	 */
	private function can_resume_failed_job( array $job, $original_id, $translation_id, $language_code ) {
		if (
			empty( $job ) ||
			empty( $job['single_pass'] ) ||
			absint( $job['version'] ?? 0 ) < 3 ||
			absint( $job['original_id'] ?? 0 ) !== absint( $original_id ) ||
			absint( $job['translation_id'] ?? 0 ) !== absint( $translation_id ) ||
			$this->languages->sanitize_code( $job['language_code'] ?? '' ) !== $language_code ||
			'translate' !== ( $job['phase'] ?? '' ) ||
			empty( $job['translation_chunks'] ) ||
			! is_array( $job['translation_chunks'] )
		) {
			return false;
		}

		$index = absint( $job['translation_index'] ?? 0 );
		if ( $index >= count( $job['translation_chunks'] ) || ! isset( $job['translated'] ) || ! is_array( $job['translated'] ) ) {
			return false;
		}

		$original = get_post( $original_id );
		$created  = ! empty( $job['created_at'] ) ? strtotime( (string) $job['created_at'] ) : false;
		$modified = $original && ! empty( $original->post_modified ) ? strtotime( (string) $original->post_modified ) : false;

		return false !== $created && false !== $modified && $modified <= $created;
	}

	/** Rebuild a failed oversized job with current chunking while retaining completed fields. */
	private function rebuild_failed_size_job( array $existing, $original_id, $translation_id, $language_code ) {
		$completed_keys = array();
		$completed_upto = absint( $existing['translation_index'] ?? 0 );
		foreach ( array_slice( (array) $existing['translation_chunks'], 0, $completed_upto ) as $chunk ) {
			if ( is_array( $chunk ) ) {
				$completed_keys = array_merge( $completed_keys, array_keys( $chunk ) );
			}
		}

		$options = array(
			'elementor_only'        => ! empty( $existing['elementor_only'] ),
			'review_only'           => ! empty( $existing['review_only'] ),
			'elementor_element_ids' => isset( $existing['elementor_element_ids'] ) && is_array( $existing['elementor_element_ids'] ) ? $existing['elementor_element_ids'] : array(),
		);
		$rebuilt = $this->prepare_translation_job( $original_id, $translation_id, $language_code, $options );
		if ( is_wp_error( $rebuilt ) ) {
			return $rebuilt;
		}

		$previously_translated = isset( $existing['translated'] ) && is_array( $existing['translated'] ) ? $existing['translated'] : array();
		$eligible_keys         = array_fill_keys( $completed_keys, true );
		$valid_keys            = array();
		foreach ( $rebuilt['translation_chunks'] as $chunk ) {
			if ( is_array( $chunk ) ) {
				$valid_keys = array_merge( $valid_keys, array_keys( $chunk ) );
			}
		}
		$valid_key_lookup   = array_fill_keys( $valid_keys, true );
		$eligible_keys      = array_intersect_key( $eligible_keys, $valid_key_lookup );
		$rebuilt['translated'] = array_intersect_key( $previously_translated, $eligible_keys );
		$rebuilt['translation_index'] = 0;
		foreach ( $rebuilt['translation_chunks'] as $index => $chunk ) {
			if ( ! is_array( $chunk ) || ! empty( array_diff_key( $chunk, $rebuilt['translated'] ) ) ) {
				$rebuilt['translation_index'] = (int) $index;
				break;
			}
			$rebuilt['translation_index'] = (int) $index + 1;
		}

		return $rebuilt;
	}

	/**
	 * Queue a targeted Elementor-only repair for an existing translation.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return true|\WP_Error
	 */
	public function enqueue_elementor_repair_job( $translation_id ) {
		if ( ! Plugin::instance()->entitlements->allows( 'elementor_translation' ) || ! Plugin::instance()->entitlements->allows( 'ai_translation' ) ) {
			return new \WP_Error( 'sitelang_elementor_not_entitled', __( 'Elementor AI translation is not included in the current plan.', 'sitelang' ) );
		}
		$translation_id = absint( $translation_id );
		$row            = $this->mapping->get_by_translation_id( $translation_id );

		if ( ! $row ) {
			return new \WP_Error( 'sitelang_ai_missing_mapping', __( 'The selected translation could not be found.', 'sitelang' ) );
		}

		$job = $this->prepare_translation_job( (int) $row->original_id, (int) $row->translation_id, (string) $row->language_code, array( 'elementor_only' => true ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$this->reset_usage( $translation_id );
		$this->save_job_payload( $translation_id, $job );
		$this->update_job_progress( $translation_id, 1, 'queued', __( 'Queued Elementor description repair.', 'sitelang' ) );
		$this->schedule_step( $translation_id, 1 );
		$this->maybe_kick_worker();

		return true;
	}

	/**
	 * Queue a targeted Elementor translation for selected element IDs.
	 *
	 * @param int               $translation_id Translation post ID.
	 * @param array<int,string> $element_ids Elementor element IDs.
	 * @return true|\WP_Error
	 */
	public function enqueue_elementor_selection_job( $translation_id, array $element_ids ) {
		$translation_id = absint( $translation_id );
		$row            = $this->mapping->get_by_translation_id( $translation_id );
		$element_ids    = array_values( array_unique( array_filter( array_map( 'sanitize_key', $element_ids ) ) ) );

		if ( ! $row ) {
			return new \WP_Error( 'sitelang_ai_missing_mapping', __( 'The selected translation could not be found.', 'sitelang' ) );
		}

		if ( empty( $element_ids ) ) {
			return new \WP_Error( 'sitelang_ai_missing_element', __( 'No Elementor element was selected for translation.', 'sitelang' ) );
		}

		$job = $this->prepare_translation_job(
			(int) $row->original_id,
			(int) $row->translation_id,
			(string) $row->language_code,
			array(
				'elementor_only'        => true,
				'elementor_element_ids' => $element_ids,
			)
		);

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$this->reset_usage( $translation_id );
		$this->save_job_payload( $translation_id, $job );
		$this->update_job_progress( $translation_id, 1, 'queued', __( 'Queued selected Elementor element translation.', 'sitelang' ) );
		$this->schedule_step( $translation_id, 1 );
		$this->maybe_kick_worker();

		return true;
	}

	/**
	 * Queue a review-only translation for an existing translated product.
	 *
	 * @param int $translation_id Translated product ID.
	 * @return true|\WP_Error
	 */
	public function enqueue_review_translation_job( $translation_id ) {
		if ( ! Plugin::instance()->entitlements->allows( 'review_translation' ) || ! Plugin::instance()->entitlements->allows( 'ai_translation' ) ) {
			return new \WP_Error( 'sitelang_reviews_not_entitled', __( 'AI review translation is not included in the current plan.', 'sitelang' ) );
		}
		$translation_id = absint( $translation_id );
		$row            = $this->mapping->get_by_translation_id( $translation_id );

		if ( ! $row || 'product' !== get_post_type( (int) $row->original_id ) || 'product' !== get_post_type( $translation_id ) ) {
			return new \WP_Error( 'sitelang_ai_invalid_review_product', __( 'Choose an existing translated product before translating reviews.', 'sitelang' ) );
		}

		$current = $this->get_job_progress( $translation_id );
		if ( in_array( $current['state'], array( 'queued', 'processing', 'polishing' ), true ) ) {
			return new \WP_Error( 'sitelang_ai_job_active', __( 'A translation job is already running for this product. Wait for it to finish before translating reviews.', 'sitelang' ) );
		}

		$job = $this->prepare_translation_job(
			(int) $row->original_id,
			$translation_id,
			(string) $row->language_code,
			array( 'review_only' => true )
		);

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$this->reset_usage( $translation_id );
		$this->save_job_payload( $translation_id, $job );
		$this->update_job_progress( $translation_id, 1, 'queued', __( 'Queued product review translation.', 'sitelang' ) );
		$this->schedule_step( $translation_id, 1 );
		$this->maybe_kick_worker();

		return true;
	}

	/**
	 * Process one queued translation job.
	 *
	 * @param int    $original_id Original post ID.
	 * @param int    $translation_id Translation post ID.
	 * @param string $language_code Language code.
	 * @return void
	 */
	public function process_translation_job( $original_id, $translation_id, $language_code ) {
		$original_id    = absint( $original_id );
		$translation_id = absint( $translation_id );
		$language_code  = $this->languages->sanitize_code( $language_code );

		if ( ! $original_id || ! $translation_id || '' === $language_code ) {
			return;
		}

		$current = $this->get_job_progress( $translation_id );
		if ( in_array( $current['state'], array( 'complete', 'failed' ), true ) && empty( $this->get_job_payload( $translation_id ) ) ) {
			return;
		}

		$job = $this->get_job_payload( $translation_id );
		if ( empty( $job ) ) {
			$job = $this->prepare_translation_job( $original_id, $translation_id, $language_code );
			if ( is_wp_error( $job ) ) {
				$this->update_job_progress( $translation_id, 0, 'failed', $job->get_error_message() );
				return;
			}
			$this->reset_usage( $translation_id );
			$this->save_job_payload( $translation_id, $job );
		}

		$this->process_translation_step( $translation_id );
	}

	/**
	 * Process one small translation step.
	 *
	 * Each run normally performs one OpenAI request, then schedules the next
	 * step. A bounded affected-chunk retry can add a request after hard response
	 * validation failures. This keeps shared hosting requests short and makes
	 * progress recoverable if one request dies.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function process_translation_step( $translation_id ) {
		$translation_id = absint( $translation_id );
		if ( ! $translation_id ) {
			return new \WP_Error( 'sitelang_ai_invalid_step', __( 'Invalid translation step.', 'sitelang' ) );
		}

		$current = $this->get_job_progress( $translation_id );
		if ( in_array( $current['state'], array( 'complete', 'failed' ), true ) && empty( $this->get_job_payload( $translation_id ) ) ) {
			return $current;
		}

		$lock_key = 'sitelang_ai_step_lock_' . $translation_id;
		if ( get_transient( $lock_key ) ) {
			return $this->get_job_progress( $translation_id );
		}

		set_transient( $lock_key, 1, 90 );
		$this->active_translation_id = $translation_id;
		$this->merchant_safety_rewrite_count = 0;

		try {
			$job = $this->get_job_payload( $translation_id );
			if ( empty( $job ) ) {
				$row = $this->mapping->get_by_translation_id( $translation_id );
				if ( ! $row ) {
					return new \WP_Error( 'sitelang_ai_missing_job', __( 'The translation job could not be found.', 'sitelang' ) );
				}

				$job = $this->prepare_translation_job( (int) $row->original_id, (int) $row->translation_id, (string) $row->language_code );
				if ( is_wp_error( $job ) ) {
					$this->update_job_progress( $translation_id, 0, 'failed', $job->get_error_message() );
					return $job;
				}
				$this->reset_usage( $translation_id );
			}

			$language = $this->languages->get_language( $job['language_code'] );
			$this->active_operation = ! empty( $job['review_only'] ) ? 'translate_reviews' : ( ! empty( $job['elementor_only'] ) || ! empty( $job['elementor_paths'] ) ? 'translate_elementor' : 'translate_content' );
			if ( ! $language ) {
				$error = new \WP_Error( 'sitelang_ai_missing_language', __( 'The target language is no longer enabled.', 'sitelang' ) );
				$this->update_job_progress( $translation_id, 0, 'failed', $error->get_error_message() );
				return $error;
			}

			$phase = isset( $job['phase'] ) ? sanitize_key( $job['phase'] ) : 'translate';
			$single_pass = ! empty( $job['single_pass'] ) || ( isset( $job['version'] ) && absint( $job['version'] ) >= 3 );

			if ( 'translate' === $phase ) {
				$chunks = isset( $job['translation_chunks'] ) && is_array( $job['translation_chunks'] ) ? $job['translation_chunks'] : array();
				$index  = isset( $job['translation_index'] ) ? absint( $job['translation_index'] ) : 0;

				if ( $index < count( $chunks ) ) {
					$translate_phase = $single_pass ? 'translate_polish' : 'translate';
					$translate_label = $single_pass ? __( 'Translating and polishing content...', 'sitelang' ) : __( 'Translating content...', 'sitelang' );
					$this->update_job_progress( $translation_id, $this->step_progress( $translate_phase, $index, count( $chunks ) ), 'processing', $translate_label );
					$result = $this->translate_chunk_resilient( $chunks[ $index ], $job['language_code'], $language, 0, 'request_translation_chunk' );
					if ( is_wp_error( $result ) ) {
						$job['last_error_code'] = $result->get_error_code();
						$this->save_job_payload( $translation_id, $job );
						$current_progress = $this->get_job_progress( $translation_id );
						$this->update_job_progress(
							$translation_id,
							max( 1, absint( $current_progress['progress'] ?? 0 ) ),
							'failed',
							sprintf(
								/* translators: %s: validation or API error */
								__( 'Translation failed: %s', 'sitelang' ),
								$result->get_error_message()
							)
						);
						return $result;
					}

					$job['translated']        = array_merge( isset( $job['translated'] ) && is_array( $job['translated'] ) ? $job['translated'] : array(), $result );
					$job['translation_index'] = $index + 1;
					$this->save_job_payload( $translation_id, $job );
					$this->update_job_progress( $translation_id, $this->step_progress( $translate_phase, $index + 1, count( $chunks ) ), 'processing', $translate_label );
					$this->schedule_step( $translation_id, 1 );
					return $this->get_job_progress( $translation_id );
				}

				if ( $single_pass ) {
					$job['phase'] = 'apply';
					$this->save_job_payload( $translation_id, $job );
					$this->update_job_progress( $translation_id, 90, 'processing', __( 'Saving translated content...', 'sitelang' ) );
					$this->schedule_step( $translation_id, 1 );
					return $this->get_job_progress( $translation_id );
				}

				// Version 2 jobs retain their original second-pass lifecycle when resumed.
				$job['phase']         = 'polish';
				$job['polish_index']  = 0;
				$job['polish_chunks'] = $this->chunk_fields( isset( $job['translated'] ) && is_array( $job['translated'] ) ? $job['translated'] : array(), self::POLISH_CHUNK_CHARS );
				$this->save_job_payload( $translation_id, $job );
				$this->update_job_progress( $translation_id, 60, 'polishing', __( 'Polishing translation for native tone...', 'sitelang' ) );
				$this->schedule_step( $translation_id, 1 );
				return $this->get_job_progress( $translation_id );
			}

			if ( 'polish' === $phase ) {
				$chunks = isset( $job['polish_chunks'] ) && is_array( $job['polish_chunks'] ) ? $job['polish_chunks'] : array();
				$index  = isset( $job['polish_index'] ) ? absint( $job['polish_index'] ) : 0;

				if ( $index < count( $chunks ) ) {
					$this->update_job_progress( $translation_id, $this->step_progress( 'polish', $index, count( $chunks ) ), 'polishing', __( 'Polishing translation for native tone...', 'sitelang' ) );
					$result = $this->translate_chunk_resilient( $chunks[ $index ], $job['language_code'], $language, 0, 'request_polish_chunk' );
					if ( is_wp_error( $result ) ) {
						$job['phase']          = 'apply';
						$job['polish_warning'] = $result->get_error_message();
						$this->save_job_payload( $translation_id, $job );
						$this->update_job_progress( $translation_id, 88, 'processing', __( 'Polish response was unreadable, so SiteLang is saving the translated text without the extra polish pass.', 'sitelang' ) );
						$this->schedule_step( $translation_id, 1 );
						return $this->get_job_progress( $translation_id );
					}

					$job['polished']     = array_merge( isset( $job['polished'] ) && is_array( $job['polished'] ) ? $job['polished'] : array(), $result );
					$job['polish_index'] = $index + 1;
					$this->save_job_payload( $translation_id, $job );
					$this->update_job_progress( $translation_id, $this->step_progress( 'polish', $index + 1, count( $chunks ) ), 'polishing', __( 'Polishing translation for native tone...', 'sitelang' ) );
					$this->schedule_step( $translation_id, 1 );
					return $this->get_job_progress( $translation_id );
				}

				$job['phase'] = 'apply';
				$this->save_job_payload( $translation_id, $job );
				$this->update_job_progress( $translation_id, 90, 'processing', __( 'Saving translated content...', 'sitelang' ) );
				$this->schedule_step( $translation_id, 1 );
				return $this->get_job_progress( $translation_id );
			}

			$result = $this->apply_translation_job( $job );
			if ( is_wp_error( $result ) ) {
				$this->update_job_progress( $translation_id, 0, 'failed', $result->get_error_message() );
				return $result;
			}

			delete_post_meta( $translation_id, '_sitelang_ai_job_payload' );
			if ( ! empty( $job['review_only'] ) ) {
				update_post_meta( $translation_id, '_sitelang_ai_reviews_translated_at', current_time( 'mysql' ) );
				$completion_message = __( 'Product reviews translated successfully.', 'sitelang' );
			} else {
				$inherit = (bool) get_post_meta( $translation_id, '_sitelang_inherit_product_data', true );
				$this->mapping->update_translation_meta( $translation_id, 'complete', $inherit );
				update_post_meta( $translation_id, '_sitelang_ai_translated_at', current_time( 'mysql' ) );
				do_action( 'sitelang_ai_translation_applied', $translation_id, (int) $job['original_id'], (string) $job['language_code'] );
				if ( empty( $job['elementor_only'] ) ) {
					do_action( 'sitelang_ai_full_translation_applied', $translation_id, (int) $job['original_id'], (string) $job['language_code'] );
				}
				$completion_message = 'product' === get_post_type( (int) $job['original_id'] )
					? __( 'Translation finished and was saved as a draft for review.', 'sitelang' )
					: __( 'Translation finished and auto-published.', 'sitelang' );
			}
			$this->update_job_progress( $translation_id, 100, 'complete', $completion_message );

			return $this->get_job_progress( $translation_id );
		} finally {
			delete_transient( $lock_key );
			$this->active_translation_id = 0;
		}
	}

	/**
	 * Build a resumable translation job payload.
	 *
	 * @param int    $original_id Original post ID.
	 * @param int    $translation_id Translation post ID.
	 * @param string $language_code Language code.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function prepare_translation_job( $original_id, $translation_id, $language_code, array $options = array() ) {
		$original    = get_post( $original_id );
		$translation = get_post( $translation_id );
		$language    = $this->languages->get_language( $language_code );

		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'sitelang_ai_not_configured', __( 'Automatic translation is not configured yet.', 'sitelang' ) );
		}

		if ( ! $original || ! $translation || ! $language ) {
			return new \WP_Error( 'sitelang_ai_invalid_translation', __( 'The selected translation could not be found.', 'sitelang' ) );
		}

		$fields             = array();
		$elementor_paths    = array();
		$product_tag_fields = array();
		$review_fields      = array();
		$elementor_data     = $this->get_source_elementor_data( $original_id, $translation_id );

		$elementor_only = ! empty( $options['elementor_only'] );
		$review_only    = ! empty( $options['review_only'] );
		$elementor_element_ids = ! empty( $options['elementor_element_ids'] ) && is_array( $options['elementor_element_ids'] )
			? array_values( array_unique( array_filter( array_map( 'sanitize_key', $options['elementor_element_ids'] ) ) ) )
			: array();

		if ( ! $elementor_only && ! $review_only ) {
			$this->add_field( $fields, 'post_title', $original->post_title );
			$this->add_field( $fields, 'post_excerpt', $original->post_excerpt );
			$this->add_field( $fields, 'post_content', $original->post_content );

			foreach ( $this->seo_meta_keys as $meta_key ) {
				$this->add_field( $fields, 'meta:' . $meta_key, get_post_meta( $original_id, $meta_key, true ) );
			}

			if ( 'product' === $original->post_type ) {
				$product_tag_fields = $this->collect_product_tag_fields( $fields, $original_id );
			}
		} elseif ( $elementor_only && empty( $elementor_element_ids ) ) {
			$this->add_field( $fields, 'post_content', $original->post_content );
		}

		if ( 'product' === $original->post_type && ! $elementor_only ) {
			if ( Plugin::instance()->entitlements->allows( 'review_translation' ) ) {
				$review_fields = $this->review_translations->collect_fields( $fields, $original_id );
			}
		}

		if ( is_array( $elementor_data ) && ! $review_only ) {
			$this->collect_elementor_texts( $elementor_data, array(), $fields, $elementor_paths, $elementor_element_ids );
		}

		if ( empty( $fields ) ) {
			if ( $review_only ) {
				return new \WP_Error( 'sitelang_ai_no_reviews', __( 'This product has no approved reviews to translate.', 'sitelang' ) );
			}
			return new \WP_Error( 'sitelang_ai_no_text', $elementor_only ? __( 'No translatable Elementor text was found in this item.', 'sitelang' ) : __( 'No translatable text was found in this item.', 'sitelang' ) );
		}

		$prepared_fields = $this->split_large_fields( $fields, self::TRANSLATION_FIELD_CHARS );

		return array(
			'version'            => 3,
			'single_pass'        => 1,
			'original_id'        => absint( $original_id ),
			'translation_id'     => absint( $translation_id ),
			'language_code'      => $this->languages->sanitize_code( $language_code ),
			'content_type'       => sanitize_key( $original->post_type ),
			'phase'              => 'translate',
			'translation_index'  => 0,
			'polish_index'       => 0,
			'translation_chunks' => $this->chunk_fields( $prepared_fields['fields'], self::TRANSLATION_CHUNK_CHARS ),
			'polish_chunks'      => array(),
			'translated'         => array(),
			'polished'           => array(),
			'field_part_map'     => $prepared_fields['part_map'],
			'product_tag_fields' => $product_tag_fields,
			'sync_product_tags'  => 'product' === $original->post_type && ! $elementor_only && ! $review_only ? 1 : 0,
			'review_fields'      => $review_fields,
			'sync_product_reviews' => 'product' === $original->post_type && ! $elementor_only ? 1 : 0,
			'review_only'        => $review_only ? 1 : 0,
			'preserve_slug'      => $this->is_existing_translation( $translation_id ) ? 1 : 0,
			'elementor_paths'       => $elementor_paths,
			'elementor_only'        => $elementor_only ? 1 : 0,
			'elementor_element_ids' => $elementor_element_ids,
			'created_at'            => current_time( 'mysql' ),
		);
	}

	/**
	 * Save a translation job payload.
	 *
	 * @param int                 $translation_id Translation post ID.
	 * @param array<string,mixed> $job Job payload.
	 * @return void
	 */
	private function save_job_payload( $translation_id, array $job ) {
		update_post_meta( absint( $translation_id ), '_sitelang_ai_job_payload', wp_slash( wp_json_encode( $job, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
	}

	/**
	 * Read a translation job payload.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return array<string,mixed>
	 */
	private function get_job_payload( $translation_id ) {
		$raw = get_post_meta( absint( $translation_id ), '_sitelang_ai_job_payload', true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Schedule the next small translation step.
	 *
	 * @param int $translation_id Translation post ID.
	 * @param int $delay Delay in seconds.
	 * @return void
	 */
	private function schedule_step( $translation_id, $delay = 1 ) {
		$translation_id = absint( $translation_id );
		if ( ! $translation_id ) {
			return;
		}

		$args = array( $translation_id );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			$action_id = as_enqueue_async_action( 'sitelang_process_ai_translation_step', $args, 'sitelang-wc', true );
			update_post_meta( $translation_id, '_sitelang_ai_job_action_id', absint( $action_id ) );
			return;
		}

		if ( ! wp_next_scheduled( 'sitelang_process_ai_translation_step', $args ) ) {
			wp_schedule_single_event( time() + max( 1, absint( $delay ) ), 'sitelang_process_ai_translation_step', $args );
		}
	}

	/**
	 * Convert step index to a human-friendly progress value.
	 *
	 * @param string $phase Phase.
	 * @param int    $index Completed index.
	 * @param int    $total Total items.
	 * @return int
	 */
	private function step_progress( $phase, $index, $total ) {
		$total = max( 1, absint( $total ) );
		$ratio = max( 0, min( 1, absint( $index ) / $total ) );

		if ( 'polish' === $phase ) {
			return (int) round( 60 + ( 25 * $ratio ) );
		}

		if ( 'translate_polish' === $phase ) {
			return (int) round( 5 + ( 80 * $ratio ) );
		}

		return (int) round( 5 + ( 50 * $ratio ) );
	}

	/**
	 * Save translated values back to the linked post.
	 *
	 * @param array<string,mixed> $job Job payload.
	 * @return true|\WP_Error
	 */
	private function apply_translation_job( array $job ) {
		$original_id    = isset( $job['original_id'] ) ? absint( $job['original_id'] ) : 0;
		$translation_id = isset( $job['translation_id'] ) ? absint( $job['translation_id'] ) : 0;
		$language_code  = isset( $job['language_code'] ) ? $this->languages->sanitize_code( $job['language_code'] ) : '';
		$original       = get_post( $original_id );
		$translation    = get_post( $translation_id );

		if ( ! $original || ! $translation || '' === $language_code ) {
			return new \WP_Error( 'sitelang_ai_invalid_apply', __( 'Could not apply the translation because the source or target post is missing.', 'sitelang' ) );
		}

		$translated    = isset( $job['translated'] ) && is_array( $job['translated'] ) ? $job['translated'] : array();
		$polished      = isset( $job['polished'] ) && is_array( $job['polished'] ) ? $job['polished'] : array();
		$elementor_only = ! empty( $job['elementor_only'] );
		$review_only    = ! empty( $job['review_only'] );
		if ( ! $review_only && ! empty( $polished ) ) {
			$translated = array_merge( $translated, $polished );
			update_post_meta( $translation_id, '_sitelang_ai_polished_at', current_time( 'mysql' ) );
		} elseif ( ! $review_only && ! empty( $job['polish_warning'] ) ) {
			update_post_meta( $translation_id, '_sitelang_ai_polish_warning', sanitize_text_field( $job['polish_warning'] ) );
		} elseif ( ! $review_only && ( ! empty( $job['single_pass'] ) || ( isset( $job['version'] ) && absint( $job['version'] ) >= 3 ) ) ) {
			update_post_meta( $translation_id, '_sitelang_ai_polished_at', current_time( 'mysql' ) );
			delete_post_meta( $translation_id, '_sitelang_ai_polish_warning' );
		}

		$translated = $this->recombine_split_fields( $translated, isset( $job['field_part_map'] ) && is_array( $job['field_part_map'] ) ? $job['field_part_map'] : array() );
		$translated = $this->apply_language_post_fixes( $translated, $language_code );

		$is_product = 'product' === $original->post_type;
		$post_update = array( 'ID' => $translation_id );
		if ( ! $review_only ) {
			$post_update['post_status'] = $is_product ? 'draft' : 'publish';
		}

		if ( ! $elementor_only && ! $review_only && isset( $translated['post_title'] ) ) {
			$post_update['post_title'] = $translated['post_title'];
			if ( empty( $job['preserve_slug'] ) && $this->should_update_translation_slug( $original, $translation, $language_code ) ) {
				$post_update['post_name'] = sanitize_title( $translated['post_title'] );
			}
		}
		if ( ! $elementor_only && ! $review_only && isset( $translated['post_excerpt'] ) ) {
			$post_update['post_excerpt'] = $translated['post_excerpt'];
		}
		if ( ! $review_only && isset( $translated['post_content'] ) ) {
			$post_update['post_content'] = $translated['post_content'];
		}

		if ( count( $post_update ) > 1 ) {
			$updated = wp_update_post( wp_slash( $post_update ), true );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		if ( $is_product && ! empty( $job['sync_product_tags'] ) ) {
			$this->apply_translated_product_tags(
				$translation_id,
				$language_code,
				$translated,
				isset( $job['product_tag_fields'] ) && is_array( $job['product_tag_fields'] ) ? $job['product_tag_fields'] : array()
			);
		}

		if ( $is_product && ! empty( $job['sync_product_reviews'] ) ) {
			$this->review_translations->apply(
				$translation_id,
				$language_code,
				$translated,
				isset( $job['review_fields'] ) && is_array( $job['review_fields'] ) ? $job['review_fields'] : array()
			);
		}

		foreach ( $this->seo_meta_keys as $meta_key ) {
			$field_key = 'meta:' . $meta_key;
			if ( ! $elementor_only && ! $review_only && isset( $translated[ $field_key ] ) ) {
				update_post_meta( $translation_id, $meta_key, wp_slash( $translated[ $field_key ] ) );
			}
		}

		$elementor_data  = $review_only ? null : ( $elementor_only ? $this->get_source_elementor_data( $original_id, $translation_id ) : $this->get_elementor_data( $translation_id ) );
		$elementor_paths = isset( $job['elementor_paths'] ) && is_array( $job['elementor_paths'] ) ? $job['elementor_paths'] : array();
		if ( is_array( $elementor_data ) && ! empty( $elementor_paths ) ) {
			foreach ( $elementor_paths as $field_key => $path ) {
				if ( isset( $translated[ $field_key ] ) && is_array( $path ) ) {
					if ( isset( $path['__sitelang_mode'] ) ) {
						$this->apply_elementor_segment_translation( $elementor_data, $path, $translated[ $field_key ] );
					} else {
						$this->set_array_path( $elementor_data, $path, $translated[ $field_key ] );
					}
				}
			}

			$this->normalize_nested_strings_for_language( $elementor_data, $language_code );
			if ( $this->languages->is_rtl( $language_code ) ) {
				$this->mark_rtl_elementor_sections_responsive( $elementor_data );
			}
			update_post_meta( $translation_id, '_elementor_data', wp_slash( wp_json_encode( $elementor_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
			$this->regenerate_elementor_css( $translation_id );
		}

		$settings = $this->get_settings();
		if ( $review_only ) {
			update_post_meta( $translation_id, '_sitelang_ai_reviews_model', sanitize_text_field( $settings['model'] ) );
		} else {
			$this->save_merchant_safety_result( $translation_id );
			update_post_meta( $translation_id, '_sitelang_ai_model', sanitize_text_field( $settings['model'] ) );
		}
		$this->purge_translation_cache( $translation_id, $original_id, $language_code );

		return true;
	}

	/**
	 * Get compact token and cost telemetry for one translation.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return array<string,mixed>
	 */
	public function get_usage( $translation_id ) {
		$stored = get_post_meta( absint( $translation_id ), '_sitelang_ai_usage', true );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'model'          => isset( $stored['model'] ) ? sanitize_text_field( $stored['model'] ) : '',
			'requests'       => isset( $stored['requests'] ) ? absint( $stored['requests'] ) : 0,
			'retries'        => isset( $stored['retries'] ) ? absint( $stored['retries'] ) : 0,
			'input_tokens'   => isset( $stored['input_tokens'] ) ? absint( $stored['input_tokens'] ) : 0,
			'cached_tokens'  => isset( $stored['cached_tokens'] ) ? absint( $stored['cached_tokens'] ) : 0,
			'output_tokens'  => isset( $stored['output_tokens'] ) ? absint( $stored['output_tokens'] ) : 0,
			'reasoning_tokens' => isset( $stored['reasoning_tokens'] ) ? absint( $stored['reasoning_tokens'] ) : 0,
			'estimated_cost' => isset( $stored['estimated_cost'] ) ? max( 0, (float) $stored['estimated_cost'] ) : 0.0,
		);
	}

	/**
	 * Reset telemetry for a newly queued job.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return void
	 */
	private function reset_usage( $translation_id ) {
		$settings = $this->get_settings();
		update_post_meta(
			absint( $translation_id ),
			'_sitelang_ai_usage',
			array(
				'model'            => sanitize_text_field( $settings['model'] ),
				'requests'         => 0,
				'retries'          => 0,
				'input_tokens'     => 0,
				'cached_tokens'    => 0,
				'output_tokens'    => 0,
				'reasoning_tokens' => 0,
				'estimated_cost'   => 0.0,
			)
		);
	}

	/**
	 * Count an API request even when OpenAI omits usage metadata.
	 *
	 * @param string $model_id Model ID.
	 * @return void
	 */
	private function record_request_attempt( $model_id ) {
		if ( ! $this->active_translation_id ) {
			return;
		}

		$usage             = $this->get_usage( $this->active_translation_id );
		$usage['model']    = sanitize_text_field( $model_id );
		$usage['requests'] = absint( $usage['requests'] ) + 1;
		update_post_meta( $this->active_translation_id, '_sitelang_ai_usage', $usage );
	}

	/**
	 * Count a bounded retry for the active chunk.
	 *
	 * @return void
	 */
	private function record_retry() {
		if ( ! $this->active_translation_id ) {
			return;
		}

		$usage            = $this->get_usage( $this->active_translation_id );
		$usage['retries'] = absint( $usage['retries'] ) + 1;
		update_post_meta( $this->active_translation_id, '_sitelang_ai_usage', $usage );
	}

	/**
	 * Aggregate Responses API usage and an informational price estimate.
	 *
	 * @param array<string,mixed> $data API response.
	 * @param string              $model_id Model ID.
	 * @return void
	 */
	private function record_api_usage( array $data, $model_id ) {
		if ( ! $this->active_translation_id || empty( $data['usage'] ) || ! is_array( $data['usage'] ) ) {
			return;
		}

		$api_usage       = $data['usage'];
		$input_tokens    = isset( $api_usage['input_tokens'] ) ? absint( $api_usage['input_tokens'] ) : 0;
		$output_tokens   = isset( $api_usage['output_tokens'] ) ? absint( $api_usage['output_tokens'] ) : 0;
		$cached_tokens   = isset( $api_usage['input_tokens_details']['cached_tokens'] ) ? absint( $api_usage['input_tokens_details']['cached_tokens'] ) : 0;
		$reasoning_tokens = isset( $api_usage['output_tokens_details']['reasoning_tokens'] ) ? absint( $api_usage['output_tokens_details']['reasoning_tokens'] ) : 0;
		$usage            = $this->get_usage( $this->active_translation_id );
		$model            = OpenAI_Model_Registry::get_model( $model_id );
		$cost             = 0.0;

		if ( $model ) {
			$uncached_tokens = max( 0, $input_tokens - $cached_tokens );
			$cost = (
				( $uncached_tokens * (float) $model['input_price'] ) +
				( $cached_tokens * (float) $model['cached_input_price'] ) +
				( $output_tokens * (float) $model['output_price'] )
			) / 1000000;
		}

		$usage['model']            = sanitize_text_field( $model_id );
		$usage['input_tokens']    += $input_tokens;
		$usage['cached_tokens']   += $cached_tokens;
		$usage['output_tokens']   += $output_tokens;
		$usage['reasoning_tokens'] += $reasoning_tokens;
		$usage['estimated_cost']   = round( (float) $usage['estimated_cost'] + $cost, 8 );
		update_post_meta( $this->active_translation_id, '_sitelang_ai_usage', $usage );
	}

	/**
	 * Get translation job progress payload.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return array<string,mixed>
	 */
	public function get_job_progress( $translation_id ) {
		$translation_id = absint( $translation_id );
		$state          = (string) get_post_meta( $translation_id, '_sitelang_ai_job_state', true );
		$progress       = absint( get_post_meta( $translation_id, '_sitelang_ai_job_progress', true ) );
		$message        = sanitize_text_field( (string) get_post_meta( $translation_id, '_sitelang_ai_job_message', true ) );
		$updated_at     = (string) get_post_meta( $translation_id, '_sitelang_ai_job_updated_at', true );
		if ( preg_match( '/(?:not configured|mock driver cannot translate)/i', $message ) ) {
			$message = __( 'Automatic translation is not configured on this SiteLang service. Its local mock mode cannot translate real content. Configure the server-side translation provider and model cost rates, then retry. No translation was applied.', 'sitelang' );
		} else {
			$message = preg_replace( '/\s+[A-Za-z0-9._-]+\s*\|\s*\d+\s+requests\b.*$/i', '', $message );
			$message = preg_replace( '/\s*\|\s*\d+\s+(?:requests|input|output)\b.*$/i', '', $message );
			$message = preg_replace( '/\bOpenAI\b/i', __( 'translation service', 'sitelang' ), $message );
			$message = preg_replace( '/\bAI\s+translation\b/i', __( 'automatic translation', 'sitelang' ), $message );
			$message = preg_replace( '/\bAI\b/i', __( 'automatic', 'sitelang' ), $message );
		}

		if ( '' === $state ) {
			$state = 'idle';
		}

		return array(
			'state'      => sanitize_key( $state ),
			'progress'   => max( 0, min( 100, $progress ) ),
			'message'    => $message,
			'updated_at' => sanitize_text_field( $updated_at ),
		);
	}

	/**
	 * Nudge background workers to process pending actions.
	 *
	 * @return void
	 */
	public function maybe_kick_worker() {
		$lock_key = 'sitelang_ai_worker_kick_lock';
		if ( get_transient( $lock_key ) ) {
			return;
		}

		set_transient( $lock_key, 1, 10 );

		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Ensure cron fallback exists and is scheduled to run almost immediately.
	 *
	 * @param int    $original_id Original post ID.
	 * @param int    $translation_id Translation post ID.
	 * @param string $language_code Language code.
	 * @return void
	 */
	public function ensure_cron_fallback_for_payload( $original_id, $translation_id, $language_code ) {
		$original_id    = absint( $original_id );
		$translation_id = absint( $translation_id );
		$language_code  = $this->languages->sanitize_code( $language_code );
		if ( ! $original_id || ! $translation_id || '' === $language_code ) {
			return;
		}

		$args      = array( $original_id, $translation_id, $language_code );
		$scheduled = wp_next_scheduled( 'sitelang_process_ai_translation', $args );

		if ( $scheduled && (int) $scheduled > ( time() + 5 ) ) {
			wp_unschedule_event( $scheduled, 'sitelang_process_ai_translation', $args );
			$scheduled = false;
		}

		if ( ! $scheduled ) {
			wp_schedule_single_event( time() + 1, 'sitelang_process_ai_translation', $args );
		}
	}

	/**
	 * Ensure queued translation has a near-term cron fallback event.
	 *
	 * @param int $translation_id Translation ID.
	 * @return void
	 */
	public function ensure_cron_fallback_for_translation( $translation_id ) {
		$row = $this->mapping->get_by_translation_id( absint( $translation_id ) );
		if ( ! $row ) {
			return;
		}

		if ( ! empty( $this->get_job_payload( (int) $row->translation_id ) ) ) {
			$this->schedule_step( (int) $row->translation_id, 1 );
			return;
		}

		$this->ensure_cron_fallback_for_payload( (int) $row->original_id, (int) $row->translation_id, (string) $row->language_code );
	}

	/**
	 * Translate a linked translation post from its original.
	 *
	 * @param int    $original_id Original post ID.
	 * @param int    $translation_id Translation post ID.
	 * @param string $language_code Language code.
	 * @return true|\WP_Error
	 */
	public function translate_post( $original_id, $translation_id, $language_code, $progress_callback = null ) {
		$original_id    = absint( $original_id );
		$translation_id = absint( $translation_id );
		$language_code  = $this->languages->sanitize_code( $language_code );

		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'sitelang_ai_not_configured', __( 'Automatic translation is not configured yet.', 'sitelang' ) );
		}

		$original    = get_post( $original_id );
		$translation = get_post( $translation_id );
		$language    = $this->languages->get_language( $language_code );

		if ( ! $original || ! $translation || ! $language ) {
			return new \WP_Error( 'sitelang_ai_invalid_translation', __( 'The selected translation could not be found.', 'sitelang' ) );
		}

		$fields             = array();
		$elementor_paths    = array();
		$product_tag_fields = array();
		$review_fields      = array();
		$elementor_data     = $this->get_source_elementor_data( $original_id, $translation_id );
		$this->report_progress( $progress_callback, 10, 'processing', __( 'Collecting translatable content...', 'sitelang' ) );

		$this->add_field( $fields, 'post_title', $original->post_title );
		$this->add_field( $fields, 'post_excerpt', $original->post_excerpt );
		$this->add_field( $fields, 'post_content', $original->post_content );

		foreach ( $this->seo_meta_keys as $meta_key ) {
			$this->add_field( $fields, 'meta:' . $meta_key, get_post_meta( $original_id, $meta_key, true ) );
		}

		if ( 'product' === $original->post_type ) {
			$product_tag_fields = $this->collect_product_tag_fields( $fields, $original_id );
			if ( Plugin::instance()->entitlements->allows( 'review_translation' ) ) {
				$review_fields = $this->review_translations->collect_fields( $fields, $original_id );
			}
		}

		if ( is_array( $elementor_data ) ) {
			$this->collect_elementor_texts( $elementor_data, array(), $fields, $elementor_paths );
		}

		if ( empty( $fields ) ) {
			return new \WP_Error( 'sitelang_ai_no_text', __( 'No translatable text was found in this item.', 'sitelang' ) );
		}

		$this->active_translation_id = $translation_id;
		$this->merchant_safety_rewrite_count = 0;
		$this->reset_usage( $translation_id );
		$this->report_progress( $progress_callback, 30, 'processing', __( 'Translating and polishing content...', 'sitelang' ) );
		$translated = $this->translate_text_map( $fields, $language_code, $language, $progress_callback );
		if ( is_wp_error( $translated ) ) {
			$this->active_translation_id = 0;
			return $translated;
		}

		$this->report_progress( $progress_callback, 84, 'processing', __( 'Translation validated. Saving content...', 'sitelang' ) );
		update_post_meta( $translation_id, '_sitelang_ai_polished_at', current_time( 'mysql' ) );
		delete_post_meta( $translation_id, '_sitelang_ai_polish_warning' );

		$translated = $this->apply_language_post_fixes( $translated, $language_code );

		$is_product = 'product' === $original->post_type;
		$post_update = array(
			'ID' => $translation_id,
		);
		if ( $is_product ) {
			$post_update['post_status'] = 'draft';
		}
		if ( isset( $translated['post_title'] ) ) {
			$post_update['post_title'] = $translated['post_title'];
			if ( $this->should_update_translation_slug( $original, $translation, $language_code ) ) {
				$post_update['post_name'] = sanitize_title( $translated['post_title'] );
			}
		}
		if ( isset( $translated['post_excerpt'] ) ) {
			$post_update['post_excerpt'] = $translated['post_excerpt'];
		}
		if ( isset( $translated['post_content'] ) ) {
			$post_update['post_content'] = $translated['post_content'];
		}

		$this->report_progress( $progress_callback, 88, 'processing', __( 'Saving translated content...', 'sitelang' ) );
		$updated = wp_update_post( wp_slash( $post_update ), true );
		if ( is_wp_error( $updated ) ) {
			$this->active_translation_id = 0;
			return $updated;
		}

		if ( $is_product ) {
			$this->apply_translated_product_tags( $translation_id, $language_code, $translated, $product_tag_fields );
			$this->review_translations->apply( $translation_id, $language_code, $translated, $review_fields );
		}

		foreach ( $this->seo_meta_keys as $meta_key ) {
			$field_key = 'meta:' . $meta_key;
			if ( isset( $translated[ $field_key ] ) ) {
				update_post_meta( $translation_id, $meta_key, wp_slash( $translated[ $field_key ] ) );
			}
		}

		if ( is_array( $elementor_data ) ) {
			foreach ( $elementor_paths as $field_key => $path ) {
				if ( isset( $translated[ $field_key ] ) ) {
					if ( is_array( $path ) && isset( $path['__sitelang_mode'] ) ) {
						$this->apply_elementor_segment_translation( $elementor_data, $path, $translated[ $field_key ] );
					} else {
						$this->set_array_path( $elementor_data, $path, $translated[ $field_key ] );
					}
				}
			}

			$this->normalize_nested_strings_for_language( $elementor_data, $language_code );
			if ( $this->languages->is_rtl( $language_code ) ) {
				$this->mark_rtl_elementor_sections_responsive( $elementor_data );
			}
			update_post_meta( $translation_id, '_elementor_data', wp_slash( wp_json_encode( $elementor_data ) ) );
			$this->regenerate_elementor_css( $translation_id );
		}

		$this->save_merchant_safety_result( $translation_id );

		$settings = $this->get_settings();
		update_post_meta( $translation_id, '_sitelang_ai_translated_at', current_time( 'mysql' ) );
		update_post_meta( $translation_id, '_sitelang_ai_model', sanitize_text_field( $settings['model'] ) );
		$this->report_progress( $progress_callback, 98, 'processing', __( 'Finalizing translation...', 'sitelang' ) );
		$this->active_translation_id = 0;
		do_action( 'sitelang_ai_full_translation_applied', $translation_id, $original_id, $language_code );

		return true;
	}

	/**
	 * Add a non-empty text field.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param string               $key Field key.
	 * @param mixed                $value Value.
	 * @return void
	 */
	private function add_field( array &$fields, $key, $value ) {
		if ( ! is_string( $value ) ) {
			return;
		}

		$value = trim( $value );
		if ( '' === $value || ! preg_match( '/[A-Za-z]/', wp_strip_all_tags( $value ) ) ) {
			return;
		}

		$fields[ $key ] = $value;
	}

	/**
	 * Add source product-tag names to the translation payload.
	 *
	 * Product tags are taxonomy terms, not post fields. Keeping an explicit
	 * field-to-term map lets the apply step replace copied English tags without
	 * touching categories, attributes, or any other product taxonomy.
	 *
	 * @param array<string,string> $fields Translation fields.
	 * @param int                  $product_id Original product ID.
	 * @return array<string,int>
	 */
	private function collect_product_tag_fields( array &$fields, $product_id ) {
		$map = array();
		if ( ! taxonomy_exists( 'product_tag' ) ) {
			return $map;
		}

		$terms = wp_get_post_terms( absint( $product_id ), 'product_tag' );
		if ( is_wp_error( $terms ) ) {
			return $map;
		}

		foreach ( $terms as $term ) {
			$name = trim( wp_strip_all_tags( (string) $term->name ) );
			if ( '' === $name ) {
				continue;
			}

			$key            = 'taxonomy:product_tag:' . absint( $term->term_id );
			$fields[ $key ] = $name;
			$map[ $key ]    = absint( $term->term_id );
		}

		return $map;
	}

	/**
	 * Replace copied source tags with translated language-specific tag terms.
	 *
	 * @param int                 $translation_id Translated product ID.
	 * @param string              $language_code Target language code.
	 * @param array<string,mixed> $translated Translated field map.
	 * @param array<string,int>   $field_map Product-tag field map.
	 * @return void
	 */
	private function apply_translated_product_tags( $translation_id, $language_code, array $translated, array $field_map ) {
		$translation_id = absint( $translation_id );
		$language_code  = $this->languages->sanitize_code( $language_code );
		if ( ! $translation_id || '' === $language_code || ! taxonomy_exists( 'product_tag' ) ) {
			return;
		}

		if ( empty( $field_map ) ) {
			wp_set_object_terms( $translation_id, array(), 'product_tag', false );
			return;
		}

		$term_ids = array();
		foreach ( $field_map as $field_key => $source_term_id ) {
			if ( ! isset( $translated[ $field_key ] ) || ! is_string( $translated[ $field_key ] ) ) {
				continue;
			}

			$name = trim( sanitize_text_field( wp_strip_all_tags( $translated[ $field_key ] ) ) );
			if ( '' === $name ) {
				continue;
			}

			$term_id = $this->get_or_create_translated_product_tag( absint( $source_term_id ), $language_code, $name );
			if ( $term_id ) {
				$term_ids[] = $term_id;
			}
		}

		// Keep the current terms if every translated term unexpectedly failed.
		if ( empty( $term_ids ) ) {
			return;
		}

		wp_set_object_terms( $translation_id, array_values( array_unique( array_map( 'absint', $term_ids ) ) ), 'product_tag', false );
	}

	/**
	 * Resolve or create one translated product-tag term.
	 *
	 * @param int    $source_term_id Original-language term ID.
	 * @param string $language_code Target language code.
	 * @param string $name Translated term name.
	 * @return int
	 */
	private function get_or_create_translated_product_tag( $source_term_id, $language_code, $name ) {
		$mapped = get_terms(
			array(
				'taxonomy'   => 'product_tag',
				'hide_empty' => false,
				'number'     => 1,
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'   => '_sitelang_original_term_id',
						'value' => absint( $source_term_id ),
					),
					array(
						'key'   => '_sitelang_language',
						'value' => $language_code,
					),
				),
			)
		);

		if ( ! is_wp_error( $mapped ) && ! empty( $mapped[0] ) ) {
			$term_id = absint( $mapped[0] );
			$term    = get_term( $term_id, 'product_tag' );
			if ( $term instanceof \WP_Term && $term->name !== $name ) {
				wp_update_term( $term_id, 'product_tag', array( 'name' => $name ) );
			}
			return $term_id;
		}

		$existing = term_exists( $name, 'product_tag' );
		$term_id  = is_array( $existing ) ? absint( $existing['term_id'] ) : absint( $existing );
		if ( $term_id && $language_code !== sanitize_key( (string) get_term_meta( $term_id, '_sitelang_language', true ) ) ) {
			$term_id = 0;
		}

		if ( ! $term_id ) {
			$created = wp_insert_term(
				$name,
				'product_tag',
				array( 'slug' => sanitize_title( $name . '-' . $language_code ) )
			);

			if ( is_wp_error( $created ) ) {
				if ( 'term_exists' !== $created->get_error_code() ) {
					return 0;
				}
				$term_id = absint( $created->get_error_data() );
			} else {
				$term_id = absint( $created['term_id'] );
			}
		}

		if ( $term_id ) {
			$source_ids = array_map( 'absint', get_term_meta( $term_id, '_sitelang_original_term_id', false ) );
			if ( ! in_array( absint( $source_term_id ), $source_ids, true ) ) {
				add_term_meta( $term_id, '_sitelang_original_term_id', absint( $source_term_id ), false );
			}
			update_term_meta( $term_id, '_sitelang_language', $language_code );
		}

		return $term_id;
	}

	/**
	 * Translate text fields in batches.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param string               $language_code Language code.
	 * @param array<string,mixed>  $language Language data.
	 * @return array<string,string>|\WP_Error
	 */
	private function translate_text_map( array $fields, $language_code, array $language, $progress_callback = null ) {
		$prepared   = $this->split_large_fields( $fields, self::TRANSLATION_FIELD_CHARS );
		$chunks     = $this->chunk_fields( $prepared['fields'], self::TRANSLATION_CHUNK_CHARS );
		$translated = array();
		$total      = max( 1, count( $chunks ) );
		$index      = 0;

		foreach ( $chunks as $chunk ) {
			$result = $this->translate_chunk_resilient( $chunk, $language_code, $language, 0, 'request_translation_chunk' );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$translated = array_merge( $translated, $result );
			++$index;
			$progress = (int) round( 30 + ( 30 * ( $index / $total ) ) );
			$this->report_progress( $progress_callback, $progress, 'processing', __( 'Translating and polishing content...', 'sitelang' ) );
		}

		return $this->recombine_split_fields( $translated, $prepared['part_map'] );
	}

	/**
	 * Polish translated copy for natural, native phrasing in the target language.
	 *
	 * @param array<string,string> $fields Already translated fields.
	 * @param string               $language_code Language code.
	 * @param array<string,mixed>  $language Language data.
	 * @return array<string,string>|\WP_Error
	 */
	private function polish_text_map( array $fields, $language_code, array $language, $progress_callback = null ) {
		$prepared = $this->split_large_fields( $fields, self::POLISH_FIELD_CHARS );
		$chunks   = $this->chunk_fields( $prepared['fields'], self::POLISH_CHUNK_CHARS );
		$polished = array();
		$total    = max( 1, count( $chunks ) );
		$index    = 0;

		foreach ( $chunks as $chunk ) {
			$result = $this->translate_chunk_resilient( $chunk, $language_code, $language, 0, 'request_polish_chunk' );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$polished = array_merge( $polished, $result );
			++$index;
			$progress = (int) round( 68 + ( 16 * ( $index / $total ) ) );
			$this->report_progress( $progress_callback, $progress, 'polishing', __( 'Polishing translation for native tone...', 'sitelang' ) );
		}

		return $this->recombine_split_fields( $polished, $prepared['part_map'] );
	}

	/**
	 * Translate a chunk and retry recursively with smaller batches if keys are missing.
	 *
	 * Some model responses can truncate or omit tail items when near token limits.
	 * This method guarantees all requested keys are translated or returns an error.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param string               $language_code Language code.
	 * @param array<string,mixed>  $language Language data.
	 * @param int                  $depth Recursion depth.
	 * @param string               $request_method Request method name.
	 * @return array<string,string>|\WP_Error
	 */
	private function translate_chunk_resilient( array $fields, $language_code, array $language, $depth, $request_method ) {
		$result = $this->{$request_method}( $fields, $language_code, $language );
		if ( is_wp_error( $result ) ) {
			$error_code      = $result->get_error_code();
			$retryable_codes = array( 'sitelang_ai_bad_response', 'sitelang_ai_validation_failed', 'sitelang_ai_empty_field', 'sitelang_ai_markup_marker_failed', 'sitelang_ai_output_limit', 'sitelang_ai_request_too_large', 'sitelang_ai_incomplete_response', 'http_request_failed' );
			$max_depth       = 'sitelang_ai_request_too_large' === $error_code ? 18 : 6;
			if ( 'sitelang_ai_markup_marker_failed' === $error_code ) {
				$max_depth = 4;
			} elseif ( 'sitelang_ai_empty_field' === $error_code ) {
				$max_depth = 1;
			}
			if ( 1 === count( $fields ) && $depth < $max_depth && in_array( $error_code, $retryable_codes, true ) ) {
				$this->record_retry();
				$key         = (string) array_key_first( $fields );
				$field       = (string) $fields[ $key ];
				$split_chars = max( 350, (int) floor( self::POLISH_FIELD_CHARS / ( $depth + 1 ) ) );

				if ( in_array( $error_code, array( 'sitelang_ai_output_limit', 'sitelang_ai_request_too_large' ), true ) ) {
					$protected    = $this->protect_markup_for_ai( $key, $field );
					$wire_length  = max( 1, strlen( $protected['text'] ) );
					$source_ratio = min( 0.5, strlen( $field ) / $wire_length / 2 );
					$split_chars  = max( 350, (int) floor( strlen( $field ) * $source_ratio ) );
				}

				$parts = $this->split_field_for_ai( $key, $field, $split_chars, 6000 );

				if ( count( $parts ) > 1 ) {
					$part_fields = array();
					$part_map    = array( $key => array() );

					foreach ( $parts as $index => $part ) {
						$part_key                  = $this->field_part_key( $key, $index );
						$part_fields[ $part_key ]  = $part;
						$part_map[ $key ][]        = $part_key;
					}

					$part_result = $this->translate_chunk_resilient( $part_fields, $language_code, $language, $depth + 1, $request_method );
					if ( ! is_wp_error( $part_result ) ) {
						return $this->recombine_split_fields( $part_result, $part_map );
					}
				}
			}

			if ( count( $fields ) > 1 && $depth < $max_depth && in_array( $error_code, $retryable_codes, true ) ) {
				$this->record_retry();
				$left  = array();
				$right = array();
				$index = 0;
				$half  = (int) ceil( count( $fields ) / 2 );

				foreach ( $fields as $key => $value ) {
					if ( $index < $half ) {
						$left[ $key ] = $value;
					} else {
						$right[ $key ] = $value;
					}
					++$index;
				}

				$left_result = $this->translate_chunk_resilient( $left, $language_code, $language, $depth + 1, $request_method );
				if ( is_wp_error( $left_result ) ) {
					return $left_result;
				}

				$right_result = $this->translate_chunk_resilient( $right, $language_code, $language, $depth + 1, $request_method );
				if ( is_wp_error( $right_result ) ) {
					return $right_result;
				}

				return array_merge( $left_result, $right_result );
			}

			return $result;
		}

		$missing = array_diff_key( $fields, $result );
		if ( empty( $missing ) ) {
			return $result;
		}

		if ( count( $fields ) <= 1 || $depth >= 6 ) {
			return new \WP_Error(
				'sitelang_ai_incomplete_response',
				__( 'The translation service returned an incomplete result. Try translating again.', 'sitelang' )
			);
		}

		$this->record_retry();

		$left  = array();
		$right = array();
		$index = 0;
		$half  = (int) ceil( count( $fields ) / 2 );

		foreach ( $fields as $key => $value ) {
			if ( $index < $half ) {
				$left[ $key ] = $value;
			} else {
				$right[ $key ] = $value;
			}
			++$index;
		}

		$left_result = $this->translate_chunk_resilient( $left, $language_code, $language, $depth + 1, $request_method );
		if ( is_wp_error( $left_result ) ) {
			return $left_result;
		}

		$right_result = $this->translate_chunk_resilient( $right, $language_code, $language, $depth + 1, $request_method );
		if ( is_wp_error( $right_result ) ) {
			return $right_result;
		}

		return array_merge( $left_result, $right_result );
	}

	/**
	 * Split fields into API-friendly batches.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param int                  $max_chars Approximate max characters.
	 * @return array<int,array<string,string>>
	 */
	private function chunk_fields( array $fields, $max_chars ) {
		$chunks  = array();
		$current = array();
		$size    = 0;

		foreach ( $fields as $key => $value ) {
			$length = strlen( $key ) + strlen( $value );
			if ( ! empty( $current ) && $size + $length > $max_chars ) {
				$chunks[] = $current;
				$current  = array();
				$size     = 0;
			}

			$current[ $key ] = $value;
			$size           += $length;
		}

		if ( ! empty( $current ) ) {
			$chunks[] = $current;
		}

		return $chunks;
	}

	/**
	 * Split oversized individual fields into virtual sub-fields.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param int                  $max_chars Max field characters.
	 * @return array{fields:array<string,string>,part_map:array<string,array<int,string>>}
	 */
	private function split_large_fields( array $fields, $max_chars ) {
		$split_fields = array();
		$part_map     = array();
		$max_chars    = max( 350, absint( $max_chars ) );

		foreach ( $fields as $key => $value ) {
			$value = (string) $value;

			if ( strlen( $value ) <= $max_chars ) {
				$split_fields[ $key ] = $value;
				continue;
			}

			$parts = $this->split_field_for_ai( (string) $key, $value, $max_chars, $max_chars );
			if ( count( $parts ) <= 1 ) {
				$split_fields[ $key ] = $value;
				continue;
			}

			$part_map[ $key ] = array();
			foreach ( $parts as $index => $part ) {
				$part_key                   = $this->field_part_key( (string) $key, $index );
				$split_fields[ $part_key ]  = $part;
				$part_map[ $key ][]         = $part_key;
			}
		}

		return array(
			'fields'   => $split_fields,
			'part_map' => $part_map,
		);
	}

	/**
	 * Split long text on natural boundaries while preserving separators.
	 *
	 * @param string $text Text.
	 * @param int    $max_chars Max characters.
	 * @return array<int,string>
	 */
	private function split_text_for_ai( $text, $max_chars ) {
		$text      = (string) $text;
		$max_chars = max( 350, absint( $max_chars ) );

		if ( '' === $text || strlen( $text ) <= $max_chars ) {
			return array( $text );
		}

		$segments = preg_split( '/(<\/p>|<br\s*\/?>|\r?\n\r?\n|[.!?]\s+)/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $segments ) || empty( $segments ) ) {
			$segments = array( $text );
		}

		$parts   = array();
		$current = '';

		foreach ( $segments as $segment ) {
			$segment = (string) $segment;
			if ( '' === $segment ) {
				continue;
			}

			if ( strlen( $segment ) > $max_chars ) {
				if ( '' !== $current ) {
					$parts[] = $current;
					$current = '';
				}

				$parts = array_merge( $parts, $this->split_unbroken_segment( $segment, $max_chars ) );
				continue;
			}

			if ( '' !== $current && strlen( $current ) + strlen( $segment ) > $max_chars ) {
				$parts[] = $current;
				$current = '';
			}

			$current .= $segment;
		}

		if ( '' !== $current ) {
			$parts[] = $current;
		}

		return ! empty( $parts ) ? $parts : array( $text );
	}

	/** Split long runs on UTF-8 boundaries even when they contain no spaces. */
	private function split_unbroken_segment( $text, $max_bytes ) {
		$text       = (string) $text;
		$max_bytes  = max( 350, absint( $max_bytes ) );
		$parts      = array();
		$offset     = 0;
		$text_bytes = strlen( $text );

		while ( $offset < $text_bytes ) {
			$piece = function_exists( 'mb_strcut' )
				? mb_strcut( $text, $offset, $max_bytes, 'UTF-8' )
				: substr( $text, $offset, $max_bytes );

			while ( '' !== $piece && 1 !== preg_match( '//u', $piece ) ) {
				$piece = substr( $piece, 0, -1 );
			}

			if ( '' === $piece ) {
				break;
			}

			$parts[] = $piece;
			$offset += strlen( $piece );
		}

		return $parts ? $parts : array( $text );
	}

	/**
	 * Split a field without cutting through HTML tags, keeping each protected part bounded.
	 *
	 * @param string $key Field key.
	 * @param string $text Field text.
	 * @param int    $plain_max_chars Fallback split size for plain text.
	 * @param int    $max_protected_chars Maximum protected part size.
	 * @return array<int,string>
	 */
	private function split_field_for_ai( $key, $text, $plain_max_chars, $max_protected_chars ) {
		$text = (string) $text;
		$token_pattern = '/((?:<(?:script|style)\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?<\/(?:script|style)\s*>|<!--.*?-->|<\/?[A-Za-z](?:(?:"[^"]*"|\'[^\']*\')|[^\'">])*>))/is';
		if ( ! preg_match( $token_pattern, $text ) ) {
			return $this->split_text_for_ai( $text, $plain_max_chars );
		}

		$segments = preg_split( $token_pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $segments ) || empty( $segments ) ) {
			return $this->split_text_for_ai( $text, $plain_max_chars );
		}
		if ( count( $segments ) < 2 ) {
			return $this->protected_field_payload_size( $key, $text ) <= $max_protected_chars
				? $segments
				: $this->split_text_for_ai( $text, $plain_max_chars );
		}

		$parts   = array();
		$current = '';
		foreach ( $segments as $segment ) {
			$segment = (string) $segment;
			$is_tag  = preg_match( '/^(?:<(?:script|style)\b.*?<\/(?:script|style)\s*>|<!--.*?-->|<\/?[A-Za-z](?:(?:"[^"]*"|\'[^\']*\')|[^\'">])*>)+$/is', $segment );
			$pieces  = array( $segment );

			if ( ! $is_tag && $this->protected_field_payload_size( $key, $segment ) > $max_protected_chars ) {
				$pieces = $this->split_text_for_ai( $segment, max( 350, min( $plain_max_chars, $max_protected_chars ) ) );
			}

			foreach ( $pieces as $piece ) {
				$candidate = $current . (string) $piece;
				$wire_size = $this->protected_field_payload_size( $key, $candidate );
				if ( '' !== $current && $wire_size > $max_protected_chars ) {
					$parts[] = $current;
					$current = (string) $piece;
				} else {
					$current = $candidate;
				}
			}
		}

		if ( '' !== $current ) {
			$parts[] = $current;
		}

		return count( $parts ) > 1 || $this->protected_field_payload_size( $key, $text ) <= $max_protected_chars
			? $parts
			: $this->split_text_for_ai( $text, $plain_max_chars );
	}

	/** Measure the actual JSON-encoded size after markup protection and escaping. */
	private function protected_field_payload_size( $key, $text ) {
		$protected = $this->protect_markup_for_ai( (string) $key, (string) $text );
		$encoded   = wp_json_encode( array( 'key' => (string) $key, 'text' => $protected['text'] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return is_string( $encoded ) ? strlen( $encoded ) : strlen( $protected['text'] );
	}

	/**
	 * Create a deterministic virtual field key.
	 *
	 * @param string $key Source field key.
	 * @param int    $index Part index.
	 * @return string
	 */
	private function field_part_key( $key, $index ) {
		return (string) $key . '__slwpart_' . absint( $index );
	}

	/**
	 * Recombine virtual sub-fields back to their original field keys.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param array<string,array<int,string>> $part_map Part map.
	 * @return array<string,string>
	 */
	private function recombine_split_fields( array $fields, array $part_map ) {
		foreach ( $part_map as $original_key => $part_keys ) {
			if ( ! is_array( $part_keys ) || empty( $part_keys ) ) {
				continue;
			}

			$value    = '';
			$complete = true;

			foreach ( $part_keys as $part_key ) {
				if ( ! array_key_exists( $part_key, $fields ) ) {
					$complete = false;
					break;
				}

				$value .= (string) $fields[ $part_key ];
				unset( $fields[ $part_key ] );
			}

			if ( $complete ) {
				$fields[ $original_key ] = $value;
			}
		}

		return $fields;
	}

	/**
	 * Request one translation batch from OpenAI.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param string               $language_code Language code.
	 * @param array<string,mixed>  $language Language data.
	 * @return array<string,string>|\WP_Error
	 */
	private function request_translation_chunk( array $fields, $language_code, array $language ) {
		$settings         = $this->get_settings();
		$items            = array();
		$protected_fields = array();
		$markup_maps      = array();

		foreach ( $fields as $key => $text ) {
			$protected                 = $this->protect_markup_for_ai( (string) $key, (string) $text );
			$protected_fields[ $key ] = $protected['text'];
			$markup_maps[ $key ]      = $protected['map'];
			$items[] = array(
				'key'  => $key,
				'text' => $protected['text'],
			);
		}

		$target_label = ! empty( $language['native_label'] ) ? $language['native_label'] : strtoupper( $language_code );
		$input        = wp_json_encode(
			array(
				'source_language' => $this->languages->get_default_native_label(),
				'target_language' => $target_label,
				'content_type'    => $this->get_active_content_type(),
				'items'           => $items,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		$body = $this->build_responses_body(
			$this->instructions(),
			$input,
			$this->get_chunk_max_output_tokens( $protected_fields, absint( $settings['max_output_tokens'] ), 'translate' ),
			$settings,
			$this->translation_schema( 'sitelang_translation' )
		);
		$data = $this->perform_responses_request( $body, $settings, true );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$translated = $this->parse_translation_payload( $data, $protected_fields );
		if ( is_wp_error( $translated ) ) {
			if ( 1 === count( $fields ) ) {
				$key   = array_key_first( $fields );
				$this->record_retry();
				$value = $this->request_single_text_fallback( (string) $protected_fields[ $key ], $target_label, 'translate', $settings );
				if ( ! is_wp_error( $value ) && '' !== trim( (string) $value ) ) {
					$restored = $this->restore_markup_after_ai( (string) $value, $markup_maps[ $key ] );
					if ( is_wp_error( $restored ) ) {
						return $restored;
					}
					$translated = array( (string) $key => $restored );
					$validation = $this->validate_translation_result( $fields, $translated );
					return is_wp_error( $validation ) ? $validation : $translated;
				}
			}

			return $translated;
		}

		foreach ( $translated as $key => $value ) {
			$restored = $this->restore_markup_after_ai( (string) $value, $markup_maps[ $key ] ?? array() );
			if ( is_wp_error( $restored ) ) {
				return $this->request_markup_segment_fallback( $fields, $language_code, $language, $settings );
			}
			$translated[ $key ] = $restored;
		}

		$validation = $this->validate_translation_result( $fields, $translated );
		return is_wp_error( $validation ) ? $validation : $translated;
	}

	/**
	 * Replace markup with stable markers so the model cannot normalize tag syntax.
	 *
	 * @param string $key Field key.
	 * @param string $text Source text.
	 * @return array{text:string,map:array<string,string>}
	 */
	private function protect_markup_for_ai( $key, $text ) {
		$map   = array();
		$index = 0;
		$hash  = substr( hash( 'sha256', (string) $key . "\0" . (string) $text ), 0, 10 );

		$protected = preg_replace_callback(
			'/(?:<(?:script|style)\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?<\/(?:script|style)\s*>|<!--.*?-->|<\/?[A-Za-z](?:(?:"[^"]*"|\'[^\']*\')|[^\'">])*>)/is',
			static function ( $matches ) use ( &$map, &$index, $hash ) {
				$marker         = 'SLWOPAQUEHTMLTOKEN_' . strtoupper( $hash ) . '_' . str_pad( (string) $index, 4, '0', STR_PAD_LEFT ) . '_END';
				$map[ $marker ] = (string) $matches[0];
				++$index;
				return $marker;
			},
			(string) $text
		);

		return array(
			'text' => is_string( $protected ) ? $protected : (string) $text,
			'map'  => $map,
		);
	}

	/**
	 * Restore exact source markup and reject missing, duplicated, or invented markers.
	 *
	 * @param string               $text Translated text containing markers.
	 * @param array<string,string> $map Marker-to-markup map.
	 * @return string|\WP_Error
	 */
	private function restore_markup_after_ai( $text, array $map ) {
		if ( empty( $map ) ) {
			return $text;
		}

		foreach ( $map as $marker => $markup ) {
			if ( 1 !== substr_count( $text, $marker ) ) {
				return new \WP_Error( 'sitelang_ai_markup_marker_failed', __( 'The translation changed protected HTML or block structure.', 'sitelang' ) );
			}
		}

		$restored = strtr( $text, $map );
		if ( preg_match( '/SLWOPAQUEHTMLTOKEN_[A-F0-9]{10}_[0-9]{4}_END/', $restored ) ) {
			return new \WP_Error( 'sitelang_ai_markup_marker_failed', __( 'The translation changed protected HTML or block structure.', 'sitelang' ) );
		}

		return $restored;
	}

	/**
	 * Retry markup-heavy text as individual visible-text fragments and rebuild source markup locally.
	 *
	 * @param array<string,string> $fields Fields from the failed marker-protected request.
	 * @param string               $language_code Language code.
	 * @param array<string,mixed>  $language Language data.
	 * @param array<string,mixed>  $settings AI settings.
	 * @return array<string,string>|\WP_Error
	 */
	private function request_markup_segment_fallback( array $fields, $language_code, array $language, array $settings ) {
		$markup_pattern = '/((?:<(?:script|style)\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?<\/(?:script|style)\s*>|<!--.*?-->|<\/?[A-Za-z](?:(?:"[^"]*"|\'[^\']*\')|[^\'">])*>|&(?:#\d+|#x[a-f0-9]+|[a-z][a-z0-9]+);|https?:\/\/[^\s"\'<>]+|[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}|\[\/?[A-Za-z][^\]\r\n]*\]|\{\{.*?\}\}|\[\[.*?\]\]|\$\{.*?\}|%(?:\d+\$)?[bcdeEfFgGosuxX]|%%|"(?:[^"\\\\]|\\\\.)+"\s*:))/is';
		$parts_by_field = array();
		$segments       = array();
		$segment_index  = 0;

		foreach ( $fields as $field_key => $source ) {
			$parts = preg_split( $markup_pattern, (string) $source, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $parts ) ) {
				return new \WP_Error( 'sitelang_ai_markup_segment_failed', __( 'SiteLang could not safely separate the visible text from protected markup. Try a smaller section.', 'sitelang' ) );
			}

			$parts_by_field[ $field_key ] = array();
			foreach ( $parts as $part ) {
				$matches      = array();
				$is_protected = 1 === preg_match( $markup_pattern, (string) $part, $matches ) && isset( $matches[0] ) && $matches[0] === (string) $part;
				if ( $is_protected || '' === trim( (string) $part ) || ! preg_match( '/\p{L}/u', (string) $part ) ) {
					$parts_by_field[ $field_key ][] = array( 'literal' => (string) $part );
					continue;
				}

				$segment_key = 'sitelang_visible_segment_' . str_pad( (string) $segment_index, 5, '0', STR_PAD_LEFT );
				++$segment_index;
				$segments[ $segment_key ] = (string) $part;
				$parts_by_field[ $field_key ][] = array( 'segment' => $segment_key );
			}
		}

		$translations = array();
		if ( ! empty( $segments ) ) {
			$language_label = ! empty( $language['native_label'] ) ? $language['native_label'] : strtoupper( $language_code );
			$chunks         = $this->chunk_fields( $segments, self::TRANSLATION_CHUNK_CHARS );
			foreach ( $chunks as $chunk ) {
				$items = array();
				foreach ( $chunk as $key => $text ) {
					$items[] = array( 'key' => $key, 'text' => $text );
				}

				$input = wp_json_encode(
					array(
						'source_language' => $this->languages->get_default_native_label(),
						'target_language' => $language_label,
						'content_type'    => $this->get_active_content_type(),
						'items'           => $items,
					),
					JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
				);
				$instructions = $this->instructions() . ' These input values are separate visible-text fragments from a page whose HTML and block structure SiteLang will restore unchanged. Translate each fragment naturally without adding markup or combining fragments.';
				$body         = $this->build_responses_body(
					$instructions,
					$input,
					$this->get_chunk_max_output_tokens( $chunk, absint( $settings['max_output_tokens'] ), 'translate' ),
					$settings,
					$this->translation_schema( 'sitelang_translation_segments' )
				);
				$data = $this->perform_responses_request( $body, $settings, true );
				if ( is_wp_error( $data ) ) {
					return $data;
				}

				$chunk_translations = $this->parse_translation_payload( $data, $chunk );
				if ( is_wp_error( $chunk_translations ) ) {
					return $chunk_translations;
				}

				$empty_segments = array();
				foreach ( $chunk as $key => $source ) {
					if ( ! isset( $chunk_translations[ $key ] ) || '' === trim( (string) $chunk_translations[ $key ] ) ) {
						$empty_segments[ $key ] = $source;
					}
				}

				if ( ! empty( $empty_segments ) ) {
					$this->record_retry();
					$retry_items = array();
					foreach ( $empty_segments as $key => $text ) {
						$retry_items[] = array( 'key' => $key, 'text' => $text );
					}
					$retry_input = wp_json_encode(
						array(
							'source_language' => $this->languages->get_default_native_label(),
							'target_language' => $language_label,
							'content_type'    => $this->get_active_content_type(),
							'items'           => $retry_items,
						),
						JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
					);
					$retry_instructions = $this->instructions() . ' Translate every supplied visible-text fragment. Return a non-empty value for every key. If a short name or term should remain unchanged, copy it exactly; never omit a fragment or return an empty string.';
					$retry_body         = $this->build_responses_body(
						$retry_instructions,
						$retry_input,
						$this->get_chunk_max_output_tokens( $empty_segments, absint( $settings['max_output_tokens'] ), 'translate' ),
						$settings,
						$this->translation_schema( 'sitelang_translation_segments_retry' )
					);
					$retry_data = $this->perform_responses_request( $retry_body, $settings, true );
					if ( is_wp_error( $retry_data ) ) {
						return $retry_data;
					}
					$retry_translations = $this->parse_translation_payload( $retry_data, $empty_segments );
					if ( is_wp_error( $retry_translations ) ) {
						return $retry_translations;
					}
					foreach ( $empty_segments as $key => $source ) {
						if ( empty( $retry_translations[ $key ] ) || '' === trim( (string) $retry_translations[ $key ] ) ) {
							return new \WP_Error( 'sitelang_ai_empty_field', __( 'The translation service could not translate a short text fragment. Try translating a larger section.', 'sitelang' ) );
						}
						$chunk_translations[ $key ] = $retry_translations[ $key ];
					}
				}

				$validation = $this->validate_translation_result( $chunk, $chunk_translations );
				if ( is_wp_error( $validation ) ) {
					return $validation;
				}
				$translations = array_merge( $translations, $chunk_translations );
			}
		}

		$rebuilt = array();
		foreach ( $parts_by_field as $field_key => $parts ) {
			$rebuilt[ $field_key ] = '';
			foreach ( $parts as $part ) {
				if ( isset( $part['segment'] ) ) {
					if ( ! array_key_exists( $part['segment'], $translations ) ) {
						return new \WP_Error( 'sitelang_ai_incomplete_response', __( 'The translation service omitted a visible text fragment.', 'sitelang' ) );
					}
					$rebuilt[ $field_key ] .= (string) $translations[ $part['segment'] ];
				} else {
					$rebuilt[ $field_key ] .= (string) $part['literal'];
				}
			}
		}

		$validation = $this->validate_translation_result( $fields, $rebuilt );
		return is_wp_error( $validation ) ? $validation : $rebuilt;
	}

	/**
	 * Request one stylistic polish batch from OpenAI.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param string               $language_code Language code.
	 * @param array<string,mixed>  $language Language data.
	 * @return array<string,string>|\WP_Error
	 */
	private function request_polish_chunk( array $fields, $language_code, array $language ) {
		$settings         = $this->get_settings();
		$items            = array();
		$protected_fields = array();
		$markup_maps      = array();

		foreach ( $fields as $key => $text ) {
			$protected                 = $this->protect_markup_for_ai( (string) $key, (string) $text );
			$protected_fields[ $key ] = $protected['text'];
			$markup_maps[ $key ]      = $protected['map'];
			$items[] = array(
				'key'  => $key,
				'text' => $protected['text'],
			);
		}

		$target_label = ! empty( $language['native_label'] ) ? $language['native_label'] : strtoupper( $language_code );
		$input        = wp_json_encode( array( 'target_language' => $target_label, 'items' => $items ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		$body = $this->build_responses_body(
			$this->polish_instructions( $target_label ),
			$input,
			$this->get_chunk_max_output_tokens( $protected_fields, absint( $settings['max_output_tokens'] ), 'polish' ),
			$settings,
			$this->translation_schema( 'sitelang_polish' )
		);
		$data = $this->perform_responses_request( $body, $settings, true );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$polished = $this->parse_translation_payload( $data, $fields );
		if ( is_wp_error( $polished ) ) {
			if ( 1 === count( $fields ) ) {
				$key   = array_key_first( $fields );
				$this->record_retry();
				$value = $this->request_single_text_fallback( (string) $protected_fields[ $key ], $target_label, 'polish', $settings );
				if ( ! is_wp_error( $value ) && '' !== trim( (string) $value ) ) {
					$restored = $this->restore_markup_after_ai( (string) $value, $markup_maps[ $key ] ?? array() );
					if ( is_wp_error( $restored ) ) {
						return $restored;
					}
					$result     = array( (string) $key => $restored );
					$validation = $this->validate_translation_result( $fields, $result );
					return is_wp_error( $validation ) ? $validation : $result;
				}
			}

			return $polished;
		}

		foreach ( $polished as $key => $value ) {
			$restored = $this->restore_markup_after_ai( (string) $value, $markup_maps[ $key ] ?? array() );
			if ( is_wp_error( $restored ) ) {
				return $restored;
			}
			$polished[ $key ] = $restored;
		}

		$validation = $this->validate_translation_result( $fields, $polished );
		return is_wp_error( $validation ) ? $validation : $polished;
	}

	/**
	 * Translation instructions.
	 *
	 * @return string
	 */
	private function instructions() {
		$instructions = 'You are the professional localization engine for a WordPress and WooCommerce website. Translate the supplied content from the source language into the requested target language and return the final publication-ready translation. Write naturally and fluently as a professional native speaker of the target language. Preserve the original meaning, tone, intent, formality, persuasive effect, and factual content. Localize idioms and sentence structure naturally without adding, removing, summarizing, exaggerating, or inventing information. Preserve exactly all protected technical content, including placeholders, template variables, HTML structure, shortcodes, dynamic tags, URLs, email addresses, CSS selectors, IDs, classes, JSON keys, code, SKUs, product identifiers, and protected tokens. Every opaque sentinel beginning SLWOPAQUEHTMLTOKEN_ and ending _END is structural, not content: copy it byte-for-byte exactly once, in its original position and order. Never translate, edit, split, duplicate, omit, or move a sentinel. Translate only human-visible text intended for localization. Preserve product names, brand names, proper names, and explicitly protected terms unless the supplied data indicates otherwise. For ecommerce content, use terminology a native customer expects on a professional online store. Internally review accuracy, fluency, grammar, and naturalness before returning only the final translated payload in the exact requested format. Do not include explanations, notes, introductions, markdown fences, commentary, confidence scores, alternatives, or analysis.';

		return $instructions . $this->merchant_safety_prompt_guidance();
	}

	/**
	 * Style polish instructions.
	 *
	 * @param string $target_label Target language label.
	 * @return string
	 */
	private function polish_instructions( $target_label ) {
	return 'You are a senior native ' . $target_label . ' ecommerce copy editor. Rewrite each supplied text so it sounds naturally written by a local marketing writer, not machine translated. Fix literal calques, awkward compounds, unnatural word order, and stilted phrasing. It is allowed to restructure sentences for fluency as long as meaning and intent stay the same. Preserve HTML tags, shortcodes, Elementor placeholders, WooCommerce placeholders, URLs, email addresses, SKU values, CSS classes, and JSON-like syntax exactly. Every opaque sentinel beginning SLWOPAQUEHTMLTOKEN_ and ending _END is structural, not content: copy it byte-for-byte exactly once, in its original position and order. Never translate, edit, split, duplicate, omit, or move a sentinel. Do not add or remove keys. Return only valid JSON matching the schema.' . $this->merchant_safety_prompt_guidance();
	}

	/**
	 * Best-effort fallback for single text values when schema parsing fails.
	 *
	 * @param string              $text Text.
	 * @param string              $target_label Target language.
	 * @param string              $mode translate|polish.
	 * @param array<string,mixed> $settings AI settings.
	 * @return string|\WP_Error
	 */
	private function request_single_text_fallback( $text, $target_label, $mode, array $settings ) {
		$instruction = 'translate' === $mode
			? 'Translate and natively localize the text into publication-ready ' . $target_label . '. Preserve exact meaning, HTML tags, placeholders, shortcodes, URLs, emails, and structured tokens. Treat every opaque sentinel beginning SLWOPAQUEHTMLTOKEN_ and ending _END as structural: copy it byte-for-byte exactly once and in its original order. Do not translate, alter, split, duplicate, omit, or move it. Return only the final translated text.'
			: 'Polish the text into natural, idiomatic ' . $target_label . ' while preserving exact meaning, HTML tags, placeholders, shortcodes, URLs, emails, and structured tokens. Treat every opaque sentinel beginning SLWOPAQUEHTMLTOKEN_ and ending _END as structural: copy it byte-for-byte exactly once and in its original order. Do not translate, alter, split, duplicate, omit, or move it. Return only the polished text.';
		$instruction .= $this->merchant_safety_prompt_guidance();

		$body = $this->build_responses_body(
			$instruction,
			$text,
			max( 800, min( 3000, absint( $settings['max_output_tokens'] ) ) ),
			$settings
		);
		$data = $this->perform_responses_request( $body, $settings, true );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return trim( (string) $this->extract_response_text( $data ) );
	}

	/**
	 * Compute safer per-request output token limits to avoid long API timeouts.
	 *
	 * @param array<string,string> $fields Fields in the current chunk.
	 * @param int                  $configured_max Configured max output tokens.
	 * @param string               $mode Request mode.
	 * @return int
	 */
	private function get_chunk_max_output_tokens( array $fields, $configured_max, $mode ) {
		$char_count = 0;
		foreach ( $fields as $key => $value ) {
			// Include structured-output keys and per-row JSON overhead. Protected HTML
			// markers can be considerably longer than the original source tags.
			$char_count += strlen( (string) $key ) + strlen( (string) $value ) + 80;
		}

		// max_output_tokens includes both visible output and reasoning tokens. Leave
		// expansion room for German/Arabic and the structured JSON envelope; unused
		// capacity is only a ceiling and is not itself generated output.
		$estimated = (int) ceil( $char_count * 0.80 ) + 1200;
		$cap       = 'polish' === $mode ? 5000 : 8000;
		$minimum   = 3000;
		$model     = OpenAI_Model_Registry::get_model( $this->get_settings()['model'] );
		$model_max = $model && ! empty( $model['max_output_tokens'] ) ? absint( $model['max_output_tokens'] ) : $configured_max;

		return max( $minimum, min( $configured_max, $model_max, $cap, $estimated ) );
	}

	/**
	 * Build a Responses API payload with model-compatible parameters.
	 *
	 * @param string              $instructions Stable instructions.
	 * @param string              $input Dynamic request input.
	 * @param int                 $max_output_tokens Output limit.
	 * @param array<string,mixed> $settings AI settings.
	 * @param array<string,mixed> $schema Optional structured output format.
	 * @return array<string,mixed>
	 */
	private function build_responses_body( $instructions, $input, $max_output_tokens, array $settings, array $schema = array() ) {
		$model_id = sanitize_text_field( (string) $settings['model'] );
		$model    = OpenAI_Model_Registry::get_model( $model_id );
		$body     = array(
			'model'             => $model_id,
			'instructions'      => (string) $instructions,
			'input'             => (string) $input,
			'max_output_tokens' => absint( $max_output_tokens ),
		);

		if ( ! empty( $schema ) ) {
			$body['text'] = array( 'format' => $schema );
		}

		if ( $model ) {
			$efforts = isset( $model['reasoning_efforts'] ) && is_array( $model['reasoning_efforts'] ) ? $model['reasoning_efforts'] : array();
			if ( ! empty( $efforts ) ) {
				$saved_effort = isset( $settings['reasoning_effort'] ) ? sanitize_key( $settings['reasoning_effort'] ) : '';
				$effort       = in_array( $saved_effort, $efforts, true ) ? $saved_effort : sanitize_key( (string) $model['default_reasoning'] );
				$body['reasoning'] = array( 'effort' => $effort );
			} elseif ( ! empty( $model['temperature'] ) ) {
				$body['temperature'] = isset( $settings['temperature'] ) ? (float) $settings['temperature'] : 0.2;
			}

			return $body;
		}

		// Preserve the previous request behavior for an unknown saved legacy model.
		if ( 0 === strpos( $model_id, 'gpt-5' ) ) {
			$body['reasoning'] = array( 'effort' => sanitize_key( (string) $settings['reasoning_effort'] ) );
		} elseif ( isset( $settings['temperature'] ) ) {
			$body['temperature'] = (float) $settings['temperature'];
		}

		return $body;
	}

	/**
	 * Structured translation output schema.
	 *
	 * @param string $name Schema name.
	 * @return array<string,mixed>
	 */
	private function translation_schema( $name ) {
		return array(
			'type'   => 'json_schema',
			'name'   => sanitize_key( $name ),
			'strict' => true,
			'schema' => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'translations' => array(
						'type'  => 'array',
						'items' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'key'  => array( 'type' => 'string' ),
								'text' => array( 'type' => 'string' ),
							),
							'required'             => array( 'key', 'text' ),
						),
					),
				),
				'required'             => array( 'translations' ),
			),
		);
	}

	/**
	 * Execute one server-side Responses API request.
	 *
	 * @param array<string,mixed> $body Request body.
	 * @param array<string,mixed> $settings AI settings.
	 * @param bool                $track_usage Whether to attach usage to the active translation.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function perform_responses_request( array $body, array $settings, $track_usage ) {
		$input_bytes = strlen( (string) ( $body['input'] ?? '' ) ) + strlen( (string) ( $body['instructions'] ?? '' ) );
		if ( $input_bytes > 18000 ) {
			return new \WP_Error( 'sitelang_ai_request_too_large', __( 'This translation chunk contains too much markup to send safely. SiteLang is splitting it into smaller pieces; if it keeps failing, translate a smaller section.', 'sitelang' ) );
		}

		if ( $track_usage ) {
			$this->record_request_attempt( (string) $body['model'] );
		}

		if ( ! $this->license->is_gateway_active() ) {
			return new \WP_Error( 'sitelang_ai_gateway_required', __( 'Activate a SiteLang managed-AI license before starting a new translation. Existing translated content is unchanged.', 'sitelang' ) );
		}
		$body['sitelang_operation'] = $this->active_operation;
		$data = $this->license->proxy_request( $body, absint( $settings['timeout'] ), $this->active_operation );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'sitelang_ai_bad_response', __( 'The SiteLang gateway returned an unreadable response.', 'sitelang' ) );
		}

		if ( $track_usage && ! empty( $data['usage'] ) ) {
			$this->record_api_usage( $data, (string) $body['model'] );
		}

		if ( empty( $data ) ) {
			return new \WP_Error( 'sitelang_ai_bad_response', __( 'The translation service returned an empty or unreadable response.', 'sitelang' ) );
		}

		if ( isset( $data['status'] ) && 'incomplete' === $data['status'] ) {
			$reason = isset( $data['incomplete_details']['reason'] ) ? sanitize_key( (string) $data['incomplete_details']['reason'] ) : '';
			if ( 'max_output_tokens' === $reason ) {
				return new \WP_Error( 'sitelang_ai_output_limit', __( 'The translation service could not complete this section. Try translating a smaller section.', 'sitelang' ) );
			}
			return new \WP_Error( 'sitelang_ai_incomplete_response', __( 'The translation service stopped before completing the result. SiteLang will retry the affected section.', 'sitelang' ) );
		}

		return $data;
	}

	/**
	 * Parse translated fields from a structured Responses API result.
	 *
	 * @param array<string,mixed>  $data API response.
	 * @param array<string,string> $fields Requested fields.
	 * @return array<string,string>|\WP_Error
	 */
	private function parse_translation_payload( array $data, array $fields ) {
		$text = trim( $this->extract_response_text( $data ) );
		if ( '' === $text ) {
			return new \WP_Error( 'sitelang_ai_bad_response', __( 'The translation service returned no translated text.', 'sitelang' ) );
		}

		if ( preg_match( '/^```|```$/', $text ) ) {
			return new \WP_Error( 'sitelang_ai_validation_failed', __( 'The translation service returned an invalid result. Try translating again.', 'sitelang' ) );
		}

		$json = json_decode( $text, true );
		if ( ! is_array( $json ) ) {
			$json = $this->decode_first_json_object( $text );
		}

		if ( ! is_array( $json ) || empty( $json['translations'] ) || ! is_array( $json['translations'] ) ) {
			return new \WP_Error( 'sitelang_ai_bad_response', __( 'The translation service returned an unreadable result.', 'sitelang' ) );
		}

		$translated = array();
		foreach ( $json['translations'] as $row ) {
			if ( isset( $row['key'], $row['text'] ) && is_string( $row['text'] ) && array_key_exists( $row['key'], $fields ) ) {
				$translated[ $row['key'] ] = $row['text'];
			}
		}

		return $translated;
	}

	/**
	 * Deterministically validate a translation without paying for an AI review.
	 *
	 * @param array<string,string> $source Source fields.
	 * @param array<string,string> $translated Translated fields.
	 * @return true|\WP_Error
	 */
	private function validate_translation_result( array $source, array $translated ) {
		$missing = array_diff_key( $source, $translated );
		if ( ! empty( $missing ) ) {
			return new \WP_Error( 'sitelang_ai_incomplete_response', __( 'The translation service omitted one or more requested fields.', 'sitelang' ) );
		}

		foreach ( $source as $key => $original ) {
			$output = isset( $translated[ $key ] ) ? trim( (string) $translated[ $key ] ) : '';
			if ( '' === $output ) {
				return new \WP_Error( 'sitelang_ai_empty_field', __( 'The translation service returned an empty translated field.', 'sitelang' ) );
			}

			if ( preg_match( '/^```|```$|^(here is|translation:|translated text:)/i', $output ) ) {
				return new \WP_Error( 'sitelang_ai_validation_failed', __( 'The translation service returned commentary or invalid formatting.', 'sitelang' ) );
			}

			if ( strlen( (string) $original ) > 160 && strlen( $output ) < (int) floor( strlen( (string) $original ) * 0.15 ) ) {
				return new \WP_Error( 'sitelang_ai_validation_failed', __( 'A translated field appears to be truncated.', 'sitelang' ) );
			}

			if ( $this->extract_markup_tokens( $original ) !== $this->extract_markup_tokens( $output ) ) {
				return new \WP_Error( 'sitelang_ai_validation_failed', __( 'The translation changed protected HTML or block structure.', 'sitelang' ) );
			}

			$source_tokens = $this->extract_protected_tokens( $original );
			$output_tokens = $this->extract_protected_tokens( $output );
			sort( $source_tokens );
			sort( $output_tokens );
			if ( $source_tokens !== $output_tokens ) {
				return new \WP_Error( 'sitelang_ai_validation_failed', __( 'The translation changed or removed a protected placeholder, URL, shortcode, template variable, or JSON key.', 'sitelang' ) );
			}

			$decoded_source = json_decode( trim( (string) $original ), true );
			if ( is_array( $decoded_source ) && ! is_array( json_decode( $output, true ) ) ) {
				return new \WP_Error( 'sitelang_ai_validation_failed', __( 'The translation damaged a JSON value.', 'sitelang' ) );
			}
		}

		return true;
	}

	/**
	 * Extract exact markup and WordPress block tokens in source order.
	 *
	 * @param string $text Text.
	 * @return array<int,string>
	 */
	private function extract_markup_tokens( $text ) {
		preg_match_all( '/<!--.*?-->|<\/?[A-Za-z](?:(?:"[^"]*"|\'[^\']*\')|[^\'">])*>/s', (string) $text, $matches );
		return isset( $matches[0] ) ? $matches[0] : array();
	}

	/**
	 * Extract protected non-markup tokens that must survive unchanged.
	 *
	 * @param string $text Text.
	 * @return array<int,string>
	 */
	private function extract_protected_tokens( $text ) {
		$tokens   = array();
		$patterns = array(
			'/https?:\/\/[^\s"\'<>]+/u',
			'/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu',
			'/\[\/?[A-Za-z][^\]\r\n]*\]/u',
			'/\{\{.*?\}\}|\[\[.*?\]\]|\$\{.*?\}/s',
			'/%(?:\d+\$)?[bcdeEfFgGosuxX]|%%/u',
			'/"(?:[^"\\\\]|\\\\.)+"\s*:/u',
		);

		foreach ( $patterns as $pattern ) {
			preg_match_all( $pattern, (string) $text, $matches );
			if ( ! empty( $matches[0] ) ) {
				$tokens = array_merge( $tokens, $matches[0] );
			}
		}

		return $tokens;
	}

	/**
	 * Determine a compact content context for the dynamic prompt payload.
	 *
	 * @return string
	 */
	private function get_active_content_type() {
		if ( ! $this->active_translation_id ) {
			return 'wordpress_content';
		}

		$row = $this->mapping->get_by_translation_id( $this->active_translation_id );
		return $row ? sanitize_key( (string) get_post_type( (int) $row->original_id ) ) : 'wordpress_content';
	}

	/**
	 * Report progress through callback.
	 *
	 * @param callable|null $progress_callback Callback.
	 * @param int           $progress Progress percentage.
	 * @param string        $state State key.
	 * @param string        $message Human-readable status.
	 * @return void
	 */
	private function report_progress( $progress_callback, $progress, $state, $message ) {
		if ( is_callable( $progress_callback ) ) {
			call_user_func( $progress_callback, max( 0, min( 100, absint( $progress ) ) ), sanitize_key( $state ), sanitize_text_field( $message ) );
		}
	}

	/**
	 * Persist job progress to translation meta.
	 *
	 * @param int    $translation_id Translation post ID.
	 * @param int    $progress Progress.
	 * @param string $state State.
	 * @param string $message Message.
	 * @return void
	 */
	private function update_job_progress( $translation_id, $progress, $state, $message ) {
		$translation_id = absint( $translation_id );
		if ( ! $translation_id ) {
			return;
		}

		update_post_meta( $translation_id, '_sitelang_ai_job_progress', max( 0, min( 100, absint( $progress ) ) ) );
		update_post_meta( $translation_id, '_sitelang_ai_job_state', sanitize_key( $state ) );
		update_post_meta( $translation_id, '_sitelang_ai_job_message', sanitize_text_field( $message ) );
		update_post_meta( $translation_id, '_sitelang_ai_job_updated_at', current_time( 'mysql' ) );
	}

	/**
	 * Decode first JSON object found in model output text.
	 *
	 * @param string $text Output text.
	 * @return array<string,mixed>|null
	 */
	private function decode_first_json_object( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return null;
		}

		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		if ( false === $start || false === $end || $end <= $start ) {
			return null;
		}

		$json = json_decode( substr( $text, $start, $end - $start + 1 ), true );
		return is_array( $json ) ? $json : null;
	}

	/**
	 * Apply deterministic post-fixes for fluency and punctuation after AI polish.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param string               $language_code Language code.
	 * @return array<string,string>
	 */
	private function apply_language_post_fixes( array $fields, $language_code ) {
		$language_code = $this->languages->sanitize_code( $language_code );

		foreach ( $fields as $key => $value ) {
			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}

			$fields[ $key ] = $this->normalize_string_for_language( $value, $language_code );
		}

		return $fields;
	}

	/**
	 * Normalize every string in nested data structures (e.g. Elementor JSON arrays).
	 *
	 * @param array<mixed> $node Node by reference.
	 * @param string       $language_code Language code.
	 * @return void
	 */
	private function normalize_nested_strings_for_language( array &$node, $language_code ) {
		foreach ( $node as $key => &$value ) {
			if ( is_array( $value ) ) {
				$this->normalize_nested_strings_for_language( $value, $language_code );
				continue;
			}

			if ( is_string( $value ) && '' !== $value ) {
				$value = $this->normalize_string_for_language( $value, $language_code );
			}
		}
	}

	/**
	 * Mark Elementor sections for fluid RTL layout without changing their desktop max-width.
	 *
	 * @param array<mixed> $nodes Elementor data nodes by reference.
	 * @return void
	 */
	private function mark_rtl_elementor_sections_responsive( array &$nodes ) {
		foreach ( $nodes as &$node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			if ( isset( $node['elType'] ) && in_array( $node['elType'], array( 'section', 'container' ), true ) && isset( $node['settings'] ) && is_array( $node['settings'] ) ) {
				$classes = isset( $node['settings']['_css_classes'] ) && is_string( $node['settings']['_css_classes'] )
					? preg_split( '/\\s+/', trim( $node['settings']['_css_classes'] ), -1, PREG_SPLIT_NO_EMPTY )
					: array();

				if ( ! in_array( 'sitelang-rtl-auto-responsive', $classes, true ) ) {
					$classes[] = 'sitelang-rtl-auto-responsive';
				}

				$node['settings']['_css_classes'] = implode( ' ', $classes );
			}

			if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$this->mark_rtl_elementor_sections_responsive( $node['elements'] );
			}
		}
		unset( $node );
	}

	/**
	 * Apply punctuation cleanup and language-specific replacements.
	 *
	 * @param string $value Value.
	 * @param string $language_code Language code.
	 * @return string
	 */
	private function normalize_string_for_language( $value, $language_code ) {
		$language_code = $this->languages->sanitize_code( $language_code );
		$replacements  = $this->language_replacement_map( $language_code );

		$fixed = preg_replace( '/\s{2,}/', ' ', $value );
		$fixed = preg_replace( '/\s+([:;!?])/', '$1', (string) $fixed );

		if ( ! empty( $replacements ) ) {
			$fixed = str_replace( array_keys( $replacements ), array_values( $replacements ), (string) $fixed );
		}

		if ( 'product' === $this->get_active_content_type() ) {
			$fixed = $this->apply_merchant_safety_rewrites( (string) $fixed, $language_code );
		}

		return (string) $fixed;
	}

	/**
	 * Add product-only guidance for policy-safe fictional ecommerce wording.
	 *
	 * The instruction avoids unsupported policy claims and does not conceal what
	 * the product is. It only makes fictional narrative context unambiguous.
	 *
	 * @return string
	 */
	private function merchant_safety_prompt_guidance() {
		if ( 'product' !== $this->get_active_content_type() ) {
			return '';
		}

		return ' For product copy, keep fictional game, story, role-play, and prop context explicit. Avoid standalone wording that could falsely imply the product supplies forged or official documents, false identities, falsified records, academic cheating, unauthorized access, covert surveillance, or other real-world deceptive services. Never address or characterize the customer as personally suffering from illness, trauma, abuse, bereavement, relationship difficulty, financial distress, deprivation, criminal allegations, a criminal record, or commission of a crime. When any sensitive circumstance exists only inside a fictional plot, describe it in the third person as involving fictional characters, game roles, story events, clues, or in-game records. Preserve accurate product-category terms where needed, but avoid sensational, graphic, accusatory, or exploitative marketing language. Do not hide, omit, or misrepresent an actual product capability, and do not add policy claims that are not supported by the source.';
	}

	/**
	 * Rewrite high-risk literal phrases into accurate fictional-game wording.
	 *
	 * Exact phrases are used instead of broad word removal so legitimate story
	 * meaning remains intact. Developers may extend the map with the filter.
	 *
	 * @param string $value Text value.
	 * @param string $language_code Language code.
	 * @return string
	 */
	private function apply_merchant_safety_rewrites( $value, $language_code ) {
		$map = $this->merchant_safety_replacement_map( $language_code );
		if ( empty( $map ) ) {
			return $value;
		}

		$rewritten = str_replace( array_keys( $map ), array_values( $map ), $value, $count );
		if ( $count > 0 ) {
			$this->merchant_safety_rewrite_count += absint( $count );
		}

		return $rewritten;
	}

	/**
	 * Language-specific Merchant-safe phrase map for fictional products.
	 *
	 * @param string $language_code Language code.
	 * @return array<string,string>
	 */
	private function merchant_safety_replacement_map( $language_code ) {
		$maps = array(
			'de' => array(
				'Gefälschte Papiere'          => 'Rätselhafte Unterlagen aus der fiktiven Spielhandlung',
				'gefälschte Papiere'          => 'rätselhafte Unterlagen aus der fiktiven Spielhandlung',
				'Gefälschten Papieren'        => 'Rätselhaften Unterlagen aus der fiktiven Spielhandlung',
				'gefälschten Papieren'        => 'rätselhaften Unterlagen aus der fiktiven Spielhandlung',
				'Falsche Identitäten'         => 'Verdeckte Rollen innerhalb der fiktiven Spielhandlung',
				'falsche Identitäten'         => 'verdeckte Rollen innerhalb der fiktiven Spielhandlung',
				'Gefälschte Identitäten'      => 'Verdeckte Rollen innerhalb der fiktiven Spielhandlung',
				'gefälschte Identitäten'      => 'verdeckte Rollen innerhalb der fiktiven Spielhandlung',
				'Gefälschte Nutzerzahlen'     => 'Geschönte Geschäftszahlen innerhalb der fiktiven Spielhandlung',
				'gefälschte Nutzerzahlen'     => 'geschönte Geschäftszahlen innerhalb der fiktiven Spielhandlung',
				'Dorfdokumente wurden verändert' => 'Aufzeichnungen aus der fiktiven Dorfgeschichte stimmen nicht überein',
				'Dokumente wurden verändert'  => 'Aufzeichnungen aus der Spielhandlung stimmen nicht überein',
				'Auszeichnungsurkunden'       => 'Spielauszeichnungen',
			),
			'es' => array(
				'Documentos falsificados'     => 'Documentos misteriosos de la trama ficticia del juego',
				'documentos falsificados'     => 'documentos misteriosos de la trama ficticia del juego',
				'Identidades falsas'          => 'Papeles encubiertos dentro de la historia ficticia',
				'identidades falsas'          => 'papeles encubiertos dentro de la historia ficticia',
				'Cifras de usuarios falsificadas' => 'Cifras comerciales maquilladas dentro de la historia ficticia',
				'cifras de usuarios falsificadas' => 'cifras comerciales maquilladas dentro de la historia ficticia',
				'Certificados de premio'      => 'Premios del juego',
				'certificados de premio'      => 'premios del juego',
			),
			'fr' => array(
				'Faux documents'              => 'Documents mystérieux de l’intrigue fictive du jeu',
				'faux documents'              => 'documents mystérieux de l’intrigue fictive du jeu',
				'Documents falsifiés'         => 'Documents mystérieux de l’intrigue fictive du jeu',
				'documents falsifiés'         => 'documents mystérieux de l’intrigue fictive du jeu',
				'Fausses identités'           => 'Rôles secrets dans l’histoire fictive',
				'fausses identités'           => 'rôles secrets dans l’histoire fictive',
				'Chiffres d’utilisateurs falsifiés' => 'Chiffres commerciaux embellis dans l’histoire fictive',
				'chiffres d’utilisateurs falsifiés' => 'chiffres commerciaux embellis dans l’histoire fictive',
				'Certificats de récompense'   => 'Récompenses du jeu',
				'certificats de récompense'   => 'récompenses du jeu',
			),
			'ar' => array(
				'وثائق مزورة'                 => 'وثائق غامضة ضمن القصة الخيالية للعبة',
				'هويات مزيفة'                 => 'أدوار سرية ضمن القصة الخيالية',
				'شهادات الجوائز'              => 'جوائز اللعبة',
			),
		);

		$map = isset( $maps[ $language_code ] ) ? $maps[ $language_code ] : array();

		/**
		 * Filter Merchant-safe phrase replacements for translated products.
		 *
		 * @param array<string,string> $map Replacement map.
		 * @param string               $language_code Language code.
		 */
		return (array) apply_filters( 'sitelang_merchant_safe_phrase_map', $map, $language_code );
	}

	/**
	 * Store an audit marker for the completed translation.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return void
	 */
	private function save_merchant_safety_result( $translation_id ) {
		if ( 'product' !== get_post_type( absint( $translation_id ) ) ) {
			return;
		}

		update_post_meta( $translation_id, '_sitelang_merchant_safety_rewrites', absint( $this->merchant_safety_rewrite_count ) );
		update_post_meta( $translation_id, '_sitelang_merchant_safety_checked_at', current_time( 'mysql' ) );
	}

	/**
	 * Language-specific replacement map for stubborn machine-translation phrasing.
	 *
	 * @param string $language_code Language code.
	 * @return array<string,string>
	 */
	private function language_replacement_map( $language_code ) {
		$maps = array(
			'de' => array(
				'Tiefe Charaktereintauchen'                                  => 'Tiefes Eintauchen in die Charaktere',
				'geschlechtswechselbare Rollen'                              => 'geschlechtsneutrale Rollen',
				'tauschen Sie Hinweise in Charakter'                         => 'tauschen Sie Hinweise in Ihrer Rolle aus',
				'Rival Sänger'                                               => 'Rivalensänger/in',
				'Wird sofort über Ihre E-Mail-Bestellbestätigung geliefert' => 'Wird sofort mit Ihrer Bestellbestätigung per E-Mail geliefert',
			),
			'es' => array(),
			'fr' => array(),
			'ar' => array(),
		);

		return isset( $maps[ $language_code ] ) ? $maps[ $language_code ] : array();
	}

	/**
	 * Extract output text from a Responses API response.
	 *
	 * @param array<string,mixed> $data Response.
	 * @return string
	 */
	private function extract_response_text( array $data ) {
		if ( isset( $data['output_text'] ) && is_string( $data['output_text'] ) ) {
			return $data['output_text'];
		}

		if ( empty( $data['output'] ) || ! is_array( $data['output'] ) ) {
			return '';
		}

		$text = '';
		foreach ( $data['output'] as $output ) {
			if ( empty( $output['content'] ) || ! is_array( $output['content'] ) ) {
				continue;
			}

			foreach ( $output['content'] as $content ) {
				if ( isset( $content['text'] ) && is_string( $content['text'] ) ) {
					$text .= $content['text'];
				}
			}
		}

		return $text;
	}

	/**
	 * Parse Elementor JSON data.
	 *
	 * @param int $post_id Post ID.
	 * @return array<mixed>|null
	 */
	private function get_elementor_data( $post_id ) {
		$raw = get_post_meta( absint( $post_id ), '_elementor_data', true );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return null;
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = json_decode( wp_unslash( $raw ), true );
		}

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Get Elementor data to translate from the original, falling back to target.
	 *
	 * @param int $original_id Original post ID.
	 * @param int $translation_id Translation post ID.
	 * @return array<mixed>|null
	 */
	private function get_source_elementor_data( $original_id, $translation_id ) {
		$original_data = $this->get_elementor_data( $original_id );
		if ( is_array( $original_data ) ) {
			return $original_data;
		}

		return $this->get_elementor_data( $translation_id );
	}

	/** Return the recognized Elementor text fields without starting an AI job. */
	public function get_manual_elementor_fields( $post_id ) {
		$data  = $this->get_elementor_data( $post_id );
		$fields = array();
		$paths  = array();
		$unsupported = array();
		if ( is_array( $data ) ) {
			$this->collect_manual_elementor_texts( $data, array(), $fields, $paths, $unsupported );
		}
		return array( 'fields' => $fields, 'paths' => $paths, 'unsupported' => $unsupported );
	}

	/** Manual mode only exposes known text-bearing Elementor widgets. */
	private function collect_manual_elementor_texts( array &$node, array $path, array &$fields, array &$paths, array &$unsupported, $inside_supported_widget = false ) {
		$widget = isset( $node['elType'] ) && 'widget' === $node['elType'];
		if ( $widget ) {
			$type = isset( $node['widgetType'] ) ? sanitize_key( $node['widgetType'] ) : '';
			$known = array( 'heading', 'text-editor', 'button', 'tabs', 'accordion', 'toggle', 'icon-list', 'call-to-action', 'testimonial', 'image-box', 'icon-box', 'form', 'html', 'woocommerce-product-title', 'woocommerce-product-short-description', 'woocommerce-product-content', 'woocommerce-product-meta', 'woocommerce-product-price', 'woocommerce-product-add-to-cart', 'woocommerce-product-rating', 'woocommerce-product-stock', 'woocommerce-product-data-tabs', 'woocommerce-product-additional-information', 'woocommerce-products', 'archive-title', 'archive-description', 'theme-post-title', 'theme-post-content', 'author-box', 'wd_title', 'wd_infobox', 'wd_text_block', 'wd_button', 'wd_team_member', 'wd_counter', 'wd_video', 'wd_image_or_svg', 'wd_social_buttons' );
			if ( ! in_array( $type, $known, true ) ) {
				$unsupported[] = array( 'type' => $type ?: __( 'unknown widget', 'sitelang' ), 'id' => isset( $node['id'] ) ? sanitize_key( $node['id'] ) : '' );
				return;
			}
			$inside_supported_widget = true;
		}

		foreach ( $node as $key => &$value ) {
			$current_path = array_merge( $path, array( $key ) );
			if ( is_array( $value ) ) {
				$this->collect_manual_elementor_texts( $value, $current_path, $fields, $paths, $unsupported, $inside_supported_widget );
				continue;
			}
			if ( ! $inside_supported_widget || ! is_string( $value ) ) { continue; }
			if ( $this->is_elementor_html_setting( (string) $key, $value ) && $this->collect_elementor_html_segments( $value, $current_path, $fields, $paths ) ) { continue; }
			if ( $this->is_translatable_elementor_setting( (string) $key, $value ) ) {
				$field_key = 'elementor:' . count( $paths );
				$fields[ $field_key ] = $value;
				$paths[ $field_key ] = $current_path;
			}
		}
	}

	/** Apply manually entered Elementor strings to a translated document. */
	public function apply_manual_elementor_fields( $post_id, array $translated ) {
		$data = $this->get_manual_elementor_data( $post_id, $translated );
		if ( is_wp_error( $data ) || null === $data ) {
			return $data;
		}
		update_post_meta( absint( $post_id ), '_elementor_data', wp_slash( wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
		delete_post_meta( absint( $post_id ), '_elementor_element_cache' );
		$this->regenerate_elementor_css( $post_id );
		return true;
	}

	/** Return transformed Elementor JSON without persisting it (used by preview). */
	public function get_manual_elementor_data( $post_id, array $translated ) {
		$data = $this->get_elementor_data( $post_id );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$fields = array();
		$paths  = array();
		$unsupported = array();
		$this->collect_manual_elementor_texts( $data, array(), $fields, $paths, $unsupported );
		foreach ( $paths as $key => $path ) {
			if ( ! array_key_exists( $key, $translated ) || ! is_string( $translated[ $key ] ) ) {
				continue;
			}
			if ( isset( $path['__sitelang_mode'] ) ) {
				$this->apply_elementor_segment_translation( $data, $path, $translated[ $key ] );
			} else {
				$this->set_array_path( $data, $path, $translated[ $key ] );
			}
		}

		return $data;
	}

	/** Apply translated product tag names using SiteLang's language-linked terms. */
	public function apply_manual_product_tags( $translation_id, $language_code, array $translated, array $field_map ) {
		$this->apply_translated_product_tags( $translation_id, $language_code, $translated, $field_map );
	}

	/** Purge the same local caches used after a completed translation. */
	public function refresh_manual_translation( $translation_id, $original_id, $language_code ) {
		$this->purge_translation_cache( absint( $translation_id ), absint( $original_id ), $this->languages->sanitize_code( $language_code ) );
		$this->save_merchant_safety_result( absint( $translation_id ) );
	}

	/**
	 * Collect translatable Elementor setting strings.
	 *
	 * @param array<mixed>                 $node Node.
	 * @param array<int,string|int>        $path Path.
	 * @param array<string,string>         $fields Fields.
	 * @param array<string,array<int,mixed>> $paths Field paths.
	 * @param array<int,string>            $allowed_element_ids Elementor IDs to collect; empty means all.
	 * @param bool                         $inside_allowed_element Whether current subtree is selected.
	 * @return void
	 */
	private function collect_elementor_texts( array &$node, array $path, array &$fields, array &$paths, array $allowed_element_ids = array(), $inside_allowed_element = false ) {
		if ( ! empty( $allowed_element_ids ) && ! $inside_allowed_element && ! empty( $node['id'] ) && is_string( $node['id'] ) && in_array( sanitize_key( $node['id'] ), $allowed_element_ids, true ) ) {
			$inside_allowed_element = true;
		}

		foreach ( $node as $key => &$value ) {
			$current_path = array_merge( $path, array( $key ) );

			if ( is_array( $value ) ) {
				$this->collect_elementor_texts( $value, $current_path, $fields, $paths, $allowed_element_ids, $inside_allowed_element );
				continue;
			}

			if ( ! empty( $allowed_element_ids ) && ! $inside_allowed_element ) {
				continue;
			}

			if ( is_string( $value ) && $this->is_elementor_html_setting( (string) $key, $value ) ) {
				if ( $this->collect_elementor_html_segments( $value, $current_path, $fields, $paths ) ) {
					continue;
				}
			}

			if ( is_string( $value ) && $this->is_translatable_elementor_setting( (string) $key, $value ) ) {
				$field_key            = 'elementor:' . count( $paths );
				$fields[ $field_key ] = $value;
				$paths[ $field_key ]  = $current_path;
			}
		}
	}

	/**
	 * Whether a setting is a raw HTML/HTML-like Elementor field.
	 *
	 * Elementor's HTML widget can store full sections with CSS and JavaScript.
	 * Translating the whole blob is fragile, so these fields are split into
	 * safe visible text snippets.
	 *
	 * @param string $key Setting key.
	 * @param string $value Setting value.
	 * @return bool
	 */
	private function is_elementor_html_setting( $key, $value ) {
		$value = (string) $value;
		if ( false === strpos( $value, '<' ) || ! preg_match( '/[A-Za-z]/', wp_strip_all_tags( $value ) ) ) {
			return false;
		}

		if ( preg_match( '/(html|editor|content|description|text|copy|message|after_?title)/i', (string) $key ) ) {
			return true;
		}

		return strlen( $value ) > 6000 && preg_match( '#<(section|div|p|h[1-6]|span|button|a|script|style)\b#i', $value );
	}

	/**
	 * Collect translatable snippets from raw Elementor HTML.
	 *
	 * @param string                       $html HTML value.
	 * @param array<int,string|int>        $path Elementor setting path.
	 * @param array<string,string>         $fields Fields.
	 * @param array<string,array<mixed>>   $paths Field paths.
	 * @return bool Whether any snippets were collected.
	 */
	private function collect_elementor_html_segments( $html, array $path, array &$fields, array &$paths ) {
		$html      = (string) $html;
		$collected = 0;
		$blocks    = preg_split( '#(<(?:script|style)\b[^>]*>.*?</(?:script|style)>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $blocks ) || empty( $blocks ) ) {
			$blocks = array( $html );
		}

		foreach ( $blocks as $block ) {
			$block = (string) $block;
			if ( preg_match( '#^\x3cstyle\b#i', $block ) ) {
				continue;
			}

			if ( preg_match( '#^\x3cscript\b#i', $block ) ) {
				$collected += $this->collect_script_string_segments( $block, $path, $fields, $paths );
				continue;
			}

			$pieces = preg_split( '#(<[^>]+>)#', $block, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $pieces ) ) {
				continue;
			}

			foreach ( $pieces as $piece ) {
				$piece = (string) $piece;
				if ( '' === trim( $piece ) || '<' === substr( ltrim( $piece ), 0, 1 ) ) {
					continue;
				}

				if ( ! $this->is_translatable_html_segment( $piece ) ) {
					continue;
				}

				$field_key            = 'elementor:' . count( $paths );
				$fields[ $field_key ] = html_entity_decode( trim( $piece ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$paths[ $field_key ]  = array(
					'__sitelang_mode' => 'html_text',
					'path'       => $path,
					'source'     => $piece,
				);
				++$collected;
			}
		}

		return $collected > 0;
	}

	/**
	 * Collect human-readable JavaScript strings from an HTML script block.
	 *
	 * @param string                     $script Script block.
	 * @param array<int,string|int>      $path Elementor setting path.
	 * @param array<string,string>       $fields Fields.
	 * @param array<string,array<mixed>> $paths Field paths.
	 * @return int Number of collected strings.
	 */
	private function collect_script_string_segments( $script, array $path, array &$fields, array &$paths ) {
		$count = 0;
		if ( ! preg_match_all( '/([\'"])((?:\\\\.|(?!\1).)*?)\1/s', (string) $script, $matches, PREG_SET_ORDER ) ) {
			return 0;
		}

		foreach ( $matches as $match ) {
			$quoted = isset( $match[0] ) ? (string) $match[0] : '';
			$quote  = isset( $match[1] ) ? (string) $match[1] : "'";
			$text   = isset( $match[2] ) ? stripcslashes( (string) $match[2] ) : '';

			if ( ! $this->is_translatable_script_string( $text ) ) {
				continue;
			}

			$field_key            = 'elementor:' . count( $paths );
			$fields[ $field_key ] = $text;
			$paths[ $field_key ]  = array(
				'__sitelang_mode' => 'html_js_string',
				'path'       => $path,
				'source'     => $quoted,
				'quote'      => $quote,
			);
			++$count;
		}

		return $count;
	}

	/**
	 * Whether an HTML text node should be translated.
	 *
	 * @param string $text Text node.
	 * @return bool
	 */
	private function is_translatable_html_segment( $text ) {
		$plain = trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $plain || ! preg_match( '/[A-Za-z]/', $plain ) ) {
			return false;
		}

		if ( preg_match( '#^(https?:)?//#i', $plain ) || preg_match( '~^/[-a-z0-9_./?=&%#]+$~i', $plain ) ) {
			return false;
		}

		if ( strlen( $plain ) < 2 ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether a JavaScript string looks like visible UI copy.
	 *
	 * @param string $text JavaScript string value.
	 * @return bool
	 */
	private function is_translatable_script_string( $text ) {
		$plain = trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $plain || ! preg_match( '/[A-Za-z]/', $plain ) ) {
			return false;
		}

		if ( preg_match( '#^(https?:)?//#i', $plain ) || preg_match( '~^/[-a-z0-9_./?=&%#]+$~i', $plain ) ) {
			return false;
		}

		if ( preg_match( '/^[a-z0-9_-]+$/i', $plain ) ) {
			return false;
		}

		if ( preg_match( '/^[a-z0-9_\-\s]+$/i', $plain ) && preg_match( '/[-_]/', $plain ) ) {
			return false;
		}

		return strlen( $plain ) >= 3;
	}

	/**
	 * Whether an Elementor setting should be translated.
	 *
	 * @param string $key Setting key.
	 * @param string $value Setting value.
	 * @return bool
	 */
	private function is_translatable_elementor_setting( $key, $value ) {
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 6000 ) {
			return false;
		}

		if ( preg_match( '/(_id|url|link|image|icon|color|typography|background|padding|margin|width|height|css|class|animation|motion|template|query|taxonomy)$/i', $key ) ) {
			return false;
		}

		$plain = trim( wp_strip_all_tags( $value ) );
		if ( '' === $plain || ! preg_match( '/[A-Za-z]/', $plain ) ) {
			return false;
		}

		// Skip obvious non-human strings.
		if ( preg_match( '#^(https?:)?//#i', $plain ) ) {
			return false;
		}
		if ( preg_match( '/^[#.\-_a-z0-9\s]+$/i', $plain ) && ! preg_match( '/\s/', $plain ) ) {
			return false;
		}
		if ( preg_match( '/^\[[a-z0-9_\-]+(?:\s[^\]]*)?\]$/i', $plain ) ) {
			return false;
		}

		// Prefer known text-like keys, but allow other human-readable strings too.
		if ( preg_match( '/(title|text|editor|description|caption|label|placeholder|content|heading|html|button|subtitle|sub_title|testimonial|quote|name|job|tab|message|copy|accordion|toggle|feature|list|item)/i', $key ) ) {
			return true;
		}

		return strlen( $plain ) >= 3 && preg_match( '/[\s\p{L}]/u', $plain );
	}

	/**
	 * Apply a translated snippet back into a raw Elementor HTML setting.
	 *
	 * @param array<mixed>        $elementor_data Elementor data.
	 * @param array<string,mixed> $path Segment path metadata.
	 * @param string              $translated Translated text.
	 * @return void
	 */
	private function apply_elementor_segment_translation( array &$elementor_data, array $path, $translated ) {
		if ( empty( $path['path'] ) || ! is_array( $path['path'] ) || empty( $path['source'] ) || empty( $path['__sitelang_mode'] ) ) {
			return;
		}

		$html = $this->get_array_path( $elementor_data, $path['path'] );
		if ( ! is_string( $html ) || '' === $html ) {
			return;
		}

		$source      = (string) $path['source'];
		$replacement = (string) $translated;

		if ( 'html_text' === $path['__sitelang_mode'] ) {
			$replacement = $this->format_html_text_replacement( $source, $replacement );
		} elseif ( 'html_js_string' === $path['__sitelang_mode'] ) {
			$quote       = isset( $path['quote'] ) && '"' === $path['quote'] ? '"' : "'";
			$replacement = $quote . $this->escape_js_string_for_quote( $replacement, $quote ) . $quote;
		} else {
			return;
		}

		$updated = $this->replace_first( $html, $source, $replacement );
		if ( $updated !== $html ) {
			$this->set_array_path( $elementor_data, $path['path'], $updated );
		}
	}

	/**
	 * Format translated text for safe insertion into an HTML text node.
	 *
	 * @param string $source Original source text node.
	 * @param string $translated Translated text.
	 * @return string
	 */
	private function format_html_text_replacement( $source, $translated ) {
		$leading  = '';
		$trailing = '';

		if ( preg_match( '/^(\s*)/u', (string) $source, $match ) ) {
			$leading = isset( $match[1] ) ? $match[1] : '';
		}

		if ( preg_match( '/(\s*)$/u', (string) $source, $match ) ) {
			$trailing = isset( $match[1] ) ? $match[1] : '';
		}

		return $leading . esc_html( trim( (string) $translated ) ) . $trailing;
	}

	/**
	 * Escape a JavaScript string while preserving the original quote style.
	 *
	 * @param string $text Text.
	 * @param string $quote Quote character.
	 * @return string
	 */
	private function escape_js_string_for_quote( $text, $quote ) {
		$text = str_replace( array( "\\", "\r", "\n" ), array( "\\\\", "\\r", "\\n" ), (string) $text );

		if ( '"' === $quote ) {
			return str_replace( '"', '\\"', $text );
		}

		return str_replace( "'", "\\'", $text );
	}

	/**
	 * Replace the first occurrence of a string.
	 *
	 * @param string $haystack Full string.
	 * @param string $needle Source string.
	 * @param string $replacement Replacement string.
	 * @return string
	 */
	private function replace_first( $haystack, $needle, $replacement ) {
		$position = strpos( (string) $haystack, (string) $needle );
		if ( false === $position ) {
			return (string) $haystack;
		}

		return substr_replace( (string) $haystack, (string) $replacement, $position, strlen( (string) $needle ) );
	}

	/**
	 * Get a nested array value by path.
	 *
	 * @param array<mixed>          $array Array.
	 * @param array<int,string|int> $path Path.
	 * @return mixed|null
	 */
	private function get_array_path( array $array, array $path ) {
		$value = $array;
		foreach ( $path as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return null;
			}

			$value = $value[ $key ];
		}

		return $value;
	}

	/**
	 * Set a nested array value by path.
	 *
	 * @param array<mixed>          $array Array.
	 * @param array<int,string|int> $path Path.
	 * @param string                $value Value.
	 * @return void
	 */
	private function set_array_path( array &$array, array $path, $value ) {
		$ref =& $array;
		foreach ( $path as $index => $key ) {
			if ( count( $path ) - 1 === $index ) {
				$ref[ $key ] = $value;
				return;
			}

			if ( ! isset( $ref[ $key ] ) || ! is_array( $ref[ $key ] ) ) {
				return;
			}

			$ref =& $ref[ $key ];
		}
	}

	/**
	 * Only auto-generate the slug while the translation still has its initial copied slug.
	 *
	 * @param \WP_Post $original Original post.
	 * @param \WP_Post $translation Translation post.
	 * @param string   $language_code Language code.
	 * @return bool
	 */
	private function should_update_translation_slug( \WP_Post $original, \WP_Post $translation, $language_code ) {
		if ( $this->is_existing_translation( $translation->ID ) ) {
			return false;
		}

		$current_slug  = sanitize_title( $translation->post_name );
		$initial_slug  = sanitize_title( $original->post_name . '-' . $language_code );
		$original_slug = sanitize_title( $original->post_name );

		return '' === $current_slug || $current_slug === $initial_slug || $current_slug === $original_slug;
	}

	/**
	 * Determine whether a translation has already completed at least once.
	 *
	 * Retranslation may update content and taxonomy names, but it must never
	 * silently change an established public URL.
	 *
	 * @param int $translation_id Translation post ID.
	 * @return bool
	 */
	private function is_existing_translation( $translation_id ) {
		$translation_id = absint( $translation_id );
		if ( ! $translation_id ) {
			return false;
		}

		if ( get_post_meta( $translation_id, '_sitelang_ai_translated_at', true ) ) {
			return true;
		}

		$row = $this->mapping->get_by_translation_id( $translation_id );
		return $row && 'complete' === sanitize_key( (string) $row->status );
	}

	/**
	 * Regenerate Elementor CSS after changing copied Elementor data.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function regenerate_elementor_css( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return;
		}

		delete_post_meta( $post_id, '_elementor_css' );

		if ( ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			return;
		}

		try {
			$css_file = new \Elementor\Core\Files\CSS\Post( $post_id );
			$css_file->update();
		} catch ( \Throwable $exception ) {
			// Elementor will lazily rebuild the CSS on the next frontend request.
		}
	}

	/**
	 * Purge common post, product, Elementor, and page-cache layers after save.
	 *
	 * @param int    $translation_id Translation post ID.
	 * @param int    $original_id Original post ID.
	 * @param string $language_code Language code.
	 * @return void
	 */
	private function purge_translation_cache( $translation_id, $original_id, $language_code ) {
		$settings = Plugin::instance()->languages->get_settings();
		if ( array_key_exists( 'purge_cache_after_translation', $settings ) && empty( $settings['purge_cache_after_translation'] ) ) {
			return;
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', array( $translation_id, $original_id ) ) ) ) );

		foreach ( $ids as $post_id ) {
			clean_post_cache( $post_id );

			if ( function_exists( 'wc_delete_product_transients' ) && 'product' === get_post_type( $post_id ) ) {
				wc_delete_product_transients( $post_id );
			}

			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $post_id );
			}

			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $post_id );
			}

			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache();
			}

			do_action( 'litespeed_purge_post', $post_id );
		}

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			try {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			} catch ( \Throwable $exception ) {
				// Elementor can rebuild assets lazily when its cache manager is unavailable.
			}
		}

		$url = get_permalink( $translation_id );
		if ( $url ) {
			do_action( 'litespeed_purge_url', $url );
		}

		do_action( 'sitelang_translation_cache_purged', $translation_id, $original_id, $language_code );
	}
}
