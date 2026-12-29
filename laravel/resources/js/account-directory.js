const optionalColumns = ['owned', 'issues', 'bugs', 'closed', 'pulls', 'reviews', 'kind', 'coverage'];

const storedColumns = () => {
    try {
        const parsed = JSON.parse(localStorage.getItem('xr-radar-account-columns') || '[]');
        return Array.isArray(parsed) ? parsed.filter((column) => optionalColumns.includes(column)) : [];
    } catch (error) {
        return [];
    }
};

const writeColumns = (columns) => {
    try {
        localStorage.setItem('xr-radar-account-columns', JSON.stringify(columns));
    } catch (error) {
        // Column preference is best-effort if storage is blocked.
    }
};

export function mountAccountDirectory() {
    const table = document.querySelector('[data-account-directory]');
    const selector = document.querySelector('[data-column-selector]');
    if (table && selector) {
        const apply = (columns) => {
            optionalColumns.forEach((column) => {
                table.classList.toggle(`show-${column}`, columns.includes(column));
            });
            selector.querySelectorAll('[data-column-toggle]').forEach((input) => {
                input.checked = columns.includes(input.getAttribute('data-column-toggle'));
            });
        };
        apply(storedColumns());
        selector.addEventListener('change', () => {
            const columns = [...selector.querySelectorAll('[data-column-toggle]:checked')]
                .map((input) => input.getAttribute('data-column-toggle'));
            writeColumns(columns);
            apply(columns);
        });
    }

    document.querySelectorAll('[data-tag-more]').forEach((button) => {
        button.addEventListener('click', () => {
            const extra = button.parentElement?.querySelector('.tag-more-list');
            if (! extra) {
                return;
            }
            const open = extra.hasAttribute('hidden');
            extra.toggleAttribute('hidden', ! open);
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    document.querySelectorAll('form.filters').forEach((form) => {
        form.addEventListener('submit', () => {
            const extra = form.querySelector('[data-extra-tag]');
            if (! extra || ! extra.value) {
                return;
            }
            const current = (form.querySelector('input[name="tag"]')?.value || '')
                .split(',')
                .map((value) => value.trim())
                .filter(Boolean);
            if (! current.includes(extra.value)) {
                current.push(extra.value);
            }
            let tagInput = form.querySelector('input[name="tag"]');
            if (! tagInput) {
                tagInput = document.createElement('input');
                tagInput.type = 'hidden';
                tagInput.name = 'tag';
                form.appendChild(tagInput);
            }
            tagInput.value = current.join(',');
            extra.removeAttribute('name');
        });
    });
}
