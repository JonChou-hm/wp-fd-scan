<p>
    <label>League: </label>
<?php echo $leagues; ?>
</p>

<?php if($show_td): ?>
<p>
    <label>Tournament Director: </label>
<?php echo $td; ?>
</p>
<?php else: ?>
<?php echo $td; ?>
<?php endif; ?>

<p>
    <label>Doubles?
    <input type="checkbox" name="doubles" <?php if($doubles == 'on') echo 'checked'; ?> />
    </label>
</p>

<div>
    <label>Comments: </label>
<?php wp_editor($comments, 'disc_golf_comments', array('media_buttons' => false, 'textarea_name' => 'comments', 'teeny' => true, 'editor_height' => 300, 'wpautop' => false)); ?>
</div>

