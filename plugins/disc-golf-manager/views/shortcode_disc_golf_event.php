<?php if($show_event): ?>
<div id="disc_golf_event">
	<div>
		<label>Date</label>
		<span><?php echo $date; ?></span>
	</div>
	<?php if(trim($location)): ?>
	<div>
		<label>Location</label>
		<span><?php echo $location; ?></span>
	</div>
	<?php endif; ?>
	<?php if($tournament_director): ?>
	<div>
		<label>Tournament Director</label>
		<span><?php echo $tournament_director; ?></span>
	</div>
	<?php endif; ?>
	<div>
		<label>Total Players</label>
		<span><?php echo $total_players; ?></span>
	</div>
	<?php if($details): ?>
	<div>
		<label>Details</label> <a href="#" class="show_details show">Show Details</a><a href="#" class="hide_details">Hide Details</a>
		<div class="details">
		<?php echo $details; ?>
		</div>
	</div>
	<?php endif; ?>
</div>
<?php endif; ?>
<div id="disc_golf_filters">
</div>
<div id="disc_golf_tables">
</div>

<script>
window.disc_golf_event = JSON.parse('<?php echo $json_event; ?>');
window.disc_golf_events = JSON.parse('<?php echo $json_events; ?>');
window.disc_golf_event_base_url = '<?php echo $event_base_url; ?>';
window.disc_golf_player_base_url = '<?php echo $player_base_url; ?>';
</script>
