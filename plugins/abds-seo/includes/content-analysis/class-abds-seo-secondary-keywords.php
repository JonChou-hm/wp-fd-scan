<?php
/**
 * Sanitizes the `_abds_seo_secondary_keywords` post meta (Priority 3.3,
 * zvedene-tz): an ordered array of up to
 * ABDS_SEO_Content_Analyzer::MAX_SECONDARY_KEYWORDS strings, kept in a
 * field entirely separate from `_abds_seo_focus_keyword` — that field
 * stays the untouched primary keyword; see the decision recorded in the
 * backlog (3.3, "рішення щодо моделі даних"): migrating it into one array
 * field would have made Pro's raw-SQL covered_keywords() query start
 * silently returning serialized strings instead of real keywords.
 *
 * License gating happens here, not just in the UI: a write attempt from
 * a site without the multi_keyword feature is capped to zero new entries.
 * This never touches data already stored — the cap only applies to what's
 * being written right now, so losing (or never having had) a Pro license
 * never deletes previously-saved secondary keywords; they simply stop
 * being editable/visible as active until the license comes back. That's
 * the explicit "no silent data loss on downgrade" rule from the backlog.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitize callback for the secondary-keywords meta field.
 */
class ABDS_SEO_Secondary_Keywords {

	/**
	 * Sanitizes a raw value into an ordered, deduplicated, capped array of
	 * trimmed keyword strings. Registered as this field's
	 * `sanitize_callback`, so WordPress calls it with exactly (value, meta_key,
	 * object_type) — the extra params are unused but required by the
	 * register_post_meta() sanitize_callback signature.
	 *
	 * @param mixed $value Raw value being written.
	 * @return string[] Sanitized secondary keywords, primary-field order preserved.
	 */
	public static function sanitize( $value ): array {
		$items = is_array( $value ) ? $value : array();
		$cap   = self::write_cap();

		$clean = array();
		$seen  = array();

		foreach ( $items as $item ) {
			if ( count( $clean ) >= $cap ) {
				break;
			}

			$text = sanitize_text_field( (string) $item );
			$text = trim( $text );

			if ( '' === $text ) {
				continue;
			}

			$dedupe_key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
			if ( isset( $seen[ $dedupe_key ] ) ) {
				continue;
			}
			$seen[ $dedupe_key ] = true;

			$clean[] = $text;
		}

		return $clean;
	}

	/**
	 * How many secondary keywords the CURRENT site is allowed to write.
	 * Zero on free/unlicensed — existing stored data is untouched by that
	 * (see class docblock), only new writes are capped.
	 *
	 * @return int
	 */
	protected static function write_cap(): int {
		if ( ! ABDS_SEO_License_Accessor::gate()->allows( ABDS_SEO_Feature_Map::FEATURE_MULTI_KEYWORD ) ) {
			return 0;
		}

		return ABDS_SEO_Content_Analyzer::MAX_SECONDARY_KEYWORDS;
	}
}
