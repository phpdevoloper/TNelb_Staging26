<?php

use App\Http\Controllers\Admin\LicenceManagementController;
use App\Http\Controllers\Admin\LicensepdfController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CertificatedatechangeController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\EA_RenewalController;
use App\Http\Controllers\FormAController;
use App\Http\Controllers\FormBController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormPController;
use App\Http\Controllers\FormSAController;
use App\Http\Controllers\FormSBController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PDFController;
use App\Http\Controllers\PDFFormAController;
use App\Http\Controllers\PDFFormSBController;
use App\Http\Controllers\PDFRenewalController;
use App\Http\Controllers\RegisterController;

use App\Http\Controllers\FormAAlteration;
use Illuminate\Support\Facades\Auth;
use Mews\Captcha\Facades\Captcha as FacadesCaptcha;


use App\Http\Controllers\DocumentUploadController;
use App\Http\Controllers\FormADigitizationController;
use App\Http\Controllers\FormpDigitizationController;
use App\Http\Controllers\FormSAlteration;
use App\Http\Controllers\FormSDigitizationController;
use App\Http\Controllers\FormWController;
use App\Http\Controllers\FormWHController;
use App\Http\Controllers\QCStaffController;
use App\Http\Controllers\ReturnapplicantController;
use App\Http\Controllers\DocumentVersion\CcInspectController;
use App\Http\Controllers\DocumentVersion\ClInspectController;
use App\Http\Controllers\DocumentVersion\DocumentSampleController;
use App\Http\Controllers\FormAHistoryStoreController;
use App\Http\Controllers\FormS\FormSDocumentController;
use App\Http\Controllers\WithoutTmp\WithoutTmpController;


use App\Http\Controllers\FormCLAlteration;
use App\Http\Controllers\PayUPaymentController;
use App\Http\Controllers\FormAPayUController;
use App\Http\Controllers\PaymentMaintenanceController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\SMSTemplateController;
use Illuminate\Support\Facades\DB;

# Public Pages



Route::get('/', [IndexController::class, 'index'])->name('index');
Route::get('/home', [IndexController::class, 'index'])->name('index');
Route::get('/about', [IndexController::class, 'about'])->name('about');
Route::get('/vision', [IndexController::class, 'vision'])->name('vision');
Route::get('/mission', [IndexController::class, 'mission'])->name('mission');
Route::get('/future-scenario', [IndexController::class, 'future_scenario'])->name('future_scenario');
Route::get('/members', [IndexController::class, 'members'])->name('members');
Route::get('/rules', [IndexController::class, 'rules'])->name('rules');
Route::get('/services-and-standards', [IndexController::class, 'services_and_standards'])->name('services-and-standards');
Route::get('/complaints', [IndexController::class, 'complaints'])->name('complaints');
Route::get('/contact', [IndexController::class, 'contact'])->name('contact');


Route::get('/WebsitePolicies', [IndexController::class, 'WebsitePolicies'])->name('WebsitePolicies');
Route::get('/help', [IndexController::class, 'help'])->name('help');
Route::get('/feedback', [IndexController::class, 'feedback'])->name('feedback');

# Auth: Register/Login

Route::post('/check-mobile', [RegisterController::class, 'checkMobile'])->name('check-mobile');
Route::post('/generate-otp', [RegisterController::class, 'generateOtp'])->name('generate-otp');
Route::post('/verify-otp', [RegisterController::class, 'verifyOtp'])
    ->name('verify-otp');

Route::get('/register', [RegisterController::class, 'register'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
Route::get('/loginpage', [RegisterController::class, 'login'])->name('loginpage');
Route::get('/login', [LoginController::class, 'login'])->name('login');
Route::post('/login', [LoginController::class, 'check'])->name('login.check');
Route::post('/login/verify', [LoginController::class, 'verifyOtp'])->name('login.verify');
Route::get('/logout', [LoginController::class, 'logout'])->name('logout');

# Finalize Login (redirect after OTP)

Route::get('/finalize-login', function () {
    if (!Auth::check()) {
        return redirect()->route('login')->with('error', 'Session expired. Please login again.');
    }
    return redirect()->route('dashboard');
})->name('finalize.login');

# Dashboard (Protected)

Route::get('/dashboard', [LoginController::class, 'dashboard'])
    ->name('dashboard')
    ->middleware('auth.dashboard');

# Captcha

Route::get('captcha/image', function () {
    return FacadesCaptcha::create();
});

Route::get('/reload-captcha', [LoginController::class, 'reloadCaptcha']);

# Payment maintenance (testing tool: edits/deletes payment rows for ANY application).
// Super Admin login only, and never registered in production. Not linked from any page.
if (! app()->isProduction()) {
    Route::middleware(['auth:admin', 'admin.role:Super Admin'])->group(function () {
        Route::get('/payment-maintenance', [PaymentMaintenanceController::class, 'index'])->name('payment.maintenance');
        Route::post('/payment-maintenance/update-status', [PaymentMaintenanceController::class, 'updatePaymentStatus'])->name('payment.maintenance.update_status');
        Route::delete('/payment-maintenance/cc-payments', [PaymentMaintenanceController::class, 'deleteCcPayments'])->name('payment.maintenance.delete_cc_payments');
        Route::delete('/payment-maintenance/payment-transactions', [PaymentMaintenanceController::class, 'deletePaymentTransactions'])->name('payment.maintenance.delete_payment_transactions');
    });
}

# Protected Routes (Logged-in Users Only)

Route::post('/payment/success-messages', [
    FormAPayUController::class,
    'paymentSuccessMessages'
])->name('payment.success.messages');


Route::post('/historystoreAdig', [
    FormAHistoryStoreController::class,
    'storedigitizerecords'
])->name('historystoreAdig');


Route::post('/historystoreA', [
    FormAHistoryStoreController::class,
    'index'
])->name('historystoreA');


// historystoreAdig

Route::post('/payment/success-messages', [
    FormAPayUController::class,
    'paymentSuccessMessages'
])->name('payment.success.messages');



# qrverifycertificate

Route::get('/verify-certificate/{application_id}', [CertificateController::class, 'verifycertificate'])->name('verifycertificate');


// Route::get('/verify-certificate/{application_id}', [
//     CertificateController::class,
//     'verifyCertificate'
// ])->name('verify.certificate');


Route::get('/verify-contractor_license/{application_id}', [CertificateController::class, 'verifycontractor_license'])->name('verify-contractor_license');


Route::middleware(['auth'])->group(function () {


    // payment success--------------
    //     Route::post('/payment/success-messages', [
    //     FormAPayUController::class,
    //     'paymentSuccessMessages'
    // ])->name('payment.success.messages');

    // ------------sms template info-----------------



    Route::post('/get-sms-template', [SMSTemplateController::class, 'index']);

    Route::post('/generate-sms-template', [SMSTemplateController::class, 'index'])
        ->name('sms.template.generate');


    Route::get('/user_login', [RegisterController::class, 'user_login'])->name('user_login');

    Route::get('/apply-form-s', [RegisterController::class, 'apply_form_s'])->name('apply-form-s');
    Route::get('/form-s/board-meeting/verify', [FormController::class, 'verifyBoardMeeting'])
        ->middleware('throttle:60,1')
        ->name('form-s.board-meeting.verify');

    Route::get('/apply-form-w', [FormWController::class, 'create'])->name('apply-form-w');
    Route::get('/apply-form-wh', [FormWHController::class, 'create'])->name('apply-form-wh');
    Route::get('/apply_form_p', [FormPController::class, 'apply_form_p'])->name('apply_form_p');
    Route::get('/renew-form-p/{application_id}', [FormPController::class, 'renew_form_p'])->name('renew_form_p');


    # CC digitization

    Route::get('/apply-form-s_d', [FormSDigitizationController::class, 'index'])->name('apply-form-s_d');
    Route::post('/digitization/storeDigitization', [FormSDigitizationController::class, 'storeDigitization'])->name('digitization.storeDigitization');
    Route::get('/digitization/getContractorDetails', [FormSDigitizationController::class, 'fetchContractorDetails'])->name('digitization.getContractorDetails');

    Route::get('/apply-form-w_d', [FormWController::class, 'digitize'])->name('apply-form-w_d');
    Route::post('/digitization/w/storeDigitization', [FormWController::class, 'storeDigitization'])->name('digitization.w.storeDigitization');
    Route::get('/digitization/w/getContractorDetails', [FormWController::class, 'fetchContractorDetails'])->name('digitization.w.getContractorDetails');

    Route::get('/apply-form-wh_d', [FormWHController::class, 'digitize'])->name('apply-form-wh_d');
    Route::post('/digitization/wh/storeDigitization', [FormWHController::class, 'storeDigitization'])->name('digitization.wh.storeDigitization');
    Route::get('/digitization/wh/getContractorDetails', [FormWHController::class, 'fetchContractorDetails'])->name('digitization.wh.getContractorDetails');
    Route::get('/apply_form_p_d', [FormpDigitizationController::class, 'index'])->name('apply_form_p_d');
    Route::get('/apply-form-p_d', [FormPController::class, 'digitize'])->name('apply-form-p_d');
    Route::post('/digitization/p/storeDigitization', [FormPController::class, 'storeDigitization'])->name('digitization.p.storeDigitization');
    Route::get('/digitization/p/getContractorDetails', [FormPController::class, 'fetchContractorDetails'])->name('digitization.p.getContractorDetails');

    # CL digitization
    Route::get('/apply-form-a_d', [FormADigitizationController::class, 'index'])->name('apply-form-a_d');

    Route::post('/digitization_cl/storedigitization_cl', [FormADigitizationController::class, 'storedigitization_cl'])
        ->name('storedigitization_cl');




    # CC Alteration
    Route::get('form_s_alt', [FormSAlteration::class, 'index'])->name('form_s_alt');
    Route::get('form_s_alt/certificates', [FormSAlteration::class, 'listCertificates'])->name('form_s_alt.certificates');
    Route::post('form_s_alt/verify', [FormSAlteration::class, 'verifyParent'])->name('form_s_alt.verify');
    Route::post('form_s_alt/store', [FormSAlteration::class, 'store'])->name('form_s_alt.store');
    Route::post('form_s_alt/draft', [FormSAlteration::class, 'saveDraft'])->name('form_s_alt.draft');

    Route::get('form_w_alt', [FormWController::class, 'alterIndex'])->name('form_w_alt');
    Route::get('form_w_alt/certificates', [FormWController::class, 'listCertificates'])->name('form_w_alt.certificates');
    Route::post('form_w_alt/verify', [FormWController::class, 'verifyParent'])->name('form_w_alt.verify');
    Route::post('form_w_alt/store', [FormWController::class, 'storeAlteration'])->name('form_w_alt.store');
    Route::post('form_w_alt/draft', [FormWController::class, 'saveAlterationDraft'])->name('form_w_alt.draft');

    Route::get('form_wh_alt', [FormWHController::class, 'alterIndex'])->name('form_wh_alt');
    Route::get('form_wh_alt/certificates', [FormWHController::class, 'listCertificates'])->name('form_wh_alt.certificates');
    Route::post('form_wh_alt/verify', [FormWHController::class, 'verifyParent'])->name('form_wh_alt.verify');
    Route::post('form_wh_alt/store', [FormWHController::class, 'storeAlteration'])->name('form_wh_alt.store');
    Route::post('form_wh_alt/draft', [FormWHController::class, 'saveAlterationDraft'])->name('form_wh_alt.draft');

    Route::get('form_p_alt', [FormPController::class, 'alterIndex'])->name('form_p_alt');
    Route::get('form_p_alt/certificates', [FormPController::class, 'listCertificates'])->name('form_p_alt.certificates');
    Route::post('form_p_alt/verify', [FormPController::class, 'verifyParent'])->name('form_p_alt.verify');
    Route::post('form_p_alt/store', [FormPController::class, 'storeAlteration'])->name('form_p_alt.store');
    Route::post('form_p_alt/draft', [FormPController::class, 'saveAlterationDraft'])->name('form_p_alt.draft');

    # CL Alteration
    Route::get('alteration_cl', [FormCLAlteration::class, 'index'])->name('alteration_cl');


    # apply-form-a
    Route::get('/apply-form-a', [RegisterController::class, 'apply_form_a'])->name('apply-form-a');

    Route::get('/apply-form-a_alt', [FormAAlteration::class, 'index'])->name('apply-form-a_alt');


    Route::get('/alteration_cl_main', [FormAAlteration::class, 'index'])
        ->name('alteration_cl_main');

    # forma_alter

    Route::get('/forma-alter', [FormAAlteration::class, 'forma_alter'])
        ->name('forma_alter');

    Route::get('/get-form-instructions_alter', [FormAAlteration::class, 'getFormInstructions_alter']);

    Route::get('/forma-alter_draft/{application_id}', [FormAAlteration::class, 'forma_alter_draft'])
        ->middleware('owns.application')
        ->name('forma_alter_draft');



    Route::get('/apply-form-a_return/{application_id}', [ReturnapplicantController::class, 'returnforma'])->name('apply-form-a_return');

    Route::get('/apply-form-a_renewal_draft/{application_id}', [EA_RenewalController::class, 'edit_renewaldraft'])->middleware('owns.application')->name('apply-form-a_renewal_draft');

    # Return store ea
    Route::post('/forma/storereturn', [ReturnapplicantController::class, 'storereturn'])->name('forma.storereturn');
    Route::post('/forma/storerenewalreturn', [ReturnapplicantController::class, 'storerenewalreturn'])->name('forma.storerenewalreturn');


    # Alter store
    Route::post('/forma/storeAlter', [FormAAlteration::class, 'storeAlter'])->name('forma.storeAlter');


    # formSA
    Route::get('/apply-form-sa', [FormSAController::class, 'index'])->name('apply-form-sa');

    Route::get('/renew-form_esa/{application_id}', [FormSAController::class, 'renew_form_esa'])->middleware('owns.application')->name('renew-form_esa');

    Route::post('/formsa/storerecords', [FormSAController::class, 'storerecords'])->name('formsa.storerecords');

    Route::post('/formsa/storerenewal', [FormSAController::class, 'storerenewal'])->name('formsa.storerenewal');




    Route::get('/apply-form-sa_draft/{application_id}', [FormSAController::class, 'draft'])->name('apply-form-sa_draft');

    Route::get('/apply-form-sa_renewal_draft/{application_id}', [FormSAController::class, 'edit_renewaldraft'])->name('apply-form-sa_renewal_draft');

    Route::get('/generatesa-pdf/{login_id}', [PDFFormAController::class, 'generatesaPDF'])->middleware('owns.application')->name('generatesa.pdf');


    # FormSB
    Route::get('/apply-form-sb', [FormSBController::class, 'index'])->name('apply-form-sb');

    Route::get('/apply-form-sb_draft/{application_id}', [FormSBController::class, 'draft'])->name('apply-form-sb_draft');

    Route::post('/formsb/storerecords', [FormSBController::class, 'storerecords'])->name('formsb.storerecords');

    Route::post('/formsb/storerenewal', [FormSBController::class, 'storerenewal'])->name('formsb.storerenewal');

    Route::get('/generatesb-pdf/{login_id}', [PDFFormSBController::class, 'generatesbPDF'])->middleware('owns.application')->name('generatesb.pdf');

    Route::get('/renew-form_esb/{application_id}', [FormSBController::class, 'renew_form_esb'])->middleware('owns.application')->name('renew-form_esb');

    Route::get('/apply-form-sb_renewal_draft/{application_id}', [FormSBController::class, 'edit_renewaldraft'])->name('apply-form-sb_renewal_draft');

    # FormB
    Route::get('/apply-form-b', [FormBController::class, 'index'])->name('apply-form-b');

    Route::get('/renew-form_eb/{application_id}', [FormBController::class, 'renew_form_eb'])->middleware('owns.application')->name('renew-form_eb');

    Route::get('/apply-form-b_draft/{application_id}', [FormBController::class, 'draft'])->name('apply-form-b_draft');

    Route::post('/formb/storerecords', [FormBController::class, 'storerecords'])->name('formb.storerecords');

    Route::post('/formb/storerenewal', [FormBController::class, 'storerenewal'])->name('formb.storerenewal');

    Route::get('/generateb-pdf/{login_id}', [PDFFormSBController::class, 'generatebPDF'])->middleware('owns.application')->name('generateb.pdf');

    # successpage

    Route::get('/successpage', [RegisterController::class, 'successpage'])->name('successpage');

    Route::get('/editApplication/{application_id}', [FormController::class, 'editApplication'])->name('edit-application');
    Route::get('/application-preview/{application_id}', [FormController::class, 'previewApplication'])->middleware('owns.application')->name('dashboard.application.preview');
    Route::get('/application-preview/{application_id}/proof/{type}', [FormController::class, 'previewApplicationProof'])
        ->where('type', 'aadhaar|pan')
        ->middleware('owns.application')
        ->name('dashboard.application.proof');
    Route::get('/application-timeline/{application_id}', [FormController::class, 'previewApplicationTimeline'])->middleware('owns.application')->name('dashboard.application.timeline');

    Route::get('/edit_application/{application_id}', [FormController::class, 'edit_application'])->name('edit_application');
    Route::get('/edit_returned_application/{application_id}', [FormController::class, 'editReturnedApplication'])->name('edit_returned_application');
    Route::get('/cc_renew_form/{application_id}', [RegisterController::class, 'cc_renew_form'])->name('cc_renew_form');
    Route::get('/renew-form_ea/{application_id}', [EA_RenewalController::class, 'renew_form_ea'])->name('renew-form_ea');
    Route::get('/document/{type}/{filename?}', [FormController::class, 'showEncryptedDocument'])
        ->where('filename', '.+')
        ->name('document.show');
    Route::post('/delete_education', [FormController::class, 'delete_education'])->name('delete_education');
    Route::post('/delete_experience', [FormController::class, 'delete_experience'])->name('delete_experience');

    # form A
    Route::get('/renew_form/{application_id}', [EA_RenewalController::class, 'renew_form'])->name('renew_form');
    Route::get('/renew-form_ea/{application_id}', [EA_RenewalController::class, 'renew_form_ea'])->name('renew-form_ea');

    Route::get('/renew-form_ea_draft/{application_id}', [EA_RenewalController::class, 'renew_form_ea_draft'])->middleware('owns.application')->name('renew-form_ea_draft');

    # draft form
    Route::get('/apply-form-a_draft/{application_id}', [EA_RenewalController::class, 'edit'])->name('apply-form-a_draft');


    Route::get('/apply-form-a_d_draft/{application_id}', [FormADigitizationController::class, 'draft_edit'])->middleware('owns.application')->name('apply-form-a_d_draft');

    Route::get('/apply-form-a_renewal_draft/{application_id}', [EA_RenewalController::class, 'edit_renewaldraft'])->middleware('owns.application')->name('apply-form-a_renewal_draft');

    # New Modified Routes added here
    Route::get('forms/new_application/{form_code}', [FormController::class, 'new_application'])->name('forms.new_application');

    Route::post('licences/getPaymentDetails', [LicenceManagementController::class, 'getPaymentDetails'])->name('licences.getPaymentDetails');
    Route::post('/licences/getFormInstruction', [LicenceManagementController::class, 'getFormInstruction'])->name('licences.getFormInstruction');

    # staff checking formA
    Route::post('/checkStaffExists', [StaffController::class, 'checkStaffExists'])->name('checkStaffExists');


    # contractor file upload

    Route::post('/uploadownershipdeed', [DocumentUploadController::class, 'uploadownershipdeed'])
        ->name('uploadownershipdeed');




    // Save-qc------------------
    Route::post('/save-qc-staff', [StaffController::class, 'saveQCStaff'])
        ->name('save.qc.staff');


    Route::post('/save-qc-staff_alter', [StaffController::class, 'saveQCStaffAlter'])
        ->name('save.qc.staff_alter');

    Route::post('/remove-qc-staff', [StaffController::class, 'removeQCStaff'])
        ->name('remove.qc.staff');

    Route::get('/edit-qc-staff/{id}', [StaffController::class, 'editQCStaff'])
        ->name('edit.qc.staff');

    Route::post('/update-qc-staff', [
        StaffController::class,
        'updateQCStaff'
    ])->name('update.qc.staff');


    # Contractor Application preview
    Route::get('/contractor-application-preview/{application_id}', [PreviewController::class, 'index'])->middleware('owns.application')->name('contractor.application.preview');
});

# Form Submit & PDF Routes
// Competency (S / W / WH, and P via FormController) persist routes: logged-in applicants only.
// FormController binds login_id to the session user and checks ownership of any existing application id.
Route::middleware(['auth'])->group(function () {

    Route::post('/form/store', [FormController::class, 'store'])->name('form.store');
    Route::post('/form_w/store', [FormWController::class, 'store'])->name('form_w.store');
    Route::post('/form_wh/store', [FormWHController::class, 'store'])->name('form_wh.store');
    Route::post('/form/draft_submit/{appl_id}', [FormController::class, 'draft_submit'])->name('form.draft_submit');
    Route::post('/form/draft_update/{appl_id}', [FormController::class, 'draft_update'])->name('form.draft-update');
    Route::post('/form_w/draft_update/{appl_id}', [FormWController::class, 'draftUpdate'])->name('form_w.draft-update');
    Route::post('/form_wh/draft_update/{appl_id}', [FormWHController::class, 'draftUpdate'])->name('form_wh.draft-update');
    Route::post('/form/submit_returned_application/{appl_id}', [FormController::class, 'submitReturnedApplication'])->name('form.submit_returned_application');
    Route::post('/form/draft_submit', [FormController::class, 'draft_submit'])->name('form.draft_submit');
    Route::post('/form_w/draft_submit', [FormWController::class, 'draftSubmit'])->name('form_w.draft_submit');
    Route::post('/form_w/draft_submit/{appl_id}', [FormWController::class, 'draftSubmit']);
    Route::post('/form_wh/draft_submit', [FormWHController::class, 'draftSubmit'])->name('form_wh.draft_submit');
    Route::post('/form_wh/draft_submit/{appl_id}', [FormWHController::class, 'draftSubmit']);
    Route::post('/form/draft_renewal_submit/{appl_id}', [FormController::class, 'draft_renewal_submit'])
        ->name('form.draft_renewal_submit');
    Route::post('/form_w/draft_renewal_submit/{appl_id}', [FormWController::class, 'draftRenewalSubmit'])
        ->name('form_w.draft_renewal_submit');
    Route::post('/form_wh/draft_renewal_submit/{appl_id}', [FormWHController::class, 'draftRenewalSubmit'])
        ->name('form_wh.draft_renewal_submit');

    Route::post('/form/update/{appl_id}', [FormController::class, 'update'])->name('form.update');
    Route::post('/form_w/update/{appl_id}', [FormWController::class, 'updateApplication'])->name('form_w.update');
    Route::post('/form_wh/update/{appl_id}', [FormWHController::class, 'updateApplication'])->name('form_wh.update');
});
Route::post('/forma/store', [FormAController::class, 'store'])->name('forma.store');




# formA QC Check
Route::post('/check-qc-certificate', [FormAController::class, 'checkQCCertificate'])->name('check-qc-certificate');

Route::post(
    '/check-qc-staff-age',
    [FormAController::class, 'checkQCStaffAge']
)->name('check.qc.staff.age');
Route::post('/otherstaffcheck', [FormAController::class, 'otherstaffcheck'])->name('otherstaffcheck');




Route::post('/check-cc-certificate', [FormAController::class, 'checkCCCertificate'])->name('check-cc-certificate');

# exp retrieve Form A
Route::post('/check-competency-certificate', [FormAController::class, 'checkCompetencyCertificate'])->name('check.competency.certificate');


# ownership type
Route::post('/forma/save_temp', [FormAController::class, 'saveTemp'])->name('forma.save_temp');
Route::get('/forma/get_proprietors', [FormAController::class, 'getProprietors'])->name('forma.get_proprietors');
Route::delete('/forma/delete_proprietor/{id}', [FormAController::class, 'deleteProprietor'])->name('forma.delete_proprietor');




Route::post('/forma/storerenewal', [FormAController::class, 'storerenewal'])->name('forma.storerenewal');

Route::put('/forma/update/{appl_id}', [FormAController::class, 'update'])->name('forma.update');

Route::get('/payment-receipt/{login_id}', [PDFController::class, 'paymentDetails'])->middleware(['auth', 'owns.application'])->name('payment-receipt.pdf');

Route::get('/payment-receipt_cl/{login_id}', [PDFFormAController::class, 'paymentDetails_cl'])->middleware(['auth', 'owns.application'])->name('payment-receipt_cl.pdf');

Route::get('/generateTamilPDF/{login_id}', [PDFController::class, 'generateTamilPDF'])->middleware(['auth', 'owns.application'])->name('generate.tamil.pdf');

Route::get('/generatea-pdf/{login_id}', [PDFFormAController::class, 'generateaPDF'])->middleware(['auth', 'owns.application'])->name('generatea.pdf');
Route::get('/generateaTamilPDF/{login_id}', [PDFFormAController::class, 'generateaTamilPDF'])->middleware(['auth', 'owns.application'])->name('generatea.tamil.pdf');

Route::get('/test-pdf/{login_id}', [LicensepdfController::class, 'generateLicensePDF'])->middleware(['auth', 'owns.application'])->name('test.pdf');
# Dynamic Form Access

Route::get('/apply-form/{form_name}/{application_id}', [RegisterController::class, 'apply_form'])->name('apply-form');
Route::get('/payment-receipt/{loginId}', [PDFController::class, 'downloadPaymentReceipt'])->middleware(['auth', 'owns.application'])->name('paymentreceipt.pdf');




Route::get('/index', [LicenseController::class, 'index'])->name('previous_licenses');
Route::post('/verifylicense', [LicenseController::class, 'verifylicense'])->name('verifylicense');

Route::post('/verifylicenseformAcc', [LicenseController::class, 'verifylicenseformAcc'])->name('verifylicenseformAcc');


Route::post('/verifylicenseformAea', [LicenseController::class, 'verifylicenseformAea'])->name('verifylicenseformAea');

# Renuwal PDF

Route::get('/generaterenewal-pdf/{login_id}', [PDFRenewalController::class, 'generaterenewalPDF'])->middleware(['auth', 'owns.application'])->name('generaterenewal.pdf');
Route::get('/generaterenewalTamilPDF/{login_id}', [PDFRenewalController::class, 'generaterenewalTamilPDF'])->middleware(['auth', 'owns.application'])->name('generaterenewal.tamil.pdf');

# Payment

// Logged-in owner only (PaymentController checks ApplicationOwnerResolver). Form P can not be marked paid here.
Route::post('/payment/updatePayment', [PaymentController::class, 'updatePayment'])->middleware('auth')->name('payment.updatePayment');

# Payment
Route::post('/form/updatePayment', [PaymentController::class, 'updatePayment'])->middleware('auth')->name('form.updatePayment');

# Form P Returned Application Submit
Route::post('/form_p/submit_returned/{appl_id}', [\App\Http\Controllers\Admin\FormPController::class, 'submitReturnedApplicationFormP'])
    ->name('form_p.submit_returned');

# Verify Sb license
Route::post('/verifylicenseformsb_appl', [LicenseController::class, 'verifylicenseformsb_appl'])->name('verifylicenseformsb_appl');

# verify sa license

Route::post('/verifylicenseformsa_appl', [LicenseController::class, 'verifylicenseformsa_appl'])->name('verifylicenseformsa_appl');

Route::post('/verifylicenseformeb_appl', [LicenseController::class, 'verifylicenseformeb_appl'])->name('verifylicenseformeb_appl');


# qc validation
Route::post('/verifylicenseformAqc', [QCStaffController::class, 'verifylicenseformAqc'])->name('verifylicenseformAqc');

Route::post('/verifylicenseformAccc', [LicenseController::class, 'verifylicenseformAccc'])->name('verifylicenseformAccc');


Route::post('/verifylicenseformAea_appl', [LicenseController::class, 'verifylicenseformAea_appl'])->name('verifylicenseformAea_appl');


Route::post('/verifylicensecc_slicense', [LicenseController::class, 'verifylicensecc_slicense'])->name('verifylicensecc_slicense');

Route::post('/verifylicensecc_blicense', [LicenseController::class, 'verifylicensecc_blicense'])->name('verifylicensecc_blicense');


# update -payment status after payment initiation

Route::post('/update-payment-status', [FormAController::class, 'updatePaymentStatus']);


# instructions

Route::get('/get-form-instructions', [FormAController::class, 'getFormInstructions']);

# expiry date change

Route::post('/update-license-valid-to', [FormAController::class, 'updateLicenseValidTo'])
    ->name('admin.updateLicenseValidTo');

Route::get('/expiry_date_change', [FormAController::class, 'expiry_date_change'])->name('expiry_date_change');
Route::get('/get-license-numbers/{certificate_type}', [FormAController::class, 'getLicenseNumbersByType'])
    ->where('certificate_type', 'S|W|WH|P|H')
    ->name('get-license-numbers');
Route::get('/get-license-expiry/{certificate_type}/{license_number}', [FormAController::class, 'getLicenseExpiry'])
    ->where('certificate_type', 'S|W|WH|P|H')
    ->name('get-license-expiry');
Route::post('/update-license-expiry', [FormAController::class, 'updateLicenseExpiry'])->name('update-license-expiry');



Route::post('/updateCurrentDate', function (Illuminate\Http\Request $request) {
    $request->validate([
        'current_date' => 'required|date',
    ]);

    $updated = DB::table('cl_forma_lic')
        ->where('license_number', 'LC20251200009')
        ->update([
            'sample_date' => $request->current_date,
        ]);

    if ($updated) {
        return response()->json(['status' => 'success', 'message' => 'date changed successfully']);
    }
    return response()->json(['status' => 'error', 'message' => 'License not found'], 404);
})->name('updateCurrentDate');




# newsboarccontent
Route::get('/noticeboardcontent/{news_id}', [LoginController::class, 'noticeboardcontent'])->name('noticeboardcontent');


# propertior

Route::get('/form/get-form-cost', [FormController::class, 'getFormCost'])->name('getFormCost');
# fees
Route::get('/generate-pdf/{application_id}', [LicensepdfController::class, 'generatePDF'])->middleware(['auth', 'owns.application'])->name('generate.pdf');
# Application (submission) PDF shown in the success popup. /generate-pdf above is the ISSUED licence PDF
# and needs an issued certificate row, so it fails for a just-submitted application.
Route::get('/application-pdf/{application_id}', [PDFController::class, 'generatePDF'])->middleware(['auth', 'owns.application'])->name('generate.application.pdf');

# Form P submit Routes
Route::post('/form_p/store', [FormPController::class, 'store'])->middleware('auth')->name('form_p.store');
Route::post('/form_p/saveDraft', [FormPController::class, 'saveDraft'])->middleware('auth')->name('form_p.saveDraft');
Route::post('/form_p/update', [FormPController::class, 'update'])->middleware('auth')->name('form_p.update');
Route::post('/form_p/draft_renewal_submit/{appl_id?}', [FormPController::class, 'draft_renewal_submit_p'])->middleware('auth')->name('form_p.draft_renewal_submit');
Route::get('/editApplication_p/{application_id}', [FormPController::class, 'editApplication'])->name('edit-application_p');
Route::get('/edit_returned_application_p/{application_id}', [FormPController::class, 'editApplication'])->name('edit_returned_application_p');
// Logged-in owner only; the controllers check ApplicationOwnerResolver::isOwnedBy.
Route::post('/payment/updatePaymentFormP', [PaymentController::class, 'updatePaymentFormP'])->middleware('auth')->name('payment.updatePaymentFormP');
Route::post('/delete_institute', [FormPController::class, 'delete_institute'])->middleware('auth')->name('delete_institute');
Route::get('/generate-pdf-p/{login_id}', [PDFController::class, 'generateFormPPDF'])->middleware(['auth', 'owns.application'])->name('generateformP.pdf');
Route::get('/generatePDFFormP/{login_id}', [PDFController::class, 'generatePDFFormP'])->middleware(['auth', 'owns.application'])->name('generatePDFFormP.pdf');
Route::get('/generatePDFFormPTA/{login_id}', [PDFController::class, 'generateFormPPDFTA'])->middleware(['auth', 'owns.application'])->name('generatePDFFormP-ta.pdf');


# staff QC dob check
Route::post('/checkLcAge', [LicenseController::class, 'checkLcAge']);



# License DB::check
Route::post('/checkCertificateValidity', [LicenseController::class, 'checkCertificateValidity']);

Route::post('/checkCertificateValidity_b', [LicenseController::class, 'checkCertificateValidity_b']);

Route::post('/checkBankValidity', [LicenseController::class, 'checkBankValidity']);


# check_ealicence_validity
Route::post('/check_ealicence_validity', [LicenseController::class, 'check_ealicence_validity'])
    ->name('check_ealicence_validity');







# certificate date change

Route::get('/previous_licence_date_change', [CertificatedatechangeController::class, 'index'])->name('previous_licence_date_change');

Route::get('/dob_change', [CertificatedatechangeController::class, 'dob_change'])->name('dob_change');


Route::get('/get-user-dob', [CertificatedatechangeController::class, 'getUserDob'])
    ->name('get.user.dob');

Route::post('/update-user-dob', [CertificatedatechangeController::class, 'updateUserDob'])
    ->name('update.user.dob');


Route::post('/get-expiry', [CertificatedatechangeController::class, 'getExpiry'])->name('get.expiry');
Route::post('/update-expiry', [CertificatedatechangeController::class, 'updateExpiry'])->name('update.expiry');



# Document Version Management (Sample / Test)
Route::prefix('document-version/sample')->name('document-version.sample.')->group(function () {
    Route::get('/', [DocumentSampleController::class, 'index'])->name('index');
    Route::post('/applications', [DocumentSampleController::class, 'createApplication'])->name('applications.store');
    Route::post('/set-application', [DocumentSampleController::class, 'setApplication'])->name('set-application');
    Route::post('/rows', [DocumentSampleController::class, 'storeApplicationRows'])->name('rows.store');
    Route::delete('/educations/{id}', [DocumentSampleController::class, 'deleteEducation'])->name('educations.delete');
    Route::delete('/experiences/{id}', [DocumentSampleController::class, 'deleteExperience'])->name('experiences.delete');
    Route::get('/alteration', [DocumentSampleController::class, 'alteration'])->name('alteration');
    Route::get('/alteration/{groupKey}', [DocumentSampleController::class, 'alterationForm'])->name('alteration.form');
    Route::post('/alteration/{groupKey}', [DocumentSampleController::class, 'storeAlteration'])->name('alteration.store');
    Route::post('/reset-module', [DocumentSampleController::class, 'resetModule'])->name('reset-module');
    Route::get('/storage', [DocumentSampleController::class, 'storageExplorer'])->name('storage');
    Route::get('/details/{application?}', [DocumentSampleController::class, 'applicationDetails'])->name('details');
    Route::get('/cc-inspect', [CcInspectController::class, 'index'])->name('cc-inspect');
    Route::post('/cc-inspect/delete', [CcInspectController::class, 'destroy'])->name('cc-inspect.delete');
    Route::get('/cl-inspect', [ClInspectController::class, 'index'])->name('cl-inspect');
    Route::post('/cl-inspect/delete', [ClInspectController::class, 'destroy'])->name('cl-inspect.delete');
    Route::get('/table-data', [DocumentSampleController::class, 'tableData'])->name('table-data');
    Route::get('/upload', [DocumentSampleController::class, 'upload'])->name('upload');
    Route::post('/upload', [DocumentSampleController::class, 'storeUpload'])->name('upload.store');
    Route::get('/review/{groupKey}', [DocumentSampleController::class, 'review'])->name('review');
    Route::post('/review/{groupKey}/approve', [DocumentSampleController::class, 'approve'])->name('approve');
    Route::post('/review/{groupKey}/reject', [DocumentSampleController::class, 'reject'])->name('reject');
    Route::get('/history/{groupKey}', [DocumentSampleController::class, 'history'])->name('history');
    Route::get('/download/{versionId}', [DocumentSampleController::class, 'download'])->name('download');
    Route::get('/scc-check', [DocumentSampleController::class, 'getContractorlicence'])->name('scc-check');
});

# Competency document files
// Physical: DOCUMENT_STORAGE_ROOT (default {project}/competency)
// URL: /{DOCUMENT_PUBLIC_URL_PREFIX}/FORM_* — Laravel serves when DOCUMENT_SERVE_VIA_LARAVEL=true;
// otherwise configure nginx/Apache Alias to DOCUMENT_STORAGE_ROOT.
$competencyUrlPrefix = trim((string) config('document_versioning.public_url_prefix', 'competency'), '/');
if ($competencyUrlPrefix === '') {
    $competencyUrlPrefix = 'competency';
}

# Aadhaar/PAN are encrypted .bin files. Do not use a URL that ends in .pdf —
// staging nginx treats those as static files and 404s before Laravel runs.
Route::get('/' . $competencyUrlPrefix . '/identity/{type}', [FormController::class, 'showEncryptedDocument'])
    ->where('type', 'aadhaar|pan')
    ->name('competency.identity');

if (config('document_versioning.serve_via_laravel', true)) {
    Route::get('/' . $competencyUrlPrefix . '/{filePath}', [FormSDocumentController::class, 'viewByPath'])
        ->where('filePath', '(FORM_[A-Z]+|uploads/digitization)/.+')
        ->name('competency.file');
}

Route::prefix('competency/documents')->name('competency.documents.')->group(function () {
    Route::get('/download/{logId}', [FormSDocumentController::class, 'download'])->name('download');
});

# Backward-compatible alias (Form S)
Route::prefix('form-s/documents')->name('form-s.documents.')->group(function () {
    Route::get('/download/{logId}', [FormSDocumentController::class, 'download'])->name('download');
});

# Form S board-meeting verify lives in the auth group above (no public duplicate).

# Without Temp Module (Sample / Test)
Route::prefix('without-tmp')->name('without-tmp.')->group(function () {
    Route::get('/', [WithoutTmpController::class, 'index'])->name('index');
    Route::post('/applications', [WithoutTmpController::class, 'createApplication'])->name('applications.store');
    Route::post('/set-application', [WithoutTmpController::class, 'setApplication'])->name('set-application');
    Route::post('/store', [WithoutTmpController::class, 'storeApplication'])->name('store');
    Route::delete('/education/{id}', [WithoutTmpController::class, 'deleteEducation'])->name('educations.delete');
    Route::delete('/experience/{id}', [WithoutTmpController::class, 'deleteExperience'])->name('experiences.delete');
    Route::get('/alteration', [WithoutTmpController::class, 'alteration'])->name('alteration');
    Route::get('/alteration/{targetKey}', [WithoutTmpController::class, 'alterationForm'])->name('alteration.form');
    Route::post('/alteration/{targetKey}', [WithoutTmpController::class, 'storeAlteration'])->name('alteration.store');
    Route::get('/review', [WithoutTmpController::class, 'review'])->name('review');
    Route::get('/review/{id}', [WithoutTmpController::class, 'reviewShow'])->name('review.show');
    Route::post('/review/{id}/approve', [WithoutTmpController::class, 'approveAlteration'])->name('review.approve');
    Route::post('/review/{id}/reject', [WithoutTmpController::class, 'rejectAlteration'])->name('review.reject');
    Route::get('/download', [WithoutTmpController::class, 'downloadFile'])->name('download');
    Route::get('/storage', [WithoutTmpController::class, 'storageExplorer'])->name('storage');
    Route::get('/table-data', [WithoutTmpController::class, 'tableData'])->name('table-data');
});


# PayUPaymentController Routes
Route::post('/payu/initiate', [PayUPaymentController::class, 'initiate'])->middleware('auth') // use your app's auth middleware if different
    ->name('payu.initiate');
Route::get('/payu/status', [PayUPaymentController::class, 'status'])->middleware('auth')
    ->name('payu.status');
Route::post('/payu/check-status', [PayUPaymentController::class, 'checkStatus'])->middleware('auth')
    ->name('payu.check_status');
Route::post('/payu/success', [PayUPaymentController::class, 'success'])->name('payu.success');
Route::post('/payu/failure', [PayUPaymentController::class, 'failure'])->name('payu.failure');

Route::post('/payu/contractor/initiate', [FormAPayUController::class, 'initiate'])->middleware('auth')
    ->name('payu.contractor.initiate');
Route::post('/payu/contractor/success', [FormAPayUController::class, 'success'])->name('payu.contractor.success');
Route::post('/payu/contractor/failure', [FormAPayUController::class, 'failure'])->name('payu.contractor.failure');



Route::get('/payu/hash-generate', function () {
    $hashString =
        config('payu.key') . '|' .
        'verify_payment' . '|' .
        'TNYZGHJWREIR6Q5RB2WB' . '|' .
        config('payu.salt');
    $hash = strtolower(hash('sha512', $hashString));
    return response()->json(['hash' => $hash]);
})->name('payu.hash.generate');

Route::match(['get', 'post'], '/payu/hash-generate', function (Request $request) {
    $var1 = trim((string) $request->input('var1', ''));
    $hash = null;

    if ($request->isMethod('post') && $var1 !== '') {
        $hashString =
            config('payu.key') . '|' .
            'verify_payment' . '|' .
            $var1 . '|' .
            config('payu.salt');
        $hash = strtolower(hash('sha512', $hashString));
    }

    return view('user_login.payments.hash-generate', compact('var1', 'hash'));
})->name('payu.hash.generate');


Route::get('/payu/verify-payment', function () {
    $url = config('payu.verify_url');

    $postData = array(
        'key' => config('payu.key'),
        'command' => 'verify_payment',
        'var1' => 'TNFWRVYDMSO8OKXIYYUF',
        'hash' => '8e4d006201e7541b7dfd3916afc15d3ea2133164d725ae71f8e7307d42bd3acb313523bcf2631aeab6d9ec725764c205e0a8601c5e2996869f8329f568959bbe'
    );

    $ch = curl_init();

    curl_setopt_array($ch, array(
        CURLOPT_URL => $url,
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => http_build_query($postData),
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/x-www-form-urlencoded'
        )
    ));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_error($ch)) {
        echo 'Error: ' . curl_error($ch) . "\n";
    } else {
        echo "Status Code: " . $httpCode . "\n";
        echo "Response: " . $response . "\n";
    }

    curl_close($ch);
})->name('payu.verify_payment');




Route::match(['get', 'post'], '/payu/hash/generate_init', function (Request $request) {
    $key = config('payu.key');
    $txnid = trim((string) $request->input('txnid', ''));
    $amount = trim((string) $request->input('amount', ''));
    $productinfo = trim((string) $request->input('productinfo', ''));
    $firstname = trim((string) $request->input('firstname', ''));
    $email = trim((string) $request->input('email', ''));
    $phone = trim((string) $request->input('phone', ''));
    $hash = null;

    if ($request->isMethod('post') && $txnid !== '' && $amount !== '' && $productinfo !== '' && $firstname !== '' && $email !== '') {
        $hash = app(\App\Services\PayUService::class)->generatePaymentHash([
            'key' => "JPM7Fg",
            'txnid' => $txnid,
            'amount' => $amount,
            'email' => $email,
            'phone' => $phone,
            'productinfo' => $productinfo,
            'firstname' => $firstname,
        ]);
    }

    return view('user_login.payments.hash-generate_init', compact(
        'txnid',
        'amount',
        'productinfo',
        'firstname',
        'email',
        'phone',
        'hash'
    ));
})->name('payu.hash.generate_init');
