/*
 * The subscribe window of masilia/ibexa-newsletter (modals/subscribe-popup.twig). No dependency, no build: a native <dialog>, opened by
 * any element with [data-masilia-newsletter-open], that posts {name, email, consent, website} as JSON to the subscribe route of the site
 * and shows the message the server answers.
 */
(function () {
    'use strict';

    var dialog = document.getElementById('masilia-newsletter');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }
    var form = dialog.querySelector('[data-masilia-newsletter-form]');
    var status = dialog.querySelector('[data-masilia-newsletter-status]');
    var submit = form.querySelector('button[type="submit"]');
    var email = form.elements.email;

    function say(text, state) {
        status.textContent = text;
        status.setAttribute('data-state', state || '');
    }

    function open() {
        say('', '');
        if (!dialog.open) {
            dialog.showModal();
        }
        email.focus();
    }

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-masilia-newsletter-open]');
        if (opener) {
            event.preventDefault();
            open();

            return;
        }
        // A press on the backdrop closes it: the target is the dialog itself, and the point is outside its box (its padding is inside).
        if (event.target === dialog) {
            var box = dialog.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) {
                dialog.close();
            }
        }
    });

    dialog.querySelector('[data-masilia-newsletter-close]').addEventListener('click', function () {
        dialog.close();
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!email.value || !email.checkValidity() || !form.elements.consent.checked) {
            say(dialog.getAttribute('data-invalid'), 'error');

            return;
        }
        submit.disabled = true;
        say(dialog.getAttribute('data-sending'), '');
        fetch(dialog.getAttribute('data-endpoint'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                name: form.elements.name.value,
                email: email.value,
                consent: true,
                website: form.elements.website.value
            })
        }).then(function (response) {
            return response.json().then(function (data) {
                return { ok: response.ok && data.success !== false, message: data.message };
            }, function () {
                return { ok: false, message: null };
            });
        }).then(function (result) {
            say(result.message || dialog.getAttribute('data-failed'), result.ok ? 'success' : 'error');
            if (result.ok) {
                form.reset();
            }
        }).catch(function () {
            say(dialog.getAttribute('data-failed'), 'error');
        }).then(function () {
            submit.disabled = false;
        });
    });
})();
