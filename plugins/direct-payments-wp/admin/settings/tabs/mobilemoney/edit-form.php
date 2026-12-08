<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<!-- Edit Account Modal -->
<div class="modal fade" id="editAccountModal" tabindex="-1" aria-labelledby="editAccountModalLabel" aria-hidden="true">
  
<div class="modal-dialog modal-dialog-centered tumaz_details_pop">
        <div class="modal-content">

        <div class="modal-headerx modhe"> 

        <div class="container text-center">
  <div class="rowt">
    <div class="colt-6 text-start mtttp"><span class="xcsse" id="staticBackdropLabel">Edit Mobile Money Account</span></div>
    <div class="colt-5 text-end mtttp"><span class="astre">*</span> are required</div>
    <div class="colt-1t xcs"><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  </div>
</div>

      </div>
      
      <div class="modal-body">
      <form id="edit_mobile_account_form">
    <div class="container text-start">
  <div class="rowt rowt-colts-1 rowt-colts-sm-2 rowt-colts-md-2">

  <div class="colt rrwtp">
     <label for="edit_mobile_name">Mobile Money Provider <span class="astre">*</span></label>
     <input type="text" id="edit_mobile_name" name="mobile_name" class="form-control regular-text">
     <span class="byyt">Your service provider e.g. M-Pesa, MTN</span>
    </div>

    <div class="colt rrwtp">
    <label for="edit_account_name">Account Name <span class="astre">*</span></label>
    <input type="text" id="edit_account_name" name="account_name" class="form-control regular-text">
    <span class="byyt">The name associated with the account</span>
     </div>

    </div></div>

    <div class="container text-start">
  <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">

    <div class="colt rrwtp">
    <label for="edit_phone_number">Phone Number <span class="astre">*</span></label>
    <input type="text" id="edit_phone_number" name="phone_number" class="form-control regular-text">
    </div> 

  </div>
</div>


<br/>
</form>
      </div>
      <div class="tumafontbtm"></div>
      <div class="modal-footer">
        <button type="button" class="trddbtn22" id="edit_account_button">Save changes</button>
<div class="tumazz_closse d-sm-none" data-bs-dismiss="modal" aria-label="Close">Close</div>
      </div>
    </div>
  </div>
</div>
