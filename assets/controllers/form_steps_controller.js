import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['step', 'progress', 'position', 'markers', 'previous', 'next', 'submit', 'review', 'reviewList'];

    connect() {
        this.profile = this.element.querySelector('[data-external-registration-target="accountType"], [data-request-submission-target="requesterType"]')?.name;
        this.refresh();
        const firstError = this.element.querySelector('.form-steps__step .form-errors');
        const step = firstError?.closest('[data-form-steps-target="step"]');
        if (this.steps.includes(step)) {
            this.show(step);
        }
        if (this.hasReviewTarget) this.reviewTarget.hidden = false;
    }

    refresh(event) {
        if (event && event.target.name !== this.profile) return;
        const profile = this.profile ? this.element.elements.namedItem(this.profile).value : '';
        this.steps = this.stepTargets.filter((step) => !step.dataset.stepProfile || step.dataset.stepProfile === profile);
        this.stepTargets.forEach((step) => step.toggleAttribute('data-step-inactive', !this.steps.includes(step)));
        this.show(this.steps.includes(this.current) ? this.current : this.steps[0]);
    }

    show(step, focus = false) {
        this.current = step;
        this.stepTargets.forEach((panel) => { panel.hidden = panel !== step; });
        const index = this.steps.indexOf(step);
        const count = this.steps.length + 1;
        const titles = this.steps.map((panel) => panel.querySelector('[data-step-heading]').textContent);
        titles.push('Confirmation');
        this.markersTarget.replaceChildren(...titles.map((title, position) => {
            const item = document.createElement('li');
            item.textContent = title;
            if (position === index) item.setAttribute('aria-current', 'step');
            item.classList.toggle('is-complete', position < index);
            return item;
        }));
        this.positionTarget.textContent = `Étape ${index + 1} sur ${count}`;
        this.progressTarget.hidden = false;
        this.previousTarget.hidden = index === 0;
        this.nextTarget.hidden = index === this.steps.length - 1;
        this.submitTarget.hidden = !this.nextTarget.hidden;

        if (focus) step.querySelector('[data-step-heading]').focus();
    }

    enter(event) {
        const field = event.target;
        if (this.nextTarget.hidden || event.isComposing || !(field instanceof HTMLInputElement)
            || !['text', 'email', 'tel', 'number', 'url'].includes(field.type)) return;

        event.preventDefault();
        this.advance();
    }

    advance() {
        const validator = this.application.getControllerForElementAndIdentifier(this.element, 'public-form');
        const invalid = validator.validateFields(this.current);
        if (invalid.length > 0) {
            validator.showErrorSummary(false);
            this.focusField(invalid[0]);
            return;
        }

        const summary = this.element.querySelector('[data-form-error-summary]');
        if (!this.element.querySelector('.form-errors')) summary.hidden = true;
        this.show(this.steps[this.steps.indexOf(this.current) + 1], true);
    }

    back() {
        this.show(this.steps[this.steps.indexOf(this.current) - 1], true);
    }

    showError(event) {
        const field = event.detail.field;
        const step = field.closest('[data-form-steps-target="step"]');
        if (!this.steps.includes(step)) return;

        event.preventDefault();
        this.show(step);
        this.focusField(field);
    }

    focusField(field) {
        const details = field.closest('details');
        if (details) details.open = true;
        field.focus();
    }

    review() {
        if (!this.reviewTarget.open) return;

        const entries = new Map();
        for (const field of this.element.elements) {
            if (field.disabled || field.matches('button, [type="hidden"], [type="password"]')
                || !field.closest('[data-form-steps-target="step"]') || field.closest('[data-review-exclude]')
                || (field.matches('[type="radio"], [type="checkbox"]') && !field.checked)) continue;

            const label = field.labels?.[0]?.textContent.trim();
            const group = field.closest('.form-choices');
            const title = group?.getAttribute('aria-label') || label;
            const value = field.type === 'file'
                ? [...field.files].map((file) => file.name).join(', ')
                : field instanceof HTMLSelectElement
                    ? [...field.selectedOptions].map((option) => option.textContent).join(', ')
                    : group || field.type === 'checkbox' ? label : field.value.trim();

            if (!title || !value) continue;
            entries.set(title, [...(entries.get(title) || []), value]);
        }

        this.reviewListTarget.replaceChildren(...[...entries].flatMap(([title, values]) => {
            const term = document.createElement('dt');
            const description = document.createElement('dd');
            term.textContent = title;
            description.textContent = values.join(', ');
            return [term, description];
        }));
    }
}
