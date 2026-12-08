<?php
defined('ABSPATH') or die('No script kiddies please!');
/**
 * The core plugin class.
 *
 * Constructs the shared Functions helper plus every enabled subsystem. Instantiated once on 'init' by
 * cronmon_init_plugin() and kept in the $oCRONMONMain global.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 * @author  Magnus V. <magvej@hotmail.com>
 */
class CRONMON_Main
{
	/** @var CRONMON_Functions Shared helper, passed by reference into every other subsystem. */
	protected $oFunctions;

	/** @var CRONMON_Settings Owns the settings option and the Settings screen. Every hook it registers is admin_* or wp_ajax_*. */
	protected $oSettings;

	/** @var CRONMON_Store The bootstrap's instance, reused rather than rebuilt so one object answers for the tables. */
	protected $oStore;

	/** @var CRONMON_Attribution|null Built only in wp-admin; null everywhere else, and every caller must tolerate that. */
	protected $oAttribution;

	/** @var CRONMON_Admin|null The admin screens. Only constructed when is_admin(). */
	protected $oAdmin;

	/**
	 * The write path: validating and executing changes to the cron option.
	 *
	 * Admin-only: Control is only ever reached from a form submission.
	 *
	 * @since 1.1.0
	 *
	 * @var CRONMON_Control
	 */
	protected $oControl;

	/**
	 * Boots every subsystem.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 No longer sets the identity strings, which nothing read.
	 *
	 * @return void
	 */
	public function __construct()
	{
		$this->load_dependencies();
	}

	/**
	 * Requires and instantiates the shared helper and, in wp-admin, the settings screen.
	 *
	 * Order matters: CRONMON_Functions is shared by reference into every other class, so it
	 * loads first.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	private function load_dependencies()
	{
		$this->oFunctions = new CRONMON_Functions();

		// The store is already built by the bootstrap, because the recorder needs it long
		// before 'init'. Reusing that instance rather than making a second one keeps a single
		// object answering for the tables.
		$this->oStore = cronmon_store();

		// This whole class is behind is_admin() since 1.4.0, so "loaded outside is_admin()" is no
		// longer a thing any of it does. The three non-admin readers this comment used to justify -
		// the retention pruner, the Action Scheduler recorder and the alert dispatcher - all reach
		// CRONMON_Settings through the autoloader now, in the request that needs it.
		$this->oSettings = new CRONMON_Settings($this->oFunctions);

		// Behind is_admin(), unlike everything else here: attribution is 500 lines whose only job
		// is reflecting callbacks onto the plugin, theme or core file that owns them, and on the
		// front end nothing ever asks. The Inspector only reaches for it from the Events screen
		// and takes null without complaint; the recorder builds its own, and requires the file
		// itself from maybe_register_brackets(), because a cron request is not an admin request.
		$this->oAttribution = null;

		if(is_admin())
		{
			$this->oAttribution = new CRONMON_Attribution();
		}

		if(is_admin())
		{
			// Admin owns every menu entry, this plugin's Settings screen included, so that
			// "where do these pages come from" has one answer. CRONMON_Settings is constructed
			// above and handed over purely for its render callback.
			$this->oControl = new CRONMON_Control($this->oStore);

			$this->oAdmin = new CRONMON_Admin($this->oStore, cronmon_inspector(), $this->oAttribution, $this->oFunctions, $this->oSettings, cronmon_schedule(), $this->oControl, new CRONMON_Pauser(), cronmon_schedules());
		}
	}

}
