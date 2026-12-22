import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['summary'];

    connect() {
        this.element.noValidate = true;
        this.boundValidate = this.validate.bind(this);
        this.element.addEventListener('submit', this.boundValidate, true);

        const serverErrors = this.element.querySelectorAll('.form-errors');
        serverErrors.forEach((errors) => this.markServerError(errors));

        if (serverErrors.length > 0 && this.hasSummaryTarget) {
            this.summaryTarget.hidden = false;
            requestAnimationFrame(() => this.summaryTarget.focus());
        }
    }

    disconnect() {
        this.element.removeEventListener('submit', this.boundValidate, true);
    }

    validate(event) {
        const invalid = this.validateFields();
        if (invalid.length === 0) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        const handled = !this.element.dispatchEvent(new CustomEvent('form:invalid', {
            detail: {field: invalid[0]},
            cancelable: true,
        }));
        this.showErrorSummary(!handled);
    }

    validateFields(scope = this.element) {
        this.clearClientErrors();
        this.applyMatchRules(scope);
        this.applyGroupRules(scope);

        const invalid = [...this.element.elements].filter((field) =>
            scope.contains(field) && field.willValidate && !field.validity.valid
        );
        this.renderClientErrors(invalid);

        return invalid;
    }

    refresh(event) {
        const field = event.target;
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) {
            return;
        }

        field.setCustomValidity('');
        const row = field.closest('.form-row, .form-row--consent, .registration-account-type, [data-public-required-group]') || field.parentElement;
        if (row) {
            row.querySelectorAll('.form-errors, [data-client-error]').forEach((error) => error.remove());
            row.classList.remove('form-row--invalid');
            row.querySelectorAll('[aria-invalid="true"]').forEach((input) => input.removeAttribute('aria-invalid'));
        }

        if (!this.element.querySelector('.form-errors, [data-client-error]') && this.hasSummaryTarget) {
            this.summaryTarget.hidden = true;
        }
    }

    applyMatchRules(scope) {
        scope.querySelectorAll('[data-match-name]').forEach((field) => {
            const sourceName = field.name.replace(/\[[^\]]+\]$/, `[${field.dataset.matchName}]`);
            const source = this.element.elements.namedItem(sourceName);
            field.setCustomValidity(source && (field.type === 'email'
                ? field.value.trim().toLowerCase() !== source.value.trim().toLowerCase()
                : field.value !== source.value)
                ? (field.dataset.matchMessage || 'Les deux valeurs doivent être identiques.')
                : '');
        });
    }

    applyGroupRules(scope) {
        scope.querySelectorAll('[data-public-required-group]').forEach((row) => {
            const fields = [...row.querySelectorAll('input[type="checkbox"], input[type="radio"]')];
            fields.forEach((field) => field.setCustomValidity(''));

            if (!this.isVisible(row) || fields.length === 0 || fields.some((field) => field.checked)) {
                return;
            }

            fields[0].setCustomValidity(row.dataset.publicRequiredGroup || 'Sélectionnez au moins une option.');
        });
    }

    renderClientErrors(fields) {
        const renderedNames = new Set();
        fields.forEach((field) => {
            if (renderedNames.has(field.name)) {
                return;
            }

            renderedNames.add(field.name);
            field.setAttribute('aria-invalid', 'true');
            const row = field.closest('.form-row, .form-row--consent, .registration-account-type, [data-public-required-group]') || field.parentElement;
            if (!row) {
                return;
            }

            row.classList.add('form-row--invalid');
            const error = document.createElement('p');
            error.className = 'form-error-message';
            error.dataset.clientError = '';
            error.setAttribute('role', 'alert');
            error.textContent = this.validationMessage(field);
            row.append(error);
        });
    }

    validationMessage(field) {
        if (field.validationMessage && field.validity.customError) {
            return field.validationMessage;
        }
        if (field.validity.valueMissing) {
            return field.type === 'checkbox' || field.type === 'radio'
                ? 'Sélectionnez une option.'
                : 'Ce champ est obligatoire.';
        }
        if (field.validity.typeMismatch && field.type === 'email') {
            return 'Saisissez une adresse e-mail valide.';
        }
        if (field.validity.tooShort) {
            return `Saisissez au moins ${field.minLength} caractères.`;
        }
        if (field.validity.patternMismatch) {
            return 'Le format saisi n’est pas valide.';
        }

        return 'Vérifiez la valeur saisie.';
    }

    markServerError(errors) {
        const row = errors.parentElement;
        if (!row) {
            return;
        }

        row.classList.add('form-row--invalid');
        row.querySelectorAll('input, select, textarea').forEach((field) => field.setAttribute('aria-invalid', 'true'));
    }

    clearClientErrors() {
        this.element.querySelectorAll('[data-client-error]').forEach((error) => error.remove());
        this.element.querySelectorAll('.form-row--invalid').forEach((row) => {
            if (!row.querySelector('.form-errors')) {
                row.classList.remove('form-row--invalid');
            }
        });
        this.element.querySelectorAll('[aria-invalid="true"]').forEach((field) => {
            if (!field.closest('.form-row--invalid')) {
                field.removeAttribute('aria-invalid');
            }
        });
    }

    showErrorSummary(focus = true) {
        if (!this.hasSummaryTarget) {
            return;
        }

        this.summaryTarget.className = 'public-form-feedback public-form-feedback--error';
        this.summaryTarget.innerHTML = '<strong>Le formulaire contient des erreurs.</strong><span>Vérifiez les champs signalés en rouge.</span>';
        this.summaryTarget.hidden = false;
        if (focus) this.summaryTarget.focus();
    }

    isVisible(element) {
        return !element.closest('[hidden]:not([data-form-steps-target="step"])')
            && !element.closest('[data-step-profile][data-step-inactive]');
    }
}
