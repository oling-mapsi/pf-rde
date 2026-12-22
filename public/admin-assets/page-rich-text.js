(function () {
    const maxSize = 5 * 1024 * 1024;
    const acceptedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    const editorContentCss = '/admin-assets/rich-text-content.css';
    const editorColors = {
        '--color-bg-default': '--rdg-admin-surface',
        '--color-bg-surface-alt': '--rdg-admin-soft',
        '--color-bg-canvas': '--body-bg',
        '--color-border-default': '--rdg-admin-border',
        '--color-text-default': '--rdg-admin-label',
        '--color-text-heading': '--rdg-admin-ink',
        '--color-text-muted': '--rdg-admin-muted',
        '--color-text-inverse': '--rdg-admin-on-primary',
        '--color-brand-primary': '--rdg-admin-brand-text',
        '--rdg-orange-road': '--rdg-orange-road',
        '--rdg-orange-road-rgb': '--rdg-orange-road-rgb',
    };

    const applyEditorColors = (editor) => {
        const colors = getComputedStyle(document.body);
        const root = editor.getDoc().documentElement;
        root.style.colorScheme = document.body.dataset.bsTheme === 'dark' ? 'dark' : 'light';
        for (const [name, source] of Object.entries(editorColors)) {
            root.style.setProperty(name, colors.getPropertyValue(source).trim());
        }
    };

    const styleFormats = [
        {
            title: 'Styles PF',
            items: [
                { title: 'Paragraphe', block: 'p' },
                { title: 'Titre de section', block: 'h2' },
                { title: 'Sous-titre', block: 'h3' },
                { title: 'Intertitre discret', block: 'h4' },
                { title: 'Introduction', block: 'p', classes: 'pf-lead' },
                { title: 'Texte mis en avant', inline: 'span', classes: 'pf-highlight' },
                { title: 'Encadré PF', block: 'div', classes: 'pf-callout pf-callout--accent', wrapper: true },
                { title: 'Encadré neutre', block: 'div', classes: 'pf-callout pf-callout--muted', wrapper: true },
                { title: 'Carte éditoriale', block: 'div', classes: 'pf-card', wrapper: true },
            ],
        },
        {
            title: 'Images',
            items: [
                { title: 'Image centrée', selector: 'img,figure', classes: 'pf-media-center' },
                { title: 'Image à gauche', selector: 'img,figure', classes: 'pf-media-left' },
                { title: 'Image à droite', selector: 'img,figure', classes: 'pf-media-right' },
                { title: 'Image pleine largeur', selector: 'img,figure', classes: 'pf-media-full' },
                { title: 'Image avec cadre', selector: 'img,figure', classes: 'pf-media-framed' },
            ],
        },
        {
            title: 'Tableaux',
            items: [
                { title: 'Tableau PF', selector: 'table', classes: 'pf-table' },
                { title: 'Tableau compact', selector: 'table', classes: 'pf-table pf-table--compact' },
                { title: 'Tableau zébré', selector: 'table', classes: 'pf-table pf-table--striped' },
            ],
        },
    ];

    const templates = [
        {
            title: '2 colonnes éditoriales',
            description: 'Deux cartes alignées',
            content: `
                <div class="pf-columns pf-columns--2">
                    <div class="pf-card">
                        <h3>Titre 1</h3>
                        <p>Texte de présentation.</p>
                    </div>
                    <div class="pf-card">
                        <h3>Titre 2</h3>
                        <p>Texte de présentation.</p>
                    </div>
                </div>
            `,
        },
        {
            title: 'Comparatif 3 blocs',
            description: 'Bloc type smartart horizontal',
            content: `
                <div class="pf-columns pf-columns--3">
                    <div class="pf-card"><h3>Bloc 1</h3><p>Contenu.</p></div>
                    <div class="pf-card"><h3>Bloc 2</h3><p>Contenu.</p></div>
                    <div class="pf-card"><h3>Bloc 3</h3><p>Contenu.</p></div>
                </div>
            `,
        },
        {
            title: 'Processus / étapes',
            description: 'Suite d’étapes visuelles',
            content: `
                <div class="pf-steps">
                    <div class="pf-step">
                        <span class="pf-step__index">1</span>
                        <div><h3>Étape 1</h3><p>Description.</p></div>
                    </div>
                    <div class="pf-step">
                        <span class="pf-step__index">2</span>
                        <div><h3>Étape 2</h3><p>Description.</p></div>
                    </div>
                    <div class="pf-step">
                        <span class="pf-step__index">3</span>
                        <div><h3>Étape 3</h3><p>Description.</p></div>
                    </div>
                </div>
            `,
        },
        {
            title: 'Chiffres clés',
            description: 'Bloc KPI éditorial',
            content: `
                <div class="pf-kpis">
                    <div class="pf-kpi"><strong>95%</strong><span>Indicateur</span></div>
                    <div class="pf-kpi"><strong>24/7</strong><span>Disponibilité</span></div>
                    <div class="pf-kpi"><strong>12</strong><span>Services</span></div>
                </div>
            `,
        },
    ];

    const setUploadError = (element, message) => {
        const field = element.closest('.field-textarea');
        if (!field) {
            window.alert(message);
            return;
        }

        let error = field.querySelector('[data-rich-text-error]');
        if (!error) {
            error = document.createElement('p');
            error.dataset.richTextError = 'true';
            error.className = 'admin-rich-text-error';
            field.appendChild(error);
        }

        error.textContent = message;
    };

    const clearUploadError = (element) => {
        const error = element.closest('.field-textarea')?.querySelector('[data-rich-text-error]');
        if (error) {
            error.remove();
        }
    };

    const uploadImage = (textarea, file, filename, progress = () => {}) => new Promise((resolve, reject) => {
        if (!acceptedTypes.includes(file.type)) {
            reject(new Error('Formats acceptés : JPG, PNG, WebP ou GIF.'));
            return;
        }

        if (file.size > maxSize) {
            reject(new Error('L’image dépasse la taille maximale de 5 Mo.'));
            return;
        }

        const formData = new FormData();
        formData.append('file', file, filename || 'image');

        const xhr = new XMLHttpRequest();
        xhr.open('POST', textarea.dataset.richTextUploadUrl, true);
        xhr.setRequestHeader('X-CSRF-TOKEN', textarea.dataset.richTextUploadToken);

        xhr.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) {
                progress((event.loaded / event.total) * 100);
            }
        });

        const fallback = 'Impossible d’envoyer cette image.';
        xhr.responseType = 'json';
        xhr.addEventListener('load', () => {
            const payload = xhr.response;
            if (xhr.status >= 200 && xhr.status < 300 && payload?.location) {
                resolve(payload);
            } else {
                reject(new Error(payload?.error || fallback));
            }
        });
        xhr.addEventListener('error', () => reject(new Error(fallback)));
        xhr.send(formData);
    });

    const createUploadHandler = (textarea) => async (blobInfo, progress) => {
        clearUploadError(textarea);
        try {
            const result = await uploadImage(textarea, blobInfo.blob(), blobInfo.filename(), progress);
            return result.location;
        } catch (error) {
            setUploadError(textarea, error.message);
            throw { message: error.message, remove: true };
        }
    };

    const openImageLibrary = (editor, textarea, pickImage) => {
        const sourceNames = { import: 'Import', site: 'Site', catalogue: 'Catalogue' };
        const normalize = (value) => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
        const request = new AbortController();
        let images = [];
        let selected = '';
        let dialog;

        const mountGallery = (panel) => {
            const search = panel.querySelector('[data-image-search]');
            const filter = panel.querySelector('[data-image-source]');
            const upload = panel.querySelector('[data-image-upload]');
            const grid = panel.querySelector('[data-image-grid]');
            const status = panel.querySelector('[data-image-status]');

            const render = () => {
                const query = normalize(search.value.trim());
                const results = images.filter((image) =>
                    (!filter.value || image.source === filter.value) && normalize(image.name).includes(query)
                );
                if (!results.some((image) => image.url === selected)) selected = '';
                dialog.setEnabled('insert-image', Boolean(selected));

                grid.replaceChildren(...results.map((image) => {
                    const tile = document.createElement('label');
                    tile.className = 'rich-text-library__image';
                    const radio = document.createElement('input');
                    radio.type = 'radio';
                    radio.name = 'rdg-library-image';
                    radio.value = image.url;
                    radio.checked = selected === image.url;
                    const preview = document.createElement('img');
                    preview.src = image.url;
                    preview.alt = '';
                    preview.loading = 'lazy';
                    preview.decoding = 'async';
                    const name = document.createElement('span');
                    name.className = 'rich-text-library__name';
                    name.textContent = image.name;
                    name.title = image.name;
                    const source = document.createElement('small');
                    source.textContent = sourceNames[image.source];
                    tile.append(radio, preview, name, source);

                    return tile;
                }));
                status.textContent = results.length ? `${results.length} image${results.length > 1 ? 's' : ''}` : 'Aucune image trouvée.';
            };

            search.addEventListener('input', render);
            filter.addEventListener('change', render);
            grid.addEventListener('change', (event) => {
                selected = event.target.value;
                dialog.setEnabled('insert-image', true);
            });

            upload.addEventListener('change', async () => {
                const file = upload.files[0];
                if (!file) return;
                upload.disabled = true;
                status.textContent = 'Import en cours…';
                try {
                    const result = await uploadImage(textarea, file, file.name);
                    if (request.signal.aborted) return;
                    images.unshift(result.image);
                    selected = result.image.url;
                    search.value = '';
                    filter.value = 'import';
                    render();
                    status.textContent = 'Image importée dans la bibliothèque.';
                    grid.querySelector(':checked')?.focus();
                } catch (error) {
                    status.textContent = error.message;
                } finally {
                    upload.value = '';
                    upload.disabled = false;
                }
            });

            fetch(textarea.dataset.richTextLibraryUrl, { signal: request.signal })
                .then((response) => {
                    if (!response.ok) throw new Error();
                    return response.json();
                })
                .then((payload) => {
                    if (request.signal.aborted) return;
                    images = payload.images;
                    render();
                })
                .catch(() => {
                    if (!request.signal.aborted) status.textContent = 'La bibliothèque n’a pas pu être chargée.';
                })
                .finally(() => {
                    upload.disabled = false;
                });
        };

        dialog = editor.windowManager.open({
            title: 'Bibliothèque d’images',
            size: 'large',
            body: {
                type: 'panel',
                items: [
                    {
                        type: 'htmlpanel',
                        html: `<div class="rich-text-library">
                            <div class="rich-text-library__filters">
                                <label>Rechercher une image <input type="search" data-image-search></label>
                                <label>Source <select data-image-source>
                                    <option value="">Toutes les images</option>
                                    <option value="import">Images importées</option>
                                    <option value="site">Images du site</option>
                                    <option value="catalogue">Images du catalogue</option>
                                </select></label>
                                <label>Importer une image <input type="file" accept=".jpg,.jpeg,.png,.webp,.gif" data-image-upload disabled></label>
                            </div>
                            <p role="status" data-image-status>Chargement des images…</p>
                            <div class="rich-text-library__grid" role="group" aria-label="Images de la bibliothèque" data-image-grid></div>
                        </div>`,
                        onInit: mountGallery,
                    },
                    { type: 'input', name: 'alt', label: 'Texte alternatif (facultatif)' },
                ],
            },
            buttons: [
                { type: 'cancel', text: 'Annuler' },
                { type: 'submit', name: 'insert-image', text: 'Utiliser cette image', primary: true },
            ],
            onClose: () => request.abort(),
            onSubmit: (api) => {
                if (!selected) return;
                const { alt = '' } = api.getData();
                api.close();
                pickImage(selected, alt.trim());
            },
        });
        dialog.setEnabled('insert-image', false);
    };

    const initEditor = (textarea) => {
        if (textarea.dataset.richTextReady === 'true' || !window.tinymce) {
            return;
        }

        textarea.dataset.richTextReady = 'true';

        const hasLibrary = Boolean(textarea.dataset.richTextLibraryUrl);

        window.tinymce.init({
            target: textarea,
            skin: false,
            license_key: 'gpl',
            promotion: false,
            branding: false,
            height: 720,
            min_height: 560,
            menubar: 'file edit view insert format table tools help',
            plugins: 'advlist anchor autoresize charmap code fullscreen help image insertdatetime link lists media preview quickbars searchreplace table template visualblocks wordcount',
            toolbar: (hasLibrary ? 'rdgimagelibrary | ' : '') + 'undo redo | blocks styles | bold italic underline forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | image media link table template | hr charmap blockquote | code visualblocks fullscreen preview help',
            toolbar_sticky: true,
            contextmenu: 'link image table',
            object_resizing: 'img,table',
            browser_spellcheck: true,
            images_file_types: 'jpg,jpeg,png,webp,gif',
            automatic_uploads: true,
            images_upload_handler: createUploadHandler(textarea),
            ...(hasLibrary ? {
                relative_urls: false,
                file_picker_types: 'image',
                file_picker_callback(callback) {
                    openImageLibrary(this, textarea, (url, alt) => callback(url, alt ? { alt } : {}));
                },
            } : {}),
            image_title: true,
            image_caption: true,
            image_advtab: true,
            image_class_list: [
                { title: 'Aucune', value: '' },
                { title: 'Centrée', value: 'pf-media-center' },
                { title: 'À gauche', value: 'pf-media-left' },
                { title: 'À droite', value: 'pf-media-right' },
                { title: 'Pleine largeur', value: 'pf-media-full' },
                { title: 'Avec cadre', value: 'pf-media-framed' },
            ],
            link_default_target: '_self',
            link_assume_external_targets: true,
            link_context_toolbar: true,
            block_formats: 'Paragraphe=p;Titre de section=h2;Sous-titre=h3;Intertitre=h4',
            style_formats: styleFormats,
            templates,
            table_default_attributes: {
                class: 'pf-table',
            },
            table_class_list: [
                { title: 'Tableau PF', value: 'pf-table' },
                { title: 'Tableau compact', value: 'pf-table pf-table--compact' },
                { title: 'Tableau zébré', value: 'pf-table pf-table--striped' },
            ],
            table_toolbar: 'tableprops tabledelete | tableinsertrowbefore tableinsertrowafter tabledeleterow | tableinsertcolbefore tableinsertcolafter tabledeletecol | tablecellprops tablemergecells tablesplitcells',
            quickbars_selection_toolbar: 'bold italic | quicklink blockquote | alignleft aligncenter alignright',
            quickbars_insert_toolbar: 'image table hr',
            content_css: editorContentCss,
            content_style: 'body{padding:24px;background:var(--color-bg-default);}',
            setup: (editor) => {
                if (hasLibrary) {
                    editor.ui.registry.addButton('rdgimagelibrary', {
                        text: 'Bibliothèque d’images',
                        onAction: () => openImageLibrary(editor, textarea, (src, alt) => {
                            editor.insertContent(editor.dom.createHTML('img', { src, alt }));
                        }),
                    });
                }


                editor.on('init', () => {
                    applyEditorColors(editor);
                    textarea.form?.addEventListener('submit', () => editor.save(), { once: false });
                });

                editor.on('blur change input undo redo', () => {
                    clearUploadError(textarea);
                    editor.save();
                });
            },
        });
    };

    const bootEditors = () => {
        const fields = document.querySelectorAll('textarea[data-admin-rich-text="site"]');
        if (fields.length === 0 || !window.tinymce) {
            return;
        }

        const skin = document.createElement('link');
        skin.rel = 'stylesheet';
        const updateTheme = () => {
            const name = document.body.dataset.bsTheme === 'dark' ? 'oxide-dark' : 'oxide';
            skin.href = `/vendor/tinymce/skins/ui/${name}/skin.min.css`;
            for (const field of fields) {
                const editor = window.tinymce.get(field.id);
                if (editor?.initialized) {
                    applyEditorColors(editor);
                }
            }
        };

        updateTheme();
        document.head.append(skin);
        new MutationObserver(updateTheme).observe(document.body, { attributes: true, attributeFilter: ['data-bs-theme'] });
        fields.forEach(initEditor);
    };

    document.addEventListener('DOMContentLoaded', bootEditors);
})();
