{{-- Application History modal: one collapsible card per application (a renewal also shows the earlier application(s)).
     Include once per page AFTER the footer (jQuery + bootstrap loaded).
     Trigger: any element with class .js-app-history and data-id="<application_id>". --}}
<div class="modal fade" id="appHistoryModal" tabindex="-1" aria-labelledby="appHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="appHistoryModalLabel">Application History of <span id="appHistoryAppID"></span></h5>
                <button type="button" class="aph-btn aph-btn-icon" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"><i class="fa fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="modal-body">
                <div id="aphLoading" class="aph-center d-none">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 mb-0">Loading history&hellip;</p>
                </div>
                <div id="aphError" class="alert alert-danger d-none mb-0" role="alert"></div>
                <div id="aphCurrent" class="aph-current d-none"></div>
                <div id="aphEmpty" class="aph-center text-muted d-none">No earlier applications found for this application.</div>
                <div id="aphToolbar" class="aph-toolbar d-none">
                    <h6 class="aph-list-title">List of Applications - Latest First</h6>
                    <button type="button" class="aph-btn" id="aphOrder" title="Change order"></button>
                </div>
                <div id="aphChapters" class="d-none"></div>
            </div>
        </div>
    </div>
</div>

<style>
    #appHistoryModal .modal-content { border-radius: 20px; border: 1px solid #e5e7eb; }
    #appHistoryModal .modal-header { align-items: center; background: #fff !important; color: #111827 !important; border-bottom: 0; padding: 18px 24px 4px; }
    #appHistoryModal .modal-title { color: #111827 !important; font-weight: 700; margin: 0; }
    #appHistoryModal .modal-title span { font-weight: 400;color: #2563eb }
    #appHistoryModal .modal-body { padding: 8px 24px 24px; }
    #appHistoryModal .aph-btn { background: #fff; border: 1px solid #d1d5db; border-radius: 12px; padding: 7px 14px; font-size: 14px; color: #111827; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
    #appHistoryModal .aph-btn:hover { background: #f3f4f6; color: #111827; }
    #appHistoryModal .aph-btn:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
    #appHistoryModal .aph-center { text-align: center; padding: 24px 8px; }
    #appHistoryModal .aph-current { margin-bottom: 16px; }
    #appHistoryModal .aph-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
    #appHistoryModal .aph-list-title { margin: 0; font-size: 18px; font-weight: 700; color: #111827; }

    /* Application card */
    #appHistoryModal .aph-card { border: 1px solid #e5e7eb; border-radius: 16px; background: #fff; margin-bottom: 14px; overflow: hidden; }
    #appHistoryModal .aph-card { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; padding: 14px 18px; }
    #appHistoryModal .aph-card > .aph-cert, #appHistoryModal .aph-card > .aph-nocert { flex: 1 1 100%; }
    #appHistoryModal .aph-ico { flex: 0 0 28px; font-size: 24px; text-align: center; color: #1d4ed8; }
    #appHistoryModal .aph-main { flex: 1 1 0; min-width: 0; }
    #appHistoryModal .aph-title { display: block; font-size: 16px; font-weight: 700; color: #111827; word-break: break-all; }
    #appHistoryModal .aph-sub { display: block; font-size: 14px; color: #6b7280; }
    #appHistoryModal .aph-date { font-weight: 700; }

    #appHistoryModal .aph-side { flex: 0 0 auto; display: flex; flex-direction: column; align-items: flex-end; gap: 6px; text-align: right; }
    #appHistoryModal .aph-badge { flex: 0 0 auto; display: inline-block; padding: 4px 16px; border-radius: 999px; font-size: 14px; font-weight: 600; white-space: nowrap; }
    #appHistoryModal .aph-b-primary { background: #e0ecff; color: #1d4ed8; }
    #appHistoryModal .aph-b-info { background: #fef3c7; color: #92600a; }
    #appHistoryModal .aph-b-warning { background: #ffedd5; color: #b45309; }
    #appHistoryModal .aph-b-success { background: #dcfce7; color: #15803d; }
    #appHistoryModal .aph-b-danger { background: #fee2e2; color: #b91c1c; }
    #appHistoryModal .aph-b-secondary { background: #e5e7eb; color: #4b5563; }

    #appHistoryModal .aph-k { display: block; font-size: 14px; color: #6b7280; }
    #appHistoryModal .aph-v { display: block; font-size: 15px; font-weight: 600; color: #111827; word-break: break-word; }

    /* Certificate */
    #appHistoryModal .aph-cert { border: 1.5px solid #86efac; border-radius: 16px; padding: 16px 18px; background: #f0fdf4; }
    #appHistoryModal .aph-cert-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
    #appHistoryModal .aph-cert-title { display: flex; align-items: center; gap: 10px; font-size: 18px; font-weight: 600; color: #111827; }
    #appHistoryModal .aph-cert-title i { color: #15803d; font-size: 22px; }
    #appHistoryModal .aph-cert-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px 16px; margin-bottom: 14px; }
    #appHistoryModal .aph-status { display: flex; align-items: center; gap: 8px; }
    #appHistoryModal .aph-lic { margin-top: 12px; border: 1.5px solid #93c5fd; border-radius: 16px; padding: 16px 18px; background: #eff6ff; }
    #appHistoryModal .aph-lic .aph-cert-title { color: #1d4ed8; }
    #appHistoryModal .aph-cert-actions { display: flex; flex-wrap: wrap; gap: 10px; }
    #appHistoryModal .aph-nocert { padding: 12px 16px; border: 1px dashed #d1d5db; border-radius: 14px; background: #f9fafb; color: #6b7280; }

    @media (max-width: 575.98px) {
        #appHistoryModal .modal-header { padding: 14px 16px 4px; }
        #appHistoryModal .modal-body { padding: 8px 12px 18px; }
        #appHistoryModal .aph-card { gap: 10px; padding: 12px; }
        #appHistoryModal .aph-main { flex-basis: calc(100% - 80px); }
        #appHistoryModal .aph-title { font-size: 15px; }
        #appHistoryModal .aph-side { order: 5; align-items: flex-start; text-align: left; }
        #appHistoryModal .aph-badge { font-size: 13px; padding: 3px 12px; }
        #appHistoryModal .aph-cert-grid { grid-template-columns: 1fr 1fr; }
        #appHistoryModal .aph-cert-head { flex-wrap: wrap; }
    }
</style>

<script>
    (function ($) {
        var historyUrlTemplate = @json(route('admin.application.history', ['application_id' => '__ID__']));
        var requestSeq = 0;
        var currentXhr = null;
        var lastRes = null;
        // 'newest' = latest application first (default); 'oldest' = earliest first. Choice is remembered.
        var order = 'newest';
        try {
            var savedOrder = window.localStorage.getItem('aphOrderPref');
            if (savedOrder === 'oldest' || savedOrder === 'newest') { order = savedOrder; }
        } catch (e) { /* storage unavailable */ }

        function openModal() {
            var el = document.getElementById('appHistoryModal');
            if (window.bootstrap && bootstrap.Modal && bootstrap.Modal.getOrCreateInstance) {
                bootstrap.Modal.getOrCreateInstance(el).show();
            } else if ($.fn.modal) {
                $(el).modal('show');
            }
        }

        function clearModal() {
            $('#aphError, #aphEmpty, #aphChapters, #aphToolbar, #aphCurrent').addClass('d-none');
            $('#aphChapters, #aphCurrent').empty();
            $('#aphError').text('');
            lastRes = null;
        }

        function hasText(v) {
            return v !== null && v !== undefined && String(v).trim() !== '';
        }

        function formatRupees(v) {
            return hasText(v) ? '₹' + Number(v).toLocaleString('en-IN') : '-';
        }

        // Colour key by meaning of the label, so new status labels still get sensible styling.
        function getStatusColor(label, code) {
            var s = (String(label || '') + ' ' + String(code || '')).toLowerCase();
            if (s.indexOf('reject') > -1) { return 'danger'; }
            if (s.indexOf('certificate') > -1 || s.indexOf('approv') > -1) { return 'success'; }
            if (s.indexOf('return') > -1 || s.indexOf('query') > -1) { return 'warning'; }
            if (s.indexOf('forward') > -1 || s.indexOf('review') > -1) { return 'info'; }
            if (s.indexOf('submit') > -1) { return 'primary'; }
            return 'secondary';
        }

        function addLabelAndValue($parent, label, value, asNode) {
            var $d = $('<div></div>').appendTo($parent);
            $('<span class="aph-k"></span>').text(label).appendTo($d);
            var $v = $('<span class="aph-v"></span>').appendTo($d);
            if (asNode) { $v.append(asNode); } else { $v.text(hasText(value) ? value : '-'); }
        }

        // fromApp (optional): application id to show when the certificate belongs to a different application.
        function buildCertificateBox(cert, emptyText, fromApp) {
            if (!(cert && cert.issued)) {
                return $('<div class="aph-nocert"></div>').text(emptyText || 'No certificate issued yet');
            }
            // Two separate boxes: the certificate (green) and, below it, the contractor it works with (blue).
            var $out = $('<div></div>');
            var $box = $('<div class="aph-cert"></div>').appendTo($out);
            var $head = $('<div class="aph-cert-head"></div>').appendTo($box);
            $('<div class="aph-cert-title"></div>')
                .append($('<span></span>').text('Certificate issued'))
                .appendTo($head);
            // Active / Expired badge at the top right of the box; nothing when the validity is unknown.
            if (cert.isActiveCert === true || cert.isActiveCert === false) {
                var $statusBox = $('<div class="aph-status"></div>').appendTo($head);
                $('<span class="aph-k"></span>').text('Certificate Status').appendTo($statusBox);
                $('<span class="aph-badge"></span>')
                    .addClass(cert.isActiveCert ? 'aph-b-success' : 'aph-b-danger')
                    .text(cert.isActiveCert ? 'Active' : 'Expired')
                    .appendTo($statusBox);
            }

            var $grid = $('<div class="aph-cert-grid"></div>').appendTo($box);
            addLabelAndValue($grid, 'Certificate no.', cert.certificate_no);
            addLabelAndValue($grid, 'Issued to', cert.issue_date);
            addLabelAndValue($grid, 'Valid from', cert.valid_from);
            addLabelAndValue($grid, 'Valid to', cert.valid_to);

            // Contractor this QC/QSC certificate is currently working with (only when there is one).
            var work = cert.active_contractors;
            if (work && hasText(work.application_id)) {
                var $lic = $('<div class="aph-lic"></div>').appendTo($out);
                $('<div class="aph-cert-title"></div>')
                    .append($('<span></span>').text('Currently working contractor details'))
                    .appendTo($('<div class="aph-cert-head"></div>').appendTo($lic));
                var $licGrid = $('<div class="aph-cert-grid"></div>').appendTo($lic);
                addLabelAndValue($licGrid, 'Licence no.', work.license_number);
                addLabelAndValue($licGrid, 'Date of issue', work.dateofissue);
                addLabelAndValue($licGrid, 'Valid from', work.valid_from);
                addLabelAndValue($licGrid, 'Valid to', work.valid_to);
            }
            return $out;
        }

        function buildApplicationCard(ch) {
            var $card = $('<div class="aph-card"></div>');

            var statusText = (ch.summary && ch.summary.status_label) || '';
            var color = getStatusColor(statusText, '');
            var sub = hasText(ch.appl_type_label) ? ch.appl_type_label + ' application' : 'Application';
            var appliedAt = ch.summary && ch.summary.applied_at ? ch.summary.applied_at : '';

            $('<i class="fa fa-file-text-o aph-ico" aria-hidden="true"></i>').appendTo($card);
            var $main = $('<span class="aph-main"></span>').appendTo($card);
            $('<span class="aph-title"></span>').text(ch.application_id).appendTo($main);
            $('<span class="aph-sub"></span>').text(sub).appendTo($main);
            if (appliedAt) {
                var $sub2 = $('<span class="aph-sub"></span>').text('Date of Submission : ').appendTo($main);
                $('<span class="aph-date"></span>').text(appliedAt).appendTo($sub2);
            }

            // Right side: status badge with the approval date underneath it.
            var $side = $('<div class="aph-side"></div>').appendTo($card);
            if (statusText) { $('<span class="aph-badge"></span>').addClass('aph-b-' + color).text(statusText).appendTo($side); }
            if (hasText(ch.approved_at)) {
                var $sub3 = $('<span class="aph-sub"></span>').text('Date of Approval : ').appendTo($side);
                $('<span class="aph-date"></span>').text(ch.approved_at).appendTo($sub3);
            }

            // Certificate details are shown only at the top of the modal, never inside a card.
            return $card;
        }

        function render() {
            var res = lastRes;
            if (!res) { return; }
            // Top of the modal: the latest certificate issued anywhere in this application's history
            // (the viewed application first, then earlier ones), or a "none" message.
            var chapters = res.chapters || [];
            // The server already picked the latest issued certificate (res.certificate).
            var latest = res.certificate && res.certificate.issued ? res.certificate : null;
            var fromApp = latest && latest.application_id !== res.application_id ? latest.application_id : '';
            $('#aphCurrent').empty()
                .append(latest
                    ? buildCertificateBox(latest, '', fromApp)
                    : buildCertificateBox(null, 'No issued certificates'))
                .removeClass('d-none');

            // Below it: only the earlier applications this one came from.
            if (!chapters.length) {
                $('#aphEmpty').removeClass('d-none');
                return;
            }
            var $wrap = $('#aphChapters').empty();
            var ordered = chapters.slice();
            if (order === 'newest') { ordered.reverse(); }
            $.each(ordered, function (_, ch) { $wrap.append(buildApplicationCard(ch)); });
            $wrap.removeClass('d-none');
            // Only worth showing when there is more than one application to order.
            $('#aphOrder').html('<i class="fa fa-sort" aria-hidden="true"></i> ' + (order === 'newest' ? 'Latest first' : 'Oldest first'));
            // The title shows whenever there are earlier applications; the order button only for 2 or more.
            $('#aphOrder').toggleClass('d-none', chapters.length < 2);
            $('#aphToolbar').removeClass('d-none');
        }

        $(document).on('click', '#aphOrder', function () {
            order = order === 'newest' ? 'oldest' : 'newest';
            try { window.localStorage.setItem('aphOrderPref', order); } catch (e) { /* ignore */ }
            render();
        });

        $(document).on('click', '.js-app-history', function (e) {
            e.preventDefault();
            var id = $(this).attr('data-id');
            if (!hasText(id)) { return; }

            var seq = ++requestSeq;
            if (currentXhr && currentXhr.readyState !== 4) { currentXhr.abort(); }

            clearModal();
            $('#appHistoryAppID').text(id);
            $('#aphLoading').removeClass('d-none');
            openModal();

            var url = historyUrlTemplate.replace('__ID__', encodeURIComponent(id));
            currentXhr = $.ajax({ url: url, method: 'GET', dataType: 'json' })
                .done(function (res) {
                    if (seq !== requestSeq) { return; }
                    $('#aphLoading').addClass('d-none');
                    if (!res || res.status !== 'success') {
                        $('#aphError').text((res && res.message) || 'Unable to load history.').removeClass('d-none');
                        return;
                    }
                    lastRes = res;
                    render();
                })
                .fail(function (xhr, textStatus) {
                    if (seq !== requestSeq || textStatus === 'abort') { return; }
                    $('#aphLoading').addClass('d-none');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Unable to load application history. Please try again.';
                    $('#aphError').text(msg).removeClass('d-none');
                });
        });
    })(jQuery);
</script>
