<?php

namespace App\Http\Controllers\Admin;

use App\Services\FormS\FormSAlterationService;
use Illuminate\Support\Facades\DB;
use App\Models\Admin\SupervisorModel;
use App\Models\Tnelb_CC_Digitization;
use App\Models\CC_Digitisation_Map;
use App\Models\CC_Checklist_applicant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use App\Helpers\RoleHelper;
use App\Http\Controllers\SMSTemplateController;
use App\Models\Admin\cl_officers_digichange_logs;

use App\Models\Admin\WorkflowA;
use App\Models\CC_Forms_cert;
use App\Models\CC_Forms_Meta;
use App\Models\Cl_Checklist_applicant;
use App\Models\EA_Application_model;
use App\Models\TnelbApplicantPhoto;
use App\Models\TnelbApplicantsSign;
use App\Models\TnelbAppsInstitute;
use App\Services\Competency\AlterationContractorUnmapService;
use App\Services\Competency\ChecklistCompleteness;
use App\Services\Competency\CompetencyAdminQueryService;
use App\Services\Competency\CompetencyApplicationService;
use App\Services\Competency\CompetencyQcQscService;
use App\Services\Competency\CompetencyCertificateService;
use App\Services\Competency\CompetencyDocumentReviewService;
use App\Services\Competency\CompetencyDocumentSupport;
use App\Services\Competency\CompetencyMetaService;
use App\Services\Competency\CompetencyWorkflowService;
use App\Services\Competency\FormPSchema;
use App\Services\FormS\FormSProofDocumentService;
use App\Services\SMSTemplateService;
use Illuminate\Support\Facades\Schema;


use Carbon\Carbon;
use Illuminate\Validation\Rules\Exists;

use function PHPUnit\Framework\isNull;

class SupervisorController extends Controller
{
    protected $today, $dbNow, $digitisationModel;
    public function __construct()
    {
        $this->today = Carbon::today()->toDateString();
        $this->dbNow  = DB::selectOne("SELECT date_trunc('second', NOW()::timestamp) AS db_now")->db_now;
        $this->digitisationModel = new CC_Digitisation_Map();
    }

    public function index()
    {
        $userFormID = (int) Auth::user()->form_id;
        $ccAdminQuery = app(CompetencyAdminQueryService::class);

        if ($ccAdminQuery->isCcMetaFormId($userFormID)) {
            $metaTable = app(CompetencyMetaService::class)->tableForFormId($userFormID);
            $applications = DB::table($metaTable ?? 'cc_form_s_meta')
                ->select('*')
                ->get();
        } else {
            $applications = DB::table('tnelb_application_tbl')
                ->where('form_id', $userFormID)
                ->select('*')
                ->get();
        }

        return view('admin.dashboards.supervisor', compact('applications'));
    }
    // QSC/QC updation--------------
    public function updateQcQsc(Request $request)
    {
        $applicationId = $request->application_id;
        $payload = [
            'qc' => $request->qc,
            'qsc' => $request->qsc,
            'updated_at' => now(),
        ];

        if (CC_Forms_Meta::where('application_id', $applicationId)->exists()) {
            CC_Forms_Meta::where('application_id', $applicationId)->update($payload);
        } else {
            $metaTable = app(CompetencyMetaService::class)->metaTableForApplicationId($applicationId);
            if ($metaTable) {
                DB::table($metaTable)->where('application_id', $applicationId)->update($payload);
            } else {
                DB::table('tnelb_application_tbl')
                    ->where('application_id', $applicationId)
                    ->update($payload);
            }
        }

        $this->syncAlterationParentQcQsc($applicationId, $payload);

        return response()->json([
            'status' => true,
            'message' => 'Updated successfully'
        ]);
    }


    public function view_applications(Request $request)
    {


        $staff = Auth::user();

        if (!$staff) {
            return abort(403, 'Unauthorized');
        }

        $selectedFormId = (int) ($request->input('form_id') ?? $staff->form_id);
        if ($selectedFormId <= 0) {
            return view('admin.supervisor.view', [
                'workflows' => collect(),
                'new_applications' => collect(),
                'renewal' => collect(),
                'returned_applications' => collect(),
                'is_completed_list' => true,
            ]);
        }

        $formPLicenceId = (int) DB::table('mst_licences')->where('cert_licence_code', 'P')->value('id');
        if ($formPLicenceId > 0 && $selectedFormId === $formPLicenceId) {
            $selectedFormId = FormPSchema::FORM_ID;
        }


        $requestedType = strtoupper((string) $request->input('form_type', ''));
        $applTypeFilter = in_array($requestedType, ['N', 'R', 'D', 'A'], true) ? $requestedType : null;

        $ccAdminQuery = app(CompetencyAdminQueryService::class);
        if ($ccAdminQuery->isCcMetaFormId($selectedFormId)) {
            $roleLevel = (int) (optional($staff->role)->role_level ?? 0);
            $roleId = (int) ($staff->roles_id ?? 0);
            $isSupervisorRole = ($roleLevel === 1) || in_array($staff->name ?? '', ['Supervisor', 'Supervisor2'], true);

            if ($isSupervisorRole) {
                $workflows = $ccAdminQuery->supervisorPendingApplications($selectedFormId, $applTypeFilter, $staff);
                $returned_applications = $ccAdminQuery->supervisorReturnedApplications($selectedFormId, $applTypeFilter);
            } else {
                $previousProcessedBy = match ($roleLevel) {
                    2 => ['S', 'S2'],
                    3 => ['A'],
                    4 => ['SE'],
                    default => [],
                };
                $workflows = $ccAdminQuery->rolePendingApplications($selectedFormId, $roleId, $previousProcessedBy, $applTypeFilter);
                $returned_applications = collect();
            }

            [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
                return strtoupper((string) ($row->appl_type ?? '')) === 'R';
            });

            $new_applications = $new_applications
                ->reject(function ($row) {
                    return strtoupper((string) ($row->appl_type ?? '')) === 'R';
                })
                ->values();

            // var_dump($returned_applications); exit;

            return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal', 'returned_applications'));
        }

        $roleLevel = (int) (optional($staff->role)->role_level ?? 0); // mst_roles.role_level
        $roleId = (int) ($staff->roles_id ?? 0);
        $isSupervisorRole = ($roleLevel === 1) || in_array($staff->name ?? '', ['Supervisor', 'Supervisor2'], true);

        // Supervisor: show (1) apps with no workflow, OR (2) latest workflow RE and forwarded_to Supervisor (resubmitted).
        // Other roles: show apps currently forwarded to them (latest workflow row).
        if ($isSupervisorRole) {
            $supervisorRoleId = RoleHelper::supervisorWorkflowRoleId($staff);
            $twLast = DB::table('cc_workflow_forms')
                ->select('application_id', DB::raw('MAX(id) as max_id'))
                ->groupBy('application_id');

            // Match dashboard: no payment_status filter; (no workflow) OR (latest workflow RE + forwarded_to Supervisor)
            $query = DB::table('cc_form_s_meta as ta')
                ->leftJoinSub($twLast, 'tw_last', function ($join) {
                    $join->on('ta.application_id', '=', 'tw_last.application_id');
                })
                ->leftJoin('cc_workflow_forms as tw', function ($join) {
                    $join->on('tw.application_id', '=', 'tw_last.application_id')
                        ->on('tw.id', '=', 'tw_last.max_id');
                })
                ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.status', ['P', 'RE'])
                ->whereIn('ta.payment_status', ['payment', 'paid'])
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('cc_workflow_forms_a as twa')
                        ->whereRaw('twa.application_id = ta.application_id');
                })
                ->where(function ($q) use ($supervisorRoleId) {
                    $q->whereNull('tw.id')
                        ->orWhere(function ($q2) use ($supervisorRoleId) {
                            $q2->where('tw.forwarded_to', $supervisorRoleId)->where('tw.appl_status', 'RE');
                        });
                });

            if ($applTypeFilter) {
                $query->where('ta.appl_type', $applTypeFilter);
            }

            $workflows = $query
                ->select(
                    'ta.*',
                    DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                    DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name'),
                    DB::raw("EXISTS (SELECT 1 FROM cc_workflow_forms tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                )
                ->distinct()
                ->orderByDesc('ta.submitted_date')
                ->orderByDesc('ta.id')
                ->get();

            // If list still empty, use same fallback as dashboard: all P/RE for this form (no workflow filter)
            if ($workflows->isEmpty()) {
                $fallbackQuery = DB::table('cc_form_s_meta as ta')
                    ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                    ->where('ta.form_id', $selectedFormId)
                    ->whereIn('ta.status', ['P', 'RE'])
                    ->whereIn('ta.payment_status', ['payment', 'paid'])
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('cc_workflow_forms_a as twa')
                            ->whereRaw('twa.application_id = ta.application_id');
                    });
                if ($applTypeFilter) {
                    $fallbackQuery->where('ta.appl_type', $applTypeFilter);
                }
                $workflows = $fallbackQuery
                    ->select(
                        'ta.*',
                        DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                        DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name'),
                        DB::raw("EXISTS (SELECT 1 FROM cc_workflow_forms tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                    )
                    ->orderByDesc('ta.submitted_date')
                    ->orderByDesc('ta.id')
                    ->get();
            }

            // Returned tab: QU (waiting for applicant) + resubmitted (P/RE with return history)
            $returned_applications = DB::table('cc_form_s_meta as ta')
                ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.payment_status', ['payment', 'paid'])
                ->where(function ($q) {
                    $q->whereRaw("(ta.status IN ('P','RE') AND EXISTS (SELECT 1 FROM cc_workflow_forms tw WHERE tw.application_id = ta.application_id AND tw.appl_status = 'QU'))");
                })
                ->when($applTypeFilter, function ($q) use ($applTypeFilter) {
                    return $q->where('ta.appl_type', $applTypeFilter);
                })
                ->select(
                    'ta.*',
                    DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                    DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name')
                )
                ->orderByDesc('ta.submitted_date')
                ->orderByDesc('ta.id')
                ->get();
        } else {
            $previousProcessedBy = match ($roleLevel) {
                2 => ['S', 'S2'], // Accountant handles after Supervisor/Supervisor2
                3 => ['A'],       // Secretary handles after Accountant
                4 => ['SE'],      // President handles after Secretary
                default => [],
            };

            $twLast = DB::table('cc_workflow_forms')
                ->select('application_id', DB::raw('MAX(id) as max_id'))
                ->groupBy('application_id');

            $twaLast = DB::table('cc_workflow_forms_a')
                ->select('application_id', DB::raw('MAX(id) as max_id'))
                ->groupBy('application_id');

            $currentFromTw = DB::table('cc_workflow_forms as tw')
                ->joinSub($twLast, 'tw_last', function ($join) {
                    $join->on('tw.application_id', '=', 'tw_last.application_id')
                        ->on('tw.w_id', '=', 'tw_last.max_id');
                })
                ->where('tw.forwarded_to', $roleId)
                ->whereIn('tw.appl_status', ['F', 'RF'])
                ->select('tw.application_id');

            $currentFromTwa = DB::table('cc_workflow_forms_a as tw')
                ->joinSub($twaLast, 'tw_last', function ($join) {
                    $join->on('tw.application_id', '=', 'tw_last.application_id')
                        ->on('tw.w_id', '=', 'tw_last.max_id');
                })
                ->where('tw.forwarded_to', $roleId)
                ->whereIn('tw.appl_status', ['F', 'RF'])
                ->select('tw.application_id');

            $fallbackAppIds = DB::table('cc_form_s_meta as ta')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.status', ['F', 'RF'])
                ->whereIn('ta.payment_status', ['payment', 'paid'])
                ->when(!empty($previousProcessedBy), function ($q) use ($previousProcessedBy) {
                    return $q->whereIn('ta.processed_by', $previousProcessedBy);
                })
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('cc_workflow_forms as tw')
                        ->whereRaw('tw.application_id = ta.application_id');
                })
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('cc_workflow_forms_a as twa')
                        ->whereRaw('twa.application_id = ta.application_id');
                })
                ->select('ta.application_id');

            $currentAppIds = $currentFromTw->union($currentFromTwa)->union($fallbackAppIds);

            $query = DB::query()
                ->fromSub($currentAppIds, 'cur')
                ->join('cc_form_s_meta as ta', 'ta.application_id', '=', 'cur.application_id')
                ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.payment_status', ['payment', 'paid']);

            if ($applTypeFilter) {
                $query->where('ta.appl_type', $applTypeFilter);
            }

            $workflows = $query
                ->select(
                    'ta.*',
                    DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                    DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name'),
                    DB::raw("EXISTS (SELECT 1 FROM cc_workflow_forms tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                )
                ->distinct()
                ->orderByDesc('ta.submitted_date')
                ->orderByDesc('ta.id')
                ->get();

            $returned_applications = collect();
        }

        [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
            return strtoupper((string) ($row->appl_type ?? '')) === 'R';
        });

        $new_applications = $new_applications
            ->sortByDesc('submitted_date')
            ->values();

        $renewal = $renewal
            ->sortByDesc('submitted_date')
            ->values();

        return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal', 'returned_applications'));
    }

    public function view_applications_tbl(Request $request)
    {


        $staff = Auth::user();

        // dd($staff->roles_id);exit;
        if (!$staff) {
            return abort(403, 'Unauthorized');
        }

        $selectedFormId = (int) ($request->input('form_id') ?? $staff->form_id);
        if ($selectedFormId <= 0) {
            return view('admin.supervisor.view', [
                'workflows' => collect(),
                'new_applications' => collect(),
                'renewal' => collect(),
                'returned_applications' => collect(),
                'is_completed_list' => true,
            ]);
        }

        $formPId = (int) DB::table('mst_licences')->where('cert_licence_code', 'P')->value('id');
        if ($formPId > 0 && $selectedFormId === $formPId) {
            $roleLevel = (int) (optional($staff->role)->role_level ?? 0);
            $roleId = (int) ($staff->roles_id ?? 0);
            $applTypeFilter = in_array($request->input('form_type', ''), ['N', 'R', 'D', 'A'], true) ? strtoupper((string) $request->input('form_type')) : null;
            if ($roleLevel === 1) {
                $query = DB::table('tnelb_form_p as ta')
                    ->whereIn('ta.payment_status', ['payment', 'paid'])
                    ->whereIn('ta.app_status', ['P', 'RE'])
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))->from('tnelb_workflow as tw')->whereRaw('tw.application_id = ta.application_id');
                    })
                    ->select(
                        'ta.*',
                        DB::raw("'Form P' as form_name"),
                        DB::raw('ta.license_name as license_name'),
                        DB::raw("EXISTS (SELECT 1 FROM tnelb_workflow tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                    );
                if ($applTypeFilter) {
                    $query->where('ta.appl_type', $applTypeFilter);
                }
                $workflows = $query
                    ->orderByDesc('ta.submitted_date')
                    ->orderByDesc('ta.id')
                    ->get();
            } else {
                $twLast = DB::table('tnelb_workflow')->select('application_id', DB::raw('MAX(id) as max_id'))->groupBy('application_id');
                $currentAppIds = DB::table('tnelb_workflow as tw')
                    ->joinSub($twLast, 'tw_last', function ($join) {
                        $join->on('tw.application_id', '=', 'tw_last.application_id')->on('tw.id', '=', 'tw_last.max_id');
                    })
                    ->where('tw.forwarded_to', $roleId)->whereIn('tw.appl_status', ['F', 'RF'])->select('tw.application_id');
                $workflows = DB::query()->fromSub($currentAppIds, 'cur')
                    ->join('tnelb_form_p as ta', 'ta.application_id', '=', 'cur.application_id')
                    ->whereIn('ta.payment_status', ['payment', 'paid'])
                    ->select(
                        'ta.*',
                        DB::raw("'Form P' as form_name"),
                        DB::raw('ta.license_name as license_name'),
                        DB::raw("EXISTS (SELECT 1 FROM tnelb_workflow tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                    )
                    ->orderByDesc('ta.id')
                    ->get();
                if ($applTypeFilter) {
                    $workflows = collect($workflows)->filter(function ($row) use ($applTypeFilter) {
                        return strtoupper((string) ($row->appl_type ?? '')) === $applTypeFilter;
                    })->values();
                }
            }
            // Returned tab: QU (waiting for applicant) + resubmitted (P/RE with QU in history) +
            // Form P apps returned to Supervisor/upper staff with an open workflow query (RE + latest tw.query_status P).
            // MAX() must stay in a scalar subquery — joinSub(MAX) inside WHERE EXISTS is invalid in PostgreSQL.
            $returnedQuery = DB::table('tnelb_form_p as ta')
                ->whereIn('ta.payment_status', ['payment', 'paid'])
                ->where(function ($q) {
                    $q->where('ta.app_status', 'QU')
                        ->orWhereRaw("(ta.app_status IN ('P','RE') AND EXISTS (SELECT 1 FROM tnelb_workflow tw WHERE tw.application_id = ta.application_id AND tw.appl_status = 'QU'))")
                        ->orWhereRaw("(ta.app_status IN ('P','RE') AND EXISTS (
                            SELECT 1 FROM tnelb_workflow tw
                            WHERE tw.application_id = ta.application_id
                              AND tw.query_status = 'P'
                              AND tw.id = (
                                  SELECT MAX(twx.id) FROM tnelb_workflow twx
                                  WHERE twx.application_id = ta.application_id
                              )
                        ))");
                })
                ->select('ta.*', DB::raw("'Form P' as form_name"), DB::raw('ta.license_name as license_name'))
                ->orderByDesc('ta.submitted_date')
                ->orderByDesc('ta.id');
            if ($applTypeFilter) {
                $returnedQuery->where('ta.appl_type', $applTypeFilter);
            }

            $returned_applications = $returnedQuery->get();

            [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
                return strtoupper((string) ($row->appl_type ?? '')) === 'R';
            });
            return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal', 'returned_applications'));
        }

        $requestedType = strtoupper((string) $request->input('form_type', ''));
        $applTypeFilter = in_array($requestedType, ['N', 'R', 'D', 'A'], true) ? $requestedType : null;

        $ccAdminQuery = app(CompetencyAdminQueryService::class);
        if ($ccAdminQuery->isCcMetaFormId($selectedFormId)) {
            $roleLevel = (int) (optional($staff->role)->role_level ?? 0);
            $roleId = (int) ($staff->roles_id ?? 0);
            $isSupervisorRole = ($roleLevel === 1) || in_array($staff->name ?? '', ['Supervisor', 'Supervisor2'], true);

            if ($isSupervisorRole) {
                $workflows = $ccAdminQuery->supervisorPendingApplications($selectedFormId, $applTypeFilter, $staff);
                $returned_applications = $ccAdminQuery->supervisorReturnedApplications($selectedFormId, $applTypeFilter);
            } else {
                $previousProcessedBy = match ($roleLevel) {
                    2 => ['S', 'S2'],
                    3 => ['A'],
                    4 => ['SE'],
                    default => [],
                };
                $workflows = $ccAdminQuery->rolePendingApplications($selectedFormId, $roleId, $previousProcessedBy, $applTypeFilter);
                $returned_applications = collect();
            }

            [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
                return strtoupper((string) ($row->appl_type ?? '')) === 'R';
            });

            $new_applications = $new_applications
                ->reject(function ($row) {
                    return strtoupper((string) ($row->appl_type ?? '')) === 'R';
                })
                ->values();

            return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal', 'returned_applications'));
        }

        $roleLevel = (int) (optional($staff->role)->role_level ?? 0); // mst_roles.role_level
        $roleId = (int) ($staff->roles_id ?? 0);
        $isSupervisorRole = ($roleLevel === 1) || in_array($staff->name ?? '', ['Supervisor', 'Supervisor2'], true);

        // Supervisor: show (1) apps with no workflow, OR (2) latest workflow RE and forwarded_to Supervisor (resubmitted).
        // Other roles: show apps currently forwarded to them (latest workflow row).
        if ($isSupervisorRole) {
            $supervisorRoleId = RoleHelper::supervisorWorkflowRoleId($staff);
            $twLast = DB::table('tnelb_workflow')
                ->select('application_id', DB::raw('MAX(id) as max_id'))
                ->groupBy('application_id');

            // Match dashboard: no payment_status filter; (no workflow) OR (latest workflow RE + forwarded_to Supervisor)
            $query = DB::table('tnelb_application_tbl as ta')
                ->leftJoinSub($twLast, 'tw_last', function ($join) {
                    $join->on('ta.application_id', '=', 'tw_last.application_id');
                })
                ->leftJoin('tnelb_workflow as tw', function ($join) {
                    $join->on('tw.application_id', '=', 'tw_last.application_id')
                        ->on('tw.id', '=', 'tw_last.max_id');
                })
                ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.status', ['P', 'RE'])
                ->whereIn('ta.payment_status', ['payment', 'paid'])
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('tnelb_workflow_a as twa')
                        ->whereRaw('twa.application_id = ta.application_id');
                })
                ->where(function ($q) use ($supervisorRoleId) {
                    $q->whereNull('tw.id')
                        ->orWhere(function ($q2) use ($supervisorRoleId) {
                            $q2->where('tw.forwarded_to', $supervisorRoleId)->where('tw.appl_status', 'RE');
                        });
                });

            if ($applTypeFilter) {
                $query->where('ta.appl_type', $applTypeFilter);
            }

            $workflows = $query
                ->select(
                    'ta.*',
                    DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                    DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name'),
                    DB::raw("EXISTS (SELECT 1 FROM tnelb_workflow tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                )
                ->distinct()
                ->orderByDesc('ta.submitted_date')
                ->orderByDesc('ta.id')
                ->get();

            // If list still empty, use same fallback as dashboard: all P/RE for this form (no workflow filter)
            if ($workflows->isEmpty()) {
                $fallbackQuery = DB::table('tnelb_application_tbl as ta')
                    ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                    ->where('ta.form_id', $selectedFormId)
                    ->whereIn('ta.status', ['P', 'RE'])
                    ->whereIn('ta.payment_status', ['payment', 'paid'])
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('tnelb_workflow_a as twa')
                            ->whereRaw('twa.application_id = ta.application_id');
                    });
                if ($applTypeFilter) {
                    $fallbackQuery->where('ta.appl_type', $applTypeFilter);
                }
                $workflows = $fallbackQuery
                    ->select(
                        'ta.*',
                        DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                        DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name'),
                        DB::raw("EXISTS (SELECT 1 FROM tnelb_workflow tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                    )
                    ->orderByDesc('ta.submitted_date')
                    ->orderByDesc('ta.id')
                    ->get();
            }

            // Returned tab: QU (waiting for applicant) + resubmitted (P/RE with return history)
            $returned_applications = DB::table('tnelb_application_tbl as ta')
                ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.payment_status', ['payment', 'paid'])
                ->where(function ($q) {
                    $q->where('ta.status', 'QU')
                        ->orWhereRaw("(ta.status IN ('P','RE') AND EXISTS (SELECT 1 FROM tnelb_workflow tw WHERE tw.application_id = ta.application_id AND tw.appl_status = 'QU'))");
                })
                ->when($applTypeFilter, function ($q) use ($applTypeFilter) {
                    return $q->where('ta.appl_type', $applTypeFilter);
                })
                ->select(
                    'ta.*',
                    DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                    DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name')
                )
                ->orderByDesc('ta.submitted_date')
                ->orderByDesc('ta.id')
                ->get();
        } else {
            $previousProcessedBy = match ($roleLevel) {
                2 => ['S', 'S2'], // Accountant handles after Supervisor/Supervisor2
                3 => ['A'],       // Secretary handles after Accountant
                4 => ['SE'],      // President handles after Secretary
                default => [],
            };

            $twLast = DB::table('tnelb_workflow')
                ->select('application_id', DB::raw('MAX(id) as max_id'))
                ->groupBy('application_id');

            $twaLast = DB::table('tnelb_workflow_a')
                ->select('application_id', DB::raw('MAX(id) as max_id'))
                ->groupBy('application_id');

            $currentFromTw = DB::table('tnelb_workflow as tw')
                ->joinSub($twLast, 'tw_last', function ($join) {
                    $join->on('tw.application_id', '=', 'tw_last.application_id')
                        ->on('tw.id', '=', 'tw_last.max_id');
                })
                ->where('tw.forwarded_to', $roleId)
                ->whereIn('tw.appl_status', ['F', 'RF'])
                ->select('tw.application_id');

            $currentFromTwa = DB::table('tnelb_workflow_a as tw')
                ->joinSub($twaLast, 'tw_last', function ($join) {
                    $join->on('tw.application_id', '=', 'tw_last.application_id')
                        ->on('tw.id', '=', 'tw_last.max_id');
                })
                ->where('tw.forwarded_to', $roleId)
                ->whereIn('tw.appl_status', ['F', 'RF'])
                ->select('tw.application_id');

            $fallbackAppIds = DB::table('tnelb_application_tbl as ta')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.status', ['F', 'RF'])
                ->whereIn('ta.payment_status', ['payment', 'paid'])
                ->when(!empty($previousProcessedBy), function ($q) use ($previousProcessedBy) {
                    return $q->whereIn('ta.processed_by', $previousProcessedBy);
                })
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('tnelb_workflow as tw')
                        ->whereRaw('tw.application_id = ta.application_id');
                })
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('tnelb_workflow_a as twa')
                        ->whereRaw('twa.application_id = ta.application_id');
                })
                ->select('ta.application_id');

            $currentAppIds = $currentFromTw->union($currentFromTwa)->union($fallbackAppIds);

            $query = DB::query()
                ->fromSub($currentAppIds, 'cur')
                ->join('tnelb_application_tbl as ta', 'ta.application_id', '=', 'cur.application_id')
                ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
                ->where('ta.form_id', $selectedFormId)
                ->whereIn('ta.payment_status', ['payment', 'paid']);

            if ($applTypeFilter) {
                $query->where('ta.appl_type', $applTypeFilter);
            }

            $workflows = $query
                ->select(
                    'ta.*',
                    DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                    DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name'),
                    DB::raw("EXISTS (SELECT 1 FROM tnelb_workflow tw2 WHERE tw2.application_id = ta.application_id AND tw2.appl_status = 'QU') AS has_return_history")
                )
                ->distinct()
                ->orderByDesc('ta.submitted_date')
                ->orderByDesc('ta.id')
                ->get();

            $returned_applications = collect();
        }

        [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
            return strtoupper((string) ($row->appl_type ?? '')) === 'R';
        });

        $new_applications = $new_applications
            ->sortByDesc('submitted_date')
            ->values();

        $renewal = $renewal
            ->sortByDesc('submitted_date')
            ->values();

        return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal', 'returned_applications'));
    }


    /**
     * List completed (approved) applications for a given form_id and optional form_type (N/R).
     * Reuses admin.supervisor.view with is_completed_list = true for title/back link.
     */
    public function view_completed_applications(Request $request)
    {

        $staff = Auth::user();
        if (!$staff) {
            return abort(403, 'Unauthorized');
        }

        $selectedFormId = (int) $request->input('form_id');
        $applTypeFilter = in_array($request->input('form_type', ''), ['N', 'R', 'D', 'A'], true) ? strtoupper((string) $request->input('form_type')) : null;

        if ($selectedFormId <= 0) {
            return view('admin.supervisor.view', [
                'workflows' => collect(),
                'new_applications' => collect(),
                'renewal' => collect(),
                'is_completed_list' => true,
            ]);
        }

        $licence = DB::table('mst_licences')->where('id', $selectedFormId)->first();
        $formCode = $licence ? strtoupper((string) ($licence->cert_licence_code ?? '')) : '';

        $formPLicenceId = (int) DB::table('mst_licences')->where('cert_licence_code', 'P')->value('id');
        if ($formPLicenceId > 0 && $selectedFormId === $formPLicenceId) {
            $selectedFormId = FormPSchema::FORM_ID;
        }

        // Contractor forms: EA, SA, B, SB etc. use separate tables
        $contractorTablesByCode = [
            'EA' => 'ccl_forma_meta',
            'SA' => 'tnelb_esa_applications',
            'B'  => 'tnelb_eb_applications',
            'SB' => 'tnelb_esb_applications',
        ];

        if (isset($contractorTablesByCode[$formCode]) && \Illuminate\Support\Facades\Schema::hasTable($contractorTablesByCode[$formCode])) {
            $tbl = $contractorTablesByCode[$formCode];
            $query = DB::table($tbl . ' as ta')
                ->leftJoin('cl_forma_lic as tl', 'tl.application_id', '=', 'ta.application_id')
                ->leftJoin('cl_forma_lic as tr', 'tr.application_id', '=', 'ta.application_id')
                ->whereIn('ta.application_status', ['F', 'RF', 'A'])
                ->select(
                    'ta.*',
                    DB::raw('ta.license_name as license_name'),
                    DB::raw('COALESCE(tl.license_number, tr.license_number) as license_number'),
                    DB::raw('COALESCE(tl.issued_at, tr.issued_at) as issued_at'),
                    DB::raw('COALESCE(tl.expires_at, tr.expires_at) as expires_at')
                );
            if ($applTypeFilter) {
                $query->where('ta.appl_type', $applTypeFilter);
            }
            $workflows = $query->orderByDesc('ta.updated_at')->get();
            [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
                return strtoupper((string) ($row->appl_type ?? '')) === 'R';
            });
            return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal') + ['is_completed_list' => true]);
        }

        // Competency S/W/WH: cc_form_s_meta (not legacy tnelb_application_tbl)
        $ccAdminQuery = app(CompetencyAdminQueryService::class);
        if ($ccAdminQuery->isCcMetaFormId($selectedFormId)) {
            $workflows = $ccAdminQuery->completedApplications($selectedFormId, $applTypeFilter);
            [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
                return strtoupper((string) ($row->appl_type ?? '')) === 'R';
            });

            return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal') + ['is_completed_list' => true]);
        }

        // Legacy competency / amendments still on tnelb_application_tbl
        $query = DB::table('tnelb_application_tbl as ta')
            ->leftJoin('mst_licences as ml', 'ta.form_id', '=', 'ml.id')
            ->leftJoin('cl_forma_lic as tl', 'tl.application_id', '=', 'ta.application_id')
            ->leftJoin('cl_forma_lic as tr', 'tr.application_id', '=', 'ta.application_id')
            ->where('ta.form_id', $selectedFormId)
            ->where('ta.status', 'A')
            ->select(
                'ta.*',
                DB::raw('COALESCE(ml.form_name, ta.form_name) as form_name'),
                DB::raw('COALESCE(ml.licence_name, ta.license_name) as license_name'),
                DB::raw('COALESCE(tl.license_number, tr.license_number) as license_number'),
                DB::raw('COALESCE(tl.issued_at, tr.issued_at) as issued_at'),
                DB::raw('COALESCE(tl.expires_at, tr.expires_at) as expires_at')
            )
            ->orderByDesc('ta.id');

        if ($applTypeFilter) {
            $query->where('ta.appl_type', $applTypeFilter);
        }

        $workflows = $query->get();
        [$renewal, $new_applications] = collect($workflows)->partition(function ($row) {
            return strtoupper((string) ($row->appl_type ?? '')) === 'R';
        });

        return view('admin.supervisor.view', compact('workflows', 'new_applications', 'renewal') + ['is_completed_list' => true]);
    }

    public function applicationDetailsModal(Request $request)
    {
        $applicationId = trim((string) $request->query('application_id', ''));
        if ($applicationId === '') {
            return response('<p class="text-danger mb-0">Application id is required.</p>', 400);
        }

        $applicant = app(CompetencyApplicationService::class)->findApplicantWithPayment($applicationId);
        if (! $applicant) {
            return response('<p class="text-danger mb-0">Application details were not found.</p>', 404);
        }
        app(CompetencyQcQscService::class)->overlayOnApplicant($applicant);

        $formName = strtoupper(trim((string) ($applicant->form_name ?? '')));
        if (str_starts_with($formName, 'FORM ')) {
            $formName = trim(substr($formName, 5));
        }
        $isFormP = $formName === 'P';

        $educationalQualifications = collect();
        $workExperience = collect();
        $uploadedPhoto = null;
        $uploadedSign = null;
        $alterationProofs = collect();
        $parentApplicantForAlter = null;
        $instituteDetails = collect();

        if (CompetencyDocumentSupport::usesVersionedStorage($formName)) {
            $workflowApp = CC_Forms_Meta::findByApplicationId($applicationId, $formName)
                ?: CC_Forms_Meta::findByApplicationId($applicationId);
            if ($workflowApp) {
                $reviewContext = app(CompetencyDocumentReviewService::class)->buildStaffReviewContext($workflowApp);
                $educationalQualifications = $reviewContext['educationalQualifications'] ?? collect();
                $workExperience = $reviewContext['workExperience'] ?? collect();
                $uploadedPhoto = $reviewContext['uploadedPhoto'] ?? null;
                $uploadedSign = $reviewContext['uploadedSign'] ?? null;
                $alterationProofs = $reviewContext['alterationProofs'] ?? collect();
                $parentApp = $reviewContext['parentApplication'] ?? null;
                if (($applicant->appl_type ?? '') === 'A') {
                    $parentApplicantForAlter = $parentApp;
                    if ($parentApplicantForAlter) {
                        $parentApplicantForAlter->applicants_address = $parentApplicantForAlter->applicants_address
                            ?? $parentApplicantForAlter->applicant_address
                            ?? null;
                        $parentApplicantForAlter->applicant_name = $parentApplicantForAlter->applicant_name
                            ?? $parentApplicantForAlter->applicants_name
                            ?? null;
                    }
                }
            }
        }

        if ($isFormP) {
            $formPRelated = $this->loadFormPModalRelated($applicationId, $applicant);
            if ($educationalQualifications->isEmpty()) {
                $educationalQualifications = $formPRelated['edu'];
            }
            if ($workExperience->isEmpty()) {
                $workExperience = $formPRelated['exp'];
            }
            $uploadedPhoto = $uploadedPhoto ?: $formPRelated['photo'];
            $uploadedSign = $uploadedSign ?: $formPRelated['sign'];
            $instituteDetails = $formPRelated['institutes'];
            $applicant = $formPRelated['applicant'];
        }

        return view('admin.supervisor.partials.application_details_modal_body', [
            'applicant' => $applicant,
            'educationalQualifications' => $educationalQualifications,
            'workExperience' => $workExperience,
            'uploadedPhoto' => $uploadedPhoto,
            'uploadedSign' => $uploadedSign,
            'alterationProofs' => $alterationProofs,
            'parentApplicantForAlter' => $parentApplicantForAlter,
            'instituteDetails' => $instituteDetails,
            'isFormP' => $isFormP,
        ]);
    }

    private function loadFormPModalRelated(string $applicantId, object $applicant): array
    {
        $fromCc = Schema::hasTable(FormPSchema::META_TABLE)
            && DB::table(FormPSchema::META_TABLE)->where('application_id', $applicantId)->exists();

        $edu = collect();
        $exp = collect();
        $photo = null;
        $sign = null;

        if ($fromCc) {
            $edu = Schema::hasTable('cc_edu')
                ? DB::table('cc_edu')->where('application_id', $applicantId)->get()
                : collect();
            $exp = Schema::hasTable('cc_exp')
                ? DB::table('cc_exp')->where('application_id', $applicantId)->get()
                : collect();
            $proofService = app(FormSProofDocumentService::class);
            $photo = $proofService->loadPhotoForView($applicantId);
            $sign = $proofService->loadSignForView($applicantId);
            $documents = Schema::hasTable('cc_proof_doc')
                ? DB::table('cc_proof_doc')->where('application_id', $applicantId)->get()
                : collect();
            foreach ($documents as $proof) {
                $proofType = strtolower((string) ($proof->proof_type ?? ''));
                $proofName = strtoupper((string) ($proof->proof_name ?? ''));
                if ($proofType === 'pan' || $proofName === FormSProofDocumentService::PROOF_PAN) {
                    if (! empty($proof->proof_no) && empty($applicant->pancard)) {
                        $applicant->pancard = $proof->proof_no;
                    }
                    if (! empty($proof->proof_doc)) {
                        $applicant->pan_doc = $proof->proof_doc;
                        $applicant->pancard_doc = $proof->proof_doc;
                    }
                }
            }
            $panPath = $proofService->resolveProofPath($applicantId, FormSProofDocumentService::PROOF_PAN);
            if ($panPath) {
                $applicant->pan_doc = $panPath;
                $applicant->pancard_doc = $panPath;
            }
        } else {
            $edu = Schema::hasTable('tnelb_applicants_edu')
                ? DB::table('tnelb_applicants_edu')->where('application_id', $applicantId)->get()
                : collect();
            $exp = Schema::hasTable('tnelb_applicants_exp')
                ? DB::table('tnelb_applicants_exp')->where('application_id', $applicantId)->get()
                : collect();
            $photo = class_exists(TnelbApplicantPhoto::class)
                ? TnelbApplicantPhoto::where('application_id', $applicantId)->first()
                : null;
            $sign = class_exists(TnelbApplicantsSign::class)
                ? TnelbApplicantsSign::where('application_id', $applicantId)->first()
                : null;
        }

        $edu = $edu->map(function ($row) {
            if (is_object($row) && empty($row->id) && ! empty($row->edu_id)) {
                $row->id = $row->edu_id;
            }

            return $row;
        });
        $exp = $exp->map(function ($row) {
            if (! is_object($row)) {
                return $row;
            }
            if (empty($row->id) && ! empty($row->exp_id)) {
                $row->id = $row->exp_id;
            }
            if (empty($row->upload_document) && ! empty($row->support_document)) {
                $row->upload_document = $row->support_document;
            }
            if (empty($row->company_name) && ! empty($row->org_name)) {
                $row->company_name = $row->org_name;
            }

            return $row;
        });

        $institutes = (class_exists(TnelbAppsInstitute::class) && Schema::hasTable('tnelb_applicant_institute'))
            ? TnelbAppsInstitute::where('application_id', $applicantId)
            ->where(function ($q) {
                $q->where('institute_status', 1)->orWhereNull('institute_status');
            })
            ->get()
            : collect();

        return [
            'applicant' => $applicant,
            'edu' => $edu,
            'exp' => $exp,
            'photo' => $photo,
            'sign' => $sign,
            'institutes' => $institutes,
        ];
    }

    public function view_auditor()
    {
        $userRole = Auth::user()->roles_id; // Auditor's Role ID (2)

        $workflows = DB::table('tnelb_application_tbl as ta')
            ->join('tnelb_workflow as tw', 'ta.application_id', '=', 'tw.application_id') // Ensure it's processed
            ->join('tnelb_forms as f', 'ta.form_id', '=', 'f.id') // Join forms table
            ->where('tw.forwarded_to', $userRole) // Assigned to Auditor
            ->where('tw.appl_status', 'F') // Status must be Forwarded
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('tnelb_workflow as sub_tw')
                    ->whereRaw('sub_tw.application_id = ta.application_id')
                    ->whereRaw('sub_tw.role_id != tw.forwarded_to'); // Ensure it's processed by someone else
            })
            ->select('ta.*', 'f.form_name')
            ->distinct()
            ->get();

        return view('admin.supervisor.recentapply', compact('workflows'));
    }



    public function get_completed()
    {
        $assignedFormID = (int) Auth::user()->form_id;
        $ccAdminQuery = app(CompetencyAdminQueryService::class);

        $workflows = $ccAdminQuery->isCcMetaFormId($assignedFormID)
            ? $ccAdminQuery->inProgressApplications($assignedFormID, ['F', 'A', 'RF'], ['S', 'A', 'SE', 'PR'])
            : collect();

        return view('admin.supervisor.completed', compact('workflows'));
    }

    public function get_completed_wh()
    {
        $assignedFormID = 3;
        $workflows = app(CompetencyAdminQueryService::class)
            ->inProgressApplications($assignedFormID, ['F', 'A', 'RF'], ['S2', 'A', 'SE', 'PR']);

        return view('admin.supervisor.completed', compact('workflows'));
    }


    /*
    * Get the FORM A applications
    */
    public function view_forma($type, $form_type)
    {
        $staff = Auth::user();

        $roleName = $staff->name ?? '';
        $role_id = $staff->role_id;

        $type = strtoupper(trim($type));
        $form_type = strtoupper(trim($form_type));

        $query = DB::table('ccl_forma_meta as ta')
            ->where('ta.form_name', $type)
            ->where('ta.payment_status', 'paid');

        /*
    |--------------------------------------------------------------------------
    | Filter application type
    |--------------------------------------------------------------------------
    */
        if (in_array($form_type, ['N', 'R', 'D', 'A'], true)) {
            $query->whereRaw(
                "TRIM(UPPER(ta.appl_type)) = ?",
                [$form_type]
            );
        }

        /*
    |--------------------------------------------------------------------------
    | Supervisor
    |--------------------------------------------------------------------------
    */
        if (in_array($roleName, ['Supervisor', 'Supervisor2'], true)) {

            $query->whereIn('ta.application_status', ['P', 'RE'])
                ->where(function ($q) {
                    $q->whereIn('ta.processed_by', ['A', 'SE', 'S'])
                        ->orWhereNull('ta.processed_by');
                });
        }

        /*
    |--------------------------------------------------------------------------
    | Assistant Secretary
    |--------------------------------------------------------------------------
    */ elseif ($roleName === 'Assistant Secretary') {

            $query->whereIn('ta.application_status', ['F', 'RF'])
                ->where('ta.processed_by', 'S');
        }

        /*
    |--------------------------------------------------------------------------
    | Secretary
    |--------------------------------------------------------------------------
    */ elseif ($roleName === 'Secretary') {

            $query->whereIn('ta.application_status', ['F', 'RF', 'RE', 'PRE'])
                ->whereIn('ta.processed_by', ['A', 'PR']);
        }

        /*
    |--------------------------------------------------------------------------
    | President
    |--------------------------------------------------------------------------
    */ elseif ($roleName === 'President') {

            $query->whereIn('ta.application_status', ['F', 'RF'])
                ->where('ta.processed_by', 'SE');
        }

        $workflows = $query
            ->orderBy('ta.updated_at', 'DESC')
            ->select('ta.*')
            ->get();

        return view(
            'admin.supervisor.view_forma',
            compact('workflows', 'role_id', 'type', 'form_type')
        );
    }


    public function completed_forma()
    {
        $userRole = Auth::user()->roles_id;

        // $assignedForms = DB::table('ccl_forma_meta as ta')
        // ->whereIn('ta.application_status', ['F', 'RF','A']) // Filter by status
        // ->select('ta.*') // Select all columns from applicant_formA
        // ->get();


        // var_dump($assignedForms);die;

        $workflows = DB::table('ccl_forma_meta')
            ->whereIn('application_status', ['F', 'RF', 'A'])
            ->orderby('updated_at', 'DESC')
            ->select('*')
            ->get();

        $applicationIds = $workflows->pluck('application_id');


        $licenses = DB::table('cl_forma_lic')
            ->whereIn('application_id', $applicationIds)
            ->select('application_id', 'license_number')
            ->get()
            ->keyBy('application_id');

        $renewalLicenses = DB::table('cl_forma_lic')
            ->whereIn('application_id', $applicationIds)
            ->select('application_id', 'license_number')
            ->get()
            ->keyBy('application_id');

        return view('admin.supervisor.completed_forma', compact(
            'workflows',
            'licenses',
            'renewalLicenses'
        ));
    }

    /**
     * Form W / WH checklist guard for forwardApplication / approveApplication.
     *
     * Re-runs the checklist query used by Admin\LoginController::showApplicantDetails (the
     * applicants_detail_supervisor view) and returns a 422 JSON response when any active item
     * is not ticked in the posted checklists[id]. Returns null (no block) for every other form,
     * or when the application has no active checklist items.
     */
    private function assertChecklistComplete(Request $request, ?object $applicant): ?JsonResponse
    {
        if (! $applicant || ! ChecklistCompleteness::appliesToForm($applicant->form_name ?? null)) {
            return null;
        }

        $requiredIds = DB::table('mst_checklists as mc')
            ->join('mst_licences as ml', 'ml.id', '=', 'mc.cert_license_id')
            ->where('ml.cert_licence_code', $applicant->license_name ?? null)
            ->where('mc.appl_type', $applicant->appl_type ?? null)
            ->where('mc.status', 1)
            ->pluck('mc.id')
            ->all();

        if ($requiredIds === []) {
            return null;
        }

        $posted = $request->input('checklists');
        $missing = ChecklistCompleteness::missingIds($requiredIds, is_array($posted) ? $posted : []);

        if ($missing === []) {
            return null;
        }

        return response()->json([
            'status'  => 'error',
            'message' => ChecklistCompleteness::message(),
            'error'   => ChecklistCompleteness::message(),
        ], 422);
    }

    public function forwardApplication(Request $request, $role)
    {
        // dd($request->all());exit;


        $staff = Auth::user();

        $staffID = Auth::user()->id;

        $request->validate([
            'application_id' => 'required|string',
            'processed_by'   => 'required|string',
            'forwarded_to'   => 'required|string',
            'role_id'        => 'required|integer',
            'checkboxes'     => 'nullable|string',
            'queryswitch'    => 'nullable|string',
            'queryType'      => 'array',
            'remarks'        => 'required|string'
        ]);


        $appService = app(CompetencyApplicationService::class);
        $workflowService = app(CompetencyWorkflowService::class);

        $applicant = $appService->findApplicantWithPayment($request->application_id);
        if (! $applicant) {
            return response()->json(['status' => 'error', 'message' => 'Applicant not found.'], 404);
        }

        $applicantStatus = $appService->applicationStatus($applicant);
        if (strtoupper(trim((string) $applicantStatus)) === 'QU') {
            return response()->json([
                'status' => 'error',
                'message' => 'This application was returned to the applicant. It cannot be forwarded until the applicant resubmits.',
            ], 422);
        }
        $isReturnedApplication = $applicantStatus === 'RE';

        // Form W / WH only: every active checklist item must be ticked before forwarding.
        $checklistError = $this->assertChecklistComplete($request, $applicant);
        if ($checklistError) {
            return $checklistError;
        }

        $queryTypeJson = $request->queryType && is_array($request->queryType) && count($request->queryType) > 0
            ? json_encode($request->queryType) : null;

        $processed_by = match ($staff->name) {
            'President'   => 'PR',
            'Secretary'   => 'SE',
            'Supervisor'  => 'S',
            'Supervisor2' => 'S2',
            'Assistant Secretary'     => 'A',
            default       => abort(403, 'Unauthorized'),
        };

        $query_status = ($request->queryswitch === 'Yes') ? 'P' : null;
        $raised_by    = ($request->queryswitch === 'Yes') ? $processed_by : $staffID;




        // if ($processed_by == 'A') {
        //     $last_workflow = SupervisorModel::where('application_id', $request->application_id)
        //         ->orderBy('id', 'desc')   // latest entry first
        //         ->first();

        //     $query_status = $last_workflow->query_status == 'P' ? 'P' : '';
        //     if ($last_workflow->query_status == 'P') {
        //         $query_status = 'P';
        //         $queryTypeJson = $last_workflow->queries;
        //     }
        // }




        // DB::table('tnelb_query_applicable')->insert([
        //     'application_id' => $request->application_id,
        //     'query_type'     => $queryTypeJson,
        //     'raised_by'      => $raised_by,
        //     'query_status'   => $query_status,
        //     'created_at'     => now(),
        // ]);

        // check_id / checklists / status are optional: callers without a checklist (or with an
        // empty one, which jQuery does not send) must not 500 here.
        $postedCheckIds = $request->input('check_id');
        $hasPostedChecklist = is_array($postedCheckIds);
        $postedChecklists = $request->input('checklists');
        $postedChecklists = is_array($postedChecklists) ? $postedChecklists : [];
        $postedVerify = $request->input('status');
        $postedVerify = is_array($postedVerify) ? $postedVerify : [];

        $checklistData = [];

        foreach ($hasPostedChecklist ? $postedCheckIds : [] as $id => $checkId) {

            $checklistData[] = [
                'id'      => $checkId,
                'checked' => (int) ($postedChecklists[$id] ?? 0),
                'verify'  => (int) ($postedVerify[$id] ?? 0),
            ];
        }
        // dd($applicant->certificate_name); exit;
        // dd(([
        //     'login_id'        => Auth::id(),
        //     'applicant_id'    => $request->application_id,
        //     'cert_license_id' => $applicant->id,
        //     // 'check_id'       => $request->check_id[array_key_first($request->check_id)],
        //     'checklist_json'  => json_encode($checklistData),
        //     'updated_by'      => Auth::id(),
        // ]));
        // exit;


        // Only save when the caller posted a checklist, so a forward without one keeps earlier ticks.
        if ($hasPostedChecklist) {
            $Existingcheck = CC_Checklist_applicant::where('applicant_id', $request->application_id)
                ->where('certificate_name', $applicant->certificate_name)
                ->first();

            if ($Existingcheck) {
                $Existingcheck->update([

                    // 'certificate_name'       => $request->certificate_name,
                    'checklist_json'  => json_encode($checklistData),
                    'updated_by'      => Auth::id(),
                ]);
            } else {

                CC_Checklist_applicant::create([
                    'login_id'        => Auth::id(),
                    'applicant_id'    => $request->application_id,
                    'cert_license_id' => $applicant->id,
                    'certificate_name'       => $applicant->certificate_name,
                    'checklist_json'  => json_encode($checklistData),
                    'updated_by'      => Auth::id(),
                ]);
            }
        }



        $formType = (object) ['form_id' => $applicant->form_id ?? null];

        $status = $appService->resolveForwardStatus($staff->name, $applicant, $formType);

        // $chklistStatus = $request->input('chklist_status', []);
        $workflowTable = $appService->resolveWorkflowTable($request->application_id, $applicant);
        $workflowPayload = [
            'application_id' => $request->application_id,
            'appl_status'    => $isReturnedApplication ? 'RF' : 'F',
            'processed_by'   => $processed_by,
            'forwarded_to'   => $request->forwarded_to,
            'role_id'        => $request->role_id,
            'is_verified'    => $request->checkboxes ?? 'Yes',
            'query_status'   => $query_status,
            // 'chklist_status' => $chklistStatus,
            'remarks'        => $request->remarks,
            'created_at'     => $this->dbNow,
            'login_id'       => $staffID,
            'queries'        => $queryTypeJson ? json_decode($queryTypeJson, true) : null,
            'raised_by'      => $query_status == 'P' ? $raised_by : $processed_by,
        ];




        $workflowService->record($workflowTable, $workflowPayload);

        $appService->updateApplicationStatus($request->application_id, [
            'status' => $status,
            'processed_by' => $processed_by,
            'updated_at' => $this->dbNow,
        ]);

        if ($request->filled('qc') || $request->filled('qsc')) {
            $qcPayload = [
                'qc' => $request->qc,
                'qsc' => $request->qsc,
            ];
            DB::table($appService->resolveMetaTable($request->application_id, $applicant))
                ->where('application_id', $request->application_id)
                ->update($qcPayload);
            $this->syncAlterationParentQcQsc($request->application_id, $qcPayload);
        }



        if ($role == 'assistantsecretary') {

            $role = 'Assistant Secretary';
        }

        // dd($role); exit;

        return response()->json([
            'status' => "success",
            'message' => "Application Forwarded to $role successfully!",
        ], 201);
    }

    public function forwardApplication_bk27042026(Request $request, $role)
    {


        $staff = Auth::user();

        $staffID = Auth::user()->id;

        $request->validate([
            'application_id' => 'required|string',
            'processed_by'   => 'required|string',
            'forwarded_to'   => 'required|string',
            'role_id'        => 'required|integer',
            'checkboxes'     => 'nullable|string',
            'queryswitch'    => 'nullable|string',
            'queryType'      => 'array',
            'remarks'        => 'nullable|string'
        ]);


        $appService = app(CompetencyApplicationService::class);
        $applicant = $appService->findApplicantWithPayment($request->application_id);

        $applicantStatus = $applicant ? $appService->applicationStatus($applicant) : null;
        $isReturnedApplication = $applicantStatus === 'RE';

        $queryTypeJson = $request->queryType && is_array($request->queryType) && count($request->queryType) > 0
            ? json_encode($request->queryType) : null;

        $processed_by = match ($staff->name) {
            'President'   => 'PR',
            'Secretary'   => 'SE',
            'Supervisor'  => 'S',
            'Supervisor2' => 'S2',
            'Accountant'     => 'A',
            default       => abort(403, 'Unauthorized'),
        };

        $query_status = ($request->queryswitch === 'Yes') ? 'P' : null;
        $raised_by    = ($request->queryswitch === 'Yes') ? $processed_by : $staffID;


        // if ($processed_by == 'A') {
        //     $last_workflow = SupervisorModel::where('application_id', $request->application_id)
        //         ->orderBy('id', 'desc')   // latest entry first
        //         ->first();

        //     $query_status = $last_workflow->query_status == 'P' ? 'P' : '';
        //     if ($last_workflow->query_status == 'P') {
        //         $query_status = 'P';
        //         $queryTypeJson = $last_workflow->queries;
        //     }
        // }




        // DB::table('tnelb_query_applicable')->insert([
        //     'application_id' => $request->application_id,
        //     'query_type'     => $queryTypeJson,
        //     'raised_by'      => $raised_by,
        //     'query_status'   => $query_status,
        //     'created_at'     => now(),
        // ]);


        $formType = (object) [
            'form_id' => app(CompetencyApplicationService::class)->findFormId($request->application_id),
        ];



        $status = match ($staff->name) {
            'President'   => 'A',
            'Secretary'   => $formType->form_id == 1 ? 'F' : 'A',
            'Supervisor'  => $isReturnedApplication ? 'RF' : 'F',
            'Supervisor2' => $isReturnedApplication ? 'RF' : 'F',
            'Accountant'  => 'F',
            default       => abort(403, 'Unauthorized'),
        };


        // Insert data into tnelb_workflow table
        $workflow = SupervisorModel::create([ // Ensure this is the correct model
            'application_id' => $request->application_id,
            'appl_status'    => $isReturnedApplication ? 'RF' : 'F', // Forwarded
            'processed_by'   => $request->processed_by,
            'forwarded_to'   => $request->forwarded_to,
            'role_id'        => $request->role_id,
            'is_verified'    => $request->checkboxes ?? 'Yes',
            'query_status'   => $query_status,
            // "Yes" or "No"
            'remarks'        => $request->remarks,
            'created_at'     => $this->dbNow,
            'login_id'       => $staffID,
            'queries'        => $queryTypeJson,
            'raised_by'      => $query_status == 'P' ? $raised_by : '',
        ]);



        // Update application status
        if ($applicant) {
            $appService->updateApplicationStatus($request->application_id, [
                'status' => $status,
                'processed_by' => $processed_by,
                'updated_at' => $this->dbNow,
            ]);
        }

        return response()->json([
            'status' => "success",
            'message' => "Application Forwarded to $role successfully!",
        ], 201);
    }

    // Forwarded for application  FORM A




    public function forwardApplicationforma(Request $request, $role)
    {

        // dd($request->all());die;

        $staff = Auth::user();

        $staffID = Auth::user()->id;

        $request->validate([
            'application_id' => 'required|string',
            'processed_by'   => 'required|string',
            'forwarded_to'   => 'required|string',
            'role_id'        => 'required|integer',
            'checkboxes'     => 'nullable|string',
            'queryswitch'    => 'nullable|string',
            'queryType'      => 'array',
            'remarks'        => 'nullable|string',
            'staff_verification'  => 'nullable|string',
        ]);






        $applicant = EA_Application_model::where('application_id', $request->application_id)
            ->select('*')
            ->first();

        $applicantStatus = $applicant ? $applicant->application_status : null;
        $isReturnedApplication = $applicantStatus === 'RE';
        $queryTypeJson = $request->queryType && is_array($request->queryType) && count($request->queryType) > 0
            ? json_encode($request->queryType) : null;


        $processed_by = match ($staff->name) {
            'President'   => 'PR',
            'Secretary'   => 'SE',
            'Supervisor'  => 'S',
            'Supervisor2' => 'S2',
            'Assistant Secretary'     => 'A',
            default       => abort(403, 'Unauthorized'),
        };



        $query_status = ($request->queryswitch === 'Yes') ? 'P' : null;
        $raised_by    = ($request->queryswitch === 'Yes') ? $processed_by : $staffID;


        if ($processed_by == 'A') {
            $last_workflow = WorkflowA::where('application_id', $request->application_id)
                ->orderBy('id', 'desc')   // latest entry first
                ->first();

            $query_status = $last_workflow->query_status == 'P' ? 'P' : '';
            if ($last_workflow->query_status == 'P') {
                $query_status = 'P';
                $queryTypeJson = $last_workflow->queries;
            }
        }


       if ($request->applicationType == 'D') {

    //    dd('111'); exit;

                // $digi_officer_check = cl_officers_digichange_logs::where(
                //     'application_id',
                //     $request->application_id
                // )
                // ->orderBy('id', 'desc')
                // ->first();

                // dd($digi_officer_check); exit;

                
                    $digitisationCL = DB::table('mapping_digi_cls')
                    ->where('application_id', $request->application_id)
                    ->first();

                    // dd($digitisationCL); exit;
                    // Insert new digitization details
                    $insertdigi = DB::table('cl_officers_digichange_logs')->insert([
                        'application_id' => $request->application_id,
                        'old_valid_from' => $digitisationCL->from_date,
                        'old_date_ofissue' => $digitisationCL->fissue,
                        'old_valid_to' => $digitisationCL->to_date,
                        'dateof_issue'   => $request->date_of_issue,
                        'valid_from'  => $request->validity_from,
                        'valid_to'    => $request->validity_to,
                        'license_type'   => $request->license_type,
                        'appl_type' =>       $request->applicationType,
                        'ipaddress'      => $request->ip(),
                        'processed_by'  =>$processed_by,
                        'lic_status'     => 1,
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]);

                
            }




        $status = match ($staff->name) {
            'President'   => 'A',
            // 'Secretary'  => $formType->form_id == 1 ? 'F' : 'A',
            'Secretary'   => $isReturnedApplication ? 'RF' : 'F',
            'Supervisor'  => $isReturnedApplication ? 'RF' : 'F',
            'Supervisor2' => $isReturnedApplication ? 'RF' : 'F',
            'Assistant Secretary'  => 'F',
            default       => abort(403, 'Unauthorized'),
        };

        // dd($request->queryswitch);

        // die;
        // dd($request->returnflag);exit;

        $forwarded = $request->forwarded_to;

        $staffVerification = json_decode(
            $request->staff_verification,
            true
        );

        if (!is_array($staffVerification)) {
            $staffVerification = [];
        }

        foreach ($staffVerification as $staffVerify) {

            $staffId = $staffVerify['staff_id'] ?? null;

            if (!$staffId) {
                continue;
            }

            $verifyFlag = (int) (
                $staffVerify['verify_flag'] ?? 0
            );


            $staffDetail = DB::table('cl_staff_tbl')
                ->where('id', $staffId)
                ->first();


            if (!$staffDetail) {
                continue;
            }


            // OTHERS does not have CC verification
            if (
                isset($staffDetail->staff_category) &&
                $staffDetail->staff_category === 'OTHERS'
            ) {
                continue;
            }


            DB::table('cl_staff_detail_adminstore')
                ->updateOrInsert(

                    [
                        'application_id' =>
                        $request->application_id,

                        'staff_cc_no' =>
                        $staffDetail->staff_cc_no,
                    ],

                    [
                        'staff_cc_first_issue' =>
                        $staffDetail->staff_cc_first_issue,

                        'staff_cc_validity_from' =>
                        $staffDetail->staff_cc_validity_from,

                        'staff_cc_validity_to' =>
                        $staffDetail->staff_cc_validity_to,

                        'verify_flag' =>
                        $verifyFlag,

                        'processed_by' =>
                        $staffID,

                        'updated_at' =>
                        now(),

                        'created_at' =>
                        now(),
                    ]
                );
        }
        
        $checklistData = $this->checklistRowsFromRequest($request);
        // dd($applicant->certificate_name); exit;
        // dd(([
        //     'login_id'        => Auth::id(),
        //     'applicant_id'    => $request->application_id,
        //     'cert_license_id' => $applicant->id,
        //     // 'check_id'       => $request->check_id[array_key_first($request->check_id)],
        //     'checklist_json'  => json_encode($checklistData),
        //     'updated_by'      => Auth::id(),
        // ]));
        // exit;


        $Existingcheck = Cl_Checklist_applicant::where('applicant_id', $request->application_id)
            ->where('licence_name', $applicant->license_name)
            ->orderByDesc('id')
            ->first();

        if ($Existingcheck) {
            $Existingcheck->update([

                // 'certificate_name'       => $request->certificate_name,
                'checklist_json'  => json_encode($checklistData),
                'updated_by'      => Auth::id(),
            ]);
        } else {

            // dd( json_encode($checklistData)); exit;

            Cl_Checklist_applicant::create([
                'login_id'        => Auth::id(),
                'applicant_id'    => $request->application_id,
                'cert_license_id' => $applicant->id,
                'licence_name'       => $applicant->license_name,
                'checklist_json'  => json_encode($checklistData),
                'updated_by'      => Auth::id(),
            ]);
        }

        // dd($forwarded);exit;

        // Insert data into tnelb_workflow table
        $workflow = WorkflowA::create([ // Ensure this is the correct model
            'application_id' => $request->application_id,
            'appl_status'    => $isReturnedApplication ? 'RF' : 'F', // Forwarded
            'processed_by'   => $request->processed_by,
            'forwarded_to'   => $forwarded,
            'role_id'        => $request->role_id,
            'is_verified'    => $request->checkboxes ?? 'Yes',
            'query_status'   => $query_status,
            // "Yes" or "No"
            'remarks'        => $request->remarks,
            'created_at'     => now(), // Automatically managed if model has timestamps
            'login_id'       => $staffID,
            'queries'        => $queryTypeJson,
            'raised_by'      => $query_status == 'P' ? $raised_by : '',
        ]);

        WorkflowA::where('application_id', $request->application_id)
            ->where('processed_by', $request->processed_by)
            ->where('role_id', $request->role_id)
            ->orderByDesc('id')
            ->limit(1)
            ->update([
                'created_at' => DB::raw('NOW()'),
            ]);





        EA_Application_model::where('application_id', $request->application_id)
            ->update([
                'application_status' => $status, // Role-based forwarding
                'processed_by'  => $processed_by, // Role-based forwarding
                'updated_at' => DB::raw('NOW()'),
            ]);




        $message = "Application Forwarded to $role successfully!";


        return response()->json([
            'status'  => 'success',
            'message' => $message,
        ], 201);
    }


    public function approveApplicationForma(Request $request, SMSTemplateService $smsTemplateService)
    {

        // dd($request->all()); exit;
        $request->validate([
            'application_id'    => 'required|string',
            'processed_by'      => 'required|string',
            'forwarded_to'      => 'nullable|integer',
            'remarks'           => 'nullable|string',
            'validity_override' => 'nullable|string',
            'oldapplicationId'  => 'nullable|string',
            'qc_validity_date'  => 'nullable|date',
            'bank_validity'     => 'nullable|date',
            'licensename'       => 'required|string',
        ]);

        // ======================================================
        // GET APPLICATION
        // ======================================================

        $application = DB::table('ccl_forma_meta')
            ->where('application_id', $request->application_id)
            ->first();

        if (!$application) {
            return response()->json([
                'error' => 'Application not found'
            ], 404);
        }

        $old_license_number = $application->license_number;

        DB::beginTransaction();

        try {

            $now = now();
            $issuedAt = $now->format('Y-m-d H:i:s');

            $appl_type = trim($application->appl_type);

            $expiresAt = null;
            $newSerial = null;
            $digitisationMapping = null;

            $approveReason = null;

            $getApproveReason = function ($selectedDate, array $candidates) {

                if (empty($selectedDate)) {
                    return null;
                }

                $reasons = [];

                foreach ($candidates as $candidate) {

                    if (empty($candidate['date'])) {
                        continue;
                    }

                    if (
                        Carbon::parse($selectedDate)->toDateString() ===
                        Carbon::parse($candidate['date'])->toDateString()
                    ) {
                        $reasons[] = $candidate['reason'];
                    }
                }

                return !empty($reasons)
                    ? implode(', ', array_unique($reasons))
                    : null;
            };

            // ======================================================
            // UPDATE APPLICATION STATUS
            // ======================================================

            $processed = Auth::user()->name === 'President'
                ? 'PR'
                : 'SE';

            DB::table('ccl_forma_meta')
                ->where('application_id', $request->application_id)
                ->update([
                    'application_status' => 'A',
                    'processed_by'       => $processed,
                    'updated_at'         => $now,
                ]);

            // ======================================================
            // GET LICENCE MASTER
            // ======================================================

            $form = DB::table('mst_licences')
                ->where('cert_licence_code', $request->licensename)
                ->where('status', 1)
                ->first();

            if (!$form) {
                throw new \Exception('Licence master record not found.');
            }

            // ======================================================
            // GET VALIDITY MONTHS
            // ======================================================

            $monthsToAdd = null;

            if (!in_array($appl_type, ['A'])) {

                $validity = DB::table('mst_fees_validity')
                    ->where('licence_id', $form->id)
                    ->where('form_type', $appl_type)
                    ->where('status', 1)
                    ->whereDate('validity_start_date', '<=', $now)
                    ->orderBy('validity_start_date', 'desc')
                    ->first();


                // dd($validity); exit;

                if (!$validity) {
                    throw new \Exception(
                        'Licence validity configuration not found.'
                    );
                }

                $monthsToAdd = $validity->validity;
            }

            // ======================================================
            // STAFF VERIFICATION
            // ======================================================

            $staffVerification = json_decode(
                $request->staff_verification,
                true
            );

            if (!is_array($staffVerification)) {
                $staffVerification = [];
            }

            foreach ($staffVerification as $staffVerify) {

                $staffId = $staffVerify['staff_id'] ?? null;

                if (!$staffId) {
                    continue;
                }

                $staffDetail = DB::table('cl_staff_tbl')
                    ->where('id', $staffId)
                    ->first();

                if (!$staffDetail) {
                    continue;
                }

                // OTHERS does not require CC verification.
                if (($staffDetail->staff_category ?? '') === 'OTHERS') {
                    continue;
                }

                DB::table('cl_staff_detail_adminstore')->updateOrInsert(
                    [
                        'application_id' => $request->application_id,
                        'staff_cc_no'    => $staffDetail->staff_cc_no,
                    ],
                    [
                        'staff_cc_first_issue' =>
                        $staffDetail->staff_cc_first_issue,

                        'staff_cc_validity_from' =>
                        $staffDetail->staff_cc_validity_from,

                        'staff_cc_validity_to' =>
                        $staffDetail->staff_cc_validity_to,

                        'verify_flag' =>
                        (int) ($staffVerify['verify_flag'] ?? 0),

                        'processed_by' => Auth::user()->id,
                        'updated_at'   => $now,
                        'created_at'   => $now,
                    ]
                );
            }

            // ======================================================
            // CHECKLIST DATA
            // ======================================================

            $checkIds = $request->input('check_id', []);
            $checklists = $request->input('checklists', []);
            $statuses = $request->input('status', []);

            $checklistData = [];

            foreach ($checkIds as $id => $checkId) {
                $checklistData[] = [
                    'id'      => $checkId,
                    'checked' => (int) ($checklists[$id] ?? 0),
                    'verify'  => (int) ($statuses[$id] ?? 0),
                ];
            }

            // ======================================================
            // UPDATE ACTIVE STAFF STATUS
            // ======================================================

            DB::table('cl_staff_tbl')
                ->where('application_id', $request->application_id)
                ->where('staff_flag', '1')
                ->update([
                    'staff_status' => 'A',
                    'updated_at'   => $now,
                ]);

            // ======================================================
            // COMMON SERIAL GENERATION
            // ======================================================

            $generateSerial = function ($prefix) {

                $yearMonth = now()->format('Ym');

                $lastSerial = DB::table('cl_forma_lic')
                    ->where('license_number', 'LIKE', "L{$prefix}{$yearMonth}%")
                    ->orderByDesc('license_number')
                    ->value('license_number');

                $next = $lastSerial
                    ? str_pad(
                        (int) substr($lastSerial, -5) + 1,
                        5,
                        '0',
                        STR_PAD_LEFT
                    )
                    : '00001';

                return "L{$prefix}{$yearMonth}{$next}";
            };

            // ======================================================
            // R = RENEWAL
            // ======================================================

            // ======================================================
            // R = RENEWAL
            // ======================================================

            if ($appl_type === 'R') {

                // ==============================================
                // GET PREVIOUS LICENCE EXPIRY
                // ==============================================

                $oldExpiry = DB::table('cl_forma_lic')
                    ->where('application_id', $request->oldapplicationId)
                    ->value('valid_to');

                if (!$oldExpiry) {
                    throw new \Exception(
                        'Previous licence expiry date not found.'
                    );
                }

                if (empty($monthsToAdd)) {
                    throw new \Exception(
                        'Licence validity months not configured.'
                    );
                }

                // ==============================================
                // CALCULATE CONFIGURED EXPIRY DATE
                // ==============================================

                // $configuredExpiry = Carbon::parse($oldExpiry)
                //     ->addMonths((int) $monthsToAdd)
                //     ->subDay();

                $configuredExpiry = Carbon::today()
                    ->addMonths((int) $monthsToAdd)
                    ->subDay();

                // ==============================================
                // COLLECT ALL VALIDITY DATES
                // ==============================================
                // dd($configuredExpiry); exit;
                $expiryDates = collect();

                // Licence configured validity
                $expiryDates->push($configuredExpiry);


                // dd($expiryDates); exit;

                // QC validity
                if (!empty($request->qc_validity_date)) {

                    $expiryDates->push(
                        Carbon::parse($request->qc_validity_date)
                    );
                }

                // Bank validity
                if (!empty($request->bank_validity)) {

                    $expiryDates->push(
                        Carbon::parse($request->bank_validity)
                    );
                }

                // ==============================================
                // SELECT EARLIEST EXPIRY DATE
                // ==============================================

                $expiresAt = $expiryDates
                    ->min()
                    ->toDateString();

                $approveReason = $getApproveReason($expiresAt, [
                    [
                        'date' => $configuredExpiry,
                        'reason' => 'Actual Validity Date'
                    ],
                    [
                        'date' => $request->qc_validity_date,
                        'reason' => 'QC Validity'
                    ],
                    [
                        'date' => $request->bank_validity,
                        'reason' => 'Bank Validity'
                    ],
                ]);

                // ==============================================
                // GET PREVIOUS LICENCE DETAILS
                // ==============================================

                $licenseDetails = DB::table('cl_forma_lic')
                    ->where('license_number', $old_license_number)
                    ->orderByDesc('id')
                    ->first();

                if (!$licenseDetails) {
                    throw new \Exception(
                        'Previous license record not found.'
                    );
                }

                // Preserve original licence issue date
                $issuedAt = $licenseDetails->dateof_issue;

                $valid_from = \Carbon\Carbon::parse($licenseDetails->valid_to)
                    ->addDay()
                    ->toDateString();

                // Preserve the existing licence number
                $newSerial = $application->license_number;

                // ==============================================
                // CHECK EXISTING APPLICATION LICENCE
                // ==============================================

                $alreadyExists = DB::table('cl_forma_lic')
                    ->where('application_id', $request->application_id)
                    ->exists();

                // ==============================================
                // INSERT RENEWAL LICENCE
                // ==============================================

                if (!$alreadyExists) {

                    DB::table('cl_forma_lic')->insert([

                        'application_id' => $request->application_id,

                        'license_number' => $application->license_number,

                        'issued_by' => Auth::user()->roles_id,

                        'dateof_issue' => $issuedAt,

                        'valid_from' => $valid_from,

                        'valid_to' => $expiresAt,

                        'cert_status' => 'A',

                        'lic_status' => 'A',

                         'actual_validityto' => $configuredExpiry,

                         'approve_reason' => $approveReason,

                        'cert_pdf' => '',

                        'created_at' => $now,

                        'updated_at' => $now,
                    ]);

                    DB::table('ccl_forma_meta')
                        ->where('application_id', $request->application_id)
                        ->update([
                            'license_number' => $application->license_number,
                        ]);
                }

                    $Validfrom     = $valid_from;

                // else {
                //             $expiresAt = $expiresAt;
                //                  $newSerial = $application->license_number; 
                // }
            }

            // ======================================================
            // D = DIGITISATION
            // ======================================================
// dd($appl_type); exit;
            elseif ($appl_type === 'D') {

            // dd($request->all()); exit;

                $newSerial = $generateSerial($application->license_name);

                $digitisationCL = DB::table('mapping_digi_cls')
                    ->where('application_id', $request->application_id)
                    ->first();

                $configuredExpiry = Carbon::parse($request->validity_from)
                    ->addMonths((int) $monthsToAdd)
                    ->subDay();

                // dd($digitisationCL); exit;

                if (!$digitisationCL) {
                    throw new \Exception(
                        'Digitisation mapping record not found.'
                    );
                }
                //  $expiresAt = $digitisationCL->to_date;

                if (!empty($digitisationCL->clnumber)) {

                    $oldCLNumber = $digitisationCL->clnumber;

                    DB::table('public.cc_digitisation_map')->insert([
                        'application_id' => $request->application_id,
                        'old_cl_no'      => $oldCLNumber,
                        'new_cl_no'      => $newSerial,
                        'updated_by'     => Auth::user()->roles_id,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ]);

                    $digitisationMapping = [
                        'old_cl_no' => $oldCLNumber,
                        'new_cl_no' => $newSerial,
                    ];
                }

                    // Insert new digitization details
                 $digitisationCL = DB::table('mapping_digi_cls')
                    ->where('application_id', $request->application_id)
                    ->first();

                    // dd($digitisationCL); exit;
                    // Insert new digitization details
                    $insertdigi = DB::table('cl_officers_digichange_logs')->insert([
                        'application_id' => $request->application_id,
                        'old_valid_from' => $digitisationCL->from_date,
                        'old_date_ofissue' => $digitisationCL->fissue,
                        'old_valid_to' => $digitisationCL->to_date,
                        'dateof_issue'   => $request->date_of_issue,
                        'valid_from'  => $request->validity_from,
                        'valid_to'    => $request->validity_to,
                        'license_type'   => $request->license_type,
                        'appl_type' =>       $request->applicationType,
                        'ipaddress'      => $request->ip(),
                        'processed_by'  => 'PR',
                        'lic_status'     => 1,
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]);


                 $insertmapping_digi_cls = DB::table('mapping_digi_cls')
                ->where('application_id', $request->application_id)
                ->update([
                    'fissue'         => $request->date_of_issue,
                    'from_date'      => $request->validity_from,
                    'to_date'        => $request->validity_to,
                    'officer_change' => 1
                ]);

                
                $expiresAt = $digitisationCL->to_date;
                // DB::table('cl_forma_lic')->insert([

                //     'application_id' => $request->application_id,
                //     'license_number' => $newSerial,
                //     'issued_by'      => Auth::user()->roles_id,
                //     'dateof_issue'   => $digitisationCL->fissue,
                //     'valid_from'     => $digitisationCL->from_date,
                //     'valid_to'       => $expiresAt,
                //     'cert_status'   => 'A',
                //     'cert_pdf'      => '',
                //     'created_at'    => $now,
                //     'updated_at'    => $now,
                // ]);

                $approveReason = $getApproveReason($request->validity_to, [
                    [
                        'date' => $configuredExpiry,
                        'reason' => 'Actual Validity Date'
                    ],
                ]);

                if (empty($approveReason)) {
                        $approveReason = 'Digitisation Validity';
                    }

                  DB::table('cl_forma_lic')->insert([

                    'application_id' => $request->application_id,
                    'license_number' => $newSerial,
                    'issued_by'      => Auth::user()->roles_id,
                    'dateof_issue'   => $request->date_of_issue,
                    'valid_from'  => $request->validity_from,
                    'valid_to'    => $request->validity_to,
                    'actual_validityto' => $configuredExpiry,
                    'lic_status' => 'A',
                    'cert_status'   => 'A',
                    'cert_pdf'      => '',
                    'approve_reason' => $approveReason,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);

                DB::table('ccl_forma_meta')
                    ->where('application_id', $request->application_id)
                    ->update([
                        'license_number' => $newSerial,

                    ]);

                    $issuedAt = $request->date_of_issue;

                    $Validfrom = $request->validity_from;
            }

            // ======================================================
            // D = DIGITISATION
            // ======================================================


            // elseif ($appl_type === 'D') {

            //     $newSerial = $generateSerial($application->license_name);

            //     $digitisationCL = DB::table('mapping_digi_cls')
            //         ->where('application_id', $request->application_id)
            //         ->first();

            //     if (!$digitisationCL) {
            //         throw new \Exception('Digitisation mapping record not found.');
            //     }

            //     // Original issue date
            //     $issuedAt = $digitisationCL->fissue;

            //     // Start with the original digitisation expiry date.
            //     $expiryDates = collect();

            //     if (!empty($digitisationCL->to_date)) {
            //         $expiryDates->push(
            //             Carbon::parse($digitisationCL->to_date)->startOfDay()
            //         );
            //     }

            //     // Add QC validity date.
            //     if (!empty($request->qc_validity_date)) {
            //         $expiryDates->push(
            //             Carbon::parse($request->qc_validity_date)->startOfDay()
            //         );
            //     }

            //     // Add Bank validity date.
            //     if (!empty($request->bank_validity)) {
            //         $expiryDates->push(
            //             Carbon::parse($request->bank_validity)->startOfDay()
            //         );
            //     }

            //     if ($expiryDates->isEmpty()) {
            //         throw new \Exception('No valid expiry date found for digitisation.');
            //     }

            //     // Select the earliest date among QC, Bank and digitisation expiry.
            //     $expiresAt = $expiryDates->min()->toDateString();

            //     if (!empty($digitisationCL->clnumber)) {

            //         $oldCLNumber = $digitisationCL->clnumber;

            //         DB::table('public.cc_digitisation_map')->insert([
            //             'application_id' => $request->application_id,
            //             'old_cl_no'      => $oldCLNumber,
            //             'new_cl_no'      => $newSerial,
            //             'updated_by'     => $request->roleid,
            //             'created_at'     => $now,
            //             'updated_at'     => $now,
            //         ]);

            //         $digitisationMapping = [
            //             'old_cl_no' => $oldCLNumber,
            //             'new_cl_no' => $newSerial,
            //         ];
            //     }

            //     DB::table('cl_forma_lic')->insert([
            //         'application_id' => $request->application_id,
            //         'license_number' => $newSerial,
            //         'issued_by'      => $request->roleid,
            //         'dateof_issue'   => $digitisationCL->fissue,
            //         'valid_from'     => $digitisationCL->from_date,
            //         'valid_to'       => $expiresAt,
            //         'cert_status'    => 'A',
            //         'cert_pdf'       => '',
            //         'created_at'     => $now,
            //         'updated_at'     => $now,
            //     ]);

            //     DB::table('ccl_forma_meta')
            //         ->where('application_id', $request->application_id)
            //         ->update([
            //             'license_number' => $newSerial,
            //         ]);
            // }



            // ======================================================
            // N = NEW / FRESH APPLICATION
            // ======================================================

            elseif ($appl_type === 'N') {

                // Fresh application: use today's date as the base.
                $baseExpiry = $now->copy();

                // Add configured validity months.
                $configuredExpiry = $baseExpiry
                    ->copy()
                    ->addMonths($monthsToAdd)
                    ->subDay();

                // Collect all expiry dates.
                $expiryDates = collect();
                $expiryDates->push($configuredExpiry);

                // QC validity.
                if (!empty($request->qc_validity_date)) {
                    $expiryDates->push(
                        Carbon::parse($request->qc_validity_date)
                    );
                }

                // =====================================
                // QC CERTIFICATE HOLDER'S 80TH BIRTHDAY
                // =====================================

                if (!empty($request->staff_cc_no)) {

                    $certificate = DB::table('cc_forms_cert')
                        ->where('certificate_no', trim($request->staff_cc_no))
                        ->where('cert_status', 'A')
                        ->orderByDesc('cc_id')
                        ->first();

                    if (!$certificate) {
                        throw new \Exception('QC/QSC certificate not found.');
                    }

                    // Get applicant details.
                    $applicant = DB::table('cc_form_s_meta')
                        ->where('application_id', $certificate->application_id)
                        ->first();

                    if (!$applicant) {
                        throw new \Exception('Applicant details not available.');
                    }

                    // Get applicant DOB.
                    $dob = DB::table('tnelb_registers')
                        ->where('login_id', $applicant->login_id)
                        ->value('date_of_birth');

                    if (empty($dob)) {
                        throw new \Exception('Applicant date of birth not available.');
                    }

                    // Calculate 80th birthday.
                    $eightiethBirthday = Carbon::parse($dob)
                        ->addYears(80)
                        ->startOfDay();

                    // Licence must expire one day before 80th birthday.
                    $ageExpiryDate = $eightiethBirthday
                        ->copy()
                        ->subDay();

                    // Applicant already reached 80 years.
                    if ($eightiethBirthday->lessThanOrEqualTo($now->copy()->startOfDay())) {
                        throw new \Exception(
                            'Applicant has already attained 80 years of age.'
                        );
                    }

                    // Add 80th birthday expiry limit.
                    $expiryDates->push($ageExpiryDate);
                }

                // Bank validity.
                if (!empty($request->bank_validity)) {
                    $expiryDates->push(
                        Carbon::parse($request->bank_validity)
                    );
                }

                // Select the earliest expiry date.
                $expiresAt = $expiryDates
                    ->min()
                    ->toDateString();

                $approveCandidates = [
                        [
                            'date' => $configuredExpiry,
                            'reason' => 'Actual Validity Date'
                        ],
                        [
                            'date' => $request->qc_validity_date,
                            'reason' => 'QC Validity'
                        ],
                        [
                            'date' => $request->bank_validity,
                            'reason' => 'Bank Validity'
                        ],
                    ];

                    // 80 years age limit
                    if (isset($ageExpiryDate)) {
                        $approveCandidates[] = [
                            'date' => $ageExpiryDate,
                            'reason' => '80 Years Age Limit'
                        ];
                    }

                    $approveReason = $getApproveReason(
                        $expiresAt,
                        $approveCandidates
                    );

                // Get existing application licence number.
                $newSerial = $application->license_number;

                if (empty($newSerial)) {
                    $newSerial = $generateSerial($application->license_name);
                }

                // Prevent duplicate licence records.
                $alreadyExists = DB::table('cl_forma_lic')
                    ->where('application_id', $request->application_id)
                    ->exists();

                if (!$alreadyExists) {

                    DB::table('cl_forma_lic')->insert([
                        'application_id' => $request->application_id,
                        'license_number' => $newSerial,
                        'issued_by'      => Auth::user()->roles_id,
                        'dateof_issue'   => $issuedAt,
                        'valid_from'     => $now->format('Y-m-d'),
                        'valid_to'       => $expiresAt,
                        'actual_validityto' => $configuredExpiry,
                        'lic_status' => 'A',
                        'cert_status'    => 'A',
                        'cert_pdf'       => '',
                        'approve_reason' => $approveReason,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ]);

                    DB::table('ccl_forma_meta')
                        ->where('application_id', $request->application_id)
                        ->update([
                            'license_number' => $newSerial,
                        ]);
                }

                $Validfrom     = $now->format('Y-m-d');
            }
            // ======================================================
            // A = ALTERATION
            // ======================================================

            elseif ($appl_type === 'A') {

                //    dd('alteration'); exit;

                $previousLicense = DB::table('cl_forma_lic')
                    ->where('application_id', $request->oldapplicationId)
                    ->orderByDesc('id')
                    ->first();

                $metadata = DB::table('ccl_forma_meta')
                    ->where('application_id', $request->application_id)
                    ->orderByDesc('id')
                    ->first();

                $oldExpiry = $previousLicense->actual_validityto ?? null;

                // dd($oldExpiry); exit;

                $validityDates = collect();

                // QC Validity Date
                if (!empty($request->qc_validity_date)) {
                    $validityDates->push(
                        Carbon::parse($request->qc_validity_date)->startOfDay()
                    );
                }

                // Bank Validity Date
                if (!empty($request->bank_validity)) {
                    $validityDates->push(
                        Carbon::parse($request->bank_validity)->startOfDay()
                    );
                }

                if ($validityDates->isNotEmpty() && !empty($oldExpiry)) {

                    // Add existing licence expiry date
                    $validityDates->push(
                        Carbon::parse($oldExpiry)->startOfDay()
                    );

                    // Get minimum date among Licence, QC and Bank
                    $newValidTo = $validityDates
                        ->min()
                        ->toDateString();

                     $valid_from = \Carbon\Carbon::parse($previousLicense->valid_to)
                    ->addDay()
                    ->toDateString();

                        

                        $approveReason = $getApproveReason($newValidTo, [
                                [
                                    'date' => $oldExpiry,
                                    'reason' => 'Actual Licence Validity (Renewal)'
                                ],
                                [
                                    'date' => $request->qc_validity_date,
                                    'reason' => 'QC Validity'
                                ],
                                [
                                    'date' => $request->bank_validity,
                                    'reason' => 'Bank Validity'
                                ],
                            ]);

                    // dd($newValidTo); exit;

                    // Check whether licence already exists
                    $alreadyExists = DB::table('cl_forma_lic')
                        ->where('application_id', $request->application_id)
                        ->exists();


                    $issuedAt = $previousLicense->dateof_issue;
                    if (!$alreadyExists) {

                //       dd([
                //     'application_id' => $request->application_id,
                //     'license_number' => $newSerial,
                //     'issued_by' => Auth::user()->roles_id,
                //     'dateof_issue' => $previousLicense->dateof_issue ?? $issuedAt,
                //     'valid_from' => $valid_from,
                //     'valid_to' => $newValidTo,
                //     'actual_validityto' => $previousLicense->actual_validityto ?? null,
                //     'cert_status' => 'A',
                //     'lic_status' => 'A',
                //     'cert_pdf' => '',
                //     'approve_reason' => $approveReason,
                //     'created_at' => $now->toDateTimeString(),
                //     'updated_at' => $now->toDateTimeString(),
                // ]);exit;

                        if($metadata->extension == '1'){

                            DB::table('cl_forma_lic')->insert([
                                'application_id' => $request->application_id,
                                'license_number' => $previousLicense->license_number,
                                'issued_by'      => Auth::user()->roles_id,
                                'dateof_issue'   => $previousLicense->dateof_issue ?? $issuedAt,
                                'valid_from'     => $valid_from,
                                'valid_to'       => $newValidTo,
                                'actual_validityto' => $previousLicense->actual_validityto,
                                'cert_status'    => 'A',
                                'lic_status' => 'A',
                                'cert_pdf'       => '',
                                'approve_reason' => $approveReason,
                                'created_at'     => $now,
                                'updated_at'     => $now,
                            ]);

                            $Validfrom     = $valid_from;
                        } else {
                             DB::table('cl_forma_lic')->insert([
                                'application_id' => $request->application_id,
                                'license_number' => $previousLicense->license_number,
                                'issued_by'      => Auth::user()->roles_id,
                                'dateof_issue'   => $previousLicense->dateof_issue ?? $issuedAt,
                                // 'valid_from'     => $previousLicense->valid_from,
                                'valid_from'     => $valid_from,
                                'valid_to'       => $newValidTo,
                                'actual_validityto' => $previousLicense->actual_validityto,
                                'cert_status'    => 'A',
                                'lic_status' => 'A',
                                'cert_pdf'       => '',
                                'approve_reason' => $approveReason,
                                'created_at'     => $now,
                                'updated_at'     => $now,
                            ]);
                             $Validfrom     = $valid_from;
                        }

                      

                        DB::table('ccl_forma_meta')
                            ->where('application_id', $request->application_id)
                            ->update([
                                'license_number' => $application->license_number,
                            ]);

                        $expiresAt = $newValidTo;
                        $newSerial = $previousLicense->license_number;

                        // --need to change--------
                        
                        //  dd($expiresAt, $newSerial); exit;
                    } else {
                        $expiresAt = $valid_from;
                        $newSerial = $previousLicense->license_number;
                        $Validfrom     = $valid_from;
                    }
                }
            }

            // ======================================================
            // WORKFLOW INSERT
            // ======================================================

            $workflowId = DB::table('tnelb_workflow_a')->insertGetId([

                'application_id' => $request->application_id,
                'processed_by'   => $request->processed_by,
                'role_id'        => Auth::user()->roles_id,
                'appl_status'    => 'A',

                'remarks' => $request->remarks
                    ?? 'No remarks provided',

                'forwarded_to' => $request->forwarded_to,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);

            DB::table('tnelb_workflow_a')
                ->where('id', $workflowId)
                ->update([
                    'created_at' => DB::raw('NOW()'),
                    'updated_at' => DB::raw('NOW()'),
                ]);

            // ======================================================
            // COMMIT
            // ======================================================

            // DB::commit();

            // $applicationIdForPdf = $request->application_id;
            // app()->terminating(fn () => $this->storeFormALicencePdfs($applicationIdForPdf));

            DB::commit();

            if ($appl_type == 'A') {
                $type = 'Alteration Application';
            } elseif ($appl_type == 'N') {
                $type = 'New Application';
            } elseif ($appl_type == 'R') {
                $type = 'Renewal Application';
            } else {
                $type = 'Digitisation Application';
            }

            $smsMessage = $smsTemplateService->generateMessage(7, [
                'var1' => $type,
                'var2' => $newSerial
            ]);
            $applicationIdForPdf = $request->application_id;

            $this->storeFormALicencePdfs($applicationIdForPdf);
            // dd($$applicationIdForPdf); exit;
            // ======================================================
            // SUCCESS RESPONSE
            // ======================================================

            return response()->json([

                'status' => 'success',

                'message' => $appl_type === 'R' && $expiresAt
                    ? 'Renewal expires on ' . date('d/m/Y', strtotime($expiresAt))
                    : (
                        $expiresAt
                        ? 'License expires on ' . date('d/m/Y', strtotime($expiresAt))
                        : 'Application approved successfully.'
                    ),

                'license_number' => $newSerial,
                'issued_at'      => $issuedAt,
                'expires_at'     => $expiresAt,
                'digitisation'   => $digitisationMapping,
                'smsMessage'     => $smsMessage,
                'valid_from'     => $Validfrom

            ], 200);
        } catch (\Exception $e) {

            DB::rollBack();

            return response()->json([
                'error' => 'Approval failed',
                'msg'   => $e->getMessage(),
            ], 500);
        }
    }


    public function approveApplicationForma_bk(Request $request)
    {

        // dd($request->all());exit;
        $request->validate([
            'application_id'    => 'required|string',
            'processed_by'      => 'required|string',
            'forwarded_to'      => 'nullable|integer',
            'remarks'           => 'nullable|string',
            'validity_override' => 'nullable|string',
            'oldapplicationId'  => 'nullable|string',
            'qc_validity_date'  => 'nullable|date',
            'bank_validity'     => 'nullable|date',
            'licensename'       => 'required|string',
        ]);

        /* ----------------------------------------------------------
     * GET APPLICATION
     * ---------------------------------------------------------- */

        $application = DB::table('ccl_forma_meta')
            ->where('application_id', $request->application_id)
            ->first();

        if (!$application) {
            return response()->json([
                'error' => 'Application not found'
            ], 404);
        }

        $old_license_number = $application->license_number;

        DB::beginTransaction();

        try {

            /* ======================================================
         * BASIC UPDATE
         * ====================================================== */

            $processed = Auth::user()->name === 'President'
                ? 'PR'
                : 'SE';

            DB::table('ccl_forma_meta')
                ->where('application_id', $request->application_id)
                ->update([
                    'application_status' => 'A',
                    'processed_by'       => $processed,
                    'updated_at'         => now(),
                ]);


            /* ======================================================
         * BASIC VARIABLES
         * ====================================================== */

            $appl_type = trim($application->appl_type);

            $issuedAt  = now()->format('Y-m-d H:i:s');
            $expiresAt = null;
            $newSerial = null;

            // Always initialize this so response does not fail
            $digitisationMapping = null;


            /* ======================================================
         * GET LICENCE MASTER
         * ====================================================== */

            $form = DB::table('mst_licences')
                ->where('cert_licence_code', $request->licensename)
                ->where('status', 1)
                ->first();

            if (!$form) {
                throw new \Exception(
                    'Licence master record not found.'
                );
            }


            /* ======================================================
         * GET VALIDITY MONTHS
         *
         * A and D don't use normal validity configuration here
         * ====================================================== */
            $staffID = Auth::user()->id;
            $monthsToAdd = null;

            if ($appl_type !== 'A' && $appl_type !== 'D') {

                $validity = DB::table('mst_fees_validity')
                    ->where('licence_id', $form->id)
                    ->where('form_type', $appl_type)
                    ->where('status', 1)
                    ->whereDate(
                        'validity_start_date',
                        '<=',
                        now()
                    )
                    ->orderBy(
                        'validity_start_date',
                        'desc'
                    )
                    ->first();

                // dd($validity);
                // exit;

                if (!$validity) {
                    throw new \Exception(
                        'Licence validity configuration not found.'
                    );
                }

                $monthsToAdd = $validity->validity;
            }



            $staffVerification = json_decode(
                $request->staff_verification,
                true
            );

            if (!is_array($staffVerification)) {
                $staffVerification = [];
            }

            foreach ($staffVerification as $staffVerify) {

                $staffId = $staffVerify['staff_id'] ?? null;

                if (!$staffId) {
                    continue;
                }

                $verifyFlag = (int) (
                    $staffVerify['verify_flag'] ?? 0
                );


                $staffDetail = DB::table('cl_staff_tbl')
                    ->where('id', $staffId)
                    ->first();


                if (!$staffDetail) {
                    continue;
                }


                // OTHERS does not have CC verification
                if (
                    isset($staffDetail->staff_category) &&
                    $staffDetail->staff_category === 'OTHERS'
                ) {
                    continue;
                }


                DB::table('cl_staff_detail_adminstore')
                    ->updateOrInsert(

                        [
                            'application_id' =>
                            $request->application_id,

                            'staff_cc_no' =>
                            $staffDetail->staff_cc_no,
                        ],

                        [
                            'staff_cc_first_issue' =>
                            $staffDetail->staff_cc_first_issue,

                            'staff_cc_validity_from' =>
                            $staffDetail->staff_cc_validity_from,

                            'staff_cc_validity_to' =>
                            $staffDetail->staff_cc_validity_to,

                            'verify_flag' =>
                            $verifyFlag,

                            'processed_by' =>
                            $staffID,

                            'updated_at' =>
                            now(),

                            'created_at' =>
                            now(),
                        ]
                    );
            }
            $checklistData = [];

            $checkIds = $request->input('check_id', []);
            $checklists = $request->input('checklists', []);
            $statuses = $request->input('status', []);

            foreach ($checkIds as $id => $checkId) {

                $checklistData[] = [
                    'id'      => $checkId,
                    'checked' => (int) ($checklists[$id] ?? 0),
                    'verify'  => (int) ($statuses[$id] ?? 0),
                ];
            }


            $staffRecords = DB::table('cl_staff_tbl')
                ->where('application_id', $request->application_id)
                ->get();

            // dd($staffRecords); exit;

            foreach ($staffRecords as $staff) {
                if ($staff->staff_flag == '1') {
                    DB::table('cl_staff_tbl')
                        ->where('id', $staff->id)
                        ->update([
                            'staff_status' => 'A',
                            'updated_at' => now(),
                        ]);
                }
            }


            /* ======================================================
         * EXPIRY CALCULATION
         * ====================================================== */

            if ($appl_type === 'R') {

                /*
             * Renewal
             * Old expiry + configured validity
             */

                $oldExpiry = DB::table('cl_forma_lic')
                    ->where(
                        'application_id',
                        $request->oldapplicationId
                    )
                    ->value('valid_to');

                $baseExpiry = $oldExpiry
                    ? Carbon::parse($oldExpiry)
                    : now();

                $expiresAt = $baseExpiry
                    ->copy()
                    ->addMonths($monthsToAdd)
                    ->toDateString();
            } elseif ($appl_type === 'A') {


                $oldExpiry = DB::table('cl_forma_lic')
                    ->where(
                        'application_id',
                        $request->oldapplicationId
                    )
                    ->value('valid_to');

                $expiresAt = $oldExpiry;
            } elseif ($appl_type === 'D') {

                $cl_digitization = DB::table('mapping_digi_cls')
                    ->where('application_id', $request->application_id)
                    ->first();

                // to_date

                // dd($cl_digitization); exit;

                $expiresAt = $cl_digitization->to_date;
            }



            // ======================================================
            // VALIDITY OVERRIDE / EXPIRY DATE CALCULATION
            // ======================================================

            if ($appl_type === 'N') {

                // Collect all available expiry dates.
                $expiryDates = collect();

                // Configured licence validity expiry.
                if (!empty($expiresAt)) {
                    $expiryDates->push(
                        \Carbon\Carbon::parse($expiresAt)
                    );
                }

                // QC validity date.
                if (!empty($request->qc_validity_date)) {
                    $expiryDates->push(
                        \Carbon\Carbon::parse($request->qc_validity_date)
                    );
                }

                // Bank validity date.
                if (!empty($request->bank_validity)) {
                    $expiryDates->push(
                        \Carbon\Carbon::parse($request->bank_validity)
                    );
                }

                // Store the earliest available date.
                if ($expiryDates->isNotEmpty()) {
                    $expiresAt = $expiryDates
                        ->sort()
                        ->first()
                        ->toDateString();
                }
            } elseif (
                $request->validity_override === 'YES' &&
                $expiresAt !== null
            ) {

                // Keep your existing validity override logic
                // for R, A and D applications here unchanged.

            }

            /* ======================================================
         * LICENSE INSERT / UPDATE
         * ====================================================== */


            /*
         * ======================================================
         * R = RENEWAL
         * ======================================================
         */

            if ($appl_type === 'R') {

                $license_validitydetails = DB::table('cl_forma_lic')
                    ->where(
                        'license_number',
                        $old_license_number
                    )
                    ->orderByDesc('id')
                    ->first();

                if (!$license_validitydetails) {
                    throw new \Exception(
                        'Previous license record not found.'
                    );
                }

                /*
             * Keep original issue date
             */

                $issuedAt =
                    $license_validitydetails->dateof_issue;

                $validityfrom =
                    now()->format('Y-m-d');


                DB::table('cl_forma_lic')->insert([

                    'application_id' =>
                    $request->application_id,

                    'license_number' =>
                    $application->license_number,

                    'issued_by' =>
                    $request->roleid,

                    'dateof_issue' =>
                    $issuedAt,

                    'valid_from' =>
                    $validityfrom,

                    'valid_to' =>
                    $expiresAt,

                    'cert_status' =>
                    'A',

                    'cert_pdf' =>
                    '',

                    'created_at' =>
                    now(),

                    'updated_at' =>
                    now(),
                ]);


                /*
             * Response license number
             */

                $newSerial =
                    $application->license_number;
            }


            /*
         * ======================================================
         * D = DIGITISATION
         * ======================================================
         */ elseif ($appl_type === 'D') {

                dd('Digitisation');
                exit;

                $prefix =
                    $application->license_name;

                $yearMonth =
                    now()->format('Ym');


                /*
             * Find last generated licence
             */

                $lastSerial = DB::table('cl_forma_lic')
                    ->where(
                        'license_number',
                        'LIKE',
                        "L{$prefix}{$yearMonth}%"
                    )
                    ->orderByDesc('license_number')
                    ->value('license_number');


                /*
             * Generate next serial
             */

                $next = $lastSerial
                    ? str_pad(
                        (int) substr(
                            $lastSerial,
                            -5
                        ) + 1,
                        5,
                        '0',
                        STR_PAD_LEFT
                    )
                    : '00001';


                $newSerial =
                    "L{$prefix}{$yearMonth}{$next}";


                /*
             * Check digitisation mapping
             */

                $digitisationCL = DB::table(
                    'mapping_digi_cls'
                )
                    ->where(
                        'application_id',
                        $request->application_id
                    )
                    ->first();


                /*
             * OLD CL EXISTS
             */

                if (
                    $digitisationCL
                    && !empty($digitisationCL->clnumber)
                ) {

                    $oldCLNumber =
                        $digitisationCL->clnumber;


                    /*
                 * IMPORTANT:
                 * Explicit public schema
                 */

                    DB::table(
                        'public.cc_digitisation_map'
                    )->insert([

                        'application_id' =>
                        $request->application_id,

                        'old_cl_no' =>
                        $oldCLNumber,

                        'new_cl_no' =>
                        $newSerial,

                        'updated_by' =>
                        $request->roleid,

                        'created_at' =>
                        now(),

                        'updated_at' =>
                        now(),
                    ]);


                    /*
                 * Response mapping
                 */

                    $digitisationMapping = [

                        'old_cl_no' =>
                        $oldCLNumber,

                        'new_cl_no' =>
                        $newSerial,
                    ];


                    /*
                 * Create the NEW licence also
                 *
                 * If your requirement is that mapping-only
                 * should happen here, remove this block.
                 */

                    DB::table('cl_forma_lic')->insert([

                        'application_id' =>
                        $request->application_id,

                        'license_number' =>
                        $newSerial,

                        'issued_by' =>
                        $request->roleid,

                        'dateof_issue' =>
                        $issuedAt,

                        'valid_from' =>
                        $issuedAt,

                        'valid_to' =>
                        $expiresAt,

                        'cert_status' =>
                        'A',

                        'cert_pdf' =>
                        '',

                        'created_at' =>
                        now(),

                        'updated_at' =>
                        now(),
                    ]);
                }


                /*
             * OLD CL DOES NOT EXIST
             */ else {

                    DB::table('cl_forma_lic')->insert([

                        'application_id' =>
                        $request->application_id,

                        'license_number' =>
                        $newSerial,

                        'issued_by' =>
                        $request->roleid,

                        'dateof_issue' =>
                        $issuedAt,

                        'valid_from' =>
                        $issuedAt,

                        'valid_to' =>
                        $expiresAt,

                        'cert_status' =>
                        'A',

                        'cert_pdf' =>
                        '',

                        'created_at' =>
                        now(),

                        'updated_at' =>
                        now(),
                    ]);
                }
            }


            /*
         * ======================================================
         * N = NEW / FRESH APPLICATION
         * ======================================================
         */ elseif ($appl_type === 'N') {

                /*
             * If N already has a generated licence number
             * in ccl_forma_meta, use it.
             */

                $newSerial =
                    $application->license_number;


                /*
             * If no licence number exists, generate one.
             */

                if (empty($newSerial)) {

                    $prefix =
                        $application->license_name;

                    $yearMonth =
                        now()->format('Ym');


                    $lastSerial = DB::table('cl_forma_lic')
                        ->where(
                            'license_number',
                            'LIKE',
                            "L{$prefix}{$yearMonth}%"
                        )
                        ->orderByDesc('license_number')
                        ->value('license_number');


                    $next = $lastSerial
                        ? str_pad(
                            (int) substr(
                                $lastSerial,
                                -5
                            ) + 1,
                            5,
                            '0',
                            STR_PAD_LEFT
                        )
                        : '00001';


                    $newSerial =
                        "L{$prefix}{$yearMonth}{$next}";
                }


                /*
             * Insert NEW licence
             */

                DB::table('cl_forma_lic')->insert([

                    'application_id' =>
                    $request->application_id,

                    'license_number' =>
                    $newSerial,

                    'issued_by' =>
                    $request->roleid,

                    'dateof_issue' =>
                    $issuedAt,

                    'valid_from' =>
                    $issuedAt,

                    'valid_to' =>
                    $expiresAt,

                    'cert_status' =>
                    'A',

                    'cert_pdf' =>
                    '',

                    'created_at' =>
                    now(),

                    'updated_at' =>
                    now(),
                ]);
            }

            /*
 * ======================================================
 * A = ALTERATION
 * ======================================================
 */ elseif ($appl_type === 'A') {

                // ==========================================
                // 1. GET OLD LICENCE DETAILS
                // ==========================================

                $previousLicense = DB::table('cl_forma_lic')
                    ->where('application_id', $request->oldapplicationId)
                    ->orderByDesc('id')
                    ->first();

                $oldExpiry = $previousLicense->valid_to ?? null;

                // ==========================================
                // 2. COLLECT QC AND BANK VALIDITY DATES
                // ==========================================

                $validityDates = collect();

                if (!empty($request->qc_validity_date)) {
                    $validityDates->push(
                        Carbon::parse($request->qc_validity_date)->startOfDay()
                    );
                }

                if (!empty($request->bank_validity)) {
                    $validityDates->push(
                        Carbon::parse($request->bank_validity)->startOfDay()
                    );
                }

                // ==========================================
                // 3. GET EARLIEST VALIDITY DATE
                // ==========================================

                if ($validityDates->isNotEmpty() && !empty($oldExpiry)) {

                    $minimumValidityDate = $validityDates->min();

                    $existingExpiry = Carbon::parse($oldExpiry)->startOfDay();

                    // ==========================================
                    // 4. DECIDE NEW VALIDITY DATE
                    // ==========================================

                    if ($minimumValidityDate->gt($existingExpiry)) {

                        // QC / Bank validity is greater than old expiry.
                        $newValidTo = $minimumValidityDate->toDateString();
                    } else {

                        // QC / Bank validity is less than or equal to old expiry.
                        $newValidTo = $existingExpiry->toDateString();
                    }

                    // ==========================================
                    // 5. CHECK NEW APPLICATION ID
                    // ==========================================

                    $alreadyExists = DB::table('cl_forma_lic')
                        ->where('application_id', $request->application_id)
                        ->exists();

                    // ==========================================
                    // 6. INSERT ONLY IF NOT EXISTS
                    // ==========================================

                    if (!$alreadyExists) {

                        DB::table('cl_forma_lic')->insert([

                            'application_id' => $request->application_id,

                            'license_number' => $application->license_number,

                            'issued_by' => $request->roleid,

                            'dateof_issue' => $previousLicense->dateof_issue ?? $issuedAt,

                            'valid_from' => now()->format('Y-m-d'),

                            'valid_to' => $newValidTo,

                            'cert_status' => 'A',

                            'cert_pdf' => '',

                            'created_at' => now(),

                            'updated_at' => now(),
                        ]);

                        $expiresAt = $newValidTo;
                    }
                }
            }

            /*
         * ======================================================
         * A = ALTERATION
         * ======================================================
         *
         * Your original code did not insert/update cl_forma_lic
         * for A. So we leave the existing licence untouched.
         *
         * ======================================================
         */


            /* ======================================================
         * WORKFLOW
         *
         * IMPORTANT:
         * This is OUTSIDE R/D/N/A blocks.
         * ====================================================== */

            $workflowId = DB::table(
                'tnelb_workflow_a'
            )->insertGetId([

                'application_id' =>
                $request->application_id,

                'processed_by' =>
                $request->processed_by,

                'role_id' =>
                Auth::user()->roles_id,

                'appl_status' =>
                'A',

                'remarks' =>
                $request->remarks
                    ?? 'No remarks provided',

                'forwarded_to' =>
                $request->forwarded_to,

                'created_at' =>
                now(),

                'updated_at' =>
                now(),
            ]);


            /* ======================================================
         * UPDATE WORKFLOW TIMESTAMP
         * ====================================================== */

            DB::table('tnelb_workflow_a')
                ->where('id', $workflowId)
                ->update([

                    'created_at' =>
                    DB::raw('NOW()'),

                    'updated_at' =>
                    DB::raw('NOW()'),
                ]);


            /* ======================================================
         * COMMIT
         * ====================================================== */

            DB::commit();


            /* ======================================================
         * SUCCESS RESPONSE
         * ====================================================== */

            return response()->json([

                'status' =>
                'success',

                'message' =>
                $appl_type === 'R'
                    && $expiresAt
                    ? "Renewal expires on "
                    . date(
                        'd/m/Y',
                        strtotime($expiresAt)
                    )
                    : (
                        $expiresAt
                        ? "License expires on "
                        . date(
                            'd/m/Y',
                            strtotime($expiresAt)
                        )
                        : 'Application approved successfully.'
                    ),

                'license_number' =>
                $newSerial,

                'issued_at' =>
                $issuedAt,

                'expires_at' =>
                $expiresAt,

                'digitisation' =>
                $digitisationMapping,
            ], 200);
        }




        /* ==========================================================
     * ERROR
     * ========================================================== */ catch (\Exception $e) {

            DB::rollBack();

            return response()->json([

                'error' =>
                'Approval failed',

                'msg' =>
                $e->getMessage(),

            ], 500);
        }
    }

    /**
     * Build the English and Tamil Form A licence PDFs and store them encrypted
     * on the latest cl_forma_lic row. Runs after the approval response is sent,
     * so a slow or failing PDF never delays or breaks the approval.
     */
    private function storeFormALicencePdfs(string $applicationId): bool
    {

        // dd($applicationId); exit;
        @set_time_limit(180);

        try {

            Log::info('Form A PDF generation started', [
                'application_id' => $applicationId,
            ]);

            // Get the latest licence record for this application.
            $licenceRecord = DB::table('cl_forma_lic')
                ->where('application_id', $applicationId)
                ->orderByDesc('id')
                ->first();

            if (!$licenceRecord) {

                Log::error('Form A licence record not found for PDF generation', [
                    'application_id' => $applicationId,
                ]);

                return false;
            }

            $licence = app(generateLicencepdfController::class);

            $columns = [];

            // English and Tamil PDF generation.
            $pdfMethods = [
                'cert_pdf' => 'licencepdf_cl',
                'lic_pdf'  => 'licencepdf_cl_tamil',
            ];

            foreach ($pdfMethods as $column => $method) {

                try {

                    Log::info('Generating licence PDF', [
                        'application_id' => $applicationId,
                        'method'         => $method,
                    ]);

                    $binary = $licence->{$method}($applicationId, true);

                    if (!empty($binary)) {

                        $columns[$column] = Crypt::encryptString($binary);

                        Log::info('Licence PDF generated successfully', [
                            'application_id' => $applicationId,
                            'method'         => $method,
                            'column'         => $column,
                        ]);
                    } else {

                        Log::warning('Licence PDF generation returned empty data', [
                            'application_id' => $applicationId,
                            'method'         => $method,
                        ]);
                    }
                } catch (\Throwable $e) {

                    Log::error('Licence PDF generation failed', [
                        'application_id' => $applicationId,
                        'method'         => $method,
                        'error'          => $e->getMessage(),
                        'file'           => $e->getFile(),
                        'line'           => $e->getLine(),
                    ]);
                }
            }

            if (empty($columns)) {

                Log::error('No licence PDFs were generated', [
                    'application_id' => $applicationId,
                ]);

                return false;
            }

            // Update only the latest licence record.
            DB::table('cl_forma_lic')
                ->where('id', $licenceRecord->id)
                ->update($columns + [
                    'updated_at' => now(),
                ]);

            Log::info('Licence PDF columns updated successfully', [
                'application_id' => $applicationId,
                'licence_id'     => $licenceRecord->id,
                'columns'        => array_keys($columns),
            ]);

            return true;
        } catch (\Throwable $e) {

            Log::error('Form A PDF storage process failed', [
                'application_id' => $applicationId,
                'error'          => $e->getMessage(),
                'file'           => $e->getFile(),
                'line'           => $e->getLine(),
            ]);

            return false;
        }
    }

    /**
     * Resolve application for secretary/president approval — CC meta first, legacy fallback.
     */
    private function resolveCompetencyApplicationForApproval(string $applicationId): ?object
    {
        $metaService = app(CompetencyMetaService::class);

        foreach ($metaService->allMetaTables() as $metaTable) {
            $cc = DB::table($metaTable)->where('application_id', $applicationId)->first();
            if (! $cc) {
                continue;
            }

            $licenseNumber = trim((string) ($cc->certificate_no ?? ''));
            if ($licenseNumber === '' && strtoupper((string) ($cc->appl_type ?? '')) === 'R') {
                $parentId = trim((string) ($cc->old_application ?? ''));
                if ($parentId !== '') {
                    $parentCert = app(CompetencyCertificateService::class)->asLicenseDetails(
                        $parentId,
                        $cc->form_name ?? null
                    );
                    $licenseNumber = trim((string) ($parentCert->license_number ?? ''));
                }
            }

            return (object) [
                'id' => $cc->app_id,
                'application_id' => $cc->application_id,
                'login_id' => $cc->login_id,
                'form_name' => $cc->form_name,
                'license_name' => $cc->certificate_name,
                'form_id' => $cc->form_id,
                'appl_type' => $cc->appl_type,
                'license_number' => $licenseNumber !== '' ? $licenseNumber : null,
                'old_application' => $cc->old_application ?? null,
                'status' => $cc->app_status,
                'app_status' => $cc->app_status,
                'payment_status' => $cc->payment_status,
                'processed_by' => $cc->processed_by,
                '_application_source' => $metaTable,
                '_approval_source' => $metaTable,
            ];
        }

        return null;
    }

    private function syncAlterationParentQcQsc(string $applicationId, array $payload): void
    {
        $row = CC_Forms_Meta::findByApplicationId($applicationId);
        if (! $row) {
            $metaTable = app(CompetencyMetaService::class)->metaTableForApplicationId($applicationId);
            $row = $metaTable
                ? DB::table($metaTable)->where('application_id', $applicationId)->first()
                : null;
        }
        if (! $row || strtoupper((string) ($row->appl_type ?? '')) !== 'A') {
            return;
        }

        $parentId = trim((string) ($row->old_application ?? ''));
        if ($parentId === '') {
            return;
        }

        $parentTable = app(CompetencyMetaService::class)->metaTableForApplicationId($parentId);
        if (! $parentTable) {
            return;
        }

        $parentPayload = array_intersect_key($payload, array_flip(['qc', 'qsc', 'updated_at']));
        if ($parentPayload === []) {
            return;
        }

        DB::table($parentTable)->where('application_id', $parentId)->update($parentPayload);
    }

    private function markCompetencyApplicationApproved(object $application, string $processedBy, ?string $qc = null, ?string $qsc = null): void
    {

        $update = [
            'processed_by' => $processedBy,
            'updated_at' => now(),
        ];

        $metaTable = (string) ($application->_approval_source ?? '');

        if (in_array($metaTable, app(CompetencyMetaService::class)->allMetaTables(), true)) {
            $update['app_status'] = 'A';
            if ($qc !== null) {
                $update['qc'] = $qc ?? 0;
            }
            if ($qsc !== null) {
                $update['qsc'] = $qsc ?? 0;
            }
            DB::table($metaTable)->where('application_id', $application->application_id)->update($update);

            return;
        }

        // Legacy non-competency rows only (not Form S/W/WH in cc_form_s_meta).
        $update['status'] = 'A';
        if ($qc !== null) {
            $update['qc'] = $qc;
        }
        if ($qsc !== null) {
            $update['qsc'] = $qsc;
        }
        DB::table($metaTable)
            ->where('application_id', $application->application_id)
            ->update($update);
    }

    private function competencyCertificateService(): CompetencyCertificateService
    {
        return app(CompetencyCertificateService::class);
    }

    /**
     * The alteration being approved needs its own certificate row before the PDF is stored.
     * Dates and the certificate number come from the earlier issued row in the chain.
     */
    private function ensureAlterationCertificateRow(
        object $application,
        string $applicationId,
        string $licenseNumber,
        mixed $issuedAt,
        mixed $expiresAt
    ): void {
        $applicationId = trim($applicationId);
        $formName = (string) ($application->form_name ?? '');
        $certService = $this->competencyCertificateService();
        $existing = $certService->asLicenseDetails($applicationId, $formName);
        if ($existing && trim((string) ($existing->license_number ?? '')) !== '') {
            return;
        }

        $dateOfIssue = $issuedAt;
        $validFrom = $issuedAt;
        $validTo = $expiresAt;
        $sourceId = trim((string) ($application->old_application ?? ''));
        $seen = [];

        while ($sourceId !== '' && ! isset($seen[$sourceId])) {
            $seen[$sourceId] = true;
            $source = $certService->asLicenseDetails($sourceId, $formName);
            if ($source && trim((string) ($source->license_number ?? '')) !== '') {
                $dateOfIssue = $source->issued_at ?? $dateOfIssue;
                $validFrom = $source->valid_from ?? $source->issued_from ?? $validFrom;
                $validTo = $source->expires_at ?? $validTo;
                if (trim($licenseNumber) === '') {
                    $licenseNumber = (string) $source->license_number;
                }
                break;
            }

            $parent = app(CompetencyMetaService::class)->findModel($sourceId);
            $sourceId = trim((string) ($parent->old_application ?? ''));
        }

        $this->persistCompetencyCertificate(
            $application,
            $applicationId,
            $licenseNumber,
            $dateOfIssue,
            $validFrom,
            $validTo
        );
    }

    /** Persist issued certificate into the per-form cc_*_cert table (N/R/D share one table). */
    private function persistCompetencyCertificate(
        object $application,
        string $applicationId,
        string $certificateNo,
        mixed $issuedAt,
        mixed $validFrom,
        mixed $validTo
    ): void {


        $this->competencyCertificateService()->issueOrUpdate(
            (string) ($application->form_name ?? ''),
            [
                'application_id' => $applicationId,
                'certificate_no' => $certificateNo,
                'dateof_issue' => $issuedAt,
                'valid_from' => $validFrom ?? $issuedAt,
                'valid_to' => $validTo,
                'cert_status' => 'A',
            ]
        );
    }

    private function nextCompetencyCertificateNumber(object $application): string
    {
        $prefix = $application->license_name;
        $yearMonth = date('Ym');
        $certTable = $this->competencyCertificateService()->certTableForForm($application->form_name ?? null)
            ?? 'cc_forms_cert';

        $lastSerial = DB::table($certTable)
            ->where('certificate_no', 'LIKE', "C{$prefix}{$yearMonth}%")
            ->orderByDesc('certificate_no')
            ->value('certificate_no');

        if ($lastSerial) {
            $newNumber = str_pad((int) substr($lastSerial, -5) + 1, 5, '0', STR_PAD_LEFT);
        } else {
            $newNumber = '00001';
        }

        return "C{$prefix}{$yearMonth}{$newNumber}";
    }

    private function resolvePreviousCertExpiryForRenewal(object $application, string $applicationId): ?string
    {
        $certService = $this->competencyCertificateService();
        $parentId = trim((string) ($application->old_application ?? ''));

        if ($parentId !== '') {
            $parentCert = $certService->asLicenseDetails($parentId, $application->form_name ?? null);

            return $parentCert->expires_at ?? null;
        }

        $certificateNo = trim((string) ($application->license_number ?? ''));
        if ($certificateNo === '') {
            return null;
        }

        $certTable = $certService->certTableForForm($application->form_name ?? null);
        if (!$certTable) {
            return null;
        }

        return DB::table($certTable)
            ->where('certificate_no', $certificateNo)
            ->where('application_id', '!=', $applicationId)
            ->orderByDesc('valid_to')
            ->value('valid_to');
    }

    /**
     * Date of issue of the certificate being renewed (Y-m-d).
     * Parent application first, then the latest earlier certificate with the same number (via the
     * per-form model); when neither exists, the day after the previous expiry is used.
     */
    private function getPreviousDateOfIssue(object $application, string $applicationId): string
    {
        $certService = $this->competencyCertificateService();
        $formName = $application->form_name ?? null;
        $previous = null;

        $parentId = trim((string) ($application->old_application ?? ''));
        if ($parentId !== '') {
            $previous = $certService->asLicenseDetails($parentId, $formName)->issued_at ?? null;
        }

        if (! $previous) {
            $modelClass = $certService->modelClassForForm($formName);
            if ($modelClass) {
                $previous = $modelClass::previousDateOfIssue(
                    (string) ($application->license_number ?? ''),
                    $applicationId
                );
            }
        }

        if ($previous) {
            return Carbon::parse($previous)->format('Y-m-d');
        }

        $expiry = $this->resolvePreviousCertExpiryForRenewal($application, $applicationId);

        return ($expiry ? Carbon::parse($expiry) : Carbon::parse(db_now()))
            ->addDay()
            ->format('Y-m-d');
    }

    public function approveApplication(Request $request)
    {
        // Server-side role check: only Secretary / President logins approve (S/W/WH competency approval).
        // Mst_Logins::name is the role name (mst_roles.role_name), as used for $processed below.
        $approver = Auth::guard('admin')->user();
        if (! $approver || ! RoleHelper::matches((string) $approver->name, 'Secretary', 'President')) {
            return response()->json([
                'status' => 'error',
                'error' => 'You are not allowed to approve applications.',
                'message' => 'You are not allowed to approve applications.',
            ], 403);
        }

        $request->validate([
            'application_id' => 'required|string',
            'processed_by' => 'required|string',
            'forwarded_to' => 'integer',
            'remarks' => 'required|string',
        ]);

        // Fetch the application details (CC meta first for S/W/WH)
        $application = $this->resolveCompetencyApplicationForApproval($request->application_id);


        if (!$application) {
            return response()->json(['error' => 'Application not found.'], 404);
        }

        // Stage check (Form S only): approval needs a row that is waiting with the approver, i.e. forwarded
        // (F), re-forwarded after resubmission (RF) or internally returned (PRE): the statuses
        // CompetencyAdminQueryService::rolePendingApplications lists for Secretary / President. W / WH / P are
        // left as before because their Secretary forward writes status A (resolveForwardStatus) before approval.
        // if (strtoupper(trim((string) ($application->form_name ?? ''))) === 'S') {
        //     $approvalStage = strtoupper(trim((string) ($application->app_status ?? '')));
        //     if (! in_array($approvalStage, ['F', 'RF', 'PRE'], true)) {
        //         return response()->json([
        //             'status' => 'error',
        //             'error' => 'This application is not pending approval.',
        //             'message' => 'This application is not pending approval.',
        //         ], 422);
        //     }
        // }

        // Form W / WH only: the Secretary / President approve button posts the same checklist as the
        // forward buttons, so every active checklist item must be ticked before approval.
        if (ChecklistCompleteness::appliesToForm($application->form_name ?? null)) {
            $checklistApplicant = app(CompetencyApplicationService::class)
                ->findApplicantWithPayment((string) $request->application_id) ?? $application;
            $checklistError = $this->assertChecklistComplete($request, $checklistApplicant);
            if ($checklistError) {
                return $checklistError;
            }
        }

        $login_id = $application->login_id;


        $licenceId = (int) ($application->form_id ?? 0);
        if ($licenceId <= 0) {
            return response()->json(['error' => 'Invalid form/licence mapping for this application.'], 422);
        }

        // Alteration only: if the alteration changes the till-date electrical-contractor experience, the holder
        // is removed from that contractor. Ask for a declaration first; nothing is written until it is given.
        $contractorUnmap = null;
        if (strtoupper(trim((string) ($application->appl_type ?? ''))) === 'A') {
            $contractorUnmap = app(AlterationContractorUnmapService::class)->detect((string) $request->application_id);
            if ($contractorUnmap && ! $request->boolean('unmap_declaration')) {
                return response()->json([
                    'status' => 'unmap_required',
                    'message' => 'This staff is currently being removed from contractor licence ' . $contractorUnmap['license_number'] . '.',
                    'staff_name' => $contractorUnmap['staff_name'],
                    'certificate_no' => $contractorUnmap['certificate_no'],
                    'license_number' => $contractorUnmap['license_number'],
                    'contractor_name' => $contractorUnmap['contractor_name'],
                    'changes' => $contractorUnmap['changes'],
                ], 409);
            }
        }

        DB::beginTransaction();

        try {

        // dd('111'); exit;
            // Update application status to "Approved"
            $staff = Auth::user()->name;

            $processed = $staff === 'President' ? 'PR' : 'SE';

            // Normalize application type once (N = New, R = Renewal)
            $appl_type = strtoupper(preg_replace('/\s+/', '', (string) $application->appl_type));

            $qcForApproval = $request->input('qc');
            $qscForApproval = $request->input('qsc');
            if (strtoupper(trim((string) ($application->form_name ?? ''))) === 'S') {
                $qcService = app(CompetencyQcQscService::class);
                $mergedQc = $qcService->mergeFlags(
                    ['qc' => $qcForApproval, 'qsc' => $qscForApproval],
                    $qcService->inheritedFlags((string) $request->application_id)
                );
                $qcForApproval = $mergedQc['qc'];
                $qscForApproval = $mergedQc['qsc'];
            }

            $this->markCompetencyApplicationApproved(
                $application,
                $processed ?: 'PR',
                $qcForApproval,
                $qscForApproval
            );

            // Declared by the approver: remove the holder from the contractor. Rolled back with everything else
            // if a later step (e.g. the PDF) fails.
            $unmapNote = '';
            if ($contractorUnmap) {
                app(AlterationContractorUnmapService::class)->apply($contractorUnmap, (string) Auth::id());
                $unmapNote = ' <br>Certificate holder removed from contractor licence ' . e($contractorUnmap['license_number']) . '.';
            }


            // Issue or renew licence and get final number + dates
            [$licenseNumber, $issuedAt, $expiresAt] = $this->issueOrRenewLicense(
                $application,
                $licenceId,
                $appl_type,
                $request->processed_by,
                $request->application_id,
                $login_id
            );

// dd('111'); exit;

            // Alteration: the PDF belongs on the application being approved, including a
            // second alteration. The previous certificate row is left unchanged.
            // A failure here rolls the approval back. Nothing after this point is saved.
            if ($appl_type === 'A') {
                $this->ensureAlterationCertificateRow(
                    $application,
                    (string) $request->application_id,
                    (string) $licenseNumber,
                    $issuedAt,
                    $expiresAt
                );
            }
            $pdfApplicationId = (string) $request->application_id;

            try {
                $pdfResponse = app(LicensepdfController::class)->generateLicensePDF($pdfApplicationId);
                $pdfFailed = ! $pdfResponse instanceof \Symfony\Component\HttpFoundation\Response
                    || $pdfResponse->isRedirection()
                    || $pdfResponse->getStatusCode() >= 400;
                if ($pdfFailed) {
                    throw new \RuntimeException('Licence PDF could not be generated.');
                }

                if (! app(LicensepdfController::class)->hasStoredLicencePdf($pdfApplicationId)) {
                    throw new \RuntimeException('Licence PDF was not saved in the certificate record.');
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::warning('Failed to generate/store encrypted licence PDF after approval', [
                    'application_id' => $pdfApplicationId,
                    'alteration_application_id' => $appl_type === 'A' ? $request->application_id : null,
                    'error' => $e->getMessage(),
                ]);

                $detail = trim($e->getMessage());
                $prefix = 'Licence PDF could not be generated.';
                if (str_starts_with($detail, $prefix)) {
                    $detail = trim(substr($detail, strlen($prefix)));
                }

                return response()->json([
                    'status' => 'error',
                    'error' => trim($prefix . ' Approval was not saved. ' . $detail),
                ], 422);
            }


            /* -------------------- DIGITIZATION -------------------- */
            $message = '';
            if ($appl_type == 'D') {
                $digitization = $this->digitisationModel->UpdateNewCCNo($request->application_id, $licenseNumber);
                if ($digitization) {
                    $message = 'New CC No updated successfully!';
                } else {
                    $message = 'Failed to update new CC No!';
                }
            }



            $chklistStatus = $request->input('chklist_status', []);

            $checklistData = [];

            foreach ($request->check_id as $id => $checkId) {

                $checklistData[] = [
                    'id' => $checkId,
                    'checked' => (int) ($request->checklists[$id] ?? 0),
                    'verify' => (int) ($request->status[$id] ?? 0),
                ];
            }


            $appService = app(CompetencyApplicationService::class);

            $workflowService = app(CompetencyWorkflowService::class);
            $applicant = $appService->findApplicantWithPayment($request->application_id);
            if (!$applicant) {
                return response()->json(['status' => 'error', 'message' => 'Applicant not found.'], 404);
            }

            $applicantStatus = $appService->applicationStatus($applicant);
            $isReturnedApplication = $applicantStatus === 'RE';

            $Existingcheck = CC_Checklist_applicant::where('applicant_id', $request->application_id)
                ->where('certificate_name', $applicant->certificate_name)
                ->first();


            $metaService = app(CompetencyMetaService::class);
            $metaTableForCert = $metaService->metaTableForApplicationId($request->application_id)
                ?: $metaService->tableForForm((string) ($application->form_name ?? ''));
            if ($metaTableForCert) {
                DB::table($metaTableForCert)
                    ->where('application_id', $request->application_id)
                    ->update([
                        'certificate_no' => $licenseNumber,
                        'updated_at' => now(),
                    ]);
            }

            if ($Existingcheck) {
                $Existingcheck->update([

                    // 'certificate_name'       => $request->certificate_name,
                    'checklist_json' => json_encode($checklistData),
                    'updated_by' => Auth::id(),
                ]);
            } else {

                CC_Checklist_applicant::create([
                    'login_id' => Auth::id(),
                    'applicant_id' => $request->application_id,
                    'cert_license_id' => $applicant->id,
                    'certificate_name' => $applicant->certificate_name,
                    'checklist_json' => json_encode($checklistData),
                    'updated_by' => Auth::id(),
                ]);
            }


            $workflowTable = app(CompetencyApplicationService::class)
                ->resolveWorkflowTable($request->application_id, $application);
            app(CompetencyWorkflowService::class)->record($workflowTable, [
                'application_id' => $request->application_id,
                'processed_by' => $request->processed_by,
                'role_id' => Auth::user()->roles_id,
                'appl_status' => 'A',
                'remarks' => $request->remarks ?? 'No remarks provided',
                'forwarded_to' => $request->forwarded_to ?? null,
                'created_at' => $this->dbNow,
                'login_id' => Auth::id(),
                'raised_by' => $processed ?: 'PR',
            ]);


            if (strtoupper(trim((string) ($application->form_name ?? ''))) === 'S') {
                CC_Forms_cert::where('application_id', $request->application_id)->update([
                    'qc' => $qcForApproval,
                    'qsc' => $qscForApproval,
                    'updated_at' => $this->dbNow,
                ]);
            }



            DB::commit();

            if ($appl_type === 'R') {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Application Renewed successfully!',
                    'license_number' => $licenseNumber,
                    'issued_at' => $issuedAt,
                    'expires_at' => $expiresAt,
                ], 200);
            }

            if ($appl_type === 'A') {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Alteration approved successfully! Certificate has been regenerated.' . $unmapNote,
                    'license_number' => $licenseNumber,
                    'issued_at' => $issuedAt,
                    'expires_at' => $expiresAt,
                ], 200);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Application approved successfully! <br>' . $message,
                'license_number' => $licenseNumber,
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Something went wrong: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Issue a fresh licence or create/reuse a renewal record and return
     * [licenseNumber, issuedAt, expiresAt].
     */
    private function issueOrRenewLicense(object $application, int $licenceId, string $applType, string $processedBy, string $applicationId, string $loginId): array
    {
        $certService = $this->competencyCertificateService();
        $formName = (string) ($application->form_name ?? '');



        // Renewal flow — one cc_*_cert row per application_id
        if ($applType === 'R') {
            
            $licenseDetails = $certService->asLicenseDetails($applicationId, $formName);
            $issuedAt = $this->getPreviousDateOfIssue($application, $applicationId);
            $previousCertExpiry = $this->resolvePreviousCertExpiryForRenewal($application, $applicationId);
            $previousExpiryCarbon = $previousCertExpiry
                ? Carbon::parse($previousCertExpiry)
                : Carbon::parse(db_now());
            $now = Carbon::parse(db_now());

            

            if (!$licenseDetails || $now->greaterThan(Carbon::parse($licenseDetails->expires_at))) {
                $effectiveApplType = $applType;
                // valid_from = day after the previous expiry (copy(): Carbon::addDay() mutates).
                $validFromCarbon = $previousExpiryCarbon->copy()->addDay();
                $validFrom = $validFromCarbon->format('Y-m-d');
                if ($now->greaterThan($previousExpiryCarbon)) {
                    $effectiveApplType = 'N';
                }

                $licensePeriod = $this->resolveLicenseValidity($licenceId, $effectiveApplType);
                $monthsToAdd = (int) ($licensePeriod->validity ?? 0);

                $expiresAt = $validFromCarbon->copy()
                    ->addMonths($monthsToAdd)
                    ->subDay()
                    ->format('Y-m-d');

                $licenseNumber = (string) $application->license_number;

                $this->persistCompetencyCertificate(
                    $application,
                    $applicationId,
                    $licenseNumber,
                    $issuedAt,   // dateof_issue = previous date of issue
                    $validFrom,  // valid_from   = day after previous expiry
                    $expiresAt
                );

                return [$licenseNumber, $issuedAt, $expiresAt];
            }

            // dd($licenseDetails->license_number); exit;

            return [
                $licenseDetails->license_number,
                $licenseDetails->issued_at,
                $licenseDetails->expires_at,
            ];
        }

        if ($applType === 'A') {
            
            $metaTable = (string) ($application->_approval_source ?? app(CompetencyMetaService::class)->metaTableForApplicationId($applicationId) ?? '');
            if ($metaTable === '') {
                throw new \RuntimeException('Alteration application meta table not found.');
            }

            $result = app(FormSAlterationService::class)->applyApprovedAlterationChanges($applicationId, $metaTable);

            
            // dd($result); exit;
            return [
                $result['license_number'],
                $result['issued_at'],
                $result['expires_at'],
            ];
            
        }

        if ($applType === 'D') {

            $licenseDetails = $certService->asLicenseDetails($applicationId, $formName);


            if ($licenseDetails) {
                return [
                    $licenseDetails->license_number,
                    $licenseDetails->issued_at,
                    $licenseDetails->valid_from ?? $licenseDetails->issued_from,
                    $licenseDetails->expires_at,
                ];
            }

            $licenseNumber = $this->nextCompetencyCertificateNumber($application);
            $digitization = Tnelb_CC_Digitization::where('application_id', $applicationId)->first();
            $expiresAt = $digitization->to_date;
            $fromDate = $digitization->from_date;
            $issuedAt = $digitization->fissue;

            $this->persistCompetencyCertificate(
                $application,
                $applicationId,
                $licenseNumber,
                $issuedAt,
                $fromDate,
                $expiresAt
            );

            return [$licenseNumber, $issuedAt, $expiresAt];
        }

        // Fresh licence (N) flow
        $licenseDetails = $certService->asLicenseDetails($applicationId, $formName);

        if ($licenseDetails) {
            return [
                $licenseDetails->license_number,
                $licenseDetails->issued_at,
                $licenseDetails->valid_from ?? $licenseDetails->issued_from,
                $licenseDetails->expires_at,
            ];
        }

        $now = db_now();
        $licenseNumber = $this->nextCompetencyCertificateNumber($application);
        $issuedAt = $now;

        $licensePeriod = $this->resolveLicenseValidity($licenceId, $applType);
        $monthsToAdd = (int) ($licensePeriod->validity ?? 0);

        $expiresAt = Carbon::parse($now)->copy()->addMonths($monthsToAdd)
            ->subDay()
            ->toDateString();

        $this->persistCompetencyCertificate(
            $application,
            $applicationId,
            $licenseNumber,
            $issuedAt,
            $now,
            $expiresAt
        );

        return [$licenseNumber, $issuedAt, $expiresAt];
    }

    /**
     * Resolve licence validity configuration for a given licence and application type.
     *
     * @throws \RuntimeException when no validity period is configured.
     */
    private function resolveLicenseValidity(int $licenceId, string $applType): object
    {
        $today = Carbon::today()->toDateString();

        $licensePeriod = DB::table('mst_fees_validity')
            ->where('licence_id', $licenceId)
            ->where('form_type', $applType)
            ->where('status', 1)
            ->whereDate('validity_start_date', '<=', $today)
            ->orderBy('validity_start_date', 'desc')
            ->first();

        if (!$licensePeriod) {
            throw new \RuntimeException("Validity period not configured for this licence (licence_id={$licenceId}, form_type={$applType}).");
        }

        return $licensePeriod;
    }

    private function checklistRowsFromRequest(Request $request): array
    {
        $checkIds = $request->input('check_id', []);
        $checklists = $request->input('checklists', []);
        $statuses = $request->input('status', []);

        $checkIds = is_array($checkIds) ? $checkIds : [];
        $checklists = is_array($checklists) ? $checklists : [];
        $statuses = is_array($statuses) ? $statuses : [];

        $checkedById = [];
        foreach ($checklists as $id => $value) {
            $checkedById[(string) $id] = (int) $value;
        }

        $verifyById = [];
        foreach ($statuses as $id => $value) {
            $verifyById[(string) $id] = (int) $value;
        }

        $rows = [];
        foreach ($checkIds as $id => $checkId) {
            $key = (string) $id;

            $rows[] = [
                'id' => (string) $checkId,
                'checked' => $checkedById[$key] ?? 0,
                'verify' => $verifyById[$key] ?? 0,
            ];
        }

        return $rows;
    }
}
