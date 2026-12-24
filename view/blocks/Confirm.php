<?php defined( 'ABSPATH' ) || die( 'Cheating uh?' ); ?>
<div id="hmwp_confirm_modal" class="modal" tabindex="-1" role="dialog" aria-modal="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="<?php echo esc_attr__( 'Cancel', 'hide-my-wp' ); ?>">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn rounded-0 btn-default px-4" data-dismiss="modal"><?php echo esc_html__( 'Cancel', 'hide-my-wp' ); ?></button>
                <button type="button" class="btn rounded-0 btn-success px-4 hmwp_confirm_yes"></button>
            </div>
        </div>
    </div>
</div>
<script>
    // Buttons with data-hmwp-confirm ask first. The click goes through once it is confirmed.
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-hmwp-confirm]') : null, $ = window.jQuery;
        if (!button || button.hmwpSure) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();

        function go() {
            button.hmwpSure = true;
            button.click();
            button.hmwpSure = false;
        }

        if (!$ || !$.fn.modal) {
            if (window.confirm(button.getAttribute('data-hmwp-confirm'))) {
                go();
            }
            return;
        }

        var $modal = $('#hmwp_confirm_modal'), sure = false, title = button.getAttribute('data-hmwp-title') || button.value || button.textContent;
        $modal.find('.modal-title').text(title);
        $modal.find('.modal-body').text(button.getAttribute('data-hmwp-confirm'));
        $modal.find('.hmwp_confirm_yes').text(title).off('click').on('click', function () {
            sure = true;
            $modal.modal('hide');
        });
        $modal.off('shown.bs.modal hidden.bs.modal').on('shown.bs.modal', function () {
            $modal.find('.hmwp_confirm_yes').trigger('focus');
        }).on('hidden.bs.modal', function () {
            if (sure) {
                go();
            } else {
                button.focus();
            }
        }).modal('show');
    }, true);
</script>
