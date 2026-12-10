import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        this.restore = () => this.enable();
        window.addEventListener('pageshow', this.restore);
    }

    disconnect() {
        window.removeEventListener('pageshow', this.restore);
    }

    submit() {
        if (!this.element.checkValidity()) return;
        this.element.querySelectorAll('[type="submit"]').forEach((button) => {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
        });
    }

    enable() {
        this.element.querySelectorAll('[type="submit"]').forEach((button) => {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        });
    }
}
