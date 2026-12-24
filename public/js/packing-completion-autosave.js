(function () {
    'use strict';

    function setStatus(root, message, hasError) {
        const status = root.querySelector('[data-packing-draft-status]');

        if (!status) {
            return;
        }

        status.textContent = message;
        status.classList.toggle('is-error', Boolean(hasError));
    }

    function readDraftFields(root) {
        const fields = {};

        root.querySelectorAll('[data-packing-draft-field]').forEach(function (field) {
            const key = field.dataset.packingDraftField;
            fields[key] = field.type === 'checkbox' ? field.checked : field.value;
        });

        return fields;
    }

    function initializeAutosave(root) {
        const saveUrl = root.dataset.autosaveUrl;
        const fields = root.querySelectorAll('[data-packing-draft-field]');

        if (!saveUrl || fields.length === 0) {
            return null;
        }

        let timer = null;
        let revision = 0;
        let savedRevision = 0;
        let isSaving = false;
        let saveQueued = false;
        let currentSave = Promise.resolve(true);

        async function saveDraft() {
            if (isSaving) {
                saveQueued = true;
                return currentSave;
            }

            if (savedRevision >= revision) {
                return currentSave;
            }

            isSaving = true;
            currentSave = (async function () {
                do {
                    saveQueued = false;
                    const requestRevision = revision;
                    const response = await fetch(saveUrl, {
                        method: 'PATCH',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': root.dataset.draftCsrfToken,
                        },
                        body: JSON.stringify(readDraftFields(root)),
                    });

                    if (!response.ok) {
                        throw new Error('The packing draft could not be saved.');
                    }

                    savedRevision = requestRevision;
                } while (saveQueued || savedRevision < revision);

                setStatus(root, 'Draft saved.', false);
                return true;
            })().catch(function () {
                setStatus(root, 'Draft could not be saved. Check your connection and edit a field to retry.', true);
                return false;
            }).finally(function () {
                isSaving = false;
            });

            return currentSave;
        }

        function flushDraft() {
            window.clearTimeout(timer);
            return saveDraft();
        }

        function scheduleSave() {
            revision += 1;
            setStatus(root, 'Saving draft…', false);
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                void saveDraft();
            }, 500);
        }

        fields.forEach(function (field) {
            field.addEventListener('input', scheduleSave);
            field.addEventListener('change', scheduleSave);
        });

        return flushDraft;
    }

    function draftProofList(root) {
        return root.querySelector('[data-packing-draft-proof-list]');
    }

    function renderDraftProof(root, proof) {
        const list = draftProofList(root);

        if (!list) {
            return;
        }

        const item = document.createElement('li');
        item.dataset.packingDraftProof = '';

        const details = document.createElement('span');
        const name = document.createElement('strong');
        const saved = document.createElement('small');
        name.textContent = proof.name;
        saved.textContent = 'Saved on server';
        details.append(name, saved);

        const view = document.createElement('a');
        view.className = 'staff-file-add';
        view.href = proof.show_url;
        view.target = '_blank';
        view.rel = 'noopener';
        view.textContent = 'View';

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'staff-file-delete';
        remove.dataset.packingDraftProofDelete = proof.delete_url;
        remove.textContent = 'Remove';
        remove.setAttribute('aria-label', 'Remove ' + proof.name);

        item.append(details, view, remove);
        list.append(item);
    }

    function initializeProofAutosave(root) {
        const picker = root.querySelector('[data-packing-draft-proof-picker]');
        const proofList = draftProofList(root);

        if (!picker || !proofList || !root.dataset.proofUploadUrl) {
            return;
        }

        const input = picker.querySelector('input[type="file"]');
        const addButton = picker.querySelector('.staff-file-add');
        const retryButton = root.querySelector('[data-retry-packing-proof-upload]');

        if (!input) {
            return;
        }

        let isUploading = false;

        async function uploadSelectedFiles(files, clearSelection) {
            if (isUploading || files.length === 0) {
                return;
            }

            isUploading = true;
            picker.dataset.saving = 'true';
            input.disabled = true;
            if (addButton) {
                addButton.disabled = true;
            }
            if (retryButton) {
                retryButton.disabled = true;
            }
            root.querySelectorAll('[data-packing-draft-completion-submit]').forEach(function (button) {
                button.disabled = true;
            });
            setStatus(root, 'Saving packing photos…', false);

            const body = new FormData();
            files.forEach(function (file) {
                body.append('packing_proofs[]', file);
            });

            try {
                const response = await fetch(root.dataset.proofUploadUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': root.dataset.draftCsrfToken,
                    },
                    body: body,
                });
                const payload = await response.json().catch(function () {
                    return {};
                });

                if (!response.ok) {
                    throw new Error(payload.message || 'The packing photos could not be saved.');
                }

                (payload.proofs || []).forEach(function (proof) {
                    renderDraftProof(root, proof);
                });
                clearSelection();
                if (retryButton) {
                    retryButton.hidden = true;
                }
                setStatus(root, 'Packing photos saved.', false);
            } catch (error) {
                if (retryButton) {
                    retryButton.hidden = false;
                }
                setStatus(root, error.message || 'Packing photos could not be saved. Please retry.', true);
            } finally {
                isUploading = false;
                delete picker.dataset.saving;
                input.disabled = false;
                if (addButton) {
                    addButton.disabled = false;
                }
                if (retryButton) {
                    retryButton.disabled = false;
                }
                root.querySelectorAll('[data-packing-draft-completion-submit]').forEach(function (button) {
                    button.disabled = false;
                });
            }
        }

        picker.addEventListener('packing-draft-files-selected', function (event) {
            void uploadSelectedFiles(event.detail.files, event.detail.clearSelection);
        });

        if (retryButton) {
            retryButton.addEventListener('click', function () {
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }

        root.addEventListener('click', async function (event) {
            const removeButton = event.target.closest('[data-packing-draft-proof-delete]');

            if (!removeButton || !root.contains(removeButton)) {
                return;
            }

            removeButton.disabled = true;
            try {
                const response = await fetch(removeButton.dataset.packingDraftProofDelete, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': root.dataset.draftCsrfToken,
                    },
                });

                if (!response.ok) {
                    throw new Error('The saved packing photo could not be removed.');
                }

                removeButton.closest('[data-packing-draft-proof]')?.remove();
                setStatus(root, 'Saved photo removed.', false);
            } catch (error) {
                removeButton.disabled = false;
                setStatus(root, error.message || 'The saved packing photo could not be removed.', true);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const flushers = new Map();

        document.querySelectorAll('[data-packing-draft-autosave]').forEach(function (root) {
            const flush = initializeAutosave(root);
            if (flush) {
                flushers.set(root, flush);
            }
            initializeProofAutosave(root);
        });

        document.querySelectorAll('[data-flush-packing-draft]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                const root = document.querySelector('.staff-progress-update-form[data-packing-draft-autosave]');
                const flush = root ? flushers.get(root) : null;

                if (!flush || form.dataset.draftFlushed === 'true') {
                    return;
                }

                event.preventDefault();
                void flush().then(function (saved) {
                    if (!saved) {
                        return;
                    }

                    form.dataset.draftFlushed = 'true';
                    HTMLFormElement.prototype.submit.call(form);
                });
            });
        });
    });
})();
