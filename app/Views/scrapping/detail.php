<?= $this->extend('scrapping/layout') ?>

<?= $this->section('title') ?>Tabel Hasil Data #<?= $job['id_job'] ?> | <?= esc($job['excel_filename'] ?: $job['source_slug']) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<style>
    .breadcrumb-nav {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.825rem;
        color: var(--text-muted);
        margin-bottom: 1.25rem;
    }

    .breadcrumb-nav a {
        display: inline-flex;
        align-items: center;
        gap: 0.38rem;
        color: var(--primary);
        text-decoration: none;
        font-weight: 700;
        transition: var(--transition);
    }

    .breadcrumb-nav a:hover {
        color: var(--primary-hover);
        text-decoration: underline;
    }

    /* Header Summary Bento Card */
    .summary-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        padding: 1.6rem 1.75rem;
        margin-bottom: 1.5rem;
        box-shadow: var(--shadow-sm);
    }

    .summary-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1.25rem;
        flex-wrap: wrap;
        padding-bottom: 1.35rem;
        border-bottom: 1px solid #F1F5F9;
    }

    .summary-title-area {
        flex: 1;
        min-width: 280px;
    }

    .summary-badges {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 0.65rem;
        flex-wrap: wrap;
    }

    .summary-title {
        font-size: 1.2rem;
        font-weight: 800;
        color: var(--text-main);
        word-break: break-all;
        line-height: 1.35;
        letter-spacing: -0.02em;
    }

    .summary-slug {
        font-size: 0.775rem;
        color: var(--text-muted);
        margin-top: 0.3rem;
    }

    .summary-actions {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        flex-wrap: wrap;
    }

    /* 4 Kartu Ringkasan KPI dengan Aksen Warna Lembut (MODUL 5.2) */
    .metrics-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
        margin-top: 1.35rem;
    }

    @media (max-width: 1024px) {
        .metrics-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 600px) {
        .metrics-grid {
            grid-template-columns: 1fr;
        }
    }

    .metric-card {
        background: #F8FAFC;
        border: 1px solid var(--border-solid);
        border-radius: 14px;
        padding: 1rem 1.15rem;
        display: flex;
        align-items: center;
        gap: 0.9rem;
        min-width: 0;
        transition: var(--transition);
    }

    .metric-card:hover {
        background: #FFFFFF;
        box-shadow: var(--shadow-sm);
    }

    .metric-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .metric-icon svg {
        width: 20px;
        height: 20px;
    }

    .metric-icon.blue { background: #EFF6FF; color: #2563EB; }
    .metric-icon.indigo { background: #EEF2FF; color: #4F46E5; }
    .metric-icon.emerald { background: #ECFDF5; color: #10B981; }
    .metric-icon.amber { background: #FFFBEB; color: #D97706; }

    .metric-body {
        flex: 1;
        min-width: 0;
    }

    .metric-label {
        font-size: 0.72rem;
        color: var(--text-muted);
        font-weight: 700;
    }

    .metric-value {
        font-family: 'JetBrains Mono', monospace;
        font-size: 1.15rem;
        font-weight: 800;
        color: var(--text-main);
        margin-top: 0.15rem;
        line-height: 1.25;
        font-variant-numeric: tabular-nums;
    }

    .metric-value.filename {
        font-size: 0.8rem;
        font-weight: 600;
        color: #047857;
        margin-top: 0.22rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        display: block;
    }

    /* Preview Table Bento Card */
    .preview-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-sm);
        overflow: hidden;
    }

    .table-toolbar {
        padding: 1.05rem 1.5rem;
        border-bottom: 1px solid #F1F5F9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        flex-wrap: wrap;
        background: #FFFFFF;
    }

    .toolbar-left {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex: 1;
        min-width: 260px;
    }

    .toolbar-right {
        display: flex;
        align-items: center;
        gap: 0.8rem;
        flex-wrap: wrap;
    }

    .search-box {
        position: relative;
        flex: 1;
        max-width: 380px;
    }

    .search-input {
        width: 100%;
        height: 40px;
        padding: 0 0.9rem 0 2.35rem;
        font-size: 0.84rem;
        border: 1px solid var(--border-solid);
        border-radius: 10px;
        outline: none;
        background: #F8FAFC;
        color: var(--text-main);
        font-family: inherit;
        transition: var(--transition);
    }

    .search-input:focus {
        background: #FFFFFF;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .search-icon {
        position: absolute;
        left: 0.8rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-sub);
        display: flex;
        align-items: center;
        pointer-events: none;
    }

    .search-icon svg {
        width: 16px;
        height: 16px;
    }

    .select-limit {
        height: 40px;
        padding: 0 0.85rem;
        font-size: 0.825rem;
        font-weight: 600;
        border: 1px solid var(--border-solid);
        border-radius: 10px;
        background: #F8FAFC;
        color: var(--text-main);
        font-family: inherit;
        outline: none;
        cursor: pointer;
        transition: var(--transition);
    }

    .select-limit:focus {
        background: #FFFFFF;
        border-color: var(--primary);
    }

    .table-responsive {
        overflow-x: auto;
        max-height: 680px;
    }

    .preview-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.835rem;
        text-align: left;
    }

    .preview-table th {
        background-color: #1E3A8A;
        color: #FFFFFF;
        padding: 0.82rem 1.05rem;
        font-weight: 700;
        font-size: 0.775rem;
        letter-spacing: 0.01em;
        white-space: nowrap;
        position: sticky;
        top: 0;
        z-index: 10;
        cursor: pointer;
        user-select: none;
        border-bottom: 1px solid rgba(255, 255, 255, 0.12);
    }

    .preview-table th:hover {
        background-color: #1D4ED8;
    }

    .preview-table th .th-inner {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }

    .preview-table th .sort-icon {
        font-size: 0.72rem;
        opacity: 0.7;
    }

    .preview-table td {
        padding: 0.8rem 1.05rem;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: top;
        color: var(--text-main);
        max-width: 320px;
        min-width: 120px;
        word-wrap: break-word;
        overflow-wrap: break-word;
        line-height: 1.5;
    }

    .preview-table td:first-child {
        min-width: 56px;
    }

    .preview-table tr:nth-child(even) td {
        background-color: #FAFBFD;
    }

    .preview-table tr:hover td {
        background-color: #EFF6FF;
    }

    .muted-dash {
        color: #94A3B8;
        font-family: 'JetBrains Mono', monospace;
        user-select: none;
    }

    .compact-url-link {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        color: var(--primary);
        background: #EFF6FF;
        border: 1px solid rgba(37, 99, 235, 0.2);
        padding: 0.22rem 0.6rem;
        border-radius: 7px;
        font-size: 0.76rem;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
        max-width: 220px;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: var(--transition);
    }

    .compact-url-link svg {
        width: 13px;
        height: 13px;
        flex-shrink: 0;
    }

    .compact-url-link:hover {
        background: #DBEAFE;
        color: var(--primary-hover);
    }

    .table-footer {
        padding: 0.9rem 1.5rem;
        border-top: 1px solid #F1F5F9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: #F8FAFC;
        font-size: 0.815rem;
        color: var(--text-muted);
        flex-wrap: wrap;
        gap: 0.75rem;
    }

    .pagination-controls {
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }

    .page-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.32rem;
        height: 34px;
        padding: 0 0.85rem;
        border: 1px solid var(--border-solid);
        background: #FFFFFF;
        border-radius: 9px;
        cursor: pointer;
        font-size: 0.785rem;
        font-weight: 600;
        color: var(--text-main);
        font-family: inherit;
        transition: var(--transition);
    }

    .page-btn:hover:not(:disabled) {
        border-color: var(--primary);
        color: var(--primary);
        background: #EFF6FF;
    }

    .page-btn:disabled {
        opacity: 0.4;
        cursor: not-allowed;
    }

    /* Diagnostics Log Collapse */
    .log-collapse {
        margin-top: 1.5rem;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-sm);
        overflow: hidden;
    }

    .log-header {
        padding: 0.95rem 1.5rem;
        background: #FFFFFF;
        display: flex;
        align-items: center;
        justify-content: space-between;
        cursor: pointer;
        font-weight: 700;
        font-size: 0.835rem;
        color: var(--text-main);
        transition: var(--transition);
    }

    .log-header:hover {
        background: #F8FAFC;
    }

    .log-content {
        padding: 1.05rem 1.5rem;
        background: #0F172A;
        color: #E2E8F0;
        font-family: 'JetBrains Mono', monospace;
        font-size: 12.5px;
        line-height: 1.6;
        white-space: pre-wrap;
        max-height: 260px;
        overflow-y: auto;
        display: none;
        border-top: 1px solid #1E293B;
    }
</style>

<!-- Breadcrumb -->
<div class="breadcrumb-nav">
    <a href="<?= site_url('scrapping') ?>">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="19" y1="12" x2="5" y2="12"></line>
            <polyline points="12 19 5 12 12 5"></polyline>
        </svg>
        <span>Kembali ke Beranda</span>
    </a>
    <span style="color: #CBD5E1;">/</span>
    <span>Tabel Hasil Data #<?= $job['id_job'] ?></span>
</div>

<!-- Header & 4 Kartu Ringkasan KPI -->
<div class="summary-card">
    <div class="summary-header">
        <div class="summary-title-area">
            <div class="summary-badges">
                <span class="badge badge-<?= $job['source_type'] ?>">
                    <?= $job['source_type'] === 'url' ? 'Sumber Website' : 'Dokumen PDF' ?>
                </span>
                <span class="badge badge-<?= $job['status'] === 'finalizing' ? 'processing' : $job['status'] ?>">
                    <?= $job['status'] === 'completed' ? 'Selesai' : esc($job['status']) ?>
                </span>
                <span class="badge" style="background: #EFF6FF; color: #1D4ED8; border: 1px solid rgba(37, 99, 235, 0.16);">
                    <?= esc($job['detected_category'] ?: 'Data Terstruktur') ?>
                </span>
            </div>
            <h1 class="summary-title"><?= esc($job['source_input']) ?></h1>
            <div class="summary-slug">Kode Tugas: <strong style="font-family: 'JetBrains Mono', monospace;"><?= esc($job['job_code']) ?></strong> &bull; Identitas Sumber: <?= esc($job['source_slug'] ?: '-') ?></div>
        </div>

        <div class="summary-actions">
            <?php if (!empty($job['excel_filename'])): ?>
                <a href="<?= site_url('scrapping/download/' . $job['id_job']) ?>" class="btn btn-emerald" style="font-weight: 700;">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="7 10 12 15 17 10"></polyline>
                        <line x1="12" y1="15" x2="12" y2="3"></line>
                    </svg>
                    <span>Unduh File Excel (.xlsx)</span>
                </a>
            <?php endif; ?>
            <button type="button" class="btn btn-secondary btn-sm" onclick="copyDataAsJson()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                </svg>
                <span>Salin JSON</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" onclick="copyDataAsCsv()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                </svg>
                <span>Salin CSV</span>
            </button>
        </div>
    </div>

    <!-- 4 Kartu Ringkasan KPI -->
    <div class="metrics-grid">
        <div class="metric-card">
            <div class="metric-icon blue">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                    <ellipse cx="12" cy="5" rx="9" ry="3"></ellipse>
                    <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path>
                    <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path>
                </svg>
            </div>
            <div class="metric-body">
                <div class="metric-label">Total Baris Data</div>
                <div class="metric-value" style="color: var(--primary);">
                    <?= number_format($job['total_rows']) ?> <span style="font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.785rem; font-weight: 600; color: var(--text-muted);">baris</span>
                </div>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon indigo">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="3" y1="9" x2="21" y2="9"></line>
                    <line x1="9" y1="21" x2="9" y2="9"></line>
                </svg>
            </div>
            <div class="metric-body">
                <div class="metric-label">Jumlah Kolom</div>
                <div class="metric-value">
                    <?= count($schema_columns) ?> <span style="font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.785rem; font-weight: 600; color: var(--text-muted);">kolom</span>
                </div>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon emerald">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="8" y1="13" x2="16" y2="13"></line>
                    <line x1="8" y1="17" x2="16" y2="17"></line>
                </svg>
            </div>
            <div class="metric-body">
                <div class="metric-label">Nama File Excel</div>
                <div class="metric-value filename" title="<?= esc($job['excel_filename'] ?: 'Belum Tersedia') ?>">
                    <?= esc($job['excel_filename'] ?: 'Belum Tersedia') ?>
                </div>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon amber">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
            </div>
            <div class="metric-body">
                <div class="metric-label">Status &amp; Waktu Selesai</div>
                <div class="metric-value" style="font-size: 0.85rem; margin-top: 0.25rem;">
                    <?= date('d M Y, H:i', strtotime($job['updated_at'] ?: $job['created_at'])) ?> WIB
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Live Table Preview -->
<div class="preview-card">
    <div class="table-toolbar">
        <div class="toolbar-left">
            <div class="search-box">
                <span class="search-icon">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                </span>
                <input type="text" id="liveSearchInput" class="search-input" placeholder="Cari nama, alamat, nomor telepon, atau kategori..." oninput="handleSearch()">
            </div>
            <div>
                <select id="pageSizeSelect" class="select-limit" onchange="changePageSize(this.value)">
                    <option value="25" selected>Tampilkan 25 baris</option>
                    <option value="50">Tampilkan 50 baris</option>
                    <option value="100">Tampilkan 100 baris</option>
                    <option value="all">Tampilkan Semua</option>
                </select>
            </div>
        </div>

        <div class="toolbar-right">
            <span id="filteredInfo" style="font-size: 0.815rem; font-weight: 700; color: var(--text-muted);">
                Menampilkan <?= count($extracted_data) ?> baris data
            </span>
            <?php if (!empty($job['excel_filename'])): ?>
                <a href="<?= site_url('scrapping/download/' . $job['id_job']) ?>" class="btn btn-emerald">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="7 10 12 15 17 10"></polyline>
                        <line x1="12" y1="15" x2="12" y2="3"></line>
                    </svg>
                    <span>Unduh File Excel (.xlsx)</span>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="table-responsive">
        <table class="preview-table" id="dataTable">
            <thead>
                <tr>
                    <th style="width: 56px; text-align: center;">No.</th>
                    <?php foreach ($schema_columns as $col): ?>
                        <th onclick="sortTable('<?= esc($col, 'js') ?>')" title="Klik untuk mengurutkan kolom <?= esc($col) ?>">
                            <span class="th-inner">
                                <span><?= esc($col) ?></span>
                                <span class="sort-icon" id="sort-<?= esc($col) ?>">&#8597;</span>
                            </span>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody id="tableBody">
                <!-- Populated via JavaScript -->
            </tbody>
        </table>
    </div>

    <div class="table-footer">
        <div id="paginationText">Halaman 1 dari 1</div>
        <div class="pagination-controls" id="paginationButtons">
            <button type="button" class="page-btn" id="btnPrevPage" onclick="prevPage()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="15 18 9 12 15 6"></polyline>
                </svg>
                <span>Sebelumnya</span>
            </button>
            <span id="currentPageNum" style="font-family: 'JetBrains Mono', monospace; font-weight: 700; padding: 0 0.6rem; color: var(--text-main);">1</span>
            <button type="button" class="page-btn" id="btnNextPage" onclick="nextPage()">
                <span>Selanjutnya</span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </button>
        </div>
    </div>
</div>

<!-- Diagnostics Log Collapse -->
<div class="log-collapse">
    <div class="log-header" onclick="toggleLogBox()">
        <span style="display: inline-flex; align-items: center; gap: 0.55rem;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" style="color: var(--primary);">
                <polyline points="4 17 10 11 4 5"></polyline>
                <line x1="12" y1="19" x2="20" y2="19"></line>
            </svg>
            <span>Catatan Riwayat Proses Sistem</span>
        </span>
        <span id="logToggleIcon" style="font-size: 0.76rem; color: var(--primary); font-weight: 700;">Tampilkan Detail</span>
    </div>
    <div class="log-content" id="logContent"><?= esc($job['log_message'] ?: 'Tidak ada catatan log.') ?></div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    const rawData = <?= json_encode($extracted_data, JSON_UNESCAPED_UNICODE) ?>;
    const schemaColumns = <?= json_encode($schema_columns, JSON_UNESCAPED_UNICODE) ?>;

    let filteredData = [...rawData];
    let currentPage = 1;
    let pageSize = 25;
    let sortColumn = null;
    let sortDirection = 'asc';

    document.addEventListener('DOMContentLoaded', () => {
        renderTable();
    });

    function toggleLogBox() {
        const box = document.getElementById('logContent');
        const icon = document.getElementById('logToggleIcon');
        if (box.style.display === 'block') {
            box.style.display = 'none';
            icon.innerText = 'Tampilkan Detail';
        } else {
            box.style.display = 'block';
            icon.innerText = 'Sembunyikan Detail';
        }
    }

    function formatCellContent(colName, val) {
        if (!val || val === '-' || val === '–') {
            return '<span class="muted-dash">-</span>';
        }
        const trimmed = String(val).trim();
        const isUrlCol = /url|link|tautan/i.test(colName);
        if ((isUrlCol || /^https?:\/\//i.test(trimmed)) && /^https?:\/\/[^\s]+$/i.test(trimmed)) {
            let shortLabel = 'Buka Halaman';
            try {
                const u = new URL(trimmed);
                const pathParts = u.pathname.split('/').filter(Boolean);
                if (pathParts.length > 0) {
                    shortLabel = decodeURIComponent(pathParts[pathParts.length - 1]).replace(/[-_]+/g, ' ');
                    if (shortLabel.length > 26) {
                        shortLabel = shortLabel.substring(0, 24) + '...';
                    }
                }
            } catch (e) {}
            const safeHref = escapeHtml(trimmed);
            return `<a href="${safeHref}" target="_blank" rel="noopener noreferrer" class="compact-url-link" title="${safeHref}">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                    <polyline points="15 3 21 3 21 9"></polyline>
                    <line x1="10" y1="14" x2="21" y2="3"></line>
                </svg>
                <span>${escapeHtml(shortLabel)}</span>
            </a>`;
        }
        return escapeHtml(trimmed);
    }

    function renderTable() {
        const tbody = document.getElementById('tableBody');
        tbody.innerHTML = '';

        if (filteredData.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="${schemaColumns.length + 1}" style="text-align: center; padding: 3rem 1rem; color: var(--text-muted);">
                        Tidak ditemukan baris data yang cocok dengan kata kunci pencarian Anda.
                    </td>
                </tr>
            `;
            updatePaginationInfo();
            return;
        }

        const effectiveSize = pageSize === 'all' ? filteredData.length : parseInt(pageSize, 10);
        const startIndex = (currentPage - 1) * effectiveSize;
        const endIndex = Math.min(startIndex + effectiveSize, filteredData.length);
        const pageItems = filteredData.slice(startIndex, endIndex);

        pageItems.forEach((row, idx) => {
            const tr = document.createElement('tr');
            const rowNumber = startIndex + idx + 1;

            let html = `<td style="text-align: center; font-family: 'JetBrains Mono', monospace; font-weight: 600; color: var(--text-sub); font-size: 0.76rem;">${rowNumber}</td>`;
            schemaColumns.forEach(col => {
                const val = row[col] !== undefined && row[col] !== null ? String(row[col]) : '';
                html += `<td>${formatCellContent(col, val)}</td>`;
            });
            tr.innerHTML = html;
            tbody.appendChild(tr);
        });

        updatePaginationInfo();
    }

    function updatePaginationInfo() {
        const effectiveSize = pageSize === 'all' ? Math.max(1, filteredData.length) : parseInt(pageSize, 10);
        const totalPages = Math.max(1, Math.ceil(filteredData.length / effectiveSize));

        document.getElementById('filteredInfo').innerText = `Menampilkan ${filteredData.length} baris data`;
        document.getElementById('paginationText').innerText = `Halaman ${currentPage} dari ${totalPages} (Total: ${filteredData.length} baris)`;
        document.getElementById('currentPageNum').innerText = currentPage;

        document.getElementById('btnPrevPage').disabled = (currentPage <= 1);
        document.getElementById('btnNextPage').disabled = (currentPage >= totalPages);
    }

    function handleSearch() {
        const query = document.getElementById('liveSearchInput').value.toLowerCase().trim();
        if (!query) {
            filteredData = [...rawData];
        } else {
            filteredData = rawData.filter(row => {
                return schemaColumns.some(col => {
                    const val = row[col];
                    return val && String(val).toLowerCase().includes(query);
                });
            });
        }
        currentPage = 1;
        renderTable();
    }

    function changePageSize(size) {
        pageSize = size;
        currentPage = 1;
        renderTable();
    }

    function prevPage() {
        if (currentPage > 1) {
            currentPage--;
            renderTable();
        }
    }

    function nextPage() {
        const effectiveSize = pageSize === 'all' ? Math.max(1, filteredData.length) : parseInt(pageSize, 10);
        const totalPages = Math.ceil(filteredData.length / effectiveSize);
        if (currentPage < totalPages) {
            currentPage++;
            renderTable();
        }
    }

    function sortTable(column) {
        if (sortColumn === column) {
            sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            sortColumn = column;
            sortDirection = 'asc';
        }

        schemaColumns.forEach(col => {
            const el = document.getElementById(`sort-${col}`);
            if (el) el.innerHTML = '&#8597;';
        });
        const currentSortEl = document.getElementById(`sort-${column}`);
        if (currentSortEl) {
            currentSortEl.innerHTML = sortDirection === 'asc' ? '&#8593;' : '&#8595;';
        }

        filteredData.sort((a, b) => {
            let valA = a[column] !== undefined ? a[column] : '';
            let valB = b[column] !== undefined ? b[column] : '';

            const numA = parseFloat(valA);
            const numB = parseFloat(valB);
            if (!isNaN(numA) && !isNaN(numB) && String(valA).trim() === String(numA) && String(valB).trim() === String(numB)) {
                return sortDirection === 'asc' ? numA - numB : numB - numA;
            }

            const strA = String(valA).toLowerCase();
            const strB = String(valB).toLowerCase();
            if (strA < strB) return sortDirection === 'asc' ? -1 : 1;
            if (strA > strB) return sortDirection === 'asc' ? 1 : -1;
            return 0;
        });

        renderTable();
    }

    function copyDataAsJson() {
        const jsonStr = JSON.stringify(filteredData, null, 2);
        navigator.clipboard.writeText(jsonStr).then(() => {
            showToast('Berhasil Disalin', 'Data format JSON berhasil disalin ke clipboard.', 'success');
        }).catch(() => {
            showToast('Gagal Menyalin', 'Tidak dapat menyalin data ke clipboard.', 'error');
        });
    }

    function copyDataAsCsv() {
        if (filteredData.length === 0) return;
        const header = schemaColumns.map(c => `"${c.replace(/"/g, '""')}"`).join(',');
        const rows = filteredData.map(r => {
            return schemaColumns.map(c => {
                const val = r[c] !== undefined && r[c] !== null ? String(r[c]) : '';
                return `"${val.replace(/"/g, '""')}"`;
            }).join(',');
        });
        const csvContent = [header, ...rows].join('\n');
        navigator.clipboard.writeText(csvContent).then(() => {
            showToast('Berhasil Disalin', 'Data format CSV berhasil disalin ke clipboard.', 'success');
        }).catch(() => {
            showToast('Gagal Menyalin', 'Tidak dapat menyalin data ke clipboard.', 'error');
        });
    }

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, function(m) { return map[m]; });
    }
</script>
<?= $this->endSection() ?>
