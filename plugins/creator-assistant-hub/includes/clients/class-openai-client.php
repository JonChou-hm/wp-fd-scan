<?php
/**
 * The OpenAi_Client class acts as a wrapper for using the OpenAI API. It provides
 * functionalities to initialize the API client, retrieve text embeddings, and generate
 * summarized content from user-provided text.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Clients;

use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A client class for interacting with the OpenAI API.
 * Provides methods for initializing the API client, generating text embeddings,
 * and summarizing text using various OpenAI models.
 *
 * All requests are made via wp_remote_post / wp_remote_get so they flow through
 * the WordPress HTTP API (proxy, SSL, and hosting-level filters are respected).
 */
class OpenAi_Client extends Cache {
	/**
	 * Model of the 'fast' profile, kept for code that still reads it.
	 *
	 * @deprecated 1.4.0 Use profile( 'fast' ) or profile( 'reasoning' ): a model
	 *             alone is not enough to make a call (see profile()).
	 *
	 * @var string
	 */
	const MODEL = 'gpt-6-luna';

	/**
	 * Output budget of the 'fast' profile, reasoning included.
	 *
	 * A reasoning model counts its reasoning tokens against max_output_tokens. With
	 * the 300 the summaries used to have, gpt-5-nano spent all of them reasoning (256
	 * on a short text) and the response came back incomplete with no text, so no post
	 * ever got a summary. A summary itself is a few hundred tokens; the rest is
	 * headroom for the reasoning.
	 */
	const SUMMARIZE_MAX_OUTPUT_TOKENS = 2000;

	/**
	 * Instructions summarize() sends to the model.
	 *
	 * Design decision: public so creator-assistant-planner can reuse the same
	 * wording in its structured candidate prompt. A planned article and a
	 * published post are then summarized in the same format, and their
	 * embeddings compare like with like.
	 *
	 * @var string
	 */
	const SUMMARIZE_INSTRUCTIONS = 'You summarize articles for semantic indexing and duplicate detection. Write a summary of 3 to 5 sentences in the same language as the original content, as plain prose in a single paragraph, without lists, headings or Markdown. State the main topic, the angle or purpose of the article, and the subtopics it covers; when the text contains Markdown headings (lines starting with #), use them to identify the subtopics. Describe the content directly, without opening phrases such as "This article". Do not include opinions, marketing language or marginal details.';

	/**
	 * Raw API key used for all HTTP requests.
	 *
	 * @var string
	 */
	private static string $api_key = '';

	/**
	 * Initializes the OpenAI client with the provided API key.
	 *
	 * @param string $api_key The API key to authenticate requests.
	 *
	 * @return void
	 */
	public static function init( string $api_key ): void {
		self::$api_key = $api_key;
	}

	/**
	 * Tells whether the client was given an API key.
	 *
	 * Features::init_clients() gives it only once the terms are accepted, so
	 * on the request that accepts them the client has none yet.
	 *
	 * @return bool True when the API key is set, false otherwise.
	 */
	public static function is_configured(): bool {
		return (bool) self::$api_key;
	}

	/**
	 * Returns the settings of a model profile, to pass as the $options of
	 * get_structured_response() (or to read the model from).
	 *
	 * Two profiles, by how hard the task is:
	 * - 'fast': short answers someone may be waiting for (summaries, the AI
	 *   answer of the search);
	 * - 'reasoning': choices and structured output (links, category names,
	 *   plan suggestions, cover art direction).
	 * Any other name gets the 'reasoning' defaults, and still goes through the
	 * filter with its own name, so a site can define more profiles.
	 *
	 * Design decision: a profile is model, reasoning effort, timeout and output
	 * budget together, not a model name, because changing the model alone
	 * breaks calls (a model without reasoning rejects the effort; a reasoning
	 * model can spend a small budget on reasoning and return no text). Add-ons
	 * read it through this method, never through constants, so that a model
	 * update only touches Hub and a site or Hub Pro can override it with the
	 * filter. Embeddings and images stay outside the profiles: changing the
	 * embedding model invalidates every stored vector, and image models are
	 * chosen by the add-on that draws.
	 *
	 * @param string $name 'fast' or 'reasoning'.
	 *
	 * @return array{model: string, reasoning_effort: string, timeout: int, max_output_tokens: int|null}
	 *               'reasoning_effort' is '' when none is sent (a model without
	 *               reasoning); 'max_output_tokens' is null when no budget is sent
	 *               (the model's own limit); 'timeout' is in seconds.
	 */
	public static function profile( string $name ): array {
		$defaults = 'fast' === $name
			? array(
				'model'             => 'gpt-6-luna',
				// 'low', not 'none': every chat model offered by Hub Pro accepts it.
				'reasoning_effort'  => 'low',
				'timeout'           => 30, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- OpenAI with reasoning; the same 30 seconds request() always defaulted to.
				'max_output_tokens' => self::SUMMARIZE_MAX_OUTPUT_TOKENS,
			)
			: array(
				'model'             => 'gpt-6-luna',
				'reasoning_effort'  => 'medium',
				'timeout'           => 120, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- reasoning model, called from background jobs, never in a visitor's request.
				'max_output_tokens' => null,
			);

		/**
		 * Filters a model profile.
		 *
		 * The model must accept the reasoning effort: set 'reasoning_effort' to ''
		 * for a model without reasoning. Invalid values fall back to the defaults.
		 *
		 * @param array  $profile 'model', 'reasoning_effort', 'timeout' (seconds) and 'max_output_tokens' (int or null).
		 * @param string $name    Name of the profile, e.g. 'fast' or 'reasoning'.
		 */
		// A third-party filter can return anything: the type is mixed, and validated_profile() keeps the defaults.
		/** @var mixed $filtered */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort -- Inline type, no description.
		$filtered = apply_filters( 'creator_assistant_hub_openai_profile', $defaults, $name );

		return self::validated_profile( $filtered, $defaults );
	}

	/**
	 * The profile of a call made for a feature declared on the
	 * creator_assistant_hub_openai_features filter (see OpenAi_Features).
	 *
	 * Starts from the profile the feature declares, which has already been
	 * through creator_assistant_hub_openai_profile, then applies
	 * creator_assistant_hub_openai_feature_profile, where Hub Pro sets the
	 * model chosen for the feature.
	 *
	 * Design decision: a feature id that no active plugin declared gets the
	 * 'reasoning' profile and a log line, without the feature filter: a typo in
	 * an add-on must not stop its call, and the choice of Hub Pro only exists
	 * for declared features.
	 *
	 * @param string $id Id of the feature, e.g. 'links_plan'.
	 *
	 * @return array{model: string, reasoning_effort: string, timeout: int, max_output_tokens: int|null, image_model: string}
	 *               The values of profile(), plus 'image_model': the image model of an
	 *               image_generation feature, '' for any other.
	 */
	public static function feature( string $id ): array {
		$feature = OpenAi_Features::get( $id );

		if ( null === $feature ) {
			Plugin::log( '[creator-assistant] OpenAi_Client::feature: no active plugin declares the feature ' . $id . ', using the reasoning profile.' );

			return array_merge( self::profile( 'reasoning' ), array( 'image_model' => '' ) );
		}

		$defaults = array_merge( self::profile( $feature['profile'] ), array( 'image_model' => $feature['image_model'] ) );

		/**
		 * Filters the profile of a call made for a feature (Hub Pro sets the
		 * model chosen for it in its settings).
		 *
		 * The model must accept the reasoning effort: set 'reasoning_effort' to ''
		 * for a model without reasoning. Invalid values fall back to the profile.
		 *
		 * @param array  $profile 'model', 'reasoning_effort', 'timeout' (seconds), 'max_output_tokens'
		 *                        (int or null) and 'image_model' ('' unless the feature draws).
		 * @param string $id      Id of the feature.
		 * @param array  $feature The feature as declared, normalized (see OpenAi_Features::all()).
		 */
		/** @var mixed $filtered */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort -- Inline type, no description.
		$filtered = apply_filters( 'creator_assistant_hub_openai_feature_profile', $defaults, $id, $feature );
		$profile  = self::validated_profile( $filtered, $defaults );

		$profile['image_model'] = is_array( $filtered ) && isset( $filtered['image_model'] ) && is_string( $filtered['image_model'] ) && '' !== $filtered['image_model']
			? $filtered['image_model']
			: $defaults['image_model'];

		return $profile;
	}

	/**
	 * The values of a filtered profile that are valid, the defaults for the others.
	 *
	 * @param mixed $filtered Filter result: anything a third-party filter returned.
	 * @param array $defaults The profile before the filter.
	 *
	 * @return array{model: string, reasoning_effort: string, timeout: int, max_output_tokens: int|null}
	 */
	private static function validated_profile( $filtered, array $defaults ): array {
		$filtered = is_array( $filtered ) ? $filtered : array();

		return array(
			'model'             => isset( $filtered['model'] ) && is_string( $filtered['model'] ) && '' !== $filtered['model'] ? $filtered['model'] : $defaults['model'],
			'reasoning_effort'  => isset( $filtered['reasoning_effort'] ) && is_string( $filtered['reasoning_effort'] ) ? $filtered['reasoning_effort'] : $defaults['reasoning_effort'],
			'timeout'           => isset( $filtered['timeout'] ) && is_int( $filtered['timeout'] ) && $filtered['timeout'] > 0 ? $filtered['timeout'] : $defaults['timeout'],
			'max_output_tokens' => array_key_exists( 'max_output_tokens', $filtered ) && ( null === $filtered['max_output_tokens'] || ( is_int( $filtered['max_output_tokens'] ) && $filtered['max_output_tokens'] > 0 ) )
				? $filtered['max_output_tokens']
				: $defaults['max_output_tokens'],
		);
	}

	/**
	 * Adds the reasoning effort and the output budget of a profile (or of the
	 * caller's options) to a Responses API request body.
	 *
	 * @param array $body    Request body.
	 * @param mixed $effort  Reasoning effort; sent only as a non-empty string.
	 * @param mixed $tokens  Output budget; sent only as a positive integer.
	 *
	 * @return array The body with 'reasoning' and 'max_output_tokens' when they apply.
	 */
	private static function with_profile_limits( array $body, $effort, $tokens ): array {
		// The value is not checked against a fixed list on purpose: the accepted
		// efforts change per model (newer ones accept 'none' and 'xhigh', 5.1+
		// reject 'minimal'), so a list here would go stale; the API validates it.
		if ( is_string( $effort ) && '' !== $effort ) {
			$body['reasoning'] = array( 'effort' => $effort );
		}

		if ( is_int( $tokens ) && $tokens > 0 ) {
			$body['max_output_tokens'] = $tokens;
		}

		return $body;
	}

	/**
	 * The profile of a text call: the profile of the feature in
	 * $options['feature'] (or of $feature when the caller gives none), the
	 * 'fast' profile without a declared feature.
	 *
	 * Design decision: a feature no active plugin declares keeps the method's
	 * own 'fast' profile, not the 'reasoning' fallback of feature(): these calls
	 * run where someone waits (a summary on save, an answer on a search page),
	 * and the profile they always had is the safe default.
	 *
	 * @param array  $options Options of the caller: only 'feature' is read.
	 * @param string $feature Feature of the method when the caller gives none, '' for none.
	 *
	 * @return array{model: string, reasoning_effort: string, timeout: int, max_output_tokens: int|null}
	 */
	private static function text_profile( array $options, string $feature = '' ): array {
		if ( isset( $options['feature'] ) && is_string( $options['feature'] ) && '' !== $options['feature'] ) {
			$feature = $options['feature'];

			if ( null === OpenAi_Features::get( $feature ) ) {
				Plugin::log( '[creator-assistant] OpenAi_Client: no active plugin declares the feature ' . $feature . ', using the fast profile.' );
			}
		}

		if ( '' === $feature || null === OpenAi_Features::get( $feature ) ) {
			return self::profile( 'fast' );
		}

		$profile = self::feature( $feature );
		unset( $profile['image_model'] );

		return $profile;
	}

	/**
	 * Fills the options of a call from a profile, as a whole: the profile of
	 * the feature in 'feature' (see feature()), or the 'reasoning' profile.
	 *
	 * Design decision: a caller that chooses its own model is outside the
	 * profile, so it inherits neither its effort nor its timeout nor its budget
	 * (the profile's effort could be rejected by that model); it gets the values
	 * the client used before profiles existed: no effort, $timeout, no budget.
	 * Its own model also wins over 'feature', so the site code that picks a model
	 * keeps the last word over the choice of Hub Pro.
	 *
	 * @param array $options Options of the caller, already filtered.
	 * @param int   $timeout Timeout of a caller with its own model, in seconds.
	 *
	 * @return array{model: string, reasoning_effort: mixed, timeout: int, max_output_tokens: mixed, image_model: string}
	 *               'image_model' is the image model of the feature, '' without one.
	 */
	private static function resolve_options( array $options, int $timeout ): array {
		$own_model = isset( $options['model'] ) && is_string( $options['model'] ) && '' !== $options['model'];

		if ( $own_model ) {
			$defaults = array(
				'model'             => $options['model'],
				'reasoning_effort'  => '',
				'timeout'           => $timeout,
				'max_output_tokens' => null,
				'image_model'       => '',
			);
		} elseif ( isset( $options['feature'] ) && is_string( $options['feature'] ) && '' !== $options['feature'] ) {
			$defaults = self::feature( $options['feature'] );
		} else {
			$defaults = array_merge( self::profile( 'reasoning' ), array( 'image_model' => '' ) );
		}

		return array(
			'model'             => $defaults['model'],
			'reasoning_effort'  => array_key_exists( 'reasoning_effort', $options ) ? $options['reasoning_effort'] : $defaults['reasoning_effort'],
			'timeout'           => isset( $options['timeout'] ) && (int) $options['timeout'] > 0 ? (int) $options['timeout'] : $defaults['timeout'],
			'max_output_tokens' => array_key_exists( 'max_output_tokens', $options ) ? $options['max_output_tokens'] : $defaults['max_output_tokens'],
			'image_model'       => $defaults['image_model'],
		);
	}

	/**
	 * Sends a POST request to the OpenAI API and returns the decoded JSON response.
	 *
	 * Acts as a thin transport layer: sets the Authorization header, encodes the
	 * body as JSON, and delegates to wp_remote_post so the request respects the
	 * WordPress HTTP API (proxy settings, SSL configuration, VIP filters, etc.).
	 *
	 * @param string $endpoint Relative API path (e.g. '/v1/responses').
	 * @param array  $body     Associative array of request body parameters.
	 * @param int    $timeout  Request timeout in seconds. Defaults to 30.
	 *
	 * @return object|null Decoded JSON response object, or null on any error.
	 */
	private static function request( string $endpoint, array $body, int $timeout = 30 ): ?object {
		// Design decision: set here, for every Responses API call, instead of in
		// each caller. OpenAI keeps a stored response, input included, for 30
		// days by default (`store` defaults to true), and nothing here reads it
		// back: summaries are cached by this plugin and the answers are not
		// continued with previous_response_id. Embeddings take no such parameter.
		if ( '/v1/responses' === $endpoint ) {
			$body['store'] = false;
		}

		$http_response = wp_remote_post(
			'https://api.openai.com' . $endpoint,
			array(
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . self::$api_key,
				),
				'body'    => wp_json_encode( $body ),
				'timeout' => $timeout,
			)
		);

		// Logged here, for every caller, because a failed call otherwise leaves
		// no trace: the callers only see null or an object without output.
		// Only the endpoint, the model and OpenAI's message are written, never
		// the request body: it contains the site's content.
		$context = $endpoint . ( isset( $body['model'] ) && is_string( $body['model'] ) ? ' (model ' . $body['model'] . ')' : '' );

		if ( is_wp_error( $http_response ) ) {
			Plugin::log( '[creator-assistant] OpenAI ' . $context . ': request failed: ' . $http_response->get_error_message() );
			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $http_response );
		$obj    = json_decode( wp_remote_retrieve_body( $http_response ) );

		if ( $status < 200 || $status >= 300 ) {
			$message = is_object( $obj ) && isset( $obj->error->message ) && is_string( $obj->error->message ) ? $obj->error->message : 'no error message';
			Plugin::log( '[creator-assistant] OpenAI ' . $context . ': HTTP ' . $status . ': ' . $message );
		}

		return is_object( $obj ) ? $obj : null;
	}

	/**
	 * The embedding model currently configured — the single source of truth
	 * for the 'creator_assistant_hub_openai_embedding_model' filter's
	 * default, so a caller that needs to know the model (e.g. to key its
	 * own permanent store the same way embedding()'s cache does) never
	 * risks drifting out of sync with the literal default used here.
	 *
	 * @return string
	 */
	public static function get_embedding_model(): string {
		return apply_filters( 'creator_assistant_hub_openai_embedding_model', 'text-embedding-3-small' );
	}

	/**
	 * Generates an embedding for the provided text using the specified model.
	 *
	 * @param string $text The input text for which the embedding should be generated.
	 *
	 * @return array|null The embedding array if successful, or null if there was an error or no embedding could be retrieved.
	 */
	public static function embedding( string $text ): ?array {
		if ( ! self::$api_key ) {
			return null;
		}

		$model = self::get_embedding_model();

		// The model is part of the cache key, not just the request payload:
		// without it, switching models (creator_assistant_hub_embedding_model_changed,
		// e.g. via Hub Pro) leaves old entries reachable under the same
		// text-only hash, so a cache hit could silently return a vector from
		// the previous model instead of calling the API with the new one.
		// reset_all_vectors() (the model-change handler) only resets Qdrant
		// collections, not this cache, so this is the only thing keeping a
		// changed model from ever hitting a stale cross-model entry.
		$cache_key = 'embedding_' . md5( $model . '|' . $text );
		$embedding = self::get_cache( $cache_key );
		if ( false !== $embedding ) {
			return $embedding;
		}

		$obj = self::request(
			'/v1/embeddings',
			array(
				'model' => $model,
				'input' => $text,
			)
		);

		if ( is_null( $obj ) ) {
			return null;
		}

		$value = $obj->data[0]->embedding ?? null;

		if ( $value ) {
			self::set_cache( $cache_key, $value );
		}

		return $value;
	}

	/**
	 * Generates embeddings for several texts in as few API round trips as
	 * possible: checks the cache for each text first (same key scheme as
	 * embedding()), then sends every cache-miss to OpenAI in one request
	 * (the /v1/embeddings endpoint accepts `input` as an array) instead of
	 * one request per text — the whole reason this method exists, for a
	 * caller processing hundreds of texts per run.
	 *
	 * @param string[] $texts Input texts, any array keys (preserved in the
	 *                        result — a caller keying by e.g. a query id
	 *                        does not need to remap anything).
	 *
	 * @return array<int|string, array> Embedding vectors keyed like $texts.
	 *                                   A key is absent when that text could
	 *                                   not be embedded (no API key, request
	 *                                   failure, or missing from the API
	 *                                   response) — the caller distinguishes
	 *                                   "failed" from "embedded" with isset(),
	 *                                   same as a null return from embedding().
	 */
	public static function embeddings_batch( array $texts ): array {
		if ( ! self::$api_key || empty( $texts ) ) {
			return array();
		}

		$model = self::get_embedding_model();

		$results  = array();
		$to_fetch = array();

		foreach ( $texts as $key => $text ) {
			$cache_key = 'embedding_' . md5( $model . '|' . $text );
			$cached    = self::get_cache( $cache_key );

			if ( false !== $cached ) {
				$results[ $key ] = $cached;
			} else {
				$to_fetch[ $key ] = $text;
			}
		}

		if ( empty( $to_fetch ) ) {
			return $results;
		}

		$obj = self::request(
			'/v1/embeddings',
			array(
				'model' => $model,
				'input' => array_values( $to_fetch ),
			)
		);

		if ( is_null( $obj ) || ! isset( $obj->data ) || ! is_array( $obj->data ) ) {
			// Partial failure: whatever was already a cache hit above is still
			// returned, the cache-miss half of the batch is simply absent.
			return $results;
		}

		// array_values() above sent $to_fetch's values in its own iteration
		// order; this maps them back to $to_fetch's original keys, preferring
		// the API's own "index" field (documented to match input order) over
		// assuming $obj->data itself arrives in that order.
		$fetch_keys = array_keys( $to_fetch );

		foreach ( $obj->data as $position => $item ) {
			$index = $item->index ?? $position;
			$key   = $fetch_keys[ $index ] ?? null;

			if ( null === $key ) {
				continue;
			}

			$value = $item->embedding ?? null;

			if ( $value ) {
				self::set_cache( 'embedding_' . md5( $model . '|' . $to_fetch[ $key ] ), $value );
				$results[ $key ] = $value;
			}
		}

		return $results;
	}

	/**
	 * Verifies that the API key is valid by calling the models list endpoint.
	 *
	 * @return bool True if the API responds correctly, false otherwise.
	 */
	public static function ready(): bool {
		if ( ! self::$api_key ) {
			return false;
		}

		$http_response = wp_remote_get( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- vip_safe_wp_remote_get() is only available on VIP Go; wp_remote_get() is correct for standard WordPress installations.
			'https://api.openai.com/v1/models',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . self::$api_key,
				),
				'timeout' => 10, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- 10s is intentional for an API health check against an external service where network latency can vary.
			)
		);

		if ( is_wp_error( $http_response ) ) {
			return false;
		}

		$obj = json_decode( wp_remote_retrieve_body( $http_response ) );

		return is_object( $obj ) && ( $obj->object ?? '' ) === 'list';
	}

	/**
	 * Summarizes the provided text in 3-5 sentences stating its main topic, its
	 * angle and the subtopics it covers, in the original language of the text.
	 *
	 * Uses the profile of the 'hub_summary' feature, which Hub declares with the
	 * 'fast' profile (see feature()); Creator Assistant Planner summarizes its
	 * plan items with the same feature, so both sides of its comparison come
	 * from the same model.
	 *
	 * @param string $text    The text to be summarized, plain text or Markdown.
	 * @param array  $options Optional. 'feature' (string): id of another declared feature, for an
	 *                        add-on that summarizes something else. Default: 'hub_summary'.
	 *
	 * @return string|null The generated summary text, or null if an error occurs.
	 */
	public static function summarize( string $text, array $options = array() ): ?string {
		if ( ! self::$api_key ) {
			return null;
		}

		$profile = self::text_profile( $options, 'hub_summary' );

		/**
		 * Filters the model of a summary.
		 *
		 * Deprecated: Hub Pro 1.0.0 sets the model of the summaries here; newer
		 * versions choose it per feature on
		 * 'creator_assistant_hub_openai_feature_profile'. It is still applied, so
		 * an older Hub Pro keeps changing the summaries. The effort, timeout and
		 * budget stay those of the profile, so the model must accept its
		 * reasoning effort.
		 *
		 * @deprecated Use the 'creator_assistant_hub_openai_feature_profile' filter, feature 'hub_summary'.
		 *
		 * @param string $model   Model of the summary feature.
		 * @param string $context Always 'summarize'.
		 */
		/** @var mixed $model */ // phpcs:ignore Generic.Commenting.DocComment.MissingShort -- Inline type, no description.
		$model = apply_filters( 'creator_assistant_hub_openai_chat_model', $profile['model'], 'summarize' );
		$model = is_string( $model ) && '' !== $model ? $model : $profile['model'];

		// Model, effort and instructions are part of the cache key: a key without
		// the model or the effort would return a summary generated with previous
		// settings, one without the instructions would keep serving summaries
		// written with an old prompt after it changes.
		$cache_key = 'summarize_' . md5( $model . '|' . $profile['reasoning_effort'] . '|' . self::SUMMARIZE_INSTRUCTIONS . '|' . $text );
		$summary   = self::get_cache( $cache_key );
		if ( false !== $summary ) {
			return $summary;
		}

		$obj = self::request(
			'/v1/responses',
			self::with_profile_limits(
				array(
					'model'        => $model,
					'instructions' => self::SUMMARIZE_INSTRUCTIONS,
					'input'        => $text,
				),
				$profile['reasoning_effort'],
				$profile['max_output_tokens']
			),
			$profile['timeout']
		);

		if ( is_null( $obj ) ) {
			return null;
		}

		$content = self::extract_text_from_response( $obj );

		if ( ! $content ) {
			return $content;
		}

		// Design decision: a truncated summary (max_output_tokens reached, or
		// reasoning tokens eating the budget on a reasoning model set through
		// the chat-model filter) is returned but never cached, otherwise it
		// would be served until the TTL expires. The caller still stores the
		// truncated summary, but without a cache entry the next vectorization
		// of the post (an edit or a reindex) asks OpenAI again instead of
		// reusing it.
		if ( 'incomplete' === ( $obj->status ?? '' ) ) {
			Plugin::log( '[creator-assistant] summarize: incomplete response, not cached. Reason: ' . ( $obj->incomplete_details->reason ?? 'unknown' ) );
			return $content;
		}

		self::set_cache( $cache_key, $content );

		return $content;
	}

	/**
	 * Generates a JSON response constrained to the given schema, via the
	 * OpenAI Responses API's Structured Outputs (text.format = json_schema,
	 * strict) — the response is guaranteed to match $schema, no fragile
	 * parsing needed on the caller's side. No caching: a retry must be able
	 * to produce something different, which caching would prevent.
	 *
	 * Without a model in $options the call uses the 'reasoning' profile (see
	 * profile()); the options it does give override that profile's values. A
	 * caller that gives its own model is outside the profile: no effort, a
	 * 30-second timeout and no output budget unless it sets them. The usual
	 * way to choose is to pass a whole profile, e.g. profile( 'fast' ).
	 * Design decision: the caller chooses, because it knows the task and
	 * which models support strict JSON-schema mode; the global
	 * 'creator_assistant_hub_openai_chat_model' filter is not applied here,
	 * since Hub Pro returns one model for the whole site from it and that
	 * model may not support this mode. The site still has the last word with
	 * 'creator_assistant_hub_openai_structured_options', which receives the
	 * schema name to tell the requests apart.
	 *
	 * @param string $instructions Behavioural rules for the model (system role).
	 * @param string $input        The user-facing content to act on.
	 * @param string $schema_name  Name for the JSON schema (OpenAI requires one); also tells the request apart in the filter.
	 * @param array  $schema       JSON Schema object the response must conform to.
	 * @param array  $options      Optional. 'model' (string), 'reasoning_effort' (an effort the model
	 *                             accepts, e.g. 'low', 'medium', 'high'; '' for none), 'timeout'
	 *                             (seconds) and 'max_output_tokens' (int, or null for none): the keys
	 *                             of profile(); 'feature' (string): id of a declared feature, whose
	 *                             profile replaces the 'reasoning' one (see feature()), ignored when
	 *                             'model' is set. Default empty: the 'reasoning' profile.
	 *
	 * @return array|null Decoded response matching $schema, or null on any
	 *                     error (including a response that doesn't decode to an array).
	 */
	public static function get_structured_response( string $instructions, string $input, string $schema_name, array $schema, array $options = array() ): ?array {
		if ( ! self::$api_key ) {
			return null;
		}

		/**
		 * Filters the model, reasoning effort and timeout of a structured
		 * response.
		 *
		 * @param array  $options     'model', 'reasoning_effort', 'timeout', 'max_output_tokens', 'feature', as
		 *                            passed by the caller; missing keys come afterwards from the profile of
		 *                            'feature', or from the 'reasoning' profile, when no model is set.
		 * @param string $schema_name Name of the JSON schema: which request this is.
		 */
		$options  = (array) apply_filters( 'creator_assistant_hub_openai_structured_options', $options, $schema_name );
		$resolved = self::resolve_options( $options, 30 );
		$model    = $resolved['model'];

		// A rejected effort or budget is not checked here: the API validates
		// them and the error is logged below.
		$body = self::with_profile_limits(
			array(
				'model'        => $model,
				'instructions' => $instructions,
				'input'        => $input,
				'text'         => array(
					'format' => array(
						'type'   => 'json_schema',
						'name'   => $schema_name,
						'schema' => $schema,
						'strict' => true,
					),
				),
			),
			$resolved['reasoning_effort'],
			$resolved['max_output_tokens']
		);

		$obj = self::request( '/v1/responses', $body, $resolved['timeout'] );

		// Logged so a caller that chose the model or the timeout can debug a
		// failure. Only the schema name and the model are written, never the
		// request body: it contains the site's content.
		if ( is_null( $obj ) ) {
			Plugin::log( '[creator-assistant] get_structured_response (' . $schema_name . ', model ' . $model . '): request failed or timed out.' );
			return null;
		}

		// An API error (e.g. an effort the model rejects) has no output, so
		// extract_text_from_response() returns null below as before; the
		// message is logged first because it is the only hint of the cause.
		if ( isset( $obj->error ) && is_object( $obj->error ) ) {
			Plugin::log( '[creator-assistant] get_structured_response (' . $schema_name . ', model ' . $model . '): API error: ' . ( is_string( $obj->error->message ?? null ) ? $obj->error->message : 'unknown' ) );
			return null;
		}

		// Design decision: an incomplete answer is discarded even when its text
		// decodes, and logged with its reason. A reply cut off by the output
		// budget (max_output_tokens of the 'fast' profile) can lack required
		// fields, and without the log the caller only saw a null with no cause.
		if ( 'incomplete' === ( $obj->status ?? '' ) ) {
			Plugin::log( '[creator-assistant] get_structured_response (' . $schema_name . ', model ' . $model . '): incomplete response. Reason: ' . ( is_string( $obj->incomplete_details->reason ?? null ) ? $obj->incomplete_details->reason : 'unknown' ) );
			return null;
		}

		$content = self::extract_text_from_response( $obj );

		if ( null === $content ) {
			Plugin::log( '[creator-assistant] get_structured_response (' . $schema_name . ', model ' . $model . '): no text in the response.' );
			return null;
		}

		$decoded = json_decode( $content, true );

		if ( ! is_array( $decoded ) ) {
			Plugin::log( '[creator-assistant] get_structured_response (' . $schema_name . ', model ' . $model . '): the response is not valid JSON.' );
			return null;
		}

		return $decoded;
	}

	/**
	 * Generates an image with the Responses API's image_generation tool, forced
	 * so the model always draws instead of answering in text. No caching: a
	 * retry must be able to produce a different image.
	 *
	 * Design decision: the default timeout is 180 seconds, not the 30 of the
	 * other calls. An image at medium or high quality, plus the model's own
	 * reasoning about the prompt, regularly takes over a minute, and a request
	 * cut short is paid for and lost. The caller can still shorten it.
	 *
	 * Design decision: the caller chooses the models and the tool settings (size,
	 * quality, output format), as in get_structured_response(): it knows the task,
	 * and the chat-model filter does not apply here.
	 *
	 * @param string     $instructions Behavioural rules for the model (system role).
	 * @param string     $input        What to draw.
	 * @param array      $tool         Settings of the image_generation tool, e.g. 'model', 'size',
	 *                                 'quality', 'output_format'; 'type' is added here.
	 * @param array      $options      Optional. 'model' (string; without it, the model and reasoning
	 *                                 effort of the 'reasoning' profile, or of 'feature'), 'feature'
	 *                                 (string: id of a declared feature, whose image model fills
	 *                                 $tool['model'] when the add-on sets none), 'reasoning_effort' (string,
	 *                                 sent only when not empty), 'timeout' (seconds, default 180) and
	 *                                 'prompt_cache_key' (string, sent only when set).
	 * @param array|null $error        Optional. Set by reference: array with 'code' and 'message' when
	 *                                 the API answered with an error (e.g. 'moderation_blocked'),
	 *                                 null otherwise, including on a transport failure.
	 *
	 * @return array|null array{data: string, revised_prompt: string, mime_type: string}: the base64
	 *                    image, the prompt the model actually used and the MIME type; null on any
	 *                    error or when the response has no image.
	 */
	public static function generate_image( string $instructions, string $input, array $tool, array $options = array(), ?array &$error = null ): ?array {
		$error = null;

		if ( ! self::$api_key ) {
			return null;
		}

		// The image timeout is its own (see above), not the profile's, and an
		// output budget does not apply to a drawing.
		$resolved = self::resolve_options( $options, 180 );
		$model    = $resolved['model'];
		$timeout  = isset( $options['timeout'] ) && (int) $options['timeout'] > 0 ? (int) $options['timeout'] : 180;

		// The image model of the feature is a default: the add-on's own wins.
		if ( '' !== $resolved['image_model'] && ( ! isset( $tool['model'] ) || ! is_string( $tool['model'] ) || '' === $tool['model'] ) ) {
			$tool['model'] = $resolved['image_model'];
		}

		$body = self::with_profile_limits(
			array(
				'model'        => $model,
				'instructions' => $instructions,
				'input'        => $input,
				'tools'        => array( array_merge( $tool, array( 'type' => 'image_generation' ) ) ),
				'tool_choice'  => array( 'type' => 'image_generation' ),
			),
			$resolved['reasoning_effort'],
			null
		);

		if ( isset( $options['prompt_cache_key'] ) && is_string( $options['prompt_cache_key'] ) && '' !== $options['prompt_cache_key'] ) {
			$body['prompt_cache_key'] = $options['prompt_cache_key'];
		}

		$obj = self::request( '/v1/responses', $body, $timeout );

		// Only the model is logged, never the request body: it contains the site's content.
		if ( is_null( $obj ) ) {
			Plugin::log( '[creator-assistant] generate_image (model ' . $model . '): request failed or timed out.' );
			return null;
		}

		if ( isset( $obj->error ) && is_object( $obj->error ) ) {
			$error = array(
				'code'    => is_string( $obj->error->code ?? null ) ? $obj->error->code : '',
				'message' => is_string( $obj->error->message ?? null ) ? $obj->error->message : 'unknown',
			);
			Plugin::log( '[creator-assistant] generate_image (model ' . $model . '): API error: ' . $error['message'] );
			return null;
		}

		$output = isset( $obj->output ) && is_array( $obj->output ) ? $obj->output : array();

		foreach ( $output as $item ) {
			if ( is_object( $item ) && 'image_generation_call' === ( $item->type ?? '' ) && is_string( $item->result ?? null ) && '' !== $item->result ) {
				return array(
					'data'           => $item->result,
					'revised_prompt' => is_string( $item->revised_prompt ?? null ) ? $item->revised_prompt : '',
					'mime_type'      => 'image/' . ( isset( $tool['output_format'] ) && is_string( $tool['output_format'] ) && '' !== $tool['output_format'] ? $tool['output_format'] : 'png' ),
				);
			}
		}

		Plugin::log( '[creator-assistant] generate_image (model ' . $model . '): no image in the response.' );

		return null;
	}

	/**
	 * Extracts the plain text from an OpenAI Responses API response object.
	 *
	 * Handles both standard models and reasoning models (o1, o3, …).
	 * Reasoning models emit a leading "reasoning" output item before the
	 * actual "message" item; this method skips non-message items so the
	 * caller never needs to know which model family was used.
	 *
	 * Response shape (Responses API):
	 *   output[n].type          – "message" | "reasoning" | …
	 *   output[n].content[m].type – "output_text" | "input_text" | …
	 *   output[n].content[m].text – the actual string
	 *
	 * @param object $obj Decoded JSON response from /v1/responses.
	 *
	 * @return string|null The first output_text found in a message item,
	 *                     or null when the expected structure is absent.
	 */
	private static function extract_text_from_response( object $obj ): ?string {
		if ( ! isset( $obj->output ) || ! is_array( $obj->output ) ) {
			return null;
		}

		foreach ( $obj->output as $item ) {
			// Skip reasoning steps emitted by thinking models.
			if ( ( $item->type ?? '' ) !== 'message' ) {
				continue;
			}

			if ( ! isset( $item->content ) || ! is_array( $item->content ) ) {
				continue;
			}

			foreach ( $item->content as $content_item ) {
				if ( ( $content_item->type ?? '' ) === 'output_text' && ! empty( $content_item->text ) ) {
					return $content_item->text;
				}
			}
		}

		return null;
	}

	/**
	 * Streams a low-latency text response from the OpenAI Responses API (/v1/responses).
	 *
	 * Uses Server-Sent Events streaming (stream: true) so the caller receives each
	 * text delta as it is generated rather than waiting for the full response.
	 * wp_remote_post buffers the entire body before returning, so this method uses
	 * cURL directly with CURLOPT_WRITEFUNCTION to process chunks in real time.
	 *
	 * Uses the 'fast' profile, or the profile of the feature the caller names,
	 * like get_text_response(), except for the timeout:
	 * a stream keeps its own connection and transfer limits. Design decision: the
	 * output budget is the profile's (room for the reasoning), no longer a 200-token
	 * cap: with a reasoning model a cap that small can be spent before the answer;
	 * the length of the AI overview is set by its prompt.
	 *
	 * The SSE body is parsed by Sse_Response_Stream, which also tells a stream
	 * that ended (response.completed) from one that was cut.
	 *
	 * @param string   $instructions Behavioural rules for the model (system role).
	 * @param string   $input        The user-facing content to act on.
	 * @param callable $on_delta     Invoked with each text delta (string) as it arrives.
	 * @param array    $options      Optional. 'feature' (string): id of a declared feature, whose
	 *                               profile replaces the 'fast' one (see feature()).
	 *
	 * @return string|null Full accumulated text on success, or null on any error.
	 */
	public static function get_text_response_stream( string $instructions, string $input, callable $on_delta, array $options = array() ): ?string {
		if ( ! self::$api_key ) {
			return null;
		}

		// cURL is required for real-time SSE streaming; fall back to the caller's null-handling.
		if ( ! function_exists( 'curl_init' ) ) {
			return null;
		}

		$profile         = self::text_profile( $options );
		$stream          = new Sse_Response_Stream( $on_delta );
		$response_sample = ''; // First 400 chars of raw response, for diagnostics.

		// Assign to a named variable rather than an inline literal so PHP does not
		// garbage-collect the closure before cURL invokes it (GC edge-case in some builds).
		// Note: NOT declared `static function` — static closures have a known issue with
		// by-reference `use (&$var)` captures in some PHP/cURL builds where writes inside
		// the callback are not visible in the outer scope.
		$write_fn = function ( $handle, string $chunk ) use ( &$response_sample, $stream ): int {
			// Capture the first chunk (OpenAI errors arrive as plain JSON, not SSE).
			if ( ! $response_sample ) {
				$response_sample = substr( $chunk, 0, 400 );
			}

			$stream->feed( $chunk );

			return strlen( $chunk );
		};

		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init
		$ch = curl_init();

		if ( false === $ch ) {
			Plugin::log( '[creator-assistant] get_text_response_stream: curl_init() failed.' );
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_URL            => 'https://api.openai.com/v1/responses',
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => wp_json_encode(
					self::with_profile_limits(
						array(
							'model'        => $profile['model'],
							'instructions' => $instructions,
							'input'        => $input,
							'stream'       => true,
							// Same reason as in request(): this call does not go through it.
							'store'        => false,
						),
						$profile['reasoning_effort'],
						$profile['max_output_tokens']
					)
				),
				CURLOPT_HTTPHEADER     => array(
					'Content-Type: application/json',
					'Authorization: Bearer ' . self::$api_key,
				),
				// Force HTTP/1.1: HTTP/2 can buffer the entire SSE stream before delivering it.
				CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT        => 90,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_RETURNTRANSFER => false, // Body handled entirely by WRITEFUNCTION.
			)
		);

		// Set the write callback via curl_setopt() — NOT inside the array above.
		// In some PHP/cURL builds, closures registered through curl_setopt_array()
		// are not correctly retained by the handle, causing the callback to never fire.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
		curl_setopt( $ch, CURLOPT_WRITEFUNCTION, $write_fn );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec
		curl_exec( $ch );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo
		$http_code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_error
		$curl_error = curl_error( $ch );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_close
		curl_close( $ch );

		if ( $curl_error ) {
			Plugin::log( '[creator-assistant] get_text_response_stream cURL error: ' . $curl_error );
			return null;
		}

		if ( 200 !== $http_code ) {
			Plugin::log( '[creator-assistant] get_text_response_stream HTTP ' . $http_code . ' — response: ' . $response_sample );
			return null;
		}

		// Flush any data left in the SSE sliding-window buffer after the stream closes.
		$stream->finish();
		$full_text = $stream->get_text();

		// If text was received but the stream never reported its end, it was cut prematurely.
		// Discard the partial result so the caller falls back to the blocking method.
		if ( $full_text && ! $stream->is_done() ) {
			Plugin::log( '[creator-assistant] get_text_response_stream: stream closed before response.completed — discarding partial text.' );
			return null;
		}

		if ( ! $full_text ) {
			Plugin::log( '[creator-assistant] get_text_response_stream: no delta events parsed. Response sample: ' . $response_sample );
			return null;
		}

		return wp_strip_all_tags( $full_text );
	}

	/**
	 * Generates a low-latency text response via the OpenAI Responses API (/v1/responses).
	 *
	 * Designed for real-time, user-facing contexts (e.g. AI overview on search results)
	 * where the end-user is actively waiting for the answer. For this reason it uses
	 * the 'fast' profile, or the profile of the feature the caller names, whose
	 * model Hub Pro lets the site owner choose. A site changes the default with the
	 * 'creator_assistant_hub_openai_profile' filter.
	 *
	 * The caching of the result is handled by the caller; this method is
	 * intentionally stateless with respect to the cache layer.
	 *
	 * Note: the profile's max_output_tokens is a ceiling with room for the
	 * reasoning, not a length limit: length constraints belong in the
	 * instructions prompt, not hardcoded in the transport layer.
	 *
	 * @param string $instructions Behavioural rules for the model (system role).
	 * @param string $input        The user-facing content to act on.
	 * @param array  $options      Optional. 'feature' (string): id of a declared feature, whose
	 *                             profile replaces the 'fast' one (see feature()).
	 *
	 * @return string|null The generated text, or null on any error.
	 */
	public static function get_text_response( string $instructions, string $input, array $options = array() ): ?string {
		if ( ! self::$api_key ) {
			return null;
		}

		$profile = self::text_profile( $options );

		$obj = self::request(
			'/v1/responses',
			self::with_profile_limits(
				array(
					'model'        => $profile['model'],
					'instructions' => $instructions,
					'input'        => $input,
				),
				$profile['reasoning_effort'],
				$profile['max_output_tokens']
			),
			$profile['timeout']
		);

		if ( is_null( $obj ) ) {
			return null;
		}

		$content = self::extract_text_from_response( $obj );

		// A 200 without text, e.g. the reasoning used up max_output_tokens:
		// request() logs only HTTP errors, so this case needs its own line.
		if ( ! $content && ! isset( $obj->error ) ) {
			Plugin::log( '[creator-assistant] get_text_response (model ' . $profile['model'] . '): no text in the response. Status: ' . ( is_string( $obj->status ?? null ) ? $obj->status : 'unknown' ) . ', reason: ' . ( is_string( $obj->incomplete_details->reason ?? null ) ? $obj->incomplete_details->reason : 'none' ) );
		}

		return $content ? wp_strip_all_tags( $content ) : null;
	}
}
