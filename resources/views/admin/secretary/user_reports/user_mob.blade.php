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

    .table:not(.dataTable).table-bordered thead tr th{
        border-radius: unset;
    }

    .badgeWH{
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
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting:before,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting:after,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_asc:before,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_asc:after,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_desc:before,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_desc:after,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_asc_disabled:before,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_asc_disabled:after,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_desc_disabled:before,
    #dashboard-inprogress-table.dataTable thead > tr > th.sorting_desc_disabled:after {
        color: #ffffff !important;
        opacity: 1 !important;
        filter: brightness(0) invert(1);
    }

    .underline{
        text-decoration: underline;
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
                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-menu">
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
                  
                <div class="row">
                    <div class="col-12">
                        <div class="card shadow-sm">
                            <div class="card-header bg-info">
                                <h5 class="mb-0 text-white">List of Registered User - Drill Down Reports</h5>
                            </div>
                            <div class="card-body" style="padding: 5px 15px;">
                                <div class="table-responsive">
                                    <table id="dashboard-inprogress-table" class="table dt-table-hover table-striped table-bordered zero-config" style="width:100%">
                                        <thead class="text-center">
                                            <tr>
                                                <th>S.No</th>
                                                <th>Mobile Number</th>
                                                <th>Date Of Birth</th>
                                                <th>Name</th>
                                                <th>City</th>
                                                
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @php $i = 1; @endphp
                                            @foreach ($user_mob as $row)

                                            <tr>


                                                 <td >
                                                   
                                                    <span >{{ $i }}</span>
                                                </td>

                                              <td>
                                                    <a href="{{ route('admin.mob_details', ['login_id' => $row->login_id]) }}" class="underline">
                                                        {{ $row->mobile }}
                                                    </a>
                                                </td>
                                              <td>
                                                {{ $row->date_of_birth
                                                    ? \Carbon\Carbon::parse($row->date_of_birth)->format('d-m-Y')
                                                    : '-' }}
                                            </td>
                                               <td>
                                                    {{ $row->first_name . $row->last_name  }}
                                               </td>
                                               <td>
                                               {{ $row->city  }}
                                               </td>
                                            </tr>
                                            @php $i++; @endphp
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
</div>
