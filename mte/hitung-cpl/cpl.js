// Hitung-CPL · interaksi kecil (tanpa skrip inline, aman untuk CSP)
(function () {
  'use strict';
  document.addEventListener('submit', function (e) {
    var f = e.target;
    var msg = f.getAttribute && f.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); }
  });
  document.querySelectorAll('form[data-autosubmit] select').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });

  // CPL tujuan CPMK: terkunci kecuali pengguna membuka opsinya (MK dengan >1 CPL)
  var unlock = document.querySelector('[data-cpl-unlock]');
  function syncCpl() {
    var on = unlock && unlock.checked;
    document.querySelectorAll('[data-cpl-select]').forEach(function (s) { s.disabled = !on; });
  }
  if (unlock) {
    unlock.addEventListener('change', syncCpl);
    syncCpl();
    unlock.form.addEventListener('submit', function () {
      document.querySelectorAll('[data-cpl-select]').forEach(function (s) { s.disabled = false; });
    });
  }

  var table = document.querySelector('[data-rev-table]');
  if (!table) { return; }
  var body = table.querySelector('tbody');
  var TOTAL = 16;
  function num(v) { var n = parseInt(String(v), 10); return isFinite(n) && n > 0 ? n : 0; }
  function fmt(n, d) { return n.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }); }
  function rows() { return body.querySelectorAll('[data-rev-row]'); }
  function bagiRata() {
    var r = rows(), n = r.length, base = Math.floor(TOTAL / n), sisa = TOTAL - base * n;
    r.forEach(function (row, i) { row.querySelector('[data-rev-input]').value = String(Math.max(1, base + (i < sisa ? 1 : 0))); });
  }
  function update() {
    var r = rows(), sum = 0, bulat = true;
    r.forEach(function (row) {
      var v = row.querySelector('[data-rev-input]').value;
      if (v !== '' && !/^\d+$/.test(String(v))) { bulat = false; }
      sum += num(v);
    });
    r.forEach(function (row, i) {
      row.querySelector('[data-rev-no]').textContent = String(i + 1);
      var p = num(row.querySelector('[data-rev-input]').value);
      row.querySelector('[data-rev-pct]').textContent = sum > 0 ? fmt(100 * p / sum, 2) + '%' : '—';
    });
    var cell = table.querySelector('[data-rev-sum]');
    cell.textContent = 'Σ ' + sum + ' pertemuan' + (sum === TOTAL ? ' ✓' : (sum > TOTAL ? ' (> 16)' : ' (< 16)'));
    cell.className = 'num ' + (sum === TOTAL && bulat ? 'cpl-sum-ok' : 'cpl-sum-warn');
    var f = table.closest('form'); var btn = f && f.querySelector('button[type=submit]');
    if (btn) { btn.disabled = sum > TOTAL || !bulat || sum === 0; }
  }
  body.addEventListener('input', update);
  table.querySelector('[data-rev-add]').addEventListener('click', function () {
    var r = rows();
    var clone = r[r.length - 1].cloneNode(true);
    body.appendChild(clone);
    syncCpl();
    bagiRata(); update();
  });
  table.querySelector('[data-rev-del]').addEventListener('click', function () {
    var r = rows();
    if (r.length > 1) { r[r.length - 1].remove(); bagiRata(); update(); }
  });
  var even = table.querySelector('[data-rev-even]');
  if (even) { even.addEventListener('click', function () { bagiRata(); update(); }); }
  update();
})();
