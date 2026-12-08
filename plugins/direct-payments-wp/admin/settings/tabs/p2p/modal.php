<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
?>
<div class="container text-start">
  <div class="rowt rowt-colts-1 rowt-colts-sm-2 rowt-colts-md-2">

  <div class="colt rrwtp">
     <label for="p2p_name">P2P Platform <span class="astre">*</span></label>
     <input type="text" id="p2p_name" name="p2p_name" class="form-control regular-text">
     <span class="byyt">P2P platform e.g. Venmo, Zelle, PayPal e.t.c</span>
    </div>

    <div class="colt rrwtp">
    <label for="account_name">Account Name <span class="astre">*</span></label>
    <input type="text" id="account_name" name="account_name" class="form-control regular-text">
    <span class="byyt">The name associated with the P2P account</span>
    </div>

    <div class="colt rrwtp">
    <label for="account_id">ID <span class="astre">*</span></label>
    <input type="text" id="account_id" name="account_id" class="form-control regular-text">
    <span class="byyt">Email, username, or phone number</span>
    </div>
    
    <div class="colt">
    <label for="account_type">ID Type</label><br/><br/>
    <select id="account_type" name="account_type" class="form-select tumaz_settelc regular-text"> 
       <option>Select</option>
      <option value="Username">Username</option>
      <option value="Email address">Email address</option>
      <option value="Phone number">Phone number</option>
      <option value="Tag">Tag</option>
      </select>
    </div>
 

  </div>
</div>

<br/>
 

      <div class="tumafontbtm"></div>
      <div class="modal-footer">
<button type="button" class="trddbtn22" id="save_account_button">Save changes</button>
<div class="tumazz_closse d-sm-none" data-bs-dismiss="modal" aria-label="Close">Close</div>

      </div>