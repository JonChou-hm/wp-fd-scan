<?php

namespace Rma\Tests\Unit\Options\Dtos;

use Rma\Options\Dtos\ClientOptions;
use Rma\Tests\TestCase;

/**
 * Behavior tests for ClientOptions DTO
 *
 * Focuses on WHY ClientOptions exists: to safely store OAuth2 client credentials
 * that authenticate all RateMyAgent API requests, ensuring data survives persistence
 * cycles without corruption.
 */
class ClientOptionsTest extends TestCase
{
	/**
	 * Credential State Initialization
	 */

	/**
	 * Test that credentials can be initialized with both ID and secret
	 *
	 * Why: During plugin setup, admin enters credentials from RateMyAgent
	 * developer portal. Both values must be stored for OAuth2 authentication.
	 */
	public function test_creates_credentials_with_id_and_secret_from_array()
	{
		$credentials = new ClientOptions([
			'id' => 'client-id-12345',
			'secret' => 'client-secret-67890',
		]);

		$this->assertEquals('client-id-12345', $credentials->id);
		$this->assertEquals('client-secret-67890', $credentials->secret);
	}

	/**
	 * Test that credentials initialize to null when no data provided
	 *
	 * Why: When plugin is first installed or options are reset, we need
	 * a valid "unconfigured" state that represents "no credentials yet".
	 */
	public function test_initializes_with_null_values_when_no_data_provided()
	{
		$credentials = new ClientOptions();

		$this->assertNull($credentials->id);
		$this->assertNull($credentials->secret);
	}

	/**
	 * Test that missing array keys default to null
	 *
	 * Why: Options deserialization may have partial data during plugin upgrades
	 * or if user saves after entering only ID or only secret.
	 */
	public function test_defaults_to_null_when_array_keys_missing()
	{
		$credentials_without_id = new ClientOptions(['secret' => 'secret-value']);
		$this->assertNull($credentials_without_id->id);
		$this->assertEquals('secret-value', $credentials_without_id->secret);

		$credentials_without_secret = new ClientOptions(['id' => 'id-value']);
		$this->assertEquals('id-value', $credentials_without_secret->id);
		$this->assertNull($credentials_without_secret->secret);
	}

	/**
	 * Test that extra array keys are safely ignored
	 *
	 * Why: If options are manually edited or future versions add fields,
	 * old code shouldn't break or expose unexpected properties.
	 */
	public function test_ignores_extra_array_keys()
	{
		$credentials = new ClientOptions([
			'id' => 'valid-id',
			'secret' => 'valid-secret',
			'extra_field' => 'should be ignored',
			'another_field' => 123,
		]);

		$this->assertEquals('valid-id', $credentials->id);
		$this->assertEquals('valid-secret', $credentials->secret);
		$this->assertObjectNotHasProperty('extra_field', $credentials);
	}

	/**
	 * Credential Value Handling
	 */

	/**
	 * Test that empty strings are accepted as valid credentials
	 *
	 * Why: User might explicitly clear credentials in admin UI (different
	 * from never-configured null). Both states must be representable.
	 */
	public function test_accepts_empty_strings_as_valid_credentials()
	{
		$credentials = new ClientOptions(['id' => '', 'secret' => '']);

		$this->assertSame('', $credentials->id);
		$this->assertSame('', $credentials->secret);
	}

	/**
	 * Test that null and empty string are distinct states
	 *
	 * Why: null = "never configured", empty = "explicitly cleared".
	 * Losing this distinction would prevent detecting configuration state.
	 */
	public function test_maintains_distinction_between_null_and_empty_string()
	{
		$null_credentials = new ClientOptions();
		$empty_credentials = new ClientOptions(['id' => '', 'secret' => '']);

		$this->assertNull($null_credentials->id);
		$this->assertNull($null_credentials->secret);

		$this->assertNotNull($empty_credentials->id);
		$this->assertNotNull($empty_credentials->secret);
		$this->assertSame('', $empty_credentials->id);
		$this->assertSame('', $empty_credentials->secret);
	}

	/**
	 * Test that whitespace is preserved without trimming
	 *
	 * Why: DTO's job is to hold exact values, not transform them.
	 * If user accidentally includes whitespace, that should be stored
	 * (validation belongs in admin UI layer, not DTO).
	 *
	 * @dataProvider whitespaceCredentialsProvider
	 */
	public function test_preserves_whitespace_in_credentials($id, $secret)
	{
		$credentials = new ClientOptions(['id' => $id, 'secret' => $secret]);

		$this->assertSame($id, $credentials->id);
		$this->assertSame($secret, $credentials->secret);
	}

	public function whitespaceCredentialsProvider(): array
	{
		return [
			'leading whitespace' => [' client-id-123', ' client-secret-456'],
			'trailing whitespace' => ['client-id-123 ', 'client-secret-456 '],
			'both sides whitespace' => [' client-id ', ' client-secret '],
			'tabs and newlines' => ["client\tid", "secret\n123"],
		];
	}

	/**
	 * Test that credentials with special characters are preserved
	 *
	 * Why: API credentials are opaque tokens that may contain any characters.
	 * Modification or corruption would cause authentication failures.
	 *
	 * @dataProvider specialCharacterCredentialsProvider
	 */
	public function test_preserves_special_characters_in_credentials($id, $secret)
	{
		$credentials = new ClientOptions(['id' => $id, 'secret' => $secret]);

		$this->assertEquals($id, $credentials->id);
		$this->assertEquals($secret, $credentials->secret);
	}

	public function specialCharacterCredentialsProvider(): array
	{
		return [
			'quotes' => ['id-"with"-quotes', 'secret-"value"'],
			'single quotes' => ["id-'with'-apostrophes", "secret-'value'"],
			'backslashes' => ['id\\with\\slashes', 'secret\\value'],
			'mixed special' => ['id-"test"\\slash', 'secret-<>&\''],
			'unicode' => ['id-café-123', 'secret-日本語'],
		];
	}

	/**
	 * Serialization for Persistence
	 */

	/**
	 * Test that credentials can be serialized to JSON
	 *
	 * Why: WordPress options are stored as JSON. Serialization is required
	 * for persisting credentials between requests.
	 */
	public function test_serializes_to_json_string()
	{
		$credentials = new ClientOptions(['id' => 'test-id', 'secret' => 'test-secret']);

		$json = (string) $credentials;

		$this->assertJson($json);
	}

	/**
	 * Test that JSON includes both credential properties
	 *
	 * Why: Incomplete serialization would lose credentials when saving/loading
	 * from WordPress database, breaking API authentication.
	 */
	public function test_serialization_includes_all_properties()
	{
		$credentials = new ClientOptions(['id' => 'test-id', 'secret' => 'test-secret']);

		$json = (string) $credentials;
		$decoded = json_decode($json, true);

		$this->assertArrayHasKey('id', $decoded);
		$this->assertArrayHasKey('secret', $decoded);
		$this->assertEquals('test-id', $decoded['id']);
		$this->assertEquals('test-secret', $decoded['secret']);
	}

	/**
	 * Test that null values are properly serialized as JSON null
	 *
	 * Why: Unconfigured state (null) must survive serialization to distinguish
	 * "not configured" from "configured as empty". PHP's json_encode converts
	 * null to JSON null, not string "null".
	 */
	public function test_serializes_null_values_as_json_null()
	{
		$credentials = new ClientOptions();

		$json = (string) $credentials;
		$decoded = json_decode($json, true);

		$this->assertNull($decoded['id']);
		$this->assertNull($decoded['secret']);
	}

	/**
	 * Test that credentials survive serialization round-trip
	 *
	 * Why: Save/load cycle from WordPress options must preserve exact values.
	 * Corruption would require user to re-enter credentials from developer portal.
	 */
	public function test_preserves_credentials_through_serialization_round_trip()
	{
		$original = new ClientOptions(['id' => 'original-id-123', 'secret' => 'original-secret-456']);

		$json = (string) $original;
		$data = json_decode($json, true);
		$restored = new ClientOptions($data);

		$this->assertEquals($original->id, $restored->id);
		$this->assertEquals($original->secret, $restored->secret);
	}

	/**
	 * Test that special characters are properly escaped in JSON
	 *
	 * Why: Credentials might contain quotes, backslashes, or unicode.
	 * Improper escaping would break JSON parsing when loading options.
	 *
	 * @dataProvider specialCharacterSerializationProvider
	 */
	public function test_escapes_special_characters_in_json($id, $secret)
	{
		$credentials = new ClientOptions(['id' => $id, 'secret' => $secret]);

		$json = (string) $credentials;
		$decoded = json_decode($json, true);

		// Should not return null (which indicates JSON parse error)
		$this->assertNotNull($decoded);
		$this->assertEquals($id, $decoded['id']);
		$this->assertEquals($secret, $decoded['secret']);
	}

	public function specialCharacterSerializationProvider(): array
	{
		return [
			'quotes' => ['id-"with"-quotes', 'secret-"value"'],
			'single quotes' => ["id-'with'-apostrophes", "secret-'value'"],
			'backslashes' => ['id\\with\\slashes', 'secret\\value'],
			'mixed special' => ['id-"test"\\slash', 'secret-<>&\''],
			'unicode' => ['id-café-123', 'secret-日本語'],
		];
	}

	/**
	 * Edge Case Coverage
	 */

	/**
	 * Test that very long credentials are handled without truncation
	 *
	 * Why: Future API versions might use longer formats (JWT, etc.).
	 * Artificial length limits would break forward compatibility.
	 */
	public function test_handles_very_long_credentials()
	{
		$long_id = str_repeat('a', 1000);
		$long_secret = str_repeat('b', 1500);

		$credentials = new ClientOptions(['id' => $long_id, 'secret' => $long_secret]);

		$this->assertEquals(1000, strlen($credentials->id));
		$this->assertEquals(1500, strlen($credentials->secret));
		$this->assertEquals($long_id, $credentials->id);
		$this->assertEquals($long_secret, $credentials->secret);
	}

	/**
	 * Test that numeric-looking strings remain strings
	 *
	 * Why: If credentials look like numbers, JSON encoding/decoding must
	 * preserve string type to match nullable string property declaration.
	 */
	public function test_preserves_string_type_for_numeric_looking_credentials()
	{
		$credentials = new ClientOptions(['id' => '12345', 'secret' => '67890']);

		// Verify stored as strings
		$this->assertIsString($credentials->id);
		$this->assertIsString($credentials->secret);

		// Verify JSON round-trip preserves string type
		$json = (string) $credentials;
		$decoded = json_decode($json, true);
		$restored = new ClientOptions($decoded);

		$this->assertIsString($restored->id);
		$this->assertIsString($restored->secret);
		$this->assertSame('12345', $restored->id);
		$this->assertSame('67890', $restored->secret);
	}

	/**
	 * Test that partial credentials are valid states
	 *
	 * Why: User might save after entering ID but before entering secret.
	 * Both partial states (ID-only, secret-only) must be representable.
	 */
	public function test_allows_partial_credentials_during_configuration()
	{
		$id_only = new ClientOptions(['id' => 'partial-id']);
		$this->assertEquals('partial-id', $id_only->id);
		$this->assertNull($id_only->secret);

		$secret_only = new ClientOptions(['secret' => 'partial-secret']);
		$this->assertNull($secret_only->id);
		$this->assertEquals('partial-secret', $secret_only->secret);
	}

	/**
	 * Test that DTO accepts credentials shorter than validation constants
	 *
	 * Why: DTO's job is state holding, not validation. ValidationConstants
	 * define MIN_CLIENT_ID_LENGTH and MIN_CLIENT_SECRET_LENGTH, but enforcement
	 * should happen in RmaOptions setters or admin UI, not in the DTO.
	 */
	public function test_accepts_credentials_shorter_than_validation_minimums()
	{
		// ValidationConstants::MIN_CLIENT_ID_LENGTH = 10
		// ValidationConstants::MIN_CLIENT_SECRET_LENGTH = 10
		$short_credentials = new ClientOptions(['id' => 'abc', 'secret' => '123']);

		$this->assertEquals('abc', $short_credentials->id);
		$this->assertEquals('123', $short_credentials->secret);
	}
}
