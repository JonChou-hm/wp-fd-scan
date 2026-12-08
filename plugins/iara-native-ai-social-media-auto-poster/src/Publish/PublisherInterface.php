<?php
/**
 * Publisher contract.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Publish;

use IaraNativeAISocialMediaAutoPoster\Content\PostContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface PublisherInterface {
	/**
	 * Publish content.
	 *
	 * @param PostContext $context Post context.
	 * @param array       $copy    Adapted copy.
	 * @return Result
	 */
	public function publish( PostContext $context, $copy );
}
