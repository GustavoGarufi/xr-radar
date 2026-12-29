import { forceCollide, forceLink, forceManyBody, forceSimulation, forceX, forceY } from 'd3-force';
import { drag } from 'd3-drag';
import { select } from 'd3-selection';
import { zoom, zoomIdentity } from 'd3-zoom';

const TYPE_COLORS = {
    shared_repositories: '#0f5f5c',
    overlapping_commits: '#3d5a80',
    issues: '#8a4b12',
    pulls: '#6b4c9a',
    reviews: '#1b7a3a',
    maintainer_contributor: '#b45309',
    shared_topics: '#0e7490',
};
const INTERACTION_TYPES = ['issues', 'pulls', 'reviews', 'maintainer_contributor'];
const INFERRED_TYPES = ['shared_repositories', 'overlapping_commits', 'shared_topics'];

const nodeSizeFor = (node, canvasWidth) => {
    const narrow = canvasWidth < 520;
    if (node.node_type === 'repository') {
        return narrow ? 40 : 46;
    }
    if (node.center || node.degree === 'center') {
        return narrow ? 58 : 68;
    }
    if (node.degree === 'secondary' || node.degree === 'expanded') {
        return narrow ? 30 : 34;
    }
    return narrow ? 42 : 46;
};
const displayLogin = (login) => {
    const value = String(login || '').trim();
    return value !== '' ? value : 'Unknown account';
};
const initials = (login) => displayLogin(login).slice(0, 2).toUpperCase();
const badgeLabel = (login, narrow = false) => {
    const value = displayLogin(login);
    const limit = narrow ? 13 : 16;
    return value.length > limit ? `${value.slice(0, limit - 1)}…` : value;
};
const estimateBadgeWidth = (login, narrow = false) => Math.max(36, badgeLabel(login, narrow).length * 7.1 + 16);
const linkScore = (link) => Math.max(0, Math.min(1, Number(link.score) || 0));
const primaryType = (link) => (link.relationship_types || [])[0] || '';
const linkColor = (link) => TYPE_COLORS[primaryType(link)] || null;
const nodeKey = (value) => String(value?.id ?? value ?? '');

export const scoreDistance = (score) => {
    const value = Math.max(0, Math.min(1, Number(score) || 0));
    const curved = value ** 0.72;
    if (curved >= 0.82) {
        return 80 - ((curved - 0.82) / 0.18) * 8;
    }
    if (curved >= 0.58) {
        return 130 - ((curved - 0.58) / 0.24) * 50;
    }
    if (curved >= 0.32) {
        return 190 - ((curved - 0.32) / 0.26) * 60;
    }
    return 270 - (curved / 0.32) * 80;
};

export const relationshipDataInterface = (graph) => ({
    nodes: Array.isArray(graph?.nodes) ? graph.nodes : [],
    links: Array.isArray(graph?.links) ? graph.links : (graph?.edges || []).map((edge) => ({
        ...edge,
        source: graph?.center?.id,
        target: edge.account_id,
        degree: 'direct',
    })),
    repositories: Array.isArray(graph?.repository_nodes) ? graph.repository_nodes : (graph?.repositories || []),
    repositoryLinks: Array.isArray(graph?.repository_links) ? graph.repository_links : [],
    center: graph?.center || null,
    filters: graph?.filters || {},
    availableTypes: graph?.available_types || [],
    typeCatalog: graph?.type_catalog || [],
    defaultMode: graph?.default_mode || 'projects',
    expandedRepositories: graph?.expanded_repositories || [],
    limits: graph?.limits || {},
});

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
}[ch]));

const evidenceText = (link) => {
    if (link.kind === 'repository' || String(link.target?.id || link.target).startsWith('repo-')) {
        return link.explanation || `${link.full_name || 'Repository'} · ${link.commits ?? '—'} commits · coverage ${link.coverage || 'unknown'}.`;
    }
    const types = (link.relationship_types || []).join(', ') || 'stored evidence';
    const repos = (link.shared_repositories || [])
        .map((row) => `${row.full_name} (${row.center_commits ?? '—'} / ${row.neighbor_commits} commits, ${row.coverage})`)
        .join('; ');
    const breakdown = Object.entries(link.score_breakdown || {})
        .map(([key, value]) => `${key} ${value}`)
        .join(', ');
    const inferred = (link.relationship_types || []).some((type) => INFERRED_TYPES.includes(type));
    const confirmed = (link.relationship_types || []).some((type) => INTERACTION_TYPES.includes(type));
    const association = confirmed && inferred
        ? 'confirmed public interactions plus inferred similarity'
        : (confirmed ? 'confirmed public interactions' : 'inferred similarity');
    return `${displayLogin(link.login)} · ${association} · ${types}. Shared repositories ${link.shared_repository_count ?? 0}. ${repos || 'No shared commit snapshot.'} Issues ${link.issue_interactions ?? 0}, pull requests ${link.pull_interactions ?? 0}, reviews ${link.review_interactions ?? 0}. Score ${link.score ?? '—'}${breakdown ? ` (${breakdown})` : ''}. ${(link.limitations || []).join(' ')}`.trim();
};

const hasInteraction = (link) => (link.relationship_types || []).some((type) => INTERACTION_TYPES.includes(type))
    || (link.issue_interactions || 0) > 0
    || (link.pull_interactions || 0) > 0
    || (link.review_interactions || 0) > 0;

const onlyInferred = (link) => {
    const types = link.relationship_types || [];
    return types.length > 0 && types.every((type) => INFERRED_TYPES.includes(type));
};

export function createRelationshipGraph(root, graph, options = {}) {
    const svg = root.querySelector(options.canvasSelector || '[data-network-canvas]');
    const tooltip = root.querySelector(options.tooltipSelector || '[data-network-tooltip]');
    const panel = root.querySelector(options.panelSelector || '[data-network-panel]');
    const evidence = document.querySelector(options.evidenceSelector || '[data-relationship-evidence]');
    const evidencePanel = document.querySelector(options.evidencePanelSelector || '[data-network-evidence]');
    const section = root.closest('[data-relationship-graph]') || root;
    if (! svg) {
        return null;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const width = () => Math.max(280, root.clientWidth || 720);
    const height = () => {
        const canvasWidth = width();
        if (canvasWidth < 520) {
            return Math.max(540, Math.round(canvasWidth * 1.72));
        }
        return Math.max(620, Math.min(780, Math.round(canvasWidth * 0.70)));
    };
    const nodeSize = (node) => nodeSizeFor(node, width());
    const isNarrow = () => width() < 520;
    const badgeWidth = (node) => node.badgeWidth || estimateBadgeWidth(node.login || node.full_name, isNarrow());
    const badgeOffset = (node) => ({ x: 0, y: nodeSize(node) / 2 + 16 });
    const collideRadius = (node) => {
        const size = nodeSize(node);
        const offset = badgeOffset(node);
        const crowd = Math.max(0, nodes.length - 10) * 0.7;
        return Math.max(size / 2 + 18 + crowd, badgeWidth(node) / 2 + 8, Math.hypot(offset.x, offset.y) + 12);
    };
    const viewportScale = () => {
        const span = Math.min(width(), height());
        const density = Math.max(1, Math.sqrt(Math.max(nodes.length, 1) / 10));
        return Math.max(0.62, Math.min(1.22, span / 720)) / Math.min(1.25, density);
    };

    svg.setAttribute('viewBox', `0 0 ${width()} ${height()}`);
    svg.setAttribute('width', '100%');
    svg.setAttribute('height', String(height()));

    const scene = select(svg);
    scene.selectAll('*').remove();
    const viewport = scene.append('g').attr('class', 'network-viewport');
    const clusterLayer = viewport.append('g').attr('class', 'network-clusters');
    const linkLayer = viewport.append('g').attr('class', 'network-links');
    const nodeLayer = viewport.append('g').attr('class', 'network-nodes');

    let payload = relationshipDataInterface(graph);
    let mode = payload.defaultMode;
    let hideSecondary = false;
    let nodes = [];
    let links = [];
    let nodeSel = nodeLayer.selectAll('g');
    let linkSel = linkLayer.selectAll('g');
    let clusterSel = clusterLayer.selectAll('ellipse');
    let simulation = null;
    let visible = true;
    let selectedLink = null;
    let selectedNode = null;
    let expandedRepos = new Set((payload.expandedRepositories || []).map(String));

    const bound = (node) => {
        if (node.x == null || node.y == null) {
            return;
        }
        const size = nodeSize(node);
        const pad = Math.max(18, size / 2 + 8);
        node.x = Math.max(pad, Math.min(width() - pad, node.x));
        node.y = Math.max(pad, Math.min(height() - pad - 18, node.y));
    };

    const boundaryDistance = (node, dx, dy) => {
        const dist = Math.hypot(dx, dy) || 1;
        const ux = dx / dist;
        const uy = dy / dist;
        const size = nodeSize(node);
        if (node.node_type === 'repository' || node.node_type === 'organization') {
            const half = size / 2 + 2;
            const tx = Math.abs(ux) > 1e-6 ? half / Math.abs(ux) : Infinity;
            const ty = Math.abs(uy) > 1e-6 ? half / Math.abs(uy) : Infinity;
            return Math.min(tx, ty);
        }
        return size / 2 + 2;
    };

    const endpoint = (from, to) => {
        const dx = to.x - from.x;
        const dy = to.y - from.y;
        const dist = Math.hypot(dx, dy) || 1;
        const radius = boundaryDistance(from, dx, dy);
        return {
            x: from.x + (dx / dist) * radius,
            y: from.y + (dy / dist) * radius,
        };
    };

    const curvePath = (link) => {
        const start = endpoint(link.source, link.target);
        const end = endpoint(link.target, link.source);
        const dx = end.x - start.x;
        const dy = end.y - start.y;
        const dist = Math.hypot(dx, dy) || 1;
        const bend = (link.curve || 0) * Math.min(42, dist * 0.22);
        const cx = (start.x + end.x) / 2 - (dy / dist) * bend;
        const cy = (start.y + end.y) / 2 + (dx / dist) * bend;
        return `M${start.x},${start.y} Q${cx},${cy} ${end.x},${end.y}`;
    };

    const renderClusters = () => {
        if (mode !== 'projects') {
            clusterSel = clusterLayer.selectAll('ellipse').data([]).join('ellipse');
            return;
        }
        const clusters = payload.repositories.map((repo) => {
            const members = links
                .filter((link) => link.kind === 'repository' && (nodeKey(link.target) === String(repo.id) || nodeKey(link.source) === String(repo.id)))
                .map((link) => (nodeKey(link.target) === String(repo.id) ? link.source : link.target));
            const hub = nodes.find((node) => String(node.id) === String(repo.id));
            const points = [hub, ...members].filter(Boolean);
            if (! hub || points.length < 2) {
                return null;
            }
            const distances = members
                .map((node) => Math.hypot(node.x - hub.x, node.y - hub.y))
                .sort((left, right) => left - right);
            const reach = distances[Math.min(distances.length - 1, Math.floor(distances.length * 0.8))] || 72;
            const radius = Math.max(58, Math.min(168, reach + 34));
            return {
                id: repo.id,
                cx: hub.x,
                cy: hub.y,
                rx: radius,
                ry: radius * 0.9,
            };
        }).filter(Boolean);
        clusterSel = clusterLayer.selectAll('ellipse')
            .data(clusters, (cluster) => cluster.id)
            .join('ellipse')
            .attr('class', 'network-cluster')
            .attr('cx', (cluster) => cluster.cx)
            .attr('cy', (cluster) => cluster.cy)
            .attr('rx', (cluster) => cluster.rx)
            .attr('ry', (cluster) => cluster.ry);
    };

    const render = () => {
        nodes.forEach(bound);
        linkSel.selectAll('path.network-link').attr('d', curvePath);
        nodeSel.attr('transform', (node) => `translate(${node.x}, ${node.y})`);
        nodeSel.select('.network-badge').attr('transform', (node) => {
            const offset = badgeOffset(node);
            return `translate(${offset.x}, ${offset.y})`;
        });
        renderClusters();
    };

    const relatedIds = (focus) => {
        const ids = new Set([String(focus.id)]);
        links.forEach((link) => {
            if (String(link.source.id) === String(focus.id) || String(link.target.id) === String(focus.id)) {
                ids.add(String(link.source.id));
                ids.add(String(link.target.id));
            }
        });
        if (focus.node_type !== 'repository') {
            links.forEach((link) => {
                if (link.kind === 'repository' && ids.has(String(link.source.id))) {
                    ids.add(String(link.target.id));
                }
            });
        }
        return ids;
    };

    const highlight = (focus, link = null) => {
        selectedLink = link;
        if (! focus && ! link) {
            if (selectedNode || selectedLink) {
                highlight(selectedNode, selectedLink);
                return;
            }
            nodeSel.classed('is-faded', false).classed('is-active', false);
            linkSel.classed('is-faded', false).classed('is-active', false).raise();
            return;
        }
        const ids = focus ? relatedIds(focus) : new Set([String(link.source.id), String(link.target.id)]);
        nodeSel.classed('is-active', (node) => focus && String(node.id) === String(focus.id))
            .classed('is-faded', (node) => ! ids.has(String(node.id)));
        linkSel.classed('is-active', (item) => {
            if (link) {
                return item === link;
            }
            return String(item.source.id) === String(focus.id) || String(item.target.id) === String(focus.id);
        }).classed('is-faded', (item) => {
            if (link) {
                return item !== link;
            }
            return String(item.source.id) !== String(focus.id) && String(item.target.id) !== String(focus.id);
        });
        linkSel.filter('.is-active').raise();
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
        panel.querySelector('[data-network-panel-login]').textContent = node.full_name || node.login;
        const kind = node.node_type === 'repository'
            ? `Repository${node.language ? ` · ${node.language}` : ''}`
            : `${node.kind_label || node.kind || 'Account'} · ${node.degree === 'center' ? 'Viewed account' : (node.degree === 'secondary' ? 'Second-degree connection' : (node.degree === 'expanded' ? 'Expanded contributor' : 'Direct connection'))}`;
        panel.querySelector('[data-network-panel-meta]').textContent = kind;
        panel.querySelector('[data-network-panel-profile]').setAttribute('href', node.href || '#');
        panel.querySelector('[data-network-panel-recenter]').setAttribute('href', node.node_type === 'repository' ? (node.href || '#') : (node.href || '#'));
        const repoActions = panel.querySelector('[data-network-panel-repo]');
        if (repoActions) {
            const isRepo = node.node_type === 'repository';
            repoActions.hidden = ! isRepo;
            const expandBtn = repoActions.querySelector('[data-network-expand-repo]');
            const collapseBtn = repoActions.querySelector('[data-network-collapse-repo]');
            if (expandBtn) {
                expandBtn.dataset.projectId = String(node.project_id || '');
            }
            if (collapseBtn) {
                collapseBtn.hidden = ! expandedRepos.has(String(node.project_id));
                collapseBtn.dataset.projectId = String(node.project_id || '');
            }
        }
        if (node.node_type === 'repository') {
            const repoLink = links.find((link) => link.kind === 'repository' && (String(link.source.id) === String(node.id) || String(link.target.id) === String(node.id)) && (link.source.center || link.target.center))
                || links.find((link) => link.kind === 'repository' && (String(link.source.id) === String(node.id) || String(link.target.id) === String(node.id)));
            showEvidence(repoLink || {
                kind: 'repository',
                explanation: `${node.full_name}. Coverage ${node.coverage || 'unknown'}. Owner ${node.owner_login || 'unknown'}.`,
                full_name: node.full_name,
                coverage: node.coverage,
            });
            return;
        }
        const developerLink = links.find((link) => link.kind !== 'repository' && ((link.source.center && String(link.target.id) === String(node.id)) || (link.target.center && String(link.source.id) === String(node.id))))
            || links.find((link) => link.kind === 'repository' && (String(link.source.id) === String(node.id) || String(link.target.id) === String(node.id)))
            || links.find((link) => String(link.source.id) === String(node.id) || String(link.target.id) === String(node.id));
        if (developerLink) {
            showEvidence(developerLink);
        }
    };

    const drawNode = (group, node) => {
        const size = nodeSize(node);
        group.append('circle')
            .attr('class', 'network-hit')
            .attr('r', Math.max(size / 2 + 10, badgeWidth(node) / 2 + 4))
            .attr('cy', 10);
        if (node.node_type === 'repository') {
            group.append('rect')
                .attr('class', 'network-repo-body')
                .attr('x', -size / 2)
                .attr('y', -size / 2)
                .attr('width', size)
                .attr('height', size)
                .attr('rx', 10)
                .attr('ry', 10);
            if (node.image_url) {
                const clipId = `repo-clip-${String(node.id).replace(/[^a-zA-Z0-9_-]/g, '')}`;
                group.append('clipPath').attr('id', clipId).append('rect')
                    .attr('x', -size / 2 + 4)
                    .attr('y', -size / 2 + 4)
                    .attr('width', size - 8)
                    .attr('height', size - 8)
                    .attr('rx', 7);
                group.append('image')
                    .attr('href', node.image_url)
                    .attr('x', -size / 2 + 4)
                    .attr('y', -size / 2 + 4)
                    .attr('width', size - 8)
                    .attr('height', size - 8)
                    .attr('clip-path', `url(#${clipId})`)
                    .attr('preserveAspectRatio', 'xMidYMid slice');
            } else {
                group.append('path')
                    .attr('class', 'network-repo-icon')
                    .attr('d', 'M-8,-6 h16 v12 h-16 z M-4,-6 v-3 h8 v3');
            }
        } else {
            const clipId = `avatar-clip-${node.id}`;
            if (node.node_type === 'organization') {
                group.append('clipPath').attr('id', clipId).append('rect')
                    .attr('x', -size / 2).attr('y', -size / 2).attr('width', size).attr('height', size).attr('rx', 10);
            } else {
                group.append('clipPath').attr('id', clipId).append('circle').attr('r', size / 2);
            }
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
            if (node.node_type === 'organization') {
                group.append('rect').attr('class', 'network-ring').attr('x', -size / 2 - 1.5).attr('y', -size / 2 - 1.5).attr('width', size + 3).attr('height', size + 3).attr('rx', 11);
            } else {
                group.append('circle').attr('class', 'network-ring').attr('r', size / 2 + 1.5);
            }
        }
        const offset = badgeOffset(node);
        const badge = group.append('g').attr('class', 'network-badge').attr('transform', `translate(${offset.x}, ${offset.y})`);
        const label = badgeLabel(node.login || node.full_name, isNarrow());
        badge.append('rect').attr('rx', 8).attr('ry', 8).attr('height', node.language ? 28 : 18).attr('y', node.language ? -9 : -9);
        badge.append('text').attr('text-anchor', 'middle').attr('dy', node.language ? '-0.05em' : '0.35em').text(label);
        if (node.language) {
            badge.append('text').attr('class', 'network-repo-meta').attr('text-anchor', 'middle').attr('dy', '1.15em').text(node.language);
        }
        const textNode = badge.select('text').node();
        const measured = Math.max(32, (textNode?.getComputedTextLength?.() || label.length * 7) + 14);
        node.badgeWidth = measured;
        badge.select('rect').attr('width', measured).attr('x', -measured / 2);
    };

    const seedPositions = (nextNodes, nextLinks) => {
        const cx = width() / 2;
        const cy = height() / 2;
        const repos = nextNodes.filter((node) => node.node_type === 'repository');
        repos.forEach((node, index) => {
            const angle = -Math.PI / 2 + (index * 2 * Math.PI) / Math.max(repos.length, 1);
            const radius = 118 * viewportScale();
            node.x = node.x ?? cx + Math.cos(angle) * radius;
            node.y = node.y ?? cy + Math.sin(angle) * radius;
        });
        nextNodes.forEach((node, index) => {
            if (node.center) {
                node.x = cx;
                node.y = cy;
                return;
            }
            if (node.x != null && node.y != null && node.node_type === 'repository') {
                return;
            }
            if (node.x != null && node.y != null && Math.hypot(node.x - cx, node.y - cy) > 8) {
                return;
            }
            const relatedRepos = nextLinks
                .filter((link) => link.kind === 'repository' && (nodeKey(link.source) === String(node.id) || nodeKey(link.target) === String(node.id)))
                .map((link) => nextNodes.find((item) => String(item.id) === (nodeKey(link.source) === String(node.id) ? nodeKey(link.target) : nodeKey(link.source))))
                .filter(Boolean);
            if (relatedRepos.length) {
                node.x = relatedRepos.reduce((sum, repo) => sum + repo.x, 0) / relatedRepos.length + ((index % 5) - 2) * 12;
                node.y = relatedRepos.reduce((sum, repo) => sum + repo.y, 0) / relatedRepos.length + ((index % 3) - 1) * 14;
                return;
            }
            const angle = (index * 2.399) % (Math.PI * 2);
            const radius = (node.degree === 'secondary' ? 230 : 150) * viewportScale();
            node.x = cx + Math.cos(angle) * radius;
            node.y = cy + Math.sin(angle) * radius;
        });
    };

    const projectPayload = () => {
        const developerNodes = payload.nodes
            .filter((node) => ! hideSecondary || node.degree !== 'secondary')
            .map((node) => ({ ...node, node_type: node.node_type || 'developer' }));
        const developerIds = new Set(developerNodes.map((node) => String(node.id)));
        let nextNodes = developerNodes;
        let nextLinks = payload.links
            .filter((link) => developerIds.has(String(link.source?.id ?? link.source)) && developerIds.has(String(link.target?.id ?? link.target ?? link.account_id)))
            .map((link) => ({ ...link, kind: link.kind || 'developer' }));

        if (mode === 'projects') {
            const repoNodes = payload.repositories.map((node) => ({ ...node }));
            const repoIds = new Set(repoNodes.map((node) => String(node.id)));
            const repoLinks = payload.repositoryLinks.filter((link) => developerIds.has(String(link.source)) && repoIds.has(String(link.target)));
            const mediated = new Set();
            repoLinks.forEach((link) => mediated.add(`${link.source}:${link.project_id}`));
            nextLinks = nextLinks.filter((link) => {
                if (! onlyInferred(link)) {
                    return true;
                }
                const shared = (link.shared_repositories || []).map((row) => Number(row.project_id));
                return ! shared.some((projectId) => mediated.has(`${link.source?.id ?? link.source}:${projectId}`) && mediated.has(`${link.target?.id ?? link.target}:${projectId}`));
            });
            nextNodes = [...developerNodes, ...repoNodes];
            nextLinks = [...nextLinks, ...repoLinks];
        } else if (mode === 'interactions') {
            nextLinks = nextLinks.filter((link) => hasInteraction(link));
            const connected = new Set(nextNodes.filter((node) => node.center).map((node) => String(node.id)));
            nextLinks.forEach((link) => {
                connected.add(String(link.source?.id ?? link.source));
                connected.add(String(link.target?.id ?? link.target));
            });
            nextNodes = nextNodes.filter((node) => connected.has(String(node.id)));
        }
        return { nextNodes, nextLinks };
    };

    const clusterForce = () => {
        let simNodes = [];
        const force = (alpha) => {
            if (mode !== 'projects') {
                return;
            }
            const repos = simNodes.filter((node) => node.node_type === 'repository');
            simNodes.forEach((node) => {
                if (node.center || node.node_type === 'repository' || node.fx != null) {
                    return;
                }
                const related = links.filter((link) => link.kind === 'repository' && (String(link.source.id) === String(node.id) || String(link.target.id) === String(node.id)));
                if (! related.length) {
                    return;
                }
                related.forEach((link) => {
                    const repo = String(link.source.id) === String(node.id) ? link.target : link.source;
                    const weight = 0.045 + linkScore(link) * 0.08;
                    node.vx += (repo.x - node.x) * weight * alpha;
                    node.vy += (repo.y - node.y) * weight * alpha;
                });
            });
            for (let i = 0; i < repos.length; i += 1) {
                for (let j = i + 1; j < repos.length; j += 1) {
                    const left = repos[i];
                    const right = repos[j];
                    const dx = right.x - left.x;
                    const dy = right.y - left.y;
                    const dist = Math.hypot(dx, dy) || 1;
                    if (dist < 150) {
                        const push = ((150 - dist) / dist) * 0.08 * alpha;
                        left.vx -= dx * push;
                        left.vy -= dy * push;
                        right.vx += dx * push;
                        right.vy += dy * push;
                    }
                }
            }
        };
        force.initialize = (next) => {
            simNodes = next;
        };
        return force;
    };

    const applyGraph = (nextGraph, { animate = true, keepPositions = true } = {}) => {
        payload = relationshipDataInterface(nextGraph);
        expandedRepos = new Set((payload.expandedRepositories || []).map(String));
        selectedNode = null;
        selectedLink = null;
        if (panel) {
            panel.hidden = true;
        }
        const previous = new Map(nodes.map((node) => [String(node.id), node]));
        const projected = projectPayload();
        nodes = projected.nextNodes.map((node) => {
            const existing = keepPositions ? previous.get(String(node.id)) : null;
            return {
                ...node,
                login: displayLogin(node.login || node.full_name),
                degree: node.center ? 'center' : (node.degree || 'direct'),
                x: existing?.x,
                y: existing?.y,
                vx: existing?.vx ?? 0,
                vy: existing?.vy ?? 0,
                badgeWidth: existing?.badgeWidth,
            };
        });
        const nodeById = new Map(nodes.map((node) => [String(node.id), node]));
        const pairCount = new Map();
        links = projected.nextLinks
            .map((link) => ({
                ...link,
                source: nodeById.get(String(link.source?.id ?? link.source)),
                target: nodeById.get(String(link.target?.id ?? link.target)) || nodeById.get(String(link.account_id)),
            }))
            .filter((link) => link.source && link.target)
            .map((link) => {
                const key = [String(link.source.id), String(link.target.id)].sort().join(':');
                const seen = pairCount.get(key) || 0;
                pairCount.set(key, seen + 1);
                return { ...link, curve: seen === 0 ? 0.18 : (seen % 2 === 0 ? 1 : -1) * (0.35 + seen * 0.12) };
            });

        seedPositions(nodes, links);
        const centerNode = nodes.find((node) => node.center);
        if (centerNode) {
            centerNode.fx = width() / 2;
            centerNode.fy = height() / 2;
            centerNode.x = centerNode.fx;
            centerNode.y = centerNode.fy;
        }

        linkSel = linkLayer.selectAll('g.network-link-group')
            .data(links, (link) => `${link.source.id}:${link.target.id}:${link.kind || 'developer'}:${link.degree || 'direct'}`)
            .join(
                (enter) => {
                    const group = enter.append('g').attr('class', 'network-link-group').attr('opacity', animate && ! reducedMotion ? 0 : 1);
                    group.append('path').attr('fill', 'none');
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
            const color = linkColor(link);
            const score = linkScore(link);
            group.select('path')
                .attr('class', `network-link degree-${link.degree || 'direct'} assoc-${link.association || 'inferred'} kind-${link.kind || 'developer'}`)
                .attr('stroke', color)
                .attr('stroke-width', 1.1 + (score ** 1.15) * 4.4)
                .attr('stroke-opacity', (link.degree === 'secondary' || link.degree === 'peer') ? 0.2 + score * 0.28 : 0.34 + (score ** 0.9) * 0.5)
                .attr('stroke-dasharray', link.degree === 'secondary' || (link.association === 'inferred' && link.kind !== 'repository') ? '5 4' : null);
        });

        nodeSel = nodeLayer.selectAll('g.network-node')
            .data(nodes, (node) => String(node.id))
            .join(
                (enter) => {
                    const group = enter.append('g')
                        .attr('class', (node) => `network-node degree-${node.degree} type-${node.node_type || 'developer'}`)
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
                (update) => update.attr('class', (node) => `network-node degree-${node.degree} type-${node.node_type || 'developer'}`)
                    .attr('aria-label', (node) => `${node.full_name || node.login}, ${node.node_type === 'repository' ? 'repository' : (node.kind_label || node.kind || 'account')}`),
                (exit) => {
                    if (animate && ! reducedMotion) {
                        exit.transition().duration(180).attr('opacity', 0).remove();
                    } else {
                        exit.remove();
                    }
                },
            );
        nodeSel.attr('aria-label', (node) => `${node.full_name || node.login}, ${node.node_type === 'repository' ? 'repository' : (node.kind_label || node.kind || 'account')}`);
        bindInteractions();
        render();

        const scale = viewportScale();
        if (! simulation) {
            simulation = forceSimulation(nodes);
        } else {
            simulation.nodes(nodes);
        }
        simulation
            .force('link', forceLink(links).id((node) => node.id)
                .distance((link) => scoreDistance(link.score) * scale)
                .strength((link) => 0.14 + (linkScore(link) ** 0.85) * 0.52))
            .force('charge', forceManyBody().strength(mode === 'projects' ? -86 : -64).distanceMax(420))
            .force('collide', forceCollide().radius(collideRadius).iterations(3).strength(0.86))
            .force('cluster', clusterForce())
            .force('x', forceX(width() / 2).strength((node) => (node.center ? 0.4 : 0.018)))
            .force('y', forceY(height() / 2).strength((node) => (node.center ? 0.4 : 0.018)))
            .alphaDecay(reducedMotion ? 0.12 : 0.045)
            .velocityDecay(0.38)
            .on('tick', render)
            .on('end', () => {
                simulation.stop();
                render();
            });

        if (reducedMotion) {
            simulation.stop();
            for (let i = 0; i < 180; i += 1) {
                simulation.tick();
            }
            render();
        } else if (visible) {
            simulation.alpha(animate ? 0.85 : 0.4).restart();
        } else {
            render();
        }
    };

    const bindInteractions = () => {
        nodeSel.on('pointerenter', function (event, node) {
            highlight(node);
        }).on('pointerleave', () => highlight(null))
            .on('click', (event, node) => {
                event.stopPropagation();
                selectedNode = node;
                selectedLink = null;
                showPanel(node);
                highlight(node);
            })
            .on('keydown', (event, node) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    selectedNode = node;
                    selectedLink = null;
                    showPanel(node);
                    highlight(node);
                }
            });

        linkSel.on('pointerenter', (event, link) => {
            showTooltip(link, event);
            highlight(link.target.center ? link.source : link.target, link);
        }).on('pointerleave', () => {
            showTooltip(null);
            highlight(null);
        }).on('click', (event, link) => {
            event.stopPropagation();
            selectedLink = link;
            selectedNode = null;
            showTooltip(link, event);
            highlight(link.target.center ? link.source : link.target, link);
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

    applyGraph(graph, { animate: false, keepPositions: false });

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
    const resetView = () => {
        scene.transition().duration(reducedMotion ? 0 : 220).call(zoomBehavior.transform, zoomIdentity);
        hideSecondary = false;
        selectedNode = null;
        selectedLink = null;
        const toggle = root.querySelector('[data-network-toggle-secondary]');
        if (toggle) {
            toggle.textContent = 'Hide second-degree';
        }
        applyGraph({
            ...graph,
            nodes: payload.nodes,
            links: payload.links,
            repository_nodes: payload.repositories,
            repository_links: payload.repositoryLinks,
            expanded_repositories: [...expandedRepos],
            default_mode: mode,
        }, { animate: true, keepPositions: false });
    };
    root.querySelector('[data-network-reset]')?.addEventListener('click', resetView);
    root.querySelector('[data-network-fullscreen]')?.addEventListener('click', async () => {
        if (document.fullscreenElement) {
            await document.exitFullscreen();
            return;
        }
        if (root.requestFullscreen) {
            await root.requestFullscreen();
        }
    });
    root.querySelector('[data-network-toggle-secondary]')?.addEventListener('click', (event) => {
        hideSecondary = ! hideSecondary;
        event.currentTarget.textContent = hideSecondary ? 'Show second-degree' : 'Hide second-degree';
        applyGraph({
            nodes: payload.nodes,
            links: payload.links,
            repository_nodes: payload.repositories,
            repository_links: payload.repositoryLinks,
            center: payload.center,
            default_mode: mode,
            expanded_repositories: [...expandedRepos],
        }, { animate: true, keepPositions: true });
    });
    panel?.querySelector('[data-network-panel-close]')?.addEventListener('click', () => {
        panel.hidden = true;
        selectedNode = null;
        selectedLink = null;
        highlight(null);
    });
    svg.addEventListener('click', (event) => {
        if (event.target !== svg && event.target !== viewport.node()) {
            return;
        }
        selectedNode = null;
        selectedLink = null;
        highlight(null);
    });

    const setMode = (nextMode) => {
        mode = nextMode;
        section.querySelectorAll('[data-network-mode]').forEach((button) => {
            button.setAttribute('aria-selected', button.getAttribute('data-network-mode') === mode ? 'true' : 'false');
        });
        applyGraph({
            nodes: payload.nodes,
            links: payload.links,
            repository_nodes: payload.repositories,
            repository_links: payload.repositoryLinks,
            center: payload.center,
            default_mode: mode,
            expanded_repositories: [...expandedRepos],
        }, { animate: true, keepPositions: true });
    };
    section.querySelectorAll('[data-network-mode]').forEach((button) => {
        button.addEventListener('click', () => setMode(button.getAttribute('data-network-mode') || 'projects'));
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
        } else if (event.key === 'Escape') {
            selectedNode = null;
            selectedLink = null;
            highlight(null);
            if (panel) {
                panel.hidden = true;
            }
        } else if (event.key === '0') {
            scene.call(zoomBehavior.transform, zoomIdentity);
        }
    });

    const resize = () => {
        svg.setAttribute('viewBox', `0 0 ${width()} ${height()}`);
        svg.setAttribute('height', String(height()));
        nodeSel.each(function () {
            select(this).selectAll('*').remove();
        });
        nodeSel.each(function (node) {
            drawNode(select(this), node);
        });
        const centerNode = nodes.find((node) => node.center);
        if (centerNode) {
            centerNode.fx = width() / 2;
            centerNode.fy = height() / 2;
        }
        if (! reducedMotion) {
            simulation.alpha(0.3).restart();
        } else {
            render();
        }
    };
    window.addEventListener('resize', resize);

    return {
        simulation,
        update(nextGraph) {
            graph = nextGraph;
            applyGraph(nextGraph, { animate: true, keepPositions: true });
        },
        setExpanded(nextGraph) {
            graph = nextGraph;
            applyGraph(nextGraph, { animate: true, keepPositions: true });
        },
        destroy() {
            observer.disconnect();
            simulation.stop();
            window.removeEventListener('resize', resize);
        },
    };
}

const filterParams = (form, extra = {}) => {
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
    Object.entries(extra).forEach(([key, value]) => {
        if (value !== null && value !== undefined && String(value) !== '') {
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
        let expandedRepos = [];
        const apply = async (extra = {}) => {
            const params = filterParams(form, extra);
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
                    if (key === 'graph' || key === 'automation' || key === 'expand_repo') {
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
            timer = window.setTimeout(() => apply(expandedRepos.length ? { expand_repo: expandedRepos.join(',') } : {}), 160);
        };
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            apply(expandedRepos.length ? { expand_repo: expandedRepos.join(',') } : {});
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
            expandedRepos = [];
            apply();
        });
        section.querySelector('[data-network-expand-repo]')?.addEventListener('click', (event) => {
            const projectId = event.currentTarget.dataset.projectId;
            if (! projectId) {
                return;
            }
            if (! expandedRepos.includes(projectId)) {
                expandedRepos.push(projectId);
            }
            apply({ expand_repo: expandedRepos.join(',') });
        });
        section.querySelector('[data-network-collapse-repo]')?.addEventListener('click', (event) => {
            const projectId = event.currentTarget.dataset.projectId;
            expandedRepos = expandedRepos.filter((id) => id !== projectId);
            apply(expandedRepos.length ? { expand_repo: expandedRepos.join(',') } : {});
        });
    });
}
