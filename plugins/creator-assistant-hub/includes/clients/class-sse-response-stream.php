<?php
/**
 * Parser of the Server-Sent Events stream of the OpenAI Responses API.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Clients;

/**
 * Reads the SSE body of a streamed /v1/responses call, chunk by chunk as cURL
 * delivers it, and collects the text deltas.
 *
 * Design decision: a class of its own instead of logic inside the cURL write
 * callback of OpenAi_Client::get_text_response_stream(), so the parsing can be
 * tested without a network call; the callback only feeds it.
 *
 * SSE event shape (Responses API):
 *   event: response.output_text.delta
 *   data: {"type":"response.output_text.delta","delta":"…"}
 *   …
 *   event: response.completed
 *   data: {"type":"response.completed","response":{…}}
 *
 * Design decision: the stream is complete only on response.completed. The
 * Responses API sends no [DONE] sentinel (that is the Chat Completions
 * format; verified on a real stream on 2026-10-24), so waiting for it made
 * every stream look cut. [DONE] is still accepted. response.incomplete,
 * response.failed and error leave the stream incomplete: the caller discards
 * the partial text and falls back to the blocking request.
 */
final class Sse_Response_Stream {

	/**
	 * Invoked with each text delta (string) as it arrives.
	 *
	 * @var callable
	 */
	private $on_delta;

	/**
	 * Incomplete message left over from the last chunk.
	 *
	 * @var string
	 */
	private $buffer = '';

	/**
	 * Text accumulated from the deltas.
	 *
	 * @var string
	 */
	private $text = '';

	/**
	 * Whether the stream reported its end.
	 *
	 * @var bool
	 */
	private $done = false;

	/**
	 * Constructor.
	 *
	 * @param callable $on_delta Invoked with each text delta (string) as it arrives.
	 */
	public function __construct( callable $on_delta ) {
		$this->on_delta = $on_delta;
	}

	/**
	 * Parses a chunk of the body. A message cut between two chunks waits in
	 * the buffer for the next one.
	 *
	 * @param string $chunk Bytes as received.
	 *
	 * @return void
	 */
	public function feed( string $chunk ): void {
		$this->buffer .= $chunk;

		// Split on SSE message boundary (double newline).
		$messages     = explode( "\n\n", $this->buffer );
		$this->buffer = (string) array_pop( $messages ); // Last item may be incomplete.

		foreach ( $messages as $message ) {
			$this->process_message( $message );
		}
	}

	/**
	 * Handles what is left in the buffer once the connection is closed.
	 *
	 * Design decision: feed() splits incoming chunks on the SSE double-newline
	 * boundary (\n\n) and keeps the trailing incomplete piece in the buffer for
	 * the next chunk. If the last event arrived in a chunk ending with a single
	 * \n instead of \n\n, it stays in the buffer unprocessed and the stream
	 * would look cut despite a successful transfer: the leftover is processed
	 * as a last message.
	 *
	 * @return void
	 */
	public function finish(): void {
		if ( '' !== $this->buffer ) {
			$this->process_message( $this->buffer );
			$this->buffer = '';
		}
	}

	/**
	 * Handles one SSE message: a text delta goes to the text and the callback,
	 * the end of the stream sets it done.
	 *
	 * @param string $message Lines of one message.
	 *
	 * @return void
	 */
	private function process_message( string $message ): void {
		foreach ( explode( "\n", $message ) as $line ) {
			if ( strpos( $line, 'data: ' ) !== 0 ) {
				continue;
			}

			// trim() strips \r so \r\n line endings (valid per SSE spec) are handled
			// correctly: without it "[DONE]\r" !== "[DONE]" and $done stays false.
			$json = trim( substr( $line, 6 ) );

			if ( '[DONE]' === $json ) {
				$this->done = true;
				return;
			}

			$event = json_decode( $json );

			if ( ! is_object( $event ) ) {
				continue;
			}

			$type = $event->type ?? '';

			if ( 'response.output_text.delta' === $type && ! empty( $event->delta ) ) {
				$this->text .= $event->delta;
				( $this->on_delta )( $event->delta );
			} elseif ( 'response.completed' === $type ) {
				$this->done = true;
			}
		}
	}

	/**
	 * Whether the stream reported its end. Text from a stream that did not is
	 * partial: the connection was cut.
	 *
	 * @return bool
	 */
	public function is_done(): bool {
		return $this->done;
	}

	/**
	 * The text accumulated from the deltas.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->text;
	}
}
