<?php
/**
 * AI Improvement Plan storage, payload building, and generation.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds compact scan payloads and stores OpenAI-generated improvement plans.
 */
final class Content_Visibility_AI_Improvement_Plan {

	public const OPTION_KEY = 'content_visibility_ai_improvement_plan';

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get(): ?array {
		$stored = get_option( self::OPTION_KEY, null );

		if ( ! is_array( $stored ) ) {
			return null;
		}

		return $stored;
	}

	/**
	 * Returns a stored plan only when it contains meaningful generated content.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_valid(): ?array {
		$plan = self::get();

		return self::is_valid_plan( $plan ) ? $plan : null;
	}

	/**
	 * Whether a stored plan contains meaningful generated content.
	 *
	 * @param array<string, mixed>|null $plan Stored plan payload.
	 */
	public static function is_valid_plan( ?array $plan ): bool {
		if ( null === $plan ) {
			return false;
		}

		if ( ! empty( $plan['error'] ) ) {
			return false;
		}

		if ( empty( $plan['generated_at'] ) || empty( $plan['model_used'] ) ) {
			return false;
		}

		$has_scan_reference = ! empty( $plan['scan_report_hash'] ) || ! empty( $plan['scan_report_generated_at'] );
		if ( ! $has_scan_reference ) {
			return false;
		}

		$sections = is_array( $plan['sections'] ?? null ) ? $plan['sections'] : array();
		$raw_text = trim( (string) ( $plan['raw_text'] ?? '' ) );

		return ! empty( $sections ) || '' !== $raw_text;
	}

	/**
	 * @param array<string, mixed> $plan Stored plan payload.
	 */
	public static function save( array $plan ): void {
		update_option( self::OPTION_KEY, $plan, false );
	}

	public static function delete(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * @param array<string, mixed> $report Scan report.
	 */
	public static function get_report_hash( array $report ): string {
		$scanned_at     = (int) ( $report['scanned_at'] ?? 0 );
		$findings_count = (int) ( $report['summary']['findings_count'] ?? 0 );
		$flags          = Content_Visibility_Scan_Results::get_flags();

		return hash(
			'sha256',
			$scanned_at . '|' . $findings_count . '|' . implode( ',', $flags )
		);
	}

	/**
	 * @param array<string, mixed>|null $plan   Stored plan.
	 * @param array<string, mixed>|null $report Latest scan report.
	 */
	public static function is_plan_current( ?array $plan, ?array $report ): bool {
		if ( ! self::is_valid_plan( $plan ) || null === $report ) {
			return false;
		}

		$stored_hash = isset( $plan['scan_report_hash'] ) ? (string) $plan['scan_report_hash'] : '';

		return '' !== $stored_hash && hash_equals( $stored_hash, self::get_report_hash( $report ) );
	}

	/**
	 * @param array<string, mixed> $report Scan report.
	 * @return array<string, mixed>
	 */
	public static function build_payload( array $report ): array {
		$findings  = isset( $report['findings'] ) && is_array( $report['findings'] ) ? $report['findings'] : array();
		$summary   = isset( $report['summary'] ) && is_array( $report['summary'] ) ? $report['summary'] : array();
		$flags     = isset( $report['flags'] ) && is_array( $report['flags'] ) ? Content_Visibility_Scan_Signals::sanitize_flags( $report['flags'] ) : array();
		$grouped   = array();

		foreach ( $findings as $finding ) {
			if ( ! is_array( $finding ) ) {
				continue;
			}

			$category = isset( $finding['category'] ) ? sanitize_key( (string) $finding['category'] ) : 'content';
			if ( ! isset( $grouped[ $category ] ) ) {
				$grouped[ $category ] = array();
			}

			$item = array(
				'title'       => sanitize_text_field( (string) ( $finding['title'] ?? '' ) ),
				'severity'    => sanitize_key( (string) ( $finding['severity'] ?? 'medium' ) ),
				'description' => sanitize_text_field( (string) ( $finding['description'] ?? '' ) ),
				'flag'        => sanitize_key( (string) ( $finding['flag'] ?? '' ) ),
			);

			$affected = self::compact_finding_meta( $finding );
			if ( ! empty( $affected ) ) {
				$item['affected'] = $affected;
			}

			$grouped[ $category ][] = $item;
		}

		$payload = array(
			'site_url'                 => home_url( '/' ),
			'site_name'                => sanitize_text_field( get_bloginfo( 'name' ) ),
			'scan_timestamp'           => (int) ( $report['scanned_at'] ?? 0 ),
			'report_hash'              => self::get_report_hash( $report ),
			'summary_counts'           => array(
				'posts_scanned'  => (int) ( $summary['posts_scanned'] ?? 0 ),
				'media_scanned'  => (int) ( $summary['media_scanned'] ?? 0 ),
				'findings_count' => (int) ( $summary['findings_count'] ?? 0 ),
				'flags_count'    => (int) ( $summary['flags_count'] ?? 0 ),
			),
			'findings_by_category'     => $grouped,
			'scanner_flags'            => $flags,
			'woocommerce_active'       => Content_Visibility_Scan_Signals::is_woocommerce_active(),
			'plugin_version'           => CONTENT_VISIBILITY_VERSION,
		);

		/**
		 * Filter the compact payload sent to OpenAI for AI Improvement Plan generation.
		 *
		 * @param array<string, mixed> $payload Compact scan report payload.
		 * @param array<string, mixed> $report  Full local scan report.
		 */
		return apply_filters( 'content_visibility_ai_plan_payload', $payload, $report );
	}

	/**
	 * @return array{success: bool, message: string, code?: string}
	 */
	public static function generate(): array {
		$report = Content_Visibility_Scan_Results::get();

		if ( null === $report ) {
			return array(
				'success' => false,
				'message' => __( 'Run a full-site scan before generating an AI Improvement Plan.', 'content-publicity' ),
				'code'    => 'no_report',
			);
		}

		$api_key = Content_Visibility_Settings::get_openai_api_key();

		if ( '' === $api_key ) {
			return array(
				'success' => false,
				'message' => __( 'Add an OpenAI API key in Settings before generating an AI Improvement Plan.', 'content-publicity' ),
				'code'    => 'missing_key',
			);
		}

		$payload      = self::build_payload( $report );
		$input        = wp_json_encode( $payload );
		$instructions = self::get_instructions();
		$response     = Content_Visibility_OpenAI_Client::generate_improvement_plan( $api_key, $instructions, (string) $input );

		if ( empty( $response['success'] ) ) {
			return array(
				'success' => false,
				'message' => (string) ( $response['message'] ?? __( 'Could not generate an AI Improvement Plan.', 'content-publicity' ) ),
				'code'    => (string) ( $response['code'] ?? 'api_error' ),
			);
		}

		$parsed = self::parse_plan_response( (string) ( $response['text'] ?? '' ) );

		if ( ! self::has_meaningful_content( $parsed ) ) {
			return array(
				'success' => false,
				'message' => __( 'OpenAI returned a response that could not be parsed into an improvement plan. Please try again.', 'content-publicity' ),
				'code'    => 'parse_failed',
			);
		}

		self::save(
			array(
				'generated_at'             => time(),
				'model_used'               => Content_Visibility_OpenAI_Client::get_model(),
				'scan_report_hash'         => self::get_report_hash( $report ),
				'scan_report_generated_at' => (int) ( $report['scanned_at'] ?? 0 ),
				'sections'                 => $parsed['sections'],
				'raw_text'                 => $parsed['raw_text'],
			)
		);

		return array(
			'success' => true,
			'message' => __( 'AI Improvement Plan generated successfully.', 'content-publicity' ),
			'code'    => 'ok',
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get_for_export(): ?array {
		$plan = self::get_valid();

		if ( null === $plan ) {
			return null;
		}

		return array(
			'generated_at'             => (int) ( $plan['generated_at'] ?? 0 ),
			'model_used'               => sanitize_text_field( (string) ( $plan['model_used'] ?? '' ) ),
			'scan_report_hash'         => sanitize_text_field( (string) ( $plan['scan_report_hash'] ?? '' ) ),
			'scan_report_generated_at' => (int) ( $plan['scan_report_generated_at'] ?? 0 ),
			'sections'                 => is_array( $plan['sections'] ?? null ) ? $plan['sections'] : array(),
			'raw_text'                 => sanitize_textarea_field( (string) ( $plan['raw_text'] ?? '' ) ),
		);
	}

	/**
	 * Renders the dashboard AI Improvement Plan panel.
	 *
	 * @param array<string, mixed>|null $report Latest scan report.
	 */
	public static function render_dashboard_section( ?array $report ): void {
		$plan         = self::get_valid();
		$has_key      = Content_Visibility_Settings::has_openai_api_key();
		$plan_current = self::is_plan_current( $plan, $report );
		$settings_url = admin_url( 'admin.php?page=content-publicity-settings' );
		?>
		<section class="content-visibility-ai-plan-section" aria-labelledby="content-visibility-ai-plan-heading">
			<div class="content-visibility-panel postbox">
				<div class="postbox-header">
					<h2 id="content-visibility-ai-plan-heading" class="hndle">
						<?php esc_html_e( 'AI Improvement Plan', 'content-publicity' ); ?>
					</h2>
				</div>
				<div class="inside">
					<?php if ( null === $report ) : ?>
						<p class="content-visibility-ai-plan-empty">
							<?php
							esc_html_e(
								'Run a full-site scan first. After the scan completes, you can generate an AI-written improvement plan from the findings.',
								'content-publicity'
							);
							?>
						</p>
					<?php elseif ( ! $has_key ) : ?>
						<p class="content-visibility-ai-plan-empty">
							<?php
							esc_html_e(
								'Local scan works without OpenAI. Connect your key to generate prioritized improvement advice from your completed scan findings.',
								'content-publicity'
							);
							?>
						</p>
						<p>
							<a class="button button-secondary" href="<?php echo esc_url( $settings_url ); ?>">
								<?php esc_html_e( 'Connect OpenAI API Key', 'content-publicity' ); ?>
							</a>
						</p>
					<?php else : ?>
						<?php if ( null !== $plan && ! $plan_current ) : ?>
							<div class="notice notice-warning inline content-visibility-ai-plan-notice">
								<p>
									<?php
									esc_html_e(
										'This AI Improvement Plan was generated from a previous scan. Regenerate it for the latest findings.',
										'content-publicity'
									);
									?>
								</p>
							</div>
						<?php endif; ?>

						<?php if ( null !== $plan ) : ?>
							<?php self::render_stored_plan( $plan ); ?>
						<?php endif; ?>

						<p class="content-visibility-ai-plan-actions">
							<button
								type="button"
								class="button button-secondary content-visibility-generate-ai-plan"
								data-regenerate="<?php echo esc_attr( null !== $plan ? '1' : '0' ); ?>"
							>
								<?php
								if ( null !== $plan ) {
									esc_html_e( 'Regenerate AI Improvement Plan', 'content-publicity' );
								} else {
									esc_html_e( 'Generate AI Improvement Plan', 'content-publicity' );
								}
								?>
							</button>
						</p>
						<p class="description content-visibility-ai-plan-note">
							<?php
							esc_html_e(
								'Your completed scan works without OpenAI. This optional step sends a compact scan report to OpenAI to generate practical improvement advice.',
								'content-publicity'
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * @param array<string, mixed> $plan Stored plan.
	 */
	private static function render_stored_plan( array $plan ): void {
		$generated_at = (int) ( $plan['generated_at'] ?? 0 );
		$model_used   = sanitize_text_field( (string) ( $plan['model_used'] ?? '' ) );
		$sections     = is_array( $plan['sections'] ?? null ) ? $plan['sections'] : array();
		$raw_text     = (string) ( $plan['raw_text'] ?? '' );
		?>
		<div class="content-visibility-ai-plan-result">
			<p class="content-visibility-ai-plan-meta">
				<?php
				if ( $generated_at > 0 ) {
					printf(
						/* translators: 1: generated date/time, 2: OpenAI model name */
						esc_html__( 'Generated %1$s using %2$s.', 'content-publicity' ),
						esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $generated_at ) ),
						esc_html( $model_used )
					);
				}
				?>
			</p>

			<?php if ( ! empty( $sections ) ) : ?>
				<?php foreach ( self::get_section_definitions() as $key => $label ) : ?>
					<?php if ( empty( $sections[ $key ] ) ) : ?>
						<?php continue; ?>
					<?php endif; ?>
					<div class="content-visibility-ai-plan-section-block">
						<h3><?php echo esc_html( $label ); ?></h3>
						<?php self::render_section_content( $sections[ $key ] ); ?>
					</div>
				<?php endforeach; ?>
			<?php elseif ( '' !== trim( $raw_text ) ) : ?>
				<pre class="content-visibility-ai-plan-raw"><?php echo esc_html( $raw_text ); ?></pre>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param mixed $content Section content.
	 */
	private static function render_section_content( $content ): void {
		if ( is_array( $content ) ) {
			echo '<ul class="content-visibility-ai-plan-list">';
			foreach ( $content as $item ) {
				if ( ! is_scalar( $item ) ) {
					continue;
				}
				echo '<li>' . wp_kses_post( (string) $item ) . '</li>';
			}
			echo '</ul>';
			return;
		}

		if ( is_scalar( $content ) ) {
			echo '<div class="content-visibility-ai-plan-text">' . wp_kses_post( (string) $content ) . '</div>';
		}
	}

	/**
	 * @return array<string, string>
	 */
	private static function get_section_definitions(): array {
		return array(
			'executive_summary'              => __( 'Executive summary', 'content-publicity' ),
			'top_priorities'                 => __( 'Top 5 priorities', 'content-publicity' ),
			'practical_next_steps'           => __( 'Practical next steps', 'content-publicity' ),
			'ai_search_readiness_notes'      => __( 'AI search readiness notes', 'content-publicity' ),
			'suggested_content_improvements' => __( 'Suggested content improvements', 'content-publicity' ),
			'external_recognition_notes'     => __( 'External recognition notes', 'content-publicity' ),
			'disclaimer'                     => __( 'Disclaimer', 'content-publicity' ),
		);
	}

	/**
	 * @param array<string, mixed> $finding Finding payload.
	 * @return array<string, int>
	 */
	private static function compact_finding_meta( array $finding ): array {
		if ( empty( $finding['meta'] ) || ! is_array( $finding['meta'] ) ) {
			return array();
		}

		$allowed = array(
			'pages_affected',
			'products_affected',
			'files_affected',
			'patterns',
			'inline_script_pages',
			'active_plugins',
		);
		$compact = array();

		foreach ( $allowed as $key ) {
			if ( ! isset( $finding['meta'][ $key ] ) ) {
				continue;
			}

			$compact[ $key ] = absint( $finding['meta'][ $key ] );
		}

		return $compact;
	}

	/**
	 * @return string
	 */
	private static function get_instructions(): string {
		return 'You are helping a WordPress site owner improve content clarity, AI search readiness, Answer Engine Optimization, Generative Engine Optimization, and LLM content understanding. Use only the scan report provided. Do not invent data. Do not claim the site will rank. Do not claim ChatGPT, Google, Gemini, Claude, Perplexity, Copilot or any other platform will cite, recommend or include the site. Give practical, prioritized recommendations based on the scan report. The output must be advisory only. '
			. 'Respond with strict JSON only (no markdown fences) using these keys: executive_summary (string), top_priorities (array of up to 5 strings), practical_next_steps (array of strings), ai_search_readiness_notes (string), suggested_content_improvements (array of strings), external_recognition_notes (string), disclaimer (string). '
			. 'The disclaimer must include: "This AI-generated plan is advisory only. It does not guarantee rankings, citations, recommendations, traffic or inclusion in any AI search platform."';
	}

	/**
	 * @param array{sections: array<string, mixed>, raw_text: string} $parsed Parsed plan content.
	 */
	private static function has_meaningful_content( array $parsed ): bool {
		$sections = is_array( $parsed['sections'] ?? null ) ? $parsed['sections'] : array();

		if ( ! empty( $sections ) ) {
			return true;
		}

		return '' !== trim( (string) ( $parsed['raw_text'] ?? '' ) );
	}

	/**
	 * @return array{sections: array<string, mixed>, raw_text: string}
	 */
	private static function parse_plan_response( string $text ): array {
		$text = trim( $text );

		if ( '' === $text ) {
			return array(
				'sections' => array(),
				'raw_text' => '',
			);
		}

		$decoded = json_decode( $text, true );

		if ( ! is_array( $decoded ) ) {
			$json_start = strpos( $text, '{' );
			$json_end   = strrpos( $text, '}' );
			if ( false !== $json_start && false !== $json_end && $json_end > $json_start ) {
				$decoded = json_decode( substr( $text, $json_start, $json_end - $json_start + 1 ), true );
			}
		}

		if ( ! is_array( $decoded ) ) {
			return array(
				'sections' => array(),
				'raw_text' => sanitize_textarea_field( $text ),
			);
		}

		$sections = array();

		foreach ( array_keys( self::get_section_definitions() ) as $key ) {
			if ( ! isset( $decoded[ $key ] ) ) {
				continue;
			}

			if ( is_array( $decoded[ $key ] ) ) {
				$sections[ $key ] = array_values(
					array_filter(
						array_map(
							static fn( $item ): string => sanitize_text_field( (string) $item ),
							$decoded[ $key ]
						),
						static fn( string $item ): bool => '' !== $item
					)
				);
				continue;
			}

			$value = sanitize_textarea_field( (string) $decoded[ $key ] );
			if ( '' !== $value ) {
				$sections[ $key ] = $value;
			}
		}

		return array(
			'sections' => $sections,
			'raw_text' => '',
		);
	}
}
