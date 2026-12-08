// Form W (Wireman) Certificate Digitization modal logic.
// Mirrors digitization.js but posts to the dedicated Form W routes and has no
// Qualified Supervisor (QC) step — that section is specific to Form S.

function hasCcDigitizationTempId() {
    var $field = $("#cc_digitization_temp_id");
    if ($field.length && String($field.val() || "").trim() !== "") {
        return true;
    }
    try {
        var stored = sessionStorage.getItem("cc_digitization_temp_id");
        return !!(stored && String(stored).trim() !== "");
    } catch (e) {
        return false;
    }
}

function hideDigitizationModalIfPresent() {
    var digitizationEl = document.getElementById("digitization");
    if (!digitizationEl) {
        return;
    }
    $(digitizationEl).removeClass("show").attr("aria-hidden", "true").css("display", "none");
    $("body").removeClass("modal-open");
    $(".modal-backdrop").remove();
}

$(document).ready(function () {
    restoreCcDigitizationTempId();
    initDigitizationDateFields();

    var digitizationEl = document.getElementById("digitization");
    if (digitizationEl) {
        digitizationModal = new bootstrap.Modal(digitizationEl, {
            backdrop: "static",
            keyboard: false,
        });
    }

    var competencyEl = document.getElementById("competencyInstructionsModal");
    if (competencyEl) {
        competencyModal = new bootstrap.Modal(competencyEl, {
            backdrop: "static",
            keyboard: false,
        });
    }

    // Form W uses the contractor-licence gate, not the Form S Qualified Supervisor step.
    $("#qc_section").hide().find(":input").prop("disabled", true);
    $("#cl_section").show();

    $('input[name="cl_det"]').on("change", function () {
        if ($(this).val() === "yes") {
            $("#cl_details").slideDown();
            $("#cl_error").html("");
        } else {
            $("#cl_details").slideUp();
            $("#w_cl_type").val("0");
            $("#w_licence_no").val("");
            $("#w_contractor_name").val("");
            $("#w_qc_doc").val("");
            $("#cl_section .error").html("");
        }
    });

    var path = window.location.pathname;
    var isFormWDigitizationPage = (path === "/apply-form-w_d" || path.endsWith("/apply-form-w_d"));

    if (digitizationModal) {
        // On the Form W digitization page always show the modal on load so users
        // who refreshed can continue with explicit confirmation.
        if (isFormWDigitizationPage || !hasCcDigitizationTempId()) {
            digitizationModal.show();
        } else {
            hideDigitizationModalIfPresent();
        }
    }

    loadContractorDetails();
});

function showContractorDetails(details) {
    var $notice = $("#contractor-details-notice");
    if (!$notice.length) {
        return;
    }
    var hasDetails = details && (details.licence_no || details.cl_type || details.contractor_name);
    if (hasDetails) {
        $("#contractor-cl-type").text(details.cl_type || "");
        $("#contractor-licence-no").text(details.licence_no || "");
        $("#contractor-name").text(details.contractor_name || "");
        $notice.removeClass("d-none");
        $notice[0].style.removeProperty("display");
        window.contractorDetails = details;
    } else {
        $notice.addClass("d-none");
        $notice[0].style.setProperty("display", "none", "important");
        window.contractorDetails = null;
    }
}

function loadContractorDetails() {
    if (!$("#contractor-details-notice").length) {
        return;
    }
    var tempAppId = ($("#cc_digitization_temp_id").val() || "").trim();
    if (!tempAppId) {
        try {
            tempAppId = String(sessionStorage.getItem("cc_digitization_temp_id") || "").trim();
            if (tempAppId) {
                $("#cc_digitization_temp_id").val(tempAppId);
            }
        } catch (e) {}
    }
    var applicationId = ($("#application_id").val() || "").trim();
    if (!tempAppId && !applicationId) {
        return;
    }
    var data = {};
    if (tempAppId) {
        data.temp_app_id = tempAppId;
    }
    if (applicationId) {
        data.application_id = applicationId;
    }
    $.ajax({
        url: BASE_URL + "/digitization/w/getContractorDetails",
        type: "GET",
        data: data,
        success: function (response) {
            if (response && response.contractorDetails) {
                showContractorDetails(response.contractorDetails);
            }
        },
    });
}

function initDigitizationDateFields() {
    $("#digitizationForm .digi-date-input").each(function () {
        const $input = $(this);
        const name = $input.attr("name") || "";
        const $error = $("#" + name + "_error");

        $input.on("input", function () {
            $error.html("");
        });

        $input.on("change", function () {
            validateDigitizationDateField($input);
        });
    });
}

function validateDigitizationDateField($input) {
    const val = ($input.val() || "").trim();
    const name = $input.attr("name") || "";
    const $error = $("#" + name + "_error");

    if (!val) {
        $error.html("");
        return "";
    }

    const match = val.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) {
        const msg = "Enter a valid date (4-digit year only)";
        $error.html(msg);
        return msg;
    }

    const year = parseInt(match[1], 10);
    const month = parseInt(match[2], 10);
    const day = parseInt(match[3], 10);
    if (year < 1900 || year > 2099) {
        const msg = "Year must be between 1900 and 2099";
        $error.html(msg);
        return msg;
    }

    const dateObj = new Date(year, month - 1, day);
    if (
        isNaN(dateObj.getTime()) ||
        dateObj.getFullYear() !== year ||
        dateObj.getMonth() !== month - 1 ||
        dateObj.getDate() !== day
    ) {
        const msg = "Enter a valid date (4-digit year only)";
        $error.html(msg);
        return msg;
    }

    const iso = val;
    const min = $input.attr("min");
    const max = $input.attr("max");
    if (min && iso < min) {
        const msg = "Date cannot be before " + formatIsoDateForDisplay(min);
        $error.html(msg);
        return msg;
    }
    if (max && iso > max) {
        const msg = "Date cannot be after " + formatIsoDateForDisplay(max);
        $error.html(msg);
        return msg;
    }

    $error.html("");
    return "";
}

function formatIsoDateForDisplay(iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
        return iso;
    }
    const parts = iso.split("-");
    return parts[2] + "-" + parts[1] + "-" + parts[0];
}

function restoreCcDigitizationTempId() {
    var $field = $("#cc_digitization_temp_id");
    if (!$field.length) {
        return;
    }
    if (($field.val() || "").trim() !== "") {
        return;
    }
    var stored = sessionStorage.getItem("cc_digitization_temp_id");
    if (stored) {
        $field.val(stored);
    }
}

async function loadInstructions() {
    let modalBody = document.getElementById("instructionContent");

    if (modalBody) {
        modalBody.innerHTML =
            '<p class="mb-0 text-muted">Loading instructions...</p>';
    }

    try {
        let instructionResponse = await $.ajax({
            url: BASE_URL + "/licences/getFormInstruction",
            type: "POST",
            data: {
                appl_type: $("#appl_type").val() || "D",
                licence_code: $("#license_name").val() || "B",
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
        });

        if (
            instructionResponse &&
            Number(instructionResponse.status) === 200 &&
            instructionResponse.data
        ) {
            try {
                let delta = JSON.parse(instructionResponse.data);

                if (
                    typeof QuillDeltaToHtmlConverter !== "undefined" &&
                    delta &&
                    delta.ops
                ) {
                    let converter = new QuillDeltaToHtmlConverter(delta.ops, {
                        inlineStyles: true,
                        multiLineParagraph: false,
                        listItemTag: "li",
                        paragraphTag: "p",
                    });

                    let html = converter.convert();
                    html = html.replace(/@(\s*)(\(|\uFF08)/g, "$1$2");
                    html = html.replace(
                        /<(li|p)([^>]*)>@(\s*)(\(|\uFF08)/gi,
                        "<$1$2>$3$4",
                    );

                    modalBody.innerHTML = html;
                } else {
                    modalBody.textContent = instructionResponse.data;
                }
            } catch (e) {
                modalBody.textContent = instructionResponse.data;
            }
        } else {
            modalBody.innerHTML =
                '<p class="text-danger">Instruction not available.</p>';
        }
    } catch (err) {
        modalBody.innerHTML =
            '<p class="text-danger">Unable to load instructions.</p>';
    }
}

// Digitization Submit (Form W — certificate details only, no QC step)
$(document).on("click", "#digitizationSubmit", function () {
    $(".error").html("");

    let isValid = true;

    let ccnumber = $('input[name="ccnumber"]').val().trim();
    let fissue = $('input[name="fissue"]').val();
    let from_date = $('input[name="from_date"]').val();
    let to_date = $('input[name="to_date"]').val();
    let clDet = $('input[name="cl_det"]:checked').val();
    let file = $('input[name="cc_doc"]')[0].files[0];
    let clDocInput = document.getElementById("w_qc_doc");
    let fileCl = clDocInput && clDocInput.files ? clDocInput.files[0] : null;

    if (ccnumber === "") {
        $("#ccnumber_error").html("Certificate Number is required");
        isValid = false;
    } else if (!/^\d{1,6}$/.test(ccnumber)) {
        $("#ccnumber_error").html("Certificate Number must be 1 to 6 digits only");
        isValid = false;
    }

    if (fissue === "") {
        $("#fissue_error").html("Date of First Issue is required");
        isValid = false;
    } else if (validateDigitizationDateField($('input[name="fissue"]'))) {
        isValid = false;
    }

    if (from_date === "") {
        $("#from_date_error").html("From Date is required");
        isValid = false;
    } else if (validateDigitizationDateField($('input[name="from_date"]'))) {
        isValid = false;
    }

    if (to_date === "") {
        $("#to_date_error").html("To Date is required");
        isValid = false;
    } else if (validateDigitizationDateField($('input[name="to_date"]'))) {
        isValid = false;
    }

    if (from_date && to_date && new Date(to_date) < new Date(from_date)) {
        $("#to_date_error").html(
            "To Date must be greater than or equal to From Date",
        );
        isValid = false;
    } else if (from_date && to_date && !$("#to_date_error").text()) {
        // Validity To must not exceed Validity From + 4 years.
        let fromParts = from_date.split("-").map(Number);
        let maxTo = new Date(fromParts[0] + 4, fromParts[1] - 1, fromParts[2]);
        let toParts = to_date.split("-").map(Number);
        let toObj = new Date(toParts[0], toParts[1] - 1, toParts[2]);
        if (toObj > maxTo) {
            $("#to_date_error").html(
                "Validity To date should not exceed 4 years from Validity From date.",
            );
            isValid = false;
        }
    }

    if (fissue && from_date && new Date(fissue) > new Date(from_date)) {
        $("#fissue_error").html(
            "The 'Valid From' date must be the same as or later than the 'Date of First Issue'.",
        );
        isValid = false;
    }

    if (!file) {
        $("#cc_doc_error").html("Please upload PDF document");
        isValid = false;
    } else {
        if (file.type !== "application/pdf") {
            $("#cc_doc_error").html("Only PDF files are allowed");
            isValid = false;
        }
        if (file.size > 250 * 1024) {
            $("#cc_doc_error").html("File size should not exceed 250 KB");
            isValid = false;
        }
    }

    if (!clDet) {
        $("#cl_error").html("Please select Yes or No");
        isValid = false;
    }

    if (clDet === "yes") {
        let cl_type = $("#w_cl_type").val();
        let licence_no = ($("#w_licence_no").val() || "").trim();
        let contractor_name = ($("#w_contractor_name").val() || "").trim();

        if (cl_type === "" || cl_type === "0") {
            $("#w_cl_type_error").html("Please select License Type");
            isValid = false;
        }

        if (licence_no === "") {
            $("#w_licence_no_error").html("License Number is required");
            isValid = false;
        } else if (!/^\d{1,5}$/.test(licence_no)) {
            $("#w_licence_no_error").html("Licence Number must contain numbers only (1 to 5 digits)");
            isValid = false;
        }

        if (contractor_name === "") {
            $("#w_contractor_error").html("Contractor Name is required");
            isValid = false;
        }

        if (!fileCl) {
            $("#w_qc_doc_error").html("Please upload PDF document");
            isValid = false;
        } else {
            if (fileCl.type !== "application/pdf") {
                $("#w_qc_doc_error").html("Only PDF files are allowed");
                isValid = false;
            }
            if (fileCl.size > 250 * 1024) {
                $("#w_qc_doc_error").html("File size should not exceed 250 KB");
                isValid = false;
            }
        }
    }

    if (!isValid) {
        return false;
    }

    var formEl = document.querySelector("#digitization #digitizationForm")
        || document.getElementById("digitizationForm");
    if (!formEl) {
        return false;
    }
    let formData = new FormData(formEl);

    $.ajax({
        url: BASE_URL + "/digitization/w/storeDigitization",
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        headers: {
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
        },
        beforeSend: function () {
            $("#digitizationSubmit")
                .prop("disabled", true)
                .text("Please Wait...");
        },
        success: async function (response) {
            $("#digitizationSubmit").prop("disabled", false).text("Submit");

            if (response.status == 200) {
                if (response.temp_app_id) {
                    $("#cc_digitization_temp_id").val(response.temp_app_id);
                    sessionStorage.setItem(
                        "cc_digitization_temp_id",
                        response.temp_app_id,
                    );
                }

                if (response.is_matched == 1) {
                    $("#certcode").val(response.certcode);
                } else {
                    $("#certcode").val("");
                    $("#applicants_address").val("");
                }

                $("#digitizationForm")[0].reset();
                digitizationModal.hide();

                $("#declaration-agree-renew").prop("checked", false);
                $("#declaration-error-renew").addClass("d-none");

                showContractorDetails(response.contractorDetails);

                // Show the Instructions & Declaration popup after certificate details are saved.
                if (typeof competencyModal !== "undefined" && competencyModal) {
                    $("#competencyInstructionsModal .modal-subtitle").text(
                        "Please read the instructions below and confirm the declaration to continue.",
                    );
                    await loadInstructions();
                    competencyModal.show();
                }
            }
        },
        error: function (xhr) {
            $("#digitizationSubmit").prop("disabled", false).text("Submit");

            if (xhr.status === 422) {
                $.each(xhr.responseJSON.errors, function (key, value) {
                    var map = {
                        cl_det: "#cl_error",
                        cl_type: "#w_cl_type_error",
                        licence_no: "#w_licence_no_error",
                        contractor_name: "#w_contractor_error",
                        qc_doc: "#w_qc_doc_error",
                    };
                    var selector = map[key] || "#" + key + "_error";
                    $(selector).html(value[0]);
                });
            }
        },
    });
});

$(document).on("input", 'input[name="ccnumber"]', function () {
    const cleaned = ($(this).val() || "").replace(/\D/g, "").slice(0, 6);
    if ($(this).val() !== cleaned) {
        $(this).val(cleaned);
    }
    $("#ccnumber_error").html("");
});

$(document).on("change", 'input[name="cc_doc"]', function () {
    $("#cc_doc_error").html("");
});

$(document).on("change", "#w_cl_type", function () {
    $("#w_cl_type_error").html("");
});

$(document).on("input", "#w_licence_no", function () {
    var cleaned = String($(this).val() || "").replace(/\D+/g, "").slice(0, 5);
    if ($(this).val() !== cleaned) {
        $(this).val(cleaned);
    }
    $("#w_licence_no_error").html("");
});

$(document).on("keyup", "#w_contractor_name", function () {
    $("#w_contractor_error").html("");
});

$(document).on("change", "#w_qc_doc", function () {
    $("#w_qc_doc_error").html("");
});

// Hide error when checkbox selected
$(document).on("change", "#declaration-agree-renew", function () {
    if ($(this).is(":checked")) {
        $("#declaration-error-renew").addClass("d-none");
    }
});

$(document).on("click", "#proceedPayment", function () {
    if (window._competencyPaymentProceedActive) {
        return;
    }

    let agreeCheckbox = document.getElementById("declaration-agree-renew");
    let errorText = document.getElementById("declaration-error-renew");

    if (!agreeCheckbox.checked) {
        errorText.classList.remove("d-none");
        return false;
    }

    errorText.classList.add("d-none");

    if (document.activeElement) {
        document.activeElement.blur();
    }

    competencyModal.hide();
});
