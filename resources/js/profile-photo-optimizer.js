const MAX_SOURCE_BYTES = 5 * 1024 * 1024;
const MAX_UPLOAD_BYTES = 1800 * 1024;
const MAX_DIMENSION = 1280;

function imageFromFile(file) {
    if (typeof createImageBitmap === 'function') {
        return createImageBitmap(file);
    }

    return new Promise((resolve, reject) => {
        const image = new Image();
        const url = URL.createObjectURL(file);
        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve(image);
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Could not read the image.'));
        };
        image.src = url;
    });
}

function canvasBlob(canvas, quality) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => {
            if (blob) resolve(blob);
            else reject(new Error('Could not optimize the image.'));
        }, 'image/webp', quality);
    });
}

async function optimizeProfilePhoto(file) {
    if (file.size <= MAX_UPLOAD_BYTES) return file;
    if (file.size > MAX_SOURCE_BYTES) {
        throw new Error('Choose a profile image smaller than 5 MB.');
    }

    const image = await imageFromFile(file);
    const sourceWidth = image.width;
    const sourceHeight = image.height;
    let scale = Math.min(1, MAX_DIMENSION / Math.max(sourceWidth, sourceHeight));
    let blob = null;

    try {
        for (let attempt = 0; attempt < 8; attempt += 1) {
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(sourceWidth * scale));
            canvas.height = Math.max(1, Math.round(sourceHeight * scale));
            const context = canvas.getContext('2d');
            if (!context) throw new Error('Image optimization is unavailable in this browser.');
            context.drawImage(image, 0, 0, canvas.width, canvas.height);

            for (const quality of [0.84, 0.72, 0.60, 0.50]) {
                blob = await canvasBlob(canvas, quality);
                if (blob.size <= MAX_UPLOAD_BYTES) break;
            }
            if (blob?.size <= MAX_UPLOAD_BYTES) break;
            scale *= 0.8;
        }
    } finally {
        if (typeof image.close === 'function') image.close();
    }

    if (!blob || blob.size > MAX_UPLOAD_BYTES) {
        throw new Error('This image could not be reduced enough. Choose a smaller photo.');
    }

    const baseName = file.name.replace(/\.[^.]+$/, '') || 'profile-photo';
    return new File([blob], `${baseName}.webp`, { type: 'image/webp', lastModified: Date.now() });
}

document.addEventListener('change', (event) => {
    const input = event.target instanceof HTMLInputElement ? event.target.closest('[data-profile-photo-input]') : null;
    if (!input) return;

    input.setCustomValidity('');
    input.closest('form')?.removeAttribute('data-profile-photo-optimized');
    const feedback = input.closest('form')?.querySelector('[data-profile-photo-feedback]');
    if (feedback) feedback.textContent = 'Accepted: JPG, PNG, WEBP. Up to 5 MB; larger images are optimized before upload.';
});

document.addEventListener('submit', async (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target.closest('[data-profile-photo-form]') : null;
    if (!form) return;

    if (form.dataset.profilePhotoOptimized === '1') {
        delete form.dataset.profilePhotoOptimized;
        return;
    }

    const input = form.querySelector('[data-profile-photo-input]');
    const file = input?.files?.[0];
    if (!input || !file || file.size <= MAX_UPLOAD_BYTES) return;

    event.preventDefault();
    if (form.dataset.profilePhotoOptimizing === '1') return;
    form.dataset.profilePhotoOptimizing = '1';

    const feedback = form.querySelector('[data-profile-photo-feedback]');
    if (feedback) feedback.textContent = 'Optimizing profile image…';

    try {
        const optimizedFile = await optimizeProfilePhoto(file);
        const transfer = new DataTransfer();
        transfer.items.add(optimizedFile);
        input.files = transfer.files;
        form.dataset.profilePhotoOptimized = '1';
        form.requestSubmit(event.submitter || undefined);
    } catch (error) {
        const message = error instanceof Error ? error.message : 'Could not optimize this image. Choose another photo.';
        input.setCustomValidity(message);
        input.reportValidity();
        if (feedback) feedback.textContent = message;
    } finally {
        delete form.dataset.profilePhotoOptimizing;
    }
});
