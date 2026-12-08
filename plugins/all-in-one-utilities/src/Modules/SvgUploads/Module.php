<?php
/**
 * SVG Uploads module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\SvgUploads;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;
use WordTenance\AllInOneUtilities\Modules\UserRoles\Roles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Media → SVG Uploads: let chosen roles upload SVG files, each
 * one cleaned (`Sanitizer`) before it is stored. Adds its section to the
 * 'media' tab the Default Featured Image module registers.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'svg_uploads';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_section(
			'media',
			'svg_uploads',
			__( 'SVG Uploads', 'all-in-one-utilities' ),
			__( 'Allow SVG files (logos, icons, illustrations) in the Media Library. Every file is cleaned of anything that could run code before it is stored.', 'all-in-one-utilities' ),
			40
		);

		$settings->add_field(
			'media',
			'svg_uploads',
			new Field(
				'enabled',
				__( 'SVG uploads', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Allow SVG uploads, with sanitization', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'SVG uploads', 'all-in-one-utilities' ),
					__( 'SVG files are code as well as pictures, so WordPress blocks them by default. Each uploaded SVG is rebuilt from a list of known-safe drawing elements; scripts, event handlers, embedded web pages, and links to other sites are removed.', 'all-in-one-utilities' ),
					__( 'Files that can\'t be read as SVG, compressed .svgz files, and files declaring XML entities are refused. Uploaded SVGs get their real width and height, so they display properly in the Media Library, as featured images, and in blocks.', 'all-in-one-utilities' ),
					array(), // examples.
					array( __( 'Only allow roles you trust. Sanitizing removes known dangers, but an SVG is still a document from whoever uploaded it.', 'all-in-one-utilities' ) )
				),
				10
			)
		);

		$settings->add_field(
			'media',
			'svg_uploads',
			new Field(
				'roles',
				__( 'Who can upload SVGs', 'all-in-one-utilities' ),
				'checklist',
				array( 'administrator' ),
				array(
					'choices'    => array_map( 'translate_user_role', Roles::all() ),
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				null, // doc.
				20
			)
		);

		( new Feature() )->register();
	}
}
