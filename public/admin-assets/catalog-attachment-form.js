const catalogAttachmentForm = document.querySelector('[data-catalog-attachment]');

if (catalogAttachmentForm) {
    const objectField = catalogAttachmentForm.querySelector('[data-catalog-object]');
    const usageField = catalogAttachmentForm.querySelector('[data-catalog-usage]');
    const layerRows = catalogAttachmentForm.querySelectorAll('[data-layer-options]');

    const updateUsage = () => {
        const usages = objectField.selectedOptions[0]?.dataset.usages?.split(' ') ?? [];
        const previousUsage = usageField.value;

        for (const option of usageField.options) {
            option.disabled = usages.length > 0 && !usages.includes(option.value);
            option.hidden = option.disabled;
        }

        if (usages.length > 0 && !usages.includes(previousUsage)) {
            usageField.value = usages[0];
        }

        for (const row of layerRows) {
            row.hidden = usageField.value !== 'layer';
        }
    };

    objectField.addEventListener('change', updateUsage);
    usageField.addEventListener('change', updateUsage);
    updateUsage();
}
