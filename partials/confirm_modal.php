<?php
// Reusable delete confirmation modal.
// Usage: include once per page and attach data-confirm-* attrs to a button:
//   <button data-confirm="Delete product X?" data-confirm-form="#form-del-42">Delete</button>
?>
<div class="modal fade" id="confirmModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Confirm action</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <p id="confirmModalBody">Are you sure?</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-outline" data-dismiss="modal">Cancel</button>
        <button type="button" class="btn red" id="confirmModalOk">Confirm</button>
      </div>
    </div>
  </div>
</div>
