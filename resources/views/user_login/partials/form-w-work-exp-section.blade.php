{{-- Form W work-experience section. Mirrors Form S but the summary table omits Nature of Work, Voltage Level and Transformer (kVA). --}}
@php
    $exp_details = $exp_details ?? collect();
    $showBoardMemberEmploymentType = $showBoardMemberEmploymentType ?? false;
    $workContainerId = $workContainerId ?? 'work-container';
    $workAddBtnId = $workAddBtnId ?? 'work-exp-add-btn';
    $workRowCountId = $workRowCountId ?? 'work-exp-row-count';
    $workSummaryTbodyId = $workSummaryTbodyId ?? 'work-exp-summary-tbody';
    $workMaxRows = (int) ($workMaxRows ?? 3);
    $workMinRows = (int) ($workMinRows ?? 1);
    $workPart = $workPart ?? 'all';
    $defaultTillDate = !empty($defaultTillDate);
    $showSummaryPanel = $showSummaryPanel ?? true;
    $showAddRow = $showAddRow ?? true;
    $hideDuration = !empty($hideDuration);
    $hideDates = !empty($hideDates) || $workPart === 'current';
    $hideRemoveButton = !empty($hideRemoveButton);
    $hideBoardPanelNote = !empty($hideBoardPanelNote);
    $useBootstrapGrid = !empty($useBootstrapGrid);
    $hideUploadWhenDocExists = !empty($hideUploadWhenDocExists);
    $isAlterationMode = !empty($isAlterationMode);
    $lockExistingRows = !empty($lockExistingRows) || $isAlterationMode;
    // Opt-in (default off): lock only rows flagged ->is_old_row (copied from the previous certificate).
    $lockOldRowsOnly = !empty($lockOldRowsOnly);
    $contractorDetails = $contractorDetails ?? null;
@endphp
<div class="work-exp-wrap" data-work-part="{{ $workPart }}">
    @if ($showAddRow && !empty($showDigitizationNote))
    <div class="work-exp-digitization-note" style="margin-bottom:.5rem;">
        <div style="font-size:.85rem;font-weight:600;color:#1f3b63;">Work experience from past to present order should be added one by one using add rows</div>
        <div style="font-size:.8rem;color:#5a7299;">கடந்த காலத்திலிருந்து தற்போதைய காலம் வரையிலான பணிஅனுபவத்தை, Add rows வசதியைப் பயன்படுத்தி ஒவ்வொன்றாகச் சேர்க்கவும்</div>
    </div>
    @endif
    @if ($showAddRow)
    <div class="work-exp-section-bar" role="region" aria-label="Work experience actions">
        <button type="button"
            class="work-exp-add-btn add-more-work"
            id="{{ $workAddBtnId }}"
            data-work-container="{{ $workContainerId }}"
            data-max-rows="{{ $workMaxRows }}"
            title="Add a work experience entry">
            <i class="fa fa-plus"></i>
            <span>Add row</span>
            <span class="work-exp-row-count" id="{{ $workRowCountId }}">(0/{{ $workMaxRows }})</span>
        </button>
    </div>
    @endif

    @if ($showSummaryPanel)
        <div class="work-exp-summary-panel" id="work-exp-summary-panel-{{ $workPart }}" aria-live="polite">
            <div class="wx-order-card">
                <div class="wx-summary-table-wrap">
                    <table class="wx-summary-table">
                        <thead>
                            <tr>
                                <th class="wx-summary-th-sno">S.No</th>
                                <th>Employment Type</th>
                                <th class="wx-summary-th-org"><span class="wx-th-stack-line">Organisation &amp;</span><span class="wx-th-stack-line">Address</span></th>
                                <th>Designation</th>
                                <th class="wx-summary-th-total-exp">Total<br>Experience</th>
                                <th>Attachment</th>
                                <th class="wx-summary-th-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="{{ $workSummaryTbodyId }}"></tbody>
                        <tfoot class="wx-overall-exp-tfoot" hidden>
                            <tr class="wx-overall-exp-row">
                                <td colspan="4" class="wx-overall-exp-label-cell text-end">
                                    <span class="wx-overall-exp-label">Total Experience</span>
                                </td>
                                <td class="work-row-summary-period">
                                    <div class="wx-period-box wx-period-box--overall">
                                        <div class="wx-period-duration">
                                            <div class="wx-period-dur-cell">
                                                <span class="wx-period-dur-num wx-overall-y">0</span>
                                                <span class="wx-period-dur-lbl">Years</span>
                                            </div>
                                            <div class="wx-period-dur-cell">
                                                <span class="wx-period-dur-num wx-overall-m">0</span>
                                                <span class="wx-period-dur-lbl">Months</span>
                                            </div>
                                            <div class="wx-period-dur-cell">
                                                <span class="wx-period-dur-num wx-overall-d">0</span>
                                                <span class="wx-period-dur-lbl">Days</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="work-rows js-work-container"
        id="{{ $workContainerId }}"
        data-work-part="{{ $workPart }}"
        data-min-rows="{{ $workMinRows }}"
        data-max-rows="{{ $workMaxRows }}">
        @if ($exp_details->isNotEmpty())
            @foreach ($exp_details as $index => $expRow)
                @php
                    $rowIsOld = $lockOldRowsOnly && !empty(data_get($expRow, 'is_old_row'));
                    // An old row that has a blank required value cannot be fixed if locked, so it stays fully editable.
                    if ($rowIsOld) {
                        $blankOrg = trim((string) (data_get($expRow, 'org_name') ?: data_get($expRow, 'company_name') ?: data_get($expRow, 'emp_cate'))) === '';
                        $rowIsOld = ! ($blankOrg
                            || trim((string) data_get($expRow, 'org_address')) === ''
                            || trim((string) data_get($expRow, 'designation')) === ''
                            || trim((string) data_get($expRow, 'from_date')) === '');
                    }
                    $rowLocked = $lockExistingRows || $rowIsOld;
                @endphp
                @include('user_login.partials.form-w-work-exp-row', [
                    'expRow' => $expRow,
                    'rowIndex' => $index,
                    'workPart' => $workPart,
                    'showSummaryPanel' => $showSummaryPanel,
                    'showBoardMemberEmploymentType' => $showBoardMemberEmploymentType,
                    'defaultTillDate' => $defaultTillDate,
                    'hideDuration' => $hideDuration,
                    'hideDates' => $hideDates,
                    'hideRemoveButton' => $hideRemoveButton,
                    'hideBoardPanelNote' => $hideBoardPanelNote,
                    'useBootstrapGrid' => $useBootstrapGrid,
                    'hideUploadWhenDocExists' => $hideUploadWhenDocExists,
                    'isAlterationMode' => $isAlterationMode,
                    'lockExistingRows' => $rowLocked,
                    'alterationExistingRow' => $rowLocked && $expRow,
                    'disableMirrors' => $rowIsOld,
                    'contractorDetails' => $contractorDetails,
                    'workFormName' => $workFormName ?? null,
                ])
            @endforeach
        @elseif ($workMinRows > 0)
            @for ($index = 0; $index < $workMinRows; $index++)
                @include('user_login.partials.form-w-work-exp-row', [
                    'expRow' => null,
                    'rowIndex' => $index,
                    'workPart' => $workPart,
                    'showSummaryPanel' => $showSummaryPanel,
                    'showBoardMemberEmploymentType' => $showBoardMemberEmploymentType,
                    'defaultTillDate' => $defaultTillDate,
                    'hideDuration' => $hideDuration,
                    'hideDates' => $hideDates,
                    'hideRemoveButton' => $hideRemoveButton,
                    'hideBoardPanelNote' => $hideBoardPanelNote,
                    'useBootstrapGrid' => $useBootstrapGrid,
                    'hideUploadWhenDocExists' => $hideUploadWhenDocExists,
                    'isAlterationMode' => $isAlterationMode,
                    'alterationExistingRow' => false,
                    'contractorDetails' => $contractorDetails,
                    'workFormName' => $workFormName ?? null,
                ])
            @endfor
        @endif
    </div>

    <div id="work-exp-total-msg-{{ $workPart }}" class="work-exp-total-msg-wrap" aria-live="polite"></div>
</div>
