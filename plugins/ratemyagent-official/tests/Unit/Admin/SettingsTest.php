<?php

namespace Rma\Tests\Unit\Admin;

use Rma\Tests\TestCase;
use ReflectionClass;
use Rma\Admin\Settings\General\SettingsTab\Settings;

/**
 * Tests for Settings input validation
 */
class SettingsTest extends TestCase
{
	/**
	 * Get private method for testing
	 */
	private function getPrivateMethod($className, $methodName)
	{
		$reflection = new ReflectionClass($className);
		$method = $reflection->getMethod($methodName);
		$method->setAccessible(true);
		return $method;
	}

	/**
	 * Test validate_settings with valid input
	 */
	public function test_validate_settings_accepts_valid_input()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'validsecret1234567890',
			'AU',
			'agent',
			'aa1234'
		);

		$this->assertTrue($result);
	}

	/**
	 * Test validate_settings rejects empty client ID
	 */
	public function test_validate_settings_rejects_empty_client_id()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'',
			'validsecret1234567890',
			'AU',
			'agent',
			'aa1234'
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('Client ID', $result);
	}

	/**
	 * Test validate_settings rejects short client ID
	 */
	public function test_validate_settings_rejects_short_client_id()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'short',
			'validsecret1234567890',
			'AU',
			'agent',
			'aa1234'
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('minimum', $result);
		$this->assertStringContainsString('characters required', $result);
	}

	/**
	 * Test validate_settings rejects empty client secret
	 */
	public function test_validate_settings_rejects_empty_client_secret()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'',
			'AU',
			'agent',
			'aa1234'
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('Client Secret', $result);
	}

	/**
	 * Test validate_settings rejects short client secret
	 */
	public function test_validate_settings_rejects_short_client_secret()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'short',
			'AU',
			'agent',
			'aa1234'
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('minimum', $result);
		$this->assertStringContainsString('characters required', $result);
	}

	/**
	 * Test validate_settings accepts all valid regions
	 */
	public function test_validate_settings_accepts_valid_regions()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$regions = ['AU', 'NZ', 'US'];

		foreach ($regions as $region) {
			$result = $method->invoke(
				null,
				'validclientid1234567890',
				'validsecret1234567890',
				$region,
				'agent',
				'aa1234'
			);

			$this->assertTrue($result, "Region $region should be valid");
		}
	}

	/**
	 * Test validate_settings rejects invalid region
	 */
	public function test_validate_settings_rejects_invalid_region()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'validsecret1234567890',
			'INVALID',
			'agent',
			'aa1234'
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('region', $result);
	}

	/**
	 * Test validate_settings accepts all valid profile types
	 */
	public function test_validate_settings_accepts_valid_profile_types()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$types = ['agent', 'agency', 'mortgage-broker'];

		foreach ($types as $type) {
			$result = $method->invoke(
				null,
				'validclientid1234567890',
				'validsecret1234567890',
				'AU',
				$type,
				'aa1234'
			);

			$this->assertTrue($result, "Profile type $type should be valid");
		}
	}

	/**
	 * Test validate_settings rejects invalid profile type
	 */
	public function test_validate_settings_rejects_invalid_profile_type()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'validsecret1234567890',
			'AU',
			'invalid-type',
			'aa1234'
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('profile type', $result);
	}

	/**
	 * Test validate_settings rejects empty profile code
	 */
	public function test_validate_settings_rejects_empty_profile_code()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'validsecret1234567890',
			'AU',
			'agent',
			''
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('Profile code', $result);
	}

	/**
	 * Test validate_settings rejects profile code with special characters
	 */
	public function test_validate_settings_rejects_profile_code_with_special_chars()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'validsecret1234567890',
			'AU',
			'agent',
			'aa-1234'  // Contains dash
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('letters and numbers', $result);
	}

	/**
	 * Test validate_settings rejects short profile code
	 */
	public function test_validate_settings_rejects_short_profile_code()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$result = $method->invoke(
			null,
			'validclientid1234567890',
			'validsecret1234567890',
			'AU',
			'agent',
			'aa1'  // Only 3 characters
		);

		$this->assertIsString($result);
		$this->assertStringContainsString('minimum', $result);
		$this->assertStringContainsString('characters required', $result);
	}

	/**
	 * Test validate_settings accepts alphanumeric profile codes
	 */
	public function test_validate_settings_accepts_alphanumeric_profile_codes()
	{
		$method = $this->getPrivateMethod(Settings::class, 'validate_settings');

		$codes = ['aa1234', 'AGENT123', 'abc123xyz', '12345678'];

		foreach ($codes as $code) {
			$result = $method->invoke(
				null,
				'validclientid1234567890',
				'validsecret1234567890',
				'AU',
				'agent',
				$code
			);

			$this->assertTrue($result, "Profile code $code should be valid");
		}
	}
}
