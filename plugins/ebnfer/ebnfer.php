<?php
/*
Plugin Name: EBNFer
Plugin URI: http://netlumination.com/blog/ebnfer
Description: EBNFer creates railroad diagrams.
Version: 0.4
Author: Peter Ajtai
Author URI: http://netlumination.com
*/

/*  Copyright 2011 - Peter Ajtai - peter@netlumination.com
 *  EBNF Parser and Render by:
 *      Vincent Tscherter, tscherter@karmin.ch, Solothurn, 2009-01-18 - http://karmin.ch/ebnf/index

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program; if not, write to the Free Software
    Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
*/
// Global CONSTANTS 
define( 'EBNFER_VERSION'      , '0.4'                             );
define( 'EBNFER_PATH'         , plugin_dir_path(__FILE__)         );
define( 'EBNFER_BASENAME'     , plugin_basename( __FILE__ )       );
define( 'EBNFER_SLUG'         , sanitize_title(PLUGESHIN_BASENAME));
define( 'EBNFER_URL'          , WP_PLUGIN_URL . '/ebnfer'      );
define( 'EBNFER_CAPABILITY'   , 'manage_options'                  );
define( 'EBNFER_OPTIONS'      , '_ebnfer_'                     );
// WP_PLUGIN_DIR - Plugins directory - WP Constant

require_once EBNFER_PATH . '/includes/classes/class_Ebnfer.php'; 

// TODO: Opption to clear cache - currently only manual delete
// TODO: Smarter renderer - reuse existing parts on loop backs
// TODO: Color chooser on settings page, with Meta setting too
?>