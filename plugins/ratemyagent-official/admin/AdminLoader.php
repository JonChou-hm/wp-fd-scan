<?php

namespace Rma\Admin;

defined( 'ABSPATH' ) || exit;

use Rma\Admin\Settings\SettingsLoader;
use Rma\Admin\SetupWizard\SetupWizardPage;

class AdminLoader {
	public function __construct() {
		new SettingsLoader();
		new SetupWizardPage();
	}
}
