document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('a.confirm-delete').forEach(function (link) {
        link.addEventListener('click', function (event) {
            if (!confirm('This will remove this entry completely. Are you sure?')) {
                event.preventDefault();
            }
        });
    });
});
