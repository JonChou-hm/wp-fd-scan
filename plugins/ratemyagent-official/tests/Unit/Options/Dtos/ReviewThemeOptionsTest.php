<?php

namespace Rma\Tests\Unit\Options\Dtos;

use Rma\Helpers\ThemeConstants;
use Rma\Options\Dtos\ReviewThemeOptions;
use Rma\Tests\TestCase;

/**
 * Behavior tests for ReviewThemeOptions DTO
 *
 * Focuses on WHY ReviewThemeOptions exists: to safely store theme color
 * configuration for review displays, providing sensible defaults from
 * ThemeConstants while preserving user customizations through WordPress
 * persistence cycles.
 */
class ReviewThemeOptionsTest extends TestCase
{
	/**
	 * Theme State Initialization
	 */

	/**
	 * Test that theme can be created with all five color properties
	 *
	 * Why: Core configuration - admin UI sets all five colors,
	 * DTO must store them for frontend rendering.
	 */
	public function test_creates_theme_with_all_five_color_properties_from_array()
	{
		$theme = new ReviewThemeOptions([
			'star' => '#FF5722',
			'text_primary' => '#212121',
			'text_secondary' => '#757575',
			'bg' => '#F5F5F5',
			'pagination' => '#2196F3',
		]);

		$this->assertEquals('#FF5722', $theme->star);
		$this->assertEquals('#212121', $theme->text_primary);
		$this->assertEquals('#757575', $theme->text_secondary);
		$this->assertEquals('#F5F5F5', $theme->bg);
		$this->assertEquals('#2196F3', $theme->pagination);
	}

	/**
	 * Test that theme initializes with default colors when no data provided
	 *
	 * Why: First install - before user customizes anything,
	 * DTO must provide working ThemeConstants defaults.
	 */
	public function test_initializes_with_default_colors_when_no_data_provided()
	{
		$theme = new ReviewThemeOptions();

		$this->assertEquals(ThemeConstants::DEFAULT_STAR_COLOR, $theme->star);
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_PRIMARY, $theme->text_primary);
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_SECONDARY, $theme->text_secondary);
		$this->assertEquals(ThemeConstants::DEFAULT_BACKGROUND, $theme->bg);
		$this->assertEquals(ThemeConstants::DEFAULT_PAGINATION, $theme->pagination);
	}

	/**
	 * Test that missing color keys default to ThemeConstants
	 *
	 * Why: Upgrades might add new color properties, partial saves
	 * during configuration - DTO must merge user values with defaults.
	 *
	 * @dataProvider partialColorProvider
	 */
	public function test_defaults_to_theme_constants_when_individual_array_keys_missing($provided, $property, $expected)
	{
		$theme = new ReviewThemeOptions($provided);

		$this->assertEquals($expected, $theme->$property);
	}

	public function partialColorProvider(): array
	{
		return [
			'star defaults when missing' => [
				['text_primary' => '#000000'],
				'star',
				ThemeConstants::DEFAULT_STAR_COLOR,
			],
			'text_primary defaults when missing' => [
				['star' => '#AAAAAA'],
				'text_primary',
				ThemeConstants::DEFAULT_TEXT_PRIMARY,
			],
			'text_secondary defaults when missing' => [
				['star' => '#BBBBBB'],
				'text_secondary',
				ThemeConstants::DEFAULT_TEXT_SECONDARY,
			],
			'bg defaults when missing' => [
				['star' => '#CCCCCC'],
				'bg',
				ThemeConstants::DEFAULT_BACKGROUND,
			],
			'pagination defaults when missing' => [
				['star' => '#DDDDDD'],
				'pagination',
				ThemeConstants::DEFAULT_PAGINATION,
			],
		];
	}

	/**
	 * Test that extra array keys are safely ignored
	 *
	 * Why: WordPress options might be manually edited or future versions
	 * add fields - old code shouldn't break.
	 */
	public function test_ignores_extra_array_keys()
	{
		$theme = new ReviewThemeOptions([
			'star' => '#FF0000',
			'bg' => '#FFFFFF',
			'extra_field' => '#AAAAAA',
			'future_property' => '#BBBBBB',
		]);

		$this->assertEquals('#FF0000', $theme->star);
		$this->assertEquals('#FFFFFF', $theme->bg);
		$this->assertObjectNotHasProperty('extra_field', $theme);
		$this->assertObjectNotHasProperty('future_property', $theme);
	}

	/**
	 * Test that partial configuration is supported
	 *
	 * Why: User might save after customizing only star color -
	 * all partial states must be valid.
	 */
	public function test_accepts_partial_configuration()
	{
		// Only customize star color
		$theme1 = new ReviewThemeOptions(['star' => '#CUSTOM1']);
		$this->assertEquals('#CUSTOM1', $theme1->star);
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_PRIMARY, $theme1->text_primary);

		// Only customize text colors
		$theme2 = new ReviewThemeOptions([
			'text_primary' => '#CUSTOM2',
			'text_secondary' => '#CUSTOM3',
		]);
		$this->assertEquals('#CUSTOM2', $theme2->text_primary);
		$this->assertEquals('#CUSTOM3', $theme2->text_secondary);
		$this->assertEquals(ThemeConstants::DEFAULT_STAR_COLOR, $theme2->star);
	}

	/**
	 * Color Value Handling
	 */

	/**
	 * Test that exact color values are preserved without modification
	 *
	 * Why: DTO's job is state storage, not transformation -
	 * exact preservation enables debugging validation issues.
	 *
	 * @dataProvider colorValueProvider
	 */
	public function test_preserves_exact_color_values_without_modification($star, $bg)
	{
		$theme = new ReviewThemeOptions([
			'star' => $star,
			'bg' => $bg,
		]);

		$this->assertSame($star, $theme->star);
		$this->assertSame($bg, $theme->bg);
	}

	public function colorValueProvider(): array
	{
		return [
			'standard 6-char hex' => ['#FBB116', '#FFFFFF'],
			'short 3-char hex' => ['#FFF', '#000'],
			'uppercase' => ['#FFFFFF', '#000000'],
			'lowercase' => ['#ffffff', '#000000'],
			'mixed case' => ['#FfFfFf', '#AbCdEf'],
		];
	}

	/**
	 * Test that whitespace is preserved without trimming
	 *
	 * Why: DTO shouldn't trim - preserving whitespace helps identify
	 * that validation belongs in admin UI layer.
	 */
	public function test_preserves_whitespace_without_trimming()
	{
		$theme = new ReviewThemeOptions([
			'star' => ' #FFFFFF ',
			'bg' => "\t#000000\n",
		]);

		$this->assertSame(' #FFFFFF ', $theme->star);
		$this->assertSame("\t#000000\n", $theme->bg);
	}

	/**
	 * Test that invalid color formats are accepted without validation
	 *
	 * Why: DTO's job is holding state, not validating it -
	 * validation should happen upstream in admin UI.
	 */
	public function test_accepts_invalid_color_formats_without_validation()
	{
		$theme = new ReviewThemeOptions([
			'star' => 'not-a-color',
			'text_primary' => '12345',
			'bg' => 'rgb(255, 0, 0)',
		]);

		$this->assertEquals('not-a-color', $theme->star);
		$this->assertEquals('12345', $theme->text_primary);
		$this->assertEquals('rgb(255, 0, 0)', $theme->bg);
	}

	/**
	 * Default Color Application
	 */

	/**
	 * Test that each color property gets correct default when missing
	 *
	 * Why: When user hasn't customized specific colors,
	 * ThemeConstants provide brand-consistent defaults.
	 */
	public function test_applies_correct_default_for_each_color_when_missing()
	{
		$theme = new ReviewThemeOptions([]);

		$this->assertEquals(ThemeConstants::DEFAULT_STAR_COLOR, $theme->star);
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_PRIMARY, $theme->text_primary);
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_SECONDARY, $theme->text_secondary);
		$this->assertEquals(ThemeConstants::DEFAULT_BACKGROUND, $theme->bg);
		$this->assertEquals(ThemeConstants::DEFAULT_PAGINATION, $theme->pagination);
	}

	/**
	 * Test that providing empty string uses empty string, not default
	 *
	 * Why: Null coalescing operator (??) only uses default when key
	 * missing, not when value is empty string - documents this behavior.
	 */
	public function test_accepts_empty_strings_instead_of_defaults()
	{
		$theme = new ReviewThemeOptions([
			'star' => '',
			'bg' => '',
		]);

		// Empty strings are used, not defaults
		$this->assertSame('', $theme->star);
		$this->assertSame('', $theme->bg);

		// Other properties still get defaults
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_PRIMARY, $theme->text_primary);
	}

	/**
	 * Serialization for WordPress Persistence
	 */

	/**
	 * Test that theme can be serialized to JSON
	 *
	 * Why: WordPress options stored as JSON - serialization required
	 * for persistence between requests.
	 */
	public function test_serializes_to_valid_json_string()
	{
		$theme = new ReviewThemeOptions([
			'star' => '#FF0000',
			'bg' => '#FFFFFF',
		]);

		$json = (string) $theme;

		$this->assertJson($json);
	}

	/**
	 * Test that JSON includes all five color properties
	 *
	 * Why: Missing any color property breaks frontend rendering -
	 * all five must survive save/load cycle.
	 */
	public function test_serialization_includes_all_five_properties()
	{
		$theme = new ReviewThemeOptions([
			'star' => '#FF5722',
			'text_primary' => '#212121',
			'text_secondary' => '#757575',
			'bg' => '#F5F5F5',
			'pagination' => '#2196F3',
		]);

		$json = (string) $theme;
		$decoded = json_decode($json, true);

		$this->assertArrayHasKey('star', $decoded);
		$this->assertArrayHasKey('text_primary', $decoded);
		$this->assertArrayHasKey('text_secondary', $decoded);
		$this->assertArrayHasKey('bg', $decoded);
		$this->assertArrayHasKey('pagination', $decoded);

		$this->assertEquals('#FF5722', $decoded['star']);
		$this->assertEquals('#212121', $decoded['text_primary']);
		$this->assertEquals('#757575', $decoded['text_secondary']);
		$this->assertEquals('#F5F5F5', $decoded['bg']);
		$this->assertEquals('#2196F3', $decoded['pagination']);
	}

	/**
	 * Test that special characters are properly escaped in JSON
	 *
	 * Why: Color values might contain quotes or unicode - improper
	 * escaping breaks JSON parsing on load.
	 *
	 * @dataProvider specialCharacterProvider
	 */
	public function test_escapes_special_characters_for_valid_json($star, $bg)
	{
		$theme = new ReviewThemeOptions([
			'star' => $star,
			'bg' => $bg,
		]);

		$json = (string) $theme;
		$decoded = json_decode($json, true);

		// Should not return null (which indicates JSON parse error)
		$this->assertNotNull($decoded);
		$this->assertEquals($star, $decoded['star']);
		$this->assertEquals($bg, $decoded['bg']);
	}

	public function specialCharacterProvider(): array
	{
		return [
			'quotes' => ['#FF"00"FF', '#00"00"00'],
			'single quotes' => ["#FF'00'FF", "#00'00'00"],
			'backslashes' => ['#FF\\00\\FF', '#00\\00\\00'],
			'mixed special' => ['#"test"\\', '#<>&\''],
		];
	}

	/**
	 * Test that color values survive serialization round-trip
	 *
	 * Why: Any data loss during save/load requires user to
	 * reconfigure - integrity is critical.
	 */
	public function test_preserves_color_values_through_serialization_round_trip()
	{
		$original = new ReviewThemeOptions([
			'star' => '#FF5722',
			'text_primary' => '#212121',
			'text_secondary' => '#757575',
			'bg' => '#F5F5F5',
			'pagination' => '#2196F3',
		]);

		$json = (string) $original;
		$data = json_decode($json, true);
		$restored = new ReviewThemeOptions($data);

		$this->assertEquals($original->star, $restored->star);
		$this->assertEquals($original->text_primary, $restored->text_primary);
		$this->assertEquals($original->text_secondary, $restored->text_secondary);
		$this->assertEquals($original->bg, $restored->bg);
		$this->assertEquals($original->pagination, $restored->pagination);
	}

	/**
	 * Edge Case Coverage
	 */

	/**
	 * Test that very long color strings are handled without truncation
	 *
	 * Why: User error, copy-paste accidents - no artificial limits
	 * that would hide debugging information.
	 */
	public function test_handles_very_long_color_strings()
	{
		$long_color = str_repeat('#AABBCC', 100); // 700 characters

		$theme = new ReviewThemeOptions(['star' => $long_color]);

		$this->assertEquals(700, strlen($theme->star));
		$this->assertEquals($long_color, $theme->star);
	}

	/**
	 * Test that numeric-looking values remain strings
	 *
	 * Why: JSON encode/decode must preserve string type to match
	 * string property declarations.
	 */
	public function test_preserves_string_type_for_numeric_looking_values()
	{
		$theme = new ReviewThemeOptions([
			'star' => '123456',
			'bg' => '999999',
		]);

		// Verify stored as strings
		$this->assertIsString($theme->star);
		$this->assertIsString($theme->bg);

		// Verify JSON round-trip preserves string type
		$json = (string) $theme;
		$decoded = json_decode($json, true);
		$restored = new ReviewThemeOptions($decoded);

		$this->assertIsString($restored->star);
		$this->assertIsString($restored->bg);
		$this->assertSame('123456', $restored->star);
		$this->assertSame('999999', $restored->bg);
	}

	/**
	 * Test that defaults are applied consistently across all properties
	 *
	 * Why: If one property fails to get defaults, frontend rendering
	 * could receive undefined colors causing visual breaks.
	 */
	public function test_all_properties_have_values_even_with_empty_array()
	{
		$theme = new ReviewThemeOptions([]);

		// All properties should be non-empty strings (defaults applied)
		$this->assertNotEmpty($theme->star);
		$this->assertNotEmpty($theme->text_primary);
		$this->assertNotEmpty($theme->text_secondary);
		$this->assertNotEmpty($theme->bg);
		$this->assertNotEmpty($theme->pagination);

		// All should be valid hex colors from ThemeConstants
		$this->assertStringStartsWith('#', $theme->star);
		$this->assertStringStartsWith('#', $theme->text_primary);
		$this->assertStringStartsWith('#', $theme->text_secondary);
		$this->assertStringStartsWith('#', $theme->bg);
		$this->assertStringStartsWith('#', $theme->pagination);
	}

	/**
	 * Test that providing null as constructor argument works like empty array
	 *
	 * Why: Method signature allows ?array - null should produce same
	 * result as empty array (all defaults).
	 */
	public function test_null_constructor_argument_applies_all_defaults()
	{
		$theme = new ReviewThemeOptions(null);

		$this->assertEquals(ThemeConstants::DEFAULT_STAR_COLOR, $theme->star);
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_PRIMARY, $theme->text_primary);
		$this->assertEquals(ThemeConstants::DEFAULT_TEXT_SECONDARY, $theme->text_secondary);
		$this->assertEquals(ThemeConstants::DEFAULT_BACKGROUND, $theme->bg);
		$this->assertEquals(ThemeConstants::DEFAULT_PAGINATION, $theme->pagination);
	}
}
