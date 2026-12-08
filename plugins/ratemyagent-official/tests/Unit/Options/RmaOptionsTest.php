<?php

namespace Rma\Tests\Unit\Options;

use Rma\Helpers\ValidationConstants;
use Rma\Options\Dtos\Options;
use Rma\Options\RmaOptions;
use Rma\Tests\TestCase;
use ReflectionClass;

/**
 * Behavior tests for RmaOptions
 *
 * Focuses on WHY RmaOptions exists: to provide a reliable, cached interface
 * for managing WordPress plugin configuration, ensuring state consistency
 * between in-memory cache and database storage throughout the plugin lifecycle.
 */
class RmaOptionsTest extends TestCase
{
	/**
	 * Reset RmaOptions singleton and WordPress options before each test
	 *
	 * Why: Singleton pattern means state persists between tests. Each test
	 * needs clean state to prevent pollution and ensure reliable assertions.
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->resetRmaOptionsSingleton();
		$this->clearWordPressOptions();
	}

	protected function tearDown(): void
	{
		$this->resetRmaOptionsSingleton();
		$this->clearWordPressOptions();
		parent::tearDown();
	}

	/**
	 * Reset the RmaOptions singleton instance via Reflection
	 */
	private function resetRmaOptionsSingleton(): void
	{
		$reflection = new ReflectionClass(RmaOptions::class);
		$instance   = $reflection->getProperty('instance');
		$instance->setAccessible(true);
		$instance->setValue(null, null);
	}

	/**
	 * Clear the global WordPress options storage
	 */
	private function clearWordPressOptions(): void
	{
		global $_test_options;
		$_test_options = [];
	}

	/**
	 * Plugin Initialization
	 */

	/**
	 * Test that setup creates default options in WordPress database
	 *
	 * Why: During plugin activation, we must initialize the WordPress
	 * option with sensible defaults so the plugin works immediately.
	 */
	public function test_creates_default_options_in_wordpress_database()
	{
		RmaOptions::setup_options();

		global $_test_options;
		$this->assertArrayHasKey('rma-plugin-settings', $_test_options);
		$this->assertNotEmpty($_test_options['rma-plugin-settings']);

		// Verify it's valid JSON
		$decoded = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertIsArray($decoded);
	}

	/**
	 * Test that setup doesn't overwrite existing options
	 *
	 * Why: If plugin is deactivated and reactivated, or setup_options
	 * is called multiple times, we must preserve user configuration.
	 */
	public function test_avoids_overwriting_existing_options_on_repeated_initialization()
	{
		// Setup initial options with custom region
		RmaOptions::setup_options();
		RmaOptions::set_region('NZ');

		// Call setup again (simulating re-activation)
		RmaOptions::setup_options();

		// Reset singleton to force fresh load from database
		$this->resetRmaOptionsSingleton();

		// Verify custom region is still there
		$this->assertEquals('NZ', RmaOptions::get_options()->region);
	}

	/**
	 * Configuration State Detection
	 */

	/**
	 * Test that plugin is identified as unconfigured when region is not set
	 *
	 * Why: The setup wizard needs to know if user has completed initial
	 * configuration. Region is the key indicator since it's required for
	 * API routing.
	 */
	public function test_identifies_unconfigured_plugin_when_region_is_null()
	{
		RmaOptions::setup_options();

		$this->assertFalse(RmaOptions::is_setup());
	}

	/**
	 * Test that plugin is identified as configured when region exists
	 *
	 * Why: Once region is set, plugin can function. This allows the UI
	 * to skip the setup wizard and show normal functionality.
	 */
	public function test_identifies_configured_plugin_when_region_is_set()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('AU');

		$this->assertTrue(RmaOptions::is_setup());
	}

	/**
	 * Test that is_setup handles missing WordPress option gracefully
	 *
	 * Why: If options are deleted manually or database is corrupted,
	 * plugin shouldn't crash when checking setup status.
	 */
	public function test_is_setup_returns_false_when_options_missing()
	{
		// Don't call setup_options - option doesn't exist

		$this->assertFalse(RmaOptions::is_setup());
	}

	/**
	 * Options Retrieval and Singleton Behavior
	 */

	/**
	 * Test that options are loaded from database on first access
	 *
	 * Why: Singleton pattern - first call must fetch from WordPress
	 * database to populate the cache.
	 */
	public function test_loads_options_from_database_on_first_access()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('US');

		// Reset singleton to force database load
		$this->resetRmaOptionsSingleton();

		$options = RmaOptions::get_options();

		$this->assertInstanceOf(Options::class, $options);
		$this->assertEquals('US', $options->region);
	}

	/**
	 * Test that cached instance is returned on subsequent access
	 *
	 * Why: Singleton pattern - after first load, must return same
	 * instance to avoid redundant database queries.
	 */
	public function test_returns_cached_instance_on_subsequent_access()
	{
		RmaOptions::setup_options();

		$firstCall  = RmaOptions::get_options();
		$secondCall = RmaOptions::get_options();

		$this->assertSame($firstCall, $secondCall);
	}

	/**
	 * Test that valid JSON is deserialized into Options DTO
	 *
	 * Why: WordPress stores options as JSON strings. Deserialization
	 * must correctly reconstruct the typed Options object.
	 */
	public function test_deserializes_valid_json_into_options_dto()
	{
		RmaOptions::setup_options();

		$options = RmaOptions::get_options();

		$this->assertInstanceOf(Options::class, $options);
		$this->assertObjectHasProperty('profile', $options);
		$this->assertObjectHasProperty('client', $options);
		$this->assertObjectHasProperty('region', $options);
		$this->assertObjectHasProperty('cache_duration', $options);
		$this->assertObjectHasProperty('rating_limit', $options);
		$this->assertObjectHasProperty('review_theme', $options);
		$this->assertObjectHasProperty('setup_complete', $options);
	}

	/**
	 * Test that missing WordPress option is handled gracefully
	 *
	 * Why: If admin manually deletes the option or database is empty,
	 * plugin must construct valid defaults instead of crashing.
	 */
	public function test_handles_missing_wordpress_option_gracefully()
	{
		// Don't call setup_options - option doesn't exist

		$options = RmaOptions::get_options();

		$this->assertInstanceOf(Options::class, $options);
		$this->assertNull($options->region);
		$this->assertEquals(ValidationConstants::DEFAULT_CACHE_DURATION, $options->cache_duration);
	}

	/**
	 * Test that corrupted JSON is handled gracefully
	 *
	 * Why: Manual database edits or corruption could create invalid JSON.
	 * Plugin must recover with defaults instead of throwing errors.
	 */
	public function test_handles_corrupted_json_gracefully()
	{
		// Manually corrupt the option
		global $_test_options;
		$_test_options['rma-plugin-settings'] = '{invalid json syntax';

		$options = RmaOptions::get_options();

		$this->assertInstanceOf(Options::class, $options);
		$this->assertNull($options->region);
	}

	/**
	 * Test that partial JSON with missing keys uses defaults
	 *
	 * Why: After plugin upgrades, old JSON might lack new properties.
	 * Missing keys must default gracefully to prevent errors.
	 */
	public function test_handles_partial_json_with_missing_keys()
	{
		// Store incomplete JSON
		global $_test_options;
		$_test_options['rma-plugin-settings'] = json_encode([
			'region' => 'AU',
			// profile, client, etc. are missing
		]);

		$options = RmaOptions::get_options();

		$this->assertEquals('AU', $options->region);
		$this->assertNotNull($options->profile);
		$this->assertNotNull($options->client);
		$this->assertEquals(ValidationConstants::DEFAULT_CACHE_DURATION, $options->cache_duration);
	}

	/**
	 * Client Credentials Management
	 */

	/**
	 * Test that client credentials are updated and persisted
	 *
	 * Why: During setup, admin enters API credentials. These must be
	 * saved to database and cached for API authentication.
	 */
	public function test_updates_client_credentials_and_persists_to_database()
	{
		RmaOptions::setup_options();

		RmaOptions::set_client_options('client-id-123', 'client-secret-456');

		// Verify cached instance updated
		$this->assertEquals('client-id-123', RmaOptions::get_options()->client->id);
		$this->assertEquals('client-secret-456', RmaOptions::get_options()->client->secret);

		// Verify database updated
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertEquals('client-id-123', $stored['client']['id']);
		$this->assertEquals('client-secret-456', $stored['client']['secret']);
	}

	/**
	 * Test that updating client credentials preserves other options
	 *
	 * Why: Setter must only update client credentials, not accidentally
	 * reset region, cache settings, or other unrelated configuration.
	 */
	public function test_updating_client_credentials_preserves_existing_options()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('NZ');
		RmaOptions::set_cache_duration(7200);

		RmaOptions::set_client_options('new-id', 'new-secret');

		// Verify other options unchanged
		$this->assertEquals('NZ', RmaOptions::get_options()->region);
		$this->assertEquals(7200, RmaOptions::get_options()->cache_duration);
	}

	/**
	 * Profile Configuration Management
	 */

	/**
	 * Test that profile configuration is updated and persisted
	 *
	 * Why: Profile type and code determine API endpoints and URL generation.
	 * Changes must be immediately persisted for correct operation.
	 */
	public function test_updates_profile_configuration_and_persists_to_database()
	{
		RmaOptions::setup_options();

		RmaOptions::set_profile_options('agency', 'acme-real-estate');

		// Verify cached instance updated
		$this->assertEquals('agency', RmaOptions::get_options()->profile->type);
		$this->assertEquals('acme-real-estate', RmaOptions::get_options()->profile->code);

		// Verify database updated
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertEquals('agency', $stored['profile']['type']);
		$this->assertEquals('acme-real-estate', $stored['profile']['code']);
	}

	/**
	 * Test that updating profile preserves other options
	 *
	 * Why: Profile update must be surgical - only changing profile data.
	 */
	public function test_updating_profile_preserves_existing_options()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('AU');
		RmaOptions::set_client_options('id-123', 'secret-456');

		RmaOptions::set_profile_options('agent', 'john-smith');

		// Verify other options unchanged
		$this->assertEquals('AU', RmaOptions::get_options()->region);
		$this->assertEquals('id-123', RmaOptions::get_options()->client->id);
	}

	/**
	 * Regional Configuration Management
	 */

	/**
	 * Test that region is updated and persisted
	 *
	 * Why: Region determines API domain and URL generation. Changes
	 * must be immediately saved for correct routing.
	 */
	public function test_updates_region_and_persists_to_database()
	{
		RmaOptions::setup_options();

		RmaOptions::set_region('US');

		// Verify cached instance updated
		$this->assertEquals('US', RmaOptions::get_options()->region);

		// Verify database updated
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertEquals('US', $stored['region']);
	}

	/**
	 * Test that updating region preserves other options
	 *
	 * Why: Regional change shouldn't affect credentials, cache, or theme.
	 */
	public function test_updating_region_preserves_existing_options()
	{
		RmaOptions::setup_options();
		RmaOptions::set_cache_duration(3600);
		RmaOptions::set_rating_limit(4);

		RmaOptions::set_region('NZ');

		// Verify other options unchanged
		$this->assertEquals(3600, RmaOptions::get_options()->cache_duration);
		$this->assertEquals(4, RmaOptions::get_options()->rating_limit);
	}

	/**
	 * Rating Filter Management
	 */

	/**
	 * Test that rating limit is updated and persisted
	 *
	 * Why: Rating filter determines which reviews are displayed.
	 * Changes must save immediately for correct filtering.
	 */
	public function test_updates_rating_limit_and_persists_to_database()
	{
		RmaOptions::setup_options();

		RmaOptions::set_rating_limit(4);

		// Verify cached instance updated
		$this->assertEquals(4, RmaOptions::get_options()->rating_limit);

		// Verify database updated
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertEquals(4, $stored['rating_limit']);
	}

	/**
	 * Test that updating rating limit preserves other options
	 *
	 * Why: Filter change is independent of other configuration.
	 */
	public function test_updating_rating_limit_preserves_existing_options()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('AU');

		RmaOptions::set_rating_limit(5);

		// Verify other options unchanged
		$this->assertEquals('AU', RmaOptions::get_options()->region);
	}

	/**
	 * Cache Configuration Management
	 */

	/**
	 * Test that cache duration is updated and persisted
	 *
	 * Why: Cache duration affects API call frequency. Changes must
	 * save immediately for performance tuning.
	 */
	public function test_updates_cache_duration_and_persists_to_database()
	{
		RmaOptions::setup_options();

		RmaOptions::set_cache_duration(1800);

		// Verify cached instance updated
		$this->assertEquals(1800, RmaOptions::get_options()->cache_duration);

		// Verify database updated
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertEquals(1800, $stored['cache_duration']);
	}

	/**
	 * Test that updating cache duration preserves other options
	 *
	 * Why: Cache tuning is independent of credentials and profile.
	 */
	public function test_updating_cache_duration_preserves_existing_options()
	{
		RmaOptions::setup_options();
		RmaOptions::set_profile_options('agent', 'test-agent');

		RmaOptions::set_cache_duration(7200);

		// Verify other options unchanged
		$this->assertEquals('test-agent', RmaOptions::get_options()->profile->code);
	}

	/**
	 * Theme Customization Management
	 */

	/**
	 * Test that theme colors are updated and persisted
	 *
	 * Why: Theme customization affects visual appearance. Changes
	 * must save immediately for frontend consistency.
	 */
	public function test_updates_theme_colors_and_persists_to_database()
	{
		RmaOptions::setup_options();

		$theme = [
			'star' => '#FF5722',
			'text_primary' => '#212121',
			'text_secondary' => '#757575',
			'bg' => '#F5F5F5',
			'pagination' => '#2196F3',
		];

		RmaOptions::set_review_theme($theme);

		// Verify cached instance updated
		$this->assertEquals('#FF5722', RmaOptions::get_options()->review_theme->star);
		$this->assertEquals('#212121', RmaOptions::get_options()->review_theme->text_primary);

		// Verify database updated
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertEquals('#FF5722', $stored['review_theme']['star']);
	}

	/**
	 * Test that updating theme preserves other options
	 *
	 * Why: Visual customization is independent of API configuration.
	 */
	public function test_updating_theme_preserves_existing_options()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('NZ');

		RmaOptions::set_review_theme(['star' => '#CUSTOM']);

		// Verify other options unchanged
		$this->assertEquals('NZ', RmaOptions::get_options()->region);
	}

	/**
	 * Setup Workflow Management
	 */

	/**
	 * Test that setup completion flag is updated and persisted
	 *
	 * Why: Setup wizard needs to track completion state to avoid
	 * showing wizard after initial configuration.
	 */
	public function test_updates_setup_complete_flag_and_persists_to_database()
	{
		RmaOptions::setup_options();

		RmaOptions::set_setup_complete(true);

		// Verify cached instance updated
		$this->assertTrue(RmaOptions::get_options()->setup_complete);

		// Verify database updated
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertTrue($stored['setup_complete']);
	}

	/**
	 * Test that setup flag can be set to false
	 *
	 * Why: Admin might want to reset wizard state for reconfiguration.
	 */
	public function test_can_mark_setup_as_incomplete()
	{
		RmaOptions::setup_options();
		RmaOptions::set_setup_complete(true);

		RmaOptions::set_setup_complete(false);

		$this->assertFalse(RmaOptions::get_options()->setup_complete);
	}

	/**
	 * Test that updating setup flag preserves other options
	 *
	 * Why: Setup state is metadata that shouldn't affect configuration.
	 */
	public function test_updating_setup_flag_preserves_existing_options()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('US');

		RmaOptions::set_setup_complete(true);

		// Verify other options unchanged
		$this->assertEquals('US', RmaOptions::get_options()->region);
	}

	/**
	 * Options Reset
	 */

	/**
	 * Test that reset restores all options to defaults
	 *
	 * Why: Admin needs ability to clear all configuration and start
	 * fresh, especially during troubleshooting.
	 */
	public function test_reset_restores_all_options_to_defaults()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('NZ');
		RmaOptions::set_rating_limit(5);
		RmaOptions::set_cache_duration(1800);

		RmaOptions::reset();

		$options = RmaOptions::get_options();
		$this->assertNull($options->region);
		$this->assertEquals(ValidationConstants::DEFAULT_RATING_LIMIT, $options->rating_limit);
		$this->assertEquals(ValidationConstants::DEFAULT_CACHE_DURATION, $options->cache_duration);
	}

	/**
	 * Test that reset persists defaults to database
	 *
	 * Why: Reset must save to database so defaults persist across requests.
	 */
	public function test_reset_persists_defaults_to_database()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('AU');

		RmaOptions::reset();

		// Verify database has defaults
		global $_test_options;
		$stored = json_decode($_test_options['rma-plugin-settings'], true);
		$this->assertNull($stored['region']);
	}

	/**
	 * Test that reset clears singleton instance
	 *
	 * Why: Reset creates new Options object - singleton must reference
	 * the new instance, not stale cached data.
	 */
	public function test_reset_updates_singleton_instance()
	{
		RmaOptions::setup_options();
		$beforeReset = RmaOptions::get_options();
		RmaOptions::set_region('US');

		RmaOptions::reset();
		$afterReset = RmaOptions::get_options();

		// After reset, singleton should be a new instance
		$this->assertNotSame($beforeReset, $afterReset);
		$this->assertNull($afterReset->region);
	}

	/**
	 * Test that plugin can be reconfigured after reset
	 *
	 * Why: Reset workflow - admin resets, then goes through setup again.
	 * Must support full reconfiguration.
	 */
	public function test_allows_reconfiguration_after_reset()
	{
		RmaOptions::setup_options();
		RmaOptions::set_region('AU');
		RmaOptions::reset();

		RmaOptions::set_region('NZ');
		RmaOptions::set_profile_options('agency', 'test-agency');

		$this->assertEquals('NZ', RmaOptions::get_options()->region);
		$this->assertEquals('test-agency', RmaOptions::get_options()->profile->code);
	}

	/**
	 * Singleton Cache Coherency
	 */

	/**
	 * Test that update maintains singleton cache coherency
	 *
	 * Why: After any setter, singleton must reflect the change.
	 * Stale cache would cause inconsistent behavior within same request.
	 */
	public function test_update_maintains_singleton_cache_coherency()
	{
		RmaOptions::setup_options();
		$initialInstance = RmaOptions::get_options();

		RmaOptions::set_region('US');

		$updatedInstance = RmaOptions::get_options();

		// Should be same object reference (cache updated in place)
		$this->assertSame($initialInstance, $updatedInstance);
		$this->assertEquals('US', $updatedInstance->region);
	}
}
