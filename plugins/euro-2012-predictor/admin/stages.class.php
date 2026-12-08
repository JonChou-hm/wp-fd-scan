<?php
/**
 * @package Euro2012
 * @version $Id$
 * @author ian
 * Copyright Ian Haycox, 2012
 *
 * Stage Administration functions for the Euro2012 plugin.
 *
 */

class Euro2012Stages extends Euro2012Admin {

	
	var $tab;
	
	/*
	 * Constructor
	 */
	function __construct($tab) {
		$this->tab = $tab;
		parent::__construct();
	}
	
	/*
	 * Display and manage stages
	 */
	function stages() {
		global $wpdb;
		
		$stage_name = '';
		$is_group = 0;
		$sort_order = 0;
		$stage_id = -1;
		
		if (isset($_POST[$this->prefix.'modifyStageCancel'])) {
			check_admin_referer($this->prefix . 'stage-form');
			$this->selectTab($this->tab);
		}

		if (isset($_POST[$this->prefix.'addStage'])) {
			check_admin_referer($this->prefix . 'stage-form');
			
			extract($_POST, EXTR_IF_EXISTS);
			
			// Save to database
			if ($this->insert($stage_name, $is_group, $sort_order) !== false) {
				$stage_name = '';
				$is_group = 0;
				$sort_order = 0;
				delete_option($this->prefix.'group_stats');  // Clear cache
				$this->setMessage(__('Changes saved', EURO_TD));
			}
			$this->selectTab($this->tab);
		}

		/*
		 * Actually modify the result.
		 */
		if (isset($_POST[$this->prefix.'modifyStage'])) {
			check_admin_referer($this->prefix . 'stage-form');
			
			extract($_POST, EXTR_IF_EXISTS);
						
			if ($this->update($stage_id, $stage_name, $is_group, $sort_order) !== false) {
				$stage_name = '';
				$is_group = 0;
				$sort_order = 0;
				$stage_id = -1;
				delete_option($this->prefix.'group_stats');  // Clear cache
				$this->setMessage(__('Changes saved', EURO_TD));
			}
			$this->selectTab($this->tab);
		}
		
		/*
		 * Process GET request to retreive the stage details and pre-fill
		 * the form.
		 */
		if (isset($_GET['modifystage_id'])) {
			$stage_id = $_GET['modifystage_id'];
			$row = $this->get($stage_id);
			if (empty($row)) $stage_id = -1;	// Didn't find row. Prevent modification
			extract($row, EXTR_IF_EXISTS);
			$this->selectTab($this->tab);
		}
		
		if (isset($_POST[$this->prefix.'deleteStage'])) {
			check_admin_referer($this->prefix . 'list-stages');
			if (isset($_POST['stage_id'])) {
				foreach ($_POST['stage_id'] as $id) {
					$this->delete($id);
				}
				delete_option($this->prefix.'group_stats');  // Clear cache
				$this->setMessage(__('Changes saved', EURO_TD));
			}
			$this->selectTab($this->tab);
		}
?>
		<div class="wrap">
		
		<h2><?php _e('Manage stages', EURO_TD) ?></h2>
		
		<?php $this->printMessage(); ?>
		
		<form class="form-table <?php echo $this->prefix; ?>form" name="stage" action="?page=<?php echo $_REQUEST['page'] ?>" method="post">
		
			<?php wp_nonce_field( $this->prefix . 'stage-form' ) ?>
			
			<table>
			<tr valign="top">
				<th scope="row"><label for="stage_name"><?php _e( 'Stage Name', EURO_TD ) ?></label></th>
				<td><input type="text" name="stage_name" value="<?php echo $stage_name;?>" size="45" /></td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="is_group"><?php _e( 'Group Stage', EURO_TD ) ?></label></th>
				<td><input type="checkbox" name="is_group" value="1" <?php echo ($is_group ? ' checked ' : ''); ?>" /></td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="sort_order"><?php _e( 'Sort Order', EURO_TD ) ?></label></th>
				<td><input type="text" name="sort_order" value="<?php echo $sort_order;?>" size="4" /></td>
			</tr>
			</table>
<?php 
			if  ($stage_id != -1) {
?>
			<input type="hidden" value="<?php echo $stage_id; ?>" name="stage_id"></input>
			<p class="submit" style="padding:0.5em 0;"><input type="submit" name="<?php echo $this->prefix;?>modifyStage" value="<?php _e( 'Modify Stage', EURO_TD ) ?>" class="button-primary" />
			<input type="submit" name="<?php echo $this->prefix;?>modifyStageCancel" value="<?php _e( 'Cancel', EURO_TD ) ?>" class="button" /></p>
<?php 
			} else {
?>
			<p class="submit" style="padding:0.5em 0;"><input type="submit" name="<?php echo $this->prefix;?>addStage" value="<?php _e( 'Add Stage', EURO_TD ) ?>" class="button-primary" /></p>
<?php 
			}
?>
		</form>
		
<?php 
		/*
		 * Show the current stage list in a table
		 */
		$sql = "SELECT stage_id, stage_name, is_group, sort_order
				FROM 
					{$wpdb->prefix}{$this->prefix}stage
				ORDER BY
					sort_order";
					
		$result = $wpdb->get_results( $sql , OBJECT );

?>		
		<form style="padding-top:1em;" name="liststages" method="post" action="?page=<?php echo $_REQUEST['page'] ?>">
		<?php wp_nonce_field( $this->prefix . 'list-stages' ) ?>
		<table class="<?php echo $this->prefix; ?>table">
		<thead>
		<tr>
			<th scope="col"><?php _e('Del', EURO_TD) ?></th>
			<th scope="col"><?php _e('ID', EURO_TD) ?></th>
			<th scope="col"><?php _e('Name', EURO_TD) ?></th>
			<th scope="col"><?php _e('Group', EURO_TD) ?></th>
			<th scope="col"><?php _e('Sort', EURO_TD) ?></th>
		</tr></thead>
		<tbody>
<?php
		foreach ($result as $row) {
?>
			<tr>
				<td><input type="checkbox" value="<?php echo $row->stage_id; ?>" name ="stage_id[<?php echo $row->stage_id;?>]"/>
					<a title="<?php _e('Modify this stage', EURO_TD); ?>" 
					   href="?page=<?php echo $_REQUEST['page'] ?>&amp;modifystage_id=<?php echo $row->stage_id; ?>"><?php _e('Modify', EURO_TD); ?></a></td>
				<td><?php echo $row->stage_id;?></td>
				<td><?php echo $this->unclean($row->stage_name); ?></td>
				<td><input type="checkbox" disabled <?php echo ($row->is_group ? ' checked ' : ''); ?> /></td>
				<td><?php echo $row->sort_order; ?></td>
			</tr>
<?php
		}
?>
		</tbody>
		</table>
		<p><input type="submit" style="padding:0.5em 0;" name="<?php echo $this->prefix; ?>deleteStage" value="<?php _e( 'Delete Selected', EURO_TD ); ?>" class="button" /></p>
		</form>
		
		</div>
<?php
	}
		
	/*
	 * Check valid input
	 */
	private function valid($stage_name, $is_group, $sort_order) {
		if (empty($stage_name)) {
			$this->setMessage(__("Stage Name can not be empty", EURO_TD), true);
			return false;
		}
		if (!is_numeric($sort_order)) {
			$this->setMessage(__("Sort order must be numeric", EURO_TD), true);
			return false;
		}
		
		return true;
	}
	
	/*
	 * Insert row
	 */
	private function insert($stage_name, $is_group, $sort_order) {
		global $wpdb;

		$stage_name = $this->clean($stage_name);
		
		if (!$this->valid($stage_name, $is_group, $sort_order)) {
			return false;
		}
		
		$sql = "INSERT INTO {$wpdb->prefix}{$this->prefix}stage (stage_name, is_group, sort_order)
				VALUES (%s, %d, %d)";
		
		$ret = $wpdb->query( $wpdb->prepare( $sql, $stage_name, $is_group, $sort_order) );
		
		if ($ret == 1) {
			return $wpdb->insert_id;
		} else {
			return false;
		}
	}
	
	/*
	 * Update row
	 */
	private function update($stage_id, $stage_name, $is_group, $sort_order) {
		global $wpdb;
		
		$stage_name = $this->clean($stage_name);
		
		if (!$this->valid($stage_name, $is_group, $sort_order)) {
			return false;
		}
		
		$sql = "UPDATE {$wpdb->prefix}{$this->prefix}stage
				SET
					stage_name = %s,
					is_group = %d,
					sort_order = %d
				WHERE stage_id = %d";
		
		return $wpdb->query( $wpdb->prepare( $sql, $stage_name, $is_group, $sort_order, $stage_id ) );
	}
	
	/*
	 * Get row by id.
	 */
	private function get($stage_id) {
		global $wpdb;
		
		$sql = "SELECT stage_name, is_group, sort_order
				FROM {$wpdb->prefix}{$this->prefix}stage WHERE stage_id = %d";
		
		$row = $wpdb->get_row( $wpdb->prepare($sql, $stage_id) , ARRAY_A );
		
		if (!is_null($row)) {
			foreach ($row as $key=>$r) {
				$row[$key] = $this->unclean($r);
			}
		}
		
		return ($row ? $row : array());
	}
	
	/*
	 * Delete row
	 */
	private function delete($stage_id) {
		global $wpdb;
		
		$sql = "SELECT COUNT(*) FROM {$wpdb->prefix}{$this->prefix}match WHERE stage_id = %d";
		$count = $wpdb->get_var($wpdb->prepare($sql, $stage_id));
		if ($count) {
			$this->setMessage(__('Can not delete a stage with matches', EURO_TD), true);
			return false;
		}
		
		$sql = "DELETE FROM {$wpdb->prefix}{$this->prefix}stage WHERE stage_id = %d";
		
		$wpdb->query( $wpdb->prepare( $sql, $stage_id ) );
	}
	
	
	/**
	 * Get a list of stages in a dropdown select box
	 * 
	 * @param $stage_id - Preselect this stage
	 */
	function getStages($stage_id, $empty = true, $id = 'stage_id', $empty_str = '') {
		global $wpdb;
		
		$sql = "SELECT stage_id, stage_name FROM {$wpdb->prefix}{$this->prefix}stage ORDER BY sort_order";
		
		$result = $wpdb->get_results( $sql );
		
		$output = '<select name="'.$id.'" id="'.$id.'">';
		if ($empty) $output .= '<option value = "-1">'.$empty_str.'</option>';

		foreach ($result as $row) {
			$output .= "<option ";
			if (!is_null($id) && $stage_id == $row->stage_id) {
				$output .= " selected ";
			}
			$output .= "value=\"$row->stage_id\">".$this->unclean($row->stage_name)."</option>";
		}
		$output .= "</select>";
		
		return $output;
	}
	
}
?>