(() => {
    const editorElement = document.querySelector('[data-quill-editor]');
    if (!editorElement || typeof window.Quill !== 'function') return;

    const form = editorElement.closest('form');
    const toolbar = form?.querySelector('[data-quill-toolbar]');
    const hiddenValue = form?.querySelector('[data-quill-value]');
    const imagePicker = form?.querySelector('[data-quill-image-picker]');
    const csrf = form?.querySelector('[name="csrf_token"]')?.value || '';
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!form || !toolbar || !hiddenValue || !imagePicker) return;

    let pendingRange = null;
    let uploading = false;
    let quill;

    const getEditorHtml = () => {
        const html = quill.getSemanticHTML();
        const semantic = document.createElement('div');
        semantic.innerHTML = html;

        // Keep the accessible alt text alongside Quill's semantic HTML export.
        const liveImages = quill.root.querySelectorAll('img');
        semantic.querySelectorAll('img').forEach((image, index) => {
            const liveImage = liveImages[index];
            const alt = liveImage?.getAttribute('alt');
            if (alt) image.setAttribute('alt', alt);
            ['width', 'height'].forEach(attribute => {
                const value = liveImage?.getAttribute(attribute);
                if (value && /^[1-9][0-9]{0,3}$/.test(value)) {
                    image.setAttribute(attribute, value);
                }
            });
        });
        return semantic.innerHTML;
    };

    const syncValue = () => {
        hiddenValue.value = getEditorHtml();
    };

    const openImagePicker = function () {
        const current = this.quill.getSelection(true);
        pendingRange = current
            ? { index: current.index, length: current.length }
            : { index: Math.max(0, this.quill.getLength() - 1), length: 0 };
        imagePicker.click();
    };

    const uploadImage = async file => {
        if (!allowedTypes.includes(file.type)) {
            throw new Error('Pilih gambar JPG, PNG, atau WebP.');
        }
        if (file.size < 8 || file.size > 5 * 1024 * 1024) {
            throw new Error('Ukuran gambar harus kurang dari 5 MB.');
        }

        const payload = new FormData();
        payload.append('action', 'unggah_gambar');
        payload.append('csrf_token', csrf);
        payload.append('gambar', file);
        const uploadUrl = new URL(form.getAttribute('action') || window.location.href, window.location.href);
        uploadUrl.searchParams.set('ajax', 'gambar');
        const response = await fetch(uploadUrl, {
            method: 'POST',
            body: payload,
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        });
        const contentType = response.headers.get('content-type') || '';
        if (!contentType.toLowerCase().includes('application/json')) {
            throw new Error(response.status === 413
                ? 'Server menolak gambar karena ukurannya melewati batas unggah.'
                : `Server mengembalikan halaman HTML (HTTP ${response.status}), bukan jawaban unggah. Muat ulang halaman; jika masih terjadi, periksa sesi login dan batas unggah PHP.`);
        }
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error('Jawaban server untuk unggah gambar tidak valid. Coba muat ulang halaman.');
        }
        if (!response.ok || !result.ok || typeof result.url !== 'string') {
            throw new Error(result.message || 'Gambar belum dapat diunggah.');
        }
        return result.url;
    };

    const insertUploadedImages = async (range, files, editor = quill) => {
        const validFiles = Array.from(files).filter(file => allowedTypes.includes(file.type));
        if (!validFiles.length) {
            window.alert('Pilih gambar JPG, PNG, atau WebP.');
            return;
        }
        const tooLarge = validFiles.find(file => file.size < 8 || file.size > 5 * 1024 * 1024);
        if (tooLarge) {
            window.alert('Ukuran setiap gambar harus kurang dari 5 MB.');
            return;
        }

        uploading = true;
        editor.enable(false);
        const uploadedImages = [];
        let uploadError = null;
        try {
            for (const file of validFiles) {
                const url = await uploadImage(file);
                const alt = file.name.replace(/\.[^.]+$/, '').trim().slice(0, 255);
                uploadedImages.push({ url, alt });
            }
        } catch (error) {
            uploadError = error;
        } finally {
            editor.enable(true);
            uploading = false;
        }

        if (uploadedImages.length) {
            let insertAt = Math.min(range.index, Math.max(0, editor.getLength() - 1));
            if (range.length > 0) editor.deleteText(insertAt, range.length, 'user');
            for (const image of uploadedImages) {
                editor.insertEmbed(insertAt, 'image', image.url, 'user');
                if (image.alt) editor.formatText(insertAt, 1, 'alt', image.alt, 'user');
                insertAt += 1;
            }
            editor.setSelection(insertAt, 0, 'silent');
            editor.focus();
            syncValue();
        }
        if (uploadError) {
            window.alert(uploadError instanceof Error ? uploadError.message : 'Gambar belum dapat diunggah.');
        }
    };

    quill = new window.Quill(editorElement, {
        theme: 'snow',
        formats: ['bold', 'italic', 'underline', 'list', 'link', 'image'],
        modules: {
            toolbar: {
                container: toolbar,
                handlers: { image: openImagePicker }
            },
            resize: {
                modules: ['Resize', 'DisplaySize'],
                parchment: {
                    image: {
                        attribute: ['width'],
                        limit: { minWidth: 120 }
                    }
                }
            },
            uploader: {
                mimetypes: allowedTypes,
                handler(range, files) {
                    void insertUploadedImages(range, files, this.quill);
                }
            }
        }
    });

    quill.on('text-change', syncValue);
    imagePicker.addEventListener('change', () => {
        const file = imagePicker.files?.[0];
        if (file && pendingRange) {
            void insertUploadedImages(pendingRange, [file]);
        }
        imagePicker.value = '';
    });

    form.addEventListener('submit', event => {
        if (uploading) {
            event.preventDefault();
            window.alert('Tunggu sampai unggahan gambar selesai.');
            return;
        }
        syncValue();
        if (hiddenValue.value.length > 30000) {
            event.preventDefault();
            window.alert('Detail terlalu panjang. Batasnya 30.000 karakter HTML.');
            quill.focus();
            return;
        }
        if (!quill.getText().trim() && !quill.root.querySelector('img')) {
            event.preventDefault();
            window.alert('Detail wajib diisi.');
            quill.focus();
        }
    });

    syncValue();
})();
