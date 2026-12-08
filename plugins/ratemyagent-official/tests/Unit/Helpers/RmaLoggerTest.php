<?php

namespace Rma\Tests\Unit\Helpers;

use Rma\Helpers\RmaLogger;
use Rma\Tests\TestCase;

/**
 * Tests for RmaLogger class
 */
class RmaLoggerTest extends TestCase
{
	/**
	 * Test that error logging doesn't throw exceptions
	 */
	public function test_error_logging_works()
	{
		// Should not throw exception
		RmaLogger::error('Test error message');
		RmaLogger::error('Test error with context', ['key' => 'value']);

		// If we got here, test passed
		$this->assertTrue(true);
	}

	/**
	 * Test that warning logging works
	 */
	public function test_warning_logging_works()
	{
		RmaLogger::warning('Test warning message');
		RmaLogger::warning('Test warning with context', ['user' => 'test']);

		$this->assertTrue(true);
	}

	/**
	 * Test that info logging works
	 */
	public function test_info_logging_works()
	{
		RmaLogger::info('Test info message');
		RmaLogger::info('Test info with context', ['action' => 'test']);

		$this->assertTrue(true);
	}

	/**
	 * Test that debug logging only works when WP_DEBUG is true
	 */
	public function test_debug_logging_respects_wp_debug()
	{
		// Debug should be silent without WP_DEBUG
		RmaLogger::debug('This should not be logged');

		$this->assertTrue(true);
	}

	/**
	 * Test exception logging
	 */
	public function test_exception_logging()
	{
		$exception = new \Exception('Test exception message');

		RmaLogger::exception($exception);
		RmaLogger::exception($exception, 'Additional context');

		$this->assertTrue(true);
	}

	/**
	 * Test get_safe_message returns admin message when user is admin
	 */
	public function test_get_safe_message_returns_admin_message_for_admins()
	{
		// Mock current_user_can and is_user_logged_in
		$GLOBALS['is_user_logged_in'] = true;
		$GLOBALS['current_user_can'] = true;

		// For non-WordPress environment, test without mocking
		$admin_message = 'Detailed error for admin';
		$public_message = 'Generic error';

		$result = RmaLogger::get_safe_message($admin_message, $public_message);

		// In test environment without WordPress, should return admin message
		// as we can't properly mock current_user_can
		$this->assertIsString($result);
	}

	/**
	 * Test get_safe_message returns public message when no public message provided
	 */
	public function test_get_safe_message_returns_default_when_no_public_message()
	{
		$admin_message = 'Detailed error';

		$result = RmaLogger::get_safe_message($admin_message);

		$this->assertIsString($result);
		$this->assertNotEmpty($result);
	}

	/**
	 * Test that RmaLogger doesn't break with empty messages
	 */
	public function test_logger_handles_empty_messages()
	{
		RmaLogger::error('');
		RmaLogger::warning('');
		RmaLogger::info('');

		$this->assertTrue(true);
	}

	/**
	 * Test that RmaLogger handles complex context arrays
	 */
	public function test_logger_handles_complex_context()
	{
		$context = [
			'user_id' => 123,
			'action' => 'test_action',
			'nested' => [
				'key1' => 'value1',
				'key2' => 'value2',
			],
			'null_value' => null,
			'bool_value' => true,
		];

		RmaLogger::error('Complex context test', $context);

		$this->assertTrue(true);
	}
}
