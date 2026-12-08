/* Digipreneur QR Studio analytics. */
window.DPQRAnalytics = function (api) {
  'use strict';
  const element = name => document.getElementById('dpqr-report-' + name);
  const range = element('range');
  const csv = element('csv');
  const status = element('status');
  const content = element('data');
  const count = value => Number(value).toLocaleString();
  const platforms = {
    android: 'Android', ios: 'iOS / iPadOS', windows: 'Windows',
    chromeos: 'ChromeOS', macos: 'macOS', linux: 'Linux', other: 'Other / unknown'
  };
  let selected = 0;
  let sequence = 0;
  let report;

  function fillTable(target, headers, rows, emptyMessage) {
    if (!rows.length) {
      target.textContent = emptyMessage;
      return;
    }
    const table = document.createElement('table');
    table.className = 'widefat striped';
    const head = table.createTHead().insertRow();
    headers.forEach(label => {
      const cell = document.createElement('th');
      cell.scope = 'col';
      cell.textContent = label;
      head.append(cell);
    });
    const body = table.createTBody();
    rows.forEach(row => {
      const line = body.insertRow();
      row.forEach(value => {
        const cell = line.insertCell();
        if (value instanceof Node) cell.append(value);
        else cell.textContent = value;
      });
    });
    target.replaceChildren(table);
  }

  function showReport(data) {
    const { code, totals, previous, series, ranked, breakdown } = data;
    const lifetime = data.range === 'lifetime';
    element('scope').textContent = code ? code.title || code.slug : 'All dynamic codes';
    element('all').hidden = !code;
    element('visits').textContent = count(totals.visits);
    element('uniques').textContent = count(totals.uniques);
    const delta = totals.visits - previous;
    element('compare').textContent = previous === null ? '' :
      (delta > 0 ? '+' : delta < 0 ? '−' : '') + count(Math.abs(delta)) +
      ' vs. prior period (' + count(previous) + ' visits)';

    element('trend-title').textContent = lifetime ? 'Monthly visits (UTC)' : 'Daily visits (UTC)';
    const chart = element('chart');
    chart.replaceChildren();
    chart.hidden = !totals.visits;
    const peak = Math.max(1, ...series.map(row => row.visits));
    if (totals.visits) {
      series.forEach(row => {
        const bar = document.createElement('span');
        bar.title = row.period + ' · ' + count(row.visits) + ' visits';
        bar.style.height = (100 * row.visits / peak) + '%';
        chart.append(bar);
      });
    }
    fillTable(element('trend'), [lifetime ? 'Month (UTC)' : 'Date (UTC)', 'Filtered visits', 'Daily unique estimates'],
      series.map(row => [row.period, count(row.visits), count(row.uniques)]), 'No recorded activity.');

    const hours = breakdown.filter(row => /^hour-\d{2}$/.test(row.bucket)).sort((a, b) => a.bucket.localeCompare(b.bucket));
    const os = breakdown.filter(row => Object.hasOwn(platforms, row.bucket)).sort((a, b) => b.visits - a.visits);
    fillTable(element('hours'), ['Hour starting', 'Visits'], hours.map(row => [row.bucket.slice(5) + ':00', count(row.visits)]), 'No hourly data in this range.');
    fillTable(element('platforms'), ['Operating system', 'Visits'], os.map(row => [platforms[row.bucket], count(row.visits)]), 'No operating system data in this range.');
    const detailed = os.reduce((sum, row) => sum + Number(row.visits), 0);
    element('coverage').textContent = detailed < totals.visits ?
      'Breakdowns cover ' + count(detailed) + ' of ' + count(totals.visits) + ' visits in this range.' : '';

    element('ranking').hidden = !!code;
    if (!code) {
      const rows = ranked.map(row => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button-link';
        button.textContent = row.title || row.slug;
        button.addEventListener('click', () => openCode(row.id));
        return [button, count(row.visits)];
      });
      fillTable(element('top'), ['QR code', 'Visits'], rows, 'No dynamic codes recorded visits in this range.');
    }

    status.textContent = data.first ? data.first + ' to ' + data.today + ' UTC · Today in progress' : 'No retained activity yet.';
    content.hidden = false;
    csv.disabled = !totals.visits;
  }

  async function load() {
    const request = ++sequence;
    report = null;
    csv.disabled = true;
    content.hidden = true;
    status.textContent = 'Loading analytics…';
    try {
      const data = await api('analytics', { id: selected, range: range.value });
      if (request !== sequence) return;
      showReport(data);
      report = data;
    } catch (error) {
      if (request === sequence) status.textContent = error.message;
    }
  }

  function openCode(id) {
    selected = id;
    element('all').hidden = !id;
    element('scope').textContent = id ? 'Selected dynamic code' : 'All dynamic codes';
    document.getElementById('dpqr-analytics-title').focus();
    void load();
  }

  range.addEventListener('change', load);
  element('all').addEventListener('click', () => openCode(0));
  csv.addEventListener('click', () => {
    if (!report) return;
    // Date keys and server-generated numeric counts are the only values written to CSV.
    const rows = report.series.map(row => [row.period, row.visits, row.uniques].join(','));
    const header = report.range === 'lifetime' ? 'month_utc' : 'date_utc';
    const blob = new Blob([header + ',filtered_visits,daily_unique_estimates\r\n' + rows.join('\r\n') + '\r\n'], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = 'qr-studio-' + (report.code ? report.code.slug : 'all') + '-' + report.range + '.csv';
    anchor.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  });

  void load();
  return { openCode };
};
