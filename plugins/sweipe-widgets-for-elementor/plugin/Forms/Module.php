<?php
/**
 * Forms Module
 *
 * Main orchestrator for the Sweipe Forms system.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms;

use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;
use MobiusStudio\SweipeWidgets\Forms\Fields\TextField;
use MobiusStudio\SweipeWidgets\Forms\Fields\EmailField;
use MobiusStudio\SweipeWidgets\Forms\Fields\TextareaField;
use MobiusStudio\SweipeWidgets\Forms\Fields\UrlField;
use MobiusStudio\SweipeWidgets\Forms\Fields\TelField;
use MobiusStudio\SweipeWidgets\Forms\Fields\PasswordField;
use MobiusStudio\SweipeWidgets\Forms\Fields\SelectField;
use MobiusStudio\SweipeWidgets\Forms\Fields\RadioField;
use MobiusStudio\SweipeWidgets\Forms\Fields\CheckboxField;
use MobiusStudio\SweipeWidgets\Forms\Fields\NumberField;
use MobiusStudio\SweipeWidgets\Forms\Fields\DateField;
use MobiusStudio\SweipeWidgets\Forms\Fields\TimeField;
use MobiusStudio\SweipeWidgets\Forms\Fields\UploadField;
use MobiusStudio\SweipeWidgets\Forms\Fields\HiddenField;
use MobiusStudio\SweipeWidgets\Forms\Fields\HtmlField;
use MobiusStudio\SweipeWidgets\Forms\Fields\AcceptanceField;
use MobiusStudio\SweipeWidgets\Forms\Fields\StepField;
use MobiusStudio\SweipeWidgets\Forms\Actions\EmailAction;
use MobiusStudio\SweipeWidgets\Forms\Actions\RedirectAction;
use MobiusStudio\SweipeWidgets\Forms\Actions\WebhookAction;
use MobiusStudio\SweipeWidgets\Forms\Submissions\SubmissionsManager;
use MobiusStudio\SweipeWidgets\Forms\Submissions\Admin\AdminPage;

/**
 * Class Module
 *
 * Orchestrates the form system initialization.
 */
class Module {

	/**
	 * Registered field instances.
	 *
	 * @var array<string, \MobiusStudio\SweipeWidgets\Forms\Fields\AbstractField>
	 */
	private array $fields = array();

	/**
	 * Registered action instances.
	 *
	 * @var array<string, \MobiusStudio\SweipeWidgets\Forms\Actions\AbstractAction>
	 */
	private array $actions = array();

	/**
	 * AJAX handler instance.
	 *
	 * @var AjaxHandler
	 */
	private AjaxHandler $ajax_handler;

	/**
	 * Submissions manager instance.
	 *
	 * @var SubmissionsManager
	 */
	private SubmissionsManager $submissions_manager;

	/**
	 * Admin page instance.
	 *
	 * @var AdminPage
	 */
	private AdminPage $admin_page;

	/**
	 * Singleton instance.
	 *
	 * @var Module|null
	 */
	private static ?Module $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Module
	 */
	public static function instance(): Module {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->register_fields();
		$this->register_actions();
		$this->init_ajax_handler();
		$this->init_submissions_manager();
		$this->init_admin_page();
	}

	/**
	 * Register all field types.
	 *
	 * @return void
	 */
	private function register_fields(): void {
		$field_classes = array(
			TextField::class,
			EmailField::class,
			TextareaField::class,
			UrlField::class,
			TelField::class,
			PasswordField::class,
			SelectField::class,
			RadioField::class,
			CheckboxField::class,
			NumberField::class,
			DateField::class,
			TimeField::class,
			UploadField::class,
			HiddenField::class,
			HtmlField::class,
			AcceptanceField::class,
			StepField::class,
		);

		foreach ( $field_classes as $class ) {
			if ( class_exists( $class ) ) {
				$field                              = new $class();
				$this->fields[ $field->get_type() ] = $field;
			}
		}

		/**
		 * Fires after core fields are registered.
		 *
		 * @param Module $module The module instance.
		 */
		do_action( 'sweipe_forms/fields/registered', $this );
	}

	/**
	 * Register all form actions.
	 *
	 * @return void
	 */
	private function register_actions(): void {
		$action_classes = array(
			EmailAction::class,
			RedirectAction::class,
			WebhookAction::class,
		);

		foreach ( $action_classes as $class ) {
			if ( class_exists( $class ) ) {
				$action                               = new $class();
				$this->actions[ $action->get_name() ] = $action;
			}
		}

		/**
		 * Fires after core actions are registered.
		 *
		 * @param Module $module The module instance.
		 */
		do_action( 'sweipe_forms/actions/registered', $this );
	}

	/**
	 * Initialize AJAX handler.
	 *
	 * @return void
	 */
	private function init_ajax_handler(): void {
		$this->ajax_handler = new AjaxHandler( $this );
	}

	/**
	 * Initialize submissions manager.
	 *
	 * @return void
	 */
	private function init_submissions_manager(): void {
		$this->submissions_manager = new SubmissionsManager();
		$this->submissions_manager->init();
	}

	/**
	 * Initialize admin page.
	 *
	 * @return void
	 */
	private function init_admin_page(): void {
		$this->admin_page = new AdminPage( $this->submissions_manager );
		$this->admin_page->init();
	}

	/**
	 * Get registered fields.
	 *
	 * @return array<string, \MobiusStudio\SweipeWidgets\Forms\Fields\AbstractField>
	 */
	public function get_fields(): array {
		return $this->fields;
	}

	/**
	 * Get a specific field by type.
	 *
	 * @param string $type Field type.
	 * @return \MobiusStudio\SweipeWidgets\Forms\Fields\AbstractField|null
	 */
	public function get_field( string $type ) {
		return $this->fields[ $type ] ?? null;
	}

	/**
	 * Get registered actions.
	 *
	 * @return array<string, \MobiusStudio\SweipeWidgets\Forms\Actions\AbstractAction>
	 */
	public function get_actions(): array {
		return $this->actions;
	}

	/**
	 * Get a specific action by name.
	 *
	 * @param string $name Action name.
	 * @return \MobiusStudio\SweipeWidgets\Forms\Actions\AbstractAction|null
	 */
	public function get_action( string $name ) {
		return $this->actions[ $name ] ?? null;
	}

	/**
	 * Get field types for Elementor select control.
	 *
	 * @return array<string, string>
	 */
	public function get_field_types(): array {
		$types = array();

		foreach ( $this->fields as $type => $field ) {
			$types[ $type ] = $field->get_name();
		}

		/**
		 * Filter the available field types.
		 *
		 * @param array<string, string> $types Field types.
		 */
		return apply_filters( 'sweipe_forms/field_types', $types );
	}

	/**
	 * Get action options for Elementor select control.
	 *
	 * @return array<string, string>
	 */
	public function get_action_options(): array {
		$options = array();

		foreach ( $this->actions as $name => $action ) {
			$options[ $name ] = $action->get_label();
		}

		/**
		 * Filter the available action options.
		 *
		 * @param array<string, string> $options Action options.
		 */
		return apply_filters( 'sweipe_forms/action_options', $options );
	}

	/**
	 * Get submissions manager.
	 *
	 * @return SubmissionsManager
	 */
	public function get_submissions_manager(): SubmissionsManager {
		return $this->submissions_manager;
	}

	/**
	 * Get AJAX handler.
	 *
	 * @return AjaxHandler
	 */
	public function get_ajax_handler(): AjaxHandler {
		return $this->ajax_handler;
	}
}
