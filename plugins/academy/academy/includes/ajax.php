<?php
namespace Academy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Ajax\Course;
use Academy\Ajax\Lesson;
use Academy\Ajax\Tools;
use Academy\Ajax\Instructor;
use Academy\Ajax\Registration;
use Academy\Ajax\Student;
use Academy\Ajax\Miscellaneous;
use Academy\Ajax\Settings;
use Academy\Ajax\PluginDownloader;
use Academy\Ajax\AttachmentDownload;
use Academy\Ajax\ScreenOptions;
use Academy\Ajax\UsageSharing;
use Academy\Lesson\LessonMigration\Ajax as MigrationAjax;

class Ajax {
	public static function init() {
		$self = new self();
		$self->dispatch_hooks();
	}
	public function dispatch_hooks() {
		( new Course() )->dispatch_actions();
		( new Lesson() )->dispatch_actions();
		( new Tools() )->dispatch_actions();
		( new Instructor() )->dispatch_actions();
		( new Registration() )->dispatch_actions();
		( new Student() )->dispatch_actions();
		( new Miscellaneous() )->dispatch_actions();
		( new Settings() )->dispatch_actions();
		( new MigrationAjax() )->dispatch_actions();
		( new PluginDownloader() )->dispatch_actions();
		( new AttachmentDownload() )->dispatch_actions();
		( new ScreenOptions() )->dispatch_actions();
		( new UsageSharing() )->dispatch_actions();
	}
}
