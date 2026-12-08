<!--
 * Presets.
 *
 * @package fwdssc
 * @since fwdssc 1.0 
-->

<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>

<!-- Reset preset dialog. -->
<div id="fwdssc_reset_presets" class="fwdssc-dialog" data-title="<?php esc_attr_e('Reset Preset', 'shader-spiral-carousel'); ?>">
    <p><?php esc_html_e('Are you sure you want to reset this preset?', 'shader-spiral-carousel'); ?></p>
</div>

<!-- Title. -->
<h1 class="fwdssc-main-header"><?php esc_html_e('Presets Manager', 'shader-spiral-carousel'); ?></h1>

<!-- Presets selector. -->
<div class="fwdssc-presets">
    <label for="fwdssc_presets"><?php esc_html_e('Select your preset:', 'shader-spiral-carousel'); ?></label>
    <select id="fwdssc_presets" class="fwdssc-presets-select"></select>
</div>

<!-- Tabs. -->
<div class="fwdssc-tabs">

    <div id="tabs_bar">
        <div id="tab_bar">

            <div data-tab="tab1" class="tab-button">
                <div class="menu-icon-holder">
                    <svg class="stroke" width="20" height="21" viewBox="0 0 20 21" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M18.8066 6.12361L18.1842 5.04352C17.6576 4.1296 16.4907 3.81432 15.5755 4.33872V4.33872C15.1399 4.59534 14.6201 4.66815 14.1307 4.54109C13.6413 4.41402 13.2226 4.09752 12.9668 3.66137C12.8023 3.38415 12.7139 3.06839 12.7105 2.74604V2.74604C12.7254 2.22922 12.5304 1.7284 12.17 1.35767C11.8096 0.986937 11.3145 0.777863 10.7975 0.778076H9.54348C9.03695 0.77807 8.5513 0.979914 8.19398 1.33895C7.83667 1.69798 7.63716 2.18459 7.63959 2.69112V2.69112C7.62458 3.73693 6.77246 4.57681 5.72655 4.5767C5.4042 4.57336 5.08844 4.48494 4.81122 4.32041V4.32041C3.89605 3.79601 2.7291 4.1113 2.20252 5.02522L1.53433 6.12361C1.00839 7.03639 1.31938 8.20261 2.22998 8.73231V8.73231C2.82189 9.07404 3.18652 9.70559 3.18652 10.3891C3.18652 11.0725 2.82189 11.7041 2.22998 12.0458V12.0458C1.32054 12.5719 1.00921 13.7353 1.53433 14.6454V14.6454L2.16591 15.7346C2.41263 16.1798 2.82659 16.5083 3.31618 16.6474C3.80577 16.7866 4.33062 16.7249 4.77461 16.476V16.476C5.21106 16.2213 5.73117 16.1516 6.21932 16.2822C6.70748 16.4128 7.12322 16.733 7.37415 17.1717C7.53868 17.4489 7.62709 17.7646 7.63044 18.087V18.087C7.63044 19.1435 8.48694 20 9.54348 20H10.7975C11.8505 20.0001 12.7055 19.1491 12.7105 18.0962V18.0962C12.7081 17.588 12.9089 17.1 13.2681 16.7407C13.6274 16.3814 14.1155 16.1807 14.6236 16.1831C14.9452 16.1917 15.2596 16.2798 15.5389 16.4394V16.4394C16.4517 16.9653 17.6179 16.6544 18.1476 15.7438V15.7438L18.8066 14.6454C19.0617 14.2075 19.1318 13.686 19.0012 13.1964C18.8706 12.7067 18.5502 12.2894 18.111 12.0367V12.0367C17.6717 11.784 17.3514 11.3666 17.2208 10.8769C17.0902 10.3873 17.1602 9.86582 17.4153 9.42796C17.5812 9.13834 17.8214 8.8982 18.111 8.73231V8.73231C19.0161 8.20289 19.3264 7.04349 18.8066 6.13277V6.13277V6.12361Z" stroke="#333333" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <ellipse cx="10.1751" cy="10.3891" rx="2.63616" ry="2.63616" stroke="#333333" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <span><?php esc_html_e('Main settings', 'shader-spiral-carousel'); ?></span>
            </div>

            <div data-tab="tab2" class="tab-button">
                <div class="menu-icon-holder">
                    <svg class="fill" width="24" height="25" viewBox="0 0 24 25" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M2.25 6.5C2.25 6.08579 2.58579 5.75 3 5.75H6C6.41421 5.75 6.75 6.08579 6.75 6.5C6.75 6.91421 6.41421 7.25 6 7.25H3C2.58579 7.25 2.25 6.91421 2.25 6.5Z" fill="#2C2C2C"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M2.25 18.5C2.25 18.0858 2.58579 17.75 3 17.75H6C6.41421 17.75 6.75 18.0858 6.75 18.5C6.75 18.9142 6.41421 19.25 6 19.25H3C2.58579 19.25 2.25 18.9142 2.25 18.5Z" fill="#2C2C2C"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M13.25 6.5C13.25 6.08579 13.5858 5.75 14 5.75L21 5.75C21.4142 5.75 21.75 6.08579 21.75 6.5C21.75 6.91421 21.4142 7.25 21 7.25L14 7.25C13.5858 7.25 13.25 6.91421 13.25 6.5Z" fill="#2C2C2C"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M13.25 18.5C13.25 18.0858 13.5858 17.75 14 17.75L21 17.75C21.4142 17.75 21.75 18.0858 21.75 18.5C21.75 18.9142 21.4142 19.25 21 19.25L14 19.25C13.5858 19.25 13.25 18.9142 13.25 18.5Z" fill="#2C2C2C"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M2.25 12.5C2.25 12.0858 2.58579 11.75 3 11.75H15C15.4142 11.75 15.75 12.0858 15.75 12.5C15.75 12.9142 15.4142 13.25 15 13.25H3C2.58579 13.25 2.25 12.9142 2.25 12.5Z" fill="#2C2C2C"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M7.25 6C7.25 4.75736 8.25736 3.75 9.5 3.75H10.5C11.7426 3.75 12.75 4.75736 12.75 6V7C12.75 8.24264 11.7426 9.25 10.5 9.25H9.5C8.25736 9.25 7.25 8.24264 7.25 7V6ZM9.5 5.25C9.08579 5.25 8.75 5.58579 8.75 6V7C8.75 7.41421 9.08579 7.75 9.5 7.75H10.5C10.9142 7.75 11.25 7.41421 11.25 7V6C11.25 5.58579 10.9142 5.25 10.5 5.25H9.5Z" fill="#2C2C2C"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M7.25 18C7.25 16.7574 8.25736 15.75 9.5 15.75H10.5C11.7426 15.75 12.75 16.7574 12.75 18V19C12.75 20.2426 11.7426 21.25 10.5 21.25H9.5C8.25736 21.25 7.25 20.2426 7.25 19V18ZM9.5 17.25C9.08579 17.25 8.75 17.5858 8.75 18V19C8.75 19.4142 9.08579 19.75 9.5 19.75H10.5C10.9142 19.75 11.25 19.4142 11.25 19V18C11.25 17.5858 10.9142 17.25 10.5 17.25H9.5Z" fill="#2C2C2C"/>
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M16.25 12C16.25 10.7574 17.2574 9.75 18.5 9.75H19.5C20.7426 9.75 21.75 10.7574 21.75 12V13C21.75 14.2426 20.7426 15.25 19.5 15.25H18.5C17.2574 15.25 16.25 14.2426 16.25 13V12ZM18.5 11.25C18.0858 11.25 17.75 11.5858 17.75 12V13C17.75 13.4142 18.0858 13.75 18.5 13.75H19.5C19.9142 13.75 20.25 13.4142 20.25 13V12C20.25 11.5858 19.9142 11.25 19.5 11.25H18.5Z" fill="#2C2C2C"/>
                    </svg>
                </div>
                <span><?php esc_html_e('Post-processing', 'shader-spiral-carousel'); ?></span>
            </div>

            <div data-tab="tab3" class="tab-button">
                <div class="menu-icon-holder">
                    <svg class="stroke" width="20" height="21" viewBox="0 0 20 21" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <!-- New shape: photo/image icon -->
                        <path fill-rule="evenodd" clip-rule="evenodd"
                            d="M1.25 4.25C1.25 3.14543 2.14543 2.25 3.25 2.25H16.75C17.8546 2.25 18.75 3.14543 18.75 4.25V16.75C18.75 17.8546 17.8546 18.75 16.75 18.75H3.25C2.14543 18.75 1.25 17.8546 1.25 16.75V4.25Z
                                M3.5 14.5L7.5 9.5L11 14.5L14 11L17 14.5
                                M6 7.5C6 6.67157 6.67157 6 7.5 6C8.32843 6 9 6.67157 9 7.5C9 8.32843 8.32843 9 7.5 9C6.67157 9 6 8.32843 6 7.5Z"
                            stroke="#333333" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <!-- Center ellipse kept as placeholder for consistency -->
                        <ellipse cx="10.1751" cy="10.3891" rx="0" ry="0" stroke="#333333" stroke-width="1.5"
                                stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                </div>

                <span><?php esc_html_e('Lightbox', 'shader-spiral-carousel'); ?></span>
            </div>

        </div>
    </div>

    <!-- Main settings  -->
    <div id="tab1" class="tab-content">

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Preset name', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="name" class="input" disabled>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('WooCommerce display type', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <select id="woo_commerce_display_type" class="select">
                    <option value="fwdssc-responsive"><?php esc_html_e('Responsive', 'shader-spiral-carousel');?></option>
                    <option value="fwdssc-full-width"><?php esc_html_e('Full width', 'shader-spiral-carousel');?></option>
                </select>
                <p><?php esc_html_e('The WooCommerce display type, please reffer to the documentation under the WooCommerce section to see how this works.', 'shader-spiral-carousel'); ?></p>
             
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Initialize when visible', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="initializeWhenVisible" class="checkbox">
                <p><?php esc_html_e('Lazy scrolling / loading, the posibility to initialize FSC on scroll when the product is visible in the page, this way for example if the product is in a section of a page that is not visible it will not be initialized, instead FSC will be initalized only when the user is scrolling to that section in which FSC is added', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Logo path', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="logoPath" class="input disabled">
                <div id="fwdssc_add_main_logo_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                <p><?php esc_html_e('The logo path, the supported formats are .jpg, .jpeg, .png, .webp.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>
        
        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Maximum width', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="maxWidth" class="input number">
                <p><?php esc_html_e('The grid maximum width in px.', 'shader-spiral-carousel'); ?></p>
            </div>     
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Maximum height', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="maxHeight" class="input number">
                <p><?php esc_html_e('The grid maximum height in px.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

         <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Auto-scale start width', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="autoScaleStartWidth" class="input number">
                <p><?php esc_html_e('The minimum size (in pixels) at which the carousel will start to adjust its height if autoscale is set to yes.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Auto scale', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="autoScale" class="checkbox">
                <p><?php esc_html_e('Applies if the display type is reponsive. If set to yes this grid height will always be proportional to the grid width, if set to no the height will be fixed based on the maximum height property.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Stats', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="stats" class="checkbox">
                <p><?php esc_html_e('Show the stats, FSP/memory usage.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Show live settings', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="gui" class="checkbox">
                <p><?php esc_html_e('Show the live settings that allows to change the grid settings in real time.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Show preloader', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="showPreloader" class="checkbox">
                <p><?php esc_html_e('Show the preloader.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Preloader color', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="preloaderColor" class="color-picker">
                <p><?php esc_html_e('Preloader color.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Background color', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="backgroundColor" class="color-picker">
                <p><?php esc_html_e('The main background color.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Spiral orientaion', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <select id="spiralOrientation" class="select">
                    <option value="horizontal"><?php esc_html_e('Horizontal', 'shader-spiral-carousel');?></option>
                    <option value="vertical"><?php esc_html_e('Vertical', 'shader-spiral-carousel');?></option>
                </select>
                <p><?php esc_html_e('The spiral orientation.', 'shader-spiral-carousel'); ?></p>
             
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Infinite', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="infinite" class="checkbox">
                <p><?php esc_html_e('Enable ifninte scroll.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Mouse rotation', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="mouseRotation" class="checkbox">
                <p><?php esc_html_e('.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Inverse texture', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="inverseTexture" class="checkbox">
                <p><?php esc_html_e('Inverts the texture UV x.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('radius', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="radius" class="input number">
                <p><?php esc_html_e('Spiral radius in units.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>


        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Vertical gap', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="verticalGap" class="input number">
                <p><?php esc_html_e('Vertical gap between items in units.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Horizontal gap', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="horizontalGap" class="input number">
                <p><?php esc_html_e('Hoirizontal gap between items in units.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Plane width', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="planeWidth" class="input number">
                <p><?php esc_html_e('The plane width in units.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Plane height', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="planeHeight" class="input number">
                <p><?php esc_html_e('The plane height in units.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Show mask gradient', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="showMaskGradient" class="checkbox">
                <p><?php esc_html_e('Show a top and bottom gradient overlay.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Use caption', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="useCaption" class="checkbox">
                <p><?php esc_html_e('Disable this if you don\'t want to use caption.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

         <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items black and white', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="useBlackAndWhite" class="checkbox">
                <p><?php esc_html_e('Enable black and white for the not central items.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items opacity strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="opacityStrength" class="input number">
                <p><?php esc_html_e('Fade opacity for items that are not centered.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>
        
        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Snap', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="snap" class="checkbox">
                <p><?php esc_html_e('Snaps the colsest mesh/item to the center.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Twirl', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="twirl" class="checkbox">
                <p><?php esc_html_e('Enable twirl for all items except the center item.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Scroll speed strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="scrollSpeedStrength" class="input number">
                <p><?php esc_html_e('The drag scroll strength.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Scroll scale strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="scrollScaleStrength" class="input number">
                <p><?php esc_html_e('The drag scale strength.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Curve distortion strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="curveDistortionStrength" class="input number">
                <p><?php esc_html_e('Curve distortion scroll strength.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Liquid distortion strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="liquidDistortionStrength" class="input number">
                <p><?php esc_html_e('Liquid distortion scroll strength.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

         <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items position x', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="x" class="input number">
                <p><?php esc_html_e('The items z position.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

         <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items position y', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="y" class="input number">
                <p><?php esc_html_e('The items y position.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items position z', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="z" class="input number">
                <p><?php esc_html_e('The items z position.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items x rotation', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="rotationX" class="input number">
                <p><?php esc_html_e('The items x rotation.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items y rotation', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="rotationY" class="input number">
                <p><?php esc_html_e('The items y rotation.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Items z rotation', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="rotationZ" class="input number">
                <p><?php esc_html_e('The items z rotation.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>
    
        
    </div>
    
    <!-- Post processing -->
    <div id="tab2" class="tab-content">

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Antialias', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="antialias" class="checkbox">
                <p><?php esc_html_e('Ads post-processing antialiasing. this is barely noticeable but it dose make a visual difference.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Rgb edge', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="rgbEdge" class="checkbox">
                <p><?php esc_html_e('Enable post-processing rgb and fade opacity.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>


        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Wave frequency', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="waveFrequency" class="input number">
                <p><?php esc_html_e('Wave frequency.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Wave amplitude', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="waveAmplitude" class="input number">
                <p><?php esc_html_e('Wave amplitude.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Mouse ripple strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="mouseRippleStrength" class="input number">
                <p><?php esc_html_e('Mouse ripple strength.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Glitch', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="glitch" class="checkbox">
                <p><?php esc_html_e('Enable glitch post-processing effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Buldge', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="buldge" class="checkbox">
                <p><?php esc_html_e('Enable buldge post-processing effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Buldge direction', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <select id="buldgeDirection" class="select">
                    <option value="in"><?php esc_html_e('In', 'shader-spiral-carousel');?></option>
                    <option value="out"><?php esc_html_e('Out', 'shader-spiral-carousel');?></option>
                </select>
                <p><?php esc_html_e('Buldge driction when the carousel is dragged.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Fixed buldge', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="buldgeFixed" class="checkbox">
                <p><?php esc_html_e('Enable fixed buldge post-processing effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Buldge strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="buldgeStrength" class="input number">
                <p><?php esc_html_e('Buldge strength.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Ripple distortion', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="rippleDistortion" class="checkbox">
                <p><?php esc_html_e('Enable ripple post-porcessing effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Ripple distortion strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="rippleDistortionStrength" class="input number">
                <p><?php esc_html_e('Ripple post-processing distortion strength.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Ripple distortion size', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="rippleDistortionSize" class="input number">
                <p><?php esc_html_e('ripple post-processing distortion size.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Noise', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="useNoise" class="checkbox">
                <p><?php esc_html_e('Enable noise post-porcessing effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Noise size', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="noiseSize" class="input number">
                <p><?php esc_html_e('Noise post-processing size.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Noise fade size', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="noiseFadeSize" class="input number">
                <p><?php esc_html_e('Noise post-processing fade size.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Noise blur strength', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="noiseBlurStrength" class="input number">
                <p><?php esc_html_e('Noise post-processing blur size.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Noise fade color', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="noiseFadeColor" class="color-picker">
                <p><?php esc_html_e('Noise post-processing color.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>


        

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Grid', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="grid" class="checkbox">
                <p><?php esc_html_e('Enable grid effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Grid add RGB distortion', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="gridAddRGBDistortion" class="checkbox">
                <p><?php esc_html_e('Enable grid RGB shigt effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Grid size', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="gridSize" class="input number">
                <p><?php esc_html_e('Grid effect size.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Grid mouse radius factor', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="gridMouseRadiusFactor" class="input number">
                <p><?php esc_html_e('Grid effect radius size.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Grid mouse strength factor', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="gridMouseStrengthFactor" class="input number">
                <p><?php esc_html_e('Grid effect strength factor.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('Grid mouse relaxation', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="gridMouseRelaxation" class="input number">
                <p><?php esc_html_e('Grid effect relaxation factor.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('After image', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="checkbox" id="afterImage" class="checkbox">
                <p><?php esc_html_e('Enable after-image effect.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

        <div class="flex">
            <div class="col1">
                <p><?php esc_html_e('After image dumping', 'shader-spiral-carousel'); ?></p>
            </div>
            <div class="col2">
                <input type="text" id="afterImageDumping" class="input number">
                <p><?php esc_html_e('After-image strength factor.', 'shader-spiral-carousel'); ?></p>
            </div>
        </div>

    </div>

    <!--Lightbox   -->
    <div id="tab3" class="tab-content">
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
                esc_html__( '%s to unlock the lightbox features', 'shader-spiral-carousel' ),
                '<a class="fwdssc-upgrade-to-pro-button" href="' . esc_url( 'https://fwdapps.net/products/shader-spiral-carousel' ) . '" target="_blank">' .
                    esc_html__( 'Upgrade to Pro', 'shader-spiral-carousel' ) .
                '</a>'
            );
            ?>
        </div>
    </div>
        
    <?php } ?>

        <div class="fwdssc <?php echo esc_attr( $f_class ); ?>">

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Use lightbox', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="useLightbox" class="checkbox">
                    <p><?php esc_html_e('Loads the lightbox, set it to no if you don\'t use the lightbox.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Use deeplinking', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlUseDeepLinking" class="checkbox">
                    <p><?php esc_html_e('Creates an unique and shareable link and history entry for the current opened media lightbox item.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Item background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlItemBackgroundColor" class="color-picker">
                    <p><?php esc_html_e('Preloader color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Default item width', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlDefaultItemWidth" class="input number">
                    <p><?php esc_html_e('The default global lightbox item width in px if its Iframe, video or HTML content.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Default item height', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlDefaultItemHeight" class="input number">
                    <p><?php esc_html_e('The default global lightbox item width in px if its Iframe, video or HTML content.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Item offset height', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlItemOffsetHeight" class="input number">
                    <p><?php esc_html_e('Offset/gap in px for the lightbox items when buttons are aligned in or out.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Item offset height buttons top', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlItemOffsetHeightButtonsTop" class="input number">
                    <p><?php esc_html_e('Offset/gap in px for the lightbox items when buttons are aligned top.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Item border size', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlItemBorderSize" class="input number">
                    <p><?php esc_html_e('Lightbox item border size in px.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Item border color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlItemBorderColor" class="color-picker">
                    <p><?php esc_html_e('Item border color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Maximum zoom', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlMaxZoom" class="input number">
                    <p><?php esc_html_e('The zoom factor for the lightbox item if it is an image and it is zoomed in. For example to zoom the image 150% set this option to 1.5.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Preloader background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlPreloaderBkColor" class="color-picker">
                    <p><?php esc_html_e('Preloader background color', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Preloader fill color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlPreloaderFillColor" class="color-picker">
                    <p><?php esc_html_e('Preloader fill color', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Buttons alignment', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <select id="rlButtonsAlignment" class="select">
                        <option value="in"><?php esc_html_e('In', 'shader-spiral-carousel');?></option>
                        <option value="out"><?php esc_html_e('Out', 'shader-spiral-carousel');?></option>
                        <option value="top"><?php esc_html_e('Top', 'shader-spiral-carousel');?></option>
                    </select>
                    <p><?php esc_html_e('The lightbox button alignment.', 'shader-spiral-carousel'); ?></p>
                
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Buttons hide delay', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlButtonsHideDelay" class="input number">
                    <p><?php esc_html_e('Duration in seconds until the lightbox buttons will hide after several seconds of user inactivity.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Media lazy loading', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlMediaLazyLoading" class="checkbox">
                    <p><?php esc_html_e('Loads the lightbox images and video posters in the background this way the user does not have to wait to load an image or a poster while navigating the lightbox gallery.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Use drag', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlUseDrag" class="checkbox">
                    <p><?php esc_html_e('Drag the lightbox media item to navigate to the next or previous slide.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Use as modal', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlUseAsModal" class="checkbox">
                    <p><?php esc_html_e('Close the lightbox only if the close button is used.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show slideshow button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowSlideShowButton" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox slideshow button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show slideshow animation', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowSlideShowAnimation" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox slideshow circular animation.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Slideshow autoplay', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlSlideShowAutoPlay" class="checkbox">
                    <p><?php esc_html_e('The lightbox will start the slideshow as soon as the first media item is showed.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Slideshow autostop', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlSlideShowAutoStop" class="checkbox">
                    <p><?php esc_html_e('The lightbox will start the slideshow as soon as the first media item is showed.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Slideshow delay', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSlideShowDelay" class="input number">
                    <p><?php esc_html_e('The lightbox slideshow delay in seconds, floats are accepted as well for example 6.5 seconds.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Slideshow background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSlideShowBkColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox slideshow circular animation background color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Slideshow fill color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSlideShowFillColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox slideshow circular animation fill color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Use keyboard', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlUseKeyboard" class="checkbox">
                    <p><?php esc_html_e('Add keyboard support. ESC: close lightbox, LEFT & RIGHT ARROWS: skip video 10 seconds forward or backward if video playing or change slides if the video is not playing, F: video fullscreen/normalscreen.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Use double click', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlUseDoubleClick" class="checkbox">
                    <p><?php esc_html_e('Use double click or double tap to maximize and minimize the lightbox item if it\s an image.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show close button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowCloseButton" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox close button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show fullscreen button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowFullscreenButton" class="checkbox">
                    <p><?php esc_html_e('show the lightbox fullscreen button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show zoom button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowZoomButton" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox zoom in and zoom out button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show show counter', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowCounter" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox counter (item current number and total number of items).', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show next and prev buttons', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowNextAndPrevBtns" class="checkbox">
                    <p><?php esc_html_e('Show the next and previous lightbox item button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Space between buttons', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSpaceBetweenBtns" class="input number">
                    <p><?php esc_html_e('Space/gap in px between lightbox buttons.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>
            
            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Buttons offset in', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlButtonsOffsetIn" class="input number">
                    <p><?php esc_html_e('Space/gap between the buttons and the lightbox item.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Buttons offset out', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlButtonsOffsetOut" class="input number">
                    <p><?php esc_html_e('Space/gap between the buttons and the and window left or right side.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlBackgroundColor" class="color-picker">
                    <p><?php esc_html_e('Main lightbox background RGBA color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Share bnuttons', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlShareButtons" class="input text">
                    <p><?php esc_html_e('Lightbox share button and share buttons window. Set the order as you want and remove the ones that you don\'t need. If you don\'t want to use the share button leave this option empty, the default options are facebook, twitter, linkedin, tumblr, pinterest, reddit, buffer, digg,blogger.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Share text', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlShareText" class="input text">
                    <p><?php esc_html_e('The lihgtbox share window text.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Shared URL', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <select id="rlSharedURL" class="select">
                        <option value="deeplink"><?php esc_html_e('Deeplink', 'shader-spiral-carousel');?></option>
                        <option value="page"><?php esc_html_e('Page', 'shader-spiral-carousel');?></option>
                        <option value="media"><?php esc_html_e('Media', 'shader-spiral-carousel');?></option>
                    </select>
                    <p><?php esc_html_e('The URL used to share the current showed lightbox item.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Share main background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlShareMainBackgroundColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox main share window background RGBA color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Share background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlShareBackgroundColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox small share window background color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show thumbnails', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowThumbnails" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox thumbnails.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show thumbnails icon', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowThumbnailsIcon" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox thumbnails play icon for the videos.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails height', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsHeight" class="input number">
                    <p><?php esc_html_e('The lightbox thumbnails height in px, the width is set automatically to keep a correct image ratio.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails overlay color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsOverlayColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox thumbnails transparent overlay RGBA color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails border size', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsBorderSize" class="input number">
                    <p><?php esc_html_e('The lightbox thumbnails boder size in px.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails border color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsBorderColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox thumbnails border color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Space between thumbnails and item', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSpaceBetweenThumbnailsAndItem" class="input number">
                    <p><?php esc_html_e('The lightbox space/gap in px between the thumbnails and the item.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails offset bottom', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsOffsetBottom" class="input number">
                    <p><?php esc_html_e('The space/gap in px between thumbnails and the lightbox bottom part.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Space between thumbnails', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSpaceBetweenThumbnails" class="input number">
                    <p><?php esc_html_e('The lightbox space/gap in px between thumbnails.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show caption', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowCaption" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox caption.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Caption position', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <select id="rlCaptionPosition" class="select">
                        <option value="bottomout"><?php esc_html_e('Bottom out', 'shader-spiral-carousel');?></option>
                        <option value="bottomin"><?php esc_html_e('Bottom in', 'shader-spiral-carousel');?></option>
                        <option value="top"><?php esc_html_e('Top in', 'shader-spiral-carousel');?></option>
                    </select>
                    <p><?php esc_html_e('The caption postion.', 'shader-spiral-carousel'); ?></p>
                
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show caption on small screens', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowCaptionOnSmallScreens" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox caption on small screens if the lightbox height is smaller than 220px.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Caption animation type', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <select id="rlCaptionAnimationType" class="select">
                        <option value="motion"><?php esc_html_e('Motion', 'shader-spiral-carousel');?></option>
                        <option value="opacity"><?php esc_html_e('Opacity', 'shader-spiral-carousel');?></option>
                    </select>
                    <p><?php esc_html_e('The lightbox caption animation type.', 'shader-spiral-carousel'); ?></p>
                
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Use video', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlUseVideo" class="checkbox">
                    <p><?php esc_html_e('Enable video support inside the lightbox, please make sure to set this to no if you are not using video.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Fill entire screen with poster', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlFillEntireScreenWithPoster" class="checkbox">
                    <p><?php esc_html_e('Fill the video screen poster to cover the entire video screen viewport.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Volume', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlVolume" class="input number">
                    <p><?php esc_html_e('The lightbox video/audio start volume.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Video autoplay', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlVideoAutoPlay" class="checkbox">
                    <p><?php esc_html_e('The lightbox video/audio autoplay for the first lightbox item when it is showed first time.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Next video autoplay', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlNextVideoAutoPlay" class="checkbox">
                    <p><?php esc_html_e('The lightbox video/audio autoplay for the next or previous item, when the lightbox is changed/navigating to a different item.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Video autoplay text', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlVideoAutoPlayText" class="input">
                    <p><?php esc_html_e('Lihgtox video autoplay unmute button text. In some cases, the video can\'t autoplay with sound, for this cases an unmute button will appear with the text set in this option.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Next video autoplay', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlNextVideoAutoPlay" class="checkbox">
                    <p><?php esc_html_e('The lightbox video/audio autoplay for the next or previous item, when the lightbox is changed/navigating to a different item.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show logo', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowLogo" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio logo.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Video logo path', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlLogoPath" class="input">
                    <div id="fwdssc_add_logo_button" class="fwdssc-dialog-add-from-library"><svg width="25" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12.5368 8.4624V15.6108" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M16.1148 12.0366H8.95898" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.80005 12.0366C2.80005 4.73454 5.23479 2.2998 12.5369 2.2998C19.839 2.2998 22.2737 4.73454 22.2737 12.0366C22.2737 19.3388 19.839 21.7735 12.5369 21.7735C5.23479 21.7735 2.80005 19.3388 2.80005 12.0366Z" stroke="#eb1919" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e('Add From Media Library', 'shader-spiral-carousel'); ?></div>
                    <p><?php esc_html_e('The lihgtbox video/audio logo path, the supported formats are .jpg, .jpeg, .png.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Logo link', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlLogoLink" class="input">
                    <p><?php esc_html_e('The page URL to open when the video/audio logo is clicked, if you don\'t want this option leave it black.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show default controller for vimeo', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowDefaultControllerForVimeo" class="checkbox">
                    <p><?php esc_html_e('Use the player controller instead of the default Vimeo controller.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show scrubber when controller is hidden', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowScrubberWhenControllerIsHidden" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio main scrubber when the controller is hidden.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show rewind button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowRewindButton" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio rewind button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show volume button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowVolumeButton" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio volume button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show playbackrate button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowPlaybackRateButton" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio playbackrate button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show quality button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowQualityButton" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio quality button.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>


            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show scrubber tooltip button', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowScrubberToolTipLabel" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio scrubber tooltip label.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Show time', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="checkbox" id="rlShowTime" class="checkbox">
                    <p><?php esc_html_e('Show the lightbox video/audio time.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Time color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlTimeColor" class="color-picker">
                    <p><?php esc_html_e('Preloader color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Quality button normal color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlYoutubeQualityButtonNormalColor" class="color-picker">
                    <p><?php esc_html_e('The lihgtbox Youtube quality button text normal color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Quality button selected color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlYoutubeQualityButtonSelectedColor" class="color-picker">
                    <p><?php esc_html_e('The lihgtbox Youtube quality button text selected color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Scrubbers tooltip label background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlScrubbersToolTipLabelBackgroundColor" class="color-picker">
                    <p><?php esc_html_e('The lihgtbox video and volume scrubbers tooltips background color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Scrubbers tooltip label font color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlScrubbersToolTipLabelFontColor" class="color-picker">
                    <p><?php esc_html_e('The lihgtbox video and volume scrubbers tooltips text color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Audio visualizer lines color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlAudioVisualizerLinesColor" class="color-picker">
                    <p><?php esc_html_e('Audio visualizer lines color for the .mp3 files.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Audio visualizer circle color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlAudioVisualizerCircleColor" class="color-picker">
                    <p><?php esc_html_e('Audio visualizer circle color for the .mp3 files.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>
            
            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails preview width', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsPreviewWidth" class="input number">
                    <p><?php esc_html_e('The video thumbnaiuls preview with size in px.', 'shader-spiral-carousel'); ?></p>
                </div>     
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails preview bckground color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsPreviewBackgroundColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox thumbnails preview background color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails preview bckground color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsPreviewBorderColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox thumbnails preview border color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails preview label background color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsPreviewLabelBackgroundColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox thumbnails preview label background color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Thumbnails preview label font color', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlThumbnailsPreviewLabelFontColor" class="color-picker">
                    <p><?php esc_html_e('The lightbox thumbnails preview label font color.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Skip to video text', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSkipToVideoText" class="input">
                    <p><?php esc_html_e('The lightbox advertisement skip text.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>

            <div class="flex">
                <div class="col1">
                    <p><?php esc_html_e('Skip to video text', 'shader-spiral-carousel'); ?></p>
                </div>
                <div class="col2">
                    <input type="text" id="rlSkipToVideoButtonText" class="input">
                    <p><?php esc_html_e('The lightbox advertisement skip text.', 'shader-spiral-carousel'); ?></p>
                </div>
            </div>
        </div>

    </div>

    <!-- Update and reset presets buttons. -->
    <div id="fwdssc_buttons">
    <div id="fwdssc_update_button" class="fwdssc-dialog-button"><?php esc_html_e('Update Preset', 'shader-spiral-carousel'); ?></div>
    <div id="fwdssc_reset_button" class="fwdssc-dialog-button"><?php esc_html_e('Reset Preset', 'shader-spiral-carousel'); ?></div>
    <div id="fwdssc_up_button" class="fwdssc-dialog-button"><?php esc_html_e('Go Up', 'shader-spiral-carousel'); ?></div>
</div>