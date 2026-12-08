<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>
<div id="mySingleBtn" onclick="umsb(this)" class="single-btn-section-multi" style="<?php echo esc_attr($saved_settings['widgetposition']); ?>">
  <div class="icon-single-btn-multi" id="btnmulti" style="background:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;">
      <?php
$widget_icon = $saved_settings['widgeticon']; // مقدار ذخیره‌شده در تنظیمات
$attachment_id = attachment_url_to_postid( $widget_icon ); // تبدیل URL به ID
if ( $attachment_id ) {
    echo wp_get_attachment_image( $attachment_id, 'full', false, [
        'id'    => 'iconprowidget',
        'class' => 'font-icon-uwac-cls',
        'style' => 'display: block;',
    ]);
}
      
      ?>
  </div>
  <?php if (!empty($saved_settings['widgetbtntxt'])): ?>
    <div id="myBtnds">
      <span class="txt-single-btn-multi"><?php echo esc_attr($saved_settings['widgetbtntxt']); ?></span>
    </div>
  <?php else: ?>
    <div id="myBtnds"></div>
  <?php endif; ?>
</div>
<div id="mySingleBtn1" onclick="umsb1(this)" class="single-btn-section-multi" style="display:none; <?php echo esc_attr($saved_settings['widgetposition']); ?>">
  <div class="icon-single-btn-multi" id="btnmulti1" style="background:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;">
      <span style="display: block;" id="iconproclose" class="font-icon-uwac-cls">+</span>
  </div>
</div>
<!-- The modal -->
<div id="mywidgetmulti" class="widgetmulti">
  <!-- Modal content -->
  <div class="widgetmulti-content" style="<?php echo esc_attr($saved_settings['widgetposition']); ?>">
    <span class="widgetmulti-close-x" onclick="uwmcx(this)" style="color:white;">&times;</span>
    <div class="modal-content-top-multi" style="background:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;">
      <div class="popup-icon-single-multi">
      <?php
$widget_icon = $saved_settings['widgeticon']; // مقدار ذخیره‌شده در تنظیمات
$attachment_id = attachment_url_to_postid( $widget_icon ); // تبدیل URL به ID
if ( $attachment_id ) {
    echo wp_get_attachment_image( $attachment_id, 'full', false, [
        'class' => 'font-icon-uwac-header',
    ]);
}
      
      ?>
      </div>
      <div>
        <div class="chatbox-intro-heading-multi"><?php echo esc_attr($saved_settings['widgetheadertxt']); ?></div>
        <div class="chatbox-intro-multi"><?php echo esc_attr($saved_settings['widgetheaderdes']); ?></div>
      </div>
    </div>
    <div class="reply-pic-section">
      <div class="modal-content-notice-multi"><?php echo esc_attr($saved_settings['widgetreplytxt']); ?></div>
    </div>
    <div class="modal-content-btm-multi" style="max-height:330px; overflow:auto">
      <div>
        <!-- Account -->
        <?php if($saved_settings['activeac_one'] == 'active' && !empty($saved_settings['singleacname_one'])): 
          $number1 = $saved_settings['singlenumber_one'];
          if ($saved_settings['uwac_contact_one'] == 'whatsapp') {
            $url = wp_is_mobile() ? "whatsapp://send?phone=$number1" : "https://web.whatsapp.com/send?phone=$number1";
          } elseif ($saved_settings['uwac_contact_one'] == 'telegram') {
            $url = "https://t.me/$number1";
          }
        ?>
          <a href="<?php echo esc_url($url); ?>" rel="nofollow" target="_blank">
            <div class="account-single-uwac-multi" style="border-color:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;">
              <div class="avatar-single-account-uwac-multi">
                <?php if (!empty($saved_settings['picurlwhts_one'])): ?>
                  <img style="border-color:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;" class="defualt-ac-pic-class" src="<?php echo esc_url($saved_settings['picurlwhts_one']); ?>" alt="account">
                <?php else: ?>
                  <i style="color:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;" id="avatar-ic" class="fal fa-smile-beam"></i>
                <?php endif; ?>
              </div>
              <div class="info-single-account-uwac-multi">
                <div class="info-single-account-name-multi"><?php echo esc_attr($saved_settings['singleacname_one']); ?></div>
                <div class="info-single-account-role-multi"><?php echo esc_attr($saved_settings['singlerole_one']); ?></div>
                <div class="info-single-account-des-multi" style="background:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;"><?php echo esc_attr($saved_settings['singlepm_one']); ?></div>
              </div>
            </div>
          </a>
        <?php endif; ?>
        <?php if($saved_settings['activeac_two'] == 'active' && !empty($saved_settings['singleacname_two'])):
          $number2 = $saved_settings['singlenumber_two'];
          if ($saved_settings['uwac_contact_two'] == 'whatsapp') {
            $url2 = wp_is_mobile() ? "whatsapp://send?phone=$number2" : "https://web.whatsapp.com/send?phone=$number2";
          } elseif ($saved_settings['uwac_contact_two'] == 'telegram') {
            $url2 = "https://t.me/$number2";
          }
        ?>
          <a href="<?php echo esc_url($url2); ?>" rel="nofollow" target="_blank">
            <div class="account-single-uwac-multi" style="border-color:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;">
              <div class="avatar-single-account-uwac-multi">
                <?php if (!empty($saved_settings['picurlwhts_two'])): ?>
                  <img style="border-color:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;" class="defualt-ac-pic-class" src="<?php echo esc_url($saved_settings['picurlwhts_two']); ?>" alt="account">
                <?php else: ?>
                  <i style="color:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;" id="avatar-ic" class="fal fa-smile-beam"></i>
                <?php endif; ?>
              </div>
              <div class="info-single-account-uwac-multi">
                <div class="info-single-account-name-multi"><?php echo esc_attr($saved_settings['singleacname_two']); ?></div>
                <div class="info-single-account-role-multi"><?php echo esc_attr($saved_settings['singlerole_two']); ?></div>
                <div class="info-single-account-des-multi" style="background:<?php echo esc_attr($saved_settings['widgetcolor']); ?>;"><?php echo esc_attr($saved_settings['singlepm_two']); ?></div>
              </div>
            </div>
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>