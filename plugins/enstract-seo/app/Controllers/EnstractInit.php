<?php
require_once(dirname(__FILE__) . '/Enstract/Sidebar/Sidebar.php');
require_once(dirname(__FILE__) . '/Core/Activator/Activator.php');
require_once(dirname(__FILE__) . '/Core/Deactivator/Deactivator.php');
require_once(dirname(__FILE__) . '/Enstract/Enstractor/Enstractor.php');
require_once(dirname(__FILE__) . '/Enstract/Entities/EntitiesCore.php');
require_once(dirname(__FILE__) . '/Core/WordpressRest/WordpressRest.php');
require_once(dirname(__FILE__) . '/Enstract/Authentication/AuthRest.php');
require_once(dirname(__FILE__) . '/Core/Enqueue/Enqueue.php');
require_once(dirname(__FILE__) . '/Core/Menu/EnstractMenu.php');

//Class instances
$enqueue = new Enqueue();
$tax = new EnstractActivator();
$deactivator = new EnstractDeactivator();
$auth_rest = new AuthRest();
$enstract = new Enstractor();
$entities = new EntitiesCore();
$rest = new WordpressRest;
$sidebar = new Sidebar;