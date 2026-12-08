<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly


function digages_render_form_creator() {
    $digages_page_title = "Add New";
        include_once(plugin_dir_path(__FILE__) . '../settings/header.php');
    ?>
    <div class="wrap"> 
<div class="tumaz-direct-container">

<div class="container text-center">
<div class="rowt">

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-settings-addformtxt"> 
    Add New
</div>

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 ">
    <div class="digages-add-form-options-txt2"> 
Choose how you would like to receive direct payments
</div>
</div>

<!-- Default option -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 text-start digages-add-form-options2"> 
<div class="rowt"> 

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-add-form-options-txt"> 
<div class="rowt"> 
<div class="colt-8 colt-sm-8 colts-md-8 colts-lg-8">
Forms
</div>
<div class="colt-4 colt-sm-4 colts-md-4 colts-lg-4 text-end">
    
<label class="digages-custom-checkbox">
    <input type="checkbox" checked>
    <span></span>
</label>
 
</div>
</div>
</div>

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12"> 
Create a simple form to collect payments from your customers
</div>
</div>
</div>
</div>


<!-- [PRO] Invoices  
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 text-start digages-add-form-options"> 
<div class="rowt"> 

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-add-form-options-txt"> 
<div class="rowt"> 
<div class="colt-8 colt-sm-8 colts-md-8 colts-lg-8">
<span class="digages-report_fetchharsh">[PRO]</span> Invoices
</div>
<div class="colt-4 colt-sm-4 colts-md-4 colts-lg-4 text-end">
<input type="checkbox" class="digages-add-form-options-checkboxpro" disabled/>
</div>
</div>
</div>

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12"> 
Request payments from customers quickly and directly through email
</div>

</div>
</div>



 [PRO] Pages 
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 text-start digages-add-form-options"> 
<div class="rowt"> 

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-add-form-options-txt"> 
<div class="rowt"> 
<div class="colt-8 colt-sm-8 colts-md-8 colts-lg-8">
<span class="digages-report_fetchharsh">[PRO]</span> Pages
</div>
<div class="colt-4 colt-sm-4 colts-md-4 colts-lg-4 text-end">
<input type="checkbox" class="digages-add-form-options-checkboxpro" disabled/>
</div>
</div>
</div>

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12"> 
Design a customized payment page to collect payments
</div>

</div>
</div>

-->

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">  
<span type="button" class="trddbtn22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="addform" id="add-new-form">Get Started</span>
</div>

 
   
 
</div>
</div>
</div>
    <?php
include_once(plugin_dir_path(__FILE__) . 'pop.php');
}


