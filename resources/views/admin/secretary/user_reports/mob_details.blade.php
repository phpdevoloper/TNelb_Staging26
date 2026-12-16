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

    .table>thead>tr>th {
        text-align: center;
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


<style>
    .user-profile-card {
        border: none;
        border-radius: 12px;
        box-shadow: 0 3px 15px rgba(0, 0, 0, 0.06);
    }

    .profile-header {
        background: linear-gradient(110deg, #176b87, #219ebc);
        color: #fff;
        padding: 22px;
        border-radius: 12px 12px 0 0;
    }

    .profile-info {
        padding: 20px;
    }

    .info-label {
        font-size: 12px;
        color: #777;
        margin-bottom: 5px;
        text-transform: uppercase;
        font-weight: 600;
    }

    .info-value {
        font-size: 15px;
        font-weight: 600;
        color: #263238;
    }

    .application-card {
        border: none;
        border-radius: 12px;
        box-shadow: 0 3px 15px rgba(0, 0, 0, 0.06);
    }

    .application-card .card-header {
        background: #fff;
        padding: 18px 20px;
        border-bottom: 1px solid #eee;
        border-radius: 12px 12px 0 0;
    }

    .application-table thead th {
        background: #f1f5f9;
        color: #475569;
        font-size: 12px;
        text-transform: uppercase;
        padding: 14px;
        white-space: nowrap;
    }

    .application-table tbody td {
        padding: 14px;
        vertical-align: middle;
        font-size: 13px;
    }

    .application-table tbody tr:hover {
        background: #f8fafc;
    }

    .app-id {
        color: #087e9c;
        font-weight: 700;
    }

    .form-badge {
        background: #e0f2fe;
        color: #0369a1;
        padding: 6px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
    }

    .total-count {
        background: #e0f2fe;
        color: #0369a1;
        padding: 6px 13px;
        border-radius: 20px;
        font-size: 13px;
        font-weight: 700;
    }

    .empty-state {
        padding: 45px 15px;
        text-align: center;
        color: #94a3b8;
    }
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
                            <div class="d-flex breadcrumb-content">
                                <div class="page-header d-flex flex-column">
                                    <nav class="breadcrumb-style-one" aria-label="breadcrumb">
                                        <ol class="breadcrumb mb-0">
                                            <li class="breadcrumb-item active" aria-current="page">User Application
                                                Details</li>
                                        </ol>
                                    </nav>

                                </div>
                            </div>

                        </header>
                    </div>
                </div>

                <div class="container-fluid py-3">

                 

                    {{-- User Information --}}
                    <div class="card user-profile-card mb-4">
                        
                            <div class="profile-header">
                                <div class="row">
                            <div class="col-md-6 col-sm-6">
                                   
                                        <h5 class="mb-1 text-white">
                                            <i class="fa fa-user-circle mr-2"></i>
                                            List of Registered User - Drill Down Reports
                                        </h5>
                                        <small>Registered user details</small>
                                        
                                   

                            </div>

                            <div class="col-md-6 col-sm-6">
                                     <a href="{{ url()->previous() }}" class="btn btn-secondary btn-sm float-right">
                                            <i class="fa fa-arrow-left"></i> Back
                                        </a>
                            </div>
                             </div>

                        </div>

                        <div class="profile-info">
                            <div class="row">

                                 <div class="col-md-3 col-sm-6 mb-3">
                                    <div class="info-label">User Name</div>
                                    <div class="info-value">
                                       
                                        {{ $application_details->first_name . $application_details->last_name ?? '-' }}
                                    </div>
                                </div>

                                  <div class="col-md-3 col-sm-6 mb-3">
                                    <div class="info-label">Date of Birth</div>
                                    <div class="info-value">
                                       
                                        {{ $application_details->date_of_birth
                                                    ? \Carbon\Carbon::parse($application_details->date_of_birth)->format('d-m-Y')
                                                    : '-' }}
                                    </div>
                                </div>



                                <div class="col-md-3 col-sm-6 mb-3">
                                    <div class="info-label">Mobile Number</div>
                                    <div class="info-value">
                                        
                                        {{ $application_details->mobile ?? '-' }}
                                    </div>
                                </div>

                                <div class="col-md-3 col-sm-6 mb-3">
                                    <div class="info-label">Email & City</div>
                                    <div class="info-value">
                                        {{ $application_details->email ?? '-' }}
                                        {{ $application_details->city ?? '-' }}
                                    </div>
                                </div>

                                

                            </div>
                        </div>
                    </div>

                    {{-- Applications --}}
                    <div class="card application-card">

                        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                            <div>
                                <h5 class="mb-1 font-weight-bold">
                                    <i class="fa fa-file-alt text-info mr-2"></i>
                                    Application History
                                </h5>
                                <small class="text-muted">All applications submitted by this user</small>
                            </div>

                            <div class="d-flex align-items-center flex-wrap">
                                

                                <span class="total-count mt-2 mt-md-0">
                                    Total Applications: {{ $applications->count() }}
                                </span>

                                <button type="button" id="exportApplicationsExcel"
                                    class="btn btn-success btn-sm mr-2 mt-2 mt-md-0">
                                    <i class="fa fa-file-excel mr-1"></i>
                                    Export Excel
                                </button>
                            </div>
                        </div>

                        <div class="card-body p-0">


                            <div class="table-responsive">
                                <table id="applicationHistoryTable" class="table application-table table-hover mb-0">

                                    <thead>
                                        <tr>
                                            <th width="7%">S.No</th>
                                            <th>Application ID</th>
                                            <th>Form Name Type</th>
                                            <th>Applied On</th>
                                            <th>Status</th>
                                            <th>License/Certificate</th>
                                            
                                        </tr>
                                    </thead>


                                    <tbody>
                                        @forelse($applications as $index => $application)
                                            @php
                                                $formNames = [
                                                    'cc_form_s_meta' => 'Form S',
                                                    'cc_form_w_meta' => 'Form W',
                                                    'cc_form_wh_meta' => 'Form WH',
                                                    'cc_form_p_meta' => 'Form P',
                                                    'ccl_forma_meta' => 'Form A',
                                                ];

                                                $formName = $formNames[$application->table_name] ?? 'Other';
                                            @endphp

                                            <tr>
                                                <td>{{ $index + 1 }}</td>

                                                {{-- Application ID --}}
                                                <td>
                                                    <span class="app-id">
                                                        {{ $application->application_id }}
                                                    </span>

                                                    @if ($application->old_application)
                                                        <br>
                                                        <small class="text-muted">
                                                            Parent Application ID:
                                                            <span class="text-secondary font-weight-bold">
                                                                {{ $application->old_application }}
                                                            </span>
                                                        </small>
                                                    @endif
                                                </td>

                                                {{-- Form Name --}}
                                                <td>
                                                    <span class="form-badge">
                                                        {{ $formName }}
                                                    </span>
                                                </td>

                                                {{-- Submitted Date --}}
                                                <td>
                                                    
                                                    {{ $application->submitted_date ? \Carbon\Carbon::parse($application->submitted_date)->format('d-m-Y') : '-' }}
                                                </td>

                                                {{-- Application Status --}}
                                                <td>
                                                    @if ($application->application_status == 'P')
                                                        <span class="btn btn-sm btn-primary">
                                                            Submitted
                                                        </span>
                                                    @elseif($application->application_status == 'F')
                                                        <span class="btn btn-sm btn-warning">
                                                            In Progress
                                                        </span>
                                                    @elseif($application->application_status == 'R')
                                                        <span class="btn btn-sm btn-danger">
                                                            Rejected
                                                        </span>
                                                    @elseif($application->application_status == 'RET')
                                                        <span class="btn btn-sm bg-return">
                                                            Returned
                                                        </span>
                                                    @elseif($application->application_status)
                                                        <span class="btn btn-sm btn-success">
                                                            Completed
                                                        </span>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>

                                                {{-- License / Certificate --}}
                                                <td>
                                                    @if($application->certificate_no)

                                                        <span class="text-success font-weight-bold">
                                                            {{ $application->certificate_no }}
                                                        </span>

                                                        @if($application->certificate_created_at)
                                                            <br>
                                                            <small class="text-muted">
                                                                <i class="fa fa-calendar-check"></i>
                                                                Issued:
                                                                {{ \Carbon\Carbon::parse($application->certificate_created_at)->format('d-m-Y') }}
                                                            </small>
                                                        @endif

                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>

                                               

                                            </tr>

                                        @empty

                                            <tr>
                                                <td colspan="6">
                                                    <div class="empty-state">
                                                        <i class="fas fa-folder-open fa-3x mb-3"></i>
                                                        <h6>No Applications Found</h6>
                                                        <p class="mb-0">
                                                            This user has not submitted any applications.
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>

                                </table>
                            </div>


                        </div>

                    </div>

                </div>




            </div>
            @include('admin.include.footer');

            <script>
                        
            $(document).ready(function () {

                $('#exportApplicationsExcel').on('click', function () {

                    var csv = [];

                    // Excel column headings
                    csv.push([
                        'S.No',
                        'Application ID',
                        'Parent Application ID',
                        'Form Name',
                        'Applied On',
                        'Status',
                        'License / Certificate Number',
                        'Certificate Issued Date'
                    ]);

                    // Get all application rows
                    $('#applicationHistoryTable tbody tr').each(function (index) {

                        var cells = $(this).find('td');

                        if (cells.length < 6) {
                            return;
                        }

                        var applicationId = $(cells[1]).find('.app-id').text().trim();

                        var parentApplicationId = $(cells[1]).find('small').text()
                            .replace('Parent Application ID:', '').trim();

                        var formName = $(cells[2]).text().trim();
                        var appliedOn = $(cells[3]).text().trim();
                        var status = $(cells[4]).text().trim();

                        var certificateNo = $(cells[5]).find('.text-success').text().trim();

                        var issuedDate = $(cells[5]).find('small').text()
                            .replace('Issued:', '').trim();

                        csv.push([
                            index + 1,
                            applicationId,
                            parentApplicationId,
                            formName,
                            appliedOn,
                            status,
                            certificateNo,
                            issuedDate
                        ]);
                    });

                    // Convert data into CSV
                    var csvContent = csv.map(function (row) {
                        return row.map(function (value) {
                            return '"' + String(value).replace(/"/g, '""') + '"';
                        }).join(',');
                    }).join('\r\n');

                    // Excel-compatible UTF-8 BOM
                    var blob = new Blob(['\uFEFF' + csvContent], {
                        type: 'text/csv;charset=utf-8;'
                    });

                    var url = URL.createObjectURL(blob);
                    var link = document.createElement('a');

                    // Mobile number
                    var mobileNumber = @json($application_details->mobile ?? 'Unknown');

                    // Current date and time
                    var now = new Date();

                    var dateTime =
                        now.getFullYear() + '-' +
                        String(now.getMonth() + 1).padStart(2, '0') + '-' +
                        String(now.getDate()).padStart(2, '0') + '_' +
                        String(now.getHours()).padStart(2, '0') +
                        String(now.getMinutes()).padStart(2, '0') +
                        String(now.getSeconds()).padStart(2, '0');

                    link.href = url;
                    link.download = 'TNELB_userreports_' + mobileNumber + '_' + dateTime + '.csv';

                    document.body.appendChild(link);
                    link.click();

                    document.body.removeChild(link);
                    URL.revokeObjectURL(url);

                });

            });

            </script>
        </div>
