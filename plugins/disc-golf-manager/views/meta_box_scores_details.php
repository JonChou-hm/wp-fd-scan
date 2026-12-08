<p>
    <label>Event: </label>
<?php echo $events; ?>
</p>

<p>
    <label>Division: </label>
<?php echo $divisions; ?>
</p>

<p>
    <label>Player: </label>
<?php echo $players; ?>
&nbsp;
&nbsp;
<?php if($initial_save): ?>
    <a href="post-new.php?post_type=disc_golf_players&redirect=score" class="add_new_player">Add New Player</a>
<?php else: ?>
    <a href="post-new.php?post_type=disc_golf_players&redirect=score-edit" class="add_new_player">Add New Player</a>
<?php endif; ?>
</p>

<div id="disc_golf_player2">
<p>
    <label>Player 2: </label>
<?php echo $players2; ?>
&nbsp;
&nbsp;
<?php if($initial_save): ?>
    <a href="post-new.php?post_type=disc_golf_players&redirect=score2" class="add_new_player">Add New Player</a>
<?php else: ?>
    <a href="post-new.php?post_type=disc_golf_players&redirect=score2-edit2" class="add_new_player">Add New Player</a>
<?php endif; ?>
</p>
</div>

<p>
    <label>R1: </label>
    <input type="text" name="r1" value="<?php echo esc_attr($r1); ?>">
</p>

<p>
    <label>R2: </label>
    <input type="text" name="r2" value="<?php echo esc_attr($r2); ?>">
</p>

<p>
    <label>R3: </label>
    <input type="text" name="r3" value="<?php echo esc_attr($r3); ?>">
</p>

<p>
    <label>R4: </label>
    <input type="text" name="r4" value="<?php echo esc_attr($r4); ?>">
</p>

<p>
    <label>R5: </label>
    <input type="text" name="r5" value="<?php echo esc_attr($r5); ?>">
</p>

<p>
    <label>Winnings: </label>
    <input type="text" name="winnings" value="<?php echo esc_attr($winnings); ?>">
</p>

<p>
    <label>Play-off Winner: </label>
    <select name="playoff_winner">
    <option value="No" <?php if($playoff_winner != 'No') echo 'selected'; ?>>No</option>
	<option value="Yes" <?php if($playoff_winner == 'Yes') echo 'selected'; ?>>Yes</option>
    </select>
</p>

<script>
window.disc_golf_events = JSON.parse('<?php echo $json; ?>');
window.disc_golf_doubles_events = JSON.parse('<?php echo $json_doubles_events; ?>');
<?php if($initial_save): ?>
window.disc_golf_initial_save = true;
<?php else: ?>
window.disc_golf_initial_save = false;
window.disc_golf_post_id = '<?php echo $post_id; ?>';
<?php endif; ?>
</script>
