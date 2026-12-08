<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<!-- Edit Account Modal -->
<div class="modal fade" id="editAccountModal" tabindex="-1" aria-labelledby="editAccountModalLabel" aria-hidden="true">
  
<div class="modal-dialog modal-dialog-centered tumaz_details_pop">
        <div class="modal-content" style="border-radius: 0px !important;">

        <div class="modal-headerx modhe"> 

        <div class="container text-center">
  <div class="rowt">
    <div class="colt-6 text-start mtttp"><span class="xcsse" id="staticBackdropLabel">Update Bank Account Details</span></div>
    <div class="colt-5 text-end mtttp"><span class="astre">*</span> are required</div>
    <div class="colt-1t xcs"><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  </div>
</div>

      </div>
      
      <div class="modal-body">
      <form id="edit_bank_account_form">
    <div class="container text-start">
  <div class="rowt rowt-colts-1 rowt-colts-sm-2 rowt-colts-md-2">

  <div class="colt rrwtp">
     <label for="edit_bank_name">Bank Name <span class="astre">*</span></label>
     <input type="text" id="edit_bank_name" name="bank_name" class="form-control regular-text">
    </div>

    <div class="colt rrwtp">
    <label for="edit_account_name">Account Name <span class="astre">*</span></label>
    <input type="text" id="edit_account_name" name="account_name" class="form-control regular-text">
    </div>

    <div class="colt rrwtp">
    <label for="edit_account_number">Account Number <span class="astre">*</span></label>
    <input type="text" id="edit_account_number" name="account_number" class="form-control regular-text">
    </div>
    
    <div class="colt rrwtp">
    <label for="edit_sort_code">Sort Code</label>
    <input type="text" id="edit_sort_code" name="sort_code" class="form-control regular-text">
    </div>

    <div class="colt rrwtp">    
    <label for="edit_iban">IBAN</label>
    <input type="text" id="edit_iban" name="iban" class="form-control regular-text">
    </div>

    <div class="colt rrwtp">
    <label for="edit_bic_swift">BIC/Swift</label>
    <input type="text" id="edit_bic_swift" name="bic_swift" class="form-control regular-text">
    </div>

  </div>
</div>


<!--  -->

<div class="container text-start">
<div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">

<div class="colt">
<label for="edit_routing_number">Routing Number</label>
<input type="text" id="edit_routing_number" name="edit_routing_number" class="form-control regular-text">
</div>

</div>
</div>

<!--  -->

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
