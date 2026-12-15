async function showInstructPopup(licence_code,login_id) {

    try {

        let total_fees, lateFee, lateMonths, actual_fees;

        const appl_type = $('#appl_type').val();
        const applTypeUpper = String(appl_type || '').trim().toUpperCase();
        const noPaymentApplType = applTypeUpper === 'D' || applTypeUpper === 'A';
        const issued_licence = $('#license_number').val();

        let data = null;
        if (!noPaymentApplType) {
            data = await getPaymentsService(licence_code, issued_licence, appl_type);
        }

        if (noPaymentApplType) {
            actual_fees = 0;
            total_fees = 0;
            lateFee = 0;
            lateMonths = 0;
        } else if (data) {
            if (data.lateFees < 0) {
                actual_fees = data.basic_fees;
                total_fees = data.total_fees;
                lateMonths = data.late_months;
            } else {
                actual_fees = data.basic_fees;
                lateMonths = data.late_months;
                total_fees = data.total_fees;
                lateFee = data.lateFees;
            }
        }

            let formData = new FormData($('#competency_form_p')[0]);
            formData.set('form_action', noPaymentApplType ? 'submit' : 'draft');
            formData.delete('month_passing[]');
            $('#competency_form_p select[name="month_of_passing[]"]').each(function () {
                formData.append('month_passing[]', $(this).val() || '');
            });
            let applicationId = ($('#competency_form_p input[name="application_id"]').val()
                || $('#application_id').val()
                || '').trim();
            const isRenewal = applTypeUpper === 'R'
                || (typeof window.isRenewFormP !== 'undefined' && window.isRenewFormP);
            let formUrl;

            if (isRenewal) {
                formData.set('appl_type', 'R');
                const parentId = ($('#old_application').val() || applicationId || '').trim();
                const renewId = applicationId || parentId;
                formUrl = BASE_URL + "/form_p/draft_renewal_submit/" + encodeURIComponent(renewId);
            } else if (applicationId) {
                formUrl = BASE_URL + "/form_p/update";
            } else {
                formUrl = BASE_URL + "/form_p/store";
            }


            console.log(formUrl);
            
            
            try {

                // 🔹 Submit form
                let saveResponse = await $.ajax({
                    url: formUrl,
                    type: "POST",
                    data: formData,
                    dataType: "json",
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    error: function (xhr) {
                        console.error("Uncaught AJAX Error:", xhr);
                    }
                });

                if (saveResponse.status === "success") {

                    // Backend already sends form_type as "FRESH" or "RENEWAL" – use that,
                    // and fall back to appl_type-based inference if missing.
                    let form_type = noPaymentApplType
                        ? (applTypeUpper === 'D' ? 'Digitisation' : 'Alteration')
                        : (saveResponse.form_type || (appl_type === 'R' ? 'RENEWAL' : 'FRESH'));
                    const application_id = saveResponse.application_id;
                    const transactionDate = saveResponse.date_apps;
                    const applicantName = saveResponse.applicantName || 'N/A';
                    const type_apps = saveResponse.type_of_apps || 'N/A';
                    const form_name = saveResponse.form_name || 'N/A';
                    const amount = total_fees;
                    const licence_name = saveResponse.licence_name || 'N/A';

                
                    const payRow = (label, value, opts = {}) => {
                        const valueColor = opts.color || '#1e293b';
                        const weight = opts.weight || '600';
                        const border = opts.last ? '' : 'border-bottom:1px solid #e8eef5;';
                        return `<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding:9px 2px;${border}">
                            <span style="width:158px;flex:0 0 158px;color:#64748b;font-weight:600;line-height:1.4;text-align:left;">${label}</span>
                            <span style="flex:1;min-width:0;text-align:right;color:${valueColor};font-weight:${weight};line-height:1.4;word-break:break-word;">${value}</span>
                        </div>`;
                    };

                    let lateFeeRow = "";
                    if (lateFee > 0) {
                        lateFeeRow = payRow(`Late Fees (${lateMonths} Months)`, `Rs. ${lateFee}`);
                    }


                    const formTypeLabel = form_type === 'FRESH' || form_type === 'New Application'
                        ? 'New Application'
                        : (form_type === 'RENEWAL' || form_type === 'Renewal Application'
                            ? 'Renewal Application'
                            : form_type);

                    if (noPaymentApplType) {
                        if (applTypeUpper === 'D') {
                            try { sessionStorage.removeItem('cc_digitization_temp_id'); } catch (e) {}
                            $('#cc_digitization_temp_id').val('');
                        }
                        if (typeof window.showPaymentSuccessPopup === 'function') {
                            window.showPaymentSuccessPopup(
                                application_id,
                                '',
                                transactionDate,
                                applicantName,
                                0,
                                formTypeLabel,
                                licence_name,
                                true,
                                { feeExempt: true }
                            );
                        } else {
                            Swal.fire({
                                icon: 'success',
                                title: 'Application Submitted',
                                text: 'Your application has been submitted.',
                                confirmButtonText: 'OK'
                            }).then(function () {
                                window.location.href = '/dashboard';
                            });
                        }
                        return;
                    }

                    // 🔹 Show payment popup then open PayU (same as Form S/W/WH)
                    Swal.fire({
                        title: "<span style='color:#0d6efd;'>₹ Payment Details</span>",
                        html: `
                            <div style="text-align:left;font-size:14px;padding:4px 2px 0;">
                                ${payRow('Application ID', application_id)}
                                ${payRow('Applicant Name', applicantName)}
                                ${payRow('Type of Application', licence_name)}
                                ${payRow('Type of Form', formTypeLabel)}
                                ${payRow('Date', transactionDate)}
                                ${payRow('Application Fees', 'Rs. ' + (actual_fees != null && actual_fees !== '' ? actual_fees : amount), { color: '#0d6efd', weight: '700' })}
                                ${lateFeeRow}
                                ${payRow('Total', 'Rs. ' + amount, { weight: '700', last: true })}
                            </div>
                        `,
                        width: '560px',
                        showCancelButton: true,
                        confirmButtonText: '<span class="btn btn-primary px-4 pr-4 payment">Pay Now</span>',
                        cancelButtonText: '<span class="btn btn-danger px-4">Cancel</span>',
                        showCloseButton: false,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        showLoaderOnConfirm: true,
                        customClass: {
                            popup: 'swal2-border-radius',
                            actions: 'd-flex justify-content-around mt-3',
                        },
                        buttonsStyling: false,
                        footer: '<div><span style="font-size: 13px;">Note: </span><span style="font-size: 13px;color: red;">The total amount is exclusive of payment gateway service charges.</span>',
                        preConfirm: async () => {
                            try {
                                const cfg = window.COMPETENCY_FORM_CONFIG || {};
                                const payuWin = window.open('', 'tnelb_payu_gateway');
                                if (!payuWin) {
                                    throw new Error('Please allow pop-ups for this site to open the payment window.');
                                }

                                const form = document.createElement('form');
                                form.method = 'POST';
                                form.action = cfg.payuInitiateUrl;
                                form.target = 'tnelb_payu_gateway';

                                const fields = {
                                    _token: cfg.csrfToken || $('meta[name="csrf-token"]').attr('content'),
                                    application_id: application_id,
                                    amount: amount ?? total_fees ?? 0,
                                    actual_fees: actual_fees ?? 0,
                                    lateFee: lateFee ?? 0,
                                    lateMonths: lateMonths ?? 0,
                                };

                                Object.keys(fields).forEach((name) => {
                                    const input = document.createElement('input');
                                    input.type = 'hidden';
                                    input.name = name;
                                    input.value = fields[name];
                                    form.appendChild(input);
                                });

                                document.body.appendChild(form);
                                form.submit();
                                form.remove();

                                if (typeof window.watchPayUPaymentProgress === 'function') {
                                    window.watchPayUPaymentProgress({
                                        applicationId: application_id,
                                        applicantName: applicantName,
                                        amount: amount ?? total_fees ?? 0,
                                        formType: formTypeLabel,
                                        licenceName: licence_name,
                                        transactionDate: transactionDate,
                                        payuWin: payuWin,
                                        isFormP: true,
                                    });
                                }
                                return false;
                            } catch (err) {
                                Swal.showValidationMessage(
                                    err.message || 'Payment failed. You can click Pay Now to try again.'
                                );
                                return false;
                            }
                        }

                    }).then((result) => {
                        if (result.dismiss === Swal.DismissReason.cancel) {
                            Swal.fire({
                                title: "Payment Failed!",
                                text: "Application Saved as Draft",
                                icon: "error",
                                timer: 3000, // Auto close in 3 seconds
                                timerProgressBar: true
                            }).then(() => {
                                window.location.href = BASE_URL + "/dashboard";
                            }); // your redirect URL
                        }
                    });
                } else {
                    Swal.fire("Form Submission Failed", "Application not submitted", "error");
                }
            } catch (xhr) {

                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;

                    // Remove any old error labels
                    $('.server-error').remove();
                    $('.is-invalid').removeClass('is-invalid');

                    $.each(errors, function (field, messages) {

                        let input;

                        // Handle array fields (field.0, field.1 etc.)
                        if (field.includes('.')) {
                            const baseField = field.split('.')[0];
                            input = $('[name="' + baseField + '[]"]');
                        } else {
                            input = $('[name="' + field + '"]');
                        }

                        if (input.length) {
                            input.addClass('is-invalid');

                            // Prevent duplicate messages
                            if (!input.next('.server-error').length) {
                                input.after(
                                    '<span class="text-danger server-error d-block mt-1">' +
                                    messages[0] +
                                    '</span>'
                                );
                            }
                        }
                    });

                    Swal.fire({
                        icon: "warning",
                        title: "Validation Error",
                        text: "Please correct the highlighted fields."
                    });
                    return;
                }
            }
    } catch (err) {
        // Reached when the fee lookup (getPaymentsService) fails or anything before the save throws.
        console.error("Error fetching form cost or saving form:", err);

        // getPaymentsService already shows its own (more specific) error dialog.
        if (typeof Swal !== "undefined" && Swal.isVisible && Swal.isVisible()) {
            return;
        }

        Swal.fire({
            icon: "error",
            title: "Request Failed",
            text: window.getAjaxErrorMessage
                ? window.getAjaxErrorMessage(err, "Unable to fetch the application fee. Please try again.")
                : "Unable to fetch the application fee. Please try again."
        });
    }
}

/**
 * Date of Birth rules shared with Form S: a valid date, not in the future, year of birth not before 1935,
 * age between 18 and 100. Also refreshes #age. Returns { $field, message } for the first problem, or null.
 */
function validateFormPDob() {
    var $dob = $('#d_o_b');
    if (!$dob.length) return null;

    var str = String($dob.val() || '').trim();
    if (str === '') {
        return { $field: $dob, message: 'Date of Birth is required.' };
    }

    var dob = null;
    var m = str.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/);
    var iso = str.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (m) {
        dob = new Date(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10));
        if (dob.getDate() !== parseInt(m[1], 10) || dob.getMonth() !== parseInt(m[2], 10) - 1) dob = null;
    } else if (iso) {
        dob = new Date(parseInt(iso[1], 10), parseInt(iso[2], 10) - 1, parseInt(iso[3], 10));
    }
    if (!dob || isNaN(dob.getTime())) {
        return { $field: $dob, message: 'Please select a valid Date of Birth.' };
    }

    var today = new Date();
    today.setHours(0, 0, 0, 0);
    var age = today.getFullYear() - dob.getFullYear();
    var monthDiff = today.getMonth() - dob.getMonth();
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) age--;
    $('#age').val(age);

    if (dob > today) return { $field: $dob, message: 'Date of Birth cannot be in the future.' };
    if (dob.getFullYear() < 1935) return { $field: $dob, message: 'Year of birth cannot be earlier than 1935.' };
    if (age < 18) return { $field: $('#age'), message: 'Minimum age should be 18 years and above.' };
    if (age > 100) return { $field: $('#age'), message: 'Age must be between 18 and 100.' };
    return null;
}

function formPDateFieldRaw($input) {
    var el = $input && $input.length ? $input.get(0) : null;
    var stored = el ? String(el.getAttribute('data-raw') || '').trim() : '';
    if (/^\d{4}-\d{2}-\d{2}$/.test(stored)) {
        return stored;
    }
    return ($input && $input.length ? ($input.val() || '') : '').trim();
}

function parseFormPInstituteIsoDate(value) {
    var raw = (value || '').trim();
    var iso = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    var dmy = raw.match(/^(\d{2})-(\d{2})-(\d{4})$/);
    var ymd = iso ? raw : (dmy ? (dmy[3] + '-' + dmy[2] + '-' + dmy[1]) : '');
    if (!ymd) {
        return null;
    }
    var parsed = new Date(ymd + 'T12:00:00');
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function formPCalendarYmd(fromDate, toDate) {
    if (!fromDate || !toDate || toDate < fromDate) {
        return null;
    }
    var end = new Date(toDate.getFullYear(), toDate.getMonth(), toDate.getDate() + 1, 12, 0, 0);
    var years = end.getFullYear() - fromDate.getFullYear();
    var months = end.getMonth() - fromDate.getMonth();
    var days = end.getDate() - fromDate.getDate();
    if (days < 0) {
        months -= 1;
        days += new Date(end.getFullYear(), end.getMonth(), 0).getDate();
    }
    if (months < 0) {
        years -= 1;
        months += 12;
    }
    if (days < 0) {
        months -= 1;
        if (months < 0) {
            years -= 1;
            months += 12;
        }
        days += new Date(end.getFullYear(), end.getMonth(), 0).getDate();
    }
    if (years < 0) {
        return null;
    }
    return { y: years, m: months, d: days };
}

function applyFormPRowYmd($row, fromDate, toDate) {
    var diff = formPCalendarYmd(fromDate, toDate);
    $row.find('.fp-years').val(diff ? String(diff.y) : '');
    $row.find('.fp-months').val(diff ? String(diff.m) : '');
    $row.find('.fp-days').val(diff ? String(diff.d) : '');
    return diff;
}

function formPYmdBoxHtml() {
    return '<div class="fp-ymd" aria-label="Years, months and days">'
        + '<div><span>Y</span><input type="text" class="form-control fp-years" readonly tabindex="-1" placeholder="0" aria-label="Years"></div>'
        + '<div><span>M</span><input type="text" class="form-control fp-months" readonly tabindex="-1" placeholder="0" aria-label="Months"></div>'
        + '<div><span>D</span><input type="text" class="form-control fp-days" readonly tabindex="-1" placeholder="0" aria-label="Days"></div>'
        + '</div>';
}

function calculateFormPInstituteDuration(fromDate, toDate) {
    var diff = formPCalendarYmd(
        parseFormPInstituteIsoDate(fromDate),
        parseFormPInstituteIsoDate(toDate)
    );
    return diff ? (diff.y + '.' + diff.m + '.' + diff.d) : '';
}

function refreshFormPInstituteDurations() {
    $('#competency_form_p #institute-container .institute-fields').each(function () {
        var $row = $(this);
        var fromDate = parseFormPInstituteIsoDate(($row.find('input[name="from_date[]"]').val() || '').trim());
        var toDate = parseFormPInstituteIsoDate(($row.find('input[name="to_date[]"]').val() || '').trim());
        var diff = applyFormPRowYmd($row, fromDate, toDate);
        $row.find('input[name="duration[]"]').val(diff ? (diff.y + '.' + diff.m + '.' + diff.d) : '');
    });
}

/**
 * Insert an .error-message span after $field. When the field sits in a flex row
 * (e.g. month/year-of-passing selects), wrap the row so the message drops onto
 * its own full-width line beneath the controls instead of squeezing beside them.
 */
function insertFormPFieldError($field, message) {
    var $span = $('<span class="error-message text-danger d-block mt-1"></span>').text(message);
    var $parent = $field.parent();
    if ($parent.length && $parent.css('display') === 'flex') {
        $parent.css('flex-wrap', 'wrap');
        $span.css({ flex: '0 0 100%', width: '100%' });
    }
    $field.after($span);
}

/**
 * Chronology between Date of Birth, year of passing, training and power-station experience.
 * Mirrors App\Services\Competency\FormPChronology (the server re-checks on every save):
 *  - year of passing at least 18 years after the year of birth, and not in the future;
 *  - training / power-station From dates not earlier than the latest month of passing;
 *  - experience cannot start before age 18; no From/To date in the future.
 * @returns {{isValid: boolean, firstErrorField: (jQuery|null)}}
 */
function validateFormPChronology() {
    var isValid = true;
    var firstErrorField = null;

    function fail($field, message) {
        if (!$field || !$field.length) return;
        insertFormPFieldError($field, message);
        if (!firstErrorField) firstErrorField = $field;
        isValid = false;
    }
    function dayStart(d) {
        return d ? new Date(d.getFullYear(), d.getMonth(), d.getDate()) : null;
    }
    function parseDob(str) {
        str = String(str || '').trim();
        var m = str.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/);
        if (m) return new Date(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10));
        var iso = str.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        return iso ? new Date(parseInt(iso[1], 10), parseInt(iso[2], 10) - 1, parseInt(iso[3], 10)) : null;
    }

    var dob = parseDob($('#d_o_b').val());
    if (dob && isNaN(dob.getTime())) dob = null;
    var today = dayStart(new Date());
    var latest = null; // first day of the latest month of passing

    $('#education-container .education-fields').each(function () {
        var $row = $(this);
        var $year = $row.find('select[name="year_of_passing[]"]');
        var year = parseInt($year.val(), 10) || 0;
        var month = parseInt($row.find('select[name="month_of_passing[]"]').val(), 10) || 0;
        if (year <= 0) return;

        if (dob && year < dob.getFullYear() + 18) {
            fail($year, 'Year of passing must be at least 18 years after the year of birth.');
        } else if (year > today.getFullYear() || (year === today.getFullYear() && month > today.getMonth() + 1)) {
            fail($year, 'Year of passing cannot be in the future.');
        }

        var monthStart = new Date(year, (month >= 1 && month <= 12 ? month : 1) - 1, 1);
        if (!latest || monthStart > latest) latest = monthStart;
    });

    var earliestExperience = dob ? new Date(dob.getFullYear() + 18, dob.getMonth(), dob.getDate()) : null;

    function checkPeriod($from, $to, label, earliestStart) {
        var from = dayStart(parseFormPInstituteIsoDate(formPDateFieldRaw($from)));
        var to = dayStart(parseFormPInstituteIsoDate(formPDateFieldRaw($to)));
        if (from) {
            if (from > today) {
                fail($from, label + ' From date cannot be in the future.');
            } else if (earliestStart && from < earliestStart) {
                fail($from, label + ' cannot start before age 18 (Date of Birth: ' + $('#d_o_b').val() + ').');
            } else if (latest && from < latest) {
                var mm = String(latest.getMonth() + 1).padStart(2, '0');
                fail($from, label + ' From date cannot be earlier than the latest year of passing (' + mm + '/' + latest.getFullYear() + ').');
            }
        }
        if (to && to > today) {
            fail($to, label + ' To date cannot be in the future.');
        }
    }

    $('#institute-container .institute-fields').each(function () {
        var $row = $(this);
        checkPeriod($row.find('input[name="from_date[]"]'), $row.find('input[name="to_date[]"]'), 'Training', null);
    });
    $('#work-container .work-fields').each(function () {
        var $row = $(this);
        checkPeriod($row.find('.work-date-from'), $row.find('.work-date-to'), 'Experience', earliestExperience);
    });

    return { isValid: isValid, firstErrorField: firstErrorField };
}

function showFormPInstituteFieldError($field, message, firstErrorField) {
    $field.after('<span class="error-message text-danger d-block mt-1">' + message + '</span>');
    return firstErrorField || $field;
}

/**
 * @param {boolean} required  true = payment/submit (full row); false = draft (dates optional unless one is filled)
 */
function validateFormPInstituteDateRows(required) {
    var isValid = true;
    var firstErrorField = null;
    var $rows = $('#institute-container .institute-fields');

    if (required && $rows.length === 0) {
        $('#institute-table').after('<span class="error-message text-danger d-block mt-1">At least one institute entry is required.</span>');
        return { isValid: false, firstErrorField: $('#institute-table') };
    }

    var completeRows = 0;
    $rows.each(function () {
        var $row = $(this);
        var $name = $row.find('textarea[name="institute_name_address[]"]');
        var $from = $row.find('input[name="from_date[]"]');
        var $to = $row.find('input[name="to_date[]"]');
        var $duration = $row.find('input[name="duration[]"]');
        var nameVal = ($name.val() || '').trim();
        var fromVal = ($from.val() || '').trim();
        var toVal = ($to.val() || '').trim();
        var rowStarted = nameVal !== '' || fromVal !== '' || toVal !== '';

        if (!rowStarted) {
            return;
        }

        if (required && nameVal === '') {
            firstErrorField = showFormPInstituteFieldError($name, 'Institute name and address is required.', firstErrorField);
            isValid = false;
        }

        var mustCheckDates = required || fromVal !== '' || toVal !== '';
        if (!mustCheckDates) {
            return;
        }

        if (fromVal === '') {
            firstErrorField = showFormPInstituteFieldError($from, 'From date is required.', firstErrorField);
            isValid = false;
        }
        if (toVal === '') {
            firstErrorField = showFormPInstituteFieldError($to, 'To date is required.', firstErrorField);
            isValid = false;
        }

        var fromDate = fromVal ? parseFormPInstituteIsoDate(fromVal) : null;
        var toDate = toVal ? parseFormPInstituteIsoDate(toVal) : null;
        if (fromVal !== '' && !fromDate) {
            firstErrorField = showFormPInstituteFieldError($from, 'From date is required.', firstErrorField);
            isValid = false;
        }
        if (toVal !== '' && !toDate) {
            firstErrorField = showFormPInstituteFieldError($to, 'To date is required.', firstErrorField);
            isValid = false;
        }
        if (fromDate && toDate && toDate < fromDate) {
            firstErrorField = showFormPInstituteFieldError($to, 'To date must be greater than or equal to From date.', firstErrorField);
            isValid = false;
            applyFormPRowYmd($row, null, null);
            $duration.val('');
            return;
        }
        if (fromDate && toDate) {
            var instituteDiff = applyFormPRowYmd($row, fromDate, toDate);
            var duration = instituteDiff ? (instituteDiff.y + '.' + instituteDiff.m + '.' + instituteDiff.d) : '';
            $duration.val(duration);
            var years = instituteDiff ? instituteDiff.y : NaN;
            var $durationTarget = $row.find('.fp-ymd').length ? $row.find('.fp-ymd') : $duration;
            if (required && (Number.isNaN(years) || years < 0 || years > 50)) {
                firstErrorField = showFormPInstituteFieldError($durationTarget, 'Duration must be between 0 and 50 years.', firstErrorField);
                isValid = false;
            } else {
                completeRows += 1;
            }
        }
    });

    if (required && completeRows === 0 && isValid) {
        $('#institute-table').after('<span class="error-message text-danger d-block mt-1">Please add at least one institute entry with From Date and To Date.</span>');
        firstErrorField = firstErrorField || $('#institute-table');
        isValid = false;
    }

    return { isValid: isValid, firstErrorField: firstErrorField };
}

function validateFormPWorkDateRows(required) {
    var isValid = true;
    var firstErrorField = null;

    $('#work-container .work-fields').each(function () {
        var $row = $(this);
        var $from = $row.find('input[name="work_date_from[]"], .work-date-from').first();
        var $to = $row.find('input[name="work_date_to[]"], .work-date-to').first();
        var wl = ($row.find('input[name="work_level[]"]').val() || '').trim();
        var des = ($row.find('input[name="designation[]"]').val() || '').trim();
        var ex = ($row.find('input[name="experience[]"]').val() || '').trim();
        var fromVal = formPDateFieldRaw($from);
        var toVal = formPDateFieldRaw($to);
        var rowStarted = wl !== '' || des !== '' || ex !== '' || fromVal !== '' || toVal !== '';
        if (!rowStarted) {
            return;
        }

        var mustCheckDates = required || fromVal !== '' || toVal !== '';
        if (!mustCheckDates) {
            return;
        }

        if (fromVal === '') {
            firstErrorField = showFormPInstituteFieldError($from, 'From date is required.', firstErrorField);
            isValid = false;
        }
        if (toVal === '') {
            firstErrorField = showFormPInstituteFieldError($to, 'To date is required.', firstErrorField);
            isValid = false;
        }

        var fromDate = fromVal ? parseFormPInstituteIsoDate(fromVal) : null;
        var toDate = toVal ? parseFormPInstituteIsoDate(toVal) : null;
        if (fromVal !== '' && !fromDate) {
            firstErrorField = showFormPInstituteFieldError($from, 'From date is required.', firstErrorField);
            isValid = false;
        }
        if (toVal !== '' && !toDate) {
            firstErrorField = showFormPInstituteFieldError($to, 'To date is required.', firstErrorField);
            isValid = false;
        }
        if (fromDate && toDate && toDate < fromDate) {
            firstErrorField = showFormPInstituteFieldError($to, 'To date must be greater than or equal to From date.', firstErrorField);
            isValid = false;
        }
        if (fromDate && toDate && toDate >= fromDate && formPWorkRowOverlaps($row)) {
            firstErrorField = showFormPInstituteFieldError($to, 'Experience periods must not overlap. Each From date must be after the other row\'s To date.', firstErrorField);
            isValid = false;
        }
    });

    if (isValid) {
        refreshFormPWorkYears();
    }

    return { isValid: isValid, firstErrorField: firstErrorField };
}

function formPWorkRowOverlaps($row) {
    var fromDate = parseFormPInstituteIsoDate(formPDateFieldRaw($row.find('.work-date-from').first()));
    var toDate = parseFormPInstituteIsoDate(formPDateFieldRaw($row.find('.work-date-to').first()));
    if (!fromDate || !toDate || toDate < fromDate) {
        return false;
    }
    var overlaps = false;
    $('#competency_form_p #work-container .work-fields').each(function () {
        if (this === $row.get(0)) {
            return;
        }
        var otherFrom = parseFormPInstituteIsoDate(formPDateFieldRaw($(this).find('.work-date-from').first()));
        var otherTo = parseFormPInstituteIsoDate(formPDateFieldRaw($(this).find('.work-date-to').first()));
        if (!otherFrom || !otherTo || otherTo < otherFrom) {
            return;
        }
        if (fromDate <= otherTo && otherFrom <= toDate) {
            overlaps = true;
        }
    });
    return overlaps;
}

function refreshFormPWorkYears() {
    var $rows = $('#competency_form_p #work-container .work-fields');
    $rows.find('.work-date-overlap').remove();
    $rows.each(function () {
        var $row = $(this);
        var fromDate = parseFormPInstituteIsoDate(formPDateFieldRaw($row.find('.work-date-from').first()));
        var toDate = parseFormPInstituteIsoDate(formPDateFieldRaw($row.find('.work-date-to').first()));
        var year = '';
        var overlaps = false;
        if (fromDate && toDate && toDate >= fromDate) {
            var workDiff = applyFormPRowYmd($row, fromDate, toDate);
            year = workDiff ? String(workDiff.y) : '';
            overlaps = formPWorkRowOverlaps($row);
        }
        if (!year) {
            applyFormPRowYmd($row, null, null);
        }
        $row.find('.work-experience-total-hidden, .experience-sync').val(year);
        if (overlaps) {
            $row.find('.work-date-to').first().after('<span class="error-message text-danger d-block mt-1 work-date-overlap">Experience periods must not overlap. Each From date must be after the other row\'s To date.</span>');
        }
    });
}
window.refreshFormPWorkYears = refreshFormPWorkYears;

/* ── Power Station: "Till date" + Appointment / Relieving letters ─────────────
   Shared by New, Renewal, Digitisation and Edit/Returned pages. Row markup for server-rendered
   rows lives in user_login/partials/form-p-work-row.blade.php; keep formPWorkRowHtml() in step. */
function formPTodayIso() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

function formPWorkHasSerialColumn() {
    return $('#work-table thead th').first().text().trim().toLowerCase() === 's.no';
}

function formPWorkRowHtml() {
    var accept = 'accept=".pdf,application/pdf"';
    return '<tr class="work-fields text-center">'
        + (formPWorkHasSerialColumn() ? '<td class="work-serial"></td>' : '')
        + '<td><input autocomplete="off" class="form-control" name="work_level[]" type="text" maxlength="80"></td>'
        + '<td><input type="date" class="form-control work-date-from" name="work_date_from[]"></td>'
        + '<td><input type="date" class="form-control work-date-to" name="work_date_to[]">'
        + '<label class="fp-till-toggle"><input type="checkbox" class="work-date-till"> <span>Till date (currently working)</span></label>'
        + '<input type="hidden" class="work-date-till-hidden" name="work_to_till_date[]" value="0"></td>'
        + '<td>' + formPYmdBoxHtml()
        + '<input type="hidden" class="work-experience-total-hidden" name="work_experience_total[]">'
        + '<input type="hidden" name="experience[]" class="experience-sync"></td>'
        + '<td><input autocomplete="off" class="form-control" name="designation[]" type="text" maxlength="80"></td>'
        + '<td><input class="form-control work-doc-file" name="work_document[0]" type="file" ' + accept + '></td>'
        + '<td><input class="form-control work-relieve-file" name="work_relieving_letter[0]" type="file" ' + accept + '>'
        + '<small class="file-limit work-relieve-note"></small></td>'
        + '<td class="text-center p-1"><div class="form-s-actions-stack">'
        + '<button type="button" class="btn-tbl-remove remove-work py-1 px-2" title="Remove row"><i class="fa fa-trash-o"></i></button></div>'
        + '<input type="hidden" name="work_id[]">'
        + '<input type="hidden" name="existing_work_document[]">'
        + '<input type="hidden" name="existing_work_relieving_document[]">'
        + '<input type="hidden" name="removed_document_work[]" value="0" class="removed-document-work">'
        + '<input type="hidden" name="removed_document_work_relieving[]" value="0" class="removed-document-work-relieving"></td>'
        + '</tr>';
}
window.formPWorkRowHtml = formPWorkRowHtml;

// Keep serial numbers and indexed file names (work_document[i], work_relieving_letter[i]) in row order,
// so a row that shows an existing document (no file input) never shifts another row's upload.
function formPReindexWorkRows() {
    $('#work-container .work-fields').each(function (i) {
        var $row = $(this);
        $row.find('.work-serial').text(i + 1);
        $row.find('.work-doc-file').attr('name', 'work_document[' + i + ']');
        $row.find('.work-relieve-file').attr('name', 'work_relieving_letter[' + i + ']');
    });
}
window.formPReindexWorkRows = formPReindexWorkRows;

function formPSyncWorkTill($row) {
    var $till = $row.find('.work-date-till').first();
    var on = $till.length && $till.prop('checked');
    var $to = $row.find('.work-date-to').first();
    var locked = $row.attr('data-old-row') === '1' || $row.attr('data-renew-locked') === '1';
    $row.find('.work-date-till-hidden').val(on ? '1' : '0');
    $to.prop('readonly', !!on || locked);
    $row.find('.work-relieve-note').text(locked ? '' : (on ? 'Optional: not required when Till date is selected.' : 'Required (PDF, max 200 KB).'));
}

/**
 * @param {boolean} required  true on submit: Appointment letter always, Relieving letter unless Till date.
 *                            false on draft: only validate files that were chosen.
 * @returns {{isValid: boolean, firstErrorField: (jQuery|null)}}
 */
function validateFormPWorkRowDocs(required) {
    var isValid = true;
    var firstErrorField = null;
    var minKB = required ? 5 : 1;

    $('#work-container .work-fields').each(function () {
        var $row = $(this);
        var locked = $row.attr('data-old-row') === '1' || $row.attr('data-renew-locked') === '1' || $row.hasClass('fs-alt-existing-work');
        var isTill = $row.find('.work-date-till').prop('checked');
        var hasExistingSupport = $row.find('.work-doc-existing').length > 0;
        var hasExistingRelieve = $row.find('.work-relieve-existing').length > 0;
        var $supportIn = $row.find('.work-doc-file').first();
        var $relieveIn = $row.find('.work-relieve-file').first();
        var hasNewFile = ($supportIn.length && $supportIn[0].files.length > 0) || ($relieveIn.length && $relieveIn[0].files.length > 0);
        var started = hasNewFile || hasExistingSupport || hasExistingRelieve
            || ($row.find('input[name="work_level[]"]').val() || '').trim() !== ''
            || ($row.find('input[name="designation[]"]').val() || '').trim() !== ''
            || formPDateFieldRaw($row.find('.work-date-from').first()) !== ''
            || (!isTill && formPDateFieldRaw($row.find('.work-date-to').first()) !== '');

        [
            { $in: $supportIn, hasExisting: hasExistingSupport, needed: true, label: 'Appointment / Experience letter' },
            { $in: $relieveIn, hasExisting: hasExistingRelieve, needed: !isTill, label: 'Relieving letter / Self-relieving letter' }
        ].forEach(function (doc) {
            if (!doc.$in.length) {
                return;
            }
            var fail = function (msg) {
                doc.$in.after($('<span class="error-message text-danger d-block mt-1"></span>').text(msg));
                if (!firstErrorField) firstErrorField = doc.$in;
                isValid = false;
            };
            var file = doc.$in[0].files && doc.$in[0].files[0];
            if (file) {
                if (file.type !== 'application/pdf') {
                    fail('Only PDF files are allowed for ' + doc.label + '.');
                } else if (file.size < minKB * 1024 || file.size > 200 * 1024) {
                    fail('File size permitted only ' + minKB + ' KB to 200 KB.');
                }
            } else if (required && started && doc.needed && !doc.hasExisting && !locked) {
                fail(doc.label + ' is required.');
            }
        });
    });

    return { isValid: isValid, firstErrorField: firstErrorField };
}
window.validateFormPWorkRowDocs = validateFormPWorkRowDocs;

function formPAddWorkRow() {
    var $rows = $('#work-container .work-fields');
    if ($rows.length >= 3) {
        $('#work-table').next('.work-error').remove();
        $('<div class="text-danger mt-2 work-error">You can add a maximum of 3 work experience entries.</div>').insertAfter('#work-table');
        setTimeout(function () { $('.work-error').fadeOut(); }, 7000);
        return;
    }
    var $row = $(formPWorkRowHtml());
    $('#work-container').append($row);
    formPReindexWorkRows();
    formPSyncWorkTill($row);
}
window.formPAddWorkRow = formPAddWorkRow;

$(document).ready(function () {
    if (!document.getElementById('fp-till-style')) {
        var tillStyle = document.createElement('style');
        tillStyle.id = 'fp-till-style';
        tillStyle.textContent = '#competency_form_p label.fp-till-toggle{display:flex!important;align-items:center;justify-content:flex-start;gap:6px;margin:6px 0 0!important;padding:0;font-size:12px!important;font-weight:600!important;line-height:1.3!important;color:#2c3e5e!important;cursor:pointer;text-align:left;white-space:nowrap;}'
            + '#competency_form_p label.fp-till-toggle input{width:15px;height:15px;margin:0;flex:0 0 auto;accent-color:#035ab3;}'
            + '#competency_form_p label.fp-till-toggle span{color:#2c3e5e!important;font-size:12px!important;font-weight:600!important;}'
            + '#competency_form_p #work-experience-certificate-note,#competency_form_p #work-experience-certificate-note .tamil-note{color:#198754!important;}'
            + '.work-relieve-note{display:block;}.work-relieve-note:empty{display:none;}'
            + '#competency_form_p tr.work-fields>td{vertical-align:top!important;padding:10px 8px!important;}'
            + '#competency_form_p tr.work-fields>td input.form-control{box-sizing:border-box!important;width:100%!important;height:40px!important;min-height:40px!important;padding:0 10px!important;font-family:inherit!important;font-size:14px!important;font-weight:400!important;line-height:38px!important;color:#212529!important;background:#fff!important;border:1px solid #ced4da!important;border-radius:6px!important;box-shadow:none!important;}'
            + '#competency_form_p tr.work-fields>td input.form-control[readonly]{background:#fff!important;}'
            + '#competency_form_p tr.work-fields>td input[type=file].form-control{padding:0 6px 0 0!important;line-height:38px!important;font-size:13px!important;overflow:hidden;}'
            + '#competency_form_p tr.work-fields>td input[type=file].form-control::file-selector-button{height:38px;margin:0 8px 0 0;padding:0 12px;border:0;border-right:1px solid #ced4da;border-radius:5px 0 0 5px;background:#eef3fb;color:#2c3e5e;font-size:13px;font-weight:600;cursor:pointer;}'
            + '#competency_form_p tr.work-fields .fp-ymd{height:40px!important;border-radius:6px!important;box-sizing:border-box;width:100%;}'
            + '#competency_form_p tr.work-fields .fp-ymd input.form-control{width:2.4ch!important;height:auto!important;min-height:0!important;padding:0!important;border:0!important;background:transparent!important;line-height:1.2!important;text-align:right;font-weight:700!important;}'
            + '#competency_form_p tr.work-fields .fp-ymd{display:inline-flex;align-items:center;justify-content:center;gap:10px;margin:0;padding:0 14px;height:38px;border-radius:6px;background:#eef3fb;border:1px dashed #b9c9e4;white-space:nowrap;}'
            + '#competency_form_p tr.work-fields .fp-ymd>div{flex:0 0 auto;min-width:0;display:inline-flex;flex-direction:row-reverse;align-items:baseline;gap:3px;}'
            + '#competency_form_p tr.work-fields .fp-ymd>div>span{display:inline;font-size:.72rem;font-weight:700;color:#5a7299;line-height:1;margin:0;}'
            + '#competency_form_p tr.work-fields .fp-ymd input.form-control{width:2.4ch;min-width:0;height:auto;min-height:0;padding:0;border:0;background:transparent;box-shadow:none;text-align:right;font-size:.95rem;font-weight:700;color:#2c3e5e;}'
            + '#competency_form_p tr.work-fields .fs-doc-existing{display:flex;align-items:center;justify-content:center;gap:8px;min-height:38px;}'
            + '#competency_form_p tr.work-fields>td:last-child{width:52px;}'
            + '#competency_form_p tr.work-fields.fp-old-row>td input.form-control,#competency_form_p tr.work-fields.fs-renew-existing-work>td input.form-control{background:#f4f6fb!important;color:#6b7a99!important;}'
            + '#competency_form_p th{vertical-align:middle!important;}';
        document.head.appendChild(tillStyle);
    }

    // Till date: To date becomes today (read-only); unticking clears it so the user can type one.
    $(document).on('change', '#competency_form_p .work-date-till', function () {
        var $row = $(this).closest('.work-fields');
        var $to = $row.find('.work-date-to').first();
        if ($row.attr('data-old-row') === '1' || $row.attr('data-renew-locked') === '1') {
            this.checked = !this.checked;
            return;
        }
        $to.next('.error-message').remove();
        if (this.checked) {
            $to.val(formPTodayIso());
        } else {
            $to.val('');
        }
        formPSyncWorkTill($row);
        $to.trigger('change');
    });

    // Replace an existing work document with an upload field; flag it removed so the server drops the old one.
    $(document).on('click', '#competency_form_p .remove-work-doc, #competency_form_p .remove-work-relieve', function () {
        var $btn = $(this);
        var $row = $btn.closest('.work-fields');
        if ($row.attr('data-old-row') === '1' || $row.attr('data-renew-locked') === '1') {
            return;
        }
        var isRelieve = $btn.hasClass('remove-work-relieve');
        var message = isRelieve ? 'Are you sure you want to remove this relieving letter?' : 'Are you sure you want to remove this experience letter?';
        var doRemove = function () {
            $row.find(isRelieve ? '.removed-document-work-relieving' : '.removed-document-work').val('1');
            $row.find(isRelieve ? 'input[name="existing_work_relieving_document[]"]' : 'input[name="existing_work_document[]"]').val('');
            $btn.closest('.fs-doc-existing').replaceWith(
                '<input class="form-control ' + (isRelieve ? 'work-relieve-file' : 'work-doc-file') + '" name="'
                + (isRelieve ? 'work_relieving_letter' : 'work_document') + '[0]" type="file" accept=".pdf,application/pdf">'
            );
            formPReindexWorkRows();
        };
        if (typeof confirmWithSwal === 'function') {
            confirmWithSwal(message, doRemove);
        } else if (window.confirm(message)) {
            doRemove();
        }
    });

    // Choosing a replacement file after Remove counts as a replacement, not a removal.
    $(document).on('change', '#competency_form_p .work-doc-file, #competency_form_p .work-relieve-file', function () {
        if (!(this.files && this.files.length)) {
            return;
        }
        var $row = $(this).closest('.work-fields');
        $row.find($(this).hasClass('work-relieve-file') ? '.removed-document-work-relieving' : '.removed-document-work').val('0');
    });

    // Rows are added/removed by several page scripts (some after an async confirm): reindex on any change.
    var workBody = document.getElementById('work-container');
    if (workBody && window.MutationObserver) {
        new MutationObserver(function () {
            formPReindexWorkRows();
            refreshFormPWorkYears();
        }).observe(workBody, { childList: true });
    }

    $('#work-container .work-fields').each(function () { formPSyncWorkTill($(this)); });
    formPReindexWorkRows();
});

// Proceed for Payment
$(document).ready(function () {
    $(document).on('change', '#competency_form_p input[name="from_date[]"], #competency_form_p input[name="to_date[]"]', function () {
        var $row = $(this).closest('.institute-fields');
        if (!$row.length) {
            return;
        }
        var $from = $row.find('input[name="from_date[]"]');
        var $to = $row.find('input[name="to_date[]"]');
        $from.next('.error-message').remove();
        $to.next('.error-message').remove();
        var fromVal = ($from.val() || '').trim();
        var toVal = ($to.val() || '').trim();
        var fromDate = parseFormPInstituteIsoDate(fromVal);
        var toDate = parseFormPInstituteIsoDate(toVal);
        var instituteDiff = applyFormPRowYmd($row, fromDate, toDate);
        $row.find('input[name="duration[]"]').val(instituteDiff ? (instituteDiff.y + '.' + instituteDiff.m + '.' + instituteDiff.d) : '');
        if (fromDate && toDate && toDate < fromDate) {
            showFormPInstituteFieldError($to, 'To date must be greater than or equal to From date.', null);
        }
    });

    $(document).on('click', '#competency_form_p .remove-work', function () {
        setTimeout(refreshFormPWorkYears, 0);
    });
    $(document).on('click', '#competency_form_p .remove-institute', function () {
        setTimeout(refreshFormPInstituteDurations, 0);
    });
    if (!document.getElementById('fp-ymd-style')) {
        var ymdStyle = document.createElement('style');
        ymdStyle.id = 'fp-ymd-style';
        ymdStyle.textContent = '.fp-ymd{display:flex;gap:4px;}.fp-ymd>div{flex:1;min-width:36px;text-align:center;}.fp-ymd span{display:block;font-size:.62rem;font-weight:700;color:#5a7299;line-height:1;margin-bottom:2px;}.fp-ymd input{text-align:center;padding:.2rem .15rem;font-size:.8rem;min-width:0;}';
        document.head.appendChild(ymdStyle);
    }
    refreshFormPInstituteDurations();
    refreshFormPWorkYears();

    $(document).on('change', '#competency_form_p .work-date-from, #competency_form_p .work-date-to', function () {
        var $row = $(this).closest('.work-fields');
        if (!$row.length) {
            return;
        }
        var $from = $row.find('.work-date-from').first();
        var $to = $row.find('.work-date-to').first();
        $from.next('.error-message').remove();
        $to.next('.error-message').remove();
        var fromDate = parseFormPInstituteIsoDate(formPDateFieldRaw($from));
        var toDate = parseFormPInstituteIsoDate(formPDateFieldRaw($to));
        if (fromDate && toDate && toDate < fromDate) {
            showFormPInstituteFieldError($to, 'To date must be greater than or equal to From date.', null);
        }
        refreshFormPWorkYears();
    });

    $(document).on('click', '#ProceedtoPayment', async function (e) {
        if (!$('#competency_form_p').length) return;
        e.preventDefault();

        $('.error-message').remove();
        let isValid = true;
        let firstErrorField = null;

        let dobError = validateFormPDob();
        if (dobError) {
            dobError.$field.after($('<span class="error-message text-danger d-block mt-1"></span>').text(dobError.message));
            if (!firstErrorField) firstErrorField = dobError.$field;
            isValid = false;
        }

        let nameRegex = /^[A-Za-z\s]+$/;
        let fathersNameEl = $('#Fathers_Name');
        if (fathersNameEl.length) {
            let fathersName = fathersNameEl.val().trim();
            if (fathersName === "") {
                fathersNameEl.after('<span class="error-message text-danger d-block mt-1">Father\'s Name is required.</span>');
                if (!firstErrorField) firstErrorField = fathersNameEl;
                isValid = false;
            } else if (!nameRegex.test(fathersName)) {
                fathersNameEl.after('<span class="error-message text-danger d-block mt-1">Only alphabets and spaces are allowed.</span>');
                if (!firstErrorField) firstErrorField = fathersNameEl;
                isValid = false;
            }
        }

        let applicantNameEl = $('#Applicant_Name');
        if (applicantNameEl.length) {
            let applicantName = applicantNameEl.val().trim();
            if (applicantName === "") {
                applicantNameEl.after('<span class="error-message text-danger d-block mt-1">Applicant\'s Name is required.</span>');
                if (!firstErrorField) firstErrorField = applicantNameEl;
                isValid = false;
            } else if (!nameRegex.test(applicantName)) {
                applicantNameEl.after('<span class="error-message text-danger d-block mt-1">Only alphabets and spaces are allowed.</span>');
                if (!firstErrorField) firstErrorField = applicantNameEl;
                isValid = false;
            }
        }

        if ($('#education-container .education-fields').length === 0) {
            $('#education-table').after('<span class="error-message text-danger d-block mt-1">At least one educational qualification is required.</span>');
            if (!firstErrorField) firstErrorField = $('#education-table');
            isValid = false;
        }

        $('#education-container .education-fields').each(function () {
            let eduLevel = $(this).find('select[name="educational_level[]"]');
            let instituteName = $(this).find('input[name="institute_name[]"]');
            let yearOfPassing = $(this).find('select[name="year_of_passing[]"]');
            let percentage = $(this).find('input[name="percentage[]"]');
            let educationUpload = $(this).find('input[name="education_document[]"]');

            if (eduLevel.length && (eduLevel.val() === null || eduLevel.val() === "")) {
                eduLevel.after('<span class="error-message text-danger d-block mt-1">Education level is required.</span>');
                if (!firstErrorField) firstErrorField = eduLevel;
                isValid = false;
            }

            if (instituteName.length && instituteName.val().trim() === "") {
                instituteName.after('<span class="error-message text-danger d-block mt-1">Institution name is required.</span>');
                if (!firstErrorField) firstErrorField = instituteName;
                isValid = false;
            }

            if (yearOfPassing.length && (yearOfPassing.val() === "0" || yearOfPassing.val() === "")) {
                insertFormPFieldError(yearOfPassing, 'Year of passing is required.');
                if (!firstErrorField) firstErrorField = yearOfPassing;
                isValid = false;
            }

            if (percentage.length && (percentage.val().trim() === "" || isNaN(percentage.val()) || percentage.val() < 0 || percentage.val() > 100)) {
                percentage.after('<span class="error-message text-danger d-block mt-1">Percentage / Grade is required</span>');
                if (!firstErrorField) firstErrorField = percentage;
                isValid = false;
            }

            if (educationUpload.length && educationUpload.val() === "") {
                educationUpload.after('<span class="error-message text-danger d-block mt-1">Education certificate upload is required.</span>');
                if (!firstErrorField) firstErrorField = educationUpload;
                isValid = false;
            } else if (educationUpload.length && educationUpload[0].files.length > 0) {
                const file = educationUpload[0].files[0]; // ✅ use raw DOM element
                if (file) {
                    const allowedType = 'application/pdf';
                    const minSize = 5 * 1024;   // 5 KB
                    const maxSize = 250 * 1024; // 250 KB

                    if (file.type !== allowedType) {
                        educationUpload.after('<span class="error-message text-danger d-block mt-1">Only PDF files are allowed for Education upload.</span>');
                        if (!firstErrorField) firstErrorField = educationUpload;
                        isValid = false;
                    } else if (file.size < minSize || file.size > maxSize) {
                        educationUpload.after('<span class="error-message text-danger d-block mt-1">File size permitted only 5 KB to 200 KB.</span>');
                        if (!firstErrorField) firstErrorField = educationUpload;
                        isValid = false;
                    }
                }
            }
        });

        // Power Station (work): a started row needs the Appointment / Experience letter, and the
        // Relieving / Self-relieving letter unless "Till date" is ticked. Type and size are always checked.
        var workDocCheck = validateFormPWorkRowDocs(true);
        if (!workDocCheck.isValid) {
            isValid = false;
            if (!firstErrorField) firstErrorField = workDocCheck.firstErrorField;
        }


        var instituteDateCheck = validateFormPInstituteDateRows(true);
        if (!instituteDateCheck.isValid) {
            isValid = false;
            if (!firstErrorField) {
                firstErrorField = instituteDateCheck.firstErrorField;
            }
        }
        var workDateCheck = validateFormPWorkDateRows(true);
        if (!workDateCheck.isValid) {
            isValid = false;
            if (!firstErrorField) {
                firstErrorField = workDateCheck.firstErrorField;
            }
        }
        var chronologyCheck = validateFormPChronology();
        if (!chronologyCheck.isValid) {
            isValid = false;
            if (!firstErrorField) {
                firstErrorField = chronologyCheck.firstErrorField;
            }
        }

        $('#institute-container .institute-fields').each(function () {
            let $row = $(this);
            let instituteDocument = $row.find('input[name="institute_document[]"], input[name^="institute_document["]').filter(':visible').first();
            let hasExistingDoc = $row.find('.fs-doc-existing').length > 0;

            if (!hasExistingDoc && instituteDocument.length && instituteDocument.val().trim() === "") {
                instituteDocument.after('<span class="error-message text-danger d-block mt-1">Institute upload is required.</span>');
                if (!firstErrorField) firstErrorField = instituteDocument;
                isValid = false;
            } else if (instituteDocument.length && instituteDocument[0].files.length > 0) {
                const file = instituteDocument[0].files[0];
                if (file) {
                    const allowedType = 'application/pdf';
                    const minSize = 5 * 1024;
                    const maxSize = 250 * 1024;

                    if (file.type !== allowedType) {
                        instituteDocument.after('<span class="error-message text-danger d-block mt-1">Only PDF files are allowed for Institute upload.</span>');
                        if (!firstErrorField) firstErrorField = instituteDocument;
                        isValid = false;
                    } else if (file.size < minSize || file.size > maxSize) {
                        instituteDocument.after('<span class="error-message text-danger d-block mt-1">File size permitted only 5 KB to 200 KB.</span>');
                        if (!firstErrorField) firstErrorField = instituteDocument;
                        isValid = false;
                    }
                }
            }
        });


        // Employer name is optional – no required validation

        console.log(isValid);

        

        let pancardInput = document.getElementById("pancard");
        let pancardError = document.getElementById("pancard-error");
        if (pancardInput && pancardError) {
            const pancardValue = pancardInput.value.replace(/\s+/g, '').toUpperCase();
            const panRegex = /^[A-Z]{5}[0-9]{4}[A-Z]$/;
            if (pancardValue === "") {
                pancardError.textContent = "";
            } else if (!panRegex.test(pancardValue)) {
                pancardError.textContent = "Enter a valid 10-character PAN (e.g. ABCDE1234F).";
                if (!firstErrorField) firstErrorField = $(pancardInput);
                isValid = false;
            } else {
                pancardError.textContent = "";
            }
        }

        let pancardDocInput = document.getElementById("pancard_doc");

        if (pancardDocInput && pancardDocInput.files.length > 0) {
            const file = pancardDocInput.files[0];
            if (file) {
                const allowedType = 'application/pdf';
                const maxSize = 250 * 1024;
                if (file.type !== allowedType) {
                    $('#pancard_doc').after('<span class="error-message text-danger d-block mt-1">Only PDF files are allowed for PAN document.</span>');
                    if (!firstErrorField) firstErrorField = $('#pancard_doc');
                    isValid = false;
                } else if (file.size > maxSize) {
                    $('#pancard_doc').after('<span class="error-message text-danger d-block mt-1">File size permitted only 5 KB to 250 KB.</span>');
                    if (!firstErrorField) firstErrorField = $('#pancard_doc');
                    isValid = false;
                }
            }
        }


        if (!$('#declarationCheckbox').is(':checked')) {
            $('#checkboxError').show();
            if (!firstErrorField) firstErrorField = $('#checkboxError');
            isValid = false;
        } else {
            $('#checkboxError').hide();
        }


        let photoInput = document.getElementById("upload_photo");

        if (photoInput && $(photoInput).is(':visible') && photoInput.files.length === 0) {
            $(photoInput).nextAll('.error-message').remove();
            $('#upload_photo').after('<span class="error-message text-danger d-block mt-1">Photo upload is required.</span>');
            if (!firstErrorField) firstErrorField = $('#upload_photo');
            isValid = false;
        } else if (photoInput && photoInput.files.length > 0) {
            const file = photoInput.files[0];
            if (file) {
                const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
                const maxSize = 50 * 1024;
                if (!allowedTypes.includes(file.type)) {
                    $('#upload_photo').after('<span class="error-message text-danger d-block mt-1">Only JPG, JPEG, or PNG images are allowed for photo upload.</span>');
                    if (!firstErrorField) firstErrorField = $('#upload_photo');
                    isValid = false;
                } else if (file.size > maxSize) {
                    $('#upload_photo').after('<span class="error-message text-danger d-block mt-1">File size permitted only 5 KB to 50 KB.</span>');
                    if (!firstErrorField) firstErrorField = $('#upload_photo');
                    isValid = false;
                }
            }
        }

        // Signature validation for Form P
        let signInput = document.getElementById("upload_sign");
        if (signInput && $(signInput).is(':visible')) {
            $(signInput).nextAll('.error-message').remove();
            const isRequiredSign = signInput.hasAttribute('required');

            // Base rule: required only when input has required attribute (new application)
            if (isRequiredSign && signInput.files.length === 0) {
                $('#upload_sign').after('<span class="error-message text-danger d-block mt-1">Signature upload is required.</span>');
                if (!firstErrorField) firstErrorField = $('#upload_sign');
                isValid = false;
            }

            // Additional rule for returned applications: if query reason says "Signature is missing"
            if (window.returnApplicationQueryReasons) {
                const reasons = window.returnApplicationQueryReasons || [];
                if (reasons.indexOf('Signature is missing') !== -1) {
                    const signWrapper = document.getElementById('sign-input-wrapper');
                    const hasSign = (signInput.files && signInput.files.length > 0) ||
                        (signWrapper && signWrapper.style.display === 'none');
                    if (!hasSign) {
                        $('#upload_sign').after('<span class="error-message text-danger d-block mt-1">Please upload Signature.</span>');
                        if (!firstErrorField) firstErrorField = $('#upload_sign');
                        isValid = false;
                    }
                }
            }

            if (signInput.files.length > 0) {
                const sfile = signInput.files[0];
                if (sfile) {
                    const sAllowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
                    const sMaxSize = 50 * 1024;
                    if (!sAllowedTypes.includes(sfile.type)) {
                        $('#upload_sign').after('<span class="error-message text-danger d-block mt-1">Only JPG, JPEG, or PNG images are allowed for signature upload.</span>');
                        if (!firstErrorField) firstErrorField = $('#upload_sign');
                        isValid = false;
                    } else if (sfile.size > sMaxSize) {
                        $('#upload_sign').after('<span class="error-message text-danger d-block mt-1">Signature file size permitted only 5 KB to 50 KB.</span>');
                        if (!firstErrorField) firstErrorField = $('#upload_sign');
                        isValid = false;
                    }
                }
            }
        }
        if (!isValid && firstErrorField) {
            $('html, body').animate({ scrollTop: firstErrorField.offset().top - 100 }, 500);
            return;
        }

        if (typeof window.saveCompetencyDraftSilently === 'function' && $('#competency_form_p').length) {
            const draftSaved = await window.saveCompetencyDraftSilently();
            if (!draftSaved || draftSaved.status !== "success") {
                return;
            }
        }

        let license_name = $("#license_name").val();
        let login_id = $("#login_id_store").val();

        if (typeof window.showCompetencyPreviewModal === 'function') {
            const previewConfirmed = await window.showCompetencyPreviewModal();
            if (!previewConfirmed) return;
        }

        showInstructPopup(license_name,login_id);
    });



    $("#pancard").on("keyup", function () {
        let value = $(this).val().toUpperCase();

        if (value.length > 10) {
            value = value.slice(0, 10);
        }

        $(this).val(value);

        if (value === "") {
            $("#pancard-error").text("");
        } else if (/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/.test(value)) {
            $("#pancard-error").text("");
        } else {
            $("#pancard-error").text("Enter valid 10-character PAN (e.g., ABCDE1234F).");
        }
    });

    $(document).ready(function () {
        const panInput = document.getElementById("pancard_doc")

        if (panInput) {
            panInput.addEventListener("change", function () {
                const panError = panInput.parentElement.querySelector(".error-message");

                if (this.files.length !== 0 && panError) {
                    panError.remove();
                }
            });
        }
    });

    $(document).on('keyup change', '#education-container .education-fields input, #education-container .education-fields select',
        function () {
            const $field = $(this);
            if ($field.val().trim() !== '') {
                $field.nextAll('.error-message').first().remove();
                $field.closest('.work-fields').find('.error-message').filter(function () {
                    return $(this).text().includes(
                        "Please fill in at least one field");
                }).remove();
            }
        });


    $(document).on('keyup change', '#work-container .work-fields input, #work-container .work-fields select',
        function () {
            const $field = $(this);
            if ($field.val().trim() !== '') {
                $field.nextAll('.error-message').filter(function () {
                    return !$(this).hasClass('work-date-overlap');
                }).first().remove();
                $field.closest('.work-fields').find('.error-message').filter(function () {
                    return $(this).text().includes("Please fill in at least one field");
                }).remove();
            }
        });


    $(document).on('keyup change', '#institute-container .institute-fields input, #institute-container .institute-fields select, #institute-container .institute-fields textarea',
        function () {
            const $field = $(this);
            if ($field.val().trim() !== '') {
                $field.nextAll('.error-message').first().remove();
                $field.closest('.institute-fields').find('.error-message').filter(function () {
                    return $(this).text().includes("Please fill in at least one field");
                }).remove();
            }
        });
    // -----------------fathers name Validation-------------

    let isValid = true;
    let firstErrorField = null;

    // Block numbers and special characters during typing
    $("#employer_name").on("input", function () {

        // Clear previous error message
        $(this).siblings(".error-message").remove();

        let employer_name = $(this).val().trim();
        let nameRegex = /^[A-Za-z\s.]+$/; // Adds dot support

        // Only validate format when user has entered something (field is optional)
        if (employer_name !== "" && !nameRegex.test(employer_name)) {
            $(this).after('<span class="error-message text-danger d-block mt-1">Enter a valid Employer Name.</span>');
            if (!firstErrorField) firstErrorField = $(this);
            isValid = false;
        }
    });

    // Validate input on change
    $("#Fathers_Name").on("input", function () {
        $(".error-message", this.parentElement).remove(); // Clear previous error

        let fathersName = $(this).val().trim();
        let nameRegex = /^[A-Za-z\s]+$/;

        if (!nameRegex.test(fathersName)) {
            if (!firstErrorField) firstErrorField = $(this);
            isValid = false;
        }
    });

    // --------------------End------------


    $("#upload_photo").on("input change", function () {
        const $field = $(this);

        if ($field.val()) {
            $field.nextAll('.error-message').first().remove();
        }
    });



    $('#closePopup').on('click', function () {
        $('#pdfPopup').fadeOut(function () {
            window.location.href = (window.COMPETENCY_FORM_CONFIG && window.COMPETENCY_FORM_CONFIG.dashboardUrl) || (BASE_URL + '/dashboard');
        });
    });


    // Preview for photo and signature (new application Form P)
    $('#upload_photo').on('change', function (e) {
        const file = e.target.files[0];
        if (file && file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = function (ev) {
                const img = document.getElementById('photo_preview');
                if (img) {
                    img.src = ev.target.result;
                    img.style.display = 'block';
                }
            };
            reader.readAsDataURL(file);
        }
    });

    $('#upload_sign').on('change', function (e) {
        const file = e.target.files[0];
        if (file && file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = function (ev) {
                const img = document.getElementById('sign_preview');
                if (img) {
                    img.src = ev.target.result;
                    img.style.display = 'block';
                }
            };
            reader.readAsDataURL(file);
        }
    });

    // Save As Draft or Submit Returned Form P
    $(document).on('click', '#DraftBtn, #saveDraftBtn', function(e) {
        if (!$('#competency_form_p').length) return;
        e.preventDefault();

        $('.error-message').remove(); 
        let isValid = true;
        let firstErrorField = null; 

        let nameRegex = /^[A-Za-z\s]+$/;
        let dob = $('#d_o_b').val();

        // Validate Father's Name
        let fathersName = $('#Fathers_Name').val().trim();
        if (fathersName === "") {
            let errorMsg = $(
                '<span class="error-message text-danger d-block mt-1">Father\'s Name is required.</span>'
            );
            $('#Fathers_Name').after(errorMsg);
            if (!firstErrorField) firstErrorField = $('#Fathers_Name');
            isValid = false;
        } else if (!nameRegex.test(fathersName)) {
            let errorMsg = $(
                '<span class="error-message text-danger d-block mt-1">Only alphabets and spaces are allowed.</span>'
            );
            $('#Fathers_Name').after(errorMsg);
            if (!firstErrorField) firstErrorField = $('#Fathers_Name');
            isValid = false;
        }


        let dobError = validateFormPDob();
        if (dobError) {
            dobError.$field.after($('<span class="error-message text-danger d-block mt-1"></span>').text(dobError.message));
            if (!firstErrorField) firstErrorField = dobError.$field;
            isValid = false;
        }

        $('#education-container .education-fields').each(function () {

            let educationUpload = $(this).find('input[type="file"][name^="education_document["]');

            if (educationUpload.length && educationUpload[0].files.length > 0) {
                const file = educationUpload[0].files[0]; // ✅ use raw DOM element
                if (file) {
                    const allowedType = 'application/pdf';
                    const minSize = 1 * 1024;   // 1 KB
                    const maxSize = 200 * 1024; // 200 KB

                    if (file.type !== allowedType) {
                        educationUpload.after('<span class="error-message text-danger d-block mt-1">Only PDF files are allowed for Education upload.</span>');
                        if (!firstErrorField) firstErrorField = educationUpload;
                        isValid = false;
                    } else if (file.size < minSize || file.size > maxSize) {
                        educationUpload.after('<span class="error-message text-danger d-block mt-1">File size permitted only 1 KB to 200 KB.</span>');
                        if (!firstErrorField) firstErrorField = educationUpload;
                        isValid = false;
                    }
                }
            }
        });

        // Draft: documents are optional; only validate type/size of files that were chosen.
        var workDocDraftCheck = validateFormPWorkRowDocs(false);
        if (!workDocDraftCheck.isValid) {
            isValid = false;
            if (!firstErrorField) firstErrorField = workDocDraftCheck.firstErrorField;
        }

        var instituteDraftDateCheck = validateFormPInstituteDateRows(false);
        if (!instituteDraftDateCheck.isValid) {
            isValid = false;
            if (!firstErrorField) {
                firstErrorField = instituteDraftDateCheck.firstErrorField;
            }
        }
        var workDraftDateCheck = validateFormPWorkDateRows(false);
        if (!workDraftDateCheck.isValid) {
            isValid = false;
            if (!firstErrorField) {
                firstErrorField = workDraftDateCheck.firstErrorField;
            }
        }
        var chronologyDraftCheck = validateFormPChronology();
        if (!chronologyDraftCheck.isValid) {
            isValid = false;
            if (!firstErrorField) {
                firstErrorField = chronologyDraftCheck.firstErrorField;
            }
        }

        let licenseError = document.getElementById("licenseError");
        let dateError = document.getElementById("dateError");

        if (licenseError) {
            licenseError.textContent = '';
        }
        if (dateError) {
            dateError.textContent = '';
        }

        $("#pancard-error").text("");
        $("#checkboxError").text("");


        // Validate Date of Birth

        const pancardInput = document.getElementById("pancard");
        const pancardError = document.getElementById("pancard-error");
        const pancardValue = pancardInput ? pancardInput.value.replace(/\s+/g, '').toUpperCase() : "";
        const panRegex = /^[A-Z]{5}[0-9]{4}[A-Z]$/;
        if (pancardInput && pancardError && pancardValue !== "" && !panRegex.test(pancardValue)) {
            pancardError.textContent = "Enter a valid 10-character PAN (e.g. ABCDE1234F).";
            if (!firstErrorField) firstErrorField = $(pancardInput);
            isValid = false;
        } else if (pancardError) {
            pancardError.textContent = "";
        }

        const pancardDocInput = document.getElementById("pancard_doc");
        
        if (pancardDocInput && pancardDocInput.files.length > 0) {
            const file = pancardDocInput.files[0];
            if (file) {
                const allowedType = 'application/pdf';
                const maxSize = 250 * 1024;
                if (file.type !== allowedType) {
                    $('#pancard_doc').after('<span class="error-message text-danger d-block mt-1">Only PDF files are allowed for PAN document.</span>');
                    if (!firstErrorField) firstErrorField = $('#pancard_doc');
                    isValid = false;
                } else if (file.size > maxSize) {
                    $('#pancard_doc').after('<span class="error-message text-danger d-block mt-1">File size permitted only 1 KB to 250 KB.</span>');
                    if (!firstErrorField) firstErrorField = $('#pancard_doc');
                    isValid = false;
                }
            }
        }

        let photoInput = document.getElementById("upload_photo");
        
        if (photoInput && photoInput.files.length > 0) {
            const file = photoInput.files[0];
            if (file) {
                const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png'];
                const maxSize = 50 * 1024;
                if (!allowedTypes.includes(file.type)) {
                    $('#upload_photo').after('<span class="error-message text-danger d-block mt-1">Only JPG, JPEG, or PNG images are allowed for photo upload.</span>');
                    if (!firstErrorField) firstErrorField = $('#upload_photo');
                    isValid = false;
                } else if (file.size > maxSize) {
                    $('#upload_photo').after('<span class="error-message text-danger d-block mt-1">File size permitted only 5 KB to 50 KB.</span>');
                    if (!firstErrorField) firstErrorField = $('#upload_photo');
                    isValid = false;
                }
            }
        }

        if (!isValid) {

            $('html, body').animate({
                scrollTop: firstErrorField.offset().top - 100
            }, 500);

            return; 

        } else {
            let applicationId = ($('#competency_form_p input[name="application_id"]').val()
                || $('#application_id').val()
                || '').trim();

            let applType = ($('#appl_type').val() || '').trim();
            let formData = new FormData($('#competency_form_p')[0]);
            if ((typeof window.isRenewFormP !== 'undefined') && window.isRenewFormP) {
                applType = 'R';
                formData.set('appl_type', 'R');
            }
            formData.delete('month_passing[]');
            $('#competency_form_p select[name="month_of_passing[]"]').each(function () {
                formData.append('month_passing[]', $(this).val() || '');
            });

            // For normal applications, this button saves as draft.
            // For returned Form P (app_status = QU), it submits corrections.
            var isReturnedFormP = (typeof window.isReturnedFormP !== 'undefined') && window.isReturnedFormP;
            let url;

            if (isReturnedFormP) {
                url = BASE_URL + "/form_p/submit_returned/" + applicationId;
            } else {
                formData.append('form_action', 'draft');

                if (applType === "R") {
                    url = BASE_URL + "/form_p/draft_renewal_submit/" + encodeURIComponent(applicationId);
                } else {
                    // New application draft submit route
                    url = BASE_URL + "/form_p/saveDraft";
                }
            }

            // let url = $(this).data("url");

            // if (applicationId) {
            //     url += "/" + applicationId;
            // }

            formData.append('application_id', applicationId);

            $.ajax({
                url: url,
                type: "POST",
                data: formData,
                processData: false,
                contentType: false,
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(response) {
                    if (response.status == 'success') {
                        if (response.application_id) {
                            $('#application_id').val(response.application_id);
                        }
                        if (isReturnedFormP) {
                            Swal.fire({
                                title: 'Application Submitted',
                                html: 'Your Application ID: <strong>' + (response.application_id || applicationId) + '</strong>',
                                icon: 'success',
                                confirmButtonText: 'OK'
                            }).then(() => {
                                window.location.href = (response.redirect || (BASE_URL + '/dashboard'));
                            });
                        } else {
                            Swal.fire({
                                title: 'Application Saved As Draft!',
                                html: 'Your Application ID: <strong>' + response.application_id + '</strong>',
                                icon: 'success',
                                confirmButtonText: 'OK'
                            }).then(() => {
                                window.location.href = BASE_URL +'/dashboard'; // change as needed
                            });
                        }

                    } else {
                        Swal.fire("Failed", isReturnedFormP ? "Corrections submit failed" : "Application not saved as draft", "error");
                    }

                },
                error: function(xhr) {
                    if (xhr.responseJSON && xhr.responseJSON.errors) {

                        // First clear previous errors
                        $('.text-danger.server-error').remove();
                        $('.is-invalid').removeClass('is-invalid');

                        // Loop through errors  

                        $.each(xhr.responseJSON.errors, function (fieldName, messages) {

                            console.log(fieldName);
                            console.log(messages);
                            // Support dot notation (like education_document.0)
                            let fieldSelector = fieldName.replace(/\./g, '\\.'); // escape dot for jQuery

                            // Try to find the input by name
                            let field = $(`[name="${fieldName}"]`);
                            if (field.length === 0) {
                                // If not found directly, try fallback (use name starts with for array fields)
                                field = $(`[name^="${fieldName.split('.')[0]}"]`).eq(parseInt(fieldName.split('.')[1]));
                            }

                            // Add error message if input found
                            if (field.length) {
                                field.addClass('is-invalid');

                                // Append the error message after the input
                                field.after(`<span class="text-danger server-error">${messages[0]}</span>`);
                            }
                        });

                        let firstInvalid = $('.is-invalid').first();
                        if (firstInvalid.length) {
                            $('html, body').animate({
                                scrollTop: firstInvalid.offset().top - 100 // Adjust offset as needed
                            }, 500);
                        }
                    

                    } else {
                        Swal.fire("Error", window.getAjaxErrorMessage(xhr), "error");
                    }
                }
            });

        }
    });



});
