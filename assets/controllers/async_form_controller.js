import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['feedback'];

    async submit(event) {
        event.preventDefault();

        const form = event.currentTarget;
        const submitButton = form.querySelector('[type="submit"]');
        submitButton?.setAttribute('aria-busy', 'true');
        if (submitButton) submitButton.disabled = true;

        try {
            const response = await fetch(form.action, {
                method: form.method,
                body: new FormData(form),
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (!response.ok || !payload.ok) {
                if (payload.formHtml) {
                    this.element.outerHTML = payload.formHtml;
                    requestAnimationFrame(() => document.querySelector('[data-form-error-summary]')?.focus());
                    return;
                }
                this.showFeedback('error', (payload.errors || ['La soumission a échoué. Vérifiez les champs.']).join(' '));
                return;
            }

            if (payload.confirmationHtml) {
                this.element.outerHTML = payload.confirmationHtml;
                return;
            }
            this.showFeedback('success', payload.message || 'Votre envoi a bien été enregistré.');
        } catch (_error) {
            this.showFeedback('error', 'Le message n’a pas pu être envoyé. Vérifiez votre connexion puis réessayez.');
        } finally {
            if (submitButton?.isConnected) {
                submitButton.removeAttribute('aria-busy');
                submitButton.disabled = false;
            }
        }
    }

    showFeedback(state, message) {
        this.feedbackTarget.className = `public-form-feedback public-form-feedback--${state}`;
        this.feedbackTarget.textContent = message;
        this.feedbackTarget.hidden = false;
        this.feedbackTarget.focus();
    }
}
