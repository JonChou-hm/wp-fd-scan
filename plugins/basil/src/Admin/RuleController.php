<?php
/**
 * Cache-rule administration controller.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Admin;

use BasilCache\Rules\Rule;
use BasilCache\Rules\RuleRepository;
use BasilCache\Rules\RuleRepositoryException;
use BasilCache\Rules\RuleValidationException;
use Throwable;

/**
 * Registers the Rules screen and processes protected, field-by-field actions.
 */
final class RuleController {

	private const MENU_SLUG         = 'basil-rules';
	private const VIEW_NONCE        = 'basil_cache_rule_view';
	private const VIEW_NONCE_NAME   = 'basil_cache_view_nonce';
	private const ACTION_NONCE      = 'basil_cache_rules';
	private const ACTION_NONCE_NAME = 'basil_cache_rule_nonce';

	/**
	 * Create the rule administration controller.
	 *
	 * @param RuleRepository $rules Canonical rule persistence.
	 * @param RuleView       $view  Escaped server-rendered views.
	 */
	public function __construct(
		private readonly RuleRepository $rules,
		private readonly RuleView $view
	) {
	}

	/**
	 * Register menu and local asset hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the Rules submenu under Basil.
	 */
	public function register_menu(): void {
		add_submenu_page(
			'basil',
			__( 'Basil Cache Rules', 'basil' ),
			__( 'Rules', 'basil' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Load the local vanilla-JavaScript enhancement only on the Rules screen.
	 *
	 * @param string $hook_suffix Current administration hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if (
			'basil_page_' . self::MENU_SLUG !== $hook_suffix
			|| ! defined( 'BASIL_CACHE_FILE' )
			|| ! defined( 'BASIL_CACHE_VERSION' )
		) {
			return;
		}

		wp_enqueue_script(
			'basil_cache_rule_builder',
			plugins_url( 'assets/admin/rule-builder.js', BASIL_CACHE_FILE ),
			array(),
			BASIL_CACHE_VERSION,
			true
		);
		wp_localize_script(
			'basil_cache_rule_builder',
			'basil_cache_rule_builder_i18n',
			array(
				'group'        => __( 'Condition group', 'basil' ),
				'condition'    => __( 'Condition', 'basil' ),
				'all'          => __( 'All conditions (AND)', 'basil' ),
				'any'          => __( 'Any condition (OR)', 'basil' ),
				'addCondition' => __( 'Add condition', 'basil' ),
				'addGroup'     => __( 'Add group', 'basil' ),
				'remove'       => __( 'Remove', 'basil' ),
				'type'         => __( 'Condition type', 'basil' ),
				'site'         => __( 'Entire eligible site', 'basil' ),
				'content'      => __( 'Exact content ID', 'basil' ),
				'postType'     => __( 'Public post type', 'basil' ),
				'category'     => __( 'Category ID and descendants', 'basil' ),
				'path'         => __( 'URL path glob', 'basil' ),
				'value'        => __( 'Condition value', 'basil' ),
				'invalidJson'  => __( 'Fix invalid JSON before using the builder.', 'basil' ),
				'invalidTree'  => __( 'The visual builder cannot edit this tree node.', 'basil' ),
			)
		);
	}

	/**
	 * Render the Rules screen and process one protected request.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Basil rules.', 'basil' ) );
		}

		print '<div class="wrap"><h1>' . esc_html__( 'Basil Cache Rules', 'basil' ) . '</h1>';
		if ( is_multisite() ) {
			$this->view->render_error(
				__( 'Basil version 1 does not manage cache rules on multisite.', 'basil' )
			);
			print '</div>';

			return;
		}

		$outcome = $this->maybe_process();
		if ( null !== $outcome['result'] ) {
			$this->view->render_result( $outcome['result'] );
		}
		if ( null !== $outcome['error'] ) {
			$this->view->render_error( $outcome['error'] );
		}

		try {
			$rules = $this->rules->all();
		} catch ( Throwable ) {
			$rules = array();
			if ( null === $outcome['error'] ) {
				$this->view->render_error(
					__( 'Stored rules are invalid. Basil will continue to bypass cache.', 'basil' )
				);
			}
		}

		$page_url = $this->page_url();
		$this->view->render_intro( $page_url );
		$form = $outcome['form'] ?? $this->requested_form( $rules );
		if ( $form instanceof RuleFormData ) {
			$this->view->render_form( $form, $page_url );
		} else {
			$this->view->render_list( $rules, $page_url );
		}
		print '</div>';
	}

	/**
	 * Process one state-changing request after capability and nonce checks.
	 *
	 * @return array{result: string|null, error: string|null, form: RuleFormData|null}
	 */
	private function maybe_process(): array {
		$outcome = array(
			'result' => null,
			'error'  => null,
			'form'   => null,
		);
		if ( 'POST' !== $this->request_method() ) {
			return $outcome;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			$outcome['error'] = __( 'You are not allowed to change Basil rules.', 'basil' );

			return $outcome;
		}

		if ( is_multisite() ) {
			$outcome['error'] = __( 'Basil cannot change cache rules on multisite.', 'basil' );

			return $outcome;
		}

		check_admin_referer( self::ACTION_NONCE, self::ACTION_NONCE_NAME );
		$action = $this->posted_key( 'basil_cache_rule_action', 16 );
		if ( 'save' === $action ) {
			return $this->save();
		}

		if ( in_array( $action, array( 'enable', 'disable', 'delete' ), true ) ) {
			return $this->mutate( $action );
		}

		$outcome['error'] = __( 'The requested rule action is not supported.', 'basil' );

		return $outcome;
	}

	/**
	 * Create or update one rule from individually read fields.
	 *
	 * @return array{result: string|null, error: string|null, form: RuleFormData|null}
	 */
	private function save(): array {
		$form = $this->posted_form();
		try {
			if ( '' === $form->id ) {
				$this->rules->create( $form->attributes() );

				return $this->outcome( 'created' );
			}

			$this->rules->update( $form->id, $form->attributes() );

			return $this->outcome( 'updated' );
		} catch ( RuleValidationException $exception ) {
			return $this->outcome(
				null,
				sprintf(
					/* translators: %s: invalid rule field path. */
					__( 'Rule validation failed at %s. Review the retained fields.', 'basil' ),
					$exception->path()
				),
				$form
			);
		} catch ( RuleRepositoryException ) {
			return $this->outcome(
				null,
				__( 'The rule could not be saved. Confirm stored rule health and retry.', 'basil' ),
				$form
			);
		} catch ( Throwable ) {
			return $this->outcome(
				null,
				__( 'The rule could not be saved safely.', 'basil' ),
				$form
			);
		}
	}

	/**
	 * Enable, disable, or delete one exact stored rule.
	 *
	 * @param string $action Allowlisted action.
	 * @return array{result: string|null, error: string|null, form: RuleFormData|null}
	 */
	private function mutate( string $action ): array {
		$rule_id = $this->posted_text( 'basil_cache_rule_id', 64 );
		if ( 1 !== preg_match( '/\A[0-9a-f-]{36}\z/D', $rule_id ) ) {
			return $this->outcome( null, __( 'Select a valid stored rule.', 'basil' ) );
		}

		try {
			if ( 'delete' === $action ) {
				$this->rules->delete( $rule_id );

				return $this->outcome( 'deleted' );
			}

			$enabled = 'enable' === $action;
			$this->rules->set_enabled( $rule_id, $enabled );

			return $this->outcome( $enabled ? 'enabled' : 'disabled' );
		} catch ( Throwable ) {
			return $this->outcome(
				null,
				__( 'The selected rule could not be changed safely.', 'basil' )
			);
		}
	}

	/**
	 * Read the create/edit view after validating its dedicated nonce.
	 *
	 * @param array $rules Canonical stored rules.
	 * @phpstan-param list<Rule> $rules
	 */
	private function requested_form( array $rules ): ?RuleFormData {
		$view = $this->query_key( 'basil_cache_view', 16 );
		if ( 'create' === $view ) {
			return RuleFormData::defaults();
		}

		if ( 'edit' !== $view ) {
			return null;
		}

		$rule_id = $this->query_text( 'basil_cache_rule_id', 64 );
		foreach ( $rules as $rule ) {
			if ( $rule_id === $rule->id ) {
				return RuleFormData::from_rule( $rule );
			}
		}

		return null;
	}

	/**
	 * Read and sanitize the exact supported form fields after nonce validation.
	 */
	private function posted_form(): RuleFormData {
		return new RuleFormData(
			$this->posted_text( 'basil_cache_rule_id', 64 ),
			$this->posted_text( 'basil_cache_rule_name', 1024 ),
			$this->posted_checkbox( 'basil_cache_rule_enabled' ),
			$this->posted_text( 'basil_cache_rule_priority', 32 ),
			$this->posted_key( 'basil_cache_rule_cache_action', 16 ),
			$this->posted_key( 'basil_cache_rule_profile', 16 ),
			$this->posted_text( 'basil_cache_rule_server_ttl', 32 ),
			$this->posted_text( 'basil_cache_rule_browser_ttl', 32 ),
			$this->posted_json( 'basil_cache_match_json' ),
			$this->posted_checkbox( 'basil_cache_unless_enabled' ),
			$this->posted_json( 'basil_cache_unless_json' )
		);
	}

	/**
	 * Read one exact POST text field and retain a bounded safe value.
	 *
	 * @param string $name      Exact field name.
	 * @param int    $max_bytes Maximum retained bytes.
	 */
	private function posted_text( string $name, int $max_bytes ): string {
		check_admin_referer( self::ACTION_NONCE, self::ACTION_NONCE_NAME );
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return '';
		}

		$value = sanitize_text_field( wp_unslash( $_POST[ $name ] ) );

		return $this->bounded( $value, $max_bytes );
	}

	/**
	 * Read one exact POST key field.
	 *
	 * @param string $name      Exact field name.
	 * @param int    $max_bytes Maximum retained bytes.
	 */
	private function posted_key( string $name, int $max_bytes ): string {
		return sanitize_key( $this->posted_text( $name, $max_bytes ) );
	}

	/**
	 * Read one exact POST checkbox without accepting array values.
	 *
	 * @param string $name Exact field name.
	 */
	private function posted_checkbox( string $name ): bool {
		check_admin_referer( self::ACTION_NONCE, self::ACTION_NONCE_NAME );

		return isset( $_POST[ $name ] )
			&& is_string( $_POST[ $name ] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
	}

	/**
	 * Read one exact JSON textarea, retaining one byte beyond its hard limit.
	 *
	 * @param string $name Exact field name.
	 */
	private function posted_json( string $name ): string {
		check_admin_referer( self::ACTION_NONCE, self::ACTION_NONCE_NAME );
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return '';
		}

		$sanitized = sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) );
		$value     = hash_equals( wp_unslash( $_POST[ $name ] ), $sanitized )
			? $sanitized
			: "\0";

		return $this->bounded( $value, 65536 );
	}

	/**
	 * Read one nonce-protected exact GET text field.
	 *
	 * @param string $name      Exact field name.
	 * @param int    $max_bytes Maximum retained bytes.
	 */
	private function query_text( string $name, int $max_bytes ): string {
		$nonce = isset( $_GET[ self::VIEW_NONCE_NAME ] )
			&& is_string( $_GET[ self::VIEW_NONCE_NAME ] )
			? sanitize_text_field( wp_unslash( $_GET[ self::VIEW_NONCE_NAME ] ) )
			: '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::VIEW_NONCE ) ) {
			return '';
		}

		if ( ! isset( $_GET[ $name ] ) || ! is_string( $_GET[ $name ] ) ) {
			return '';
		}

		$value = sanitize_text_field( wp_unslash( $_GET[ $name ] ) );

		return $this->bounded( $value, $max_bytes );
	}

	/**
	 * Read one nonce-protected exact GET key field.
	 *
	 * @param string $name      Exact field name.
	 * @param int    $max_bytes Maximum retained bytes.
	 */
	private function query_key( string $name, int $max_bytes ): string {
		return sanitize_key( $this->query_text( $name, $max_bytes ) );
	}

	/**
	 * Return a bounded prefix without treating request data as a path or command.
	 *
	 * @param string $value     Sanitized or JSON field.
	 * @param int    $max_bytes Maximum retained bytes.
	 */
	private function bounded( string $value, int $max_bytes ): string {
		return strlen( $value ) <= $max_bytes ? $value : substr( $value, 0, $max_bytes );
	}

	/**
	 * Read and normalize only the request method field.
	 */
	private function request_method(): string {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! is_string( $_SERVER['REQUEST_METHOD'] ) ) {
			return '';
		}

		return strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	/**
	 * Build one typed operation outcome.
	 *
	 * @param string|null       $result Stable success code.
	 * @param string|null       $error  Translated error message.
	 * @param RuleFormData|null $form   Retained form after a save error.
	 * @return array{result: string|null, error: string|null, form: RuleFormData|null}
	 */
	private function outcome(
		?string $result = null,
		?string $error = null,
		?RuleFormData $form = null
	): array {
		return array(
			'result' => $result,
			'error'  => $error,
			'form'   => $form,
		);
	}

	/**
	 * Return the canonical Rules administration URL.
	 */
	private function page_url(): string {
		return admin_url( 'admin.php?page=' . self::MENU_SLUG );
	}
}
