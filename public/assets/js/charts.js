/*
 * Incrementum chart theme for ApexCharts (v4.7 MIT bundled; works with v4–v8).
 * Charts are declared in HTML - no JS/JSON in content:
 *
 *   <figure class="chart" data-type="area" data-format="percent">
 *     <figcaption><strong>Title</strong> Source / period / disclaimer</figcaption>
 *     <table> first column = X (labels or ISO dates YYYY-MM[-DD]); other columns = series </table>
 *   </figure>
 *
 * data-type:     line | area | column | bar | donut   (default line)
 * data-format:   percent | currency | number          (default number)
 * data-decimals: tooltip decimals                     (default: percent 1, currency 2, number 0)
 * data-height:   px (default 340) · data-stacked · data-log (log Y axis) · data-zoom
 * data-xformat:  tooltip date format for ISO-date tables (default "MMM yyyy"; daily data: "d. M. yyyy")
 * data-ticks:    number of X-axis labels for long category axes (e.g. trading day 1-130)
 * data-scale-toggle: "Linearno | Logaritemsko" buttons above the chart (starts as data-log says)
 * data-highlight-first: bar/column chart with one series - first bar gold (ours), the rest slate (comparisons)
 * Empty cells are gaps: one column per segment (e.g. backtest | actual) draws two joined lines.
 * Scripts (calculators) draw a figure built at runtime with window.Inc.chart(figure); calling it again
 * on a new figure that replaces the old one is the way to update a chart.
 * The table stays in the page (inside "Prikaži podatke") as the accessible, crawlable data source.
 */
(() => {
'use strict';

const C = {
    gold: '#B08A2A', slate: '#4D6070', slateLight: '#8799A5', greyDark: '#5F5E5E', greyLight: '#9E9E9D',
    ink: '#2A3540', line: '#E8ECEF', error: '#A12020',
};
/* Series order: brand accent first, then slate family. Series 3+ get dashes so colour is never the only cue. */
const PALETTE = [C.gold, C.slate, C.slateLight, C.greyDark, C.ink, C.greyLight];
const DASH = [0, 0, 6, 3, 8, 2];

const SL = {
    name: 'sl',
    options: {
        months: ['januar', 'februar', 'marec', 'april', 'maj', 'junij', 'julij', 'avgust', 'september', 'oktober', 'november', 'december'],
        shortMonths: ['jan.', 'feb.', 'mar.', 'apr.', 'maj', 'jun.', 'jul.', 'avg.', 'sep.', 'okt.', 'nov.', 'dec.'],
        days: ['nedelja', 'ponedeljek', 'torek', 'sreda', 'četrtek', 'petek', 'sobota'],
        shortDays: ['ned', 'pon', 'tor', 'sre', 'čet', 'pet', 'sob'],
        toolbar: { exportToSVG: 'Prenesi SVG', exportToPNG: 'Prenesi PNG', exportToCSV: 'Prenesi CSV', menu: 'Meni',
                   selection: 'Izbor', selectionZoom: 'Povečaj izbor', zoomIn: 'Povečaj', zoomOut: 'Pomanjšaj', pan: 'Premikanje', reset: 'Ponastavi' },
    },
};

function loadLib(cb) {
    if (window.ApexCharts) return cb();
    const s = document.createElement('script');
    s.src = '/assets/vendor/apexcharts/apexcharts.min.js';
    s.onload = cb;
    document.head.appendChild(s);
}

const fmt = () => window.Inc.format;
const formatter = (kind, d) => (v) => {
    if (v === null || v === undefined || Number.isNaN(v)) return '';
    if (kind === 'percent') return fmt().percent(v, d);
    if (kind === 'currency') return fmt().currency(v, d);
    return fmt().number(v, d);
};

function readTable(table) {
    const head = [...table.querySelectorAll('thead th')].map((th) => th.textContent.trim());
    const rows = [...table.querySelectorAll('tbody tr')].map((tr) => [...tr.children].map((td) => td.textContent.trim()));
    const isDate = rows.length > 0 && rows.every((r) => /^\d{4}-\d{2}(-\d{2})?$/.test(r[0]));
    return { head, rows, isDate };
}

function build(fig) {
    const table = fig.querySelector('table');
    if (!table || fig.dataset.chartReady) return;
    fig.dataset.chartReady = '1';
    const { head, rows, isDate } = readTable(table);
    const type = fig.dataset.type || 'line';
    const kind = fig.dataset.format || 'number';
    const dec = fig.dataset.decimals !== undefined ? +fig.dataset.decimals : ({ percent: 1, currency: 2 }[kind] ?? 0);
    const axisDec = kind === 'currency' ? 0 : 0;
    const title = fig.querySelector('figcaption strong')?.textContent.trim() || head.slice(1).join(', ');
    const reduce = window.Inc.reduceMotion;

    const canvas = document.createElement('div');
    canvas.className = 'chart-canvas';
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', `${title}. Podatki so v tabeli »Prikaži podatke« pod grafom.`);
    const cap = fig.querySelector('figcaption');
    cap ? cap.after(canvas) : fig.prepend(canvas);
    let scaleBtns = null;
    if (fig.hasAttribute('data-scale-toggle')) {
        const bar = document.createElement('div');
        bar.className = 'chart-scale';
        bar.setAttribute('role', 'group');
        bar.setAttribute('aria-label', 'Merilo osi Y');
        bar.innerHTML = '<button type="button" data-log="0">Linearno</button><button type="button" data-log="1">Logaritemsko</button>';
        canvas.before(bar);
        scaleBtns = [...bar.querySelectorAll('button')];
    }

    // Move the table into a disclosure (kept for accessibility + SEO).
    const details = document.createElement('details');
    details.className = 'chart-data';
    details.innerHTML = '<summary>Prikaži podatke</summary>';
    table.before(details);
    details.appendChild(table);

    const isDonut = type === 'donut' || type === 'pie';
    const parse = (s) => fmt().parse(s);
    let series, extra = {};

    if (isDonut) {
        series = rows.map((r) => parse(r[1]) ?? 0);
        extra = { labels: rows.map((r) => r[0]) };
    } else {
        series = head.slice(1).map((name, i) => ({
            name,
            data: rows.map((r) => {
                const y = parse(r[i + 1]);
                return isDate ? { x: new Date(r[0].length === 7 ? `${r[0]}-01` : r[0]).getTime(), y } : { x: r[0], y };
            }),
        }));
    }

    const apexType = type === 'column' ? 'bar' : type;
    const single = !isDonut && series.length === 1;
    const highlight = single && fig.hasAttribute('data-highlight-first') && (type === 'bar' || type === 'column');
    const opts = {
        chart: {
            type: apexType, height: +(fig.dataset.height || 340), stacked: fig.hasAttribute('data-stacked'),
            fontFamily: 'Inter, system-ui, sans-serif', foreColor: C.slate,
            locales: [SL], defaultLocale: 'sl',
            toolbar: { show: true, tools: { download: true, selection: false, zoom: fig.hasAttribute('data-zoom'), zoomin: false, zoomout: false, pan: false, reset: fig.hasAttribute('data-zoom') } },
            zoom: { enabled: fig.hasAttribute('data-zoom') },
            animations: { enabled: !reduce, speed: 500 },
        },
        series,
        colors: isDonut ? PALETTE : highlight ? rows.map((_, i) => (i === 0 ? C.gold : C.slateLight)) : PALETTE.slice(0, Math.max(series.length, 1)),
        stroke: isDonut ? { width: 2, colors: ['#fff'] } : { width: type === 'column' || type === 'bar' ? 0 : 2.5, curve: 'straight', dashArray: DASH.slice(0, series.length) },
        fill: type === 'area' ? { type: 'gradient', gradient: { shadeIntensity: 0, opacityFrom: .28, opacityTo: .02, stops: [0, 100] } } : { opacity: 1 },
        dataLabels: { enabled: isDonut, formatter: isDonut ? (v) => fmt().percent(v, 0) : undefined, style: { fontSize: '12px', fontWeight: 600 }, dropShadow: { enabled: false } },
        grid: { borderColor: C.line, strokeDashArray: 3, xaxis: { lines: { show: false } } },
        legend: { show: !highlight && (isDonut || series.length > 1), position: isDonut ? 'bottom' : 'top', horizontalAlign: 'left', fontSize: '14px', markers: { size: 6 }, itemMargin: { horizontal: 12 } },
        markers: { size: 0, hover: { size: 5 } },
        tooltip: { theme: 'light', shared: !isDonut && series.length > 1, intersect: false, x: { format: fig.dataset.xformat || 'MMM yyyy' }, y: { formatter: formatter(kind, dec) } },
        xaxis: isDonut ? {} : {
            type: isDate ? 'datetime' : 'category',
            labels: { datetimeUTC: false, rotate: 0, hideOverlappingLabels: true, style: { fontSize: '12px' }, ...(isDate ? { format: 'MMM yy' } : {}),
                      ...(type === 'bar' ? { formatter: formatter(kind, axisDec) } : {}) }, // horizontal bars: values run along X
            ...(fig.dataset.ticks ? { tickAmount: +fig.dataset.ticks } : {}),
            axisBorder: { color: C.line }, axisTicks: { color: C.line },
        },
        yaxis: isDonut ? {} : { logarithmic: fig.hasAttribute('data-log'), forceNiceScale: true,
                 labels: type === 'bar' ? { maxWidth: 220, style: { fontSize: '13px' } } : { formatter: formatter(kind, axisDec), style: { fontSize: '12px' } } },
        plotOptions: {
            bar: { horizontal: type === 'bar', columnWidth: '60%', borderRadius: 0, distributed: highlight,
                   colors: single && !highlight ? { ranges: [{ from: -1e12, to: -1e-12, color: C.error }] } : {} },
            pie: { donut: { size: '62%', labels: { show: true, total: { show: false } } } },
        },
        states: { hover: { filter: { type: 'darken', value: .9 } } },
        responsive: [{ breakpoint: 560, options: { chart: { height: Math.min(+(fig.dataset.height || 340), 280) }, legend: { position: 'bottom' } } }],
        ...extra,
    };
    fig._apex = new window.ApexCharts(canvas, opts); // kept so a script can destroy() it before redrawing
    fig._apex.render();
    if (scaleBtns) {
        const setScale = (log) => {
            scaleBtns.forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.log === '1') === log)));
            fig._apex.updateOptions({ yaxis: { ...opts.yaxis, logarithmic: log } }, false, !reduce);
        };
        scaleBtns.forEach((b) => b.addEventListener('click', () => setScale(b.dataset.log === '1')));
        scaleBtns.forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.log === '1') === fig.hasAttribute('data-log'))));
    }
}

const run = () => loadLib(() => document.querySelectorAll('figure.chart').forEach(build));
/* For scripts: draw a figure.chart created after page load. */
window.Inc.chart = (fig) => loadLib(() => build(fig));
if (document.fonts && document.fonts.ready) document.fonts.ready.then(run); else run();
})();
