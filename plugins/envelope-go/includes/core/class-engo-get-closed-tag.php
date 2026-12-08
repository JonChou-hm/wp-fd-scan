<?php defined( 'WPINC' ) || exit;

/**
 * Creates a closing tag.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/core
 */

/**
 * Creates a closing tag.
 * 
 * Usage example: `new ENGO_Get_Closed_Tag( 'offer' );`
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/core
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Get_Closed_Tag {

	/**
	 * The tag name.
	 *
	 * @access protected
	 * @var string $tag_name.
	 */
	protected $tag_name;

	/**
	 * Constructor.
	 * 
	 * @param string $tag_name
	 */
	public function __construct( $tag_name ) {

		$this->tag_name = $tag_name;

	}

	/**
	 * Get the a closing tag.
	 * 
	 * @return string
	 */
	public function __toString() {

		if ( empty( $this->get_tag_name() ) ) {
			return '';
		} else {
			return sprintf( "</%1\$s>",
				$this->get_tag_name()
			) . PHP_EOL;
		}

	}

	/**
	 * Get the tag name.
	 * 
	 * @return string
	 */
	public function get_tag_name() {

		return $this->tag_name;

	}

}