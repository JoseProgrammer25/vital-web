(function () {
    'use strict';

    setTimeout(function () {
        var notices = document.querySelectorAll('.rutinawp-wrap .notice.vw-notice');
        notices.forEach(function (n) {
            n.style.transition = 'opacity 0.4s ease';
            n.style.opacity = '0';
            setTimeout(function () {
                if (n && n.parentNode) {
                    n.parentNode.removeChild(n);
                }
            }, 400);
        });
    }, 10000);

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-rutinawp-confirm]');
        if (trigger && !window.confirm(trigger.getAttribute('data-rutinawp-confirm'))) {
            event.preventDefault();
        }
    });
})();
