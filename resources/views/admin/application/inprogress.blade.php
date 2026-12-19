@include('admin.include.top')
@include('admin.include.header')
@include('admin.include.navbar')
@php $inprogress = $inprogress ?? collect(); @endphp
<style>
    #inprogress-applications-table thead th {
        background-color: #004185 !important;
        color: #ffffff !important;
        font-weight: 600;
    }
    #inprogress-applications-table td.corner-ribbon-cell {
        position: relative;
        overflow: hidden;
        vertical-align: middle !important;
        min-width: 3.35rem;
        text-align: center;
        padding-top: 1rem !important;
        padding-bottom: 0.75rem !important;
    }
    #inprogress-applications-table .corner-ribbon-resubmitted {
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
    #inprogress-applications-table .sno-num-inprog {
        position: relative;
        z-index: 1;
        display: inline-block;
    }
    #inprogress-applications-table .js-app-history {
        margin-left: 0.35rem;
        color: #035ab3;
        font-size: 0.95rem;
    }
    /* DataTables sort arrows: white on dark blue header */
    #inprogress-applications-table.dataTable thead > tr > th.sorting:before,
    #inprogress-applications-table.dataTable thead > tr > th.sorting:after,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_asc:before,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_asc:after,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_desc:before,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_desc:after,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_asc_disabled:before,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_asc_disabled:after,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_desc_disabled:before,
    #inprogress-applications-table.dataTable thead > tr > th.sorting_desc_disabled:after {
        color: #ffffff !important;
        opacity: 1 !important;
        filter: brightness(0) invert(1);
    }
</style>
<div id="content" class="main-content">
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
                        <div class="d-flex breadcrumb-content">
                            <div class="page-header d-flex flex-column">
                                <nav class="breadcrumb-style-one" aria-label="breadcrumb">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item">
                                            <a href="{{ route('admin.dashboard') }}">Dashboard</a>
                                        </li>
                                        <li class="breadcrumb-item">
                                            <span class="mx-1">/</span>
                                        </li>
                                        <li class="breadcrumb-item active" aria-current="page">
                                            In Progress Applications
                                        </li>
                                    </ol>
                                </nav>
                            </div>
                        </div>
                    </header>
                </div>
            </div>
            <!--  END BREADCRUMBS  -->

            <div class="row" style="margin-top: 10px;">
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-header bg-info">
                            <h5 class="mb-0 text-white">In Progress Applications</h5>
                        </div>
                        <div class="card-body" style="padding: 5px 15px;">
                            @if ($inprogress->isEmpty())
                                <div class="text-center text-muted py-5">
                                    <i class="fa fa-inbox fa-2x mb-2" aria-hidden="true"></i>
                                    <p class="mb-0">No in progress applications found.</p>
                                </div>
                            @else
                            <div class="table-responsive">
                                <table id="inprogress-applications-table" class="table dt-table-hover table-striped table-bordered zero-config" style="width:100%">
                                    <thead class="text-center">
                                        <tr>
                                            <th>S.No</th>
                                            <th>Application ID</th>
                                            <th>Application Type</th>
                                            <th>Date of Apps</th>
                                            <th>Received from</th>
                                            <th>Received Date of Apps</th>
                                            <th>Total No.of.day</th>
                                            <th>Pending With</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($inprogress as $row)
                                            @php
                                                $fn = strtoupper($row->form_name ?? '');
                                                $returnFlag = $row->return_flag ?? null;
                                                $appStatus = $row->application_status ?? null;

                                                $badge_class = 'badge-secondary';
                                                if ($fn == 'S') $badge_class = 'badge-warning';
                                                elseif (in_array($fn, ['EA', 'SA'])) $badge_class = 'badge-success';
                                                elseif ($fn == 'W') $badge_class = 'badge-danger';
                                                elseif ($fn == 'WH') $badge_class = 'badge-warning';
                                                elseif ($fn == 'P') $badge_class = 'badge-info';
                                                elseif (in_array($fn, ['B', 'EB', 'SB'])) $badge_class = 'badge-primary';

                                                $processedBy = $row->processed_by ?? '';
                                                $received_from = '';
                                                if ($returnFlag == 1 && $appStatus != 'RET') {
                                                    $received_from = 'Applicant';
                                                } elseif ($processedBy === 'S' || $processedBy === 'S2') {
                                                    $received_from = 'Supervisor';
                                                } elseif ($processedBy === 'A') {
                                                    $received_from = 'Accountant';
                                                } elseif ($processedBy === 'SE') {
                                                    $received_from = 'Secretary';
                                                } elseif ($processedBy === 'PR') {
                                                    $received_from = 'President';
                                                }

                                                $pending_with = '';
                                                $showResubmittedRibbon = false;
                                                if ($returnFlag == 1 && $appStatus == 'RET') {
                                                    $pending_with = 'Applicant';
                                                } else {
                                                    $row_status = strtoupper($row->status ?? '');
                                                    $forwardRoleRaw = trim((string) ($row->latest_forward_role_name ?? ''));
                                                    $forwardNorm = strtolower($forwardRoleRaw);
                                                    if ($row_status === 'QU') {
                                                        $pending_with = 'Applicant';
                                                    } elseif ($forwardRoleRaw !== '') {
                                                        if (str_contains($forwardNorm, 'secretary')) {
                                                            $pending_with = 'Secretary';
                                                        } elseif (str_contains($forwardNorm, 'president')) {
                                                            $pending_with = 'President';
                                                        } elseif (str_contains($forwardNorm, 'accountant')) {
                                                            $pending_with = 'Accountant';
                                                        } elseif (str_contains($forwardNorm, 'supervisor')) {
                                                            $pending_with = 'Supervisor';
                                                        } else {
                                                            $pending_with = $forwardRoleRaw;
                                                        }
                                                    } elseif (empty($processedBy)) {
                                                        $pending_with = 'Supervisor';
                                                    } elseif ($processedBy === 'S' || $processedBy === 'S2') {
                                                        $pending_with = 'Accountant';
                                                    } elseif ($processedBy === 'A') {
                                                        $pending_with = 'Secretary';
                                                    } elseif ($processedBy === 'SE') {
                                                        $pending_with = 'President';
                                                    }

                                                    $showResubmittedRibbon = !empty($row->has_return_history)
                                                        && $row_status !== 'QU'
                                                        && \in_array($pending_with, ['Secretary', 'President'], true);
                                                }

                                                // SA/B/SB need their own routes (admin.applicants_detail_formsa / _formb / _formsb) when those rows are added.
                                                $detailUrl = empty($row->application_id) ? null : match (true) {
                                                    $fn === 'P' => route('admin.application_details_formp', ['applicant_id' => $row->application_id]),
                                                    $fn === 'A' => route('admin.applicants_detail_forma', ['applicant_id' => $row->application_id]),
                                                    in_array($fn, ['S', 'W', 'WH'], true) => route('admin.applicants_detail', ['applicant_id' => $row->application_id]),
                                                    default => null,
                                                };
                                            @endphp
                                            <tr>
                                                <td class="{{ $showResubmittedRibbon ? 'corner-ribbon-cell' : '' }}">
                                                    @if ($showResubmittedRibbon)
                                                        <span class="corner-ribbon-resubmitted">Resubmitted</span>
                                                    @endif
                                                    <span class="sno-num-inprog">{{ $loop->iteration }}</span>
                                                </td>
                                                <td>
                                                    @if ($detailUrl)
                                                        <a href="{{ $detailUrl }}">{{ $row->application_id }}</a>
                                                    @else
                                                        {{ $row->application_id }}
                                                    @endif
                                                    <a href="#" class="js-app-history" data-id="{{ $row->application_id }}" title="View Application History"><i class="fa fa-history" aria-hidden="true"></i></a>
                                                    @if ($returnFlag == 1 && $appStatus != 'RET')
                                                        <span class="badge badge-danger ml-1">Resubmitted</span>
                                                    @elseif ($returnFlag == 1 && $appStatus == 'RET')
                                                        <span class="badge badge-danger ml-1">Returned</span>
                                                    @endif
                                                </td>
                                                <td><span class="badge {{ $badge_class }}">{{ \App\Support\FormDisplayName::adminTitle($row->form_name, 'FORM ' . $row->form_name) }}</span></td>
                                                <td>{{ format_date_other($row->created_at) }}</td>
                                                <td>{{ $received_from }}</td>
                                                <td>{{ format_date_other($row->updated_at) }}</td>
                                                <td>{{ calculateDaysDifference($row->created_at) }} Days</td>
                                                <td>
                                                    @if ($pending_with === 'Applicant')
                                                        <span class="badge badge-warning">Applicant</span>
                                                    @else
                                                        {{ $pending_with }}
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @include('admin.include.footer')
    @include('admin.include.application_history_modal')
</div>
