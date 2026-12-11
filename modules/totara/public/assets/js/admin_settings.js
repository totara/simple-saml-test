document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('button.confirm-reset').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!confirm('This removes every saved setting. Are you sure?')) {
                event.preventDefault();
            }
        });
    });
});
