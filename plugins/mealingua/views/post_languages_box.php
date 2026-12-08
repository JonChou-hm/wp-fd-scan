<?php if (!empty($post_translations_links_string)): ?>
    <?php echo $post_translations_links_string; ?>
    <br /><br />
<?php endif; ?>

<a class="button" href="<?php echo home_url() ?>/wp-admin/post-new.php?post_type=<?php echo PluginusNet_Mealingua::$post_type_name ?>&mealingua_original_post_id=<?php echo $post_id ?>"><?php _e("Add translation", 'mealingua') ?></a><br />


