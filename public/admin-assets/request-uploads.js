document.querySelectorAll('[data-request-dropzone]').forEach((zone) => {
    const input = zone.querySelector('input[type="file"]');
    const list = zone.querySelector('[data-upload-files]');
    const feedback = zone.querySelector('[data-upload-feedback]');
    const maxFiles = Number(zone.dataset.maxFiles);
    const maxFile = Number(zone.dataset.maxFile);
    const maxBatch = Number(zone.dataset.maxBatch);

    try {
        input.files = new DataTransfer().files;
    } catch {
        return;
    }

    let files = [];
    const sizeLabel = (size) => (size / 1048576).toLocaleString('fr-FR', {maximumFractionDigits: 1}) + ' Mo';

    function sync(message = '') {
        const transfer = new DataTransfer();
        files.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
        feedback.textContent = message || (files.length ? `${files.length} fichier(s) sélectionné(s)` : '');
        feedback.hidden = !feedback.textContent;
        list.hidden = files.length === 0;
        list.replaceChildren(...files.map((file, index) => {
            const item = document.createElement('li');
            const name = document.createElement('span');
            name.textContent = `${file.name} · ${sizeLabel(file.size)}`;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-outline-secondary';
            remove.textContent = 'Retirer';
            remove.setAttribute('aria-label', `Retirer ${file.name}`);
            remove.addEventListener('click', () => {
                files.splice(index, 1);
                sync(`${file.name} retiré.`);
                (list.querySelectorAll('button')[index] || input).focus();
            });
            item.append(name, remove);
            return item;
        }));
    }

    function add(incoming) {
        const next = new Map(files.map((file) => [`${file.name}-${file.size}-${file.lastModified}`, file]));
        for (const file of incoming) {
            next.set(`${file.name}-${file.size}-${file.lastModified}`, file);
        }

        const selected = [...next.values()];
        if (selected.length > maxFiles) {
            sync(`Ajoutez au maximum ${maxFiles} fichiers par envoi.`);
        } else if (selected.some((file) => file.size > maxFile)) {
            sync(`Chaque fichier doit faire au maximum ${sizeLabel(maxFile)}.`);
        } else if (selected.reduce((sum, file) => sum + file.size, 0) > maxBatch) {
            sync(`Le total des fichiers doit faire au maximum ${sizeLabel(maxBatch)}.`);
        } else {
            files = selected;
            sync();
        }
    }

    input.addEventListener('change', () => add([...input.files]));
    zone.addEventListener('dragover', (event) => {
        if (event.dataTransfer.types.includes('Files')) {
            event.preventDefault();
            zone.classList.add('is-dragging');
        }
    });
    zone.addEventListener('dragleave', (event) => {
        if (!zone.contains(event.relatedTarget)) zone.classList.remove('is-dragging');
    });
    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        zone.classList.remove('is-dragging');
        add([...event.dataTransfer.files]);
    });
});
