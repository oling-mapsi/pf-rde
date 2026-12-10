document.addEventListener('DOMContentLoaded', () => {
    const typeField = document.querySelector('[data-homepage-section-type]');
    if (!(typeField instanceof HTMLSelectElement)) return;

    const refresh = () => {
        document.querySelectorAll('[data-section-types]').forEach((row) => {
            const types = (row.dataset.sectionTypes || '').split(/\s+/).filter(Boolean);
            row.hidden = !types.includes(typeField.value);
        });
    };

    typeField.addEventListener('change', refresh);
    refresh();
});
