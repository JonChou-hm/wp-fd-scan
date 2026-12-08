<i><?php _e("Select post OR page. You can`t select both. If you selected both, page will be selected automatically.", 'mealingua') ?></i><br />
<br />
<?php
if (!$mealingua_translations_post_id)
{
    if (isset($_GET['mealingua_original_post_id']))
    {
        $mealingua_translations_post_id = $_GET['mealingua_original_post_id'];
    }
}
?>

<?php if (!empty($posts)): ?>  
    Posts:<br />
    <select name="mealingua_translations_post_id" style="width: 100%">
        <option value="0"><?php _e("Select post", 'mealingua') ?></option>
        <?php foreach ($posts as $post) : ?>
            <option <?php echo($mealingua_translations_post_id == $post->ID ? "selected" : "") ?> value="<?php echo $post->ID ?>"><?php echo $post->post_title ?></option>
    <?php endforeach; ?>
    </select><br />
<?php endif; ?>

<br />
<hr />

<?php if (!empty($pages)): ?>  
    Pages:<br />
    <select name="mealingua_translations_page_id" style="width: 100%">
        <option value="0"><?php _e("Select page", 'mealingua') ?></option>
        <?php foreach ($pages as $page) : ?>
            <option <?php echo($mealingua_translations_post_id == $page->ID ? "selected" : "") ?> value="<?php echo $page->ID ?>"><?php echo $page->post_title ?></option>
    <?php endforeach; ?>
    </select>
<?php endif; ?>
<br />
<hr />
<cite>Powered by: <a href="http://www.pluginus.net" target="_blank">www.pluginus.net</a></cite>

