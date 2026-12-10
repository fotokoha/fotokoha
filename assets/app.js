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
// Listening on the document also covers forms that arrive later, such as
// the refreshed list of own files.
document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');

    if (form && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});

// New event: propose a free folder name from date and title while the
// admin types, as long as the field holds nothing of their own.
const folderField = document.querySelector('input[data-folder-suggestion]');

if (folderField && folderField.dataset.folderSuggestion) {
    const form = folderField.form;
    const title = form.querySelector('[name$="[title]"]');
    const date = form.querySelector('[name$="[date]"]');
    let suggested = '';
    let timer;

    const suggest = async () => {
        if (!title || !date || (folderField.value !== '' && folderField.value !== suggested)) {
            return;
        }

        const url = new URL(folderField.dataset.folderSuggestion, window.location.href);
        url.searchParams.set('title', title.value);
        url.searchParams.set('date', date.value);

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                return;
            }

            const { folder } = await response.json();

            if (folderField.value === '' || folderField.value === suggested) {
                suggested = folder ?? '';
                folderField.value = suggested;
            }
        } catch {
            // Without a suggestion the server chooses the name on saving.
        }
    };

    for (const source of [title, date]) {
        source?.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(suggest, 300);
        });
    }

    suggest();
}

// After a refused form, go to the first thing that is wrong instead of
// leaving the visitor at the top of the page. A field takes the focus
// itself; an error that belongs to no single field takes it as text, so
// it is scrolled into view and read out.
const firstProblem = document.querySelector('[aria-invalid="true"], .field__errors, .form-errors');

if (firstProblem) {
    let target = firstProblem;

    if (firstProblem.matches('.field__errors')) {
        // Errors of a group of fields (such as "repeat password") stand before the group.
        target = firstProblem.parentElement.querySelector('[aria-invalid="true"]')
            ?? firstProblem.nextElementSibling?.querySelector('input, select, textarea')
            ?? firstProblem;
    }

    if (!target.matches('input, select, textarea, button')) {
        target.tabIndex = -1;
    }

    target.focus();
}
