
<?= $this->extend('layouts/main') ?>

<?= $this->section('page_title') ?>Scraping Data<?= $this->endSection() ?>
<?= $this->section('page_subtitle') ?>Ekstraksi website &amp; PDF ke Excel<?= $this->endSection() ?>

<?= $this->section('breadcrumb') ?>
<li><a href="<?= site_url('/') ?>"><i class="fa fa-dashboard"></i> Home</a></li>
<li class="active">Scraping Data</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<style>
    .content-wrapper > .content {
        --surface: #ffffff;
        --border: #e8edf4;
        --border-solid: #dfe5ee;
        --radius-sm: 10px;
        --radius-md: 16px;
        --radius-lg: 20px;
        --shadow-sm: 0 8px 24px rgba(31, 41, 55, .06);
        --shadow-lg: 0 24px 70px rgba(15, 23, 42, .22);
        --primary: #4169d8;
        --emerald: #059669;
        --warning: #d97706;
        --text-main: #192338;
        --text-muted: #68758a;
        --text-sub: #94a0b2;
        --transition: all .2s ease;
    }

    .dashboard-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.75rem;
    }

    /* SVG Dimension Guards */
    .svg-icon {
        width: 18px;
        height: 18px;
        max-width: 20px;
        max-height: 20px;
        flex-shrink: 0;
        display: inline-block;
        vertical-align: middle;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.75;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .svg-icon-sm {
        width: 15px;
        height: 15px;
        max-width: 16px;
        max-height: 16px;
        flex-shrink: 0;
        display: inline-block;
        vertical-align: middle;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.75;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    /* Bento Cards (MODUL 2.1) */
    .card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-sm);
        overflow: hidden;
    }

    .card-header {
        padding: 1.35rem 1.75rem;
        border-bottom: 1px solid #F1F5F9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        background: #FFFFFF;
    }

    .card-title {
        font-size: 1.075rem;
        font-weight: 800;
        color: var(--text-main);
        letter-spacing: -0.02em;
        display: flex;
        align-items: center;
        gap: 0.6rem;
        line-height: 1.3;
    }

    .card-subtitle {
        font-size: 0.815rem;
        color: var(--text-muted);
        margin-top: 0.2rem;
    }

    .card-body {
        padding: 1.75rem;
    }

    /* Hero Banner & Beginner-Friendly 3-Step Bento Guide (MODUL 3.1) */
    .hero-intro {
        text-align: center;
        max-width: 720px;
        margin: 0 auto 1.5rem;
    }

    .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.28rem 0.8rem;
        border-radius: 9999px;
        background: #EFF6FF;
        color: var(--primary);
        border: 1px solid rgba(37, 99, 235, 0.16);
        font-size: 0.74rem;
        font-weight: 700;
        margin-bottom: 0.75rem;
    }

    .hero-title {
        font-size: 1.55rem;
        font-weight: 800;
        color: var(--text-main);
        letter-spacing: -0.025em;
        line-height: 1.25;
        margin-bottom: 0.5rem;
    }

    .hero-subtitle {
        font-size: 0.92rem;
        color: var(--text-muted);
        line-height: 1.5;
    }

    .bento-steps-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1rem;
        margin-bottom: 1.65rem;
    }

    @media (max-width: 860px) {
        .bento-steps-grid {
            grid-template-columns: 1fr;
        }
        .hero-title {
            font-size: 1.3rem;
        }
    }

    .bento-step-card {
        background: #F8FAFC;
        border: 1px solid var(--border-solid);
        border-radius: 14px;
        padding: 1rem 1.15rem;
        display: flex;
        align-items: flex-start;
        gap: 0.85rem;
        transition: var(--transition);
    }

    .bento-step-card:hover {
        background: #FFFFFF;
        border-color: #BFDBFE;
        box-shadow: var(--shadow-sm);
    }

    .bento-step-num {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #EFF6FF;
        color: var(--primary);
        font-weight: 800;
        font-size: 0.85rem;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .bento-step-card:nth-child(2) .bento-step-num {
        background: #EEF2FF;
        color: #4F46E5;
    }

    .bento-step-card:nth-child(3) .bento-step-num {
        background: #ECFDF5;
        color: #059669;
    }

    .bento-step-info h3 {
        font-size: 0.85rem;
        font-weight: 700;
        color: var(--text-main);
        margin-bottom: 0.15rem;
    }

    .bento-step-info p {
        font-size: 0.775rem;
        color: var(--text-muted);
        line-height: 1.4;
    }

    /* Segmented Pill Tab Switcher (MODUL 3.2) */
    .workspace-top-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.25rem;
    }

    .nav-tabs {
        display: inline-flex;
        align-items: center;
        background: #F1F5F9;
        padding: 5px;
        border-radius: 14px;
        gap: 6px;
    }

    .tab-btn {
        background: transparent;
        border: none;
        padding: 0.62rem 1.25rem;
        border-radius: 10px;
        font-size: 0.875rem;
        font-weight: 700;
        color: var(--text-muted);
        cursor: pointer;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        font-family: inherit;
        letter-spacing: -0.01em;
    }

    .tab-btn svg {
        width: 17px;
        height: 17px;
    }

    .tab-btn:hover {
        color: var(--text-main);
    }

    .tab-btn.active {
        background: #FFFFFF;
        color: var(--primary);
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08), 0 1px 2px rgba(15, 23, 42, 0.04);
    }

    .tab-pane {
        display: none;
    }

    .tab-pane.active {
        display: block;
    }

    /* Forms & Beginner-Friendly URL Input (MODUL 3.2) */
    .form-group {
        margin-bottom: 1rem;
    }

    .form-label {
        display: block;
        font-size: 0.84rem;
        font-weight: 700;
        color: var(--text-main);
        margin-bottom: 0.45rem;
    }

    .form-control {
        width: 100%;
        padding: 0.68rem 0.95rem;
        font-size: 0.86rem;
        border: 1px solid var(--border-solid);
        border-radius: var(--radius-sm);
        background-color: #FFFFFF;
        color: var(--text-main);
        transition: var(--transition);
        font-family: inherit;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
    }

    .command-input-wrapper {
        position: relative;
        width: 100%;
    }

    .command-input-icon {
        position: absolute;
        left: 1.1rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--primary);
        display: flex;
        align-items: center;
        pointer-events: none;
    }

    .command-input-icon svg {
        width: 19px;
        height: 19px;
    }

    .command-url-input {
        width: 100%;
        height: 54px;
        padding: 0 1.15rem 0 3rem;
        font-family: 'Plus Jakarta Sans', sans-serif;
        font-size: 0.92rem;
        font-weight: 500;
        border: 1.5px solid var(--border-solid);
        border-radius: 14px;
        background-color: #F8FAFC;
        color: var(--text-main);
        transition: var(--transition);
    }

    .command-url-input::placeholder {
        color: var(--text-sub);
        font-weight: 400;
    }

    .command-url-input:focus {
        outline: none;
        background-color: #FFFFFF;
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
    }

    .helper-hint {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        font-size: 0.8rem;
        color: var(--text-muted);
        margin-top: 0.6rem;
    }

    .helper-hint svg {
        width: 15px;
        height: 15px;
        color: var(--primary);
    }

    .btn-analyze-main {
        height: 50px;
        padding: 0 1.65rem;
        border-radius: 13px;
        font-size: 0.92rem;
        font-weight: 700;
    }

    .form-text {
        font-size: 0.775rem;
        color: var(--text-muted);
        margin-top: 0.35rem;
    }

    /* Interactive Friendly PDF Dropzone (MODUL 3.2) */
    .dropzone {
        border: 2px dashed #CBD5E1;
        border-radius: 16px;
        padding: 2.35rem 1.5rem;
        text-align: center;
        background-color: #F8FAFC;
        cursor: pointer;
        transition: var(--transition);
        position: relative;
    }

    .dropzone:hover, .dropzone.dragover {
        border-color: var(--primary);
        background-color: #EFF6FF;
    }

    .dropzone-icon {
        width: 56px;
        height: 56px;
        border-radius: 16px;
        background: #FFFFFF;
        border: 1px solid var(--border);
        color: var(--primary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 0.85rem;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.08);
        transition: var(--transition);
    }

    .dropzone:hover .dropzone-icon,
    .dropzone.dragover .dropzone-icon {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(37, 99, 235, 0.15);
    }

    .dropzone-icon svg {
        width: 28px;
        height: 28px;
        max-width: 28px;
        max-height: 28px;
    }

    .dropzone-title {
        font-weight: 700;
        font-size: 0.96rem;
        color: var(--text-main);
    }

    .dropzone-desc {
        font-size: 0.815rem;
        color: var(--text-muted);
        margin-top: 0.3rem;
    }

    .file-preview {
        display: none;
        margin-top: 0.9rem;
        padding: 1rem 1.25rem;
        background: #F0FDF4;
        border: 1px solid rgba(16, 185, 129, 0.3);
        border-radius: 14px;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
    }

    .file-preview-icon {
        width: 42px;
        height: 42px;
        border-radius: 11px;
        background: #FFFFFF;
        color: var(--emerald);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        box-shadow: 0 2px 6px rgba(16, 185, 129, 0.12);
    }

    .pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        background: #F1F5F9;
        border: 1px solid #E2E8F0;
        color: #475569;
        padding: 0.25rem 0.7rem;
        border-radius: 9999px;
        font-size: 0.74rem;
        font-weight: 600;
        white-space: nowrap;
    }

    /* API Key Collapsible */
    .api-key-box {
        background: #F8FAFC;
        border: 1px solid var(--border-solid);
        border-radius: var(--radius-md);
        padding: 1.1rem 1.25rem;
        margin-bottom: 1.35rem;
    }

    /* Friendly History Table (MODUL 5.1) */
    .table-container {
        overflow-x: auto;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
        font-size: 0.84rem;
    }

    .data-table th {
        background-color: #F8FAFC;
        padding: 0.85rem 1.35rem;
        font-weight: 700;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-muted);
        border-bottom: 1px solid #F1F5F9;
        white-space: nowrap;
    }

    .data-table td {
        padding: 1rem 1.35rem;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: middle;
    }

    .data-table tbody tr {
        transition: background-color 0.15s ease;
    }

    .data-table tbody tr:hover {
        background-color: #F8FAFC;
    }

    .data-table tbody tr:last-child td {
        border-bottom: none;
    }

    .source-cell-flex {
        display: flex;
        align-items: center;
        gap: 0.8rem;
        max-width: 320px;
    }

    .source-icon-box {
        width: 38px;
        height: 38px;
        border-radius: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .source-icon-box.url {
        background: #EFF6FF;
        color: var(--primary);
    }

    .source-icon-box.pdf {
        background: #ECFDF5;
        color: #059669;
    }

    .source-icon-box svg {
        width: 18px;
        height: 18px;
    }

    .source-meta {
        min-width: 0;
        flex: 1;
    }

    .source-title {
        font-weight: 700;
        font-size: 0.84rem;
        color: var(--text-main);
        display: block;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.35;
    }

    .source-sub {
        font-size: 0.735rem;
        color: var(--text-muted);
        display: block;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        margin-top: 0.1rem;
    }

    .excel-file-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.3rem 0.65rem;
        background: #ECFDF5;
        border: 1px solid rgba(16, 185, 129, 0.24);
        color: #047857;
        border-radius: 8px;
        font-family: 'JetBrains Mono', monospace;
        font-size: 0.735rem;
        font-weight: 600;
        text-decoration: none;
        max-width: 240px;
        transition: var(--transition);
    }

    .excel-file-chip span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .excel-file-chip svg {
        width: 14px;
        height: 14px;
        flex-shrink: 0;
    }

    .excel-file-chip:hover {
        background: #D1FAE5;
        color: #065F46;
    }

    .action-btn-group {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }

    /* Modals & Overlays (MODUL 4) */
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
        z-index: 999;
        align-items: center;
        justify-content: center;
        padding: 1.25rem;
        pointer-events: none;
    }

    .modal-overlay[style*="display: flex"],
    .modal-overlay[style*="display: block"],
    .modal-overlay.active {
        pointer-events: auto;
    }

    .modal-card {
        background: #FFFFFF;
        border-radius: 20px;
        width: 100%;
        max-width: 860px;
        max-height: 88vh;
        display: flex;
        flex-direction: column;
        box-shadow: var(--shadow-lg);
        border: 1px solid var(--border);
        overflow: hidden;
        animation: modalScaleIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    }

    @keyframes modalScaleIn {
        from { transform: scale(0.98); opacity: 0; }
        to { transform: scale(1); opacity: 1; }
    }

    .modal-header {
        padding: 1.2rem 1.6rem;
        border-bottom: 1px solid #F1F5F9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        background: #FFFFFF;
        flex-shrink: 0;
        position: sticky;
        top: 0;
        z-index: 5;
    }

    .modal-body {
        padding: 1.35rem 1.6rem;
        overflow-y: auto;
        flex: 1;
    }

    .modal-footer {
        padding: 1rem 1.6rem;
        border-top: 1px solid #F1F5F9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        background: #F8FAFC;
        flex-shrink: 0;
        position: sticky;
        bottom: 0;
        z-index: 5;
    }

    .spinner {
        width: 18px;
        height: 18px;
        border: 2.2px solid #E2E8F0;
        border-top-color: var(--primary);
        border-radius: 50%;
        animation: spin 0.75s linear infinite;
        display: inline-block;
        flex-shrink: 0;
    }

    @keyframes spin {
        to { transform: rotate(360deg); }
    }

    /* Section Block Box in Stage 2 Modal */
    .config-section-box {
        background: #FFFFFF;
        border: 1px solid var(--border-solid);
        border-radius: 14px;
        padding: 1.25rem;
        margin-bottom: 1.15rem;
    }

    .config-section-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
        padding-bottom: 0.8rem;
        margin-bottom: 0.9rem;
        border-bottom: 1px solid #F1F5F9;
    }

    .config-section-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.24rem 0.65rem;
        border-radius: 7px;
        background: #EFF6FF;
        color: var(--primary);
    }

    /* Selectable Column Chips/Cards (MODUL 4.1) */
    .fields-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
        gap: 0.65rem;
        margin-bottom: 0.95rem;
        max-height: 255px;
        overflow-y: auto;
        padding-right: 0.25rem;
    }

    .field-card {
        background: #F8FAFC;
        border: 1.5px solid var(--border-solid);
        border-radius: 12px;
        padding: 0.75rem 0.85rem;
        transition: var(--transition);
        cursor: pointer;
    }

    .field-card:hover {
        border-color: #93C5FD;
        background: #FFFFFF;
    }

    .field-card.selected {
        border-color: var(--primary);
        background: #EFF6FF;
        box-shadow: 0 2px 8px rgba(37, 99, 235, 0.08);
    }

    .field-card-header {
        display: flex;
        align-items: flex-start;
        gap: 0.65rem;
    }

    .field-card-header input[type="checkbox"] {
        margin-top: 0.15rem;
        cursor: pointer;
        width: 17px;
        height: 17px;
        accent-color: var(--primary);
        flex-shrink: 0;
    }

    .field-title-area {
        flex: 1;
        min-width: 0;
    }

    .field-name {
        font-weight: 700;
        font-size: 0.85rem;
        color: var(--text-main);
        word-break: break-word;
        line-height: 1.3;
    }

    .field-sample-box {
        margin-top: 0.38rem;
        font-size: 0.725rem;
        color: var(--text-muted);
        background: #FFFFFF;
        border: 1px solid rgba(15, 23, 42, 0.07);
        border-radius: 7px;
        padding: 0.24rem 0.55rem;
        display: flex;
        align-items: center;
        gap: 0.35rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .field-sample-box .sample-tag {
        font-weight: 700;
        color: var(--primary);
        font-size: 0.67rem;
        flex-shrink: 0;
    }

    .field-sample-val {
        font-family: 'JetBrains Mono', monospace;
        color: #334155;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Filter Group Cards in Stage 2 (MODUL 4.1) */
    .filter-groups-wrapper {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
        max-height: 270px;
        overflow-y: auto;
        padding-right: 0.25rem;
    }

    .filter-group-card {
        background: #F8FAFC;
        border: 1px solid var(--border-solid);
        border-radius: 12px;
        padding: 0.9rem;
    }

    .filter-group-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 0.7rem;
    }

    .filter-search-wrap {
        position: relative;
        width: 195px;
    }

    .filter-search-wrap svg {
        position: absolute;
        left: 0.6rem;
        top: 50%;
        transform: translateY(-50%);
        width: 13px;
        height: 13px;
        color: var(--text-sub);
        pointer-events: none;
    }

    .filter-search-input {
        width: 100%;
        height: 30px;
        padding: 0 0.6rem 0 1.85rem;
        font-size: 0.75rem;
        border: 1px solid var(--border-solid);
        border-radius: 7px;
        background: #FFFFFF;
        color: var(--text-main);
        font-family: inherit;
        outline: none;
    }

    .filter-search-input:focus {
        border-color: var(--primary);
    }

    .filter-group-options-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(195px, 1fr));
        gap: 0.45rem;
        max-height: 160px;
        overflow-y: auto;
        padding-right: 0.2rem;
    }

    .filter-option-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.785rem;
        color: #334155;
        cursor: pointer;
        background: #FFFFFF;
        border: 1px solid var(--border-solid);
        border-radius: 8px;
        padding: 0.4rem 0.65rem;
        transition: var(--transition);
    }

    .filter-option-item:hover {
        border-color: #93C5FD;
        background: #EFF6FF;
    }

    /* Scope Options Radio Cards */
    .scope-options-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 0.65rem;
    }

    .pagination-options-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 0.55rem;
    }

    @media (max-width: 680px) {
        .pagination-options-grid {
            grid-template-columns: repeat(2, 1fr);
        }
        .scope-options-grid {
            grid-template-columns: 1fr;
        }
    }

    .scope-card {
        border: 1.5px solid var(--border-solid);
        border-radius: 11px;
        padding: 0.65rem 0.55rem;
        background: #FFFFFF;
        cursor: pointer;
        transition: var(--transition);
        text-align: center;
    }

    .scope-card:hover {
        border-color: #93C5FD;
    }

    .scope-card.active {
        border-color: var(--primary);
        background: #EFF6FF;
        box-shadow: 0 2px 8px rgba(37, 99, 235, 0.1);
    }

    .scope-card input[type="radio"] {
        display: none;
    }

    .scope-card-title {
        font-size: 0.825rem;
        font-weight: 700;
        color: var(--text-main);
    }

    .scope-card-desc {
        font-size: 0.71rem;
        color: var(--text-muted);
        margin-top: 0.12rem;
    }

    /* Visual Progress Tracker 4 Tahap (MODUL 4.2) */
    .stepper {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 0.65rem;
        margin-bottom: 1.15rem;
    }

    @media (max-width: 640px) {
        .stepper {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    .step-item {
        background: #F8FAFC;
        border: 1px solid var(--border-solid);
        border-radius: 12px;
        padding: 0.75rem 0.8rem;
        display: flex;
        flex-direction: column;
        gap: 0.38rem;
        transition: var(--transition);
    }

    .step-item.active {
        background: #EFF6FF;
        border-color: #93C5FD;
    }

    .step-item.done {
        background: #ECFDF5;
        border-color: rgba(16, 185, 129, 0.3);
    }

    .step-top {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .step-icon {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background: #E2E8F0;
        color: #64748B;
        display: flex;
        align-items: center;
        justify-content: center;
        font-family: 'JetBrains Mono', monospace;
        font-size: 0.72rem;
        font-weight: 700;
        flex-shrink: 0;
    }

    .step-item.active .step-icon {
        background: var(--primary);
        color: #FFFFFF;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18);
    }

    .step-item.done .step-icon {
        background: var(--emerald);
        color: #FFFFFF;
    }

    .step-text h4 {
        font-size: 0.785rem;
        font-weight: 700;
        color: var(--text-main);
        line-height: 1.25;
    }

    .step-text p {
        font-size: 0.7rem;
        color: var(--text-muted);
        line-height: 1.35;
        margin-top: 0.1rem;
    }

    /* Dark Slate Terminal Real-Time Log Console */
    .log-box {
        background: #0F172A;
        color: #E2E8F0;
        font-family: 'JetBrains Mono', monospace;
        font-size: 12.5px;
        padding: 0.9rem 1.05rem;
        border-radius: 12px;
        height: 150px;
        overflow-y: auto;
        white-space: pre-wrap;
        line-height: 1.6;
        border: 1px solid #1E293B;
        margin-top: 0.55rem;
    }

    /* Result Success Box */
    .success-result-box {
        text-align: center;
        padding: 1.5rem 1.25rem;
        background: #F0FDF4;
        border: 1px solid rgba(16, 185, 129, 0.25);
        border-radius: 14px;
        margin-bottom: 1rem;
    }

    .success-icon-badge {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background: #FFFFFF;
        color: #10B981;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 0.75rem;
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
    }

    .success-icon-badge svg {
        width: 24px;
        height: 24px;
    }

    .content-wrapper .content-header h1 {
        color: #172033;
        font-weight: 700;
        letter-spacing: -.02em;
    }

    .content-wrapper .content-header h1 small {
        color: #7b8798;
    }

    .dashboard-grid {
        max-width: 1440px;
        margin: 0 auto;
        gap: 1.25rem;
        font-family: "Source Sans Pro", "Segoe UI", sans-serif;
    }

    .dashboard-grid > .card {
        border: 1px solid #e8edf4;
        border-radius: 20px;
        background: rgba(255, 255, 255, .96);
        box-shadow: 0 10px 30px rgba(31, 41, 55, .055);
        transition: box-shadow .22s ease, transform .22s ease;
    }

    .dashboard-grid > .card:first-child {
        background:
            radial-gradient(ellipse at 95% 0%, rgba(87, 118, 226, .075), transparent 34%),
            #fff;
    }

    .dashboard-grid > .card:hover {
        box-shadow: 0 15px 38px rgba(31, 41, 55, .085);
    }

    .card-body {
        padding: 1.8rem;
    }

    .hero-intro {
        max-width: 780px;
        margin-bottom: 1.7rem;
    }

    .hero-badge {
        background: linear-gradient(135deg, #eef3ff, #f3f0ff);
        border: 1px solid #e0e7ff;
        color: #4a5fc3;
        padding: .38rem .9rem;
        font-size: 11px;
    }

    .hero-title {
        max-width: 720px;
        margin-left: auto;
        margin-right: auto;
        font-size: clamp(23px, 2.4vw, 30px);
        line-height: 1.2;
        letter-spacing: -.04em;
        color: #172033;
    }

    .hero-subtitle {
        max-width: 690px;
        margin: 0 auto;
        font-size: 14px;
        color: #6b778b;
        line-height: 1.65;
    }

    .bento-steps-grid {
        gap: .85rem;
        margin-bottom: 1.7rem;
    }

    .bento-step-card {
        min-height: 92px;
        background: #fbfcfe;
        border-color: #edf0f5;
        border-radius: 15px;
        padding: 1rem;
        gap: .75rem;
    }

    .bento-step-card:hover {
        transform: translateY(-2px);
        border-color: #dbe4ff;
        box-shadow: 0 9px 22px rgba(53, 78, 145, .08);
    }

    .bento-step-num {
        width: 36px;
        height: 36px;
        border-radius: 12px;
        background: #eaf0ff;
    }

    .bento-step-info h3 {
        color: #29364d;
        font-size: 13px;
        margin-top: .05rem;
    }

    .bento-step-info p {
        margin-bottom: 0;
        color: #778398;
        font-size: 12px;
        line-height: 1.5;
    }

    .api-key-box {
        border: 1px solid #f3dfb2;
        border-radius: 14px;
        background: linear-gradient(135deg, #fffaf0, #fff);
        padding: 1rem 1.15rem;
        margin-bottom: 1.25rem;
    }

    .workspace-top-row {
        margin-bottom: 1rem;
    }

    .nav-tabs {
        background: #f1f3f8;
        padding: 5px;
        border-radius: 13px;
        gap: 4px;
    }

    .tab-btn {
        padding: .62rem 1rem;
        color: #6d788d;
        font-size: 13px;
    }

    .tab-btn.active {
        color: #385dc7;
        box-shadow: 0 3px 10px rgba(34, 48, 86, .09);
    }

    .command-url-input {
        height: 58px;
        border: 1px solid #e3e8f1;
        border-radius: 14px;
        background: #f9faff;
        font-size: .94rem;
        box-shadow: 0 2px 6px rgba(31, 41, 55, .025);
    }

    .command-url-input:focus {
        box-shadow: 0 0 0 4px rgba(65, 105, 216, .10);
    }

    .helper-hint {
        color: #748197;
        font-size: 12px;
        line-height: 1.5;
    }

    .form-text {
        font-size: 12px;
    }

    .card-title {
        font-size: 16px;
    }

    .card-subtitle {
        font-size: 12px;
    }

    .btn-analyze-main {
        min-height: 48px;
        border: 0;
        border-radius: 12px;
        background: linear-gradient(135deg, #4169d8, #5b7de2);
        font-size: 14px;
        box-shadow: 0 8px 18px rgba(65, 105, 216, .19);
        transition: transform .18s ease, box-shadow .18s ease;
    }

    .btn-analyze-main:hover,
    .btn-analyze-main:focus {
        background: linear-gradient(135deg, #345ac5, #4f70d5);
        transform: translateY(-1px);
        box-shadow: 0 11px 22px rgba(65, 105, 216, .24);
    }

    .dropzone {
        border-color: #d7deeb;
        border-radius: 16px;
        background: linear-gradient(145deg, #fafbff, #f7f9fd);
    }

    .dropzone:hover,
    .dropzone.dragover {
        border-color: #8299e4;
        background: #f3f6ff;
    }

    .file-preview {
        border-radius: 13px;
    }

    .dashboard-grid > .card:nth-child(2) .card-header {
        padding: 1.25rem 1.6rem;
        background: #fff;
    }

    .card-title {
        color: #202c42;
        font-size: 1.05rem;
    }

    .card-subtitle {
        color: #7b8798;
    }

    .data-table {
        font-size: .84rem;
    }

    .data-table th {
        padding: .85rem 1rem;
        font-size: 11px;
        background: #f7f8fb;
        color: #778398;
        border-bottom-color: #edf0f5;
        letter-spacing: .055em;
    }

    .data-table td {
        padding: .95rem 1rem;
        font-size: 13px;
        border-bottom-color: #f0f2f6;
    }

    #historySearchInput {
        font-size: 13px !important;
    }

    #emptyRow td > div:nth-child(2) {
        font-size: 15px !important;
    }

    #emptyRow td > div:nth-child(3) {
        font-size: 13px !important;
        line-height: 1.55;
    }

    .source-title {
        font-size: 13px;
    }

    .source-sub {
        font-size: 11px;
    }

    .data-table tbody tr:hover {
        background: #fafbff;
    }

    .source-icon-box {
        width: 40px;
        height: 40px;
        border-radius: 13px;
    }

    .source-title {
        color: #27344a;
    }

    .excel-file-chip {
        border-radius: 999px;
        padding: .35rem .7rem;
    }

    .action-btn-group .btn {
        border: 0;
        border-radius: 8px;
        box-shadow: 0 2px 6px rgba(31, 41, 55, .08);
    }

    .modal-card {
        border-radius: 20px;
    }

    .config-section-box {
        border-color: #e8edf4;
        border-radius: 15px;
        background: #fff;
        box-shadow: 0 4px 14px rgba(31, 41, 55, .035);
    }

    .field-card,
    .filter-group-card,
    .scope-card {
        border-radius: 12px;
    }

    .modal-footer {
        background: #fbfcfe;
    }

    @media (max-width: 767px) {
        .card-body {
            padding: 1.2rem;
        }

        .hero-title {
            font-size: 23px;
        }

        .hero-subtitle {
            font-size: 13px;
        }

        .workspace-top-row {
            align-items: stretch;
        }

        .nav-tabs {
            width: 100%;
            display: grid;
            grid-template-columns: 1fr;
        }

        .tab-btn {
            justify-content: center;
        }

        .workspace-top-row > div:last-child {
            width: 100%;
            justify-content: space-between;
        }

        .data-table th,
        .data-table td {
            padding: .75rem;
        }

        /* Toast Notification */
#toastContainer {
    position: fixed;
    top: 1.25rem;
    right: 1.25rem;
    z-index: 2000;
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    max-width: 360px;
}
.toast-item {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-left: 4px solid #2563EB;
    border-radius: 12px;
    padding: 0.8rem 1rem;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
    font-size: 0.82rem;
    animation: toastIn 0.2s ease;
}
.toast-item.success { border-left-color: #10B981; }
.toast-item.error   { border-left-color: #EF4444; }
.toast-item.warning { border-left-color: #F59E0B; }
.toast-item strong  { display: block; color: #0F172A; margin-bottom: 0.1rem; }
.toast-item span    { color: #64748B; word-break: break-word; }
@keyframes toastIn {
    from { transform: translateX(20px); opacity: 0; }
    to   { transform: translateX(0); opacity: 1; }
}
    }
</style>

<div class="dashboard-grid">
    <!-- TAHAP 1: HERO & PANDUAN VISUAL 3 LANGKAH UNTUK PEMULA -->
    <div class="card">
        <div class="card-body">
            <div class="hero-intro">
                <div class="hero-badge">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span>Mudah Digunakan &bull; Otomatis &bull; Tanpa Salin-Tempel Manual</span>
                </div>
                <h2 class="hero-title">Ubah Data Website &amp; Dokumen PDF Menjadi File Excel Secara Otomatis</h2>
                <p class="hero-subtitle">Cukup masukkan link halaman website atau pilih file PDF Anda, pilih kolom data yang diinginkan, dan unduh hasilnya dalam bentuk tabel Excel yang rapi.</p>
            </div>

            <!-- 3 Kartu Langkah Mini (Bento Step Cards) -->
            <div class="bento-steps-grid">
                <div class="bento-step-card">
                    <div class="bento-step-num">1</div>
                    <div class="bento-step-info">
                        <h3>Langkah 1 &mdash; Masukkan Sumber</h3>
                        <p>Tempel link halaman website atau unggah dokumen PDF yang berisi data Anda.</p>
                    </div>
                </div>
                <div class="bento-step-card">
                    <div class="bento-step-num">2</div>
                    <div class="bento-step-info">
                        <h3>Langkah 2 &mdash; Pilih Data &amp; Kategori</h3>
                        <p>Centang kolom informasi (seperti Nama, Alamat, Telepon) dan kategori yang ingin diambil.</p>
                    </div>
                </div>
                <div class="bento-step-card">
                    <div class="bento-step-num">3</div>
                    <div class="bento-step-info">
                        <h3>Langkah 3 &mdash; Unduh Hasil Excel</h3>
                        <p>Sistem membaca seluruh halaman secara otomatis dan menyusun file Excel (.xlsx) siap pakai.</p>
                    </div>
                </div>
            </div>

            <!-- Optional Gemini Key Setting -->
            <div class="api-key-box" id="apiSettingsBox" style="<?= $isKeyConfigured ? 'display: none;' : '' ?>">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" style="display: flex; justify-content: space-between; align-items: center;">
                        <span>Kunci Akses AI (Google Gemini API Key)</span>
                        <span style="font-weight: 600; font-size: 0.74rem; color: <?= $isKeyConfigured ? 'var(--emerald)' : 'var(--warning)' ?>;">
                            <?= $isKeyConfigured ? 'Sudah Aktif di Sistem (.env)' : 'Belum Disetel di .env' ?>
                        </span>
                    </label>
                    <input type="password" id="geminiApiKeyInput" class="form-control" placeholder="Opsional: Masukkan Gemini API Key jika ingin menggunakan kunci sendiri" value="">
                    <p class="form-text">Model AI Aktif: <code style="font-family: 'JetBrains Mono', monospace;"><?= esc($currentModel) ?></code></p>
                </div>
            </div>

            <!-- Segmented Pill Switcher -->
            <div class="workspace-top-row">
                <div class="nav-tabs">
                    <button type="button" class="tab-btn active" id="tabUrlBtn" onclick="switchTab('url')">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="2" y1="12" x2="22" y2="12"></line>
                            <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
                        </svg>
                        <span>Ambil dari Website</span>
                    </button>
                    <button type="button" class="tab-btn" id="tabPdfBtn" onclick="switchTab('pdf')">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" y1="13" x2="8" y2="13"></line>
                            <line x1="16" y1="17" x2="8" y2="17"></line>
                        </svg>
                        <span>Ambil dari Dokumen PDF</span>
                    </button>
                </div>

                <div style="display: flex; align-items: center; gap: 0.75rem;">
                    <span id="analyzeLoadingText" style="display: none; font-size: 0.815rem; color: var(--primary); font-weight: 600;">
                        <span class="spinner" style="width: 14px; height: 14px; vertical-align: middle; margin-right: 0.4rem;"></span>
                        Sedang memeriksa &amp; mengenali kolom data...
                    </span>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="toggleApiSettings()">
                        <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="3"></circle>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                        </svg>
                        <span>Pengaturan AI</span>
                    </button>
                </div>
            </div>

            <!-- Form Analisa Struktur -->
            <form id="analyzeForm" action="javascript:void(0);" onsubmit="event.preventDefault(); return false;">
                <input type="hidden" name="source_type" id="sourceTypeInput" value="url">

                <!-- Tab 1: Website URL Input -->
                <div class="tab-pane active" id="urlPane">
                    <div class="command-input-wrapper">
                        <span class="command-input-icon">
                            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path>
                                <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>
                            </svg>
                        </span>
                        <input type="url" id="targetUrl" name="target_url" class="command-url-input" placeholder="Contoh: https://direktori-usaha.go.id/daftar-perusahaan" onkeydown="if(event.key === 'Enter'){ event.preventDefault(); event.stopPropagation(); handleAnalyzeSubmit(event); return false; }">
                    </div>
                    <div class="helper-hint">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="16" x2="12" y2="12"></line>
                            <line x1="12" y1="8" x2="12.01" y2="8"></line>
                        </svg>
                        <span>Tempel alamat lengkap halaman website yang berisi daftar usaha, katalog produk, atau tabel data.</span>
                    </div>
                </div>

                <!-- Tab 2: Interactive PDF Dropzone -->
                <div class="tab-pane" id="pdfPane">
                    <div class="dropzone" id="pdfDropzone" onclick="document.getElementById('pdfFileInput').click()">
                        <div class="dropzone-icon">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="12" y1="18" x2="12" y2="12"></line>
                                <polyline points="9 15 12 12 15 15"></polyline>
                            </svg>
                        </div>
                        <div class="dropzone-title">Klik untuk memilih file PDF atau seret file ke kotak ini</div>
                        <div class="dropzone-desc">Mendukung PDF tabel, direktori multi-kolom, katalog, maupun hasil scan</div>
                        <input type="file" id="pdfFileInput" name="pdf_file" accept=".pdf" style="display: none;" onchange="handleFileSelected(this)">
                    </div>

                    <div class="file-preview" id="filePreview">
                        <div style="display: flex; align-items: center; gap: 0.85rem; min-width: 0;">
                            <div class="file-preview-icon">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                </svg>
                            </div>
                            <div style="min-width: 0;">
                                <strong id="previewFileName" style="font-family: 'JetBrains Mono', monospace; font-size: 0.85rem; color: var(--text-main); display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">filename.pdf</strong>
                                <div class="form-text" id="previewFileSize" style="font-family: 'JetBrains Mono', monospace; margin-top: 0.1rem; color: #047857;">0 KB</div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-danger btn-sm" onclick="clearSelectedFile()">Ganti / Hapus File</button>
                    </div>
                </div>

                <!-- Alert Error Visual -->
                <div id="analyzeErrorAlert" class="alert alert-danger" style="display: none; margin-top: 1.15rem; padding: 0.9rem 1.1rem; background-color: #FEF2F2; border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 12px; color: #991B1B; font-size: 0.835rem;">
                    <div style="display: flex; align-items: flex-start; gap: 0.65rem;">
                        <svg class="svg-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" style="color: #DC2626; margin-top: 0.1rem;">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="8" x2="12" y2="12"></line>
                            <line x1="12" y1="16" x2="12.01" y2="16"></line>
                        </svg>
                        <div style="flex: 1;">
                            <strong id="analyzeErrorTitle" style="display: block; font-weight: 700; margin-bottom: 0.15rem;">Tidak Dapat Memeriksa Sumber Data</strong>
                            <div id="analyzeErrorMessage" style="font-size: 0.8rem; line-height: 1.45; word-break: break-word;"></div>
                        </div>
                        <button type="button" onclick="document.getElementById('analyzeErrorAlert').style.display='none'" style="background: none; border: none; font-size: 1.25rem; color: #991B1B; cursor: pointer; line-height: 1;">&times;</button>
                    </div>
                </div>

                <!-- Action Button -->
                <div style="margin-top: 1.35rem; display: flex; justify-content: flex-end; align-items: center;">
                    <button type="button" class="btn btn-primary btn-analyze-main" id="btnAnalyze" onclick="event.preventDefault(); event.stopPropagation(); handleAnalyzeSubmit(event); return false;">
                        <svg class="svg-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <span>Periksa &amp; Analisa Data</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODUL 5.1: KARTU RIWAYAT EKSTRAKSI DI BERANDA -->
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">
                    <svg class="svg-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" style="color: var(--primary);">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                    <span>Riwayat Pengambilan Data &amp; File Excel</span>
                </h2>
                <p class="card-subtitle">Daftar hasil ekstraksi yang sudah pernah Anda proses dan siap diunduh kapan saja</p>
            </div>
            <div style="position: relative; width: 280px; max-width: 100%;">
                <svg class="svg-icon-sm" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" style="position: absolute; left: 0.8rem; top: 50%; transform: translateY(-50%); color: #94A3B8; pointer-events: none;">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <input type="text" id="historySearchInput" class="form-control" style="height: 38px; font-size: 0.8rem; padding: 0 0.8rem 0 2.3rem; background: #F8FAFC;" placeholder="Cari riwayat atau nama file..." onkeyup="filterHistoryTable()">
            </div>
        </div>

        <div class="table-container">
            <table class="data-table" id="historyTable">
                <thead>
                    <tr>
                        <th style="width: 64px;">ID</th>
                        <th>Sumber Data</th>
                        <th>Jenis / Kategori Data</th>
                        <th style="text-align: right;">Jumlah Data</th>
                        <th>File Excel (.xlsx)</th>
                        <th>Status</th>
                        <th>Waktu Dibuat</th>
                        <th style="text-align: right;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($jobs)): ?>
                        <tr id="emptyRow">
                            <td colspan="8" style="text-align: center; padding: 3.5rem 1.5rem;">
                                <div style="width: 48px; height: 48px; border-radius: 14px; background: #EFF6FF; color: var(--primary); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 0.75rem;">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                        <polyline points="14 2 14 8 20 8"></polyline>
                                        <line x1="12" y1="18" x2="12" y2="12"></line>
                                        <line x1="9" y1="15" x2="15" y2="15"></line>
                                    </svg>
                                </div>
                                <div style="font-weight: 700; font-size: 0.95rem; color: var(--text-main); margin-bottom: 0.25rem;">Belum Ada Riwayat Pengambilan Data</div>
                                <div style="font-size: 0.825rem; color: var(--text-muted); max-width: 460px; margin: 0 auto;">
                                    Tempel link website atau pilih dokumen PDF pada kotak di atas, lalu klik tombol <strong>Periksa &amp; Analisa Data</strong> untuk memulai.
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($jobs as $job): ?>
                            <tr id="jobRow-<?= $job['id_job'] ?>">
                                <td>
                                    <span style="font-family: 'JetBrains Mono', monospace; font-size: 0.75rem; font-weight: 600; color: var(--text-sub);">
                                        #<?= $job['id_job'] ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="source-cell-flex">
                                        <div class="source-icon-box <?= $job['source_type'] === 'url' ? 'url' : 'pdf' ?>">
                                            <?php if ($job['source_type'] === 'url'): ?>
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                    <circle cx="12" cy="12" r="10"></circle>
                                                    <line x1="2" y1="12" x2="22" y2="12"></line>
                                                    <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
                                                </svg>
                                            <?php else: ?>
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                                    <polyline points="14 2 14 8 20 8"></polyline>
                                                    <line x1="16" y1="13" x2="8" y2="13"></line>
                                                    <line x1="16" y1="17" x2="8" y2="17"></line>
                                                </svg>
                                            <?php endif; ?>
                                        </div>
                                        <div class="source-meta">
                                            <span class="source-title" title="<?= esc($job['source_input']) ?>">
                                                <?= esc($job['source_input']) ?>
                                            </span>
                                            <span class="source-sub" title="<?= esc($job['source_slug'] ?: '-') ?>">
                                                <?= $job['source_type'] === 'url' ? 'Website' : 'Dokumen PDF' ?> &bull; <?= esc($job['source_slug'] ?: '-') ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span style="font-weight: 600; color: var(--text-main); font-size: 0.835rem;">
                                        <?= esc($job['detected_category'] ?: 'Data Umum') ?>
                                    </span>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <span style="font-family: 'JetBrains Mono', monospace; font-weight: 700; color: var(--primary); font-size: 0.9rem; font-variant-numeric: tabular-nums;">
                                        <?= number_format($job['total_rows']) ?>
                                    </span>
                                    <span style="font-size: 0.735rem; color: var(--text-sub); margin-left: 0.2rem;">baris</span>
                                </td>
                                <td>
                                    <?php if (!empty($job['excel_filename'])): ?>
                                        <a href="<?= site_url('scrapping/download/' . $job['id_job']) ?>" class="excel-file-chip" title="Unduh <?= esc($job['excel_filename']) ?>">
                                            <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                                <polyline points="14 2 14 8 20 8"></polyline>
                                            </svg>
                                            <span><?= esc($job['excel_filename']) ?></span>
                                        </a>
                                    <?php else: ?>
                                        <span style="color: var(--text-sub); font-size: 0.75rem;">Belum dibuat</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?= $job['status'] === 'finalizing' ? 'processing' : ($job['status'] === 'analyzed' ? 'pending' : $job['status']) ?>" id="badge-status-<?= $job['id_job'] ?>">
                                        <?php if ($job['status'] === 'analyzed'): ?>
                                            Perlu Dilanjutkan
                                        <?php elseif ($job['status'] === 'finalizing'): ?>
                                            Menyusun Excel
                                        <?php elseif ($job['status'] === 'completed'): ?>
                                            Selesai
                                        <?php elseif ($job['status'] === 'processing'): ?>
                                            Sedang Berjalan
                                        <?php elseif ($job['status'] === 'failed'): ?>
                                            Gagal
                                        <?php else: ?>
                                            <?= ucfirst($job['status']) ?>
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="font-size: 0.775rem; color: var(--text-muted); white-space: nowrap;">
                                        <?= date('d M Y, H:i', strtotime($job['created_at'])) ?>
                                    </div>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <div class="action-btn-group">
                                        <?php if ($job['status'] === 'analyzed' && (int) $job['total_rows'] === 0): ?>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="reopenConfigModal(<?= $job['id_job'] ?>)" title="Pilih Kolom &amp; Mulai Ambil Data">
                                                <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                    <polygon points="5 3 19 12 5 21 5 3"></polygon>
                                                </svg>
                                                <span>Lanjutkan</span>
                                            </button>
                                        <?php elseif ($job['status'] !== 'completed'): ?>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="resumeJobExtraction(<?= $job['id_job'] ?>)" title="Lanjutkan Pengambilan Data">
                                                <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                    <polygon points="5 3 19 12 5 21 5 3"></polygon>
                                                </svg>
                                                <span>Lanjutkan</span>
                                            </button>
                                            <?php if ((int) $job['total_rows'] > 0): ?>
                                                <a href="<?= site_url('scrapping/detail/' . $job['id_job']) ?>" class="btn btn-secondary btn-sm" title="Lihat Tabel Data">
                                                    <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                        <circle cx="12" cy="12" r="3"></circle>
                                                    </svg>
                                                    <span>Lihat Data</span>
                                                </a>
                                            <?php endif; ?>
                                        <?php elseif ($job['status'] === 'completed'): ?>
                                            <a href="<?= site_url('scrapping/detail/' . $job['id_job']) ?>" class="btn btn-secondary btn-sm" title="Lihat Tabel Data">
                                                <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                                <span>Lihat Data</span>
                                            </a>
                                            <?php if (!empty($job['excel_filename'])): ?>
                                                <a href="<?= site_url('scrapping/download/' . $job['id_job']) ?>" class="btn btn-success btn-sm" title="Unduh File Excel (.xlsx)">
                                                    <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                                        <polyline points="7 10 12 15 17 10"></polyline>
                                                        <line x1="12" y1="15" x2="12" y2="3"></line>
                                                    </svg>
                                                    <span>Unduh Excel</span>
                                                </a>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete(<?= $job['id_job'] ?>)" title="Hapus Riwayat">
                                            <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                <polyline points="3 6 5 6 21 6"></polyline>
                                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                            </svg>
                                            <span>Hapus</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- TAHAP 2: MODAL KONFIGURASI KOLOM & FILTER YANG RAMAH PEMULA               -->
<!-- ========================================================================= -->
<div class="modal-overlay" id="configModal" style="display: none;">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <h3 style="font-size: 1.075rem; font-weight: 800; color: var(--text-main); display: flex; align-items: center; gap: 0.5rem;">
                    <svg class="svg-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" style="color: var(--primary);">
                        <polyline points="9 11 12 14 22 4"></polyline>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    <span>Pilih Kolom Data &amp; Kategori yang Ingin Diambil</span>
                </h3>
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.15rem;">
                    Kode Tugas <span id="configJobCode" style="font-family: 'JetBrains Mono', monospace; font-weight: 600;">#JOB</span> &bull; Jenis Data Terbaca: <strong id="configCategoryBadge" style="color: var(--primary);">Katalog Data</strong>
                </p>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="closeConfigModal()">
                <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
                <span>Tutup</span>
            </button>
        </div>

        <div class="modal-body">
            <!-- BAGIAN A: PILIHAN KOLOM DATA -->
            <div class="config-section-box">
                <div class="config-section-header">
                    <div>
                        <span class="config-section-badge">Langkah 2A &mdash; Kolom Tabel Excel</span>
                        <div style="font-size: 0.815rem; color: var(--text-muted); margin-top: 0.3rem;">
                            Centang informasi apa saja yang ingin Anda masukkan ke dalam tabel Excel:
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 0.45rem;">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="selectAllFields(true)">Pilih Semua</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="selectAllFields(false)">Reset</button>
                        <span id="selectedCountBadge" class="pill" style="font-weight: 700; background: #EFF6FF; color: var(--primary); border-color: rgba(37, 99, 235, 0.2);">0 Terpilih</span>
                    </div>
                </div>

                <!-- Checklist Container -->
                <div class="fields-grid" id="fieldsChecklistContainer">
                    <!-- Dynamic Selectable Column Cards Injected Here -->
                </div>

                <!-- Custom Field Adder -->
                <div style="display: flex; gap: 0.5rem;">
                    <input type="text" id="customFieldInput" class="form-control" style="height: 38px; font-size: 0.815rem; padding: 0 0.85rem;" placeholder="Ingin menambah kolom lain? Ketik nama kolom di sini (misal: NPWP, Tahun Berdiri)..." onkeypress="if(event.key === 'Enter'){ event.preventDefault(); addCustomField(); }">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="addCustomField()" style="height: 38px; flex-shrink: 0;">
                        <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        <span>Tambah Kolom</span>
                    </button>
                </div>
            </div>

            <!-- BAGIAN B: FILTER KATEGORI & CAKUPAN HALAMAN -->
            <div class="config-section-box" style="margin-bottom: 0;">
                <div class="config-section-header">
                    <div>
                        <span class="config-section-badge">Langkah 2B &mdash; Filter Kategori &amp; Jumlah Data</span>
                        <div style="font-size: 0.815rem; color: var(--text-muted); margin-top: 0.3rem;">
                            Pilih apakah ingin mengambil semua data sekaligus atau hanya kategori/wilayah tertentu saja:
                        </div>
                    </div>
                    <span class="pill" id="dropdownFoundCount" style="font-size: 0.735rem; background: #EFF6FF; color: var(--primary); border-color: rgba(37, 99, 235, 0.2); font-weight: 700;">0 Kategori Terbaca</span>
                </div>

                <!-- Dropdown Iteration & Multi-Filter Options -->
                <div id="dropdownSelectionBox" style="display: none; margin-bottom: 1.15rem; background: #F8FAFC; border: 1px solid var(--border-solid); border-radius: 12px; padding: 1rem;">
                    <div style="display: flex; gap: 0.65rem; margin-bottom: 0.4rem; flex-wrap: wrap;" id="filterRadioGroup">
                        <label id="lblModeCurrentUrl" style="display: none; align-items: center; gap: 0.48rem; font-size: 0.825rem; font-weight: 600; cursor: pointer; color: #1E40AF; background: #EFF6FF; padding: 0.48rem 0.85rem; border-radius: 9px; border: 1px solid #BFDBFE;">
                            <input type="radio" name="dropdown_mode" id="ddModeCurrentUrl" value="as_input_url" onchange="toggleDropdownMode('as_input_url')" style="accent-color: var(--primary);">
                            <span id="txtModeCurrentUrl">Sesuai Link URL yang Dimasukkan</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 0.48rem; font-size: 0.825rem; font-weight: 600; cursor: pointer; color: var(--text-main); background: #FFFFFF; padding: 0.48rem 0.85rem; border-radius: 9px; border: 1px solid var(--border-solid);">
                            <input type="radio" name="dropdown_mode" id="ddModeAll" value="all" checked onchange="toggleDropdownMode('all')" style="accent-color: var(--primary);">
                            <span>Ambil Semua Data (Otomatis)</span>
                        </label>
                        <label style="display: flex; align-items: center; gap: 0.48rem; font-size: 0.825rem; font-weight: 600; cursor: pointer; color: var(--text-main); background: #FFFFFF; padding: 0.48rem 0.85rem; border-radius: 9px; border: 1px solid var(--border-solid);">
                            <input type="radio" name="dropdown_mode" id="ddModeCustom" value="custom" onchange="toggleDropdownMode('custom')" style="accent-color: var(--primary);">
                            <span>Pilih Kategori Tertentu Saja</span>
                        </label>
                    </div>

                    <!-- Container Checklist Opsi Filter (muncul jika mode custom) -->
                    <div id="customDropdownOptionsContainer" style="display: none; margin-top: 0.8rem; background: #FFFFFF; border: 1px solid var(--border-solid); border-radius: 10px; padding: 0.9rem;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.75rem; font-size: 0.785rem; border-bottom: 1px solid #F1F5F9; padding-bottom: 0.55rem;">
                            <span style="font-weight: 600; color: var(--text-muted);">Centang kategori atau wilayah yang ingin diambil:</span>
                            <div style="display: flex; gap: 0.7rem;">
                                <a href="javascript:void(0)" onclick="selectAllDropdownOptions(true)" style="color: var(--primary); font-weight: 700; text-decoration: none;">Centang Semua</a>
                                <span style="color: #CBD5E1;">|</span>
                                <a href="javascript:void(0)" onclick="selectAllDropdownOptions(false)" style="color: var(--text-muted); font-weight: 600; text-decoration: none;">Hapus Centang</a>
                            </div>
                        </div>
                        <div id="dropdownChecklistGrid" class="filter-groups-wrapper">
                            <!-- Grup & Opsi Filter diinjeksi via JS -->
                        </div>
                    </div>
                </div>

                <!-- Pilihan Mode Pembacaan PDF (PDF Only) -->
                <div id="pdfEngineSelectionBox" style="display: none; margin-bottom: 1.15rem; background: #F8FAFC; border: 1px solid var(--border-solid); border-radius: 12px; padding: 1rem;">
                    <label class="form-label" style="margin-bottom: 0.5rem;">Mode Pembacaan PDF</label>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 0.6rem;">
                        <label style="display: flex; align-items: flex-start; gap: 0.6rem; font-size: 0.815rem; cursor: pointer; color: var(--text-main); background: #FFFFFF; padding: 0.65rem 0.8rem; border-radius: 9px; border: 1px solid var(--border-solid);">
                            <input type="radio" name="pdf_mode" id="pdfModeAuto" value="auto" checked style="margin-top: 0.15rem; accent-color: var(--primary);">
                            <div>
                                <div style="font-weight: 700; color: var(--text-main);">Mode Pembacaan PDF: Otomatis (Direkomendasikan)</div>
                                <div style="font-size: 0.735rem; color: var(--text-muted); margin-top: 0.12rem;">Cocok untuk semua jenis PDF (buku direktori, tabel, maupun PDF hasil scan).</div>
                            </div>
                        </label>
                        <label style="display: flex; align-items: flex-start; gap: 0.6rem; font-size: 0.815rem; cursor: pointer; color: var(--text-main); background: #FFFFFF; padding: 0.65rem 0.8rem; border-radius: 9px; border: 1px solid var(--border-solid);">
                            <input type="radio" name="pdf_mode" id="pdfModeText" value="text" style="margin-top: 0.15rem; accent-color: var(--primary);">
                            <div>
                                <div style="font-weight: 700; color: var(--text-main);">Mode Teks Cepat</div>
                                <div style="font-size: 0.735rem; color: var(--text-muted); margin-top: 0.12rem;">Membaca teks halaman secara cepat untuk dokumen PDF standar.</div>
                            </div>
                        </label>
                    </div>

                    <div style="margin-top: 0.85rem; padding-top: 0.8rem; border-top: 1px solid #E2E8F0;">
                        <label class="form-label" style="margin-bottom: 0.35rem; font-size: 0.8rem;">Cari Kata Kunci / Komoditas Tertentu di PDF (Opsional)</label>
                        <input type="text" id="pdfCustomKeyword" class="form-control" style="height: 38px; font-size: 0.815rem; padding: 0 0.85rem;" placeholder="Kosongkan jika ingin mengambil semua, atau ketik kata kunci (misal: Padi, Palawija)...">
                    </div>
                </div>

                <!-- Deep Pagination Setting -->
                <div id="paginationConfigBox" style="margin-bottom: 1.1rem;">
                    <label class="form-label">Banyaknya Halaman yang Diambil</label>
                    <div class="pagination-options-grid">
                        <label class="scope-card" id="pageCard1" onclick="selectMaxPages(1)">
                            <input type="radio" name="max_pages_option" value="1">
                            <div class="scope-card-title">1 Halaman</div>
                            <div class="scope-card-desc">Coba cepat</div>
                        </label>
                        <label class="scope-card" id="pageCard3" onclick="selectMaxPages(3)">
                            <input type="radio" name="max_pages_option" value="3">
                            <div class="scope-card-title">Maks 3 Hal</div>
                            <div class="scope-card-desc">Ringkas</div>
                        </label>
                        <label class="scope-card active" id="pageCard5" onclick="selectMaxPages(5)">
                            <input type="radio" name="max_pages_option" value="5" checked>
                            <div class="scope-card-title">Maks 5 Hal</div>
                            <div class="scope-card-desc">Disarankan</div>
                        </label>
                        <label class="scope-card" id="pageCard10" onclick="selectMaxPages(10)">
                            <input type="radio" name="max_pages_option" value="10">
                            <div class="scope-card-title">Maks 10 Hal</div>
                            <div class="scope-card-desc">Lebih banyak</div>
                        </label>
                        <label class="scope-card" id="pageCardAll" onclick="selectMaxPages(-1)">
                            <input type="radio" name="max_pages_option" value="-1">
                            <div class="scope-card-title">Semua Hal</div>
                            <div class="scope-card-desc">Sampai selesai</div>
                        </label>
                    </div>
                </div>

                <!-- Scope Options -->
                <div style="margin-bottom: 0.9rem;">
                    <label class="form-label">Jumlah Baris Data yang Diinginkan</label>
                    <div class="scope-options-grid">
                        <label class="scope-card" id="scopeCard5" onclick="selectScope('5')">
                            <input type="radio" name="scope_option" value="5">
                            <div class="scope-card-title">5 Data Contoh</div>
                            <div class="scope-card-desc">Untuk tes hasil cepat</div>
                        </label>

                        <label class="scope-card" id="scopeCard25" onclick="selectScope('25')">
                            <input type="radio" name="scope_option" value="25">
                            <div class="scope-card-title">25 Data</div>
                            <div class="scope-card-desc">Jumlah menengah</div>
                        </label>

                        <label class="scope-card active" id="scopeCardAll" onclick="selectScope('all')">
                            <input type="radio" name="scope_option" value="all" checked>
                            <div class="scope-card-title">Semua Data</div>
                            <div class="scope-card-desc">Ambil seluruh data</div>
                        </label>
                    </div>
                </div>

                <!-- Master-Detail Option (Website Only) -->
                <div id="masterDetailContainer" style="display: none; background: #F8FAFC; border: 1px solid var(--border-solid); border-radius: 10px; padding: 0.85rem 1rem;">
                    <label style="display: flex; align-items: center; gap: 0.65rem; cursor: pointer; font-size: 0.835rem; font-weight: 700; color: var(--text-main);">
                        <input type="checkbox" id="includeDetailCheckbox" checked style="width: 16px; height: 16px; accent-color: var(--primary);">
                        <span>Buka rincian profil setiap item untuk melengkapi Alamat, Telepon &amp; Email</span>
                    </label>
                    <p class="form-text" style="margin-left: 1.65rem; margin-top: 0.18rem;">
                        Sistem akan otomatis membuka halaman detail tiap item agar informasi kontak dan alamat terekstrak lengkap.
                    </p>
                </div>
            </div>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeConfigModal()">Batal</button>
            <button type="button" class="btn btn-primary" id="btnStartExtract" onclick="submitExtraction()" style="padding: 0.68rem 1.35rem; font-size: 0.88rem; font-weight: 700;">
                <svg class="svg-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polygon points="5 3 19 12 5 21 5 3"></polygon>
                </svg>
                <span>Mulai Ambil Data Sekarang</span>
            </button>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- TAHAP 3: MODAL PROGRES EKSTRAKSI YANG RAMAH PEMULA & MENENANGKAN          -->
<!-- ========================================================================= -->
<div class="modal-overlay" id="progressModal" style="display: none;">
    <div class="modal-card" style="max-width: 720px;">
        <div class="modal-header">
            <div style="display: flex; align-items: center; gap: 0.8rem;">
                <div class="spinner" id="progressSpinner"></div>
                <div>
                    <h3 style="font-size: 1.05rem; font-weight: 800; color: var(--text-main);" id="progressModalTitle">
                        Sedang Mengambil &amp; Menyusun Data Anda
                    </h3>
                    <p style="font-size: 0.785rem; color: var(--text-muted);" id="progressModalSub">
                        Sedang membaca dan mengelompokkan data halaman demi halaman, mohon tunggu sebentar...
                    </p>
                </div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="closeProgressModal(false)">
                <svg class="svg-icon-sm" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
                <span>Tutup</span>
            </button>
        </div>

        <div class="modal-body">
            <!-- Modern Progress Bar (height: 10px) -->
            <div style="background: #F8FAFC; border: 1px solid var(--border-solid); border-radius: 14px; padding: 1.05rem 1.2rem; margin-bottom: 1.15rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.6rem; font-size: 0.835rem; font-weight: 700;">
                    <span id="batchProgressLabel" style="color: var(--text-main);">Menyiapkan pengambilan data...</span>
                    <span id="batchPercentLabel" style="font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; color: var(--primary); font-size: 0.98rem; font-weight: 800;">0%</span>
                </div>
                <div style="width: 100%; height: 10px; background-color: #E2E8F0; border-radius: 999px; overflow: hidden;">
                    <div id="batchProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, var(--primary), var(--emerald)); border-radius: 999px; transition: width 0.35s ease;"></div>
                </div>
                <div style="display: flex; justify-content: space-between; font-family: 'JetBrains Mono', monospace; font-size: 0.74rem; color: var(--text-muted); margin-top: 0.55rem; font-variant-numeric: tabular-nums;">
                    <span id="batchProcessedCount">0 / 0 Halaman Diproses</span>
                    <span id="batchRowsExtracted">0 Baris Data Tersimpan</span>
                </div>
            </div>

            <!-- Visual Progress Tracker 4 Tahap -->
            <div class="stepper" id="stepperContainer">
                <div class="step-item active" id="pStep1">
                    <div class="step-top">
                        <div class="step-icon">1</div>
                        <div class="step-text"><h4>Menyiapkan Sumber</h4></div>
                    </div>
                    <div class="step-text"><p>Menyusun daftar halaman yang akan dibaca.</p></div>
                </div>
                <div class="step-item" id="pStep2">
                    <div class="step-top">
                        <div class="step-icon">2</div>
                        <div class="step-text"><h4>Membaca Halaman</h4></div>
                    </div>
                    <div class="step-text"><p>Mengambil informasi dari setiap halaman.</p></div>
                </div>
                <div class="step-item" id="pStep3">
                    <div class="step-top">
                        <div class="step-icon">3</div>
                        <div class="step-text"><h4>Merapikan Kolom</h4></div>
                    </div>
                    <div class="step-text"><p>Menyusun data ke kolom yang Anda pilih.</p></div>
                </div>
                <div class="step-item" id="pStep4">
                    <div class="step-top">
                        <div class="step-icon">4</div>
                        <div class="step-text"><h4>Membuat File Excel</h4></div>
                    </div>
                    <div class="step-text"><p>Menyimpan laporan Excel (.xlsx) siap unduh.</p></div>
                </div>
            </div>

            <!-- Completion Box (Hidden by default) -->
            <div class="success-result-box" id="successResultBox" style="display: none;">
                <div class="success-icon-badge">
                    <svg class="svg-icon-lg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                </div>
                <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--text-main); margin-bottom: 0.3rem;">
                    Pengambilan Data Selesai
                </h3>
                <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 1.15rem;">
                    Berhasil mengumpulkan <strong id="successTotalRows" style="color: #047857;">0</strong> dan menyimpannya ke dalam file Excel.
                </p>

                <div style="display: flex; gap: 0.7rem; justify-content: center; flex-wrap: wrap;">
                    <a href="#" id="btnDownloadExcelSuccess" class="btn btn-success" style="padding: 0.65rem 1.25rem; font-weight: 700;">
                        <svg class="svg-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Unduh File Excel (.xlsx)</span>
                    </a>
                    <a href="#" id="btnPreviewDetailSuccess" class="btn btn-primary" style="padding: 0.65rem 1.25rem;">
                        <svg class="svg-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <span>Lihat Tabel Data</span>
                    </a>
                </div>
            </div>

            <!-- Collapsible Technical Log Output -->
            <div style="margin-top: 0.75rem;">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <span style="font-size: 0.75rem; font-weight: 600; color: var(--text-muted);">Catatan Aktivitas Sistem</span>
                    <button type="button" class="btn btn-secondary btn-sm" id="btnToggleProcessLog" onclick="toggleProcessLogDetail()" style="height: 28px; padding: 0 0.65rem; font-size: 0.72rem;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="4 17 10 11 4 5"></polyline>
                            <line x1="12" y1="19" x2="20" y2="19"></line>
                        </svg>
                        <span>Tampilkan / Sembunyikan Detail Proses</span>
                    </button>
                </div>
                <div class="log-box" id="processLogBox" style="display: block;">Menyiapkan pengambilan data...</div>
            </div>
        </div>

        <div class="modal-footer" id="progressModalFooter">
            <span style="font-size: 0.75rem; color: var(--text-muted);">
                Data disimpan otomatis secara bertahap agar tetap aman meskipun halaman banyak.
            </span>
            <button type="button" class="btn btn-secondary btn-sm" onclick="closeProgressModal(true)">Selesai &amp; Muat Ulang</button>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    // State Variables
    let currentJobId = null;
    let currentJobCode = '';
    let currentSourceType = 'url';
    let currentSelectedScope = '5';
    let currentSelectedMaxPages = 5;
    let pollIntervalId = null;
    let isAnalyzing = false;

    const ANALYZE_BTN_DEFAULT_HTML = `
        <svg class="svg-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>
        <span>Periksa &amp; Analisa Data</span>
    `;

    // Tabs Switcher
    function switchTab(type) {
        currentSourceType = type;
        const sourceTypeInput = document.getElementById('sourceTypeInput');
        if (sourceTypeInput) sourceTypeInput.value = type;

        const tabUrlBtn = document.getElementById('tabUrlBtn');
        const tabPdfBtn = document.getElementById('tabPdfBtn');
        const urlPane = document.getElementById('urlPane');
        const pdfPane = document.getElementById('pdfPane');

        if (type === 'url') {
            if (tabUrlBtn) tabUrlBtn.classList.add('active');
            if (tabPdfBtn) tabPdfBtn.classList.remove('active');
            if (urlPane) urlPane.classList.add('active');
            if (pdfPane) pdfPane.classList.remove('active');
        } else {
            if (tabPdfBtn) tabPdfBtn.classList.add('active');
            if (tabUrlBtn) tabUrlBtn.classList.remove('active');
            if (pdfPane) pdfPane.classList.add('active');
            if (urlPane) urlPane.classList.remove('active');
        }
    }

    // BARU: pilih mode lalu sembunyikan tab lawannya (lock = true), atau tampilkan keduanya (lock = false)
function setScrapMode(type, lock = true) {
    switchTab(type);

    const tabUrlBtn = document.getElementById('tabUrlBtn');
    const tabPdfBtn = document.getElementById('tabPdfBtn');

    if (lock) {
        if (tabUrlBtn) tabUrlBtn.style.display = (type === 'url') ? '' : 'none';
        if (tabPdfBtn) tabPdfBtn.style.display = (type === 'pdf') ? '' : 'none';
    } else {
        if (tabUrlBtn) tabUrlBtn.style.display = '';
        if (tabPdfBtn) tabPdfBtn.style.display = '';
    }

    // Kosongkan input mode lawan supaya tidak ikut terkirim
    if (type === 'url') {
        clearSelectedFile();
    } else {
        const urlInput = document.getElementById('targetUrl');
        if (urlInput) urlInput.value = '';
    }
}
window.setScrapMode = setScrapMode;

// BARU: dukung pemanggilan lewat URL, mis. /scrapping?mode=url atau /scrapping?mode=pdf
document.addEventListener('DOMContentLoaded', function () {
    const mode = new URLSearchParams(window.location.search).get('mode');
    if (mode === 'url' || mode === 'pdf') {
        setScrapMode(mode);
    }
});

    function toggleApiSettings() {
        const box = document.getElementById('apiSettingsBox');
        if (box) {
            box.style.display = box.style.display === 'none' ? 'block' : 'none';
        }
    }

    function toggleProcessLogDetail() {
        const box = document.getElementById('processLogBox');
        if (box) {
            box.style.display = box.style.display === 'none' ? 'block' : 'none';
        }
    }

    // DOM Ready Initialization
    document.addEventListener('DOMContentLoaded', function() {
        const analyzeForm = document.getElementById('analyzeForm');
        if (analyzeForm) {
            analyzeForm.addEventListener('submit', function(e) {
                e.preventDefault();
                e.stopPropagation();
                handleAnalyzeSubmit(e);
                return false;
            });
        }

        const targetUrlInput = document.getElementById('targetUrl');
        if (targetUrlInput) {
            targetUrlInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    handleAnalyzeSubmit(e);
                    return false;
                }
            });
        }

        const btnAnalyze = document.getElementById('btnAnalyze');
        if (btnAnalyze) {
            btnAnalyze.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                handleAnalyzeSubmit(e);
                return false;
            });
        }

        // Drag & Drop Handlers
        const dropzone = document.getElementById('pdfDropzone');
        if (dropzone) {
            ['dragenter', 'dragover'].forEach(name => {
                dropzone.addEventListener(name, (e) => {
                    e.preventDefault();
                    dropzone.classList.add('dragover');
                });
            });

            ['dragleave', 'drop'].forEach(name => {
                dropzone.addEventListener(name, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('dragover');
                });
            });

            dropzone.addEventListener('drop', (e) => {
                const files = e.dataTransfer ? e.dataTransfer.files : null;
                if (files && files.length > 0) {
                    const file = files[0];
                    if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                        const pdfFileInput = document.getElementById('pdfFileInput');
                        if (pdfFileInput) pdfFileInput.files = files;
                        showFilePreview(file);
                    } else {
                        showToast('Format File Tidak Sesuai', 'Mohon pilih dokumen dengan format .pdf.', 'error');
                    }
                }
            });
        }
    });

    // Global Event Delegation for #btnAnalyze and #analyzeForm
    document.addEventListener('submit', function(e) {
        if (e.target && e.target.id === 'analyzeForm') {
            e.preventDefault();
            e.stopPropagation();
            handleAnalyzeSubmit(e);
            return false;
        }
    }, true);

    document.addEventListener('click', function(e) {
        if (!e.target || typeof e.target.closest !== 'function') return;
        const btn = e.target.closest('#btnAnalyze');
        if (btn) {
            e.preventDefault();
            e.stopPropagation();
            if (!btn.disabled && !isAnalyzing) {
                handleAnalyzeSubmit(e);
            }
        }
    });

    window.handleAnalyzeClick = handleAnalyzeSubmit;

    function handleFileSelected(input) {
        if (input && input.files && input.files[0]) {
            showFilePreview(input.files[0]);
        }
    }

    function showFilePreview(file) {
        if (!file) return;
        const previewFileName = document.getElementById('previewFileName');
        const previewFileSize = document.getElementById('previewFileSize');
        const filePreview = document.getElementById('filePreview');
        const pdfDropzone = document.getElementById('pdfDropzone');

        if (previewFileName) previewFileName.innerText = file.name;
        const kb = (file.size / 1024).toFixed(1);
        if (previewFileSize) previewFileSize.innerText = `${kb} KB`;
        if (filePreview) filePreview.style.display = 'flex';
        if (pdfDropzone) pdfDropzone.style.display = 'none';
    }

    function clearSelectedFile() {
        const pdfFileInput = document.getElementById('pdfFileInput');
        const filePreview = document.getElementById('filePreview');
        const pdfDropzone = document.getElementById('pdfDropzone');

        if (pdfFileInput) pdfFileInput.value = '';
        if (filePreview) filePreview.style.display = 'none';
        if (pdfDropzone) pdfDropzone.style.display = 'block';
    }

    // =========================================================================
    // TAHAP 1: QUICK WEBSITE / PDF ANALYZER
    // =========================================================================
    async function handleAnalyzeSubmit(e) {
        if (e) {
            if (typeof e.preventDefault === 'function') e.preventDefault();
            if (typeof e.stopPropagation === 'function') e.stopPropagation();
        }

        if (isAnalyzing) {
            return false;
        }

        const errorAlert = document.getElementById('analyzeErrorAlert');
        const errorTitle = document.getElementById('analyzeErrorTitle');
        const errorMessage = document.getElementById('analyzeErrorMessage');
        if (errorAlert) {
            errorAlert.style.display = 'none';
        }

        const typeInput = document.getElementById('sourceTypeInput');
        const type = typeInput ? typeInput.value : (currentSourceType || 'url');
        const btn = document.getElementById('btnAnalyze');
        const loadingText = document.getElementById('analyzeLoadingText');

        if (type === 'url') {
            const urlInput = document.getElementById('targetUrl');
            const url = urlInput ? urlInput.value.trim() : '';
            if (!url) {
                if (errorAlert) {
                    if (errorTitle) errorTitle.innerText = 'Alamat Website Belum Diisi';
                    if (errorMessage) errorMessage.innerText = 'Silakan tempel alamat URL halaman website terlebih dahulu.';
                    errorAlert.style.display = 'block';
                }
                showToast('Alamat Website Kosong', 'Silakan tempel alamat URL website terlebih dahulu.', 'warning');
                return false;
            }
        } else {
            const fileInput = document.getElementById('pdfFileInput');
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                if (errorAlert) {
                    if (errorTitle) errorTitle.innerText = 'File PDF Belum Dipilih';
                    if (errorMessage) errorMessage.innerText = 'Silakan klik kotak unggah atau seret dokumen PDF Anda terlebih dahulu.';
                    errorAlert.style.display = 'block';
                }
                showToast('File PDF Belum Dipilih', 'Silakan pilih dokumen PDF terlebih dahulu.', 'warning');
                return false;
            }
        }

        isAnalyzing = true;
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner" style="width: 15px; height: 15px; margin-right: 0.4rem;"></span><span>Sedang Memeriksa...</span>';
        }
        if (loadingText) {
            loadingText.style.display = 'inline-block';
        }

        try {
            const formElem = document.getElementById('analyzeForm');
            const formData = formElem ? new FormData(formElem) : new FormData();
            formData.set('source_type', type);
            if (type === 'url') {
                const urlInput = document.getElementById('targetUrl');
                if (urlInput) formData.set('target_url', urlInput.value.trim());
            }

            const apiKeyInput = document.getElementById('geminiApiKeyInput');
            const customKey = apiKeyInput ? apiKeyInput.value.trim() : '';
            if (customKey) {
                formData.append('gemini_api_key', customKey);
            }

            const res = await fetch('<?= rtrim(base_url('scrapping/analyze'), '/') ?>', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            });

            const resText = await res.text();
            let data;
            try {
                data = JSON.parse(resText);
            } catch (jsonErr) {
                console.error("Non-JSON Response from Server:", resText);
                throw new Error("Respons server tidak valid (bukan JSON): " + resText.substring(0, 250));
            }

            if (res.ok && data.status === 'success') {
                showToast('Pemeriksaan Selesai', data.message || 'Kolom dan struktur data berhasil dikenali.', 'success');
                openConfigModal(
                    data.job_id,
                    data.detected_category || 'Data Terstruktur',
                    data.detected_fields || [],
                    data.detected_filters || data.available_filters || [],
                    data.detected_dropdowns || data.available_dropdowns || [],
                    data.source_type || type,
                    Boolean(data.has_input_query || data.has_initial_query),
                    data.initial_query_string || '',
                    parseInt(data.total_pages || 1, 10)
                );
            } else {
                const errMsg = data.message || 'Tidak dapat mengenali struktur data dari sumber tersebut.';
                if (errorAlert) {
                    if (errorTitle) errorTitle.innerText = `Gagal Memeriksa Sumber Data (HTTP ${res.status})`;
                    if (errorMessage) errorMessage.innerText = errMsg;
                    errorAlert.style.display = 'block';
                }
                showToast('Gagal Memeriksa', errMsg, 'error');
            }
        } catch (err) {
            if (errorAlert) {
                if (errorTitle) errorTitle.innerText = 'Kendala Koneksi / Pemrosesan';
                if (errorMessage) errorMessage.innerText = err.message;
                errorAlert.style.display = 'block';
            }
            showToast('Kendala Koneksi', err.message, 'error');
        } finally {
            isAnalyzing = false;
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = ANALYZE_BTN_DEFAULT_HTML;
            }
            if (loadingText) {
                loadingText.style.display = 'none';
            }
        }

        return false;
    }

    // =========================================================================
    // TAHAP 2: INTERACTIVE FIELD PICKER & CONFIGURATION MODAL
    // =========================================================================
    function openConfigModal(jobId, category, fields = [], filters = [], dropdowns = [], sourceType = 'url', hasInitialQuery = false, initialQueryString = '', totalPages = 1) {
        currentJobId = jobId;
        currentSourceType = sourceType || 'url';
        const jobCodeElem = document.getElementById('configJobCode');
        if (jobCodeElem) jobCodeElem.innerText = `#${jobId}`;
        const catBadgeElem = document.getElementById('configCategoryBadge');
        if (catBadgeElem) catBadgeElem.innerText = category || 'Data Terstruktur';

        renderFieldCards(fields || []);
        renderDropdownSection(dropdowns || [], filters || [], Boolean(hasInitialQuery), initialQueryString || '');

        const countBadge = document.getElementById('dropdownFoundCount');
        const dropdownBox = document.getElementById('dropdownSelectionBox');
        const masterDetailBox = document.getElementById('masterDetailContainer');
        const paginationBox = document.getElementById('paginationConfigBox');
        const pageCardAll = document.getElementById('pageCardAll');
        const pdfEngineBox = document.getElementById('pdfEngineSelectionBox');

        if (currentSourceType === 'pdf') {
            const pdfPageCount = Math.max(1, parseInt(totalPages || 1, 10));
            const hasPdfFilters = Array.isArray(filters) && filters.length > 0;
            if (countBadge) {
                countBadge.innerText = hasPdfFilters 
                    ? `PDF (${pdfPageCount} Halaman, ${filters.length} Kategori)`
                    : `PDF (${pdfPageCount} Halaman)`;
                countBadge.style.display = 'inline-flex';
            }
            if (dropdownBox) {
                dropdownBox.style.display = hasPdfFilters ? 'block' : 'none';
            }
            if (masterDetailBox) {
                masterDetailBox.style.display = 'none';
            }
            if (pdfEngineBox) {
                pdfEngineBox.style.display = 'block';
            }
            if (paginationBox) {
                paginationBox.style.display = 'block';
                const pgLabel = paginationBox.querySelector('.form-label');
                if (pgLabel) {
                    pgLabel.innerText = `Jumlah Halaman PDF yang Diambil (Total: ${pdfPageCount} Halaman)`;
                }
            }
            if (pageCardAll) {
                const titleEl = pageCardAll.querySelector('.scope-card-title');
                const descEl = pageCardAll.querySelector('.scope-card-desc');
                if (titleEl) titleEl.innerText = 'Semua Halaman PDF';
                if (descEl) descEl.innerText = `Seluruh ${pdfPageCount} hal`;
            }
            selectMaxPages(-1);
            selectScope('all');
        } else {
            if (pdfEngineBox) {
                pdfEngineBox.style.display = 'none';
            }
            if (masterDetailBox) {
                masterDetailBox.style.display = 'block';
            }
            if (paginationBox) {
                paginationBox.style.display = 'block';
                const pgLabel = paginationBox.querySelector('.form-label');
                if (pgLabel) {
                    pgLabel.innerText = 'Banyaknya Halaman yang Diambil (Per Kategori)';
                }
            }
            if (pageCardAll) {
                const titleEl = pageCardAll.querySelector('.scope-card-title');
                const descEl = pageCardAll.querySelector('.scope-card-desc');
                if (titleEl) titleEl.innerText = 'Semua Hal';
                if (descEl) descEl.innerText = 'Sampai selesai';
            }
            selectMaxPages(5);
            selectScope('5');
        }

        const configModal = document.getElementById('configModal');
        if (configModal) {
            configModal.style.display = 'flex';
        }
    }

    function renderDropdownSection(dropdowns = [], filters = [], hasInitialQuery = false, initialQueryString = '') {
        const box = document.getElementById('dropdownSelectionBox');
        const grid = document.getElementById('dropdownChecklistGrid');
        const countBadge = document.getElementById('dropdownFoundCount');
        const customContainer = document.getElementById('customDropdownOptionsContainer');
        const lblCurrentUrl = document.getElementById('lblModeCurrentUrl');
        const txtCurrentUrl = document.getElementById('txtModeCurrentUrl');

        if (!grid) return;
        grid.innerHTML = '';

        const groupedOptions = {};
        let totalCount = 0;

        if (dropdowns && Array.isArray(dropdowns) && dropdowns.length > 0) {
            dropdowns.forEach(dd => {
                const grpName = dd.label || dd.name || 'Pilihan Kategori';
                if (!groupedOptions[grpName]) groupedOptions[grpName] = [];
                if (dd.options && Array.isArray(dd.options)) {
                    dd.options.forEach(opt => {
                        let optObj = null;
                        if (typeof opt === 'object' && opt !== null) {
                            const pVal = (opt.param_value !== undefined && opt.param_value !== null)
                                ? String(opt.param_value)
                                : ((opt.value !== undefined && opt.value !== null) ? String(opt.value) : (opt.label || ''));
                            const pName = opt.param_name || opt.param || dd.param_name || dd.param || dd.name || 'filter';
                            optObj = {
                                group: opt.group || opt.group_name || grpName,
                                group_name: opt.group_name || opt.group || grpName,
                                param_name: pName,
                                param_value: pVal,
                                value: pVal,
                                label: opt.label || opt.name || pVal,
                                form_action: opt.form_action || dd.form_action || '',
                                hidden_inputs: opt.hidden_inputs || dd.hidden_inputs || {}
                            };
                        } else {
                            const valStr = String(opt).trim();
                            const pName = dd.param_name || dd.param || dd.name || 'filter';
                            optObj = {
                                group: grpName,
                                group_name: grpName,
                                param_name: pName,
                                param_value: valStr,
                                value: valStr,
                                label: valStr,
                                form_action: dd.form_action || '',
                                hidden_inputs: dd.hidden_inputs || {}
                            };
                        }
                        const low = optObj.label.toLowerCase();
                        if (optObj.label && !low.includes('pilih') && !low.includes('select') && !low.includes('--') && optObj.label !== '[object Object]') {
                            groupedOptions[grpName].push(optObj);
                            totalCount++;
                        }
                    });
                }
            });
        } else if (filters && Array.isArray(filters) && filters.length > 0) {
            filters.forEach(f => {
                const grpName = (typeof f === 'object' && f !== null && (f.group || f.group_name)) ? (f.group || f.group_name) : 'Pilihan Kategori';
                if (!groupedOptions[grpName]) groupedOptions[grpName] = [];

                let optObj = null;
                if (typeof f === 'object' && f !== null) {
                    const pVal = (f.param_value !== undefined && f.param_value !== null)
                        ? String(f.param_value)
                        : ((f.value !== undefined && f.value !== null) ? String(f.value) : (f.label || ''));
                    const pName = f.param_name || f.param || 'filter';
                    optObj = {
                        group: f.group || f.group_name || grpName,
                        group_name: f.group_name || f.group || grpName,
                        param_name: pName,
                        param_value: pVal,
                        value: pVal,
                        label: f.label || f.name || pVal,
                        form_action: f.form_action || '',
                        hidden_inputs: f.hidden_inputs || {}
                    };
                } else {
                    const valStr = String(f).trim();
                    optObj = {
                        group: grpName,
                        group_name: grpName,
                        param_name: 'filter',
                        param_value: valStr,
                        value: valStr,
                        label: valStr,
                        form_action: '',
                        hidden_inputs: {}
                    };
                }
                const low = optObj.label.toLowerCase();
                if (optObj.label && !low.includes('pilih') && !low.includes('select') && !low.includes('--') && optObj.label !== '[object Object]') {
                    groupedOptions[grpName].push(optObj);
                    totalCount++;
                }
            });
        }

        const isPdf = currentSourceType === 'pdf';
        if ((totalCount > 0 || hasInitialQuery) && (currentSourceType === 'url' || isPdf)) {
            if (countBadge) {
                if (isPdf) {
                    countBadge.innerText = `${totalCount} Kategori Terbaca`;
                } else {
                    countBadge.innerText = totalCount > 0 ? `${totalCount} Pilihan Kategori` : 'Filter Link Aktif';
                }
                countBadge.style.display = 'inline-flex';
            }
            box.style.display = 'block';

            if (isPdf) {
                if (lblCurrentUrl) lblCurrentUrl.style.display = 'none';
                const ddModeAll = document.getElementById('ddModeAll');
                if (ddModeAll) ddModeAll.checked = true;
                if (customContainer) customContainer.style.display = 'none';
            } else if (hasInitialQuery) {
                if (lblCurrentUrl) lblCurrentUrl.style.display = 'inline-flex';
                if (txtCurrentUrl) {
                    if (initialQueryString) {
                        const displayQuery = initialQueryString.length > 35 ? initialQueryString.substring(0, 32) + '...' : initialQueryString;
                        txtCurrentUrl.innerHTML = `Sesuai Link URL (<code style="font-size:0.75rem; color:#1E40AF;">?${escapeHtml(displayQuery)}</code>)`;
                    } else {
                        txtCurrentUrl.innerText = 'Sesuai Link URL yang Dimasukkan';
                    }
                }
                const ddModeCurrentUrl = document.getElementById('ddModeCurrentUrl');
                if (ddModeCurrentUrl) ddModeCurrentUrl.checked = true;
                if (customContainer) customContainer.style.display = 'none';
            } else {
                if (lblCurrentUrl) lblCurrentUrl.style.display = 'none';
                const ddModeAll = document.getElementById('ddModeAll');
                if (ddModeAll) ddModeAll.checked = true;
                if (customContainer) customContainer.style.display = 'none';
            }

            let groupIdx = 0;
            for (const [groupName, options] of Object.entries(groupedOptions)) {
                if (options.length === 0) continue;
                const groupDomId = `filterGroup_${groupIdx++}`;

                const groupCard = document.createElement('div');
                groupCard.className = 'filter-group-card';
                groupCard.id = groupDomId;

                const topBar = document.createElement('div');
                topBar.className = 'filter-group-top';
                topBar.innerHTML = `
                    <div style="display: flex; align-items: center; gap: 0.45rem;">
                        <span style="background: #EFF6FF; color: var(--primary); padding: 2px 8px; border-radius: 6px; font-size: 0.68rem; font-weight: 800; text-transform: uppercase;">Kelompok</span>
                        <strong style="font-size: 0.825rem; color: #0F172A;">${escapeHtml(groupName)}</strong>
                        <span style="font-size: 0.735rem; color: #64748B;">(${options.length} pilihan)</span>
                    </div>
                    <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.4rem;">
                        <div class="filter-search-wrap">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                            <input type="text" class="filter-search-input" placeholder="Cari kategori..." oninput="filterGroupOptions(this, '${groupDomId}')">
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" style="height: 30px; padding: 0 0.6rem; font-size: 0.72rem;" onclick="toggleGroupCheckboxes('${groupDomId}', true)">Pilih Semua</button>
                        <button type="button" class="btn btn-secondary btn-sm" style="height: 30px; padding: 0 0.6rem; font-size: 0.72rem;" onclick="toggleGroupCheckboxes('${groupDomId}', false)">Reset</button>
                    </div>
                `;
                groupCard.appendChild(topBar);

                const optionsGrid = document.createElement('div');
                optionsGrid.className = 'filter-group-options-grid';

                options.forEach(opt => {
                    const optJson = JSON.stringify(opt);
                    const label = document.createElement('label');
                    label.className = 'filter-option-item';
                    label.setAttribute('data-search-label', (opt.label || '').toLowerCase());
                    label.innerHTML = `
                        <input type="checkbox" class="dd-option-cb" 
                            data-group="${escapeHtml(opt.group_name)}" 
                            data-param="${escapeHtml(opt.param_name)}" 
                            data-value="${escapeHtml(opt.value)}" 
                            data-label="${escapeHtml(opt.label)}" 
                            value="${escapeHtml(optJson)}" 
                            checked style="accent-color: var(--primary);">
                        <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapeHtml(opt.label)}">${escapeHtml(opt.label)}</span>
                    `;
                    optionsGrid.appendChild(label);
                });

                groupCard.appendChild(optionsGrid);
                grid.appendChild(groupCard);
            }
        } else {
            if (countBadge) countBadge.style.display = 'none';
            if (box) box.style.display = 'none';
        }
    }

    function filterGroupOptions(inputEl, groupDomId) {
        const query = (inputEl && inputEl.value ? inputEl.value : '').toLowerCase().trim();
        const groupCard = document.getElementById(groupDomId);
        if (!groupCard) return;
        const items = groupCard.querySelectorAll('.filter-option-item');
        items.forEach(item => {
            const labelText = item.getAttribute('data-search-label') || '';
            item.style.display = (!query || labelText.includes(query)) ? 'flex' : 'none';
        });
    }

    function toggleGroupCheckboxes(groupDomId, checked) {
        const groupCard = document.getElementById(groupDomId);
        if (!groupCard) return;
        const cbs = groupCard.querySelectorAll('.dd-option-cb');
        cbs.forEach(cb => {
            const parentItem = cb.closest('.filter-option-item');
            if (!parentItem || parentItem.style.display !== 'none') {
                cb.checked = checked;
            }
        });
    }

    function toggleDropdownMode(mode) {
        const customBox = document.getElementById('customDropdownOptionsContainer');
        if (!customBox) return;
        if (mode === 'custom') {
            customBox.style.display = 'block';
        } else {
            customBox.style.display = 'none';
        }
    }

    function selectAllDropdownOptions(checked) {
        const cbs = document.querySelectorAll('#dropdownChecklistGrid .dd-option-cb');
        cbs.forEach(cb => { cb.checked = checked; });
    }

    function renderFieldCards(fields) {
        const container = document.getElementById('fieldsChecklistContainer');
        if (!container) return;
        container.innerHTML = '';

        if (!fields || fields.length === 0) {
            fields = [
                { name: 'Nama Usaha / Entitas', sample: 'Contoh Entitas' },
                { name: 'Kategori', sample: 'Kategori Utama' },
                { name: 'Alamat Lengkap', sample: 'Alamat Lengkap' }
            ];
        }

        fields.forEach((f, idx) => {
            const fieldName = typeof f === 'object' ? f.name : f;
            const fieldSample = typeof f === 'object' ? (f.sample || '-') : '-';

            const card = document.createElement('div');
            card.className = 'field-card selected';
            card.id = `fieldCard_${idx}`;

            card.innerHTML = `
                <div class="field-card-header">
                    <input type="checkbox" class="field-checkbox" value="${escapeHtml(fieldName)}" checked onchange="toggleFieldCard(${idx})">
                    <div class="field-title-area">
                        <div class="field-name">${escapeHtml(fieldName)}</div>
                        <div class="field-sample-box" title="${escapeHtml(fieldSample)}">
                            <span class="sample-tag">Contoh data terbaca:</span>
                            <span class="field-sample-val">${escapeHtml(fieldSample)}</span>
                        </div>
                    </div>
                </div>
            `;

            card.onclick = function(e) {
                if (e.target.tagName !== 'INPUT') {
                    const cb = card.querySelector('.field-checkbox');
                    if (cb) cb.checked = !cb.checked;
                    toggleFieldCard(idx);
                }
            };

            container.appendChild(card);
        });

        updateSelectedCount();
    }

    function toggleFieldCard(idx) {
        const card = document.getElementById(`fieldCard_${idx}`);
        if (!card) return;
        const cb = card.querySelector('.field-checkbox');
        if (cb && cb.checked) {
            card.classList.add('selected');
        } else {
            card.classList.remove('selected');
        }
        updateSelectedCount();
    }

    function selectAllFields(checked) {
        const checkboxes = document.querySelectorAll('.fields-grid .field-checkbox');
        checkboxes.forEach(cb => {
            cb.checked = checked;
            const card = cb.closest('.field-card');
            if (card) {
                if (checked) {
                    card.classList.add('selected');
                } else {
                    card.classList.remove('selected');
                }
            }
        });
        updateSelectedCount();
    }

    function updateSelectedCount() {
        const selected = document.querySelectorAll('.fields-grid .field-checkbox:checked').length;
        const badge = document.getElementById('selectedCountBadge');
        if (badge) badge.innerText = `${selected} Terpilih`;
        const extractBtn = document.getElementById('btnStartExtract');
        if (extractBtn) {
            if (selected === 0) {
                extractBtn.disabled = true;
                extractBtn.style.opacity = '0.5';
            } else {
                extractBtn.disabled = false;
                extractBtn.style.opacity = '1';
            }
        }
    }

    function addCustomField() {
        const input = document.getElementById('customFieldInput');
        if (!input) return;
        const val = input.value.trim();
        if (!val) return;

        const container = document.getElementById('fieldsChecklistContainer');
        if (!container) return;
        const idx = container.children.length;

        const card = document.createElement('div');
        card.className = 'field-card selected';
        card.id = `fieldCard_${idx}`;

        card.innerHTML = `
            <div class="field-card-header">
                <input type="checkbox" class="field-checkbox" value="${escapeHtml(val)}" checked onchange="toggleFieldCard(${idx})">
                <div class="field-title-area">
                    <div class="field-name">${escapeHtml(val)} <span style="font-size: 0.68rem; color: var(--primary);">(Tambahan)</span></div>
                    <div class="field-sample-box">
                        <span class="sample-tag">Contoh data terbaca:</span>
                        <span class="field-sample-val">(Dicari otomatis oleh AI)</span>
                    </div>
                </div>
            </div>
        `;

        card.onclick = function(e) {
            if (e.target.tagName !== 'INPUT') {
                const cb = card.querySelector('.field-checkbox');
                if (cb) cb.checked = !cb.checked;
                toggleFieldCard(idx);
            }
        };

        container.appendChild(card);
        input.value = '';
        updateSelectedCount();
    }

    function selectScope(val) {
        currentSelectedScope = val;
        ['5', '25', 'all'].forEach(s => {
            const card = document.getElementById(`scopeCard${s === 'all' ? 'All' : s}`);
            if (card) {
                if (s === val) {
                    card.classList.add('active');
                    const inp = card.querySelector('input');
                    if (inp) inp.checked = true;
                } else {
                    card.classList.remove('active');
                    const inp = card.querySelector('input');
                    if (inp) inp.checked = false;
                }
            }
        });
    }

    function selectMaxPages(val) {
        currentSelectedMaxPages = parseInt(val, 10);
        [1, 3, 5, 10, -1].forEach(p => {
            const id = p === -1 ? 'pageCardAll' : `pageCard${p}`;
            const card = document.getElementById(id);
            if (card) {
                if (p === currentSelectedMaxPages) {
                    card.classList.add('active');
                    const inp = card.querySelector('input');
                    if (inp) inp.checked = true;
                } else {
                    card.classList.remove('active');
                    const inp = card.querySelector('input');
                    if (inp) inp.checked = false;
                }
            }
        });
    }

    function closeConfigModal() {
        const modal = document.getElementById('configModal');
        if (modal) modal.style.display = 'none';
    }

    async function reopenConfigModal(jobId) {
        try {
            const res = await fetch(`<?= rtrim(base_url('scrapping/status'), '/') ?>/${jobId}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            if (res.ok && data.status !== 'not_found') {
                openConfigModal(
                    jobId,
                    data.detected_category,
                    data.detected_fields || [],
                    data.available_filters || [],
                    data.available_dropdowns || [],
                    data.source_type || 'url',
                    data.has_initial_query,
                    data.initial_query_string,
                    parseInt(data.total_pages || 1, 10)
                );
            } else {
                showToast('Data Tidak Ditemukan', 'Riwayat pekerjaan tidak ditemukan.', 'error');
            }
        } catch (err) {
            showToast('Kendala Koneksi', err.message, 'error');
        }
    }

    // =========================================================================
    // TAHAP 3: BATCH EXTRACTION AJAX LOOP
    // =========================================================================
    async function submitExtraction() {
        if (!currentJobId) return;

        const checkedBoxes = document.querySelectorAll('.fields-grid .field-checkbox:checked');
        const selectedFields = Array.from(checkedBoxes).map(cb => cb.value.trim()).filter(Boolean);

        if (selectedFields.length === 0) {
            showToast('Belum Ada Kolom Dipilih', 'Silakan centang minimal satu kolom data untuk dimasukkan ke Excel.', 'warning');
            return;
        }

        const scope = currentSelectedScope;
        const customKey = document.getElementById('geminiApiKeyInput')?.value.trim() || '';

        const ddMode = document.querySelector('input[name="dropdown_mode"]:checked')?.value || 'all';
        let filterMode = 'all';
        let filterPayload = 'all_filters';
        let selectedFiltersJson = '[]';

        if (ddMode === 'as_input_url') {
            filterMode = 'as_input_url';
            filterPayload = 'as_input_url';
        } else if (ddMode === 'custom') {
            filterMode = 'custom';
            const checkedDD = document.querySelectorAll('#dropdownChecklistGrid .dd-option-cb:checked');
            const selectedArr = Array.from(checkedDD).map(cb => {
                try {
                    const parsed = JSON.parse(cb.value);
                    const pVal = (parsed.param_value !== undefined && parsed.param_value !== null)
                        ? String(parsed.param_value)
                        : ((parsed.value !== undefined && parsed.value !== null) ? String(parsed.value) : (cb.dataset.value || ''));
                    return {
                        group: parsed.group || parsed.group_name || cb.dataset.group || 'Filter',
                        group_name: parsed.group_name || parsed.group || cb.dataset.group || 'Filter',
                        param_name: parsed.param_name || cb.dataset.param || 'kategori',
                        param_value: pVal,
                        value: pVal,
                        label: parsed.label || cb.dataset.label || pVal,
                        form_action: parsed.form_action || '',
                        hidden_inputs: parsed.hidden_inputs || {}
                    };
                } catch (e) {
                    const pVal = cb.dataset.value || cb.value.trim();
                    return {
                        group: cb.dataset.group || 'Filter',
                        group_name: cb.dataset.group || 'Filter',
                        param_name: cb.dataset.param || 'kategori',
                        param_value: pVal,
                        value: pVal,
                        label: cb.dataset.label || pVal,
                        form_action: '',
                        hidden_inputs: {}
                    };
                }
            }).filter(Boolean);

            if (selectedArr.length === 0) {
                showToast('Kategori Belum Dipilih', 'Centang minimal satu kategori, atau pilih mode Ambil Semua Data.', 'warning');
                return;
            }
            selectedFiltersJson = JSON.stringify(selectedArr);
            filterPayload = selectedFiltersJson;
        } else {
            filterMode = 'all';
            filterPayload = 'all_filters';
        }

        const maxPages = currentSelectedMaxPages;
        const btn = document.getElementById('btnStartExtract');
        if (btn) btn.disabled = true;

        closeConfigModal();
        openProgressBatchModal(currentJobId);

        try {
            const pdfMode = document.querySelector('input[name="pdf_mode"]:checked')?.value || 'auto';
            const pdfKeyword = document.getElementById('pdfCustomKeyword')?.value?.trim() || '';
            const initFormData = new FormData();
            initFormData.append('selected_fields', JSON.stringify(selectedFields));
            initFormData.append('scope', scope);
            initFormData.append('filter_mode', filterMode);
            initFormData.append('selected_filters', selectedFiltersJson);
            initFormData.append('filter', filterPayload);
            initFormData.append('max_pages', maxPages);
            initFormData.append('pdf_mode', pdfMode);
            if (pdfKeyword) {
                initFormData.append('pdf_keyword_filter', pdfKeyword);
            }

            const initRes = await fetch(`<?= rtrim(base_url('scrapping/init-extract'), '/') ?>/${currentJobId}`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: initFormData
            });

            const initData = await initRes.json();
            if (!initRes.ok || initData.status !== 'processing') {
                throw new Error(initData.message || 'Gagal menyiapkan antrean pengambilan data.');
            }

            const totalTarget = initData.total_target || 1;
            appendLog(`[${new Date().toLocaleTimeString()}] Siap memproses ${totalTarget} halaman/item target.`);

            await runBatchExtractionLoop(currentJobId, 0, totalTarget, customKey);

        } catch (err) {
            if (btn) btn.disabled = false;
            onExtractionFailed({ message: err.message });
            showToast('Kendala Koneksi', err.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function openProgressBatchModal(jobId) {
        currentJobId = jobId;
        const modal = document.getElementById('progressModal');
        if (modal) modal.style.display = 'flex';

        const successResultBox = document.getElementById('successResultBox');
        const stepperContainer = document.getElementById('stepperContainer');
        const progressSpinner = document.getElementById('progressSpinner');
        const progressModalTitle = document.getElementById('progressModalTitle');
        const progressModalSub = document.getElementById('progressModalSub');
        const processLogBox = document.getElementById('processLogBox');

        if (successResultBox) successResultBox.style.display = 'none';
        if (stepperContainer) stepperContainer.style.display = 'grid';
        if (progressSpinner) progressSpinner.style.display = 'inline-block';
        if (progressModalTitle) progressModalTitle.innerText = 'Sedang Mengambil & Menyusun Data Anda';
        if (progressModalSub) progressModalSub.innerText = 'Sedang membaca dan mengelompokkan data halaman demi halaman, mohon tunggu sebentar...';

        updateProgressBar(0, 0, 0, 0, 'Menyiapkan daftar halaman...');
        resetStepperUI();
        if (processLogBox) processLogBox.innerText = `[${new Date().toLocaleTimeString()}] Memulai proses pengambilan data #${jobId}...\n`;
    }

    async function runBatchExtractionLoop(jobId, startBatchIndex, totalTarget, customKey) {
        let batchIndex = startBatchIndex || 0;
        let finalizingCount = 0;
        let isFinalizing = false;

        setStepState(document.getElementById('pStep1'), 'done');
        setStepState(document.getElementById('pStep2'), 'active');
        setStepState(document.getElementById('pStep3'), 'pending');
        setStepState(document.getElementById('pStep4'), 'pending');

        while (true) {
            if (isFinalizing) {
                setStepState(document.getElementById('pStep2'), 'done');
                setStepState(document.getElementById('pStep3'), 'done');
                setStepState(document.getElementById('pStep4'), 'active');
                appendLog(`[${new Date().toLocaleTimeString()}] Menyusun file Excel (.xlsx) dan merapikan kolom...`);
            } else {
                appendLog(`[${new Date().toLocaleTimeString()}] [Tahap #${batchIndex + 1}] Membaca kelompok halaman berikutnya...`);
            }

            const formData = new FormData();
            formData.append('batch_index', batchIndex);
            if (customKey) formData.append('gemini_api_key', customKey);

            let res, data;
            let retryCount = 0;
            while (retryCount < 3) {
                try {
                    res = await fetch(`<?= rtrim(base_url('scrapping/process-batch'), '/') ?>/${jobId}`, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData
                    });
                    data = await res.json();
                    if (!res.ok && res.status >= 500 && retryCount < 2) {
                        retryCount++;
                        const srvErr = (data && data.message) ? data.message : `HTTP ${res.status}`;
                        appendLog(`[${new Date().toLocaleTimeString()}] [INFO] Server sedang sibuk (${srvErr}). Mencoba kembali dalam 2 detik (${retryCount}/2)...`);
                        await new Promise(r => setTimeout(r, 2000));
                        continue;
                    }
                    break;
                } catch (netErr) {
                    retryCount++;
                    if (retryCount < 3) {
                        appendLog(`[${new Date().toLocaleTimeString()}] [INFO] Menstabilkan koneksi (${netErr.message}). Mencoba kembali dalam 2 detik (${retryCount}/2)...`);
                        await new Promise(r => setTimeout(r, 2000));
                    } else {
                        throw new Error(`Koneksi terputus: ${netErr.message}`);
                    }
                }
            }

            if (!res.ok) {
                const serverErrMsg = (data && data.message) ? data.message : `HTTP ${res.status}: Terjadi kendala saat memproses halaman.`;
                throw new Error(serverErrMsg);
            }

            const percent = data.percent || data.progress_percent || 0;
            const processed = data.processed || 0;
            const total = data.total || totalTarget;
            const rows = data.total_rows || 0;

            updateProgressBar(percent, processed, total, rows, data.message || 'Sedang membaca dan merapikan data...');
            appendLog(`[${new Date().toLocaleTimeString()}] ${data.message || 'Kelompok halaman selesai dibaca.'}`);

            setStepState(document.getElementById('pStep2'), 'done');
            setStepState(document.getElementById('pStep3'), 'active');

            if (data.status === 'processing') {
                batchIndex = (typeof data.batch_index !== 'undefined') ? data.batch_index : (batchIndex + 1);
                isFinalizing = false;
                await new Promise(r => setTimeout(r, 150));
            } else if (data.status === 'finalizing') {
                finalizingCount++;
                if (finalizingCount > 3) {
                    const warnMsg = 'Penyusunan file Excel memerlukan waktu tambahan. Anda dapat langsung melihat data yang sudah tersimpan.';
                    appendLog(`[${new Date().toLocaleTimeString()}] [INFO] ${warnMsg}`);
                    showToast('Data Tersimpan', warnMsg, 'warning');

                    const footer = document.getElementById('progressModalFooter');
                    if (footer) {
                        const detailLink = data.redirect_url || data.detail_url || `<?= base_url('scrapping/detail') ?>/${jobId}`;
                        footer.innerHTML = `
                            <span style="font-size: 0.75rem; color: var(--text-muted);">
                                ${rows} baris data telah tersimpan.
                            </span>
                            <div style="display: flex; gap: 0.5rem; align-items: center;">
                                <a href="${detailLink}" class="btn btn-primary btn-sm">Lihat Tabel Data</a>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="closeProgressModal(true)">Tutup</button>
                            </div>
                        `;
                    }
                    break;
                }

                setStepState(document.getElementById('pStep2'), 'done');
                setStepState(document.getElementById('pStep3'), 'done');
                setStepState(document.getElementById('pStep4'), 'active');
                updateProgressBar(98, total, total, rows, data.message || 'Menyusun file Excel (.xlsx)...');
                batchIndex = (typeof data.batch_index !== 'undefined') ? data.batch_index : (batchIndex + 1);
                isFinalizing = true;
                await new Promise(r => setTimeout(r, 150));
            } else if (data.status === 'completed') {
                setStepState(document.getElementById('pStep1'), 'done');
                setStepState(document.getElementById('pStep2'), 'done');
                setStepState(document.getElementById('pStep3'), 'done');
                setStepState(document.getElementById('pStep4'), 'done');

                const finalRows = data.total_rows || rows;
                const excelFile = data.excel_filename || '';
                const successMsg = excelFile
                    ? `Selesai! Berhasil mengumpulkan ${finalRows} baris data ke file Excel: ${excelFile}`
                    : `Selesai! Berhasil mengumpulkan ${finalRows} baris data.`;

                updateProgressBar(100, total, total, finalRows, successMsg);
                appendLog(`[${new Date().toLocaleTimeString()}] ${successMsg}`);

                const footer = document.getElementById('progressModalFooter');
                if (footer) {
                    const detailLink = data.redirect_url || data.detail_url || `<?= base_url('scrapping/detail') ?>/${jobId}`;
                    const dlLink = data.download_url || `<?= base_url('scrapping/download') ?>/${jobId}`;
                    footer.innerHTML = `
                        <span style="font-size: 0.75rem; color: var(--text-muted);">
                            File Excel: <strong style="color: var(--text-main);">${excelFile || 'Siap Diunduh'}</strong>
                        </span>
                        <div style="display: flex; gap: 0.5rem; align-items: center;">
                            ${excelFile ? `<a href="${dlLink}" class="btn btn-success btn-sm">Unduh File Excel (.xlsx)</a>` : ''}
                            <a href="${detailLink}" class="btn btn-primary btn-sm">Lihat Tabel Data</a>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="closeProgressModal(true)">Tutup</button>
                        </div>
                    `;
                }

                const tableBadge = document.getElementById(`badge-status-${jobId}`);
                if (tableBadge) {
                    tableBadge.className = 'badge badge-completed';
                    tableBadge.innerText = 'Selesai';
                }

                onExtractionCompleted(data);
                break;
            } else {
                throw new Error(data.message || 'Proses pengambilan data terhenti.');
            }
        }
    }

    async function resumeJobExtraction(jobId) {
        if (!jobId) return;
        currentJobId = jobId;
        const customKey = document.getElementById('geminiApiKeyInput')?.value.trim() || '';

        openProgressBatchModal(jobId);
        appendLog(`[${new Date().toLocaleTimeString()}] Melanjutkan pengambilan data #${jobId}...`);

        try {
            const res = await fetch(`<?= rtrim(base_url('scrapping/resume'), '/') ?>/${jobId}`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const resData = await res.json();
            if (!res.ok || resData.status === 'failed' || resData.status === 'error') {
                throw new Error(resData.message || 'Gagal melanjutkan pengambilan data.');
            }

            if (resData.job_status === 'completed' || resData.status === 'completed') {
                updateProgressBar(100, resData.total_rows, resData.total_rows, resData.total_rows, 'Pengambilan data telah selesai.');
                onExtractionCompleted(resData);
                return;
            }

            const totalRows = resData.total_rows || 0;
            const totalTarget = resData.total_target || Math.max(1, totalRows);
            const pct = resData.progress_percent || resData.percent || 50;

            updateProgressBar(pct, totalRows, totalTarget, totalRows, resData.message || 'Melanjutkan pembacaan halaman...');
            appendLog(`[${new Date().toLocaleTimeString()}] ${resData.message || 'Melanjutkan pembacaan halaman...'}`);

            await runBatchExtractionLoop(jobId, 0, totalTarget, customKey);
        } catch (err) {
            onExtractionFailed({ message: err.message });
            showToast('Gagal Melanjutkan', err.message, 'error');
        }
    }

    function updateProgressBar(percent, processed, total, rows, message) {
        const bar = document.getElementById('batchProgressBar');
        const pLabel = document.getElementById('batchPercentLabel');
        const countLabel = document.getElementById('batchProcessedCount');
        const rowsLabel = document.getElementById('batchRowsExtracted');
        const msgLabel = document.getElementById('batchProgressLabel');

        if (bar) bar.style.width = `${percent}%`;
        if (pLabel) pLabel.innerText = `${percent}%`;
        if (countLabel) countLabel.innerText = `${processed} / ${total} Halaman Diproses`;
        if (rowsLabel) rowsLabel.innerText = `${rows} Baris Data Tersimpan`;
        if (msgLabel) msgLabel.innerText = message;
    }

    function appendLog(msg) {
        const logBox = document.getElementById('processLogBox');
        if (logBox) {
            logBox.innerText += msg + "\n";
            logBox.scrollTop = logBox.scrollHeight;
        }
    }

    function startProgressMonitoring(jobId) {
        currentJobId = jobId;
        const modal = document.getElementById('progressModal');
        const successResultBox = document.getElementById('successResultBox');
        const stepperContainer = document.getElementById('stepperContainer');
        const progressSpinner = document.getElementById('progressSpinner');
        const progressModalTitle = document.getElementById('progressModalTitle');
        const processLogBox = document.getElementById('processLogBox');

        if (modal) modal.style.display = 'flex';
        if (successResultBox) successResultBox.style.display = 'none';
        if (stepperContainer) stepperContainer.style.display = 'grid';
        if (progressSpinner) progressSpinner.style.display = 'inline-block';
        if (progressModalTitle) progressModalTitle.innerText = 'Sedang Mengambil & Menyusun Data Anda';
        if (processLogBox) processLogBox.innerText = `[${new Date().toLocaleTimeString()}] Memantau progres pengambilan data #${jobId}...\n`;

        if (pollIntervalId) clearInterval(pollIntervalId);
        pollJobStatus(jobId);
        pollIntervalId = setInterval(() => {
            pollJobStatus(jobId);
        }, 2500);
    }

    function reopenProgressModal(jobId) {
        startProgressMonitoring(jobId);
    }

    async function pollJobStatus(jobId) {
        try {
            const res = await fetch(`<?= rtrim(base_url('scrapping/status'), '/') ?>/${jobId}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) return;

            const data = await res.json();
            const logBox = document.getElementById('processLogBox');

            if (logBox && data.log_message) {
                logBox.innerText = data.log_message;
                logBox.scrollTop = logBox.scrollHeight;
            }

            updateStepperByLog(data.log_message || '');

            const tableBadge = document.getElementById(`badge-status-${jobId}`);
            if (tableBadge) {
                tableBadge.className = `badge badge-${data.status === 'analyzed' ? 'pending' : data.status}`;
                tableBadge.innerText = data.status === 'analyzed' ? 'Perlu Dilanjutkan' : data.status;
            }

            if (data.status === 'completed') {
                clearInterval(pollIntervalId);
                pollIntervalId = null;
                onExtractionCompleted(data);
            } else if (data.status === 'failed') {
                clearInterval(pollIntervalId);
                pollIntervalId = null;
                onExtractionFailed(data);
            }
        } catch (err) {
            console.error('Polling error:', err);
        }
    }

    function updateStepperByLog(log) {
        const step1 = document.getElementById('pStep1');
        const step2 = document.getElementById('pStep2');
        const step3 = document.getElementById('pStep3');
        const step4 = document.getElementById('pStep4');

        if (log.includes('[4/4]')) {
            setStepState(step1, 'done');
            setStepState(step2, 'done');
            setStepState(step3, 'done');
            setStepState(step4, 'active');
        } else if (log.includes('[3/4]')) {
            setStepState(step1, 'done');
            setStepState(step2, 'done');
            setStepState(step3, 'active');
            setStepState(step4, 'pending');
        } else if (log.includes('[2/4]')) {
            setStepState(step1, 'done');
            setStepState(step2, 'active');
            setStepState(step3, 'pending');
            setStepState(step4, 'pending');
        } else {
            setStepState(step1, 'active');
            setStepState(step2, 'pending');
            setStepState(step3, 'pending');
            setStepState(step4, 'pending');
        }
    }

    function setStepState(el, state) {
        if (!el) return;
        el.classList.remove('active', 'done');
        if (state === 'active') el.classList.add('active');
        if (state === 'done') el.classList.add('done');
    }

    function resetStepperUI() {
        for (let i = 1; i <= 4; i++) {
            const el = document.getElementById(`pStep${i}`);
            if (el) {
                el.classList.remove('active', 'done');
                if (i === 1) el.classList.add('active');
            }
        }
    }

    function onExtractionCompleted(data) {
        for (let i = 1; i <= 4; i++) {
            const el = document.getElementById(`pStep${i}`);
            if (el) {
                el.classList.remove('active');
                el.classList.add('done');
            }
        }

        const progressSpinner = document.getElementById('progressSpinner');
        const progressModalTitle = document.getElementById('progressModalTitle');
        const progressModalSub = document.getElementById('progressModalSub');
        const stepperContainer = document.getElementById('stepperContainer');
        const successBox = document.getElementById('successResultBox');
        const successTotalRows = document.getElementById('successTotalRows');
        const dlBtn = document.getElementById('btnDownloadExcelSuccess');
        const previewBtn = document.getElementById('btnPreviewDetailSuccess');

        if (progressSpinner) progressSpinner.style.display = 'none';
        if (progressModalTitle) progressModalTitle.innerText = 'Pengambilan Data Selesai';
        if (progressModalSub) progressModalSub.innerText = 'File Excel dan tabel data lengkap Anda sudah siap digunakan.';
        if (stepperContainer) stepperContainer.style.display = 'none';
        if (successTotalRows) successTotalRows.innerText = (data.total_rows || 0) + ' baris data';

        if (dlBtn) {
            if (data.download_url) {
                dlBtn.href = data.download_url;
                dlBtn.style.display = 'inline-flex';
            } else {
                dlBtn.style.display = 'none';
            }
        }

        if (previewBtn && data.detail_url) {
            previewBtn.href = data.detail_url;
        }

        if (successBox) successBox.style.display = 'block';
        showToast('Selesai!', `Berhasil menyimpan ${data.total_rows} baris data ke Excel.`, 'success');
    }

    function onExtractionFailed(data) {
        const progressSpinner = document.getElementById('progressSpinner');
        const progressModalTitle = document.getElementById('progressModalTitle');
        const progressModalSub = document.getElementById('progressModalSub');

        if (progressSpinner) progressSpinner.style.display = 'none';
        if (progressModalTitle) progressModalTitle.innerText = 'Pengambilan Data Terhenti';
        const errorMsg = (data && data.message) ? data.message : 'Terjadi kendala saat mengambil data.';
        if (progressModalSub) progressModalSub.innerText = errorMsg;
        appendLog(`[${new Date().toLocaleTimeString()}] [ERROR] ${errorMsg}`);
        showToast('Proses Terhenti', errorMsg, 'error');
    }

    function closeProgressModal(reloadIfCompleted) {
        if (pollIntervalId) {
            clearInterval(pollIntervalId);
            pollIntervalId = null;
        }
        const modal = document.getElementById('progressModal');
        if (modal) modal.style.display = 'none';
        if (reloadIfCompleted) {
            window.location.reload();
        }
    }

    function filterHistoryTable() {
        const searchInput = document.getElementById('historySearchInput');
        const query = (searchInput && searchInput.value ? searchInput.value : '').toLowerCase();
        const rows = document.querySelectorAll('#historyTable tbody tr');
        rows.forEach(row => {
            if (row.id === 'emptyRow') return;
            const text = row.innerText.toLowerCase();
            row.style.display = text.includes(query) ? '' : 'none';
        });
    }

    async function confirmDelete(id) {
        if (!confirm(`Apakah Anda yakin ingin menghapus riwayat #${id} beserta file Excel-nya?`)) {
            return;
        }

        try {
            const res = await fetch(`<?= rtrim(base_url('scrapping/delete'), '/') ?>/${id}`, {
                method: 'DELETE',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            if (res.ok && data.status === 'success') {
                const row = document.getElementById(`jobRow-${id}`);
                if (row) row.remove();
                showToast('Riwayat Dihapus', data.message, 'success');
            } else {
                showToast('Gagal Menghapus', data.message || 'Gagal menghapus riwayat.', 'error');
            }
        } catch (err) {
            showToast('Kendala Koneksi', err.message, 'error');
        }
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
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    function showToast(title, message, type = 'info') {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = 'toast-item ' + type;

    const t = document.createElement('strong');
    t.textContent = title || '';
    const m = document.createElement('span');
    m.textContent = message || '';
    toast.appendChild(t);
    toast.appendChild(m);

    container.appendChild(toast);
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.25s ease';
        setTimeout(() => toast.remove(), 260);
    }, 4500);
}
</script>
<?= $this->endSection() ?>
