<?php
function rswpthemes_awt_minimalblog_ocdc(){
	$demo_lists = array();
	$demo_lists['minimalblog-free'] = array(
            'title' => __( 'Minimalblog Free', 'rspbpc' ),/*Title*/
            'is_pro' => false, /*Is Premium*/
            'type' => 'free', /*Optional eg gutentor, elementor or other page builders or type*/
            'author' => __( 'rswpthemes' ),/*Author Name*/
            'keywords' => array( 'Minimalblog', 'blog' ),/*Search keyword*/
            'categories' => array( 'free' ),/*Categories*/
               'template_url' => array(
                   'content' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/minimalblog/content.json',
                   'options' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/minimalblog/options.json',
                   'widgets' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/minimalblog/widgets.json'
               ),
            'screenshot_url' => RSWPTHEMES_AWT_PLUGIN_URL . 'themes-demoes/demoes/minimalblog/minimalblog.jpg',
            'demo_url' => 'https://smarterthemes.com/demo/minimalblog-free/',
        );
	return $demo_lists;
}