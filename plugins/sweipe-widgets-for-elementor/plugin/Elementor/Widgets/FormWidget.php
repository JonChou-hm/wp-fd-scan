<?php
/**
 * Form Widget
 *
 * Elementor widget for creating forms.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Forms\Module as FormsModule;
use MobiusStudio\SweipeWidgets\Forms\Classes\HoneypotHandler;
use MobiusStudio\SweipeWidgets\Forms\Fields\UploadField;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class FormWidget
 *
 * Form widget for Elementor.
 */
class FormWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-form';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Form', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-form-horizontal';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'form', 'contact', 'email', 'subscribe', 'newsletter' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		// Content Tab.
		$this->register_fields_section();
		$this->register_submit_section();
		$this->register_actions_section();
		$this->register_email_section();
		$this->register_redirect_section();
		$this->register_webhook_section();
		$this->register_messages_section();
		$this->register_steps_section();

		// Style Tab.
		$this->register_form_style_section();
		$this->register_field_style_section();
		$this->register_label_style_section();
		$this->register_button_style_section();
		$this->register_messages_style_section();
		$this->register_steps_style_section();
	}

	/**
	 * Get field types for select control.
	 *
	 * @return array<string, string>
	 */
	private function get_field_types(): array {
		return array(
			'text'       => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
			'email'      => esc_html__( 'Email', 'sweipe-widgets-for-elementor' ),
			'textarea'   => esc_html__( 'Textarea', 'sweipe-widgets-for-elementor' ),
			'url'        => esc_html__( 'URL', 'sweipe-widgets-for-elementor' ),
			'tel'        => esc_html__( 'Tel', 'sweipe-widgets-for-elementor' ),
			'password'   => esc_html__( 'Password', 'sweipe-widgets-for-elementor' ),
			'number'     => esc_html__( 'Number', 'sweipe-widgets-for-elementor' ),
			'select'     => esc_html__( 'Select', 'sweipe-widgets-for-elementor' ),
			'radio'      => esc_html__( 'Radio', 'sweipe-widgets-for-elementor' ),
			'checkbox'   => esc_html__( 'Checkbox', 'sweipe-widgets-for-elementor' ),
			'date'       => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
			'time'       => esc_html__( 'Time', 'sweipe-widgets-for-elementor' ),
			'upload'     => esc_html__( 'File Upload', 'sweipe-widgets-for-elementor' ),
			'acceptance' => esc_html__( 'Acceptance', 'sweipe-widgets-for-elementor' ),
			'hidden'     => esc_html__( 'Hidden', 'sweipe-widgets-for-elementor' ),
			'html'       => esc_html__( 'HTML', 'sweipe-widgets-for-elementor' ),
			'step'       => esc_html__( 'Step', 'sweipe-widgets-for-elementor' ),
		);
	}

	/**
	 * Register form fields section.
	 *
	 * @return void
	 */
	private function register_fields_section(): void {
		$this->start_controls_section(
			'section_form_fields',
			array(
				'label' => esc_html__( 'Form Fields', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'form_name',
			array(
				'label'   => esc_html__( 'Form Name', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Contact Form', 'sweipe-widgets-for-elementor' ),
			)
		);

		// #588: a search strip — one row of divided fields with a leading icon each and an
		// icon submit — is the shape every "find a slot / a route / a table" card takes, and
		// it was hand-built markup that did nothing. It is the same form with another layout.
		$this->add_control(
			'form_layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''      => esc_html__( 'Stacked', 'sweipe-widgets-for-elementor' ),
					'strip' => esc_html__( 'Search strip', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'field_type',
			array(
				'label'   => esc_html__( 'Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'text',
				'options' => $this->get_field_types(),
			)
		);

		$repeater->add_control(
			'field_label',
			array(
				'label'   => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '',
			)
		);

		// #588: a leading glyph beside the label, drawn from the icon library.
		$repeater->add_control(
			'field_icon',
			array(
				'label'     => esc_html__( 'Leading icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'condition' => array(
					'field_type!' => array( 'hidden', 'html', 'step', 'acceptance' ),
				),
			)
		);

		$repeater->add_control(
			'placeholder',
			array(
				'label'       => esc_html__( 'Placeholder', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'An example value ("Jane Kowalski", "you@company.com"). Leave it empty on a labelled field — a placeholder that repeats the label says the same word twice and disappears the moment the visitor starts typing. On a select this is the empty first option ("Choose a city"); leave it empty and the field opens on its default answer instead.', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'condition'   => array(
					'field_type!' => array( 'radio', 'checkbox', 'acceptance', 'hidden', 'html', 'step', 'upload' ),
				),
			)
		);

		$repeater->add_control(
			'label_hidden',
			array(
				'label'       => esc_html__( 'Hide Label', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Keeps the label in the markup for screen readers but takes it off the page — for a field whose placeholder already names it.', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SWITCHER,
				'default'     => '',
				'condition'   => array(
					'field_type!' => array( 'hidden', 'html', 'step' ),
				),
			)
		);

		$repeater->add_control(
			'required',
			array(
				'label'        => esc_html__( 'Required', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array(
					'field_type!' => array( 'hidden', 'html', 'step' ),
				),
			)
		);

		$repeater->add_control(
			'custom_id',
			array(
				'label'       => esc_html__( 'Field ID', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'description' => esc_html__( 'Use only lowercase letters, numbers, and underscores.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'field_type!' => array( 'html', 'step' ),
				),
			)
		);

		$repeater->add_control(
			'field_value',
			array(
				'label'       => esc_html__( 'Default Value', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				// #542: a select answers with this one already chosen. Elementor drops a control
				// whose condition fails from the rendered settings, so excluding 'select' here
				// blanked the value at render even when the page had stored it.
				'description' => esc_html__( 'On a select, the option value that is chosen when the page opens.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'field_type!' => array( 'radio', 'checkbox', 'upload', 'html', 'step' ),
				),
			)
		);

		// Field options for select, radio, checkbox.
		$repeater->add_control(
			'field_options',
			array(
				'label'       => esc_html__( 'Options', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'description' => esc_html__( 'Enter each option in a separate line. Use value|label format for custom values.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'field_type' => array( 'select', 'radio', 'checkbox' ),
				),
			)
		);

		/* #550. A text field can carry a list to type against — airports, cities,
		 * branches, whatever the form is about. The list is the widget's, not the
		 * browser's: a `<datalist>` cannot be styled and renders differently in every
		 * browser, so the field is a combobox with its own listbox. One entry per line;
		 * whatever precedes ` · ` is the short code the visitor may type instead of
		 * the name (`LIS · Lisbon, Humberto Delgado`). */
		$repeater->add_control(
			'field_suggestions',
			array(
				'label'       => esc_html__( 'Suggestions', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'description' => esc_html__( 'One per line. The field offers these while typing; `CODE · Name` lets the code be typed too.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'field_type' => 'text',
				),
			)
		);

		/* #550. The browser's own date control is a different control in every
		 * browser and cannot be styled in any of them. The widget draws its own
		 * calendar; `native` is there for a form that must keep the platform picker. */
		$repeater->add_control(
			'date_picker',
			array(
				'label'     => esc_html__( 'Date control', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'calendar',
				'options'   => array(
					'calendar' => esc_html__( 'Calendar (styled)', 'sweipe-widgets-for-elementor' ),
					'native'   => esc_html__( 'Browser default', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'field_type' => 'date',
				),
			)
		);

		$repeater->add_control(
			'date_range',
			array(
				'label'        => esc_html__( 'Pick a range', 'sweipe-widgets-for-elementor' ),
				'description'  => esc_html__( 'Two dates — an outbound and a return. The value is sent as start/end.', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array(
					'field_type'  => 'date',
					'date_picker' => 'calendar',
				),
			)
		);

		$repeater->add_control(
			'date_past',
			array(
				'label'        => esc_html__( 'Allow past dates', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'field_type'  => 'date',
					'date_picker' => 'calendar',
				),
			)
		);

		// Allow multiple for select.
		$repeater->add_control(
			'allow_multiple',
			array(
				'label'        => esc_html__( 'Allow Multiple', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'condition'    => array(
					'field_type' => 'select',
				),
			)
		);

		// Textarea rows.
		$repeater->add_control(
			'rows',
			array(
				'label'     => esc_html__( 'Rows', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 4,
				'min'       => 1,
				'max'       => 20,
				'condition' => array(
					'field_type' => 'textarea',
				),
			)
		);

		// Number field controls.
		$repeater->add_control(
			'number_min',
			array(
				'label'     => esc_html__( 'Min Value', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'condition' => array(
					'field_type' => 'number',
				),
			)
		);

		$repeater->add_control(
			'number_max',
			array(
				'label'     => esc_html__( 'Max Value', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'condition' => array(
					'field_type' => 'number',
				),
			)
		);

		// File upload controls.
		$repeater->add_control(
			'file_types',
			array(
				'label'       => esc_html__( 'Allowed File Types', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'jpg,jpeg,png,gif,pdf',
				'description' => esc_html__( 'Comma-separated list of allowed file extensions.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'field_type' => 'upload',
				),
			)
		);

		$repeater->add_control(
			'max_file_size',
			array(
				'label'       => esc_html__( 'Max File Size (MB)', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 5,
				'min'         => 1,
				'max'         => 100,
				'condition'   => array(
					'field_type' => 'upload',
				),
			)
		);

		$repeater->add_control(
			'allow_multiple_upload',
			array(
				'label'        => esc_html__( 'Allow Multiple Files', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'condition'    => array(
					'field_type' => 'upload',
				),
			)
		);

		// Acceptance field text.
		$repeater->add_control(
			'acceptance_text',
			array(
				'label'     => esc_html__( 'Acceptance Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXTAREA,
				'default'   => esc_html__( 'I agree to the terms and conditions.', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'field_type' => 'acceptance',
				),
			)
		);

		// HTML field content.
		$repeater->add_control(
			'html_content',
			array(
				'label'     => esc_html__( 'HTML Content', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::WYSIWYG,
				'condition' => array(
					'field_type' => 'html',
				),
			)
		);

		// Step field controls.
		$repeater->add_control(
			'step_label',
			array(
				'label'     => esc_html__( 'Step Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'condition' => array(
					'field_type' => 'step',
				),
			)
		);

		$repeater->add_control(
			'prev_button_text',
			array(
				'label'     => esc_html__( 'Previous Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Previous', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'field_type' => 'step',
				),
			)
		);

		$repeater->add_control(
			'next_button_text',
			array(
				'label'     => esc_html__( 'Next Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Next', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'field_type' => 'step',
				),
			)
		);

		/* Field width.
		 *
		 * #412, found by #411's settings sweep. This was `add_responsive_control`, which promises
		 * a per-breakpoint width the renderer cannot deliver: `get_width_class()` reads a flat
		 * `$field['width']` and maps it to one class, so `width_tablet` and `width_mobile` were
		 * stored and emitted by nothing — 122 rows across every shipped demo wrote
		 * `width_mobile => '100'` and got their phone width from form.css's unconditional
		 * `@media (max-width: 767px)` instead. A control that names a breakpoint and is then
		 * ignored reads as documentation (#410's `sub_bar_height`, one widget along). Made
		 * non-responsive: the phone behaviour is a stylesheet decision and does not want a knob. */
		$repeater->add_control(
			'width',
			array(
				'label'   => esc_html__( 'Column Width', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '100',
				'options' => array(
					'100' => '100%',
					'80'  => '80%',
					'75'  => '75%',
					'66'  => '66%',
					'50'  => '50%',
					'33'  => '33%',
					'25'  => '25%',
					'20'  => '20%',
				),
			)
		);

		$repeater->add_control(
			'css_classes',
			array(
				'label' => esc_html__( 'CSS Classes', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::TEXT,
			)
		);

		$this->add_control(
			'form_fields',
			array(
				'label'       => esc_html__( 'Fields', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'field_type'  => 'text',
						'field_label' => esc_html__( 'Name', 'sweipe-widgets-for-elementor' ),
						'placeholder' => esc_html__( 'Your name', 'sweipe-widgets-for-elementor' ),
						'required'    => 'yes',
						'custom_id'   => 'name',
						'width'       => '50',
					),
					array(
						'field_type'  => 'email',
						'field_label' => esc_html__( 'Email', 'sweipe-widgets-for-elementor' ),
						'placeholder' => esc_html__( 'your@email.com', 'sweipe-widgets-for-elementor' ),
						'required'    => 'yes',
						'custom_id'   => 'email',
						'width'       => '50',
					),
					array(
						'field_type'  => 'textarea',
						'field_label' => esc_html__( 'Message', 'sweipe-widgets-for-elementor' ),
						'placeholder' => esc_html__( 'Your message', 'sweipe-widgets-for-elementor' ),
						'required'    => 'yes',
						'custom_id'   => 'message',
						'rows'        => 4,
						'width'       => '100',
					),
				),
				'title_field' => '{{{ field_label || field_type }}}',
			)
		);

		$this->add_control(
			'show_labels',
			array(
				'label'        => esc_html__( 'Show Labels', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'mark_required',
			array(
				'label'        => esc_html__( 'Mark Required Fields', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register submit button section.
	 *
	 * @return void
	 */
	private function register_submit_section(): void {
		$this->start_controls_section(
			'section_submit_button',
			array(
				'label' => esc_html__( 'Submit Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'   => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Submit', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_loading_text',
			array(
				'label'   => esc_html__( 'Loading Text', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Sending...', 'sweipe-widgets-for-elementor' ),
			)
		);

		// #588: the submit can carry a glyph, and be the glyph alone — the text stays as the
		// button's accessible name.
		$this->add_control(
			'button_icon',
			array(
				'label' => esc_html__( 'Button icon', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::ICONS,
			)
		);

		$this->add_control(
			'button_icon_only',
			array(
				'label'        => esc_html__( 'Icon only', 'sweipe-widgets-for-elementor' ),
				'description'  => esc_html__( 'Show just the icon; the button text becomes its accessible name.', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'button_icon[value]!' => '' ),
			)
		);

		$this->add_responsive_control(
			'button_width',
			array(
				'label'   => esc_html__( 'Button Width', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''    => esc_html__( 'Auto', 'sweipe-widgets-for-elementor' ),
					'100' => '100%',
					'80'  => '80%',
					'75'  => '75%',
					'66'  => '66%',
					'50'  => '50%',
					'33'  => '33%',
					'25'  => '25%',
				),
			)
		);

		$this->add_responsive_control(
			'button_align',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'    => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'  => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'   => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
					'stretch' => array(
						'title' => esc_html__( 'Stretch', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-justify',
					),
				),
				'default'   => 'left',
				'selectors' => array(
					'{{WRAPPER}} [data-form-submit]' => 'justify-content: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'left'    => 'flex-start',
					'center'  => 'center',
					'right'   => 'flex-end',
					'stretch' => 'stretch',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register actions section.
	 *
	 * @return void
	 */
	private function register_actions_section(): void {
		$this->start_controls_section(
			'section_actions',
			array(
				'label' => esc_html__( 'Actions After Submit', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		// #542. A form that ASKS rather than sends: the answers go into the URL of another
		// page and the browser navigates there. Every "search" row in the demos was static
		// markup because this did not exist — four <span>s drawn to look like fields, with a
		// link where the submit button should be. A search, a filter bar and a quote lookup
		// are all this shape, and none of them wants an email.
		$this->add_control(
			'form_mode',
			array(
				'label'       => esc_html__( 'What submitting does', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'send',
				'options'     => array(
					'send'   => esc_html__( 'Sends the answers (email, webhook, redirect)', 'sweipe-widgets-for-elementor' ),
					'search' => esc_html__( 'Goes to a page with the answers in the URL', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'prefill',
			array(
				'label'        => esc_html__( 'Open on what the link said', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'A field whose ID matches a query argument opens holding it — /contact/?time=08:40 fills the field with ID "time". Off by default.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'search_action',
			array(
				'label'       => esc_html__( 'Goes to', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'default'     => array( 'url' => '' ),
				'description' => esc_html__( 'The results page. Each field arrives as a query argument named by its ID, so a field with ID "from" arrives as ?from=…', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'form_mode' => 'search' ),
			)
		);

		$this->add_control(
			'submit_actions',
			array(
				'label'       => esc_html__( 'Add Action', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => array(
					'email'    => esc_html__( 'Email', 'sweipe-widgets-for-elementor' ),
					'redirect' => esc_html__( 'Redirect', 'sweipe-widgets-for-elementor' ),
					'webhook'  => esc_html__( 'Webhook', 'sweipe-widgets-for-elementor' ),
				),
				'default'     => array( 'email' ),
				'description' => esc_html__( 'Select actions to perform after form submission.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'form_mode' => 'send' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register email action section.
	 *
	 * @return void
	 */
	private function register_email_section(): void {
		$this->start_controls_section(
			'section_email',
			array(
				'label'     => esc_html__( 'Email', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array(
					'submit_actions' => 'email',
				),
			)
		);

		$this->add_control(
			'email_to',
			array(
				'label'       => esc_html__( 'To', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => get_option( 'admin_email' ),
				'description' => esc_html__( 'Separate multiple emails with commas.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'email_subject',
			array(
				'label'   => esc_html__( 'Subject', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'New Form Submission from [site_name]', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'email_message',
			array(
				'label'       => esc_html__( 'Message', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => "[all-fields]\n\n---\nSubmitted on: [date]\nPage URL: [page_url]",
				'description' => esc_html__( 'Available shortcodes: [all-fields], [field id="field_id"], [date], [time], [page_url], [site_name]', 'sweipe-widgets-for-elementor' ),
				'rows'        => 10,
			)
		);

		$this->add_control(
			'email_from',
			array(
				'label'       => esc_html__( 'From Email', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Leave empty to use WordPress default.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'email_from_name',
			array(
				'label'   => esc_html__( 'From Name', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'email_reply_to',
			array(
				'label'       => esc_html__( 'Reply-To', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'description' => esc_html__( 'Use [field id="email"] to use the email field value.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'email_cc',
			array(
				'label' => esc_html__( 'CC', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::TEXT,
			)
		);

		$this->add_control(
			'email_bcc',
			array(
				'label' => esc_html__( 'BCC', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::TEXT,
			)
		);

		$this->add_control(
			'email_content_type',
			array(
				'label'   => esc_html__( 'Content Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'html',
				'options' => array(
					'html'  => esc_html__( 'HTML', 'sweipe-widgets-for-elementor' ),
					'plain' => esc_html__( 'Plain Text', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register redirect action section.
	 *
	 * @return void
	 */
	private function register_redirect_section(): void {
		$this->start_controls_section(
			'section_redirect',
			array(
				'label'     => esc_html__( 'Redirect', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array(
					'submit_actions' => 'redirect',
				),
			)
		);

		$this->add_control(
			'redirect_url',
			array(
				'label'       => esc_html__( 'Redirect URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com/thank-you', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Where to redirect after successful submission.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register webhook action section.
	 *
	 * @return void
	 */
	private function register_webhook_section(): void {
		$this->start_controls_section(
			'section_webhook',
			array(
				'label'     => esc_html__( 'Webhook', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array(
					'submit_actions' => 'webhook',
				),
			)
		);

		$this->add_control(
			'webhook_url',
			array(
				'label'       => esc_html__( 'Webhook URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://hooks.zapier.com/...', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Works with Zapier, Make, n8n, and other webhook services.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'webhook_advanced_data',
			array(
				'label'        => esc_html__( 'Advanced Data', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Send structured data including field types and metadata.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register messages section.
	 *
	 * @return void
	 */
	private function register_messages_section(): void {
		$this->start_controls_section(
			'section_messages',
			array(
				'label' => esc_html__( 'Messages', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'success_message',
			array(
				'label'   => esc_html__( 'Success Message', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Your message was sent successfully!', 'sweipe-widgets-for-elementor' ),
			)
		);

		/* #412, found by #411's DEAD sweep. `success_message` is read by
		 * `Forms\Classes\AjaxHandler::166`; these two were read by nothing at all — registered,
		 * defaulted, written by `el_form()` on all 21 demos, and the form showed a hard-coded
		 * English string instead. The reads are added in `AjaxHandler` with this. */
		$this->add_control(
			'error_message',
			array(
				'label'   => esc_html__( 'Error Message', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'There was an error submitting the form. Please try again.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'required_message',
			array(
				'label'   => esc_html__( 'Required Field Message', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'This field is required.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register steps settings section.
	 *
	 * @return void
	 */
	private function register_steps_section(): void {
		$this->start_controls_section(
			'section_steps',
			array(
				'label' => esc_html__( 'Multi-Step Settings', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'step_type',
			array(
				'label'   => esc_html__( 'Step Indicator', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'number',
				'options' => array(
					'none'         => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'number'       => esc_html__( 'Number', 'sweipe-widgets-for-elementor' ),
					'text'         => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
					'progress_bar' => esc_html__( 'Progress Bar', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register form style section.
	 *
	 * @return void
	 */
	private function register_form_style_section(): void {
		$this->start_controls_section(
			'section_form_style',
			array(
				'label' => esc_html__( 'Form', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// #588: the strip's own chrome. Each writes a token the stylesheet reads.
		foreach ( array(
			'strip_background'   => array( esc_html__( 'Strip background', 'sweipe-widgets-for-elementor' ), '--sweipe-form-strip-bg' ),
			'strip_border_color' => array( esc_html__( 'Strip border', 'sweipe-widgets-for-elementor' ), '--sweipe-form-strip-border' ),
			'strip_rule_color'   => array( esc_html__( 'Field divider', 'sweipe-widgets-for-elementor' ), '--sweipe-form-strip-rule' ),
			'strip_icon_color'   => array( esc_html__( 'Field icon colour', 'sweipe-widgets-for-elementor' ), '--sweipe-form-strip-icon' ),
		) as $strip_key => $strip_ctl ) {
			$this->add_control(
				$strip_key,
				array(
					'label'     => $strip_ctl[0],
					'type'      => Controls_Manager::COLOR,
					'condition' => array( 'form_layout' => 'strip' ),
					'selectors' => array(
						'{{WRAPPER}} [data-form-layout="strip"]' => $strip_ctl[1] . ': {{VALUE}};',
					),
				)
			);
		}

		$this->add_responsive_control(
			'strip_border_radius',
			array(
				'label'      => esc_html__( 'Strip radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'condition'  => array( 'form_layout' => 'strip' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-form-layout="strip"]' => '--sweipe-form-strip-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'column_gap',
			array(
				'label'      => esc_html__( 'Column Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-form-fields]' => 'column-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'row_gap',
			array(
				'label'      => esc_html__( 'Row Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-form-fields]' => 'row-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register field style section.
	 *
	 * @return void
	 */
	private function register_field_style_section(): void {
		$this->start_controls_section(
			'section_field_style',
			array(
				'label' => esc_html__( 'Fields', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'field',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-field-input]'
		);

		$this->add_color_control(
			'field_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-field-input]'
		);

		$this->add_color_control(
			'field_placeholder_color',
			esc_html__( 'Placeholder Color', 'sweipe-widgets-for-elementor' ),
			'[data-field-input]::placeholder'
		);

		$this->add_background_control(
			'field_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-field-input]'
		);

		$this->add_border_control( 'field_border', '[data-field-input]' );

		$this->add_border_radius_control(
			'field_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-field-input]'
		);

		$this->add_padding_control(
			'field_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-field-input]'
		);

		$this->add_heading( 'focus_heading', esc_html__( 'Focus State', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'field_focus_border_color',
			esc_html__( 'Border Color', 'sweipe-widgets-for-elementor' ),
			'[data-field-input]:focus',
			'border-color'
		);

		$this->add_box_shadow_control( 'field_focus_shadow', '[data-field-input]:focus' );

		$this->end_controls_section();
	}

	/**
	 * Register label style section.
	 *
	 * @return void
	 */
	private function register_label_style_section(): void {
		$this->start_controls_section(
			'section_label_style',
			array(
				'label'     => esc_html__( 'Labels', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_labels' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'label',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-field-label]'
		);

		$this->add_color_control(
			'label_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-field-label]'
		);

		$this->add_responsive_control(
			'label_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-field-label]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_color_control(
			'required_color',
			esc_html__( 'Required Mark Color', 'sweipe-widgets-for-elementor' ),
			'.sweipe-form-required',
			'color',
			'' // empty: the theme token --sweipe-form-required-color applies (item #196); a literal default would be written into per-element CSS and beat any token.
		);

		$this->end_controls_section();
	}

	/**
	 * Register button style section.
	 *
	 * @return void
	 */
	private function register_button_style_section(): void {
		$this->start_controls_section(
			'section_button_style',
			array(
				'label' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-form-button]'
		);

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-form-button]',
			'color',
			'#ffffff'
		);

		$this->add_background_control(
			'button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-form-button]',
			''
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_hover_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-form-button]:hover'
		);

		$this->add_background_control(
			'button_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-form-button]:hover'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-form-button]'
		);

		$this->add_border_control( 'button_border', '[data-form-button]' );

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-form-button]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register messages style section.
	 *
	 * @return void
	 */
	private function register_messages_style_section(): void {
		$this->start_controls_section(
			'section_messages_style',
			array(
				'label' => esc_html__( 'Messages', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_heading( 'success_heading', esc_html__( 'Success', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'success_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-form-message="success"]',
			'color',
			'#059669'
		);

		$this->add_background_control(
			'success_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-form-message="success"]',
			'#d1fae5'
		);

		$this->add_heading( 'error_heading', esc_html__( 'Error', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'error_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-form-message="error"]',
			'color',
			'#dc2626'
		);

		$this->add_background_control(
			'error_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-form-message="error"]',
			'#fee2e2'
		);

		$this->add_typography_section(
			'message',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-form-messages]'
		);

		$this->add_padding_control(
			'message_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-form-messages] [data-form-message]'
		);

		$this->add_border_radius_control(
			'message_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-form-messages] [data-form-message]'
		);

		$this->add_margin_control(
			'message_margin',
			esc_html__( 'Margin', 'sweipe-widgets-for-elementor' ),
			'[data-form-messages]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register steps style section.
	 *
	 * @return void
	 */
	private function register_steps_style_section(): void {
		$this->start_controls_section(
			'section_steps_style',
			array(
				'label'     => esc_html__( 'Steps Indicator', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'step_type!' => 'none',
				),
			)
		);

		$this->add_typography_section(
			'step',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-form-steps]'
		);

		$this->add_color_control(
			'step_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-form-steps]'
		);

		$this->add_color_control(
			'step_active_color',
			esc_html__( 'Active Color', 'sweipe-widgets-for-elementor' ),
			'[data-form-steps] [data-step-active]',
			'color',
			''
		);

		$this->add_color_control(
			'progress_bar_color',
			esc_html__( 'Progress Bar Color', 'sweipe-widgets-for-elementor' ),
			'[data-form-steps] [data-progress-fill]',
			'background-color',
			''
		);

		$this->add_color_control(
			'progress_bar_bg',
			esc_html__( 'Progress Bar Background', 'sweipe-widgets-for-elementor' ),
			'[data-form-steps] [data-progress-bar]',
			'background-color',
			'#e5e7eb'
		);

		$this->add_margin_control(
			'steps_margin',
			esc_html__( 'Margin', 'sweipe-widgets-for-elementor' ),
			'[data-form-steps]'
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$form_id  = $this->get_id();

		$show_labels   = 'yes' === $settings['show_labels'];
		$mark_required = 'yes' === $settings['mark_required'];

		// Check for step fields to determine if multi-step.
		$has_steps = false;
		foreach ( $settings['form_fields'] as $field ) {
			if ( 'step' === $field['field_type'] ) {
				$has_steps = true;
				break;
			}
		}
		?>
		<?php
		// #542: the search mode is a plain GET to another page. No nonce, no honeypot and no
		// `data-sweipe-widget="form"` hook — the submit script would intercept it and POST it
		// to the AJAX endpoint, which is the one thing this form must not do. Nothing is
		// written, so there is nothing to protect against a replay.
		$is_search = 'search' === ( $settings['form_mode'] ?? 'send' );
		$search_to = (string) ( $settings['search_action']['url'] ?? '' );
		?>
		<form <?php echo $is_search ? 'data-sweipe-widget="search-form"' : 'data-sweipe-widget="form"'; ?>
			  data-form-id="<?php echo esc_attr( $form_id ); ?>"
			  <?php echo 'strip' === ( $settings['form_layout'] ?? '' ) ? 'data-form-layout="strip"' : ''; ?>
			  <?php echo $has_steps && ! $is_search ? 'data-form-multistep' : ''; ?>
			  <?php echo $is_search && '' !== $search_to ? 'action="' . esc_url( $search_to ) . '"' : ''; ?>
			  method="<?php echo $is_search ? 'get' : 'post'; ?>">

			<?php if ( ! $is_search ) : ?>
			<?php wp_nonce_field( 'sweipe_form_submit', '_wpnonce' ); ?>
			<input type="hidden" name="form_id" value="<?php echo esc_attr( $form_id ); ?>">
			<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) get_the_ID() ); ?>">
			<input type="hidden" name="action" value="sweipe_form_submit">

			<?php HoneypotHandler::render( $form_id ); ?>
			<?php endif; ?>

			<?php if ( $has_steps && 'none' !== $settings['step_type'] ) : ?>
				<div data-form-steps data-step-type="<?php echo esc_attr( $settings['step_type'] ); ?>">
					<?php $this->render_step_indicator( $settings ); ?>
				</div>
			<?php endif; ?>

			<div data-form-fields>
				<?php
				$step_index = 0;
				foreach ( $settings['form_fields'] as $index => $field ) :
					$this->render_field( $field, $index, $form_id, $show_labels, $mark_required, $step_index );

					if ( 'step' === $field['field_type'] ) {
						++$step_index;
					}
				endforeach;
				?>
			</div>

			<div data-form-submit>
				<?php
				// #588: an optional glyph, and the glyph-only shape with the text as the name.
				$sweipe_btn_icon = is_array( $settings['button_icon'] ?? null ) && ! empty( $settings['button_icon']['value'] ) ? $settings['button_icon'] : null;
				$sweipe_icon_only = $sweipe_btn_icon && 'yes' === ( $settings['button_icon_only'] ?? '' );
				?>
				<button type="submit"
						data-form-button
						<?php echo $sweipe_icon_only ? 'data-button-icon-only aria-label="' . esc_attr( $settings['button_text'] ) . '"' : ''; ?>
						data-button-text="<?php echo esc_attr( $settings['button_text'] ); ?>"
						data-loading-text="<?php echo esc_attr( $settings['button_loading_text'] ); ?>">
					<?php if ( $sweipe_btn_icon ) : ?>
						<span data-button-icon aria-hidden="true"><?php \Elementor\Icons_Manager::render_icon( $sweipe_btn_icon, array( 'aria-hidden' => 'true' ) ); ?></span>
					<?php endif; ?>
					<span data-button-label<?php echo $sweipe_icon_only ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( $settings['button_text'] ); ?></span>
					<span data-button-spinner class="sweipe-form-spinner" style="display: none;"></span>
				</button>
			</div>

			<div data-form-messages style="display: none;"></div>
		</form>
		<?php
	}

	/**
	 * Render step indicator.
	 *
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_step_indicator( array $settings ): void {
		$step_labels = array();
		foreach ( $settings['form_fields'] as $field ) {
			if ( 'step' === $field['field_type'] ) {
				$step_labels[] = $field['step_label'] ?? '';
			}
		}

		// Add one for the initial step (before any step field).
		$total_steps = count( $step_labels ) + 1;

		switch ( $settings['step_type'] ) {
			case 'number':
				?>
				<span data-step-current>1</span> / <span data-step-total><?php echo esc_html( $total_steps ); ?></span>
				<?php
				break;

			case 'text':
				?>
				<span data-step-label><?php echo esc_html( $step_labels[0] ?? esc_html__( 'Step 1', 'sweipe-widgets-for-elementor' ) ); ?></span>
				<?php
				break;

			case 'progress_bar':
				?>
				<div data-progress-bar>
					<div data-progress-fill style="width: <?php echo esc_attr( ( 1 / $total_steps ) * 100 ); ?>%;"></div>
				</div>
				<?php
				break;
		}
	}

	/**
	 * Render a single field.
	 *
	 * @param array  $field         Field configuration.
	 * @param int    $index         Field index.
	 * @param string $form_id       Form ID.
	 * @param bool   $show_labels   Whether to show labels.
	 * @param bool   $mark_required Whether to mark required fields.
	 * @param int    $step_index    Current step index.
	 * @return void
	 */
	private function render_field( array $field, int $index, string $form_id, bool $show_labels, bool $mark_required, int $step_index ): void {
		$field_type = $field['field_type'] ?? 'text';
		$field_id   = ! empty( $field['custom_id'] ) ? $field['custom_id'] : 'field_' . $index;
		$input_id   = 'form-field-' . $form_id . '-' . $field_id;
		// #542: in search mode the field's ID is the query argument — `?from=LIS` reads and
		// bookmarks, while `?form_fields[from]=LIS` is an implementation detail leaking into a
		// URL a person is meant to share.
		$input_name = 'search' === ( (string) ( $this->get_settings_for_display( 'form_mode' ) ?? 'send' ) )
			? $field_id
			: 'form_fields[' . $field_id . ']';

		/*
		 * #548. A form can open on what the link that reached it said. `/contact/?time=08:40`
		 * arrives from a slot chip, and the field whose ID is `time` opens holding 08:40 —
		 * which is what a slot chip has always LOOKED like it did. The mirror of #542: search
		 * mode writes a URL out of a form, prefill reads one back into one.
		 *
		 * Read-only and display-only. The value is escaped where every other field value is,
		 * it never reaches the mailer as anything but what the visitor submits, and a form
		 * with prefill off cannot be pre-filled by a link at all — which is the default.
		 */
		if ( 'yes' === (string) ( $this->get_settings_for_display( 'prefill' ) ?? '' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a GET that fills a visible field, not an action.
			$from_url = isset( $_GET[ $field_id ] ) && is_string( $_GET[ $field_id ] ) ? sanitize_text_field( wp_unslash( $_GET[ $field_id ] ) ) : '';

			if ( '' !== $from_url ) {
				$field['field_value'] = $from_url;
			}
		}

		$width_class = $this->get_width_class( $field );
		$css_classes = ! empty( $field['css_classes'] ) ? ' ' . esc_attr( $field['css_classes'] ) : '';

		$is_required = ! empty( $field['required'] ) && 'yes' === $field['required'];

		// Handle step field differently.
		if ( 'step' === $field_type ) {
			$this->render_step_field( $field, $index, $step_index );
			return;
		}

		// Handle HTML field.
		if ( 'html' === $field_type ) {
			$this->render_html_field( $field );
			return;
		}
		?>
		<div class="sweipe-form-field <?php echo esc_attr( $width_class . $css_classes ); ?>"
			 data-form-field
			 data-field-type="<?php echo esc_attr( $field_type ); ?>"
			 data-field-id="<?php echo esc_attr( $field_id ); ?>"
			 data-step="<?php echo esc_attr( $step_index ); ?>">

			<?php
			// The label is ALWAYS written when the field has one: "Show Labels" off
			// (or the per-field "Hide Label") only takes it off the page. A bare
			// input with a placeholder for a name is unusable with a screen reader,
			// and the placeholder vanishes for everyone as soon as they type.
			$sweipe_label_hidden = ! $show_labels || ( ! empty( $field['label_hidden'] ) && 'yes' === $field['label_hidden'] );
			?>
			<?php if ( is_array( $field['field_icon'] ?? null ) && ! empty( $field['field_icon']['value'] ) ) : ?>
				<span class="sweipe-form-field__icon" data-field-icon aria-hidden="true"><?php \Elementor\Icons_Manager::render_icon( $field['field_icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $field['field_label'] ) && 'hidden' !== $field_type ) : ?>
				<label data-field-label<?php echo $sweipe_label_hidden ? ' data-field-label-hidden' : ''; ?> for="<?php echo esc_attr( $input_id ); ?>">
					<?php echo esc_html( $field['field_label'] ); ?>
					<?php if ( $mark_required && $is_required && ! $sweipe_label_hidden ) : ?>
						<span class="sweipe-form-required" aria-hidden="true">*</span>
					<?php endif; ?>
				</label>
			<?php endif; ?>

			<?php $this->render_field_input( $field, $index, $form_id, $input_id, $input_name, $is_required ); ?>

			<span class="sweipe-form-error" data-field-error role="alert" style="display: none;"></span>
		</div>
		<?php
	}

	/**
	 * Render field input based on type.
	 *
	 * @param array  $field       Field configuration.
	 * @param int    $index       Field index.
	 * @param string $form_id     Form ID.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_field_input( array $field, int $index, string $form_id, string $input_id, string $input_name, bool $is_required ): void {
		$field_type = $field['field_type'] ?? 'text';

		switch ( $field_type ) {
			case 'textarea':
				$this->render_textarea_input( $field, $input_id, $input_name, $is_required );
				break;

			case 'select':
				$this->render_select_input( $field, $input_id, $input_name, $is_required );
				break;

			case 'radio':
				$this->render_radio_input( $field, $input_id, $input_name, $is_required );
				break;

			case 'checkbox':
				$this->render_checkbox_input( $field, $input_id, $input_name, $is_required );
				break;

			case 'acceptance':
				$this->render_acceptance_input( $field, $input_id, $input_name, $is_required );
				break;

			case 'upload':
				$this->render_upload_input( $field, $input_id, $input_name, $is_required );
				break;

			default:
				$this->render_text_input( $field, $input_id, $input_name, $is_required );
				break;
		}
	}

	/**
	 * Render text-type input (text, email, url, tel, password, number, date, time, hidden).
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_text_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$type = $field['field_type'] ?? 'text';

		if ( 'date' === $type && 'native' !== (string) ( $field['date_picker'] ?? 'calendar' ) ) {
			$this->render_date_input( $field, $input_id, $input_name, $is_required );
			return;
		}

		// #550: a text field with a list becomes a combobox; the list rides on the
		// input as data and the listbox is the sibling the script fills.
		$suggestions = array();
		if ( 'text' === $type ) {
			foreach ( preg_split( '/\r\n|\r|\n/', (string) ( $field['field_suggestions'] ?? '' ) ) as $line ) {
				$line = trim( $line );
				if ( '' !== $line ) {
					$suggestions[] = $line;
				}
			}
		}

		$attrs = array(
			'type'  => $type,
			'id'    => $input_id,
			'name'  => $input_name,
			'value' => $field['field_value'] ?? '',
		);

		if ( ! empty( $field['placeholder'] ) ) {
			$attrs['placeholder'] = $field['placeholder'];
		}

		// Number field attributes.
		if ( 'number' === $type ) {
			if ( isset( $field['number_min'] ) && '' !== $field['number_min'] ) {
				$attrs['min'] = $field['number_min'];
			}
			if ( isset( $field['number_max'] ) && '' !== $field['number_max'] ) {
				$attrs['max'] = $field['number_max'];
			}
		}
		if ( ! empty( $suggestions ) ) {
			$attrs['role']              = 'combobox';
			$attrs['autocomplete']      = 'off';
			$attrs['aria-autocomplete'] = 'list';
			$attrs['aria-expanded']     = 'false';
			$attrs['aria-controls']     = $input_id . '-list';
			$attrs['data-suggest']      = wp_json_encode( $suggestions );
		}
		?>
		<input
			data-field-input
			<?php foreach ( $attrs as $attr => $value ) : ?>
				<?php echo esc_attr( $attr ); ?>="<?php echo esc_attr( $value ); ?>"
			<?php endforeach; ?>
			<?php echo $is_required ? 'required' : ''; ?>
		/>
		<?php if ( ! empty( $suggestions ) ) : ?>
			<ul class="sweipe-form-suggest" id="<?php echo esc_attr( $input_id . '-list' ); ?>" role="listbox" hidden></ul>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the widget's own date control (#550).
	 *
	 * The visible input is what the visitor reads and the calendar writes; the hidden
	 * input carries the ISO value under the field's name, exactly as a native date
	 * input would have — so nothing downstream (the mailer, a search URL) changes.
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_date_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$range = 'yes' === (string) ( $field['date_range'] ?? '' );
		$past  = 'yes' === (string) ( $field['date_past'] ?? 'yes' );
		$value = (string) ( $field['field_value'] ?? '' );
		?>
		<div class="sweipe-form-date" data-date-field data-date-range="<?php echo $range ? '1' : '0'; ?>" data-date-past="<?php echo $past ? '1' : '0'; ?>">
			<input
				data-field-input
				data-date-display
				type="text"
				id="<?php echo esc_attr( $input_id ); ?>"
				inputmode="none"
				autocomplete="off"
				aria-haspopup="dialog"
				aria-expanded="false"
				<?php if ( ! empty( $field['placeholder'] ) ) : ?>
					placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"
				<?php endif; ?>
				<?php echo $is_required ? 'required' : ''; ?>
			/>
			<input type="hidden" data-date-value name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
		</div>
		<?php
	}

	/**
	 * Render textarea input.
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_textarea_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$rows = $field['rows'] ?? 4;
		?>
		<textarea
			data-field-input
			id="<?php echo esc_attr( $input_id ); ?>"
			name="<?php echo esc_attr( $input_name ); ?>"
			rows="<?php echo esc_attr( $rows ); ?>"
			<?php if ( ! empty( $field['placeholder'] ) ) : ?>
				placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"
			<?php endif; ?>
			<?php echo $is_required ? 'required' : ''; ?>
		><?php echo esc_textarea( $field['field_value'] ?? '' ); ?></textarea>
		<?php
	}

	/**
	 * Render select input.
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_select_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$options  = $this->parse_field_options( $field['field_options'] ?? '' );
		$multiple = ! empty( $field['allow_multiple'] ) && 'yes' === $field['allow_multiple'];

		if ( $multiple ) {
			$input_name .= '[]';
		}
		?>
		<select
			data-field-input
			id="<?php echo esc_attr( $input_id ); ?>"
			name="<?php echo esc_attr( $input_name ); ?>"
			<?php echo $multiple ? 'multiple' : ''; ?>
			<?php echo $is_required ? 'required' : ''; ?>
		>
			<?php
			// #542: a select with a default answer shows it rather than "Select…". The empty
			// first option is a PROMPT — it belongs on a required question nobody has answered
			// yet, not on "Travellers" where "1 adult" is the honest starting point.
			$chosen = (string) ( $field['field_value'] ?? '' );
			?>
			<?php if ( ! $multiple && ( '' === $chosen || ! array_key_exists( $chosen, $options ) ) ) : ?>
				<option value=""><?php echo esc_html( '' !== (string) ( $field['placeholder'] ?? '' ) ? (string) $field['placeholder'] : __( 'Select...', 'sweipe-widgets-for-elementor' ) ); ?></option>
			<?php endif; ?>
			<?php foreach ( $options as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>"<?php echo selected( (string) $value, $chosen, false ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render radio input.
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_radio_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$options = $this->parse_field_options( $field['field_options'] ?? '' );
		?>
		<div data-field-input data-field-options class="sweipe-form-options sweipe-form-options--radio">
			<?php foreach ( $options as $index => $option ) : ?>
				<?php
				$value      = is_array( $option ) ? $option['value'] : $index;
				$label      = is_array( $option ) ? $option['label'] : $option;
				$option_id = $input_id . '-' . $index;
				?>
				<label class="sweipe-form-option" for="<?php echo esc_attr( $option_id ); ?>">
					<input
						type="radio"
						id="<?php echo esc_attr( $option_id ); ?>"
						name="<?php echo esc_attr( $input_name ); ?>"
						value="<?php echo esc_attr( $value ); ?>"
						<?php echo ( $is_required && 0 === $index ) ? 'required' : ''; ?>
					/>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render checkbox input.
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_checkbox_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$options = $this->parse_field_options( $field['field_options'] ?? '' );
		?>
		<div data-field-input data-field-options class="sweipe-form-options sweipe-form-options--checkbox">
			<?php foreach ( $options as $index => $option ) : ?>
				<?php
				$value      = is_array( $option ) ? $option['value'] : $index;
				$label      = is_array( $option ) ? $option['label'] : $option;
				$option_id = $input_id . '-' . $index;
				?>
				<label class="sweipe-form-option" for="<?php echo esc_attr( $option_id ); ?>">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $option_id ); ?>"
						name="<?php echo esc_attr( $input_name ); ?>[]"
						value="<?php echo esc_attr( $value ); ?>"
					/>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render acceptance input.
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_acceptance_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$text = $field['acceptance_text'] ?? esc_html__( 'I agree to the terms and conditions.', 'sweipe-widgets-for-elementor' );
		?>
		<label data-field-input class="sweipe-form-acceptance" for="<?php echo esc_attr( $input_id ); ?>">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $input_id ); ?>"
				name="<?php echo esc_attr( $input_name ); ?>"
				value="yes"
				<?php echo $is_required ? 'required' : ''; ?>
			/>
			<span><?php echo wp_kses_post( $text ); ?></span>
		</label>
		<?php
	}

	/**
	 * Render file upload input.
	 *
	 * @param array  $field       Field configuration.
	 * @param string $input_id    Input ID.
	 * @param string $input_name  Input name.
	 * @param bool   $is_required Whether field is required.
	 * @return void
	 */
	private function render_upload_input( array $field, string $input_id, string $input_name, bool $is_required ): void {
		$max_size = $field['max_file_size'] ?? 5;
		$multiple = ! empty( $field['allow_multiple_upload'] ) && 'yes' === $field['allow_multiple_upload'];

		// The list the server enforces. form.js reads data-allowed-types; without it the
		// browser refused every file ("File type not allowed. Allowed: ").
		$extensions = UploadField::allowed_extensions( $field );
		$accept     = '.' . implode( ',.', $extensions );

		if ( $multiple ) {
			$input_name .= '[]';
		}
		?>
		<input
			data-field-input
			type="file"
			id="<?php echo esc_attr( $input_id ); ?>"
			name="<?php echo esc_attr( $input_name ); ?>"
			accept="<?php echo esc_attr( $accept ); ?>"
			data-max-size="<?php echo esc_attr( $max_size ); ?>"
			data-allowed-types="<?php echo esc_attr( implode( ',', $extensions ) ); ?>"
			<?php echo $multiple ? 'multiple' : ''; ?>
			<?php echo $is_required ? 'required' : ''; ?>
		/>
		<?php
	}

	/**
	 * Render step field.
	 *
	 * @param array $field      Field configuration.
	 * @param int   $index      Field index.
	 * @param int   $step_index Current step index.
	 * @return void
	 */
	private function render_step_field( array $field, int $index, int $step_index ): void {
		$prev_text = $field['prev_button_text'] ?? esc_html__( 'Previous', 'sweipe-widgets-for-elementor' );
		$next_text = $field['next_button_text'] ?? esc_html__( 'Next', 'sweipe-widgets-for-elementor' );
		?>
		<div class="sweipe-form-step sweipe-form-field--full"
			 data-form-step
			 data-step-label="<?php echo esc_attr( $field['step_label'] ?? '' ); ?>"
			 data-step-index="<?php echo esc_attr( $step_index + 1 ); ?>">
			<div class="sweipe-form-step-buttons">
				<?php if ( $step_index > 0 ) : ?>
					<button type="button" data-step-prev class="sweipe-form-step-btn sweipe-form-step-btn--prev">
						<?php echo esc_html( $prev_text ); ?>
					</button>
				<?php endif; ?>
				<button type="button" data-step-next class="sweipe-form-step-btn sweipe-form-step-btn--next">
					<?php echo esc_html( $next_text ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Render HTML field.
	 *
	 * @param array $field Field configuration.
	 * @return void
	 */
	private function render_html_field( array $field ): void {
		$content = $field['html_content'] ?? '';
		?>
		<div class="sweipe-form-field sweipe-form-field--full sweipe-form-field--html" data-form-field data-field-type="html">
			<?php echo wp_kses_post( $content ); ?>
		</div>
		<?php
	}

	/**
	 * Parse field options from textarea.
	 *
	 * @param string $options_text Options text.
	 * @return array<int|string, string|array>
	 */
	private function parse_field_options( string $options_text ): array {
		$options = array();
		$lines   = explode( "\n", $options_text );

		foreach ( $lines as $index => $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			// Check for value|label format.
			if ( strpos( $line, '|' ) !== false ) {
				list( $value, $label ) = explode( '|', $line, 2 );
				$options[ trim( $value ) ] = trim( $label );
			} else {
				$options[ $line ] = $line;
			}
		}

		return $options;
	}

	/**
	 * Get width class for field.
	 *
	 * @param array $field Field configuration.
	 * @return string
	 */
	private function get_width_class( array $field ): string {
		$width = $field['width'] ?? '100';

		$width_map = array(
			'100' => 'sweipe-form-field--full',
			'80'  => 'sweipe-form-field--80',
			'75'  => 'sweipe-form-field--75',
			'66'  => 'sweipe-form-field--66',
			'50'  => 'sweipe-form-field--half',
			'33'  => 'sweipe-form-field--33',
			'25'  => 'sweipe-form-field--25',
			'20'  => 'sweipe-form-field--20',
		);

		return $width_map[ $width ] ?? 'sweipe-form-field--full';
	}
}
