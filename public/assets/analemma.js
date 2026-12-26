function roll(prefix) {
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(8));
    return (prefix || 'avatar') + '-' + Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

function imageUrl(base, style, format) {
    const url = new URL(base, location.href);
    url.pathname = url.pathname.replace(/\/avatar\.png$/, (style ? '/' + style : '') + '/avatar.' + format);
    return url;
}

function previewUpdater(figure, image, error, status) {
    let revision = 0;

    return async (url, onSuccess = () => {}) => {
        const request = ++revision;
        figure.setAttribute('aria-busy', 'true');
        error.hidden = true;
        status.textContent = '';

        const candidate = image.cloneNode(false);
        try {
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
            image.replaceWith(candidate);
            image = candidate;
            onSuccess(image);
            status.textContent = figure.dataset.updated;
        }
    };
}

// Allow line breaks at URL boundaries without inserting characters into the copied text.
function renderSnippet(code, value) {
    code.replaceChildren();
    for (const part of value.split(/(?<=[^:/])(?=[/?&])/)) {
        code.append(part, document.createElement('wbr'));
    }
}

function setupGenerator(form) {
    const updateForm = document.querySelector('[data-update-form]');
    const seed = form.elements.namedItem('seed');
    const size = form.elements.namedItem('size');
    const style = form.elements.namedItem('style');
    const format = form.elements.namedItem('format');
    const formatHint = form.querySelector('#format-hint');
    const figure = document.querySelector('[data-generated-result]');
    const image = figure.querySelector('[data-generated-image]');
    const error = form.querySelector('[data-generator-error]');
    const updatePreview = previewUpdater(figure, image, error, figure.querySelector('[data-generated-status]'));
    const imageSize = figure.querySelector('[data-generated-size]');
    const download = figure.querySelector('[data-generated-download]');
    const shareUrl = document.getElementById('image-url');
    const embed = document.querySelector('[data-generated-embed]');
    const serverErrors = form.querySelector('[data-server-errors]');
    let lastSeed = seed.value;

    renderSnippet(embed, embed.textContent);

    seed.addEventListener('input', () => seed.setCustomValidity(''));

    form.addEventListener('submit', (event) => {
        const surprise = event.submitter?.name === 'surprise';
        if (surprise && (!size.validity.valid || typeof globalThis.crypto?.getRandomValues !== 'function')) {
            return;
        }

        event.preventDefault();
        if (surprise) {
            seed.value = roll(style.value);
        }

        const seedBytes = new TextEncoder().encode(seed.value).length;
        const seedError = seedBytes > 4096 ? form.dataset.seedError : '';
        seed.setCustomValidity(seedError);

        if (!form.reportValidity()) {
            return;
        }

        const pixels = size.valueAsNumber;
        const params = new URLSearchParams({ seed: seed.value, size: String(pixels) });
        const selected = style.value;
        const extension = format.value;
        formatHint.hidden = extension !== 'svg' || !style.selectedOptions[0].hasAttribute('data-hybrid');
        if (formatHint.hidden) {
            format.removeAttribute('aria-describedby');
        } else {
            format.setAttribute('aria-describedby', formatHint.id);
        }
        const previewUrl = imageUrl(form.dataset.imageEndpoint, selected, extension);
        const embedUrl = imageUrl(form.dataset.embedUrl, selected, extension);
        previewUrl.search = params;
        embedUrl.search = params;
        if (seed.value === '') {
            previewUrl.searchParams.set('seed', roll(selected));
        }

        lastSeed = seed.value;
        // A click on either action can follow blur before the preview finishes loading.
        download.href = previewUrl.href;
        download.download = (selected ? selected + '-' : '') + 'avatar.' + extension;
        shareUrl.value = embedUrl.href;
        renderSnippet(embed, `<img src="${embedUrl.href.replaceAll('&', '&amp;')}" alt="${embed.dataset.embedAlt}" width="${pixels}" height="${pixels}">`);

        updatePreview(previewUrl, (image) => {
            if (serverErrors) {
                serverErrors.hidden = true;
            }
            image.width = pixels;
            image.height = pixels;
            imageSize.textContent = imageSize.dataset.sizeTemplate.replaceAll('%size%', String(pixels))
                .replaceAll('%format%', extension === 'jpg' ? 'JPEG' : extension.toUpperCase());
            for (const other of figure.querySelectorAll('.portrait-image--small')) {
                const url = imageUrl(form.dataset.imageEndpoint, selected, 'png');
                url.search = new URL(other.src).search;
                if (url.href !== other.src) other.src = url.href;
            }

            const pageUrl = new URL(location.href);
            params.set('style', selected);
            params.set('format', extension);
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

    for (const input of [style, format, size]) {
        input.addEventListener('change', () => form.requestSubmit());
    }
    seed.addEventListener('blur', (event) => {
        if (event.relatedTarget?.closest('.generator button, [data-example]')) return;
        if (seed.value !== lastSeed) {
            form.requestSubmit();
        }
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
    const style = form.elements.namedItem('style');
    const seed = form.elements.namedItem('seed');
    const dice = form.querySelector('[data-roll]');
    const fields = form.querySelector('#appearance');
    const save = form.querySelector('.button--primary');
    const hint = form.querySelector('[data-automatic-hint]');
    const error = form.querySelector('[data-account-error]');
    const updatePreview = previewUpdater(
        figure,
        figure.querySelector('[data-account-image]'),
        error,
        form.querySelector('[data-account-status]'),
    );
    let lastQuery = '';
    let activeStyle = style.value;
    let loading;

    function setupColorDice() {
        for (const button of fields.querySelectorAll('[data-roll-color]')) {
            const select = button.closest('.field').querySelector('select');
            button.hidden = false;
            button.addEventListener('click', () => {
                const choices = Array.from(select.options).filter((option) => option.value && !option.selected);
                select.value = choices[Math.floor(Math.random() * choices.length)].value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }
    }

    function render() {
        if (form.dataset.picture || document.activeElement === seed || loading) return;

        const url = new URL(form.dataset.previewEndpoint, location.href);
        url.searchParams.set('seed', seed.value);
        url.searchParams.set('style', style.value);
        for (const select of fields.querySelectorAll('select')) {
            if (select.value) url.searchParams.set(select.name, select.value);
        }
        if (url.search !== lastQuery) {
            lastQuery = url.search;
            updatePreview(url);
        }
    }

    seed.addEventListener('blur', (event) => {
        if (event.relatedTarget !== dice) render();
    });
    style.addEventListener('change', async () => {
        loading?.abort();
        const request = loading = new AbortController();
        const url = new URL(form.dataset.optionsEndpoint, location.href);
        url.searchParams.set('style', style.value);
        save.disabled = true;
        fields.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: request.signal });
            if (!response.ok || response.redirected) throw new Error();
            const fragment = await response.text();
            if (request !== loading) return;
            fields.innerHTML = fragment;
            setupColorDice();
            activeStyle = style.value;
            hint.hidden = Boolean(activeStyle);
            for (const link of document.querySelectorAll('[data-language]')) {
                const language = new URL(link.href);
                language.searchParams.set('style', activeStyle);
                link.href = language.href;
            }
        } catch {
            if (request !== loading) return;
            style.value = activeStyle;
            error.textContent = figure.dataset.failed;
            error.hidden = false;
            return;
        } finally {
            if (request === loading) {
                loading = null;
                fields.removeAttribute('aria-busy');
                save.disabled = false;
            }
        }
        render();
    });
    fields.addEventListener('change', (event) => {
        const input = event.target;
        const chip = input.closest('.field')?.querySelector('label circle');
        if (chip) chip.setAttribute('fill', input.selectedOptions[0].dataset.color || 'none');
        render();
    });
    setupColorDice();
    dice.hidden = false;
    dice.addEventListener('click', () => {
        seed.value = roll(style.value);
        render();
    });
}

function selectForCopy(target) {
    if (target instanceof HTMLTextAreaElement) {
        target.focus();
        target.select();
    } else {
        window.getSelection().selectAllChildren(target);
    }
}

function setupCopyButton(button) {
    const target = document.getElementById(button.dataset.copy);
    const status = document.querySelector('[data-copy-status]');
    const caption = button.querySelector('[data-copy-label]') ?? button;
    const label = caption.textContent;
    const read = () => target.value ?? target.textContent;
    let timer;

    function reset() {
        clearTimeout(timer);
        caption.textContent = label;
        button.classList.remove('is-copied');
        if (status.textContent === button.dataset.copied) status.textContent = '';
    }

    button.hidden = false;
    button.form?.addEventListener('submit', reset);
    button.addEventListener('click', async () => {
        if (button.form && !button.form.reportValidity()) return;
        reset();
        const text = read();
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            selectForCopy(target);
            status.textContent = status.dataset.fallback;
            return;
        }
        if (text !== read()) return;
        status.textContent = button.dataset.copied;
        caption.textContent = button.dataset.copied;
        button.classList.add('is-copied');
        timer = setTimeout(reset, 2000);
    });
}

for (const shareUrl of document.querySelectorAll('.image-link textarea')) {
    shareUrl.addEventListener('focus', () => shareUrl.select());
    // WebKit can collapse the focus selection after click. Keep manual drag selections intact.
    shareUrl.addEventListener('click', () => {
        requestAnimationFrame(() => {
            if (document.activeElement === shareUrl && shareUrl.selectionStart === shareUrl.selectionEnd) {
                shareUrl.select();
            }
        });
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

for (const menu of document.querySelectorAll('.site-nav details')) {
    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (!menu.contains(event.target) || event.target.closest('a')) menu.open = false;
    });
}
