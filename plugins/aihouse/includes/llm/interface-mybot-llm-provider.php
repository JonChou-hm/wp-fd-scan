<?php
/**
 * Common contract for every LLM provider.
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

/**
 * Interface MYBOT_LLM_Provider
 */
interface MYBOT_LLM_Provider {

	/**
	 * Provider ID, for example 'openai'.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Default model for chat.
	 *
	 * @return string
	 */
	public function get_default_chat_model();

	/**
	 * Default model for embeddings.
	 *
	 * @return string
	 */
	public function get_default_embedding_model();

	/**
	 * Vector dimensions of the default embedding model.
	 *
	 * @return int
	 */
	public function get_embedding_dimensions();

	/**
	 * Sends the conversation and receives the reply.
	 *
	 * Message `content` is either a **string** (every caller today) or a **list of parts** — see
	 * `MYBOT_LLM_Content` for the canonical shape. A provider must convert through that class rather
	 * than casting to string: a cast silently DELETES an image, and the answer then arrives as if the
	 * visitor had sent text only (docs/16 muc 5.6).
	 *
	 * @param array $messages List of messages in role/content form.
	 * @param array $args     Arguments: model, temperature, max_tokens, timeout.
	 * @return array|WP_Error Array containing content, model, tokens_in and tokens_out.
	 */
	public function chat( $messages, $args = array() );

	/**
	 * OPTIONAL: whether a model can read an image.
	 *
	 * ⚠️ **Deliberately NOT declared as an abstract method here.** A provider may be missing it, and the
	 * caller has to ask through `MYBOT_LLM_Factory::can( $provider, 'vision', $model )` instead of
	 * calling it directly. There is a measured reason for that, and it cost a site:
	 *
	 * On 14/10/2026 this interface briefly DID declare this method and `supports_audio()` as abstract.
	 * PHP resolves an unimplemented interface method when the **class file is loaded**, so a plugin
	 * folder holding an old `class-mybot-llm-openai.php` next to the new interface made **every page of
	 * the site** show WordPress's "There has been a critical error" page:
	 *
	 *     Class MYBOT_LLM_OpenAI contains 2 abstract methods and must therefore be declared abstract
	 *     or implement the remaining methods (MYBOT_LLM_Provider::supports_vision, …::supports_audio)
	 *
	 * A mixed folder is exactly what a File Manager or FTP upload produces when one file fails to copy,
	 * and it is the same failure family as `docs/08` muc 6.50 (1.9.8 killed wp-admin the same way).
	 *
	 * **The rule that follows, and it is a rule for every future seam:** a provider that lacks a
	 * capability method must produce *"the feature is unavailable"*, **never** *"the site is down"*.
	 * `MYBOT_LLM_Factory::can()` therefore answers **false** for a provider without the method — which
	 * is also the safe answer.
	 *
	 * @param string $model Model ID; empty means "not stated", which answers false.
	 * @return bool
	 */

	/**
	 * OPTIONAL: whether a model can read audio.
	 *
	 * Every provider in this build answers `false`, and that is the honest answer: voice input is
	 * planned as speech-to-text **in the browser** (`docs/16` muc 5.5), so the audio never reaches a
	 * provider and there is nothing to send. Ask for it with `MYBOT_LLM_Factory::can()` like the one
	 * above — never by calling it directly, for the reason written there.
	 *
	 * @param string $model Model ID; empty means "not stated", which answers false.
	 * @return bool
	 */

	/**
	 * Generates embeddings for one or more text chunks.
	 *
	 * @param array  $texts List of text chunks.
	 * @param string $model Embedding model.
	 * @return array|WP_Error Array of vectors in the same order as the input.
	 */
	public function embed( $texts, $model = '' );

	/**
	 * Confirms that the configured API key is accepted by the provider.
	 *
	 * Must call an endpoint that genuinely REQUIRES authentication. Some providers serve
	 * their model catalogue publicly — OpenRouter's `/models` answers HTTP 200 with no key
	 * and with a wrong key alike — so listing models proves nothing about a credential.
	 * Checking a key against such an endpoint reports a false success.
	 *
	 * @return true|WP_Error True when the provider accepted the key.
	 */
	public function verify_credentials();

	/**
	 * Lists the models this provider offers for chat.
	 *
	 * The filter is provider-relative: 'free' means "costs nothing to use" and 'paid' means
	 * "costs money". Only OpenRouter splits its catalogue that way. Every other provider
	 * serves one list, so it answers 'all' and 'paid' with the same set of models and 'free'
	 * with an empty list rather than mislabelling a billed model as free.
	 *
	 * Implementations cache the result, so the admin can open the model dropdown repeatedly
	 * without paying for a request every time.
	 *
	 * @param string $filter One of 'all', 'free' or 'paid'.
	 * @param bool   $force  Ignore the cache and ask the provider again. Used when a freshly
	 *                       typed API key has to be proven before anything is stored.
	 * @return array|WP_Error List of arrays with the keys id, name, free and context.
	 */
	public function list_models( $filter = 'all', $force = false );
}
