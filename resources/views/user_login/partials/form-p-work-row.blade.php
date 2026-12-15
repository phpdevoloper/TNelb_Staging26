{{--
    Form P — one Power Station row (New, Renewal, Digitisation, Edit / Returned).
    Keep in step with formPWorkRowHtml() in public/assets/js/form_p_script.js (rows added in the browser).

    Params:
      $exp           cc_exp row or null for a blank row
      $rowIndex      0-based position (indexes work_document[i] / work_relieving_letter[i])
      $showSerial    render the S.No cell (matches the table header)
      $rowClass      extra classes on the <tr>      (e.g. 'fp-old-row')
      $rowAttrs      raw attributes on the <tr>     (e.g. 'data-old-row="1"')
      $formPAppPk    application pk list for competency_document_url()
      $altExisting   Alteration page: row is carried over from the certificate (frozen until "Edit work")
--}}
@php
    $exp = $exp ?? null;
    $hasRow = $exp !== null;
    $rowIndex = (int) ($rowIndex ?? 0);
    $showSerial = $showSerial ?? true;
    $rowClass = trim((string) ($rowClass ?? ''));
    $rowAttrs = (string) ($rowAttrs ?? '');
    $altExisting = ! empty($altExisting);
    if ($altExisting) {
        $rowClass = trim($rowClass.' fs-alt-existing-work');
    }
    $pk = $formPAppPk ?? null;
    $workFrom = ($hasRow && ! empty($exp->from_date)) ? \Carbon\Carbon::parse($exp->from_date)->format('Y-m-d') : '';
    $workTo = ($hasRow && ! empty($exp->to_date)) ? \Carbon\Carbon::parse($exp->to_date)->format('Y-m-d') : '';
    $isTill = $hasRow && (int) ($exp->work_to_till_date ?? 0) === 1;
    $workTotal = $hasRow ? ($exp->total_exp ?? $exp->experience ?? '') : '';
    $supportDoc = $hasRow ? trim((string) ($exp->support_document ?? $exp->upload_document ?? '')) : '';
    $relieveDoc = $hasRow ? trim((string) ($exp->releive_document ?? $exp->relieve_document ?? '')) : '';
    $expId = $hasRow ? (int) ($exp->id ?? $exp->exp_id ?? 0) : 0;
@endphp
<tr class="work-fields text-center {{ $rowClass }}" {!! $rowAttrs !!}>
    @if ($showSerial)
        <td class="work-serial">{{ $rowIndex + 1 }}</td>
    @endif
    <td>
        <input autocomplete="off" class="form-control" name="work_level[]" type="text" maxlength="80" value="{{ $hasRow ? ($exp->company_name ?? $exp->emp_cate ?? '') : '' }}">
    </td>
    <td>
        <input type="date" class="form-control work-date-from" name="work_date_from[]" value="{{ $workFrom }}">
    </td>
    <td>
        <input type="date" class="form-control work-date-to" name="work_date_to[]" value="{{ $workTo }}" @if ($isTill) readonly @endif>
        <label class="fp-till-toggle">
            <input type="checkbox" class="work-date-till" {{ $isTill ? 'checked' : '' }}>
            <span>Till date (currently working)</span>
        </label>
        <input type="hidden" class="work-date-till-hidden" name="work_to_till_date[]" value="{{ $isTill ? '1' : '0' }}">
    </td>
    <td>
        @include('user_login.partials.form-p-ymd')
        <input type="hidden" class="work-experience-total-hidden" name="work_experience_total[]" value="{{ $workTotal }}">
        <input type="hidden" name="experience[]" class="experience-sync" value="{{ $hasRow ? ($exp->experience ?? $exp->total_exp ?? '') : '' }}">
    </td>
    <td>
        <input autocomplete="off" class="form-control" name="designation[]" type="text" maxlength="80" value="{{ $hasRow ? ($exp->designation ?? '') : '' }}">
    </td>
    {{-- Appointment / Experience letter etc. --}}
    <td>
        @if ($supportDoc !== '')
            <div class="fs-doc-existing work-doc-existing">
                <a href="{{ competency_document_url($supportDoc, 'experience', $expId, 'experience_doc', [$pk]) }}" target="_blank" rel="noopener">
                    <i class="fa fa-file-pdf-o"></i> View
                </a>
                <button type="button" class="btn-tbl-remove remove-work-doc py-1 px-2">Remove</button>
            </div>
        @else
            <input class="form-control work-doc-file" name="work_document[{{ $rowIndex }}]" type="file" accept=".pdf,application/pdf">
        @endif
    </td>
    {{-- Relieving Letter / Self-Relieving --}}
    <td>
        @if ($relieveDoc !== '')
            <div class="fs-doc-existing work-relieve-existing">
                <a href="{{ competency_document_url($relieveDoc, 'experience', $expId, 'relieving_doc', [$pk]) }}" target="_blank" rel="noopener">
                    <i class="fa fa-file-pdf-o"></i> View
                </a>
                <button type="button" class="btn-tbl-remove remove-work-relieve py-1 px-2">Remove</button>
            </div>
        @else
            <input class="form-control work-relieve-file" name="work_relieving_letter[{{ $rowIndex }}]" type="file" accept=".pdf,application/pdf">
        @endif
        <small class="file-limit work-relieve-note"></small>
    </td>
    <td class="text-center p-1">
        <div class="form-s-actions-stack">
            @if ($expId > 0)
                <button type="button" class="btn-tbl-remove remove-work remove_exp py-1 px-2" data-exp_id="{{ $expId }}" data-url="{{ route('delete_experience') }}" title="Remove row">
                    <i class="fa fa-trash-o"></i>
                </button>
            @else
                <button type="button" class="btn-tbl-remove remove-work py-1 px-2" title="Remove row"><i class="fa fa-trash-o"></i></button>
            @endif
        </div>
        <input type="hidden" name="work_id[]" value="{{ $expId > 0 ? $expId : '' }}">
        <input type="hidden" name="existing_work_document[]" value="{{ $supportDoc }}">
        <input type="hidden" name="existing_work_relieving_document[]" value="{{ $relieveDoc }}">
        <input type="hidden" name="removed_document_work[]" value="0" class="removed-document-work">
        <input type="hidden" name="removed_document_work_relieving[]" value="0" class="removed-document-work-relieving">
        @if ($altExisting)
            <input type="hidden" name="fs_alt_existing_work[]" value="1">
        @endif
    </td>
</tr>
