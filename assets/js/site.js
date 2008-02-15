jQuery(function($) {
    $('form.confirm-delete').submit(function() {
        return window.confirm('Delete this record? This action cannot be undone.');
    });
});
