import Chart from 'chart.js/auto';
import { mountAccountDirectory } from './account-directory';
import { mountRelationshipGraphs } from './relationship-graph';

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
const compareButtonHtml = (row) => {
    const id = escapeHtml(row.id || '');
    const fullName = escapeHtml(row.full_name || '');
    const name = escapeHtml(row.name || row.full_name || '');
    const owner = escapeHtml(row.owner || '');
    return `<button type="button" class="compare-toggle" data-compare-toggle data-project-id="${id}" data-project-name="${name}" data-full-name="${fullName}" data-owner="${owner}" aria-pressed="false" aria-label="Add ${fullName} to comparison" title="Compare ${fullName}"><svg class="nav-glyph" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/></svg></button>`;
};
const renderProjectList = (root, rows, emptyText) => {
    if (! root) {
        return;
    }
    if (! rows.length) {
        root.innerHTML = `<p class="empty">${emptyText}</p>`;
        return;
    }
    root.innerHTML = `<ul>${rows.map((row) => `<li><span class="project-name-row"><a href="${escapeHtml(row.html_url)}">${escapeHtml(row.full_name)}</a>${compareButtonHtml(row)}</span></li>`).join('')}</ul>`;
    if (typeof window.xrRadarSyncCompareButtons === 'function') {
        window.xrRadarSyncCompareButtons();
    }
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
            list.innerHTML = `<ul>${items.map((item) => {
                const compare = item.project_id ? compareButtonHtml({ id: item.project_id, full_name: item.full_name || item.title, name: item.full_name || item.title, owner: item.owner || '' }) : '';
                return `<li><span class="project-name-row"><a href="${escapeHtml(item.href)}">${escapeHtml(item.title)}</a>${compare}</span> <span class="hint">${escapeHtml(item.event_type)} · ${escapeHtml(item.freshness)}</span></li>`;
            }).join('')}</ul>`;
            if (typeof window.xrRadarSyncCompareButtons === 'function') {
                window.xrRadarSyncCompareButtons();
            }
        }).catch(() => {
            if (list) {
                list.innerHTML = '<p class="empty">The local feed could not be loaded from stored catalog events.</p>';
            }
        });
    }
}

const navToggle = document.querySelector('[data-nav-toggle]');
const primaryNav = document.querySelector('[data-primary-nav]');
const reduceNavMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
if (navToggle && primaryNav) {
    const setNavOpen = (open) => {
        primaryNav.classList.toggle('is-open', open);
        navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    navToggle.addEventListener('click', () => {
        setNavOpen(! primaryNav.classList.contains('is-open'));
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && primaryNav.classList.contains('is-open')) {
            setNavOpen(false);
            navToggle.focus();
        }
    });
}
document.querySelectorAll('[data-nav-dropdown]').forEach((dropdown) => {
    const toggle = dropdown.querySelector('[data-nav-dropdown-toggle]');
    const menu = dropdown.querySelector('[data-nav-dropdown-menu]');
    if (! toggle || ! menu) {
        return;
    }
    let hideTimer = 0;
    const menuLinks = () => [...menu.querySelectorAll('a')];
    const setOpen = (open) => {
        window.clearTimeout(hideTimer);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        dropdown.classList.toggle('is-open', open);
        if (open) {
            menu.hidden = false;
            menu.classList.remove('is-open');
            window.setTimeout(() => menu.classList.add('is-open'), 0);
            return;
        }
        menu.classList.remove('is-open');
        const hide = () => {
            menu.hidden = true;
        };
        if (reduceNavMotion) {
            hide();
            return;
        }
        hideTimer = window.setTimeout(hide, 160);
    };
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    toggle.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            setOpen(true);
            window.setTimeout(() => menuLinks()[0]?.focus(), 0);
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            setOpen(true);
            window.setTimeout(() => {
                const links = menuLinks();
                links[links.length - 1]?.focus();
            }, 0);
        }
    });
    menu.addEventListener('keydown', (event) => {
        const links = menuLinks();
        const index = links.indexOf(document.activeElement);
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            links[(index + 1) % links.length]?.focus();
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            links[(index - 1 + links.length) % links.length]?.focus();
        }
        if (event.key === 'Home') {
            event.preventDefault();
            links[0]?.focus();
        }
        if (event.key === 'End') {
            event.preventDefault();
            links[links.length - 1]?.focus();
        }
    });
    dropdown.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setOpen(false);
            toggle.focus();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            toggle.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (! dropdown.contains(event.target)) {
            setOpen(false);
        }
    });
});

const COMPARE_KEY = 'xr-radar-compare';
const COMPARE_LIMIT = 4;
const navigationEntry = performance.getEntriesByType?.('navigation')?.[0];
const isReload = navigationEntry?.type === 'reload' || performance.navigation?.type === 1;
if (isReload) {
    try {
        sessionStorage.removeItem(COMPARE_KEY);
    } catch (error) {
        // Storage is best-effort.
    }
}
const readCompare = () => {
    try {
        const parsed = JSON.parse(sessionStorage.getItem(COMPARE_KEY) || '[]');
        return Array.isArray(parsed) ? parsed.filter((row) => row && row.id) : [];
    } catch (error) {
        return [];
    }
};
const writeCompare = (rows) => {
    try {
        sessionStorage.setItem(COMPARE_KEY, JSON.stringify(rows.slice(0, COMPARE_LIMIT)));
    } catch (error) {
        // Storage is best-effort.
    }
};
const compareDrawer = document.querySelector('[data-compare-drawer]');
const compareFeedback = (message) => {
    const node = document.querySelector('[data-compare-feedback]');
    if (node) {
        node.textContent = message || '';
    }
};
const syncCompareButtons = () => {
    const selected = new Set(readCompare().map((row) => String(row.id)));
    document.querySelectorAll('[data-compare-toggle]').forEach((button) => {
        const id = String(button.getAttribute('data-project-id') || '');
        const active = selected.has(id);
        const name = button.getAttribute('data-full-name') || 'project';
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
        button.setAttribute('aria-label', active ? `Remove ${name} from comparison` : `Add ${name} to comparison`);
        button.setAttribute('title', active ? `Remove ${name} from comparison` : `Compare ${name}`);
    });
};
window.xrRadarSyncCompareButtons = syncCompareButtons;
const renderCompareDrawer = () => {
    if (! compareDrawer) {
        return;
    }
    const rows = readCompare();
    compareDrawer.hidden = rows.length === 0 && compareDrawer.querySelector('[data-compare-panel]')?.hidden;
    if (rows.length > 0) {
        compareDrawer.hidden = false;
    }
    const count = document.querySelector('[data-compare-count]');
    const names = document.querySelector('[data-compare-names]');
    const selected = document.querySelector('[data-compare-selected]');
    const deeplink = document.querySelector('[data-compare-deeplink]');
    if (count) {
        count.textContent = `${rows.length} selected`;
    }
    if (names) {
        names.textContent = rows.length ? rows.map((row) => row.full_name).join(', ') : 'No projects selected';
    }
    if (selected) {
        selected.innerHTML = rows.map((row) => `<span class="compare-chip">${escapeHtml(row.full_name)} <button type="button" data-compare-remove="${escapeHtml(row.id)}" aria-label="Remove ${escapeHtml(row.full_name)}">Remove</button></span>`).join('');
        selected.querySelectorAll('[data-compare-remove]').forEach((button) => {
            button.addEventListener('click', () => {
                writeCompare(readCompare().filter((row) => String(row.id) !== String(button.getAttribute('data-compare-remove'))));
                compareFeedback('');
                renderCompareDrawer();
                syncCompareButtons();
            });
        });
    }
    if (deeplink) {
        deeplink.href = rows.length ? `/compare?ids=${rows.map((row) => row.id).join(',')}` : '/compare';
    }
    syncCompareButtons();
};
const addCompareProject = (project) => {
    const rows = readCompare();
    if (rows.some((row) => String(row.id) === String(project.id))) {
        compareFeedback(`${project.full_name} is already selected.`);
        return;
    }
    if (rows.length >= COMPARE_LIMIT) {
        compareFeedback('Four projects are already selected. Remove one before adding another.');
        if (compareDrawer) {
            compareDrawer.hidden = false;
        }
        return;
    }
    rows.push(project);
    writeCompare(rows);
    compareFeedback(`${project.full_name} added to comparison.`);
    if (compareDrawer) {
        compareDrawer.hidden = false;
    }
    renderCompareDrawer();
};
const toggleCompareProject = (button) => {
    const project = {
        id: Number(button.getAttribute('data-project-id')),
        full_name: button.getAttribute('data-full-name') || '',
        name: button.getAttribute('data-project-name') || '',
        owner: button.getAttribute('data-owner') || '',
    };
    if (! project.id) {
        return;
    }
    const rows = readCompare();
    if (rows.some((row) => String(row.id) === String(project.id))) {
        writeCompare(rows.filter((row) => String(row.id) !== String(project.id)));
        compareFeedback(`${project.full_name} removed from comparison.`);
        renderCompareDrawer();
        return;
    }
    addCompareProject(project);
};
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-compare-toggle]');
    if (! button) {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    toggleCompareProject(button);
});
const setCompareExpanded = (open) => {
    const panel = document.querySelector('[data-compare-panel]');
    const toggle = document.querySelector('[data-compare-expand]');
    if (! panel || ! toggle) {
        return;
    }
    panel.hidden = ! open;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
};
document.querySelector('[data-compare-expand]')?.addEventListener('click', () => {
    const panel = document.querySelector('[data-compare-panel]');
    setCompareExpanded(panel?.hidden !== false);
});
document.querySelector('[data-compare-close]')?.addEventListener('click', () => setCompareExpanded(false));
document.querySelector('[data-compare-clear]')?.addEventListener('click', () => {
    writeCompare([]);
    compareFeedback('Comparison selection cleared.');
    setCompareExpanded(false);
    renderCompareDrawer();
    if (compareDrawer) {
        compareDrawer.hidden = true;
    }
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setCompareExpanded(false);
        const suggest = document.querySelector('[data-compare-suggest]');
        if (suggest) {
            suggest.hidden = true;
        }
    }
});
const compareSearch = document.querySelector('[data-compare-search]');
const compareSuggest = document.querySelector('[data-compare-suggest]');
let compareSearchTimer = 0;
const renderCompareSuggest = (rows) => {
    if (! compareSuggest || ! compareSearch) {
        return;
    }
    if (! rows.length) {
        compareSuggest.innerHTML = '<li class="combo-empty">No matching public projects.</li>';
        compareSuggest.hidden = false;
        compareSearch.setAttribute('aria-expanded', 'true');
        return;
    }
    compareSuggest.innerHTML = rows.map((row) => `<li role="option" data-compare-pick="${escapeHtml(row.id)}" data-full-name="${escapeHtml(row.full_name)}" data-project-name="${escapeHtml(row.name || '')}" data-owner="${escapeHtml(row.owner || '')}">${escapeHtml(row.full_name)} · ID ${escapeHtml(row.id)}</li>`).join('');
    compareSuggest.hidden = false;
    compareSearch.setAttribute('aria-expanded', 'true');
    compareSuggest.querySelectorAll('[data-compare-pick]').forEach((option) => {
        option.addEventListener('mousedown', (event) => {
            event.preventDefault();
            addCompareProject({
                id: Number(option.getAttribute('data-compare-pick')),
                full_name: option.getAttribute('data-full-name') || '',
                name: option.getAttribute('data-project-name') || '',
                owner: option.getAttribute('data-owner') || '',
            });
            compareSuggest.hidden = true;
            compareSearch.setAttribute('aria-expanded', 'false');
        });
    });
};
compareSearch?.addEventListener('input', () => {
    window.clearTimeout(compareSearchTimer);
    const query = compareSearch.value.trim();
    compareSearchTimer = window.setTimeout(async () => {
        try {
            const response = await fetch(`/compare/search?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
            const payload = await response.json();
            renderCompareSuggest(payload.data || []);
        } catch (error) {
            compareFeedback('Project search could not be loaded.');
        }
    }, 180);
});
document.querySelector('[data-compare-run]')?.addEventListener('click', async () => {
    const rows = readCompare();
    const results = document.querySelector('[data-compare-results]');
    if (! results) {
        return;
    }
    if (rows.length < 1) {
        compareFeedback('Select at least one project to compare.');
        return;
    }
    try {
        const response = await fetch(`/compare/table?ids=${rows.map((row) => row.id).join(',')}`, { headers: { Accept: 'text/html' } });
        if (! response.ok) {
            compareFeedback('Comparison could not load stored facts for that selection.');
            return;
        }
        results.hidden = false;
        results.innerHTML = await response.text();
        compareFeedback('Showing stored comparison facts.');
    } catch (error) {
        compareFeedback('Comparison could not load stored facts for that selection.');
    }
});
renderCompareDrawer();
if (compareDrawer && readCompare().length === 0) {
    compareDrawer.hidden = true;
}

const contributeKey = (kind) => `xr-radar-local-contribute-${kind}`;
const readContributeMap = (kind) => {
    try {
        const parsed = JSON.parse(localStorage.getItem(contributeKey(kind)) || '{}');
        return parsed && typeof parsed === 'object' && ! Array.isArray(parsed) ? parsed : {};
    } catch (error) {
        return {};
    }
};
const writeContributeMap = (kind, value) => {
    try {
        localStorage.setItem(contributeKey(kind), JSON.stringify(value));
    } catch (error) {
        // Local persistence is best-effort.
    }
};
const readContributePrefs = () => readContributeMap('prefs');
const syncContributeUi = () => {
    const bookmarks = readContributeMap('bookmarks');
    const tracker = readContributeMap('tracker');
    document.querySelectorAll('[data-opportunity-bookmark]').forEach((button) => {
        const id = String(button.getAttribute('data-opportunity-bookmark') || '');
        const active = Boolean(bookmarks[id]);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
        button.textContent = active ? 'Bookmarked' : 'Bookmark';
    });
    document.querySelectorAll('[data-opportunity-status]').forEach((select) => {
        const id = String(select.getAttribute('data-opportunity-status') || '');
        select.value = tracker[id] || '';
    });
    const form = document.querySelector('[data-contribute-prefs]');
    if (form) {
        const prefs = readContributePrefs();
        ['languages', 'technologies', 'hardware', 'difficulty', 'types'].forEach((name) => {
            if (form.elements[name] && prefs[name]) {
                form.elements[name].value = prefs[name];
            }
        });
    }
};
document.querySelector('[data-contribute-prefs]')?.addEventListener('submit', (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    writeContributeMap('prefs', {
        languages: form.elements.languages.value,
        technologies: form.elements.technologies.value,
        hardware: form.elements.hardware.value,
        difficulty: form.elements.difficulty.value,
        types: form.elements.types.value,
    });
    const note = document.querySelector('[data-contribute-pref-note]');
    if (note) {
        note.textContent = 'Preferences saved in this browser. They do not change GitHub.';
    }
});
document.querySelectorAll('[data-opportunity-bookmark]').forEach((button) => {
    button.addEventListener('click', () => {
        const id = String(button.getAttribute('data-opportunity-bookmark') || '');
        const bookmarks = readContributeMap('bookmarks');
        if (bookmarks[id]) {
            delete bookmarks[id];
        } else {
            bookmarks[id] = true;
        }
        writeContributeMap('bookmarks', bookmarks);
        syncContributeUi();
    });
});
document.querySelectorAll('[data-opportunity-status]').forEach((select) => {
    select.addEventListener('change', () => {
        const id = String(select.getAttribute('data-opportunity-status') || '');
        const tracker = readContributeMap('tracker');
        if (select.value) {
            tracker[id] = select.value;
        } else {
            delete tracker[id];
        }
        writeContributeMap('tracker', tracker);
    });
});
if (new URLSearchParams(window.location.search).get('recommended') === '1') {
    const prefs = readContributePrefs();
    const languages = (prefs.languages || '').split(',').map((item) => item.trim().toLowerCase()).filter(Boolean);
    const technologies = (prefs.technologies || '').split(',').map((item) => item.trim().toLowerCase()).filter(Boolean);
    const types = (prefs.types || '').split(',').map((item) => item.trim().toLowerCase()).filter(Boolean);
    document.querySelectorAll('[data-opportunity-id]').forEach((row) => {
        const rowLanguages = (row.getAttribute('data-languages') || '').toLowerCase();
        const rowTopics = (row.getAttribute('data-topics') || '').toLowerCase();
        const rowTypes = (row.getAttribute('data-types') || '').toLowerCase();
        const languageOk = ! languages.length || languages.some((item) => rowLanguages.includes(item));
        const techOk = ! technologies.length || technologies.some((item) => rowTopics.includes(item));
        const typeOk = ! types.length || types.some((item) => rowTypes.includes(item));
        const difficultyOk = ! prefs.difficulty || row.getAttribute('data-difficulty') === prefs.difficulty;
        row.hidden = ! (languageOk && techOk && typeOk && difficultyOk);
    });
}
if (document.querySelector('[data-contribute-library]')) {
    const bookmarks = Object.keys(readContributeMap('bookmarks'));
    const tracker = readContributeMap('tracker');
    const root = document.querySelector('[data-contribute-bookmarks]');
    const ids = [...new Set([...bookmarks, ...Object.keys(tracker)])];
    if (! ids.length) {
        if (root) {
            root.innerHTML = '<p class="empty">No contribution bookmarks or tracker rows in this browser yet.</p>';
        }
    } else {
        postLocalJson('/contribute/resolve', { ids: ids.map(Number) }).then((payload) => {
            const rows = payload.data || [];
            if (! root) {
                return;
            }
            if (! rows.length) {
                root.innerHTML = '<p class="empty">Stored bookmarks no longer match a public opportunity.</p>';
                return;
            }
            root.innerHTML = `<ul class="release-list">${rows.map((row) => `<li><a href="${row.html_url}" rel="noreferrer">#${row.number} ${row.title}</a> · ${row.project_name} · ${tracker[row.id] || 'Bookmarked'}</li>`).join('')}</ul>`;
        }).catch(() => {
            if (root) {
                root.innerHTML = '<p class="empty">Contribution bookmarks could not be loaded from stored catalog rows.</p>';
            }
        });
    }
}
syncContributeUi();

mountAccountDirectory();
mountRelationshipGraphs();
