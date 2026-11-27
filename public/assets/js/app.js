(function () {
    'use strict';

    // ---------- Mobile menu ----------
    var toggle = document.querySelector('.nav-toggle');
    var nav = document.getElementById('site-nav');

    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            var isOpen = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    // ---------- Double-tap protection for forms marked data-loading ----------
    function unlockForm(form) {
        delete form.dataset.submitting;
        var busy = form.querySelectorAll('.is-loading');
        for (var i = 0; i < busy.length; i++) {
            busy[i].classList.remove('is-loading');
            busy[i].removeAttribute('aria-busy');
        }
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        // "Are you sure?" for risky actions: <form data-confirm="Delete this?">
        if (form.hasAttribute('data-confirm')) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
                return;
            }
        }

        if (!form.hasAttribute('data-loading')) {
            return;
        }

        // A second tap while the first is still sending: block it
        if (form.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }

        form.dataset.submitting = '1';

        var button = event.submitter || form.querySelector('button[type="submit"], button:not([type])');
        if (button) {
            button.classList.add('is-loading');
            button.setAttribute('aria-busy', 'true');
        }

        // Safety net: if nothing happened after 20 seconds, let the person try again
        setTimeout(function () { unlockForm(form); }, 20000);
    });

    // If the person comes back with the Back button, reset any stuck buttons
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) { return; }
        var forms = document.querySelectorAll('form[data-submitting="1"]');
        for (var i = 0; i < forms.length; i++) {
            unlockForm(forms[i]);
        }
    });
})();