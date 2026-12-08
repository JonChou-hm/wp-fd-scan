<?php

namespace Rma\Tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use Mockery;

/**
 * Base test case for all tests
 */
abstract class TestCase extends PHPUnitTestCase
{
	/**
	 * Reset global state before each test
	 */
	protected function setUp(): void
	{
		parent::setUp();

		// Reset global options
		global $_test_options;
		$_test_options = [];

		// Reset error log state
		if (defined('WP_DEBUG')) {
			// Already defined
		}
	}

	/**
	 * Clean up after each test
	 */
	protected function tearDown(): void
	{
		Mockery::close();
		parent::tearDown();
	}

	/**
	 * Helper to set WordPress option for testing
	 */
	protected function setOption(string $key, $value): void
	{
		global $_test_options;
		$_test_options[$key] = $value;
	}

	/**
	 * Helper to get WordPress option for testing
	 */
	protected function getOption(string $key, $default = false)
	{
		global $_test_options;
		return $_test_options[$key] ?? $default;
	}
}
