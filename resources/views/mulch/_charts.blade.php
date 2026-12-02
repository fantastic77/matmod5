{{-- Shared chart helpers: grayscale-friendly palette and line chart factory --}}
<script>
const PALETTE = ['#1f2937','#2563eb','#dc2626','#059669','#d97706','#7c3aed','#db2777','#0891b2','#65a30d','#6b7280'];
function lineChart(id, datasets, xTitle, yTitle, opts = {}) {
    return new Chart(document.getElementById(id), {
        type: 'line',
        data: { datasets: datasets.map((d, i) => Object.assign({
            borderColor: PALETTE[i % PALETTE.length], backgroundColor: PALETTE[i % PALETTE.length],
            borderWidth: 1.8, pointRadius: 0, tension: 0, parsing: false }, d)) },
        options: Object.assign({
            responsive: true, maintainAspectRatio: false, animation: false,
            interaction: { mode: 'nearest', intersect: false },
            scales: {
                x: Object.assign({ type: 'linear', title: { display: true, text: xTitle } }, opts.x || {}),
                y: Object.assign({ title: { display: true, text: yTitle } }, opts.y || {}),
            },
            plugins: { legend: { labels: { boxWidth: 14 } } },
        }, opts.root || {}),
    });
}
const xy = (rows, i, j) => rows.filter(r => r[j] !== null).map(r => ({ x: r[i], y: r[j] }));
</script>
