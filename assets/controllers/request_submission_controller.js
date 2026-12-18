import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['requesterType', 'professionalField', 'professionalSection', 'requestKindInput', 'dataSection', 'mapSection', 'deliverySection'];

    connect() {
        this.refresh();
    }

    refresh() {
        const isProfessional = this.currentRequesterType() === 'professional';
        this.professionalFieldTargets.forEach((field) => {
            field.hidden = !isProfessional;
            this.toggleFields(field, isProfessional, isProfessional);
        });
        this.professionalSectionTargets.forEach((section) => {
            section.hidden = !isProfessional;
            this.toggleFields(section, isProfessional, isProfessional);
        });

        const selectedKinds = this.selectedRequestKinds();
        const wantsData = selectedKinds.includes('data');
        const wantsMap = selectedKinds.includes('map');
        const hasDeliveryOptions = wantsData || wantsMap;

        this.dataSectionTargets.forEach((field) => {
            field.hidden = !wantsData;
            this.toggleFields(field, wantsData);
        });

        this.mapSectionTargets.forEach((field) => {
            field.hidden = !wantsMap;
            this.toggleFields(field, wantsMap);
        });

        this.deliverySectionTargets.forEach((section) => {
            section.hidden = !hasDeliveryOptions;
        });
    }

    currentRequesterType() {
        if (!this.hasRequesterTypeTarget) {
            return 'professional';
        }

        return this.requesterTypeTargets.find((input) => input.checked)?.value || 'usager';
    }

    selectedRequestKinds() {
        if (!this.hasRequestKindInputTarget) {
            return [];
        }

        return this.requestKindInputTargets
            .filter((input) => input.checked)
            .map((input) => input.value);
    }

    toggleFields(container, enabled, required = false) {
        container.querySelectorAll('input, select, textarea').forEach((field) => {
            field.disabled = !enabled;
            field.required = enabled && required && !field.hasAttribute('data-optional-for-professional');
            if (!enabled) field.setCustomValidity('');
        });
    }
}
