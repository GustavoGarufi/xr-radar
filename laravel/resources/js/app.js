import Chart from 'chart.js/auto';

const localStoreKey = (kind) => `xr-radar-local-${kind}`;
const readLocalIds = (kind) => {
    try {
        const parsed = JSON.parse(localStorage.getItem(localStoreKey(kind)) || '[]');
        return Array.isArray(parsed) ? parsed.map(String) : [];
    } catch (error) {
        return [];
    }
};
const writeLocalIds = (kind, ids) => {
    try {
        localStorage.setItem(localStoreKey(kind), JSON.stringify([...new Set(ids.map(String))]));
    } catch (error) {
        // Persistence is best-effort if storage is blocked.
    }
};
const localTargetId = (button, kind) => {
    if (kind === 'follow') {
        return button.closest('[data-account-id]')?.getAttribute('data-account-id') || '';
    }
    return button.closest('[data-project-id]')?.getAttribute('data-project-id') || '';
};
const localLabel = (kind, active) => {
    if (kind === 'star') {
        return active ? 'Starred' : 'Star';
    }
    if (kind === 'watch') {
        return active ? 'Watching' : 'Watch';
    }
    return active ? 'Following' : 'Follow';
};
const syncLocalButtons = () => {
    document.querySelectorAll('[data-local-action]').forEach((button) => {
        const kind = button.getAttribute('data-local-action');
        const id = localTargetId(button, kind);
        if (! id || ! kind) {
            return;
        }
        const active = readLocalIds(kind).includes(String(id));
        const label = localLabel(kind, active);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
        if (kind === 'follow') {
            button.textContent = label;
        }
    });
};
document.querySelectorAll('[data-local-action]').forEach((button) => {
    button.addEventListener('click', () => {
        const kind = button.getAttribute('data-local-action');
        const id = localTargetId(button, kind);
        if (! id || ! kind) {
            return;
        }
        const ids = readLocalIds(kind);
        const next = ids.includes(String(id)) ? ids.filter((value) => value !== String(id)) : [...ids, String(id)];
        writeLocalIds(kind, next);
        syncLocalButtons();
    });
});
syncLocalButtons();

const closeInfoTips = (except = null) => {
    document.querySelectorAll('[data-info-tip]').forEach((tip) => {
        if (tip === except) {
            return;
        }
        tip.classList.remove('is-open');
        tip.querySelector('.info-tip-trigger')?.setAttribute('aria-expanded', 'false');
    });
};
document.querySelectorAll('[data-info-tip]').forEach((tip) => {
    const trigger = tip.querySelector('.info-tip-trigger');
    if (! trigger) {
        return;
    }
    const setOpen = (open) => {
        tip.classList.toggle('is-open', open);
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            closeInfoTips(tip);
        }
    };
    tip.addEventListener('mouseenter', () => setOpen(true));
    tip.addEventListener('mouseleave', () => setOpen(false));
    trigger.addEventListener('focus', () => setOpen(true));
    tip.addEventListener('focusout', (event) => {
        if (! tip.contains(event.relatedTarget)) {
            setOpen(false);
        }
    });
    trigger.addEventListener('click', (event) => {
        event.preventDefault();
        setOpen(! tip.classList.contains('is-open'));
    });
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        closeInfoTips();
        const active = document.activeElement;
        if (active instanceof HTMLElement && active.closest('[data-info-tip]')) {
            active.blur();
        }
    }
});
document.addEventListener('click', (event) => {
    if (! event.target.closest('[data-info-tip]')) {
        closeInfoTips();
    }
});

const themeToggle = document.querySelector('[data-theme-toggle]');
const applyTheme = (theme) => {
    document.documentElement.setAttribute('data-theme', theme);
    const ink = getComputedStyle(document.documentElement).getPropertyValue('--ink').trim();
    Chart.defaults.color = ink || '#1c1915';
    if (themeToggle) {
        const dark = theme === 'dark';
        themeToggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
        themeToggle.setAttribute('aria-label', dark ? 'Light mode' : 'Dark mode');
    }
    if (typeof Chart.getChart === 'function') {
        document.querySelectorAll('canvas').forEach((canvas) => {
            const chart = Chart.getChart(canvas);
            if (chart) {
                chart.update();
            }
        });
    }
};
applyTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
if (themeToggle) {
    themeToggle.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        try {
            localStorage.setItem('xr-radar-theme', next);
        } catch (error) {
            // Persistence is best-effort if storage is blocked.
        }
        applyTheme(next);
    });
}

const historyEl = document.getElementById('history-data');
const historyCanvas = document.getElementById('history-chart');
if (historyEl && historyCanvas) {
    const history = JSON.parse(historyEl.textContent);
    new Chart(historyCanvas, {
        type: 'bar',
        data: {
            labels: history.map((point) => point.date.slice(5)),
            datasets: [{
                label: 'Discoveries',
                data: history.map((point) => point.discoveries),
                backgroundColor: '#0f5f5c',
            }],
        },
        options: {
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
        },
    });
}

function cellValue(row, index) {
    const cell = row.children[index];
    if (! cell) {
        return '';
    }
    return (cell.dataset.sortValue ?? cell.textContent ?? '').trim();
}

function compareValues(a, b, type, dir) {
    const emptyA = a === '' || a === '—' || a === 'gap';
    const emptyB = b === '' || b === '—' || b === 'gap';
    if (emptyA && emptyB) {
        return 0;
    }
    if (emptyA) {
        return 1;
    }
    if (emptyB) {
        return -1;
    }
    let result = 0;
    if (type === 'number') {
        result = Number(a) - Number(b);
    } else {
        result = a.localeCompare(b, undefined, { sensitivity: 'base', numeric: true });
    }
    return dir === 'desc' ? -result : result;
}

document.querySelectorAll('table.sortable-table').forEach((table) => {
    const headers = [...table.querySelectorAll('thead th')];
    const body = table.tBodies[0];
    if (! body) {
        return;
    }
    const original = [...body.rows].map((row) => row.cloneNode(true));
    headers.forEach((header, index) => {
        const type = header.dataset.sortType || 'text';
        const firstDir = type === 'text' ? 'asc' : 'desc';
        header.tabIndex = 0;
        header.setAttribute('role', 'button');
        const indicator = document.createElement('span');
        indicator.className = 'sort-indicator';
        indicator.setAttribute('aria-hidden', 'true');
        header.appendChild(indicator);

        const apply = () => {
            const state = header.dataset.sortState || 'default';
            headers.forEach((other) => {
                other.dataset.sortState = 'default';
                other.setAttribute('aria-sort', 'none');
                const mark = other.querySelector('.sort-indicator');
                if (mark) {
                    mark.textContent = '';
                }
            });
            if (state === 'default') {
                header.dataset.sortState = firstDir;
            } else if (state === firstDir) {
                header.dataset.sortState = firstDir === 'asc' ? 'desc' : 'asc';
            } else {
                header.dataset.sortState = 'default';
            }
            const next = header.dataset.sortState;
            body.replaceChildren();
            if (next === 'default') {
                original.forEach((row) => body.appendChild(row.cloneNode(true)));
                header.setAttribute('aria-sort', 'none');
                indicator.textContent = '';
                return;
            }
            const rows = original.map((row) => row.cloneNode(true));
            rows.sort((left, right) => compareValues(cellValue(left, index), cellValue(right, index), type, next));
            rows.forEach((row) => body.appendChild(row));
            header.setAttribute('aria-sort', next === 'asc' ? 'ascending' : 'descending');
            indicator.textContent = next === 'asc' ? '↑' : '↓';
        };

        header.addEventListener('click', apply);
        header.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                apply();
            }
        });
    });
});

function fuzzyScore(query, value) {
    const needle = query.trim().toLowerCase();
    const haystack = value.toLowerCase();
    if (! needle) {
        return 1;
    }
    if (haystack === needle) {
        return 100;
    }
    if (haystack.startsWith(needle)) {
        return 80;
    }
    if (haystack.includes(needle)) {
        return 60;
    }
    let index = 0;
    for (const char of haystack) {
        if (char === needle[index]) {
            index += 1;
        }
        if (index === needle.length) {
            return 40;
        }
    }
    return 0;
}

document.querySelectorAll('[data-fuzzy-filter]').forEach((combo) => {
    const hidden = combo.querySelector('[data-fuzzy-value]');
    const input = combo.querySelector('[data-fuzzy-input]');
    const list = combo.querySelector('[data-fuzzy-list]');
    const empty = combo.querySelector('[data-fuzzy-empty]');
    const form = combo.closest('form');
    if (! hidden || ! input || ! list || ! form) {
        return;
    }
    const options = [...list.querySelectorAll('[role="option"]')];
    let activeIndex = -1;

    const visibleOptions = () => options.filter((option) => ! option.hidden);

    const setActive = (index) => {
        const visible = visibleOptions();
        visible.forEach((option) => option.classList.remove('is-active'));
        if (index < 0 || index >= visible.length) {
            activeIndex = -1;
            input.removeAttribute('aria-activedescendant');
            return;
        }
        activeIndex = index;
        const current = visible[index];
        current.classList.add('is-active');
        if (! current.id) {
            current.id = `${list.id}-option-${options.indexOf(current)}`;
        }
        input.setAttribute('aria-activedescendant', current.id);
        current.scrollIntoView({ block: 'nearest' });
    };

    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        setActive(-1);
    };

    const render = () => {
        const query = input.value;
        const ranked = options
            .map((option) => ({ option, score: fuzzyScore(query, option.dataset.value || option.textContent || '') }))
            .filter((row) => row.score > 0)
            .sort((left, right) => right.score - left.score || left.option.textContent.localeCompare(right.option.textContent));
        options.forEach((option) => {
            option.hidden = true;
            option.classList.remove('is-active');
        });
        ranked.forEach((row) => {
            row.option.hidden = false;
            list.appendChild(row.option);
        });
        if (empty) {
            empty.hidden = ranked.length > 0;
            list.appendChild(empty);
        }
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        setActive(ranked.length ? 0 : -1);
    };

    const apply = (value) => {
        hidden.value = value;
        input.value = value;
        close();
        form.submit();
    };

    input.addEventListener('focus', render);
    input.addEventListener('input', () => {
        hidden.value = '';
        render();
    });
    input.addEventListener('keydown', (event) => {
        const visible = visibleOptions();
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (list.hidden) {
                render();
                return;
            }
            setActive(Math.min(visible.length - 1, activeIndex + 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive(Math.max(0, activeIndex - 1));
        } else if (event.key === 'Enter') {
            if (! list.hidden && activeIndex >= 0 && visible[activeIndex]) {
                event.preventDefault();
                apply(visible[activeIndex].dataset.value);
            }
        } else if (event.key === 'Escape') {
            close();
        }
    });
    options.forEach((option) => {
        option.addEventListener('mousedown', (event) => {
            event.preventDefault();
            apply(option.dataset.value);
        });
    });
    document.addEventListener('click', (event) => {
        if (! combo.contains(event.target)) {
            close();
        }
    });
    form.addEventListener('submit', () => {
        const typed = input.value.trim();
        if (typed === '') {
            hidden.value = '';
            return;
        }
        const exact = options.find((option) => (option.dataset.value || '').toLowerCase() === typed.toLowerCase());
        hidden.value = exact ? exact.dataset.value : typed;
    });
});

const languageEl = document.getElementById('language-data');
const languageCanvas = document.getElementById('language-chart');
if (languageEl && languageCanvas) {
    const rows = JSON.parse(languageEl.textContent);
    const palette = ['#0f5f5c', '#c46b2c', '#3d5a80', '#8a4b12', '#5c6b4a', '#7a4e7a', '#b08968', '#2f6f8f', '#9c6644', '#4a6fa5'];
    new Chart(languageCanvas, {
        type: 'doughnut',
        data: {
            labels: rows.map((row) => row.name),
            datasets: [{
                data: rows.map((row) => row.bytes),
                backgroundColor: rows.map((_, index) => palette[index % palette.length]),
                cutout: '58%',
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { position: 'bottom' },
                tooltip: {
                    callbacks: {
                        label: (context) => {
                            const bytes = Number(context.raw) || 0;
                            const total = context.dataset.data.reduce((sum, value) => sum + Number(value || 0), 0);
                            const percent = total > 0 ? ((bytes / total) * 100).toFixed(1) : '0.0';
                            return `${context.label}: ${percent}% (${bytes} bytes)`;
                        },
                    },
                },
            },
        },
    });
}

const trendColors = ['#0f5f5c', '#c46b2c', '#3d5a80', '#7a4e2d', '#4f6f52', '#8c3a4a'];
const drawTrendChart = (prefix, key) => {
    const dataEl = document.getElementById(`${prefix}-${key}-data`);
    const canvas = document.getElementById(`${prefix}-${key}-chart`);
    if (! dataEl || ! canvas) {
        return;
    }
    const rows = JSON.parse(dataEl.textContent);
    const days = [...new Set(rows.map((row) => row.observed_on))];
    const totals = {};
    rows.forEach((row) => {
        totals[row.name] = (totals[row.name] || 0) + Number(row.project_count || 0);
    });
    const names = Object.keys(totals).sort((a, b) => totals[b] - totals[a] || a.localeCompare(b)).slice(0, 6);
    new Chart(canvas, {
        type: 'line',
        data: {
            labels: days,
            datasets: names.map((name, index) => ({
                label: name,
                data: days.map((day) => {
                    const match = rows.find((row) => row.observed_on === day && row.name === name);
                    return match ? match.value : null;
                }),
                borderColor: trendColors[index % trendColors.length],
                spanGaps: false,
            })),
        },
        options: { plugins: { legend: { position: 'bottom' } } },
    });
};
['language', 'category'].forEach((prefix) => {
    ['absolute_growth', 'proportional_share', 'newly_created_cohort', 'historical_cohort'].forEach((key) => {
        drawTrendChart(prefix, key);
    });
});

const projectEl = document.getElementById('project-data');
const projectCanvas = document.getElementById('project-chart');
if (projectEl && projectCanvas) {
    const rows = JSON.parse(projectEl.textContent);
    new Chart(projectCanvas, {
        type: 'line',
        data: {
            labels: rows.map((row) => row.date),
            datasets: [
                { label: 'Stars', data: rows.map((row) => row.stars), borderColor: '#0f5f5c', spanGaps: false },
                { label: 'Forks', data: rows.map((row) => row.forks), borderColor: '#c46b2c', spanGaps: false },
            ],
        },
        options: { plugins: { legend: { position: 'bottom' } } },
    });
}

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
}[ch]));
const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
const postLocalJson = async (url, body) => {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });
    if (! response.ok) {
        throw new Error('Local catalog lookup failed');
    }
    return response.json();
};
const readSavedSearches = () => {
    try {
        const parsed = JSON.parse(localStorage.getItem('xr-radar-local-searches') || '[]');
        return Array.isArray(parsed) ? parsed.filter((row) => row && typeof row.query === 'string') : [];
    } catch (error) {
        return [];
    }
};
const writeSavedSearches = (rows) => {
    try {
        localStorage.setItem('xr-radar-local-searches', JSON.stringify(rows.slice(0, 50)));
    } catch (error) {
        // Persistence is best-effort if storage is blocked.
    }
};
const renderProjectList = (root, rows, emptyText) => {
    if (! root) {
        return;
    }
    if (! rows.length) {
        root.innerHTML = `<p class="empty">${emptyText}</p>`;
        return;
    }
    root.innerHTML = `<ul>${rows.map((row) => `<li><a href="${escapeHtml(row.html_url)}">${escapeHtml(row.full_name)}</a></li>`).join('')}</ul>`;
};
const renderAccountList = (root, rows, emptyText) => {
    if (! root) {
        return;
    }
    if (! rows.length) {
        root.innerHTML = `<p class="empty">${emptyText}</p>`;
        return;
    }
    root.innerHTML = `<ul>${rows.map((row) => `<li><a href="${escapeHtml(row.html_url)}">${escapeHtml(row.login)}</a></li>`).join('')}</ul>`;
};
const renderSavedSearches = (root) => {
    if (! root) {
        return;
    }
    const rows = readSavedSearches();
    if (! rows.length) {
        root.innerHTML = '<p class="empty">No saved searches in this browser yet.</p>';
        return;
    }
    root.innerHTML = `<ul>${rows.map((row, index) => {
        const href = '/projects' + (row.query.startsWith('?') ? row.query : (row.query ? `?${row.query}` : ''));
        const label = row.label || row.query || 'Directory';
        return `<li><a href="${escapeHtml(href)}">${escapeHtml(label)}</a> <button type="button" data-remove-search="${index}">Remove</button></li>`;
    }).join('')}</ul>`;
    root.querySelectorAll('[data-remove-search]').forEach((button) => {
        button.addEventListener('click', () => {
            const next = readSavedSearches();
            next.splice(Number(button.getAttribute('data-remove-search')), 1);
            writeSavedSearches(next);
            renderSavedSearches(root);
        });
    });
};
document.querySelector('[data-save-search]')?.addEventListener('click', () => {
    const query = window.location.search.replace(/^\?/, '');
    const rows = readSavedSearches().filter((row) => row.query !== query);
    rows.unshift({
        query,
        label: query ? decodeURIComponent(query.replace(/&/g, ' · ')) : 'Directory',
        saved_at: new Date().toISOString(),
    });
    writeSavedSearches(rows);
});
if (document.querySelector('[data-library-root]')) {
    postLocalJson('/library/resolve', {
        starred: readLocalIds('star'),
        watched: readLocalIds('watch'),
        followed: readLocalIds('follow'),
    }).then((payload) => {
        renderProjectList(document.querySelector('[data-library-starred]'), payload.starred || [], 'No starred projects in this browser yet.');
        renderProjectList(document.querySelector('[data-library-watched]'), payload.watched || [], 'No watched projects in this browser yet.');
        renderAccountList(document.querySelector('[data-library-followed]'), payload.followed || [], 'No followed creators in this browser yet.');
        renderSavedSearches(document.querySelector('[data-library-searches]'));
    }).catch(() => {
        renderSavedSearches(document.querySelector('[data-library-searches]'));
    });
}
if (document.querySelector('[data-feed-root]')) {
    const watched = readLocalIds('watch');
    const followed = readLocalIds('follow');
    const list = document.querySelector('[data-feed-list]');
    if (! watched.length && ! followed.length) {
        if (list) {
            list.innerHTML = '<p class="empty">Watch a project or follow a creator to fill this feed. The feed uses this browser’s watches and follows.</p>';
        }
    } else {
        postLocalJson('/feed/events', { watched, followed }).then((payload) => {
            const items = payload.items || [];
            if (! list) {
                return;
            }
            if (! items.length) {
                list.innerHTML = '<p class="empty">No stored catalog events in the last 30 days for this browser’s watches and follows.</p>';
                return;
            }
            list.innerHTML = `<ul>${items.map((item) => `<li><a href="${escapeHtml(item.href)}">${escapeHtml(item.title)}</a> <span class="hint">${escapeHtml(item.event_type)} · ${escapeHtml(item.freshness)}</span></li>`).join('')}</ul>`;
        }).catch(() => {
            if (list) {
                list.innerHTML = '<p class="empty">The local feed could not be loaded from stored catalog events.</p>';
            }
        });
    }
}
