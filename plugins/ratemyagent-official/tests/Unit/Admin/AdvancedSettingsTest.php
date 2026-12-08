<?php

namespace Rma\Tests\Unit\Admin;

use Rma\Tests\TestCase;
use ReflectionClass;
use Rma\Admin\Settings\General\AdvancedTab\AdvancedSettings;

/**
 * Tests for AdvancedSettings input validation
 */
class AdvancedSettingsTest extends TestCase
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
	 * Test cache duration validation - valid values
	 */
	public function test_validate_cache_duration_accepts_valid_values()
	{
		$method = $this->getPrivateMethod(AdvancedSettings::class, 'validate_cache_duration');

		// Test zero (no cache)
		$result = $method->invoke(null, 0);
		$this->assertTrue($result);

		// Test typical value (7 days)
		$result = $method->invoke(null, 604800);
		$this->assertTrue($result);

		// Test maximum (30 days)
		$result = $method->invoke(null, 2592000);
		$this->assertTrue($result);
	}

	/**
	 * Test cache duration validation - negative value
	 */
	public function test_validate_cache_duration_rejects_negative()
	{
		$method = $this->getPrivateMethod(AdvancedSettings::class, 'validate_cache_duration');

		$result = $method->invoke(null, -100);

		$this->assertIsString($result);
		$this->assertStringContainsString('negative', $result);
	}

	/**
	 * Test cache duration validation - exceeds maximum
	 */
	public function test_validate_cache_duration_rejects_too_large()
	{
		$method = $this->getPrivateMethod(AdvancedSettings::class, 'validate_cache_duration');

		// Test over 30 days
		$result = $method->invoke(null, 3000000);

		$this->assertIsString($result);
		$this->assertStringContainsString('30 days', $result);
	}

	/**
	 * Test rating limit validation - valid values
	 */
	public function test_validate_rating_limit_accepts_valid_values()
	{
		$method = $this->getPrivateMethod(AdvancedSettings::class, 'validate_rating_limit');

		// Test all valid star ratings
		for ($i = 1; $i <= 5; $i++) {
			$result = $method->invoke(null, $i);
			$this->assertTrue($result, "Rating $i should be valid");
		}
	}

	/**
	 * Test rating limit validation - zero stars
	 */
	public function test_validate_rating_limit_rejects_zero()
	{
		$method = $this->getPrivateMethod(AdvancedSettings::class, 'validate_rating_limit');

		$result = $method->invoke(null, 0);

		$this->assertIsString($result);
		$this->assertStringContainsString('between 1 and 5', $result);
	}

	/**
	 * Test rating limit validation - over 5 stars
	 */
	public function test_validate_rating_limit_rejects_over_five()
	{
		$method = $this->getPrivateMethod(AdvancedSettings::class, 'validate_rating_limit');

		$result = $method->invoke(null, 6);

		$this->assertIsString($result);
		$this->assertStringContainsString('between 1 and 5', $result);
	}

	/**
	 * Test rating limit validation - negative value
	 */
	public function test_validate_rating_limit_rejects_negative()
	{
		$method = $this->getPrivateMethod(AdvancedSettings::class, 'validate_rating_limit');

		$result = $method->invoke(null, -1);

		$this->assertIsString($result);
	}
}
