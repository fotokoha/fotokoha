/*
 * Progressive enhancement only: every page works without JavaScript.
 */

// "Copy" buttons: <button data-copy-from="id-of-textarea" data-copied-label="…">
for (const button of document.querySelectorAll('[data-copy-from]')) {
    const source = document.getElementById(button.dataset.copyFrom);

    if (!source || !navigator.clipboard) {
        continue;
    }

    button.hidden = false;
    button.addEventListener('click', async () => {
        const label = button.textContent;

        try {
            await navigator.clipboard.writeText(source.value);
            button.textContent = button.dataset.copiedLabel;
        } catch {
            source.focus();
            source.select();
        }

        setTimeout(() => {
            button.textContent = label;
        }, 2500);
    });
}

// Forms that need a second thought: <form data-confirm="Question?">
for (const form of document.querySelectorAll('form[data-confirm]')) {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
}
