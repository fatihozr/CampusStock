/**
 * Genel yönetici panosu: sayaç animasyonu ve grafikler.
 * Grafik verisi sunucudan canvas'ın data-labels ve data-values özniteliklerinde gelir.
 */

// Tükenmez mavisi: açık ve koyu zeminde okunan ara ton (defter.css --tukenmez ailesi).
const PRIMARY_COLOR = '#4a6bd1';
const TOOLTIP = { padding: 12, cornerRadius: 8, backgroundColor: 'rgba(43, 42, 51, 0.94)' };

/** Eksen yazısı ve ızgara rengi panelin açık/koyu temasına göre (style.css ile aynı tonlar). */
function chartColors() {
    const dark = document.documentElement.getAttribute('data-theme') === 'dark';
    return dark
        ? { text: '#bcb8c4', grid: 'rgba(255, 255, 255, 0.08)' }
        : { text: '#5d5a66', grid: 'rgba(0, 0, 0, 0.05)' };
}

/** Tema değişince çizili grafiklerin eksen ve ızgara renklerini yeniden boyar (sayfa yenilenmeden). */
function watchThemeForCharts() {
    new MutationObserver(() => {
        const colors = chartColors();
        Chart.defaults.color = colors.text;
        Object.values(Chart.instances).forEach((chart) => {
            Object.values(chart.options.scales || {}).forEach((scale) => {
                scale.ticks = { ...scale.ticks, color: colors.text };
                if (scale.grid && scale.grid.display !== false) scale.grid.color = colors.grid;
            });
            chart.update('none');
        });
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
}

function readJsonAttribute(element, name) {
    try {
        const value = JSON.parse(element.getAttribute(name) || '[]');
        return Array.isArray(value) ? value : [];
    } catch {
        return [];
    }
}

function animateCounters() {
    document.querySelectorAll('.counter-up').forEach((counter) => {
        const target = Number(counter.getAttribute('data-count')) || 0;
        const increment = target / (1500 / 16);
        let current = 0;

        const step = () => {
            current += increment;
            if (current < target) {
                counter.innerText = Math.ceil(current).toLocaleString('tr-TR');
                requestAnimationFrame(step);
            } else {
                counter.innerText = target.toLocaleString('tr-TR');
            }
        };

        if (target > 0) step();
    });
}

function drawTrendChart(canvas) {
    const context = canvas.getContext('2d');
    const gradient = context.createLinearGradient(0, 0, 0, 400);
    gradient.addColorStop(0, 'rgba(74, 107, 209, 0.35)');
    gradient.addColorStop(1, 'rgba(74, 107, 209, 0.0)');

    new Chart(context, {
        type: 'line',
        data: {
            labels: readJsonAttribute(canvas, 'data-labels'),
            datasets: [{
                label: 'Hareket Sayısı',
                data: readJsonAttribute(canvas, 'data-values'),
                borderColor: PRIMARY_COLOR,
                backgroundColor: gradient,
                borderWidth: 3,
                pointBackgroundColor: '#FFFFFF',
                pointBorderColor: PRIMARY_COLOR,
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: TOOLTIP },
            scales: {
                y: { beginAtZero: true, border: { display: false }, grid: { borderDash: [4, 4], color: chartColors().grid } },
                x: { border: { display: false }, grid: { display: false } }
            },
            animation: { duration: 2000, easing: 'easeOutQuart' }
        }
    });
}

function drawCategoryChart(canvas) {
    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: readJsonAttribute(canvas, 'data-labels'),
            datasets: [{
                label: 'Ürün Sayısı',
                data: readJsonAttribute(canvas, 'data-values'),
                backgroundColor: PRIMARY_COLOR,
                borderRadius: 6,
                barPercentage: 0.6
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: TOOLTIP },
            scales: {
                x: { beginAtZero: true, border: { display: false }, grid: { color: chartColors().grid } },
                y: { border: { display: false }, grid: { display: false } }
            },
            animation: { duration: 1500 }
        }
    });
}

// Kırtasiye karşılaştırması: aylık ciro (₺), ciroya göre sıralı. Değerler tabloda da yazılı.
function drawComparisonChart(canvas) {
    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: readJsonAttribute(canvas, 'data-labels'),
            datasets: [{
                label: 'Ciro (₺)',
                data: readJsonAttribute(canvas, 'data-values'),
                backgroundColor: PRIMARY_COLOR,
                borderRadius: 6,
                barPercentage: 0.6
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    ...TOOLTIP,
                    callbacks: { label: (item) => `${Number(item.raw).toLocaleString('tr-TR', { minimumFractionDigits: 2 })} ₺` }
                }
            },
            scales: {
                x: { beginAtZero: true, border: { display: false }, grid: { color: chartColors().grid } },
                y: { border: { display: false }, grid: { display: false } }
            },
            animation: { duration: 1200 }
        }
    });
}

animateCounters();

if (typeof Chart !== 'undefined') {
    Chart.defaults.color = chartColors().text;
    watchThemeForCharts();

    const comparisonCanvas = document.getElementById('comparisonChart');
    if (comparisonCanvas) drawComparisonChart(comparisonCanvas);

    const trendCanvas = document.getElementById('trendChart');
    if (trendCanvas) drawTrendChart(trendCanvas);

    const categoryCanvas = document.getElementById('categoryChart');
    if (categoryCanvas) drawCategoryChart(categoryCanvas);
}
