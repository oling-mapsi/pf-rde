import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['structureType', 'centerField', 'urgencyLevel', 'urgencyField', 'requestKindInput', 'dataSection', 'mapSection'];

    connect() {
        this.refresh();
    }

    refresh() {
        const structureType = this.hasStructureTypeTarget ? this.structureTypeTarget.value : '';
        const urgencyLevel = this.hasUrgencyLevelTarget ? this.urgencyLevelTarget.value : 'normal';
        const requestKinds = this.hasRequestKindInputTarget
            ? this.requestKindInputTargets.filter((input) => input.checked).map((input) => input.value)
            : [];

        this.centerFieldTargets.forEach((field) => this.toggleField(field, structureType === 'Centre Routier', true));
        this.urgencyFieldTargets.forEach((field) => this.toggleField(field, ['urgent', 'very_urgent'].includes(urgencyLevel), true));
        this.dataSectionTargets.forEach((field) => this.toggleField(field, requestKinds.includes('data')));
        this.mapSectionTargets.forEach((field) => this.toggleField(field, requestKinds.includes('map')));
    }

    toggleField(row, enabled, required = false) {
        row.hidden = !enabled;
        row.querySelectorAll('input, select, textarea').forEach((field) => {
            field.disabled = !enabled;
            field.required = enabled && required;
            if (!enabled) field.setCustomValidity('');
        });
    }
}
