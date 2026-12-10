import './bootstrap';
import './components/icon-picker';

const cmsUploadError = (files, batch = true) => {
    const list=Array.from(files),max=Number(document.querySelector('meta[name="cms-upload-max-bytes"]')?.content||25165824),total=Number(document.querySelector('meta[name="cms-upload-batch-bytes"]')?.content||251658240);
    if(list.some(file=>file.size>max))return 'Cada ficheiro pode ter até '+Math.round(max/1048576)+' MB.';
    if(batch&&list.reduce((sum,file)=>sum+file.size,0)>total)return 'O envio excede '+Math.round(total/1048576)+' MB. Divida os ficheiros por vários envios.';
    return null;
};
document.addEventListener('submit',event=>{
    const files=[...event.target.querySelectorAll('input[type="file"]')].flatMap(input=>Array.from(input.files??[]));
    const error=cmsUploadError(files);if(!error)return;
    event.preventDefault();let status=event.target.querySelector('[data-upload-validation]');if(!status){status=document.createElement('p');status.dataset.uploadValidation='';status.className='alert alert-danger';status.setAttribute('role','alert');event.target.prepend(status);}status.textContent=error;status.scrollIntoView({block:'center'});
},true);

const mobileMenu = document.querySelector('[data-admin-mobile-menu]');
const adminNavigation = document.querySelector('#cms-admin-navigation');
if (mobileMenu && adminNavigation) {
    const closeMobile = () => {
        mobileMenu.setAttribute('aria-expanded', 'false');
        adminNavigation.removeAttribute('data-mobile-open');
    };
    if (window.matchMedia('(max-width: 767.98px)').matches) {
        adminNavigation.querySelectorAll('.collapse.show').forEach(panel => panel.classList.remove('show'));
        adminNavigation.querySelectorAll('[data-bs-toggle="collapse"]').forEach(button => button.setAttribute('aria-expanded', 'false'));
    }
    mobileMenu.addEventListener('click', () => {
        const open = mobileMenu.getAttribute('aria-expanded') !== 'true';
        mobileMenu.setAttribute('aria-expanded', String(open));
        adminNavigation.toggleAttribute('data-mobile-open', open);
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') { closeMobile(); } });
}

document.querySelectorAll('[data-cms-help-widget]').forEach((widget) => {
    const toggle = widget.querySelector('[data-cms-help-toggle]');
    const panel = widget.querySelector('[data-cms-help-panel]');
    const close = widget.querySelector('[data-cms-help-close]');

    if (! toggle || ! panel) {
        return;
    }

    const positionPanel = () => {
        const anchor = toggle.getBoundingClientRect();
        const height = Math.min(panel.scrollHeight + 2, window.innerHeight - 32);
        const below = anchor.bottom + 8;
        const top = below + height <= window.innerHeight - 16 ? below : Math.max(16, anchor.top - height - 8);
        panel.style.setProperty('--cms-help-top', `${top}px`);
    };
    const setOpen = (isOpen) => {
        panel.hidden = ! isOpen;
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (isOpen) positionPanel();
    };

    toggle.addEventListener('click', () => {
        setOpen(panel.hidden);
    });

    close?.addEventListener('click', () => {
        setOpen(false);
        toggle.focus();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            setOpen(false);
            toggle.focus();
        }
    });

    document.addEventListener('click', (event) => {
        if (! widget.contains(event.target)) {
            setOpen(false);
        }
    });
    document.addEventListener('focusin', (event) => {
        if (!widget.contains(event.target)) setOpen(false);
    });
    window.addEventListener('resize', () => { if (!panel.hidden) positionPanel(); });
});

document.querySelectorAll('[data-cms-media-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
        const url = button.dataset.cmsMediaCopy;

        if (! url) {
            return;
        }

        try {
            await navigator.clipboard.writeText(url);
        } catch (error) {
            return;
        }

        const originalText = button.textContent;
        if (originalText?.trim()) {
            button.textContent = 'Copiado';
            window.setTimeout(() => {
                button.textContent = originalText;
            }, 1600);
        }
    });
});

document.querySelectorAll('[data-cms-media-preview-modal]').forEach((modal) => {
    const image = modal.querySelector('[data-cms-media-preview-modal-image]');
    const title = modal.querySelector('[data-cms-media-preview-modal-title]');
    const close = modal.querySelector('[data-cms-media-preview-close]');
    let previouslyFocused = null;

    if (! image || ! title || ! close) {
        return;
    }

    const closeModal = () => {
        modal.hidden = true;
        image.removeAttribute('src');
        image.alt = '';
        previouslyFocused?.focus();
    };

    document.querySelectorAll('[data-cms-media-preview-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const url = button.dataset.cmsMediaPreviewUrl;
            const imageTitle = button.dataset.cmsMediaPreviewTitle || 'Imagem';

            if (! url) {
                return;
            }

            previouslyFocused = button;
            image.src = url;
            image.alt = imageTitle;
            title.textContent = imageTitle;
            modal.hidden = false;
            close.focus();
        });
    });

    close.addEventListener('click', closeModal);
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && ! modal.hidden) {
            closeModal();
        }
    });
});

document.querySelectorAll('[data-copy-target]').forEach((button) => {
    button.addEventListener('click', async () => {
        const target = document.querySelector(button.dataset.copyTarget);
        const value = target?.textContent?.trim();

        if (! value) {
            return;
        }

        try {
            await navigator.clipboard.writeText(value);
        } catch (error) {
            return;
        }

        const originalText = button.textContent;
        button.textContent = 'Copiado';
        window.setTimeout(() => {
            button.textContent = originalText;
        }, 1600);
    });
});

document.querySelectorAll('[data-cms-permissions-panel]').forEach((panel) => {
    const setChecked = (container, checked) => {
        container.querySelectorAll('input[type="checkbox"]').forEach((input) => {
            input.checked = checked;
        });
    };

    panel.querySelector('[data-cms-permissions-select-all]')?.addEventListener('click', () => {
        setChecked(panel, true);
    });

    panel.querySelector('[data-cms-permissions-clear]')?.addEventListener('click', () => {
        setChecked(panel, false);
    });

    panel.querySelectorAll('[data-cms-permission-group]').forEach((group) => {
        group.querySelector('[data-cms-permission-group-select]')?.addEventListener('click', () => {
            setChecked(group, true);
        });

        group.querySelector('[data-cms-permission-group-clear]')?.addEventListener('click', () => {
            setChecked(group, false);
        });
    });
});

document.querySelectorAll('[data-cms-direct-permissions-toggle]').forEach((toggle) => {
    const form = toggle.closest('form');
    const panel = form?.querySelector('[data-cms-direct-permissions-panel]');

    if (! panel) {
        return;
    }

    const roleInputs = form.querySelectorAll('[data-cms-role-permissions]');
    const permissionInputs = panel.querySelectorAll('input[type="checkbox"][name="permissions[]"]');
    const selectedRolePermissionIds = () => {
        const selectedRole = form.querySelector('[data-cms-role-permissions]:checked');

        if (! selectedRole?.dataset.permissionIds) {
            return [];
        }

        try {
            return JSON.parse(selectedRole.dataset.permissionIds).map((id) => String(id));
        } catch (error) {
            return [];
        }
    };
    const applySelectedRolePermissions = () => {
        const rolePermissionIds = selectedRolePermissionIds();

        permissionInputs.forEach((input) => {
            input.checked = rolePermissionIds.includes(input.value);
        });
    };
    const setVisible = (syncFromRole = false) => {
        panel.hidden = ! toggle.checked;

        if (toggle.checked && syncFromRole) {
            applySelectedRolePermissions();
        }
    };

    toggle.addEventListener('change', () => setVisible(true));
    roleInputs.forEach((input) => {
        input.addEventListener('change', () => {
            if (toggle.checked) {
                applySelectedRolePermissions();
            }
        });
    });
    setVisible(false);
});

document.querySelectorAll('[data-cms-media-upload-url]').forEach((dropzone) => {
    const input = dropzone.querySelector('[data-cms-media-file-input]');
    const selectButton = dropzone.querySelector('[data-cms-media-select-files]');
    const openButtons = document.querySelectorAll('[data-cms-media-open-upload]');
    const results = dropzone.querySelector('[data-cms-media-upload-results]');
    const uploadUrl = dropzone.dataset.cmsMediaUploadUrl;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    if (! input || ! selectButton || ! results || ! uploadUrl || ! csrfToken) {
        return;
    }

    const renderResult = (message, variant = 'info') => {
        const item = document.createElement('div');
        item.className = `cms-media-upload-result text-${variant === 'error' ? 'danger' : 'secondary'}`;
        item.textContent = message;
        results.prepend(item);
    };

    const uploadFiles = async (files) => {
        if (! files.length) {
            return;
        }

        const limitError=cmsUploadError(files);if(limitError){renderResult(limitError,'error');input.value='';return;}
        const formData = new FormData();
        Array.from(files).forEach((file) => formData.append('files[]', file));

        dropzone.classList.remove('is-dragging');
        renderResult(`A carregar ${files.length} ficheiro(s)...`);

        try {
            const response = await fetch(uploadUrl, {
                body: formData,
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                method: 'POST',
            });

            if (! response.ok) {
                const payload = await response.json().catch(() => ({}));
                const firstError = Object.values(payload.errors ?? {})?.[0]?.[0];
                throw new Error(firstError || payload.message || 'Não foi possível carregar os ficheiros.');
            }

            const payload = await response.json();
            const count = payload.items?.length ?? files.length;
            renderResult(`${count} ficheiro(s) carregado(s). A atualizar a biblioteca...`, 'success');
            window.setTimeout(() => window.location.reload(), 700);
        } catch (error) {
            renderResult(error.message || 'Não foi possível carregar os ficheiros.', 'error');
        } finally {
            input.value = '';
        }
    };

    selectButton.addEventListener('click', () => input.click());
    openButtons.forEach((button) => {
        button.addEventListener('click', () => input.click());
    });

    input.addEventListener('change', () => uploadFiles(input.files));

    ['dragenter', 'dragover'].forEach((eventName) => {
        dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.add('is-dragging');
        });
    });

    ['dragleave', 'drop'].forEach((eventName) => {
        dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.remove('is-dragging');
        });
    });

    dropzone.addEventListener('drop', (event) => {
        uploadFiles(event.dataTransfer?.files ?? []);
    });
});

document.querySelectorAll('[data-cms-footer-preview]').forEach((preview) => {
    const enabled = document.querySelector('#footer_enabled');
    const title = document.querySelector('#site_title');
    const copyrightText = document.querySelector('#footer_copyright_text');
    const showCredit = document.querySelector('#footer_show_pcteckserv_credit');
    const creditText = document.querySelector('#footer_credit_text');
    const creditUrl = document.querySelector('#footer_pcteckserv_url');
    const logoMediaId = document.querySelector('#footer_pcteckserv_logo_media_id');
    const logoPath = document.querySelector('#footer_pcteckserv_logo_path');
    const logoScale = document.querySelector('#footer_pcteckserv_logo_scale');
    const logoScaleOutput = document.querySelector('[data-cms-footer-logo-scale-output]');
    const backgroundColor = document.querySelector('#footer_background_color');
    const textColor = document.querySelector('#footer_text_color');
    const secondaryTextColor = document.querySelector('#footer_secondary_text_color');
    const paddingY = document.querySelector('#footer_padding_y');
    const paddingX = document.querySelector('#footer_padding_x');
    const maxWidth = document.querySelector('#footer_max_width');
    const copyright = preview.querySelector('.cms-public-footer__copyright');
    const credit = preview.querySelector('[data-cms-footer-preview-credit]');
    const creditTextPreview = preview.querySelector('[data-cms-footer-preview-credit-text]');
    const brand = preview.querySelector('[data-cms-footer-preview-brand]');
    const year = new Date().getFullYear();
    let selectedLogoUrl = preview.querySelector('.cms-public-footer__logo')?.getAttribute('src') || '';
    const cssSizePattern = /^(?:0|\d+(?:\.\d+)?(?:px|%|rem|em|vh|vw|vmin|vmax|ch|ex|cm|mm|in|pt|pc)|(?:auto|min-content|max-content|fit-content)|(?:calc|clamp|min|max)\([A-Za-z0-9\s+\-*\/().,%]+\))$/;

    const cssSize = (input, fallback) => {
        const value = input?.value?.trim() || '';

        return cssSizePattern.test(value) ? value : fallback;
    };

    const fallbackLogoUrl = () => {
        const path = logoPath?.value?.trim().replace(/^\/+/, '');

        if (! path) {
            return '';
        }

        return path.startsWith('vendor/') ? `/${path}` : `/storage/${path}`;
    };

    const proportionalLogoSize = (basePixels) => {
        const scale = Math.min(250, Math.max(25, Number.parseInt(logoScale?.value || '100', 10) || 100));

        return `${Math.round(basePixels * scale) / 100}px`;
    };

    const renderLogo = (imageUrl = '') => {
        if (! brand) {
            return;
        }

        brand.replaceChildren();

        if (imageUrl) {
            const image = document.createElement('img');
            image.className = 'cms-public-footer__logo';
            image.src = imageUrl;
            image.alt = 'PCTECKSERV';
            brand.append(image);
            return;
        }

        const fallback = document.createElement('span');
        fallback.className = 'cms-public-footer__fallback';
        fallback.textContent = 'PCTECKSERV';
        brand.append(fallback);
    };

    const updatePreview = () => {
        preview.hidden = enabled ? ! enabled.checked : false;
        preview.style.setProperty('--cms-footer-background', backgroundColor?.value || '#0c0c0c');
        preview.style.setProperty('--cms-footer-text', textColor?.value || '#ffffff');
        preview.style.setProperty('--cms-footer-secondary-text', secondaryTextColor?.value || '#ffffff');
        preview.style.setProperty('--cms-footer-padding-y', cssSize(paddingY, '28px'));
        preview.style.setProperty('--cms-footer-padding-x', cssSize(paddingX, '24px'));
        preview.style.setProperty('--cms-footer-max-width', cssSize(maxWidth, '1320px'));
        preview.style.setProperty('--cms-footer-logo-height', proportionalLogoSize(18));
        preview.style.setProperty('--cms-footer-logo-max-width', proportionalLogoSize(140));

        if (logoScaleOutput) {
            logoScaleOutput.value = `${logoScale?.value || 100}%`;
            logoScaleOutput.textContent = `${logoScale?.value || 100}%`;
        }

        if (credit) {
            credit.hidden = showCredit ? ! showCredit.checked : false;
            credit.href = creditUrl?.value || 'https://pcteckserv.com';
        }

        if (creditTextPreview) {
            creditTextPreview.textContent = creditText?.value || 'Desenvolvido por';
        }

        if (copyright) {
            copyright.textContent = `© ${year}. ${title?.value || 'CMS PCTECK'} - ${copyrightText?.value || 'Todos os direitos reservados'}`;
        }

        if (! logoMediaId?.value) {
            renderLogo(fallbackLogoUrl());
        }
    };

    document.addEventListener('cms:media-picker-selected', (event) => {
        if (event.detail?.inputName !== 'footer_pcteckserv_logo_media_id') {
            return;
        }

        selectedLogoUrl = event.detail?.item?.original_url || event.detail?.item?.url || '';
        renderLogo(selectedLogoUrl);
    });

    [enabled, title, copyrightText, showCredit, creditText, creditUrl, logoPath, logoScale, backgroundColor, textColor, secondaryTextColor, paddingY, paddingX, maxWidth].forEach((input) => {
        input?.addEventListener('input', updatePreview);
        input?.addEventListener('change', updatePreview);
    });

    updatePreview();
});

{
    const modal = document.querySelector('[data-cms-media-picker-modal]');
    const pickers = document.querySelectorAll('[data-cms-media-picker]');
    const close = modal?.querySelector('[data-cms-media-picker-close]');
    const search = modal?.querySelector('[data-cms-media-picker-search]');
    const file = modal?.querySelector('[data-cms-media-picker-file]');
    const grid = modal?.querySelector('[data-cms-media-picker-grid]');
    const status = modal?.querySelector('[data-cms-media-picker-status]');
    const dialog = modal?.querySelector('.cms-media-picker__dialog');
    const dropOverlay = modal?.querySelector('[data-cms-media-picker-drop-overlay]');
    const multipleActions = modal?.querySelector('[data-cms-media-picker-actions]');
    const confirmMultiple = modal?.querySelector('[data-cms-media-picker-confirm]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    let activePicker = null;
    let selectedItems = new Map();

    if (modal && pickers.length && close && search && file && grid && status && dialog && dropOverlay && multipleActions && confirmMultiple) {
        let dragDepth = 0;

        const setStatus = (message, isError = false) => {
            status.textContent = message;
            status.classList.toggle('text-danger', isError);
            status.classList.toggle('text-secondary', ! isError);
        };

        const renderItems = (items) => {
            grid.replaceChildren();

            if (! items.length) {
                setStatus('Não foram encontradas imagens.');
                return;
            }

            setStatus('');

            items.forEach((item) => {
                const button = document.createElement('button');
                const image = document.createElement('img');
                const label = document.createElement('span');

                button.className = 'cms-media-picker__item';
                button.type = 'button';
                button.setAttribute('aria-pressed', 'false');
                image.src = item.thumbnail_url || item.url;
                image.alt = item.alt_text || item.name || 'Imagem';
                label.textContent = item.name || `Media #${item.id}`;

                button.append(image, label);
                button.addEventListener('click', () => {
                    if (activePicker?.dataset.cmsMediaPickerMultiple === 'true') {
                        const key = String(item.id);
                        if (selectedItems.has(key)) {
                            selectedItems.delete(key);
                        } else {
                            if (selectedItems.size >= 20) {
                                setStatus('Pode selecionar até 20 imagens de cada vez.', true);
                                return;
                            }
                            selectedItems.set(key, item);
                        }

                        button.classList.toggle('is-selected', selectedItems.has(key));
                        button.setAttribute('aria-pressed', selectedItems.has(key) ? 'true' : 'false');
                        confirmMultiple.disabled = selectedItems.size === 0;
                        confirmMultiple.textContent = selectedItems.size
                            ? `Adicionar ${selectedItems.size} ${selectedItems.size === 1 ? 'imagem' : 'imagens'}`
                            : 'Adicionar imagens';
                        setStatus(`${selectedItems.size} ${selectedItems.size === 1 ? 'imagem selecionada' : 'imagens selecionadas'}.`);
                        return;
                    }

                    const input = activePicker?.querySelector('[data-cms-media-picker-input]');
                    const display = activePicker?.querySelector('[data-cms-media-picker-display]');
                    const selected = activePicker?.querySelector('[data-cms-media-picker-selected]');
                    const clear = activePicker?.querySelector('[data-cms-media-picker-clear]');

                    if (! input || ! display || ! selected) {
                        return;
                    }

                    input.value = item.id;
                    display.value = label.textContent;
                    selected.textContent = `Selecionado: ${label.textContent}`;
                    const targetUrl = activePicker?.dataset.cmsMediaPickerTargetUrl;
                    const targetUrlInput = targetUrl ? document.querySelector(targetUrl) : null;
                    if (targetUrlInput) {
                        targetUrlInput.value = item.url || item.original_url || '';
                    }
                    if (clear) {
                        clear.disabled = false;
                    }
                    activePicker.dispatchEvent(new CustomEvent('cms:media-picker-selected', {
                        bubbles: true,
                        detail: {
                            inputName: input.name,
                            item,
                        },
                    }));
                    modal.hidden = true;
                });

                if (selectedItems.has(String(item.id))) {
                    button.classList.add('is-selected');
                    button.setAttribute('aria-pressed', 'true');
                }

                grid.append(button);
            });
        };

        const loadItems = async () => {
            if (! activePicker?.dataset.libraryUrl) {
                return;
            }

            const url = new URL(activePicker.dataset.libraryUrl, window.location.origin);
            url.searchParams.set('q', search.value || '');

            setStatus('A carregar biblioteca...');

            try {
                const response = await fetch(url, { headers: { 'Accept': 'application/json' } });

                if (! response.ok) {
                    throw new Error('Não foi possível carregar a biblioteca.');
                }

                const payload = await response.json();
                renderItems(payload.items || []);
            } catch (error) {
                setStatus(error.message || 'Não foi possível carregar a biblioteca.', true);
            }
        };

        const uploadFiles = async (files) => {
            const selectedFiles = Array.from(files || []);

            if (! activePicker?.dataset.uploadUrl || selectedFiles.length === 0) {
                return;
            }
            const limitError = cmsUploadError(selectedFiles, false);
            if (limitError) {
                setStatus(limitError, true);
                file.value = '';
                return;
            }

            if (selectedFiles.length > 20) {
                setStatus('Selecione até 20 imagens de cada vez.', true);
                file.value = '';
                return;
            }

            if (! csrfToken) {
                setStatus('Não foi possível validar a sessão. Atualize a página e tente novamente.', true);
                return;
            }

            const uploadedItems = [];
            const failures = [];

            for (const [index, selectedFile] of selectedFiles.entries()) {
                const formData = new FormData();
                formData.append('files[]', selectedFile);
                setStatus(`A carregar imagem ${index + 1} de ${selectedFiles.length}...`);

                try {
                    const response = await fetch(activePicker.dataset.uploadUrl, {
                        body: formData,
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        method: 'POST',
                    });

                    if (! response.ok) {
                        const payload = await response.json().catch(() => ({}));
                        const messages = Object.values(payload.errors ?? {}).flatMap((value) => Array.isArray(value) ? value : [value]);
                        const message = response.status === 413
                            ? 'O ficheiro excede o limite de envio do servidor.'
                            : messages[0] || payload.message || 'Não foi possível carregar este ficheiro.';
                        failures.push(`${selectedFile.name}: ${message}`);
                        continue;
                    }

                    const payload = await response.json();
                    uploadedItems.push(...(payload.items || []));
                } catch (error) {
                    failures.push(`${selectedFile.name}: ${error.message || 'Não foi possível carregar este ficheiro.'}`);
                }
            }

            file.value = '';
            renderItems(uploadedItems);

            if (failures.length) {
                const uploadedMessage = uploadedItems.length
                    ? `${uploadedItems.length} ${uploadedItems.length === 1 ? 'imagem carregada' : 'imagens carregadas'}. `
                    : '';
                setStatus(`${uploadedMessage}${failures.join(' ')}`, true);
                return;
            }

            const uploadedLabel = uploadedItems.length === 1 ? 'imagem carregada' : 'imagens carregadas';
            setStatus(`${uploadedItems.length} ${uploadedLabel}. Selecione a imagem que pretende associar.`, false);
        };

        pickers.forEach((picker) => {
            picker.querySelector('[data-cms-media-picker-open]')?.addEventListener('click', () => {
                activePicker = picker;
                const isMultiple = picker.dataset.cmsMediaPickerMultiple === 'true';
                selectedItems = new Map();
                multipleActions.hidden = ! isMultiple;
                confirmMultiple.disabled = true;
                confirmMultiple.textContent = 'Adicionar imagens';

                if (isMultiple) {
                    const existingItems = JSON.parse(picker.dataset.cmsMediaPickerSelectedItems || '[]');
                    selectedItems = new Map(existingItems.map((item) => [String(item.id), item]));
                }

                search.value = '';
                modal.hidden = false;
                loadItems();
                search.focus();
            });

            picker.querySelector('[data-cms-media-picker-clear]')?.addEventListener('click', () => {
                const input = picker.querySelector('[data-cms-media-picker-input]');
                const display = picker.querySelector('[data-cms-media-picker-display]');
                const selected = picker.querySelector('[data-cms-media-picker-selected]');
                const clear = picker.querySelector('[data-cms-media-picker-clear]');
                const targetUrl = picker.dataset.cmsMediaPickerTargetUrl;
                const targetUrlInput = targetUrl ? document.querySelector(targetUrl) : null;

                if (! display || ! selected || ! clear) {
                    return;
                }

                if (picker.dataset.cmsMediaPickerMultiple === 'true') {
                    picker.querySelector('[data-cms-media-picker-values]')?.replaceChildren();
                    picker.dataset.cmsMediaPickerSelectedItems = '[]';
                } else if (input) {
                    input.value = '';
                }
                display.value = '';
                selected.textContent = picker.dataset.emptyHelp || selected.textContent;
                clear.disabled = true;
                if (targetUrlInput) {
                    targetUrlInput.value = '';
                }

                picker.dispatchEvent(new CustomEvent('cms:media-picker-cleared', {
                    bubbles: true,
                    detail: {
                        inputName: picker.dataset.cmsMediaPickerName || input?.name,
                    },
                }));
            });
        });

        confirmMultiple.addEventListener('click', () => {
            if (activePicker?.dataset.cmsMediaPickerMultiple !== 'true' || selectedItems.size === 0) {
                return;
            }

            const values = activePicker.querySelector('[data-cms-media-picker-values]');
            const display = activePicker.querySelector('[data-cms-media-picker-display]');
            const selected = activePicker.querySelector('[data-cms-media-picker-selected]');
            const clear = activePicker.querySelector('[data-cms-media-picker-clear]');
            const items = Array.from(selectedItems.values());

            if (! values || ! display || ! selected) {
                return;
            }

            values.replaceChildren();
            items.forEach((item) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `${activePicker.dataset.cmsMediaPickerName}[]`;
                input.value = item.id;
                input.dataset.cmsMediaPickerInput = '';
                values.append(input);
            });

            activePicker.dataset.cmsMediaPickerSelectedItems = JSON.stringify(items);
            display.value = `${items.length} ${items.length === 1 ? 'imagem selecionada' : 'imagens selecionadas'}`;
            selected.textContent = items.map((item) => item.name || `Media #${item.id}`).join(', ');
            if (clear) {
                clear.disabled = false;
            }
            activePicker.dispatchEvent(new CustomEvent('cms:media-picker-multiple-selected', {
                bubbles: true,
                detail: { inputName: activePicker.dataset.cmsMediaPickerName, items },
            }));
            modal.hidden = true;
        });

        close.addEventListener('click', () => {
            modal.hidden = true;
        });

        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                modal.hidden = true;
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                modal.hidden = true;
            }
        });

        search.addEventListener('input', () => {
            window.clearTimeout(search.dataset.cmsMediaPickerTimeout);
            search.dataset.cmsMediaPickerTimeout = window.setTimeout(loadItems, 250);
        });

        file.addEventListener('change', () => uploadFiles(file.files));

        const containsFiles = (event) => Array.from(event.dataTransfer?.types || []).includes('Files');

        modal.addEventListener('dragenter', (event) => {
            if (! containsFiles(event)) {
                return;
            }

            event.preventDefault();
            dragDepth += 1;
            dropOverlay.hidden = false;
        });

        modal.addEventListener('dragover', (event) => {
            if (! containsFiles(event)) {
                return;
            }

            event.preventDefault();
            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'copy';
            }
            dropOverlay.hidden = false;
        });

        modal.addEventListener('dragleave', (event) => {
            if (! containsFiles(event)) {
                return;
            }

            dragDepth = Math.max(0, dragDepth - 1);
            if (dragDepth === 0) {
                dropOverlay.hidden = true;
            }
        });

        modal.addEventListener('drop', (event) => {
            if (! containsFiles(event)) {
                return;
            }

            event.preventDefault();
            dragDepth = 0;
            dropOverlay.hidden = true;
            uploadFiles(event.dataTransfer?.files);
        });
    }
}
