import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        'accountType',
        'professionalField',
        'usagerField',
        'siret',
        'siretStatus',
        'organizationName',
        'postalAddress',
    ];

    static values = {
        lookupUrl: String,
    };

    connect() {
        this.lookupTimer = null;
        this.lookupAbortController = null;
        this.refresh();
    }

    disconnect() {
        window.clearTimeout(this.lookupTimer);
        this.lookupAbortController?.abort();
    }

    refresh() {
        const isProfessional = this.selectedAccountType() === 'professional';

        this.professionalFieldTargets.forEach((section) => {
            section.hidden = !isProfessional;
            section.querySelectorAll('input, select, textarea').forEach((field) => {
                field.disabled = !isProfessional;
            });
        });

        this.usagerFieldTargets.forEach((section) => {
            section.hidden = isProfessional;
            section.querySelectorAll('input').forEach((field) => {
                field.disabled = isProfessional;
                field.required = !isProfessional;
            });
        });

        if (this.hasPostalAddressTarget) {
            this.postalAddressTarget.required = isProfessional;
        }

        if (this.hasSiretTarget) {
            this.siretTarget.required = isProfessional;
        }

        if (!isProfessional) {
            window.clearTimeout(this.lookupTimer);
            this.lookupAbortController?.abort();
            this.setStatus('');
            return;
        }

        if (this.hasSiretTarget && this.normalizedSiret().length === 14) {
            this.scheduleLookup();
        }
    }

    scheduleLookup() {
        window.clearTimeout(this.lookupTimer);

        if (!this.hasSiretTarget || this.selectedAccountType() !== 'professional') {
            return;
        }

        const siret = this.normalizedSiret();
        this.siretTarget.value = siret;

        if (siret.length !== 14) {
            this.lookupAbortController?.abort();
            this.setStatus(siret.length === 0 ? '' : 'Le SIRET doit contenir 14 chiffres.', 'pending');
            return;
        }

        this.lookupTimer = window.setTimeout(() => this.lookupCompany(siret), 350);
    }

    async lookupCompany(siret) {
        this.lookupAbortController?.abort();
        this.lookupAbortController = new AbortController();
        this.siretTarget.setAttribute('aria-busy', 'true');
        this.setStatus('Vérification du SIRET…', 'pending');

        try {
            const url = new URL(this.lookupUrlValue, window.location.origin);
            url.searchParams.set('siret', siret);
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: this.lookupAbortController.signal,
            });
            const payload = await response.json();

            if (!response.ok || !payload.ok) {
                this.setStatus(payload.message || 'Impossible de vérifier ce SIRET.', 'error');
                return;
            }

            if (this.hasOrganizationNameTarget && payload.organizationName) {
                this.organizationNameTarget.value = payload.organizationName;
            }
            if (this.hasPostalAddressTarget && payload.postalAddress) {
                this.postalAddressTarget.value = payload.postalAddress;
            }

            this.setStatus('');
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.setStatus('Le service SIRENE est momentanément indisponible.', 'error');
            }
        } finally {
            this.siretTarget.removeAttribute('aria-busy');
        }
    }

    selectedAccountType() {
        return this.accountTypeTargets.find((input) => input.checked)?.value || '';
    }

    normalizedSiret() {
        return this.siretTarget.value.replace(/\D/g, '').slice(0, 14);
    }

    setStatus(message, state = '') {
        if (!this.hasSiretStatusTarget) {
            return;
        }

        this.siretStatusTarget.textContent = message;
        this.siretStatusTarget.dataset.state = state;
    }
}
