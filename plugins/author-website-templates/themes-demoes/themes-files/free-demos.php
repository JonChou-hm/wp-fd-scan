<?php
function rswpthemes_awt_free_demoes_ocdc(){
	$demo_lists = array();
	$demo_lists['author-pro'] = array(
        'title' => __( 'AuthorPro Free Demo', 'rspbpc' ),/*Title*/
        'is_pro' => false, /*Is Premium*/
        'type' => 'free', /*Optional eg gutentor, elementor or other page builders or type*/
        'author' => __( 'rswpthemes' ),/*Faith Name*/
        'keywords' => array( 'Author Pro', 'author' ),/*Search keyword*/
        'categories' => array( 'free' ),/*Categories*/
           'template_url' => array(
               'content' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/author-pro/content.json',/*Full URL Path to content.json*/
               'options' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/author-pro/options.json',/*Full URL Path to options.json*/
               'widgets' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/author-pro/widgets.json'/*Full URL Path to widgets.json*/
           ),
        'screenshot_url' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/author-pro/author-pro.jpg',/*Full URL Path to demo screenshot image*/
        'demo_url' => 'https://rswpthemes.com/demo-page/?demo=author-pro-demo-selector',/*Full URL Path to Live Demo*/
     );
     $demo_lists['child-author'] = array(
        'title' => __( 'Child Author Free Demo', 'rspbpc' ),/*Title*/
        'is_pro' => false, /*Is Premium*/
        'type' => 'free', /*Optional eg gutentor, elementor or other page builders or type*/
        'author' => __( 'rswpthemes' ),/*Faith Name*/
        'keywords' => array( 'Child Author', 'author' ),/*Search keyword*/
        'categories' => array( 'free' ),/*Categories*/
           'template_url' => array(
               'content' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/child-author/content.json',/*Full URL Path to content.json*/
               'options' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/child-author/options.json',/*Full URL Path to options.json*/
               'widgets' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/child-author/widgets.json'/*Full URL Path to widgets.json*/
           ),
        'screenshot_url' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/free-demos/child-author/child-author.jpg',/*Full URL Path to demo screenshot image*/
        'demo_url' => 'https://rswpthemes.com/demo-page/?demo=author-pro-demo-selector',/*Full URL Path to Live Demo*/
     );
	return $demo_lists;
}