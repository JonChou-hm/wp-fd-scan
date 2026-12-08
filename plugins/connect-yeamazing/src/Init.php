<?php
if ( !defined( 'ABSPATH' ) ) exit;

require_once 'hooks/YEAMCO_Dependencies.php';
$dependence = new YEAMCO_Dependencies();
if ( $dependence->check() ) {
    require_once 'help/YEAMCO_Fns.php';
    require_once 'hooks/YEAMCO_Menu.php';
    require_once 'hooks/YEAMCO_Hooks.php';
    require_once 'hooks/YEAMCO_WcHooks.php';
}
