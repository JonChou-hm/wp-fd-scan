<?php
/**
 * Duplicate Posts & Pages module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\PostCloner;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Settings → Content tab (shared with Pro's content
 * features) and its "Duplicate Posts & Pages" section (`Cloner`).
 *
 * Not to be confused with the Duplicate Posts module, which *finds*
 * accidental duplicates so they can be removed.
 */
final class Module implements ModuleInterface {

	public const TAB = 'content';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'post_cloner';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_tab(
			self::TAB,
			__( 'Content', 'all-in-one-utilities' ),
			__( 'Tools for working with posts, pages, and other content.', 'all-in-one-utilities' ),
			44
		);

		$this->register_settings( $settings );

		( new Cloner() )->register();
	}

	/**
	 * The section.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$section = Cloner::SECTION;

		$settings->add_section(
			self::TAB,
			$section,
			__( 'Duplicate Posts & Pages', 'all-in-one-utilities' ),
			__( 'Copy a post or page -- with its categories, tags, custom fields, and featured image -- as a new draft, from the list screens, the toolbar, or the classic editor.', 'all-in-one-utilities' ),
			10
		);

		$fields = array(
			new Field(
				'enabled',
				__( 'Duplicate link', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Add a "Duplicate" link and bulk action', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Duplicating content', 'all-in-one-utilities' ),
					__( 'The copy belongs to whoever made it. Comments, revisions, and the original\'s address (slug) are not copied.', 'all-in-one-utilities' ),
					__( 'Users can only copy content they can edit, of a type they can create. A copy is never published by someone who couldn\'t publish it themselves -- it becomes "Pending review" instead. Scheduled originals are copied as drafts.', 'all-in-one-utilities' )
				),
				10
			),
			new Field(
				'post_types',
				__( 'Content types', 'all-in-one-utilities' ),
				'checklist',
				array( 'post', 'page' ),
				array(
					'choices'    => static function (): array {
						return Cloner::post_type_choices();
					},
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				20
			),
			new Field(
				'status',
				__( 'Status of the copy', 'all-in-one-utilities' ),
				'select',
				'draft',
				array(
					'depends_on' => 'enabled',
					'choices'    => array(
						'draft'   => __( 'Draft', 'all-in-one-utilities' ),
						'pending' => __( 'Pending review', 'all-in-one-utilities' ),
						'private' => __( 'Private', 'all-in-one-utilities' ),
						'same'    => __( 'Same as the original', 'all-in-one-utilities' ),
					),
				),
				null, // sanitize.
				null, // doc.
				30
			),
			new Field(
				'title_suffix',
				__( 'Add to the title', 'all-in-one-utilities' ),
				'text',
				__( '(Copy)', 'all-in-one-utilities' ),
				array(
					'depends_on'  => 'enabled',
					'description' => __( 'Added after the original title. Leave empty to keep the title as it is.', 'all-in-one-utilities' ),
				),
				null, // sanitize.
				null, // doc.
				40
			),
			new Field(
				'open_editor',
				__( 'After duplicating', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'depends_on'   => 'enabled',
					'toggle_label' => __( 'Open the copy in the editor (otherwise stay on the list)', 'all-in-one-utilities' ),
				),
				null, // sanitize.
				null, // doc.
				50
			),
		);

		foreach ( $fields as $field ) {
			$settings->add_field( self::TAB, $section, $field );
		}
	}
}
