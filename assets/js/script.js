/* =====================================================================
   TaskBoard: client-side behaviour (vanilla JavaScript, no libraries)

   Everything here only IMPROVES the experience. All real validation and
   security checks happen again on the server in PHP, because JavaScript
   can be switched off or bypassed.
   ===================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    setUpPasswordToggles();
    setUpFormValidation();
    setUpSidebar();
    setUpUserMenu();
    setUpConfirmations();
    setUpAutoSubmitFilters();
});

/**
 * Forms with data-confirm="message" (e.g. Delete Task) ask the user to
 * confirm first. Clicking "Cancel" stops the form from being sent.
 * (The server still checks ownership and status, whatever happens here.)
 */
function setUpConfirmations() {
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
}

/**
 * Filter forms with data-auto-submit reload the list as soon as a dropdown
 * changes, so no extra "Apply" button is needed. The fallback button
 * (data-hide-with-js) is hidden because JavaScript is working.
 */
function setUpAutoSubmitFilters() {
    document.querySelectorAll('form[data-auto-submit]').forEach(function (form) {
        form.querySelectorAll('select').forEach(function (select) {
            select.addEventListener('change', function () { form.submit(); });
        });
        form.querySelectorAll('[data-hide-with-js]').forEach(function (element) {
            element.hidden = true;
        });
    });
}

/**
 * Small screens: the menu button opens the sidebar; the close button,
 * the dark overlay or the Escape key closes it.
 */
function setUpSidebar() {
    document.querySelectorAll('[data-sidebar-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            document.body.classList.add('sidebar-open');
        });
    });
    document.querySelectorAll('[data-sidebar-close]').forEach(function (element) {
        element.addEventListener('click', function () {
            document.body.classList.remove('sidebar-open');
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') document.body.classList.remove('sidebar-open');
    });
}

/**
 * The avatar menu is a <details> element, which opens and closes by itself.
 * This only adds: close it when the user clicks somewhere else or presses Escape.
 */
function setUpUserMenu() {
    var menu = document.querySelector('.user-menu');
    if (!menu) return;

    document.addEventListener('click', function (event) {
        if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') menu.open = false;
    });
}

/**
 * Show/hide password buttons.
 * <button data-toggle-password="password"> toggles the input with id="password".
 */
function setUpPasswordToggles() {
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.dataset.togglePassword);
            if (!input) return;

            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            button.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            button.classList.toggle('is-showing', isHidden);
        });
    });
}

/**
 * Live validation for every form that has the data-validate attribute.
 *
 * When each field is checked:
 *   - when the user LEAVES a field (blur): the field is checked and marked "touched";
 *   - while the user TYPES in a touched field: it is re-checked on every key,
 *     so the error disappears as soon as the value becomes valid;
 *   - when the form is SUBMITTED: every field is checked, and sending is
 *     stopped if any field is invalid.
 *
 * Rules checked: required fields, email format, minimum length, pattern,
 * and "confirm password" (an input with data-match="password" must equal
 * the input with id="password"). Error text appears under the field in the
 * same style the server uses.
 */
function setUpFormValidation() {
    document.querySelectorAll('form[data-validate]').forEach(function (form) {
        var fields = Array.prototype.filter.call(
            form.querySelectorAll('input, textarea, select'),
            function (field) { return field.type !== 'hidden' && field.name; }
        );

        fields.forEach(function (field) {
            // Leaving a field: check it and remember that the user has visited it.
            field.addEventListener('blur', function () {
                field.dataset.touched = 'yes';
                validateField(field, form);
            });

            // Typing: re-check straight away after the first visit, so the user is
            // not shown errors before they have finished typing. Fields marked
            // data-validate-live (the passwords) are checked from the FIRST key,
            // so the password rules are shown and cleared while the user types.
            field.addEventListener('input', function () {
                if (field.dataset.touched || field.hasAttribute('data-validate-live')) {
                    validateField(field, form);
                }

                // If this is the password, the "confirm password" field may
                // now match (or stop matching), so re-check it too.
                var confirmField = form.querySelector('[data-match="' + field.id + '"]');
                if (confirmField && confirmField.dataset.touched) validateField(confirmField, form);
            });
        });

        form.addEventListener('submit', function (event) {
            var firstInvalid = null;

            fields.forEach(function (field) {
                field.dataset.touched = 'yes';
                var isValid = validateField(field, form);
                if (!isValid && !firstInvalid) firstInvalid = field;
            });

            if (firstInvalid) {
                event.preventDefault();   // stop the form being sent
                firstInvalid.focus();
            }
        });
    });
}

/** Checks one field, shows or clears its message, and returns true if valid. */
function validateField(field, form) {
    var message = getFieldError(field, form);
    showFieldError(field, message);
    return message === '';
}

/** Returns an error message for the field, or '' if it is valid. */
function getFieldError(field, form) {
    var value = field.value.trim();
    var label = (field.getAttribute('placeholder') || field.name).toLowerCase();

    if (field.required && value === '') {
        // A field can supply its own wording, e.g. data-required-message="Please confirm your password."
        return field.dataset.requiredMessage || 'Please enter your ' + label + '.';
    }
    if (value === '') return '';

    if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        return 'Please enter a valid email address.';
    }
    if (field.minLength > 0 && field.value.length < field.minLength) {
        return field.dataset.minlengthMessage || 'Must be at least ' + field.minLength + ' characters long.';
    }
    if (field.pattern && !new RegExp('^(?:' + field.pattern + ')$').test(field.value)) {
        return field.dataset.patternMessage || 'Please use the requested format.';
    }
    if (field.dataset.match) {
        var other = form.querySelector('#' + field.dataset.match);
        if (other && other.value !== field.value) return 'Passwords do not match.';
    }
    return '';
}

/** Adds or removes the red error text under a field. */
function showFieldError(field, message) {
    var group = field.closest('.form-group');
    if (!group) return;

    var wrapper = field.closest('.input-icon') || field;
    var errorEl = group.querySelector('.field-error');
    var hintEl  = group.querySelector('.field-hint');

    if (message) {
        if (!errorEl) {
            errorEl = document.createElement('p');
            errorEl.className = 'field-error';
            group.appendChild(errorEl);
        }
        errorEl.textContent = message;
        wrapper.classList.add('has-error');
        if (hintEl) hintEl.hidden = true;
    } else {
        if (errorEl) errorEl.remove();
        wrapper.classList.remove('has-error');
        if (hintEl) hintEl.hidden = false;
    }
}
