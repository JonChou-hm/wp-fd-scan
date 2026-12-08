<?php
/**
 * Forms list, builder UI, and CRUD handlers.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens for multi-form management.
 */
class Sobiforms_Forms_Admin {

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_init', array( __CLASS__, 'maybe_activation_redirect' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_onboarding_forms_list' ), 6 );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_builder_assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_forms_list_assets' ) );
		add_action( 'wp_ajax_sobiforms_save_form', array( __CLASS__, 'ajax_save_form' ) );
		add_action( 'admin_post_sobiforms_export_form', array( __CLASS__, 'handle_export_form' ) );
		add_action( 'admin_post_sobiforms_import_form', array( __CLASS__, 'handle_import_form' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'admin_body_class' ) );
	}

	/**
	 * Body class on the form builder screen (full-bleed layout).
	 *
	 * @param string $classes Space-separated admin body classes.
	 * @return string
	 */
	public static function admin_body_class( $classes ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		if ( isset( $_GET['page'] ) && 'sobiforms-forms' === $_GET['page'] ) {
			if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) {
				$classes .= ' sobiforms-form-builder-screen';
			} else {
				$classes .= ' sobiforms-forms-list-screen';
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $classes;
	}

	/**
	 * Enqueue builder assets on form edit screen only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue_builder_assets( $hook ) {
		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			return;
		}

		if ( false === strpos( $hook, 'sobiforms-forms' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		if ( ! isset( $_GET['action'] ) || 'edit' !== $_GET['action'] ) {
			return;
		}

		$script_path = SOBIFORMS_PATH . 'build/admin-builder/index.tsx.js';
		$asset_path  = SOBIFORMS_PATH . 'build/admin-builder/index.tsx.asset.php';

		if ( ! file_exists( $script_path ) ) {
			return;
		}

		// Ensure admin.css loads before builder (hook slug is sobiforms-*, not sobi-forms).
		$admin_css_path = SOBIFORMS_PATH . 'assets/css/admin.css';
		$admin_css_ver  = file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : SOBIFORMS_VERSION;
		wp_enqueue_style( 'sobiforms-admin', SOBIFORMS_URL . 'assets/css/admin.css', array(), $admin_css_ver );
		wp_enqueue_style( 'wp-components' );

		$asset = file_exists( $asset_path )
			? include $asset_path
			: array(
				'dependencies' => array( 'wp-i18n' ),
				'version'      => SOBIFORMS_VERSION);

		wp_enqueue_style(
			'sobiforms-builder',
			SOBIFORMS_URL . 'build/admin-builder/index.tsx.css',
			array( 'sobiforms-admin' ),
			$asset['version']
		);

		wp_enqueue_script(
			'sobiforms-builder',
			SOBIFORMS_URL . 'build/admin-builder/index.tsx.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'sobiforms-builder', 'sobi-forms', SOBIFORMS_PATH . 'languages' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$form_id = isset( $_GET['sobiforms_form_id'] ) ? absint( $_GET['sobiforms_form_id'] ) : 0;
		$form    = $form_id ? Sobiforms_Form_Repository::get_by_id( $form_id ) : null;
		$is_new  = ! $form_id;

		$defaults = array(
			'title'            => '',
			'recipient_email'  => $is_new ? Sobiforms_Form_Repository::default_creator_recipient_email() : '',
			'success_message'  => __( 'Thank you! Your message has been sent.', 'sobi-forms' ),
			'error_message'    => __( 'Something went wrong. Please try again.', 'sobi-forms' ),
			'success_action'   => Sobiforms_Form_Repository::SUCCESS_ACTION_MSG,
			'redirect_page_id' => 0,
			'fields'           => array(),
			'submit_button_text' => Sobiforms_Form_Repository::default_submit_button_text(),
			'save_submissions'   => 1,
			'retention_days'     => 0,
			'paused'             => 0,
			'close_enabled'      => 0,
			'close_at'           => '',
			'close_limit_enabled' => 0,
			'close_limit'        => 0,
			'submission_count'   => 0,
			'unavailable_message' => '',
			'require_login'          => 0,
			'login_required_message' => '',
			'send_confirmation_email' => 0,
			'confirmation_email_field_id' => '');

		$form = $form ? array_merge( $defaults, $form ) : $defaults;

		if ( $is_new ) {
			self::apply_template_query_to_form( $form );
			$submission_actions = Sobiforms_Submission_Actions::default_actions_for_new_form();
		} else {
			$submission_actions = $form['submission_actions'] ?? Sobiforms_Submission_Actions::default_actions_from_legacy( $form );
		}

		wp_localize_script(
			'sobiforms-builder',
			'sobiformsBuilder',
			array_merge(
				array(
					'features'                => Sobiforms_Feature_Flags::client_flags(),
					'displayName'             => Sobiforms_Branding::get_display_name(),
					'hidePromotionalUi'       => Sobiforms_Branding::hide_promotional_ui(),
					'proUpgrade'              => array(
						'checkoutUrl'         => Sobiforms_Marketing_Urls::pro_checkout_url( 'builder-recipient-routing' ),
						'learnMoreUrl'        => Sobiforms_Marketing_Urls::pro_learn_more_url( 'builder-recipient-routing', 'pro-feature-conditional-routing' ),
						'licenseUrl'          => ( defined( 'SOBIFORMS_PRO_VERSION' ) || class_exists( 'Sobiforms_Pro_Bootstrap', false ) )
							? admin_url( 'admin.php?page=sobiforms-pro-license' )
							: '',
						'webhookCheckoutUrl'  => Sobiforms_Marketing_Urls::pro_checkout_url( 'builder-webhook-advanced' ),
						'webhookLearnMoreUrl' => Sobiforms_Marketing_Urls::pro_learn_more_url( 'builder-webhook-advanced', 'pro-feature-advanced-automations' ),
					),
					'formId'                  => $form_id,
					'ajaxUrl'                 => admin_url( 'admin-ajax.php' ),
					'formsListUrl'            => self::forms_list_url(),
					'pages'                   => self::get_page_options(),
					'defaultSubmitButtonText' => Sobiforms_Form_Repository::default_submit_button_text(),
					'serverMaxUploadMb'       => Sobiforms_File_Upload::get_server_max_upload_mb(),
					'fileExtensionOptions'    => Sobiforms_File_Upload::get_selectable_extension_catalog(),
					'defaultFileExtensions'   => Sobiforms_File_Upload::get_default_extensions_for_new_field(),
					'webhookTestNonce'        => wp_create_nonce( 'sobiforms_webhook_test' ),
					'emailTemplateTestNonce'  => wp_create_nonce( 'sobiforms_email_template_test' ),
					'pageMetaAcfNonce'        => wp_create_nonce( 'sobiforms_page_meta_acf_fields' ),
					'currentUserEmail'        => sanitize_email( (string) wp_get_current_user()->user_email ),
					'homeUrl'                 => esc_url_raw( home_url( '/' ) ),
					'automationTestNonce'     => wp_create_nonce( 'sobiforms_automation_test' ),
					'brevoAjaxNonce'          => wp_create_nonce( 'sobiforms_brevo_ajax' ),
					'brevoAutomationTestNonce' => wp_create_nonce( 'sobiforms_brevo_automation_test' ),
					'brevoConfigured'         => class_exists( 'Sobiforms_Brevo' ) && Sobiforms_Brevo::is_configured(),
					'brevoSettingsUrl'        => add_query_arg(
						array(
							'page' => Sobiforms_Apps_Admin::PAGE_SLUG,
							'app'  => 'brevo',
						),
						admin_url( 'admin.php' )
					),
					'mailchimpAjaxNonce'          => wp_create_nonce( 'sobiforms_mailchimp_ajax' ),
					'mailchimpAutomationTestNonce' => wp_create_nonce( 'sobiforms_mailchimp_automation_test' ),
					'mailchimpConfigured'         => class_exists( 'Sobiforms_Mailchimp' ) && Sobiforms_Mailchimp::is_configured(),
					'mailchimpSettingsUrl'        => add_query_arg(
						array(
							'page' => Sobiforms_Apps_Admin::PAGE_SLUG,
							'app'  => 'mailchimp',
						),
						admin_url( 'admin.php' )
					),
					'webhooksLogsUrl'         => add_query_arg(
						array(
							'page' => Sobiforms_Apps_Admin::PAGE_SLUG,
							'app'  => 'webhooks',
							'tab'  => 'logs',
						),
						admin_url( 'admin.php' )
					),
					'submissionActions'       => $submission_actions,
					'automations'             => $form['automations'] ?? array(),
					'form'                    => array(
						'title'            => $form['title'],
						'slug'             => $form['slug'] ?? '',
						'recipient_email'  => $form['recipient_email'],
						'success_message'  => $form['success_message'],
						'error_message'    => $form['error_message'],
						'success_action'   => $form['success_action'],
						'redirect_page_id' => (int) $form['redirect_page_id'],
						'submit_button_text' => $form['submit_button_text'] ?? '',
						'save_submissions'   => (bool) ( $form['save_submissions'] ?? 0 ),
						'retention_days'     => (int) ( $form['retention_days'] ?? Sobiforms_Form_Repository::DEFAULT_RETENTION_DAYS ),
						'paused'             => (bool) ( $form['paused'] ?? 0 ),
						'close_enabled'      => (bool) ( $form['close_enabled'] ?? 0 ),
						'close_at'           => Sobiforms_Form_Repository::format_close_at_for_input( $form ),
						'close_limit_enabled' => (bool) ( $form['close_limit_enabled'] ?? 0 ),
						'close_limit'        => (int) ( $form['close_limit'] ?? 0 ),
						'submission_count'   => (int) ( $form['submission_count'] ?? 0 ),
						'field_ids_locked'   => Sobiforms_Form_Repository::field_ids_locked( $form_id ),
						'unavailable_message' => $form['unavailable_message'] ?? '',
						'require_login'          => (bool) ( $form['require_login'] ?? 0 ),
						'login_required_message' => $form['login_required_message'] ?? '',
						'send_confirmation_email' => (bool) ( $form['send_confirmation_email'] ?? 0 ),
						'confirmation_email_field_id' => $form['confirmation_email_field_id'] ?? '',
						'fields'             => $form['fields'],
					),
					'templates'       => Sobiforms_Form_Templates::get_catalog(),
					'templatePresets' => Sobiforms_Form_Templates::get_presets_for_js(),
					'flashToasts'     => self::get_builder_flash_toasts(),
				)
			)
		);

		wp_add_inline_script(
			'sobiforms-builder',
			"(function(){var cfg=window.sobiformsBuilder||{};var flashes=Array.isArray(cfg.flashToasts)?cfg.flashToasts:[];if(!flashes.length){return;}function ensure(){var c=document.querySelector('.sobiforms-admin-toasts');if(c){return c;}c=document.createElement('div');c.className='sobiforms-admin-toasts';c.setAttribute('aria-live','polite');document.body.appendChild(c);return c;}var box=ensure();flashes.forEach(function(t){if(!t||!t.message){return;}var el=document.createElement('div');el.className='sobiforms-admin-toast sobiforms-admin-toast--'+(t.type==='error'?'error':'success');el.setAttribute('role','status');el.textContent=t.message;box.appendChild(el);window.setTimeout(function(){if(el.parentNode){el.parentNode.removeChild(el);}},4000);});try{var p=new URLSearchParams(window.location.search);if(p.has('imported')){p.delete('imported');var q=p.toString();window.history.replaceState(window.history.state,'',window.location.pathname+(q?'?'+q:''));}}catch(e){}})();",
			'after'
		);
	}

	/**
	 * Flash feedback for the form builder (consumed as admin toasts).
	 *
	 * @return array<int, array{type: string, message: string}>
	 */
	private static function get_builder_flash_toasts() {
		$toasts = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only query args after verified import handler.
		if ( isset( $_GET['imported'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['imported'] ) ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'Form imported.', 'sobi-forms' ),
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $toasts;
	}

	/**
	 * Flash feedback for the forms list (admin corner toasts).
	 *
	 * @return array<int, array{type: string, message: string}>
	 */
	private static function get_forms_list_flash_toasts() {
		$toasts = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only query args after verified handlers.
		if ( isset( $_GET['deleted'] ) ) {
			$deleted_count = max( 1, absint( $_GET['deleted'] ) );
			$toasts[]      = array(
				'type'    => 'success',
				'message' => 1 === $deleted_count
					? __( 'Form deleted.', 'sobi-forms' )
					: sprintf(
						/* translators: %d: number of forms deleted */
						_n( '%d form deleted.', '%d forms deleted.', $deleted_count, 'sobi-forms' ),
						$deleted_count
					),
			);
		}
		if ( isset( $_GET['duplicated'] ) ) {
			$toasts[] = array(
				'type'    => 'success',
				'message' => __( 'Form duplicated.', 'sobi-forms' ),
			);
		}
		if ( isset( $_GET['import_error'] ) ) {
			$import_error    = sanitize_key( wp_unslash( $_GET['import_error'] ) );
			$import_messages = array(
				'nonce'   => __( 'Could not import form. Invalid security token.', 'sobi-forms' ),
				'missing' => __( 'Could not import form. Choose a JSON file.', 'sobi-forms' ),
				'upload'  => __( 'Could not import form. Upload failed.', 'sobi-forms' ),
				'size'    => __( 'Could not import form. The file is too large.', 'sobi-forms' ),
				'type'    => __( 'Could not import form. Upload a .json file.', 'sobi-forms' ),
				'version' => __( 'Could not import form. Unsupported schema version.', 'sobi-forms' ),
				'fields'  => __( 'Could not import form. The fields in this file are invalid.', 'sobi-forms' ),
				'create'  => __( 'Could not import form.', 'sobi-forms' ),
				'invalid' => __( 'Could not import form. Invalid JSON file.', 'sobi-forms' ),
			);
			$toasts[]        = array(
				'type'    => 'error',
				'message' => isset( $import_messages[ $import_error ] )
					? $import_messages[ $import_error ]
					: $import_messages['invalid'],
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $toasts;
	}

	/**
	 * Enqueue list-only assets on the Forms screen.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue_forms_list_assets( $hook ) {
		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			return;
		}

		if ( false === strpos( $hook, 'sobiforms-forms' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) {
			return;
		}

		$admin_css_path = SOBIFORMS_PATH . 'assets/css/admin.css';
		$admin_css_ver  = file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : SOBIFORMS_VERSION;
		wp_enqueue_style( 'sobiforms-admin', SOBIFORMS_URL . 'assets/css/admin.css', array(), $admin_css_ver );

		wp_register_script( 'sobiforms-forms-list', false, array(), SOBIFORMS_VERSION, true );
		wp_enqueue_script( 'sobiforms-forms-list' );
		wp_add_inline_script(
			'sobiforms-forms-list',
			'window.sobiformsFormsList=' . wp_json_encode(
				array(
					'copyLabel'         => __( 'Copy shortcode', 'sobi-forms' ),
					'copiedLabel'       => __( 'Copied!', 'sobi-forms' ),
					'flashToasts'       => self::get_forms_list_flash_toasts(),
					'pageSize'          => 20,
					'pageSizeOptions'   => array( 10, 20, 50, 100 ),
					'pageSizeKey'       => 'sobiformsFormsListPageSize',
					'perPageLabel'      => __( 'Rows per page:', 'sobi-forms' ),
					'prevLabel'         => __( 'Previous', 'sobi-forms' ),
					'nextLabel'         => __( 'Next', 'sobi-forms' ),
					/* translators: %d: page number */
					'pageLabel'         => __( 'Page %d', 'sobi-forms' ),
					/* translators: 1: first item index, 2: last item index, 3: total matching forms */
					'rangeTemplate'     => __( '%1$s–%2$s of %3$s', 'sobi-forms' ),
					/* translators: %d: number of selected forms */
					'selectedOne'       => __( '%d selected', 'sobi-forms' ),
					/* translators: %d: number of selected forms */
					'selectedMany'      => __( '%d selected', 'sobi-forms' ),
					/* translators: %d: number of forms to delete */
					'confirmDeleteOne'  => __( 'Delete %d form?', 'sobi-forms' ),
					/* translators: %d: number of forms to delete */
					'confirmDeleteMany' => __( 'Delete %d forms?', 'sobi-forms' ),
					'bulkNonce'         => wp_create_nonce( 'sobiforms_bulk_forms' ),
					'bulkUrl'           => self::forms_list_url(),
				)
			) . ';',
			'before'
		);
		wp_add_inline_script(
			'sobiforms-forms-list',
			self::forms_list_inline_script()
		);
	}

	/**
	 * Inline JS for forms list (copy shortcode, import, live search).
	 *
	 * @return string
	 */
	private static function forms_list_inline_script() {
		return <<<'JS'
(function () {
	function ensureToastContainer() {
		var container = document.querySelector('.sobiforms-admin-toasts');
		if (container) {
			return container;
		}
		container = document.createElement('div');
		container.className = 'sobiforms-admin-toasts';
		container.setAttribute('aria-live', 'polite');
		document.body.appendChild(container);
		return container;
	}

	function pushToast(type, message) {
		var toast = document.createElement('div');
		toast.className = 'sobiforms-admin-toast sobiforms-admin-toast--' + (type === 'error' ? 'error' : 'success');
		toast.setAttribute('role', 'status');
		toast.textContent = message;
		ensureToastContainer().appendChild(toast);
		window.setTimeout(function () {
			if (toast.parentNode) {
				toast.parentNode.removeChild(toast);
			}
		}, 4000);
	}

	(function showFlashToasts() {
		var cfg = window.sobiformsFormsList || {};
		var flashes = Array.isArray(cfg.flashToasts) ? cfg.flashToasts : [];
		flashes.forEach(function (t) {
			if (!t || !t.message) {
				return;
			}
			pushToast(t.type === 'error' ? 'error' : 'success', t.message);
		});
		if (!flashes.length) {
			return;
		}
		try {
			var params = new URLSearchParams(window.location.search);
			['deleted', 'duplicated', 'import_error'].forEach(function (key) {
				params.delete(key);
			});
			var query = params.toString();
			window.history.replaceState(
				window.history.state,
				'',
				window.location.pathname + (query ? '?' + query : '')
			);
		} catch (e) {}
	})();

	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}
		var textarea = document.createElement('textarea');
		textarea.value = text;
		textarea.setAttribute('readonly', '');
		textarea.style.position = 'fixed';
		textarea.style.left = '-9999px';
		document.body.appendChild(textarea);
		textarea.select();
		try {
			document.execCommand('copy');
		} finally {
			document.body.removeChild(textarea);
		}
	}

	document.querySelectorAll('.sobiforms-copy-shortcode-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var text = btn.getAttribute('data-copy');
			if (!text) {
				return;
			}
			var tip = btn.closest('.sobiforms-settings-action-tip');
			var cfg = window.sobiformsFormsList || {};
			var copyLabel = cfg.copyLabel || 'Copy shortcode';
			var copiedLabel = cfg.copiedLabel || 'Copied!';
			Promise.resolve(copyText(text))
				.then(function () {
					btn.classList.add('sobiforms-copy-shortcode--done');
					btn.setAttribute('aria-label', copiedLabel);
					if (tip) {
						tip.setAttribute('data-tooltip', copiedLabel);
					}
					window.setTimeout(function () {
						btn.classList.remove('sobiforms-copy-shortcode--done');
						btn.setAttribute('aria-label', copyLabel);
						if (tip) {
							tip.setAttribute('data-tooltip', copyLabel);
						}
					}, 1500);
				})
				.catch(function () {});
		});
	});

	var importTrigger = document.getElementById('sobiforms-import-trigger');
	var importInput = document.getElementById('sobiforms-import-file');
	if (importTrigger && importInput) {
		importTrigger.addEventListener('click', function (e) {
			e.preventDefault();
			importInput.click();
		});
		importInput.addEventListener('change', function () {
			if (importInput.files && importInput.files.length && importInput.form) {
				importInput.form.submit();
			}
		});
	}

	var searchInput = document.getElementById('sobiforms-forms-search');
	var list = document.querySelector('[data-sobiforms-forms-list]');
	var emptySearch = document.querySelector('[data-sobiforms-forms-empty-search]');
	var pager = document.querySelector('[data-sobiforms-forms-pager]');
	var bulk = document.querySelector('[data-sobiforms-forms-bulk]');
	var selectAll = document.querySelector('[data-sobiforms-forms-select-all]');
	if (!searchInput || !list) {
		return;
	}

	var cfg = window.sobiformsFormsList || {};
	var pageSizeOptions = Array.isArray(cfg.pageSizeOptions) && cfg.pageSizeOptions.length
		? cfg.pageSizeOptions.map(function (n) { return parseInt(n, 10); }).filter(function (n) { return n > 0; })
		: [10, 20, 50, 100];
	var storageKey = cfg.pageSizeKey || 'sobiformsFormsListPageSize';
	var defaultPageSize = Math.max(1, parseInt(cfg.pageSize, 10) || 20);

	function readStoredPageSize() {
		try {
			var stored = parseInt(window.localStorage.getItem(storageKey), 10);
			if (pageSizeOptions.indexOf(stored) !== -1) {
				return stored;
			}
		} catch (e) {}
		return pageSizeOptions.indexOf(defaultPageSize) !== -1 ? defaultPageSize : pageSizeOptions[0];
	}

	function writeStoredPageSize(size) {
		try {
			window.localStorage.setItem(storageKey, String(size));
		} catch (e) {}
	}

	var pageSize = readStoredPageSize();
	var rows = Array.prototype.slice.call(list.querySelectorAll('[data-sobiforms-form-row]'));
	var timer = null;
	var page = 1;
	var bulking = false;

	function matchingRows(q) {
		return rows.filter(function (row) {
			var hay = (row.getAttribute('data-search') || '').toLowerCase();
			return !q || hay.indexOf(q) !== -1;
		});
	}

	function paintHit(node, query) {
		if (!node) {
			return;
		}
		var text = node.textContent;
		var lower = text.toLowerCase();

		if (!query || lower.indexOf(query) === -1) {
			if (node.querySelector('mark')) {
				node.textContent = text;
			}
			return;
		}

		var start = 0;
		var index = lower.indexOf(query, start);
		node.textContent = '';
		while (index !== -1) {
			if (index > start) {
				node.appendChild(document.createTextNode(text.slice(start, index)));
			}
			var mark = document.createElement('mark');
			mark.className = 'sobiforms-forms-hit';
			mark.textContent = text.slice(index, index + query.length);
			node.appendChild(mark);
			start = index + query.length;
			index = lower.indexOf(query, start);
		}
		if (start < text.length) {
			node.appendChild(document.createTextNode(text.slice(start)));
		}
	}

	function paintHits(row, query) {
		paintHit(row.querySelector('.sobiforms-forms-list__row-title'), query);
		paintHit(row.querySelector('.sobiforms-forms-list__status'), query);
		paintHit(row.querySelector('.sobiforms-forms-list__shortcode code'), query);
		paintHit(row.querySelector('.sobiforms-forms-list__updated'), query);
	}

	function selectableRows() {
		return rows.filter(function (row) {
			return !row.hidden;
		});
	}

	function selectedRows() {
		return selectableRows().filter(function (row) {
			var box = row.querySelector('[data-sobiforms-forms-select]');
			return box && box.checked;
		});
	}

	function syncSelection() {
		var visible = selectableRows();
		var selected = selectedRows();
		var single = selected.length === 1;

		if (selectAll) {
			selectAll.disabled = visible.length === 0;
			selectAll.checked = visible.length > 0 && selected.length === visible.length;
			selectAll.indeterminate = selected.length > 0 && selected.length < visible.length;
		}

		Array.prototype.forEach.call(
			document.querySelectorAll('[data-sobiforms-forms-bulk-action]'),
			function (button) {
				var action = button.getAttribute('data-sobiforms-forms-bulk-action');
				if (action === 'duplicate' || action === 'export') {
					button.hidden = !single;
				} else {
					button.hidden = selected.length === 0;
				}
			}
		);

		if (bulk) {
			var count = bulk.querySelector('[data-sobiforms-forms-bulk-count]');
			var label =
				selected.length === 1
					? cfg.selectedOne || '%d selected'
					: cfg.selectedMany || '%d selected';
			if (count) {
				count.textContent = String(label).replace('%d', String(selected.length));
			}
			bulk.hidden = selected.length === 0;
		}
	}

	function confirmDelete(count) {
		var text =
			count === 1
				? cfg.confirmDeleteOne || 'Delete %d form?'
				: cfg.confirmDeleteMany || 'Delete %d forms?';
		return window.confirm(String(text).replace('%d', String(count)));
	}

	function runBulk(action) {
		var selected = selectedRows();
		if (!selected.length || bulking || !action) {
			return;
		}

		if (action === 'duplicate' || action === 'export') {
			if (selected.length !== 1) {
				return;
			}
			var url =
				action === 'duplicate'
					? selected[0].getAttribute('data-dup-url')
					: selected[0].getAttribute('data-export-url');
			if (url) {
				window.location.href = url;
			}
			return;
		}

		if (action !== 'delete') {
			return;
		}
		if (!confirmDelete(selected.length)) {
			return;
		}

		bulking = true;
		var form = document.createElement('form');
		form.method = 'post';
		form.action = cfg.bulkUrl || window.location.href;
		form.style.display = 'none';

		function addField(name, value) {
			var input = document.createElement('input');
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			form.appendChild(input);
		}

		addField('sobiforms_bulk_forms', '1');
		addField('_wpnonce', cfg.bulkNonce || '');
		addField('bulk_action', 'delete');
		selected.forEach(function (row) {
			addField('form_ids[]', row.getAttribute('data-id') || '');
		});
		document.body.appendChild(form);
		form.submit();
	}

	function pageNumberItems(current, total) {
		var siblingCount = 1;
		var maxWithoutEllipsis = siblingCount * 2 + 5;
		var i;
		var items = [];
		if (total <= maxWithoutEllipsis) {
			for (i = 1; i <= total; i++) {
				items.push(i);
			}
			return items;
		}
		var leftSibling = Math.max(current - siblingCount, 1);
		var rightSibling = Math.min(current + siblingCount, total);
		var showLeftEllipsis = leftSibling > 2;
		var showRightEllipsis = rightSibling < total - 1;
		function range(from, to) {
			var out = [];
			for (var n = from; n <= to; n++) {
				out.push(n);
			}
			return out;
		}
		if (!showLeftEllipsis && showRightEllipsis) {
			var leftCount = 3 + 2 * siblingCount;
			return range(1, leftCount).concat(['ellipsis', total]);
		}
		if (showLeftEllipsis && !showRightEllipsis) {
			var rightCount = 3 + 2 * siblingCount;
			return [1, 'ellipsis'].concat(range(total - rightCount + 1, total));
		}
		return [1, 'ellipsis']
			.concat(range(leftSibling, rightSibling))
			.concat(['ellipsis', total]);
	}

	function pageAriaLabel(n) {
		return String(cfg.pageLabel || 'Page %d').replace('%d', String(n));
	}

	function renderPager(matchedCount) {
		if (!pager) {
			return;
		}
		if (matchedCount < 1) {
			pager.hidden = true;
			pager.innerHTML = '';
			list.classList.remove('has-pager');
			return;
		}
		var totalPages = Math.max(1, Math.ceil(matchedCount / pageSize));
		var start = (page - 1) * pageSize + 1;
		var end = Math.min(page * pageSize, matchedCount);
		var range = String(cfg.rangeTemplate || '%1$s–%2$s of %3$s')
			.replace('%1$s', String(start))
			.replace('%2$s', String(end))
			.replace('%3$s', String(matchedCount));
		var optionsHtml = pageSizeOptions.map(function (size) {
			return (
				'<option value="' +
				size +
				'"' +
				(size === pageSize ? ' selected' : '') +
				'>' +
				size +
				'</option>'
			);
		}).join('');
		var perPage = cfg.perPageLabel || 'Rows per page:';
		var sizeHtml =
			'<label class="sobiforms-forms-list__pager-size">' +
			'<span class="screen-reader-text">' +
			perPage +
			'</span>' +
			'<span class="sobiforms-forms-list__pager-select-wrap">' +
			'<span class="sobiforms-forms-list__pager-face" aria-hidden="true">' +
			'<span class="sobiforms-forms-list__pager-name">' +
			perPage +
			'</span>' +
			'<span class="sobiforms-forms-list__pager-value">' +
			String(pageSize) +
			'</span>' +
			'</span>' +
			'<select class="sobiforms-forms-list__pager-select" data-sobiforms-forms-page-size>' +
			optionsHtml +
			'</select>' +
			'<span class="sobiforms-forms-list__pager-chevron" aria-hidden="true">' +
			'<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"></path></svg>' +
			'</span>' +
			'</span>' +
			'</label>';
		var navHtml = '';
		if (totalPages > 1) {
			function pageButtonHtml(n) {
				var isCurrent = n === page;
				return (
					'<button type="button" class="button sobiforms-forms-list__pager-btn sobiforms-forms-list__pager-page' +
					(isCurrent ? ' is-current' : '') +
					'" data-sobiforms-forms-page="' +
					n +
					'" aria-label="' +
					pageAriaLabel(n) +
					'"' +
					(isCurrent ? ' aria-current="page"' : '') +
					'>' +
					n +
					'</button>'
				);
			}
			var pagesHtml = '';
			var groupBuf = [];
			function flushPageGroup() {
				if (!groupBuf.length) {
					return;
				}
				pagesHtml +=
					'<div class="sobiforms-forms-list__pager-page-group">' +
					groupBuf.map(pageButtonHtml).join('') +
					'</div>';
				groupBuf = [];
			}
			pageNumberItems(page, totalPages).forEach(function (item) {
				if (item === 'ellipsis') {
					flushPageGroup();
					pagesHtml += '<span class="sobiforms-forms-list__pager-ellipsis" aria-hidden="true">…</span>';
					return;
				}
				groupBuf.push(item);
			});
			flushPageGroup();
			navHtml =
				'<div class="sobiforms-forms-list__pager-nav">' +
				'<button type="button" class="button sobiforms-forms-list__pager-btn" data-sobiforms-forms-page="prev"' +
				(page <= 1 ? ' disabled' : '') +
				'>' +
				(cfg.prevLabel || 'Previous') +
				'</button>' +
				'<div class="sobiforms-forms-list__pager-pages">' +
				pagesHtml +
				'</div>' +
				'<button type="button" class="button sobiforms-forms-list__pager-btn" data-sobiforms-forms-page="next"' +
				(page >= totalPages ? ' disabled' : '') +
				'>' +
				(cfg.nextLabel || 'Next') +
				'</button>' +
				'</div>';
		}
		pager.hidden = false;
		list.classList.add('has-pager');
		pager.innerHTML =
			'<div class="sobiforms-forms-list__pager-meta">' +
			'<p class="sobiforms-forms-list__pager-range">' +
			range +
			'</p>' +
			sizeHtml +
			'</div>' +
			navHtml;
	}

	function applyFilter(resetPage) {
		var q = (searchInput.value || '').trim().toLowerCase();
		var matched = matchingRows(q);
		var totalPages = Math.max(1, Math.ceil(matched.length / pageSize) || 1);
		if (resetPage) {
			page = 1;
		} else if (page > totalPages) {
			page = totalPages;
		}
		var start = (page - 1) * pageSize;
		var end = start + pageSize;
		rows.forEach(function (row) {
			row.classList.remove('is-page-last');
			row.hidden = true;
			paintHits(row, '');
		});
		matched.forEach(function (row, index) {
			var onPage = index >= start && index < end;
			row.hidden = !onPage;
			paintHits(row, onPage ? q : '');
			if (onPage && (index === end - 1 || index === matched.length - 1)) {
				row.classList.add('is-page-last');
			}
		});
		list.hidden = matched.length === 0 && !!q;
		if (emptySearch) {
			emptySearch.hidden = !(matched.length === 0 && q);
		}
		renderPager(matched.length);
		syncSelection();
	}

	if (pager) {
		pager.addEventListener('click', function (event) {
			var btn = event.target && event.target.closest ? event.target.closest('[data-sobiforms-forms-page]') : null;
			if (!btn || btn.disabled) {
				return;
			}
			var dir = btn.getAttribute('data-sobiforms-forms-page');
			if (dir === 'prev') {
				page = Math.max(1, page - 1);
			} else if (dir === 'next') {
				page += 1;
			} else {
				var targetPage = parseInt(dir, 10);
				if (!targetPage || targetPage === page) {
					return;
				}
				page = targetPage;
			}
			applyFilter(false);
		});
		pager.addEventListener('change', function (event) {
			var select = event.target && event.target.closest ? event.target.closest('[data-sobiforms-forms-page-size]') : null;
			if (!select) {
				return;
			}
			var nextSize = parseInt(select.value, 10);
			if (pageSizeOptions.indexOf(nextSize) === -1) {
				return;
			}
			pageSize = nextSize;
			writeStoredPageSize(pageSize);
			applyFilter(true);
		});
	}

	if (selectAll) {
		selectAll.addEventListener('change', function () {
			var checked = !!selectAll.checked;
			selectableRows().forEach(function (row) {
				var box = row.querySelector('[data-sobiforms-forms-select]');
				if (box) {
					box.checked = checked;
				}
			});
			syncSelection();
		});
	}

	list.addEventListener('change', function (event) {
		var target = event.target;
		if (!target || !target.matches || !target.matches('[data-sobiforms-forms-select]')) {
			return;
		}
		syncSelection();
	});

	if (bulk) {
		bulk.addEventListener('click', function (event) {
			var button =
				event.target && event.target.closest
					? event.target.closest('[data-sobiforms-forms-bulk-action]')
					: null;
			if (!button) {
				return;
			}
			runBulk(button.getAttribute('data-sobiforms-forms-bulk-action'));
		});
	}

	searchInput.addEventListener('input', function () {
		window.clearTimeout(timer);
		timer = window.setTimeout(function () {
			applyFilter(true);
		}, 120);
	});
	searchInput.addEventListener('search', function () {
		applyFilter(true);
	});
	applyFilter(true);
})();
JS;
	}

	/**
	 * URL for a blank new form.
	 *
	 * @return string
	 */
	public static function new_form_blank_url() {
		return admin_url( 'admin.php?page=sobiforms-forms&action=edit' );
	}

	/**
	 * URL to open the builder pre-filled from a built-in template (no DB row until save).
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	public static function new_form_from_template_url( $slug ) {
		return add_query_arg(
			array(
				'page'     => 'sobiforms-forms',
				'action'   => 'edit',
				'template' => sanitize_key( $slug ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Pre-fill a new form from ?template= when opening the builder (unsaved draft).
	 *
	 * @param array<string, mixed> $form Form defaults (passed by reference).
	 */
	private static function apply_template_query_to_form( array &$form ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		if ( empty( $_GET['template'] ) ) {
			return;
		}

		$slug = sanitize_key( wp_unslash( $_GET['template'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$template = Sobiforms_Form_Templates::get( $slug );
		if ( ! $template ) {
			return;
		}

		$form['title']              = $template['title'];
		$form['fields']             = $template['fields'];
		$form['submit_button_text'] = $template['submit_button_text'];
	}

	/**
	 * Published pages for redirect dropdown in form settings.
	 *
	 * @return array<int, array{id: int, title: string, url: string}>
	 */
	private static function get_page_options() {
		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'sort_column' => 'post_title',
				'sort_order'  => 'ASC')
		);

		$options = array();
		foreach ( $pages as $page ) {
			$permalink = get_permalink( $page->ID );
			if ( ! $permalink ) {
				continue;
			}

			$options[] = array(
				'id'    => (int) $page->ID,
				'title' => $page->post_title,
				'url'   => esc_url_raw( $permalink ),
			);
		}

		return $options;
	}

	/**
	 * After plugin activation, send admins with no forms to the form builder.
	 */
	public static function maybe_activation_redirect() {
		if ( wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		if ( ! get_transient( Sobiforms_DB::ACTIVATION_REDIRECT_TRANSIENT ) ) {
			return;
		}

		// Network admin has no form builder screen; clear flag without redirecting to a site admin URL.
		if ( is_network_admin() ) {
			delete_transient( Sobiforms_DB::ACTIVATION_REDIRECT_TRANSIENT );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin routing after activation only.
		if ( isset( $_GET['activate-multi'] ) ) {
			delete_transient( Sobiforms_DB::ACTIVATION_REDIRECT_TRANSIENT );
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			return;
		}

		delete_transient( Sobiforms_DB::ACTIVATION_REDIRECT_TRANSIENT );

		if ( Sobiforms_Form_Repository::count() > 0 ) {
			return;
		}

		wp_safe_redirect( self::new_form_blank_url() );
		exit;
	}

	/**
	 * When the site has no forms yet, open the builder instead of an empty list.
	 *
	 * Must run on admin_init (before headers) — not from the page callback.
	 */
	public static function maybe_redirect_onboarding_forms_list() {
		if ( is_network_admin() || ! Sobiforms_Capabilities::can_manage_forms() ) {
			return;
		}

		if ( Sobiforms_Form_Repository::count() > 0 ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'sobiforms-forms' !== $page ) {
			return;
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'edit' === $action ) {
			return;
		}

		wp_safe_redirect( self::new_form_blank_url() );
		exit;
	}

	/**
	 * Handle form CRUD actions.
	 */
	public static function handle_actions() {
		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			return;
		}

		// Save form (POST). Skip during admin-ajax — builder uses wp_ajax_sobiforms_save_form.
		if (
			! ( defined( 'DOING_AJAX' ) && DOING_AJAX ) &&
			isset( $_POST['sobiforms_save_form'] ) &&
			isset( $_POST['sobiforms_form_nonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sobiforms_form_nonce'] ) ), 'sobiforms_save_form' )
		) {
			self::handle_save();
			return;
		}

		// Bulk actions (POST).
		if (
			isset( $_POST['sobiforms_bulk_forms'] ) &&
			isset( $_POST['_wpnonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'sobiforms_bulk_forms' )
		) {
			$bulk = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
			$ids  = isset( $_POST['form_ids'] ) ? wp_unslash( $_POST['form_ids'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
			if ( ! is_array( $ids ) ) {
				$ids = array();
			}
			$ids = array_values(
				array_unique(
					array_filter(
						array_map( 'absint', $ids )
					)
				)
			);

			if ( 'delete' === $bulk && $ids ) {
				$deleted = 0;
				foreach ( $ids as $id ) {
					if ( Sobiforms_Form_Repository::delete( $id ) ) {
						++$deleted;
					}
				}
				$redirect = $deleted > 0
					? self::forms_list_url( array( 'deleted' => $deleted ) )
					: self::forms_list_url();
				wp_safe_redirect( $redirect );
				exit;
			}

			wp_safe_redirect( self::forms_list_url() );
			exit;
		}

		// Delete (GET).
		if (
			isset( $_GET['sobiforms_delete_form'] ) &&
			isset( $_GET['_wpnonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sobiforms_delete_form' )
		) {
			$id = absint( $_GET['sobiforms_delete_form'] );
			if ( $id ) {
				Sobiforms_Form_Repository::delete( $id );
			}
			wp_safe_redirect( self::forms_list_url( array( 'deleted' => 1 ) ) );
			exit;
		}

		// Duplicate (GET).
		if (
			isset( $_GET['sobiforms_duplicate_form'] ) &&
			isset( $_GET['_wpnonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sobiforms_duplicate_form' )
		) {
			$id = absint( $_GET['sobiforms_duplicate_form'] );
			if ( $id ) {
				Sobiforms_Form_Repository::duplicate( $id );
			}
			wp_safe_redirect( self::forms_list_url( array( 'duplicated' => 1 ) ) );
			exit;
		}

	}

	/**
	 * Download a form definition as JSON (admin-post — clean headers).
	 */
	public static function handle_export_form() {
		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'sobi-forms' ), 403 );
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'sobiforms_export_form' ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'sobi-forms' ), 403 );
		}

		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		$payload = Sobiforms_Form_Transfer::export_payload( $form_id );
		if ( is_wp_error( $payload ) ) {
			wp_die( esc_html( $payload->get_error_message() ), 404 );
		}

		$form = Sobiforms_Form_Repository::get_by_id( $form_id );
		$slug = is_array( $form ) && ! empty( $form['slug'] ) ? (string) $form['slug'] : 'form';
		$file = Sobiforms_Form_Transfer::download_filename( $slug );
		$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			wp_die( esc_html__( 'Could not export this form.', 'sobi-forms' ), 500 );
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		header( 'Content-Length: ' . (string) strlen( $json ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw JSON download body.
		echo $json;
		exit;
	}

	/**
	 * Import a form definition JSON upload (admin-post).
	 */
	public static function handle_import_form() {
		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'sobi-forms' ), 403 );
		}

		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'sobiforms_import_form' ) ) {
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => 'nonce' ) ) );
			exit;
		}

		if ( empty( $_FILES['sobiforms_import_file'] ) || ! is_array( $_FILES['sobiforms_import_file'] ) ) {
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => 'missing' ) ) );
			exit;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload meta read field-by-field below; binary body never trusted as string.
		$upload = $_FILES['sobiforms_import_file'];
		$file   = array(
			'name'     => isset( $upload['name'] ) ? sanitize_file_name( wp_unslash( (string) $upload['name'] ) ) : '',
			'tmp_name' => isset( $upload['tmp_name'] ) ? (string) $upload['tmp_name'] : '',
			'error'    => isset( $upload['error'] ) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $upload['size'] ) ? (int) $upload['size'] : 0,
		);
		$error_code = $file['error'];
		if ( UPLOAD_ERR_OK !== $error_code ) {
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => 'upload' ) ) );
			exit;
		}

		$size = $file['size'];
		if ( $size <= 0 || $size > Sobiforms_Form_Transfer::MAX_IMPORT_BYTES ) {
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => 'size' ) ) );
			exit;
		}

		$tmp = $file['tmp_name'];
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => 'upload' ) ) );
			exit;
		}

		$name = $file['name'];
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'json' !== $ext ) {
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => 'type' ) ) );
			exit;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a verified upload tmp file.
		$raw = file_get_contents( $tmp );
		if ( false === $raw ) {
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => 'upload' ) ) );
			exit;
		}

		$result = Sobiforms_Form_Transfer::import_from_json( $raw );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$map  = array(
				'sobiforms_import_version' => 'version',
				'sobiforms_import_fields'  => 'fields',
				'sobiforms_import_create'  => 'create',
			);
			$error = isset( $map[ $code ] ) ? $map[ $code ] : 'invalid';
			wp_safe_redirect( self::forms_list_url( array( 'import_error' => $error ) ) );
			exit;
		}

		$edit_url = add_query_arg(
			array(
				'page'              => 'sobiforms-forms',
				'action'            => 'edit',
				'sobiforms_form_id' => (int) $result,
				'imported'          => 1,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $edit_url );
		exit;
	}

	/**
	 * Build forms list URL preserving search.
	 *
	 * @param array $extra Extra query args.
	 * @return string
	 */
	public static function forms_list_url( $extra = array() ) {
		$args = array_merge(
			array( 'page' => 'sobiforms-forms' ),
			$extra
		);

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Preserve admin list search from the current request.
		if ( isset( $_GET['s'] ) && '' !== $_GET['s'] ) {
			$args['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Validate and persist form data from builder POST fields.
	 *
	 * @return array{success:bool,error?:string,form_id?:int,warn_no_delivery?:bool,slug?:string}
	 */
	private static function process_save_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by caller.

		$id = isset( $_POST['sobiforms_form_id'] ) ? absint( $_POST['sobiforms_form_id'] ) : 0;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded then passed through sanitize_fields_schema().
		$fields_raw = isset( $_POST['sobiforms_fields_json'] ) ? wp_unslash( $_POST['sobiforms_fields_json'] ) : '[]';
		if ( ! is_string( $fields_raw ) ) {
			$fields_raw = '[]';
		}
		$fields_decoded = json_decode( $fields_raw, true );
		if ( ! is_array( $fields_decoded ) ) {
			$fields_decoded = array();
		}

		$recipient_raw = isset( $_POST['sobiforms_recipient_email'] )
			? sanitize_text_field( wp_unslash( $_POST['sobiforms_recipient_email'] ) )
			: '';
		$recipient_email = Sobiforms_Form_Repository::sanitize_recipient_emails( $recipient_raw, true );

		if ( false === $recipient_email && ! isset( $_POST['sobiforms_submission_actions'] ) ) {
			return array(
				'success' => false,
				'error'   => 'invalid_email',
			);
		}

		if ( isset( $_POST['sobiforms_submission_actions'] ) ) {
			$actions_check  = Sobiforms_Submission_Actions::sanitize_submission_actions(
				sanitize_textarea_field( wp_unslash( $_POST['sobiforms_submission_actions'] ) ),
				$fields_decoded
			);
			if ( false === $actions_check ) {
				return array(
					'success' => false,
					'error'   => 'invalid_webhook',
				);
			}
		}

		$success_action = Sobiforms_Form_Repository::sanitize_success_action(
			isset( $_POST['sobiforms_success_action'] )
				? sanitize_text_field( wp_unslash( $_POST['sobiforms_success_action'] ) )
				: Sobiforms_Form_Repository::SUCCESS_ACTION_MSG
		);
		$redirect_page_id = Sobiforms_Form_Repository::sanitize_redirect_page_id(
			isset( $_POST['sobiforms_redirect_page_id'] ) ? absint( wp_unslash( $_POST['sobiforms_redirect_page_id'] ) ) : 0
		);

		if ( Sobiforms_Form_Repository::SUCCESS_ACTION_REDIRECT === $success_action && $redirect_page_id <= 0 ) {
			return array(
				'success' => false,
				'error'   => 'invalid_redirect',
			);
		}

		$close_at_raw  = isset( $_POST['sobiforms_close_at'] )
			? sanitize_text_field( wp_unslash( $_POST['sobiforms_close_at'] ) )
			: '';
		$close_enabled = '' !== trim( $close_at_raw );
		if ( $close_enabled && false === Sobiforms_Form_Repository::sanitize_close_at( $close_at_raw, true ) ) {
			return array(
				'success' => false,
				'error'   => 'invalid_close',
			);
		}

		$close_limit_raw     = isset( $_POST['sobiforms_close_limit'] )
			? absint( wp_unslash( $_POST['sobiforms_close_limit'] ) )
			: 0;
		$close_limit_enabled = $close_limit_raw > 0;
		if ( $close_limit_enabled && false === Sobiforms_Form_Repository::sanitize_close_limit( $close_limit_raw, true ) ) {
			return array(
				'success' => false,
				'error'   => 'invalid_limit',
			);
		}

		$data = array(
			'title'            => isset( $_POST['sobiforms_form_title'] ) ? sanitize_text_field( wp_unslash( $_POST['sobiforms_form_title'] ) ) : '',
			'success_message'  => isset( $_POST['sobiforms_success_message'] ) ? sanitize_text_field( wp_unslash( $_POST['sobiforms_success_message'] ) ) : '',
			'error_message'    => isset( $_POST['sobiforms_error_message'] ) ? sanitize_text_field( wp_unslash( $_POST['sobiforms_error_message'] ) ) : '',
			'success_action'   => $success_action,
			'redirect_page_id' => $redirect_page_id,
			'fields'             => $fields_decoded,
			'submit_button_text' => isset( $_POST['sobiforms_submit_button_text'] )
				? sanitize_text_field( wp_unslash( $_POST['sobiforms_submit_button_text'] ) )
				: '',
			'paused'             => ! empty( $_POST['sobiforms_paused'] ) ? 1 : 0,
			'close_enabled'      => $close_enabled ? 1 : 0,
			'close_at'           => $close_at_raw,
			'close_limit_enabled' => $close_limit_enabled ? 1 : 0,
			'close_limit'        => $close_limit_raw,
			'unavailable_message' => isset( $_POST['sobiforms_unavailable_message'] )
				? sanitize_textarea_field( wp_unslash( $_POST['sobiforms_unavailable_message'] ) )
				: '',
			'require_login'          => ! empty( $_POST['sobiforms_require_login'] ) ? 1 : 0,
			'login_required_message' => isset( $_POST['sobiforms_login_required_message'] )
				? sanitize_textarea_field( wp_unslash( $_POST['sobiforms_login_required_message'] ) )
				: '',
		);

		if ( isset( $_POST['sobiforms_submission_actions'] ) ) {
			$data['submission_actions'] = sanitize_textarea_field( wp_unslash( $_POST['sobiforms_submission_actions'] ) );
		}

		if ( isset( $_POST['sobiforms_automations'] ) ) {
			$data['automations'] = sanitize_textarea_field( wp_unslash( $_POST['sobiforms_automations'] ) );
		}

		if ( $id ) {
			$ok = Sobiforms_Form_Repository::update( $id, $data );
			if ( ! $ok ) {
				return array(
					'success' => false,
					'error'   => 'save_failed',
				);
			}
			$saved_id = $id;
		} else {
			$saved_id = Sobiforms_Form_Repository::create( $data );
			if ( ! $saved_id ) {
				return array(
					'success' => false,
					'error'   => 'save_failed',
				);
			}
		}

		$form = Sobiforms_Form_Repository::get_by_id( $saved_id );

		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return array(
			'success'          => true,
			'form_id'          => $saved_id,
			'warn_no_delivery' => ! Sobiforms_Form_Repository::form_has_delivery_action( $form ),
			'slug'             => $form['slug'] ?? '',
			'submission_count' => (int) ( $form['submission_count'] ?? 0 ),
		);
	}

	/**
	 * Save form from builder POST (fallback when JS is unavailable).
	 */
	private static function handle_save() {
		if (
			! isset( $_POST['sobiforms_form_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sobiforms_form_nonce'] ) ), 'sobiforms_save_form' )
		) {
			return;
		}

		$id = isset( $_POST['sobiforms_form_id'] ) ? absint( $_POST['sobiforms_form_id'] ) : 0;
		$edit_base = $id
			? admin_url( 'admin.php?page=sobiforms-forms&action=edit&sobiforms_form_id=' . $id )
			: admin_url( 'admin.php?page=sobiforms-forms&action=edit' );

		$result = self::process_save_request();

		if ( ! $result['success'] ) {
			$error = $result['error'] ?? 'save_failed';
			if ( 'save_failed' === $error ) {
				wp_safe_redirect( add_query_arg( 'error', 1, $edit_base ) );
			} else {
				wp_safe_redirect( add_query_arg( 'error', $error, $edit_base ) );
			}
			exit;
		}

		$saved_args = array( 'saved' => 1 );
		if ( ! empty( $result['warn_no_delivery'] ) ) {
			$saved_args['warn_no_delivery'] = 1;
		}

		wp_safe_redirect(
			add_query_arg(
				$saved_args,
				admin_url( 'admin.php?page=sobiforms-forms&action=edit&sobiforms_form_id=' . $result['form_id'] )
			)
		);
		exit;
	}

	/**
	 * AJAX save for the React builder (no full page reload).
	 */
	public static function ajax_save_form() {
		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
		}

		check_ajax_referer( 'sobiforms_save_form', 'sobiforms_form_nonce' );

		$result = self::process_save_request();

		if ( ! $result['success'] ) {
			wp_send_json_error(
				array(
					'code' => $result['error'] ?? 'save_failed',
				)
			);
		}

		wp_send_json_success(
			array(
				'formId'           => $result['form_id'],
				'slug'             => $result['slug'] ?? '',
				'warnNoDelivery'   => ! empty( $result['warn_no_delivery'] ),
				'submissionCount'  => (int) ( $result['submission_count'] ?? 0 ),
			)
		);
	}

	/**
	 * Route list vs edit screen.
	 */
	public static function render_list_page() {
		if ( ! Sobiforms_Capabilities::can_manage_forms() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';

		if ( 'edit' === $action ) {
			self::render_edit_page();
			return;
		}

		self::render_forms_list();
	}

	/**
	 * Forms list table.
	 */
	private static function render_forms_list() {
		$forms   = Sobiforms_Form_Repository::get_all();
		$add_url = self::new_form_blank_url();
		?>
		<div class="wrap sobiforms-admin-list sobiforms-forms-list">

			<form
				method="post"
				enctype="multipart/form-data"
				action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				class="sobiforms-forms-list__import-form"
				id="sobiforms-import-form"
				hidden
			>
				<input type="hidden" name="action" value="sobiforms_import_form" />
				<?php wp_nonce_field( 'sobiforms_import_form' ); ?>
				<input
					type="file"
					id="sobiforms-import-file"
					name="sobiforms_import_file"
					accept=".json,application/json"
				/>
			</form>

			<div class="sobiforms-forms-list__header">
				<h1 class="sobiforms-forms-list__title"><?php esc_html_e( 'Forms', 'sobi-forms' ); ?></h1>
				<div class="sobiforms-forms-list__header-actions">
					<button type="button" class="button button-secondary sobiforms-button" id="sobiforms-import-trigger"><?php esc_html_e( 'Import', 'sobi-forms' ); ?></button>
					<a href="<?php echo esc_url( $add_url ); ?>" class="button button-primary sobiforms-button sobiforms-forms-list__add-btn">
						<?php Sobiforms_Admin_Icons::render( 'plus', array( 'size' => 16 ) ); ?>
						<span><?php esc_html_e( 'Add Form', 'sobi-forms' ); ?></span>
					</a>
				</div>
			</div>

			<?php if ( empty( $forms ) ) : ?>
				<p class="sobiforms-forms-list__empty" data-sobiforms-forms-empty><?php esc_html_e( 'No forms yet.', 'sobi-forms' ); ?></p>
			<?php else : ?>
				<div class="sobiforms-forms-list__card">
				<div class="sobiforms-forms-list__toolbar">
					<div class="sobiforms-admin-search sobiforms-forms-list__search">
						<label class="screen-reader-text" for="sobiforms-forms-search"><?php esc_html_e( 'Search forms', 'sobi-forms' ); ?></label>
						<span class="sobiforms-admin-search__icon" aria-hidden="true">
							<?php Sobiforms_Admin_Icons::render( 'search', array( 'size' => 16 ) ); ?>
						</span>
						<input
							type="search"
							id="sobiforms-forms-search"
							class="sobiforms-admin-search__input"
							value=""
							placeholder="<?php esc_attr_e( 'Search', 'sobi-forms' ); ?>"
							autocomplete="off"
							spellcheck="false"
						/>
					</div>
				</div>
				<p class="sobiforms-forms-list__empty" data-sobiforms-forms-empty-search hidden>
					<?php esc_html_e( 'No forms match your search.', 'sobi-forms' ); ?>
				</p>
				<div class="sobiforms-forms-list__panel" data-sobiforms-forms-list>
					<table class="sobiforms-forms-list__table">
						<thead>
							<tr>
								<th scope="col" class="sobiforms-forms-list__col sobiforms-forms-list__col--check">
									<label class="sobiforms-forms-list__tick">
										<input
											type="checkbox"
											data-sobiforms-forms-select-all
											aria-label="<?php esc_attr_e( 'Select visible forms', 'sobi-forms' ); ?>"
										/>
										<?php self::render_forms_list_tick_box(); ?>
									</label>
								</th>
								<th scope="col" class="sobiforms-forms-list__col sobiforms-forms-list__col--title"><?php esc_html_e( 'Title', 'sobi-forms' ); ?></th>
								<th scope="col" class="sobiforms-forms-list__col sobiforms-forms-list__col--status"><?php esc_html_e( 'Status', 'sobi-forms' ); ?></th>
								<th scope="col" class="sobiforms-forms-list__col sobiforms-forms-list__col--shortcode"><?php esc_html_e( 'Shortcode', 'sobi-forms' ); ?></th>
								<th scope="col" class="sobiforms-forms-list__col sobiforms-forms-list__col--updated"><?php esc_html_e( 'Updated', 'sobi-forms' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $forms as $form ) : ?>
								<?php
								$edit_url = admin_url( 'admin.php?page=sobiforms-forms&action=edit&sobiforms_form_id=' . $form['id'] );
								$dup_url  = wp_nonce_url(
									self::forms_list_url( array( 'sobiforms_duplicate_form' => $form['id'] ) ),
									'sobiforms_duplicate_form'
								);
								$export_url = wp_nonce_url(
									admin_url(
										'admin-post.php?action=sobiforms_export_form&form_id=' . (int) $form['id']
									),
									'sobiforms_export_form'
								);
								$shortcode     = '[sobiforms id="' . (int) $form['id'] . '"]';
								$status        = Sobiforms_Form_Repository::get_availability_status( $form );
								$updated_raw   = (string) ( $form['updated_at'] ?? '' );
								$updated_label = Sobiforms_Admin::format_locale_date( $updated_raw );
								$search_blob   = strtolower(
									trim(
										implode(
											' ',
											array_filter(
												array(
													(string) $form['title'],
													(string) ( $form['slug'] ?? '' ),
													(string) (int) $form['id'],
													$shortcode,
													(string) ( $status['label'] ?? '' ),
													$updated_label,
												)
											)
										)
									)
								);
								?>
								<tr
									class="sobiforms-forms-list__row"
									data-sobiforms-form-row
									data-id="<?php echo esc_attr( (string) (int) $form['id'] ); ?>"
									data-search="<?php echo esc_attr( $search_blob ); ?>"
									data-dup-url="<?php echo esc_url( $dup_url ); ?>"
									data-export-url="<?php echo esc_url( $export_url ); ?>"
								>
									<td class="sobiforms-forms-list__cell sobiforms-forms-list__cell--check">
										<label class="sobiforms-forms-list__tick">
											<input
												type="checkbox"
												data-sobiforms-forms-select
												aria-label="<?php echo esc_attr( sprintf( /* translators: %s: form title. */ __( 'Select %s', 'sobi-forms' ), (string) $form['title'] ) ); ?>"
											/>
											<?php self::render_forms_list_tick_box(); ?>
										</label>
									</td>
									<td class="sobiforms-forms-list__cell sobiforms-forms-list__cell--title" data-colname="<?php esc_attr_e( 'Title', 'sobi-forms' ); ?>">
										<a class="sobiforms-forms-list__row-title" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $form['title'] ); ?></a>
									</td>
									<td class="sobiforms-forms-list__cell sobiforms-forms-list__cell--status" data-colname="<?php esc_attr_e( 'Status', 'sobi-forms' ); ?>">
										<span
											class="sobiforms-forms-list__status sobiforms-forms-list__status--<?php echo esc_attr( $status['slug'] ); ?>"
											<?php if ( ! empty( $status['detail'] ) ) : ?>
												title="<?php echo esc_attr( $status['detail'] ); ?>"
											<?php endif; ?>
										>
											<?php echo esc_html( $status['label'] ); ?>
										</span>
									</td>
									<td class="sobiforms-forms-list__cell sobiforms-forms-list__cell--shortcode" data-colname="<?php esc_attr_e( 'Shortcode', 'sobi-forms' ); ?>">
										<span class="sobiforms-forms-list__shortcode">
											<code><?php echo esc_html( $shortcode ); ?></code>
											<span
												class="sobiforms-settings-action-tip"
												data-tooltip="<?php echo esc_attr( __( 'Copy shortcode', 'sobi-forms' ) ); ?>"
											>
												<button
													type="button"
													class="sobiforms-copy-shortcode-btn"
													data-copy="<?php echo esc_attr( $shortcode ); ?>"
													aria-label="<?php esc_attr_e( 'Copy shortcode', 'sobi-forms' ); ?>"
												>
													<?php Sobiforms_Admin_Icons::render( 'copy', array( 'size' => 12 ) ); ?>
												</button>
											</span>
										</span>
									</td>
									<td class="sobiforms-forms-list__cell sobiforms-forms-list__cell--updated" data-colname="<?php esc_attr_e( 'Updated', 'sobi-forms' ); ?>">
										<?php if ( '' !== $updated_label ) : ?>
											<time
												class="sobiforms-forms-list__updated"
												datetime="<?php echo esc_attr( mysql2date( 'c', $updated_raw ) ); ?>"
											>
												<?php echo esc_html( $updated_label ); ?>
											</time>
										<?php else : ?>
											—
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<nav
						class="sobiforms-forms-list__pager"
						data-sobiforms-forms-pager
						aria-label="<?php esc_attr_e( 'Forms list pagination', 'sobi-forms' ); ?>"
						hidden
					></nav>
				</div>
				</div>
				<div
					class="sobiforms-forms-bulk"
					data-sobiforms-forms-bulk
					hidden
					role="toolbar"
					aria-label="<?php esc_attr_e( 'Form actions', 'sobi-forms' ); ?>"
				>
					<div class="sobiforms-forms-bulk__bar">
						<p class="sobiforms-forms-bulk__count" data-sobiforms-forms-bulk-count></p>
						<button type="button" class="sobiforms-forms-bulk__action" data-sobiforms-forms-bulk-action="duplicate" hidden>
							<?php esc_html_e( 'Duplicate', 'sobi-forms' ); ?>
						</button>
						<button type="button" class="sobiforms-forms-bulk__action" data-sobiforms-forms-bulk-action="export" hidden>
							<?php esc_html_e( 'Export form JSON', 'sobi-forms' ); ?>
						</button>
						<button type="button" class="sobiforms-forms-bulk__action" data-sobiforms-forms-bulk-action="delete" hidden>
							<?php esc_html_e( 'Delete', 'sobi-forms' ); ?>
						</button>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Rounded checkbox face for the forms list (matches Sobi Redirects / inbox).
	 */
	private static function render_forms_list_tick_box() {
		echo '<span class="sobiforms-forms-list__tick-box" aria-hidden="true">';
		Sobiforms_Admin_Icons::render( 'check', array( 'size' => 12 ) );
		echo '</span>';
	}

	/**
	 * Form edit screen with builder.
	 */
	private static function render_edit_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing and flash notices.
		$form_id = isset( $_GET['sobiforms_form_id'] ) ? absint( $_GET['sobiforms_form_id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$form    = $form_id ? Sobiforms_Form_Repository::get_by_id( $form_id ) : null;
		$is_new  = ! $form_id;

		if ( $form_id && ! $form ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Form not found.', 'sobi-forms' ) . '</p></div>';
			return;
		}

		$defaults = array(
			'title'            => '',
			'recipient_email'  => $is_new ? Sobiforms_Form_Repository::default_creator_recipient_email() : '',
			'success_message'  => __( 'Thank you! Your message has been sent.', 'sobi-forms' ),
			'error_message'    => __( 'Something went wrong. Please try again.', 'sobi-forms' ),
			'success_action'   => Sobiforms_Form_Repository::SUCCESS_ACTION_MSG,
			'redirect_page_id' => 0,
			'fields'           => array(),
			'slug'               => '',
			'id'                 => 0,
			'submit_button_text' => Sobiforms_Form_Repository::default_submit_button_text(),
			'save_submissions'   => 1,
			'retention_days'     => 0,
			'paused'             => 0,
			'close_enabled'      => 0,
			'close_at'           => '',
			'close_limit_enabled' => 0,
			'close_limit'        => 0,
			'submission_count'   => 0,
			'unavailable_message' => '',
			'require_login'          => 0,
			'login_required_message' => '',
			'send_confirmation_email' => 0,
			'confirmation_email_field_id' => '');

		$form     = $form ? array_merge( $defaults, $form ) : $defaults;
		if ( $is_new ) {
			self::apply_template_query_to_form( $form );
		}
		$fields    = wp_json_encode( $form['fields'] );
		$has_build = file_exists( SOBIFORMS_PATH . 'build/admin-builder/index.tsx.js' );
		?>
		<div class="sobiforms-form-edit">
			<?php // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Flash notice query args after redirect. ?>
			<?php if ( isset( $_GET['error'] ) ) : ?>
				<?php
				$error_code = sanitize_key( wp_unslash( $_GET['error'] ) );
				if ( 'invalid_email' === $error_code ) :
					?>
					<div class="notice notice-error is-dismissible">
						<p><?php esc_html_e( 'Could not save form. Enter valid recipient email addresses (separate multiple with commas or semicolons).', 'sobi-forms' ); ?></p>
					</div>
				<?php elseif ( 'invalid_redirect' === $error_code ) : ?>
					<div class="notice notice-error is-dismissible">
						<p><?php esc_html_e( 'Could not save form. Select a published page to redirect to, or switch back to success message.', 'sobi-forms' ); ?></p>
					</div>
				<?php elseif ( 'invalid_close' === $error_code ) : ?>
					<div class="notice notice-error is-dismissible">
						<p><?php esc_html_e( 'Could not save form. Set a valid close date and time, or disable auto-close.', 'sobi-forms' ); ?></p>
					</div>
				<?php elseif ( 'invalid_limit' === $error_code ) : ?>
					<div class="notice notice-error is-dismissible">
						<p><?php esc_html_e( 'Could not save form. Enter a maximum submission count of at least 1, or disable the submission limit.', 'sobi-forms' ); ?></p>
					</div>
				<?php else : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not save form. Check required fields.', 'sobi-forms' ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>
			<?php // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( ! $has_build ) : ?>
				<div class="notice notice-error">
					<p>
						<?php
						esc_html_e(
							'Form builder assets are missing. Run npm install && npm run build in the plugin directory.',
							'sobi-forms'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" id="sobiforms-form-builder-form">
				<?php wp_nonce_field( 'sobiforms_save_form', 'sobiforms_form_nonce' ); ?>
				<input type="hidden" name="sobiforms_save_form" value="1" />
				<input type="hidden" name="sobiforms_form_id" value="<?php echo esc_attr( $form_id ); ?>" />
				<input type="hidden" name="sobiforms_fields_json" id="sobiforms-fields-json" value="<?php echo esc_attr( $fields ); ?>" />
				<input type="hidden" name="sobiforms_submission_actions" id="sobiforms-submission-actions" value="" />
				<input type="hidden" name="sobiforms_automations" id="sobiforms-automations" value="" />

				<div id="sobiforms-builder-root" class="sobiforms-builder-app"></div>
			</form>
		</div>
		<?php
	}
}
