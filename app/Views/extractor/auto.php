<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Auto Extractor</title>
    <style>
        :root {
            --bg: #f6f7f9;
            --card: #fff;
            --tx: #1b1f24;
            --mut: #6b7280;
            --bd: #e2e5ea;
            --ok: #16a34a;
            --warn: #d97706;
            --bad: #dc2626;
            --pri: #2563eb
        }

        @media (prefers-color-scheme:dark) {
            :root {
                --bg: #111418;
                --card: #1a1f26;
                --tx: #e8eaed;
                --mut: #9aa3af;
                --bd: #2c333d
            }
        }

        * {
            box-sizing: border-box
        }

        body {
            margin: 0;
            font: 14px/1.5 system-ui, sans-serif;
            background: var(--bg);
            color: var(--tx);
            padding: 20px
        }

        .wrap {
            max-width: 860px;
            margin: 0 auto
        }

        h1 {
            font-size: 20px;
            margin: 0 0 4px
        }

        p.sub {
            color: var(--mut);
            margin: 0 0 16px
        }

        .card {
            background: var(--card);
            border: 1px solid var(--bd);
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 14px
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 10px
        }

        .stat {
            border: 1px solid var(--bd);
            border-radius: 8px;
            padding: 10px
        }

        .stat b {
            display: block;
            font-size: 20px
        }

        .stat span {
            color: var(--mut);
            font-size: 12px
        }

        label {
            display: block;
            font-size: 12px;
            color: var(--mut);
            margin-bottom: 3px
        }

        input,
        select {
            width: 100%;
            padding: 8px;
            border: 1px solid var(--bd);
            border-radius: 6px;
            background: var(--bg);
            color: var(--tx)
        }

        .row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px;
            margin-top: 12px
        }

        button {
            padding: 9px 16px;
            border: 0;
            border-radius: 6px;
            background: var(--pri);
            color: #fff;
            cursor: pointer;
            font-weight: 600
        }

        button.sec {
            background: transparent;
            color: var(--tx);
            border: 1px solid var(--bd)
        }

        .sw {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 15px;
            font-weight: 600
        }

        .sw input {
            width: auto
        }

        .pill {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 99px;
            font-size: 12px;
            font-weight: 600
        }

        .on {
            background: #16a34a22;
            color: var(--ok)
        }

        .off {
            background: #dc262622;
            color: var(--bad)
        }

        .wait {
            background: #d9770622;
            color: var(--warn)
        }

        .rule {
            color: var(--mut);
            font-size: 13px;
            margin: 6px 0 0;
            padding-left: 18px
        }

        #msg {
            margin-top: 10px;
            font-size: 13px
        }
    </style>
</head>

<body>
    <div class="wrap">
        <h1>Auto Extractor</h1>
        <p class="sub">Mencari email otomatis tanpa perlu memilih kontak satu per satu.</p>

        <div class="card">
            <div class="grid">
                <div class="stat"><span>Worker</span><b id="sWorker">-</b></div>
                <div class="stat"><span>Menunggu dicari</span><b id="sWait">-</b></div>
                <div class="stat"><span>Job aktif</span><b id="sJob">-</b></div>
                <div class="stat"><span>Token hari ini</span><b id="sTok">-</b></div>
            </div>
            <ul class="rule">
                <li>Dicari otomatis bila: <b>email kosong</b>, <b>website ada</b>, dan <b>last check kosong atau lebih dari <span id="rDays">30</span> hari</b>.</li>
                <li>Kontak yang sudah punya email, atau tidak punya website, dilewati.</li>
                <li>Data baru di perusahaan / email / website / no HP terdeteksi pada pemindaian berikutnya.</li>
            </ul>
            <p style="margin:10px 0 0;color:var(--mut)">Terakhir: <span id="sLast">-</span></p>
        </div>

        <div class="card">
            <label class="sw"><input type="checkbox" id="enabled"> Aktifkan Auto Extractor</label>
            <div class="row">
                <div><label>API key Gemini <span id="keyInfo"></span></label><input type="password" id="api_key" placeholder="kosongkan = pakai key tersimpan / .env"></div>
                <div><label>Model</label><select id="model"></select></div>
                <div><label>Maks. kontak per job</label><input type="number" id="max_per_job" min="1"></div>
                <div><label>Ukuran batch</label><input type="number" id="batch_size" min="1"></div>
                <div><label>Jeda antar kontak (detik)</label><input type="number" id="delay_seconds" min="2"></div>
                <div><label>Jeda antar batch (menit)</label><input type="number" id="batch_interval_min" min="0.05" step="0.05"></div>
                <div><label>Batas token per job</label><input type="number" id="token_limit" min="1000"></div>
                <div><label>Batas token harian (0 = tanpa batas)</label><input type="number" id="daily_limit" min="0"></div>
                <div><label>Coba ulang yang gagal setelah (jam)</label><input type="number" id="retry_hours" min="1"></div>
                <div><label>Pindai data baru tiap (detik)</label><input type="number" id="scan_seconds" min="10"></div>
            </div>
            <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">
                <button id="btnSave">Simpan</button>
                <button class="sec" id="btnRun">Pindai sekarang</button>
                <button class="sec" id="btnDelKey">Hapus API key tersimpan</button>
            </div>
            <div id="msg"></div>
        </div>
    </div>

    <script>
        const API = '<?= base_url('extractor/api/auto') ?>';
        const $ = id => document.getElementById(id);
        const FIELDS = ['max_per_job', 'batch_size', 'delay_seconds', 'batch_interval_min', 'token_limit', 'daily_limit', 'retry_hours', 'scan_seconds'];
        let loaded = false;

        function say(t, bad) {
            const m = $('msg');
            m.textContent = t;
            m.style.color = bad ? 'var(--bad)' : 'var(--ok)';
        }

        function fmt(n) {
            return Number(n || 0).toLocaleString('id-ID');
        }

        async function call(url, body) {
            const r = await fetch(url, body === undefined ? {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            } : {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            });
            const j = await r.json().catch(() => ({
                error: 'Respons tidak valid'
            }));
            if (!r.ok) throw new Error(j.error || ('HTTP ' + r.status));
            return j;
        }

        async function refresh(fillForm) {
            try {
                const d = await call(API);
                $('sWorker').innerHTML = d.worker ? '<span class="pill on">Aktif</span>' : '<span class="pill off">Belum aktif</span>';
                $('sWait').textContent = fmt(d.menunggu);
                $('sJob').textContent = d.job_aktif ? ('#' + d.job_aktif.id_extract_job + ' (' + d.job_aktif.processed_count + '/' + d.job_aktif.total + ')') : 'Tidak ada';
                $('sTok').textContent = fmt(d.token_hari_ini);
                $('rDays').textContent = d.stale_days;
                const s = d.settings;
                $('sLast').textContent = s.last_run_at ? (s.last_run_at + ' - ' + (s.last_message || '')) : 'Belum pernah berjalan';
                $('keyInfo').textContent = d.has_key ? '(sudah ada)' : '(belum ada, hanya regex)';
                if (!loaded || fillForm) {
                    const sel = $('model');
                    sel.innerHTML = '<option value="">(default)</option>';
                    (d.models || []).forEach(m => {
                        const o = document.createElement('option');
                        o.value = o.textContent = m;
                        sel.appendChild(o);
                    });
                    sel.value = s.model || '';
                    $('enabled').checked = Number(s.enabled) === 1;
                    FIELDS.forEach(f => $(f).value = s[f]);
                    loaded = true;
                }
            } catch (e) {
                say(e.message, true);
            }
        }

        function payload(extra) {
            const p = {
                enabled: $('enabled').checked ? 1 : 0,
                model: $('model').value,
                api_key: $('api_key').value
            };
            FIELDS.forEach(f => p[f] = $(f).value);
            return Object.assign(p, extra || {});
        }

        $('btnSave').onclick = async () => {
            try {
                await call(API, payload());
                $('api_key').value = '';
                say('Pengaturan disimpan');
                refresh(true);
            } catch (e) {
                say(e.message, true);
            }
        };
        $('btnDelKey').onclick = async () => {
            if (!confirm('Hapus API key yang tersimpan untuk Auto Extractor?')) return;
            try {
                await call(API, payload({
                    hapus_key: 1
                }));
                say('API key dihapus');
                refresh(true);
            } catch (e) {
                say(e.message, true);
            }
        };
        $('btnRun').onclick = async () => {
            try {
                const r = await call(API + '/jalan', {});
                say(r.created ? ('Job #' + r.job_id + ' dibuat: ' + r.queued + ' kontak') : r.reason, !r.created && false);
                refresh(false);
            } catch (e) {
                say(e.message, true);
            }
        };

        refresh(true);
        setInterval(() => refresh(false), 5000);
    </script>
</body>

</html>