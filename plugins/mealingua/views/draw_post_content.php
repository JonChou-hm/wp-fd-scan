<?php

wp_reset_query();
if ($lang_id == PluginusNet_Mealingua::$default_language) {
    query_posts(array('post__in' => array($post_id), 'post_type' => array('post', 'page')));
} else {    
    query_posts(array('post__in' => array($translation[0]->ID), 'post_type' => PluginusNet_Mealingua::$post_type_name));
}
?>

<?php if (have_posts()) : while (have_posts()) : the_post(); ?>
        <?php the_content() ?>
        <?php

    endwhile;
endif;
wp_reset_query();
?>
