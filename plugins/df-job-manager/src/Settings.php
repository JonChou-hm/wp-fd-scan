<?php
namespace DF_JOB_MANAGER;

use CMB2_Boxes;

/**
 * Settings Class
 */
class Settings {

	protected $container;

	public function __construct($container) {
		$this->container = $container;
	}

	public function register_main_options_metabox() {
		/**
		 * Registers main options page menu item and form.
		 */
		$args = array(
			'id' => 'df_job_manager_options_page',
			'title' => 'Settings',
			'object_types' => array('options-page'),
			'option_key' => 'df_job_manager_options',
			'tab_group' => 'df_job_manager_options',
			'tab_title' => 'Hiring Organisation',
			'parent_slug' => 'edit.php?post_type=df-job',
		);

		// 'tab_group' property is supported in > 2.4.0.
		if (version_compare(CMB2_VERSION, '2.4.0')) {
			$args['display_cb'] = array($this->container['settings'], 'display_with_tabs');
		}

		$options = new_cmb2_box($args);

		$select_options = apply_filters('df_jobs_organization_data_sources', array());

		$options->add_field(array(
			'name' => 'Type',
			'desc' => 'Type of setting',
			'id' => 'type',
			'type' => 'radio_inline',
			'default' => 'static',
			'options' => $select_options,
		));

		$type = $this->get_org_setting_type();

		do_action('df_jobs_organization_setting_fields', $type, $options);

		$this->register_job_location_tab();
		$this->register_job_application_form_tab();
		$this->register_job_posting_defaults();

	}

	public function register_job_location_tab() {
		/**
		 * Registers main options page menu item and form.
		 */
		$args = array(
			'id' => 'df_job_manager_job_locations_page',
			'object_types' => array('options-page'),
			'parent_slug' => 'df_job_manager_options',
			'tab_group' => 'df_job_manager_options',
			'option_key' => 'df_job_manager_job_location_options',
			'tab_title' => 'Job Location',
			'menu_title' => 'Job Location',
		);

		// 'tab_group' property is supported in > 2.4.0.
		if (version_compare(CMB2_VERSION, '2.4.0')) {
			$args['display_cb'] = array($this->container['settings'], 'display_with_tabs');
		}

		$options = new_cmb2_box($args);

		$select_options = apply_filters('df_jobs_locations_data_sources', array());

		$options->add_field(array(
			'name' => 'Type',
			'desc' => 'Type of setting',
			'id' => 'type',
			'type' => 'radio_inline',
			'default' => 'default',
			'options' => $select_options,
		));

		$type = $this->get_location_setting_type();

		do_action('df_jobs_locations_setting_fields', $type, $options);
	}

	public function register_job_application_form_tab() {
		/**
		 * Registers main options page menu item and form.
		 */
		$args = array(
			'id' => 'df_job_manager_form_page',
			'object_types' => array('options-page'),
			'parent_slug' => 'df_job_manager_options',
			'tab_group' => 'df_job_manager_options',
			'option_key' => 'df_job_manager_form_options',
			'tab_title' => 'Form',
			'menu_title' => 'Form',
		);

		// 'tab_group' property is supported in > 2.4.0.
		if (version_compare(CMB2_VERSION, '2.4.0')) {
			$args['display_cb'] = array($this->container['settings'], 'display_with_tabs');
		}

		$options = new_cmb2_box($args);

		// $select_options = apply_filters('df_jobs_form_data_sources', array());

		// $options->add_field(array(
		// 	'name' => 'Type',
		// 	'desc' => 'Type of form plugin',
		// 	'id' => 'type',
		// 	'type' => 'radio_inline',
		// 	'default' => 'gf',
		// 	'options' => $select_options,
		// ));

		// $type = $this->get_form_setting_type();

		// do_action('df_jobs_form_setting_fields', $type, $options);

		$options->add_field(array(
			'name' => 'Form Page URL',
			'desc' => 'URL of the page where the application form is rendered.',
			'default' => '',
			'id' => 'url',
			'type' => 'text',
		));

		$options->add_field(array(
			'name' => 'Gravity Form ID',
			'desc' => 'ID of the gravity form used to capture application details',
			'default' => '',
			'id' => 'gf_id',
			'type' => 'text',
		));

		$options->add_field(array(
			'name' => 'Field ID',
			'desc' => 'ID of the (hidden) field which is used to store the job id.',
			'default' => '',
			'id' => 'gf_field_id',
			'type' => 'text',
		));

	}
public function register_job_posting_defaults() {
		/**
		 * Registers main options page menu item and form.
		 */
		$args = array(
			'id' => 'df_job_manager_job_posting_defaults_page',
			'object_types' => array('options-page'),
			'parent_slug' => 'df_job_manager_options',
			'tab_group' => 'df_job_manager_options',
			'option_key' => 'df_job_manager_job_posting_defaults_options',
			'tab_title' => 'Job Posting Defaults',
			'menu_title' => 'Job Posting Defaults',
		);

		// 'tab_group' property is supported in > 2.4.0.
		if (version_compare(CMB2_VERSION, '2.4.0')) {
			$args['display_cb'] = array($this->container['settings'], 'display_with_tabs');
		}

		$options = new_cmb2_box($args);

		$employment_types = $this->container['job']->get_employment_types(true);


		$options->add_field(array(
			'name' => 'Employment Type',
			'desc' => 'Type of employment (e.g. full-time, part-time, contract, temporary, seasonal, internship).',
			'id' => 'employment_type',
			'type' => 'select',
			'default' => '',
			'options' => $employment_types,
		));

		$salary_duration_types = $this->container['job']->get_salary_duration_types(true);

		$options->add_field(array(
			'name' => 'Salary Duration Type',
			'desc' => 'Duration of Salary (e.g) hour, day, week, two weeks, month, year).',
			'id' => 'salary_duration',
			'type' => 'select',
			'default' => '',
			'options' => $salary_duration_types,
		));



		$options->add_field(array(
			'name' => 'Default Currency',
			'desc' => 'Select the default currency for salary.',
			'id' => 'default_currency',
			'type' => 'select',
			'default' => '',
			'options' => array_merge([''  => 'Select One'], Currencies::get()),
		));



	}

/**
 * A CMB2 options-page display callback override which adds tab navigation among
 * CMB2 options pages which share this same display callback.
 *
 * @param CMB2_Options_Hookup $cmb_options The CMB2_Options_Hookup object.
 */
	public function display_with_tabs($cmb_options) {
		$tabs = $this->options_page_tabs($cmb_options);
		?>
	<div class="wrap cmb2-options-page option-<?php echo $cmb_options->option_key; ?>">
		<?php if (get_admin_page_title()): ?>
			<h2><?php echo wp_kses_post(get_admin_page_title()); ?></h2>
		<?php endif;?>
		<h2 class="nav-tab-wrapper">
			<?php foreach ($tabs as $option_key => $tab_title): ?>
				<a class="nav-tab<?php if (isset($_GET['page']) && $option_key === $_GET['page']): ?> nav-tab-active<?php endif;?>" href="<?php menu_page_url($option_key);?>"><?php echo wp_kses_post($tab_title); ?></a>
			<?php endforeach;?>
		</h2>
		<form class="cmb-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="POST" id="<?php echo $cmb_options->cmb->cmb_id; ?>" enctype="multipart/form-data" encoding="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr($cmb_options->option_key); ?>">
			<?php $cmb_options->options_page_metabox();?>
			<?php submit_button(esc_attr($cmb_options->cmb->prop('save_button')), 'primary', 'submit-cmb');?>
		</form>
	</div>
	<?php
}

/**
 * Gets navigation tabs array for CMB2 options pages which share the given
 * display_cb param.
 *
 * @param CMB2_Options_Hookup $cmb_options The CMB2_Options_Hookup object.
 *
 * @return array Array of tab information.
 */
	function options_page_tabs($cmb_options) {
		$tab_group = $cmb_options->cmb->prop('tab_group');
		$tabs = array();

		foreach (CMB2_Boxes::get_all() as $cmb_id => $cmb) {
			if ($tab_group === $cmb->prop('tab_group')) {
				$tabs[$cmb->options_page_keys()[0]] = $cmb->prop('tab_title')
				? $cmb->prop('tab_title')
				: $cmb->prop('title');
			}
		}

		return $tabs;
	}

	public function get_job_posting_defaults(){
		return get_option('df_job_manager_job_posting_defaults_options', array());
	}

	public function get_form_setting_type() {
		$form_options = get_option('df_job_manager_form_options', array());

		return isset($form_options['type']) ? $form_options['type'] : 'gf';
	}

	public function get_form_url($id) {
		$form_options = get_option('df_job_manager_form_options', array());
		if (!isset($form_options['url'])) {
			$form_options['url'] = '';
		}

		$url = $form_options['url'];

		if (empty($url)) {
			$url = get_permalink($id);
		}

		$this->container['job_application']->reset_query_params();
		apply_filters('df_job_application_query_params', $id, $this->container['job_application']);
		$this->container['job_application']->add_query_param('job_id', $id);
		$params = $this->container['job_application']->get_query_params();
		$marshalled_params = http_build_query($params);

		if (strpos($url, '?') !== FALSE) {
			$url .= '&' . $marshalled_params;
		} else {
			$url .= '?' . $marshalled_params;
		}

		$url = apply_filters('df_job_application_url', $url, $id);

		return $url;
	}

	public function get_org_setting_type() {
		$organization_options = get_option('df_job_manager_options', array());

		return isset($organization_options['type']) ? $organization_options['type'] : 'static';
	}

	public function get_location_setting_type() {
		$location_options = get_option('df_job_manager_job_location_options', array());

		return isset($location_options['type']) ? $location_options['type'] : 'default';
	}

}