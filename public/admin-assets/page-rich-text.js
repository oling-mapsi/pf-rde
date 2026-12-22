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

    const openImageLibrary = (editor, textarea, pickImage, confirmLabel) => {
        const sourceNames = { import: 'Import', site: 'Site', catalogue: 'Catalogue' };
        const normalize = (value) => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
        const request = new AbortController();
        let images = [];
        let selected = null;
        let dialog;

        const mountGallery = (panel) => {
            panel.closest('.tox-dialog')?.classList.add('rich-text-library-dialog');
            const search = panel.querySelector('[data-image-search]');
            const filter = panel.querySelector('[data-image-source]');
            const upload = panel.querySelector('[data-image-upload]');
            const importButton = panel.querySelector('[data-image-import]');
            const grid = panel.querySelector('[data-image-grid]');
            const status = panel.querySelector('[data-image-status]');
            const selection = panel.querySelector('[data-image-selection]');

            const updateSelection = () => {
                for (const tile of grid.children) {
                    tile.setAttribute('aria-pressed', String(tile.dataset.imageUrl === selected?.url));
                }
                selection.textContent = selected ? `Sélection : ${selected.name}` : 'Choisissez une image.';
                dialog.setEnabled('insert-image', Boolean(selected));
            };

            const render = () => {
                const query = normalize(search.value.trim());
                const results = images.filter((image) =>
                    (!filter.value || image.source === filter.value) && normalize(image.name).includes(query)
                );

                grid.replaceChildren(...results.map((image) => {
                    const tile = document.createElement('button');
                    tile.type = 'button';
                    tile.className = 'rich-text-library__image';
                    tile.dataset.imageUrl = image.url;
                    tile.tabIndex = -1;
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
                    tile.append(preview, name, source);

                    return tile;
                }));
                updateSelection();
                const firstTabStop = grid.querySelector('[aria-pressed="true"]') || grid.firstElementChild;
                if (firstTabStop) firstTabStop.tabIndex = 0;
                status.textContent = results.length ? `${results.length} image${results.length > 1 ? 's' : ''}` : 'Aucune image trouvée.';
            };

            const focusTile = (tile) => {
                const tabStop = grid.querySelector('[tabindex="0"]');
                if (tabStop) tabStop.tabIndex = -1;
                tile.tabIndex = 0;
                tile.focus();
            };

            search.addEventListener('input', render);
            filter.addEventListener('change', render);
            grid.addEventListener('click', (event) => {
                const tile = event.target.closest('button[data-image-url]');
                if (!tile) return;
                selected = images.find((image) => image.url === tile.dataset.imageUrl);
                updateSelection();
                focusTile(tile);
            });
            grid.addEventListener('keydown', (event) => {
                const columns = getComputedStyle(grid).gridTemplateColumns.split(' ').length;
                const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columns, ArrowDown: columns };
                const offset = offsets[event.key];
                if (!offset) return;
                const tiles = [...grid.children];
                const next = tiles[tiles.indexOf(event.target) + offset];
                if (!next) return;
                event.preventDefault();
                focusTile(next);
            });

            importButton.addEventListener('click', () => upload.click());
            upload.addEventListener('change', async () => {
                const file = upload.files[0];
                if (!file) return;
                importButton.disabled = true;
                status.textContent = 'Import en cours…';
                try {
                    const result = await uploadImage(textarea, file, file.name);
                    if (request.signal.aborted) return;
                    images.unshift(result.image);
                    selected = result.image;
                    search.value = '';
                    filter.value = 'import';
                    render();
                    status.textContent = 'Image importée dans la bibliothèque.';
                    grid.querySelector('[aria-pressed="true"]')?.focus();
                } catch (error) {
                    status.textContent = error.message;
                } finally {
                    upload.value = '';
                    importButton.disabled = false;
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
                    importButton.disabled = false;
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
                                <label class="rich-text-library__search">Rechercher une image
                                    <input type="search" placeholder="Nom du fichier" data-image-search>
                                </label>
                                <label>Source
                                    <select data-image-source>
                                        <option value="">Toutes les images</option>
                                        <option value="import">Images importées</option>
                                        <option value="site">Images du site</option>
                                        <option value="catalogue">Images du catalogue</option>
                                    </select>
                                </label>
                                <button type="button" class="rich-text-library__import" data-image-import disabled>Importer une image</button>
                                <input type="file" accept=".jpg,.jpeg,.png,.webp,.gif" data-image-upload hidden>
                            </div>
                            <p class="rich-text-library__status" role="status" data-image-status>Chargement des images…</p>
                            <div class="rich-text-library__grid" role="group" aria-label="Images de la bibliothèque" data-image-grid></div>
                            <p class="rich-text-library__selection" role="status" data-image-selection>Choisissez une image.</p>
                        </div>`,
                        onInit: mountGallery,
                    },
                    { type: 'input', name: 'alt', label: 'Texte alternatif (facultatif)' },
                ],
            },
            buttons: [
                { type: 'cancel', text: 'Annuler' },
                { type: 'custom', name: 'insert-image', text: confirmLabel, primary: true, enabled: false },
            ],
            onClose: () => request.abort(),
            onAction: (api, { name }) => {
                if (name !== 'insert-image' || !selected) return;
                const { alt = '' } = api.getData();
                api.close();
                pickImage(selected.url, alt.trim());
            },
        });
    };

    const listStyles = [
        { text: 'Puces classiques', className: '' },
        { text: 'Puces accentuées', className: 'pf-list--accent' },
        { text: 'Tirets', className: 'pf-list--dashes' },
        { text: 'Chevrons', className: 'pf-list--chevrons' },
    ];

    const setListStyle = (editor, className) => {
        editor.undoManager.transact(() => {
            let list = editor.dom.getParent(editor.selection.getNode(), 'ul,ol');
            if (list?.nodeName !== 'UL') {
                editor.execCommand('InsertUnorderedList');
                list = editor.dom.getParent(editor.selection.getNode(), 'ul');
            }
            if (!list) return;

            for (const style of listStyles) {
                if (style.className) list.classList.remove(style.className);
            }
            editor.dom.setStyle(list, 'list-style-type', '');
            editor.dom.setAttrib(list, 'type', null);
            if (className) list.classList.add(className);
        });
        editor.nodeChanged();
        editor.save();
    };

    const configurePageViewport = (editor, textarea) => {
        const container = editor.getContainer();
        const canvas = editor.getContentAreaContainer();
        const label = document.createElement('label');
        label.className = 'rich-text-viewport';
        label.textContent = 'Affichage public';
        const select = document.createElement('select');
        select.className = 'form-select form-select-sm';
        select.add(new Option('Ordinateur (1 280 px)', '1280'));
        select.add(new Option('Tablette (768 px)', '768'));
        select.add(new Option('Mobile (390 px)', '390'));
        select.value = window.innerWidth < 600 ? '390' : window.innerWidth < 1024 ? '768' : '1280';
        label.append(select);
        container.before(label);
        container.classList.add('rich-text-public-editor');

        const root = editor.getDoc().documentElement;
        for (const [name, value] of Object.entries(JSON.parse(textarea.dataset.richTextPublicDesign || '{}'))) {
            root.style.setProperty(name, value);
        }

        const center = () => {
            canvas.scrollLeft = (canvas.scrollWidth - canvas.clientWidth) / 2;
        };
        const resize = () => {
            container.style.setProperty('--rich-text-viewport-width', `${select.value}px`);
            center();
        };

        select.addEventListener('change', resize);
        const observer = new ResizeObserver(center);
        observer.observe(canvas);
        editor.on('remove', () => {
            observer.disconnect();
            label.remove();
        });
        resize();
    };

    const initEditor = (textarea) => {
        if (textarea.dataset.richTextReady === 'true' || !window.tinymce) {
            return;
        }

        textarea.dataset.richTextReady = 'true';

        const hasLibrary = Boolean(textarea.dataset.richTextLibraryUrl);
        const publicCss = textarea.dataset.richTextPublicCss;
        const plugins = 'advlist anchor autoresize charmap code fullscreen help image insertdatetime link lists media preview quickbars searchreplace table visualblocks wordcount';
        const toolbar = 'alignleft aligncenter alignright alignjustify | outdent indent | media link table | hr charmap blockquote | code visualblocks fullscreen preview help';

        window.tinymce.init({
            target: textarea,
            skin: false,
            license_key: 'gpl',
            promotion: false,
            branding: false,
            height: 720,
            min_height: 560,
            menubar: 'file edit view insert format table tools help',
            plugins: publicCss ? plugins : plugins + ' template',
            toolbar: publicCss
                ? 'rdgimagelibrary image | bullist numlist rdgliststyles | blocks styles | undo redo | bold italic underline forecolor backcolor | rdgtemplates | ' + toolbar
                : (hasLibrary ? 'rdgimagelibrary | ' : '') + 'undo redo | blocks styles | bold italic underline forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | image media link table template | hr charmap blockquote | code visualblocks fullscreen preview help',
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
                    openImageLibrary(this, textarea, (url, alt) => callback(url, alt ? { alt } : {}), 'Choisir cette image');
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
            ...(!publicCss ? { templates } : {}),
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
            ...(publicCss ? { autoresize_overflow_padding: 0 } : {}),
            content_css: publicCss || editorContentCss,
            body_class: publicCss ? 'public-page container container--content rich-content page-editorial__body' : '',
            content_style: publicCss ? 'body { min-height: 0; }' : 'body{padding:24px;background:var(--color-bg-default);}',
            setup: (editor) => {
                if (hasLibrary) {
                    editor.ui.registry.addButton('rdgimagelibrary', {
                        text: 'Bibliothèque d’images',
                        onAction: () => {
                            const cursor = editor.selection.getBookmark(2, true);
                            openImageLibrary(editor, textarea, (src, alt) => {
                                editor.focus();
                                editor.selection.moveToBookmark(cursor);
                                editor.insertContent(editor.dom.createHTML('img', { src, alt }));
                                editor.save();
                            }, 'Insérer dans la page');
                        },
                    });
                }

                if (publicCss) {
                    editor.ui.registry.addMenuButton('rdgliststyles', {
                        text: 'Styles de liste',
                        fetch: (callback) => callback(listStyles.map(({ text, className }) => ({
                            type: 'menuitem',
                            text,
                            onAction: () => setListStyle(editor, className),
                        }))),
                    });
                    editor.ui.registry.addMenuButton('rdgtemplates', {
                        text: 'Blocs',
                        fetch: (callback) => callback(templates.map(({ title, content }) => ({
                            type: 'menuitem',
                            text: title,
                            onAction: () => editor.insertContent(content),
                        }))),
                    });
                }

                editor.on('init', () => {
                    if (publicCss) {
                        configurePageViewport(editor, textarea);
                    } else {
                        applyEditorColors(editor);
                    }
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
                if (editor?.initialized && !field.dataset.richTextPublicCss) {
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
