<?php $you_see_translation = 0; ?>

<?php if (!empty($translations)) : ?>
    <span class="mealingua_flags_panel">
        <?php global $post; ?>
        <?php
        if ($post->post_type == PluginusNet_Mealingua::$post_type_name) {
            $you_see_translation = PluginusNet_Mealingua::get_post_of_translation($post_id);
        }
        ?>

        <a href="<?php echo get_permalink($you_see_translation) ?>" data-you_see_translation="<?php echo $you_see_translation ?>" data-lang-id="<?php echo PluginusNet_Mealingua::$default_language ?>" data-post-id="<?php echo $post_id ?>" class="js_mealingua_panels_flag <?php echo(($post_id == $post->ID AND $you_see_translation == 0) ? "selected_language" : "") ?>"><img src="<?php echo PluginusNet_Mealingua::get_default_language_flag() ?>" alt="<?php echo PluginusNet_Mealingua::$default_language ?>" /></a>

        <?php
        foreach ($translations as $translation) {
            $lang = "";
            $lang_id = 0;
            if (isset($translation->taxonomies[0])) {
                $lang = $translation->taxonomies[0]->name;
                $lang_id = $translation->taxonomies[0]->term_id;
            }
            ?>
            <a href="<?php echo get_post_permalink($translation->ID) ?>" data-you_see_translation="<?php echo $you_see_translation ?>" data-lang-id="<?php echo $lang_id ?>" data-post-id="<?php echo $post_id ?>" class="js_mealingua_panels_flag <?php echo($translation->ID === $post_id ? "selected_language" : "") ?>"><img src="<?php echo $translation->flag ?>" alt="<?php echo $lang ?>" /></a>

            <?php
        }
        ?>
    <?php endif; ?>
</span>

<span id="mealingua_content_<?php echo($you_see_translation != 0 ? $you_see_translation : $post_id) ?>">
    <?php echo $content; ?>
</span>


