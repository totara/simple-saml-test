document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('button.confirm-reset').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!confirm('This removes the saved settings. Are you sure?')) {
                event.preventDefault();
            }
        });
    });
});
