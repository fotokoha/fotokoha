/*
 * The upload area of an uploader session: Uppy's dashboard talking to the
 * tus endpoint of this link.
 */
import Uppy from '@uppy/core';
import Dashboard from '@uppy/dashboard';
import Tus from '@uppy/tus';
import German from '@uppy/locales/lib/de_DE.js';

const root = document.getElementById('uploader');
const text = JSON.parse(root.dataset.messages);
const ERROR_HEADER = 'X-Fotokoha-Error';

const errorCodeOf = (error) => error?.originalResponse?.getHeader(ERROR_HEADER) ?? null;

const uppy = new Uppy({
    // Uppy speaks English by itself.
    locale: document.documentElement.lang.startsWith('de') ? German : undefined,
    autoProceed: true,
    restrictions: {
        maxFileSize: Number(root.dataset.maxFileSize),
        // Phones report HEIC pictures without a type now and then.
        allowedFileTypes: ['image/*', 'video/*', '.heic', '.heif'],
    },
})
    .use(Dashboard, {
        target: root,
        inline: true,
        width: '100%',
        height: 440,
        theme: 'auto',
        note: text.note,
        showProgressDetails: true,
        proudlyDisplayPoweredByUppy: false,
        doneButtonHandler: null,
    })
    .use(Tus, {
        endpoint: root.dataset.endpoint,
        chunkSize: 5 * 1024 * 1024,
        retryDelays: [0, 1000, 3000, 5000, 10000, 20000],
        removeFingerprintOnSuccess: true,
        // The server has decided; asking again would not change its answer.
        // Two exceptions: after 409 the client asks where to continue, and
        // after 429 (rate limit) Uppy pauses all uploads and tries later.
        onShouldRetry(error, retryAttempt, options, next) {
            if (errorCodeOf(error) !== null && ![409, 429].includes(error.originalResponse.getStatus())) {
                return false;
            }

            return next(error);
        },
    });

uppy.on('upload-error', (file, error) => {
    const message = text.errors[errorCodeOf(error)] ?? text.errors.generic;

    if (file) {
        uppy.setFileState(file.id, { error: message });
    }

    uppy.info(message, 'error', 12000);
});

// Show what has arrived without a reload: take the list from a fresh copy
// of this page.
uppy.on('complete', async (result) => {
    if (result.successful.length === 0) {
        return;
    }

    const list = document.getElementById('own-files');

    try {
        const response = await fetch(window.location.href, { headers: { Accept: 'text/html' } });
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('own-files');

        if (response.ok && fresh && list) {
            list.replaceWith(fresh);
        }
    } catch {
        // The files are stored; the list shows them after the next reload.
    }
});
