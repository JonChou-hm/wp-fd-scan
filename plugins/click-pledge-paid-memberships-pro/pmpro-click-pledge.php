<?php
/*
Plugin Name: Paid Memberships Pro Click & Pledge Gateway
Plugin URI: https://support.clickandpledge.com/hc/en-us/articles/40827837803291-PaidMembershipsPro
Description: With Click & Pledge, Accept all major credit cards directly on your Paid Memberships Pro website/membership levels with a seamless and secure checkout experience.<a href="https://www.clickandpledge.com/Apply/" target="_blank">Click Here</a> to get a Click & Pledge account.
Version: 26.09000000-WP7.1.1-PMP3.8.6
Author: Click & Pledge
Author URI: http://www.clickandpledge.com
License:     GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

define("PMPRO_CLICKANDPLEDGEGATEWAY_DIR", dirname(__FILE__));

//load payment gateway class
require_once(PMPRO_CLICKANDPLEDGEGATEWAY_DIR . "/classes/class.pmprogateway_clickandpledge.php");