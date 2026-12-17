<?php

namespace App\Services;

use App\Services\Competency\CompetencyCertificateService;
use App\Services\Competency\CompetencyMetaService;
use App\Services\Competency\CompetencyWorkflowService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Builds the admin "View Application History" payload: workflow events (oldest -> newest)
 * plus the issued certificate / licence summary for one application id.
 *
 * Families:
 *  - competency (S/W/WH/P): cc_form_*_meta, cc_workflow_*, cc_*_cert, cc_payments
 *  - contractor (A/SA/SB/B): ccl_forma_meta / tnelb_es{a,b}_applications / tnelb_eb_applications,
 *    tnelb_workflow_a, cl_forma_lic, payments
 *  - legacy: tnelb_application_tbl, tnelb_workflow (no certificate lookup)
 */
class ApplicationHistoryService
{
    public const FAMILY_COMPETENCY = 'competency';

    public const FAMILY_CONTRACTOR = 'contractor';

    public const FAMILY_LEGACY = 'legacy';

    /** Contractor application tables, probed in order. */
    private const CONTRACTOR_TABLES = [
        'ccl_forma_meta',
        'tnelb_esa_applications',
        'tnelb_esb_applications',
        'tnelb_eb_applications',
    ];

    private const LEGACY_TABLE = 'tnelb_application_tbl';

    private const DATE_FORMAT = 'd M Y, h:i A';

    public function __construct(
        private CompetencyMetaService $metaService,
        private CompetencyWorkflowService $workflowService,
        private CompetencyCertificateService $certificateService
    ) {}

    /**
     * certificate = the latest issued certificate across the chain, plus the application_id it belongs to.
     *
     * @return array{application_id: string, certificate: array<string, mixed>, chapters: list<array{application_id: string, appl_type: string, appl_type_label: string, summary: array<string, mixed>}>}|null
     *                                                                                                                   null when the application id is unknown
     */
    public function build(string $applicationId): ?array
    {
        $applicationId = trim($applicationId);
        if ($applicationId === '') {
            return null;
        }

        $resolved = $this->resolveApplication($applicationId);
        if ($resolved === null) {
            return null;
        }


        [$family, $metaTable, $meta] = $resolved;

        $current = $this->buildChapter($applicationId, $family, $metaTable, $meta);

        // Earlier applications this one was renewed/altered from (old_application), oldest first.
        $chapters = [];
        foreach ($this->ancestors($meta) as [$ancId, $ancFamily, $ancTable, $ancMeta]) {
            $chapters[] = $this->buildChapter($ancId, $ancFamily, $ancTable, $ancMeta);
        }

        // Latest issued certificate in the whole chain: the viewed application first, then the
        // earlier ones from newest to oldest. Tagged with the application it belongs to.
        $latestCertificate = $this->emptyCertificate() + ['application_id' => null];
        foreach (array_merge([$current], array_reverse($chapters)) as $chapter) {
            if (! empty($chapter['certificate']['issued'])) {
                $latestCertificate = $chapter['certificate'] + ['application_id' => $chapter['application_id']];
                break;
            }
        }

        

        // The latest certificate is returned once, at the top level; chapters don't repeat it.
        foreach ($chapters as &$chapter) {
            unset($chapter['certificate']);
        }
        unset($chapter);

        return [
            'application_id' => $applicationId,
            'certificate' => $latestCertificate,
            'chapters' => $chapters,
        ];
    }

    /**
     * @return array{application_id: string, appl_type: string, appl_type_label: string, summary: array<string, mixed>, approved_at: ?string, certificate: array<string, mixed>}
     */
    private function buildChapter(string $applicationId, string $family, string $metaTable, object $meta): array
    {
        $certificate = match ($family) {
            self::FAMILY_COMPETENCY => $this->competencyCertificate($applicationId, $this->competencyFormName($metaTable, $meta), $meta),
            self::FAMILY_CONTRACTOR => $this->contractorCertificate($applicationId, $meta),
            default => $this->emptyCertificate(),
        };

        $type = strtoupper(trim((string) data_get($meta, 'appl_type', '')));
        $events = $this->buildEvents($family, $metaTable, $applicationId, $meta);

        return [
            'application_id' => $applicationId,
            'appl_type' => $type,
            'appl_type_label' => match ($type) {
                'N' => 'New',
                'R' => 'Renewal',
                'D' => 'Digitisation',
                'A' => 'Alteration',
                default => $type,
            },
            'summary' => $this->summaryFor($events),
            // Date of approval = when the certificate row was created (date part of create_at); null if none issued.
            'approved_at' => ! empty($certificate['issued']) && ! empty($certificate['create_at'])
                ? trim(explode(',', (string) $certificate['create_at'])[0])
                : null,
            'certificate' => $certificate,
        ];
    }

    /**
     * Header/summary block for one application.
     *
     * @param  list<array<string, mixed>>  $events
     * @return array{applied_at: ?string, status_label: ?string}
     */
    private function summaryFor(array $events): array
    {
        // The first event is the original submission; its "d M Y, h:i A" date -> date part only.
        $first = $events[0]['date'] ?? null;
        $last = $events === [] ? null : ($events[array_key_last($events)]['status_label'] ?? null);

        return [
            'applied_at' => $first ? trim(explode(',', (string) $first)[0]) : null,
            'status_label' => $last,
        ];
    }

    /**
     * Walk up old_application links (cycle- and depth-guarded). Oldest first, current excluded.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: object}>
     */
    private function ancestors(object $meta): array
    {
        $chain = [];
        $seen = [trim((string) data_get($meta, 'application_id', '')) => true];
        $parentId = trim((string) data_get($meta, 'old_application', ''));

        while ($parentId !== '' && ! isset($seen[$parentId]) && count($chain) < 10) {
            $seen[$parentId] = true;
            $resolved = $this->resolveApplication($parentId);
            if ($resolved === null) {
                break;
            }
            [$family, $table, $row] = $resolved;
            array_unshift($chain, [$parentId, $family, $table, $row]);
            $parentId = trim((string) data_get($row, 'old_application', ''));
        }
        

        return $chain;
    }

    /**
     * @return array{0: string, 1: string, 2: object}|null [family, metaTable, metaRow]
     */
    public function resolveApplication(string $applicationId): ?array
    {
        $metaTable = $this->metaService->metaTableForApplicationId($applicationId);
        if ($metaTable !== null) {
            $meta = DB::table($metaTable)->where('application_id', $applicationId)->first();
            if ($meta) {
                return [self::FAMILY_COMPETENCY, $metaTable, $meta];
            }
        }

        foreach (self::CONTRACTOR_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $meta = DB::table($table)->where('application_id', $applicationId)->first();
            if ($meta) {
                return [self::FAMILY_CONTRACTOR, $table, $meta];
            }
        }

        if (Schema::hasTable(self::LEGACY_TABLE)) {
            $meta = DB::table(self::LEGACY_TABLE)->where('application_id', $applicationId)->first();
            if ($meta) {
                return [self::FAMILY_LEGACY, self::LEGACY_TABLE, $meta];
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildEvents(string $family, string $metaTable, string $applicationId, object $meta): array
    {
        $rows = $this->workflowRows($family, $metaTable, $applicationId, $meta);


        $events = [];
        $hasSubmission = false;
        foreach ($rows as $row) {
            $code = strtoupper(trim((string) data_get($row, 'appl_status', '')));
            if ($code === 'P') {
                $hasSubmission = true;
            }
            $events[] = $this->mapEvent($row, $code);
        }

        // if (! $hasSubmission) {
        //     array_unshift($events, [
        //         'date' => $this->formatDateTime($this->submittedAt($meta, $rows->first())),
        //         'status_code' => 'P',
        //         'status_label' => 'Submitted',
        //         'performed_by' => 'Applicant',
        //         'role' => 'Applicant',
        //         'remarks' => null,
        //     ]);
        // }

        return $events;
    }

    /**
     * Original submission time. submitted_date / dt_submit are overwritten on resubmission, so when
     * they postdate the first workflow row fall back to the row's created_at (or the first row's time).
     */
    private function submittedAt(object $meta, ?object $firstRow): mixed
    {
        $submitted = data_get($meta, 'submitted_date') ?: data_get($meta, 'dt_submit');
        $created = data_get($meta, 'created_at');
        $firstAt = $firstRow ? data_get($firstRow, 'created_at') : null;

        if (! $firstAt) {
            return $submitted ?: $created;
        }

        try {
            $first = Carbon::parse($firstAt);
            foreach ([$submitted, $created] as $candidate) {
                if ($candidate && Carbon::parse($candidate)->lte($first)) {
                    return $candidate;
                }
            }
        } catch (\Throwable) {
            return $submitted ?: $created;
        }

        return $firstAt;
    }

    /**
     * Workflow rows ordered oldest -> newest.
     */
    private function workflowRows(string $family, string $metaTable, string $applicationId, object $meta): Collection
    {
        if ($family === self::FAMILY_COMPETENCY) {
            $formName = $this->competencyFormName($metaTable, $meta);
            if ($formName === null || ! $this->workflowService->supportsForm($formName)) {
                return collect();
            }

            $rows = $this->workflowService->historyForApplication($formName, $applicationId)
                ->map(fn ($model) => (object) $model->getAttributes())
                ->reverse()
                ->values();

            return $this->workflowService->hydrateProcessedByForDisplay(
                $rows,
                $this->workflowService->tableForForm($formName)
            );
        }

        $table = $family === self::FAMILY_CONTRACTOR ? 'tnelb_workflow_a' : 'tnelb_workflow';
        if (! Schema::hasTable($table)) {
            return collect();
        }

        return DB::table($table)
            ->where('application_id', $applicationId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    private function competencyFormName(string $metaTable, object $meta): ?string
    {
        $fromTable = array_search($metaTable, CompetencyMetaService::FORM_META_TABLES, true);
        if ($fromTable !== false) {
            return (string) $fromTable;
        }

        $formName = strtoupper(trim((string) data_get($meta, 'form_name', '')));

        return $formName !== '' ? $formName : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEvent(object $row, string $code): array
    {
        $processedBy = trim((string) data_get($row, 'processed_by', ''));
        $role = $this->roleLabel($processedBy);

        $label = $this->statusLabel($code, $processedBy);

        $performedBy = data_get($row, 'performed_by_name');
        if (! is_string($performedBy) || trim($performedBy) === '') {
            $performedBy = $role;
        }

        return [
            'date' => $this->formatDateTime(data_get($row, 'created_at')),
            'status_code' => $code !== '' ? $code : null,
            'status_label' => $label,
            'performed_by' => $performedBy !== '' ? $performedBy : null,
            'role' => $role !== '' ? $role : null,
            'remarks' => $this->remarksFor($row, $code),
        ];
    }

    /**
     * Role-code labels; kept in sync with resources/views/admin/include/workflow_timeline.blade.php.
     */
    private function roleLabel(?string $processedBy): string
    {
        $processedBy = trim((string) $processedBy);

        return match ($processedBy) {
            'SE' => 'Secretary',
            'PR' => 'President',
            'S', 'S2' => 'Supervisor',
            'A', 'AC', 'AS' => 'Assistant Secretary',
            'AP' => 'Applicant',
            'Assistant Secretary' => 'Assistant Secretary',
            default => $processedBy,
        };
    }

    private function statusLabel(string $code, string $processedBy): string
    {
        if ($code === 'RE' && $processedBy === 'AP') {
            return 'Resubmitted by Applicant';
        }

        if ($code === 'QU' && in_array($processedBy, ['SE', 'PR'], true)) {
            return 'Returned to Applicant';
        }

        return match ($code) {
            'P' => 'Submitted',
            'F' => 'Forwarded',
            'RF' => 'Forwarded (after resubmission)',
            'QU' => 'Query raised',
            'RE', 'PRE', 'RET' => 'Returned',
            'A' => 'Approved',
            'R', 'RJ' => 'Rejected',
            '' => 'Processed',
            default => 'Processed',
        };
    }

    private function remarksFor(object $row, string $code): ?string
    {
        $parts = [];

        if (in_array($code, ['R', 'RJ'], true)) {
            $parts[] = $this->stringify(data_get($row, 'reject_reason'));
        }

        $parts[] = $this->stringify(data_get($row, 'remarks'));
        $parts[] = $this->stringify(data_get($row, 'return_reason'));
        $parts[] = $this->stringify(data_get($row, 'remarks_return'));

        $parts = array_values(array_unique(array_filter($parts, static fn ($p) => $p !== null && $p !== '')));

        return $parts !== [] ? implode(' | ', $parts) : null;
    }

    /**
     * Normalise text / JSON-encoded list columns (reject_reason is stored as JSON in places).
     */
    private function stringify(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed !== '' && ($trimmed[0] === '[' || $trimmed[0] === '{')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                } else {
                    return $trimmed;
                }
            } else {
                return $trimmed;
            }
        }

        if (is_array($value)) {
            $flat = [];
            array_walk_recursive($value, static function ($item) use (&$flat) {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $flat[] = trim((string) $item);
                }
            });

            return $flat !== [] ? implode(', ', $flat) : null;
        }

        return is_scalar($value) ? trim((string) $value) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function competencyCertificate(string $applicationId, ?string $formName, object $meta): array
    {
        $cert = $this->certificateService->findByApplicationId($applicationId, $formName);
        if (! $cert) {
            return $this->emptyCertificate();
        }

        // QC / QSC holders: is this certificate currently used as staff by any contractor with a valid licence?
        $qc = (int) data_get($cert, 'qc', 0) === 1;
        $qsc = (int) data_get($cert, 'qsc', 0) === 1;

        return [
            'issued' => true,
            'certificate_no' => $cert->certificate_no ?: null,
            'issue_date' => $this->formatDate($cert->dateof_issue ?? null),
            'valid_from' => $this->formatDate(data_get($cert, 'valid_from')),
            'valid_to' => $this->formatDate(data_get($cert, 'valid_to')),
            'create_at' => $this->formatDateTime(data_get($cert, 'created_at')),
            'isActiveCert' => $this->isStillValid(data_get($cert, 'valid_to')),
            'active_contractors' => ($qc || $qsc) ? $this->activeContractors((string) $cert->certificate_no) : [],
        ];
    }

    /**
     * Contractor applications that list this competency certificate as staff (cl_staff_detail_adminstore)
     * and hold a licence that has not expired (cl_forma_lic.valid_to today or later).
     *
     * @return list<array{application_id: string, license_number: ?string, valid_to: ?string}>
     */
    private function activeContractors(string $certificateNo): array
    {

        $certificateNo = trim($certificateNo);
        if ($certificateNo === '') {
            return [];
        }

        $row = DB::table('cl_staff_tbl as s')
        ->join('cl_forma_lic as l', 'l.application_id', '=', 's.application_id')
        ->where('s.staff_cc_no', $certificateNo)
        ->where('s.staff_status', 'A')
        ->whereDate('l.valid_to', '>=', Carbon::today()->toDateString())
        ->orderByDesc('l.created_at')
        ->first(['s.application_id', 'l.license_number', 'l.dateof_issue', 'l.valid_from', 'l.valid_to']);

        return $row ? [
            'application_id' => (string) $row->application_id,
            'license_number' => $row->license_number ?: null,
            'dateofissue'    => $this->formatDate($row->dateof_issue),
            'valid_from'     => $this->formatDate($row->valid_from),
            'valid_to'       => $this->formatDate($row->valid_to),
        ] : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function contractorCertificate(string $applicationId, object $meta): array
    {
        if (! Schema::hasTable('cl_forma_lic')) {
            return $this->emptyCertificate();
        }

        $licence = DB::table('cl_forma_lic')
            ->where('application_id', $applicationId)
            ->orderByDesc('id')
            ->first();
        if (! $licence) {
            return $this->emptyCertificate();
        }

        // streamStoredLicenceA serves cert_pdf (en, default) and lic_pdf (ta).
        $hasPdf = trim((string) data_get($licence, 'cert_pdf', '')) !== ''
            || trim((string) data_get($licence, 'lic_pdf', '')) !== '';

        return [
            'issued' => true,
            'number' => data_get($licence, 'license_number') ?: null,
            'issue_date' => $this->formatDate(data_get($licence, 'dateof_issue')),
            'issued_to' => $this->applicantName($meta),
            'valid_from' => $this->formatDate(data_get($licence, 'valid_from')),
            'valid_to' => $this->formatDate(data_get($licence, 'valid_to')),
            'create_at' => $this->formatDateTime(data_get($licence, 'created_at')),
            'url' => $hasPdf ? route('admin.licencepdf_cl.stored', ['application_id' => $applicationId]) : null,
        ];
    }

    /**
     * @return array{issued: false, number: null, issue_date: null, issued_to: null, valid_from: null, valid_to: null, url: null}
     */
    private function emptyCertificate(): array
    {
        return [
            'issued' => false,
            'number' => null,
            'issue_date' => null,
            'issued_to' => null,
            'qc' => false,
            'qsc' => false,
            'active_contractors' => [],
            'valid_from' => null,
            'valid_to' => null,
            'url' => null,
        ];
    }

    private function applicantName(object $meta): ?string
    {
        $name = trim((string) data_get($meta, 'applicant_name', ''));

        return $name !== '' ? $name : null;
    }

    /**
     * True while the validity date has not passed (the last day itself still counts); null when unknown.
     */
    private function isStillValid(mixed $validTo): ?bool
    {
        if ($validTo === null || $validTo === '') {
            return null;
        }

        try {
            return Carbon::parse($validTo)->endOfDay()->greaterThanOrEqualTo(Carbon::now());
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatDateTime(mixed $value): ?string
    {
        return $this->formatWith($value, self::DATE_FORMAT);
    }

    private function formatDate(mixed $value): ?string
    {
        return $this->formatWith($value, 'd M Y');
    }

    private function formatWith(mixed $value, string $format): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format($format);
        } catch (\Throwable) {
            Log::warning('ApplicationHistoryService: unparsable date', ['value' => $value]);

            return null;
        }
    }
}
