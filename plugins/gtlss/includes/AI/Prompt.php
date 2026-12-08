<?php

namespace GTLSS\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prompt builder (hard-coded contract).
 */
final class Prompt {

	/**
	 * System prompt (hard-coded).
	 *
	 * @return string
	 */
	public static function system_prompt(): string {
		return 'You are an assistant that creates summaries for blog articles. '
			. 'Follow these instructions EXACTLY: '
			. '1) Respond in the same language as the article. '
			. '2) Produce a maximum of 5 points. '
			. '3) No titles, no preamble, no markdown formatting. '
			. '4) Output MUST be a JSON array of strings (e.g.: ["Point 1","Point 2"]). '
			. '5) No extra text outside the JSON.';
	}

	/**
	 * User prompt containing the article content.
	 *
	 * @param string $content Plain text content.
	 * @return string
	 */
	public static function user_prompt( string $content ): string {
		$content = trim( $content );

		return "Create a summary in maximum 5 points of the following article.\n"
			. "Remember: return ONLY a JSON array of strings.\n\n"
			. "ARTICLE:\n"
			. $content;
	}

	/**
	 * Messages payload for Chat Completions style APIs.
	 *
	 * @param string $content Plain text content.
	 * @return array<int, array<string, string>>
	 */
	public static function build_messages( string $content ): array {
		return [
			[
				'role'    => 'system',
				'content' => self::system_prompt(),
			],
			[
				'role'    => 'user',
				'content' => self::user_prompt( $content ),
			],
		];
	}
}
