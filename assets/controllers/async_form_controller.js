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
                this.showFeedback('error', (payload.errors || ['La soumission a échoué. Vérifiez les champs.']).join(' '));
                return;
            }

            this.showFeedback('success', payload.message || 'Votre demande a bien été envoyée.');
            form.reset();
        } catch (_error) {
            this.showFeedback('error', 'Le message n’a pas pu être envoyé. Vérifiez votre connexion puis réessayez.');
        } finally {
            submitButton?.removeAttribute('aria-busy');
            if (submitButton) submitButton.disabled = false;
        }
    }

    showFeedback(state, message) {
        this.feedbackTarget.className = `public-form-feedback public-form-feedback--${state}`;
        this.feedbackTarget.textContent = message;
        this.feedbackTarget.hidden = false;
        this.feedbackTarget.focus();
    }
}
