<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $this->renderSection('title', true) ?: 'Asisten Ekstraksi Data Web & PDF' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #2563EB;
            --primary-hover: #1D4ED8;
            --primary-light: #EFF6FF;
            --brand-navy: #1E3A8A;
            --brand-navy-hover: #1D4ED8;
            --emerald: #10B981;
            --emerald-hover: #059669;
            --emerald-light: #ECFDF5;
            --surface: #FFFFFF;
            --background: #F6F8FC;
            --border: rgba(15, 23, 42, 0.07);
            --border-solid: #E2E8F0;
            --border-hover: #CBD5E1;
            --text-main: #0F172A;
            --text-muted: #475569;
            --text-sub: #94A3B8;
            --success: #10B981;
            --success-light: #ECFDF5;
            --warning: #F59E0B;
            --warning-light: #FFFBEB;
            --danger: #EF4444;
            --danger-light: #FEF2F2;
            --radius-sm: 10px;
            --radius-md: 14px;
            --radius-lg: 18px;
            --shadow-sm: 0 4px 20px -4px rgba(15, 23, 42, 0.05), 0 1px 3px rgba(15, 23, 42, 0.02);
            --shadow-md: 0 10px 28px -6px rgba(15, 23, 42, 0.08), 0 2px 6px rgba(15, 23, 42, 0.03);
            --shadow-lg: 0 24px 48px -12px rgba(15, 23, 42, 0.16), 0 4px 12px -2px rgba(15, 23, 42, 0.05);
            --transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--background);
            background-image:
                radial-gradient(circle at 15% 0%, rgba(37, 99, 235, 0.06), transparent 45%),
                radial-gradient(circle at 85% 0%, rgba(16, 185, 129, 0.06), transparent 45%);
            background-attachment: fixed;
            color: var(--text-main);
            line-height: 1.55;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            min-height: 100vh;
        }

        /* Global SVG Size & Stroke Protection */
        svg {
            width: 18px;
            height: 18px;
            max-width: 32px;
            max-height: 32px;
            flex-shrink: 0;
            display: inline-block;
            vertical-align: middle;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.75;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        svg.svg-icon {
            width: 18px;
            height: 18px;
            max-width: 20px;
            max-height: 20px;
        }

        svg.svg-icon-sm {
            width: 15px;
            height: 15px;
            max-width: 16px;
            max-height: 16px;
        }

        svg.svg-icon-lg {
            width: 24px;
            height: 24px;
            max-width: 28px;
            max-height: 28px;
        }

        /* Sticky Glassmorphic Header (height: 66px) */
        .app-header {
            position: sticky;
            top: 0;
            z-index: 40;
            height: 66px;
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
        }

        .header-container {
            width: 100%;
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .brand-area {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            text-decoration: none;
            color: inherit;
        }

        .brand-logo {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: linear-gradient(135deg, #2563EB 0%, #1D4ED8 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #FFFFFF;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.24);
            flex-shrink: 0;
        }

        .brand-logo svg {
            width: 19px;
            height: 19px;
        }

        .brand-info h1 {
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--text-main);
            line-height: 1.2;
        }

        .brand-info p {
            font-size: 0.74rem;
            color: var(--text-muted);
            font-weight: 500;
            margin-top: 0.1rem;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 0.65rem;
        }

        .nav-home-link {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.42rem 0.85rem;
            border-radius: 9999px;
            color: var(--text-muted);
            font-size: 0.785rem;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
            border: 1px solid transparent;
        }

        .nav-home-link:hover {
            color: var(--primary);
            background: var(--primary-light);
        }

        .badge-ai {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.36rem 0.8rem;
            border-radius: 9999px;
            background-color: var(--emerald-light);
            border: 1px solid rgba(16, 185, 129, 0.22);
            color: #047857;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: -0.01em;
        }

        .badge-ai .pulse-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background-color: var(--emerald);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.18);
            animation: pulse 2.2s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(0.88); }
        }

        .main-content {
            max-width: 1280px;
            margin: 0 auto;
            padding: 2rem 1.5rem 3.5rem;
        }

        /* Toast Notifications */
        .toast-container {
            position: fixed;
            bottom: 1.5rem;
            right: 1.5rem;
            z-index: 1100;
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
            max-width: 390px;
        }

        .toast {
            background-color: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(10px);
            border-radius: var(--radius-md);
            padding: 0.9rem 1.15rem;
            box-shadow: var(--shadow-lg);
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            border: 1px solid var(--border);
            border-left: 4px solid var(--primary);
            animation: slideIn 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            transition: var(--transition);
        }

        .toast.success { border-left-color: var(--emerald); }
        .toast.error { border-left-color: var(--danger); }
        .toast.warning { border-left-color: var(--warning); }

        .toast-title {
            font-weight: 700;
            font-size: 0.84rem;
            margin-bottom: 0.15rem;
            color: var(--text-main);
        }

        .toast-msg {
            font-size: 0.785rem;
            color: var(--text-muted);
            line-height: 1.45;
        }

        @keyframes slideIn {
            from { transform: translateY(12px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.48rem;
            font-weight: 600;
            font-size: 0.85rem;
            padding: 0.6rem 1.15rem;
            border-radius: var(--radius-sm);
            cursor: pointer;
            border: 1px solid transparent;
            transition: var(--transition);
            text-decoration: none;
            white-space: nowrap;
            font-family: inherit;
            line-height: 1.25;
            letter-spacing: -0.01em;
        }

        .btn svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
        }

        .btn:active:not(:disabled) {
            transform: translateY(0.5px);
        }

        .btn-sm {
            height: 34px;
            padding: 0 0.8rem;
            font-size: 0.775rem;
            border-radius: 9px;
            gap: 0.38rem;
        }

        .btn-sm svg {
            width: 14px;
            height: 14px;
        }

        .btn-primary {
            background-color: var(--primary);
            color: #FFFFFF;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.22);
        }

        .btn-primary:hover:not(:disabled) {
            background-color: var(--primary-hover);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.28);
        }

        .btn-secondary {
            background-color: var(--surface);
            border-color: var(--border-solid);
            color: var(--text-main);
        }

        .btn-secondary:hover:not(:disabled) {
            background-color: #F8FAFC;
            border-color: var(--border-hover);
        }

        .btn-success, .btn-emerald {
            background-color: var(--emerald);
            color: #FFFFFF;
            box-shadow: 0 2px 6px rgba(16, 185, 129, 0.22);
        }

        .btn-success:hover:not(:disabled), .btn-emerald:hover:not(:disabled) {
            background-color: var(--emerald-hover);
            box-shadow: 0 6px 16px rgba(16, 185, 129, 0.28);
        }

        .btn-warning {
            background-color: var(--warning-light);
            color: #B45309;
            border-color: #FDE68A;
        }

        .btn-warning:hover:not(:disabled) {
            background-color: #FEF3C7;
        }

        .btn-danger {
            background-color: var(--danger-light);
            color: #DC2626;
            border-color: rgba(239, 68, 68, 0.2);
        }

        .btn-danger:hover:not(:disabled) {
            background-color: #FEE2E2;
            border-color: rgba(239, 68, 68, 0.35);
        }

        /* Soft Status Pills */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.7rem;
            border-radius: 9999px;
            font-size: 0.735rem;
            font-weight: 600;
            white-space: nowrap;
            letter-spacing: -0.01em;
        }

        .badge::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background-color: currentColor;
            flex-shrink: 0;
        }

        .badge-url::before,
        .badge-pdf::before {
            display: none;
        }

        .badge-completed {
            background-color: #ECFDF5;
            color: #059669;
            border: 1px solid rgba(16, 185, 129, 0.22);
        }

        .badge-processing,
        .badge-analyzed,
        .badge-finalizing {
            background-color: #EFF6FF;
            color: #2563EB;
            border: 1px solid rgba(37, 99, 235, 0.2);
        }

        .badge-pending {
            background-color: #FFFBEB;
            color: #D97706;
            border: 1px solid rgba(245, 158, 11, 0.25);
        }

        .badge-failed {
            background-color: #FEF2F2;
            color: #DC2626;
            border: 1px solid rgba(239, 68, 68, 0.22);
        }

        .badge-url {
            background-color: #EFF6FF;
            color: #1D4ED8;
            border: 1px solid rgba(37, 99, 235, 0.16);
        }

        .badge-pdf {
            background-color: #F0FDF4;
            color: #047857;
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        @media (max-width: 768px) {
            .header-container {
                padding: 0 1rem;
            }
            .brand-info p,
            .nav-home-link span {
                display: none;
            }
            .main-content {
                padding: 1.35rem 1rem 2.5rem;
            }
        }
    </style>
</head>
<body>

    <header class="app-header">
        <div class="header-container">
            <a href="<?= site_url('scrapping') ?>" class="brand-area">
                <div class="brand-logo">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="3" width="18" height="18" rx="3"></rect>
                        <line x1="3" y1="9" x2="21" y2="9"></line>
                        <line x1="9" y1="21" x2="9" y2="9"></line>
                    </svg>
                </div>
                <div class="brand-info">
                    <h1>Asisten Ekstraksi Data Web &amp; PDF</h1>
                    <p>Ubah halaman website &amp; dokumen PDF menjadi tabel Excel rapi</p>
                </div>
            </a>

            <div class="header-actions">
                <a href="<?= site_url('scrapping') ?>" class="nav-home-link">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                    <span>Beranda</span>
                </a>
                <div class="badge-ai">
                    <span class="pulse-dot"></span>
                    <span>Sistem Siap</span>
                </div>
            </div>
        </div>
    </header>

    <main class="main-content">
        <?= $this->renderSection('content') ?>
    </main>

    <div class="toast-container" id="toastContainer"></div>

    <script>
        function showToast(title, message, type = 'info') {
            const container = document.getElementById('toastContainer');
            if (!container) return;

            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.innerHTML = `
                <div style="flex: 1;">
                    <div class="toast-title">${title}</div>
                    <div class="toast-msg">${message}</div>
                </div>
            `;
            container.appendChild(toast);

            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transform = 'translateY(8px)';
                setTimeout(() => toast.remove(), 220);
            }, 4200);
        }
    </script>

    <?= $this->renderSection('scripts') ?>
</body>
</html>
