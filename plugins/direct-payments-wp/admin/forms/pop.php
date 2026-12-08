<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }  
$qrplaceholderimg = plugins_url('../../../../../assets/img/qrplaceholder.svg', __FILE__);  
$uplimg = plugins_url('../../../../../assets/img/upl.svg', __FILE__);  
$canlimg = plugins_url('../../../../../assets/img/cancelx.svg', __FILE__);  
$delimg = plugins_url('../../../../../assets/img/deletex.svg', __FILE__);  
?>  

<div class="digages-onboard-addacnt-popup-container-adjustw">

<div class="digages-onboard-addacnt-popup-overlay" data-target="addform"></div>
    
    <div class="digages-onboard-addacnt-popup-container" id="addform">
        <div class="digages-onboard-addacnt-popup-header">
                <div class="digages-onboard-addacnt-popup-headtxt">Add/Edit Form</div>
                <div>
                    <span class="digages-onboard-addacnt-popup-required">
                        <span class="digages-onboard-addacnt-popup-required-red">*</span> are required
                    </span>
                    <span class="digages-onboard-addacnt-popup-close">&times;</span>
                </div>
        </div>


        <div class="digages-onboard-addacnt-popup-tab" style="display:none;">
            <div class="digages-onboard-addacnt-popup-tab-click digages-onboard-addacnt-popup-tab-active pop-tab-accntdetails">Account Details <span class="digages-onboard-addacnt-popup-required-red">*</span></div> 
        </div>

        
        <div class="digages-onboard-addacnt-popup-content pop-tab-accntdetails-show">

            <div class="digages-onboard-addacnt-popup-input-containtxt1">  
              
              <form id="form-creation-form">
              <input type="hidden" id="form-id" name="form-id">
                Fill in your form details below and click the <span class="digages-onboard-addacntbold">Save</span> button.
            </div>  
         

            <!-- currency -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Form Name <span class="digages-onboard-addacnt-popup-required-red">*</span></span>
                <input type="text" class="digages-onboard-addacnt-popup-input"  id="form-name" name="form-name" required />
            </div>


            <!-- currency -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Currency <span class="digages-onboard-addacnt-popup-required-red">*</span></span>
                
                <select class="form-control digages-add-form-options-pop digages-add-form-options-border" id="currency" name="currency">
              <?php include_once(plugin_dir_path(__FILE__) . '../settings/currencyoptions.php');?>
              </select> 
            </div>



            <!-- currency -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Amount </span>
                <input type="number" class="digages-onboard-addacnt-popup-input" id="form-amount" name="form-amount" placeholder="Amount" />
                <span class="digages-onboard-addacnt-popup-input-containtxt">Leave empty to allow customer enter amount</span>
            </div>

            <!-- platform name -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Submit Button </span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="submit-button-text" placeholder="Make Payment" name="submit-button-text" required />
            </div>
            
            <!-- platform name -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Redirect URL </span>
                <input type="text" class="digages-onboard-addacnt-popup-input" placeholder="https://" id="redirect-url" name="redirect-url" />
            </div>

            <!-- address -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <input type="checkbox" class="digages-onboard-addacnt-popup-input" id="phone" name="phone" />
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Collect Phone Number</span><br/>
                <!-- <span class="digages-onboard-addacnt-popup-input-containtxt">Include Phone Number Field</span> -->
            </div>

            <!-- address -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <input type="checkbox" class="digages-onboard-addacnt-popup-input" id="description" name="description" />
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Collect Description</span><br/>
                <!-- <span class="digages-onboard-addacnt-popup-input-containtxt">Include Payment Description Field</span> -->
            </div>
  

            <div class="digages-onboard-addacnt-popup-input-containpdm"></div>
            
        </div>


       
</form> 

                <!--  QR code section  -->
        <div class="digages-onboard-addacnt-popup-content pop-tab-qrcode-show" style="display: none;">
            <div class="digages-onboard-addacnt-popup-input-containtxt1"> 
                Upload a clear QR code (640 × 640px recommended)
            </div>   
        </div>


        <div class="digages-onboard-addacnt-popup-footer">
                <div>
                    <button type="button" class="digages-onboard-addacnt-popup-save" id="save-form" >Save</button>
                </div>
                <div class="">
                    <button type="button" class="digages-onboard-addacnt-popup-cancel digages-onboard-addacnt-popup-close">Cancel</button>
                </div>
        </div>
    </div>
    
</div>