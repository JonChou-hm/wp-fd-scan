<?php

namespace Rma\Tests\Unit\Helpers;

use Rma\Helpers\TemplateHelpers;
use Rma\Tests\TestCase;

/**
 * Tests for TemplateHelpers class
 */
class TemplateHelpersTest extends TestCase
{
	/**
	 * Test generate_id creates expected length
	 */
	public function test_generate_id_creates_correct_length()
	{
		$id = TemplateHelpers::generate_id(6);
		$this->assertEquals(6, strlen($id));

		$id = TemplateHelpers::generate_id(10);
		$this->assertEquals(10, strlen($id));
	}

	/**
	 * Test generate_id only contains lowercase letters
	 */
	public function test_generate_id_contains_only_lowercase_letters()
	{
		$id = TemplateHelpers::generate_id(10);
		$this->assertMatchesRegularExpression('/^[a-z]+$/', $id);
	}

	/**
	 * Test generate_id with prefix
	 */
	public function test_generate_id_with_prefix()
	{
		$id = TemplateHelpers::generate_id(6, 'test-');
		$this->assertStringStartsWith('test-', $id);
		$this->assertEquals(11, strlen($id)); // 5 chars prefix + 6 random
	}

	/**
	 * Test generate_id creates unique IDs
	 */
	public function test_generate_id_creates_unique_ids()
	{
		$ids = [];
		for ($i = 0; $i < 100; $i++) {
			$ids[] = TemplateHelpers::generate_id(10);
		}

		$unique = array_unique($ids);
		$this->assertEquals(count($ids), count($unique), 'All generated IDs should be unique');
	}

	/**
	 * Test placeholderFallback returns URL when valid
	 */
	public function test_placeholder_fallback_returns_valid_url()
	{
		$url = 'https://example.com/image.jpg';
		$result = TemplateHelpers::placeholderFallback($url);
		$this->assertEquals($url, $result);
	}

	/**
	 * Test placeholderFallback returns placeholder for empty string
	 */
	public function test_placeholder_fallback_returns_placeholder_for_empty()
	{
		$result = TemplateHelpers::placeholderFallback('');
		$this->assertStringContainsString('placeholder', $result);
		$this->assertStringContainsString('ratemyagent.com.au', $result);
	}

	/**
	 * Test placeholderFallback returns placeholder for static location
	 */
	public function test_placeholder_fallback_detects_static_location()
	{
		$url = 'https://example.com/cdn/staticLocation/image.jpg';
		$result = TemplateHelpers::placeholderFallback($url);
		$this->assertStringContainsString('placeholder', $result);
	}

	/**
	 * Test placeholderFallback returns placeholder for placeholder URL
	 */
	public function test_placeholder_fallback_detects_existing_placeholder()
	{
		$url = 'https://example.com/no-property-placeholder.png';
		$result = TemplateHelpers::placeholderFallback($url);
		$this->assertStringContainsString('placeholder', $result);
		$this->assertStringContainsString('ratemyagent.com.au', $result);
	}

	/**
	 * Test allowed_html returns array
	 */
	public function test_allowed_html_returns_array()
	{
		$allowed = TemplateHelpers::allowed_html();
		$this->assertIsArray($allowed);
		$this->assertNotEmpty($allowed);
	}

	/**
	 * Test allowed_html contains expected tags
	 */
	public function test_allowed_html_contains_expected_tags()
	{
		$allowed = TemplateHelpers::allowed_html();

		$expected_tags = ['div', 'span', 'a', 'img', 'p', 'strong', 'form', 'input', 'button'];

		foreach ($expected_tags as $tag) {
			$this->assertArrayHasKey($tag, $allowed, "allowed_html should include $tag");
		}
	}

	/**
	 * Test notification returns string
	 */
	public function test_notification_returns_string()
	{
		$result = TemplateHelpers::notification('success', 'Test message');
		$this->assertIsString($result);
		$this->assertNotEmpty($result);
	}

	/**
	 * Test notification contains message
	 */
	public function test_notification_contains_message()
	{
		$message = 'This is a test message';
		$result = TemplateHelpers::notification('success', $message);
		$this->assertStringContainsString($message, $result);
	}

	/**
	 * Test notification contains notice class
	 */
	public function test_notification_contains_notice_class()
	{
		$result = TemplateHelpers::notification('error', 'Test');
		$this->assertStringContainsString('notice', $result);
		$this->assertStringContainsString('notice-error', $result);
	}

	/**
	 * Test notification with dismissible parameter
	 */
	public function test_notification_dismissible()
	{
		$result = TemplateHelpers::notification('success', 'Test', true);
		$this->assertStringContainsString('is-dismissible', $result);

		$result = TemplateHelpers::notification('success', 'Test', false);
		$this->assertStringNotContainsString('is-dismissible', $result);
	}

	/**
	 * Test notification escapes HTML in message
	 */
	public function test_notification_escapes_html()
	{
		$message = '<script>alert("xss")</script>';
		$result = TemplateHelpers::notification('error', $message);

		// Should not contain unescaped script tag
		$this->assertStringNotContainsString('<script>', $result);
		$this->assertStringContainsString('&lt;script&gt;', $result);
	}
}
