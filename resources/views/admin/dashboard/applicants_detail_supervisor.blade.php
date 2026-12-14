@include('admin.include.top')
@include('admin.include.header')
@include('admin.include.navbar')
<style>
    .digi_title {
        color: #199393;
        font-size: 17px;
        font-weight: 600;
        margin: 0;

    }

    .digitization-header {
        background: #fff !important;
    }

    .digi_data table th,
    td {
        border: 1px solid #8692bd4f !important;
        padding: 10px;
        font-weight: 600;
    }

    .digi_data table {
        padding: 10px;
    }

    /* .tab-table tr, td{
        border: none!important;
    } */
    /* ================================================================
       Applicant Detail (Supervisor) — refreshed visual styling
       Scoped to .applicant-supervisor-page so it won't bleed elsewhere.
       ================================================================ */
    .applicant-supervisor-page {
        --asp-primary: #4361ee;
        --asp-primary-soft: #eef2ff;
        --asp-success: #10b981;
        --asp-success-soft: #ecfdf5;
        --asp-danger: #ef4444;
        --asp-danger-soft: #fef2f2;
        --asp-warning: #f59e0b;
        --asp-ink: #1f2937;
        --asp-ink-soft: #4b5563;
        --asp-muted: #6b7280;
        --asp-border: #e5e7eb;
        --asp-border-strong: #d1d5db;
        --asp-bg: #f8fafc;
        --asp-card-bg: #ffffff;
        --asp-radius: 12px;
        --asp-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 4px 12px rgba(15, 23, 42, 0.05);
    }

    .applicant-supervisor-page .tab-content {
        padding: 1rem 1.25rem 0.5rem;
    }

    /* ---------- Applicant summary header ---------- */
    .applicant-supervisor-page .applicant_details {
        background: linear-gradient(135deg, #eef2ff 0%, #e0f2fe 100%);
        border: 1px solid var(--asp-border);
        border-radius: var(--asp-radius);
        padding: 1rem 1.25rem;
        box-shadow: var(--asp-shadow);
    }

    .applicant-supervisor-page .applicant_details h4 {
        margin: 0;
        color: var(--asp-ink);
        font-size: 0.95rem;
        font-weight: 600;
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem 0.75rem;
        align-items: center;
        line-height: 1.5;
    }

    .applicant-supervisor-page .asp-history-link {
        margin-left: .5rem;
        font-size: .82rem;
        font-weight: 600;
        text-decoration: underline;
        color: inherit;
    }

    #applicationHistoryModal .modal-content {
        border: 0;
        border-radius: 18px;
        box-shadow: 0 24px 60px rgba(15, 23, 42, .25);
        overflow: hidden;
    }

    #applicationHistoryModal .modal-header {
        border-bottom: 1px solid #eef1f5;
        padding: 1.1rem 1.5rem;
        align-items: center;
    }

    #applicationHistoryModal .modal-body {
        background: #f7f8fb;
        padding: 1.25rem 1.5rem;
    }

    #applicationHistoryModal .ah-avatar {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        background: #e8eefc;
        color: #3b5bdb;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-right: .8rem;
    }

    #applicationHistoryModal .ah-title {
        font-size: 1.05rem;
        font-weight: 700;
        margin: 0;
    }

    #applicationHistoryModal .ah-sub {
        font-size: .82rem;
        color: #6b7280;
    }

    #applicationHistoryModal .ah-stats {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: .75rem;
        margin-bottom: 1rem;
    }

    #applicationHistoryModal .ah-stat {
        background: #fff;
        border: 1px solid #eceff4;
        border-radius: 14px;
        padding: .8rem 1rem;
        text-align: left;
        cursor: pointer;
        transition: box-shadow .15s, transform .15s, border-color .15s;
    }

    #applicationHistoryModal .ah-stat:hover,
    #applicationHistoryModal .ah-stat.active {
        box-shadow: 0 6px 16px rgba(15, 23, 42, .08);
        transform: translateY(-1px);
        border-color: #c9d4f5;
    }

    #applicationHistoryModal .ah-stat .n {
        font-size: 1.5rem;
        font-weight: 700;
        line-height: 1.1;
    }

    #applicationHistoryModal .ah-stat .l {
        font-size: .76rem;
        color: #6b7280;
        display: flex;
        align-items: center;
        gap: .35rem;
    }

    #applicationHistoryModal .ah-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        display: inline-block;
    }

    #applicationHistoryModal .ah-types {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        margin-bottom: .9rem;
    }

    #applicationHistoryModal .ah-type {
        border: 1px solid #e3e7ee;
        background: #fff;
        border-radius: 999px;
        padding: .3rem .85rem;
        font-size: .82rem;
        font-weight: 600;
        color: #475569;
        transition: background .15s, color .15s, border-color .15s;
    }

    #applicationHistoryModal .ah-type b {
        margin-left: .4rem;
        color: #3b5bdb;
    }

    #applicationHistoryModal .ah-step {
        font-size: .74rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #8a93a3;
        margin: 0 0 .4rem;
    }

    #applicationHistoryModal .ah-hint {
        text-transform: none;
        letter-spacing: 0;
        font-weight: 500;
        margin-left: .4rem;
    }

    #applicationHistoryModal .ah-type:disabled {
        opacity: .45;
        cursor: not-allowed;
    }

    #applicationHistoryModal .ah-type.active {
        background: #3b5bdb;
        border-color: #3b5bdb;
        color: #fff;
    }

    #applicationHistoryModal .ah-type.active b {
        color: #fff;
    }

    #applicationHistoryModal .ah-licence {
        display: flex;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
        background: linear-gradient(135deg, #eef3ff, #f6f9ff);
        border: 1px solid #d9e3fb;
        border-radius: 14px;
        padding: .85rem 1.1rem;
        margin-bottom: 1rem;
    }

    #applicationHistoryModal .ah-licence .k {
        font-size: .72rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #6b7a99;
    }

    #applicationHistoryModal .ah-licence .v {
        font-size: 1.05rem;
        font-weight: 700;
        color: #1e2a55;
    }

    #applicationHistoryModal .ah-cert {
        display: block;
        font-size: .76rem;
        font-weight: 500;
        color: #6b7280;
        margin-top: .1rem;
    }

    #applicationHistoryModal a.ah-pdf {
        color: #3b5bdb;
        font-weight: 600;
        text-decoration: none;
    }

    #applicationHistoryModal a.ah-pdf:hover {
        text-decoration: underline;
    }

    #applicationHistoryModal .ah-toolbar {
        display: flex;
        flex-wrap: wrap;
        gap: .6rem;
        margin-bottom: .9rem;
    }

    #applicationHistoryModal .ah-search {
        position: relative;
        flex: 1 1 260px;
    }

    #applicationHistoryModal .ah-search svg {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #9aa3b2;
    }

    #applicationHistoryModal .ah-search input {
        padding-left: 36px;
        border-radius: 12px;
        border: 1px solid #e3e7ee;
        height: 40px;
    }

    #applicationHistoryModal #ahStatus {
        flex: 0 0 190px;
        border-radius: 12px;
        border: 1px solid #e3e7ee;
        height: 40px;
    }

    #applicationHistoryModal .ah-tabs {
        display: flex;
        gap: .4rem;
        overflow-x: auto;
        padding-bottom: .35rem;
        margin-bottom: .6rem;
    }

    #applicationHistoryModal .ah-tab {
        border: 0;
        background: #e9ecf3;
        color: #4b5563;
        border-radius: 999px;
        padding: .4rem .95rem;
        font-size: .84rem;
        font-weight: 600;
        white-space: nowrap;
        transition: background .15s, color .15s;
    }

    #applicationHistoryModal .ah-tab em {
        font-style: normal;
        font-size: .72rem;
        margin-left: .35rem;
        padding: .05rem .45rem;
        border-radius: 999px;
        background: rgba(255, 255, 255, .7);
    }

    #applicationHistoryModal .ah-tab.active {
        background: #3b5bdb;
        color: #fff;
    }

    #applicationHistoryModal .ah-tab.active em {
        background: rgba(255, 255, 255, .25);
    }

    #applicationHistoryModal .ah-group {
        display: flex;
        align-items: center;
        gap: .5rem;
        font-size: .74rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #8a93a3;
        margin: 1rem 0 .45rem;
    }

    #applicationHistoryModal .ah-group::after {
        content: "";
        flex: 1;
        height: 1px;
        background: #e6e9f0;
    }

    #applicationHistoryModal .ah-row {
        display: grid;
        grid-template-columns: minmax(170px, 1.6fr) 80px 120px 100px 110px;
        align-items: center;
        gap: .75rem;
        background: #fff;
        border: 1px solid #eceff4;
        border-radius: 12px;
        padding: .65rem 1rem;
        margin-bottom: .4rem;
        font-size: .86rem;
        transition: box-shadow .15s, border-color .15s;
    }

    #applicationHistoryModal .ah-row:hover {
        box-shadow: 0 4px 14px rgba(15, 23, 42, .07);
        border-color: #d5dcf0;
    }

    #applicationHistoryModal .ah-row.ah-current {
        border-color: #f5c451;
        background: #fffbeb;
    }

    #applicationHistoryModal .ah-row a {
        font-weight: 600;
        color: #3b5bdb;
        text-decoration: none;
    }

    #applicationHistoryModal .ah-row a:hover {
        text-decoration: underline;
    }

    #applicationHistoryModal .ah-form {
        font-weight: 600;
        color: #475569;
    }

    #applicationHistoryModal .ah-date {
        color: #6b7280;
        text-align: right;
        font-size: .82rem;
    }

    #applicationHistoryModal .ah-pill {
        display: inline-block;
        padding: .18rem .65rem;
        border-radius: 999px;
        font-size: .75rem;
        font-weight: 600;
        white-space: nowrap;
    }

    #applicationHistoryModal .ah-pill.success { background: #e3f7ea; color: #1a7f45; }
    #applicationHistoryModal .ah-pill.primary { background: #e6edff; color: #2f4cc0; }
    #applicationHistoryModal .ah-pill.info { background: #e0f4fb; color: #0b7a9b; }
    #applicationHistoryModal .ah-pill.warning { background: #fff2d6; color: #9a6700; }
    #applicationHistoryModal .ah-pill.danger { background: #fde6e6; color: #b42323; }
    #applicationHistoryModal .ah-pill.secondary { background: #eceef2; color: #5b6472; }

    #applicationHistoryModal .ah-empty {
        display: none;
        text-align: center;
        color: #8a93a3;
        padding: 2.5rem 0;
        font-size: .9rem;
    }

    @media (max-width: 767px) {
        #applicationHistoryModal .ah-stats { grid-template-columns: repeat(2, 1fr); }
        #applicationHistoryModal .ah-row { grid-template-columns: 1fr 1fr; }
        #applicationHistoryModal .ah-date { text-align: left; }
    }

    .swal2-popup.unmap-popup {
        width: 520px;
        max-width: 94vw;
        padding: 0;
        border-radius: 18px;
        overflow: hidden;
        text-align: left;
        box-shadow: 0 24px 60px rgba(15, 23, 42, .28);
    }

    .unmap-popup .swal2-html-container {
        margin: 0;
        padding: 0;
        text-align: left;
    }

    .unmap-popup .um-head {
        display: flex;
        gap: .9rem;
        align-items: center;
        padding: 1.25rem 1.5rem;
        background: linear-gradient(135deg, #fff4e0, #ffeccc);
        border-bottom: 1px solid #f6dfb4;
    }

    .unmap-popup .um-icon {
        flex: 0 0 46px;
        width: 46px;
        height: 46px;
        border-radius: 50%;
        background: #fff;
        color: #c77700;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 12px rgba(199, 119, 0, .25);
    }

    .unmap-popup .um-title {
        margin: 0;
        font-size: 1.1rem;
        font-weight: 700;
        color: #3d2a00;
    }

    .unmap-popup .um-sub {
        margin: .15rem 0 0;
        font-size: .86rem;
        color: #7a5a1a;
    }

    .unmap-popup .um-body {
        padding: 1.25rem 1.5rem 0;
        background: #fff;
    }

    .unmap-popup .um-licence {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        background: #f4f6fb;
        border: 1px solid #e3e8f4;
        border-radius: 12px;
        padding: .75rem 1rem;
        margin-bottom: .9rem;
    }

    .unmap-popup .um-k {
        font-size: .68rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #8a93a3;
    }

    .unmap-popup .um-lic {
        font-size: 1.05rem;
        font-weight: 700;
        color: #1e2a55;
    }

    .unmap-popup .um-contractor {
        font-size: .82rem;
        color: #5b6472;
        text-align: right;
    }

    .unmap-popup .um-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: .6rem .9rem;
        margin-bottom: .9rem;
    }

    .unmap-popup .um-v {
        font-size: .92rem;
        font-weight: 600;
        color: #2b3445;
        word-break: break-word;
    }

    .unmap-popup .um-why {
        margin: 0 0 1rem;
        padding: .6rem .8rem;
        list-style: none;
        background: #fff8f0;
        border: 1px solid #f6e1c4;
        border-radius: 10px;
        font-size: .82rem;
        color: #7a4b00;
    }

    .unmap-popup .um-why li {
        padding: .1rem 0;
    }

    .unmap-popup .um-why li::before {
        content: "\2022";
        margin-right: .5rem;
        color: #c77700;
    }

    .unmap-popup .um-declare {
        display: flex;
        gap: .7rem;
        align-items: flex-start;
        padding: .85rem 1rem;
        margin-bottom: 1.1rem;
        border: 1.5px solid #e3e8f4;
        border-radius: 12px;
        cursor: pointer;
        font-size: .86rem;
        line-height: 1.4;
        color: #3a4356;
        transition: border-color .15s, background .15s;
    }

    .unmap-popup .um-declare input {
        flex: 0 0 18px;
        width: 18px;
        height: 18px;
        margin-top: .1rem;
        accent-color: #c0392b;
    }

    .unmap-popup .um-declare.is-checked {
        border-color: #c0392b;
        background: #fff5f4;
    }

    .unmap-popup .swal2-actions {
        margin: 0;
        padding: 1rem 1.5rem 1.25rem;
        justify-content: flex-end;
        gap: .6rem;
        background: #fff;
    }

    .unmap-popup .um-btn {
        border: 0;
        border-radius: 10px;
        padding: .6rem 1.2rem;
        font-weight: 600;
        font-size: .9rem;
    }

    .unmap-popup .um-btn-cancel {
        background: #eef1f6;
        color: #4b5563;
    }

    .unmap-popup .um-btn-ok {
        background: #c0392b;
        color: #fff;
    }

    .unmap-popup .um-btn-ok:disabled {
        opacity: .45;
        cursor: not-allowed;
    }

    .applicant-supervisor-page .applicant_details h4>span {
        display: inline-flex;
        align-items: center;
        padding: 0.15rem 0.6rem;
        font-weight: 600;
        font-size: 0.82rem;
        border-radius: 999px;
        background: #ffffffcc;
        color: var(--asp-ink) !important;
        border: 1px solid #ffffff;
    }

    /* ---------- Widget cards ---------- */
    .applicant-supervisor-page .statbox.widget {
        border: 1px solid var(--asp-border);
        border-radius: var(--asp-radius);
        background: var(--asp-card-bg);
        box-shadow: var(--asp-shadow);
    }

    .applicant-supervisor-page .widget-content-area {
        padding: 0.75rem 0.75rem 1rem;
    }

    /* ---------- Tabs ---------- */
    .applicant-supervisor-page .simple-tab .nav-tabs {
        border-bottom: 2px solid var(--asp-border);
    }

    .applicant-supervisor-page .simple-tab .nav-tabs .nav-link {
        color: var(--asp-ink-soft);
        font-weight: 600;
        font-size: 0.9rem;
        border: none;
        border-bottom: 3px solid transparent;
        border-radius: 0;
        padding: 0.6rem 1rem;
        transition: color 0.15s ease, border-color 0.15s ease, background 0.15s ease;
    }

    .applicant-supervisor-page .simple-tab .nav-tabs .nav-link:hover {
        color: var(--asp-primary);
        background: var(--asp-primary-soft);
    }

    .applicant-supervisor-page .simple-tab .nav-tabs .nav-link.active {
        color: var(--asp-primary);
        background: transparent;
        border-bottom-color: var(--asp-primary);
    }

    /* ---------- Section headings inside Personal Details ---------- */
    .applicant-supervisor-page .asp-section-title {
        position: relative;
        font-size: 0.92rem;
        font-weight: 700;
        color: var(--asp-ink);
        margin: 1.1rem 0 0.6rem;
        padding-left: 0.65rem;
    }

    .applicant-supervisor-page .asp-section-title::before {
        content: "";
        position: absolute;
        left: 0;
        top: 0.18rem;
        bottom: 0.18rem;
        width: 4px;
        border-radius: 4px;
        background: var(--asp-primary);
    }

    /* ---------- Alteration highlights (Form S / W alteration requests) ---------- */
    .applicant-supervisor-page .asp-alteration-summary {
        background: #fffbeb;
        border: 1px solid #fcd34d;
        border-radius: 8px;
        padding: 0.75rem 1rem;
        font-size: 0.85rem;
        color: var(--asp-ink);
    }

    .applicant-supervisor-page .asp-alteration-summary strong {
        color: #b45309;
    }

    .applicant-supervisor-page .asp-alteration-summary ul {
        margin: 0.35rem 0 0;
        padding-left: 1.15rem;
    }

    .applicant-supervisor-page td.asp-alteration-highlight {
        background: #fffbeb;
        box-shadow: inset 3px 0 0 #f59e0b;
    }

    .applicant-supervisor-page .wx-alter-badge,
    .applicant-supervisor-page .asp-alter-badge {
        display: inline-block;
        font-size: 0.65rem;
        font-weight: 700;
        padding: 0.1rem 0.45rem;
        border-radius: 4px;
        background: #fef3c7;
        color: #b45309;
        border: 1px solid #f59e0b;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        vertical-align: middle;
    }

    .applicant-supervisor-page .wx-alteration-alter-row>td {
        background: #fffbeb !important;
        box-shadow: inset 3px 0 0 #f59e0b;
    }

    .applicant-supervisor-page .wx-renew-badge,
    .applicant-supervisor-page .asp-renew-badge {
        display: inline-block;
        font-size: 0.65rem;
        font-weight: 700;
        padding: 0.1rem 0.45rem;
        border-radius: 4px;
        background: #ccfbf1;
        color: #0f766e;
        border: 1px solid #14b8a6;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        vertical-align: middle;
    }

    .applicant-supervisor-page .wx-renewal-new-row>td {
        background: #f0fdfa !important;
        box-shadow: inset 3px 0 0 #14b8a6;
    }

    /* ---------- Personal details mini-table ---------- */
    .applicant-supervisor-page .home-tab-pane .table-sm tbody td {
        padding: 0.45rem 0.5rem;
        border-color: var(--asp-border);
        font-size: 0.86rem;
    }

    .applicant-supervisor-page .home-tab-pane .table-sm tbody td.fw-bold {
        color: var(--asp-ink-soft);
    }

    /* ---------- Photo + signature frame ---------- */
    .applicant-supervisor-page .asp-photo-frame {
        border: 1px dashed var(--asp-border-strong);
        border-radius: var(--asp-radius);
        padding: 0.75rem;
        background: var(--asp-bg);
        display: inline-block;
    }

    .applicant-supervisor-page .asp-photo-frame img {
        border-radius: 8px;
    }

    .applicant-supervisor-page .asp-signature-frame {
        border: 1px dashed var(--asp-border-strong);
        border-radius: 8px;
        padding: 0.35rem 0.5rem;
        background: #fff;
        display: inline-block;
        margin-top: 0.5rem;
    }

    /* ---------- Compact tables (education / work) ---------- */
    .applicant-supervisor-page .applicant-detail-table-wrap {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        border: 1px solid var(--asp-border);
        border-radius: 10px;
        background: #fff;
    }

    .applicant-supervisor-page .applicant-detail-table-wrap::-webkit-scrollbar {
        height: 8px;
    }

    .applicant-supervisor-page .applicant-detail-table-wrap::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 4px;
    }

    .applicant-supervisor-page .applicant-detail-table-wrap::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }

    .applicant-supervisor-page .applicant-detail-compact-table {
        table-layout: auto;
        width: 100%;
        font-size: 0.8125rem;
        margin-bottom: 0;
        border-collapse: separate;
        border-spacing: 0;
    }

    .applicant-supervisor-page .applicant-detail-compact-table.edu-qual-table {
        min-width: 720px;
    }

    .applicant-supervisor-page .applicant-detail-compact-table.work-exp-table {
        min-width: 720px;
    }

    .applicant-supervisor-page .applicant-detail-compact-table.work-exp-table.work-exp-with-doc {
        min-width: 1080px;
    }

    .applicant-supervisor-page .work-exp-admin-readonly {
        margin-bottom: 0.75rem;
    }

    .applicant-supervisor-page .work-exp-admin-readonly .work-exp-view-wrap {
        overflow-x: auto;
    }

    .applicant-supervisor-page .work-exp-admin-readonly .wx-summary-table-wrap {
        overflow-x: auto;
    }

    .applicant-supervisor-page .board-member-qa-block {
        margin-top: 1.1rem;
    }

    .applicant-supervisor-page .board-member-qa-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
        margin-bottom: 0.35rem;
    }

    .applicant-supervisor-page .board-member-qa-head .asp-section-title {
        margin: 0;
        flex: 1 1 auto;
        min-width: 0;
    }

    .applicant-supervisor-page .board-member-detail-wrap {
        margin-top: 0.75rem;
        margin-bottom: 0.75rem;
    }

    .applicant-supervisor-page .board-member-detail-alter-flag {
        display: flex;
        justify-content: flex-end;
        margin-bottom: 0.35rem;
    }

    .applicant-supervisor-page .board-member-detail-table {
        margin-bottom: 0;
        border: none;
    }

    .applicant-supervisor-page .board-member-detail-table tbody th,
    .applicant-supervisor-page .board-member-detail-table tbody td {
        border: none !important;
    }

    .applicant-supervisor-page .board-member-detail-table tbody th {
        width: 34%;
        min-width: 180px;
        padding: 0.45rem 0.5rem 0.45rem 0;
        vertical-align: top;
        line-height: 1.35;
        background: transparent;
        border: none;
        color: var(--asp-ink-soft);
        font-weight: 600;
        font-size: 0.86rem;
        white-space: normal;
        word-break: normal;
    }

    .applicant-supervisor-page .board-member-detail-table tbody td {
        padding: 0.45rem 0.5rem;
        vertical-align: top;
        line-height: 1.45;
        background: transparent;
        border: none;
        color: var(--asp-ink);
        white-space: normal;
        word-break: break-word;
        overflow-wrap: anywhere;
    }

    .applicant-supervisor-page .wx-overall-exp-row td {
        background: #f8fafc;
        border-top: 2px solid var(--asp-border);
        vertical-align: middle;
    }

    .applicant-supervisor-page .wx-overall-exp-label-cell {
        padding-right: 0.75rem;
    }

    .applicant-supervisor-page .wx-overall-exp-label {
        font-weight: 600;
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: var(--asp-ink);
    }

    .applicant-supervisor-page .wx-period-box--overall {
        justify-content: flex-start;
    }

    .applicant-supervisor-page .wx-period-box--overall .wx-period-duration {
        border-color: #b29ae9;
        background: linear-gradient(135deg, #cdbbff 0%, #b197fc 100%);
    }

    .applicant-supervisor-page .wx-period-box--overall .wx-period-dur-cell .wx-period-dur-num,
    .applicant-supervisor-page .wx-period-box--overall .wx-period-dur-cell .wx-period-dur-lbl {
        color: #ffffff;
    }

    .applicant-supervisor-page .applicant-detail-compact-table thead th {
        padding: 0.55rem 0.6rem;
        vertical-align: middle;
        line-height: 1.2;
        background: #f1f5f9;
        color: var(--asp-ink);
        font-weight: 600;
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        border-bottom: 1px solid var(--asp-border);
        white-space: nowrap;
    }

    .applicant-supervisor-page .applicant-detail-compact-table tbody td {
        padding: 0.55rem 0.6rem;
        vertical-align: middle;
        line-height: 1.3;
        border-top: 1px solid var(--asp-border);
        color: var(--asp-ink);
        white-space: nowrap;
    }

    .applicant-supervisor-page .applicant-detail-compact-table tbody tr:first-child td {
        border-top: none;
    }

    .applicant-supervisor-page .applicant-detail-compact-table tbody tr:hover td {
        background: #f8fafc;
    }

    .applicant-supervisor-page .applicant-detail-compact-table .col-wrap {
        word-break: normal;
        overflow-wrap: normal;
        white-space: nowrap;
    }

    .applicant-supervisor-page .applicant-detail-compact-table .col-doc {
        text-align: center;
        white-space: nowrap;
    }

    .applicant-supervisor-page .applicant-detail-compact-table .col-doc .doc-pdf-link {
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 2px;
        max-width: 100%;
        font-size: 0.72rem;
        line-height: 1.15;
        text-decoration: none;
    }

    .applicant-supervisor-page .applicant-detail-compact-table .col-doc .doc-pdf-link:hover {
        text-decoration: underline;
    }

    .applicant-supervisor-page .applicant-detail-compact-table .col-doc .doc-thumb {
        max-width: 48px;
        height: auto;
        display: block;
        margin: 0 auto;
        border-radius: 4px;
    }

    /* ---------- Certificate Q/A cards (Q7 / Q8 / WH / W) ---------- */
    .applicant-supervisor-page .asp-qa-card {
        border: 1px solid var(--asp-border);
        background: #fff;
        border-radius: var(--asp-radius);
        padding: 0.75rem 1rem;
        margin: 0.75rem 0;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .applicant-supervisor-page .asp-qa-card:hover {
        border-color: #c7d2fe;
        box-shadow: 0 2px 10px rgba(67, 97, 238, 0.08);
    }

    .applicant-supervisor-page .asp-qa-card h6 {
        font-size: 0.88rem;
        font-weight: 600;
        color: var(--asp-ink);
        margin: 0;
        line-height: 1.45;
    }

    .applicant-supervisor-page .asp-qa-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: nowrap;
    }

    .applicant-supervisor-page .asp-qa-head h6 {
        flex: 1 1 auto;
        min-width: 0;
        margin-bottom: 0;
    }

    .applicant-supervisor-page .asp-qa-answer {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.2rem 0.7rem;
        border-radius: 999px;
        font-weight: 600;
        font-size: 0.82rem;
        line-height: 1.3;
        white-space: nowrap;
        flex: 0 0 auto;
    }

    .applicant-supervisor-page .asp-qa-answer.is-yes {
        background: var(--asp-success-soft);
        color: var(--asp-success);
    }

    .applicant-supervisor-page .asp-qa-answer.is-no {
        background: #f3f4f6;
        color: var(--asp-muted);
    }

    .applicant-supervisor-page .asp-qa-detail {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.5rem;
        margin-top: 0.75rem;
    }

    .applicant-supervisor-page .asp-qa-detail .asp-detail-cell {
        background: #f8fafc;
        border: 1px solid var(--asp-border);
        border-radius: 8px;
        padding: 0.55rem 0.7rem;
        text-align: center;
    }

    .applicant-supervisor-page .asp-qa-detail .asp-detail-label {
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--asp-muted);
        font-weight: 600;
        display: block;
        margin-bottom: 0.15rem;
    }

    .applicant-supervisor-page .asp-qa-detail .asp-detail-value {
        font-size: 0.88rem;
        color: var(--asp-ink);
        font-weight: 600;
        word-break: break-word;
    }

    .applicant-supervisor-page .asp-qa-detail .asp-verify-row {
        margin-top: 0.4rem;
        display: flex;
        justify-content: center;
    }

    .applicant-supervisor-page .admin_verify.badge {
        background: var(--asp-primary);
        color: #fff;
        padding: 0.35em 0.7em;
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.02em;
        border-radius: 999px;
        cursor: pointer;
        transition: background 0.15s ease, transform 0.15s ease;
    }

    .applicant-supervisor-page .admin_verify.badge:hover {
        background: #3b52d8;
        transform: translateY(-1px);
    }

    @media (max-width: 576px) {
        .applicant-supervisor-page .asp-qa-detail {
            grid-template-columns: 1fr;
        }
    }

    /* ---------- Documents uploaded block ---------- */
    .applicant-supervisor-page .asp-docs-block {
        background: var(--asp-bg);
        border: 1px solid var(--asp-border);
        border-radius: var(--asp-radius);
        padding: 0.75rem 1rem;
        margin-top: 0.5rem;
    }

    .applicant-supervisor-page .asp-docs-block h6 {
        font-size: 0.85rem;
        font-weight: 700;
        color: var(--asp-ink);
        margin: 0 0 0.5rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }

    .applicant-supervisor-page .applicant-inline-doc-link {
        font-size: 0.75rem;
        line-height: 1.2;
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        text-decoration: none;
        padding: 0.15rem 0.5rem;
        border-radius: 6px;
        background: var(--asp-primary-soft);
        color: var(--asp-primary) !important;
        transition: background 0.15s ease;
    }

    .applicant-supervisor-page .applicant-inline-doc-link:hover {
        background: #dbe4ff;
        text-decoration: none;
    }

    /* ---------- Checklist ---------- */
    .applicant-supervisor-page #profile-tab-pane .checklist-header-row {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 2.5rem;
        margin: 0.25rem 0 0.5rem;
        padding: 0.4rem 0.5rem;
        border-bottom: 1px solid var(--asp-border, #e5e7eb);
    }

    .applicant-supervisor-page #profile-tab-pane .checklist-header-row .form-check {
        margin: 0;
        padding: 0.15rem 0.25rem 0.15rem 1.6rem;
    }

    .applicant-supervisor-page #profile-tab-pane #specific-class {
        /* display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        column-gap: 0.75rem;
        row-gap: 0.1rem;
        padding: 0.25rem 0.25rem 0.5rem; */
    }

    .applicant-supervisor-page #profile-tab-pane .form-check {
        padding: 0.2rem 0.4rem 0.2rem 1.6rem;
        border-radius: 6px;
        margin: 0;
        min-height: auto;
        transition: background 0.15s ease;
    }

    .applicant-supervisor-page #profile-tab-pane .form-check:hover {
        background: var(--asp-primary-soft);
    }

    .applicant-supervisor-page #profile-tab-pane .form-check-label {
        font-size: 0.85rem;
        color: var(--asp-ink);
        cursor: pointer;
        line-height: 1.35;
    }

    @media (max-width: 575.98px) {
        .applicant-supervisor-page #profile-tab-pane #specific-class {
            grid-template-columns: 1fr;
        }

        .applicant-supervisor-page #profile-tab-pane .checklist-header-row {
            gap: 1.25rem;
        }
    }

    /* ---------- Payment panel ---------- */
    .applicant-supervisor-page #contact-tab-pane .text-primary {
        font-size: 0.95rem;
    }

    .applicant-supervisor-page #contact-tab-pane p {
        font-size: 0.85rem;
        margin-bottom: 0.4rem;
        color: var(--asp-ink);
    }

    .applicant-supervisor-page #contact-tab-pane .badge.badge-success {
        background: var(--asp-success);
        color: #fff;
        padding: 0.3em 0.7em;
        border-radius: 999px;
        font-size: 0.75rem;
    }

    /* ---------- Remarks & action buttons ---------- */
    .applicant-supervisor-page #remarks {
        border: 1px solid var(--asp-border-strong);
        border-radius: 8px;
        font-size: 0.88rem;
        resize: vertical;
    }

    .applicant-supervisor-page #remarks:focus {
        border-color: var(--asp-primary);
        box-shadow: 0 0 0 0.15rem rgba(67, 97, 238, 0.15);
    }

    .applicant-supervisor-page .remarks-actions-wrap .btn {
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.85rem;
        padding: 0.45rem 1rem;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
    }

    .applicant-supervisor-page .remarks-actions-wrap .btn:hover {
        transform: translateY(-1px);
    }

    /* ---------- Query switch card ---------- */
    .applicant-supervisor-page .switch-label {
        font-size: 0.88rem;
        color: var(--asp-ink);
    }

    .eligibile_criteria {
        padding: 10px;
    }

    .eligibile_criteria h4 {
        color: green;
        font-size: 20px;
        font-weight: 600;

    }

    .eligibile_criteria h6 {
        padding: 15px;
        color: #2131a7;
        font-size: 18px;
        font-weight: 600;

    }


    .border_right {
        border-right: 1px solid gray;
    }

    /* Default (Unchecked = Red) */
    .status-switch {
        background-color: #645e5e !important;
        border-color: #645e5e !important;
        cursor: pointer;
    }

    /* Checked = Green */
    .status-switch:checked {
        background-color: #198754 !important;
        border-color: #198754 !important;
    }

    /* Focus */
    .status-switch:focus {
        box-shadow: 0 0 0 0.25rem rgba(25, 135, 84, 0.25);
    }

    .checklist_chk .form-check-input:checked {
        background-color: #4361ee !important;
        border-color: #4361ee !important;
    }



    @php 
        $editFormName = strtoupper((string) ($applicant->form_name ?? 'S')); 
    @endphp
    @include('user_login.partials.form-s-work-exp-styles', ['editFormName' => $editFormName])
</style>
@php
    $editFormName = strtoupper((string) ($applicant->form_name ?? 'S'));
@endphp
<style>
    @include('user_login.partials.form-s-work-exp-styles', ['editFormName' => $editFormName])
</style>
<div id="content" class="main-content applicant-supervisor-page">
    <div class="layout-px-spacing">
        <div class="middle-content container-xxl p-0">
            <div class="secondary-nav">
                <div class="breadcrumbs-container" data-page-heading="Analytics">
                    <header class="header navbar navbar-expand-sm">
                        <a href="javascript:void(0);" class="btn-toggle sidebarCollapse" data-placement="bottom">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" class="feather feather-menu">
                                <line x1="3" y1="12" x2="21" y2="12"></line>
                                <line x1="3" y1="6" x2="21" y2="6"></line>
                                <line x1="3" y1="18" x2="21" y2="18"></line>
                            </svg>
                        </a>

                    </header>
                </div>
            </div>

            <div class="row layout-top-spacing align-items-start">
                <div class="col-lg-12 layout-spacing">
                    <div class="statbox widget ">
                        <div
                            class="widget-header applicant_details {{ $applicant->appl_type == 'D' ? 'digitization-header' : '' }}">
                            <div class="row">
                                <div class="col-xl-12 col-md-12 col-sm-12 col-12">
                                    <h4>
                                        <strong>Application Id:</strong> <span>{{ $applicant->application_id }}</span>
                                        <strong>Name:</strong> <span>{{ $applicant->applicant_name }}</span>
                                        <strong>D.O.B:</strong> <span>{{ format_date($applicant->d_o_b) }} &middot;
                                            {{ $applicant->age }} yrs</span>
                                        <strong>Email:</strong>
                                        <span>{{ !empty($applicant->applicant_email) ? e($applicant->applicant_email) : '—' }}</span>
                                        <strong>Applied For:</strong> <span>{{ \App\Support\FormDisplayName::adminTitle($applicant->form_name, $editFormName === 'W' ? 'Form W: Wireman Competency certificate (B)' : ($editFormName === 'WH' ? 'FORM WH Certificate H' : 'FORM ' . ($applicant->form_name ?: '—') . ' : ' . (($applicant->formName ?? '') ?: '—'))) }}</span>
                                        <strong>Mobile No:</strong> <span>{{ $applicant->mobile_no }}</span>
                                        @if (isset($applicationHistory) && $applicationHistory->count() > 1)
                                            <a href="#" class="asp-history-link" data-bs-toggle="modal"
                                                data-bs-target="#applicationHistoryModal">View History ({{ $applicationHistory->count() }})</a>
                                        @endif
                                    </h4>
                                </div>
                                @if($applicant->appl_type == 'D')
                                    @if(!empty($cc_digitization))
                                        <div class="col-xl-6 col-md-6 col-sm-12 col-12">
                                            <h3 class="digi_title">{{ $editFormName === 'W' ? 'Preview of Digitization of Wireman Competency certificate' : 'Digitisation Old Certificate Details' }} </h3>
                                            <div class="table-responsive digi_data">
                                                <table class="table table-bordered table-sm">
                                                    <tbody>
                                                        <tr>
                                                            <th width="30%">Certificate Number</th>
                                                            <td>{{ $cc_digitization->ccnumber }}</td>
                                                        </tr>
                                                        <tr>
                                                            <th>Date of First Issue</th>
                                                            <td>{{ (\Carbon\Carbon::parse($cc_digitization->fissue))->format('d-m-Y') }}</td>
                                                        </tr>
                                                        <tr>
                                                            <th>Validity From</th>
                                                            <td>{{ \Carbon\Carbon::parse($cc_digitization->from_date)->format('d-m-Y') }}
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th>Validity To</th>
                                                            <td>{{ \Carbon\Carbon::parse($cc_digitization->to_date)->format('d-m-Y') }}
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th>Certificate Document</th>
                                                            <td>
                                                                <a href="{{ digitization_document_url($cc_digitization->cc_doc, 'scc') }}"
                                                                    target="_blank">
                                                                    <i class="fa fa-file-pdf-o text-danger"></i>
                                                                    View Document
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>


                                        @if($cc_digitization->qc_det == '1')

                                            <div class="col-xl-6 col-md-6 col-sm-12 col-12">
                                                <h3 class="digi_title">{{ in_array($editFormName, ['W', 'WH'], true) ? 'Details of current contractor' : 'Supervisory Competency Certificate recognized as a competent person' }}</h3>
                                                <div class="table-responsive digi_data">
                                                    <table class="table table-bordered table-sm">
                                                        <tbody>
                                                            <tr>
                                                                <th width="30%">Grade of Licence</th>
                                                                <td>{{ $cc_digitization->cl_type}}</td>
                                                            </tr>
                                                            <tr>
                                                                <th>Licence Number</th>
                                                                <td>{{ $cc_digitization->licence_no}}</td>
                                                            </tr>
                                                            <tr>
                                                                <th>Name of Contractor</th>
                                                                <td>{{ $cc_digitization->contractor_name}}</td>
                                                            </tr>

                                                            <tr>
                                                                <th> Document</th>
                                                                <td>
                                                                    <a href="{{ digitization_document_url($cc_digitization->qc_doc, 'qc') }}"
                                                                        target="_blank">
                                                                        <i class="fa fa-file-pdf-o text-danger"></i>
                                                                        View Document
                                                                    </a>
                                                                </td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        @endif
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                </div>



                <div id="tabsSimple" class="col-xl-7 col-md-12 col-sm-12 col-12 layout-spacing">
                    <div class="statbox widget box box-shadow">
                        <div class="widget-header">
                            <div class="row">
                                <div class="col-xl-12 col-md-12 col-sm-12 col-12">
                                    {{-- <h3 class="application_id_css">Application Id :<span style="color:#098501;"> {{
                                            $applicant->application_id }}</span> </h3> --}}
                                    {{-- <h4>Edit / View Applicant's Details</h4> --}}
                                </div>
                            </div>
                        </div>
                        <div class="widget-content widget-content-area">
                            <div class="simple-tab">
                                <ul class="nav nav-tabs nav-fill" id="myTab" role="tablist">
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link active" id="home-tab" data-bs-toggle="tab"
                                            data-bs-target="#home-tab-pane" type="button" role="tab"
                                            aria-controls="home-tab-pane" aria-selected="true">Personal Details</button>
                                    </li>

                                   @if(!in_array($applicant->appl_type, ['D', 'A']))

                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link " id="contact-tab" data-bs-toggle="tab"
                                                data-bs-target="#contact-tab-pane" type="button" role="tab"
                                                aria-controls="contact-tab-pane" aria-selected="false">Payment
                                                Status</button>
                                        </li>
                                    @endif

                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link" id="profile-tab" data-bs-toggle="tab"
                                            data-bs-target="#profile-tab-pane" type="button" role="tab"
                                            aria-controls="profile-tab-pane" aria-selected="false">Check List</button>
                                    </li>
                                </ul>

                                <div class="tab-content tab-table" id="myTabContent">
                                    <div class="tab-pane fade show active" id="home-tab-pane" role="tabpanel"
                                        aria-labelledby="home-tab" tabindex="0">
                                        @php
                                            $isAlterationApp = ($applicant->appl_type ?? '') === 'A';
                                            $parentForAlter = $parentApplicantForAlter ?? null;
                                            $previousApplicantName = $parentForAlter
                                                ? trim((string) ($parentForAlter->applicant_name ?? $parentForAlter->applicants_name ?? ''))
                                                : '';
                                            $nameAltered = $isAlterationApp && $previousApplicantName !== ''
                                                && trim((string) ($applicant->applicant_name ?? '')) !== $previousApplicantName;
                                            $hasAlteredWork = $isAlterationApp && ($workExperience ?? collect())->contains(function ($row) {
                                                return !empty($row->is_alteration_new);
                                            });
                                            $hasAlterationProofs = $isAlterationApp && ($alterationProofs ?? collect())->isNotEmpty();
                                            $nameProofDoc = ($alterationProofs ?? collect())->first(function ($proof) {
                                                return ($proof->document_type ?? '') === 'name_proof';
                                            });
                                            $addressProofDoc = ($alterationProofs ?? collect())->first(function ($proof) {
                                                return ($proof->document_type ?? '') === 'address_proof';
                                            });
                                            $resolveAlterProofUrl = function ($proof) {
                                                if (!$proof) {
                                                    return null;
                                                }
                                                if (!empty($proof->url)) {
                                                    return $proof->url;
                                                }
                                                $storedPath = trim((string) ($proof->proof_doc ?? ''));
                                                return $storedPath !== '' ? competency_document_path_url($storedPath) : null;
                                            };
                                            $nameProofUrl = $resolveAlterProofUrl($nameProofDoc);
                                            $addressProofUrl = $resolveAlterProofUrl($addressProofDoc);
                                            $parentAddressValue = $parentForAlter
                                                ? trim((string) ($parentForAlter->applicants_address ?? $parentForAlter->applicant_address ?? ''))
                                                : '';
                                            $addressAltered = $isAlterationApp && $parentAddressValue !== ''
                                                && trim((string) ($applicant->applicants_address ?? $applicant->applicant_address ?? '')) !== $parentAddressValue;
                                        @endphp
                                        @if($isAlterationApp && ($nameAltered || $addressAltered || $hasAlteredWork || $hasAlterationProofs))
                                            <div class="asp-alteration-summary mt-3 mb-2">
                                                <strong>Altered in this request</strong>
                                                <ul class="mb-0">
                                                    @if($nameAltered)
                                                        <li>Applicant name <span class="asp-alter-badge">ALTERED</span></li>
                                                    @endif
                                                    @if($addressAltered)
                                                        <li>Address <span class="asp-alter-badge">ALTERED</span></li>
                                                    @endif
                                                    @if($hasAlteredWork)
                                                        <li>Work experience — see sections marked <span
                                                                class="asp-alter-badge">ALTERED</span> below</li>
                                                    @endif
                                                    @if($hasAlterationProofs)
                                                        <li>Supporting documents uploaded for name/address change</li>
                                                    @endif
                                                </ul>
                                            </div>
                                        @endif
                                        <div class="row mt-3 ">
                                            <div class="row">
                                                <!-- Left Side: Applicant Details -->
                                                <div class="col-md-8">
                                                    <div class="table-responsive">
                                                        <table class="table  no-border-table table-sm">
                                                            <tbody>
                                                                <tr>
                                                                    <td class="fw-bold " style="width: 30%;">Application Id :</td>
                                                                    <td>{{ $applicant->application_id }}</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="fw-bold">Applicant Name :</td>
                                                                    <td
                                                                        class="{{ $nameAltered ? 'asp-alteration-highlight' : '' }}">
                                                                        {{ $applicant->applicant_name }}
                                                                        @if($nameAltered)
                                                                            <span class="asp-alter-badge ms-1">ALTER</span>
                                                                            @if($previousApplicantName !== '')
                                                                                <div class="text-muted small mt-1">Previously:
                                                                                    {{ $previousApplicantName }}
                                                                                </div>
                                                                            @endif
                                                                            @if(!empty($nameProofUrl))
                                                                                <div class="mt-1">
                                                                                    <a href="{{ $nameProofUrl }}"
                                                                                        target="_blank"
                                                                                        rel="noopener noreferrer"
                                                                                        class="doc-pdf-link text-primary small">
                                                                                        <i
                                                                                            class="fa fa-file-pdf-o text-danger"></i>
                                                                                        <span>View name proof</span>
                                                                                    </a>
                                                                                </div>
                                                                            @endif
                                                                        @elseif(!empty($nameProofUrl))
                                                                            <div class="mt-1">
                                                                                <a href="{{ $nameProofUrl }}"
                                                                                    target="_blank"
                                                                                    rel="noopener noreferrer"
                                                                                    class="doc-pdf-link text-primary small">
                                                                                    <i
                                                                                        class="fa fa-file-pdf-o text-danger"></i>
                                                                                    <span>View name proof</span>
                                                                                </a>
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="fw-bold">Father's Name :</td>
                                                                    <td>{{ $applicant->fathers_name }}</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="fw-bold align-top">Address :</td>
                                                                    <td class="{{ $addressAltered ? 'asp-alteration-highlight' : '' }}"
                                                                        style="white-space: normal; word-break: break-word;">
                                                                        {{ $applicant->applicants_address }}
                                                                        @if($addressAltered)
                                                                            <span class="asp-alter-badge ms-1">ALTER</span>
                                                                            @if($parentAddressValue !== '')
                                                                                <div class="text-muted small mt-1">Previously:
                                                                                    {{ $parentAddressValue }}
                                                                                </div>
                                                                            @endif
                                                                            @if(!empty($addressProofUrl))
                                                                                <div class="mt-1">
                                                                                    <a href="{{ $addressProofUrl }}"
                                                                                        target="_blank"
                                                                                        rel="noopener noreferrer"
                                                                                        class="doc-pdf-link text-primary small">
                                                                                        <i
                                                                                            class="fa fa-file-pdf-o text-danger"></i>
                                                                                        <span>View address proof</span>
                                                                                    </a>
                                                                                </div>
                                                                            @endif
                                                                        @elseif(!empty($addressProofUrl))
                                                                            <div class="mt-1">
                                                                                <a href="{{ $addressProofUrl }}"
                                                                                    target="_blank"
                                                                                    rel="noopener noreferrer"
                                                                                    class="doc-pdf-link text-primary small">
                                                                                    <i
                                                                                        class="fa fa-file-pdf-o text-danger"></i>
                                                                                    <span>View address proof</span>
                                                                                </a>
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="fw-bold">D.O.B & Age :</td>
                                                                    <td>{{ format_date($applicant->d_o_b) }} ({{ $applicant->age }}
                                                                        years old)</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="fw-bold">Email ID :</td>
                                                                    <td>
                                                                        @if (!empty($applicant->applicant_email))
                                                                            <a
                                                                                href="mailto:{{ e($applicant->applicant_email) }}">{{ e($applicant->applicant_email) }}</a>
                                                                        @else
                                                                            —
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>

                                                <!-- Right Side: Applicant Photo -->
                                                <div class="col-md-4 text-center">
                                                    @php
                                                        $photo = $uploadedPhoto ?? $applicant_photo ?? null;
                                                        $photoPath = $photo && !empty($photo->upload_path) ? $photo->upload_path : null;
                                                        $signPath = !empty($uploadedSign?->uploaded_doc) ? $uploadedSign->uploaded_doc : null;
                                                        $photoUrl = !empty($photo?->media_url)
                                                            ? $photo->media_url
                                                            : ($photoPath ? competency_media_url($photoPath) : null);
                                                        $signUrl = !empty($uploadedSign?->media_url)
                                                            ? $uploadedSign->media_url
                                                            : ($signPath ? competency_media_url($signPath) : null);
                                                    @endphp
                                                    @if($photoUrl)
                                                        <div class="asp-photo-frame">
                                                            <img src="{{ $photoUrl }}" alt="Applicant Photo"
                                                                class="img-fluid"
                                                                style="width: 140px; height: 180px; object-fit: cover;"
                                                                onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                                            <p class="text-muted mb-0" style="display: none;">No photo
                                                                available</p>
                                                        </div>
                                                    @else
                                                        <p class="text-muted">No photo available</p>
                                                    @endif
                                                    @if (in_array($editFormName, ['W', 'WH'], true))
                                                        <p class="mb-0 mt-1 small font-weight-bold">Photo</p>
                                                    @endif

                                                    <div class="mt-3">
                                                        @if($signUrl)
                                                            <div class="asp-signature-frame">
                                                                <img src="{{ $signUrl }}" alt="Applicant Signature"
                                                                    class="img-fluid"
                                                                    style="width: 110px; height: 50px; object-fit: contain; background: #fff;"
                                                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                                                <p class="text-muted mb-0" style="display: none;">No
                                                                    signature available</p>
                                                            </div>
                                                        @else
                                                            <p class="text-muted mb-0">No signature available</p>
                                                        @endif
                                                        @if (in_array($editFormName, ['W', 'WH'], true))
                                                            <p class="mb-0 mt-1 small font-weight-bold">Signature</p>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>

                                            <h6 class="asp-section-title">Educational Qualifications</h6>
                                            <div class="applicant-detail-table-wrap">
                                                <table
                                                    class="table table-sm table-bordered applicant-detail-compact-table edu-qual-table">
                                                    <thead>
                                                        <tr>
                                                            @php
                                                                $eduIsWorWH = in_array($editFormName, ['W', 'WH'], true);
                                                                $eduIsDigi = strtoupper((string) ($applicant->appl_type ?? '')) === 'D';
                                                                $eduIsNew = strtoupper((string) ($applicant->appl_type ?? '')) === 'N';
                                                            @endphp
                                                            <th rowspan="2">{{ $eduIsWorWH && $eduIsDigi ? 'Education level' : ($eduIsWorWH && $eduIsNew ? 'Trade/Certificate' : 'Degree') }}</th>
                                                            <th rowspan="2">Institution</th>
                                                            <th colspan="2">Month &amp; Year of Passing</th>
                                                            <th rowspan="2">Certificate No</th>
                                                            <th rowspan="2">{{ $eduIsWorWH && $eduIsDigi ? 'Attachment' : 'Document Upload' }}</th>
                                                        </tr>
                                                        <tr>
                                                            <th>Month</th>
                                                            <th>Year</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @php
                                                            $monthLabels = [
                                                                '01' => 'Jan',
                                                                '02' => 'Feb',
                                                                '03' => 'Mar',
                                                                '04' => 'Apr',
                                                                '05' => 'May',
                                                                '06' => 'Jun',
                                                                '07' => 'Jul',
                                                                '08' => 'Aug',
                                                                '09' => 'Sep',
                                                                '10' => 'Oct',
                                                                '11' => 'Nov',
                                                                '12' => 'Dec',
                                                            ];
                                                        @endphp
                                                        @forelse ($educationalQualifications as $education)
                                                            @php
                                                                $rawMonth = trim((string) ($education->month_passing ?? $education->month_of_passing ?? ''));
                                                                $monthKey = $rawMonth !== '' && is_numeric($rawMonth) ? str_pad($rawMonth, 2, '0', STR_PAD_LEFT) : $rawMonth;
                                                                $monthDisplay = $monthLabels[$monthKey] ?? '';
                                                                if ($monthDisplay === '' && $rawMonth !== '') {
                                                                    $alphaMonth = strtolower(substr($rawMonth, 0, 3));
                                                                    $alphaMap = ['jan' => 'Jan', 'feb' => 'Feb', 'mar' => 'Mar', 'apr' => 'Apr', 'may' => 'May', 'jun' => 'Jun', 'jul' => 'Jul', 'aug' => 'Aug', 'sep' => 'Sep', 'oct' => 'Oct', 'nov' => 'Nov', 'dec' => 'Dec'];
                                                                    $monthDisplay = $alphaMap[$alphaMonth] ?? $rawMonth;
                                                                }
                                                                $monthDisplay = $monthDisplay !== '' ? $monthDisplay : '-';
                                                            @endphp
                                                            <tr>
                                                                <td class="col-wrap">{{ $education->educational_level }}
                                                                </td>
                                                                <td class="col-wrap">{{ $education->institute_name }}</td>
                                                                <td class="col-wrap">{{ $monthDisplay }}</td>
                                                                <td class="col-wrap">
                                                                    {{ !empty($education->year_of_passing) ? $education->year_of_passing : '-' }}
                                                                </td>
                                                                @php
                                                                    $certificateNo = data_get($education, 'certificate_no');
                                                                    $percentage = data_get($education, 'percentage');
                                                                @endphp
                                                                <td class="col-wrap">
                                                                    @if($certificateNo !== null && $certificateNo !== '')
                                                                        {{ $certificateNo }}
                                                                    @elseif($percentage !== null && $percentage !== '')
                                                                        {{ $percentage }}%
                                                                    @else
                                                                        N/A
                                                                    @endif
                                                                </td>
                                                                <td class="col-doc">
                                                                    @if(!empty($education->upload_document) || !empty($education->document_url))
                                                                        @php
                                                                            $eduDocUrl = $education->document_url
                                                                                ?? competency_document_url(
                                                                                    $education->upload_document ?? null,
                                                                                    'education',
                                                                                    (int) ($education->id ?? 0),
                                                                                    'certificate',
                                                                                    array_filter([
                                                                                        (int) ($formSWorkflowAppPk ?? 0),
                                                                                        (int) ($formSMasterWorkflowAppPk ?? 0),
                                                                                    ])
                                                                                );
                                                                            $fileExtension = strtolower(pathinfo($education->upload_document ?? 'document.pdf', PATHINFO_EXTENSION));
                                                                        @endphp
                                                                        @if($eduDocUrl && \in_array($fileExtension, ['jpg', 'jpeg', 'png', 'gif'], true))
                                                                            <a href="{{ $eduDocUrl }}" target="_blank"
                                                                                rel="noopener noreferrer" title="View image">
                                                                                <img src="{{ $eduDocUrl }}" alt=""
                                                                                    class="doc-thumb">
                                                                            </a>
                                                                        @elseif($eduDocUrl)
                                                                            <a href="{{ $eduDocUrl }}" target="_blank"
                                                                                rel="noopener noreferrer"
                                                                                class="doc-pdf-link text-primary"
                                                                                title="View document">
                                                                                <i class="fa fa-file-pdf-o text-danger"></i>
                                                                                <span>View Document</span>
                                                                            </a>
                                                                        @else
                                                                            <span class="text-muted small">—</span>
                                                                        @endif
                                                                    @else
                                                                        <span class="text-muted small">—</span>
                                                                    @endif
                                                                </td>
                                                            </tr>
                                                        @empty
                                                            <tr>
                                                                <td colspan="6" class="text-center">No educational details
                                                                    available.</td>
                                                            </tr>
                                                        @endforelse
                                                    </tbody>
                                                </table>
                                            </div>

                                            @if (in_array(($applicant->form_name ?? ''), ['S', 'W','WH'], true))
                                                @php $isFormS = (($applicant->form_name ?? '') === 'S'); @endphp
                                                <h6 class="asp-section-title">Work Experience</h6>
                                                @if ($isFormS)
                                                    @include('admin.partials.form-s-work-exp-readonly', ['workExperience' => $workExperience ?? collect()])
                                                @else
                                                    {{-- Form W: same rich readonly view as Form S, without
                                                         Nature of Work / Voltage Level / Transformer kVA columns. --}}
                                                    @include('admin.partials.form-s-work-exp-readonly', ['workExperience' => $workExperience ?? collect(), 'hideVoltageFields' => true])
                                                @endif
                                            @endif
                                            @if ($applicant->form_name == 'S')
                                                @php
                                                    $prevValidTo = $applicant->scc_to_date ?? null;
                                                    $hasPreviousEaQual = !empty($applicant->previous_scc_no) || !empty($prevValidTo);
                                                @endphp
                                                <div class="asp-qa-card">
                                                    <div class="asp-qa-head">
                                                        <h6>
                                                            Do you already possess a Supervisor Competency Certificate
                                                            issued by this Board? If yes, please furnish the details.
                                                        </h6>
                                                        <span
                                                            class="asp-qa-answer {{ $hasPreviousEaQual ? 'is-yes' : 'is-no' }}">
                                                            {{ $hasPreviousEaQual ? 'Yes' : 'No' }}
                                                        </span>
                                                    </div>
                                                    @if ($hasPreviousEaQual)
                                                        <div class="asp-qa-detail">
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Certificate Number</span>
                                                                <span
                                                                    class="asp-detail-value">{{ $applicant->previous_scc_no ?: '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Date of First Issue</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($applicant->first_issue_date) ? format_date($applicant->first_issue_date) : '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">From date</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($applicant->scc_from_date) ? format_date($applicant->scc_from_date) : '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">To date</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($prevValidTo) ? format_date($prevValidTo) : '—' }}</span>
                                                            </div>
                                                        </div>
                                                        
                                                    @endif
                                                </div>

                                                @php
                                                    $certValidTo = $applicant->wcc_from ?? $applicant->wcc_to ?? null;
                                                    $hasWiremanCompCert = !empty($applicant->wcc_no) || !empty($certValidTo);
                                                @endphp
                                                <div class="asp-qa-card">
                                                    <div class="asp-qa-head">
                                                        <h6>
                                                            Do you also possess Wireman Competency Certificate issued by
                                                            this Board? If so furnish the details.
                                                        </h6>
                                                        <span
                                                            class="asp-qa-answer {{ $hasWiremanCompCert ? 'is-yes' : 'is-no' }}">
                                                            {{ $hasWiremanCompCert ? 'Yes' : 'No' }}
                                                        </span>
                                                    </div>
                                                    @if ($hasWiremanCompCert)
                                                        <div class="asp-qa-detail">
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Certificate Number</span>
                                                                <span
                                                                    class="asp-detail-value">{{ $applicant->wcc_no ?: '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Date of First Issue</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($applicant->wcc_issue_date) ? format_date($applicant->wcc_issue_date) : '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">From date</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($applicant->wcc_from) ? format_date($applicant->wcc_from) : '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">To date</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($applicant->wcc_to) ? format_date($applicant->wcc_to) : '—' }}</span>
                                                            </div>
                                                        </div>
                                                        
                                                    @endif
                                                </div>
                                            @endif


                                            @if (in_array($applicant->form_name, ['WH']))
                                                @php
                                                    $whCertNo = $applicant->wcc_no ?? $applicant->certificate_no ?? null;
                                                    $whCertIssue = $applicant->wcc_issue_date ?? $applicant->certificate_issue_date ?? null;
                                                    $whCertFrom = $applicant->wcc_from ?? $applicant->certificate_valid_from ?? null;
                                                    $whCertTo = $applicant->wcc_to ?? $applicant->certificate_valid_to ?? $applicant->certificate_date ?? null;
                                                    $hasWiremanBoardCert = !empty($whCertNo) && !empty($whCertTo);
                                                @endphp
                                                <div class="asp-qa-card">
                                                    <div class="asp-qa-head">
                                                        <h6>
                                                            Have you applied for and obtained a Certificate of Qualification
                                                            for Wireman Helper? If yes, please state its number and
                                                            validity.
                                                        </h6>
                                                        <span
                                                            class="asp-qa-answer {{ $hasWiremanBoardCert ? 'is-yes' : 'is-no' }}">
                                                            {{ $hasWiremanBoardCert ? 'Yes' : 'No' }}
                                                        </span>
                                                    </div>
                                                    @if ($hasWiremanBoardCert)
                                                        <div class="asp-qa-detail">
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">License Number</span>
                                                                <span
                                                                    class="asp-detail-value">{{ $whCertNo ?: '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Date of First Issue</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($whCertIssue) ? format_date($whCertIssue) : '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Date of Expiry</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($whCertTo) ? format_date($whCertTo) : '—' }}</span>
                                                            </div>
                                                        </div>
                                                        <div class="asp-verify-row">
                                                            <span class="badge badge-primary admin_verify"
                                                                data-license_number="{{ $whCertNo }}"
                                                                data-license_from_date="{{ $whCertFrom }}"
                                                                data-license_date="{{ $whCertTo }}"
                                                                data-license_issue_date="{{ $whCertIssue }}"
                                                                data-type="certificate" style="cursor: pointer;">Verify</span>
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                            @if (in_array($applicant->form_name, ['W']))
                                                @php
                                                    $wCertNo = $applicant->wcc_no ?? $applicant->certificate_no ?? null;
                                                    $wCertIssue = $applicant->wcc_issue_date ?? $applicant->certificate_issue_date ?? null;
                                                    $wCertFrom = $applicant->wcc_from ?? $applicant->certificate_valid_from ?? null;
                                                    $wCertTo = $applicant->wcc_to ?? $applicant->certificate_valid_to ?? $applicant->certificate_date ?? null;
                                                    $hasWiremanBoardCert = !empty($wCertNo) && !empty($wCertTo);
                                                @endphp
                                                <div class="asp-qa-card">
                                                    <div class="asp-qa-head">
                                                        <h6>
                                                            Have you applied for and obtained a Certificate of Qualification
                                                            for Wireman / Wireman Helper? If yes, please state its number
                                                            and validity.
                                                        </h6>
                                                        <span
                                                            class="asp-qa-answer {{ $hasWiremanBoardCert ? 'is-yes' : 'is-no' }}">
                                                            {{ $hasWiremanBoardCert ? 'Yes' : 'No' }}
                                                        </span>
                                                    </div>
                                                    @if ($hasWiremanBoardCert)
                                                        <div class="asp-qa-detail">
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Certificate Number</span>
                                                                <span
                                                                    class="asp-detail-value">{{ $wCertNo ?: '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Date of First Issue</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($wCertIssue) ? format_date($wCertIssue) : '—' }}</span>
                                                            </div>
                                                            <div class="asp-detail-cell">
                                                                <span class="asp-detail-label">Date of Expiry</span>
                                                                <span
                                                                    class="asp-detail-value">{{ !empty($wCertTo) ? format_date($wCertTo) : '—' }}</span>
                                                            </div>
                                                        </div>
                                                        <div class="asp-verify-row">
                                                            <span class="badge badge-primary admin_verify"
                                                                data-license_number="{{ $wCertNo }}"
                                                                data-license_from_date="{{ $wCertFrom }}"
                                                                data-license_date="{{ $wCertTo }}"
                                                                data-license_issue_date="{{ $wCertIssue }}"
                                                                data-type="certificate" style="cursor: pointer;">Verify</span>
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif

                                            <!-- ----------------------------------------------- -->

                                            @php
                                                $decryptedPan = displayProofNumber($applicant->pancard ?? '');

                                                $maskedPan = strlen($decryptedPan) === 10
                                                    ? str_repeat('X', 6) . substr($decryptedPan, -4)
                                                    : ($decryptedPan !== '' ? 'Invalid PAN' : '—');

                                                $panDocument = $applicant->pan_doc ?? $applicant->pancard_doc ?? null;
                                                $panDocUrl = proof_document_url($panDocument, 'pan');
                                            @endphp

                                            <div class="asp-docs-block">
                                                <h6>Documents Uploaded</h6>
                                                <div class="row align-items-center g-2">
                                                    <div class="col-lg-6">
                                                        <span class="fw-bold" style="color: #111;">PAN</span>
                                                    </div>
                                                    <div class="col-lg-6 text-lg-end">
                                                        <span class="fw-bold"
                                                            style="color: #515365">{{ $maskedPan }}</span>
                                                        @if ($panDocUrl)
                                                            <a href="{{ $panDocUrl }}" target="_blank"
                                                                class="applicant-inline-doc-link ms-1"
                                                                title="Open PAN document">
                                                                <i class="fa fa-file-pdf-o text-danger"
                                                                    aria-hidden="true"></i>
                                                                <span>View Document</span>
                                                            </a>
                                                        @else
                                                            <span class="text-muted small ms-1">No document</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                    <div class="tab-pane fade" id="profile-tab-pane" role="tabpanel"
                                        aria-labelledby="profile-tab" tabindex="0">
                                        <?php //var_dump($workflows->first()->is_verified);die; ?>
                                        @php
                                            $workflow = $workflows?->first();

                                            $checkedList = [];

                                            if (!empty($workflow?->chklist_status)) {
                                                $checkedList = is_array($workflow->chklist_status)
                                                    ? $workflow->chklist_status
                                                    : json_decode($workflow->chklist_status, true);
                                            }
                                        @endphp


                                        <div class="row mt-2">
                                            {{-- <div class="checklist-header-row">
                                                <div class="form-check">
                                                    <input type="checkbox" id="check_all" name="check_all"
                                                        class="form-check-input" @if($isVerified) checked disabled
                                                        @endif>
                                                    <label class="form-check-label" for="check_all">Check All</label>
                                                </div>
                                                <div class="form-check">
                                                    <input type="checkbox" id="reset_all" name="reset_all"
                                                        class="form-check-input">
                                                    <label class="form-check-label" for="reset_all">Reset All</label>
                                                </div>
                                            </div> --}}
                                            <div id="specific-class" class="col-lg-12">

                                                <div id="checklist_guard_error" class="alert alert-danger d-none" role="alert"></div>
                                                <div class="table-responsive">
                                                    <table class="table table-bordered  table-striped align-middle">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>Checklist Name</th>
                                                                <th width="10%" class="text-center">Checked</th>
                                                                <th width="25%" class="text-center">Status</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>

                                                        @forelse($checklist as $item)

                                                        <tr>

                                                            <td>

                                                                <label for="checklist_{{ $item->id }}">
                                                                    {{ $item->checklist_name }}
                                                                </label>

                                                                <input
                                                                    type="hidden"
                                                                    name="check_id[{{ $item->id }}]"
                                                                    value="{{ $item->id }}">

                                                                <input
                                                                    type="hidden"
                                                                    name="cert_name"
                                                                    value="{{ $applicant->certificate_name }}">

                                                            </td>

                                                            <td class="text-center checklist_chk">

                                                                <input
                                                                    type="checkbox"
                                                                    class="form-check-input"
                                                                    id="checklist_{{ $item->id }}"
                                                                    name="checklists[{{ $item->id }}]"
                                                                    value="1"
                                                                    {{ ($checkedList_1[$item->id] ?? 0) == 1 ? 'checked' : '' }}>
                                                            </td>

                                                            <td class="text-center">

                                                                <div class="d-flex align-items-center justify-content-center gap-2">

                                                                    <span
                                                                        id="statusText_{{ $item->id }}"
                                                                        class="badge {{ (isset($verifyList[$item->id]) ? $verifyList[$item->id] : 1) ? 'bg-success' : 'bg-danger' }}">

                                                                        {{ (isset($verifyList[$item->id]) ? $verifyList[$item->id] : 1) ? 'Correct' : 'Incorrect' }}

                                                                    </span>

                                                                    <div class="form-check form-switch">

                                                                        <input
                                                                            class="form-check-input status-switch"
                                                                            type="checkbox"
                                                                            id="status_{{ $item->id }}"
                                                                            name="status[{{ $item->id }}]"
                                                                            value="1"
                                                                            {{ (isset($verifyList[$item->id]) ? $verifyList[$item->id] : 1) ? 'checked' : '' }}>

                                                                    </div>

                                                                </div>

                                                            </td>

                                                        </tr>

                                                        @empty

                                                        <tr>
                                                            <td colspan="3" class="text-center">
                                                                No Checklist Available
                                                            </td>
                                                        </tr>

                                                        @endforelse

                                                        </tbody>
                                                    </table>
                                                </div>
                                                <p class="text-danger small mb-2">Note :</p>
                                                <p class="text-muted small mb-2">All checklist items are mandatory.<span class="text-danger">(*)</span></p>                                                
                                            </div>
                                        </div>
                                    </div>

                                    <div class="tab-pane fade" id="contact-tab-pane" role="tabpanel"
                                        aria-labelledby="contact-tab" tabindex="0">
                                        <div class="row text-center fw-bold border-bottom pb-2 mb-2 mt-2 gx-0">
                                            <div class="col-lg-6 text-primary">
                                                Payment Details
                                            </div>
                                            <div class="col-lg-6 text-primary">
                                                Transaction Details
                                            </div>
                                        </div>
                                        <div class="row mt-2 gx-0">
                                            <div class="col-lg-6">
                                                <div class="row g-0">
                                                    <div class="col-lg-6">
                                                        <p><strong>Application Type</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p>{{ $applicant->appl_type == 'R' ? 'Renewal Application' : ($applicant->appl_type == 'D' ? 'Digitization Application' : ($applicant->appl_type == 'A' ? 'Alteration Application' : 'New Application')) }}
                                                        </p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p><strong>Application Fees</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p>{{ $applicant->amount }}.00</p>
                                                    </div>
                                                    @if (!empty($applicant->late_fees))
                                                        <div class="col-lg-6">
                                                            <p><strong>Late Fees({{ $applicant->late_months }}
                                                                    Months)</strong></p>
                                                        </div>
                                                        <div class="col-lg-6">
                                                            <p>Rs.{{ $applicant->late_fees }}.00</p>
                                                        </div>
                                                    @endif
                                                    <div class="col-lg-6">
                                                        <p><strong> Date of application</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p>{{ format_date($applicant->transaction_date) }}</p>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-lg-6">
                                                <div class="row g-0">
                                                    <div class="col-lg-6">
                                                        <p><strong> Payment Status</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        @php
                                                            $paymentStatusRaw = strtoupper(trim((string) ($applicant->payment_status ?? '')));
                                                            $paymentStatusLabel = match ($paymentStatusRaw) {
                                                                'B' => 'Fee exempt',
                                                                'Y', 'PAYMENT', 'PAID', 'SUCCESS' => 'Success',
                                                                'N', 'DRAFT' => 'Draft',
                                                                default => $paymentStatusRaw !== '' ? $paymentStatusRaw : 'N/A',
                                                            };
                                                            $paymentStatusBadge = in_array($paymentStatusRaw, ['B', 'Y', 'PAYMENT', 'PAID', 'SUCCESS'], true)
                                                                ? 'badge-success'
                                                                : 'badge-warning';
                                                        @endphp
                                                        <p class="badge {{ $paymentStatusBadge }}">
                                                            {{ $paymentStatusLabel }}
                                                        </p>
                                                    </div>

                                                    @if ($paymentStatusRaw !== 'B')
                                                    <div class="col-lg-6">
                                                        <p><strong> Transaction Id</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p>{{ $applicant->transaction_id }}</p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p><strong>Amount</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p>{{ $applicant->amount }}.00</p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p><strong>Payment mode:</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p>{{ $applicant->payment_mode ?? 'UPI' }}</p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p><strong> Payment Time</strong></p>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <p>{{ format_date($applicant->transaction_date) }}</p>
                                                    </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-5 col-md-12 col-sm-12 col-12 layout-spacing">
                    @php
                        $role = Auth::user()->name; // Current role name
                        $workflow = [
                            'Supervisor' => $applicant->status == 'RE' ? 'Secretary' : 'Assistant Secretary',
                            'Assistant Secretary' => 'Secretary',
                            'Secretary' => 'President',
                            'President' => null, // last step
                        ];

                    @endphp
                    @if ($applicant->form_name == 'S' && ($role == 'Secretary' || $role == 'President'))

                        <div class="statbox widget box eligibile_criteria">
                            <div class="row">
                                <div class="col-xl-12 col-md-12 col-sm-12 col-12">
                                    <div class="text-center">
                                        <h4>QC/QSC Eligiblity</h4>
                                        <div class="row align-items-center">
                                            <div class="col-md-2">
                                                <h6>QC</h6>

                                            </div>
                                            <div class="col-md-3 border_right">
                                                <div
                                                    class="switch form-switch-custom switch-inline form-switch-primary form-switch-custom inner-text-toggle">
                                                    <div class="input-checkbox">
                                                        <span class="switch-chk-label label-left">Yes</span>
                                                        <input class="switch-input" type="checkbox" id="qc_switch"
                                                            data-application-id="{{ $applicant->application_id }}"
                                                            role="switch" {{ $applicant->qc == 1 ? 'checked' : '' }}>
                                                        <span class="switch-chk-label label-right">No</span>
                                                    </div>
                                                </div>

                                            </div>


                                            <div class="col-md-3">
                                                <h6>QSC</h6>

                                            </div>
                                            <div class="col-md-3 ">
                                                <div
                                                    class="switch form-switch-custom switch-inline form-switch-primary form-switch-custom inner-text-toggle">
                                                    <div class="input-checkbox">
                                                        <span class="switch-chk-label label-left">Yes</span>
                                                        <input class="switch-input" type="checkbox" id="qsc_switch"
                                                            data-application-id="{{ $applicant->application_id }}"
                                                            role="switch" {{ $applicant->qsc == 1 ? 'checked' : '' }}>
                                                        <span class="switch-chk-label label-right">No</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    @endif

                    @if(($applicant->status ?? '') != 'A')
                        <div class="statbox widget box box-shadow">
                            <div class="row">
                                <div class="col-xl-12 col-md-12 col-sm-12 col-12">
                                    <div class="widget-header">
                                        <h4>Remarks</h4>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-lg-12 col-md-offset-2">
                                    <textarea class="form-control placement-top" id="remarks" name="remarks" rows="4"
                                        cols="50" maxlength="250"></textarea>
                                        <span id="remarks_error" class="text-danger small"></span>
                                </div>
                            </div>
                            <div class="mt-3 pt-2 remarks-actions-wrap w-100">

                                @php
                                    $role = Auth::user()->name; // Current role name
                                    $workflow = [
                                        'Supervisor' =>  'Assistant Secretary',
                                        'Assistant Secretary' => 'Secretary',
                                        'Secretary' => 'President',
                                        'President' => null, // last step
                                    ];
                                    $isWaitingOnApplicant = strtoupper(trim((string) ($applicant->app_status ?? $applicant->status ?? $applicant->application_status ?? ''))) === 'QU';

                                @endphp

                                @if ($isWaitingOnApplicant)
                                    <div class="alert alert-warning mb-0">
                                        This application was returned to the applicant. Forward is not available until the applicant resubmits.
                                    </div>
                                @elseif ($role == 'Supervisor')
                                    <div class="row justify-content-center">
                                        <div class="col-12">
                                            <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">
                                                {{-- Forward to Assistant Secretary --}}
                                                {{-- $isVerified == 'Yes'? '' : 'disabled' --}}
                                                <button class="btn btn-success" id="forwardbtn">
                                                    Forward to {{ $workflow[$role] }}
                                                </button>
                                              
                                            </div>
                                        </div>
                                    </div>

                                @elseif ($role == 'Assistant Secretary')
                                    <div class="row justify-content-center">
                                        <div class="col-12">
                                            <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">
                                                {{-- Forward to Secretary --}}
                                                <button class="btn btn-success" id="forwardbtn" data-bs-toggle="modal"
                                                    data-bs-target="#declarationModal">
                                                    Forward to {{ $workflow[$role] }}
                                                </button>
                                                {{-- <button class="btn btn-warning">On Hold</button> --}}
                                            </div>
                                        </div>
                                    </div>

                                @elseif ($role == 'Secretary')
                                    <div class="row justify-content-center">
                                        <div class="col-12 col-xl-10">
                                            {{-- Row 1: Forward / Approve + Reject --}}
                                            <div class="d-flex flex-wrap justify-content-center align-items-center gap-2 mb-2">
                                                @if ($applicant->form_name !== 'S')
                                                    <button class="btn btn-success" id="confirmApprovalBtn">
                                                        Approve
                                                    </button>
                                                @else
                                                    <button class="btn btn-success" id="confirmForwardPres">
                                                        Forward to {{ $workflow[$role] }}
                                                    </button>
                                                @endif
                                                <button class="btn btn-danger reject_application" data-bs-toggle="modal"
                                                    data-bs-target="#rejectionModal">Reject</button>
                                            </div>
                                            {{-- Row 2: Return actions (single line) --}}
                                            @if(!in_array($applicant->appl_type, ['D', 'A']))
                                            <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">

                                                <button type="button" id="confirmReturnToApplicantBtn" class="btn btn-info"
                                                    data-bs-toggle="modal" data-bs-target="#returnToApplicantModal">
                                                    Return to Applicant
                                                </button>
                                            </div>
                                            @endif
                                        </div>
                                    </div>

                                @elseif ($role == 'President')
                                    <div class="row justify-content-center">
                                        <div class="col-12 col-xl-10">
                                            {{-- Row 1: Approve + Reject --}}
                                            <div class="d-flex flex-wrap justify-content-center align-items-center gap-2 mb-2">
                                                <button class="btn btn-success" id="confirmApprovalBtn">
                                                    Approve
                                                </button>

                                               <button id="confirmReturnBtn" class="btn btn-warning">
                                                    Return to Secretary
                                                </button>
                                                {{-- <button class="btn btn-danger" data-bs-toggle="modal"
                                                    data-bs-target="#rejectionModal">Reject</button> --}}
                                            </div>
                                            {{-- Row 2: Return actions (single line) --}}
                                            <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">
                                                {{-- <button id="confirmReturnBtn" class="btn btn-warning">
                                                    Return to Supervisor
                                                </button> --}}
                                                {{-- <button type="button" id="confirmReturnToApplicantBtn" class="btn btn-info"
                                                    data-bs-toggle="modal" data-bs-target="#returnToApplicantModal">
                                                    Return to Applicant
                                                </button> --}}
                                            </div>
                                        </div>
                                    </div>
                                @endif

                            </div>
                        </div>
                        @include('admin.include.workflow_timeline')
                    @endif
                    <!-- ----------------------------- -->
                </div>
            </div>
        </div>
        <!-- Confirmation Modal -->
        <!-- Alert message for user -->
        <div id="alertMessage" class="alert alert-danger" style="display: none;">
            ⚠️ Please make sure all checkboxes are checked before confirming!
        </div>
        <!-- Modal -->

        <div class="modal fade" id="approvalModal" tabindex="-1" aria-labelledby="approvalModalLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="approvalModalLabel">Approval Declaration</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="confirmApproval">
                            <label class="form-check-label" for="confirmApproval">
                                I confirm that this application has been reviewed and approved.
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-success" id="approvalModalConfirmBtn" disabled>Approve
                            Application</button>
                    </div>
                </div>
            </div>
        </div>


        <!-- Success Modal -->
        <div class="modal fade" id="successModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Success</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="returnMessage"></p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="finalsuccessModal" tabindex="-1" aria-labelledby="finalsuccessModalLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title" id="finalsuccessModalLabel">Success</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center">
                        <p id="message"></p>
                        <p><strong>License Number:</strong> <span id="licenseNumber"></span></p>
                        <a class="badge badge-primary"
                            href="{{ route('admin.generate.pdf', ['application_id' => $applicant->application_id]) }}"
                            style="color: #fff;" target="_blank">
                            <i class="fa fa-eye"></i> View
                        </a>
                        {{-- <p><strong>License Expiry:</strong> <span id="licenseExpiry"></span></p> --}}
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3">
            <div id="queryToast" class="toast align-items-center text-white bg-danger border-0" role="alert"
                aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body">
                        You have raised a query, so you must select at least one query type.
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                        aria-label="Close"></button>
                </div>
            </div>
        </div>


        <!-- Application History Modal -->
        @if (isset($applicationHistory) && $applicationHistory->count() > 1)
            @php
                $ahTypes = ['N' => 'New', 'R' => 'Renewal', 'D' => 'Digitization', 'A' => 'Alteration'];
                $ahKnown = array_keys($ahTypes);
                $ahByForm = $applicationHistory->groupBy(fn ($r) => strtoupper(trim((string) $r->form_name)));
                $ahPanes = collect(['ALL' => $applicationHistory])->merge($ahByForm->sortKeys());
                $ahStats = [
                    '' => ['Total', $applicationHistory->count(), '#3b5bdb'],
                    'approved' => ['Approved', $applicationHistory->where('status_group', 'approved')->count(), '#1a7f45'],
                    'process' => ['In process', $applicationHistory->where('status_group', 'process')->count(), '#e0a100'],
                    'rejected' => ['Rejected', $applicationHistory->where('status_group', 'rejected')->count(), '#d33a3a'],
                ];
            @endphp
            <div class="modal fade" id="applicationHistoryModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <span class="ah-avatar">{{ strtoupper(mb_substr(trim((string) $applicant->applicant_name), 0, 1)) }}</span>
                            <div class="me-auto">
                                <h5 class="ah-title">Application History</h5>
                                <div class="ah-sub">{{ $applicant->applicant_name }} &middot; {{ $applicant->mobile_no }}</div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @php
                                $ahToday = now()->toDateString();
                                // Same routes the completed-applications page uses for each form's PDF.
                                $ahPdfUrl = function ($r) {
                                    return match (strtoupper(trim((string) $r->form_name))) {
                                        'A' => route('admin.licencepdf_cl.stored', ['application_id' => $r->application_id]),
                                        'P' => route('admin.formp.licence.en', ['application_id' => $r->application_id]),
                                        default => route('admin.licence.stored', ['application_id' => $r->application_id]),
                                    };
                                };
                                $ahValidity = function ($r) use ($ahToday) {
                                    if (empty($r->cert_valid_to)) {
                                        return null;
                                    }
                                    $expired = substr((string) $r->cert_valid_to, 0, 10) < $ahToday;

                                    return [$expired, format_date($r->cert_valid_to)];
                                };
                            @endphp
                            @php
                                $ahCur = $applicationHistory->firstWhere('is_current', true);
                                // Step 1: certificate of the opened application; a renewal / alteration without its own
                                // certificate yet uses the certificate of the application it renews or alters.
                                $ahOwnCert = $ahCur && !empty($ahCur->cert_no);
                                $ahBasis = !$ahOwnCert && $ahCur && !empty($ahCur->basis_cert_no);
                                $ahHasCert = $ahOwnCert || $ahBasis;
                                $ahCertNo = $ahOwnCert ? $ahCur->cert_no : ($ahBasis ? $ahCur->basis_cert_no : null);
                                // Step 2: only then, is that certificate mapped to a contractor licence?
                                $ahMap = $ahHasCert ? ($ahCur->contractor ?? null) : null;
                                $ahMv = $ahMap ? $ahValidity((object) ['cert_valid_to' => $ahMap->valid_to]) : null;
                            @endphp
                            <div class="ah-licence">
                                <div>
                                    <div class="k">Mapped contractor licence</div>
                                    @if ($ahMap)
                                        <div class="v">
                                            <a href="{{ route('admin.licencepdf_cl.stored', ['application_id' => $ahMap->forma_application_id]) }}"
                                                class="ah-pdf" target="certpdf" title="Open licence PDF in a new window"
                                                onclick="window.open(this.href, 'certpdf', 'width=1000,height=800,resizable=yes,scrollbars=yes'); return false;">{{ $ahMap->license_number }} &#128196;</a>
                                        </div>
                                        <div class="ah-sub">{{ $ahMap->contractor_name }} &middot; certificate {{ $ahCertNo }}</div>
                                        @if (!empty($ahMap->staff_deactivated))
                                            <div class="ah-sub"><span class="ah-pill danger">Deactivated</span> removed from this contractor's staff list</div>
                                        @endif
                                        @if ($ahBasis)
                                            <div class="ah-sub">Based on the {{ strtoupper(trim((string) $ahCur->appl_type)) === 'A' ? 'altered' : 'renewed' }} application {{ $ahCur->basis_application_id }}</div>
                                        @endif
                                    @elseif ($ahHasCert)
                                        <div class="v text-muted">Not mapped to any contractor</div>
                                        <div class="ah-sub">Certificate {{ $ahCertNo }}@if ($ahBasis) (of {{ $ahCur->basis_application_id }})@endif is not on an approved contractor staff list</div>
                                    @else
                                        <div class="v text-muted">No issued certificate yet</div>
                                        <div class="ah-sub">Mapping is available once the certificate is issued</div>
                                    @endif
                                </div>
                                @if ($ahMap)
                                    <div>
                                        <div class="k">Valid</div>
                                        <div class="v" style="font-size:.9rem">
                                            {{ !empty($ahMap->valid_from) ? format_date($ahMap->valid_from) : '—' }}
                                            &rarr; {{ $ahMv ? $ahMv[1] : '—' }}
                                        </div>
                                    </div>
                                    <div>
                                        @if (!empty($ahMap->staff_deactivated))
                                            <span class="ah-pill secondary">Staff deactivated</span>
                                        @elseif ($ahMv)
                                            <span class="ah-pill {{ $ahMv[0] ? 'danger' : 'success' }}">{{ $ahMv[0] ? 'Expired' : 'Active' }}</span>
                                        @endif
                                    </div>
                                    <div class="ms-auto">
                                        <span class="ah-sub">Via Form A:
                                            <a href="{{ route('admin.applicants_detail_forma', $ahMap->forma_application_id) }}" target="_blank">{{ $ahMap->forma_application_id }}</a></span>
                                    </div>
                                @endif
                            </div>
                            <div class="ah-stats">
                                @foreach ($ahStats as $key => [$label, $count, $color])
                                    <button type="button" class="ah-stat {{ $key === '' ? 'active' : '' }}"
                                        data-filter="{{ $key }}">
                                        <div class="n">{{ $count }}</div>
                                        <div class="l"><span class="ah-dot" style="background: {{ $color }}"></span>{{ $label }}</div>
                                    </button>
                                @endforeach
                            </div>
                            <div class="ah-toolbar">
                                <div class="ah-search">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
                                    <input type="text" id="ahSearch" class="form-control" placeholder="Search application id">
                                </div>
                                <select id="ahStatus" class="form-select">
                                    <option value="">All statuses</option>
                                    <option value="approved">Approved</option>
                                    <option value="process">In process</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>
                            <div class="ah-step">1 &middot; Select form</div>
                            <div class="ah-tabs" role="tablist">
                                @foreach ($ahPanes as $code => $rows)
                                    <button class="ah-tab {{ $loop->first ? 'active' : '' }}" type="button"
                                        data-form="{{ $code }}" data-pane="ah-pane-{{ $loop->index }}">
                                        {{ $code === 'ALL' ? 'All forms' : 'Form ' . $code }}<em>{{ $rows->count() }}</em>
                                    </button>
                                @endforeach
                            </div>
                            <div class="ah-step">2 &middot; Select type <span class="ah-hint" id="ahTypeHint">choose a form first</span></div>
                            @foreach ($ahPanes as $code => $rows)
                                @php
                                    $typeCounts = [];
                                    foreach (array_keys($ahTypes) as $tc) {
                                        $typeCounts[$tc] = $rows->filter(fn ($r) => strtoupper(trim((string) $r->appl_type)) === $tc)->count();
                                    }
                                    $typeCounts['O'] = $rows->count() - array_sum($typeCounts);
                                    $firstPane = $loop->first;
                                @endphp
                                <div class="ah-types" data-form="{{ $code }}" @if (!$firstPane) style="display:none" @endif>
                                    <button type="button" class="ah-type active" data-type="" @if ($firstPane) disabled @endif>All types<b>{{ $rows->count() }}</b></button>
                                    @foreach ($ahTypes + ['O' => 'Other'] as $tc => $tl)
                                        @continue($tc === 'O' && $typeCounts['O'] === 0)
                                        @continue(!$firstPane && $typeCounts[$tc] === 0)
                                        <button type="button" class="ah-type" data-type="{{ $tc }}" @if ($firstPane) disabled @endif>{{ $tl }}<b>{{ $typeCounts[$tc] }}</b></button>
                                    @endforeach
                                </div>
                            @endforeach
                            @foreach ($ahPanes as $code => $rows)
                                <div class="ah-pane" id="ah-pane-{{ $loop->index }}" @if (!$loop->first) style="display:none" @endif>
                                    @foreach (['N', 'R', 'D', 'A', 'O'] as $t)
                                        @php
                                            $grp = $rows->filter(fn ($r) => $t === 'O'
                                                ? !in_array(strtoupper(trim((string) $r->appl_type)), $ahKnown, true)
                                                : strtoupper(trim((string) $r->appl_type)) === $t);
                                        @endphp
                                        @continue($grp->isEmpty())
                                        <div class="ah-section">
                                            <div class="ah-group">{{ $ahTypes[$t] ?? 'Other' }} &middot; {{ $grp->count() }}</div>
                                            @foreach ($grp as $h)
                                                <div class="ah-row {{ $h->is_current ? 'ah-current' : '' }}"
                                                    data-id="{{ strtolower($h->application_id) }}"
                                                    data-status="{{ $h->status_group }}"
                                                    data-type="{{ $t }}">
                                                    <div>
                                                        @if ($h->is_current)
                                                            {{ $h->application_id }}
                                                            <span class="ah-pill warning ms-1">Viewing</span>
                                                        @else
                                                            <a href="{{ route($h->detail_route, $h->application_id) }}"
                                                                target="_blank">{{ $h->application_id }}</a>
                                                        @endif
                                                        @if (strtoupper(trim((string) $h->appl_type)) === 'A' && !empty($h->old_application))
                                                            <span class="ah-cert">Alteration of
                                                                {{ strtoupper(trim((string) $h->form_name)) === 'A' ? 'licence' : 'certificate' }}:
                                                                <a href="{{ route($h->detail_route, $h->old_application) }}" target="_blank" class="ah-pdf"
                                                                    title="Original application {{ $h->old_application }}">{{ $h->old_cert_no ?: $h->old_application }}</a></span>
                                                        @endif
                                                        @if (!empty($h->cert_no))
                                                            @php $cv = $ahValidity($h); @endphp
                                                            <span class="ah-cert">
                                                                {{ strtoupper(trim((string) $h->form_name)) === 'A' ? 'Licence' : 'Certificate' }}
                                                                <a href="{{ $ahPdfUrl($h) }}" class="ah-pdf" target="certpdf"
                                                                    title="Open PDF in a new window"
                                                                    onclick="window.open(this.href, 'certpdf', 'width=1000,height=800,resizable=yes,scrollbars=yes'); return false;">{{ $h->cert_no }} &#128196;</a>@if ($cv) &middot; {{ $cv[0] ? 'expired' : 'valid till' }} {{ $cv[1] }}@endif
                                                            </span>
                                                            @if (!empty($h->contractor))
                                                                <span class="ah-cert">Contractor licence {{ $h->contractor->license_number }} &middot; {{ $h->contractor->contractor_name }}</span>
                                                            @endif
                                                        @endif
                                                    </div>
                                                    <div class="ah-form">Form {{ $h->form_name }}</div>
                                                    <div><span class="ah-pill {{ $h->status_class }}">{{ $h->status_label }}</span></div>
                                                    <div>
                                                        @if (in_array(strtolower((string) $h->payment_status), ['y', 'b', 'success'], true))
                                                            <span class="ah-pill success">Paid</span>
                                                        @else
                                                            <span class="ah-pill secondary">Pending</span>
                                                        @endif
                                                    </div>
                                                    <div class="ah-date">{{ !empty($h->submitted_date) ? format_date($h->submitted_date) : '—' }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endforeach
                                    <div class="ah-empty">No matching applications</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <script>
                (function() {
                    var modal = document.getElementById('applicationHistoryModal');
                    if (!modal) return;
                    var q = document.getElementById('ahSearch'),
                        st = document.getElementById('ahStatus'),
                        type = '';

                    function apply() {
                        var term = q.value.trim().toLowerCase(),
                            status = st.value;
                        modal.querySelectorAll('.ah-type').forEach(function(b) {
                            b.classList.toggle('active', b.dataset.type === type);
                        });
                        modal.querySelectorAll('.ah-stat').forEach(function(b) {
                            b.classList.toggle('active', b.dataset.filter === status);
                        });
                        modal.querySelectorAll('.ah-pane').forEach(function(pane) {
                            var any = false;
                            pane.querySelectorAll('.ah-section').forEach(function(sec) {
                                var vis = 0;
                                sec.querySelectorAll('.ah-row').forEach(function(r) {
                                    var ok = (!term || r.dataset.id.indexOf(term) !== -1) &&
                                        (!status || r.dataset.status === status) &&
                                        (!type || r.dataset.type === type);
                                    r.style.display = ok ? '' : 'none';
                                    if (ok) vis++;
                                });
                                sec.style.display = vis ? '' : 'none';
                                if (vis) any = true;
                            });
                            pane.querySelector('.ah-empty').style.display = any ? 'none' : 'block';
                        });
                    }
                    q.addEventListener('input', apply);
                    st.addEventListener('change', apply);
                    modal.querySelectorAll('.ah-stat').forEach(function(b) {
                        b.addEventListener('click', function() {
                            st.value = b.dataset.filter;
                            apply();
                        });
                    });
                    modal.querySelectorAll('.ah-type').forEach(function(b) {
                        b.addEventListener('click', function() {
                            if (b.disabled) return;
                            type = b.dataset.type;
                            apply();
                        });
                    });
                    modal.querySelectorAll('.ah-tab').forEach(function(t) {
                        t.addEventListener('click', function() {
                            modal.querySelectorAll('.ah-tab').forEach(function(x) { x.classList.remove('active'); });
                            modal.querySelectorAll('.ah-pane').forEach(function(x) { x.style.display = 'none'; });
                            modal.querySelectorAll('.ah-types').forEach(function(x) {
                                x.style.display = x.dataset.form === t.dataset.form ? '' : 'none';
                            });
                            t.classList.add('active');
                            document.getElementById(t.dataset.pane).style.display = '';
                            type = ''; // changing the form clears the selected type
                            document.getElementById('ahTypeHint').style.display = t.dataset.form === 'ALL' ? '' : 'none';
                            apply();
                        });
                    });
                })();
            </script>
        @endif

        <!-- Return to Applicant Modal -->
        <div class="modal fade" id="returnToApplicantModal" tabindex="-1" aria-labelledby="returnToApplicantModalLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="returnToApplicantModalLabel">Return to Applicant</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="fw-bold mb-3">What document(s) are missing? (Select all that apply)</p>
                        <div class="form-group">
                            <div class="form-check mb-2">
                                <input class="form-check-input return-to-applicant-query" type="checkbox"
                                    name="return_applicant_query[]" id="query_personal" value="Personal Details">
                                <label class="form-check-label" for="query_personal">Personal Details</label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input return-to-applicant-query" type="checkbox"
                                    name="return_applicant_query[]" id="query_edu_doc"
                                    value="Education document is missing">
                                <label class="form-check-label" for="query_edu_doc">Education document is
                                    missing</label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input return-to-applicant-query" type="checkbox"
                                    name="return_applicant_query[]" id="query_work_exp" value="Work Experience">
                                <label class="form-check-label" for="query_work_exp">Work Experience</label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input return-to-applicant-query" type="checkbox"
                                    name="return_applicant_query[]" id="query_photo" value="Photo is missing">
                                <label class="form-check-label" for="query_photo">Photo is missing</label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input return-to-applicant-query" type="checkbox"
                                    name="return_applicant_query[]" id="query_signature" value="Signature is missing">
                                <label class="form-check-label" for="query_signature">Signature is missing</label>
                            </div>
                        </div>
                        <div class="form-group mt-3">
                            <label for="returnToApplicantRemarks" class="form-label">Remarks (optional)</label>
                            <textarea class="form-control" id="returnToApplicantRemarks" name="returnToApplicantRemarks"
                                rows="3" maxlength="250" placeholder="Add any additional remarks..."></textarea>
                        </div>
                        <p id="returnToApplicantQueryError" class="text-danger small mt-1" style="display: none;">Please
                            select at least one option.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-info" id="confirmReturnToApplicantModalBtn">Return to
                            Applicant</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="forwardmodal" tabindex="-1" aria-labelledby="declarationModalLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="declarationModalLabel">Declaration</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="confirmPresident">
                            <label class="form-check-label" for="confirmApproval">
                                I confirm that have been verified by me as a secretary.
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-success" id="forwardModalConfirmBtn" disabled>Forward to
                            President</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="successModalForward" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Success</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>


        <!-- Confirmation Modal -->
        <div class="modal fade" id="returnConfirmModal" tabindex="-1" aria-labelledby="returnConfirmModalLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header text-dark">
                        <h5 class="modal-title" id="returnConfirmModalLabel">Are you sure?</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        You want to return this!
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" id="returnModalConfirmBtn" class="btn btn-primary">Yes</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirmation Modal -->
        <div class="modal fade" id="rejectionModal" tabindex="-1" role="dialog" aria-labelledby="rejectionModalLabel"
            aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="rejectionModalLabel">Are sure want to Reject..!</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close">
                            <svg> ... </svg>
                        </button>
                    </div>
                    <form id="reject_application">
                        <div class="modal-body">
                            <!-- Radio 1 + Dropdown -->
                            <div class="form-check form-check-primary">
                                <input class="form-check-input reason-option" type="radio" name="radio-reason"
                                    id="radio-select" value="select" checked>
                                <label class="form-check-label" for="radio-select">
                                    Reason
                                </label>

                                <!-- Dropdown -->
                                <select class="form-select mt-2 reason-select" name="rejection_reason">
                                    <option value="">-- Select Reason --</option>
                                    <option value="Incomplete application">Incomplete application</option>
                                    <option value="Invalid information">Invalid information</option>
                                    <option value="Eligibility criteria not met">Eligibility criteria not met</option>
                                    <option value="Supporting documents not clear">Supporting documents not clear
                                    </option>
                                    <option value="Duplicate application">Duplicate application</option>
                                    <option value="Submission deadline missed">Submission deadline missed</option>
                                    <option value="Policy violation">Policy violation</option>
                                    <option value="Fraudulent / Misleading information">Fraudulent / Misleading
                                        information</option>
                                </select>
                                <div class="invalid-feedback reason-select-error"></div>
                            </div>

                            <!-- Radio 2 + Textarea -->
                            <div class="form-check form-check-primary mt-3">
                                <input class="form-check-input reason-option" type="radio" name="radio-reason"
                                    id="radio-other" value="other">
                                <label class="form-check-label" for="radio-other">
                                    Other reason
                                </label>
                            </div>
                            <div class="form-group mb-4 reason-textarea" style="display:none;">
                                <textarea class="form-control other_reason" name="other_reason" rows="3"
                                    placeholder="Enter other reason"></textarea>
                                <div class="invalid-feedback reason-textarea-error"></div>
                            </div>
                            <input type="hidden" name="action_by" id="action_by" value="{{ $staff->name }}">
                            <input type="hidden" name="login_id" id="login_id" value="{{ $staff->id }}">
                            <input type="hidden" name="application_id" id="application_id"
                                value="{{ $applicant->application_id }}">
                            <input type="hidden" name="appl_status" id="appl_status" value="RJ">
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn btn-light-dark" data-bs-dismiss="modal"><i
                                    class="flaticon-cancel-12"></i> Cancel</button>
                            <button type="submit" class="btn btn-danger">Reject</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @include('admin.include.footer')

        <script>
            // Form W / WH only: every checklist item must be ticked before forwarding/approving.
            var CHECKLIST_GUARD_FORM = @json(strtoupper((string) ($applicant->form_name ?? '')));
            var CHECKLIST_GUARD_MSG = "Please verify and tick all mandatory checklist items before forwarding.";

            function showChecklistGuardError(message) {
                var $box = $("#checklist_guard_error");
                $box.text(message || CHECKLIST_GUARD_MSG).removeClass("d-none").show();
                $("#profile-tab").trigger("click");
                if ($box.length) {
                    $("html, body").animate({ scrollTop: Math.max($box.offset().top - 120, 0) }, 200);
                }
                Swal.fire({ icon: "error", title: "Checklist incomplete", text: message || CHECKLIST_GUARD_MSG });
            }

            function checklistGuardPasses() {
                $("#checklist_guard_error").addClass("d-none");
                $("#specific-class tr.checklist-unticked").removeClass("checklist-unticked table-danger");
                var $unticked = $("#specific-class input[name^='checklists']").not(":checked");
                if ($unticked.length === 0) {
                    return true;
                }
                $unticked.closest("tr").addClass("checklist-unticked table-danger");
                $("#profile-tab").trigger("click");
                var $first = $unticked.first();
                $("html, body").animate({ scrollTop: Math.max($first.offset().top - 160, 0) }, 200);
                $first.focus();
                showChecklistGuardError(CHECKLIST_GUARD_MSG);
                return false;
            }

            function checklistGuardServerError(xhr) {
                if ((CHECKLIST_GUARD_FORM === "W" || CHECKLIST_GUARD_FORM === "WH")
                    && xhr && xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.message) {
                    showChecklistGuardError(xhr.responseJSON.message);
                    return true;
                }
                return false;
            }

            $(document).on("change", "#specific-class input[name^='checklists']", function () {
                if ($(this).is(":checked")) {
                    $(this).closest("tr").removeClass("checklist-unticked table-danger");
                }
            });


            $('#remarks').maxlength({
                placement: "top"
            });

            $(document).ready(function () {

                // var checkAllBox = $('#check_all');
                // var resetAllBox = $('#reset_all');
                var forwardbtn = $("#forwardbtn");
                var confirmForward = $("#confirmForward");
                var confirmVerification = $('#confirmVerification');
                // var individualCheckboxes = $('.form-check-input:not(#check_all):not(#reset_all)');
                var checklistStatus = [];

                $("#specific-class input[name='checklists[]']:checked").each(function () {
                    checklistStatus.push($(this).val());
                });




                //forwardbtn
                // Role button (#confirmApprovalBtn) and the declaration modal button (#approvalModalConfirmBtn)
                // used to share one id, so jQuery only bound the first one. Both now run the same handler;
                // the modal checkbox only enables/disables the modal button.
                var approveButton = $('#confirmApprovalBtn, #approvalModalConfirmBtn');
                var confirmApproval = $('#confirmApproval');
                confirmApproval.change(function () {
                    $('#approvalModalConfirmBtn').prop('disabled', !this.checked);
                });


                var checkPresident = $('#confirmPresident');

                confirmForwardPres = $("#confirmForwardPres, #forwardModalConfirmBtn");

                checkPresident.change(function () {
                    $('#forwardModalConfirmBtn').prop('disabled', !this.checked);
                });


                // If any individual checkbox is manually unchecked, uncheck "Check All"



                approveButton.click(function () {
                    var checklistStatus = [];

                    $("#specific-class input[name='checklists[]']:checked").each(function () {
                        checklistStatus.push($(this).val());
                    });
                    var applicationId = @json($applicant->application_id);
                    var processedBy = @json(Auth::user()->name);
                    var remarks = $("#remarks").val().trim();

                    $("#remarks_error").text("");

                    if (remarks === "") {
                        $("#remarks_error").text("Remarks is required.");
                        $("#remarks").focus();
                        return;
                    }
                    if (!checklistGuardPasses()) {
                        return;
                    }
                    var qc = $("#qc_switch").is(":checked") ? 1 : 0;
                    var qsc = $("#qsc_switch").is(":checked") ? 1 : 0;


                      // ===============================
                        // Checklist Data
                        // ===============================
                        let checklists = {};
                        let status = {};
                        let check_id = {};

                        $("#specific-class tbody tr").each(function () {

                            let checkbox = $(this).find("input[name^='checklists']");
                            let switchBtn = $(this).find("input[name^='status']");
                            let checkid = $(this).find("input[name^='check_id']");

                            // Rows without a checklist input (e.g. "no checklist" placeholder) are skipped.
                            let idMatch = String(checkbox.attr("name") || "").match(/\d+/);
                            if (!idMatch) {
                                return;
                            }
                            let id = idMatch[0];
                            checklists[id] = checkbox.is(":checked") ? 1 : 0;
                            status[id] = switchBtn.is(":checked") ? 1 : 0;
                            check_id[id] = checkid.val();

                        });


                    Swal.fire({
                        title: "Declaration",
                        // html: `
                        //     <div class="form-check text-start">
                        //         <label class="form-check-label" for="confirmVerification">
                        //             I confirm that this application has been reviewed and approved.
                        //         </label>
                        //     </div>
                        // `,
                        text: 'Confirm to this application has been reviewed and approved.',
                        showCancelButton: true,
                        confirmButtonText: "Approved",
                        cancelButtonText: "Cancel",
                        focusConfirm: false,
                    }).then((result) => {
                        if (!result.isConfirmed) {
                            return;
                        }

                        function escHtml(v) {
                            return $('<div>').text(v == null ? '' : String(v)).html();
                        }

                        // Alteration that changes the till-date electrical-contractor experience: the server asks for
                        // a declaration before it removes the holder from the contractor and approves.
                        function askUnmapDeclaration(d) {
                            // One reason line only: shown when the currently-working (till-date) flag was changed.
                            const flagChanged = (d.changes || []).some(function (c) {
                                return /: work_to_till_date changed$/.test(c);
                            });
                            const reasons = flagChanged ? ['Currently-working flag changed'] : [];

                            Swal.fire({
                                customClass: {
                                    popup: 'unmap-popup',
                                    confirmButton: 'um-btn um-btn-ok',
                                    cancelButton: 'um-btn um-btn-cancel'
                                },
                                buttonsStyling: false,
                                showCancelButton: true,
                                confirmButtonText: 'Declare & approve',
                                cancelButtonText: 'Cancel',
                                reverseButtons: true,
                                allowOutsideClick: false,
                                html: `
                                    <div class="um-head">
                                        <span class="um-icon">
                                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M2 21v-1a6 6 0 0 1 6-6h2"/><path d="M16 17h6"/></svg>
                                        </span>
                                        <div>
                                            <h3 class="um-title">Remove staff from contractor?</h3>
                                            <p class="um-sub">This staff is currently being removed from this contractor licence.</p>
                                        </div>
                                    </div>
                                    <div class="um-body">
                                        <div class="um-licence">
                                            <div>
                                                <div class="um-k">Contractor licence</div>
                                                <div class="um-lic">${escHtml(d.license_number)}</div>
                                            </div>
                                            <div class="um-contractor">${escHtml(d.contractor_name || '')}</div>
                                        </div>
                                        <div class="um-grid">
                                            <div><div class="um-k">Staff</div><div class="um-v">${escHtml(d.staff_name || '\u2014')}</div></div>
                                            <div><div class="um-k">Certificate</div><div class="um-v">${escHtml(d.certificate_no)}</div></div>
                                        </div>
                                        ${reasons.length ? `<ul class="um-why">${reasons.map(function (r) { return '<li>' + r + '</li>'; }).join('')}</ul>` : ''}
                                        <label class="um-declare" id="umDeclare">
                                            <input type="checkbox" id="umDeclareCheck">
                                            <span>I declare that this certificate holder is no longer working with this contractor, and I approve this removal.</span>
                                        </label>
                                    </div>`,
                                didOpen: function () {
                                    const box = document.getElementById('umDeclareCheck');
                                    const label = document.getElementById('umDeclare');
                                    const ok = Swal.getConfirmButton();
                                    ok.disabled = true;
                                    box.addEventListener('change', function () {
                                        ok.disabled = !box.checked;
                                        label.classList.toggle('is-checked', box.checked);
                                    });
                                }
                            }).then(function (res) {
                                if (res.isConfirmed) {
                                    submitApproval(true);
                                }
                            });
                        }

                        function submitApproval(unmapDeclared) {
                            $.ajax({
                                url: '{{ route('admin.approveApplication') }}',
                                type: 'POST',
                                headers: {
                                    "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
                                },
                                data: {
                                    application_id: applicationId,
                                    processed_by: processedBy,
                                    remarks: remarks || "No remarks provided",
                                    qc: qc,
                                    qsc: qsc,
                                    checklists: checklists,
                                    status: status,
                                    check_id: check_id,
                                    unmap_declaration: unmapDeclared ? 1 : 0
                                },
                                success: function (response) {
                                    if (response.status == "success") {
                                        Swal.fire({
                                            icon: "success",
                                            title: "Success",
                                            html: `
                                        <p>${response.message}</p>
                                        <p><b>License Number:</b> ${response.license_number}</p>
                                    `,
                                            confirmButtonText: "OK",
                                            allowOutsideClick: false
                                        }).then(() => {
                                            window.location.href = "{{ url('admin/dashboard') }}";
                                        });
                                    }
                                },
                                error: function (xhr) {
                                    if (xhr.status === 409 && xhr.responseJSON && xhr.responseJSON.status === 'unmap_required') {
                                        askUnmapDeclaration(xhr.responseJSON);
                                        return;
                                    }
                                    if (checklistGuardServerError(xhr)) {
                                        return;
                                    }
                                    let errorMessage = xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)
                                        ? (xhr.responseJSON.error || xhr.responseJSON.message)
                                        : "An unexpected error occurred.";
                                    Swal.fire({
                                        icon: "error",
                                        title: "Approval failed",
                                        text: errorMessage,
                                        confirmButtonText: "OK",
                                        allowOutsideClick: false
                                    });
                                }
                            });
                        }

                        submitApproval();
                    });

                });


                confirmForwardPres.click(function () {
                    var applicationId = @json($applicant->application_id);
                    var role_id = @json(Auth::user()->roles_id);
                    var forwardedTo = @json($nextForwardUser->roles_id);
                    var processedBy = @json(Auth::user()->name);
                    var role = @json($nextForwardUser->name);
                    var remarks = $("#remarks").val().trim();

                     $("#remarks_error").text("");

                        if (remarks === "") {
                            $("#remarks_error").text("Remarks is required");
                            $("#remarks").focus();
                            return;
                        }

                    if (!checklistGuardPasses()) {
                        return;
                    }

                    var queryswitch = $("#Queryswitch").prop("checked");
                    var checkboxStatus = "Yes";

                    var qc = $("#qc_switch").is(":checked") ? 1 : 0;
                    var qsc = $("#qsc_switch").is(":checked") ? 1 : 0;

                    var queryType = null;
                    var query_status = "No";


                    if (queryswitch) {
                        queryType = $("#queryType").val() || null;
                        query_status = 'Yes';
                    }

                      // ===============================
                        // Checklist Data
                        // ===============================
                        let checklists = {};
                        let status = {};
                        let check_id = {};

                        $("#specific-class tbody tr").each(function () {

                            let checkbox = $(this).find("input[name^='checklists']");
                            let switchBtn = $(this).find("input[name^='status']");
                            let checkid = $(this).find("input[name^='check_id']");

                            // Rows without a checklist input (e.g. "no checklist" placeholder) are skipped.
                            let idMatch = String(checkbox.attr("name") || "").match(/\d+/);
                            if (!idMatch) {
                                return;
                            }
                            let id = idMatch[0];
                            checklists[id] = checkbox.is(":checked") ? 1 : 0;
                            status[id] = switchBtn.is(":checked") ? 1 : 0;
                            check_id[id] = checkid.val();

                        });

                        console.log(checklists);
                        console.log(status);

                    Swal.fire({
                        title: "Declaration",
                        // html: `
                        //     <div class="form-check text-start">
                        //         <label class="form-check-label" for="confirmVerification">
                        //             I confirm that have been verified by me as a secretary.
                        //         </label>
                        //     </div>
                        // `,
                        text: 'Confirm that have been verified.',
                        showCancelButton: true,
                        confirmButtonText: "Forward to President",
                        cancelButtonText: "Cancel",
                        focusConfirm: false,
                    }).then((result) => {
                        if (result.isConfirmed) {

                            $.ajax({
                                url: '{{ route('admin.forwardApplication', ["role" => "__ROLE__"]) }}'.replace('__ROLE__', role),
                                type: 'POST',
                                headers: {
                                    "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
                                },
                                data: {
                                    application_id: applicationId,
                                    processed_by: processedBy,
                                    forwarded_to: forwardedTo,
                                    role_id: role_id,
                                    remarks: remarks || "No remarks provided",
                                    checkboxes: checkboxStatus, // Only "Yes" or "No"
                                    queryswitch: query_status, // Only "Yes" or "No"
                                    "queryType[]": queryType,
                                    qc: qc,
                                    qsc: qsc,
                                    checklists: checklists,
                                    status: status,
                                    check_id: check_id
                                },
                                success: function (response) {

                                    if (response.status == "success") {
                                        Swal.fire({
                                            icon: "success",
                                            title: "Success",
                                            text: response.message,
                                            confirmButtonText: "OK",
                                            allowOutsideClick: false
                                        }).then(() => {
                                            window.location.href = "{{ url('admin/dashboard') }}";
                                        });
                                    }

                                },
                                error: function (xhr) {
                                    if (checklistGuardServerError(xhr)) {
                                        return;
                                    }
                                    let errorMessage = xhr.responseJSON && xhr.responseJSON.error
                                        ? xhr.responseJSON.error
                                        : "An unexpected error occurred.";
                                    Swal.fire({
                                        icon: "error",
                                        title: "Error",
                                        text: errorMessage
                                    });
                                }
                            });
                        }
                    });

                });




                forwardbtn.click(function () {
                var role = @json(Auth::user()->roles_id);
                   var buttonText = role == 2
                    ? 'Forward to Secretary'
                    : 'Forward to Assistant Secretary';

                    if (!checklistGuardPasses()) {
                        return;
                    }

                    Swal.fire({
                        title: "Declaration",
                        text: "Confirm that all documents have been verified ",
                        showCancelButton: true,
                        confirmButtonText: buttonText,
                        cancelButtonText: "Cancel",
                        focusConfirm: false,
                    }).then((result) => {

                        if (!result.isConfirmed) {
                            return;
                        }

                        var applicationId = @json($applicant->application_id);
                        var processedBy = @json(Auth::user()->name);
                        var role_id = @json(Auth::user()->roles_id);
                        var forwardedTo = @json($nextForwardUser->roles_id);
                        var role = @json($nextForwardUser->name);

                        var remarks = $("#remarks").val().trim();

                         $("#remarks_error").text("");

                        if (remarks === "") {
                            $("#remarks_error").text("Remarks is required");
                            $("#remarks").focus();
                            return;
                        }

                        var qc = $("#qc_switch").is(":checked") ? 1 : 0;
                        var qsc = $("#qsc_switch").is(":checked") ? 1 : 0;

                        var checkboxStatus = "Yes";

                        var queryswitch = $("#Queryswitch").is(":checked");
                        var queryType = $("#queryType").val() || [];

                        if (queryswitch && queryType.length === 0) {
                            Swal.fire({
                                icon: "error",
                                title: "Error",
                                text: "Please select at least one query type."
                            });
                            return;
                        }

                        // ===============================
                        // Checklist Data
                        // ===============================
                        let checklists = {};
                        let status = {};
                        let check_id = {};

                        $("#specific-class tbody tr").each(function () {

                            let checkbox = $(this).find("input[name^='checklists']");
                            let switchBtn = $(this).find("input[name^='status']");
                            let checkid = $(this).find("input[name^='check_id']");

                            // Rows without a checklist input (e.g. "no checklist" placeholder) are skipped.
                            let idMatch = String(checkbox.attr("name") || "").match(/\d+/);
                            if (!idMatch) {
                                return;
                            }
                            let id = idMatch[0];
                            checklists[id] = checkbox.is(":checked") ? 1 : 0;
                            status[id] = switchBtn.is(":checked") ? 1 : 0;
                            check_id[id] = checkid.val();

                        });

                        console.log(checklists);
                        console.log(status);

                        $.ajax({

                            url: '{{ route("admin.forwardApplication", ["role" => "__ROLE__"]) }}'.replace("__ROLE__", role),

                            type: "POST",

                            headers: {
                                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
                            },

                            data: {

                                application_id: applicationId,
                                processed_by: processedBy,
                                forwarded_to: forwardedTo,
                                role_id: role_id,

                                remarks: remarks,

                                checkboxes: checkboxStatus,

                                queryswitch: queryswitch ? "Yes" : "No",

                                queryType: queryType,

                                qc: qc,
                                qsc: qsc,

                                checklists: checklists,
                                status: status,
                                check_id: check_id

                            },

                            success: function (response) {

                                if (response.status == "success") {

                                    Swal.fire({
                                        icon: "success",
                                        title: "Success",
                                        text: response.message,
                                        confirmButtonText: "OK",
                                        allowOutsideClick: false
                                    }).then(() => {
                                        window.location.href = "{{ url('admin/dashboard') }}";
                                    });

                                }

                            },

                            error: function (xhr) {

                                console.log(xhr.responseText);

                                if (checklistGuardServerError(xhr)) {
                                    return;
                                }

                                Swal.fire({
                                    icon: "error",
                                    title: "Error",
                                    text: (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error))
                                        ? (xhr.responseJSON.message || xhr.responseJSON.error)
                                        : "Something went wrong."
                                });

                            }

                        });

                    });

                });
                // confirmForward.click(function() {

                //     var queryType = [];

                //     var applicationId = @json($applicant->application_id);
                //     var processedBy = @json(Auth::user()->name);
                //     var role_id = @json(Auth::user()->roles_id);
                //     var forwardedTo = @json($nextForwardUser->roles_id);
                //     var role = @json($nextForwardUser->name);
                //     var remarks = $("#remarks").val().trim();

                //     var checkboxStatus = "Yes";

                //     let queryswitch = $("#Queryswitch").prop("checked");
                //     queryType = $("#queryType").val();
                //     let errorBox = $("#query_error");

                //     errorBox.text(""); // clear previous error

                //     if (queryswitch && queryType.length === 0) {
                //         errorBox.text("Please select at least one query type.");
                //         $('#declarationModal').modal('hide');

                //         setTimeout(function () {
                //             let errorTop = errorBox.offset().top - 100;
                //             let currentScroll = $(window).scrollTop();

                //             $('html, body').animate({ scrollTop: errorTop }, 500);
                //         }, 300);

                //         return;
                //     }

                //     $.ajax({
                //         url: '{{ route('admin.forwardApplication', ["role" => "__ROLE__"]) }}'.replace('__ROLE__', role),
                //         type: 'POST',
                //         // contentType: 'application/json',
                //         headers: {
                //             "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
                //         },
                //         data: {
                //             application_id: applicationId,
                //             processed_by: processedBy,
                //             forwarded_to: forwardedTo,
                //             role_id: role_id,
                //             remarks: remarks || "No remarks provided",
                //             checkboxes: checkboxStatus, // Only "Yes" or "No"
                //             queryswitch: queryswitch ? "Yes" : "No", // Only "Yes" or "No"
                //             "queryType[]": queryType
                //         },
                //         success: function(response) {

                //             // if (response.status == "success") {
                //             //     // Cleanup Bootstrap modal instance on hide
                //             //     $('#declarationModal').modal('hide');

                //             //     $('#successModal .modal-body').html(`<p>${response.message}</p>`);
                //             //     $('#successModal').modal('show');

                //             //     $('#successModal').on('hidden.bs.modal', function() {
                //             //         window.location.href = '/admin/dashboard'
                //             //     });
                //             // }

                //             if (response.status == "success") {
                //                 Swal.fire({
                //                     icon: 'success',
                //                     title: 'Success',
                //                     text: response.message,
                //                     confirmButtonText: 'OK',
                //                     confirmButtonColor: '#3085d6',
                //                     allowOutsideClick: false
                //                 }).then((result) => {
                //                     if (result.isConfirmed) {
                //                         window.location.href = '/admin/dashboard';
                //                     }
                //                 });
                //             }

                //         },
                //         error: function(xhr) {
                //             let errorMessage = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : "An unexpected error occurred.";
                //             $('#errorModal .modal-body').html(`<p>${errorMessage}</p>`);
                //             $('#errorModal').modal('show');
                //         }
                //     });
                // });

                //
                // var returnButton = document.querySelector('#returntoSuper');

                // if (returnButton) {
                //     returnButton.addEventListener('click', function () {
                //         // Show Bootstrap confirmation modal
                //         $('#returnConfirmModal').modal('show');
                //     });
                // }

                // Handle confirm button inside modal
                $('#confirmReturnBtn, #returnModalConfirmBtn').on('click', function () {

                    var queryType = [];

                    var applicationId = @json($applicant->application_id);
                    var returnBy = @json(Auth::user()->name);
                    var forwardedTo = 3; // Assuming 3 is the role ID for Secretary
                    var remarks = $("#remarks").val().trim();
                    // var queryswitch     = $("#Queryswitch").prop("checked");

                     var remarks = $("#remarks").val().trim();

                        $("#remarks_error").text("");

                        if (remarks === "") {
                            $("#remarks_error").text("Remarks is required");
                            $("#remarks").focus();
                            return;
                        }

                         // ===============================
                        // Checklist Data
                        // ===============================
                        let checklists = {};
                        let status = {};
                        let check_id = {};

                        $("#specific-class tbody tr").each(function () {

                            let checkbox = $(this).find("input[name^='checklists']");
                            let switchBtn = $(this).find("input[name^='status']");
                            let checkid = $(this).find("input[name^='check_id']");

                            // Rows without a checklist input (e.g. "no checklist" placeholder) are skipped.
                            let idMatch = String(checkbox.attr("name") || "").match(/\d+/);
                            if (!idMatch) {
                                return;
                            }
                            let id = idMatch[0];
                            checklists[id] = checkbox.is(":checked") ? 1 : 0;
                            status[id] = switchBtn.is(":checked") ? 1 : 0;
                            check_id[id] = checkid.val();

                        });


                    var checkboxStatus = "Yes";

                    let queryswitch = $("#Queryswitch").prop("checked");
                    queryType = $("#queryType").val();
                    let errorBox = $("#query_error");


                    Swal.fire({
                        title: "Return",
                        html: 'Confirm to return this application!',
                        showCancelButton: true,
                        confirmButtonText: "Forward to {{ 'Secretary' }}",
                        cancelButtonText: "Cancel",
                        focusConfirm: false,
                    }).then((result) => {
                        if (result.isConfirmed) {
                            $.ajax({
                                url: '{{ route('admin.returntoSecretary') }}',
                                type: 'POST',
                                headers: {
                                    "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
                                },
                                data: {
                                    application_id: applicationId,
                                    return_by: returnBy,
                                    forwarded_to: forwardedTo,
                                    remarks: remarks || "No remarks provided",
                                    checkboxes: checkboxStatus,
                                    queryswitch: queryswitch ? "Yes" : "No",
                                    "queryType[]": queryType,
                                      checklists: checklists,
                                        status: status,
                                        check_id: check_id
                                },
                                success: function (response) {
                                    if (response.status == "success") {
                                        Swal.fire({
                                            icon: "success",
                                            title: "Success",
                                            text: response.message,
                                            confirmButtonText: "OK",
                                            allowOutsideClick: false
                                        }).then(() => {
                                            window.location.href = "{{ url('admin/dashboard') }}";
                                        });
                                    }
                                },
                                error: function (xhr) {
                                    let errorMessage = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : "An unexpected error occurred.";
                                    $('#errorMessage').text(errorMessage);
                                    $('#errorModal').modal('show');
                                }
                            });
                        }
                    });

                });


                // Return to Applicant modal: validate and call API
                $('#confirmReturnToApplicantModalBtn').on('click', function () {
                    var selected = [];
                    $('.return-to-applicant-query:checked').each(function () { selected.push($(this).val()); });
                    var remarks = $('#returnToApplicantRemarks').val().trim();
                    var staff_remarks = $('#remarks').val().trim();
                    var staff_queryType = $("#queryType").val();
                    $('#returnToApplicantQueryError').hide();
                    if (selected.length === 0) {
                        $('#returnToApplicantQueryError').show();
                        return;
                    }
                    var applicationId = @json($applicant->application_id);
                    $.ajax({
                        url: '{{ route('admin.returnToApplicant') }}',
                        type: 'POST',
                        headers: { "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content") },
                        data: {
                            application_id: applicationId,
                            'return_applicant_query[]': selected,
                            remarks: remarks,
                            staff_remarks: staff_remarks,
                            "staff_queryType[]": staff_queryType
                        },
                        success: function (response) {
                            if (response.status === 'success') {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Success',
                                    text: response.message,
                                    confirmButtonText: 'OK',
                                    allowOutsideClick: false
                                }).then(function () {
                                    $('#returnToApplicantModal').modal('hide');
                                    $('.return-to-applicant-query').prop('checked', false);
                                    $('#returnToApplicantRemarks').val('');
                                    window.location.href = "{{ url('admin/dashboard') }}";
                                });
                            }
                        },
                        error: function (xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : (xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'An unexpected error occurred.');
                            Swal.fire({ icon: 'error', title: 'Error', text: msg });
                        }
                    });
                });

                $(document).on("click", ".admin_verify", function () {
                    let btn = $(this);
                    let licenseNumber = btn.data("license_number");
                    let licenseDate = btn.data("license_date");
                    let type = btn.data("type");
                    let label = (type === "certificate") ? "Certificate" : "License";

                    $.ajax({
                        url: "{{ route('admin.verifylicense') }}",
                        method: "POST",
                        data: {
                            license_number: licenseNumber,
                            date: licenseDate,
                            type: type,
                            _token: $('meta[name="csrf-token"]').attr("content"),
                        },
                        success: function (response) {
                            btn.hide();

                            if (response.exists) {
                                btn.after('<span class="text-success ms-2 small fw-semibold">(Valid ' + label + ')</span>');
                            } else {
                                btn.after('<span class="text-danger ms-2 small fw-semibold">(Invalid ' + label + ')</span>');
                            }
                        },
                        error: function () {
                            btn.hide();
                            btn.after('<span class="text-danger ms-2 small fw-semibold">Verification failed.</span>');
                        },
                    });
                });

            });




            $(".reason-option").on("change", function () {
                if ($(this).val() === "select") {
                    $(".reason-select").show();
                    $(".reason-textarea").hide();
                    $("textarea[name='other_reason']").val("");

                    $(".reason-textarea-error").text("");
                    $("textarea[name='other_reason']").removeClass("is-invalid");

                } else if ($(this).val() === "other") {
                    $(".reason-textarea").show();
                    $(".reason-select").hide().val(""); // reset select

                    // reset errors
                    $(".reason-select-error").text("");
                    $(".reason-select").removeClass("is-invalid");
                }
            });

            // Initialize on page load
            $(".reason-option:checked").trigger("change");


            // Hide validation error on change/typing
            $(document).on("change", ".reason-select", function () {
                if ($(this).val() !== "") {
                    $(this).removeClass("is-invalid");
                    $(this).siblings(".reason-select-error").text("");
                }
            });

            $(document).on("input", "textarea[name='other_reason']", function () {
                if ($(this).val().trim() !== "") {
                    $(this).removeClass("is-invalid");
                    $(this).siblings(".reason-textarea-error").text("");
                }
            });


            $("#reject_application").on("submit", function (e) {
                e.preventDefault();


                const rejectAppUrl = "{{ route('admin.rejectApplication') }}";
                const APP_URL = "{{ config('app.url') }}";

                // clear old errors
                $(".form-select, textarea").removeClass("is-invalid");
                $(".invalid-feedback").text("");
                $("#successMsg").addClass("d-none");

                let selectedOption = $("input[name='radio-reason']:checked").val();
                let valid = true;
                let formData = {
                    action_by: $("#action_by").val(),
                    login_id: $("#login_id").val(),
                    application_id: $("#application_id").val(),
                    appl_status: $("#appl_status").val(),
                    _token: "{{ csrf_token() }}" // important for Laravel
                };

                if (selectedOption === "select") {
                    let reason = $(".reason-select").val();
                    if (reason === "") {
                        $(".reason-select").addClass("is-invalid");
                        $(".reason-select").siblings(".reason-select-error").text("Please select a reason.");
                        valid = false;
                    } else {
                        formData.reason = reason;
                    }
                } else if (selectedOption === "other") {
                    let other = $("textarea[name='other_reason']").val().trim();
                    if (other === "") {
                        $("textarea[name='other_reason']").addClass("is-invalid");
                        $("textarea[name='other_reason']").siblings(".reason-textarea-error").text("Please enter the other reason.");
                        valid = false;
                    } else {
                        formData.reason = other;
                    }
                }

                if (!valid) return;

                // AJAX request
                $.ajax({
                    url: rejectAppUrl,
                    type: "POST",
                    data: formData,
                    success: function (response) {
                        if (response.success === true) {
                            $("#rejectionModal").modal("hide");
                            Swal.fire({
                                icon: 'success',
                                title: 'Rejected successfully',
                                showConfirmButton: false,
                                timer: 2000
                            }).then(() => {
                                window.location.href = APP_URL + "/admin/dashboard"; // redirect URL
                            });
                        } else {
                            $("#rejectionModal").modal("hide");
                            Swal.fire('Something went wrong', '', 'error');
                        }
                    },
                    error: function (xhr) {
                        Swal.fire('Server error occurred', '', 'error').then(() => {
                            $("#rejectionModal").modal("hide");
                            //window.location.href = "/admin/dashboard"; // redirect path
                        });
                    }
                });
            });



            $(".status-switch").on("change", function () {

                let id = this.id.replace("status_", "");
                let badge = $("#statusText_" + id);

                if ($(this).is(":checked")) {
                    badge
                        .removeClass("bg-danger")
                        .addClass("bg-success")
                        .text("Correct");
                } else {
                    badge
                        .removeClass("bg-success")
                        .addClass("bg-danger")
                        .text("Incorrect");
                }

            });

        </script>
