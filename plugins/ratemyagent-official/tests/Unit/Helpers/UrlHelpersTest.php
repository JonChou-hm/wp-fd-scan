<?php

namespace Rma\Tests\Unit\Helpers;

use Rma\Helpers\UrlHelpers;
use Rma\Options\RmaOptions;
use Rma\Tests\TestCase;
use ReflectionClass;

/**
 * Behavior tests for UrlHelpers
 *
 * Focuses on WHY UrlHelpers exists: to provide correct region-based URL routing
 * for both public RateMyAgent sites and API endpoints, ensuring users in different
 * geographic regions connect to the correct domains.
 */
class UrlHelpersTest extends TestCase
{
	/**
	 * Reset RmaOptions singleton between tests
	 *
	 * Why: UrlHelpers depends on RmaOptions which uses singleton pattern.
	 * Tests need a clean state to avoid pollution from previous tests.
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->resetRmaOptionsSingleton();
		RmaOptions::setup_options();
	}

	protected function tearDown(): void
	{
		$this->resetRmaOptionsSingleton();
		parent::tearDown();
	}

	/**
	 * Helper to reset the RmaOptions singleton instance
	 */
	private function resetRmaOptionsSingleton(): void
	{
		$reflection = new ReflectionClass(RmaOptions::class);
		$instance   = $reflection->getProperty('instance');
		$instance->setAccessible(true);
		$instance->setValue(null, null);
	}

	/**
	 * Regional URL Generation - Public Sites (get_rma_url)
	 */

	/**
	 * Test that Australian public site URL is generated for AU region
	 *
	 * Why: Australian users need to be directed to the .com.au domain
	 * for correct profile pages, reviews, and listings specific to Australia.
	 */
	public function test_generates_australian_public_site_url_for_au_region()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_rma_url('agents/john-smith');

		$this->assertEquals('https://www.ratemyagent.com.au/agents/john-smith', $result);
	}

	/**
	 * Test that path is appended correctly to Australian domain
	 *
	 * Why: Profile codes, agency slugs, and resource paths need to be
	 * properly concatenated to create valid RateMyAgent URLs.
	 */
	public function test_appends_path_to_australian_domain()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_rma_url('agency/acme-real-estate');

		$this->assertEquals('https://www.ratemyagent.com.au/agency/acme-real-estate', $result);
	}

	/**
	 * Test that empty path produces base domain URL
	 *
	 * Why: Sometimes we need to link to the RateMyAgent homepage
	 * without a specific resource path.
	 */
	public function test_handles_empty_path_for_australian_domain()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_rma_url('');

		$this->assertEquals('https://www.ratemyagent.com.au/', $result);
	}

	/**
	 * Test that New Zealand public site URL is generated for NZ region
	 *
	 * Why: New Zealand users need to be directed to the .co.nz domain
	 * which serves NZ-specific profiles, reviews, and listings.
	 */
	public function test_generates_new_zealand_public_site_url_for_nz_region()
	{
		RmaOptions::set_region('NZ');

		$result = UrlHelpers::get_rma_url('agents/jane-doe');

		$this->assertEquals('https://www.ratemyagent.co.nz/agents/jane-doe', $result);
	}

	/**
	 * Test that path is appended correctly to New Zealand domain
	 *
	 * Why: NZ profile paths must route to the correct regional domain
	 * to display accurate review and listing information.
	 */
	public function test_appends_path_to_new_zealand_domain()
	{
		RmaOptions::set_region('NZ');

		$result = UrlHelpers::get_rma_url('mortgage-brokers/wellington');

		$this->assertEquals('https://www.ratemyagent.co.nz/mortgage-brokers/wellington', $result);
	}

	/**
	 * Test that empty path produces base New Zealand URL
	 *
	 * Why: Links to NZ homepage must use correct regional domain.
	 */
	public function test_handles_empty_path_for_new_zealand_domain()
	{
		RmaOptions::set_region('NZ');

		$result = UrlHelpers::get_rma_url('');

		$this->assertEquals('https://www.ratemyagent.co.nz/', $result);
	}

	/**
	 * Test that United States public site URL is generated for US region
	 *
	 * Why: US users need to be directed to the .com domain which serves
	 * US-specific real estate professionals and reviews.
	 */
	public function test_generates_united_states_public_site_url_for_us_region()
	{
		RmaOptions::set_region('US');

		$result = UrlHelpers::get_rma_url('realtors/new-york');

		$this->assertEquals('https://www.ratemyagent.com/realtors/new-york', $result);
	}

	/**
	 * Test that path is appended correctly to United States domain
	 *
	 * Why: US profile paths must route to the .com domain for
	 * accurate regional content.
	 */
	public function test_appends_path_to_united_states_domain()
	{
		RmaOptions::set_region('US');

		$result = UrlHelpers::get_rma_url('agencies/california');

		$this->assertEquals('https://www.ratemyagent.com/agencies/california', $result);
	}

	/**
	 * Test that empty path produces base United States URL
	 *
	 * Why: Links to US homepage must use the .com domain.
	 */
	public function test_handles_empty_path_for_united_states_domain()
	{
		RmaOptions::set_region('US');

		$result = UrlHelpers::get_rma_url('');

		$this->assertEquals('https://www.ratemyagent.com/', $result);
	}

	/**
	 * Test that unrecognized region defaults to Australian domain
	 *
	 * Why: If plugin configuration is corrupted or invalid region is set,
	 * we need graceful degradation. Australia is the primary market,
	 * making it the safe default.
	 */
	public function test_defaults_to_australian_domain_for_unrecognized_region()
	{
		RmaOptions::set_region('INVALID');

		$result = UrlHelpers::get_rma_url('agents/fallback-test');

		$this->assertEquals('https://www.ratemyagent.com.au/agents/fallback-test', $result);
	}

	/**
	 * Test that null region defaults to Australian domain
	 *
	 * Why: When plugin isn't configured yet (region is null), we must
	 * provide a working default to prevent complete failure.
	 */
	public function test_defaults_to_australian_domain_for_null_region()
	{
		// Don't set region - it will be null by default

		$result = UrlHelpers::get_rma_url('agents/test');

		$this->assertEquals('https://www.ratemyagent.com.au/agents/test', $result);
	}

	/**
	 * Test that empty string region defaults to Australian domain
	 *
	 * Why: If deserialization or admin UI provides empty string instead
	 * of null, plugin should handle gracefully with safe default.
	 */
	public function test_defaults_to_australian_domain_for_empty_string_region()
	{
		RmaOptions::set_region('');

		$result = UrlHelpers::get_rma_url('agents/test');

		$this->assertEquals('https://www.ratemyagent.com.au/agents/test', $result);
	}

	/**
	 * Regional URL Generation - API Endpoints (get_dev_api_domain)
	 */

	/**
	 * Test that Australian API endpoint is generated for AU region
	 *
	 * Why: API requests for Australian profiles must go to the AU
	 * developers domain to access correct regional data.
	 */
	public function test_generates_australian_api_endpoint_for_au_region()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_dev_api_domain('api/v1/profiles/john-smith');

		$this->assertEquals('https://developers.ratemyagent.com.au/api/v1/profiles/john-smith', $result);
	}

	/**
	 * Test that path is appended correctly to Australian API domain
	 *
	 * Why: API endpoints for reviews, listings, and profiles must
	 * include the correct path structure.
	 */
	public function test_appends_path_to_australian_api_endpoint()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_dev_api_domain('api/v1/reviews');

		$this->assertEquals('https://developers.ratemyagent.com.au/api/v1/reviews', $result);
	}

	/**
	 * Test that null path produces base API domain
	 *
	 * Why: Method signature allows null path. Concatenating null should
	 * produce base domain URL without breaking.
	 */
	public function test_handles_null_path_for_australian_api_endpoint()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_dev_api_domain(null);

		$this->assertEquals('https://developers.ratemyagent.com.au/', $result);
	}

	/**
	 * Test that empty string path produces base API domain
	 *
	 * Why: Empty path should produce same result as null - base domain.
	 */
	public function test_handles_empty_path_for_australian_api_endpoint()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_dev_api_domain('');

		$this->assertEquals('https://developers.ratemyagent.com.au/', $result);
	}

	/**
	 * Test that New Zealand API endpoint is generated for NZ region
	 *
	 * Why: NZ API requests must route to the NZ developers domain
	 * to access region-specific data.
	 */
	public function test_generates_new_zealand_api_endpoint_for_nz_region()
	{
		RmaOptions::set_region('NZ');

		$result = UrlHelpers::get_dev_api_domain('api/v1/agents/wellington');

		$this->assertEquals('https://developers.ratemyagent.co.nz/api/v1/agents/wellington', $result);
	}

	/**
	 * Test that path is appended correctly to New Zealand API domain
	 *
	 * Why: NZ API calls need proper path structure for correct routing.
	 */
	public function test_appends_path_to_new_zealand_api_endpoint()
	{
		RmaOptions::set_region('NZ');

		$result = UrlHelpers::get_dev_api_domain('api/v1/campaigns');

		$this->assertEquals('https://developers.ratemyagent.co.nz/api/v1/campaigns', $result);
	}

	/**
	 * Test that null path works for New Zealand API domain
	 *
	 * Why: Base NZ API domain must be accessible.
	 */
	public function test_handles_null_path_for_new_zealand_api_endpoint()
	{
		RmaOptions::set_region('NZ');

		$result = UrlHelpers::get_dev_api_domain(null);

		$this->assertEquals('https://developers.ratemyagent.co.nz/', $result);
	}

	/**
	 * Test that United States API endpoint is generated for US region
	 *
	 * Why: US API requests must route to the US developers domain.
	 */
	public function test_generates_united_states_api_endpoint_for_us_region()
	{
		RmaOptions::set_region('US');

		$result = UrlHelpers::get_dev_api_domain('api/v1/realtors/new-york');

		$this->assertEquals('https://developers.ratemyagent.com/api/v1/realtors/new-york', $result);
	}

	/**
	 * Test that path is appended correctly to United States API domain
	 *
	 * Why: US API structure must match developer documentation.
	 */
	public function test_appends_path_to_united_states_api_endpoint()
	{
		RmaOptions::set_region('US');

		$result = UrlHelpers::get_dev_api_domain('api/v1/listings');

		$this->assertEquals('https://developers.ratemyagent.com/api/v1/listings', $result);
	}

	/**
	 * Test that null path works for United States API domain
	 *
	 * Why: Base US API domain must be accessible.
	 */
	public function test_handles_null_path_for_united_states_api_endpoint()
	{
		RmaOptions::set_region('US');

		$result = UrlHelpers::get_dev_api_domain(null);

		$this->assertEquals('https://developers.ratemyagent.com/', $result);
	}

	/**
	 * Test that unrecognized region defaults to Australian API endpoint
	 *
	 * Why: Invalid configuration should fail-safe to AU API endpoint.
	 */
	public function test_defaults_to_australian_api_endpoint_for_unrecognized_region()
	{
		RmaOptions::set_region('UNKNOWN');

		$result = UrlHelpers::get_dev_api_domain('api/v1/test');

		$this->assertEquals('https://developers.ratemyagent.com.au/api/v1/test', $result);
	}

	/**
	 * Test that null region defaults to Australian API endpoint
	 *
	 * Why: Unconfigured plugin should have working API endpoint.
	 */
	public function test_defaults_to_australian_api_endpoint_for_null_region()
	{
		// Don't set region

		$result = UrlHelpers::get_dev_api_domain('api/v1/test');

		$this->assertEquals('https://developers.ratemyagent.com.au/api/v1/test', $result);
	}

	/**
	 * Test that empty string region defaults to Australian API endpoint
	 *
	 * Why: Empty region should fail-safe to AU API endpoint.
	 */
	public function test_defaults_to_australian_api_endpoint_for_empty_string_region()
	{
		RmaOptions::set_region('');

		$result = UrlHelpers::get_dev_api_domain('api/v1/test');

		$this->assertEquals('https://developers.ratemyagent.com.au/api/v1/test', $result);
	}

	/**
	 * Integration Configuration URL (get_rma_config_url)
	 */

	/**
	 * Test that configuration URL includes correct path
	 *
	 * Why: Users need to be directed to the WordPress integration
	 * configuration page on RateMyAgent to complete setup.
	 */
	public function test_generates_configuration_url_with_integration_path()
	{
		RmaOptions::set_region('AU');

		$result = UrlHelpers::get_rma_config_url();

		$this->assertEquals(
			'https://www.ratemyagent.com.au/dashboard/integrations/wordpress',
			$result
		);
	}

	/**
	 * Test that configuration URL respects regional routing
	 *
	 * Why: NZ users must be directed to NZ domain for configuration,
	 * not Australian domain, to access their regional account.
	 */
	public function test_configuration_url_respects_regional_routing()
	{
		RmaOptions::set_region('NZ');

		$result = UrlHelpers::get_rma_config_url();

		$this->assertStringStartsWith('https://www.ratemyagent.co.nz/', $result);
		$this->assertStringContainsString('dashboard/integrations/wordpress', $result);
	}

	/**
	 * Test that configuration URL works for US region
	 *
	 * Why: US users must access US domain for configuration.
	 */
	public function test_configuration_url_works_for_us_region()
	{
		RmaOptions::set_region('US');

		$result = UrlHelpers::get_rma_config_url();

		$this->assertEquals(
			'https://www.ratemyagent.com/dashboard/integrations/wordpress',
			$result
		);
	}

	/**
	 * Edge Cases
	 */

	/**
	 * Test that region comparison is case-sensitive
	 *
	 * Why: This documents that 'nz' (lowercase) will NOT match 'NZ'
	 * and will default to Australian domain. Admin UI must ensure
	 * region codes are uppercase.
	 */
	public function test_region_comparison_is_case_sensitive()
	{
		RmaOptions::set_region('nz'); // lowercase

		$result = UrlHelpers::get_rma_url('agents/test');

		// Should default to AU because 'nz' doesn't match 'NZ'
		$this->assertEquals('https://www.ratemyagent.com.au/agents/test', $result);
	}
}
