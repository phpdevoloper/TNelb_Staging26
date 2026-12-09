@extends('document-version.layout')

@section('title', 'CC Inspect — Application Data')

@section('content')


<h4 class="page-title mb-3"><i class="fa fa-search mr-2"></i>Check mapped licence of QC and QSC</h4>


<div class="card shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('document-version.sample.scc-check') }}" class="form-inline flex-wrap">
            <label class="mr-2 mb-2" for="certificate_type">Certificate Type</label>
            <select class="form-control form-control-sm mr-2 mb-2" id="certificate_type" name="certificate_type"
                    style="min-width: 22rem;" required>
                    <option value="">Select Certificate Type</option>
                    <option value="C" @selected(($certificate_type ?? '') === 'C')>Certificate C</option>
                    <option value="B" @selected(($certificate_type ?? '') === 'B')>Certificate B</option>
                    <option value="H" @selected(($certificate_type ?? '') === 'H')>Certificate H</option>
            </select>
            <label class="mr-2 mb-2" for="certificate_id">Certificate ID</label>
            <input type="text" class="form-control form-control-sm mr-2 mb-2" id="certificate_id" name="certificate_id"
                   value="{{ $certificate_no ?? '' }}" placeholder="e.g. CC20260000001 or LEA20260000001" style="min-width: 22rem;" required>
            <button type="submit" class="btn btn-primary btn-sm mb-2">
                <i class="fa fa-search mr-1"></i> Show
            </button>
        </form>
    </div>
</div>

@if(!empty($error))
    <div class="alert alert-warning">{{ $error }}</div>
@endif

@if(!empty($certificate_data))
<div class="card shadow-sm mb-3">
    <div class="card-header">Certificate</div>
    <table class="table table-sm table-dv mb-0">
        <tbody>
            <tr><th style="width:14rem">Certificate No</th><td>{{ $certificate_data->certificate_no }}</td></tr>
            <tr><th>Created</th><td>{{ $certificate_data->created_at }}</td></tr>
        </tbody>
    </table>
</div>
@endif

@if(!empty($staff))
<div class="card shadow-sm mb-3">
    <div class="card-header">Mapped contractor (latest active staff record)</div>
    <table class="table table-sm table-dv mb-0">
        <tbody>
            <tr class="table-info"><th style="width:14rem">Mapped licence no</th>
                <td><strong>{{ $licence->license_number ?? 'Not found for this application' }}</strong></td></tr>
            <tr><th style="width:14rem">Application ID</th><td>{{ $staff->application_id }}</td></tr>
            <tr><th>Login ID</th><td>{{ $staff->login_id }}</td></tr>
            <tr><th>Staff name</th><td>{{ $staff->staff_name }}</td></tr>
            <tr><th>Designation</th><td>{{ $staff->staff_designation }}</td></tr>
            <tr><th>CC validity</th><td>{{ optional($staff->staff_cc_validity_from)->format('d-m-Y') }} to {{ optional($staff->staff_cc_validity_to)->format('d-m-Y') }}</td></tr>
        </tbody>
    </table>
</div>
@endif

@if(!empty($licence))
<div class="card shadow-sm mb-3">
    <div class="card-header">Contractor licence</div>
    <table class="table table-sm table-dv mb-0">
        <tbody>
            <tr><th style="width:14rem">Licence number</th><td>{{ $licence->license_number }}</td></tr>
            <tr><th>Status</th><td>{{ $licence->lic_status }}</td></tr>
            <tr><th>Issued</th><td>{{ optional($licence->dateof_issue)->format('d-m-Y') }}</td></tr>
            <tr><th>Valid</th><td>{{ optional($licence->valid_from)->format('d-m-Y') }} to {{ optional($licence->valid_to)->format('d-m-Y') }}</td></tr>
        </tbody>
    </table>
</div>
@endif

@endsection

@push('styles')
<style>
    .nav-tabs .nav-link { color: var(--tnelb-primary); }
    .nav-tabs .nav-link.active { font-weight: 600; color: var(--tnelb-primary); }
    .table-dv tbody th { background: #f8f9fa; font-weight: 600; }
</style>
@endpush
