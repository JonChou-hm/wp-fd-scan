<?php

class WPCSP_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'wpcsp_widget';
	}

	public function get_title() {
		return esc_html__('Copysafe PDF Protection', 'wp-copysafe-pdf');
	}

	public function get_icon() {
		return 'eicon-code';
	}

	public function get_categories() {
		return ['basic'];
	}

	protected function render() {
		$settings = $this->get_settings_for_display();

		$name = empty($settings['wpcsp_name']) ? '' : $settings['wpcsp_name'];
		$bgwidth = empty($settings['wpcsp_bgwidth']) ? '' : $settings['wpcsp_bgwidth'];
		$bgheight = empty($settings['wpcsp_bgheight']) ? '' : $settings['wpcsp_bgheight'];
		$background = empty($settings['wpcsp_background']) ? '' : $settings['wpcsp_background'];

		if(\Elementor\Plugin::$instance->editor->is_edit_mode())
		{
			?>
			<p><strong><?php echo esc_html__('Copysafe PDF Protection', 'wp-copysafe-pdf'); ?></strong></p>
			<p>
				<?php echo esc_html('Name:', 'wp-copysafe-pdf'); ?> <span><?php echo esc_html($name); ?></span><br />
				<?php echo esc_html('Viewer Width:', 'wp-copysafe-pdf'); ?> <span><?php echo esc_html($bgwidth); ?></span><br />
				<?php echo esc_html('Viewer Height:', 'wp-copysafe-pdf'); ?> <span><?php echo esc_html($bgheight); ?></span><br />
				<?php echo esc_html('Background:', 'wp-copysafe-pdf'); ?> <span><?php echo esc_html($background); ?></span><br />
			</p>
			<?php
		}
		else
		{
			if( ! empty($name))
			{
				?>[copysafepdf
					name="<?php echo esc_attr($name); ?>"
					bgwidth="<?php echo esc_attr($bgwidth); ?>"
					bgheight="<?php echo esc_attr($bgheight); ?>"
					background="<?php echo esc_attr($background); ?>"]
				<?php
			}
		}
	}

	protected function content_template()
	{
		?>
		<p><strong><?php echo esc_html__('Copysafe PDF Protection', 'wp-copysafe-pdf'); ?></strong></p>
		<p>
			<?php echo esc_html__('Name:', 'wp-copysafe-pdf'); ?> <span>{{ settings.wpcsp_name }}</span><br />
			<?php echo esc_html__('Viewer Width:', 'wp-copysafe-pdf'); ?> <span>{{ settings.wpcsp_bgwidth }}</span><br />
			<?php echo esc_html__('Viewer Height:', 'wp-copysafe-pdf'); ?> <span>{{ settings.wpcsp_bgheight }}</span><br />
			<?php echo esc_html__('Background:', 'wp-copysafe-pdf'); ?> <span>{{ settings.wpcsp_background }}</span><br />
		</p>
		<?php
	}

	protected function register_controls()
	{
		$this->start_controls_section(
			'selection_title',
			[
				'label' => esc_html__('Copysafe PDF Protection', 'wp-copysafe-pdf'),
				'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
			]
		);

		$this->add_control(
			'wpcsp_action',
			[
				'label' => esc_html__('File selection', 'wp-copysafe-pdf'),
				'text' => esc_html__('Select File', 'wp-copysafe-pdf'),
				'type' => \Elementor\Controls_Manager::BUTTON,
				'event' => 'copysafe-pdf:editor:modal',
			]
		);

		$this->add_control(
			'wpcsp_name',
			[
				'label' => esc_html__('File ID', 'wp-copysafe-pdf'),
				'type' => \Elementor\Controls_Manager::TEXT,
				'placeholder' => esc_html__('File ID', 'wp-copysafe-pdf'),
				'ai' => false,
			]
		);

		$this->add_control(
			'wpcsp_bgwidth',
			[
				'label' => esc_html__('Viewer Width', 'wp-copysafe-pdf'),
				'type' => \Elementor\Controls_Manager::TEXT,
				'ai' => false,
			]
		);

		$this->add_control(
			'wpcsp_bgheight',
			[
				'label' => esc_html__('Viewer Height', 'wp-copysafe-pdf'),
				'type' => \Elementor\Controls_Manager::TEXT,
				'ai' => false,
			]
		);

		$this->add_control(
			'wpcsp_background',
			[
				'label' => esc_html__('Background', 'wp-copysafe-pdf'),
				'type' => \Elementor\Controls_Manager::TEXT,
				'ai' => false,
			]
		);

		$this->end_controls_section();
	}
}