<?php 
/**
 * Callback function that renders the single post title block on the front-end
 */
function pxtr_single_post_social_share_render_callback($attributes) {
    $post_id = get_the_ID();
    $post = get_post($post_id);
    if ( ! $post ) {
        return;
    }
    // Custom loop
    ob_start(); ?>
	<style>

        <?php          
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-social-icons",
                    'type' => [
                        "justify-content" => $attributes['iconsAlignment']['desktop'],
                        "gap" => $attributes['iconSpacing']['desktop']['val'].$attributes['iconSpacing']['desktop']['unit'],
                    ],
                ]));  
                if($attributes['colorType'] == 'custom' ){    
                    echo esc_attr(compileStyle([
                        'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-social-icons-wrapper .pxtr-single-post-social-icons a",
                        'type' => [
                            "color" => $attributes['iconCustomColor'],
                            "background-color" => $attributes['iconCustomBgColor'],
                        ],
                    ])); 
                }       
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-social-icons-wrapper .pxtr-single-post-social-icons a",
                    'type' => [
                        "font-size" => $attributes['iconSize']['desktop']['val'].$attributes['iconSize']['desktop']['unit'],
                        "height" => $attributes['iconWidth']['desktop']['val'].$attributes['iconWidth']['desktop']['unit'],
                        "width" => $attributes['iconWidth']['desktop']['val'].$attributes['iconWidth']['desktop']['unit'],
                        "border" => $attributes['iconBorderType'],
                        "border-radius" => $attributes['iconBorderRadius']['desktop'],
                        "margin" => $attributes['iconMargin']['desktop'],
                        "box-shadow" => $attributes['iconShadow'],
                    ],
                ]));        

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-social-icons-wrapper",
                    'type' => [
                        "margin" => $attributes['advMargin']['desktop'],
                        "padding" => $attributes['advPadding']['desktop'],
                        "z-index" => $attributes['advZindex'],
                    ],
                ]));
        ?>
        @media all and (max-width: 1024px){ 
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-social-icons",
                    'type' => [
                        "justify-content" => $attributes['iconsAlignment']['tablet'],
                        "gap" => $attributes['iconSpacing']['tablet']['val'].$attributes['iconSpacing']['tablet']['unit'],
                    ],
                ]));      
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-social-icons-wrapper .pxtr-single-post-social-icons a",
                    'type' => [
                        "font-size" => $attributes['iconSize']['tablet']['val'].$attributes['iconSize']['tablet']['unit'],
                        "height" => $attributes['iconWidth']['tablet']['val'].$attributes['iconWidth']['tablet']['unit'],
                        "width" => $attributes['iconWidth']['tablet']['val'].$attributes['iconWidth']['tablet']['unit'],
                        "border-width" => $attributes['iconBorderType']['width']['tablet'],
                        "border-radius" => $attributes['iconBorderRadius']['tablet'],
                        "margin" => $attributes['iconMargin']['tablet'],
                    ],
                ]));   

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-social-icons-wrapper",
                    'type' => [
                        "margin" => $attributes['advMargin']['tablet'],
                        "padding" => $attributes['advPadding']['tablet'],
                    ],
                ])); 
            ?>
        }
        @media all and (max-width: 767px) {
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']} .pxtr-single-post-social-icons",
                    'type' => [
                        "justify-content" => $attributes['iconsAlignment']['mobile'],
                        "gap" => $attributes['iconSpacing']['mobile']['val'].$attributes['iconSpacing']['mobile']['unit'],
                    ],
                ]));      
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-social-icons-wrapper .pxtr-single-post-social-icons a",
                    'type' => [
                        "font-size" => $attributes['iconSize']['mobile']['val'].$attributes['iconSize']['mobile']['unit'],
                        "height" => $attributes['iconWidth']['mobile']['val'].$attributes['iconWidth']['mobile']['unit'],
                        "width" => $attributes['iconWidth']['mobile']['val'].$attributes['iconWidth']['mobile']['unit'],
                        "border-width" => $attributes['iconBorderType']['width']['mobile'],
                        "border-radius" => $attributes['iconBorderRadius']['mobile'],
                        "margin" => $attributes['iconMargin']['mobile'],
                    ],
                ]));

                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.pxtr-single-post-social-icons-wrapper",
                    'type' => [
                        "padding" => $attributes['advPadding']['mobile'],
                        "margin" => $attributes['advMargin']['mobile'],
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".wp-block .pxtr-block-container-{$attributes['yourId']}.hidden-mobile",
                    'type' => [
                        "display" =>"block",
                        "opacity" => "0.5",
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.hidden-mobile",
                    'type' => [
                        "display" =>"block",
                    ],
                ]));
            ?>
        }
        @media screen and (min-width: 1024px){
            <?php
                echo esc_attr(compileStyle([
                    'selector' => ".wp-block .pxtr-block-container-{$attributes['yourId']}.hidden-desktop",
                    'type' => [
                        "display" =>"block",
                        "opacity" => "0.5",
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.hidden-desktop",
                    'type' => [
                        "display" =>"block",
                    ],
                ]));
            ?>
        }
        @media screen and (max-width: 1024px) and (min-width: 767px){
            <?php 
                echo esc_attr(compileStyle([
                    'selector' => ".wp-block .pxtr-block-container-{$attributes['yourId']}.hidden-tablet",
                    'type' => [
                        "display" =>"block",
                        "opacity" => "0.5",
                    ],
                ]));
                echo esc_attr(compileStyle([
                    'selector' => ".pxtr-block-container-{$attributes['yourId']}.hidden-tablet",
                    'type' => [
                        "display" =>"block",
                    ],
                ]));
            ?>
        }
    </style>
	<?php
        
    $allIcon = json_decode($attributes['chooseIcons'], true); 
    social_icons($post_id, $allIcon, $attributes);

    return ob_get_clean();
}
function social_icons($post_id , $allIcon, $attributes) {

    $post_link  = esc_url( get_the_permalink($post_id) );
    $post_title = get_the_title($post_id);

    $facebook_url = add_query_arg(
        array(
            'url' => $post_link,
        ),
        'https://www.facebook.com/share.php'
    );

    $twitter_url = add_query_arg(
        array(
            'url'  => $post_link,
            'text' => rawurlencode( html_entity_decode( wp_strip_all_tags( $post_title ), ENT_COMPAT, 'UTF-8' ) ),
        ),
        'http://twitter.com/share'
    );

    $email_title = str_replace( '&', '%26', $post_title );

    $email_url = add_query_arg(
        array(
            'subject' => wp_strip_all_tags( $email_title ),
            'body'    => $post_link,
        ),
        'mailto:'
    ); 

    $linkedin_url = add_query_arg(
        array('url'  => $post_link,
            'title' => rawurlencode( html_entity_decode( wp_strip_all_tags( $post_title ), ENT_COMPAT, 'UTF-8' ) )
        ),
        'https://www.linkedin.com/sharing/share-offsite/?url'
    );

    $pinterest_url = add_query_arg(
        array('url'  => $post_link,
            'title' => rawurlencode( html_entity_decode( wp_strip_all_tags( $post_title ), ENT_COMPAT, 'UTF-8' ) )
        ),
        'http://pinterest.com/pin/create/link/?url='
    );

    $reddit_url = add_query_arg(
        array('url' => $post_link,
            'title' => rawurlencode( html_entity_decode( wp_strip_all_tags( $post_title ), ENT_COMPAT, 'UTF-8' ) )
        ),
        'https://www.reddit.com/submit'
    );

    $telegram_url = add_query_arg(
        array('url' => $post_link,
            'title' => rawurlencode( html_entity_decode( wp_strip_all_tags( $post_title ), ENT_COMPAT, 'UTF-8' ) )
        ),
        'https://t.me/share/url?url='
    );

    $whatsapp_url = add_query_arg(
        array('text' => $post_link,
            'title' => rawurlencode( html_entity_decode( wp_strip_all_tags( $post_title ), ENT_COMPAT, 'UTF-8' ) )
        ),
        'https://api.whatsapp.com/send?text='
    ); ?>
    <script>
        function pinIt(){
            var e = document.createElement('script');
            e.setAttribute('type','text/javascript');
            e.setAttribute('charset','UTF-8');
            e.setAttribute('src','https://assets.pinterest.com/js/pinmarklet.js?r='+Math.random()*99999999);
            document.body.appendChild(e);
        }
    </script>
    <div class="pxtr-single-post-social-icons-wrapper pxtr-block-container-<?php echo esc_attr( $attributes['yourId'] ); ?> <?php echo esc_attr( $attributes['hideDesktop'] ? 'hidden-desktop' : '' ); ?> <?php echo esc_attr( $attributes['hideTablet'] ? 'hidden-tablet' : '' ); ?> <?php echo esc_attr( $attributes['hideMobile'] ? 'hidden-mobile' : '' ); ?>  <?php echo esc_attr( isset( $attributes['align'] ) ? 'align' . $attributes['align'] : '' ); ?>">
        <div class="pxtr-single-post-social-icons pxtr-single-post-social-icons-<?php echo esc_attr( $attributes['yourId'] ); ?> "> 
        <?php 
            foreach ($allIcon as $key => $value) {
                switch ($value['value']) {
                    case 'Facebook':?>
                        <a class="facebook" href="<?php echo esc_url("$facebook_url"); ?>" class="link " target="_blank" ><i class="fab fa-facebook"></i></a>
                        <?php
                    break;

                    case 'Twitter': ?>
                        <a class="x-twitter" href="<?php echo esc_url("$twitter_url"); ?>" class="link " target="_blank"><i class="fab fa-x-twitter"></i></a>
                        <?php
                    break;

                    case 'Mail': ?>
                        <a class="envelope" href="<?php echo esc_url("$email_url"); ?>" class="link " target="_blank" ><i class="fas fa-envelope-open"></i></a>
                        <?php
                    break;

                    case 'Linkedin': ?>
                        <a class="linkedin" href="<?php echo esc_url("$linkedin_url"); ?>" class="link " target="_blank" ><i class="fab fa-linkedin"></i></a>
                        <?php
                    break;
                    case 'Pinterest':?>
                        <a href="javascript:pinIt();" class="pinterest"><i class="fab fa-pinterest"></i></a>
                        <?php
                    break;

                    case 'Telegram': ?>
                        <a class="telegram" href="<?php echo esc_url("$telegram_url"); ?>" target="_blank" ><i class="fab fa-telegram"></i></a>
                        <?php
                    break;

                    case 'Whatsapp': ?>
                        <a class="whatsapp" href="<?php echo esc_url("$whatsapp_url"); ?>" target="_blank" ><i class="fab fa-whatsapp"></i></a>
                        <?php
                    break;

                    case 'Reddit': ?>
                        <a class="reddit" href="<?php echo esc_url("$reddit_url"); ?>" target="_blank" ><i class="fab fa-reddit"></i></a>
                        <?php
                    break;

                    case 'Print_r': ?>
                        <a class="print-r" href="javascript:window.print()"> <i class="fas fa-print"></i></a>
                        <?php
                    break;

                    default:
                    break;
                }
            }
        ?>
        </div>
    </div>
<?php 
} 
