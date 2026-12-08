<?php
/*
Copyright (C) Jeff Waugh <http://bethesignal.org/>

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

global $wpdb; $wpdb = 1; // Don't create a MySQL-based wpdb object in wp-db.php
require_once( ABSPATH . WPINC . '/wp-db.php' );

class drizzledb extends wpdb {

	function __construct($dbuser, $dbpassword, $dbname, $dbhost) {
		register_shutdown_function(array(&$this, "__destruct"));

		if ( defined('WP_DEBUG') and WP_DEBUG == true )
			$this->show_errors();

		if ( defined('DB_COLLATE') )
			$this->collate = DB_COLLATE;

		$this->drizzle = drizzle_create();

		// FIXME: split $dbhost into $dbhost and $dbport
		$this->dbh = drizzle_con_add_tcp($this->drizzle, $dbhost, 0, $dbuser, $dbpassword, NULL, DRIZZLE_CON_NONE);

		if ( !@drizzle_con_connect($this->dbh) ) {
			$this->ready = false;
			$this->bail(sprintf(/*WP_I18N_DB_CONN_ERROR*/"
<h1>Error establishing a database connection</h1>
<p>FIXME: This is a Drizzle Database Adapter error message.</p>
<p>This either means that the username and password information in your <code>wp-config.php</code> file is incorrect or we can't contact the database server at <code>%s</code>. This could mean your host's database server is down.</p>
"/*/WP_I18N_DB_CONN_ERROR*/, $dbhost));
			return;
		}

		$this->ready = true;

		// FIXME: do we need the collate stuff from wp-db.php?
		
		$this->select($dbname);
	}

	function select($db) {
		if ( !is_object(@drizzle_select_db($this->dbh, $db)) ) {
			$this->ready = false;
			$this->bail(sprintf(/*WP_I18N_DB_CONN_ERROR*/'
<h1>Can&#8217;t select database</h1>
<p>FIXME: This is a Drizzle Database Adapter error message.</p>
<p>We were able to connect to the database server (which means your username and password is okay) but not able to select the <code>%1$s</code> database.</p>
'/*/WP_I18N_DB_SELECT_DB*/, $db, DB_USER));
			return;
		}
	}

	function _real_escape($string) {
		if ( $this->dbh && $this->real_escape )
			return drizzle_escape_string( $this->dbh, $string );
		else
			return addslashes( $string );
	}

	function print_error($str = '') {
		global $EZSQL_ERROR;

		if (!$str) $str = drizzle_error($this->drizzle);
		$EZSQL_ERROR[] = array ('query' => $this->last_query, 'error_str' => $str);

		if ( $this->suppress_errors )
			return false;

		if ( $caller = $this->get_caller() )
			$error_str = sprintf(/*WP_I18N_DB_QUERY_ERROR_FULL*/'WordPress database error %1$s for query %2$s made by %3$s'/*/WP_I18N_DB_QUERY_ERROR_FULL*/, $str, $this->last_query, $caller);
		else
			$error_str = sprintf(/*WP_I18N_DB_QUERY_ERROR*/'WordPress database error %1$s for query %2$s'/*/WP_I18N_DB_QUERY_ERROR*/, $str, $this->last_query);

		$log_error = true;
		if ( ! function_exists('error_log') )
			$log_error = false;

		$log_file = @ini_get('error_log');
		if ( !empty($log_file) && ('syslog' != $log_file) && !@is_writable($log_file) )
			$log_error = false;

		if ( $log_error )
			@error_log($error_str, 0);

		// Is error output turned on or not..
		if ( !$this->show_errors )
			return false;

		$str = htmlspecialchars($str, ENT_QUOTES);
		$query = htmlspecialchars($this->last_query, ENT_QUOTES);

		// If there is an error then take note of it
		print "<div id='error'>
		<p class='wpdberror'><strong>WordPress database error:</strong> [$str]<br />
		<code>$query</code></p>
		</div>";
	}

	function _drizzle_query_filter($query) {
		if ( preg_match("/^\\s*(create|alter)\s/i", $query) ) {
			// this is blunt instrument right now; should we be more careful?
			$query = preg_replace(
				array(
					"/(int|tinyint|medium|bigint)\(\s*\d+\s*\)(\s+unsigned)?/i", // bigint(57) unsigned -> int
					"/(tinytext|mediumtext|longtext)/i",
					"/(tinyblob|mediumblob|longblob)/i",
					"/datetime not null default '0000-00-00 00:00:00'/i",
					"/varchar\(200\)/", // dirty hack for drizzle bug
				),
				array(
					"int",
					"text",
					"blob",
					"datetime",
					"varchar(190)",
				),
				$query
			);
		}
		return $query;
	}

	function _drizzle_column_type($result) {
		switch ( $result ) {
		case DRIZZLE_COLUMN_TYPE_STRING:
		case DRIZZLE_COLUMN_TYPE_VAR_STRING:
		case DRIZZLE_COLUMN_TYPE_VARCHAR:
			return 'string';
		case DRIZZLE_COLUMN_TYPE_BIT:
		case DRIZZLE_COLUMN_TYPE_TINY:
		case DRIZZLE_COLUMN_TYPE_SHORT:
		case DRIZZLE_COLUMN_TYPE_LONG:
		case DRIZZLE_COLUMN_TYPE_LONGLONG:
		case DRIZZLE_COLUMN_TYPE_INT24:
			return 'int';
		case DRIZZLE_COLUMN_TYPE_FLOAT:
		case DRIZZLE_COLUMN_TYPE_DOUBLE:
		case DRIZZLE_COLUMN_TYPE_DECIMAL:
		case DRIZZLE_COLUMN_TYPE_NEWDECIMAL:
			return 'real';
		case DRIZZLE_COLUMN_TYPE_TIMESTAMP:
			return 'timestamp';
		case DRIZZLE_COLUMN_TYPE_YEAR:
			return 'year';
		case DRIZZLE_COLUMN_TYPE_DATE:
		case DRIZZLE_COLUMN_TYPE_NEWDATE:
			return 'date';
		case DRIZZLE_COLUMN_TYPE_TIME:
			return 'time';
		case DRIZZLE_COLUMN_TYPE_SET:
			return 'set';
		case DRIZZLE_COLUMN_TYPE_ENUM:
			return 'enum';
		case DRIZZLE_COLUMN_TYPE_GEOMETRY:
			return 'geometry';
		case DRIZZLE_COLUMN_TYPE_DATETIME:
			return 'datetime';
		case DRIZZLE_COLUMN_TYPE_TINY_BLOB:
		case DRIZZLE_COLUMN_TYPE_MEDIUM_BLOB:
		case DRIZZLE_COLUMN_TYPE_LONG_BLOB:
		case DRIZZLE_COLUMN_TYPE_BLOB:
			return 'blob';
		case DRIZZLE_COLUMN_TYPE_NULL:
			return 'null';
		default:
			return 'unknown';
		}
	}

	function _drizzle_fetch_field($result, $field_offset = 0) {
		return (object) array(
			'name' => drizzle_column_name($result),
			'table' => drizzle_column_table($result),
			'def' => drizzle_column_default_value($result),
			'max_length' => drizzle_column_max_size($result),
			'not_null' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_NOT_NULL ? 1 : 0,
			'primary_key' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_PRI_KEY ? 1 : 0,
			'multiple_key' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_MULTIPLE_KEY ? 1 : 0,
			'unique_key' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_UNIQUE_KEY ? 1 : 0,
			'numeric' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_NUM ? 1 : 0,
			'blob' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_BLOB ? 1 : 0,
			'type' => $this->_drizzle_column_type(drizzle_column_type($result)), // bitfield to string
			'unsigned' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_UNSIGNED ? 1 : 0,
			'zerofill' => drizzle_column_flags($result) & DRIZZLE_COLUMN_FLAGS_ZEROFILL ? 1 : 0,
		);
	}

	function query($query) {
		if ( ! $this->ready )
			return false;

		if ( function_exists('apply_filters') )
			$query = apply_filters('query', $query);

		$query = $this->_drizzle_query_filter($query);

		$return_val = 0;
		$this->flush();

		$this->func_call = "\$db->query(\"$query\")";

		$this->last_query = $query;

		if ( defined('SAVEQUERIES') && SAVEQUERIES )
			$this->timer_start();

		$this->result = @drizzle_query($this->dbh, $query);
		++$this->num_queries;

		if ( defined('SAVEQUERIES') && SAVEQUERIES )
			$this->queries[] = array( $query, $this->timer_stop(), $this->get_caller() );

		if ( !@drizzle_result_buffer($this->result) ) {
			$this->last_error = drizzle_error($this->drizzle);
			$this->print_error();
			return false;
		}

		if ( preg_match("/^\\s*(insert|delete|update|replace|alter) /i",$query) ) {
			$this->rows_affected = drizzle_result_affected_rows($this->result);
			if ( preg_match("/^\\s*(insert|replace) /i",$query) ) {
				$this->insert_id = drizzle_result_insert_id($this->result);
			}
			$return_val = $this->rows_affected;
		} else {
			$i = 0;
			while ( ($col = drizzle_column_next($this->result)) != NULL ) {
				$this->col_info[$i] = $this->_drizzle_fetch_field($col);
				$i++;
			}
			$num_rows = 0;
			while ( ($row = drizzle_row_next($this->result)) != NULL ) {
				// creating objects because we don't have mysql_fetch_object
				foreach ( $this->col_info as $i => $c ) {
					$r->{$c->name} = $row[$i];
				}
				$this->last_result[$num_rows] = $r;
				$num_rows++;
				unset($r);
			}

			@drizzle_result_free($this->result);

			// Log number of rows the query returned
			$this->num_rows = $num_rows;

			// Return number of rows selected
			$return_val = $this->num_rows;
		}

		return $return_val;
	}

	function db_version() {
		return preg_replace('/[^0-9.].*/', '', drizzle_con_server_version( $this->dbh ));
	}

}

// Create wpdb with the Drizzle extension
$wpdb = new drizzledb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
