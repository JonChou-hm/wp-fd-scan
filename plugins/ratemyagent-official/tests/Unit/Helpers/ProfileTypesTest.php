<?php

namespace Rma\Tests\Unit\Helpers;

use Rma\Helpers\ProfileTypes;
use Rma\Tests\TestCase;

/**
 * Behavior tests for ProfileTypes helper
 *
 * Focuses on WHY ProfileTypes exists: to enforce the business rule that mortgage
 * brokers are only available in Australia, ensuring the UI only offers valid
 * profile type choices for each region and preventing invalid API requests.
 */
class ProfileTypesTest extends TestCase
{
	/**
	 * Regional Profile Type Provisioning
	 */

	/**
	 * Test that agent and agency types are always available
	 *
	 * Why: These are the core profile types supported in all RateMyAgent
	 * regions. Every region must support individual agents and agencies.
	 *
	 * @dataProvider allRegionsProvider
	 */
	public function test_provides_agent_and_agency_types_for_all_regions($region)
	{
		$types = ProfileTypes::get_profile_types($region);

		// Extract just the values for easier assertion
		$values = array_column($types, 'value');

		$this->assertContains('agent', $values);
		$this->assertContains('agency', $values);
		$this->assertGreaterThanOrEqual(2, count($types));
	}

	public function allRegionsProvider(): array
	{
		return [
			'Australia' => ['AU'],
			'New Zealand' => ['NZ'],
			'United States' => ['US'],
			'null region' => [null],
		];
	}

	/**
	 * Test that mortgage broker is available in Australian region
	 *
	 * Why: This is a critical business rule - mortgage brokers operate
	 * in Australia and use the RateMyAgent platform there. The UI must
	 * offer this option to Australian users.
	 */
	public function test_includes_mortgage_broker_for_australian_region()
	{
		$types = ProfileTypes::get_profile_types('AU');
		$values = array_column($types, 'value');

		$this->assertContains('mortgage-broker', $values);
		$this->assertCount(3, $types);
	}

	/**
	 * Test that mortgage broker is not available in New Zealand
	 *
	 * Why: Mortgage brokers don't use RateMyAgent in NZ. Offering this
	 * option would allow invalid configurations that break API calls.
	 */
	public function test_excludes_mortgage_broker_for_new_zealand_region()
	{
		$types = ProfileTypes::get_profile_types('NZ');
		$values = array_column($types, 'value');

		$this->assertNotContains('mortgage-broker', $values);
		$this->assertCount(2, $types);
	}

	/**
	 * Test that mortgage broker is not available in United States
	 *
	 * Why: Mortgage brokers don't use RateMyAgent in US. Regional
	 * restrictions prevent invalid profile configurations.
	 */
	public function test_excludes_mortgage_broker_for_united_states_region()
	{
		$types = ProfileTypes::get_profile_types('US');
		$values = array_column($types, 'value');

		$this->assertNotContains('mortgage-broker', $values);
		$this->assertCount(2, $types);
	}

	/**
	 * Test that only base types are provided when region is null
	 *
	 * Why: When plugin isn't configured with a region yet, we should
	 * offer the minimum safe set (agent, agency) to prevent errors.
	 */
	public function test_provides_base_types_when_region_is_unspecified()
	{
		$types = ProfileTypes::get_profile_types(null);
		$values = array_column($types, 'value');

		$this->assertEquals(['agent', 'agency'], $values);
		$this->assertCount(2, $types);
	}

	/**
	 * Test that default behavior matches null region
	 *
	 * Why: When no region parameter is provided, behavior should be
	 * consistent with explicit null (fail-safe default).
	 */
	public function test_provides_base_types_when_region_is_not_provided()
	{
		$types = ProfileTypes::get_profile_types();
		$values = array_column($types, 'value');

		$this->assertEquals(['agent', 'agency'], $values);
		$this->assertCount(2, $types);
	}

	/**
	 * Data Structure Formation
	 */

	/**
	 * Test that each profile type has required data structure
	 *
	 * Why: Consuming code (admin UI, blocks) expects each type to have
	 * both 'label' (for display) and 'value' (for storage/API calls).
	 * Missing keys would break UI rendering.
	 */
	public function test_returns_arrays_with_label_and_value_keys()
	{
		$types = ProfileTypes::get_profile_types('AU');

		foreach ($types as $type) {
			$this->assertArrayHasKey('label', $type);
			$this->assertArrayHasKey('value', $type);
			$this->assertIsString($type['label']);
			$this->assertIsString($type['value']);
			$this->assertNotEmpty($type['label']);
			$this->assertNotEmpty($type['value']);
		}
	}

	/**
	 * Test that labels are provided as translatable strings
	 *
	 * Why: Plugin must support internationalization. Labels should be
	 * wrapped in translation functions so non-English users see localized text.
	 */
	public function test_provides_translatable_labels()
	{
		$types = ProfileTypes::get_profile_types('AU');

		// Verify labels exist and are strings (translation function returns strings)
		$labels = array_column($types, 'label');

		$this->assertGreaterThan(0, count($labels));
		foreach ($labels as $label) {
			$this->assertIsString($label);
			$this->assertNotEmpty($label);
		}
	}

	/**
	 * Test that types maintain consistent ordering
	 *
	 * Why: UI consistency - users expect to see Agent, then Agency,
	 * then Mortgage Broker (when available). Inconsistent ordering
	 * degrades user experience.
	 */
	public function test_maintains_consistent_type_ordering()
	{
		$types = ProfileTypes::get_profile_types('AU');
		$values = array_column($types, 'value');

		$this->assertEquals('agent', $values[0]);
		$this->assertEquals('agency', $values[1]);
		$this->assertEquals('mortgage-broker', $values[2]);
	}

	/**
	 * Test that correct value identifiers are used
	 *
	 * Why: These values are used in API calls and URL generation.
	 * They must match exactly what the RateMyAgent API expects.
	 * Incorrect values would cause 404s or API errors.
	 */
	public function test_uses_correct_value_identifiers()
	{
		$types = ProfileTypes::get_profile_types('AU');
		$values = array_column($types, 'value');

		$this->assertEquals(['agent', 'agency', 'mortgage-broker'], $values);
	}

	/**
	 * Input Handling & Edge Cases
	 */

	/**
	 * Test that region comparison is case-sensitive
	 *
	 * Why: This documents that 'au' (lowercase) will NOT match 'AU'
	 * and therefore won't include mortgage broker. This is the current
	 * implementation behavior. Admin UI must normalize region codes
	 * to uppercase.
	 */
	public function test_treats_lowercase_region_code_as_non_australian()
	{
		$types = ProfileTypes::get_profile_types('au');
		$values = array_column($types, 'value');

		$this->assertNotContains('mortgage-broker', $values);
		$this->assertCount(2, $types);
	}

	/**
	 * Test that empty string region is handled safely
	 *
	 * Why: If admin UI or deserialization provides empty string instead
	 * of null, plugin shouldn't break. Should fail-safe to base types.
	 */
	public function test_handles_empty_string_region_as_non_australian()
	{
		$types = ProfileTypes::get_profile_types('');
		$values = array_column($types, 'value');

		$this->assertNotContains('mortgage-broker', $values);
		$this->assertCount(2, $types);
	}

	/**
	 * Test that unrecognized region codes return base types
	 *
	 * Why: Future regions or typos in configuration shouldn't break
	 * the plugin. Fail-safe to providing agent and agency only.
	 */
	public function test_treats_unrecognized_region_codes_as_non_australian()
	{
		$invalid_regions = ['XX', 'INVALID', 'Canada', '123', 'AU-NSW'];

		foreach ($invalid_regions as $region) {
			$types = ProfileTypes::get_profile_types($region);
			$values = array_column($types, 'value');

			$this->assertNotContains('mortgage-broker', $values, "Failed for region: $region");
			$this->assertCount(2, $types, "Failed for region: $region");
		}
	}

	/**
	 * Test that region code with whitespace doesn't match
	 *
	 * Why: Documents that ' AU ' or 'AU ' won't match due to exact
	 * string comparison. Admin UI must trim input before passing.
	 */
	public function test_whitespace_variations_do_not_match_australian_region()
	{
		$whitespace_variations = [' AU', 'AU ', ' AU ', "\tAU", "AU\n"];

		foreach ($whitespace_variations as $region) {
			$types = ProfileTypes::get_profile_types($region);
			$values = array_column($types, 'value');

			$this->assertNotContains('mortgage-broker', $values, "Failed for region: '$region'");
			$this->assertCount(2, $types, "Failed for region: '$region'");
		}
	}

	/**
	 * Return Value Verification
	 */

	/**
	 * Test that method always returns an array
	 *
	 * Why: Consuming code expects array for iteration. Returning null
	 * or false would break foreach loops and UI rendering.
	 */
	public function test_always_returns_array_type()
	{
		$test_cases = ['AU', 'NZ', 'US', null, '', 'INVALID'];

		foreach ($test_cases as $region) {
			$result = ProfileTypes::get_profile_types($region);
			$this->assertIsArray($result, "Failed for region: " . var_export($region, true));
		}
	}

	/**
	 * Test that array is never empty
	 *
	 * Why: At minimum, agent and agency should always be available.
	 * Empty array would break UI dropdowns and leave users unable
	 * to select a profile type.
	 */
	public function test_never_returns_empty_array()
	{
		$test_cases = ['AU', 'NZ', 'US', null, '', 'INVALID'];

		foreach ($test_cases as $region) {
			$result = ProfileTypes::get_profile_types($region);
			$this->assertNotEmpty($result, "Failed for region: " . var_export($region, true));
			$this->assertGreaterThanOrEqual(2, count($result));
		}
	}
}
