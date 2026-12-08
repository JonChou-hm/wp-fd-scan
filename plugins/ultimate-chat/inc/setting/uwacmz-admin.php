<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>
<header class="uwac-header">
    <h1 class="uwac-header-text">
         <?php esc_attr_e('Ultimate Whatsapp & Wordpress Chat','ultimate-chat');?>
    </h1>
</header>
<div class="uwac-account-container">
    <form class="nf-status-class" action="" method="post" enctype="multipart/form-data">
        <?php wp_nonce_field('uwac_save_settings_action', 'uwac_save_settings_nonce'); ?>
        <div class="uwac-account-accardion">
            <div class="uwac-account-accardion-tab" data-toggle="UwacSectionAC1" data-hide="UwacSectionAC2,UwacSectionWidget">
                <h2 class="uwac-admin-heading"><?php esc_attr_e('Account 1', 'ultimate-chat') ?></h2>
                <span class="admin-link-widget">
                   <?php esc_attr_e('Activating accounts and changing Settings', 'ultimate-chat') ?>
                </span>
            </div>

       <div class="uwac-account-section" id="UwacSectionAC1" style="display: none;">
            
         <label class="lb-nf-status"> <?php esc_attr_e('Account activation', 'ultimate-chat'); ?> 
            <select name="activeac_one" class="displayac">
                <option value="active" <?php selected($saved_settings['activeac_one'], 'active'); ?>> <?php esc_attr_e('active', 'ultimate-chat'); ?> </option>
                <option value="deactive" <?php selected($saved_settings['activeac_one'], 'deactive'); ?>> <?php esc_attr_e('deactive', 'ultimate-chat'); ?> </option>
            </select>
        </label>
            

        <label class="lb-nf-status"> <?php esc_attr_e('User Account Name', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singleacname_one" autocomplete="off" value="<?php echo esc_attr($saved_settings['singleacname_one']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('Enter the user account name. For example: Alex', 'ultimate-chat'); ?> </span>

        <label class="lb-nf-status"> <?php esc_attr_e('Department', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singlerole_one" autocomplete="off" value="<?php echo esc_attr($saved_settings['singlerole_one']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('For example: technical support, financial department', 'ultimate-chat'); ?> </span>

        <label class="lb-nf-status"> <?php esc_attr_e('Account Description', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singlepm_one" autocomplete="off" value="<?php echo esc_attr($saved_settings['singlepm_one']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('For example: We are at your service', 'ultimate-chat'); ?> </span>

        <label class="lb-nf-status"> <?php esc_attr_e('Select the type of account', 'ultimate-chat'); ?> 
            <select name="uwac_contact_one" class="displayac">
                <option value="whatsapp" <?php selected($saved_settings['uwac_contact_one'], 'whatsapp'); ?>> <?php esc_attr_e('Whatsapp', 'ultimate-chat'); ?> </option>
                <option value="telegram" <?php selected($saved_settings['uwac_contact_one'], 'telegram'); ?>> <?php esc_attr_e('Telegram', 'ultimate-chat'); ?> </option>
            </select>
        </label>


        <label class="lb-nf-status"> <?php esc_attr_e('Enter the number or username', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singlenumber_one" autocomplete="off" value="<?php echo esc_attr($saved_settings['singlenumber_one']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('Whatsapp : +989331234567', 'ultimate-chat'); ?></span>
        <span class="nf-status-notice"> <?php esc_attr_e('Telegram : maghzewp', 'ultimate-chat'); ?></span>

        <div class="uwac-media-row">
        <label class="lb-nf-status"> <?php esc_attr_e('User Picture Url', 'ultimate-chat'); ?> 
            <input type="text" id="picurlwhtsone" name="picurlwhts_one" class="mzwpin" value="<?php echo esc_url($saved_settings['picurlwhts_one']); ?>" readonly />
            <button type="button" class="greenuwac" onclick="openMediaUploaderone()"><?php esc_attr_e('Choose Image', 'ultimate-chat'); ?></button>
        </label>
        </div>
        <span class="nf-status-notice"> <?php esc_attr_e('Upload the image in WordPress media and then enter its link in this section', 'ultimate-chat'); ?> </span>
        </div>
        </div>

        <div class="uwac-account-accardion">
            <div class="uwac-account-accardion-tab" data-toggle="UwacSectionAC2" data-hide="UwacSectionAC1,UwacSectionWidget">
                <h2 class="uwac-admin-heading"><?php esc_attr_e('Account 2', 'ultimate-chat') ?></h2>
                <span class="admin-link-widget">
                   <?php esc_attr_e('Activating accounts and changing Settings', 'ultimate-chat') ?>
                </span>
            </div>
        <div class="uwac-account-section" id="UwacSectionAC2" style="display:none;">

        <label class="lb-nf-status"> <?php esc_attr_e('Account activation', 'ultimate-chat'); ?> 
            <select name="activeac_two" class="displayac">
                <option value="active" <?php selected($saved_settings['activeac_two'], 'active'); ?>> <?php esc_attr_e('active', 'ultimate-chat'); ?> </option>
                <option value="deactive" <?php selected($saved_settings['activeac_two'], 'active'); ?>> <?php esc_attr_e('deactive', 'ultimate-chat'); ?> </option>
            </select>
        </label>


        <label class="lb-nf-status"> <?php esc_attr_e('User Account Name', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singleacname_two" autocomplete="off" value="<?php echo esc_attr($saved_settings['singleacname_two']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('Enter the user account name. For example: Alex', 'ultimate-chat'); ?> </span>

        <label class="lb-nf-status"> <?php esc_attr_e('Department', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singlerole_two" autocomplete="off" value="<?php echo esc_attr($saved_settings['singlerole_two']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('For example: technical support, financial department', 'ultimate-chat'); ?> </span>

        <label class="lb-nf-status"> <?php esc_attr_e('Account Description', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singlepm_two" autocomplete="off" value="<?php echo esc_attr($saved_settings['singlepm_two']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('For example: We are at your service', 'ultimate-chat'); ?> </span>

        <label class="lb-nf-status"> <?php esc_attr_e('Select the type of account', 'ultimate-chat'); ?> 
            <select name="uwac_contact_two" class="displayac">
                <option value="whatsapp" <?php selected($saved_settings['uwac_contact_two'], 'whatsapp'); ?>> <?php esc_attr_e('Whatsapp', 'ultimate-chat'); ?> </option>
                <option value="telegram" <?php selected($saved_settings['uwac_contact_two'], 'telegram'); ?>> <?php esc_attr_e('Telegram', 'ultimate-chat'); ?> </option>
            </select>
        </label>


        <label class="lb-nf-status"> <?php esc_attr_e('Enter the number or username', 'ultimate-chat'); ?> 
            <input type="text" class="mzwpin" name="singlenumber_two" autocomplete="off" value="<?php echo esc_attr($saved_settings['singlenumber_two']); ?>">
        </label>
        <span class="nf-status-notice"> <?php esc_attr_e('Whatsapp : +989331234567', 'ultimate-chat'); ?></span>
        <span class="nf-status-notice"> <?php esc_attr_e('Telegram : maghzewp', 'ultimate-chat'); ?></span>

        <div class="uwac-media-row">
        <label class="lb-nf-status"> <?php esc_attr_e('User Picture Url', 'ultimate-chat'); ?> 
            <input type="text" id="picurlwhtstwo" name="picurlwhts_two" class="mzwpin" value="<?php echo esc_url($saved_settings['picurlwhts_two']); ?>" readonly />
            <button type="button" class="greenuwac" onclick="openMediaUploadertwo()"><?php esc_attr_e('Choose Image', 'ultimate-chat'); ?></button>
        </label>
        </div>
        
        
        
        <span class="nf-status-notice"> <?php esc_attr_e('Upload the image in WordPress media and then enter its link in this section', 'ultimate-chat'); ?> </span>
        </div>


        <div class="uwac-account-accardion">
            <div class="uwac-account-accardion-tab" data-toggle="UwacSectionWidget" data-hide="UwacSectionAC1,UwacSectionAC2">
                <h2 class="uwac-admin-heading"><?php esc_attr_e('Widget', 'ultimate-chat') ?></h2>
                <span class="admin-link-widget">
                   <?php esc_attr_e('Activating Widget and changing Settings', 'ultimate-chat') ?>
                </span>
            </div>
        <div class="uwac-account-section" id="UwacSectionWidget" style="display:none;">

    <label class="lb-nf-status"> <?php esc_attr_e('Widget activation','ultimate-chat');?> 
        <select name="activewidget" class="displayac">
          <option value="active" <?php selected($saved_settings['activewidget'], 'active'); ?>> <?php esc_attr_e('Active','ultimate-chat');?> </option>
          <option value="deactive" <?php selected($saved_settings['activewidget'], 'deactive'); ?>> <?php esc_attr_e('Deactive','ultimate-chat');?> </option>
       </select>
    </label>

    <label class="lb-nf-status"> <?php esc_attr_e('Widget button text','ultimate-chat');?> 
        <input type="text" placeholder="<?php esc_attr_e('For example: Do you have a question? Ask us...','ultimate-chat');?>  " class="mzwpin" name="widgetbtntxt" autocomplete="off" value="<?php echo esc_attr($saved_settings['widgetbtntxt']); ?>">
    </label>
    <span class="nf-status-notice"> <?php esc_attr_e('If you want no text to be displayed, leave it blank','ultimate-chat');?> </span>

    <label class="lb-nf-status"> <?php esc_attr_e('Widget header text','ultimate-chat');?> 
        <input type="text" class="mzwpin" name="widgetheadertxt" autocomplete="off" value="<?php echo esc_attr($saved_settings['widgetheadertxt']); ?>">
    </label>
    <span class="nf-status-notice"> <?php esc_attr_e('For example: Start a conversation','ultimate-chat');?> </span>

    <label class="lb-nf-status"> <?php esc_attr_e('Widget header description','ultimate-chat');?>
        <input type="text" class="mzwpin" name="widgetheaderdes" autocomplete="off" value="<?php echo esc_attr($saved_settings['widgetheaderdes']); ?>">
    </label>
    <span class="nf-status-notice"> <?php esc_attr_e('For example: Hello! To chat on WhatsApp, click on any of the accounts of our supporters that you want.','ultimate-chat');?> </span>

    <label class="lb-nf-status"> <?php esc_attr_e('Response time text','ultimate-chat');?>
        <input type="text" class="mzwpin" name="widgetreplytxt" autocomplete="off" value="<?php echo esc_attr($saved_settings['widgetreplytxt']); ?>">
    </label>
    <span class="nf-status-notice"> <?php esc_attr_e('For example: We usually respond in less than 5 minutes','ultimate-chat');?> </span>


    <label  class="lb-nf-status"> <?php esc_attr_e('Widget display position','ultimate-chat');?>
        <select name="displaywidget" class="displayac">
          <option value="All pages" <?php selected($saved_settings['displaywidget'], 'All pages'); ?>> <?php esc_attr_e('All pages','ultimate-chat');?> </option>
          <option value="Home Page" <?php selected($saved_settings['displaywidget'], 'Home Page'); ?>> <?php esc_attr_e('Home Page','ultimate-chat');?> </option>
        </select>
    </label>



    <label class="lb-nf-status"> <?php esc_attr_e('Widget Position','ultimate-chat');?>
        <select name="widgetposition" class="displayac">
          <option value="left:10px; flex-direction:row-reverse" <?php selected($saved_settings['widgetposition'], 'left:10px; flex-direction:row-reverse'); ?>> <?php esc_attr_e('Left','ultimate-chat');?> </option>
          <option value="right:10px; flex-direction:row" <?php selected($saved_settings['widgetposition'], 'right:10px; flex-direction:row'); ?>> <?php esc_attr_e('Right','ultimate-chat');?> </option>
        </select>
    </label>


    <label class="lb-nf-status"> <?php esc_attr_e('Widget Color','ultimate-chat');?>
        <input type="color" class="widgetcolor" name="widgetcolor" value="<?php echo esc_attr($saved_settings['widgetcolor'] ?? '#000000'); ?>">
    </label>
    
    <label class="lb-nf-status"><?php esc_attr_e('Select Widget Icon', 'ultimate-chat'); ?>
        <input type="text" id="widgeticon" name="widgeticon" class="mzwpin" value="<?php echo esc_url($saved_settings['widgeticon']); ?>" readonly />
        <button type="button" class="greenuwac" onclick="openMediaUploader()"><?php esc_attr_e('Choose Image', 'ultimate-chat'); ?></button>
    </label>
            
</div>
        <div>
            <button class="greenuwac" type="submit" name="uwac_save_settings"> <?php esc_attr_e('Save Change', 'ultimate-chat'); ?> </button>
        </div>
    </form>
</div>

<script>
        function openMediaUploader() {
        var mediaUploader = wp.media({
            title: 'Select Image',
            button: {
                text: 'Choose'
            },
            multiple: false
        }).on('select', function() {
            var attachment = mediaUploader.state().get('selection').first().toJSON();

            document.getElementById('widgeticon').value = attachment.url;

        }).open();
    }
    
            function openMediaUploaderone() {
        var mediaUploader = wp.media({
            title: 'Select Image',
            button: {
                text: 'Choose'
            },
            multiple: false
        }).on('select', function() {
            var attachmentone = mediaUploader.state().get('selection').first().toJSON();

            document.getElementById('picurlwhtsone').value = attachmentone.url;

        }).open();
    }
    
            function openMediaUploadertwo() {
        var mediaUploader = wp.media({
            title: 'Select Image',
            button: {
                text: 'Choose'
            },
            multiple: false
        }).on('select', function() {
            var attachmenttwo = mediaUploader.state().get('selection').first().toJSON();

            document.getElementById('picurlwhtstwo').value = attachmenttwo.url;

        }).open();
    }
</script>