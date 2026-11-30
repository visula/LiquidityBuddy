// Payments dashboard: one pie (doughnut) per breakdown. Colours and figures come from the page;
// the legend beside each pie lists every slice's name, share and amount, so colour is never the only cue.
$(document).ready(function () {
    var source = document.getElementById('dashboard-data');

    if (!source || typeof Chart === 'undefined') {
        return;
    }

    var data = JSON.parse(source.textContent);
    var money = function (value) {
        return Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    var charts = {};

    document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
        var key = canvas.getAttribute('data-chart');
        var set = data[key];

        if (!set || !set.values.length) {
            return;
        }

        var total = set.values.reduce(function (a, b) { return a + b; }, 0);

        charts[key] = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: set.labels,
                datasets: [{
                    data: set.values,
                    backgroundColor: set.colors,
                    borderColor: 'rgba(255, 255, 255, 0.95)',
                    borderWidth: 2,
                    hoverOffset: 6,
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                cutout: '62%',
                layout: { padding: 6 },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(31, 35, 48, 0.92)',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: function (context) {
                                var share = total > 0 ? (context.parsed / total * 100).toFixed(1) : '0.0';
                                return ' Rs. ' + money(context.parsed) + ' (' + share + '%)';
                            }
                        }
                    }
                },
                onHover: function (event, elements) {
                    highlight(key, elements.length ? elements[0].index : null);
                }
            }
        });

        canvas.addEventListener('mouseleave', function () { highlight(key, null); });
    });

    // Legend row <-> slice: hovering either one marks the other
    function highlight(key, index) {
        document.querySelectorAll('.lb-pie-legend li[data-chart="' + key + '"]').forEach(function (row) {
            row.classList.toggle('is-active', index !== null && Number(row.getAttribute('data-index')) === index);
        });
    }

    document.querySelectorAll('.lb-pie-legend li').forEach(function (row) {
        var key = row.getAttribute('data-chart');
        var index = Number(row.getAttribute('data-index'));

        row.addEventListener('mouseenter', function () {
            var chart = charts[key];
            if (!chart) { return; }
            chart.setActiveElements([{ datasetIndex: 0, index: index }]);
            chart.tooltip.setActiveElements([{ datasetIndex: 0, index: index }], { x: 0, y: 0 });
            chart.update();
            highlight(key, index);
        });

        row.addEventListener('mouseleave', function () {
            var chart = charts[key];
            if (!chart) { return; }
            chart.setActiveElements([]);
            chart.tooltip.setActiveElements([], { x: 0, y: 0 });
            chart.update();
            highlight(key, null);
        });
    });
});
