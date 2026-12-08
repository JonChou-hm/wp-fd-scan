<?php

namespace Rma\Tests\Unit\Options\Dtos;

use Rma\Options\Dtos\ProfileOptions;
use Rma\Tests\TestCase;

/**
 * Behavior tests for ProfileOptions DTO
 *
 * Focuses on WHY ProfileOptions exists: to reliably identify agency profiles
 * and maintain profile configuration state for API routing and URL generation.
 */
class ProfileOptionsTest extends TestCase
{
	/**
	 * Profile State Initialization
	 */

	/**
	 * Test that profile can be initialized with code and type
	 *
	 * Why: The plugin needs to store profile configuration from user input
	 * so it can make correct API calls and generate proper URLs.
	 */
	public function test_creates_profile_with_code_and_type_from_array()
	{
		$profile = new ProfileOptions([
			'code' => 'john-smith-12345',
			'type' => 'agent',
		]);

		$this->assertEquals('john-smith-12345', $profile->code);
		$this->assertEquals('agent', $profile->type);
	}

	/**
	 * Test that profile can be initialized without data
	 *
	 * Why: When plugin is first installed or options are being reset,
	 * we need a valid "unconfigured" state that won't break the system.
	 */
	public function test_initializes_with_null_values_when_no_data_provided()
	{
		$profile = new ProfileOptions();

		$this->assertNull($profile->code);
		$this->assertNull($profile->type);
	}

	/**
	 * Test that missing array keys default to null
	 *
	 * Why: Options deserialization from WordPress may have partial data,
	 * especially during upgrades or if options are manually edited.
	 */
	public function test_defaults_to_null_when_array_keys_missing()
	{
		$profile_without_code = new ProfileOptions(['type' => 'agency']);
		$this->assertNull($profile_without_code->code);
		$this->assertEquals('agency', $profile_without_code->type);

		$profile_without_type = new ProfileOptions(['code' => 'test-code']);
		$this->assertEquals('test-code', $profile_without_type->code);
		$this->assertNull($profile_without_type->type);
	}

	/**
	 * Test that extra array keys are safely ignored
	 *
	 * Why: Defensive programming - if WordPress options are manually edited
	 * or future versions add fields, old code shouldn't break.
	 */
	public function test_ignores_extra_array_keys()
	{
		$profile = new ProfileOptions([
			'code' => 'valid-code',
			'type' => 'agent',
			'extra_field' => 'should be ignored',
			'another_field' => 123,
		]);

		$this->assertEquals('valid-code', $profile->code);
		$this->assertEquals('agent', $profile->type);
		$this->assertObjectNotHasProperty('extra_field', $profile);
	}

	/**
	 * Profile Type Identification
	 */

	/**
	 * Test that agency profiles are correctly identified
	 *
	 * Why: Agency profiles require different API endpoints (roster API),
	 * different URL generation, and different UI elements. Incorrect
	 * identification would cause API failures and broken links.
	 */
	public function test_identifies_agency_profiles()
	{
		$profile = new ProfileOptions(['type' => 'agency', 'code' => 'acme-real-estate']);

		$this->assertTrue($profile->isAgency());
	}

	/**
	 * Test that agent profiles are not identified as agencies
	 *
	 * Why: This is the primary use case - individual agents need to use
	 * the personal profile API endpoints, not the agency roster API.
	 */
	public function test_treats_agent_type_as_non_agency()
	{
		$profile = new ProfileOptions(['type' => 'agent', 'code' => 'john-smith']);

		$this->assertFalse($profile->isAgency());
	}

	/**
	 * Test that mortgage broker profiles are not identified as agencies
	 *
	 * Why: Mortgage brokers use the same API structure as agents,
	 * not the agency roster API.
	 */
	public function test_treats_mortgage_broker_type_as_non_agency()
	{
		$profile = new ProfileOptions(['type' => 'mortgage-broker', 'code' => 'broker-123']);

		$this->assertFalse($profile->isAgency());
	}

	/**
	 * Test that unconfigured profiles are not treated as agencies
	 *
	 * Why: Default/unconfigured state should fail safe. If plugin isn't
	 * configured yet, we shouldn't make agency-specific API calls.
	 */
	public function test_treats_null_type_as_non_agency()
	{
		$profile = new ProfileOptions(['code' => 'some-code']);

		$this->assertFalse($profile->isAgency());
	}

	/**
	 * Profile Type Identification - Edge Cases
	 */

	/**
	 * Test that type comparison is case-sensitive
	 *
	 * Why: If data comes from non-normalized sources (manual edits, old data),
	 * we need predictable behavior. Case-sensitivity documents that 'Agency'
	 * won't match, preventing subtle bugs.
	 *
	 * @dataProvider caseVariationsProvider
	 */
	public function test_type_comparison_is_case_sensitive($type_value, $expected_is_agency)
	{
		$profile = new ProfileOptions(['type' => $type_value, 'code' => 'test']);

		$this->assertEquals($expected_is_agency, $profile->isAgency());
	}

	public function caseVariationsProvider(): array
	{
		return [
			'lowercase agency (correct)' => ['agency', true],
			'capitalized Agency' => ['Agency', false],
			'uppercase AGENCY' => ['AGENCY', false],
			'mixed case AgEnCy' => ['AgEnCy', false],
		];
	}

	/**
	 * Test that type comparison does not trim whitespace
	 *
	 * Why: If admin UI or data sources allow whitespace, it won't match.
	 * This documents that validation/normalization must happen upstream
	 * before data reaches the DTO.
	 */
	public function test_type_comparison_does_not_trim_whitespace()
	{
		$profile = new ProfileOptions(['type' => ' agency ', 'code' => 'test']);

		$this->assertFalse($profile->isAgency());
	}

	/**
	 * Test that empty string is treated as non-agency
	 *
	 * Why: Similar to null handling - empty string represents unconfigured
	 * or invalid state and should fail safe.
	 */
	public function test_treats_empty_string_type_as_non_agency()
	{
		$profile = new ProfileOptions(['type' => '', 'code' => 'test']);

		$this->assertFalse($profile->isAgency());
	}

	/**
	 * Test that unrecognized profile types are accepted
	 *
	 * Why: DTO's job is to hold state, not validate it. Validation should
	 * happen in RmaOptions setters. This documents that future profile types
	 * can be added without breaking the DTO.
	 */
	public function test_accepts_unrecognized_profile_types()
	{
		$profile = new ProfileOptions(['type' => 'future-profile-type', 'code' => 'test']);

		$this->assertEquals('future-profile-type', $profile->type);
		$this->assertFalse($profile->isAgency());
	}

	/**
	 * Serialization
	 */

	/**
	 * Test that profile can be serialized to JSON
	 *
	 * Why: WordPress options are stored as JSON. Serialization is required
	 * for persisting profile configuration between requests.
	 */
	public function test_serializes_to_json_string()
	{
		$profile = new ProfileOptions(['code' => 'test-code', 'type' => 'agent']);

		$json = (string) $profile;

		$this->assertJson($json);
	}

	/**
	 * Test that JSON includes all properties
	 *
	 * Why: Incomplete serialization would lose data when saving/loading
	 * options from WordPress database.
	 */
	public function test_serialization_includes_all_properties()
	{
		$profile = new ProfileOptions(['code' => 'test-code', 'type' => 'agent']);

		$json = (string) $profile;
		$decoded = json_decode($json, true);

		$this->assertArrayHasKey('code', $decoded);
		$this->assertArrayHasKey('type', $decoded);
		$this->assertEquals('test-code', $decoded['code']);
		$this->assertEquals('agent', $decoded['type']);
	}

	/**
	 * Test that null values are properly serialized
	 *
	 * Why: Unconfigured state (nulls) must survive serialization so
	 * plugin can distinguish "not configured" from "configured as empty string".
	 */
	public function test_serializes_null_values_correctly()
	{
		$profile = new ProfileOptions();

		$json = (string) $profile;
		$decoded = json_decode($json, true);

		$this->assertNull($decoded['code']);
		$this->assertNull($decoded['type']);
	}

	/**
	 * Test that data survives serialization round-trip
	 *
	 * Why: Save/load cycle from WordPress options must preserve data integrity.
	 * Loss of data would require re-configuration by user.
	 */
	public function test_preserves_data_through_serialization_round_trip()
	{
		$original = new ProfileOptions(['code' => 'john-doe-123', 'type' => 'agency']);

		$json = (string) $original;
		$data = json_decode($json, true);
		$restored = new ProfileOptions($data);

		$this->assertEquals($original->code, $restored->code);
		$this->assertEquals($original->type, $restored->type);
		$this->assertEquals($original->isAgency(), $restored->isAgency());
	}

	/**
	 * Test that special characters are properly escaped in JSON
	 *
	 * Why: Profile codes could contain hyphens, quotes, or unicode characters.
	 * Improper escaping would break JSON parsing when loading from WordPress.
	 */
	public function test_escapes_special_characters_in_json()
	{
		$profile = new ProfileOptions([
			'code' => 'O\'Reilly-Smith-"Special"',
			'type' => 'agent',
		]);

		$json = (string) $profile;
		$decoded = json_decode($json, true);

		// Should not return null (which indicates JSON parse error)
		$this->assertNotNull($decoded);
		$this->assertEquals('O\'Reilly-Smith-"Special"', $decoded['code']);
	}
}
