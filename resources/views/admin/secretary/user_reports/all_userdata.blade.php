@include('admin.include.top')
@include('admin.include.header')
@include('admin.include.navbar')
<style>
    thead th {
        background-color: #004185 !important;
        color: #ffffff !important;
        font-weight: 600;
        border-bottom: 2px solid #dee2e6;
    }

    tbody td {
        background-color: #ffffff;
    }

    tbody tr:nth-child(even) td {
        background-color: #f1f1f1;
    }

    tbody tr:hover td {
        background-color: #e9ecef;
    }

    .table:not(.dataTable).table-bordered thead tr th {
        border-radius: unset;
    }

    .badgeWH {
        color: #fff;
        background-color: #10298f;
    }

    .president-dashboard-card {
        border: 1px solid #a7a7a7 !important;
    }

    .president-dashboard-card .card-header {
        border-bottom: 1px solid #a7a7a7 !important;
    }

    .bg-custom-card {
        background-color: rgb(239 241 243) !important;
    }


    #dashboard-inprogress-table td.corner-ribbon-cell {
        position: relative;
        overflow: hidden;
        vertical-align: middle !important;
        min-width: 3.35rem;
        text-align: center;
        padding-top: 1rem !important;
        padding-bottom: 0.75rem !important;
    }

    #dashboard-inprogress-table .corner-ribbon-resubmitted {
        position: absolute;
        top: 17px;
        left: -24px;
        width: 99px;
        padding: 5px 0 4px;
        box-sizing: content-box;
        background: #2e7d32;
        color: #fff;
        font-size: 0.52rem;
        font-weight: 800;
        letter-spacing: 0.04em;
        line-height: 1.1;
        text-transform: uppercase;
        text-align: center;
        white-space: nowrap;
        transform: rotate(-45deg);
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.22);
        pointer-events: none;
        z-index: 2;
    }

    #dashboard-inprogress-table .sno-num-inprog {
        position: relative;
        z-index: 1;
        display: inline-block;
    }

    /* DataTables sort arrows — white on dark blue header */
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting:before,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting:after,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_asc:before,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_asc:after,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_desc:before,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_desc:after,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_asc_disabled:before,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_asc_disabled:after,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_desc_disabled:before,
    #dashboard-inprogress-table.dataTable thead>tr>th.sorting_desc_disabled:after {
        color: #ffffff !important;
        opacity: 1 !important;
        filter: brightness(0) invert(1);
    }

    .page-item:last-child .page-link {
        border-radius: 8px;
        padding: 0;
        height: 33px;
        padding: 10px;
        width: 55px;
        display: inline-flex;
        justify-content: center;
        align-items: center;
        color:#fff;
    }

    .page-item:first-child .page-link {
        border-radius: 8px;
        padding: 0;
        height: 33px;
        width: 86px;
        display: inline-flex;
        justify-content: center;
        align-items: center;
        color:#fff;
    }

    /* .custom-badge {
        display: inline-block;
        min-width: 1.5rem;
        padding: 0.2em 0.55em;
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.2;
        text-align: center;
        vertical-align: middle;
        white-space: nowrap;
        border-radius: 50rem;
    }

    .custom-badge-primary {
        background-color: #e7f1ff;
        color: #0d6efd;
        border: 1px solid #b6d4fe;
    } */
</style>

<div id="content" class="main-content">
    <div class="container-fluid px-2 px-sm-3">
        <div class="layout-px-spacing">
            <div class="middle-content container-xxl p-0">
                <!--  BEGIN BREADCRUMBS  -->
                <div class="secondary-nav">
                    <div class="breadcrumbs-container" data-page-heading="Analytics">
                        <header class="header navbar navbar-expand-sm">
                            <a href="#" class="btn-toggle sidebarCollapse" data-placement="bottom">
                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" class="feather feather-menu">
                                    <line x1="3" y1="12" x2="21" y2="12"></line>
                                    <line x1="3" y1="6" x2="21" y2="6"></line>
                                    <line x1="3" y1="18" x2="21" y2="18"></line>
                                </svg>
                            </a>


                        </header>
                    </div>
                </div>
                <!--  END BREADCRUMBS  -->

                {{-- <h3 class="mb-0 dashboard_title" style="margin-top: 10px;">Dashboard</h3>
                <small class="text-muted layout-top-spacing">Competency / Contractor / Amendments</small> --}}

                <div class="row dashboard" style="margin-top: 10px;">


                    <div class="row dashboard" style="margin-top: 10px;">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-info d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0 text-white">Users Application Reports</h5>

                                    <button type="button" id="exportExcel" class="btn btn-success btn-sm">
                                        <i class="fa fa-file-excel"></i> Export Excel
                                    </button>
                                </div>

                                <div class="card-body">

                                    {{-- Search and filters --}}
                                    <div class="row mb-3">

                                        <div class="col-md-3 mb-2">
                                            <label>Search</label>
                                            <input type="text" id="reportSearch" class="form-control"
                                                placeholder="Application ID / Mobile / Name">
                                        </div>

                                        <div class="col-md-2 mb-2">
                                            <label>Form Name</label>
                                            <select id="formFilter" class="form-control">
                                                <option value="">All Forms</option>
                                                <option value="Form S">Form S</option>
                                                <option value="Form W">Form W</option>
                                                <option value="Form WH">Form WH</option>
                                                <option value="Form P">Form P</option>
                                                <option value="Form A">Form A</option>
                                            </select>
                                        </div>

                                        <div class="col-md-2 mb-2">
                                            <label>From Date</label>
                                            <input type="date" id="fromDate" class="form-control">
                                        </div>

                                        <div class="col-md-2 mb-2">
                                            <label>To Date</label>
                                            <input type="date" id="toDate" class="form-control">
                                        </div>

                                        <div class="col-md-2 mb-2 d-flex align-items-end">
                                            <button type="button" id="resetFilter" class="btn btn-secondary">
                                                Reset Filters
                                            </button>
                                        </div>

                                    </div>

                                    <div class="table-responsive">
                                        <table id="dashboard-inprogress-table"
                                            class="table table-striped table-bordered" style="width:100%">

                                            <thead class="text-center">
                                                <tr>
                                                    <th>S.No</th>
                                                    <th>Application ID</th>
                                                    <th>Form Name</th>
                                                    <th>Mobile Number</th>
                                                    <th>Date Of Birth</th>
                                                    <th>Submitted At</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>

                                            <tbody>
                                                @foreach ($applications as $application)
                                                    <tr>
                                                        <td class="text-center"></td>

                                                        <td>
                                                            <strong>{{ $application->application_id }}</strong>

                                                            @if ($application->old_application)
                                                                <br>
                                                                <small class="text-muted">
                                                                    Parent:
                                                                    {{ $application->old_application }}
                                                                </small>
                                                            @endif
                                                        </td>

                                                        <td>
                                                            <span class="badge badge-primary">
                                                                {{ $application->form_name }}
                                                            </span>
                                                        </td>

                                                        <td>
                                                            {{ $application->mobile ?? '-' }}
                                                        </td>

                                                        <td>
                                                            {{ $application->date_of_birth ? \Carbon\Carbon::parse($application->date_of_birth)->format('d-m-Y') : '-' }}
                                                        </td>

                                                        <td
                                                            data-order="{{ $application->submitted_date ? \Carbon\Carbon::parse($application->submitted_date)->format('Y-m-d') : '' }}">
                                                            {{ $application->submitted_date ? \Carbon\Carbon::parse($application->submitted_date)->format('d-m-Y') : '-' }}
                                                        </td>

                                                        <td class="text-center">
                                                            @if ($application->application_status == 'P')
                                                                <span class="badge badge-primary">Submitted</span>
                                                            @elseif($application->application_status == 'F')
                                                                <span class="badge badge-warning">In Progress</span>
                                                            @elseif($application->application_status == 'R')
                                                                <span class="badge badge-danger">Rejected</span>
                                                            @elseif($application->application_status == 'RET')
                                                                <span class="badge badge-info">Returned</span>
                                                            @elseif($application->application_status)
                                                                <span class="badge badge-success">Completed</span>
                                                            @else
                                                                <span class="text-muted">-</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>

                                        </table>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>


                </div>
            </div>
            @include('admin.include.footer');

            <script>
                $(document).ready(function() {

                    var table = $('#dashboard-inprogress-table').DataTable({
                        pageLength: 25,
                        order: [
                            [5, 'desc']
                        ],
                        columnDefs: [{
                            targets: 0,
                            orderable: false,
                            searchable: false
                        }],
                        drawCallback: function() {
                            var api = this.api();

                            api.column(0, {
                                page: 'current'
                            }).nodes().each(function(cell, i) {
                                cell.innerHTML = api.page.info().start + i + 1;
                            });
                        }
                    });

                    // Search
                    $('#reportSearch').on('keyup', function() {
                        table.search(this.value).draw();
                    });

                    // Form name filter
                   // Form name filter - exact match
                        $('#formFilter').on('change', function() {

                            var selectedForm = $.trim(this.value);

                            if (selectedForm !== '') {
                                table.column(2).search(
                                    '^\\s*' + $.fn.dataTable.util.escapeRegex(selectedForm) + '\\s*$',
                                    true,
                                    false
                                );
                            } else {
                                table.column(2).search('');
                            }

                            table.draw();
                        });
                    // Date range filter
                    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {

                        if (settings.nTable.id !== 'dashboard-inprogress-table') {
                            return true;
                        }

                        var fromDate = $('#fromDate').val();
                        var toDate = $('#toDate').val();

                        var row = table.row(dataIndex).node();
                        var submittedDate = $(row).find('td:eq(5)').attr('data-order');

                        if (!submittedDate) {
                            return !fromDate && !toDate;
                        }

                        if (fromDate && submittedDate < fromDate) {
                            return false;
                        }

                        if (toDate && submittedDate > toDate) {
                            return false;
                        }

                        return true;
                    });

                    $('#fromDate, #toDate').on('change', function() {
                        table.draw();
                    });

                    // Reset all filters
                    $('#resetFilter').on('click', function() {

                        $('#reportSearch').val('');
                        $('#formFilter').val('');
                        $('#fromDate').val('');
                        $('#toDate').val('');

                        table.search('');
                        table.columns().search('');
                        table.draw();
                    });

                    // Export currently filtered records to Excel-compatible CSV
                    $('#exportExcel').on('click', function() {

                        var rows = table.rows({
                            search: 'applied'
                        }).nodes();

                        var csv = [];
                        csv.push([
                            'S.No',
                            'Application ID',
                            'Form Name',
                            'Mobile Number',
                            'Date Of Birth',
                            'Submitted At',
                            'Status'
                        ]);

                        var serial = 1;

                        $(rows).each(function() {

                            var cells = $(this).find('td');

                            var row = [
                                serial++,
                                $(cells[1]).text().trim(),
                                $(cells[2]).text().trim(),
                                $(cells[3]).text().trim(),
                                $(cells[4]).text().trim(),
                                $(cells[5]).text().trim(),
                                $(cells[6]).text().trim()
                            ];

                            csv.push(row);
                        });

                        var csvContent = csv.map(function(row) {
                            return row.map(function(value) {
                                return '"' + String(value).replace(/"/g, '""') + '"';
                            }).join(',');
                        }).join('\r\n');

                        var blob = new Blob(
                            ['\uFEFF' + csvContent], {
                                type: 'text/csv;charset=utf-8;'
                            }
                        );

                        var link = document.createElement('a');
                        var url = URL.createObjectURL(blob);

                        link.href = url;
                       var now = new Date();

                        var dateTime = now.getFullYear() + '-' +
                            String(now.getMonth() + 1).padStart(2, '0') + '-' +
                            String(now.getDate()).padStart(2, '0') + '_' +
                            String(now.getHours()).padStart(2, '0') +
                            String(now.getMinutes()).padStart(2, '0') +
                            String(now.getSeconds()).padStart(2, '0');

                        link.download = 'TNELB_Application_Reports_' + dateTime + '.csv';

                        document.body.appendChild(link);
                        link.click();
                        document.body.removeChild(link);

                        URL.revokeObjectURL(url);
                    });

                });
            </script>
        </div>
