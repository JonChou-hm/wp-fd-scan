<!--
 * Gallery.
 *
 * @package fwdssc
 * @since fwdssc 1.0 
-->

<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>

<!-- Gallery. -->
<div id="fwdssc_add_gallery" class="fwdssc-dialog" data-title="<?php esc_attr_e('Add New Gallery', 'shader-spiral-carousel'); ?>">
    
    <div class="flex">
        <div class="col1">
            <label for="fwdssc_add_gallery_name"><?php esc_html_e('Gallery name:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_add_gallery_name" class="input"/>
        </div>
    </div>

    <div class="flex">
        <div class="col1">
            <label for="fwdssc_add_gallery_image"><?php esc_html_e('Gallery image:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_add_gallery_image_input" class="input"/>
            <div class="fwdssc-small-close-button-holder">
                <div id="fwdssc_remove_gallery_image_button" class="fwdssc-dialog-remove-image"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M13.6165 1.66602H6.3915C3.5665 1.66602 1.6665 3.64935 1.6665 6.59935V13.4085C1.6665 16.3502 3.5665 18.3327 6.3915 18.3327H13.6165C16.4415 18.3327 18.3332 16.3502 18.3332 13.4085V6.59935C18.3332 3.64935 16.4415 1.66602 13.6165 1.66602V1.66602Z" fill="white"/><path fill-rule="evenodd" clip-rule="evenodd" d="M6.3915 1.66602H13.6165C16.4415 1.66602 18.3332 3.64935 18.3332 6.59935V13.4085C18.3332 16.3502 16.4415 18.3327 13.6165 18.3327H6.3915C3.5665 18.3327 1.6665 16.3502 1.6665 13.4085V6.59935C1.6665 3.64935 3.5665 1.66602 6.3915 1.66602ZM12.5082 12.4993C12.7915 12.2169 12.7915 11.7585 12.5082 11.4752L11.0248 9.99185L12.5082 8.50768C12.7915 8.22518 12.7915 7.75852 12.5082 7.47518C12.2248 7.19102 11.7665 7.19102 11.4748 7.47518L9.99984 8.95768L8.5165 7.47518C8.22484 7.19102 7.7665 7.19102 7.48317 7.47518C7.19984 7.75852 7.19984 8.22518 7.48317 8.50768L8.9665 9.99185L7.48317 11.4669C7.19984 11.7585 7.19984 12.2169 7.48317 12.4993C7.62484 12.641 7.8165 12.7169 7.99984 12.7169C8.1915 12.7169 8.37484 12.641 8.5165 12.4993L9.99984 11.0252L11.4832 12.4993C11.6248 12.6502 11.8082 12.7169 11.9915 12.7169C12.1832 12.7169 12.3665 12.641 12.5082 12.4993Z" fill="#eb1919"/></svg></div>
            </div>
            <img id="fwdssc_add_gallery_img"/>
            
            <div id="fwdssc_add_gallery_image_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
           
            
            <p><?php esc_html_e('Add an optional image for visual reference.', 'shader-spiral-carousel'); ?></p>
        </div>
    </div>

</div>


<div id="fwdssc_edit_gallery" class="fwdssc-dialog" data-title="<?php esc_attr_e('Edit Gallery', 'shader-spiral-carousel'); ?>">
    
    <div class="flex">
        <div class="col1">
            <label for="fwdssc_edit_gallery_name"><?php esc_html_e('Gallery name:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_edit_gallery_name" class="input"/>
        </div>
    </div>

    <div class="flex">
        <div class="col1">
            <label for="fwdssc_edit_gallery_image"><?php esc_html_e('Gallery image:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_edit_gallery_image_input" class="input"/>

            <div class="fwdssc-small-close-button-holder">
                <div id="fwdssc_edit_remove_gallery_image_button" class="fwdssc-dialog-remove-image"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M13.6165 1.66602H6.3915C3.5665 1.66602 1.6665 3.64935 1.6665 6.59935V13.4085C1.6665 16.3502 3.5665 18.3327 6.3915 18.3327H13.6165C16.4415 18.3327 18.3332 16.3502 18.3332 13.4085V6.59935C18.3332 3.64935 16.4415 1.66602 13.6165 1.66602V1.66602Z" fill="white"/>
                <path fill-rule="evenodd" clip-rule="evenodd" d="M6.3915 1.66602H13.6165C16.4415 1.66602 18.3332 3.64935 18.3332 6.59935V13.4085C18.3332 16.3502 16.4415 18.3327 13.6165 18.3327H6.3915C3.5665 18.3327 1.6665 16.3502 1.6665 13.4085V6.59935C1.6665 3.64935 3.5665 1.66602 6.3915 1.66602ZM12.5082 12.4993C12.7915 12.2169 12.7915 11.7585 12.5082 11.4752L11.0248 9.99185L12.5082 8.50768C12.7915 8.22518 12.7915 7.75852 12.5082 7.47518C12.2248 7.19102 11.7665 7.19102 11.4748 7.47518L9.99984 8.95768L8.5165 7.47518C8.22484 7.19102 7.7665 7.19102 7.48317 7.47518C7.19984 7.75852 7.19984 8.22518 7.48317 8.50768L8.9665 9.99185L7.48317 11.4669C7.19984 11.7585 7.19984 12.2169 7.48317 12.4993C7.62484 12.641 7.8165 12.7169 7.99984 12.7169C8.1915 12.7169 8.37484 12.641 8.5165 12.4993L9.99984 11.0252L11.4832 12.4993C11.6248 12.6502 11.8082 12.7169 11.9915 12.7169C12.1832 12.7169 12.3665 12.641 12.5082 12.4993Z" fill="#eb1919"/>
                </svg></div>
            </div>

            <img id="fwdssc_edit_gallery_img"/>
           
            <div id="fwdssc_edit_gallery_image_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>

            <p><?php esc_html_e('Add an optional image for visual reference.', 'shader-spiral-carousel'); ?></p>
        </div>
    </div>
</div>


<div id="fwdssc_delete_gallery" class="fwdssc-dialog" data-title="<?php esc_attr_e('Delete Gallery', 'shader-spiral-carousel'); ?>">
    <p class="center"><?php esc_html_e('Are you sure you want to delete this gallery?', 'shader-spiral-carousel'); ?></p>
</div>


<!-- Items. -->
<div id="fwdssc_add_item" class="fwdssc-dialog" data-title="<?php esc_attr_e('Add New Item', 'shader-spiral-carousel'); ?>">

    <div class="flex">
        <div class="col1">
            <label for="fwdssc_add_item_name"><?php esc_html_e('Item name:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_add_item_name" class="input"/>
        </div>
    </div>

    <div class="flex">
        <div class="col1">
            <label for="fwdssc_add_item_source"><?php esc_html_e('Item source:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_add_item_source" class="input"/>
            <div id="fwdssc_add_item_source_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
            <p>
                <?php esc_html_e('Image or video ', 'shader-spiral-carousel'); ?>
                <strong><?php esc_html_e('.jpg, .jpeg, .png, .webp, .mp4', 'shader-spiral-carousel'); ?></strong>
                <?php esc_html_e(' path.', 'shader-spiral-carousel'); ?>
            </p>
        </div>
    </div>


    <!-- Item caption -->
    <div class="flex">
        <div class="col1">
            <label for="fwdssc_add_item_caption"><?php esc_html_e('Item title:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <?php 
            $settings = array(
                "media_buttons" => false,
                'media_buttons' => false,
                'tinymce'      => false,  
                'quicktags'    => true, 
                'textarea_rows'=> 6,
                "editor_class" => "fwd_editor_class",
            );
            wp_editor("", "wpAddItemCaption", $settings);
            ?>
            <p>
                <?php esc_html_e('Optional item caption, below is the template just copy and paste it, to format the classes use the plugin ', 'shader-spiral-carousel'); ?>
                <strong><?php esc_html_e('CSS Editor', 'shader-spiral-carousel'); ?></strong>
            </p>
            <p><?php esc_html_e('<p class="caption-title">Item Caption Title</p><p class="caption-desc">Item caption description</p>', 'shader-spiral-carousel');  ?>
            </p>

        </div>
    </div>


    <!-- Action. -->
    <div class="flex item-action">
        <div class="col1">
            <label for="fwdssc_add_item_source"><?php esc_html_e('Action:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <select id="item_action" class="select">
                <option value="none"><?php esc_html_e('None', 'shader-spiral-carousel'); ?></option>
                <option value="link"><?php esc_html_e('Link', 'shader-spiral-carousel'); ?></option>
                <option value="lightbox"><?php esc_html_e('Lightbox', 'shader-spiral-carousel'); ?></option>
            </select>
            <p>
                <?php esc_html_e('Item action (item click action) ', 'shader-spiral-carousel'); ?>
            </p>
        </div>
    </div>

    <!-- Link type. -->
    <div id="link">

        <div class="flex">
            <div class="col1">
                <label id="link_src_label"><?php esc_html_e('Page URL', 'shader-spiral-carousel'); ?></label>
            </div>
            <div class="col2">
                <input id="link_src" class="input" type="text" class="text ui-widget-content ui-corner-all">
                <p>
                    <?php esc_html_e('The page URL that will be opened when the thumbnails is clicked.', 'shader-spiral-carousel'); ?>
                </p>
            </div>
        </div>

       <div class="flex">
            <div class="col1">
                <label><?php esc_html_e('Target', 'shader-spiral-carousel'); ?></label>
            </div>
            <div class="col2">
                <select id="link_target" class="select">
                    <option value="_blank"><?php esc_html_e('_blank', 'shader-spiral-carousel'); ?></option>
                    <option value="_self"><?php esc_html_e('_self', 'shader-spiral-carousel'); ?></option>
                </select>
                <p>
                    <?php esc_html_e('_blank will open in a new page, _self will open in the same page.', 'shader-spiral-carousel'); ?>
                </p>
            </div>
        </div>

    </div>


    <!-- Lightbox. -->
    <div id="lightbox">

    <?php
        $f_class = 'init';
        if(FWDSSC::$INIT){
            $f_class = 'no-init';
        }
    ?>

    <?php if (FWDSSC::$INIT) { ?>
        
        <div class="fwdssc-upgrade-to-pro">
           <div class="fwdssc-upgrade-to-pro-text">
                <?php
                printf(
                    /* translators: %s is the Upgrade to Pro button/link */
                    esc_html__( '%s to unlock the lightbox features.', 'shader-spiral-carousel' ),
                    '<a class="fwdssc-upgrade-to-pro-button" href="' . esc_url( 'https://fwdapps.net/products/shader-spiral-carousel' ) . '" target="_blank">' .
                        esc_html__( 'Upgrade to Pro', 'shader-spiral-carousel' ) .
                    '</a>'
                );
                ?>
            </div>
          
        </div>
        <?php } ?>

        <div class="fwdssc <?php echo esc_attr( $f_class ); ?>">  
       
            <!-- Lightbox source -->
            <div class="flex">
                <div class="col1">
                    <label id="rl_src_label"><?php esc_html_e('Lightbox source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="fwdssc_rl_src" class="text ui-widget-content ui-corner-all">
                    <div id="fwdssc_rl_button_src" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                    <p>
                        <?php esc_html_e('Add the video path, .mp3 source/URL, .mp4 source/URL,  HLS/.m3u8 URL, image source/URL (.jpg, .jpeg, .png), Vimeo video URL, Youtube video URL, page URL, google map embed URL, .pdf source/URL or element id ex:myDiv to be opened in the lighbox when the thumbnail is clicked.', 'shader-spiral-carousel'); ?>
                    </p>               
                </div>
            </div>
        
            <!-- Video poster source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Video poster source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_poster_src" class="text ui-widget-content ui-corner-all">
                    <div id="fwdssc_add_poster_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                    <p>
                        <?php esc_html_e('Add optional video poster (jpg, .jpeg, ,png).', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Subtitle source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Subtitle source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_subtitle_src" class="text ui-widget-content ui-corner-all">
                    <div id="fwdssc_rl_subtitle_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                    <p>
                        <?php esc_html_e('The subtitle source, you can find in the download files a sample, the subtitle format must be .srt.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>
        
            <!-- Thumbnails preview source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Thumbnails preview source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_preview_src" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('Set this to auto if you want thumbnails previews to be auto generated, please note that the auto feature does not work with Youtube or Vimeo. It is also possible to add custom .vtt source/URL, a sample for this file can be found in the download files.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- VAST/IMA SDK source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('VAST/IMA SDK source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_vast_src" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The VAST/VMAP URL or IMA SDK URL.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Video password -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Video password:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_password" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The video password, this will me MD5 encrypted', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Item max width -->
            <div class="flex">
                <div class="col1">
                    <label id="item_max_width_label"><?php esc_html_e('Item max width:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input number" id="rl_item_max_width" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The item max width in px, this will overwrite the default item width from the preset. Please note that this dose not applies if the lightbox is displaying an image.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Item max height -->
            <div class="flex">
                <div class="col1">
                    <label id="item_max_height_label"><?php esc_html_e('Item max height:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input number" id="rl_item_max_height" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The item max height in px, this will overwrite the default item height from the preset. Please note that this dose not applies if the lightbox is displaying an image.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Lightbox caption -->
            <div class="flex">
                <div class="col1">
                    <label for="fwdssc_rl_caption"><?php esc_html_e('Lightbox caption:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <?php 
                    $settings = array(
                    "media_buttons" => false,
                        'media_buttons' => false,
                        'tinymce'      => false,  
                        'quicktags'    => true, 
                        'textarea_rows'=> 6,
                        "editor_class" => "fwd_editor_class",
                    );
                    wp_editor("", "wpRLCaption", $settings);
                    ?>
                    <p>
                        <?php esc_html_e('Optional lightbox caption, below is the template just copy and paste it, to format the classes use the plugin ', 'shader-spiral-carousel'); ?>
                        <strong><?php esc_html_e('CSS Editor', 'shader-spiral-carousel'); ?></strong>
                    </p>
                    <div class="fwdssc-caption-template-text">
                        &lt;p class="fwdrl-title"&gt;Title&lt;/p&gt;&lt;p class="fwdrl-desc"&gt;Description.&lt;/p&gt;
                    </div>

                </div>
            </div>

        </div>
      
    </div>

</div>

    
<div id="fwdssc_edit_item" class="fwdssc-dialog" data-title="<?php esc_attr_e('Edit Item', 'shader-spiral-carousel'); ?>">

    <div class="flex">
        <div class="col1">
            <label for="fwdssc_edit_item_name"><?php esc_html_e('Item name:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_edit_item_name" class="input"/>
        </div>
    </div>

    <div class="flex">
        <div class="col1">
            <label for="fwdssc_edit_item_source"><?php esc_html_e('Item source:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <input type="text" id="fwdssc_edit_item_source" class="input"/>
            <div id="fwdssc_edit_item_source_button" class="fwdssc-dialog-add-from-library">
                <!-- same SVG -->
                <?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?>
            </div>
            <p>
                <?php esc_html_e('Image or video ', 'shader-spiral-carousel'); ?>
                <strong><?php esc_html_e('.jpg, .jpeg, .png, .webp, .mp4', 'shader-spiral-carousel'); ?></strong>
                <?php esc_html_e(' path.', 'shader-spiral-carousel'); ?>
            </p>
        </div>
    </div>

    <!-- Item caption -->
    <div class="flex">
        <div class="col1">
            <label for="fwdssc_edit_item_caption"><?php esc_html_e('Item title:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <?php
            $settings = array(
                "media_buttons" => false,
                'tinymce'      => false,
                'quicktags'    => true,
                'textarea_rows'=> 6,
                "editor_class" => "fwd_editor_class",
            );
            wp_editor("", "wpEditItemCaption", $settings);
            ?>
            <p>
                <?php esc_html_e('Optional item caption, below is the template just copy and paste it, to format the classes use the plugin ', 'shader-spiral-carousel'); ?>
                <strong><?php esc_html_e('CSS Editor', 'shader-spiral-carousel'); ?></strong>
            </p>
            <p>
                <?php esc_html_e('<p class="caption-title">Item Caption Title</p><p class="caption-desc">Item caption description</p>', 'shader-spiral-carousel'); ?>
            </p>
        </div>
    </div>

    <!-- Action. -->
    <div class="flex item-action">
        <div class="col1">
            <label for="item_edit_action"><?php esc_html_e('Action:', 'shader-spiral-carousel'); ?></label>
        </div>
        <div class="col2">
            <select id="item_edit_action" class="select">
                <option value="none"><?php esc_html_e('None', 'shader-spiral-carousel'); ?></option>
                <option value="link"><?php esc_html_e('Link', 'shader-spiral-carousel'); ?></option>
                <option value="lightbox"><?php esc_html_e('Lightbox', 'shader-spiral-carousel'); ?></option>
            </select>
            <p>
                <?php esc_html_e('Item action (item click action) ', 'shader-spiral-carousel'); ?>
            </p>
        </div>
    </div>

    <!-- Link type. -->
    <div id="link_edit">

        <div class="flex">
            <div class="col1">
                <label id="link_edit_src_label"><?php esc_html_e('Page URL', 'shader-spiral-carousel'); ?></label>
            </div>
            <div class="col2">
                <input id="link_edit_src" class="input" type="text" class="text ui-widget-content ui-corner-all">
                <p>
                    <?php esc_html_e('The page URL that will be opened when the thumbnail is clicked.', 'shader-spiral-carousel'); ?>
                </p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <label><?php esc_html_e('Target', 'shader-spiral-carousel'); ?></label>
            </div>
            <div class="col2">
                <select id="link_edit_target" class="select">
                    <option value="_blank"><?php esc_html_e('_blank', 'shader-spiral-carousel'); ?></option>
                    <option value="_self"><?php esc_html_e('_self', 'shader-spiral-carousel'); ?></option>
                </select>
                <p>
                    <?php esc_html_e('_blank will open in a new page, _self will open in the same page.', 'shader-spiral-carousel'); ?>
                </p>
            </div>
        </div>

    </div>


    <!-- Lightbox. -->
    <div id="lightbox_edit">

        <?php if (FWDSSC::$INIT) { ?>
        
        <div class="fwdssc-upgrade-to-pro">
           <div class="fwdssc-upgrade-to-pro-text">
                <?php
                printf(
                    /* translators: %s is the Upgrade to Pro button/link */
                    esc_html__( '%s to unlock the lightbox features.', 'shader-spiral-carousel' ),
                    '<a class="fwdssc-upgrade-to-pro-button" href="' . esc_url( 'https://fwdapps.net/products/shader-spiral-carousel' ) . '" target="_blank">' .
                        esc_html__( 'Upgrade to Pro', 'shader-spiral-carousel' ) .
                    '</a>'
                );
                ?>
            </div>
          
        </div>
        <?php } ?>

        <div class="fwdssc <?php echo esc_attr( $f_class ); ?>"> 

            <!-- Lightbox source -->
            <div class="flex">
                <div class="col1">
                    <label id="rl_src_label"><?php esc_html_e('Lightbox source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="fwdssc_rl_edit_src" class="text ui-widget-content ui-corner-all">
                    <div id="fwdssc_rl_edit_button_src" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                    <p>
                        <?php esc_html_e('Add the video path, .mp3 source/URL, .mp4 source/URL,  HLS/.m3u8 URL, image source/URL (.jpg, .jpeg, .png), Vimeo video URL, Youtube video URL, page URL, google map embed URL, .pdf source/URL or element id ex:myDiv to be opened in the lighbox when the thumbnail is clicked.', 'shader-spiral-carousel'); ?>
                    </p>               
                </div>
            </div>
        
            <!-- Video poster source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Video poster source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_edit_poster_src" class="text ui-widget-content ui-corner-all">
                    <div id="fwdssc_edit_poster_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                    <p>
                        <?php esc_html_e('Add optional video poster (jpg, .jpeg, ,png).', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>
    
            <!-- Subtitle source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Subtitle source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_edit_subtitle_src" class="text ui-widget-content ui-corner-all">
                    <div id="fwdssc_rl_edit_subtitle_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                    <p>
                        <?php esc_html_e('The subtitle source, you can find in the download files a sample, the subtitle format must be .srt.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>
        

            <!-- Thumbnails preview source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Thumbnails preview source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_edit_preview_src" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('Set this to auto if you want thumbnails previews to be auto generated, please note that the auto feature does not work with Youtube or Vimeo. It is also possible to add custom .vtt source/URL, a sample for this file can be found in the download files.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- VAST/IMA SDK source -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('VAST/IMA SDK source:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_edit_vast_src" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The VAST/VMAP URL or IMA SDK URL.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Video password -->
            <div class="flex">
                <div class="col1">
                    <label><?php esc_html_e('Video password:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input" id="rl_edit_password" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The video password, this will me MD5 encrypted', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Item max width -->
            <div class="flex">
                <div class="col1">
                    <label id="item_max_width_label"><?php esc_html_e('Item max width:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input number" id="rl_edit_item_max_width" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The item max width in px, this will overwrite the default item width from the preset. Please note that this dose not applies if the lightbox is displaying an image.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Item max height -->
            <div class="flex">
                <div class="col1">
                    <label id="item_max_height_label"><?php esc_html_e('Item max height:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <input type="text" class="input number" id="rl_edit_item_max_height" class="text ui-widget-content ui-corner-all">
                    <p>
                        <?php esc_html_e('The item max height in px, this will overwrite the default item height from the preset. Please note that this dose not applies if the lightbox is displaying an image.', 'shader-spiral-carousel'); ?>
                    </p>
                </div>
            </div>

            <!-- Lightbox caption -->
            <div class="flex">
                <div class="col1">
                    <label for="fwdssc_rl_caption"><?php esc_html_e('Lightbox caption:', 'shader-spiral-carousel'); ?></label>
                </div>
                <div class="col2">
                    <?php 
                    $settings = array(
                    "media_buttons" => false,
                        'media_buttons' => false,
                        'tinymce'      => false,  
                        'quicktags'    => true, 
                        'textarea_rows'=> 6,
                        "editor_class" => "fwd_editor_class",
                    );
                    wp_editor("", "wpRLEditCaption", $settings);
                    ?>
                    <p>
                        <?php esc_html_e('Optional lightbox caption, below is the template just copy and paste it, to format the classes use the plugin ', 'shader-spiral-carousel'); ?>
                        <strong><?php esc_html_e('CSS Editor', 'shader-spiral-carousel'); ?></strong>
                    </p>
                    <div class="fwdssc-caption-template-text">
                        &lt;p class="fwdrl-title"&gt;Title&lt;/p&gt;&lt;p class="fwdrl-desc"&gt;Description.&lt;/p&gt;
                    </div>

                </div>
            </div>

        </div>

      
    </div>

</div>


<div id="fwdssc_delete_item" class="fwdssc-dialog" data-title="<?php esc_attr_e('Delete Item', 'shader-spiral-carousel'); ?>">
    <p class="center"><?php esc_html_e('Are you sure you want to delete this item?', 'shader-spiral-carousel'); ?></p>
</div>


<!-- Generate gallery. -->
<div id="fwdssc_galleries_main"> 

    <h1 id="fwdssc_galleries_header"><?php esc_html_e('Galleries Manager', 'shader-spiral-carousel'); ?></h1>

    <div id="fwdssc_add_gallery_button" class="add-gallery-or-item"><span><svg width="28" height="28" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M14.0491 9.28369V18.8149" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M18.8195 14.0494H9.27844" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M1.06665 14.0494C1.06665 4.31321 4.31297 1.06689 14.0491 1.06689C23.7852 1.06689 27.0316 4.31321 27.0316 14.0494C27.0316 23.7855 23.7852 27.0318 14.0491 27.0318C4.31297 27.0318 1.06665 23.7855 1.06665 14.0494Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><?php esc_html_e('Add New Gallery', 'shader-spiral-carousel'); ?></div>

    <!-- No galleries. -->
    <em id="fwdssc_no_galleries"><?php esc_html_e('No galleries are available.', 'shader-spiral-carousel'); ?></em>

    <!-- Galleries. -->
    <!-- Galleries. -->
    <div id="fwdssc_galleries">
        <?php
        // Start with WP's default allowed HTML for posts, then add SVG bits.
        $allowed_html = wp_kses_allowed_html( 'post' );
        $allowed_html['svg'] = array(
            'xmlns'          => true,
            'width'          => true,
            'height'         => true,
            'viewBox'        => true,
            'fill'           => true,
        );
        $allowed_html['path'] = array(
            'd'              => true,
            'fill'           => true,
            'stroke'         => true,
            'stroke-width'   => true,
            'stroke-linecap' => true,
            'stroke-linejoin'=> true,
            'fill-rule'      => true,
            'clip-rule'      => true,
        );

        if ( isset( $this->data->galleries_ar ) ) {
            $galleries_html = '';

            foreach ( $this->data->galleries_ar as $gallery ) {
                $gallery_id  = isset( $gallery['id'] ) ? $gallery['id'] : '';
                $name        = isset( $gallery['name'] ) ? $gallery['name'] : '';
                $artwork_src = isset( $gallery['artworkSrc'] ) ? $gallery['artworkSrc'] : '';
                $items_count = isset( $gallery['itemsAr'] ) ? count( $gallery['itemsAr'] ) : 0;

                $galleries_html .= '<div class="fwdssc-place-holder" id="gallery_' . esc_attr( $gallery_id ) . '">';
                $galleries_html .=   '<div class="fwdssc-main-gallery">';
                $galleries_html .=     '<div class="main-content">';
                $galleries_html .=       '<div class="fwdssc-img-holder">';
                $galleries_html .=         '<img class="fwdssc-gallery-img" src="' . esc_url( $artwork_src ) . '" alt="' . esc_attr( $name ) . '"/>';
                $galleries_html .=       '</div>';
                $galleries_html .=       '<h3 class="fwdssc-gallery-text">' . esc_html( $name ) . '</h3>';
                $galleries_html .=       '<h2 class="fwdssc-gallery-items-count">' . esc_html( $items_count ) . esc_html__( ' Items', 'shader-spiral-carousel' ) . '</h2>';
                $galleries_html .=       '<div class="fadpap-gallery-info">';
                $galleries_html .=         '<div class="fwdssc-dialog-button fwdssc-edit-gallery-items" id="gallery_' . esc_attr( $gallery_id ) . '_edit_items">' . esc_html__( 'Edit Gallery Items', 'shader-spiral-carousel' ) . '</div>';

                // delete icon SVG inline
                $galleries_html .=         '<div class="fwdssc-delete-gallery" id="gallery_' . esc_attr( $gallery_id ) . '_delete">
                    <svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M7.46666 9.73688L8.33095 23.9092C8.42649 25.4585 9.72997 26.6669 11.3093 26.6669H20.2548C21.7996 26.6669 23.0889 25.5093 23.2287 23.9974L24.5333 9.73688M7.46666 9.73688C6.18287 9.8248 5.33333 9.89379 5.33333 9.89379M7.46666 9.73688C9.7215 9.58245 13.316 9.36963 16 9.36963C18.684 9.36963 22.2785 9.58245 24.5333 9.73688M24.5333 9.73688C25.8171 9.8248 26.6667 9.89379 26.6667 9.89379" stroke="#292D32" stroke-width="1.5" stroke-linecap="round"/>
                        <path d="M12.8 8.79296V6.3335C12.8 5.78121 13.2477 5.3335 13.8 5.3335H18.2C18.7523 5.3335 19.2 5.78121 19.2 6.3335V8.79296" stroke="#292D32" stroke-width="1.5" stroke-linecap="round"/>
                        <path d="M11.7334 8.79297L13.8667 8.79297" stroke="#292D32" stroke-width="1.5" stroke-linecap="round"/>
                        <path d="M18.1333 8.79297H20.2666" stroke="#292D32" stroke-width="1.5" stroke-linecap="round"/>
                        <path d="M16 14.5586V21.4775" stroke="#292D32" stroke-width="1.5" stroke-linecap="round"/>
                        <path d="M11.7334 15.7119L11.7334 20.3245" stroke="#292D32" stroke-width="1.5" stroke-linecap="round"/>
                        <path d="M20.2666 15.7119L20.2666 20.3245" stroke="#292D32" stroke-width="1.5" stroke-linecap="round"/>
                    </svg>
                </div>';

                // edit icon SVG inline
                $galleries_html .=         '<div class="fwdssc-edit-gallery" id="gallery_' . esc_attr( $gallery_id ) . '_edit">
                    <svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M17.7803 26.0104H26.2829" stroke="#333333" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M21.4104 6.47868V6.47868C19.6184 5.13468 17.0771 5.49735 15.7331 7.28801C15.7331 7.28801 9.04907 16.192 6.7304 19.2813C4.41173 22.372 6.60507 26.2013 6.60507 26.2013C6.60507 26.2013 10.9304 27.196 13.2157 24.1493C15.5024 21.104 22.2184 12.156 22.2184 12.156C23.5624 10.3653 23.2011 7.82268 21.4104 6.47868Z" stroke="#333333" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M14.0055 9.61523L20.4908 14.4832" stroke="#333333" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>';

                $galleries_html .=       '</div>'; // .fadpap-gallery-info
                $galleries_html .=     '</div>';   // .main-content
                $galleries_html .=   '</div>';     // .fwdssc-main-gallery
                $galleries_html .= '</div>';       // .fwdssc-place-holder
            }

            // Escape the entire buffer against the allowlist (fixes PHPCS rule).
            echo wp_kses( $galleries_html, $allowed_html );
        }
        ?>
    </div>
    

    <!-- Items. -->
    <div id="fwdssc_add_item_button" class="add-item"><span><svg width="28" height="28" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M14.0491 9.28369V18.8149" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M18.8195 14.0494H9.27844" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M1.06665 14.0494C1.06665 4.31321 4.31297 1.06689 14.0491 1.06689C23.7852 1.06689 27.0316 4.31321 27.0316 14.0494C27.0316 23.7855 23.7852 27.0318 14.0491 27.0318C4.31297 27.0318 1.06665 23.7855 1.06665 14.0494Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><?php esc_html_e('Add New Item', 'shader-spiral-carousel'); ?></div>
    
    <em id="fwdssc_no_items"><?php esc_html_e('No items are available.', 'shader-spiral-carousel'); ?></em>

    <div id="fwdssc_items"></div>


    <!-- Update and reset presets buttons. -->
    <div id="fwdssc_buttons">
        <div id="fwdssc_update_galleries_button" class="fwdssc-dialog-button"><?php esc_html_e('Update Galleries', 'shader-spiral-carousel'); ?></div> 
        <div id="fwdssc_update_gallery_button" class="fwdssc-dialog-button"><?php esc_html_e('Update Gallery', 'shader-spiral-carousel'); ?></div>
        <div id="fwdssc_back_to_galleries_button" class="fwdssc-dialog-button"><?php esc_html_e('Back To Galleries', 'shader-spiral-carousel'); ?></div>
    </div>
</div>