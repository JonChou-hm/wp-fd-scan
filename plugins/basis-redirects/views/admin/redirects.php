<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Admin Redirects page.
 *
 * @package BasisRedirects
 */


use BasisRedirects\Admin\Controllers\RedirectsController;

$controller = new RedirectsController();
$controller->render();
