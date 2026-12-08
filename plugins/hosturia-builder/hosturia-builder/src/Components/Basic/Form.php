<?php
/**
 * Form widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Basic;

use Hosturia\Builder\Forms\FormFields;
use Hosturia\Builder\Forms\FormHandler;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Contact or lead form: fields, email to the site owner, saved
 * submissions, spam protection (FormHandler). Works without JavaScript;
 * with it (assets/src/frontend/form.js) the page does not reload.
 */
final class Form extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'form';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Form', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'mail';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'basic';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'contact', 'form', 'email', 'lead', 'newsletter' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'form';
	}

	/**
	 * {@inheritDoc}
	 *
	 * The data source adds the submit addresses and the normalized fields.
	 */
	public function get_data_source(): string {
		return 'form';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'fields_section', __( 'Fields', 'hosturia-builder' ) )
			->control(
				'fields',
				'repeater',
				__( 'Fields', 'hosturia-builder' ),
				array(
					'fields'  => array(
						array(
							'id'      => 'label',
							'type'    => 'text',
							'label'   => __( 'Label', 'hosturia-builder' ),
							'default' => __( 'Field', 'hosturia-builder' ),
						),
						array(
							'id'      => 'type',
							'type'    => 'select',
							'label'   => __( 'Type', 'hosturia-builder' ),
							'default' => 'text',
							'options' => array(
								'text'       => __( 'Text', 'hosturia-builder' ),
								'email'      => __( 'Email', 'hosturia-builder' ),
								'tel'        => __( 'Phone', 'hosturia-builder' ),
								'number'     => __( 'Number', 'hosturia-builder' ),
								'date'       => __( 'Date', 'hosturia-builder' ),
								'textarea'   => __( 'Long text', 'hosturia-builder' ),
								'select'     => __( 'Dropdown', 'hosturia-builder' ),
								'checkbox'   => __( 'Checkbox', 'hosturia-builder' ),
								'acceptance' => __( 'Consent (required checkbox)', 'hosturia-builder' ),
							),
						),
						array(
							'id'    => 'placeholder',
							'type'  => 'text',
							'label' => __( 'Placeholder', 'hosturia-builder' ),
						),
						array(
							'id'    => 'options',
							'type'  => 'textarea',
							'label' => __( 'Choices (one per line, for dropdowns)', 'hosturia-builder' ),
						),
						array(
							'id'    => 'required',
							'type'  => 'toggle',
							'label' => __( 'Required', 'hosturia-builder' ),
						),
						array(
							'id'      => 'width',
							'type'    => 'select',
							'label'   => __( 'Width', 'hosturia-builder' ),
							'default' => 'full',
							'options' => array(
								'full' => __( 'Full', 'hosturia-builder' ),
								'half' => __( 'Half', 'hosturia-builder' ),
							),
						),
						array(
							'id'    => 'name',
							'type'  => 'text',
							'label' => __( 'Field name (optional, for developers)', 'hosturia-builder' ),
						),
					),
					'default' => array(
						array(
							'label'    => __( 'Name', 'hosturia-builder' ),
							'type'     => 'text',
							'required' => true,
							'width'    => 'half',
						),
						array(
							'label'    => __( 'Email', 'hosturia-builder' ),
							'type'     => 'email',
							'required' => true,
							'width'    => 'half',
						),
						array(
							'label'    => __( 'Message', 'hosturia-builder' ),
							'type'     => 'textarea',
							'required' => true,
							'width'    => 'full',
						),
					),
				)
			)
			->control( 'submit_text', 'text', __( 'Button text', 'hosturia-builder' ), array( 'default' => __( 'Send', 'hosturia-builder' ) ) )
			->section( 'after', __( 'After sending', 'hosturia-builder' ) )
			->control( 'form_name', 'text', __( 'Form name (in emails and the submissions list)', 'hosturia-builder' ), array( 'default' => __( 'Contact form', 'hosturia-builder' ) ) )
			->control( 'email_to', 'text', __( 'Send to (emails, comma separated; empty: the site email)', 'hosturia-builder' ) )
			->control( 'email_subject', 'text', __( 'Email subject ({site} = site name)', 'hosturia-builder' ), array( 'default' => __( 'New message from {site}', 'hosturia-builder' ) ) )
			->control( 'save_submissions', 'toggle', __( 'Save submissions (Hosturia Builder → Submissions)', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'success_message', 'text', __( 'Success message', 'hosturia-builder' ), array( 'default' => __( 'Thank you! Your message was sent.', 'hosturia-builder' ) ) )
			->control( 'error_message', 'text', __( 'Error message', 'hosturia-builder' ), array( 'default' => __( 'Please check the highlighted fields.', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'inputs', __( 'Fields', 'hosturia-builder' ) )
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default' => '4',
					'options' => StyleOptions::spacing(),
					'classes' => 'gap-{value}',
					'target'  => 'grid',
				)
			)
			->control(
				'input_background',
				'color',
				__( 'Field background', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'bg-{value}',
					'target'  => 'input',
				)
			)
			->control(
				'input_border',
				'color',
				__( 'Field border', 'hosturia-builder' ),
				array(
					'default' => 'muted',
					'classes' => 'border-{value}/40',
					'target'  => 'input',
				)
			)
			->control(
				'input_radius',
				'select',
				__( 'Field corners', 'hosturia-builder' ),
				array(
					'default' => 'lg',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
					'target'  => 'input',
				)
			)
			->section( 'button_style', __( 'Button', 'hosturia-builder' ) )
			->control(
				'button_background',
				'color',
				__( 'Background', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'target'  => 'button',
					'hover'   => true,
				)
			)
			->control(
				'button_color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
					'target'  => 'button',
				)
			)
			->control(
				'button_radius',
				'select',
				__( 'Corners', 'hosturia-builder' ),
				array(
					'default' => 'lg',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
					'target'  => 'button',
				)
			)
			->control(
				'button_width',
				'select',
				__( 'Button width', 'hosturia-builder' ),
				array(
					'default'   => 'auto',
					'options'   => array(
						'auto' => __( 'Fit the text', 'hosturia-builder' ),
						'full' => __( 'Full width', 'hosturia-builder' ),
					),
					'class_map' => array(
						'auto' => 'w-auto',
						'full' => 'w-full',
					),
					'target'    => 'button',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$input = 'tw:w-full tw:border tw:px-4 tw:py-3 tw:text-base tw:text-inherit tw:focus-visible:outline-2 tw:focus-visible:outline-primary {{@class:input}}';

		return '<form {{@attrs}} id="hbf-{{ _node | attr }}" method="post" action="{{ action_url | url }}" data-hb-form="{{ rest_url | url }}">'
			. '<input type="hidden" name="action" value="' . FormHandler::ACTION . '">'
			. '<input type="hidden" name="hb_form_document" value="{{ document | attr }}">'
			. '<input type="hidden" name="hb_form_node" value="{{ _node | attr }}">'
			. '<div class="tw:grid tw:grid-cols-2 tw:max-md:grid-cols-1 {{@class:grid}}">{{#each form_fields}}'
			. '<div class="tw:flex tw:flex-col tw:gap-1.5 {{#if half}}tw:col-span-1{{else}}tw:col-span-2 tw:max-md:col-span-1{{/if}}" data-hb-field="{{ name | attr }}">'
			. '{{#if is_check}}<label class="tw:flex tw:items-start tw:gap-2"><input class="tw:mt-1 tw:size-4" type="checkbox" id="{{ id | attr }}" name="{{ name | attr }}" value="1"{{#if required}} required{{/if}}><span>{{ label }}</span></label>'
			. '{{else}}<label class="tw:font-medium" for="{{ id | attr }}">{{ label }}{{#if required}} <span class="tw:text-primary" aria-hidden="true">*</span>{{/if}}</label>'
			. '{{#if is_textarea}}<textarea class="' . $input . '" id="{{ id | attr }}" name="{{ name | attr }}" rows="5" placeholder="{{ placeholder | attr }}"{{#if required}} required{{/if}}></textarea>{{/if}}'
			. '{{#if is_select}}<select class="' . $input . '" id="{{ id | attr }}" name="{{ name | attr }}"{{#if required}} required{{/if}}><option value="">{{ placeholder }}</option>{{#each choices}}<option value="{{ value | attr }}">{{ label }}</option>{{/each}}</select>{{/if}}'
			. '{{#if is_input}}<input class="' . $input . '" type="{{ input_type | attr }}" id="{{ id | attr }}" name="{{ name | attr }}" placeholder="{{ placeholder | attr }}"{{#if required}} required{{/if}}>{{/if}}'
			. '{{/if}}<p class="tw:m-0 tw:text-sm tw:text-danger" data-hb-field-error hidden></p></div>{{/each}}</div>'
			// Honeypot: hidden from people and screen readers, filled by bots.
			. '<div class="tw:absolute tw:-start-[9999px] tw:size-px tw:overflow-hidden" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'hosturia-builder' ) . '<input type="text" name="' . FormHandler::HONEYPOT . '" tabindex="-1" autocomplete="off"></label></div>'
			. '<button type="submit" class="tw:mt-4 tw:inline-flex tw:items-center tw:justify-center tw:px-6 tw:py-3 tw:font-semibold tw:transition tw:disabled:opacity-60 {{@class:button}}">{{ submit_text }}</button>'
			. '<p class="tw:mt-4 tw:mb-0 tw:rounded-lg tw:bg-surface tw:px-4 tw:py-3 tw:data-[state=error]:bg-danger-soft tw:data-[state=error]:text-danger" role="status" aria-live="polite" tabindex="-1" data-hb-form-message data-state="{{#if notice_error}}error{{else}}ok{{/if}}"{{#if notice}}{{else}} hidden{{/if}}>{{ notice }}</p>'
			. '</form>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * The data also needs the id of the document the form is in.
	 *
	 * @param array<string, mixed> $data       Template data.
	 * @param array<string, mixed> $attributes Root attributes.
	 * @param string               $children   Children HTML.
	 * @param RenderContext        $context    Render context.
	 * @param array<string, mixed> $targets    Inner classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$data['document'] = $context->post_id();

		return parent::render( $data, $attributes, $children, $context, $targets );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$node                = (string) ( $data['_node'] ?? '' );
		$data['form_fields'] = FormFields::normalize( (array) ( $data['fields'] ?? array() ), $node );
		$data['action_url']  = admin_url( 'admin-post.php' );
		$data['rest_url']    = rest_url( 'hosturia-builder/v1/form' );
		$data['document']    = (int) ( $data['document'] ?? 0 );

		// The answer of a submission made without JavaScript.
		$status = '';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only message choice.
		if ( '' !== $node && isset( $_GET['hb-form'], $_GET['hb-form-status'] ) && sanitize_key( wp_unslash( $_GET['hb-form'] ) ) === $node ) {
			$status = sanitize_key( wp_unslash( $_GET['hb-form-status'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$data['notice']       = 'sent' === $status ? (string) ( $data['success_message'] ?? '' ) : ( 'error' === $status ? (string) ( $data['error_message'] ?? '' ) : '' );
		$data['notice_error'] = 'error' === $status;

		return $data;
	}
}
