import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['status'];
    static values = {
        enabled: Boolean,
        salt: String,
        difficulty: Number,
        expiresAt: String,
    };

    connect() {
        this.cancelled = false;
        this.input = this.element.querySelector('input[type="hidden"]');
        this.form = this.element.closest('form');
        this.buttons = Array.from(this.form?.querySelectorAll('[type="submit"]') || []);
        if (!this.enabledValue) {
            this.statusTarget.textContent = 'Vérification anti-robot non requise dans cet environnement.';
            return;
        }
        this.setButtonsDisabled(true);
        this.solve();
    }

    disconnect() {
        this.cancelled = true;
        window.clearTimeout(this.expiryTimer);
    }

    async solve() {
        if (!this.input || !window.crypto?.subtle) {
            this.statusTarget.textContent = 'Votre navigateur ne permet pas la vérification anti-robot locale.';
            return;
        }
        const token = this.input.value;
        const encoder = new TextEncoder();
        const batchSize = 128;
        for (let start = 0; start < 5000000 && !this.cancelled; start += batchSize) {
            const candidates = Array.from({ length: batchSize }, (_, offset) => start + offset);
            const hashes = await Promise.all(candidates.map((nonce) =>
                window.crypto.subtle.digest('SHA-256', encoder.encode(`${this.saltValue}:${nonce}`))
            ));
            const match = hashes.findIndex((hash) => this.hasLeadingZeroBits(new Uint8Array(hash), this.difficultyValue));
            if (match !== -1) {
                this.input.value = `${token}:${candidates[match]}`;
                this.statusTarget.textContent = 'Vérification anti-robot locale terminée.';
                this.element.classList.add('is-ready');
                this.setButtonsDisabled(false);
                const remaining = Date.parse(this.expiresAtValue) - Date.now();
                this.expiryTimer = window.setTimeout(() => {
                    this.input.value = '';
                    this.element.classList.remove('is-ready');
                    this.statusTarget.textContent = 'La vérification anti-robot a expiré. Rechargez la page pour la renouveler.';
                    this.setButtonsDisabled(true);
                }, Math.max(0, remaining));
                return;
            }
            await new Promise((resolve) => window.setTimeout(resolve, 0));
        }
        if (!this.cancelled) {
            this.statusTarget.textContent = 'La vérification anti-robot a échoué. Rechargez la page pour réessayer.';
        }
    }

    hasLeadingZeroBits(bytes, difficulty) {
        const wholeBytes = Math.floor(difficulty / 8);
        for (let index = 0; index < wholeBytes; index += 1) {
            if (bytes[index] !== 0) return false;
        }
        const remainingBits = difficulty % 8;
        return remainingBits === 0 || (bytes[wholeBytes] >> (8 - remainingBits)) === 0;
    }

    setButtonsDisabled(disabled) {
        this.buttons.forEach((button) => {
            button.disabled = disabled;
            if (disabled) button.setAttribute('aria-busy', 'true');
            else button.removeAttribute('aria-busy');
        });
    }
}
