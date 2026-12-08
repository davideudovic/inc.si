/*
 * Incrementum calculators. Content holds only a placeholder, the script builds the form:
 *
 *   <div class="calc" data-calc="inflacija"><p>Za izračun potrebujete JavaScript.</p></div>
 *
 * data-calc: inflacija   inflation between two years (SURS data, /assets/data/inflacija-si.json)
 *            kupna-moc   purchasing power of savings after 10/20/30 years
 *            bitcoin     60/40-type portfolio with and without bitcoin (/assets/data/btc-portfolio.json)
 *            pokojnina   pension gap (assumptions below, sources listed on the page)
 * Loaded by site.js after charts.js (charts are figure.chart drawn with window.Inc.chart).
 */
(() => {
'use strict';

const F = window.Inc.format;
const eur = (v) => F.currency(Math.round(v), 0);
const pct = (v, d = 1) => F.percent(v, d);
const num = (v, d = 0) => F.number(v, d);
const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
let uid = 0;
const getJSON = (url) => fetch(url, { credentials: 'same-origin' }).then((r) => { if (!r.ok) throw new Error(url); return r.json(); });

/* ---------- small UI builders ---------- */
function field({ label, value = '', note = '', input }) {
    const id = `calc-${++uid}`;
    return `<div class="calc-field"><label for="${id}"><span>${label}</span><output>${value}</output></label>${input(id)}${note ? `<p class="calc-note">${note}</p>` : ''}</div>`;
}
function seg(name, label, options, current) {
    return `<div class="calc-field"><span class="calc-label">${label}</span><div class="calc-seg" role="group" aria-label="${esc(label)}" data-seg="${name}">`
        + options.map(([v, t]) => `<button type="button" data-value="${v}" aria-pressed="${String(v) === String(current)}">${t}</button>`).join('')
        + '</div></div>';
}
function onSeg(root, name, cb) {
    const g = root.querySelector(`[data-seg="${name}"]`);
    g.addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (!b || b.disabled) return;
        g.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
        cb(b.dataset.value);
    });
}
function metrics(items) {
    return '<dl class="metrics">' + items.map(([t, v, s]) => `<div><dt>${t}</dt><dd>${v}${s ? `<small>${s}</small>` : ''}</dd></div>`).join('') + '</dl>';
}
/** Replace the chart in `slot` with a new figure.chart built from rows. */
function chart(slot, { title, caption = '', head, rows, type = 'line', format = 'currency', height = 300, attrs = '' }) {
    const old = slot.querySelector('figure.chart');
    if (old && old._apex) old._apex.destroy();
    slot.innerHTML = `<figure class="chart" data-type="${type}" data-format="${format}" data-decimals="0" data-height="${height}" ${attrs}>`
        + `<figcaption><strong>${title}</strong> ${caption}</figcaption><table><thead><tr>${head.map((h) => `<th>${h}</th>`).join('')}</tr></thead><tbody>`
        + rows.map((r) => `<tr>${r.map((c) => `<td>${c}</td>`).join('')}</tr>`).join('') + '</tbody></table></figure>';
    window.Inc.chart(slot.querySelector('figure'));
}
const fail = (el) => { el.innerHTML = '<p class="notice notice--error">Podatkov za izračun trenutno ni mogoče naložiti. Poskusite znova pozneje.</p>'; };

/* =====================================================================
   Inflation between two years
   ===================================================================== */
async function inflacija(el) {
    const d = await getJSON('/assets/data/inflacija-si.json');
    const years = Object.keys(d.average).map(Number);
    const first = years[0] - 1, last = years[years.length - 1];
    const opts = (sel) => Array.from({ length: last - first + 1 }, (_, i) => first + i).map((y) => `<option${y === sel ? ' selected' : ''}>${y}</option>`).join('');
    el.innerHTML = `<div class="calc-grid calc-grid--3">
        ${field({ label: 'Znesek (€)', input: (id) => `<input id="${id}" type="number" inputmode="decimal" min="0" step="100" value="1000" data-k="amount">` })}
        ${field({ label: 'Od leta', input: (id) => `<select id="${id}" data-k="from">${opts(2020)}</select>` })}
        ${field({ label: 'Do leta', input: (id) => `<select id="${id}" data-k="to">${opts(last)}</select>` })}
        </div><div class="calc-result" aria-live="polite"></div>`;
    const $ = (k) => el.querySelector(`[data-k="${k}"]`);
    const out = el.querySelector('.calc-result');
    const update = () => {
        const amount = Math.max(0, +$('amount').value || 0); // input values use '.' decimals, not Slovenian format
        let from = +$('from').value, to = +$('to').value;
        if (from > to) [from, to] = [to, from];
        let f = 1;
        for (let y = from + 1; y <= to; y++) f *= 1 + (d.average[y] ?? 0) / 100;
        const n = to - from, total = (f - 1) * 100, avg = n ? (f ** (1 / n) - 1) * 100 : 0;
        const verb = total >= 0 ? 'zvišale' : 'znižale';
        out.innerHTML = `<p class="calc-kicker">Inflacija ${from}–${to}</p><p class="calc-big">${pct(total)}</p>
            <p>${eur(amount)} iz leta ${from} ima v letu ${to} enako kupno moč kot <strong>${eur(amount * f)}</strong>.</p>
            <p>Cene so se od ${from} do ${to} ${verb} za ${pct(Math.abs(total))}${n > 1 ? `, povprečno ${pct(avg)} na leto` : ''}.</p>`;
    };
    el.addEventListener('input', update);
    update();
}

/* =====================================================================
   Purchasing power of savings
   ===================================================================== */
function kupnaMoc(el) {
    const s = { savings: +(el.dataset.savings || 10000), rate: +(el.dataset.rate || 4.5), years: +(el.dataset.years || 20) };
    el.innerHTML = `<div class="calc-cols"><div class="calc-inputs">
        ${field({ label: 'Vaši prihranki (€)', input: (id) => `<input id="${id}" type="number" inputmode="decimal" min="0" step="1000" value="${s.savings}" data-k="savings">` })}
        ${field({ label: 'Pričakovana inflacija', value: pct(s.rate), note: el.dataset.rateNote || '', input: (id) => `<input id="${id}" type="range" min="0" max="15" step="0.1" value="${s.rate}" data-k="rate">` })}
        ${seg('years', 'Obdobje', [[10, '10 let'], [20, '20 let'], [30, '30 let']], s.years)}
        </div><div class="calc-results" aria-live="polite"><div data-out></div><div data-chart></div></div></div>`;
    const out = el.querySelector('[data-out]'), slot = el.querySelector('[data-chart]');
    const update = () => {
        const real = s.savings / (1 + s.rate / 100) ** s.years;
        const loss = (1 - real / (s.savings || 1)) * 100;
        el.querySelector('[data-k="rate"]').previousElementSibling.querySelector('output').textContent = pct(s.rate);
        out.innerHTML = metrics([
            [`Kupna moč čez ${s.years} let`, eur(real), `od današnjih ${eur(s.savings)}`],
            ['Manj kupne moči', pct(loss, 0), `ob ${pct(s.rate)} letne inflacije`],
            ['Stanje na računu', eur(s.savings), 'brez obrestovanja'],
        ]) + `<p>Ob ${num(s.rate, 1)}-odstotni letni inflaciji bi imelo ${eur(s.savings)} brez obrestovanja čez ${s.years} let le še <strong>${eur(real)}</strong> današnje kupne moči. Stanje na računu bi ostalo enako.</p>`;
        chart(slot, {
            title: 'Kupna moč prihrankov', caption: 'V današnjem denarju, brez obrestovanja.',
            head: ['Leto', 'Kupna moč'], format: 'currency', type: 'area', height: 260,
            rows: Array.from({ length: s.years + 1 }, (_, i) => [`${i}. leto`, Math.round(s.savings / (1 + s.rate / 100) ** i)]),
            attrs: 'data-ticks="6"',
        });
    };
    el.addEventListener('input', (e) => { const k = e.target.dataset.k; if (k) { s[k] = Math.max(0, +e.target.value || 0); update(); } });
    onSeg(el, 'years', (v) => { s.years = +v; update(); });
    update();
}

/* =====================================================================
   Bitcoin in a portfolio (port of the incgrowth.eu model)
   ===================================================================== */
const KEYS = ['stocks', 'bonds', 'gold'];
const NAMES = { stocks: 'Delnice', bonds: 'Obveznice', gold: 'Zlato', bitcoin: 'Bitcoin' };
const PRESETS = [['60/40', { stocks: 60, bonds: 40, gold: 0 }, '60 / 40'], ['80/20', { stocks: 80, bonds: 20, gold: 0 }, '80 / 20'],
    ['40/40/20', { stocks: 40, bonds: 40, gold: 20 }, '40 / 40 / 20'], ['100', { stocks: 100, bonds: 0, gold: 0 }, '100 % delnice']];
const START = 10000;

/** Move one slider; the other two share the rest in their current proportion (steps of 5). */
function rebalanceSliders(w, key, value, step = 5) {
    const v = Math.max(0, Math.min(100, Math.round(value / step) * step));
    const others = KEYS.filter((k) => k !== key), rest = 100 - v, sum = w[others[0]] + w[others[1]];
    let a;
    if (sum === 0) a = others[0] === (key === 'bonds' ? 'stocks' : 'bonds') ? rest : 0;
    else a = Math.max(0, Math.min(rest, Math.round((rest * w[others[0]]) / sum / step) * step));
    return { ...w, [key]: v, [others[0]]: a, [others[1]]: rest - a };
}
function withBitcoin(w, btc, mode) {
    if (mode === 'proportional') { const f = (100 - btc) / 100; return { stocks: w.stocks * f, bonds: w.bonds * f, gold: w.gold * f, bitcoin: btc }; }
    return w[mode] < btc ? null : { ...w, [mode]: w[mode] - btc, bitcoin: btc };
}
function simulate(D, w, years, rebal) {
    const startIdx = D.months.length - 1 - years * 12, every = rebal === 'annual' ? 12 : 3;
    const keys = [...KEYS, 'bitcoin'];
    let pos = keys.map((k) => (START * (w[k] || 0)) / 100);
    const values = [START], rets = [];
    for (let i = startIdx, n = 1; i < D.months.length - 1; i++, n++) {
        const before = pos.reduce((a, b) => a + b, 0);
        pos = pos.map((p, j) => p * (1 + D.returns[keys[j]][i]));
        const after = pos.reduce((a, b) => a + b, 0);
        values.push(after); rets.push(after / before - 1);
        if (n % every === 0) pos = keys.map((k) => (after * (w[k] || 0)) / 100);
    }
    return { months: D.months.slice(startIdx), values, rets };
}
function stats(D, r) {
    const n = r.rets.length, end = r.values[r.values.length - 1];
    const cagr = (end / r.values[0]) ** (12 / n) - 1;
    const mean = r.rets.reduce((a, b) => a + b, 0) / n;
    const vol = Math.sqrt(r.rets.reduce((a, b) => a + (b - mean) ** 2, 0) / (n - 1)) * Math.sqrt(12);
    let peak = r.values[0], mdd = 0;
    for (const v of r.values) { peak = Math.max(peak, v); mdd = Math.min(mdd, v / peak - 1); }
    const i0 = D.months.indexOf(r.months[0]), rf = D.euribor.slice(i0, i0 + n);
    const sharpe = (mean * 12 - rf.reduce((a, b) => a + b, 0) / rf.length) / vol;
    return { end, cagr, vol, mdd, sharpe };
}
const MONTHS_GEN = ['januarja', 'februarja', 'marca', 'aprila', 'maja', 'junija', 'julija', 'avgusta', 'septembra', 'oktobra', 'novembra', 'decembra'];
const monthEnd = (ym) => `konca ${MONTHS_GEN[+ym.slice(5, 7) - 1]} ${ym.slice(0, 4)}`;

async function bitcoin(el) {
    const D = await getJSON('/assets/data/btc-portfolio.json');
    const s = { w: { stocks: 60, bonds: 40, gold: 0 }, btc: 5, mode: 'proportional', years: 10, rebal: 'annual' };
    const slider = (k, max = 100, step = 5) => field({ label: k === 'bitcoin' ? 'Delež bitcoina' : NAMES[k], value: '',
        input: (id) => `<input id="${id}" type="range" min="0" max="${max}" step="${step}" data-k="${k}">` });
    el.innerHTML = `<div class="calc-cols"><div class="calc-inputs">
        <p class="calc-kicker">Izhodiščni portfelj</p>
        ${seg('preset', 'Hitra izbira', PRESETS.map(([v, , t]) => [v, t]), '60/40')}
        ${KEYS.map((k) => slider(k)).join('')}
        <p class="calc-note">Ko premaknete en drsnik, se ostala dva sorazmerno prilagodita. Skupaj je vedno 100 %.</p>
        <p class="calc-kicker">Bitcoin</p>
        ${slider('bitcoin', 20, 1)}
        ${seg('mode', 'Bitcoin nadomesti del portfelja', [['proportional', 'Vse sorazmerno'], ['stocks', 'Delnice'], ['bonds', 'Obveznice'], ['gold', 'Zlato']], 'proportional')}
        ${seg('years', 'Obdobje', [[5, '5 let'], [10, '10 let']], 10)}
        ${seg('rebal', 'Uravnoteženje', [['annual', 'Letno'], ['quarterly', 'Četrtletno']], 'annual')}
        </div><div class="calc-results" aria-live="polite"><div data-out></div><div data-chart></div><div data-table></div></div></div>`;
    const $ = (k) => el.querySelector(`[data-k="${k}"]`);
    const setOut = (k, t) => { $(k).previousElementSibling.querySelector('output').textContent = t; };
    const update = () => {
        KEYS.forEach((k) => { $(k).value = s.w[k]; setOut(k, `${s.w[k]} %`); });
        $('bitcoin').value = s.btc; setOut('bitcoin', `${s.btc} %`);
        el.querySelectorAll('[data-seg="mode"] button').forEach((b) => {
            const off = b.dataset.value !== 'proportional' && s.w[b.dataset.value] < s.btc;
            b.disabled = off; b.title = off ? `Delež je manjši od ${s.btc} %` : '';
        });
        if (s.mode !== 'proportional' && s.w[s.mode] < s.btc) {
            s.mode = 'proportional';
            el.querySelectorAll('[data-seg="mode"] button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.value === 'proportional')));
        }
        const wb = withBitcoin(s.w, s.btc, s.mode);
        const a = simulate(D, { ...s.w, bitcoin: 0 }, s.years, s.rebal), b = simulate(D, wb, s.years, s.rebal);
        const A = stats(D, a), B = stats(D, b);
        const label = `Z ${s.btc} % bitcoina`;
        const mix = ['stocks', 'bonds', 'gold', 'bitcoin'].filter((k) => wb[k] > 0).map((k) => `${NAMES[k].toLowerCase()} ${num(wb[k], 1)} %`).join(' · ');
        el.querySelector('[data-out]').innerHTML = metrics([['Brez bitcoina', eur(A.end), `${pct(A.cagr * 100)} na leto`], [label, eur(B.end), `${pct(B.cagr * 100)} na leto`]])
            + `<p>Naložba ${eur(START)} od ${monthEnd(a.months[0])} do ${monthEnd(a.months[a.months.length - 1])}. Sestava z bitcoinom: ${mix}.</p>`;
        chart(el.querySelector('[data-chart]'), {
            title: 'Vrednost portfelja', caption: `${eur(START)} na začetku, mesečne vrednosti v evrih.`,
            head: ['Mesec', 'Brez bitcoina', label], type: 'line', height: 320,
            rows: a.months.map((m, i) => [m, Math.round(a.values[i]), Math.round(b.values[i])]),
        });
        const d = (x, y, f) => { const v = y - x; return (v > 0 ? '+' : v < 0 ? '−' : '') + f(Math.abs(v)); };
        el.querySelector('[data-table]').innerHTML = `<table><thead><tr><th></th><th class="num">Brez bitcoina</th><th class="num">${label}</th><th class="num">Razlika</th></tr></thead><tbody>
            <tr><th>Končna vrednost</th><td class="num">${eur(A.end)}</td><td class="num">${eur(B.end)}</td><td class="num">${d(A.end, B.end, eur)}</td></tr>
            <tr><th>Letni donos</th><td class="num">${pct(A.cagr * 100)}</td><td class="num">${pct(B.cagr * 100)}</td><td class="num">${d(A.cagr * 100, B.cagr * 100, pct)}</td></tr>
            <tr><th>Letna nihajnost</th><td class="num">${pct(A.vol * 100)}</td><td class="num">${pct(B.vol * 100)}</td><td class="num">${d(A.vol * 100, B.vol * 100, pct)}</td></tr>
            <tr><th>Največji padec</th><td class="num">${pct(A.mdd * 100)}</td><td class="num">${pct(B.mdd * 100)}</td><td class="num">${d(A.mdd * 100, B.mdd * 100, pct)}</td></tr>
            <tr><th>Sharpovo razmerje</th><td class="num">${num(A.sharpe, 2)}</td><td class="num">${num(B.sharpe, 2)}</td><td class="num">${d(A.sharpe, B.sharpe, (v) => num(v, 2))}</td></tr>
            </tbody></table>`;
    };
    el.addEventListener('input', (e) => {
        const k = e.target.dataset.k;
        if (k === 'bitcoin') s.btc = +e.target.value;
        else if (KEYS.includes(k)) { s.w = rebalanceSliders(s.w, k, +e.target.value); el.querySelectorAll('[data-seg="preset"] button').forEach((b) => b.setAttribute('aria-pressed', 'false')); }
        update();
    });
    onSeg(el, 'preset', (v) => { s.w = { ...PRESETS.find((p) => p[0] === v)[1] }; update(); });
    onSeg(el, 'mode', (v) => { s.mode = v; update(); });
    onSeg(el, 'years', (v) => { s.years = +v; update(); });
    onSeg(el, 'rebal', (v) => { s.rebal = v; update(); });
    update();
}

/* =====================================================================
   Pension gap (port of the incgrowth.eu model; all amounts in today's money)
   ===================================================================== */
const P = { inflation: 0.0364, equityReturn: 0.066, replacementToday: 0.5703, replacementFull: 0.7054, replacementProjected: 0.33,
    lifeAt65: { m: 18.76, z: 22.09 }, netWage: 1602, year: 2026 };
const statutoryAge = (y) => (y <= 2027 ? 65 : y >= 2035 ? 67 : 65 + (y - 2027) * 0.25);
const earliestAge = (y) => (y <= 2027 ? 60 : y >= 2035 ? 62 : 60 + (y - 2027) * 0.25);
const monthly = (r) => (1 + r) ** (1 / 12) - 1;
const realRate = (r, i) => (1 + r) / (1 + i) - 1;
function fv(pv, pmt, r, years) { const n = Math.round(years * 12), m = monthly(r); return n <= 0 ? pv : Math.abs(m) < 1e-12 ? pv + pmt * n : pv * (1 + m) ** n + pmt * (((1 + m) ** n - 1) / m); }
function annuity(pv, r, years) { const n = Math.round(years * 12), m = monthly(r); return n <= 0 ? 0 : Math.abs(m) < 1e-12 ? pv / n : (pv * m) / (1 - (1 + m) ** -n); }
function pvAnnuity(pmt, r, years) { const n = Math.round(years * 12), m = monthly(r); return n <= 0 ? 0 : Math.abs(m) < 1e-12 ? pmt * n : (pmt * (1 - (1 + m) ** -n)) / m; }
function pmtNeeded(target, pv, r, years) { const n = Math.round(years * 12), m = monthly(r); if (n <= 0) return Math.max(0, target - pv); const grown = pv * (1 + m) ** n; return grown >= target ? 0 : Math.abs(m) < 1e-12 ? (target - grown) / n : ((target - grown) * m) / ((1 + m) ** n - 1); }
function pension(s) {
    const yrs = Math.max(0, s.retire - s.age), retYear = P.year + yrs;
    const payout = Math.max(5, P.lifeAt65[s.sex] + (65 - s.retire));
    const r = realRate(s.ret, P.inflation);
    const wage = s.wage * (1 + s.growth) ** yrs, target = wage * s.target, state = wage * s.repl, gap = Math.max(0, target - state);
    const capital = fv(s.savings, s.monthly, r, yrs), fromCap = annuity(capital, 0, payout);
    const capNeeded = pvAnnuity(gap, 0, payout), monthlyNeeded = pmtNeeded(capNeeded, s.savings, r, yrs), total = state + fromCap;
    return { yrs, payout, wage, target, state, gap, capital, fromCap, capNeeded, monthlyNeeded, total, covered: total >= target - 1,
        statutory: statutoryAge(retYear), earliest: earliestAge(retYear), below: s.retire < earliestAge(retYear), r };
}
function pokojnina(el) {
    const s = { age: 40, retire: 65, sex: 'm', wage: P.netWage, savings: 10000, monthly: 200, target: 0.8, ret: P.equityReturn, growth: 0, repl: P.replacementToday };
    const numIn = (k, min, max, step) => (id) => `<input id="${id}" type="number" inputmode="numeric" min="${min}" max="${max}" step="${step}" value="${s[k]}" data-k="${k}">`;
    const range = (k, min, max, step, scale) => (id) => `<input id="${id}" type="range" min="${min}" max="${max}" step="${step}" value="${Math.round(s[k] * scale)}" data-k="${k}" data-scale="${scale}">`;
    el.innerHTML = `<div class="calc-cols"><div class="calc-inputs">
        <div class="calc-grid">${field({ label: 'Starost', input: numIn('age', 18, 74, 1) })}${field({ label: 'Upokojitev pri', input: numIn('retire', 55, 75, 1) })}</div>
        <p class="calc-warn" data-warn hidden></p>
        ${seg('sex', 'Spol', [['m', 'Moški'], ['z', 'Ženska']], 'm')}
        <p class="calc-note">Vpliva na pričakovano trajanje izplačevanja.</p>
        ${field({ label: 'Neto plača na mesec (€)', note: `Slovensko povprečje ${eur(P.netWage)}.`, input: numIn('wage', 0, 100000, 50) })}
        <div class="calc-grid">${field({ label: 'Prihranki danes (€)', input: numIn('savings', 0, 10000000, 1000) })}${field({ label: 'Mesečno varčevanje (€)', input: numIn('monthly', 0, 100000, 25) })}</div>
        ${field({ label: 'Cilj v pokoju', input: range('target', 50, 100, 5, 100) })}
        ${field({ label: 'Pričakovana donosnost', input: range('ret', 0, 150, 1, 1000) })}
        ${field({ label: 'Realna rast plače', input: range('growth', 0, 20, 1, 1000) })}
        ${field({ label: 'Državna pokojnina', input: range('repl', 0, 75, 1, 100) })}
        <button type="button" class="btn btn-outline" data-reset>Ponastavi</button>
        </div><div class="calc-results" aria-live="polite"><div data-out></div><div data-chart></div></div></div>`;
    const defaults = { ...s };
    const $ = (k) => el.querySelector(`[data-k="${k}"]`);
    const label = (k, t, note) => { const f = $(k).closest('.calc-field'); f.querySelector('output').textContent = t; let n = f.querySelector('.calc-note'); if (note) { if (!n) { n = document.createElement('p'); n.className = 'calc-note'; f.appendChild(n); } n.textContent = note; } };
    const update = () => {
        const t = pension(s);
        label('target', `${Math.round(s.target * 100)} % plače`, `To je ${eur(t.target)} na mesec v današnjem denarju${s.growth > 0 ? ', merjeno od plače ob upokojitvi' : ''}.`);
        label('ret', `${num(s.ret * 100, 1)} % letno`, `Pred inflacijo. Nad njo ostane ${num(t.r * 100, 1)} %, in s tem računa projekcija. Razpršen globalni delniški trg je v evrih od leta 2000 dosegal ${pct(P.equityReturn * 100)} letno${s.ret > 0.124 ? ', v najboljšem desetletju pa 12,4 %. Izbrana stopnja je nad obojim, zato bo projekcija temu ustrezno optimistična.' : '.'}`);
        label('growth', `${num(s.growth * 100, 1)} % letno`, s.growth > 0 ? `Plača ob upokojitvi bi bila ${eur(t.wage)} v današnjem denarju, cilj pa ${eur(t.target)}. Napredovanje cilj dvigne, ne zniža.` : 'Nič pomeni, da plača inflacijo le dohaja. Če realno raste, raste tudi cilj.');
        label('repl', `${num(s.repl * 100, 2)} % plače`, `Danes povprečno ${num(P.replacementToday * 100, 2)} %; s 40 leti dobe ${num(P.replacementFull * 100, 2)} %. Evropska komisija za leto 2050 projicira okoli ${num(P.replacementProjected * 100, 1)} %. Pri višjih plačah je stopnja bistveno nižja, ker je pokojninska osnova navzgor omejena.`);
        const warn = el.querySelector('[data-warn]');
        warn.hidden = !t.below;
        if (t.below) warn.textContent = `Pri ${s.retire} letih se po zakonu ni mogoče starostno upokojiti. Najzgodnejša možnost tistega leta je ${num(t.earliest, t.earliest % 1 ? 2 : 0)} let, in še to s 40 leti pokojninske dobe; sicer ${num(t.statutory, t.statutory % 1 ? 2 : 0)} let.`;
        const msg = t.covered
            ? `Pri ${num(s.monthly)} € na mesec cilj dosežete. Skupaj z državno pokojnino bi imeli <strong>${eur(t.total)}</strong> mesečno, kar je ${Math.round((t.total / t.wage) * 100)} % vaše plače ob upokojitvi.`
            : t.yrs === 0
                ? `Ob upokojitvi še letos bi vrzel zaprl le enkraten znesek <strong>${eur(t.monthlyNeeded)}</strong> poleg obstoječih prihrankov, za mesečno varčevanje ni več časa.`
                : `Za zaprtje vrzeli bi do upokojitve potrebovali <strong>${eur(t.capNeeded)}</strong>, kar pomeni <strong>${eur(t.monthlyNeeded)}</strong> mesečnega varčevanja namesto sedanjih ${eur(s.monthly)}.`;
        el.querySelector('[data-out]').innerHTML = metrics([
            ['Državna pokojnina', eur(t.state), 'na mesec'],
            ['Iz prihrankov', eur(t.fromCap), `${num(t.payout, 1)} let izplačevanja`],
            [t.covered ? 'Presežek' : 'Vrzel', eur(Math.abs(t.total - t.target)), `${t.covered ? 'nad ciljem' : 'do cilja'} ${eur(t.target)}`],
        ]) + `<p class="investment-warning">${msg}</p>`
            + `<p class="calc-note">Zneski so v <strong>današnjem denarju</strong>: ${eur(t.total)} pomeni današnjo kupno moč in ne zneska, ki bo čez ${t.yrs} let dejansko nakazan.</p>`;
        chart(el.querySelector('[data-chart]'), {
            title: 'Rast prihrankov do upokojitve', caption: `V današnjem denarju, ${t.yrs} let varčevanja. Ob upokojitvi ${eur(t.capital)}.`,
            head: ['Starost', 'Prihranki'], type: 'area', height: 260,
            rows: Array.from({ length: t.yrs + 1 }, (_, i) => [`${s.age + i} let`, Math.round(fv(s.savings, s.monthly, t.r, i))]), attrs: 'data-ticks="6"',
        });
    };
    el.addEventListener('change', (e) => { // numbers: commit on change, so typing "4" on the way to "45" doesn't jump
        const k = e.target.dataset.k;
        if (!k || e.target.type === 'range') return;
        const v = +e.target.value || 0, min = +e.target.min, max = +e.target.max;
        s[k] = Math.max(min, Math.min(max, v)); e.target.value = s[k];
        if (k === 'age' && s.retire < s.age) { s.retire = s.age; $('retire').value = s.retire; }
        update();
    });
    el.addEventListener('input', (e) => { const k = e.target.dataset.k; if (k && e.target.type === 'range') { s[k] = +e.target.value / +e.target.dataset.scale; update(); } });
    onSeg(el, 'sex', (v) => { s.sex = v; update(); });
    el.querySelector('[data-reset]').addEventListener('click', () => {
        Object.assign(s, defaults);
        Object.keys(s).forEach((k) => { const i = $(k); if (i) i.value = i.type === 'range' ? Math.round(s[k] * +i.dataset.scale) : s[k]; });
        el.querySelectorAll('[data-seg="sex"] button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.value === 'm')));
        update();
    });
    update();
}

const CALCS = { inflacija, 'kupna-moc': kupnaMoc, bitcoin, pokojnina };
document.querySelectorAll('.calc[data-calc]').forEach((el) => {
    const fn = CALCS[el.dataset.calc];
    if (!fn) return;
    Promise.resolve().then(() => fn(el)).catch(() => fail(el));
});
})();
