import Chart from 'chart.js/auto';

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
