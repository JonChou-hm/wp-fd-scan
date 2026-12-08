<?php
/**
 * Plugin bootstrap.
 *
 * @package TagDuck
 */

namespace TagDuck;

use TagDuck\Admin\AttachmentPanel;
use TagDuck\Admin\BulkAction;
use TagDuck\Admin\DependencyNotice;
use TagDuck\Admin\ImportPage;
use TagDuck\Admin\MediaColumn;
use TagDuck\Admin\Notices;
use TagDuck\Admin\PauseNotice;
use TagDuck\Admin\PrivacyPolicy;
use TagDuck\Admin\QueuePage;
use TagDuck\Admin\UploadNudges;
use TagDuck\Admin\SettingsPage;
use TagDuck\Db\Installer;
use TagDuck\Queue\Actions;
use TagDuck\Rest\AccessController;
use TagDuck\Rest\ConnectionController;
use TagDuck\Import\ImportRetention;
use TagDuck\Library\GalleryIndex;
use TagDuck\Rest\ImportController;
use TagDuck\Rest\LibraryController;
use TagDuck\Rest\NudgeController;
use TagDuck\Rest\QueueController;
use TagDuck\Rest\ReviewController;
use TagDuck\Version\ClientStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the components together.
 */
final class Plugin {

	/**
	 * Registers all hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		( new DependencyNotice() )->register();
		// Always: the terms are site content, also without an API key or for people who may not use TagDuck.
		( new Taxonomy() )->register();
		( new Installer() )->register();
		( new Lifecycle() )->register();
		( new QueuePage() )->register();
		( new ImportPage() )->register();
		( new SettingsPage() )->register();
		( new Notices() )->register();
		( new PrivacyPolicy() )->register();
		( new ConnectionController() )->register();
		( new ClientStatus() )->register();
		( new Actions() )->register();
		( new BulkAction() )->register();
		( new MediaColumn() )->register();
		( new AttachmentPanel() )->register();
		( new UploadNudges() )->register();
		( new NudgeController() )->register();
		( new PauseNotice() )->register();
		( new QueueController() )->register();
		( new ReviewController() )->register();
		( new LibraryController() )->register();
		( new ImportController() )->register();
		( new ImportRetention() )->register();
		( new GalleryIndex() )->register();
		( new Access() )->register();
		( new AccessController() )->register();
	}
}
