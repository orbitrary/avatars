function previewUpdater(figure, image, error, status) {
    let revision = 0;

    return async (url, onSuccess = () => {}) => {
        const request = ++revision;
        figure.setAttribute('aria-busy', 'true');
        error.hidden = true;
        status.textContent = '';

        try {
            const candidate = new Image();
            candidate.src = url.href;
            await candidate.decode();
        } catch {
            if (request === revision) {
                error.textContent = figure.dataset.failed;
                error.hidden = false;
            }
            return;
        } finally {
            if (request === revision) {
                figure.removeAttribute('aria-busy');
            }
        }

        if (request === revision) {
            image.src = url.href;
            onSuccess();
            status.textContent = figure.dataset.updated;
        }
    };
}

function setupGenerator(form) {
    const updateForm = document.querySelector('[data-update-form]');
    const seed = form.elements.namedItem('seed');
    const size = form.elements.namedItem('size');
    const figure = document.querySelector('[data-generated-result]');
    const image = figure.querySelector('[data-generated-image]');
    const error = form.querySelector('[data-generator-error]');
    const updatePreview = previewUpdater(figure, image, error, figure.querySelector('[data-generated-status]'));
    const imageSize = figure.querySelector('[data-generated-size]');
    const download = figure.querySelector('[data-generated-download]');
    const pngUrl = document.getElementById('png-url');
    const embed = document.querySelector('[data-generated-embed]');
    const serverErrors = form.querySelector('[data-server-errors]');

    seed.addEventListener('input', () => seed.setCustomValidity(''));

    form.addEventListener('submit', (event) => {
        const surprise = event.submitter?.name === 'surprise';
        if (surprise && (!size.validity.valid || typeof globalThis.crypto?.getRandomValues !== 'function')) {
            return;
        }

        event.preventDefault();
        if (surprise) {
            const bytes = globalThis.crypto.getRandomValues(new Uint8Array(8));
            const suffix = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
            seed.value = `comet-${suffix}`;
        }

        const seedBytes = new TextEncoder().encode(seed.value).length;
        const seedError = seedBytes > 256 ? form.dataset.seedError : '';
        seed.setCustomValidity(seedError);

        if (!form.reportValidity()) {
            return;
        }

        const pixels = size.valueAsNumber;
        const params = new URLSearchParams({ seed: seed.value, size: String(pixels) });
        const previewUrl = new URL(form.dataset.pngEndpoint, location.href);
        const embedUrl = new URL(form.dataset.embedUrl);
        previewUrl.search = params;
        embedUrl.search = params;

        updatePreview(previewUrl, () => {
            if (serverErrors) {
                serverErrors.hidden = true;
            }
            image.width = pixels;
            image.height = pixels;
            imageSize.textContent = imageSize.dataset.sizeTemplate.replaceAll('%size%', String(pixels));
            download.href = previewUrl.href;
            pngUrl.textContent = embedUrl.href;
            embed.textContent = `<img src="${embedUrl.href.replaceAll('&', '&amp;')}" alt="${embed.dataset.embedAlt}" width="${pixels}" height="${pixels}">`;

            const pageUrl = new URL(location.href);
            pageUrl.search = params;
            history.replaceState(null, '', pageUrl);
            if (updateForm) {
                const checkUrl = new URL(pageUrl);
                checkUrl.hash = 'updates';
                updateForm.action = checkUrl.href;
            }
            for (const link of document.querySelectorAll('[data-language]')) {
                const languageUrl = new URL(pageUrl);
                languageUrl.searchParams.set('lang', link.dataset.language);
                link.href = languageUrl.href;
            }
        });
    });

    for (const example of form.querySelectorAll('[data-example]')) {
        example.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            event.preventDefault();
            seed.value = example.dataset.example;
            seed.setCustomValidity('');
            form.requestSubmit();
        });
    }
}

function setupAccountEditor(form) {
    const figure = document.querySelector('[data-account-result]');
    const selects = form.querySelectorAll('select');
    const updatePreview = previewUpdater(
        figure,
        figure.querySelector('[data-account-image]'),
        form.querySelector('[data-account-error]'),
        form.querySelector('[data-account-status]'),
    );

    form.addEventListener('change', () => {
        const previewUrl = new URL(form.dataset.previewEndpoint, location.href);
        for (const select of selects) {
            if (select.value !== '') {
                previewUrl.searchParams.set(select.name, select.value);
            }
        }
        updatePreview(previewUrl);
    });
}

function setupCopyButton(button) {
    const target = document.getElementById(button.dataset.copy);
    const status = document.querySelector('[data-copy-status]');
    const label = button.textContent;
    let timer;

    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(target.textContent);
            status.textContent = button.dataset.copied;
            button.textContent = button.dataset.copied;
            clearTimeout(timer);
            timer = setTimeout(() => {
                button.textContent = label;
                status.textContent = '';
            }, 2000);
        } catch {
            const range = document.createRange();
            range.selectNodeContents(target);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            status.textContent = status.dataset.fallback;
        }
    });
}

const generator = document.querySelector('[data-generator]');
if (generator) {
    setupGenerator(generator);
}

const editor = document.querySelector('[data-account-editor]');
if (editor) {
    setupAccountEditor(editor);
}

for (const button of document.querySelectorAll('[data-copy]')) {
    setupCopyButton(button);
}
