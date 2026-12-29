import { forceCenter, forceCollide, forceLink, forceManyBody, forceSimulation, forceX, forceY } from 'd3-force';
import { drag } from 'd3-drag';
import { select } from 'd3-selection';
import { zoom, zoomIdentity } from 'd3-zoom';

const NODE_SIZE = { center: 64, direct: 44, secondary: 32 };
const TYPE_COLORS = {
    shared_repositories: '#0f5f5c',
    overlapping_commits: '#3d5a80',
    issues: '#8a4b12',
    pulls: '#6b4c9a',
    reviews: '#1b7a3a',
    maintainer_contributor: '#b45309',
    shared_topics: '#0e7490',
};

const displayLogin = (login) => {
    const value = String(login || '').trim();
    return value !== '' ? value : 'Unknown account';
};

const initials = (login) => displayLogin(login).slice(0, 2).toUpperCase();

const nodeSize = (node) => NODE_SIZE[node.degree] || (node.center ? NODE_SIZE.center : NODE_SIZE.direct);

const collideRadius = (node) => nodeSize(node) / 2 + 16;

const linkScore = (link) => Math.max(0, Math.min(1, Number(link.score) || 0));

const primaryType = (link) => (link.relationship_types || [])[0] || '';

const linkColor = (link) => TYPE_COLORS[primaryType(link)] || null;

const evidenceText = (link) => {
    const types = (link.relationship_types || []).join(', ') || 'stored evidence';
    const repos = (link.shared_repositories || [])
        .map((row) => `${row.full_name} (${row.center_commits ?? '—'} / ${row.neighbor_commits} commits, ${row.coverage})`)
        .join('; ');
    const breakdown = Object.entries(link.score_breakdown || {})
        .map(([key, value]) => `${key} ${value}`)
        .join(', ');
    return `${displayLogin(link.login)} · ${link.association || 'inferred'} · ${types}. Shared repositories ${link.shared_repository_count ?? 0}. ${repos || 'No shared commit snapshot.'} Issues ${link.issue_interactions ?? 0}, pull requests ${link.pull_interactions ?? 0}, reviews ${link.review_interactions ?? 0}. Score ${link.score ?? '—'}${breakdown ? ` (${breakdown})` : ''}. ${(link.limitations || []).join(' ')}`.trim();
};

const hashAngle = (id, salt) => {
    const text = `${id}:${salt}`;
    let hash = 0;
    for (let i = 0; i < text.length; i += 1) {
        hash = ((hash << 5) - hash) + text.charCodeAt(i);
        hash |= 0;
    }
    return ((hash >>> 0) % 360) * (Math.PI / 180);
};

export const relationshipDataInterface = (graph) => ({
    nodes: Array.isArray(graph?.nodes) ? graph.nodes : [],
    links: Array.isArray(graph?.links) ? graph.links : (graph?.edges || []).map((edge) => ({
        ...edge,
        source: graph?.center?.id,
        target: edge.account_id,
        degree: 'direct',
    })),
    center: graph?.center || null,
    filters: graph?.filters || {},
    availableTypes: graph?.available_types || [],
    typeCatalog: graph?.type_catalog || [],
});

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
}[ch]));

export function createRelationshipGraph(root, graph, options = {}) {
    const svg = root.querySelector(options.canvasSelector || '[data-network-canvas]');
    const tooltip = root.querySelector(options.tooltipSelector || '[data-network-tooltip]');
    const panel = root.querySelector(options.panelSelector || '[data-network-panel]');
    const evidence = document.querySelector(options.evidenceSelector || '[data-relationship-evidence]');
    const evidencePanel = document.querySelector(options.evidencePanelSelector || '[data-network-evidence]');
    if (! svg) {
        return null;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const width = () => Math.max(320, root.clientWidth || 720);
    const height = () => Math.max(360, Math.min(640, Math.round(width() * 0.62)));
    svg.setAttribute('viewBox', `0 0 ${width()} ${height()}`);
    svg.setAttribute('width', '100%');
    svg.setAttribute('height', String(height()));

    const scene = select(svg);
    scene.selectAll('*').remove();
    const viewport = scene.append('g').attr('class', 'network-viewport');
    const linkLayer = viewport.append('g').attr('class', 'network-links');
    const nodeLayer = viewport.append('g').attr('class', 'network-nodes');

    let nodes = [];
    let links = [];
    let nodeSel = nodeLayer.selectAll('g');
    let linkSel = linkLayer.selectAll('g');
    let simulation = null;
    let visible = true;

    const bound = (node) => {
        const pad = collideRadius(node) + 8;
        node.x = Math.min(width() - pad, Math.max(pad, node.x));
        node.y = Math.min(height() - pad, Math.max(pad, node.y));
    };

    const render = () => {
        nodes.forEach(bound);
        linkSel.selectAll('line')
            .attr('x1', (link) => link.source.x)
            .attr('y1', (link) => link.source.y)
            .attr('x2', (link) => link.target.x)
            .attr('y2', (link) => link.target.y);
        nodeSel.attr('transform', (node) => `translate(${node.x}, ${node.y})`);
    };

    const relatedIds = (focus) => {
        const ids = new Set([String(focus.id)]);
        links.forEach((link) => {
            if (String(link.source.id) === String(focus.id) || String(link.target.id) === String(focus.id)) {
                ids.add(String(link.source.id));
                ids.add(String(link.target.id));
            }
        });
        return ids;
    };

    const highlight = (focus) => {
        if (! focus) {
            nodeSel.classed('is-faded', false).classed('is-active', false);
            linkSel.classed('is-faded', false).classed('is-active', false);
            return;
        }
        const ids = relatedIds(focus);
        nodeSel.classed('is-active', (node) => String(node.id) === String(focus.id))
            .classed('is-faded', (node) => ! ids.has(String(node.id)));
        linkSel.classed('is-active', (link) => String(link.source.id) === String(focus.id) || String(link.target.id) === String(focus.id))
            .classed('is-faded', (link) => String(link.source.id) !== String(focus.id) && String(link.target.id) !== String(focus.id));
    };

    const showEvidence = (link) => {
        if (evidence) {
            evidence.textContent = evidenceText(link);
        }
        if (! evidencePanel) {
            return;
        }
        evidencePanel.hidden = false;
        const linksHtml = (link.evidence_links || []).map((row) => {
            const href = row.href || row.html_url;
            const label = escapeHtml(row.label || row.kind || 'evidence');
            return href ? `<a href="${escapeHtml(href)}">${label}</a>` : `<span>${label}</span>`;
        }).join(' ');
        const breakdown = Object.entries(link.score_breakdown || {})
            .map(([key, value]) => `${escapeHtml(key)} ${escapeHtml(value)}`)
            .join(', ');
        evidencePanel.innerHTML = `<p>${escapeHtml(evidenceText(link))}</p>${breakdown ? `<p>Scoring breakdown: ${breakdown}</p>` : ''}${linksHtml ? `<p>${linksHtml}</p>` : ''}`;
    };

    const showTooltip = (link, event) => {
        if (! tooltip) {
            return;
        }
        if (! link) {
            tooltip.hidden = true;
            return;
        }
        tooltip.hidden = false;
        tooltip.textContent = evidenceText(link);
        const rect = root.getBoundingClientRect();
        tooltip.style.left = `${Math.min(rect.width - 220, Math.max(8, event.clientX - rect.left + 12))}px`;
        tooltip.style.top = `${Math.max(8, event.clientY - rect.top + 12)}px`;
        showEvidence(link);
    };

    const showPanel = (node) => {
        if (! panel || ! node) {
            return;
        }
        panel.hidden = false;
        panel.querySelector('[data-network-panel-login]').textContent = node.login;
        panel.querySelector('[data-network-panel-meta]').textContent = `${node.kind_label || node.kind || 'Account'} · ${node.degree === 'center' ? 'Viewed account' : (node.degree === 'secondary' ? 'Second-degree connection' : 'Direct connection')}`;
        panel.querySelector('[data-network-panel-profile]').setAttribute('href', node.href || '#');
        panel.querySelector('[data-network-panel-recenter]').setAttribute('href', node.href || '#');
    };

    const drawNode = (group, node) => {
        const size = nodeSize(node);
        const clipId = `avatar-clip-${node.id}`;
        group.append('clipPath').attr('id', clipId).append('circle').attr('r', size / 2);
        if (node.avatar_url) {
            group.append('image')
                .attr('href', node.avatar_url)
                .attr('x', -size / 2)
                .attr('y', -size / 2)
                .attr('width', size)
                .attr('height', size)
                .attr('clip-path', `url(#${clipId})`)
                .attr('preserveAspectRatio', 'xMidYMid slice');
        } else {
            group.append('circle').attr('class', 'network-fallback').attr('r', size / 2);
            group.append('text').attr('class', 'network-initials').attr('text-anchor', 'middle').attr('dy', '0.35em').text(initials(node.login));
        }
        group.append('circle').attr('class', 'network-ring').attr('r', size / 2 + 1.5);
        const badge = group.append('g').attr('class', 'network-badge').attr('transform', `translate(0, ${size / 2 + 12})`);
        const label = displayLogin(node.login);
        badge.append('rect').attr('rx', 8).attr('ry', 8).attr('height', 16).attr('y', -8);
        badge.append('text').attr('text-anchor', 'middle').attr('dy', '0.35em').text(label);
        const textNode = badge.select('text').node();
        const badgeWidth = Math.max(28, (textNode?.getComputedTextLength?.() || label.length * 6) + 12);
        badge.select('rect').attr('width', badgeWidth).attr('x', -badgeWidth / 2);
    };

    const bindInteractions = () => {
        nodeSel.on('pointerenter', function (event, node) {
            highlight(node);
        }).on('pointerleave', () => highlight(null))
            .on('click', (event, node) => {
                event.stopPropagation();
                showPanel(node);
                highlight(node);
            })
            .on('keydown', (event, node) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    showPanel(node);
                    highlight(node);
                }
            });

        linkSel.on('pointerenter', (event, link) => {
            showTooltip(link, event);
            highlight(link.target.center ? link.source : link.target);
        }).on('pointerleave', () => {
            showTooltip(null);
            highlight(null);
        }).on('click', (event, link) => {
            showTooltip(link, event);
        });

        nodeSel.call(drag()
            .on('start', (event, node) => {
                if (! event.active && ! reducedMotion) {
                    simulation.alphaTarget(0.2).restart();
                }
                node.fx = node.x;
                node.fy = node.y;
            })
            .on('drag', (event, node) => {
                node.fx = event.x;
                node.fy = event.y;
            })
            .on('end', (event, node) => {
                if (! event.active) {
                    simulation.alphaTarget(0);
                }
                if (! node.center) {
                    node.fx = null;
                    node.fy = null;
                }
            }));
    };

    const applyGraph = (nextGraph, { animate = true } = {}) => {
        const data = relationshipDataInterface(nextGraph);
        const previous = new Map(nodes.map((node) => [String(node.id), node]));
        nodes = data.nodes.map((node, index) => {
            const degree = node.center ? 'center' : (node.degree || 'direct');
            const existing = previous.get(String(node.id));
            const radius = degree === 'center' ? 0 : (degree === 'secondary' ? 210 : 128);
            const angle = hashAngle(node.id, index);
            return {
                ...node,
                login: displayLogin(node.login),
                degree,
                x: existing?.x ?? (width() / 2 + Math.cos(angle) * radius),
                y: existing?.y ?? (height() / 2 + Math.sin(angle) * radius),
                vx: existing?.vx ?? 0,
                vy: existing?.vy ?? 0,
            };
        });
        const nodeById = new Map(nodes.map((node) => [String(node.id), node]));
        links = data.links
            .map((link) => ({
                ...link,
                source: nodeById.get(String(link.source)) || nodeById.get(String(link.source?.id)),
                target: nodeById.get(String(link.target)) || nodeById.get(String(link.target?.id)) || nodeById.get(String(link.account_id)),
            }))
            .filter((link) => link.source && link.target);

        const centerNode = nodes.find((node) => node.center);
        if (centerNode) {
            centerNode.fx = width() / 2;
            centerNode.fy = height() / 2;
            centerNode.x = width() / 2;
            centerNode.y = height() / 2;
        }

        linkSel = linkLayer.selectAll('g.network-link-group')
            .data(links, (link) => `${link.source.id}:${link.target.id}:${link.degree || 'direct'}`)
            .join(
                (enter) => {
                    const group = enter.append('g').attr('class', 'network-link-group').attr('opacity', animate && ! reducedMotion ? 0 : 1);
                    group.append('line');
                    group.append('line').attr('class', 'network-link-segment');
                    if (animate && ! reducedMotion) {
                        group.transition().duration(220).attr('opacity', 1);
                    }
                    return group;
                },
                (update) => update,
                (exit) => {
                    if (animate && ! reducedMotion) {
                        exit.transition().duration(180).attr('opacity', 0).remove();
                    } else {
                        exit.remove();
                    }
                },
            );
        linkSel.each(function (link) {
            const group = select(this);
            const types = link.relationship_types || [];
            const color = linkColor(link);
            group.select('line')
                .attr('class', `network-link degree-${link.degree || 'direct'} assoc-${link.association || 'inferred'}`)
                .attr('stroke', color)
                .attr('stroke-width', 1 + linkScore(link) * 4)
                .attr('stroke-opacity', link.degree === 'secondary' ? 0.28 : 0.3 + linkScore(link) * 0.65)
                .attr('stroke-dasharray', link.degree === 'secondary' || link.association === 'inferred' ? '5 4' : null);
            const second = types[1] ? TYPE_COLORS[types[1]] : null;
            group.select('line.network-link-segment')
                .attr('stroke', second)
                .attr('stroke-width', second ? 1.4 : 0)
                .attr('stroke-opacity', second ? 0.7 : 0)
                .attr('stroke-dasharray', second ? '3 7' : null);
        });

        nodeSel = nodeLayer.selectAll('g.network-node')
            .data(nodes, (node) => String(node.id))
            .join(
                (enter) => {
                    const group = enter.append('g')
                        .attr('class', (node) => `network-node degree-${node.degree}`)
                        .attr('tabindex', 0)
                        .attr('role', 'button')
                        .attr('opacity', animate && ! reducedMotion ? 0 : 1);
                    group.each(function (node) {
                        drawNode(select(this), node);
                    });
                    if (animate && ! reducedMotion) {
                        group.transition().duration(220).attr('opacity', 1);
                    }
                    return group;
                },
                (update) => update.attr('class', (node) => `network-node degree-${node.degree}`)
                    .attr('aria-label', (node) => `${node.login}, ${node.kind_label || node.kind || 'account'}`),
                (exit) => {
                    if (animate && ! reducedMotion) {
                        exit.transition().duration(180).attr('opacity', 0).remove();
                    } else {
                        exit.remove();
                    }
                },
            );
        nodeSel.attr('aria-label', (node) => `${node.login}, ${node.kind_label || node.kind || 'account'}`);

        if (! simulation) {
            simulation = forceSimulation(nodes);
        } else {
            simulation.nodes(nodes);
        }
        simulation
            .force('link', forceLink(links).id((node) => node.id)
                .distance((link) => {
                    const score = linkScore(link);
                    if (link.degree === 'secondary') {
                        return 150 - score * 40;
                    }
                    return 108 - score * 42;
                })
                .strength((link) => 0.18 + linkScore(link) * 0.55))
            .force('charge', forceManyBody().strength((node) => (node.degree === 'center' ? -420 : -220)))
            .force('collide', forceCollide().radius(collideRadius).iterations(3).strength(0.9))
            .force('center', forceCenter(width() / 2, height() / 2))
            .force('x', forceX(width() / 2).strength(0.04))
            .force('y', forceY(height() / 2).strength(0.04))
            .alphaDecay(reducedMotion ? 0.12 : 0.045)
            .velocityDecay(0.38)
            .on('tick', render);

        bindInteractions();
        if (reducedMotion) {
            simulation.stop();
            for (let i = 0; i < 180; i += 1) {
                simulation.tick();
            }
            render();
        } else if (visible) {
            simulation.alpha(animate ? 0.7 : 0.35).restart();
        } else {
            render();
        }
    };

    applyGraph(graph, { animate: false });

    const observer = new IntersectionObserver((entries) => {
        visible = entries.some((entry) => entry.isIntersecting);
        if (! visible) {
            simulation.stop();
        } else if (! reducedMotion && simulation.alpha() > simulation.alphaMin()) {
            simulation.restart();
        }
    }, { threshold: 0.05 });
    observer.observe(root);

    const zoomBehavior = zoom()
        .scaleExtent([0.45, 3.2])
        .on('zoom', (event) => {
            viewport.attr('transform', event.transform);
        });
    scene.call(zoomBehavior);
    scene.on('dblclick.zoom', null);

    const zoomBy = (factor) => {
        scene.transition().duration(reducedMotion ? 0 : 180).call(zoomBehavior.scaleBy, factor);
    };
    root.querySelector('[data-network-zoom-in]')?.addEventListener('click', () => zoomBy(1.2));
    root.querySelector('[data-network-zoom-out]')?.addEventListener('click', () => zoomBy(0.8));
    root.querySelector('[data-network-reset]')?.addEventListener('click', () => {
        scene.transition().duration(reducedMotion ? 0 : 220).call(zoomBehavior.transform, zoomIdentity);
        nodes.forEach((node, index) => {
            const radius = node.degree === 'center' ? 0 : (node.degree === 'secondary' ? 210 : 128);
            const angle = hashAngle(node.id, index);
            node.fx = null;
            node.fy = null;
            node.x = width() / 2 + Math.cos(angle) * radius;
            node.y = height() / 2 + Math.sin(angle) * radius;
        });
        const centerNode = nodes.find((node) => node.center);
        if (centerNode) {
            centerNode.fx = width() / 2;
            centerNode.fy = height() / 2;
        }
        if (! reducedMotion) {
            simulation.alpha(0.7).restart();
        } else {
            for (let i = 0; i < 120; i += 1) {
                simulation.tick();
            }
            render();
        }
    });
    root.querySelector('[data-network-fullscreen]')?.addEventListener('click', async () => {
        if (document.fullscreenElement) {
            await document.exitFullscreen();
            return;
        }
        if (root.requestFullscreen) {
            await root.requestFullscreen();
        }
    });
    panel?.querySelector('[data-network-panel-close]')?.addEventListener('click', () => {
        panel.hidden = true;
    });

    svg.addEventListener('keydown', (event) => {
        const step = event.shiftKey ? 40 : 18;
        if (event.key === 'ArrowLeft') {
            scene.call(zoomBehavior.translateBy, step, 0);
        } else if (event.key === 'ArrowRight') {
            scene.call(zoomBehavior.translateBy, -step, 0);
        } else if (event.key === 'ArrowUp') {
            scene.call(zoomBehavior.translateBy, 0, step);
        } else if (event.key === 'ArrowDown') {
            scene.call(zoomBehavior.translateBy, 0, -step);
        } else if (event.key === '+' || event.key === '=') {
            zoomBy(1.15);
        } else if (event.key === '-' || event.key === '_') {
            zoomBy(0.85);
        } else if (event.key === 'Escape' && panel) {
            panel.hidden = true;
        } else if (event.key === '0') {
            scene.call(zoomBehavior.transform, zoomIdentity);
        }
    });

    if (! reducedMotion) {
        svg.addEventListener('pointermove', (event) => {
            if (! visible || simulation.alpha() < 0.02) {
                return;
            }
            const rect = svg.getBoundingClientRect();
            const x = ((event.clientX - rect.left) / rect.width) * width();
            const y = ((event.clientY - rect.top) / rect.height) * height();
            nodes.forEach((node) => {
                if (node.center || node.fx != null) {
                    return;
                }
                const dx = node.x - x;
                const dy = node.y - y;
                const dist = Math.hypot(dx, dy);
                if (dist < 90 && dist > 1) {
                    node.vx += (dx / dist) * 0.35;
                    node.vy += (dy / dist) * 0.35;
                }
            });
        });
    }

    const resize = () => {
        svg.setAttribute('viewBox', `0 0 ${width()} ${height()}`);
        svg.setAttribute('height', String(height()));
        const centerNode = nodes.find((node) => node.center);
        if (centerNode) {
            centerNode.fx = width() / 2;
            centerNode.fy = height() / 2;
        }
        simulation.force('center', forceCenter(width() / 2, height() / 2));
        if (! reducedMotion) {
            simulation.alpha(0.3).restart();
        }
    };
    window.addEventListener('resize', resize);

    return {
        simulation,
        update(nextGraph) {
            applyGraph(nextGraph, { animate: true });
        },
        destroy() {
            observer.disconnect();
            simulation.stop();
            window.removeEventListener('resize', resize);
        },
    };
}

const filterParams = (form) => {
    const params = new URLSearchParams();
    const data = new FormData(form);
    const selected = data.getAll('rel[]').concat(data.getAll('rel'));
    if (selected.length === 0) {
        params.set('rel', '__none__');
    } else {
        selected.forEach((value) => params.append('rel[]', value));
    }
    ['min_score', 'degree', 'repository', 'topic', 'from', 'to', 'graph', 'automation'].forEach((key) => {
        const value = data.get(key);
        if (value !== null && String(value) !== '') {
            params.set(key, String(value));
        }
    });
    return params;
};

const renderTable = (graph) => {
    const body = document.querySelector('[data-network-table-body]');
    if (! body) {
        return;
    }
    const edges = graph.edges || [];
    const secondary = graph.secondary || [];
    if (! edges.length && ! secondary.length) {
        body.innerHTML = '<tr><td colspan="8">No stored neighbors match the current filters.</td></tr>';
        return;
    }
    body.innerHTML = edges.map((edge) => {
        const repos = (edge.shared_repositories || []).map((shared) => `${escapeHtml(shared.full_name)} (${shared.center_commits ?? '—'} / ${shared.neighbor_commits} commits, ${escapeHtml(shared.coverage)})`).join('; ');
        const topics = (edge.shared_topics || []).length ? ` · topics ${escapeHtml(edge.shared_topics.join(', '))}` : '';
        const limits = (edge.limitations || []).length ? ` · ${escapeHtml(edge.limitations.join(' '))}` : '';
        return `<tr><td><a href="${escapeHtml(edge.href)}">${escapeHtml(edge.login)}</a></td><td>${escapeHtml(edge.kind_label || '')}</td><td class="tabular">${escapeHtml(edge.score)}</td><td class="tabular">${escapeHtml(edge.shared_repository_count)}</td><td class="tabular">${escapeHtml(edge.issue_interactions)}</td><td class="tabular">${escapeHtml(edge.pull_interactions)}</td><td class="tabular">${escapeHtml(edge.review_interactions)}</td><td>${repos}${topics}${limits}</td></tr>`;
    }).join('') + secondary.map((node) => `<tr><td><a href="${escapeHtml(node.href)}">${escapeHtml(node.login)}</a></td><td colspan="7">Second-degree connection from stored evidence.</td></tr>`).join('');
};

const syncFilterChrome = (graph) => {
    const counts = document.querySelector('[data-network-counts]');
    const coverage = document.querySelector('[data-network-coverage]');
    if (counts) {
        counts.textContent = `Showing ${graph.shown ?? 0} of ${graph.available_direct ?? graph.total_candidates ?? 0} direct connections and ${graph.shown_secondary ?? 0} of ${graph.available_secondary ?? 0} second-degree connections.`;
    }
    if (coverage) {
        coverage.textContent = graph.coverage_note || 'Stored coverage is labeled on each relationship. Missing history is not treated as inactivity.';
    }
    const payload = document.getElementById('relationship-data');
    if (payload) {
        payload.textContent = JSON.stringify(graph);
    }
};

export function mountRelationshipGraphs() {
    document.querySelectorAll('[data-relationship-graph]').forEach((section) => {
        const root = section.querySelector('[data-network-graph]');
        const payload = document.getElementById('relationship-data');
        if (! root || ! payload) {
            return;
        }
        const graph = createRelationshipGraph(root, JSON.parse(payload.textContent));
        const form = section.querySelector('[data-network-filters]');
        const endpoint = section.getAttribute('data-network-endpoint');
        if (! form || ! endpoint || ! graph) {
            return;
        }
        let timer = 0;
        const apply = async () => {
            const params = filterParams(form);
            const url = `${endpoint}?${params.toString()}`;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (! response.ok) {
                    return;
                }
                const next = await response.json();
                graph.update(next);
                renderTable(next);
                syncFilterChrome(next);
                const pageUrl = new URL(window.location.href);
                ['rel', 'rel[]', 'min_score', 'degree', 'repository', 'topic', 'from', 'to'].forEach((key) => pageUrl.searchParams.delete(key));
                params.forEach((value, key) => {
                    if (key === 'graph' || key === 'automation') {
                        return;
                    }
                    pageUrl.searchParams.append(key, value);
                });
                window.history.replaceState({}, '', pageUrl);
            } catch (error) {
                form.submit();
            }
        };
        const schedule = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(apply, 160);
        };
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            apply();
        });
        form.querySelectorAll('input, select').forEach((field) => {
            field.addEventListener('change', schedule);
        });
        form.querySelector('[data-network-filter-reset]')?.addEventListener('click', () => {
            form.querySelectorAll('input[type="checkbox"]').forEach((box) => {
                box.checked = true;
            });
            const minScore = form.querySelector('[name="min_score"]');
            const degree = form.querySelector('[name="degree"]');
            if (minScore) {
                minScore.value = '0';
            }
            if (degree) {
                degree.value = '2';
            }
            ['repository', 'topic', 'from', 'to'].forEach((name) => {
                const field = form.querySelector(`[name="${name}"]`);
                if (field) {
                    field.value = '';
                }
            });
            apply();
        });
    });
}
