# TASKS

Shared task board for all agents (`laravel-backend`, `blade-ui`, `formatter`, `tester`, `reviewer`, `design`).
Read this before starting work. Update it when you start or finish an item.

## Rules
- One line per task. Format: `- [ ] Task description (agent)`
- Mark `[~]` when in progress, `[x]` when done.
- Do not edit a file another agent has marked `[~]`.
- Move finished features to "Done" and prune old entries regularly.
- Ask the user before running any migration.

## Current
<!-- Example:
### Form S renewal workflow
- [ ] Migration for renewal meta table (laravel-backend)
- [ ] Controller + routes (laravel-backend)
- [ ] Blade preview page (blade-ui)
- [ ] Format with Pint/Prettier (formatter)
- [ ] Unit tests (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)
-->

### Admin "In Progress Applications" page (plan drafted 2026-12-19, awaiting user approval)
Full-stack, small. Route `GET admin/in-progress` (name `admin.in-progress`) already exists in routes/admin.php:121 and points to `ApplicationController::inprogress`, which returns the nonexistent view `sdfsdf`. Data source = the "In Progress" block of `LoginController::dashboard` (~lines 734-760, Secretary/President only: CC meta + legacy `tnelb_application_tbl` + `ccl_forma_meta`, status F/RF/QU, paid). No migrations.
- [x] (done 2026-12-19; checked read-only on dev DB, 27 rows; not browser-checked) User chose "all roles" (2026-12-19): Service `app/Services/Admin/InProgressApplicationsService` returning the merged `$inprogress` collection (same 3 queries as the dashboard); Secretary/President see all, other staff roles only their assigned forms (StaffAssigned); `ApplicationController::inprogress` uses it and replaces the temporary sample data (laravel-backend)
- [x] (user: UI first, backend later on their guidance; view built, Blade compiles, not browser-checked) View `resources/views/admin/application/inprogress.blade.php`: full page, DataTable with S.No, Application ID (link), Type badge, Date of Apps, Received from, Received Date, Total days, Pending With; reuse the dashboard's column logic and the history-modal button (blade-ui)
- [ ] Format check: php -l, Pint on the new service, Blade compile (formatter)
- [x] Unit test for the service/role guard: tests/Unit/Admin/InProgressApplicationsServiceTest.php, 14 pass (tester)
- [ ] Manual browser checklist for /admin/in-progress (user)
- [x] Review (reviewer): PASS, WARNs only
- [x] Fix: detail link for legacy/unknown form codes would 404; plain ID shown instead, only P/A/S/W/WH link (blade-ui, 2026-12-19)
- [x] Fix: select return_flag/application_status/has_return_history/latest_forward_role_name; tests/Unit/Admin 52 pass (laravel-backend, 2026-12-19). Open: competency text badges, latest_forward_role_name, Form A RET/RETD rows (user decision)
- [ ] Follow-up: detail/history endpoints do not check assigned forms (pre-existing) (laravel-backend)

### Application history: "View Application History" icon + AJAX timeline modal (plan approved 2026-12-15)
Full-stack. Plan file: C:\Users\HP\.claude\plans\add-a-view-history-glistening-aurora-of-95058c08-3978-4777-a28c-03ad9a1cbcc7.md. No migrations. Route `GET admin/applications/{application_id}/history` name `admin.application.history`. JSON contract: `{status:'success', application_id, events:[{date, status_code, status_label, performed_by, role, remarks}], certificate:{issued, number, issue_date, fees_paid, url}}`; errors `{status:'error', message}` (404 "Application not found.", 403 "Unauthorized.").
- [x] Route + Admin/ApplicationController::history + app/Services/ApplicationHistoryService (laravel-backend)
- [x] Partial admin/include/application_history_modal.blade.php + history buttons in supervisor/view, application/view, loginpage/supervisor_index (blade-ui)
- [x] Format check: php -l, Pint on new service, node --check (orchestrator)
- [x] Unit tests: tests/Unit/Admin/ApplicationHistoryTest.php, 38 pass; no DB feature tests (no test DB) (tester)
- [ ] Manual browser checklist (user)
- [x] Review (reviewer): PASS, WARNs only; admin/application/view looks unreachable (get_auditor has no route)

### Form P: Till date + Appointment/Relieving letters in the Power Station section (New / Renewal / Digitisation / Alteration)
Matches Form S rules: Appointment/Experience letter required per filled row; Relieving/Self-Relieving letter required unless Till date; Till date stores To = today + `work_to_till_date`. Renewal rows carried from the parent are exempt. Letters are PDF-only, 200 KB (same as the rest of Form P). No migrations (cc_exp already has `work_to_till_date`, `releive_document`).
- [x] Backend: `mapWorkExperienceRow` till date for P, `validateFormPWorkRowDocuments`, returned-edit merge `P` layout (laravel-backend)
- [x] Shared row partial `partials/form-p-work-row`, shared JS in `form_p_script.js`, views: apply, apply_d, edit/returned, renew, alteration (blade-ui)
- [x] Preview modal + admin detail/completed views show Till date and both letters (blade-ui)
- [x] Unit tests: tests/Unit/FormPWorkExperienceTillDateTest.php, 10 pass (tester)
- [ ] Manual browser checklist for all four types (tester)
- [ ] Review (reviewer)

### Form W / WH: "Digitization of Certificate B and H.docx" remaining changes (plan approved 2026-12-04; build, format, tests, review DONE; admin forwarding guard still open - waiting for user answer)
Full-stack. Pages: digitization/apply-form-w_d + apply-form-wh_d (+ preview modals), digitization_w.js / digitization_wh.js, FormWController / FormWHController storeDigitization, FormController (shared), partials form-w-work-exp-*, admin W/WH views. No migrations planned. Out of scope (user handles): 30-day WH message, CAPTCHA, Form B renewal photo/label/fee, "If you have any queries" outside W/WH.
- [x] Digitization modal Grade of Licence: show ESA, EA, ESB, EB; server rule accepts all 4; qc/qsc stay for EA/ESA only, ESB/EB set neither (laravel-backend + blade-ui)
- [x] W/WH digitization dates: new Valid-From message (JS + FormWController/FormWHController), Valid To <= 4 years from Valid From (keep 1-year-from-today rule) (laravel-backend + blade-ui)
- [x] W digitization page: title + Tamil, add-row text (EN+TA), remove item 8 + renumber, declaration 2nd line, preview subtitle, preview 7a heading, "Type of Certificate" label (blade-ui)
- [x] WH digitization page: education dropdown only Wireman Helper Examination (+ "+" template), Trade or Experience / Institution/Organization headers (+ preview), supporting-docs label, structured address (blade-ui)
- [x] WH server rules: DOB 1935/age 18 (dobMinYearRule), father's name casing, year of passing / experience date rules copied from Form S (laravel-backend)
- [x] Self Employed (value self_employed) for Form W and WH on new/digitization/alteration/edit: option in EmploymentTypeOptions (W, WH only), disable other card fields when selected, server accepts the empty fields (laravel-backend + blade-ui)
- [x] Application ID link opens in a new tab; verify Download PDF after submit and Print shows submitted date (blade-ui, laravel-backend)
- [x] Admin W/WH label renames (conditioned on form in shared views) (blade-ui)
- [x] Admin forwarding guard (done 2026-12-04, reviewer: ready; W/WH only, all active items mandatory): block forward unless all mandatory check boxes are ticked, error message, verified by supervisor/asst secretary/secretary/president (design to be confirmed) (laravel-backend + blade-ui)
- [x] Format check: php -l, node --check, Blade compile pass on all changed files; Pint applied to the 4 new PHP files; legacy FormController/PDFController/FormSSubmissionGuard not reformatted (formatter)
- [x] Unit tests: new FormWHDigitizationRulesTest (22 tests), Unit suite 242 pass; manual browser checklist given (tester)
- [x] Fix (review FAIL, done): F1 alteration/form_w.blade.php add-row template syntax error; F2 WH + row options in edit_application/edit_returned_application; W1 WH employment list; W3/W4/W7/W8 (laravel-backend + blade-ui)
- [x] Review (reviewer): first pass FAIL, fixes applied, final re-review READY (2026-12-04); WARNs W-A/W-B left (reviewer)

### Renewal returned application: lock old (carried-over) education/experience rows, keep new rows editable
Full-stack. Pages: edit_returned_application (S/W/WH). Reference: renew-form (fs-renew-existing-edu, lockExistingRows), FormController persistChildEducationSnapshot/persistChildExperienceSnapshot/overlayLockedTillDateExperienceFromParent, existing `renewal_draft_lock` carried-over logic. No migrations (cc_exp/cc_edu already have created_at).
Plan approved by user: scope S, W, WH and P. Renewal start = meta `created_at` (first draft save); `submitted_date` is NOT the boundary (rows added during the draft come before it). Fallback parent-match for already-submitted renewals accepted.
Contract: editReturnedApplication sets `->is_carried` (bool) on every edu_details/exp_details row, only when appl_type is R (false otherwise).
- [x] Snapshots keep the parent row's created_at when copying carried-over rows; add created_at to CC_Experience fillable (laravel-backend)
- [x] editReturnedApplication (appl_type R only): flag each edu/exp row `is_carried` = created_at before renewal meta created_at, fallback parent-match for already-submitted renewals; submit path re-applies parent values to carried rows (laravel-backend)
- [x] edit_returned_application: view-only styling for carried rows, lockExistingRows for work partials, new rows editable (blade-ui)
- [x] Format check (formatter)
- [x] Unit tests for the old-row rule: 38 tests pass; manual browser checklist given (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form P digitization: file upload errors inline instead of window.alert
UI-only. File: resources/views/user_login/digitization/apply-form-p_d.blade.php (showFilePreviewP ~line 733). Reference: apply-form-p.blade.php showFileErrorP/clearFileErrorP.
- [x] Replace the 3 window.alert calls (PDF type, min 5 KB, max KB) with inline error under the input; clear it on next change (blade-ui)
- [ ] Syntax check + manual browser checklist (tester)
- [ ] Review: XSS, readonly/hidden fields, dead copies untouched (reviewer)

### Form P preview modal: move Important Note under the title (P&G New.docx point 14)
UI-only. File: resources/views/user_login/partials/form-p-preview-modal.blade.php (#prvFpSubtitle ~line 667 -> just under the header). JS in form-p-preview-modal-script.blade.php finds it by id, keep id.
- [x] Move the note block under "Application Preview" header and adjust CSS spacing for the new position (blade-ui)
- [ ] Browser checklist: apply, digitization, renewal, alteration previews; print view (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form P application PDF (/generate-pdf-p): digitisation-only data, modelled on Form S PDF
Backend-only. PDFController::generateFormPPDF (+ generateFormPPDFTA). New/Renewal output must stay byte-for-byte unchanged. Reference: PDFController::generatePDF (~1338-1730, appl_type 'D', Tnelb_CC_Digitization).
- [x] Plan approved by user (orchestrator)
- [x] Load Tnelb_CC_Digitization when appl_type is D; heading says Digitization; add "Details of Competency Certificate" block (cert no, first issue, valid from/to) (laravel-backend)
- [-] Tamil PDF generateFormPPDFTA: out of scope per user ("leave it"); Backlog
- [ ] php -l / Pint --test (formatter)
- [ ] Unit test for the digitisation-row selection helper + manual PDF checklist (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form P digitisation success popup: "Type of Application" is blank
UI-only. Popup field #ps_applicationType_competency (header.blade.php ~2310) is only filled by competency_form_ws.js; the footer.blade.php showPaymentSuccessPopup (~2495) used on Form P pages never sets it.
- [x] Set #ps_applicationType_competency from form_type in footer.blade.php showPaymentSuccessPopup, guarded for missing form_type (blade-ui)
- [ ] Browser checklist: Form P digitisation shows "Digitisation"; Form S/W/WH popups unchanged; paid flow does not show "undefined" (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Admin Form P detail: show digitisation (old certificate) details
Contract between agents: controller passes `$cc_digitization` (object|null; non-null only when appl_type is D) to both views.
- [x] Admin/FormPController view_application_formp + view_completed_formp: load via formPDigitizationRow(), pass `cc_digitization` (laravel-backend)
- [x] formp/applicants_detail.blade.php + applicants_detail_completed.blade.php: "Details of Competency Certificate" block, Application Type label "Digitization Application" for D (blade-ui)
- [x] User follow-up: show the Details of Competency Certificate block directly under the header bar (Applicant Id | Name | D.O.B | Applied For), above the "Edit / View Applicant's Details" card, in both views (blade-ui)
- [x] User follow-up 2: drop the bordered table; show the certificate details as plain label/value rows in the page's default style (like Applicant Id / Applicant Name rows), card stays under the header (blade-ui)
- [ ] Format check, tests/manual checklist (formatter, tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form P renewal + alteration: structured applicant address
Full-stack, small. No migration (address part columns already exist on cc_form_p_meta via 2026_11_17_120000). Persistence is shared: FormPController -> FormController (renewal/store, validates + saves parts when posted) and FormSAlterationService (alteration, addressPartsForForm uses the parent's form_name). Mirror alteration/form_s.blade.php lines ~1443-1456 and ~1551-1556.
- [x] Plan approved by user (option 1: extend to renewal + alteration); legacy single-line address handled by the partial's existing "re-enter" box (orchestrator)
- [x] Verify/supply `$application_details->address_parts` (+ parent parts for alteration) to renew-form-p and alteration/form_p views; renewal needs it in FormPController::renew_form_p (laravel-backend)
- [x] renew-form-p.blade.php: replace the address textarea (~line 412) with the partial, load applicant_address.js (blade-ui)
- [x] alteration/form_p.blade.php: locked partial in alteration mode (~1432) and editable partial in edit mode (~1527), load applicant_address.js, keep the Edit-badge toggle working (blade-ui)
- [ ] Format check: php -l, node --check, Blade compile (formatter)
- [ ] Unit test for Form P address-parts payload in alteration/renewal + manual browser checklist (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form P alteration page: P&G New.docx points 12 and 9 (text only)
UI-only. File: resources/views/user_login/alteration/form_p.blade.php (work section ~line 1892). Mirror the wording already used on apply-form-p.blade.php.
- [x] Point 12: section title "Power Station to which the application is attached at present" + Tamil "விண்ணப்பதாரர் தற்போது பணிபுரியும் மின் உற்பத்தி நிலையத்தின் பெயர் & பணிக்காலம்" (blade-ui)
- [x] Point 9: add the "valid experience certificate issued by the Head of the Power Generating Station (not below the rank of Chief Engineer)" requirement note to the experience upload (blade-ui)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form P alteration declaration: P&G New.docx point 13
UI-only. User reversed the earlier "keep as is": the Form P alteration declaration must match the other Form P pages (single sentence, English + Tamil; second "I request that the selected alteration(s)..." line removed). File: resources/views/user_login/alteration/form_p.blade.php (~line 2738).
- [x] Replace the P alteration declaration branch with the same text as apply-form-p.blade.php (blade-ui)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form P point 12 wording on all pages: "application is attached at present"
UI-only text. User chose the document wording ("application") for every Form P page (alteration already done). Files: apply-form-p, digitization/apply-form-p_d, edit_application_p, renew-form-p, partials/form-p-preview-modal, admin/dashboard/formp/applicants_detail, admin/completedappls/competency/completed_appl_view.
- [x] Replace "Power Station to which the applicant is attached at present" with "...the application is attached at present" in those views (blade-ui)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form S digitisation: show Instructions & Declaration popup after the certificate popup
UI/JS-only. File: public/assets/js/digitization.js (success branch of #digitizationSubmit ~line 495). Modal #competencyInstructionsModal and loadInstructions() already exist (header.blade.php ~2088); nothing calls them on this page today. Form S digitisation page only (/apply-form-s_d); other digitisation scripts untouched.
- [x] Scope widened by user ("show that instruction for this digitisation too"): all four digitisation forms. Files: digitization.js (S), digitization_p.js, digitization_w.js, digitization_wh.js
- [x] After digitizationModal.hide() in each script's success branch: await loadInstructions(); competencyModal.show(); use each form's own appl_type D / licence_code (blade-ui)
- [x] Set a neutral subtitle on the instruction modal on digitisation pages (no "proceeding to payment" text), via JS so other pages keep theirs (blade-ui)
- [x] node --check the four scripts: pass (blade-ui); formatter re-check pending
- [ ] node --check the four scripts (formatter)
- [ ] Manual browser checklist: submit certificate popup -> instruction popup opens with text; tick declaration + Proceed closes it; unticked shows error; reload with existing enrolment does not re-open it; Form W/WH/P unchanged (tester)
- [ ] Review: XSS in instruction HTML, no regression to the S enrolment flow (reviewer)
- Open: instruction text for appl_type D / licence C may be missing in DB (popup would show "Instruction not available.")

### All forms: Year of Passing (education) dropdown starts from 1900
UI-only. Dropdowns currently stop at 1980 (S/W/WH/renew/alteration/edit) or 1953 (Form P apply/digitisation/edit). Both Blade `@for` loops and JS-generated rows must change. Check JS/server validation does not still reject years < 1980/1953.
- [x] (user confirmed finished 2026-12-04) Change lower bound to 1900 in all live education-year dropdowns: partials/form-s-education-row, document-version/partials/education-row, document-version/sample/index, without-tmp education-row, apply-form-p/w/wh, digitization/apply-form-p_d/w_d/wh_d, edit_application(_p), edit_returned_application, renew-form(-p), alteration/form_p/w/wh (blade-ui)
- [ ] node --check / Blade compile on changed files (formatter)
- [ ] Manual browser checklist: dropdown lists current year down to 1900 on each form; add-row rows too; saved old values preselect (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form S Q8 (Supervisor) and Q9 (Wireman) certificate dates: basic date validation
Fields: Date of First Issue, From date, To date (sections #previously_details and #wireman_details; classes verify-issue-date / verify-valid-from / verify-date; shared custom.js loaded by footer). Today only "required" fires on change. Rules assumed: valid real date, year 4 digits, first issue between 01-01-1900 and today; from date >= first issue and <= today; to date after from date and <= 31-12-2099; inline errors, no alert; each re-checked when a dependent date changes; also checked on submit. Same rules on the server where these fields are validated.
- [~] Client rules in public/assets/js/custom.js (change handlers + min/max attributes + a reusable check callable on submit) and wire the submit-time check on the Form S pages (blade-ui)
- [~] Server-side rules for the same fields on the Form S save paths (laravel-backend)
- [ ] node --check / Blade compile / php -l (formatter)
- [ ] Unit test for the server rules + manual browser checklist (tester)
- [ ] Fix: education lock bypass via blank/fake edu_id; duplicate old rows by repeating an id; blank parent fields locked but server-required; wrong saved row picked (no orderBy) (laravel-backend)
- [ ] Review (reviewer)

### Form W digitisation: signature mandatory (plan drafted 2026-12-17, awaiting user approval)
Full-stack, small. storeDigitization (FormWController) only saves the certificate-details modal, so the signature rule belongs on the application save (FormController `update` / `draft_update`, appl_type D), not there. No migrations.
- [ ] View: `required` on #upload_sign in digitization/apply-form-w_d.blade.php only when no signature on file ($hasSign false) (blade-ui)
- [ ] Server: on final (non-draft) save with appl_type D and form W, require upload_sign unless a signature proof already exists (laravel-backend)
- [ ] Format check: php -l, node --check, Blade compile (formatter)
- [ ] Unit test for the rule + manual browser checklist (tester)
- [ ] Review (reviewer)

## Backlog
- [ ] Widen cc_digitisation_map.old_cc_no (reportedly numeric(5,0)) to 6 digits on every environment before release; user doing it manually, no migration written (user)
- [ ] Decide leading-zero handling for certificate numbers: 000123 is stored as 123 in old_cc_no (reviewer WARN)
- [ ] Optional: remove now-redundant preg_match guard in FormPController::storeDigitization (~line 307)
- [ ] Optional: Pint cleanup of FormPController and FormSDigitizationController as a separate commit

## Done
### All digitisation forms: certificate number = 1 to 6 digits, numeric only (2026-11-27)
- [x] Server rule `digits_between:1,6` + shared messages in FormP/FormSDigitization/FormW/FormWH controllers (laravel-backend)
- [x] Popup input shared by all forms in include/header.blade.php (blade-ui)
- [x] Client check + digit-only filter in digitization_p.js and digitization_wh.js; S and W already correct (blade-ui)
- [x] Format check: php -l and node --check pass; Pint not applied to legacy files (formatter)
- [x] Unit test DigitizationCertificateNumberRulesTest, 9 tests pass (tester)
- [x] Review: PASS, 3 WARNs moved to Backlog (reviewer)
